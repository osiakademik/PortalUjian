<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Question extends Model
{
    use HasFactory, SoftDeletes;

    public const ANNUL_ALL_CORRECT = 'all_correct';

    public const ANNUL_EXCLUDE = 'exclude';

    protected $fillable = [
        'exam_id',
        'order_number',
        'question_text',
        'image_path',
        'annulment_mode',
        'annulment_reason',
    ];

    protected function casts(): array
    {
        return [
            'exam_id' => 'integer',
            'order_number' => 'integer',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('label')->orderBy('id');
    }

    public function hasParticipantAnswers(): bool
    {
        return DB::table('exam_answers')->where('question_id', $this->id)->exists();
    }

    /**
     * @return array<int, string>
     */
    public function validationIssues(): array
    {
        $issues = [];

        if (trim(strip_tags((string) $this->question_text)) === '' && empty($this->image_path)) {
            $issues[] = 'Teks soal kosong.';
        }

        $options = $this->relationLoaded('options') ? $this->options : $this->options()->get();

        if ($options->count() < 2 || $options->count() > 5) {
            $issues[] = 'Jumlah opsi harus antara 2 sampai 5.';
        }

        $texts = [];
        foreach ($options as $opt) {
            $t = mb_strtolower(trim((string) $opt->option_text));
            if ($t === '' && empty($opt->image_path)) {
                $issues[] = "Opsi {$opt->label} kosong.";
            } elseif ($t !== '' && $t !== '-') {
                if (isset($texts[$t])) {
                    $issues[] = 'Terdapat teks opsi yang duplikat.';
                    break;
                }
                $texts[$t] = true;
            }
        }

        if ($this->annulment_mode === null) {
            $correctCount = $options->filter(fn ($opt) => (bool) $opt->is_correct)->count();
            if ($correctCount !== 1) {
                $issues[] = 'Harus memiliki tepat 1 jawaban benar.';
            }
        }

        return $issues;
    }
}
