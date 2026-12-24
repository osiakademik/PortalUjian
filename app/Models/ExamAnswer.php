<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamAnswer extends Model
{
    public const CREATED_AT = null;

    protected $fillable = [
        'exam_session_id',
        'question_id',
        'question_option_id',
        'is_doubtful',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'exam_session_id' => 'integer',
            'question_id' => 'integer',
            'question_option_id' => 'integer',
            'is_doubtful' => 'boolean',
            'updated_at' => 'datetime',
        ];
    }

    public function examSession(): BelongsTo
    {
        return $this->belongsTo(ExamSession::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(QuestionOption::class, 'question_option_id');
    }
}
