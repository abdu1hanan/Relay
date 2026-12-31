<?php

namespace Abdu1hanan\Relay\Services;

use Abdu1hanan\Relay\Events\MessageSent;
use Abdu1hanan\Relay\Models\ChatChannel;
use Abdu1hanan\Relay\Models\ChatChannelMember;
use Abdu1hanan\Relay\Models\ChatChannelRead;
use Abdu1hanan\Relay\Models\ChatConversation;
use Abdu1hanan\Relay\Models\ChatConversationParticipant;
use Abdu1hanan\Relay\Models\ChatConversationPreference;
use Abdu1hanan\Relay\Models\ChatDmRead;
use Abdu1hanan\Relay\Models\ChatDraft;
use Abdu1hanan\Relay\Models\ChatMessage;
use Abdu1hanan\Relay\Models\ChatMessageReaction;
use Abdu1hanan\Relay\Models\ChatMessageReminder;
use Abdu1hanan\Relay\Models\ChatSavedMessage;
use Abdu1hanan\Relay\Models\ChatThreadSubscription;
use Abdu1hanan\Relay\Models\ChatUserPresence;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ChatService
{
    public function __construct(
        protected ChatAccessResolver $access,
        protected ?PresenceService $presence = null
    ) {
        $this->presence ??= app(PresenceService::class);
    }

    protected function channelMembersCollection(ChatChannel $channel): Collection
    {
        return $channel->relationLoaded('members')
            ? $channel->members
            : $channel->members()->get();
    }

    /**
     * Determine whether the channel uses explicit membership rows
     * (true once an owner or active member exists; false for legacy channels).
     */
    public function channelUsesExplicitMembership(ChatChannel $channel): bool
    {
        return $this->channelMembersCollection($channel)
            ->contains(fn (ChatChannelMember $m) => $m->left_at === null || $m->role === 'owner');
    }

    public function activeMembership(Authenticatable $user, ChatChannel $channel): ?ChatChannelMember
    {
        $userId = (int) $user->getAuthIdentifier();

        return $this->channelMembersCollection($channel)
            ->first(fn (ChatChannelMember $m) => (int) $m->user_id === $userId && $m->left_at === null);
    }

    public function hasLeftChannel(Authenticatable $user, ChatChannel $channel): bool
    {
        $userId = (int) $user->getAuthIdentifier();

        return $this->channelMembersCollection($channel)
            ->contains(fn (ChatChannelMember $m) => (int) $m->user_id === $userId && $m->left_at !== null);
    }

    public function isChannelMember(Authenticatable $user, ChatChannel $channel): bool
    {
        if (! $this->access->canAccess($user)) {
            return false;
        }

        if ($this->activeMembership($user, $channel)) {
            return true;
        }

        if ($this->hasLeftChannel($user, $channel)) {
            return false;
        }

        if (! $this->channelUsesExplicitMembership($channel)) {
            return $this->canViewChannel($user, $channel);
        }

        return false;
    }

    /**
     * Return all sidebar channels the given user is a member of.
     */
    public function accessibleChannels(Authenticatable $user, bool $includeArchived = false): Collection
    {
        if (! $this->access->canAccess($user)) {
            return collect();
        }

        $query = ChatChannel::query()
            ->with(['permissions', 'members'])
            ->orderBy('name');

        if (! $includeArchived) {
            $query->where('is_archived', false);
        }

        return $query->get()
            ->filter(fn (ChatChannel $channel) => $this->isChannelMember($user, $channel))
            ->values();
    }

    /**
     * Return all non-archived channels the user can browse (public or permitted private).
     */
    public function browsableChannels(Authenticatable $user): Collection
    {
        if (! $this->access->canAccess($user)) {
            return collect();
        }

        return ChatChannel::query()
            ->with(['permissions', 'members'])
            ->where('is_archived', false)
            ->orderBy('name')
            ->get()
            ->filter(fn (ChatChannel $channel) => $this->isChannelMember($user, $channel) || $this->canJoinChannel($user, $channel))
            ->values();
    }

    public function canJoinChannel(Authenticatable $user, ChatChannel $channel): bool
    {
        if ($channel->is_archived || ! $this->access->canAccess($user)) {
            return false;
        }

        if ($this->access->isAdmin($user) || $this->activeMembership($user, $channel)) {
            return true;
        }

        if ($channel->visibility === 'public') {
            return true;
        }

        return $this->matchingPermissions($user, $channel)
            ->contains(fn ($perm) => (bool) $perm->can_view);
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

        if ($this->activeMembership($user, $channel)) {
            return true;
        }

        if ($this->hasLeftChannel($user, $channel)) {
            return false;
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

        if ($this->channelUsesExplicitMembership($channel) && ! $this->activeMembership($user, $channel)) {
            return false;
        }

        return match ($channel->post_policy) {
            'all_members' => true,
            'admins_only' => false,
            'selected' => $this->matchingPermissions($user, $channel)
                ->contains(fn ($perm) => (bool) $perm->can_post),
            default => false,
        };
    }

    public function leaveBlockedReason(Authenticatable $user, ChatChannel $channel): ?string
    {
        $membership = $this->activeMembership($user, $channel);
        if (! $membership || ! in_array($membership->role, ['owner', 'admin'], true)) {
            return null;
        }

        $userId = (int) $user->getAuthIdentifier();
        $otherAdmins = $this->channelMembersCollection($channel)
            ->filter(fn (ChatChannelMember $m) => (int) $m->user_id !== $userId
                && $m->left_at === null
                && in_array($m->role, ['owner', 'admin'], true))
            ->count();

        if ($otherAdmins === 0) {
            return 'You are the last owner/admin of this channel. Promote another member to admin before leaving.';
        }

        return null;
    }

    public function joinChannel(Authenticatable $user, ChatChannel $channel): ChatChannelMember
    {
        if ($channel->is_archived) {
            throw new InvalidArgumentException('Cannot join an archived channel.');
        }

        if (! $this->canJoinChannel($user, $channel)) {
            throw new InvalidArgumentException('You do not have permission to join this channel.');
        }

        $userId = (int) $user->getAuthIdentifier();

        return DB::transaction(function () use ($user, $channel, $userId) {
            $existing = ChatChannelMember::query()
                ->where('channel_id', $channel->id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->left_at === null) {
                return $existing;
            }

            $hasActiveOwner = ChatChannelMember::query()
                ->where('channel_id', $channel->id)
                ->whereNull('left_at')
                ->where('role', 'owner')
                ->exists();

            $role = 'member';
            if (($existing && $existing->role === 'owner' && ! $hasActiveOwner) || ((int) $channel->created_by === $userId && ! $hasActiveOwner)) {
                $role = 'owner';
            } elseif ($this->access->isAdmin($user)) {
                $role = 'admin';
            }

            if ($existing) {
                $existing->update([
                    'role' => $role,
                    'joined_at' => now(),
                    'left_at' => null,
                ]);

                return $existing->fresh();
            }

            try {
                return ChatChannelMember::create([
                    'channel_id' => $channel->id,
                    'user_id' => $userId,
                    'role' => $role,
                    'joined_at' => now(),
                    'left_at' => null,
                ]);
            } catch (QueryException $e) {
                $concurrent = ChatChannelMember::query()
                    ->where('channel_id', $channel->id)
                    ->where('user_id', $userId)
                    ->first();

                if ($concurrent) {
                    $concurrent->update([
                        'role' => $role,
                        'joined_at' => now(),
                        'left_at' => null,
                    ]);

                    return $concurrent->fresh();
                }

                throw $e;
            }
        });
    }

    public function leaveChannel(Authenticatable $user, ChatChannel $channel): void
    {
        $userId = (int) $user->getAuthIdentifier();

        DB::transaction(function () use ($user, $channel, $userId) {
            $members = ChatChannelMember::query()
                ->where('channel_id', $channel->id)
                ->lockForUpdate()
                ->get();

            $membership = $members->first(fn (ChatChannelMember $m) => (int) $m->user_id === $userId);

            if ($membership && $membership->left_at === null) {
                if (in_array($membership->role, ['owner', 'admin'], true)) {
                    $otherAdmins = $members->filter(fn (ChatChannelMember $m) => (int) $m->user_id !== $userId
                        && $m->left_at === null
                        && in_array($m->role, ['owner', 'admin'], true))->count();

                    if ($otherAdmins === 0) {
                        throw new InvalidArgumentException('You are the last owner/admin of this channel. Promote another member to admin before leaving.');
                    }
                }

                $membership->update(['left_at' => now()]);
                return;
            }

            $usesExplicit = $members->contains(fn (ChatChannelMember $m) => $m->left_at === null || $m->role === 'owner');

            if (! $membership && ! $usesExplicit && $this->canViewChannel($user, $channel)) {
                ChatChannelMember::create([
                    'channel_id' => $channel->id,
                    'user_id' => $userId,
                    'role' => 'member',
                    'joined_at' => null,
                    'left_at' => now(),
                ]);
                return;
            }

            throw new InvalidArgumentException('You are not a member of this channel.');
        });
    }

    public function serializeChannel(
        ChatChannel $channel,
        Authenticatable $user,
        bool $isAdmin,
        int $unreadCount = 0,
        ?string $notificationLevel = null
    ): array {
        $membership = $this->activeMembership($user, $channel);
        $isMember = $this->isChannelMember($user, $channel);
        $activeCount = $this->channelMembersCollection($channel)
            ->filter(fn (ChatChannelMember $m) => $m->left_at === null)
            ->count();
        $leaveBlockedReason = $isMember ? $this->leaveBlockedReason($user, $channel) : null;
        $resolvedLevel = $notificationLevel ?? ChatConversationPreference::LEVEL_ALL;

        $data = [
            'id' => $channel->id,
            'name' => $channel->name,
            'slug' => $channel->slug,
            'description' => $channel->description,
            'visibility' => $channel->visibility,
            'post_policy' => $channel->post_policy,
            'is_archived' => (bool) $channel->is_archived,
            'can_post' => $this->canPostInChannel($user, $channel),
            'unread_count' => $isMember ? $unreadCount : 0,
            'is_member' => $isMember,
            'member_role' => $membership?->role,
            'member_count' => $activeCount,
            'can_join' => ! $isMember && $this->canJoinChannel($user, $channel),
            'can_leave' => $isMember && $leaveBlockedReason === null,
            'leave_blocked_reason' => $leaveBlockedReason,
            'notification_level' => in_array($resolvedLevel, ChatConversationPreference::LEVELS, true)
                ? $resolvedLevel
                : ChatConversationPreference::LEVEL_ALL,
        ];

        if ($isAdmin) {
            $permissions = $channel->relationLoaded('permissions')
                ? $channel->permissions
                : $channel->permissions()->get();

            $data['permissions'] = $permissions->map(fn ($p) => [
                'target_type' => $p->target_type,
                'target_id' => $p->target_id,
                'can_view' => $p->can_view,
                'can_post' => $p->can_post,
            ])->values();
        }

        return $data;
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
     * Create or resolve an existing group DM conversation by exact participant set
     * (or canonical 1-to-1 if only 1 other participant).
     */
    public function createGroupConversation(Authenticatable $creator, array $otherUsers, ?string $name = null): ChatConversation
    {
        return $this->findOrCreateGroupConversation($creator, $otherUsers, $name)['conversation'];
    }

    /**
     * Find an existing group conversation with the exact participant set, or create one.
     *
     * @return array{conversation: ChatConversation, deduplicated: bool}
     */
    public function findOrCreateGroupConversation(Authenticatable $creator, array $otherUsers, ?string $name = null): array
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
            $otherId = (int) $uniqueOthers->first()->getAuthIdentifier();
            $one = min($creatorId, $otherId);
            $two = max($creatorId, $otherId);
            $existed = ChatConversation::query()
                ->where('user_one_id', $one)
                ->where('user_two_id', $two)
                ->exists();

            return [
                'conversation' => $this->getOrCreateConversation($creator, $uniqueOthers->first()),
                'deduplicated' => $existed,
            ];
        }

        $cleanName = $name !== null ? trim($name) : null;
        $cleanName = $cleanName !== '' ? $cleanName : null;

        $participantIds = array_values(array_unique(array_merge(
            [$creatorId],
            $uniqueOthers->map(fn ($u) => (int) $u->getAuthIdentifier())->all()
        )));
        sort($participantIds, SORT_NUMERIC);
        $hash = ChatConversation::computeParticipantsHash($participantIds);

        $existing = ChatConversation::query()
            ->with('participants')
            ->where('is_group', true)
            ->where('participants_hash', $hash)
            ->first();

        if (! $existing) {
            // Legacy fallback for group threads created before participants_hash existed.
            $existing = ChatConversation::query()
                ->with('participants')
                ->where('is_group', true)
                ->whereNull('participants_hash')
                ->get()
                ->first(function (ChatConversation $conv) use ($participantIds) {
                    $ids = $conv->participantIds();
                    sort($ids, SORT_NUMERIC);

                    return $ids === $participantIds;
                });

            if ($existing) {
                $existing->update(['participants_hash' => $hash]);
            }
        }

        if ($existing) {
            if (! $existing->name && $cleanName !== null) {
                $existing->update(['name' => $cleanName]);
                $existing->refresh();
            }

            return [
                'conversation' => $existing->load('participants'),
                'deduplicated' => true,
            ];
        }

        try {
            $created = DB::transaction(function () use ($creatorId, $participantIds, $cleanName, $hash) {
                $conversation = ChatConversation::create([
                    'user_one_id' => null,
                    'user_two_id' => null,
                    'is_group' => true,
                    'name' => $cleanName,
                    'created_by' => $creatorId,
                    'participants_hash' => $hash,
                ]);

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

            return [
                'conversation' => $created,
                'deduplicated' => false,
            ];
        } catch (QueryException $e) {
            // Concurrent creation hit unique participants_hash index; return existing thread.
            $concurrent = ChatConversation::query()
                ->with('participants')
                ->where('is_group', true)
                ->where('participants_hash', $hash)
                ->first();

            if ($concurrent) {
                return [
                    'conversation' => $concurrent,
                    'deduplicated' => true,
                ];
            }

            throw $e;
        }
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
                ->whereNull('chat_messages.parent_id')
                ->where(function ($q) use ($userId) {
                    $q->where(function ($sq) use ($userId) {
                        $sq->whereNull('r.unread_from_message_id')
                            ->where('chat_messages.sender_id', '!=', $userId)
                            ->where(function ($tq) {
                                $tq->whereNull('r.last_read_at')
                                    ->orWhereColumn('chat_messages.created_at', '>', 'r.last_read_at');
                            });
                    })->orWhere(function ($mq) {
                        $mq->whereNotNull('r.unread_from_message_id')
                            ->whereColumn('chat_messages.id', '>=', 'r.unread_from_message_id');
                    });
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
                ->whereNull('chat_messages.parent_id')
                ->where(function ($q) use ($userId) {
                    $q->where(function ($sq) use ($userId) {
                        $sq->whereNull('r.unread_from_message_id')
                            ->where('chat_messages.sender_id', '!=', $userId)
                            ->where(function ($tq) {
                                $tq->whereNull('r.last_read_at')
                                    ->orWhereColumn('chat_messages.created_at', '>', 'r.last_read_at');
                            });
                    })->orWhere(function ($mq) {
                        $mq->whereNotNull('r.unread_from_message_id')
                            ->whereColumn('chat_messages.id', '>=', 'r.unread_from_message_id');
                    });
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
                'unread_from_message_id' => null,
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
                'unread_from_message_id' => null,
            ]
        );
    }

    /**
     * Mark a channel or DM unread starting from a specific message onward.
     *
     * @return array{unread_count: int, unread_from_message_id: int}
     */
    public function markUnreadFromMessage(Authenticatable $user, ChatMessage $message): array
    {
        $userId = (int) $user->getAuthIdentifier();
        $anchorId = $message->parent_id ? (int) $message->parent_id : (int) $message->id;
        $anchor = $anchorId === (int) $message->id
            ? $message
            : (ChatMessage::query()->find($anchorId) ?? $message);

        $cutoff = ($anchor->created_at ?? now())->copy()->subSecond();

        if ($anchor->channel_id) {
            ChatChannelRead::updateOrCreate(
                [
                    'channel_id' => $anchor->channel_id,
                    'user_id' => $userId,
                ],
                [
                    'last_read_at' => $cutoff,
                    'unread_from_message_id' => $anchor->id,
                ]
            );
            $channel = ChatChannel::query()->find($anchor->channel_id);
            $counts = $this->unreadCounts($user, $channel ? collect([$channel]) : collect(), collect());

            return [
                'unread_count' => $counts['channels'][$anchor->channel_id] ?? 1,
                'unread_from_message_id' => (int) $anchor->id,
            ];
        }

        if ($anchor->conversation_id) {
            ChatDmRead::updateOrCreate(
                [
                    'conversation_id' => $anchor->conversation_id,
                    'user_id' => $userId,
                ],
                [
                    'last_read_at' => $cutoff,
                    'unread_from_message_id' => $anchor->id,
                ]
            );
            $conv = ChatConversation::query()->find($anchor->conversation_id);
            $counts = $this->unreadCounts($user, collect(), $conv ? collect([$conv]) : collect());

            return [
                'unread_count' => $counts['dms'][$anchor->conversation_id] ?? 1,
                'unread_from_message_id' => (int) $anchor->id,
            ];
        }

        return [
            'unread_count' => 0,
            'unread_from_message_id' => (int) $anchor->id,
        ];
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
     * Load all per-conversation notification preferences for a user in one query.
     *
     * @return array{channels: array<int, string>, dms: array<int, string>}
     */
    public function userNotificationPreferences(Authenticatable $user): array
    {
        $userId = (int) $user->getAuthIdentifier();
        $rows = ChatConversationPreference::query()
            ->where('user_id', $userId)
            ->get();

        $channels = [];
        $dms = [];

        foreach ($rows as $row) {
            if ($row->channel_id !== null) {
                $channels[(int) $row->channel_id] = $row->notification_level;
            }
            if ($row->conversation_id !== null) {
                $dms[(int) $row->conversation_id] = $row->notification_level;
            }
        }

        return [
            'channels' => $channels,
            'dms' => $dms,
        ];
    }

    public function notificationPreferenceForChannel(Authenticatable $user, ChatChannel $channel): string
    {
        $pref = ChatConversationPreference::query()
            ->where('user_id', (int) $user->getAuthIdentifier())
            ->where('channel_id', $channel->id)
            ->value('notification_level');

        return in_array($pref, ChatConversationPreference::LEVELS, true)
            ? $pref
            : ChatConversationPreference::LEVEL_ALL;
    }

    public function notificationPreferenceForConversation(Authenticatable $user, ChatConversation $conversation): string
    {
        $pref = ChatConversationPreference::query()
            ->where('user_id', (int) $user->getAuthIdentifier())
            ->where('conversation_id', $conversation->id)
            ->value('notification_level');

        return in_array($pref, ChatConversationPreference::LEVELS, true)
            ? $pref
            : ChatConversationPreference::LEVEL_ALL;
    }

    public function updateChannelNotificationPreference(Authenticatable $user, ChatChannel $channel, string $level): string
    {
        if (! in_array($level, ChatConversationPreference::LEVELS, true)) {
            throw new InvalidArgumentException('Invalid notification level.');
        }

        ChatConversationPreference::updateOrCreate(
            [
                'user_id' => (int) $user->getAuthIdentifier(),
                'channel_id' => $channel->id,
            ],
            [
                'conversation_id' => null,
                'notification_level' => $level,
            ]
        );

        return $level;
    }

    public function updateDmNotificationPreference(Authenticatable $user, ChatConversation $conversation, string $level): string
    {
        if (! in_array($level, ChatConversationPreference::LEVELS, true)) {
            throw new InvalidArgumentException('Invalid notification level.');
        }

        ChatConversationPreference::updateOrCreate(
            [
                'user_id' => (int) $user->getAuthIdentifier(),
                'conversation_id' => $conversation->id,
            ],
            [
                'channel_id' => null,
                'notification_level' => $level,
            ]
        );

        return $level;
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
        int $unreadCount = 0,
        ?string $notificationLevel = null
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

        $resolvedLevel = $notificationLevel ?? ChatConversationPreference::LEVEL_ALL;

        return [
            'id' => $conversation->id,
            'is_group' => $isGroup,
            'name' => $conversation->name,
            'created_by' => $conversation->created_by ? (int) $conversation->created_by : null,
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
            'notification_level' => in_array($resolvedLevel, ChatConversationPreference::LEVELS, true)
                ? $resolvedLevel
                : ChatConversationPreference::LEVEL_ALL,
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
     * Aggregate ChatMessageReaction rows by emoji in deterministic first-seen order.
     *
     * @return array<int, array{emoji: string, count: int, user_ids: array<int, int>, reacted: bool}>
     */
    public function aggregateMessageReactions(Collection $reactions, ?int $viewerId = null): array
    {
        if ($reactions->isEmpty()) {
            return [];
        }

        return $reactions
            ->sortBy('id')
            ->groupBy('emoji')
            ->map(function (Collection $group, string $emoji) use ($viewerId) {
                $userIds = $group->pluck('user_id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                return [
                    'emoji' => $emoji,
                    'count' => count($userIds),
                    'user_ids' => $userIds,
                    'reacted' => $viewerId !== null && in_array($viewerId, $userIds, true),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Batch-load thread reply summaries (count, latest timestamp, and up to 4 participant avatars)
     * keyed by parent message ID.
     *
     * @return array<int, array{reply_count: int, last_reply_at: ?string, reply_participants: array<int, array<string, mixed>>}>
     */
    public function loadThreadSummaries(Collection $messages): array
    {
        $topLevelIds = $messages
            ->filter(fn (ChatMessage $m) => $m->parent_id === null)
            ->pluck('id')
            ->unique()
            ->values()
            ->all();

        if ($topLevelIds === []) {
            return [];
        }

        $replies = ChatMessage::query()
            ->whereIn('parent_id', $topLevelIds)
            ->orderBy('id')
            ->get(['id', 'parent_id', 'sender_id', 'created_at']);

        if ($replies->isEmpty()) {
            return [];
        }

        $senderIds = $replies->pluck('sender_id')->unique()->values()->all();
        $usersById = $this->loadUsersByIds($senderIds);
        $presences = $this->presence->loadByUserIds($senderIds);

        return $this->summarizeRepliesGrouped($replies->groupBy('parent_id'), $usersById, $presences);
    }

    /**
     * Compute thread summary for a single parent message ID.
     *
     * @return array{reply_count: int, last_reply_at: ?string, reply_participants: array<int, array<string, mixed>>}
     */
    public function buildThreadSummaryForParent(int $parentId): array
    {
        $replies = ChatMessage::query()
            ->where('parent_id', $parentId)
            ->orderBy('id')
            ->get(['id', 'parent_id', 'sender_id', 'created_at']);

        if ($replies->isEmpty()) {
            return [
                'reply_count' => 0,
                'last_reply_at' => null,
                'reply_participants' => [],
            ];
        }

        $senderIds = $replies->pluck('sender_id')->unique()->values()->all();
        $usersById = $this->loadUsersByIds($senderIds);
        $presences = $this->presence->loadByUserIds($senderIds);

        $map = $this->summarizeRepliesGrouped($replies->groupBy('parent_id'), $usersById, $presences);

        return $map[$parentId] ?? [
            'reply_count' => 0,
            'last_reply_at' => null,
            'reply_participants' => [],
        ];
    }

    /**
     * @return array<int, array{reply_count: int, last_reply_at: ?string, reply_participants: array<int, array<string, mixed>>}>
     */
    protected function summarizeRepliesGrouped(Collection $grouped, Collection $usersById, Collection $presences): array
    {
        $summaries = [];

        foreach ($grouped as $pid => $items) {
            $distinctParticipants = $items
                ->pluck('sender_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->take(4)
                ->map(function (int $uid) use ($usersById, $presences) {
                    $u = $usersById->get($uid);
                    $p = $presences->get($uid);
                    $serialized = $u
                        ? $this->access->serializeUser($u, $p, $this->presence)
                        : $this->unknownUserPayload($uid, $p);

                    return [
                        'id' => $serialized['id'],
                        'name' => $serialized['name'],
                        'initials' => $serialized['initials'],
                        'avatar' => $serialized['avatar'] ?? null,
                    ];
                })
                ->values()
                ->all();

            $latest = $items->last();

            $summaries[(int) $pid] = [
                'reply_count' => $items->count(),
                'last_reply_at' => $latest?->created_at?->copy()->utc()->toIso8601String(),
                'reply_participants' => $distinctParticipants,
            ];
        }

        return $summaries;
    }

    /**
     * Capture an immutable snapshot of a message being forwarded so edits or deletions
     * of the original message do not mutate the forwarded copy.
     *
     * @return array<string, mixed>
     */
    public function buildForwardSnapshot(ChatMessage $source, Authenticatable $viewer): array
    {
        if (is_array($source->forward_metadata) && $source->forward_metadata !== [] && trim((string) $source->body) === '') {
            return $source->forward_metadata;
        }

        $senderId = (int) $source->sender_id;
        $users = $this->loadUsersByIds([$senderId]);
        $presences = $this->presence->loadByUserIds([$senderId]);
        $senderObj = $users->get($senderId);
        $senderSerialized = $senderObj
            ? $this->access->serializeUser($senderObj, $presences->get($senderId), $this->presence)
            : $this->unknownUserPayload($senderId, $presences->get($senderId));

        $sourceType = $source->channel_id ? 'channel' : 'dm';
        $sourceId = (int) ($source->channel_id ?: $source->conversation_id);
        $sourceLabel = 'Conversation';

        if ($source->channel_id) {
            $ch = ChatChannel::query()->find($source->channel_id);
            $sourceLabel = $ch ? ('#' . $ch->name) : 'Channel';
        } elseif ($source->conversation_id) {
            $conv = ChatConversation::query()->with('participants')->find($source->conversation_id);
            if ($conv) {
                $viewerId = (int) $viewer->getAuthIdentifier();
                if ($conv->is_group) {
                    $sourceLabel = $conv->name ?: 'Group chat';
                } else {
                    $otherId = $conv->otherUserId($viewerId);
                    $other = $this->loadUsersByIds([$otherId])->get($otherId);
                    $sourceLabel = $other ? $this->access->userName($other) : 'Direct Message';
                }
            } else {
                $sourceLabel = 'Direct Message';
            }
        }

        return [
            'original_message_id' => (int) $source->id,
            'sender_id' => $senderId,
            'sender_name' => $senderSerialized['name'],
            'sender_initials' => $senderSerialized['initials'],
            'sender_avatar' => $senderSerialized['avatar'] ?? null,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'source_label' => $sourceLabel,
            'original_created_at' => $source->created_at?->copy()->utc()->toIso8601String(),
            'body' => (string) $source->body,
            'mentions' => is_array($source->mentions) ? array_values($source->mentions) : [],
            'attachments' => [],
        ];
    }

    /**
     * Batch-load viewer-specific saved bookmark and thread subscription states.
     *
     * @return array{saved_ids: array<int, bool>, subscribed_ids: array<int, bool>}
     */
    public function loadViewerMessageStates(Collection $messages, ?int $viewerId): array
    {
        if (! $viewerId || $messages->isEmpty()) {
            return ['saved_ids' => [], 'subscribed_ids' => []];
        }

        $ids = $messages->pluck('id')->unique()->values()->all();

        $savedIds = ChatSavedMessage::query()
            ->where('user_id', $viewerId)
            ->whereIn('message_id', $ids)
            ->pluck('message_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();

        $subscribedIds = ChatThreadSubscription::query()
            ->where('user_id', $viewerId)
            ->where('is_subscribed', true)
            ->whereIn('message_id', $ids)
            ->pluck('message_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();

        return [
            'saved_ids' => $savedIds,
            'subscribed_ids' => $subscribedIds,
        ];
    }

    /**
     * Atomically mark due reminders as notified for a user and return un-dismissed due reminders.
     *
     * @return array{due: array<int, array<string, mixed>>, upcoming: array<int, array<string, mixed>>}
     */
    public function syncUserReminders(int $userId): array
    {
        DB::transaction(function () use ($userId) {
            $dueRows = ChatMessageReminder::query()
                ->where('user_id', $userId)
                ->whereNull('notified_at')
                ->whereNull('dismissed_at')
                ->where('remind_at', '<=', now())
                ->lockForUpdate()
                ->get();

            if ($dueRows->isNotEmpty()) {
                $now = now();
                ChatMessageReminder::query()
                    ->whereIn('id', $dueRows->pluck('id')->all())
                    ->update(['notified_at' => $now]);
            }
        });

        $active = ChatMessageReminder::query()
            ->with('message')
            ->where('user_id', $userId)
            ->whereNull('dismissed_at')
            ->orderBy('remind_at')
            ->get()
            ->filter(fn (ChatMessageReminder $r) => $r->message !== null)
            ->values();

        $senderIds = $active->map(fn (ChatMessageReminder $r) => (int) $r->message->sender_id)->unique()->values()->all();
        $senders = $this->loadUsersByIds($senderIds);

        $serialize = function (ChatMessageReminder $r) use ($senders): array {
            $msg = $r->message;
            $sender = $senders->get($msg->sender_id);
            return [
                'id' => $r->id,
                'message_id' => $r->message_id,
                'channel_id' => $msg->channel_id,
                'conversation_id' => $msg->conversation_id,
                'parent_id' => $msg->parent_id ? (int) $msg->parent_id : null,
                'message_body' => (string) ($msg->body ?: ($msg->forward_metadata['body'] ?? '')),
                'sender_name' => $sender ? $this->access->userName($sender) : 'User',
                'remind_at' => $r->remind_at?->copy()->utc()->toIso8601String(),
                'notified_at' => $r->notified_at?->copy()->utc()->toIso8601String(),
                'is_due' => $r->notified_at !== null,
            ];
        };

        return [
            'due' => $active->filter(fn (ChatMessageReminder $r) => $r->notified_at !== null)->values()->map($serialize)->all(),
            'upcoming' => $active->filter(fn (ChatMessageReminder $r) => $r->notified_at === null)->values()->map($serialize)->all(),
        ];
    }

    /**
     * Serialize a ChatMessage for JSON responses and broadcast payloads.
     */
    public function serializeMessage(
        ChatMessage $message,
        ?object $sender = null,
        ?ChatUserPresence $senderPresence = null,
        ?int $viewerId = null,
        ?array $threadSummary = null,
        ?array $viewerState = null
    ): array {
        $senderObj = $sender ?? ($message->relationLoaded('sender') ? $message->sender : null);
        $resolvedViewerId = $viewerId ?? (auth()->id() ? (int) auth()->id() : null);
        $reactions = $message->relationLoaded('reactions')
            ? $message->reactions
            : $message->reactions()->orderBy('id')->get();

        $isSaved = $viewerState !== null && array_key_exists('is_saved', $viewerState)
            ? (bool) $viewerState['is_saved']
            : ($resolvedViewerId !== null && ChatSavedMessage::query()
                ->where('user_id', $resolvedViewerId)
                ->where('message_id', $message->id)
                ->exists());

        $threadSubscribed = $viewerState !== null && array_key_exists('thread_subscribed', $viewerState)
            ? (bool) $viewerState['thread_subscribed']
            : ($resolvedViewerId !== null && ChatThreadSubscription::query()
                ->where('user_id', $resolvedViewerId)
                ->where('message_id', $message->parent_id ?: $message->id)
                ->where('is_subscribed', true)
                ->exists());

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
            'parent_id' => $message->parent_id ? (int) $message->parent_id : null,
            'forwarded_from_message_id' => $message->forwarded_from_message_id ? (int) $message->forwarded_from_message_id : null,
            'forward_metadata' => is_array($message->forward_metadata) ? $message->forward_metadata : null,
            'sender_id' => $message->sender_id,
            'body' => $message->body,
            'mentions' => is_array($message->mentions) ? array_values($message->mentions) : [],
            'reactions' => $this->aggregateMessageReactions($reactions, $resolvedViewerId),
            'reply_count' => (int) ($threadSummary['reply_count'] ?? 0),
            'last_reply_at' => $threadSummary['last_reply_at'] ?? null,
            'reply_participants' => $threadSummary['reply_participants'] ?? [],
            'is_saved' => $isSaved,
            'thread_subscribed' => $threadSubscribed,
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
     * Normalize, deduplicate, and reconcile structured mention metadata against message body.
     *
     * @return array<int, array{type: string, id: int, label: string}>
     */
    public function sanitizeMentions(mixed $rawMentions, string $body): array
    {
        if (! is_array($rawMentions) || $rawMentions === []) {
            return [];
        }

        $allowedTypes = ['user', 'department', 'channel'];
        $seen = [];
        $sanitized = [];

        foreach ($rawMentions as $item) {
            if (! is_array($item)) {
                continue;
            }

            $type = isset($item['type']) ? (string) $item['type'] : '';
            $id = isset($item['id']) ? (int) $item['id'] : 0;
            $label = isset($item['label']) ? trim(strip_tags((string) $item['label'])) : '';
            $label = preg_replace('/[\x00-\x1F\x7F]/u', '', $label) ?? '';

            if (! in_array($type, $allowedTypes, true) || $id <= 0 || $label === '') {
                continue;
            }

            $tokenPresent = mb_stripos($body, '@' . $label) !== false
                || ($type === 'channel' && mb_stripos($body, '#' . $label) !== false);

            if (! $tokenPresent) {
                continue;
            }

            $key = $type . ':' . $id;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $sanitized[] = [
                'type' => $type,
                'id' => $id,
                'label' => mb_substr($label, 0, 120),
            ];
        }

        return $sanitized;
    }

    /**
     * Dispatch any scheduled messages whose scheduled_at has arrived.
     */
    public function dispatchDueScheduledMessages(): int
    {
        $due = ChatDraft::query()
            ->where('status', 'scheduled')
            ->whereNull('failed_at')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->limit(50)
            ->get();

        if ($due->isEmpty()) {
            return 0;
        }

        $senderIds = $due->pluck('user_id')->unique()->values()->all();
        $channelIds = $due->pluck('channel_id')->filter()->unique()->values()->all();
        $convIds = $due->pluck('conversation_id')->filter()->unique()->values()->all();

        $users = $this->loadUsersByIds($senderIds);
        $presences = $this->presence->loadByUserIds($senderIds);
        $channels = $channelIds === []
            ? collect()
            : ChatChannel::query()->with(['permissions', 'members'])->whereIn('id', $channelIds)->get()->keyBy('id');
        $conversations = $convIds === []
            ? collect()
            : ChatConversation::query()->with('participants')->whereIn('id', $convIds)->get()->keyBy('id');

        $count = 0;

        foreach ($due as $item) {
            $failureReason = null;

            try {
                DB::transaction(function () use ($item, $users, $presences, $channels, $conversations, &$count, &$failureReason) {
                    $locked = ChatDraft::query()
                        ->where('id', $item->id)
                        ->where('status', 'scheduled')
                        ->whereNull('failed_at')
                        ->whereNotNull('scheduled_at')
                        ->where('scheduled_at', '<=', now())
                        ->lockForUpdate()
                        ->first();

                    if (! $locked) {
                        return;
                    }

                    $sender = $users->get($locked->user_id);
                    if (! $sender || ! $this->access->canAccess($sender)) {
                        $failureReason = 'Sender no longer has Relay access.';
                        $locked->update([
                            'failed_at' => now(),
                            'failure_reason' => $failureReason,
                        ]);
                        return;
                    }

                    $body = trim((string) $locked->body);
                    if ($body === '') {
                        $failureReason = 'Scheduled message body cannot be empty.';
                        $locked->update([
                            'failed_at' => now(),
                            'failure_reason' => $failureReason,
                        ]);
                        return;
                    }

                    if ($locked->channel_id) {
                        $channel = $channels->get($locked->channel_id);
                        if (! $channel || $channel->is_archived) {
                            $failureReason = 'Target channel is archived or unavailable.';
                            $locked->update([
                                'failed_at' => now(),
                                'failure_reason' => $failureReason,
                            ]);
                            return;
                        }
                        if (! $this->canPostInChannel($sender, $channel)) {
                            $failureReason = 'You no longer have permission to post in this channel.';
                            $locked->update([
                                'failed_at' => now(),
                                'failure_reason' => $failureReason,
                            ]);
                            return;
                        }
                    } elseif ($locked->conversation_id) {
                        $conversation = $conversations->get($locked->conversation_id);
                        if (! $conversation || ! $conversation->includesUser((int) $locked->user_id)) {
                            $failureReason = 'You are no longer a participant in this conversation.';
                            $locked->update([
                                'failed_at' => now(),
                                'failure_reason' => $failureReason,
                            ]);
                            return;
                        }
                    } else {
                        $failureReason = 'Scheduled message has no target conversation.';
                        $locked->update([
                            'failed_at' => now(),
                            'failure_reason' => $failureReason,
                        ]);
                        return;
                    }

                    $message = ChatMessage::create([
                        'channel_id' => $locked->channel_id,
                        'conversation_id' => $locked->conversation_id,
                        'sender_id' => $locked->user_id,
                        'body' => $body,
                        'mentions' => $this->sanitizeMentions($locked->mentions ?? [], $body),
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
                                $sender,
                                $presences->get($message->sender_id)
                            );
                            broadcast(new MessageSent($message, $payload))->toOthers();
                        } catch (\Throwable $e) {
                            report($e);
                        }
                    }
                });
            } catch (\Throwable $e) {
                report($e);
                ChatDraft::query()
                    ->where('id', $item->id)
                    ->where('status', 'scheduled')
                    ->whereNull('failed_at')
                    ->update([
                        'failed_at' => now(),
                        'failure_reason' => 'Failed to deliver scheduled message.',
                    ]);
            }
        }

        return $count;
    }

    /**
     * Generate a unique URL-safe slug for a newly created channel.
     */
    public function uniqueChannelSlug(string $name, string $fallback = 'code-channel'): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = $fallback;
        }

        $slug = $base;
        $counter = 2;
        while (ChatChannel::query()->where('slug', $slug)->exists()) {
            $slug = $base . '-' . $counter;
            $counter++;
        }

        return $slug;
    }

    /**
     * Create a code-focused channel seeded with the selected message/code context
     * and an immutable origin reference linking back to the source message.
     *
     * @param  array<string, mixed>  $input
     * @return array{channel: ChatChannel, message: ChatMessage}
     */
    public function createCodeChannelFromMessage(Authenticatable $user, ChatMessage $source, array $input): array
    {
        $userId = (int) $user->getAuthIdentifier();
        $rawName = trim((string) ($input['name'] ?? ''));
        if ($rawName === '') {
            $rawName = 'code-' . $source->id;
        }
        $visibility = in_array(($input['visibility'] ?? null), ['public', 'private'], true)
            ? (string) $input['visibility']
            : (in_array(config('relay.code_channels.default_visibility', 'public'), ['public', 'private'], true)
                ? (string) config('relay.code_channels.default_visibility', 'public')
                : 'public');
        $language = trim((string) ($input['language'] ?? ''));
        $customNote = trim((string) ($input['note'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        if ($description === '') {
            $description = 'Code channel created from message #' . $source->id;
        }

        $snapshot = $this->buildForwardSnapshot($source, $user);
        $originQuery = $source->channel_id
            ? '?channel=' . $source->channel_id . '&message=' . $source->id
            : ($source->conversation_id ? '?dm=' . $source->conversation_id . '&message=' . $source->id : '?message=' . $source->id);
        $snapshot['kind'] = 'code_channel';
        $snapshot['language'] = $language !== '' ? $language : null;
        $snapshot['origin_url'] = route('relay.index', [], false) . $originQuery;

        $sourceText = trim((string) ($source->body ?: ($source->forward_metadata['body'] ?? '')));
        $seedParts = [];
        if ($customNote !== '') {
            $seedParts[] = $customNote;
        } else {
            $seedParts[] = 'Code context seeded from ' . ($snapshot['source_label'] ?? 'origin') . ($language !== '' ? " ({$language})" : '') . ':';
        }
        if ($sourceText !== '') {
            if (str_contains($sourceText, '```')) {
                $seedParts[] = $sourceText;
            } else {
                $fenceLang = preg_replace('/[^a-zA-Z0-9_+-]/', '', $language) ?? '';
                $seedParts[] = "```{$fenceLang}\n{$sourceText}\n```";
            }
        }
        $seedParts[] = 'Origin message: ' . $snapshot['origin_url'];
        $seedBody = implode("\n\n", $seedParts);

        return DB::transaction(function () use ($userId, $rawName, $visibility, $description, $source, $snapshot, $seedBody) {
            $channel = ChatChannel::create([
                'name' => Str::limit($rawName, 80, ''),
                'slug' => $this->uniqueChannelSlug($rawName),
                'description' => Str::limit($description, 500, ''),
                'visibility' => $visibility,
                'post_policy' => 'all_members',
                'created_by' => $userId,
                'is_archived' => false,
            ]);

            ChatChannelMember::query()->create([
                'channel_id' => $channel->id,
                'user_id' => $userId,
                'role' => 'owner',
                'joined_at' => now(),
            ]);

            $seededMessage = ChatMessage::create([
                'channel_id' => $channel->id,
                'conversation_id' => null,
                'parent_id' => null,
                'forwarded_from_message_id' => $source->id,
                'sender_id' => $userId,
                'body' => $seedBody,
                'mentions' => [],
                'forward_metadata' => $snapshot,
            ]);

            $channel->load(['permissions', 'members']);

            return [
                'channel' => $channel,
                'message' => $seededMessage,
            ];
        });
    }

    /**
     * Resolve configured workspace app shortcuts available to the current user.
     *
     * @return array<int, array<string, mixed>>
     */
    public function registeredAppActions(?Authenticatable $user = null): array
    {
        $rawActions = config('relay.apps.actions', []);
        if (! is_array($rawActions)) {
            return [];
        }

        $items = [];
        foreach ($rawActions as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $id = trim((string) ($entry['id'] ?? ''));
            $label = trim((string) ($entry['label'] ?? ''));
            if ($id === '' || $label === '') {
                continue;
            }
            if (array_key_exists('can_use', $entry) && $entry['can_use'] !== null) {
                if (! $user || ! $this->access->evaluateCallback($entry['can_use'], $user)) {
                    continue;
                }
            }

            $items[] = [
                'id' => $id,
                'app_name' => (string) ($entry['app_name'] ?? 'Workspace App'),
                'label' => $label,
                'description' => (string) ($entry['description'] ?? ''),
                'icon' => (string) ($entry['icon'] ?? 'puzzle'),
                'requires_input' => (bool) ($entry['requires_input'] ?? false),
                'input_placeholder' => (string) ($entry['input_placeholder'] ?? 'Add optional details...'),
            ];
        }

        return $items;
    }

    /**
     * Execute a registered app action against a message.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null Returns null if action is unknown or forbidden for the user.
     */
    public function executeAppAction(Authenticatable $user, ChatMessage $message, string $actionId, array $payload = []): ?array
    {
        $rawActions = config('relay.apps.actions', []);
        if (! is_array($rawActions)) {
            return null;
        }

        $matched = null;
        foreach ($rawActions as $entry) {
            if (is_array($entry) && trim((string) ($entry['id'] ?? '')) === $actionId) {
                $matched = $entry;
                break;
            }
        }

        if (! $matched) {
            return null;
        }

        if (array_key_exists('can_use', $matched) && $matched['can_use'] !== null) {
            if (! $this->access->evaluateCallback($matched['can_use'], $user)) {
                return null;
            }
        }

        $descriptor = [
            'id' => (string) $matched['id'],
            'app_name' => (string) ($matched['app_name'] ?? 'Workspace App'),
            'label' => (string) ($matched['label'] ?? $actionId),
            'description' => (string) ($matched['description'] ?? ''),
            'requires_input' => (bool) ($matched['requires_input'] ?? false),
        ];

        $handler = $matched['handler'] ?? config('relay.apps.handler');
        $result = null;

        if (is_callable($handler)) {
            $result = $handler($user, $message, $descriptor, $payload);
        } elseif (is_string($handler) && class_exists($handler)) {
            $instance = app($handler);
            if (is_callable($instance)) {
                $result = $instance($user, $message, $descriptor, $payload);
            }
        } else {
            $result = [
                'status' => 'dispatched',
                'summary' => sprintf('Triggered "%s" (%s) on message #%d.', $descriptor['label'], $descriptor['app_name'], $message->id),
            ];
        }

        return [
            'ok' => true,
            'action' => $descriptor,
            'message_id' => (int) $message->id,
            'result' => is_array($result) ? $result : ['value' => $result],
        ];
    }

    /**
     * Transactionally delete a message and clean up pins, bookmarks, reminders,
     * thread subscriptions, reactions, unread anchors, and child replies.
     *
     * @return array<string, mixed>
     */
    public function deleteMessageTransactionally(ChatMessage $message): array
    {
        return DB::transaction(function () use ($message): array {
            $messageId = (int) $message->id;
            $parentId = $message->parent_id ? (int) $message->parent_id : null;

            $childIds = $parentId === null
                ? ChatMessage::query()->where('parent_id', $messageId)->pluck('id')->map(fn ($id) => (int) $id)->all()
                : [];

            $allDeletedIds = array_values(array_unique(array_merge([$messageId], $childIds)));

            ChatSavedMessage::query()->whereIn('message_id', $allDeletedIds)->delete();
            ChatMessageReminder::query()->whereIn('message_id', $allDeletedIds)->delete();
            ChatThreadSubscription::query()->whereIn('message_id', $allDeletedIds)->delete();
            ChatMessageReaction::query()->whereIn('message_id', $allDeletedIds)->delete();

            ChatChannelRead::query()
                ->whereIn('unread_from_message_id', $allDeletedIds)
                ->update(['unread_from_message_id' => null]);

            ChatDmRead::query()
                ->whereIn('unread_from_message_id', $allDeletedIds)
                ->update(['unread_from_message_id' => null]);

            if ($childIds !== []) {
                ChatMessage::query()->whereIn('id', $childIds)->update([
                    'is_pinned' => false,
                    'pinned_by' => null,
                    'pinned_at' => null,
                ]);
                ChatMessage::query()->whereIn('id', $childIds)->delete();
            }

            $message->update([
                'is_pinned' => false,
                'pinned_by' => null,
                'pinned_at' => null,
            ]);
            $message->delete();

            $response = [
                'ok' => true,
                'id' => $messageId,
                'deleted_ids' => $allDeletedIds,
                'parent_id' => $parentId,
            ];

            if ($parentId !== null) {
                $response['parent_summary'] = $this->buildThreadSummaryForParent($parentId);
            }

            return $response;
        });
    }

    /**
     * Escape SQL LIKE wildcard and escape characters safely across SQLite, MySQL, and Postgres.
     */
    public function escapeLike(string $term): string
    {
        return str_replace(
            ['!', '%', '_'],
            ['!!', '!%', '!_'],
            mb_strtolower($term, 'UTF-8')
        );
    }

    /**
     * Parse inline search operators (from:, in:, before:, after:, is:thread, is:pinned)
     * plus quoted phrases and plain keywords from a raw search input string.
     *
     * @return array{
     *     terms: array<int, string>,
     *     from: string|null,
     *     in: string|null,
     *     after: string|null,
     *     before: string|null,
     *     is_pinned: bool,
     *     is_thread: bool
     * }
     */
    public function parseSearchQuery(string $raw): array
    {
        $parsed = [
            'terms' => [],
            'from' => null,
            'in' => null,
            'after' => null,
            'before' => null,
            'is_pinned' => false,
            'is_thread' => false,
        ];

        $tokens = [];
        if (preg_match_all('/(?:from|in|after|before|is):(?:"([^"]+)"|\S+)|"([^"]+)"|\S+/i', trim($raw), $matches)) {
            $tokens = $matches[0];
        }

        foreach ($tokens as $token) {
            if (preg_match('/^(from|in|after|before|is):(.+)$/i', $token, $m)) {
                $op = strtolower($m[1]);
                $val = trim($m[2], "\"' \t\r\n");
                if ($val === '') {
                    continue;
                }
                if ($op === 'from') {
                    $parsed['from'] = ltrim($val, '@');
                } elseif ($op === 'in') {
                    $parsed['in'] = ltrim($val, '#@');
                } elseif ($op === 'after') {
                    $parsed['after'] = $val;
                } elseif ($op === 'before') {
                    $parsed['before'] = $val;
                } elseif ($op === 'is') {
                    $flag = strtolower($val);
                    if ($flag === 'pinned' || $flag === 'pin') {
                        $parsed['is_pinned'] = true;
                    } elseif ($flag === 'thread' || $flag === 'threads' || $flag === 'reply') {
                        $parsed['is_thread'] = true;
                    }
                }
                continue;
            }

            $clean = trim($token, "\"' \t\r\n");
            if ($clean !== '') {
                $parsed['terms'][] = $clean;
            }
        }

        $parsed['terms'] = array_values(array_unique($parsed['terms']));

        return $parsed;
    }

    /**
     * Parse a date or timestamp filter into UTC Carbon bounds safely.
     */
    protected function parseSearchDateBoundary(?string $raw, bool $endOfDay): ?\Carbon\Carbon
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $trimmed = trim($raw);
        try {
            $dt = \Carbon\Carbon::parse($trimmed, 'UTC');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
                return $endOfDay ? $dt->copy()->endOfDay()->utc() : $dt->copy()->startOfDay()->utc();
            }

            return $dt->copy()->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Search across accessible channel messages, DMs, thread replies, and pinned items
     * with SQL-safe LIKE escaping, operator filters, and pagination.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function searchMessages(Authenticatable $user, array $params): array
    {
        $userId = (int) $user->getAuthIdentifier();
        $rawQuery = trim((string) ($params['q'] ?? ''));
        $parsed = $this->parseSearchQuery($rawQuery);

        $scope = (string) ($params['scope'] ?? 'all');
        if (! in_array($scope, ['all', 'messages', 'threads', 'pinned'], true)) {
            $scope = 'all';
        }
        if ($parsed['is_pinned'] && $scope === 'all') {
            $scope = 'pinned';
        } elseif ($parsed['is_thread'] && $scope === 'all') {
            $scope = 'threads';
        }

        $page = max(1, (int) ($params['page'] ?? 1));
        $perPage = max(1, min(50, (int) ($params['per_page'] ?? 20)));

        $accessibleChannels = ChatChannel::query()
            ->with(['permissions', 'members'])
            ->where('is_archived', false)
            ->orderBy('name')
            ->get()
            ->filter(fn (ChatChannel $channel) => $this->canViewChannel($user, $channel))
            ->values();
        $accessibleConvs = $this->userConversations($user);
        $channelMap = $accessibleChannels->keyBy('id');
        $convMap = $accessibleConvs->keyBy('id');

        $accessibleChannelIds = $channelMap->keys()->map(fn ($id) => (int) $id)->all();
        $accessibleConvIds = $convMap->keys()->map(fn ($id) => (int) $id)->all();

        $emptyResult = [
            'results' => [],
            'total' => 0,
            'page' => $page,
            'per_page' => $perPage,
            'has_more' => false,
            'scope' => $scope,
            'filters' => [
                'terms' => $parsed['terms'],
                'from' => $parsed['from'],
                'in' => $parsed['in'],
                'after' => $params['after'] ?? $parsed['after'],
                'before' => $params['before'] ?? $parsed['before'],
            ],
        ];

        if ($accessibleChannelIds === [] && $accessibleConvIds === []) {
            return $emptyResult;
        }

        $query = ChatMessage::query()
            ->with('reactions')
            ->where(function ($outer) use ($accessibleChannelIds, $accessibleConvIds) {
                if ($accessibleChannelIds !== [] && $accessibleConvIds !== []) {
                    $outer->whereIn('channel_id', $accessibleChannelIds)
                        ->orWhereIn('conversation_id', $accessibleConvIds);
                } elseif ($accessibleChannelIds !== []) {
                    $outer->whereIn('channel_id', $accessibleChannelIds);
                } else {
                    $outer->whereIn('conversation_id', $accessibleConvIds);
                }
            });

        if ($scope === 'messages') {
            $query->whereNull('parent_id');
        } elseif ($scope === 'threads') {
            $query->whereNotNull('parent_id');
        } elseif ($scope === 'pinned') {
            $query->where('is_pinned', true);
        }

        // Sender filter (explicit from_user_id or inline from:)
        $fromUserId = isset($params['from_user_id']) && is_numeric($params['from_user_id'])
            ? (int) $params['from_user_id']
            : null;
        if ($fromUserId !== null && $fromUserId > 0) {
            $query->where('sender_id', $fromUserId);
        } elseif ($parsed['from'] !== null) {
            $needle = mb_strtolower($parsed['from'], 'UTF-8');
            $matchedIds = $this->access->eligibleUsers()
                ->filter(function ($candidate) use ($needle) {
                    $name = mb_strtolower($this->access->userName($candidate), 'UTF-8');
                    $email = mb_strtolower((string) ($this->access->userEmail($candidate) ?? ''), 'UTF-8');

                    return str_contains($name, $needle) || ($email !== '' && str_contains($email, $needle));
                })
                ->map(fn ($candidate) => (int) $candidate->getKey())
                ->values()
                ->all();

            if ($matchedIds === []) {
                return $emptyResult;
            }
            $query->whereIn('sender_id', $matchedIds);
        }

        // Container filter (explicit in_type/in_id or inline in:)
        $inType = isset($params['in_type']) ? (string) $params['in_type'] : null;
        $inId = isset($params['in_id']) && is_numeric($params['in_id']) ? (int) $params['in_id'] : null;
        if ($inType === 'channel' && $inId) {
            if (! $channelMap->has($inId)) {
                return $emptyResult;
            }
            $query->where('channel_id', $inId);
        } elseif ($inType === 'dm' && $inId) {
            if (! $convMap->has($inId)) {
                return $emptyResult;
            }
            $query->where('conversation_id', $inId);
        } elseif ($parsed['in'] !== null) {
            $inNeedle = mb_strtolower($parsed['in'], 'UTF-8');
            $matchedChannelIds = $accessibleChannels
                ->filter(fn (ChatChannel $ch) => str_contains(mb_strtolower($ch->name, 'UTF-8'), $inNeedle)
                    || str_contains(mb_strtolower((string) $ch->slug, 'UTF-8'), $inNeedle))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            $convParticipantIds = $accessibleConvs->flatMap(fn (ChatConversation $c) => $c->participantIds())->unique()->all();
            $convUsers = $this->loadUsersByIds($convParticipantIds);
            $matchedConvIds = $accessibleConvs
                ->filter(function (ChatConversation $conv) use ($userId, $convUsers, $inNeedle) {
                    if ($conv->is_group && $conv->name && str_contains(mb_strtolower($conv->name, 'UTF-8'), $inNeedle)) {
                        return true;
                    }
                    foreach ($conv->participantIds() as $pid) {
                        if ((int) $pid === $userId) {
                            continue;
                        }
                        $u = $convUsers->get((int) $pid);
                        if ($u && str_contains(mb_strtolower($this->access->userName($u), 'UTF-8'), $inNeedle)) {
                            return true;
                        }
                    }
                    return false;
                })
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            if ($matchedChannelIds === [] && $matchedConvIds === []) {
                return $emptyResult;
            }

            $query->where(function ($sub) use ($matchedChannelIds, $matchedConvIds) {
                if ($matchedChannelIds !== [] && $matchedConvIds !== []) {
                    $sub->whereIn('channel_id', $matchedChannelIds)
                        ->orWhereIn('conversation_id', $matchedConvIds);
                } elseif ($matchedChannelIds !== []) {
                    $sub->whereIn('channel_id', $matchedChannelIds);
                } else {
                    $sub->whereIn('conversation_id', $matchedConvIds);
                }
            });
        }

        // Date range filters
        $afterBound = $this->parseSearchDateBoundary(
            isset($params['after']) && trim((string) $params['after']) !== '' ? (string) $params['after'] : $parsed['after'],
            false
        );
        $beforeBound = $this->parseSearchDateBoundary(
            isset($params['before']) && trim((string) $params['before']) !== '' ? (string) $params['before'] : $parsed['before'],
            true
        );

        if ($afterBound !== null) {
            $query->where('created_at', '>=', $afterBound);
        }
        if ($beforeBound !== null) {
            $query->where('created_at', '<=', $beforeBound);
        }

        // Keyword / phrase matching (SQL LIKE escaped)
        foreach ($parsed['terms'] as $term) {
            $likePattern = '%' . $this->escapeLike($term) . '%';
            $query->whereRaw("LOWER(COALESCE(body, '')) LIKE ? ESCAPE '!'", [$likePattern]);
        }

        $total = (clone $query)->count();
        $offset = ($page - 1) * $perPage;
        $rows = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->offset($offset)
            ->limit($perPage + 1)
            ->get();

        $hasMore = $rows->count() > $perPage;
        if ($hasMore) {
            $rows = $rows->take($perPage)->values();
        }

        // Load sender details, parent snippets for thread replies, and conversation context labels
        $parentIds = $rows->pluck('parent_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $parentsById = $parentIds === []
            ? collect()
            : ChatMessage::query()->whereIn('id', $parentIds)->get()->keyBy('id');

        $allUserIds = $rows->pluck('sender_id')
            ->merge($accessibleConvs->flatMap(fn (ChatConversation $c) => $c->participantIds()))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $senders = $this->loadUsersByIds($allUserIds);
        $presences = $this->presence->loadByUserIds($allUserIds);
        $threadSummaries = $this->loadThreadSummaries($rows);
        $viewerStates = $this->loadViewerMessageStates($rows, $userId);

        $results = $rows->map(function (ChatMessage $msg) use ($channelMap, $convMap, $userId, $senders, $presences, $threadSummaries, $viewerStates, $parentsById) {
            $serialized = $this->serializeMessage(
                $msg,
                $senders->get($msg->sender_id),
                $presences->get($msg->sender_id),
                $userId,
                $threadSummaries[$msg->id] ?? null,
                [
                    'is_saved' => ! empty($viewerStates['saved_ids'][$msg->id]),
                    'thread_subscribed' => ! empty($viewerStates['subscribed_ids'][$msg->parent_id ?: $msg->id]),
                ]
            );

            $contextType = $msg->channel_id ? 'channel' : 'dm';
            $contextId = $msg->channel_id ? (int) $msg->channel_id : (int) $msg->conversation_id;
            $contextLabel = 'Conversation';
            if ($msg->channel_id && $channelMap->has($msg->channel_id)) {
                $contextLabel = '#' . $channelMap->get($msg->channel_id)->name;
            } elseif ($msg->conversation_id && $convMap->has($msg->conversation_id)) {
                $conv = $convMap->get($msg->conversation_id);
                if ($conv->is_group) {
                    $contextLabel = $conv->name ?: 'Group chat';
                } else {
                    $otherId = $conv->otherUserId($userId);
                    $otherUser = $senders->get($otherId);
                    $contextLabel = $otherUser ? $this->access->userName($otherUser) : 'Direct Message';
                }
            }

            $serialized['context_type'] = $contextType;
            $serialized['context_id'] = $contextId;
            $serialized['context_label'] = $contextLabel;

            if ($msg->parent_id && $parentsById->has($msg->parent_id)) {
                $parent = $parentsById->get($msg->parent_id);
                $serialized['parent_preview'] = Str::limit((string) $parent->body, 110);
            } else {
                $serialized['parent_preview'] = null;
            }

            return $serialized;
        })->values()->all();

        return [
            'results' => $results,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'has_more' => $hasMore,
            'scope' => $scope,
            'filters' => [
                'terms' => $parsed['terms'],
                'from' => $parsed['from'],
                'in' => $parsed['in'],
                'after' => $afterBound?->toDateString(),
                'before' => $beforeBound?->toDateString(),
            ],
        ];
    }
}
