<?php

use BeetleOps\Relay\Models\ChatChannel;
use BeetleOps\Relay\Models\ChatConversation;
use BeetleOps\Relay\Services\ChatAccessResolver;
use BeetleOps\Relay\Services\ChatService;
use Illuminate\Support\Facades\Broadcast;

$prefix = (string) config('relay.broadcasting.channel_prefix', 'relay');

Broadcast::channel("{$prefix}.channel.{channelId}", function ($user, int $channelId) {
    $channel = ChatChannel::query()->with('permissions')->find($channelId);

    if (! $channel) {
        return false;
    }

    return app(ChatService::class)->canViewChannel($user, $channel);
});

Broadcast::channel("{$prefix}.dm.{conversationId}", function ($user, int $conversationId) {
    if (! app(ChatAccessResolver::class)->canAccess($user)) {
        return false;
    }

    $conversation = ChatConversation::query()->find($conversationId);

    if (! $conversation) {
        return false;
    }

    return $conversation->includesUser((int) $user->getAuthIdentifier());
});
