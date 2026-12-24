<?php

namespace App\Models;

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

    public function isInProgress(): bool
    {
        return $this->status === 'in_progress';
    }

    public function isExpired(): bool
    {
        return now()->greaterThan($this->ends_at);
    }
}
