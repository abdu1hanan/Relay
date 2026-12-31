<?php

namespace Abdu1hanan\Relay\Tests\Feature;

use Abdu1hanan\Relay\Events\MessageReactionUpdated;
use Abdu1hanan\Relay\Models\ChatChannel;
use Abdu1hanan\Relay\Models\ChatMessage;
use Abdu1hanan\Relay\Tests\TestCase;
use Illuminate\Support\Facades\Event;

class ReactionsAndActionsTest extends TestCase
{
    public function test_toggle_reactions_multi_user_counts_and_toggle_off(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);
        $charlie = $this->createUser(['name' => 'Charlie']);

        $channelId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'General',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        $this->actingAs($bob)->postJson("/relay/channels/{$channelId}/join")->assertStatus(200);
        $this->actingAs($charlie)->postJson("/relay/channels/{$channelId}/join")->assertStatus(200);

        $msgId = $this->actingAs($alice)->postJson("/relay/channels/{$channelId}/messages", [
            'body' => 'Shipped reaction test!',
        ])->assertStatus(201)->assertJsonPath('message.reactions', [])->json('message.id');

        // Alice adds 👍
        $res1 = $this->actingAs($alice)->postJson("/relay/messages/{$msgId}/reactions", [
            'emoji' => '👍',
        ])->assertStatus(200)
            ->assertJsonPath('added', true)
            ->assertJsonCount(1, 'reactions')
            ->assertJsonPath('reactions.0.emoji', '👍')
            ->assertJsonPath('reactions.0.count', 1)
            ->assertJsonPath('reactions.0.reacted', true);
        $this->assertSame([$alice->id], $res1->json('reactions.0.user_ids'));

        // Bob also adds 👍 -> count becomes 2; Charlie adds 🔥 -> second pill
        $this->actingAs($bob)->postJson("/relay/messages/{$msgId}/reactions", [
            'emoji' => '👍',
        ])->assertStatus(200)
            ->assertJsonPath('reactions.0.count', 2)
            ->assertJsonPath('reactions.0.reacted', true);

        $this->actingAs($charlie)->postJson("/relay/messages/{$msgId}/reactions", [
            'emoji' => '🔥',
        ])->assertStatus(200)
            ->assertJsonCount(2, 'reactions')
            ->assertJsonPath('reactions.0.emoji', '👍')
            ->assertJsonPath('reactions.0.count', 2)
            ->assertJsonPath('reactions.0.reacted', false)
            ->assertJsonPath('reactions.1.emoji', '🔥')
            ->assertJsonPath('reactions.1.count', 1)
            ->assertJsonPath('reactions.1.reacted', true);

        // Channel messages feed includes aggregated reactions with viewer-specific 'reacted'
        $aliceFeed = $this->actingAs($alice)->getJson("/relay/channels/{$channelId}/messages")->assertStatus(200);
        $this->assertTrue($aliceFeed->json('messages.0.reactions.0.reacted'));
        $this->assertFalse($aliceFeed->json('messages.0.reactions.1.reacted'));

        // Bob toggles 👍 off -> count drops to 1; Alice toggles 👍 off -> 👍 pill removed
        $this->actingAs($bob)->postJson("/relay/messages/{$msgId}/reactions", [
            'emoji' => '👍',
        ])->assertStatus(200)
            ->assertJsonPath('added', false)
            ->assertJsonPath('reactions.0.count', 1)
            ->assertJsonPath('reactions.0.reacted', false);

        $this->actingAs($alice)->postJson("/relay/messages/{$msgId}/reactions", [
            'emoji' => '👍',
        ])->assertStatus(200)
            ->assertJsonPath('added', false)
            ->assertJsonCount(1, 'reactions')
            ->assertJsonPath('reactions.0.emoji', '🔥');

        // Charlie toggles 🔥 off -> empty reactions
        $this->actingAs($charlie)->postJson("/relay/messages/{$msgId}/reactions", [
            'emoji' => '🔥',
        ])->assertStatus(200)
            ->assertJsonPath('reactions', []);
    }

    public function test_reaction_access_control_validation_and_broadcast_payload(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);
        $outsider = $this->createUser(['name' => 'Outsider']);

        $dmId = $this->actingAs($alice)->postJson('/relay/dms', ['user_id' => $bob->id])->assertStatus(200)->json('conversation.id');
        $dmMsgId = $this->actingAs($alice)->postJson("/relay/dms/{$dmId}/messages", [
            'body' => 'Private DM message',
        ])->assertStatus(201)->json('message.id');

        // Outsider blocked from reacting in DM
        $this->actingAs($outsider)->postJson("/relay/messages/{$dmMsgId}/reactions", [
            'emoji' => '👍',
        ])->assertStatus(403);

        // Invalid / empty / HTML emoji rejected
        $this->actingAs($bob)->postJson("/relay/messages/{$dmMsgId}/reactions", [
            'emoji' => '<b></b>',
        ])->assertStatus(422);

        // Broadcast event carries viewer-neutral aggregated reactions (reacted: false)
        config(['relay.broadcasting.enabled' => true]);
        Event::fake([MessageReactionUpdated::class]);

        $this->actingAs($bob)->postJson("/relay/messages/{$dmMsgId}/reactions", [
            'emoji' => '🎉',
        ])->assertStatus(200)
            ->assertJsonPath('reactions.0.reacted', true);

        Event::assertDispatched(MessageReactionUpdated::class, function (MessageReactionUpdated $event) use ($dmMsgId, $bob) {
            $payload = $event->broadcastWith();
            return $payload['message_id'] === $dmMsgId
                && $payload['reactions'][0]['emoji'] === '🎉'
                && $payload['reactions'][0]['count'] === 1
                && $payload['reactions'][0]['user_ids'] === [$bob->id]
                && $payload['reactions'][0]['reacted'] === false;
        });

        // Archived channel blocks reactions
        $chId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Temp',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        $chMsgId = ChatMessage::create([
            'channel_id' => $chId,
            'sender_id' => $alice->id,
            'body' => 'Before archive',
        ])->id;
        ChatChannel::where('id', $chId)->update(['is_archived' => true]);

        $this->actingAs($alice)->postJson("/relay/messages/{$chMsgId}/reactions", [
            'emoji' => '👍',
        ])->assertStatus(422);
    }
}
