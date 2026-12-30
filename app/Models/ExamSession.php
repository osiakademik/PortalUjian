<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class ExamSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'exam_id',
        'participant_id',
        'started_at',
        'ends_at',
        'submitted_at',
        'last_seen_at',
        'extra_seconds',
        'correct_count',
        'wrong_count',
        'empty_count',
        'score',
        'final_rank',
        'status',
        'seed',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'extra_seconds' => 0,
    ];

    protected function casts(): array
    {
        return [
            'exam_id' => 'integer',
            'participant_id' => 'integer',
            'started_at' => 'datetime',
            'ends_at' => 'datetime',
            'submitted_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'extra_seconds' => 'integer',
            'correct_count' => 'integer',
            'wrong_count' => 'integer',
            'empty_count' => 'integer',
            'score' => 'float',
            'final_rank' => 'integer',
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

    public function isInProgress(): bool
    {
        return $this->status === 'in_progress';
    }

    public function effectiveEndsAt(): Carbon
    {
        return $this->ends_at->copy()->addSeconds((int) $this->extra_seconds);
    }

    public function isExpired(): bool
    {
        return now()->greaterThan($this->effectiveEndsAt());
    }

    public function touchLastSeenThrottled(): void
    {
        if (Cache::add("session_seen_throttle:{$this->id}", 1, 15)) {
            self::query()->whereKey($this->id)->update(['last_seen_at' => now()]);
        }
    }
}
