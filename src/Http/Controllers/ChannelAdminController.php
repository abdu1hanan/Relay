<?php

namespace Abdu1hanan\Relay\Http\Controllers;

use Abdu1hanan\Relay\Models\ChatChannel;
use Abdu1hanan\Relay\Models\ChatChannelMember;
use Abdu1hanan\Relay\Models\ChatChannelPermission;
use Abdu1hanan\Relay\Services\ChatAccessResolver;
use Abdu1hanan\Relay\Services\ChatService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ChannelAdminController extends Controller
{
    public function __construct(
        protected ChatAccessResolver $access,
        protected ?ChatService $chat = null
    ) {
        $this->chat ??= app(ChatService::class);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'visibility' => ['required', Rule::in(['public', 'private'])],
            'post_policy' => ['required', Rule::in(['all_members', 'admins_only', 'selected'])],
            'permissions' => ['sometimes', 'array'],
            'permissions.*.target_type' => ['required_with:permissions', Rule::in(['role', 'department', 'user'])],
            'permissions.*.target_id' => ['required_with:permissions', 'integer'],
            'permissions.*.can_view' => ['boolean'],
            'permissions.*.can_post' => ['boolean'],
        ]);

        $slug = $this->uniqueSlug($validated['name']);
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();

        $channel = DB::transaction(function () use ($validated, $slug, $userId) {
            $channel = ChatChannel::create([
                'name' => trim($validated['name']),
                'slug' => $slug,
                'description' => $validated['description'] ?? null,
                'visibility' => $validated['visibility'],
                'post_policy' => $validated['post_policy'],
                'created_by' => $userId,
                'is_archived' => false,
            ]);

            ChatChannelMember::create([
                'channel_id' => $channel->id,
                'user_id' => $userId,
                'role' => 'owner',
                'joined_at' => now(),
                'left_at' => null,
            ]);

            if (! empty($validated['permissions'])) {
                $this->syncPermissions($channel, $validated['permissions']);
            }

            return $channel->load(['permissions', 'members']);
        });

        return response()->json([
            'channel' => $this->chat->serializeChannel($channel, $user, true),
        ], 201);
    }

    public function update(Request $request, ChatChannel $channel): JsonResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'visibility' => ['sometimes', 'required', Rule::in(['public', 'private'])],
            'post_policy' => ['sometimes', 'required', Rule::in(['all_members', 'admins_only', 'selected'])],
        ]);

        if (isset($validated['name']) && trim($validated['name']) !== $channel->name) {
            $validated['name'] = trim($validated['name']);
            $validated['slug'] = $this->uniqueSlug($validated['name'], $channel->id);
        }

        $channel->update($validated);
        $channel->load(['permissions', 'members']);

        /** @var Authenticatable $user */
        $user = $request->user();

        return response()->json([
            'channel' => $this->chat->serializeChannel(
                $channel,
                $user,
                true,
                0,
                $this->chat->notificationPreferenceForChannel($user, $channel)
            ),
        ]);
    }

    public function archive(Request $request, ChatChannel $channel): JsonResponse
    {
        $this->authorizeAdmin($request);

        $channel->update(['is_archived' => ! $channel->is_archived]);
        /** @var Authenticatable $user */
        $user = $request->user();

        return response()->json([
            'channel' => $this->chat->serializeChannel(
                $channel->load(['permissions', 'members']),
                $user,
                true,
                0,
                $this->chat->notificationPreferenceForChannel($user, $channel)
            ),
        ]);
    }

    public function updatePermissions(Request $request, ChatChannel $channel): JsonResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'permissions' => ['required', 'array'],
            'permissions.*.target_type' => ['required', Rule::in(['role', 'department', 'user'])],
            'permissions.*.target_id' => ['required', 'integer'],
            'permissions.*.can_view' => ['boolean'],
            'permissions.*.can_post' => ['boolean'],
        ]);

        DB::transaction(function () use ($channel, $validated) {
            $this->syncPermissions($channel, $validated['permissions']);
        });

        /** @var Authenticatable $user */
        $user = $request->user();

        return response()->json([
            'channel' => $this->chat->serializeChannel(
                $channel->load(['permissions', 'members']),
                $user,
                true,
                0,
                $this->chat->notificationPreferenceForChannel($user, $channel)
            ),
        ]);
    }

    protected function syncPermissions(ChatChannel $channel, array $permissions): void
    {
        $channel->permissions()->delete();

        $seen = [];
        foreach ($permissions as $perm) {
            $key = $perm['target_type'] . ':' . $perm['target_id'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            ChatChannelPermission::create([
                'channel_id' => $channel->id,
                'target_type' => $perm['target_type'],
                'target_id' => (int) $perm['target_id'],
                'can_view' => (bool) ($perm['can_view'] ?? true),
                'can_post' => (bool) ($perm['can_post'] ?? true),
            ]);
        }
    }

    protected function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'channel';
        $slug = $base;
        $counter = 2;

        while (
            ChatChannel::query()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    protected function authorizeAdmin(Request $request): void
    {
        if (! $this->access->isAdmin($request->user())) {
            abort(403, 'Only Relay admins can manage channels.');
        }
    }
}
