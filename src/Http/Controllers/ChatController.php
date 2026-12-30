<?php

namespace Abdu1hanan\Relay\Http\Controllers;

use Abdu1hanan\Relay\Events\MessageSent;
use Abdu1hanan\Relay\Models\ChatChannel;
use Abdu1hanan\Relay\Models\ChatConversation;
use Abdu1hanan\Relay\Models\ChatMessage;
use Abdu1hanan\Relay\Services\ChatAccessResolver;
use Abdu1hanan\Relay\Services\ChatService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use InvalidArgumentException;

class ChatController extends Controller
{
    public function __construct(
        protected ChatService $chat,
        protected ChatAccessResolver $access
    ) {
    }

    public function index(Request $request): View
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $isAdmin = $this->access->isAdmin($user);

        return view('relay::index', [
            'bootstrap' => $this->buildBootstrapPayload($user, $isAdmin),
            'roles' => $isAdmin ? $this->access->roles() : collect(),
            'departments' => $isAdmin ? $this->access->departments() : collect(),
            'theme' => (array) config('relay.theme', []),
            'broadcasting' => [
                'enabled' => (bool) config('relay.broadcasting.enabled', true),
                'channel_prefix' => (string) config('relay.broadcasting.channel_prefix', 'relay'),
            ],
        ]);
    }

    public function bootstrap(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        return response()->json(
            $this->buildBootstrapPayload($user, $this->access->isAdmin($user))
        );
    }

    public function channelMessages(Request $request, ChatChannel $channel): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        if (! $this->chat->canViewChannel($user, $channel)) {
            abort(403, 'You do not have permission to view this channel.');
        }

        $query = ChatMessage::query()
            ->where('channel_id', $channel->id)
            ->orderByDesc('id');

        if ($beforeId = $request->integer('before_id')) {
            $query->where('id', '<', $beforeId);
        }

        $messages = $query->limit(50)->get()->reverse()->values();
        $senders = $this->chat->loadUsersByIds($messages->pluck('sender_id')->all());

        $this->chat->markChannelAsRead($user, $channel);

        return response()->json([
            'messages' => $messages->map(
                fn (ChatMessage $m) => $this->chat->serializeMessage($m, $senders->get($m->sender_id))
            )->values(),
            'can_post' => $this->chat->canPostInChannel($user, $channel),
        ]);
    }

    public function sendChannelMessage(Request $request, ChatChannel $channel): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        if (! $this->chat->canPostInChannel($user, $channel)) {
            abort(403, 'You do not have permission to post in this channel.');
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $message = ChatMessage::create([
            'channel_id' => $channel->id,
            'sender_id' => (int) $user->getAuthIdentifier(),
            'body' => trim($validated['body']),
        ]);

        $this->chat->markChannelAsRead($user, $channel);

        $payload = $this->chat->serializeMessage($message, $user);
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

        $query = ChatMessage::query()
            ->where('conversation_id', $conversation->id)
            ->orderByDesc('id');

        if ($beforeId = $request->integer('before_id')) {
            $query->where('id', '<', $beforeId);
        }

        $messages = $query->limit(50)->get()->reverse()->values();
        $senders = $this->chat->loadUsersByIds($messages->pluck('sender_id')->all());

        $this->chat->markDmAsRead($user, $conversation);

        return response()->json([
            'messages' => $messages->map(
                fn (ChatMessage $m) => $this->chat->serializeMessage($m, $senders->get($m->sender_id))
            )->values(),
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

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $message = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $userId,
            'body' => trim($validated['body']),
        ]);

        $conversation->update(['last_message_at' => now()]);
        $this->chat->markDmAsRead($user, $conversation);

        $payload = $this->chat->serializeMessage($message, $user);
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

        $validated = $request->validate([
            'user_id' => ['required', 'integer'],
        ]);

        $userClass = $this->access->userModelClass();
        if (! class_exists($userClass)) {
            abort(500, 'Host user model is not configured.');
        }

        $target = $userClass::query()->find($validated['user_id']);
        if (! $target instanceof Authenticatable) {
            abort(404, 'User not found.');
        }

        try {
            $conversation = $this->chat->getOrCreateConversation($user, $target);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'conversation' => [
                'id' => $conversation->id,
                'other_user' => $this->access->serializeUser($target),
                'last_message_at' => $conversation->last_message_at?->toIso8601String(),
                'unread_count' => 0,
            ],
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

        return response()->json([
            'users' => $users->map(fn ($u) => $this->access->serializeUser($u))->values(),
        ]);
    }

    protected function buildBootstrapPayload(Authenticatable $user, bool $isAdmin): array
    {
        $userId = (int) $user->getAuthIdentifier();
        $channels = $this->chat->accessibleChannels($user);
        $conversations = $this->chat->userConversations($user);
        $unreads = $this->chat->unreadCounts($user, $channels, $conversations);

        $otherUserIds = $conversations->map(fn (ChatConversation $c) => $c->otherUserId($userId))->all();
        $otherUsers = $this->chat->loadUsersByIds($otherUserIds);

        return [
            'current_user' => $this->access->serializeUser($user),
            'channels' => $channels->map(function (ChatChannel $channel) use ($user, $isAdmin, $unreads) {
                $data = [
                    'id' => $channel->id,
                    'name' => $channel->name,
                    'slug' => $channel->slug,
                    'description' => $channel->description,
                    'visibility' => $channel->visibility,
                    'post_policy' => $channel->post_policy,
                    'is_archived' => $channel->is_archived,
                    'can_post' => $this->chat->canPostInChannel($user, $channel),
                    'unread_count' => $unreads['channels'][$channel->id] ?? 0,
                ];

                if ($isAdmin) {
                    $data['permissions'] = $channel->permissions->map(fn ($p) => [
                        'target_type' => $p->target_type,
                        'target_id' => $p->target_id,
                        'can_view' => $p->can_view,
                        'can_post' => $p->can_post,
                    ])->values();
                }

                return $data;
            })->values(),
            'conversations' => $conversations->map(function (ChatConversation $conversation) use ($userId, $otherUsers, $unreads) {
                $otherId = $conversation->otherUserId($userId);
                $otherUser = $otherUsers->get($otherId);

                return [
                    'id' => $conversation->id,
                    'other_user' => $otherUser
                        ? $this->access->serializeUser($otherUser)
                        : [
                            'id' => $otherId,
                            'name' => 'Unknown User',
                            'email' => null,
                            'avatar' => null,
                            'initials' => '?',
                            'is_admin' => false,
                        ],
                    'last_message_at' => $conversation->last_message_at?->toIso8601String(),
                    'unread_count' => $unreads['dms'][$conversation->id] ?? 0,
                ];
            })->values(),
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
}
