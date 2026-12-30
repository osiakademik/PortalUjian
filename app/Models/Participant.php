<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Cache;

class Participant extends Authenticatable
{
    use HasFactory;

    protected $fillable = [
        'external_id',
        'registration_code',
        'username',
        'password_hash',
        'name',
        'jenjang',
        'bidang_lomba',
        'asal_sekolah',
        'kabupaten_kota',
        'event_slug',
        'event_exam_date',
        'active_session_id',
        'session_expires_at',
        'last_login_at',
        'last_login_ip',
        'last_login_user_agent',
    ];

    protected $hidden = [
        'password_hash',
        'remember_token',
    ];

    /**
     * Never cast password_hash to 'hashed' because it arrives pre-hashed from OsiAkademicWebApp.
     */
    protected function casts(): array
    {
        return [
            'external_id' => 'integer',
            'event_exam_date' => 'date',
            'session_expires_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (Participant $participant): void {
            if ($participant->wasChanged('active_session_id')) {
                Cache::forget("participant_session_lock:{$participant->id}");
            }
        });

        static::deleted(function (Participant $participant): void {
            Cache::forget("participant_session_lock:{$participant->id}");
            Cache::forget("participant_online:{$participant->id}");
        });
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getAuthPassword(): string
    {
        return (string) $this->password_hash;
    }

    public function hasActiveSessionLock(?string $exceptSessionId = null): bool
    {
        if (empty($this->active_session_id)) {
            return false;
        }

        if ($exceptSessionId !== null && $exceptSessionId !== '' && hash_equals($this->active_session_id, $exceptSessionId)) {
            return false;
        }

        return $this->session_expires_at === null || $this->session_expires_at->isFuture();
    }

    public function examSessions(): HasMany
    {
        return $this->hasMany(ExamSession::class);
    }
}
