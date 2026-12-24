<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exam extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'description',
        'instructions',
        'event_slug',
        'jenjang',
        'bidang_lomba',
        'duration_minutes',
        'start_at',
        'end_at',
        'score_correct',
        'score_wrong',
        'score_empty',
        'shuffle_questions',
        'shuffle_options',
        'show_score',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'score_correct' => 'float',
            'score_wrong' => 'float',
            'score_empty' => 'float',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
            'show_score' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('order_number')->orderBy('id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ExamSession::class);
    }

    public function isOpenNow(): bool
    {
        $now = now();

        return $this->is_active && $now->between($this->start_at, $this->end_at);
    }

    public function matchesParticipant(Participant $participant): bool
    {
        return $this->event_slug === $participant->event_slug
            && $this->jenjang === $participant->jenjang
            && $this->bidang_lomba === $participant->bidang_lomba;
    }
}
