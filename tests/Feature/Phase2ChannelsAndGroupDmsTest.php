<?php

namespace Abdu1hanan\Relay\Tests\Feature;

use Abdu1hanan\Relay\Models\ChatChannel;
use Abdu1hanan\Relay\Models\ChatChannelMember;
use Abdu1hanan\Relay\Models\ChatChannelPermission;
use Abdu1hanan\Relay\Models\ChatConversation;
use Abdu1hanan\Relay\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class Phase2ChannelsAndGroupDmsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        config()->set('relay.department_model', TestDepartment::class);
    }

    public function test_browse_channels_enforces_public_and_private_permissions(): void
    {
        $admin = $this->createUser(['is_admin' => true, 'department_id' => 99, 'role_id' => 99]);
        $hrDept = TestDepartment::create(['name' => 'HR']);
        $engDept = TestDepartment::create(['name' => 'Engineering']);

        $hrUser = $this->createUser(['department_id' => $hrDept->id, 'role_id' => 1]);
        $engUser = $this->createUser(['department_id' => $engDept->id, 'role_id' => 1]);

        $publicRes = $this->actingAs($admin)->postJson('/relay/admin/channels', [
            'name' => 'Watercooler',
            'description' => 'Casual chat',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201);
        $publicId = $publicRes->json('channel.id');

        $hrRes = $this->actingAs($admin)->postJson('/relay/admin/channels', [
            'name' => 'HR Private',
            'visibility' => 'private',
            'post_policy' => 'all_members',
            'permissions' => [
                ['target_type' => 'department', 'target_id' => $hrDept->id, 'can_view' => true, 'can_post' => true],
            ],
        ])->assertStatus(201);
        $hrChannelId = $hrRes->json('channel.id');

        $execRes = $this->actingAs($admin)->postJson('/relay/admin/channels', [
            'name' => 'Exec Only',
            'visibility' => 'private',
            'post_policy' => 'admins_only',
            'permissions' => [
                ['target_type' => 'role', 'target_id' => 99, 'can_view' => true, 'can_post' => true],
            ],
        ])->assertStatus(201);
        $execChannelId = $execRes->json('channel.id');

        // Engineering user sees only public channel in browse, not HR Private or Exec Only
        $engBrowse = $this->actingAs($engUser)->getJson('/relay/channels/browse')->assertStatus(200);
        $engIds = collect($engBrowse->json('channels'))->pluck('id')->all();
        $this->assertSame([$publicId], $engIds);
        $this->assertFalse($engBrowse->json('channels.0.is_member'));
        $this->assertTrue($engBrowse->json('channels.0.can_join'));

        // Engineering user cannot join HR Private or Exec Only
        $this->actingAs($engUser)->postJson("/relay/channels/{$hrChannelId}/join")->assertStatus(403);
        $this->actingAs($engUser)->postJson("/relay/channels/{$execChannelId}/join")->assertStatus(403);

        // HR user sees Watercooler and HR Private, but not Exec Only
        $hrBrowse = $this->actingAs($hrUser)->getJson('/relay/channels/browse')->assertStatus(200);
        $hrIds = collect($hrBrowse->json('channels'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$publicId, $hrChannelId], $hrIds);
    }

    public function test_channel_join_and_leave_reflect_immediately_in_sidebar_and_enforce_posting(): void
    {
        $admin = $this->createUser(['is_admin' => true]);
        $member = $this->createUser(['is_admin' => false]);

        $res = $this->actingAs($admin)->postJson('/relay/admin/channels', [
            'name' => 'Launch',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201);

        $channelId = $res->json('channel.id');

        // Not in member's sidebar yet
        $bootBefore = $this->actingAs($member)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertEmpty($bootBefore->json('channels'));

        // Unjoined member cannot post to explicit-membership channel until joining
        $this->actingAs($member)
            ->postJson("/relay/channels/{$channelId}/messages", ['body' => 'Before join'])
            ->assertStatus(403);

        // Join channel
        $this->actingAs($member)
            ->postJson("/relay/channels/{$channelId}/join")
            ->assertStatus(200)
            ->assertJsonPath('channel.is_member', true)
            ->assertJsonPath('channel.member_role', 'member')
            ->assertJsonPath('channel.member_count', 2)
            ->assertJsonPath('channel.can_leave', true);

        // Immediately reflected in sidebar
        $bootJoined = $this->actingAs($member)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertCount(1, $bootJoined->json('channels'));
        $this->assertSame($channelId, $bootJoined->json('channels.0.id'));

        // Member can now post
        $this->actingAs($member)
            ->postJson("/relay/channels/{$channelId}/messages", ['body' => 'Hello team!'])
            ->assertStatus(201);

        // Leave channel
        $this->actingAs($member)
            ->postJson("/relay/channels/{$channelId}/leave")
            ->assertStatus(200)
            ->assertJsonPath('ok', true);

        // Immediately removed from sidebar and blocked from reading/posting until rejoin
        $bootAfterLeave = $this->actingAs($member)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertEmpty($bootAfterLeave->json('channels'));

        $this->actingAs($member)->getJson("/relay/channels/{$channelId}/messages")->assertStatus(403);
        $this->actingAs($member)->postJson("/relay/channels/{$channelId}/messages", ['body' => 'After leave'])->assertStatus(403);

        // Leaving again when not a member returns 422
        $this->actingAs($member)->postJson("/relay/channels/{$channelId}/leave")->assertStatus(422);

        // Archived channel cannot be joined
        $this->actingAs($admin)->postJson("/relay/admin/channels/{$channelId}/archive")->assertStatus(200);
        $this->actingAs($member)->postJson("/relay/channels/{$channelId}/join")->assertStatus(422);
    }

    public function test_last_admin_owner_guard_blocks_leave_until_another_admin_is_promoted(): void
    {
        $owner = $this->createUser(['name' => 'Owner', 'is_admin' => true]);
        $member = $this->createUser(['name' => 'Member', 'is_admin' => false]);

        $res = $this->actingAs($owner)->postJson('/relay/admin/channels', [
            'name' => 'Ops',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201);

        $channelId = $res->json('channel.id');

        // Member joins
        $this->actingAs($member)->postJson("/relay/channels/{$channelId}/join")->assertStatus(200);

        // Owner is the sole owner/admin -> leave is blocked with 422
        $this->actingAs($owner)
            ->postJson("/relay/channels/{$channelId}/leave")
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'You are the last owner/admin of this channel. Promote another member to admin before leaving.']);

        // Bootstrap reflects can_leave = false for owner
        $bootOwner = $this->actingAs($owner)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertFalse($bootOwner->json('channels.0.can_leave'));
        $this->assertNotNull($bootOwner->json('channels.0.leave_blocked_reason'));

        // Non-manager member cannot promote anyone
        $this->actingAs($member)
            ->postJson("/relay/channels/{$channelId}/members/{$member->id}/role", ['role' => 'admin'])
            ->assertStatus(403);

        // Owner cannot demote themselves while sole admin/owner
        $this->actingAs($owner)
            ->postJson("/relay/channels/{$channelId}/members/{$owner->id}/role", ['role' => 'member'])
            ->assertStatus(422);

        // Owner promotes member to admin
        $this->actingAs($owner)
            ->postJson("/relay/channels/{$channelId}/members/{$member->id}/role", ['role' => 'admin'])
            ->assertStatus(200)
            ->assertJsonPath('channel.can_leave', true);

        // Members endpoint returns ordered active members with roles
        $this->actingAs($member)
            ->getJson("/relay/channels/{$channelId}/members")
            ->assertStatus(200)
            ->assertJsonPath('can_manage_roles', true)
            ->assertJsonCount(2, 'members');

        // Now original owner can leave cleanly
        $this->actingAs($owner)
            ->postJson("/relay/channels/{$channelId}/leave")
            ->assertStatus(200);

        // Remaining admin is now the last admin and cannot leave
        $this->actingAs($member)
            ->postJson("/relay/channels/{$channelId}/leave")
            ->assertStatus(422);
    }

    public function test_legacy_hr_department_channel_remains_backwards_compatible(): void
    {
        $hrDept = TestDepartment::create(['name' => 'HR']);
        $admin = $this->createUser(['is_admin' => true, 'department_id' => 99]);
        $hrOne = $this->createUser(['department_id' => $hrDept->id]);
        $hrTwo = $this->createUser(['department_id' => $hrDept->id]);
        $outsider = $this->createUser(['department_id' => 50]);

        // Simulate legacy channel created without chat_channel_members rows
        $hrChannel = ChatChannel::create([
            'name' => 'HR Department',
            'slug' => 'hr-department',
            'visibility' => 'private',
            'post_policy' => 'all_members',
            'created_by' => $admin->id,
        ]);

        ChatChannelPermission::create([
            'channel_id' => $hrChannel->id,
            'target_type' => 'department',
            'target_id' => $hrDept->id,
            'can_view' => true,
            'can_post' => true,
        ]);

        // Both HR users see it in sidebar and can post without explicit join
        $this->actingAs($hrOne)->getJson('/relay/bootstrap')->assertStatus(200)->assertJsonCount(1, 'channels');
        $this->actingAs($hrTwo)->getJson('/relay/bootstrap')->assertStatus(200)->assertJsonCount(1, 'channels');
        $this->actingAs($hrOne)->postJson("/relay/channels/{$hrChannel->id}/messages", ['body' => 'HR memo'])->assertStatus(201);

        // Outsider still blocked
        $this->actingAs($outsider)->getJson('/relay/bootstrap')->assertStatus(200)->assertJsonCount(0, 'channels');
        $this->actingAs($outsider)->getJson("/relay/channels/{$hrChannel->id}/messages")->assertStatus(403);

        // If hrOne leaves, hrOne loses it from sidebar while hrTwo keeps it
        $this->actingAs($hrOne)->postJson("/relay/channels/{$hrChannel->id}/leave")->assertStatus(200);
        $this->actingAs($hrOne)->getJson('/relay/bootstrap')->assertStatus(200)->assertJsonCount(0, 'channels');
        $this->actingAs($hrTwo)->getJson('/relay/bootstrap')->assertStatus(200)->assertJsonCount(1, 'channels');
    }

    public function test_group_dm_deduplication_naming_and_unread_state(): void
    {
        $alice = $this->createUser(['name' => 'Alice']);
        $bob = $this->createUser(['name' => 'Bob']);
        $charlie = $this->createUser(['name' => 'Charlie']);
        $dave = $this->createUser(['name' => 'Dave']);

        // 1. Create unnamed group DM [Alice, Bob, Charlie]
        $res1 = $this->actingAs($alice)
            ->postJson('/relay/dms', [
                'user_ids' => [$bob->id, $charlie->id],
            ])
            ->assertStatus(200)
            ->assertJsonPath('deduplicated', false)
            ->assertJsonPath('conversation.is_group', true)
            ->assertJsonPath('conversation.participant_count', 3)
            ->assertJsonPath('conversation.display_name', 'Bob, Charlie');

        $convId = $res1->json('conversation.id');

        // 2. Different initiator and reversed order resolves to the exact same thread
        $res2 = $this->actingAs($charlie)
            ->postJson('/relay/dms', [
                'user_ids' => [$alice->id, $bob->id, $bob->id, $charlie->id],
            ])
            ->assertStatus(200)
            ->assertJsonPath('deduplicated', true)
            ->assertJsonPath('conversation.id', $convId);

        $this->assertSame(1, ChatConversation::count());

        // 3. Different participant set [Alice, Bob, Charlie, Dave] creates a distinct group DM
        $res3 = $this->actingAs($alice)
            ->postJson('/relay/dms', [
                'user_ids' => [$bob->id, $charlie->id, $dave->id],
                'name' => 'Core Squad',
            ])
            ->assertStatus(200)
            ->assertJsonPath('deduplicated', false)
            ->assertJsonPath('conversation.display_name', 'Core Squad')
            ->assertJsonPath('conversation.participant_count', 4);

        $this->assertNotSame($convId, $res3->json('conversation.id'));
        $this->assertSame(2, ChatConversation::count());

        // 4. Unread state per recipient in group DM
        $this->actingAs($alice)
            ->postJson("/relay/dms/{$convId}/messages", ['body' => 'Status check!'])
            ->assertStatus(201);

        $aliceBoot = $this->actingAs($alice)->getJson('/relay/bootstrap')->assertStatus(200);
        $aliceConv = collect($aliceBoot->json('conversations'))->firstWhere('id', $convId);
        $this->assertSame(0, $aliceConv['unread_count']);

        $bobBoot = $this->actingAs($bob)->getJson('/relay/bootstrap')->assertStatus(200);
        $bobConv = collect($bobBoot->json('conversations'))->firstWhere('id', $convId);
        $this->assertSame(1, $bobConv['unread_count']);

        // Bob reads messages -> Bob unread becomes 0, Charlie still 1
        $this->actingAs($bob)->getJson("/relay/dms/{$convId}/messages")->assertStatus(200);
        $bobBootAfter = $this->actingAs($bob)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertSame(0, collect($bobBootAfter->json('conversations'))->firstWhere('id', $convId)['unread_count']);

        $charlieBoot = $this->actingAs($charlie)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertSame(1, collect($charlieBoot->json('conversations'))->firstWhere('id', $convId)['unread_count']);
    }

    public function test_department_composer_creates_deduplicated_group_and_enforces_authorization(): void
    {
        $hrDept = TestDepartment::create(['name' => 'HR']);
        $soloDept = TestDepartment::create(['name' => 'Legal']);
        $emptyDept = TestDepartment::create(['name' => 'Empty']);

        $alice = $this->createUser(['name' => 'Alice', 'department_id' => $hrDept->id]);
        $bob = $this->createUser(['name' => 'Bob', 'department_id' => $hrDept->id]);
        $carol = $this->createUser(['name' => 'Carol', 'department_id' => $hrDept->id]);
        $blockedHr = $this->createUser(['name' => 'Blocked', 'department_id' => $hrDept->id, 'can_use_relay' => false]);
        $soloUser = $this->createUser(['name' => 'Solo', 'department_id' => $soloDept->id]);

        // Non-admin user receives departments list with eligible member counts (excluding blocked users)
        $boot = $this->actingAs($alice)->getJson('/relay/bootstrap')->assertStatus(200);
        $hrEntry = collect($boot->json('departments'))->firstWhere('id', $hrDept->id);
        $this->assertNotNull($hrEntry);
        $this->assertSame(3, $hrEntry['member_count']);
        $this->assertSame(2, $hrEntry['other_member_count']);

        // Starting conversation with HR department creates group with Alice, Bob, Carol (excludes Blocked)
        $deptRes = $this->actingAs($alice)
            ->postJson('/relay/dms', ['department_id' => $hrDept->id])
            ->assertStatus(200)
            ->assertJsonPath('deduplicated', false)
            ->assertJsonPath('conversation.is_group', true)
            ->assertJsonPath('conversation.display_name', 'HR')
            ->assertJsonPath('conversation.participant_count', 3);

        $convId = $deptRes->json('conversation.id');
        $this->assertFalse(ChatConversation::findOrFail($convId)->includesUser($blockedHr->id));

        // Calling again with same department_id OR same explicit user_ids resolves to the same thread
        $this->actingAs($alice)
            ->postJson('/relay/dms', ['department_id' => $hrDept->id])
            ->assertStatus(200)
            ->assertJsonPath('deduplicated', true)
            ->assertJsonPath('conversation.id', $convId);

        $this->actingAs($alice)
            ->postJson('/relay/dms', ['user_ids' => [$bob->id, $carol->id]])
            ->assertStatus(200)
            ->assertJsonPath('deduplicated', true)
            ->assertJsonPath('conversation.id', $convId);

        // Starting conversation with blocked user explicitly is rejected
        $this->actingAs($alice)
            ->postJson('/relay/dms', ['user_ids' => [$bob->id, $blockedHr->id]])
            ->assertStatus(422);

        // Solo or empty department returns 422
        $this->actingAs($soloUser)
            ->postJson('/relay/dms', ['department_id' => $soloDept->id])
            ->assertStatus(422);

        $this->actingAs($alice)
            ->postJson('/relay/dms', ['department_id' => $emptyDept->id])
            ->assertStatus(422);

        // Unknown department returns 404
        $this->actingAs($alice)
            ->postJson('/relay/dms', ['department_id' => 99999])
            ->assertStatus(404);
    }
}

class TestDepartment extends Model
{
    protected $table = 'departments';

    protected $fillable = ['name'];
}
