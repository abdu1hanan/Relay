<?php

namespace Abdu1hanan\Relay\Tests\Feature;

use Abdu1hanan\Relay\Models\ChatChannel;
use Abdu1hanan\Relay\Models\ChatChannelMember;
use Abdu1hanan\Relay\Models\ChatChannelRead;
use Abdu1hanan\Relay\Models\ChatMessage;
use Abdu1hanan\Relay\Models\ChatMessageReaction;
use Abdu1hanan\Relay\Models\ChatMessageReminder;
use Abdu1hanan\Relay\Models\ChatSavedMessage;
use Abdu1hanan\Relay\Models\ChatThreadSubscription;
use Abdu1hanan\Relay\Tests\TestCase;

class Phase9CodeChannelAppsAndDeleteTest extends TestCase
{
    public function test_create_code_channel_from_message_seeds_context_links_origin_and_enforces_rbac(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);
        $outsider = $this->createUser(['name' => 'Outsider']);

        $originChannelId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Core Engineering',
            'visibility' => 'private',
            'post_policy' => 'all_members',
            'permissions' => [
                ['target_type' => 'user', 'target_id' => $bob->id, 'can_view' => true, 'can_post' => true],
            ],
        ])->assertStatus(201)->json('channel.id');

        $sourceMessageId = $this->actingAs($alice)->postJson("/relay/channels/{$originChannelId}/messages", [
            'body' => "return DB::transaction(fn () => \$item->save());",
        ])->assertStatus(201)->json('message.id');

        // Outsider who cannot view private origin channel gets 403
        $this->actingAs($outsider)->postJson("/relay/messages/{$sourceMessageId}/code-channel", [
            'name' => 'stolen-code',
        ])->assertStatus(403);

        // Authorized member creates a code channel from the message
        $res = $this->actingAs($bob)->postJson("/relay/messages/{$sourceMessageId}/code-channel", [
            'name' => 'Code Review Auth',
            'visibility' => 'private',
            'language' => 'php',
            'note' => 'Inspect transaction isolation here.',
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('channel.name', 'Code Review Auth')
            ->assertJsonPath('channel.slug', 'code-review-auth')
            ->assertJsonPath('channel.visibility', 'private')
            ->assertJsonPath('message.forwarded_from_message_id', $sourceMessageId)
            ->assertJsonPath('message.forward_metadata.kind', 'code_channel')
            ->assertJsonPath('message.forward_metadata.original_message_id', $sourceMessageId)
            ->assertJsonPath('message.forward_metadata.language', 'php');

        $newChannelId = (int) $res->json('channel.id');
        $seededBody = (string) $res->json('message.body');
        $originUrl = (string) $res->json('message.forward_metadata.origin_url');

        $this->assertStringContainsString('```php', $seededBody);
        $this->assertStringContainsString('DB::transaction', $seededBody);
        $this->assertStringContainsString("channel={$originChannelId}&message={$sourceMessageId}", $originUrl);

        $this->assertTrue(
            ChatChannelMember::query()
                ->where('channel_id', $newChannelId)
                ->where('user_id', $bob->id)
                ->where('role', 'owner')
                ->exists()
        );

        // Creating a second code channel with same name produces a unique slug
        $res2 = $this->actingAs($bob)->postJson("/relay/messages/{$sourceMessageId}/code-channel", [
            'name' => 'Code Review Auth',
            'visibility' => 'public',
        ])->assertStatus(201);
        $this->assertSame('code-review-auth-2', $res2->json('channel.slug'));

        // Policy callback denying non-admin code-channel creation returns 403
        config(['relay.code_channels.can_create' => fn ($user) => (bool) $user->is_admin]);
        $this->actingAs($bob)->postJson("/relay/messages/{$sourceMessageId}/code-channel", [
            'name' => 'Blocked By Policy',
        ])->assertStatus(403);
        $this->actingAs($alice)->postJson("/relay/messages/{$sourceMessageId}/code-channel", [
            'name' => 'Admin Code Room',
        ])->assertStatus(201);
        $this->assertSame(4, ChatChannel::query()->count());
    }

    public function test_workspace_app_actions_empty_state_execution_and_rbac(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);
        $outsider = $this->createUser(['name' => 'Outsider']);

        $dmId = $this->actingAs($alice)->postJson('/relay/dms', ['user_id' => $bob->id])->assertStatus(200)->json('conversation.id');
        $msgId = $this->actingAs($alice)->postJson("/relay/dms/{$dmId}/messages", [
            'body' => 'Deploy failing on build #42',
        ])->assertStatus(201)->json('message.id');

        // Unconfigured empty state
        $this->actingAs($alice)->getJson('/relay/apps/actions')
            ->assertStatus(200)
            ->assertExactJson(['actions' => []]);
        $this->actingAs($alice)->getJson('/relay/bootstrap')
            ->assertStatus(200)
            ->assertJsonPath('app_actions', []);
        $this->actingAs($alice)->postJson("/relay/messages/{$msgId}/apps/nonexistent")
            ->assertStatus(404);

        // Register extensible workspace app shortcuts
        $captured = [];
        config([
            'relay.apps.actions' => [
                [
                    'id' => 'create-github-issue',
                    'app_name' => 'GitHub',
                    'label' => 'Create Issue',
                    'description' => 'Open a GitHub issue linked to this message',
                    'requires_input' => true,
                    'input_placeholder' => 'Issue title override...',
                    'handler' => function ($user, ChatMessage $message, array $action, array $payload) use (&$captured) {
                        $captured[] = [
                            'user_id' => $user->id,
                            'message_id' => $message->id,
                            'action_id' => $action['id'],
                            'input' => $payload['input'] ?? null,
                        ];

                        return [
                            'status' => 'created',
                            'summary' => 'Created GitHub issue: ' . ($payload['input'] ?: $message->body),
                        ];
                    },
                ],
                [
                    'id' => 'admin-audit-sync',
                    'app_name' => 'Compliance',
                    'label' => 'Archive to Audit',
                    'can_use' => fn ($user) => (bool) $user->is_admin,
                ],
            ],
        ]);

        // Bob sees only GitHub action; Alice sees both
        $bobActions = $this->actingAs($bob)->getJson('/relay/apps/actions')->assertStatus(200)->json('actions');
        $this->assertCount(1, $bobActions);
        $this->assertSame('create-github-issue', $bobActions[0]['id']);

        $aliceActions = $this->actingAs($alice)->getJson('/relay/apps/actions')->assertStatus(200)->json('actions');
        $this->assertCount(2, $aliceActions);

        // Bob executes allowed action
        $this->actingAs($bob)->postJson("/relay/messages/{$msgId}/apps/create-github-issue", [
            'input' => 'Fix build #42 timeout',
        ])->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('action.app_name', 'GitHub')
            ->assertJsonPath('result.summary', 'Created GitHub issue: Fix build #42 timeout');

        $this->assertCount(1, $captured);
        $this->assertSame($bob->id, $captured[0]['user_id']);
        $this->assertSame($msgId, $captured[0]['message_id']);

        // Bob denied admin-only shortcut; outsider denied DM message access
        $this->actingAs($bob)->postJson("/relay/messages/{$msgId}/apps/admin-audit-sync")->assertStatus(404);
        $this->actingAs($outsider)->postJson("/relay/messages/{$msgId}/apps/create-github-issue")->assertStatus(403);
    }

    public function test_transactional_delete_cleans_up_pins_bookmarks_reminders_subscriptions_replies_and_unread_anchors(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);
        $carol = $this->createUser(['name' => 'Carol']);

        $channelId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Incidents',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        $this->actingAs($bob)->postJson("/relay/channels/{$channelId}/join")->assertStatus(200);
        $this->actingAs($carol)->postJson("/relay/channels/{$channelId}/join")->assertStatus(200);

        $parentId = $this->actingAs($bob)->postJson("/relay/channels/{$channelId}/messages", [
            'body' => 'Parent incident alert',
        ])->assertStatus(201)->json('message.id');

        // Add child reply, reaction, pin, bookmark, reminder, thread subscription, and unread anchor
        $reply1Id = $this->actingAs($carol)->postJson("/relay/messages/{$parentId}/replies", [
            'body' => 'Reply one',
        ])->assertStatus(201)->json('reply.id');
        $reply2Id = $this->actingAs($alice)->postJson("/relay/messages/{$parentId}/replies", [
            'body' => 'Reply two',
        ])->assertStatus(201)->json('reply.id');

        $this->actingAs($bob)->postJson("/relay/messages/{$parentId}/pin")->assertStatus(200);
        $this->actingAs($carol)->postJson("/relay/messages/{$parentId}/save")->assertStatus(200);
        $this->actingAs($carol)->postJson("/relay/messages/{$parentId}/reactions", ['emoji' => '👍'])->assertStatus(200);
        $this->actingAs($carol)->postJson("/relay/messages/{$parentId}/reminders", [
            'remind_at' => now()->addHour()->toIso8601String(),
        ])->assertStatus(201);
        $this->actingAs($carol)->postJson("/relay/messages/{$parentId}/thread-subscription")->assertStatus(200);
        $this->actingAs($carol)->postJson("/relay/messages/{$parentId}/unread")->assertStatus(200);

        // Non-owner non-admin Carol cannot delete Bob's message or Alice's reply
        $this->actingAs($carol)->deleteJson("/relay/messages/{$parentId}")->assertStatus(403);
        $this->actingAs($carol)->deleteJson("/relay/messages/{$reply2Id}")->assertStatus(403);

        // Carol deletes her own reply first and gets updated parent summary
        $this->actingAs($carol)->deleteJson("/relay/messages/{$reply1Id}")
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('parent_id', $parentId)
            ->assertJsonPath('parent_summary.reply_count', 1);
        $this->assertSoftDeleted('chat_messages', ['id' => $reply1Id]);

        // Bob deletes the parent message -> cascades cleanup cleanly
        $delParent = $this->actingAs($bob)->deleteJson("/relay/messages/{$parentId}")
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('id', $parentId);

        $deletedIds = $delParent->json('deleted_ids');
        $this->assertContains($parentId, $deletedIds);
        $this->assertContains($reply2Id, $deletedIds);

        $this->assertSoftDeleted('chat_messages', ['id' => $parentId]);
        $this->assertSoftDeleted('chat_messages', ['id' => $reply2Id]);

        $this->assertSame(0, ChatSavedMessage::query()->where('message_id', $parentId)->count());
        $this->assertSame(0, ChatMessageReminder::query()->where('message_id', $parentId)->count());
        $this->assertSame(0, ChatThreadSubscription::query()->where('message_id', $parentId)->count());
        $this->assertSame(0, ChatMessageReaction::query()->where('message_id', $parentId)->count());
        $this->assertNull(
            ChatChannelRead::query()
                ->where('channel_id', $channelId)
                ->where('user_id', $carol->id)
                ->value('unread_from_message_id')
        );
        $this->assertSame([], $this->actingAs($carol)->getJson("/relay/channels/{$channelId}/pins")->assertStatus(200)->json('pins'));
        $this->assertSame([], $this->actingAs($carol)->getJson('/relay/saved')->assertStatus(200)->json('saved'));
        $this->actingAs($carol)->getJson('/relay/bootstrap')
            ->assertStatus(200)
            ->assertJsonPath('saved_message_ids', [])
            ->assertJsonPath('reminders', [])
            ->assertJsonPath('due_reminders', []);
    }
}
