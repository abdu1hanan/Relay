<?php

namespace Abdu1hanan\Relay\Tests\Feature;

use Abdu1hanan\Relay\Models\ChatDraft;
use Abdu1hanan\Relay\Models\ChatMessage;
use Abdu1hanan\Relay\Tests\TestCase;

class Phase4MentionsDraftsAndListsTest extends TestCase
{
    public function test_structured_mentions_are_validated_sanitized_and_persisted(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);

        $chRes = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Product',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201);
        $channelId = $chRes->json('channel.id');
        $this->actingAs($bob)->postJson("/relay/channels/{$channelId}/join")->assertStatus(200);

        // Invalid mention type rejected
        $this->actingAs($alice)->postJson("/relay/channels/{$channelId}/messages", [
            'body' => 'Hello @Bob',
            'mentions' => [
                ['type' => 'invalid', 'id' => $bob->id, 'label' => 'Bob'],
            ],
        ])->assertStatus(422);

        // Valid mentions: duplicate removed, HTML stripped from label, stale mention dropped if absent from body
        $msgRes = $this->actingAs($alice)->postJson("/relay/channels/{$channelId}/messages", [
            'body' => 'Hey @Bob please check @Product',
            'mentions' => [
                ['type' => 'user', 'id' => $bob->id, 'label' => '<b>Bob</b>'],
                ['type' => 'user', 'id' => $bob->id, 'label' => 'Bob'], // duplicate
                ['type' => 'channel', 'id' => $channelId, 'label' => 'Product'],
                ['type' => 'department', 'id' => 9, 'label' => 'RemovedDept'], // not in body
            ],
        ])->assertStatus(201);

        $mentions = $msgRes->json('message.mentions');
        $this->assertCount(2, $mentions);
        $this->assertSame(['type' => 'user', 'id' => $bob->id, 'label' => 'Bob'], $mentions[0]);
        $this->assertSame(['type' => 'channel', 'id' => $channelId, 'label' => 'Product'], $mentions[1]);

        $msgId = $msgRes->json('message.id');

        // Editing message to remove @Product reconciles mentions automatically
        $editRes = $this->actingAs($alice)->patchJson("/relay/messages/{$msgId}", [
            'body' => 'Hey @Bob updated!',
        ])->assertStatus(200);

        $this->assertCount(1, $editRes->json('message.mentions'));
        $this->assertSame('Bob', $editRes->json('message.mentions.0.label'));

        // DM message mentions persistence
        $dmId = $this->actingAs($alice)->postJson('/relay/dms', ['user_id' => $bob->id])->assertStatus(200)->json('conversation.id');
        $this->actingAs($alice)->postJson("/relay/dms/{$dmId}/messages", [
            'body' => 'Ping @Bob',
            'mentions' => [['type' => 'user', 'id' => $bob->id, 'label' => 'Bob']],
        ])->assertStatus(201)
            ->assertJsonPath('message.mentions.0.id', $bob->id);
    }

    public function test_auto_save_drafts_upsert_per_thread_and_carry_mentions_on_send(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);

        $channelId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'General',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        $dmId = $this->actingAs($alice)->postJson('/relay/dms', ['user_id' => $bob->id])->assertStatus(200)->json('conversation.id');

        // Auto-save draft for channel creates 1 row
        $first = $this->actingAs($alice)->postJson('/relay/drafts', [
            'channel_id' => $channelId,
            'body' => 'Draft v1 for @Bob',
            'mentions' => [['type' => 'user', 'id' => $bob->id, 'label' => 'Bob']],
            'auto_save' => true,
        ])->assertStatus(201);
        $draftId = $first->json('draft.id');

        // Subsequent auto_save on same channel updates existing row instead of duplicating
        $second = $this->actingAs($alice)->postJson('/relay/drafts', [
            'channel_id' => $channelId,
            'body' => "- Item 1\n- Item 2 for @Bob",
            'mentions' => [['type' => 'user', 'id' => $bob->id, 'label' => 'Bob']],
            'auto_save' => true,
        ])->assertStatus(200);
        $this->assertSame($draftId, $second->json('draft.id'));
        $this->assertSame(1, ChatDraft::where('user_id', $alice->id)->where('channel_id', $channelId)->count());

        // Auto-save on DM creates a separate draft row
        $dmDraft = $this->actingAs($alice)->postJson('/relay/drafts', [
            'conversation_id' => $dmId,
            'body' => 'DM unfinished note',
            'auto_save' => true,
        ])->assertStatus(201);
        $this->assertNotSame($draftId, $dmDraft->json('draft.id'));

        // Bootstrap exposes saved drafts with mentions
        $boot = $this->actingAs($alice)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertCount(2, $boot->json('drafts'));
        $chDraftBoot = collect($boot->json('drafts'))->firstWhere('id', $draftId);
        $this->assertSame('Bob', $chDraftBoot['mentions'][0]['label']);

        // Sending draft carries mentions into ChatMessage and deletes draft
        $sent = $this->actingAs($alice)->postJson("/relay/drafts/{$draftId}/send")
            ->assertStatus(201)
            ->assertJsonPath('message.mentions.0.label', 'Bob');

        $this->assertDatabaseMissing('chat_drafts', ['id' => $draftId]);
        $this->assertSame('Bob', ChatMessage::findOrFail($sent->json('message.id'))->mentions[0]['label']);
    }
}
