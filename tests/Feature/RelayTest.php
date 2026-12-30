<?php

namespace Abdu1hanan\Relay\Tests\Feature;

use Abdu1hanan\Relay\Models\ChatChannel;
use Abdu1hanan\Relay\Models\ChatChannelPermission;
use Abdu1hanan\Relay\Models\ChatConversation;
use Abdu1hanan\Relay\Tests\TestCase;

class RelayTest extends TestCase
{
    public function test_users_without_relay_access_receive_403(): void
    {
        $blocked = $this->createUser(['can_use_relay' => false]);

        $this->actingAs($blocked)
            ->get('/relay')
            ->assertStatus(403);
    }

    public function test_authorized_user_can_load_relay_index(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)
            ->get('/relay')
            ->assertStatus(200)
            ->assertSee('Relay');
    }

    public function test_private_channel_enforces_role_department_and_user_permissions(): void
    {
        $admin = $this->createUser(['is_admin' => true, 'role_id' => 99, 'department_id' => 99]);
        $deptUser = $this->createUser(['role_id' => 2, 'department_id' => 10]);
        $roleUser = $this->createUser(['role_id' => 5, 'department_id' => 20]);
        $directUser = $this->createUser(['role_id' => 2, 'department_id' => 20]);
        $outsider = $this->createUser(['role_id' => 2, 'department_id' => 20]);

        $channel = ChatChannel::create([
            'name' => 'Engineering',
            'slug' => 'engineering',
            'visibility' => 'private',
            'post_policy' => 'all_members',
            'created_by' => $admin->id,
        ]);

        ChatChannelPermission::create([
            'channel_id' => $channel->id,
            'target_type' => 'department',
            'target_id' => 10,
            'can_view' => true,
            'can_post' => true,
        ]);

        ChatChannelPermission::create([
            'channel_id' => $channel->id,
            'target_type' => 'role',
            'target_id' => 5,
            'can_view' => true,
            'can_post' => true,
        ]);

        ChatChannelPermission::create([
            'channel_id' => $channel->id,
            'target_type' => 'user',
            'target_id' => $directUser->id,
            'can_view' => true,
            'can_post' => true,
        ]);

        $this->actingAs($outsider)->getJson("/relay/channels/{$channel->id}/messages")->assertStatus(403);
        $this->actingAs($deptUser)->getJson("/relay/channels/{$channel->id}/messages")->assertStatus(200);
        $this->actingAs($roleUser)->getJson("/relay/channels/{$channel->id}/messages")->assertStatus(200);
        $this->actingAs($directUser)->getJson("/relay/channels/{$channel->id}/messages")->assertStatus(200);
        $this->actingAs($admin)->getJson("/relay/channels/{$channel->id}/messages")->assertStatus(200);
    }

    public function test_admins_only_channel_blocks_member_posts(): void
    {
        $admin = $this->createUser(['is_admin' => true]);
        $member = $this->createUser(['is_admin' => false]);

        $channel = ChatChannel::create([
            'name' => 'Announcements',
            'slug' => 'announcements',
            'visibility' => 'public',
            'post_policy' => 'admins_only',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($member)
            ->postJson("/relay/channels/{$channel->id}/messages", ['body' => 'Hello'])
            ->assertStatus(403);

        $this->actingAs($admin)
            ->postJson("/relay/channels/{$channel->id}/messages", ['body' => 'Welcome!'])
            ->assertStatus(201)
            ->assertJsonPath('message.body', 'Welcome!');
    }

    public function test_dm_creation_is_canonical_and_isolated_from_third_parties(): void
    {
        $alice = $this->createUser();
        $bob = $this->createUser();
        $charlie = $this->createUser();

        $res1 = $this->actingAs($bob)
            ->postJson('/relay/dms', ['user_id' => $alice->id])
            ->assertStatus(200);

        $res2 = $this->actingAs($alice)
            ->postJson('/relay/dms', ['user_id' => $bob->id])
            ->assertStatus(200);

        $convId = $res1->json('conversation.id');
        $this->assertSame($convId, $res2->json('conversation.id'));
        $this->assertSame(1, ChatConversation::count());

        $this->actingAs($alice)
            ->postJson("/relay/dms/{$convId}/messages", ['body' => 'Hi Bob'])
            ->assertStatus(201);

        $this->actingAs($bob)
            ->getJson("/relay/dms/{$convId}/messages")
            ->assertStatus(200)
            ->assertJsonCount(1, 'messages');

        $this->actingAs($charlie)
            ->getJson("/relay/dms/{$convId}/messages")
            ->assertStatus(403);

        $this->actingAs($charlie)
            ->postJson("/relay/dms/{$convId}/messages", ['body' => 'Snooping'])
            ->assertStatus(403);
    }

    public function test_only_admins_can_create_channels(): void
    {
        $member = $this->createUser(['is_admin' => false]);
        $admin = $this->createUser(['is_admin' => true]);

        $this->actingAs($member)
            ->postJson('/relay/admin/channels', [
                'name' => 'General',
                'visibility' => 'public',
                'post_policy' => 'all_members',
            ])
            ->assertStatus(403);

        $this->actingAs($admin)
            ->postJson('/relay/admin/channels', [
                'name' => 'General',
                'visibility' => 'public',
                'post_policy' => 'all_members',
            ])
            ->assertStatus(201)
            ->assertJsonPath('channel.slug', 'general');
    }
}
