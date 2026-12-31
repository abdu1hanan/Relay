<?php

namespace Abdu1hanan\Relay\Http\Controllers;

use Abdu1hanan\Relay\Events\MessageReactionUpdated;
use Abdu1hanan\Relay\Events\MessageSent;
use Abdu1hanan\Relay\Events\ThreadReplyCreated;
use Abdu1hanan\Relay\Models\ChatChannel;
use Abdu1hanan\Relay\Models\ChatChannelMember;
use Abdu1hanan\Relay\Models\ChatConversation;
use Abdu1hanan\Relay\Models\ChatConversationPreference;
use Abdu1hanan\Relay\Models\ChatDraft;
use Abdu1hanan\Relay\Models\ChatMessage;
use Abdu1hanan\Relay\Models\ChatMessageReaction;
use Abdu1hanan\Relay\Models\ChatMessageReminder;
use Abdu1hanan\Relay\Models\ChatSavedMessage;
use Abdu1hanan\Relay\Models\ChatThreadSubscription;
use Abdu1hanan\Relay\Services\ChatAccessResolver;
use Abdu1hanan\Relay\Services\ChatService;
use Abdu1hanan\Relay\Services\PresenceService;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class ChatController extends Controller
{
    public function __construct(
        protected ChatService $chat,
        protected ChatAccessResolver $access,
        protected ?PresenceService $presence = null
    ) {
        $this->presence ??= app(PresenceService::class);
    }

    public function index(Request $request): View
    {
        $this->chat->dispatchDueScheduledMessages();

        /** @var Authenticatable $user */
        $user = $request->user();
        $isAdmin = $this->access->isAdmin($user);
        $this->presence->touchSeen($user);

        $bootstrap = $this->buildBootstrapPayload($user, $isAdmin);
        $deepLinkMessageId = $request->integer('message');
        if ($deepLinkMessageId > 0) {
            $resolved = $this->resolveDeepLinkPayload($user, $deepLinkMessageId);
            if ($resolved) {
                $bootstrap['deep_link'] = $resolved;
            } else {
                $bootstrap['deep_link_error'] = 'Linked message could not be found or you do not have access.';
            }
        }

        return view('relay::index', [
            'bootstrap' => $bootstrap,
            'roles' => $isAdmin ? $this->access->roles() : collect(),
            'departments' => $isAdmin ? $this->access->departments() : collect(),
            'theme' => (array) config('relay.theme', []),
            'broadcasting' => [
                'enabled' => (bool) config('relay.broadcasting.enabled', true),
                'channel_prefix' => (string) config('relay.broadcasting.channel_prefix', 'relay'),
            ],
            'presenceConfig' => [
                'heartbeat_interval_seconds' => (int) config('relay.presence.heartbeat_interval_seconds', 25),
            ],
            'logoutUrl' => config('relay.logout_url') ?: route('relay.logout', [], false),
        ]);
    }

    public function bootstrap(Request $request): JsonResponse
    {
        $this->chat->dispatchDueScheduledMessages();

        /** @var Authenticatable $user */
        $user = $request->user();

        return response()->json(
            $this->buildBootstrapPayload($user, $this->access->isAdmin($user))
        );
    }

    public function browseChannels(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $isAdmin = $this->access->isAdmin($user);
        $channels = $this->chat->browsableChannels($user);
        $unreads = $this->chat->unreadCounts($user, $channels, collect());
        $prefs = $this->chat->userNotificationPreferences($user);

        return response()->json([
            'channels' => $channels->map(
                fn (ChatChannel $channel) => $this->chat->serializeChannel(
                    $channel,
                    $user,
                    $isAdmin,
                    $unreads['channels'][$channel->id] ?? 0,
                    $prefs['channels'][$channel->id] ?? null
                )
            )->values(),
        ]);
    }

    public function joinChannel(Request $request, ChatChannel $channel): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        if ($channel->is_archived) {
            return response()->json(['message' => 'Cannot join an archived channel.'], 422);
        }

        $channel->loadMissing(['permissions', 'members']);

        if (! $this->chat->canJoinChannel($user, $channel)) {
            abort(403, 'You do not have permission to join this channel.');
        }

        try {
            $this->chat->joinChannel($user, $channel);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $channel->load(['permissions', 'members']);
        $unreads = $this->chat->unreadCounts($user, collect([$channel]), collect());

        return response()->json([
            'channel' => $this->chat->serializeChannel(
                $channel,
                $user,
                $this->access->isAdmin($user),
                $unreads['channels'][$channel->id] ?? 0,
                $this->chat->notificationPreferenceForChannel($user, $channel)
            ),
        ]);
    }

    public function leaveChannel(Request $request, ChatChannel $channel): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $channel->loadMissing(['permissions', 'members']);

        try {
            $this->chat->leaveChannel($user, $channel);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'channel_id' => $channel->id,
        ]);
    }

    public function channelMembers(Request $request, ChatChannel $channel): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $channel->loadMissing(['permissions', 'members']);

        if (! $this->chat->canViewChannel($user, $channel)) {
            abort(403, 'You do not have permission to view this channel.');
        }

        $activeMembers = $channel->members
            ->filter(fn (ChatChannelMember $m) => $m->left_at === null)
            ->values();

        $userIds = $activeMembers->pluck('user_id')->all();
        $usersById = $this->chat->loadUsersByIds($userIds);
        $presences = $this->presence->loadByUserIds($userIds);

        $roleWeight = ['owner' => 0, 'admin' => 1, 'member' => 2];

        $serialized = $activeMembers
            ->map(function (ChatChannelMember $m) use ($usersById, $presences) {
                $u = $usersById->get($m->user_id);
                $p = $presences->get($m->user_id);
                $userPayload = $u
                    ? $this->access->serializeUser($u, $p, $this->presence)
                    : [
                        'id' => (int) $m->user_id,
                        'name' => 'Unknown User',
                        'email' => null,
                        'avatar' => null,
                        'initials' => '?',
                        'presence' => 'offline',
                    ];

                return array_merge($userPayload, [
                    'role' => $m->role,
                    'joined_at' => $m->joined_at?->toIso8601String(),
                ]);
            })
            ->sortBy([
                fn (array $a, array $b) => ($roleWeight[$a['role']] ?? 9) <=> ($roleWeight[$b['role']] ?? 9),
                fn (array $a, array $b) => strcmp(mb_strtolower($a['name']), mb_strtolower($b['name'])),
            ])
            ->values();

        $viewerMembership = $this->chat->activeMembership($user, $channel);
        $canManageRoles = $this->access->isAdmin($user)
            || ($viewerMembership && in_array($viewerMembership->role, ['owner', 'admin'], true));

        return response()->json([
            'members' => $serialized,
            'can_manage_roles' => $canManageRoles,
            'viewer_role' => $viewerMembership?->role,
        ]);
    }

    public function updateChannelMemberRole(Request $request, ChatChannel $channel, int $userId): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $channel->loadMissing(['permissions', 'members']);

        $isWorkspaceAdmin = $this->access->isAdmin($user);
        $viewerMembership = $this->chat->activeMembership($user, $channel);
        $isChannelManager = $viewerMembership && in_array($viewerMembership->role, ['owner', 'admin'], true);

        if (! $isWorkspaceAdmin && ! $isChannelManager) {
            abort(403, 'You do not have permission to manage channel member roles.');
        }

        $validated = $request->validate([
            'role' => ['required', Rule::in(['owner', 'admin', 'member'])],
        ]);

        $newRole = $validated['role'];
        if ($newRole === 'owner' && ! $isWorkspaceAdmin && $viewerMembership?->role !== 'owner') {
            abort(403, 'Only a channel owner or workspace admin can assign ownership.');
        }

        try {
            DB::transaction(function () use ($channel, $userId, $newRole, $isWorkspaceAdmin, $viewerMembership) {
                $members = ChatChannelMember::query()
                    ->where('channel_id', $channel->id)
                    ->whereNull('left_at')
                    ->lockForUpdate()
                    ->get();

                $target = $members->first(fn (ChatChannelMember $m) => (int) $m->user_id === $userId);
                if (! $target) {
                    abort(404, 'Member not found in this channel.');
                }

                if ($target->role === 'owner' && $newRole !== 'owner' && ! $isWorkspaceAdmin && $viewerMembership?->role !== 'owner') {
                    abort(403, 'Only a channel owner or workspace admin can demote an owner.');
                }

                if (in_array($target->role, ['owner', 'admin'], true) && $newRole === 'member') {
                    $otherManagers = $members->filter(fn (ChatChannelMember $m) => (int) $m->user_id !== $userId
                        && in_array($m->role, ['owner', 'admin'], true))->count();

                    if ($otherManagers === 0) {
                        throw new InvalidArgumentException('Cannot demote the last owner/admin of this channel.');
                    }
                }

                $target->update(['role' => $newRole]);
            });
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $channel->load(['permissions', 'members']);
        $unreads = $this->chat->unreadCounts($user, collect([$channel]), collect());

        return response()->json([
            'ok' => true,
            'channel' => $this->chat->serializeChannel(
                $channel,
                $user,
                $isWorkspaceAdmin,
                $unreads['channels'][$channel->id] ?? 0,
                $this->chat->notificationPreferenceForChannel($user, $channel)
            ),
        ]);
    }

    public function channelMessages(Request $request, ChatChannel $channel): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        if (! $this->chat->canViewChannel($user, $channel)) {
            abort(403, 'You do not have permission to view this channel.');
        }

        $page = $this->paginateMessages(
            $request,
            ChatMessage::query()->where('channel_id', $channel->id)->whereNull('parent_id')
        );

        if (! $page) {
            return response()->json(['message' => 'Target message not found in this channel.'], 404);
        }

        if (! $request->filled('before_id') && ! $request->filled('after_id') && ! $request->boolean('peek')) {
            $this->chat->markChannelAsRead($user, $channel);
        }

        return response()->json(array_merge($page, [
            'can_post' => $this->chat->canPostInChannel($user, $channel),
        ]));
    }

    public function channelPins(Request $request, ChatChannel $channel): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        if (! $this->chat->canViewChannel($user, $channel)) {
            abort(403, 'You do not have permission to view this channel.');
        }

        return response()->json([
            'pins' => $this->serializePinnedMessages(
                ChatMessage::query()->where('channel_id', $channel->id)
            ),
        ]);
    }

    public function updateChannelNotifications(Request $request, ChatChannel $channel): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        if (! $this->chat->canViewChannel($user, $channel)) {
            abort(403, 'You do not have permission to update notifications for this channel.');
        }

        $validated = $request->validate([
            'notification_level' => ['required', Rule::in(ChatConversationPreference::LEVELS)],
        ]);

        $level = $this->chat->updateChannelNotificationPreference($user, $channel, $validated['notification_level']);

        return response()->json([
            'ok' => true,
            'channel_id' => $channel->id,
            'notification_level' => $level,
        ]);
    }

    public function sendChannelMessage(Request $request, ChatChannel $channel): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        if (! $this->chat->canPostInChannel($user, $channel)) {
            abort(403, 'You do not have permission to post in this channel.');
        }

        $validated = $request->validate(array_merge([
            'body' => ['required', 'string', 'max:5000'],
        ], $this->mentionValidationRules()));

        $body = trim($validated['body']);
        $mentions = $this->chat->sanitizeMentions($validated['mentions'] ?? [], $body);

        $userId = (int) $user->getAuthIdentifier();
        $message = ChatMessage::create([
            'channel_id' => $channel->id,
            'sender_id' => $userId,
            'body' => $body,
            'mentions' => $mentions,
        ]);

        $this->chat->markChannelAsRead($user, $channel);

        $myPresence = $this->presence->loadByUserIds([$userId])->get($userId);
        $payload = $this->chat->serializeMessage($message, $user, $myPresence);
        $this->dispatchBroadcast($message, $payload);

        return response()->json(['message' => $payload], 201);
    }

    public function markChannelRead(Request $request, ChatChannel $channel): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        if (! $this->chat->canViewChannel($user, $channel)) {
            abort(403);
        }

        $this->chat->markChannelAsRead($user, $channel);

        return response()->json(['ok' => true]);
    }

    public function dmMessages(Request $request, ChatConversation $conversation): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();

        if (! $conversation->includesUser($userId)) {
            abort(403, 'You do not have access to this conversation.');
        }

        $page = $this->paginateMessages(
            $request,
            ChatMessage::query()->where('conversation_id', $conversation->id)->whereNull('parent_id')
        );

        if (! $page) {
            return response()->json(['message' => 'Target message not found in this conversation.'], 404);
        }

        if (! $request->filled('before_id') && ! $request->filled('after_id') && ! $request->boolean('peek')) {
            $this->chat->markDmAsRead($user, $conversation);
        }

        return response()->json($page);
    }

    public function dmPins(Request $request, ChatConversation $conversation): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        if (! $conversation->includesUser((int) $user->getAuthIdentifier())) {
            abort(403, 'You do not have access to this conversation.');
        }

        return response()->json([
            'pins' => $this->serializePinnedMessages(
                ChatMessage::query()->where('conversation_id', $conversation->id)
            ),
        ]);
    }

    public function updateDmNotifications(Request $request, ChatConversation $conversation): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        if (! $conversation->includesUser((int) $user->getAuthIdentifier())) {
            abort(403, 'You do not have access to this conversation.');
        }

        $validated = $request->validate([
            'notification_level' => ['required', Rule::in(ChatConversationPreference::LEVELS)],
        ]);

        $level = $this->chat->updateDmNotificationPreference($user, $conversation, $validated['notification_level']);

        return response()->json([
            'ok' => true,
            'conversation_id' => $conversation->id,
            'notification_level' => $level,
        ]);
    }

    public function sendDmMessage(Request $request, ChatConversation $conversation): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();

        if (! $conversation->includesUser($userId)) {
            abort(403, 'You do not have access to this conversation.');
        }

        $validated = $request->validate(array_merge([
            'body' => ['required', 'string', 'max:5000'],
        ], $this->mentionValidationRules()));

        $body = trim($validated['body']);
        $mentions = $this->chat->sanitizeMentions($validated['mentions'] ?? [], $body);

        $message = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $userId,
            'body' => $body,
            'mentions' => $mentions,
        ]);

        $conversation->update(['last_message_at' => now()]);
        $this->chat->markDmAsRead($user, $conversation);

        $myPresence = $this->presence->loadByUserIds([$userId])->get($userId);
        $payload = $this->chat->serializeMessage($message, $user, $myPresence);
        $this->dispatchBroadcast($message, $payload);

        return response()->json(['message' => $payload], 201);
    }

    public function markDmRead(Request $request, ChatConversation $conversation): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        if (! $conversation->includesUser((int) $user->getAuthIdentifier())) {
            abort(403);
        }

        $this->chat->markDmAsRead($user, $conversation);

        return response()->json(['ok' => true]);
    }

    public function startDm(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();

        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', 'required_without_all:user_ids,department_id'],
            'user_ids' => ['nullable', 'array', 'min:1', 'required_without_all:user_id,department_id'],
            'user_ids.*' => ['integer'],
            'department_id' => ['nullable', 'integer', 'required_without_all:user_id,user_ids'],
            'name' => ['nullable', 'string', 'max:120'],
        ]);

        $userClass = $this->access->userModelClass();
        if (! class_exists($userClass)) {
            abort(500, 'Host user model is not configured.');
        }

        $deduplicated = false;
        $groupName = $validated['name'] ?? null;

        try {
            if (! empty($validated['department_id'])) {
                $deptId = (int) $validated['department_id'];
                if (! $this->access->departmentModelClass()) {
                    return response()->json(['message' => 'Departments are not configured in this workspace.'], 422);
                }

                $department = $this->access->findDepartment($deptId);
                if (! $department) {
                    abort(404, 'Department not found.');
                }

                $deptMembers = $this->access->eligibleUsersInDepartment($deptId, $userId);
                if ($deptMembers->isEmpty()) {
                    return response()->json(['message' => 'No other Relay members belong to this department.'], 422);
                }

                $result = $this->chat->findOrCreateGroupConversation(
                    $user,
                    $deptMembers->all(),
                    $groupName ?: $department['name']
                );
                $conversation = $result['conversation'];
                $deduplicated = $result['deduplicated'];
            } else {
                $requestedIds = ! empty($validated['user_ids'])
                    ? array_values(array_unique(array_map('intval', $validated['user_ids'])))
                    : [(int) $validated['user_id']];

                $otherIds = array_values(array_filter($requestedIds, fn (int $id) => $id !== $userId));
                if ($otherIds === []) {
                    return response()->json(['message' => 'Cannot start a direct message with yourself.'], 422);
                }

                $keyName = (new $userClass())->getKeyName();
                $targets = $userClass::query()->whereIn($keyName, $otherIds)->get()->keyBy($keyName);

                if ($targets->count() !== count($otherIds)) {
                    abort(404, 'One or more selected users were not found.');
                }

                if (count($otherIds) === 1) {
                    $target = $targets->first();
                    if (! $target instanceof Authenticatable) {
                        abort(404, 'User not found.');
                    }
                    $one = min($userId, (int) $target->getAuthIdentifier());
                    $two = max($userId, (int) $target->getAuthIdentifier());
                    $deduplicated = ChatConversation::query()
                        ->where('user_one_id', $one)
                        ->where('user_two_id', $two)
                        ->exists();
                    $conversation = $this->chat->getOrCreateConversation($user, $target);
                } else {
                    $result = $this->chat->findOrCreateGroupConversation(
                        $user,
                        $targets->values()->all(),
                        $groupName
                    );
                    $conversation = $result['conversation'];
                    $deduplicated = $result['deduplicated'];
                }
            }
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $participantIds = $conversation->participantIds();
        $usersById = $this->chat->loadUsersByIds($participantIds);
        $presences = $this->presence->loadByUserIds($participantIds);

        return response()->json([
            'conversation' => $this->chat->serializeConversation(
                $conversation,
                $userId,
                $usersById,
                $presences,
                null,
                0,
                $this->chat->notificationPreferenceForConversation($user, $conversation)
            ),
            'deduplicated' => $deduplicated,
        ]);
    }

    public function eligibleUsers(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $search = $request->string('q')->toString();

        $users = $this->access->eligibleUsers(
            search: $search !== '' ? $search : null,
            excludeUserId: (int) $user->getAuthIdentifier()
        );

        $presences = $this->presence->loadByUserIds(
            $users->map(fn ($u) => (int) $u->getKey())->all()
        );

        return response()->json([
            'users' => $users->map(
                fn ($u) => $this->access->serializeUser($u, $presences->get((int) $u->getKey()), $this->presence)
            )->values(),
        ]);
    }

    public function updateMessage(Request $request, ChatMessage $message): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        if ((int) $message->sender_id !== (int) $user->getAuthIdentifier()) {
            abort(403, 'You can only edit your own messages.');
        }

        $hasForwardSnapshot = is_array($message->forward_metadata) && $message->forward_metadata !== [];
        $validated = $request->validate(array_merge([
            'body' => [$hasForwardSnapshot ? 'nullable' : 'required', 'string', 'max:5000'],
        ], $this->mentionValidationRules()));

        $body = trim((string) ($validated['body'] ?? ''));
        if (! $hasForwardSnapshot && $body === '') {
            return response()->json([
                'message' => 'Message body cannot be empty.',
                'errors' => ['body' => ['Message body cannot be empty.']],
            ], 422);
        }

        $mentions = array_key_exists('mentions', $validated)
            ? $this->chat->sanitizeMentions($validated['mentions'] ?? [], $body)
            : $this->chat->sanitizeMentions($message->mentions ?? [], $body);

        $message->update([
            'body' => $body,
            'mentions' => $mentions,
            'edited_at' => now(),
        ]);

        $userId = (int) $user->getAuthIdentifier();
        $myPresence = $this->presence->loadByUserIds([$userId])->get($userId);
        $fresh = $message->fresh(['reactions']);
        $summary = $fresh->parent_id === null ? $this->chat->buildThreadSummaryForParent($fresh->id) : null;

        return response()->json([
            'message' => $this->chat->serializeMessage($fresh, $user, $myPresence, $userId, $summary),
        ]);
    }

    public function deleteMessage(Request $request, ChatMessage $message): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();

        $this->assertCanViewMessage($user, $message);

        if ((int) $message->sender_id !== $userId && ! $this->access->isAdmin($user)) {
            abort(403, 'You do not have permission to delete this message.');
        }

        $response = $this->chat->deleteMessageTransactionally($message);

        return response()->json($response);
    }

    public function createCodeChannelFromMessage(Request $request, ChatMessage $message): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();

        $this->assertCanViewMessage($user, $message);

        if (! $this->access->canCreateCodeChannel($user)) {
            abort(403, 'You do not have permission to create a code channel.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'visibility' => ['nullable', 'in:public,private'],
            'language' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $created = $this->chat->createCodeChannelFromMessage($user, $message, $validated);
        $channel = $created['channel'];
        $seededMessage = $created['message'];
        $isAdmin = $this->access->isAdmin($user);

        $senders = $this->chat->loadUsersByIds([$userId]);
        $presences = $this->presence->loadByUserIds([$userId]);

        $serializedChannel = $this->chat->serializeChannel($channel, $user, $isAdmin, 0, null);
        $serializedMessage = $this->chat->serializeMessage(
            $seededMessage,
            $senders->get($userId),
            $presences->get($userId),
            $userId,
            null,
            ['is_saved' => false, 'thread_subscribed' => false]
        );

        return response()->json([
            'channel' => $serializedChannel,
            'message' => $serializedMessage,
        ], 201);
    }

    public function appActionsIndex(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        return response()->json([
            'actions' => $this->chat->registeredAppActions($user),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:300'],
            'scope' => ['nullable', 'in:all,messages,threads,pinned'],
            'from_user_id' => ['nullable', 'integer', 'min:1'],
            'in_type' => ['nullable', 'in:channel,dm'],
            'in_id' => ['nullable', 'integer', 'min:1'],
            'after' => ['nullable', 'date'],
            'before' => ['nullable', 'date'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return response()->json(
            $this->chat->searchMessages($user, $validated)
        );
    }

    public function executeAppAction(Request $request, ChatMessage $message, string $actionId): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        $this->assertCanViewMessage($user, $message);

        $validated = $request->validate([
            'input' => ['nullable', 'string', 'max:2000'],
            'options' => ['nullable', 'array'],
        ]);

        $outcome = $this->chat->executeAppAction($user, $message, $actionId, $validated);
        if ($outcome === null) {
            return response()->json([
                'message' => 'App action not found or unavailable for your account.',
            ], 404);
        }

        return response()->json($outcome);
    }

    public function togglePin(Request $request, ChatMessage $message): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();

        if ($message->channel_id) {
            $channel = ChatChannel::query()->with('permissions')->findOrFail($message->channel_id);
            if (! $this->chat->canViewChannel($user, $channel)) {
                abort(403);
            }
        } elseif ($message->conversation_id) {
            $conversation = ChatConversation::query()->findOrFail($message->conversation_id);
            if (! $conversation->includesUser($userId)) {
                abort(403);
            }
        }

        $nextPinned = ! (bool) $message->is_pinned;
        $message->update([
            'is_pinned' => $nextPinned,
            'pinned_by' => $nextPinned ? $userId : null,
            'pinned_at' => $nextPinned ? now() : null,
        ]);

        $senders = $this->chat->loadUsersByIds([$message->sender_id]);
        $presences = $this->presence->loadByUserIds([$message->sender_id]);
        $fresh = $message->fresh(['reactions']);
        $summary = $fresh->parent_id === null ? $this->chat->buildThreadSummaryForParent($fresh->id) : null;

        return response()->json([
            'message' => $this->chat->serializeMessage(
                $fresh,
                $senders->get($message->sender_id),
                $presences->get($message->sender_id),
                $userId,
                $summary
            ),
        ]);
    }

    public function threadReplies(Request $request, ChatMessage $message): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();
        $parent = $message->parent_id
            ? ChatMessage::query()->with('reactions')->findOrFail($message->parent_id)
            : $message->loadMissing('reactions');

        $canPost = true;
        if ($parent->channel_id) {
            $channel = ChatChannel::query()->with(['permissions', 'members'])->findOrFail($parent->channel_id);
            if (! $this->chat->canViewChannel($user, $channel)) {
                abort(403, 'You do not have permission to view this thread.');
            }
            $canPost = $this->chat->canPostInChannel($user, $channel);
        } elseif ($parent->conversation_id) {
            $conversation = ChatConversation::query()->with('participants')->findOrFail($parent->conversation_id);
            if (! $conversation->includesUser($userId)) {
                abort(403, 'You do not have access to this conversation.');
            }
        } else {
            abort(404);
        }

        $page = $this->paginateMessages(
            $request,
            ChatMessage::query()->where('parent_id', $parent->id)
        );

        $parentSenders = $this->chat->loadUsersByIds([$parent->sender_id]);
        $parentPresences = $this->presence->loadByUserIds([$parent->sender_id]);
        $parentSummary = $this->chat->buildThreadSummaryForParent($parent->id);

        return response()->json([
            'parent' => $this->chat->serializeMessage(
                $parent,
                $parentSenders->get($parent->sender_id),
                $parentPresences->get($parent->sender_id),
                $userId,
                $parentSummary
            ),
            'replies' => $page['messages'] ?? [],
            'has_more_older' => (bool) ($page['has_more_older'] ?? false),
            'has_more_newer' => (bool) ($page['has_more_newer'] ?? false),
            'can_post' => $canPost,
        ]);
    }

    public function sendThreadReply(Request $request, ChatMessage $message): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();
        $parent = $message->parent_id
            ? ChatMessage::query()->findOrFail($message->parent_id)
            : $message;

        if ($parent->channel_id) {
            $channel = ChatChannel::query()->with(['permissions', 'members'])->findOrFail($parent->channel_id);
            if ($channel->is_archived) {
                return response()->json(['message' => 'Cannot reply in an archived channel.'], 422);
            }
            if (! $this->chat->canPostInChannel($user, $channel)) {
                abort(403, 'You do not have permission to reply in this channel.');
            }
        } elseif ($parent->conversation_id) {
            $conversation = ChatConversation::query()->with('participants')->findOrFail($parent->conversation_id);
            if (! $conversation->includesUser($userId)) {
                abort(403, 'You do not have access to this conversation.');
            }
        } else {
            abort(404);
        }

        $validated = $request->validate(array_merge([
            'body' => ['required', 'string', 'max:5000'],
        ], $this->mentionValidationRules()));

        $body = trim($validated['body']);
        if ($body === '') {
            return response()->json([
                'message' => 'Reply body cannot be empty.',
                'errors' => ['body' => ['Reply body cannot be empty.']],
            ], 422);
        }

        $mentions = $this->chat->sanitizeMentions($validated['mentions'] ?? [], $body);

        $reply = ChatMessage::create([
            'channel_id' => $parent->channel_id,
            'conversation_id' => $parent->conversation_id,
            'parent_id' => $parent->id,
            'sender_id' => $userId,
            'body' => $body,
            'mentions' => $mentions,
        ]);

        $myPresence = $this->presence->loadByUserIds([$userId])->get($userId);
        $replyPayload = $this->chat->serializeMessage($reply, $user, $myPresence, $userId);
        $summary = $this->chat->buildThreadSummaryForParent($parent->id);

        $this->dispatchThreadReplyBroadcast($parent, $replyPayload, $summary);

        return response()->json([
            'reply' => $replyPayload,
            'parent_summary' => $summary,
        ], 201);
    }

    public function forwardMessage(Request $request, ChatMessage $message): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();

        // 1. Verify read permission on the source message
        if ($message->channel_id) {
            $sourceChannel = ChatChannel::query()->with(['permissions', 'members'])->findOrFail($message->channel_id);
            if (! $this->chat->canViewChannel($user, $sourceChannel)) {
                abort(403, 'You do not have permission to forward this message.');
            }
        } elseif ($message->conversation_id) {
            $sourceConv = ChatConversation::query()->with('participants')->findOrFail($message->conversation_id);
            if (! $sourceConv->includesUser($userId)) {
                abort(403, 'You do not have permission to forward this message.');
            }
        } else {
            abort(404);
        }

        $validated = $request->validate(array_merge([
            'channel_id' => ['nullable', 'integer', 'required_without:conversation_id'],
            'conversation_id' => ['nullable', 'integer', 'required_without:channel_id'],
            'note' => ['nullable', 'string', 'max:5000'],
        ], $this->mentionValidationRules()));

        $targetChannel = null;
        $targetConversation = null;

        // 2. Verify write permission on the target conversation
        if (! empty($validated['channel_id'])) {
            $targetChannel = ChatChannel::query()->with(['permissions', 'members'])->findOrFail($validated['channel_id']);
            if ($targetChannel->is_archived) {
                return response()->json(['message' => 'Cannot forward messages to an archived channel.'], 422);
            }
            if (! $this->chat->canPostInChannel($user, $targetChannel)) {
                abort(403, 'You do not have permission to post in the target channel.');
            }
        } elseif (! empty($validated['conversation_id'])) {
            $targetConversation = ChatConversation::query()->with('participants')->findOrFail($validated['conversation_id']);
            if (! $targetConversation->includesUser($userId)) {
                abort(403, 'You do not have access to the target conversation.');
            }
        }

        $note = trim((string) ($validated['note'] ?? ''));
        $mentions = $this->chat->sanitizeMentions($validated['mentions'] ?? [], $note);
        $snapshot = $this->chat->buildForwardSnapshot($message, $user);

        $forwarded = ChatMessage::create([
            'channel_id' => $targetChannel?->id,
            'conversation_id' => $targetConversation?->id,
            'forwarded_from_message_id' => $message->id,
            'sender_id' => $userId,
            'body' => $note,
            'mentions' => $mentions,
            'forward_metadata' => $snapshot,
        ]);

        if ($targetChannel) {
            $this->chat->markChannelAsRead($user, $targetChannel);
        } elseif ($targetConversation) {
            $targetConversation->update(['last_message_at' => now()]);
            $this->chat->markDmAsRead($user, $targetConversation);
        }

        $myPresence = $this->presence->loadByUserIds([$userId])->get($userId);
        $payload = $this->chat->serializeMessage($forwarded, $user, $myPresence, $userId);
        $this->dispatchBroadcast($forwarded, $payload);

        return response()->json([
            'message' => $payload,
        ], 201);
    }

    public function markMessageUnread(Request $request, ChatMessage $message): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $this->assertCanViewMessage($user, $message);

        $result = $this->chat->markUnreadFromMessage($user, $message);

        return response()->json([
            'ok' => true,
            'channel_id' => $message->channel_id,
            'conversation_id' => $message->conversation_id,
            'unread_count' => $result['unread_count'],
            'unread_from_message_id' => $result['unread_from_message_id'],
        ]);
    }

    public function toggleSaveMessage(Request $request, ChatMessage $message): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();
        $this->assertCanViewMessage($user, $message);

        $saved = DB::transaction(function () use ($userId, $message) {
            $existing = ChatSavedMessage::query()
                ->where('user_id', $userId)
                ->where('message_id', $message->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $existing->delete();
                return false;
            }

            try {
                ChatSavedMessage::create([
                    'user_id' => $userId,
                    'message_id' => $message->id,
                    'created_at' => now(),
                ]);
                return true;
            } catch (QueryException $e) {
                return true;
            }
        });

        return response()->json([
            'ok' => true,
            'message_id' => $message->id,
            'saved' => $saved,
        ]);
    }

    public function savedIndex(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();

        $bookmarks = ChatSavedMessage::query()
            ->with('message.reactions')
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->get()
            ->filter(fn (ChatSavedMessage $bm) => $bm->message !== null && $this->canViewMessage($user, $bm->message))
            ->values();

        $messages = $bookmarks->map(fn (ChatSavedMessage $bm) => $bm->message);
        $senderIds = $messages->pluck('sender_id')->all();
        $senders = $this->chat->loadUsersByIds($senderIds);
        $presences = $this->presence->loadByUserIds($senderIds);
        $threadSummaries = $this->chat->loadThreadSummaries($messages);
        $viewerStates = $this->chat->loadViewerMessageStates($messages, $userId);

        $savedPayload = $bookmarks->map(function (ChatSavedMessage $bm) use ($senders, $presences, $userId, $threadSummaries, $viewerStates) {
            $msg = $bm->message;
            $serialized = $this->chat->serializeMessage(
                $msg,
                $senders->get($msg->sender_id),
                $presences->get($msg->sender_id),
                $userId,
                $threadSummaries[$msg->id] ?? null,
                [
                    'is_saved' => true,
                    'thread_subscribed' => ! empty($viewerStates['subscribed_ids'][$msg->parent_id ?: $msg->id]),
                ]
            );
            $serialized['saved_at'] = $bm->created_at?->copy()->utc()->toIso8601String();
            return $serialized;
        })->values();

        return response()->json([
            'saved' => $savedPayload,
        ]);
    }

    public function remindersIndex(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $synced = $this->chat->syncUserReminders((int) $user->getAuthIdentifier());

        return response()->json($synced);
    }

    public function storeReminder(Request $request, ChatMessage $message): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();
        $this->assertCanViewMessage($user, $message);

        $validated = $request->validate([
            'remind_at' => ['required', 'date'],
            'timezone' => ['nullable', 'string', 'timezone:all'],
        ]);

        $remindAt = $this->normalizeScheduledAt(
            (string) $validated['remind_at'],
            $validated['timezone'] ?? null
        );

        if (! $remindAt || $remindAt->lessThanOrEqualTo(now())) {
            return response()->json([
                'message' => 'Reminder time must be in the future.',
                'errors' => ['remind_at' => ['Reminder time must be in the future.']],
            ], 422);
        }

        $reminder = ChatMessageReminder::create([
            'user_id' => $userId,
            'message_id' => $message->id,
            'remind_at' => $remindAt,
        ]);

        $senders = $this->chat->loadUsersByIds([$message->sender_id]);
        $sender = $senders->get($message->sender_id);

        return response()->json([
            'reminder' => [
                'id' => $reminder->id,
                'message_id' => $reminder->message_id,
                'channel_id' => $message->channel_id,
                'conversation_id' => $message->conversation_id,
                'parent_id' => $message->parent_id ? (int) $message->parent_id : null,
                'message_body' => (string) ($message->body ?: ($message->forward_metadata['body'] ?? '')),
                'sender_name' => $sender ? $this->access->userName($sender) : 'User',
                'remind_at' => $reminder->remind_at?->copy()->utc()->toIso8601String(),
                'notified_at' => null,
                'is_due' => false,
            ],
        ], 201);
    }

    public function dismissReminder(Request $request, ChatMessageReminder $reminder): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        if ((int) $reminder->user_id !== (int) $user->getAuthIdentifier()) {
            abort(403);
        }

        $reminder->update(['dismissed_at' => now()]);

        return response()->json(['ok' => true, 'id' => $reminder->id]);
    }

    public function deleteReminder(Request $request, ChatMessageReminder $reminder): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        if ((int) $reminder->user_id !== (int) $user->getAuthIdentifier()) {
            abort(403);
        }

        $id = $reminder->id;
        $reminder->delete();

        return response()->json(['ok' => true, 'id' => $id]);
    }

    public function toggleThreadSubscription(Request $request, ChatMessage $message): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();
        $target = $message->parent_id
            ? ChatMessage::query()->findOrFail($message->parent_id)
            : $message;

        $this->assertCanViewMessage($user, $target);

        $validated = $request->validate([
            'subscribed' => ['sometimes', 'boolean'],
        ]);

        $subscribed = DB::transaction(function () use ($target, $userId, $validated) {
            $existing = ChatThreadSubscription::query()
                ->where('message_id', $target->id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            $nextState = array_key_exists('subscribed', $validated)
                ? (bool) $validated['subscribed']
                : ($existing ? ! (bool) $existing->is_subscribed : true);

            if ($existing) {
                $existing->update(['is_subscribed' => $nextState]);
                return $nextState;
            }

            try {
                ChatThreadSubscription::create([
                    'message_id' => $target->id,
                    'user_id' => $userId,
                    'is_subscribed' => $nextState,
                ]);
                return $nextState;
            } catch (QueryException $e) {
                ChatThreadSubscription::query()
                    ->where('message_id', $target->id)
                    ->where('user_id', $userId)
                    ->update(['is_subscribed' => $nextState]);
                return $nextState;
            }
        });

        return response()->json([
            'ok' => true,
            'message_id' => $target->id,
            'subscribed' => $subscribed,
        ]);
    }

    public function toggleReaction(Request $request, ChatMessage $message): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();

        if ($message->channel_id) {
            $channel = ChatChannel::query()->with(['permissions', 'members'])->findOrFail($message->channel_id);
            if (! $this->chat->canViewChannel($user, $channel)) {
                abort(403, 'You do not have permission to react in this channel.');
            }
            if ($channel->is_archived) {
                return response()->json(['message' => 'Cannot react to messages in an archived channel.'], 422);
            }
        } elseif ($message->conversation_id) {
            $conversation = ChatConversation::query()->with('participants')->findOrFail($message->conversation_id);
            if (! $conversation->includesUser($userId)) {
                abort(403, 'You do not have access to this conversation.');
            }
        } else {
            abort(404);
        }

        $validated = $request->validate([
            'emoji' => ['required', 'string', 'max:32'],
        ]);

        $emoji = trim(strip_tags((string) $validated['emoji']));
        $emoji = preg_replace('/[\x00-\x1F\x7F]/u', '', $emoji) ?? '';
        if ($emoji === '' || mb_strlen($emoji) > 32) {
            return response()->json([
                'message' => 'Please provide a valid emoji reaction.',
                'errors' => ['emoji' => ['Please provide a valid emoji reaction.']],
            ], 422);
        }

        $added = DB::transaction(function () use ($message, $userId, $emoji) {
            $existing = ChatMessageReaction::query()
                ->where('message_id', $message->id)
                ->where('user_id', $userId)
                ->where('emoji', $emoji)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $existing->delete();
                return false;
            }

            try {
                ChatMessageReaction::create([
                    'message_id' => $message->id,
                    'user_id' => $userId,
                    'emoji' => $emoji,
                ]);
                return true;
            } catch (QueryException $e) {
                return true;
            }
        });

        $rows = ChatMessageReaction::query()
            ->where('message_id', $message->id)
            ->orderBy('id')
            ->get();

        $broadcastReactions = $this->chat->aggregateMessageReactions($rows, null);
        $viewerReactions = $this->chat->aggregateMessageReactions($rows, $userId);

        $this->dispatchReactionBroadcast($message, $broadcastReactions);

        return response()->json([
            'ok' => true,
            'message_id' => $message->id,
            'emoji' => $emoji,
            'added' => $added,
            'reactions' => $viewerReactions,
        ]);
    }

    public function draftsIndex(Request $request): JsonResponse
    {
        $this->chat->dispatchDueScheduledMessages();

        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();

        $draftsAndScheduled = ChatDraft::query()
            ->where('user_id', $userId)
            ->orderByDesc('updated_at')
            ->get();

        $sentMessages = ChatMessage::query()
            ->with('reactions')
            ->where('sender_id', $userId)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json([
            'drafts' => $draftsAndScheduled->where('status', 'draft')->values()->map(fn (ChatDraft $d) => $this->serializeDraft($d)),
            'scheduled' => $draftsAndScheduled->where('status', 'scheduled')->sortBy('scheduled_at')->values()->map(fn (ChatDraft $d) => $this->serializeDraft($d)),
            'sent' => $sentMessages->map(fn (ChatMessage $m) => $this->chat->serializeMessage($m, $user, null, $userId))->values(),
        ]);
    }

    public function storeDraft(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();

        $validated = $request->validate(array_merge([
            'channel_id' => ['nullable', 'integer', 'required_without:conversation_id'],
            'conversation_id' => ['nullable', 'integer', 'required_without:channel_id'],
            'body' => ['required', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(['draft', 'scheduled'])],
            'scheduled_at' => ['nullable', 'date', 'required_if:status,scheduled'],
            'timezone' => ['nullable', 'string', 'timezone:all'],
            'auto_save' => ['sometimes', 'boolean'],
        ], $this->mentionValidationRules()));

        $body = trim($validated['body']);
        if ($body === '') {
            return response()->json([
                'message' => 'Message body cannot be empty.',
                'errors' => ['body' => ['Message body cannot be empty.']],
            ], 422);
        }

        if (! empty($validated['channel_id'])) {
            $channel = ChatChannel::query()->with(['permissions', 'members'])->findOrFail($validated['channel_id']);
            if ($channel->is_archived) {
                return response()->json(['message' => 'Cannot save or schedule messages in an archived channel.'], 422);
            }
            if (! $this->chat->canPostInChannel($user, $channel)) {
                abort(403, 'You do not have permission to post in this channel.');
            }
        }

        if (! empty($validated['conversation_id'])) {
            $conversation = ChatConversation::query()->with('participants')->findOrFail($validated['conversation_id']);
            if (! $conversation->includesUser($userId)) {
                abort(403, 'You do not have access to this conversation.');
            }
        }

        $status = $validated['status'] ?? 'draft';
        $scheduledAt = null;
        if ($status === 'scheduled') {
            $scheduledAt = $this->normalizeScheduledAt(
                (string) ($validated['scheduled_at'] ?? ''),
                $validated['timezone'] ?? null
            );
            if (! $scheduledAt || $scheduledAt->lessThanOrEqualTo(now())) {
                return response()->json([
                    'message' => 'Scheduled time must be in the future.',
                    'errors' => ['scheduled_at' => ['Scheduled time must be in the future.']],
                ], 422);
            }
        }

        $mentions = $this->chat->sanitizeMentions($validated['mentions'] ?? [], $body);

        if (! empty($validated['auto_save']) && $status === 'draft') {
            $existing = ChatDraft::query()
                ->where('user_id', $userId)
                ->where('status', 'draft')
                ->when(
                    ! empty($validated['channel_id']),
                    fn ($q) => $q->where('channel_id', (int) $validated['channel_id'])->whereNull('conversation_id'),
                    fn ($q) => $q->where('conversation_id', (int) $validated['conversation_id'])->whereNull('channel_id')
                )
                ->orderByDesc('updated_at')
                ->first();

            if ($existing) {
                $existing->update([
                    'body' => $body,
                    'mentions' => $mentions,
                ]);

                return response()->json(['draft' => $this->serializeDraft($existing->fresh())], 200);
            }
        }

        $draft = ChatDraft::create([
            'user_id' => $userId,
            'channel_id' => $validated['channel_id'] ?? null,
            'conversation_id' => $validated['conversation_id'] ?? null,
            'body' => $body,
            'mentions' => $mentions,
            'status' => $status,
            'scheduled_at' => $scheduledAt,
            'failed_at' => null,
            'failure_reason' => null,
        ]);

        return response()->json(['draft' => $this->serializeDraft($draft)], 201);
    }

    public function updateDraft(Request $request, ChatDraft $draft): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();

        if ((int) $draft->user_id !== $userId) {
            abort(403);
        }

        $validated = $request->validate(array_merge([
            'body' => ['sometimes', 'required', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(['draft', 'scheduled'])],
            'scheduled_at' => ['nullable', 'date'],
            'timezone' => ['nullable', 'string', 'timezone:all'],
        ], $this->mentionValidationRules()));

        $status = $validated['status'] ?? $draft->status;
        $body = isset($validated['body']) ? trim($validated['body']) : trim((string) $draft->body);
        if ($body === '') {
            return response()->json([
                'message' => 'Message body cannot be empty.',
                'errors' => ['body' => ['Message body cannot be empty.']],
            ], 422);
        }

        if ($status === 'scheduled') {
            if ($draft->channel_id) {
                $channel = ChatChannel::query()->with(['permissions', 'members'])->find($draft->channel_id);
                if (! $channel || $channel->is_archived) {
                    return response()->json(['message' => 'Cannot schedule messages in an archived channel.'], 422);
                }
                if (! $this->chat->canPostInChannel($user, $channel)) {
                    abort(403, 'You do not have permission to post in this channel.');
                }
            } elseif ($draft->conversation_id) {
                $conversation = ChatConversation::query()->with('participants')->find($draft->conversation_id);
                if (! $conversation || ! $conversation->includesUser($userId)) {
                    abort(403, 'You do not have access to this conversation.');
                }
            }
        }

        $scheduledAt = $draft->scheduled_at;
        if (array_key_exists('scheduled_at', $validated)) {
            $scheduledAt = $validated['scheduled_at']
                ? $this->normalizeScheduledAt((string) $validated['scheduled_at'], $validated['timezone'] ?? null)
                : null;
        }

        if ($status === 'scheduled') {
            if (! $scheduledAt) {
                return response()->json([
                    'message' => 'A scheduled date and time is required.',
                    'errors' => ['scheduled_at' => ['A scheduled date and time is required.']],
                ], 422);
            }
            if (array_key_exists('scheduled_at', $validated) || $draft->status !== 'scheduled' || $draft->failed_at !== null) {
                if ($scheduledAt->lessThanOrEqualTo(now())) {
                    return response()->json([
                        'message' => 'Scheduled time must be in the future.',
                        'errors' => ['scheduled_at' => ['Scheduled time must be in the future.']],
                    ], 422);
                }
            }
        }

        $mentions = array_key_exists('mentions', $validated)
            ? $this->chat->sanitizeMentions($validated['mentions'] ?? [], $body)
            : $this->chat->sanitizeMentions($draft->mentions ?? [], $body);

        $draft->update([
            'body' => $body,
            'mentions' => $mentions,
            'status' => $status,
            'scheduled_at' => $status === 'scheduled' ? $scheduledAt : null,
            'failed_at' => null,
            'failure_reason' => null,
        ]);

        return response()->json(['draft' => $this->serializeDraft($draft->fresh())]);
    }

    public function deleteDraft(Request $request, ChatDraft $draft): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        if ((int) $draft->user_id !== (int) $user->getAuthIdentifier()) {
            abort(403);
        }

        $id = $draft->id;
        $draft->delete();

        return response()->json(['ok' => true, 'id' => $id]);
    }

    public function sendDraftNow(Request $request, int $draft): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();
        $idempotencyKey = trim((string) ($request->header('X-Idempotency-Key') ?: $request->input('idempotency_key', '')));
        $cacheKey = $idempotencyKey !== ''
            ? 'relay:send_draft:' . $userId . ':' . $draft . ':' . sha1($idempotencyKey)
            : null;

        if ($cacheKey && ($cached = Cache::get($cacheKey))) {
            return response()->json($cached, 200);
        }

        $outcome = DB::transaction(function () use ($draft, $user, $userId) {
            $locked = ChatDraft::query()
                ->where('id', $draft)
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                return ['status' => 'already_sent'];
            }

            if ((int) $locked->user_id !== $userId) {
                abort(403);
            }

            if ($locked->channel_id) {
                $channel = ChatChannel::query()->with(['permissions', 'members'])->find($locked->channel_id);
                if (! $channel || $channel->is_archived) {
                    $reason = 'Target channel is archived or unavailable.';
                    if ($locked->status === 'scheduled') {
                        $locked->update(['failed_at' => now(), 'failure_reason' => $reason]);
                    }
                    return ['status' => 'error', 'code' => 422, 'message' => $reason, 'draft' => $locked->fresh()];
                }
                if (! $this->chat->canPostInChannel($user, $channel)) {
                    $reason = 'You do not have permission to post in this channel.';
                    if ($locked->status === 'scheduled') {
                        $locked->update(['failed_at' => now(), 'failure_reason' => $reason]);
                    }
                    return ['status' => 'error', 'code' => 403, 'message' => $reason, 'draft' => $locked->fresh()];
                }
            } elseif ($locked->conversation_id) {
                $conversation = ChatConversation::query()->with('participants')->find($locked->conversation_id);
                if (! $conversation || ! $conversation->includesUser($userId)) {
                    $reason = 'You do not have access to this conversation.';
                    if ($locked->status === 'scheduled') {
                        $locked->update(['failed_at' => now(), 'failure_reason' => $reason]);
                    }
                    return ['status' => 'error', 'code' => 403, 'message' => $reason, 'draft' => $locked->fresh()];
                }
            }

            $body = trim((string) $locked->body);
            if ($body === '') {
                return ['status' => 'error', 'code' => 422, 'message' => 'Message body cannot be empty.', 'draft' => $locked];
            }

            $message = ChatMessage::create([
                'channel_id' => $locked->channel_id,
                'conversation_id' => $locked->conversation_id,
                'sender_id' => $userId,
                'body' => $body,
                'mentions' => $this->chat->sanitizeMentions($locked->mentions ?? [], $body),
            ]);

            if ($locked->conversation_id) {
                ChatConversation::query()
                    ->where('id', $locked->conversation_id)
                    ->update(['last_message_at' => now()]);
            }

            $locked->delete();

            return ['status' => 'sent', 'message' => $message];
        });

        if ($outcome['status'] === 'already_sent') {
            return response()->json([
                'message' => 'This message has already been sent or cancelled.',
                'already_sent' => true,
            ], 409);
        }

        if ($outcome['status'] === 'error') {
            $body = ['message' => $outcome['message']];
            if (! empty($outcome['draft']) && $outcome['draft'] instanceof ChatDraft) {
                $body['draft'] = $this->serializeDraft($outcome['draft']);
            }
            return response()->json($body, $outcome['code']);
        }

        /** @var ChatMessage $message */
        $message = $outcome['message'];
        $myPresence = $this->presence->loadByUserIds([$userId])->get($userId);
        $payload = $this->chat->serializeMessage($message, $user, $myPresence);
        $this->dispatchBroadcast($message, $payload);

        $responseBody = ['message' => $payload];
        if ($cacheKey) {
            Cache::put($cacheKey, $responseBody, now()->addMinutes(5));
        }

        return response()->json($responseBody, 201);
    }

    protected function normalizeScheduledAt(string $raw, ?string $timezone = null): ?Carbon
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        $hasExplicitOffset = (bool) preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', $trimmed);
        $parsed = $hasExplicitOffset || ! $timezone
            ? Carbon::parse($trimmed)
            : Carbon::parse($trimmed, $timezone);

        return $parsed->utc()->setTimezone((string) config('app.timezone', 'UTC'));
    }

    protected function serializeDraft(ChatDraft $draft): array
    {
        return [
            'id' => $draft->id,
            'channel_id' => $draft->channel_id,
            'conversation_id' => $draft->conversation_id,
            'body' => $draft->body,
            'mentions' => is_array($draft->mentions) ? array_values($draft->mentions) : [],
            'status' => $draft->status,
            'scheduled_at' => $draft->scheduled_at?->copy()->utc()->toIso8601String(),
            'scheduled_at_human' => $draft->scheduled_at?->format('M j, g:i A'),
            'failed_at' => $draft->failed_at?->copy()->utc()->toIso8601String(),
            'failure_reason' => $draft->failure_reason,
            'is_failed' => $draft->failed_at !== null,
            'updated_at' => $draft->updated_at?->copy()->utc()->toIso8601String(),
            'updated_at_human' => $draft->updated_at?->format('g:i A'),
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function mentionValidationRules(): array
    {
        return [
            'mentions' => ['sometimes', 'nullable', 'array', 'max:50'],
            'mentions.*.type' => ['required_with:mentions', Rule::in(['user', 'department', 'channel'])],
            'mentions.*.id' => ['required_with:mentions', 'integer', 'min:1'],
            'mentions.*.label' => ['required_with:mentions', 'string', 'max:120'],
        ];
    }

    protected function buildBootstrapPayload(Authenticatable $user, bool $isAdmin): array
    {
        $userId = (int) $user->getAuthIdentifier();
        $channels = $this->chat->accessibleChannels($user);
        $browsableChannels = $this->chat->browsableChannels($user);
        $conversations = $this->chat->userConversations($user);
        $unreads = $this->chat->unreadCounts($user, $browsableChannels, $conversations);
        $prefs = $this->chat->userNotificationPreferences($user);

        $participantIds = $conversations
            ->flatMap(fn (ChatConversation $c) => $c->participantIds())
            ->push($userId)
            ->unique()
            ->values()
            ->all();

        $usersById = $this->chat->loadUsersByIds($participantIds);

        // Single batched query for all presence rows so sidebar, DMs, headers, and message rows stay synced.
        $allPresenceRecords = \Abdu1hanan\Relay\Models\ChatUserPresence::query()
            ->get()
            ->keyBy('user_id');

        $presencesMap = [];
        foreach ($allPresenceRecords as $uid => $rec) {
            $presencesMap[(int) $uid] = $this->presence->serializePresence($rec, (int) $uid);
        }
        $myPresenceRecord = $allPresenceRecords->get($userId);
        if (! isset($presencesMap[$userId])) {
            $presencesMap[$userId] = $this->presence->serializePresence(null, $userId);
        }

        $memberCount = $this->access->eligibleMemberCount();
        $onlineCount = collect($presencesMap)
            ->filter(fn (array $p) => in_array($p['presence'], ['active', 'away', 'dnd'], true))
            ->count();
        $workspaces = $this->access->workspacePayload($user, $memberCount, $onlineCount);

        $draftItems = ChatDraft::query()
            ->where('user_id', $userId)
            ->orderByDesc('updated_at')
            ->get();

        $convIds = $conversations->pluck('id')->all();
        $lastMessages = $convIds === []
            ? collect()
            : ChatMessage::query()
                ->whereIn('conversation_id', $convIds)
                ->whereNull('parent_id')
                ->orderByDesc('id')
                ->get()
                ->unique('conversation_id')
                ->keyBy('conversation_id');

        $reminderState = $this->chat->syncUserReminders($userId);
        $savedIds = ChatSavedMessage::query()
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->pluck('message_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        return [
            'current_user' => $this->access->serializeUser($user, $myPresenceRecord, $this->presence),
            'presences' => $presencesMap,
            'workspace' => $workspaces['current'],
            'workspaces' => $workspaces['list'],
            'departments' => $this->access->departmentsWithMemberCounts($userId)->values(),
            'drafts' => $draftItems->where('status', 'draft')->values()->map(fn (ChatDraft $d) => $this->serializeDraft($d)),
            'scheduled' => $draftItems->where('status', 'scheduled')->sortBy('scheduled_at')->values()->map(fn (ChatDraft $d) => $this->serializeDraft($d)),
            'saved_message_ids' => $savedIds,
            'reminders' => $reminderState['upcoming'],
            'due_reminders' => $reminderState['due'],
            'app_actions' => $this->chat->registeredAppActions($user),
            'can_create_code_channel' => $this->access->canCreateCodeChannel($user),
            'user_preferences' => is_array($myPresenceRecord?->preferences) ? $myPresenceRecord->preferences : [],
            'default_theme' => (array) config('relay.theme', []),
            'channels' => $channels->map(fn (ChatChannel $channel) => $this->chat->serializeChannel(
                $channel,
                $user,
                $isAdmin,
                $unreads['channels'][$channel->id] ?? 0,
                $prefs['channels'][$channel->id] ?? null
            ))->values(),
            'browsable_channels' => $browsableChannels->map(fn (ChatChannel $channel) => $this->chat->serializeChannel(
                $channel,
                $user,
                $isAdmin,
                $unreads['channels'][$channel->id] ?? 0,
                $prefs['channels'][$channel->id] ?? null
            ))->values(),
            'conversations' => $conversations->map(function (ChatConversation $conversation) use ($userId, $usersById, $allPresenceRecords, $unreads, $lastMessages, $prefs) {
                return $this->chat->serializeConversation(
                    $conversation,
                    $userId,
                    $usersById,
                    $allPresenceRecords,
                    $lastMessages->get($conversation->id),
                    $unreads['dms'][$conversation->id] ?? 0,
                    $prefs['dms'][$conversation->id] ?? null
                );
            })->values(),
        ];
    }

    /**
     * Load a contiguous message window supporting latest tail, before_id, after_id, and around_id cursor jumps.
     *
     * @return array<string, mixed>|null Returns null when around_id is not found in the scoped thread.
     */
    protected function paginateMessages(Request $request, Builder $baseQuery): ?array
    {
        $limit = max(1, min(100, $request->integer('limit', 50)));
        $aroundId = $request->integer('around_id');
        $beforeId = $request->integer('before_id');
        $afterId = $request->integer('after_id');

        if ($aroundId > 0) {
            $target = (clone $baseQuery)->where('id', $aroundId)->first();
            if (! $target) {
                return null;
            }

            $half = intdiv($limit, 2);
            $before = (clone $baseQuery)
                ->where('id', '<', $aroundId)
                ->orderByDesc('id')
                ->limit($half)
                ->get()
                ->reverse()
                ->values();

            $after = (clone $baseQuery)
                ->where('id', '>', $aroundId)
                ->orderBy('id')
                ->limit($half)
                ->get()
                ->values();

            $messages = $before->push($target)->merge($after)->values();
        } elseif ($afterId > 0) {
            $messages = (clone $baseQuery)
                ->where('id', '>', $afterId)
                ->orderBy('id')
                ->limit($limit)
                ->get()
                ->values();
        } elseif ($beforeId > 0) {
            $messages = (clone $baseQuery)
                ->where('id', '<', $beforeId)
                ->orderByDesc('id')
                ->limit($limit)
                ->get()
                ->reverse()
                ->values();
        } else {
            $messages = (clone $baseQuery)
                ->orderByDesc('id')
                ->limit($limit)
                ->get()
                ->reverse()
                ->values();
        }

        $firstId = $messages->first()?->id;
        $lastId = $messages->last()?->id;

        $hasMoreOlder = $firstId !== null
            ? (clone $baseQuery)->where('id', '<', $firstId)->exists()
            : false;

        $hasMoreNewer = $lastId !== null
            ? (clone $baseQuery)->where('id', '>', $lastId)->exists()
            : false;

        $senderIds = $messages->pluck('sender_id')->all();
        $senders = $this->chat->loadUsersByIds($senderIds);
        $presences = $this->presence->loadByUserIds($senderIds);
        $messages->loadMissing('reactions');
        $threadSummaries = $this->chat->loadThreadSummaries($messages);
        $viewerId = $request->user() ? (int) $request->user()->getAuthIdentifier() : null;
        $viewerStates = $this->chat->loadViewerMessageStates($messages, $viewerId);

        $payload = [
            'messages' => $messages->map(
                fn (ChatMessage $m) => $this->chat->serializeMessage(
                    $m,
                    $senders->get($m->sender_id),
                    $presences->get($m->sender_id),
                    $viewerId,
                    $threadSummaries[$m->id] ?? null,
                    [
                        'is_saved' => ! empty($viewerStates['saved_ids'][$m->id]),
                        'thread_subscribed' => ! empty($viewerStates['subscribed_ids'][$m->parent_id ?: $m->id]),
                    ]
                )
            )->values(),
            'has_more_older' => $hasMoreOlder,
            'has_more_newer' => $hasMoreNewer,
        ];

        if ($aroundId > 0) {
            $payload['target_id'] = $aroundId;
        }

        return $payload;
    }

    protected function serializePinnedMessages(Builder $baseQuery): array
    {
        $pins = (clone $baseQuery)
            ->with('reactions')
            ->where('is_pinned', true)
            ->orderByDesc('pinned_at')
            ->orderByDesc('id')
            ->get();

        $senderIds = $pins->pluck('sender_id')->all();
        $senders = $this->chat->loadUsersByIds($senderIds);
        $presences = $this->presence->loadByUserIds($senderIds);
        $threadSummaries = $this->chat->loadThreadSummaries($pins);
        $viewerId = auth()->id() ? (int) auth()->id() : null;
        $viewerStates = $this->chat->loadViewerMessageStates($pins, $viewerId);

        return $pins->map(
            fn (ChatMessage $m) => $this->chat->serializeMessage(
                $m,
                $senders->get($m->sender_id),
                $presences->get($m->sender_id),
                $viewerId,
                $threadSummaries[$m->id] ?? null,
                [
                    'is_saved' => ! empty($viewerStates['saved_ids'][$m->id]),
                    'thread_subscribed' => ! empty($viewerStates['subscribed_ids'][$m->parent_id ?: $m->id]),
                ]
            )
        )->values()->all();
    }

    protected function canViewMessage(Authenticatable $user, ChatMessage $message): bool
    {
        $userId = (int) $user->getAuthIdentifier();
        if ($message->channel_id) {
            $channel = ChatChannel::query()->with(['permissions', 'members'])->find($message->channel_id);
            return $channel !== null && $this->chat->canViewChannel($user, $channel);
        }
        if ($message->conversation_id) {
            $conversation = ChatConversation::query()->with('participants')->find($message->conversation_id);
            return $conversation !== null && $conversation->includesUser($userId);
        }
        return false;
    }

    protected function assertCanViewMessage(Authenticatable $user, ChatMessage $message): void
    {
        if (! $this->canViewMessage($user, $message)) {
            abort(403, 'You do not have access to this message.');
        }
    }

    protected function resolveDeepLinkPayload(Authenticatable $user, int $messageId): ?array
    {
        $message = ChatMessage::query()->find($messageId);
        if (! $message || ! $this->canViewMessage($user, $message)) {
            return null;
        }

        return [
            'message_id' => (int) $message->id,
            'parent_id' => $message->parent_id ? (int) $message->parent_id : null,
            'channel_id' => $message->channel_id ? (int) $message->channel_id : null,
            'conversation_id' => $message->conversation_id ? (int) $message->conversation_id : null,
        ];
    }

    protected function dispatchBroadcast(ChatMessage $message, array $payload): void
    {
        if (! config('relay.broadcasting.enabled', true)) {
            return;
        }

        try {
            broadcast(new MessageSent($message, $payload))->toOthers();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    protected function dispatchReactionBroadcast(ChatMessage $message, array $reactions): void
    {
        if (! config('relay.broadcasting.enabled', true)) {
            return;
        }

        try {
            broadcast(new MessageReactionUpdated($message, $reactions))->toOthers();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    protected function dispatchThreadReplyBroadcast(ChatMessage $parent, array $reply, array $summary): void
    {
        if (! config('relay.broadcasting.enabled', true)) {
            return;
        }

        try {
            broadcast(new ThreadReplyCreated($parent, $reply, $summary))->toOthers();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
