<?php

namespace Abdu1hanan\Relay\Services;

use Abdu1hanan\Relay\Events\MessageSent;
use Abdu1hanan\Relay\Models\ChatChannel;
use Abdu1hanan\Relay\Models\ChatChannelRead;
use Abdu1hanan\Relay\Models\ChatConversation;
use Abdu1hanan\Relay\Models\ChatDmRead;
use Abdu1hanan\Relay\Models\ChatDraft;
use Abdu1hanan\Relay\Models\ChatMessage;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ChatService
{
    public function __construct(protected ChatAccessResolver $access)
    {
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
        ]);
    }

    /**
     * Return all DM conversations for the given user, ordered by most recent activity.
     */
    public function userConversations(Authenticatable $user): Collection
    {
        $userId = (int) $user->getAuthIdentifier();

        return ChatConversation::query()
            ->where(function ($q) use ($userId) {
                $q->where('user_one_id', $userId)
                    ->orWhere('user_two_id', $userId);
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

        $channelReads = ChatChannelRead::query()
            ->where('user_id', $userId)
            ->pluck('last_read_at', 'channel_id');

        $channelUnreads = [];
        foreach ($channels as $channel) {
            $lastRead = $channelReads->get($channel->id);
            $query = ChatMessage::query()
                ->where('channel_id', $channel->id)
                ->where('sender_id', '!=', $userId);

            if ($lastRead) {
                $query->where('created_at', '>', $lastRead);
            }

            $channelUnreads[$channel->id] = $query->count();
        }

        $dmReads = ChatDmRead::query()
            ->where('user_id', $userId)
            ->pluck('last_read_at', 'conversation_id');

        $dmUnreads = [];
        foreach ($conversations as $conversation) {
            $lastRead = $dmReads->get($conversation->id);
            $query = ChatMessage::query()
                ->where('conversation_id', $conversation->id)
                ->where('sender_id', '!=', $userId);

            if ($lastRead) {
                $query->where('created_at', '>', $lastRead);
            }

            $dmUnreads[$conversation->id] = $query->count();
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
     * Serialize a ChatMessage for JSON responses and broadcast payloads.
     */
    public function serializeMessage(ChatMessage $message, ?object $sender = null): array
    {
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
                ? $this->access->serializeUser($senderObj)
                : [
                    'id' => $message->sender_id,
                    'name' => 'Unknown User',
                    'email' => null,
                    'avatar' => null,
                    'initials' => '?',
                    'is_admin' => false,
                ],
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

        $users = $this->loadUsersByIds($due->pluck('user_id')->all());
        $count = 0;

        foreach ($due as $item) {
            DB::transaction(function () use ($item, $users, &$count) {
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
                        $payload = $this->serializeMessage($message, $users->get($message->sender_id));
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
