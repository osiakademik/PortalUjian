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
        'published_at',
        'cache_warmed_at',
        'cache_questions_count',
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
            'published_at' => 'datetime',
            'cache_warmed_at' => 'datetime',
            'cache_questions_count' => 'integer',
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

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    public function lifecycleStatus(): string
    {
        if (! $this->isPublished()) {
            return 'draft';
        }

        $now = now('Asia/Jakarta');

        if ($now->lt($this->start_at)) {
            return 'terjadwal';
        }

        if ($now->lte($this->end_at)) {
            return 'berlangsung';
        }

        return 'selesai';
    }

    public function isLocked(): bool
    {
        if (! $this->isPublished()) {
            return false;
        }

        return now('Asia/Jakarta')->gte($this->start_at) || $this->sessions()->exists();
    }

    /**
     * @return array<int, string>
     */
    public function publishValidationErrors(): array
    {
        $errors = [];

        if (! $this->start_at || ! $this->end_at || $this->end_at->lte($this->start_at)) {
            $errors[] = 'Waktu selesai harus setelah waktu mulai.';
        } elseif ($this->duration_minutes <= 0 || $this->start_at->diffInMinutes($this->end_at) < $this->duration_minutes) {
            $errors[] = 'Durasi pengerjaan harus lebih dari 0 dan tidak melebihi rentang waktu mulai–selesai.';
        }

        $questions = $this->questions()->with('options')->get();
        if ($questions->isEmpty()) {
            $errors[] = 'Ujian harus memiliki minimal 1 soal sebelum dipublikasikan.';

            return $errors;
        }

        foreach ($questions as $question) {
            $qErrors = $question->validationIssues();
            foreach ($qErrors as $err) {
                $errors[] = "Soal #{$question->order_number}: {$err}";
            }
        }

        return $errors;
    }

    public function isOpenNow(): bool
    {
        $now = now();

        return $this->is_active && $this->isPublished() && $now->between($this->start_at, $this->end_at);
    }

    public function matchesParticipant(Participant $participant): bool
    {
        return $this->event_slug === $participant->event_slug
            && self::normalizeJenjang($this->jenjang) === self::normalizeJenjang($participant->jenjang)
            && self::normalizeBidang($this->bidang_lomba) === self::normalizeBidang($participant->bidang_lomba);
    }

    public static function normalizeJenjang(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $value)));
    }

    public static function normalizeBidang(string $value): string
    {
        $norm = mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $value)));

        return match ($norm) {
            'ipa', 'sains', 'ipa/sains', 'ipa / sains' => 'ipa / sains',
            'informatika', 'komputer', 'informatika/komputer', 'informatika / komputer' => 'informatika / komputer',
            default => $norm,
        };
    }
}
