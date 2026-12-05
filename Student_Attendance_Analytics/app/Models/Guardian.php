<?php

namespace App\Models;

use App\Services\Telegram;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A parent or guardian. A contact only: receives messages, never logs in. */
#[Fillable(['name', 'name_km', 'phone', 'telegram_chat_id'])]
class Guardian extends Model
{
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class)
            ->withPivot('relation')
            ->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ParentMessage::class);
    }

    /** Telegram when the parent joined the school's bot, otherwise SMS. */
    public function preferredChannel(): string
    {
        return $this->telegram_chat_id ? 'telegram' : 'sms';
    }

    /**
     * The parent's personal Telegram invite: https://t.me/<school bot>?start=<code>.
     * Opening it and pressing Start links this parent automatically (ParentReplies).
     * The code is made the first time and works once. Null when Telegram is not set up.
     */
    public function telegramInviteLink(): ?string
    {
        $bot = app(Telegram::class)->username();
        if (! $bot) {
            return null;
        }
        // A code from a re-connect QR has an end time; the normal invite (printed card) has none
        if (! $this->telegram_invite || $this->telegram_invite_expires_at) {
            $this->forceFill(['telegram_invite' => Str::random(24), 'telegram_invite_expires_at' => null])->save();
        }

        return "https://t.me/{$bot}?start={$this->telegram_invite}";
    }

    /** Minutes a re-connect QR code works. */
    public const RECONNECT_MINUTES = 10;

    /**
     * A parent already on Telegram changes phone or account: a NEW one-time code that works for
     * 10 minutes. The old Telegram stays linked until the new account presses Start (ParentReplies::join);
     * then it is replaced and gets no more messages. A second click makes the earlier code useless.
     */
    public function newReconnectLink(): ?string
    {
        $bot = app(Telegram::class)->username();
        if (! $bot) {
            return null;
        }
        $this->forceFill([
            'telegram_invite' => Str::random(24),
            'telegram_invite_expires_at' => now()->addMinutes(self::RECONNECT_MINUTES),
        ])->save();

        return "https://t.me/{$bot}?start={$this->telegram_invite}";
    }

    protected function casts(): array
    {
        return ['telegram_invite_expires_at' => 'datetime'];
    }
}
