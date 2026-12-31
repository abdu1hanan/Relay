<?php

namespace Abdu1hanan\Relay\Services;

use Abdu1hanan\Relay\Events\MessageSent;
use Abdu1hanan\Relay\Models\ChatChannel;
use Abdu1hanan\Relay\Models\ChatChannelRead;
use Abdu1hanan\Relay\Models\ChatConversation;
use Abdu1hanan\Relay\Models\ChatConversationParticipant;
use Abdu1hanan\Relay\Models\ChatDmRead;
use Abdu1hanan\Relay\Models\ChatDraft;
use Abdu1hanan\Relay\Models\ChatMessage;
use Abdu1hanan\Relay\Models\ChatUserPresence;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ChatService
{
    public function __construct(
        protected ChatAccessResolver $access,
        protected ?PresenceService $presence = null
    ) {
        $this->presence ??= app(PresenceService::class);
    }

    /**
     * Return all channels the given user is allowed to view.
     */
    public function accessibleChannels(Authenticatable $user, bool $includeArchived = false): Collection
    {
        if (! $this->access->canAccess($user)) {
            return collect();
        }

        $query = ChatChannel::query()
            ->with('permissions')
            ->orderBy('name');

        if (! $includeArchived) {
            $query->where('is_archived', false);
        }

        return $query->get()
            ->filter(fn (ChatChannel $channel) => $this->canViewChannel($user, $channel))
            ->values();
    }

    /**
     * Determine whether the user can view the given channel.
     */
    public function canViewChannel(Authenticatable $user, ChatChannel $channel): bool
    {
        if (! $this->access->canAccess($user)) {
            return false;
        }

        if ($this->access->isAdmin($user)) {
            return true;
        }

        if ($channel->visibility === 'public') {
            return true;
        }

        return $this->matchingPermissions($user, $channel)
            ->contains(fn ($perm) => (bool) $perm->can_view);
    }

    /**
     * Determine whether the user can post messages in the given channel.
     */
    public function canPostInChannel(Authenticatable $user, ChatChannel $channel): bool
    {
        if ($channel->is_archived || ! $this->canViewChannel($user, $channel)) {
            return false;
        }

        if ($this->access->isAdmin($user)) {
            return true;
        }

        return match ($channel->post_policy) {
            'all_members' => true,
            'admins_only' => false,
            'selected' => $this->matchingPermissions($user, $channel)
                ->contains(fn ($perm) => (bool) $perm->can_post),
            default => false,
        };
    }

    /**
     * Return permission rows on the channel that match the user's id, role, or department.
     */
    protected function matchingPermissions(Authenticatable $user, ChatChannel $channel): Collection
    {
        $userId = (int) $user->getAuthIdentifier();
        $roleId = $this->access->userRoleId($user);
        $departmentId = $this->access->userDepartmentId($user);

        $permissions = $channel->relationLoaded('permissions')
            ? $channel->permissions
            : $channel->permissions()->get();

        return $permissions->filter(function ($perm) use ($userId, $roleId, $departmentId) {
            return match ($perm->target_type) {
                'user' => (int) $perm->target_id === $userId,
                'role' => $roleId !== null && (int) $perm->target_id === $roleId,
                'department' => $departmentId !== null && (int) $perm->target_id === $departmentId,
                default => false,
            };
        });
    }

    /**
     * Get or create a canonical 1-to-1 DM conversation between two users.
     */
    public function getOrCreateConversation(Authenticatable $a, Authenticatable $b): ChatConversation
    {
        $idA = (int) $a->getAuthIdentifier();
        $idB = (int) $b->getAuthIdentifier();

        if ($idA === $idB) {
            throw new InvalidArgumentException('Cannot start a direct message with yourself.');
        }

        if (! $this->access->canAccess($a) || ! $this->access->canAccess($b)) {
            throw new InvalidArgumentException('Both users must have Relay access.');
        }

        $one = min($idA, $idB);
        $two = max($idA, $idB);

        return ChatConversation::firstOrCreate([
            'user_one_id' => $one,
            'user_two_id' => $two,
        ], [
            'is_group' => false,
        ]);
    }

    /**
     * Create a group DM conversation (or canonical 1-to-1 if only 1 other participant).
     */
    public function createGroupConversation(Authenticatable $creator, array $otherUsers, ?string $name = null): ChatConversation
    {
        if (! $this->access->canAccess($creator)) {
            throw new InvalidArgumentException('Creator must have Relay access.');
        }

        $creatorId = (int) $creator->getAuthIdentifier();
        $uniqueOthers = collect($otherUsers)
            ->filter(fn ($u) => $u instanceof Authenticatable && (int) $u->getAuthIdentifier() !== $creatorId)
            ->unique(fn ($u) => (int) $u->getAuthIdentifier())
            ->values();

        if ($uniqueOthers->isEmpty()) {
            throw new InvalidArgumentException('Select at least one other member to start a conversation.');
        }

        foreach ($uniqueOthers as $participant) {
            if (! $this->access->canAccess($participant)) {
                throw new InvalidArgumentException('All participants must have Relay access.');
            }
        }

        if ($uniqueOthers->count() === 1) {
            return $this->getOrCreateConversation($creator, $uniqueOthers->first());
        }

        $cleanName = $name !== null ? trim($name) : null;

        return DB::transaction(function () use ($creatorId, $uniqueOthers, $cleanName) {
            $conversation = ChatConversation::create([
                'user_one_id' => null,
                'user_two_id' => null,
                'is_group' => true,
                'name' => $cleanName !== '' ? $cleanName : null,
                'created_by' => $creatorId,
            ]);

            $participantIds = array_merge(
                [$creatorId],
                $uniqueOthers->map(fn ($u) => (int) $u->getAuthIdentifier())->all()
            );

            $now = now();
            foreach ($participantIds as $pid) {
                ChatConversationParticipant::create([
                    'conversation_id' => $conversation->id,
                    'user_id' => $pid,
                    'joined_at' => $now,
                ]);
            }

            return $conversation->load('participants');
        });
    }

    /**
     * Return all DM and group conversations for the given user, ordered by most recent activity.
     */
    public function userConversations(Authenticatable $user): Collection
    {
        $userId = (int) $user->getAuthIdentifier();

        return ChatConversation::query()
            ->with('participants')
            ->where(function ($q) use ($userId) {
                $q->where('user_one_id', $userId)
                    ->orWhere('user_two_id', $userId)
                    ->orWhereHas('participants', fn ($pq) => $pq->where('user_id', $userId));
            })
            ->orderByRaw('COALESCE(last_message_at, updated_at) DESC')
            ->get();
    }

    /**
     * Compute unread message counts for all accessible channels and DM conversations.
     *
     * @return array{channels: array<int, int>, dms: array<int, int>}
     */
    public function unreadCounts(Authenticatable $user, ?Collection $channels = null, ?Collection $conversations = null): array
    {
        $userId = (int) $user->getAuthIdentifier();
        $channels ??= $this->accessibleChannels($user);
        $conversations ??= $this->userConversations($user);

        $channelIds = $channels->pluck('id')->all();
        $channelRows = $channelIds === []
            ? collect()
            : ChatMessage::query()
                ->selectRaw('chat_messages.channel_id, COUNT(*) as unread_total')
                ->leftJoin('chat_channel_reads as r', function ($join) use ($userId) {
                    $join->on('r.channel_id', '=', 'chat_messages.channel_id')
                        ->where('r.user_id', '=', $userId);
                })
                ->whereIn('chat_messages.channel_id', $channelIds)
                ->where('chat_messages.sender_id', '!=', $userId)
                ->where(function ($q) {
                    $q->whereNull('r.last_read_at')
                        ->orWhereColumn('chat_messages.created_at', '>', 'r.last_read_at');
                })
                ->groupBy('chat_messages.channel_id')
                ->pluck('unread_total', 'channel_id');

        $channelUnreads = [];
        foreach ($channelIds as $cid) {
            $channelUnreads[$cid] = (int) ($channelRows->get($cid) ?? 0);
        }

        $convIds = $conversations->pluck('id')->all();
        $dmRows = $convIds === []
            ? collect()
            : ChatMessage::query()
                ->selectRaw('chat_messages.conversation_id, COUNT(*) as unread_total')
                ->leftJoin('chat_dm_reads as r', function ($join) use ($userId) {
                    $join->on('r.conversation_id', '=', 'chat_messages.conversation_id')
                        ->where('r.user_id', '=', $userId);
                })
                ->whereIn('chat_messages.conversation_id', $convIds)
                ->where('chat_messages.sender_id', '!=', $userId)
                ->where(function ($q) {
                    $q->whereNull('r.last_read_at')
                        ->orWhereColumn('chat_messages.created_at', '>', 'r.last_read_at');
                })
                ->groupBy('chat_messages.conversation_id')
                ->pluck('unread_total', 'conversation_id');

        $dmUnreads = [];
        foreach ($convIds as $did) {
            $dmUnreads[$did] = (int) ($dmRows->get($did) ?? 0);
        }

        return [
            'channels' => $channelUnreads,
            'dms' => $dmUnreads,
        ];
    }

    public function markChannelAsRead(Authenticatable $user, ChatChannel $channel): void
    {
        ChatChannelRead::updateOrCreate(
            [
                'channel_id' => $channel->id,
                'user_id' => (int) $user->getAuthIdentifier(),
            ],
            [
                'last_read_at' => now(),
            ]
        );
    }

    public function markDmAsRead(Authenticatable $user, ChatConversation $conversation): void
    {
        ChatDmRead::updateOrCreate(
            [
                'conversation_id' => $conversation->id,
                'user_id' => (int) $user->getAuthIdentifier(),
            ],
            [
                'last_read_at' => now(),
            ]
        );
    }

    /**
     * Load host user models keyed by ID for a collection of user IDs.
     */
    public function loadUsersByIds(array $userIds): Collection
    {
        $ids = array_values(array_unique(array_filter($userIds)));
        if ($ids === []) {
            return collect();
        }

        $userClass = $this->access->userModelClass();
        if (! class_exists($userClass)) {
            return collect();
        }

        $keyName = (new $userClass())->getKeyName();

        return $userClass::query()
            ->whereIn($keyName, $ids)
            ->get()
            ->keyBy($keyName);
    }

    /**
     * Serialize a ChatConversation (1-to-1 DM or Group chat) cleanly using preloaded users & presences.
     */
    public function serializeConversation(
        ChatConversation $conversation,
        int $viewerId,
        Collection $usersById,
        Collection $presencesByUserId,
        ?ChatMessage $lastMsg = null,
        int $unreadCount = 0
    ): array {
        $lastTime = null;
        if ($lastMsg?->created_at) {
            $lastTime = $lastMsg->created_at->isToday()
                ? $lastMsg->created_at->format('g:i A')
                : ($lastMsg->created_at->isYesterday() ? 'Yesterday' : $lastMsg->created_at->format('M j'));
        }

        $isGroup = (bool) $conversation->is_group;
        $participantIds = $conversation->participantIds();
        $otherParticipants = collect($participantIds)
            ->filter(fn (int $id) => $id !== $viewerId)
            ->map(function (int $id) use ($usersById, $presencesByUserId) {
                $u = $usersById->get($id);
                $p = $presencesByUserId->get($id);

                return $u
                    ? $this->access->serializeUser($u, $p, $this->presence)
                    : $this->unknownUserPayload($id, $p);
            })
            ->values();

        $otherId = $conversation->otherUserId($viewerId);
        $otherUser = $usersById->get($otherId);
        $otherPresence = $presencesByUserId->get($otherId);

        $displayName = $conversation->name;
        if ($isGroup && (! $displayName || trim($displayName) === '')) {
            $displayName = $otherParticipants->pluck('name')->take(3)->implode(', ');
            if ($otherParticipants->count() > 3) {
                $displayName .= ' +' . ($otherParticipants->count() - 3);
            }
        }

        return [
            'id' => $conversation->id,
            'is_group' => $isGroup,
            'name' => $conversation->name,
            'display_name' => $isGroup ? ($displayName ?: 'Group chat') : ($otherUser ? $this->access->userName($otherUser, $otherPresence) : 'Unknown User'),
            'participant_count' => count($participantIds),
            'participants' => $otherParticipants->all(),
            'other_user' => $otherUser
                ? $this->access->serializeUser($otherUser, $otherPresence, $this->presence)
                : $this->unknownUserPayload($otherId, $otherPresence),
            'last_message' => $lastMsg ? [
                'body' => $lastMsg->body,
                'sender_id' => $lastMsg->sender_id,
                'created_at' => $lastMsg->created_at?->toIso8601String(),
                'time_label' => $lastTime,
            ] : null,
            'last_message_at' => $conversation->last_message_at?->toIso8601String(),
            'unread_count' => $unreadCount,
        ];
    }

    protected function unknownUserPayload(int $userId, ?ChatUserPresence $presence = null): array
    {
        $p = $this->presence->serializePresence($presence, $userId);

        return [
            'id' => $userId,
            'name' => 'Unknown User',
            'email' => null,
            'avatar' => null,
            'initials' => '?',
            'is_admin' => false,
            'can_invite' => false,
            'presence' => $p['presence'],
            'availability' => $p['availability'],
            'is_manual_away' => $p['is_manual_away'],
            'status_text' => $p['status_text'],
            'status_emoji' => $p['status_emoji'],
            'status_expires_at' => $p['status_expires_at'],
            'notifications_paused' => $p['notifications_paused'],
            'notifications_paused_until' => $p['notifications_paused_until'],
        ];
    }

    /**
     * Serialize a ChatMessage for JSON responses and broadcast payloads.
     */
    public function serializeMessage(
        ChatMessage $message,
        ?object $sender = null,
        ?ChatUserPresence $senderPresence = null
    ): array {
        $senderObj = $sender ?? ($message->relationLoaded('sender') ? $message->sender : null);

        $dateLabel = null;
        if ($message->created_at) {
            if ($message->created_at->isToday()) {
                $dateLabel = 'Today';
            } elseif ($message->created_at->isYesterday()) {
                $dateLabel = 'Yesterday';
            } else {
                $dateLabel = $message->created_at->format('M j, Y');
            }
        }

        return [
            'id' => $message->id,
            'channel_id' => $message->channel_id,
            'conversation_id' => $message->conversation_id,
            'sender_id' => $message->sender_id,
            'body' => $message->body,
            'is_pinned' => (bool) $message->is_pinned,
            'pinned_at' => $message->pinned_at?->toIso8601String(),
            'edited_at' => $message->edited_at?->toIso8601String(),
            'created_at' => $message->created_at?->toIso8601String(),
            'created_at_human' => $message->created_at?->format('g:i A'),
            'date_label' => $dateLabel,
            'sender' => $senderObj
                ? $this->access->serializeUser($senderObj, $senderPresence, $this->presence)
                : $this->unknownUserPayload((int) $message->sender_id, $senderPresence),
        ];
    }

    /**
     * Dispatch any scheduled messages whose scheduled_at has arrived.
     */
    public function dispatchDueScheduledMessages(): int
    {
        $due = ChatDraft::query()
            ->where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->limit(50)
            ->get();

        if ($due->isEmpty()) {
            return 0;
        }

        $senderIds = $due->pluck('user_id')->all();
        $users = $this->loadUsersByIds($senderIds);
        $presences = $this->presence->loadByUserIds($senderIds);
        $count = 0;

        foreach ($due as $item) {
            DB::transaction(function () use ($item, $users, $presences, &$count) {
                $locked = ChatDraft::query()
                    ->where('id', $item->id)
                    ->where('status', 'scheduled')
                    ->lockForUpdate()
                    ->first();

                if (! $locked) {
                    return;
                }

                $message = ChatMessage::create([
                    'channel_id' => $locked->channel_id,
                    'conversation_id' => $locked->conversation_id,
                    'sender_id' => $locked->user_id,
                    'body' => $locked->body,
                ]);

                if ($locked->conversation_id) {
                    ChatConversation::query()
                        ->where('id', $locked->conversation_id)
                        ->update(['last_message_at' => now()]);
                }

                $locked->delete();
                $count++;

                if (config('relay.broadcasting.enabled', true)) {
                    try {
                        $payload = $this->serializeMessage(
                            $message,
                            $users->get($message->sender_id),
                            $presences->get($message->sender_id)
                        );
                        broadcast(new MessageSent($message, $payload))->toOthers();
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            });
        }

        return $count;
    }
}
