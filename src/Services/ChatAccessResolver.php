<?php

namespace Abdu1hanan\Relay\Services;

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
     * Evaluate a configured callback (Closure, callable, or invokable class name).
     */
    protected function evaluateCallback(mixed $callback, Authenticatable $user): bool
    {
        if (is_callable($callback)) {
            return (bool) $callback($user);
        }

        if (is_string($callback) && class_exists($callback)) {
            $instance = app($callback);

            if (is_callable($instance)) {
                return (bool) $instance($user);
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

    public function userName(object $user): string
    {
        $col = $this->userColumn('name', 'name');

        return (string) ($col && isset($user->{$col}) ? $user->{$col} : 'Unknown');
    }

    public function userEmail(object $user): ?string
    {
        $col = $this->userColumn('email', 'email');

        return $col && isset($user->{$col}) ? (string) $user->{$col} : null;
    }

    public function userAvatar(object $user): ?string
    {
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

    public function userInitials(object $user): string
    {
        $name = trim($this->userName($user));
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
    public function serializeUser(object $user): array
    {
        return [
            'id' => (int) $user->getKey(),
            'name' => $this->userName($user),
            'email' => $this->userEmail($user),
            'avatar' => $this->userAvatar($user),
            'initials' => $this->userInitials($user),
            'is_admin' => $user instanceof Authenticatable ? $this->isAdmin($user) : false,
        ];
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
