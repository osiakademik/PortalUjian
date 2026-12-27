<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'exam_id',
        'participant_id',
        'started_at',
        'ends_at',
        'extra_seconds',
        'last_seen_at',
        'submitted_at',
        'correct_count',
        'wrong_count',
        'empty_count',
        'score',
        'status',
        'seed',
    ];

    protected function casts(): array
    {
        return [
            'exam_id' => 'integer',
            'participant_id' => 'integer',
            'started_at' => 'datetime',
            'ends_at' => 'datetime',
            'extra_seconds' => 'integer',
            'last_seen_at' => 'datetime',
            'submitted_at' => 'datetime',
            'correct_count' => 'integer',
            'wrong_count' => 'integer',
            'empty_count' => 'integer',
            'score' => 'float',
            'seed' => 'integer',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(ExamAnswer::class);
    }

    public function effectiveEndsAt(): Carbon
    {
        return $this->ends_at->copy()->addSeconds((int) $this->extra_seconds);
    }

    public function remainingSeconds(): int
    {
        if (! $this->isInProgress()) {
            return 0;
        }

        return max(0, (int) now()->diffInSeconds($this->effectiveEndsAt(), false));
    }

    public function connectionStatus(): string
    {
        if (! $this->isInProgress()) {
            return 'finished';
        }

        if (! $this->last_seen_at) {
            return 'offline';
        }

        $secondsAgo = max(0, (int) $this->last_seen_at->diffInSeconds(now(), false));
        $onlineMax = (int) config('osia.monitoring.online_threshold_seconds', 30);
        $unstableMax = (int) config('osia.monitoring.unstable_threshold_seconds', 90);

        if ($secondsAgo < $onlineMax) {
            return 'online';
        }

        if ($secondsAgo <= $unstableMax) {
            return 'unstable';
        }

        return 'offline';
    }

    public function isInProgress(): bool
    {
        return $this->status === 'in_progress';
    }

    public function isExpired(): bool
    {
        return now()->greaterThan($this->effectiveEndsAt());
    }
}
