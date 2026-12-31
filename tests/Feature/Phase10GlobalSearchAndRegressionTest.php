<?php

namespace Abdu1hanan\Relay\Tests\Feature;

use Abdu1hanan\Relay\Models\ChatMessage;
use Abdu1hanan\Relay\Tests\TestCase;
use Carbon\Carbon;

class Phase10GlobalSearchAndRegressionTest extends TestCase
{
    public function test_global_search_covers_messages_threads_pins_filters_and_pagination(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);

        $engId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'engineering',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        $opsId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'ops-alerts',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        $this->actingAs($bob)->postJson("/relay/channels/{$engId}/join")->assertStatus(200);
        $this->actingAs($bob)->postJson("/relay/channels/{$opsId}/join")->assertStatus(200);

        $dmId = $this->actingAs($alice)->postJson('/relay/dms', ['user_id' => $bob->id])->assertStatus(200)->json('conversation.id');

        // Seed messages across channels, DMs, threads, pins, and dates
        $oldId = $this->actingAs($alice)->postJson("/relay/channels/{$engId}/messages", [
            'body' => 'Legacy deployment checklist v1',
        ])->assertStatus(201)->json('message.id');
        ChatMessage::query()->where('id', $oldId)->update([
            'created_at' => Carbon::parse('2026-11-10T09:00:00Z'),
        ]);

        $pinnedId = $this->actingAs($bob)->postJson("/relay/channels/{$engId}/messages", [
            'body' => 'Pinned deployment runbook for "zero downtime" release',
        ])->assertStatus(201)->json('message.id');
        $this->actingAs($alice)->postJson("/relay/messages/{$pinnedId}/pin")->assertStatus(200);

        $replyId = $this->actingAs($alice)->postJson("/relay/messages/{$pinnedId}/replies", [
            'body' => 'Thread update: deployment verified on staging',
        ])->assertStatus(201)->json('reply.id');

        $opsIdMsg = $this->actingAs($bob)->postJson("/relay/channels/{$opsId}/messages", [
            'body' => 'Ops deployment alert cleared',
        ])->assertStatus(201)->json('message.id');

        $dmMsgId = $this->actingAs($alice)->postJson("/relay/dms/{$dmId}/messages", [
            'body' => 'DM deployment note for Bob',
        ])->assertStatus(201)->json('message.id');

        // Global search hits root, thread reply, pin, ops, and DM
        $all = $this->actingAs($alice)->getJson('/relay/search?q=deployment')
            ->assertStatus(200);
        $this->assertSame(5, $all->json('total'));

        // Scope = threads returns only thread reply with parent_preview
        $threads = $this->actingAs($alice)->getJson('/relay/search?q=deployment&scope=threads')
            ->assertStatus(200)
            ->assertJsonPath('total', 1);
        $this->assertSame($replyId, $threads->json('results.0.id'));
        $this->assertStringContainsString('Pinned deployment runbook', (string) $threads->json('results.0.parent_preview'));

        // Scope = pinned returns only pinned message
        $pinned = $this->actingAs($alice)->getJson('/relay/search?q=deployment&scope=pinned')
            ->assertStatus(200)
            ->assertJsonPath('total', 1);
        $this->assertSame($pinnedId, $pinned->json('results.0.id'));

        // Inline operators: from: + in: + quoted phrase
        $opFiltered = $this->actingAs($alice)->getJson('/relay/search?q=' . urlencode('from:Bob in:#engineering "zero downtime"'))
            ->assertStatus(200)
            ->assertJsonPath('total', 1);
        $this->assertSame($pinnedId, $opFiltered->json('results.0.id'));

        // Inline operator after: / before:
        $dateFiltered = $this->actingAs($alice)->getJson('/relay/search?q=' . urlencode('deployment before:2026-11-30 after:2026-11-01'))
            ->assertStatus(200)
            ->assertJsonPath('total', 1);
        $this->assertSame($oldId, $dateFiltered->json('results.0.id'));

        // Explicit UI filter controls: from_user_id + in_type=dm
        $dmFiltered = $this->actingAs($bob)->getJson("/relay/search?q=deployment&from_user_id={$alice->id}&in_type=dm&in_id={$dmId}")
            ->assertStatus(200)
            ->assertJsonPath('total', 1);
        $this->assertSame($dmMsgId, $dmFiltered->json('results.0.id'));

        // Pagination: per_page=2
        $page1 = $this->actingAs($alice)->getJson('/relay/search?q=deployment&per_page=2&page=1')
            ->assertStatus(200)
            ->assertJsonPath('has_more', true)
            ->assertJsonPath('total', 5);
        $this->assertCount(2, $page1->json('results'));

        $page3 = $this->actingAs($alice)->getJson('/relay/search?q=deployment&per_page=2&page=3')
            ->assertStatus(200)
            ->assertJsonPath('has_more', false);
        $this->assertCount(1, $page3->json('results'));
        $this->assertContains($opsIdMsg, collect($all->json('results'))->pluck('id')->all());
    }

    public function test_global_search_enforces_visibility_rbac_excludes_deleted_and_escapes_wildcards(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);
        $outsider = $this->createUser(['name' => 'Outsider']);

        $publicId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'public-chat',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        $privateId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'secret-vault',
            'visibility' => 'private',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        $dmId = $this->actingAs($alice)->postJson('/relay/dms', ['user_id' => $bob->id])->assertStatus(200)->json('conversation.id');

        $this->actingAs($alice)->postJson("/relay/channels/{$publicId}/messages", ['body' => 'CPU usage at 100% today'])->assertStatus(201);
        $this->actingAs($alice)->postJson("/relay/channels/{$publicId}/messages", ['body' => 'Plain status update without symbols'])->assertStatus(201);
        $this->actingAs($alice)->postJson("/relay/channels/{$privateId}/messages", ['body' => 'Secret rotation key 999'])->assertStatus(201);
        $this->actingAs($alice)->postJson("/relay/dms/{$dmId}/messages", ['body' => 'Private DM rotation 999'])->assertStatus(201);
        $toDeleteId = $this->actingAs($alice)->postJson("/relay/channels/{$publicId}/messages", ['body' => 'Deleted ghost message'])->assertStatus(201)->json('message.id');

        $this->actingAs($alice)->deleteJson("/relay/messages/{$toDeleteId}")->assertStatus(200);

        // Outsider cannot search private channel or DM secrets
        $outsiderRes = $this->actingAs($outsider)->getJson('/relay/search?q=999')->assertStatus(200);
        $this->assertSame(0, $outsiderRes->json('total'));

        // Explicit private in_id blocked for outsider
        $this->actingAs($outsider)->getJson("/relay/search?q=Secret&in_type=channel&in_id={$privateId}")
            ->assertStatus(200)
            ->assertJsonPath('total', 0);

        // Deleted message excluded
        $this->actingAs($alice)->getJson('/relay/search?q=ghost')
            ->assertStatus(200)
            ->assertJsonPath('total', 0);

        // SQL LIKE wildcards '%' and '_' escaped safely (100% only matches literal '100%')
        $percentSearch = $this->actingAs($outsider)->getJson('/relay/search?q=' . urlencode('100%'))
            ->assertStatus(200)
            ->assertJsonPath('total', 1);
        $this->assertStringContainsString('100%', (string) $percentSearch->json('results.0.body'));

        // Lone '%' must not match every message
        $rawWildcard = $this->actingAs($outsider)->getJson('/relay/search?q=' . urlencode('%'))
            ->assertStatus(200)
            ->assertJsonPath('total', 1);
        $this->assertStringContainsString('100%', (string) $rawWildcard->json('results.0.body'));

        // SQL injection string does not error or dump rows
        $this->actingAs($outsider)->getJson('/relay/search?q=' . urlencode("' OR 1=1 --"))
            ->assertStatus(200)
            ->assertJsonPath('total', 0);
    }

    public function test_end_to_end_smoke_flow_across_relay_phases(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);

        // Phase 1-2: Presence + Channel creation + Join
        $this->actingAs($alice)->postJson('/relay/presence/heartbeat')->assertStatus(200);
        $chId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'release-room',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');
        $this->actingAs($bob)->postJson("/relay/channels/{$chId}/join")->assertStatus(200);

        // Phase 4-5: Draft -> Scheduled -> Send now
        $draftId = $this->actingAs($alice)->postJson('/relay/drafts', [
            'channel_id' => $chId,
            'status' => 'scheduled',
            'body' => 'Release smoke payload',
            'scheduled_at' => now()->addHour()->toIso8601String(),
        ])->assertStatus(201)->json('draft.id');

        $msgId = $this->actingAs($alice)->postJson("/relay/drafts/{$draftId}/send")
            ->assertStatus(201)
            ->json('message.id');

        // Phase 6-7: Reaction, Thread reply, Pin, Forward
        $this->actingAs($bob)->postJson("/relay/messages/{$msgId}/reactions", ['emoji' => '🚀'])->assertStatus(200);
        $this->actingAs($bob)->postJson("/relay/messages/{$msgId}/replies", ['body' => 'Looks good to ship'])->assertStatus(201);
        $this->actingAs($alice)->postJson("/relay/messages/{$msgId}/pin")->assertStatus(200);
        $dmId = $this->actingAs($alice)->postJson('/relay/dms', ['user_id' => $bob->id])->assertStatus(200)->json('conversation.id');
        $this->actingAs($alice)->postJson("/relay/messages/{$msgId}/forward", [
            'conversation_id' => $dmId,
            'note' => 'FYI',
        ])->assertStatus(201);

        // Phase 8: Save + Reminder + Unread
        $this->actingAs($bob)->postJson("/relay/messages/{$msgId}/save")->assertStatus(200);
        $this->actingAs($bob)->postJson("/relay/messages/{$msgId}/reminders", [
            'remind_at' => now()->addHours(2)->toIso8601String(),
        ])->assertStatus(201);
        $this->actingAs($bob)->postJson("/relay/messages/{$msgId}/unread")->assertStatus(200);

        // Phase 9: Create code channel seeded from message
        $this->actingAs($alice)->postJson("/relay/messages/{$msgId}/code-channel", [
            'name' => 'release-hotfix',
            'language' => 'php',
        ])->assertStatus(201);

        // Phase 10: Global Search locates both original and code-channel seeded copy before delete
        $foundAll = $this->actingAs($bob)->getJson('/relay/search?q=' . urlencode('smoke payload'))->assertStatus(200);
        $this->assertSame(2, $foundAll->json('total'));

        $foundOriginal = $this->actingAs($bob)->getJson("/relay/search?q=" . urlencode('smoke payload') . "&in_type=channel&in_id={$chId}")->assertStatus(200);
        $this->assertSame(1, $foundOriginal->json('total'));

        // Phase 9 Safe Delete cleans original from feed + channel search while seeded snapshot remains immutable
        $this->actingAs($alice)->deleteJson("/relay/messages/{$msgId}")->assertStatus(200);
        $afterDeleteScoped = $this->actingAs($bob)->getJson("/relay/search?q=" . urlencode('smoke payload') . "&in_type=channel&in_id={$chId}")->assertStatus(200);
        $this->assertSame(0, $afterDeleteScoped->json('total'));
        $afterDeleteGlobal = $this->actingAs($bob)->getJson('/relay/search?q=' . urlencode('smoke payload'))->assertStatus(200);
        $this->assertSame(1, $afterDeleteGlobal->json('total'));
    }
}
