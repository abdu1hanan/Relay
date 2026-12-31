<?php

namespace Abdu1hanan\Relay\Http\Controllers;

use Abdu1hanan\Relay\Models\ChatInvitation;
use Abdu1hanan\Relay\Services\ChatAccessResolver;
use Abdu1hanan\Relay\Services\PresenceService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WorkspaceController extends Controller
{
    public function __construct(
        protected ChatAccessResolver $access,
        protected PresenceService $presence
    ) {
    }

    public function switchWorkspace(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        $validated = $request->validate([
            'workspace_id' => ['required', 'string', 'max:64'],
        ]);

        $handler = config('relay.workspace.switch_workspace_handler');
        $result = null;

        if (is_callable($handler)) {
            $result = $handler($user, $validated['workspace_id'], $request);
        } elseif (is_string($handler) && class_exists($handler)) {
            $instance = app($handler);
            if (is_callable($instance)) {
                $result = $instance($user, $validated['workspace_id'], $request);
            }
        } else {
            return response()->json([
                'message' => 'Workspace switching is not enabled in this workspace.',
            ], 422);
        }

        if ($result === false) {
            return response()->json([
                'message' => 'You do not have access to that workspace.',
            ], 403);
        }

        $memberCount = $this->access->eligibleMemberCount();
        $onlineCount = $this->presence->onlineUserCount();
        $workspaces = $this->access->workspacePayload($user, $memberCount, $onlineCount);

        return response()->json([
            'ok' => true,
            'workspace' => $workspaces['current'],
            'workspaces' => $workspaces['list'],
            'redirect' => is_string($result) ? $result : null,
        ]);
    }

    public function invitesIndex(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        if (! $this->access->canInvite($user)) {
            abort(403, 'You do not have permission to view invitations.');
        }

        $workspaces = $this->access->workspacePayload($user, 0, 0);
        $workspaceId = (string) ($workspaces['current']['id'] ?? 'default');

        $invites = ChatInvitation::query()
            ->where(function ($q) use ($workspaceId) {
                $q->where('workspace_id', $workspaceId)->orWhereNull('workspace_id');
            })
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (ChatInvitation $inv) => $this->serializeInvite($inv));

        return response()->json([
            'invitations' => $invites->values(),
        ]);
    }

    public function storeInvite(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        if (! $this->access->canInvite($user)) {
            abort(403, 'You do not have permission to invite members.');
        }

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['sometimes', Rule::in(['member', 'admin'])],
            'channel_ids' => ['sometimes', 'array'],
            'channel_ids.*' => ['integer'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $email = mb_strtolower(trim($validated['email']));
        $workspaces = $this->access->workspacePayload($user, 0, 0);
        $workspaceId = (string) ($workspaces['current']['id'] ?? 'default');

        $existing = ChatInvitation::query()
            ->where('email', $email)
            ->where('workspace_id', $workspaceId)
            ->where('status', 'pending')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->first();

        if ($existing) {
            return response()->json([
                'message' => 'An active invitation has already been sent to this email.',
            ], 422);
        }

        $invitation = ChatInvitation::create([
            'workspace_id' => $workspaceId,
            'invited_by' => (int) $user->getAuthIdentifier(),
            'email' => $email,
            'role' => $validated['role'] ?? 'member',
            'channel_ids' => $validated['channel_ids'] ?? null,
            'note' => isset($validated['note']) ? trim($validated['note']) : null,
            'token' => Str::random(40),
            'status' => 'pending',
            'expires_at' => now()->addDays(7),
        ]);

        $handler = config('relay.invite_handler');
        if (is_callable($handler)) {
            $handler($invitation, $user);
        } elseif (is_string($handler) && class_exists($handler)) {
            $instance = app($handler);
            if (is_callable($instance)) {
                $instance($invitation, $user);
            }
        }

        return response()->json([
            'invitation' => $this->serializeInvite($invitation),
        ], 201);
    }

    public function revokeInvite(Request $request, ChatInvitation $invitation): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        if (! $this->access->canInvite($user)) {
            abort(403, 'You do not have permission to revoke invitations.');
        }

        $workspaces = $this->access->workspacePayload($user, 0, 0);
        $workspaceId = (string) ($workspaces['current']['id'] ?? 'default');
        if ($invitation->workspace_id !== null && $invitation->workspace_id !== $workspaceId) {
            abort(403, 'You cannot revoke an invitation from another workspace.');
        }

        $invitation->update(['status' => 'revoked']);

        return response()->json([
            'ok' => true,
            'invitation' => $this->serializeInvite($invitation->fresh()),
        ]);
    }

    protected function serializeInvite(ChatInvitation $inv): array
    {
        return [
            'id' => $inv->id,
            'workspace_id' => $inv->workspace_id,
            'email' => $inv->email,
            'role' => $inv->role,
            'channel_ids' => $inv->channel_ids ?? [],
            'note' => $inv->note,
            'status' => $inv->status,
            'expires_at' => $inv->expires_at?->toIso8601String(),
            'created_at' => $inv->created_at?->toIso8601String(),
        ];
    }
}
