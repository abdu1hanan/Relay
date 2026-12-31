<?php

namespace Abdu1hanan\Relay\Http\Controllers;

use Abdu1hanan\Relay\Services\ChatAccessResolver;
use Abdu1hanan\Relay\Services\PresenceService;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class PresenceController extends Controller
{
    public function __construct(
        protected PresenceService $presence,
        protected ChatAccessResolver $access
    ) {
    }

    public function heartbeat(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $active = $request->has('active') ? $request->boolean('active') : true;

        $record = $this->presence->heartbeat($user, $active);

        return response()->json([
            'presence' => $this->presence->serializePresence($record, (int) $user->getAuthIdentifier()),
        ]);
    }

    public function offline(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $record = $this->presence->markOffline($user);

        return response()->json([
            'ok' => true,
            'presence' => $this->presence->serializePresence($record, (int) $user->getAuthIdentifier()),
        ]);
    }

    public function availability(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        $validated = $request->validate([
            'availability' => ['required', Rule::in(['active', 'away', 'dnd'])],
        ]);

        $record = $this->presence->setAvailability($user, $validated['availability']);

        return response()->json([
            'presence' => $this->presence->serializePresence($record, (int) $user->getAuthIdentifier()),
            'current_user' => $this->access->serializeUser($user, $record, $this->presence),
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        $validated = $request->validate([
            'status_text' => ['nullable', 'string', 'max:120'],
            'status_emoji' => ['nullable', 'string', 'max:32'],
            'expires_in' => ['nullable', Rule::in(['never', '30m', '1h', '4h', 'today', 'week'])],
            'status_expires_at' => ['nullable', 'date'],
        ]);

        $expiresAt = null;
        if (! empty($validated['status_expires_at'])) {
            $expiresAt = Carbon::parse($validated['status_expires_at']);
        } elseif (! empty($validated['expires_in']) && $validated['expires_in'] !== 'never') {
            $expiresAt = match ($validated['expires_in']) {
                '30m' => now()->addMinutes(30),
                '1h' => now()->addHour(),
                '4h' => now()->addHours(4),
                'today' => now()->endOfDay(),
                'week' => now()->endOfWeek(),
                default => null,
            };
        }

        $record = $this->presence->setStatus(
            $user,
            $validated['status_text'] ?? null,
            $validated['status_emoji'] ?? null,
            $expiresAt
        );

        return response()->json([
            'presence' => $this->presence->serializePresence($record, (int) $user->getAuthIdentifier()),
            'current_user' => $this->access->serializeUser($user, $record, $this->presence),
        ]);
    }

    public function clearStatus(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $record = $this->presence->clearStatus($user);

        return response()->json([
            'presence' => $this->presence->serializePresence($record, (int) $user->getAuthIdentifier()),
            'current_user' => $this->access->serializeUser($user, $record, $this->presence),
        ]);
    }

    public function notifications(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();

        $validated = $request->validate([
            'duration' => ['nullable', Rule::in(['30m', '1h', '2h', 'tomorrow', 'resume'])],
            'paused_until' => ['nullable', 'date'],
        ]);

        $until = null;
        if (($validated['duration'] ?? null) === 'resume') {
            $until = null;
        } elseif (! empty($validated['paused_until'])) {
            $until = Carbon::parse($validated['paused_until']);
        } elseif (! empty($validated['duration'])) {
            $until = match ($validated['duration']) {
                '30m' => now()->addMinutes(30),
                '1h' => now()->addHour(),
                '2h' => now()->addHours(2),
                'tomorrow' => now()->addDay()->setTime(9, 0),
                default => null,
            };
        }

        $record = $this->presence->pauseNotifications($user, $until);

        return response()->json([
            'presence' => $this->presence->serializePresence($record, (int) $user->getAuthIdentifier()),
            'current_user' => $this->access->serializeUser($user, $record, $this->presence),
        ]);
    }
}
