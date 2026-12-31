<?php

namespace Abdu1hanan\Relay\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatConversation extends Model
{
    protected $table = 'chat_conversations';

    protected $fillable = [
        'user_one_id',
        'user_two_id',
        'is_group',
        'name',
        'created_by',
        'participants_hash',
        'last_message_at',
    ];

    protected $casts = [
        'user_one_id' => 'integer',
        'user_two_id' => 'integer',
        'is_group' => 'boolean',
        'created_by' => 'integer',
        'last_message_at' => 'datetime',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'conversation_id');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(ChatDmRead::class, 'conversation_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ChatConversationParticipant::class, 'conversation_id');
    }

    public function participantIds(): array
    {
        if ($this->is_group) {
            $rows = $this->relationLoaded('participants')
                ? $this->participants
                : $this->participants()->get();

            return $rows->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all();
        }

        return array_values(array_filter([
            $this->user_one_id ? (int) $this->user_one_id : null,
            $this->user_two_id ? (int) $this->user_two_id : null,
        ]));
    }

    public function includesUser(int $userId): bool
    {
        if ($this->is_group) {
            if ($this->relationLoaded('participants')) {
                return $this->participants->contains(fn ($p) => (int) $p->user_id === $userId);
            }

            return $this->participants()->where('user_id', $userId)->exists();
        }

        return $this->user_one_id === $userId || $this->user_two_id === $userId;
    }

    public function otherUserId(int $userId): int
    {
        if ($this->is_group) {
            $other = collect($this->participantIds())->first(fn (int $id) => $id !== $userId);

            return $other ?? $userId;
        }

        return $this->user_one_id === $userId ? (int) $this->user_two_id : (int) $this->user_one_id;
    }

    /**
     * Compute a deterministic hash for a canonical sorted list of user IDs.
     */
    public static function computeParticipantsHash(array $userIds): string
    {
        $sorted = array_values(array_unique(array_map('intval', $userIds)));
        sort($sorted, SORT_NUMERIC);

        return hash('sha256', implode(',', $sorted));
    }
}
