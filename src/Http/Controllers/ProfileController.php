<?php

namespace Abdu1hanan\Relay\Http\Controllers;

use Abdu1hanan\Relay\Models\ChatUserPresence;
use Abdu1hanan\Relay\Services\ChatAccessResolver;
use Abdu1hanan\Relay\Services\PresenceService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProfileController extends Controller
{
    public function __construct(
        protected ChatAccessResolver $access,
        protected PresenceService $presence
    ) {
    }

    public function update(Request $request): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();

        $validated = $request->validate([
            'display_name' => ['sometimes', 'required', 'string', 'max:80'],
            'avatar' => ['sometimes', 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:2048'],
            'remove_avatar' => ['sometimes', 'boolean'],
        ]);

        $record = $this->presence->getOrCreateForUser($userId);
        $disk = (string) config('relay.profile.avatar_disk', 'local');
        $updates = [];

        if (array_key_exists('display_name', $validated)) {
            $cleanName = trim($validated['display_name']);
            $updates['display_name'] = $cleanName;

            if (config('relay.profile.sync_to_user_model', true)) {
                $nameCol = $this->access->userColumn('name', 'name');
                if ($nameCol && method_exists($user, 'getTable') && Schema::hasColumn($user->getTable(), $nameCol)) {
                    $user->forceFill([$nameCol => $cleanName])->save();
                }
            }
        }

        if ($request->boolean('remove_avatar')) {
            if ($record->avatar_path && Storage::disk($disk)->exists($record->avatar_path)) {
                Storage::disk($disk)->delete($record->avatar_path);
            }
            $updates['avatar_path'] = null;

            $avatarCol = $this->access->userColumn('avatar');
            if ($avatarCol && config('relay.profile.sync_to_user_model', true) && method_exists($user, 'getTable') && Schema::hasColumn($user->getTable(), $avatarCol)) {
                $user->forceFill([$avatarCol => null])->save();
            }
        } elseif ($request->hasFile('avatar')) {
            $file = $request->file('avatar');
            $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');
            $filename = "{$userId}_" . Str::random(12) . ".{$ext}";
            $path = Storage::disk($disk)->putFileAs('relay-avatars', $file, $filename);

            if ($record->avatar_path && $record->avatar_path !== $path && Storage::disk($disk)->exists($record->avatar_path)) {
                Storage::disk($disk)->delete($record->avatar_path);
            }

            $updates['avatar_path'] = $path;
        }

        if ($updates !== []) {
            $record->update($updates);
            $record->refresh();
            $this->presence->broadcastUpdate($user, $record);
        }

        return response()->json([
            'current_user' => $this->access->serializeUser($user, $record, $this->presence),
            'presence' => $this->presence->serializePresence($record, $userId),
        ]);
    }

    public function avatar(int $userId): Response
    {
        $record = ChatUserPresence::query()->where('user_id', $userId)->first();
        if (! $record || ! $record->avatar_path) {
            abort(404);
        }

        $path = $record->avatar_path;
        if (! str_starts_with($path, 'relay-avatars/') || str_contains($path, '..')) {
            abort(404);
        }

        $disk = (string) config('relay.profile.avatar_disk', 'local');
        if (! Storage::disk($disk)->exists($path)) {
            abort(404);
        }

        $content = Storage::disk($disk)->get($path);
        $mime = Storage::disk($disk)->mimeType($path) ?: 'image/png';

        return response($content, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function logout(Request $request): JsonResponse|RedirectResponse
    {
        /** @var Authenticatable|null $user */
        $user = $request->user();
        if ($user) {
            $this->presence->markOffline($user);
        }

        Auth::guard()->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $redirect = (string) config('relay.logout_redirect', '/');

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'redirect' => $redirect,
            ]);
        }

        return redirect($redirect);
    }
}
