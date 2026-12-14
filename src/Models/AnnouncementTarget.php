<?php

namespace TelegramBotEssentials\Announcements\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;
use TelegramBotEssentials\Announcements\Database\Factories\AnnouncementTargetFactory;
use TelegramBotEssentials\Essence\Models\Bot;
use TelegramBotEssentials\Essence\Models\BotUser;

class AnnouncementTarget extends Model
{
    use BelongsToTenant;
    use HasFactory;

    protected $guarded = [
        'id',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'status' => 'string',
    ];

    protected static function booted(): void
    {
        // An alert sent by hand counts like one the sweep sent, so the sweep
        // does not send it again. Recorded on delivery, never earlier: a
        // recipient waiting in an unsent draft must not hold the alert back.
        static::saving(function (self $target): void {
            if ($target->status !== 'sent' || ! $target->isDirty('status') || $target->getAttribute('alert_key') !== null) {
                return;
            }

            $announcement = $target->announcement;
            if (! $announcement instanceof Announcement || $announcement->alert_key === null) {
                return;
            }

            // The repeat period and the daily cap run from now, not from when the draft was made.
            $target->forceFill(['alert_key' => $announcement->alert_key, 'created_at' => now()]);
        });
    }

    public static function newFactory(): AnnouncementTargetFactory
    {
        return AnnouncementTargetFactory::new();
    }

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }

    public function botUser(): BelongsTo
    {
        return $this->belongsTo(BotUser::class);
    }
}
