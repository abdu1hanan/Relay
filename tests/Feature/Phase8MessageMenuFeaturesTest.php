<?php

namespace Abdu1hanan\Relay\Tests\Feature;

use Abdu1hanan\Relay\Models\ChatMessage;
use Abdu1hanan\Relay\Models\ChatMessageReminder;
use Abdu1hanan\Relay\Tests\TestCase;
use Carbon\Carbon;

class Phase8MessageMenuFeaturesTest extends TestCase
{
    public function test_mark_unread_updates_counts_and_peek_polling_preserves_unread_state(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);
        $outsider = $this->createUser(['name' => 'Outsider']);

        $channelId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'General',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');
        $this->actingAs($bob)->postJson("/relay/channels/{$channelId}/join")->assertStatus(200);

        $m1 = $this->actingAs($alice)->postJson("/relay/channels/{$channelId}/messages", ['body' => 'Msg 1'])->assertStatus(201)->json('message.id');
        $m2 = $this->actingAs($alice)->postJson("/relay/channels/{$channelId}/messages", ['body' => 'Msg 2'])->assertStatus(201)->json('message.id');
        $m3 = $this->actingAs($alice)->postJson("/relay/channels/{$channelId}/messages", ['body' => 'Msg 3'])->assertStatus(201)->json('message.id');

        // Bob reads channel -> unread_count = 0
        $this->actingAs($bob)->getJson("/relay/channels/{$channelId}/messages")->assertStatus(200);
        $bootRead = $this->actingAs($bob)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertSame(0, $bootRead->json('channels.0.unread_count'));

        // Bob marks unread from m2 -> m2 and m3 become unread (unread_count = 2)
        $this->actingAs($bob)->postJson("/relay/messages/{$m2}/unread")
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 2)
            ->assertJsonPath('unread_from_message_id', $m2);

        // Background ?peek=1 polling preserves unread_count = 2
        $this->actingAs($bob)->getJson("/relay/channels/{$channelId}/messages?peek=1")->assertStatus(200);
        $bootUnread = $this->actingAs($bob)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertSame(2, $bootUnread->json('channels.0.unread_count'));

        // Even Alice marking her own m3 unread keeps unread_count = 1
        $this->actingAs($alice)->postJson("/relay/messages/{$m3}/unread")
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 1);

        // Explicit open (without ?peek=1) marks channel read again
        $this->actingAs($bob)->getJson("/relay/channels/{$channelId}/messages")->assertStatus(200);
        $bootAfter = $this->actingAs($bob)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertSame(0, $bootAfter->json('channels.0.unread_count'));

        // Outsider blocked from DM mark unread
        $dmId = $this->actingAs($alice)->postJson('/relay/dms', ['user_id' => $bob->id])->assertStatus(200)->json('conversation.id');
        $dmMsgId = $this->actingAs($alice)->postJson("/relay/dms/{$dmId}/messages", ['body' => 'DM 1'])->assertStatus(201)->json('message.id');
        $this->actingAs($outsider)->postJson("/relay/messages/{$dmMsgId}/unread")->assertStatus(403);
        $this->actingAs($bob)->postJson("/relay/messages/{$dmMsgId}/unread")
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 1);

        $this->assertGreaterThan(0, $m1);
    }

    public function test_saved_bookmarks_and_thread_subscription_toggle_persistence(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);
        $outsider = $this->createUser(['name' => 'Outsider']);

        $privChId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Secret',
            'visibility' => 'private',
            'post_policy' => 'all_members',
            'permissions' => [
                ['target_type' => 'user', 'target_id' => $bob->id, 'can_view' => true, 'can_post' => true],
            ],
        ])->assertStatus(201)->json('channel.id');
        $this->actingAs($bob)->postJson("/relay/channels/{$privChId}/join")->assertStatus(200);

        $msgId = $this->actingAs($alice)->postJson("/relay/channels/{$privChId}/messages", [
            'body' => 'Important spec link',
        ])->assertStatus(201)->json('message.id');

        // Outsider cannot save or subscribe
        $this->actingAs($outsider)->postJson("/relay/messages/{$msgId}/save")->assertStatus(403);
        $this->actingAs($outsider)->postJson("/relay/messages/{$msgId}/thread-subscription")->assertStatus(403);

        // Bob bookmarks the message
        $this->actingAs($bob)->postJson("/relay/messages/{$msgId}/save")
            ->assertStatus(200)
            ->assertJsonPath('saved', true);

        $this->actingAs($bob)->getJson('/relay/saved')
            ->assertStatus(200)
            ->assertJsonCount(1, 'saved')
            ->assertJsonPath('saved.0.id', $msgId)
            ->assertJsonPath('saved.0.is_saved', true);

        $this->actingAs($bob)->getJson('/relay/bootstrap')
            ->assertStatus(200)
            ->assertJsonPath('saved_message_ids.0', $msgId);

        // Toggle off removes bookmark
        $this->actingAs($bob)->postJson("/relay/messages/{$msgId}/save")
            ->assertStatus(200)
            ->assertJsonPath('saved', false);
        $this->actingAs($bob)->getJson('/relay/saved')
            ->assertStatus(200)
            ->assertJsonCount(0, 'saved');

        // Thread subscription toggle persists on parent even if toggled from reply
        $replyId = $this->actingAs($alice)->postJson("/relay/messages/{$msgId}/replies", [
            'body' => 'First reply',
        ])->assertStatus(201)->json('reply.id');

        $this->actingAs($bob)->postJson("/relay/messages/{$replyId}/thread-subscription")
            ->assertStatus(200)
            ->assertJsonPath('message_id', $msgId)
            ->assertJsonPath('subscribed', true);

        $feed = $this->actingAs($bob)->getJson("/relay/channels/{$privChId}/messages")->assertStatus(200);
        $this->assertTrue($feed->json('messages.0.thread_subscribed'));

        $this->actingAs($bob)->postJson("/relay/messages/{$msgId}/thread-subscription")
            ->assertStatus(200)
            ->assertJsonPath('subscribed', false);
    }

    public function test_reminders_timezone_normalization_due_delivery_and_dismissal(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);

        $channelId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Ops',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        $msgId = $this->actingAs($alice)->postJson("/relay/channels/{$channelId}/messages", [
            'body' => 'Follow up on deploy',
        ])->assertStatus(201)->json('message.id');

        // Past reminder rejected
        $this->actingAs($alice)->postJson("/relay/messages/{$msgId}/reminders", [
            'remind_at' => now()->subMinute()->toIso8601String(),
        ])->assertStatus(422);

        // Schedule reminder with naive local string + DST timezone -> stored in UTC
        $nyTarget = Carbon::create(2027, 6, 15, 10, 0, 0, 'America/New_York');
        $remRes = $this->actingAs($alice)->postJson("/relay/messages/{$msgId}/reminders", [
            'remind_at' => $nyTarget->format('Y-m-d\TH:i'),
            'timezone' => 'America/New_York',
        ])->assertStatus(201);

        $remId = $remRes->json('reminder.id');
        $this->assertSame($nyTarget->copy()->utc()->toIso8601String(), $remRes->json('reminder.remind_at'));
        $this->assertFalse($remRes->json('reminder.is_due'));

        // Bob cannot dismiss or delete Alice's reminder
        $this->actingAs($bob)->postJson("/relay/reminders/{$remId}/dismiss")->assertStatus(403);
        $this->actingAs($bob)->deleteJson("/relay/reminders/{$remId}")->assertStatus(403);

        // Fast-forward reminder to due -> bootstrap delivers it in due_reminders
        ChatMessageReminder::where('id', $remId)->update(['remind_at' => now()->subSecond()]);

        $boot = $this->actingAs($alice)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertCount(1, $boot->json('due_reminders'));
        $this->assertSame($remId, $boot->json('due_reminders.0.id'));
        $this->assertNotNull(ChatMessageReminder::findOrFail($remId)->notified_at);

        // Dismissing clears it from due_reminders
        $this->actingAs($alice)->postJson("/relay/reminders/{$remId}/dismiss")->assertStatus(200);
        $this->actingAs($alice)->getJson('/relay/bootstrap')
            ->assertStatus(200)
            ->assertJsonCount(0, 'due_reminders');

        // Delete upcoming reminder
        $rem2Id = $this->actingAs($alice)->postJson("/relay/messages/{$msgId}/reminders", [
            'remind_at' => now()->addHour()->toIso8601String(),
        ])->assertStatus(201)->json('reminder.id');

        $this->actingAs($alice)->deleteJson("/relay/reminders/{$rem2Id}")->assertStatus(200);
        $this->assertDatabaseMissing('chat_message_reminders', ['id' => $rem2Id]);
    }

    public function test_deep_link_resolution_respects_permissions_and_handles_missing_messages(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $outsider = $this->createUser(['name' => 'Outsider']);

        $privChId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'PrivateRoom',
            'visibility' => 'private',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        $msg = ChatMessage::create([
            'channel_id' => $privChId,
            'sender_id' => $alice->id,
            'body' => 'Authorized deep link target',
        ]);

        // Authorized user gets deep_link metadata in page bootstrap
        $resOk = $this->actingAs($alice)->get("/relay?message={$msg->id}")->assertStatus(200);
        $resOk->assertSee('"message_id":' . $msg->id, false);

        // Unauthorized user gets deep_link_error and NO private channel metadata leak
        $resDenied = $this->actingAs($outsider)->get("/relay?message={$msg->id}")->assertStatus(200);
        $resDenied->assertSee('deep_link_error', false);
        $resDenied->assertDontSee('PrivateRoom');

        // Non-existent message returns deep_link_error gracefully
        $resMissing = $this->actingAs($alice)->get('/relay?message=999999')->assertStatus(200);
        $resMissing->assertSee('deep_link_error', false);
    }
}
