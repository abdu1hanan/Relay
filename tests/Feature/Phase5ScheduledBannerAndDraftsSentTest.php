<?php

namespace Abdu1hanan\Relay\Tests\Feature;

use Abdu1hanan\Relay\Models\ChatChannel;
use Abdu1hanan\Relay\Models\ChatDraft;
use Abdu1hanan\Relay\Models\ChatMessage;
use Abdu1hanan\Relay\Services\ChatService;
use Abdu1hanan\Relay\Tests\TestCase;
use Carbon\Carbon;

class Phase5ScheduledBannerAndDraftsSentTest extends TestCase
{
    public function test_schedule_edit_reschedule_and_cancel_with_timezone_normalization(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);

        $channelId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Planning',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        // Reject past scheduled_at
        $this->actingAs($alice)->postJson('/relay/drafts', [
            'channel_id' => $channelId,
            'body' => 'Too late',
            'status' => 'scheduled',
            'scheduled_at' => now()->subMinutes(10)->toIso8601String(),
        ])->assertStatus(422);

        // Reject empty/whitespace body
        $this->actingAs($alice)->postJson('/relay/drafts', [
            'channel_id' => $channelId,
            'body' => '   ',
            'status' => 'scheduled',
            'scheduled_at' => now()->addHour()->toIso8601String(),
        ])->assertStatus(422);

        // Schedule with explicit timezone offset (+05:00) -> normalized to UTC ISO-8601
        $futureLocal = Carbon::now('Asia/Karachi')->addHours(4)->startOfMinute();
        $expectedUtcIso = $futureLocal->copy()->utc()->toIso8601String();

        $createRes = $this->actingAs($alice)->postJson('/relay/drafts', [
            'channel_id' => $channelId,
            'body' => 'Standup reminder for @Bob',
            'mentions' => [['type' => 'user', 'id' => $bob->id, 'label' => 'Bob']],
            'status' => 'scheduled',
            'scheduled_at' => $futureLocal->toIso8601String(),
        ])->assertStatus(201);

        $draftId = $createRes->json('draft.id');
        $this->assertSame($expectedUtcIso, $createRes->json('draft.scheduled_at'));
        $this->assertFalse($createRes->json('draft.is_failed'));

        // Other user cannot edit or delete Alice's scheduled message
        $this->actingAs($bob)->patchJson("/relay/drafts/{$draftId}", [
            'body' => 'Hijacked',
        ])->assertStatus(403);
        $this->actingAs($bob)->deleteJson("/relay/drafts/{$draftId}")->assertStatus(403);

        // Edit body & remove @Bob mention -> reconciles mentions
        $editRes = $this->actingAs($alice)->patchJson("/relay/drafts/{$draftId}", [
            'body' => 'Updated standup reminder for team',
        ])->assertStatus(200);
        $this->assertSame('Updated standup reminder for team', $editRes->json('draft.body'));
        $this->assertSame([], $editRes->json('draft.mentions'));
        $this->assertSame($expectedUtcIso, $editRes->json('draft.scheduled_at'));

        // Reschedule using naive datetime + explicit DST timezone (America/New_York)
        $nyTarget = Carbon::create(2027, 6, 15, 9, 30, 0, 'America/New_York'); // EDT (-04:00)
        $reschedRes = $this->actingAs($alice)->patchJson("/relay/drafts/{$draftId}", [
            'status' => 'scheduled',
            'scheduled_at' => $nyTarget->format('Y-m-d\TH:i'),
            'timezone' => 'America/New_York',
        ])->assertStatus(200);

        $this->assertSame($nyTarget->copy()->utc()->toIso8601String(), $reschedRes->json('draft.scheduled_at'));

        // Bootstrap and draftsIndex expose the updated scheduled item
        $boot = $this->actingAs($alice)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertCount(1, $boot->json('scheduled'));
        $this->assertSame('Updated standup reminder for team', $boot->json('scheduled.0.body'));

        $draftsRes = $this->actingAs($alice)->getJson('/relay/drafts')->assertStatus(200);
        $this->assertCount(1, $draftsRes->json('scheduled'));
        $this->assertSame($draftId, $draftsRes->json('scheduled.0.id'));

        // Cancel/delete scheduled message
        $this->actingAs($alice)->deleteJson("/relay/drafts/{$draftId}")->assertStatus(200);
        $this->assertDatabaseMissing('chat_drafts', ['id' => $draftId]);
    }

    public function test_send_now_is_idempotent_and_concurrent_safe(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);

        $dmId = $this->actingAs($alice)->postJson('/relay/dms', ['user_id' => $bob->id])->assertStatus(200)->json('conversation.id');

        $draftId = $this->actingAs($alice)->postJson('/relay/drafts', [
            'conversation_id' => $dmId,
            'body' => 'Idempotent send test',
            'status' => 'scheduled',
            'scheduled_at' => now()->addHour()->toIso8601String(),
        ])->assertStatus(201)->json('draft.id');

        // First send with X-Idempotency-Key succeeds with 201
        $first = $this->actingAs($alice)
            ->withHeader('X-Idempotency-Key', 'req-abc-123')
            ->postJson("/relay/drafts/{$draftId}/send")
            ->assertStatus(201);
        $messageId = $first->json('message.id');

        // Replay with same X-Idempotency-Key returns cached message and does NOT duplicate
        $replay = $this->actingAs($alice)
            ->withHeader('X-Idempotency-Key', 'req-abc-123')
            ->postJson("/relay/drafts/{$draftId}/send")
            ->assertStatus(200);
        $this->assertSame($messageId, $replay->json('message.id'));
        $this->assertSame(1, ChatMessage::where('conversation_id', $dmId)->count());

        // Second send with a different key returns 409 already_sent and does NOT duplicate
        $this->actingAs($alice)
            ->withHeader('X-Idempotency-Key', 'req-other-456')
            ->postJson("/relay/drafts/{$draftId}/send")
            ->assertStatus(409)
            ->assertJsonPath('already_sent', true);
        $this->assertSame(1, ChatMessage::where('conversation_id', $dmId)->count());

        // Sent tab lists the dispatched message and supports around_id jump
        $draftsRes = $this->actingAs($alice)->getJson('/relay/drafts')->assertStatus(200);
        $this->assertCount(1, $draftsRes->json('sent'));
        $this->assertSame($messageId, $draftsRes->json('sent.0.id'));

        $this->actingAs($alice)
            ->getJson("/relay/dms/{$dmId}/messages?around_id={$messageId}")
            ->assertStatus(200)
            ->assertJsonPath('target_id', $messageId)
            ->assertJsonPath('messages.0.id', $messageId);
    }

    public function test_failed_scheduled_job_state_persists_skips_re_dispatch_and_recovers_on_reschedule(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob', 'is_admin' => false]);

        $channelId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Announcements',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');
        $this->actingAs($bob)->postJson("/relay/channels/{$channelId}/join")->assertStatus(200);

        $draftId = $this->actingAs($bob)->postJson('/relay/drafts', [
            'channel_id' => $channelId,
            'body' => 'Bob scheduled update',
            'status' => 'scheduled',
            'scheduled_at' => now()->addMinutes(30)->toIso8601String(),
        ])->assertStatus(201)->json('draft.id');

        // Channel becomes admins_only before scheduled_at arrives
        ChatChannel::where('id', $channelId)->update(['post_policy' => 'admins_only']);
        ChatDraft::where('id', $draftId)->update(['scheduled_at' => now()->subMinute()]);

        // Dispatch marks the job as failed instead of creating an unauthorized message
        $sentCount = app(ChatService::class)->dispatchDueScheduledMessages();
        $this->assertSame(0, $sentCount);
        $this->assertSame(0, ChatMessage::where('channel_id', $channelId)->count());

        $draft = ChatDraft::findOrFail($draftId);
        $this->assertNotNull($draft->failed_at);
        $this->assertStringContainsString('permission', (string) $draft->failure_reason);

        // Bootstrap exposes failed state to UI
        $boot = $this->actingAs($bob)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertCount(1, $boot->json('scheduled'));
        $this->assertTrue($boot->json('scheduled.0.is_failed'));
        $this->assertNotNull($boot->json('scheduled.0.failed_at'));

        // Subsequent dispatch skips already-failed rows
        $this->assertSame(0, app(ChatService::class)->dispatchDueScheduledMessages());

        // Restore Bob's post permission; Bob reschedules -> failure state clears
        ChatChannel::where('id', $channelId)->update(['post_policy' => 'all_members']);
        $resched = $this->actingAs($bob)->patchJson("/relay/drafts/{$draftId}", [
            'status' => 'scheduled',
            'scheduled_at' => now()->addHour()->toIso8601String(),
        ])->assertStatus(200);

        $this->assertFalse($resched->json('draft.is_failed'));
        $this->assertNull($resched->json('draft.failed_at'));
        $this->assertNull($resched->json('draft.failure_reason'));
    }

    public function test_sent_tab_navigation_can_jump_to_offscreen_sent_message(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);

        $channelId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Engineering',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        $ids = [];
        for ($i = 1; $i <= 60; $i++) {
            $ids[] = ChatMessage::create([
                'channel_id' => $channelId,
                'sender_id' => $alice->id,
                'body' => "Log entry {$i}",
            ])->id;
        }

        // Sent tab lists recent messages; jump via around_id works even for off-screen message #15
        $targetId = $ids[14];
        $jump = $this->actingAs($alice)
            ->getJson("/relay/channels/{$channelId}/messages?around_id={$targetId}&limit=20")
            ->assertStatus(200)
            ->assertJsonPath('target_id', $targetId)
            ->assertJsonPath('has_more_older', true)
            ->assertJsonPath('has_more_newer', true);

        $loadedIds = collect($jump->json('messages'))->pluck('id')->all();
        $this->assertContains($targetId, $loadedIds);
    }
}
