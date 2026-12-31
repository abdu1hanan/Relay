<?php

namespace Abdu1hanan\Relay\Services;

use Abdu1hanan\Relay\Models\ChatUserPresence;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;

class ChatAccessResolver
{
    /**
     * Determine whether the given user can access Relay.
     */
    public function canAccess(?Authenticatable $user): bool
    {
        if (! $user) {
            return false;
        }

        $callback = config('relay.can_access');

        if ($callback === null) {
            return true;
        }

        return $this->evaluateCallback($callback, $user);
    }

    /**
     * Determine whether the given user has Relay admin privileges.
     */
    public function isAdmin(?Authenticatable $user): bool
    {
        if (! $user) {
            return false;
        }

        $callback = config('relay.is_admin');

        if ($callback === null) {
            return false;
        }

        return $this->evaluateCallback($callback, $user);
    }

    /**
     * Determine whether the given user can invite new workspace members.
     */
    public function canInvite(?Authenticatable $user): bool
    {
        if (! $user || ! $this->canAccess($user)) {
            return false;
        }

        $callback = config('relay.can_invite');

        if ($callback === null) {
            return $this->isAdmin($user);
        }

        return $this->evaluateCallback($callback, $user);
    }

    /**
     * Determine whether the given user can create a code channel from a message.
     */
    public function canCreateCodeChannel(?Authenticatable $user): bool
    {
        if (! $user || ! $this->canAccess($user)) {
            return false;
        }

        $callback = config('relay.code_channels.can_create');

        if ($callback === null) {
            return true;
        }

        return $this->evaluateCallback($callback, $user);
    }

    /**
     * Evaluate a configured callback (Closure, callable, or invokable class name).
     */
    public function evaluateCallback(mixed $callback, Authenticatable $user, mixed ...$args): bool
    {
        if (is_callable($callback)) {
            return (bool) $callback($user, ...$args);
        }

        if (is_string($callback) && class_exists($callback)) {
            $instance = app($callback);

            if (is_callable($instance)) {
                return (bool) $instance($user, ...$args);
            }
        }

        return false;
    }

    public function userModelClass(): string
    {
        return (string) config('relay.user_model', 'App\\Models\\User');
    }

    public function departmentModelClass(): ?string
    {
        $class = config('relay.department_model');

        return is_string($class) && class_exists($class) ? $class : null;
    }

    public function roleModelClass(): ?string
    {
        $class = config('relay.role_model');

        return is_string($class) && class_exists($class) ? $class : null;
    }

    public function userColumn(string $key, ?string $default = null): ?string
    {
        return config("relay.user_columns.{$key}", $default);
    }

    public function userName(object $user, ?ChatUserPresence $presence = null): string
    {
        if ($presence && $presence->display_name !== null && trim($presence->display_name) !== '') {
            return (string) $presence->display_name;
        }

        $col = $this->userColumn('name', 'name');

        return (string) ($col && isset($user->{$col}) ? $user->{$col} : 'Unknown');
    }

    public function userEmail(object $user): ?string
    {
        $col = $this->userColumn('email', 'email');

        return $col && isset($user->{$col}) ? (string) $user->{$col} : null;
    }

    public function userAvatar(object $user, ?ChatUserPresence $presence = null): ?string
    {
        if ($presence && $presence->avatar_path !== null && $presence->avatar_path !== '') {
            return route('relay.profile.avatar', [
                'userId' => (int) $user->getKey(),
                'v' => substr(md5($presence->avatar_path), 0, 10),
            ], false);
        }

        $col = $this->userColumn('avatar');

        return $col && isset($user->{$col}) && $user->{$col} !== '' ? (string) $user->{$col} : null;
    }

    public function userRoleId(object $user): ?int
    {
        $col = $this->userColumn('role_id', 'role_id');

        return $col && isset($user->{$col}) ? (int) $user->{$col} : null;
    }

    public function userDepartmentId(object $user): ?int
    {
        $col = $this->userColumn('department_id', 'department_id');

        return $col && isset($user->{$col}) ? (int) $user->{$col} : null;
    }

    public function userInitials(object $user, ?ChatUserPresence $presence = null): string
    {
        $name = trim($this->userName($user, $presence));
        if ($name === '') {
            return '?';
        }

        $parts = preg_split('/\s+/', $name) ?: [];
        if (count($parts) === 1) {
            return mb_strtoupper(mb_substr($parts[0], 0, 2));
        }

        return mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[count($parts) - 1], 0, 1));
    }

    /**
     * Format a host user model into a consistent array payload for JSON/UI.
     */
    public function serializeUser(
        object $user,
        ?ChatUserPresence $presence = null,
        ?PresenceService $presenceService = null
    ): array {
        $userId = (int) $user->getKey();
        $presenceService ??= app(PresenceService::class);
        $presencePayload = $presenceService->serializePresence($presence, $userId);

        return [
            'id' => $userId,
            'name' => $this->userName($user, $presence),
            'email' => $this->userEmail($user),
            'avatar' => $this->userAvatar($user, $presence),
            'initials' => $this->userInitials($user, $presence),
            'is_admin' => $user instanceof Authenticatable ? $this->isAdmin($user) : false,
            'can_invite' => $user instanceof Authenticatable ? $this->canInvite($user) : false,
            'presence' => $presencePayload['presence'],
            'availability' => $presencePayload['availability'],
            'is_manual_away' => $presencePayload['is_manual_away'],
            'status_text' => $presencePayload['status_text'],
            'status_emoji' => $presencePayload['status_emoji'],
            'status_expires_at' => $presencePayload['status_expires_at'],
            'notifications_paused' => $presencePayload['notifications_paused'],
            'notifications_paused_until' => $presencePayload['notifications_paused_until'],
        ];
    }

    public function eligibleMemberCount(): int
    {
        $userClass = $this->userModelClass();
        if (! class_exists($userClass)) {
            return 0;
        }

        if (config('relay.can_access') === null) {
            return (int) $userClass::query()->count();
        }

        return $userClass::query()
            ->get()
            ->filter(fn ($u) => $u instanceof Authenticatable && $this->canAccess($u))
            ->count();
    }

    /**
     * Resolve workspace list for the user (multi-tenant or single-org fallback).
     *
     * @return array{current: array<string, mixed>, list: array<int, array<string, mixed>>}
     */
    public function workspacePayload(Authenticatable $user, int $memberCount, int $onlineCount): array
    {
        $defaultName = (string) (config('relay.workspace.name') ?: config('relay.theme.app_name', 'Relay'));
        $defaultDomain = config('relay.workspace.domain');
        $resolver = config('relay.workspace.workspaces_resolver');

        $rawWorkspaces = null;
        if (is_callable($resolver)) {
            $rawWorkspaces = $resolver($user);
        } elseif (is_string($resolver) && class_exists($resolver)) {
            $instance = app($resolver);
            if (is_callable($instance)) {
                $rawWorkspaces = $instance($user);
            }
        }

        $items = collect($rawWorkspaces ?? [])->filter(fn ($w) => is_array($w) && isset($w['id'], $w['name']))->values();

        if ($items->isEmpty()) {
            $single = [
                'id' => 'default',
                'name' => $defaultName,
                'domain' => $defaultDomain,
                'initials' => $this->initialsFromString($defaultName),
                'member_count' => $memberCount,
                'online_count' => $onlineCount,
                'role_label' => $this->isAdmin($user) ? 'Workspace Admin' : 'Member',
                'is_current' => true,
                'is_multi_tenant' => false,
            ];

            return [
                'current' => $single,
                'list' => [$single],
            ];
        }

        $hasSwitcher = config('relay.workspace.switch_workspace_handler') !== null;
        $normalized = $items->map(function (array $w) use ($user, $memberCount, $onlineCount) {
            $name = (string) $w['name'];
            return [
                'id' => (string) $w['id'],
                'name' => $name,
                'domain' => $w['domain'] ?? null,
                'initials' => (string) ($w['initials'] ?? $this->initialsFromString($name)),
                'member_count' => isset($w['member_count']) ? (int) $w['member_count'] : $memberCount,
                'online_count' => isset($w['online_count']) ? (int) $w['online_count'] : $onlineCount,
                'role_label' => (string) ($w['role_label'] ?? ($this->isAdmin($user) ? 'Workspace Admin' : 'Member')),
                'is_current' => (bool) ($w['is_current'] ?? false),
            ];
        })->values();

        $current = $normalized->firstWhere('is_current', true) ?? $normalized->first();
        $current['is_current'] = true;
        $current['is_multi_tenant'] = $normalized->count() > 1 && $hasSwitcher;

        return [
            'current' => $current,
            'list' => $normalized->all(),
        ];
    }

    protected function initialsFromString(string $name): string
    {
        $trimmed = trim($name);
        if ($trimmed === '') {
            return 'R';
        }

        $parts = preg_split('/\s+/', $trimmed) ?: [];
        if (count($parts) === 1) {
            return mb_strtoupper(mb_substr($parts[0], 0, 2));
        }

        return mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[count($parts) - 1], 0, 1));
    }

    /**
     * Return users eligible to access Relay, optionally filtered by search term.
     */
    public function eligibleUsers(?string $search = null, ?int $excludeUserId = null, int $limit = 50): Collection
    {
        $userClass = $this->userModelClass();
        if (! class_exists($userClass)) {
            return collect();
        }

        $nameCol = $this->userColumn('name', 'name');
        $emailCol = $this->userColumn('email', 'email');

        $query = $userClass::query();

        if ($excludeUserId !== null) {
            $keyName = (new $userClass())->getKeyName();
            $query->where($keyName, '!=', $excludeUserId);
        }

        if ($search !== null && trim($search) !== '') {
            $term = '%' . trim($search) . '%';
            $query->where(function ($q) use ($nameCol, $emailCol, $term) {
                if ($nameCol) {
                    $q->where($nameCol, 'like', $term);
                }
                if ($emailCol) {
                    $q->orWhere($emailCol, 'like', $term);
                }
            });
        }

        if ($nameCol) {
            $query->orderBy($nameCol);
        }

        return $query->get()
            ->filter(fn ($u) => $u instanceof Authenticatable && $this->canAccess($u))
            ->take($limit)
            ->values();
    }

    /**
     * Return host departments as id/name pairs for channel permission management.
     */
    public function departments(): Collection
    {
        $class = $this->departmentModelClass();
        if (! $class) {
            return collect();
        }

        $nameCol = (string) config('relay.department_columns.name', 'name');

        return $class::query()
            ->orderBy($nameCol)
            ->get()
            ->map(fn ($item) => [
                'id' => (int) $item->getKey(),
                'name' => (string) ($item->{$nameCol} ?? ''),
            ])
            ->values();
    }

    /**
     * Find a single host department by ID.
     *
     * @return array{id: int, name: string}|null
     */
    public function findDepartment(int $departmentId): ?array
    {
        $class = $this->departmentModelClass();
        if (! $class) {
            return null;
        }

        $item = $class::query()->find($departmentId);
        if (! $item) {
            return null;
        }

        $nameCol = (string) config('relay.department_columns.name', 'name');

        return [
            'id' => (int) $item->getKey(),
            'name' => (string) ($item->{$nameCol} ?? ''),
        ];
    }

    /**
     * Return Relay-eligible users belonging to the given department.
     */
    public function eligibleUsersInDepartment(int $departmentId, ?int $excludeUserId = null): Collection
    {
        $userClass = $this->userModelClass();
        $deptCol = $this->userColumn('department_id', 'department_id');
        if (! class_exists($userClass) || ! $deptCol) {
            return collect();
        }

        $nameCol = $this->userColumn('name', 'name');
        $query = $userClass::query()->where($deptCol, $departmentId);

        if ($excludeUserId !== null) {
            $keyName = (new $userClass())->getKeyName();
            $query->where($keyName, '!=', $excludeUserId);
        }

        if ($nameCol) {
            $query->orderBy($nameCol);
        }

        return $query->get()
            ->filter(fn ($u) => $u instanceof Authenticatable && $this->canAccess($u))
            ->values();
    }

    /**
     * Return host departments with Relay-eligible member counts in a single user query.
     */
    public function departmentsWithMemberCounts(?int $viewerId = null): Collection
    {
        $departments = $this->departments();
        if ($departments->isEmpty()) {
            return collect();
        }

        $userClass = $this->userModelClass();
        $deptCol = $this->userColumn('department_id', 'department_id');
        $counts = [];
        $otherCounts = [];

        if (class_exists($userClass) && $deptCol) {
            $eligible = $userClass::query()
                ->whereNotNull($deptCol)
                ->get()
                ->filter(fn ($u) => $u instanceof Authenticatable && $this->canAccess($u));

            foreach ($eligible as $u) {
                $did = $this->userDepartmentId($u);
                if ($did === null) {
                    continue;
                }
                $counts[$did] = ($counts[$did] ?? 0) + 1;
                if ($viewerId === null || (int) $u->getKey() !== $viewerId) {
                    $otherCounts[$did] = ($otherCounts[$did] ?? 0) + 1;
                }
            }
        }

        return $departments->map(fn (array $dept) => [
            'id' => $dept['id'],
            'name' => $dept['name'],
            'member_count' => $counts[$dept['id']] ?? 0,
            'other_member_count' => $otherCounts[$dept['id']] ?? 0,
        ])->values();
    }

    /**
     * Return host roles as id/name pairs for channel permission management.
     */
    public function roles(): Collection
    {
        $class = $this->roleModelClass();
        if (! $class) {
            return collect();
        }

        $nameCol = (string) config('relay.role_columns.name', 'name');

        return $class::query()
            ->orderBy($nameCol)
            ->get()
            ->map(fn ($item) => [
                'id' => (int) $item->getKey(),
                'name' => (string) ($item->{$nameCol} ?? ''),
            ])
            ->values();
    }
}
