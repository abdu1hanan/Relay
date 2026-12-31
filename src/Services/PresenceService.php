<?php

namespace Abdu1hanan\Relay\Services;

use Abdu1hanan\Relay\Events\PresenceUpdated;
use Abdu1hanan\Relay\Models\ChatUserPresence;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;

class PresenceService
{
    public function __construct(protected ChatAccessResolver $access)
    {
    }

    public function awayAfterSeconds(): int
    {
        return max(60, (int) config('relay.presence.away_after_seconds', 300));
    }

    public function offlineAfterSeconds(): int
    {
        return max(30, (int) config('relay.presence.offline_after_seconds', 90));
    }

    public function getOrCreateForUser(int $userId): ChatUserPresence
    {
        return ChatUserPresence::firstOrCreate(
            ['user_id' => $userId],
            [
                'availability' => 'active',
                'is_manual_away' => false,
            ]
        );
    }

    /**
     * Batch-load presence rows keyed by user_id in a single query.
     */
    public function loadByUserIds(array $userIds): Collection
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($userIds))));
        if ($ids === []) {
            return collect();
        }

        return ChatUserPresence::query()
            ->whereIn('user_id', $ids)
            ->get()
            ->keyBy('user_id');
    }

    /**
     * Record a heartbeat for the authenticated user without clearing manual away.
     */
    public function heartbeat(Authenticatable $user, bool $active = true): ChatUserPresence
    {
        $userId = (int) $user->getAuthIdentifier();
        $presence = $this->getOrCreateForUser($userId);
        $now = now();

        $updates = ['last_seen_at' => $now];
        if ($active) {
            $updates['last_active_at'] = $now;
        }
        if ($presence->availability === 'offline' && ! $presence->is_manual_away) {
            $updates['availability'] = 'active';
        }

        $presence->update($updates);
        $presence->refresh();

        $this->broadcastUpdate($user, $presence);

        return $presence;
    }

    /**
     * Touch last_seen_at/last_active_at silently on page/bootstrap loads.
     */
    public function touchSeen(Authenticatable $user): ChatUserPresence
    {
        $userId = (int) $user->getAuthIdentifier();
        $presence = $this->getOrCreateForUser($userId);
        $now = now();

        $presence->update([
            'last_seen_at' => $now,
            'last_active_at' => $now,
        ]);

        return $presence->refresh();
    }

    /**
     * Mark the user offline while preserving their manual preferences and status.
     */
    public function markOffline(Authenticatable $user): ChatUserPresence
    {
        $userId = (int) $user->getAuthIdentifier();
        $presence = $this->getOrCreateForUser($userId);

        $presence->update([
            'last_seen_at' => null,
        ]);
        $presence->refresh();

        $this->broadcastUpdate($user, $presence);

        return $presence;
    }

    /**
     * Set user availability ('active', 'away', or 'dnd').
     */
    public function setAvailability(Authenticatable $user, string $availability): ChatUserPresence
    {
        $userId = (int) $user->getAuthIdentifier();
        $presence = $this->getOrCreateForUser($userId);
        $now = now();

        $presence->update([
            'availability' => $availability,
            'is_manual_away' => $availability === 'away',
            'last_seen_at' => $now,
            'last_active_at' => $now,
        ]);
        $presence->refresh();

        $this->broadcastUpdate($user, $presence);

        return $presence;
    }

    /**
     * Set or clear custom status text and emoji with optional expiry.
     */
    public function setStatus(
        Authenticatable $user,
        ?string $statusText,
        ?string $statusEmoji,
        ?Carbon $expiresAt = null
    ): ChatUserPresence {
        $userId = (int) $user->getAuthIdentifier();
        $presence = $this->getOrCreateForUser($userId);

        $text = $statusText !== null ? trim($statusText) : null;
        $emoji = $statusEmoji !== null ? trim($statusEmoji) : null;

        if (($text === null || $text === '') && ($emoji === null || $emoji === '')) {
            return $this->clearStatus($user);
        }

        $presence->update([
            'status_text' => $text !== '' ? $text : null,
            'status_emoji' => $emoji !== '' ? $emoji : null,
            'status_expires_at' => $expiresAt,
        ]);
        $presence->refresh();

        $this->broadcastUpdate($user, $presence);

        return $presence;
    }

    public function clearStatus(Authenticatable $user): ChatUserPresence
    {
        $userId = (int) $user->getAuthIdentifier();
        $presence = $this->getOrCreateForUser($userId);

        $presence->update([
            'status_text' => null,
            'status_emoji' => null,
            'status_expires_at' => null,
        ]);
        $presence->refresh();

        $this->broadcastUpdate($user, $presence);

        return $presence;
    }

    /**
     * Pause or resume notifications for the authenticated user.
     */
    public function pauseNotifications(Authenticatable $user, ?Carbon $until): ChatUserPresence
    {
        $userId = (int) $user->getAuthIdentifier();
        $presence = $this->getOrCreateForUser($userId);

        $presence->update([
            'notifications_paused_until' => $until,
        ]);
        $presence->refresh();

        $this->broadcastUpdate($user, $presence);

        return $presence;
    }

    /**
     * Compute effective live presence: 'active', 'away', 'dnd', or 'offline'.
     */
    public function effectivePresence(?ChatUserPresence $presence): string
    {
        if (! $presence || ! $presence->last_seen_at) {
            return 'offline';
        }

        if ($presence->last_seen_at->lt(now()->subSeconds($this->offlineAfterSeconds()))) {
            return 'offline';
        }

        if ($presence->availability === 'dnd') {
            return 'dnd';
        }

        if ($presence->is_manual_away || $presence->availability === 'away') {
            return 'away';
        }

        if ($presence->last_active_at && $presence->last_active_at->lt(now()->subSeconds($this->awayAfterSeconds()))) {
            return 'away';
        }

        return 'active';
    }

    /**
     * Return active custom status, omitting expired status entries.
     *
     * @return array{status_text: ?string, status_emoji: ?string, status_expires_at: ?string}
     */
    public function activeStatus(?ChatUserPresence $presence): array
    {
        if (! $presence) {
            return [
                'status_text' => null,
                'status_emoji' => null,
                'status_expires_at' => null,
            ];
        }

        if ($presence->status_expires_at && $presence->status_expires_at->isPast()) {
            return [
                'status_text' => null,
                'status_emoji' => null,
                'status_expires_at' => null,
            ];
        }

        return [
            'status_text' => $presence->status_text ?: null,
            'status_emoji' => $presence->status_emoji ?: null,
            'status_expires_at' => $presence->status_expires_at?->toIso8601String(),
        ];
    }

    public function serializePresence(?ChatUserPresence $presence, int $userId): array
    {
        $status = $this->activeStatus($presence);
        $pausedUntil = ($presence?->notifications_paused_until && $presence->notifications_paused_until->isFuture())
            ? $presence->notifications_paused_until
            : null;

        return [
            'user_id' => $userId,
            'presence' => $this->effectivePresence($presence),
            'availability' => $presence?->availability ?? 'active',
            'is_manual_away' => (bool) ($presence?->is_manual_away ?? false),
            'status_text' => $status['status_text'],
            'status_emoji' => $status['status_emoji'],
            'status_expires_at' => $status['status_expires_at'],
            'notifications_paused' => $pausedUntil !== null,
            'notifications_paused_until' => $pausedUntil?->toIso8601String(),
            'last_seen_at' => $presence?->last_seen_at?->toIso8601String(),
        ];
    }

    public function onlineUserCount(): int
    {
        return ChatUserPresence::query()
            ->whereNotNull('last_seen_at')
            ->where('last_seen_at', '>=', now()->subSeconds($this->offlineAfterSeconds()))
            ->count();
    }

    public function broadcastUpdate(Authenticatable $user, ChatUserPresence $presence): void
    {
        if (! config('relay.broadcasting.enabled', true)) {
            return;
        }

        try {
            $userId = (int) $user->getAuthIdentifier();
            $serializedPresence = $this->serializePresence($presence, $userId);
            $serializedProfile = $this->access->serializeUser($user, $presence, $this);

            broadcast(new PresenceUpdated($userId, $serializedPresence, $serializedProfile))->toOthers();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
