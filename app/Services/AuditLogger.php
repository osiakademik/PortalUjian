<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

class AuditLogger
{
    /**
     * Keys that must never be persisted into audit_logs.details.
     */
    private const FORBIDDEN_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'token',
        'remember_token',
        'api_token',
        'secret',
        'correct_label',
        'is_correct',
        'answer_key',
    ];

    /**
     * Record an administrative audit log safely without interrupting the main action.
     *
     * @param  array<string, mixed>  $details
     */
    public static function log(string $action, ?Model $model = null, array $details = [], ?User $user = null): void
    {
        try {
            $actor = $user ?? Auth::guard('web')->user();
            $request = request();

            $userAgent = $request?->userAgent();
            if ($userAgent !== null) {
                $userAgent = mb_substr($userAgent, 0, 255);
            }

            AuditLog::query()->create([
                'user_id' => $actor?->id,
                'user_name' => $actor?->name,
                'action' => $action,
                'auditable_type' => $model ? $model->getMorphClass() : null,
                'auditable_id' => $model?->getKey(),
                'details' => self::sanitizeDetails($details),
                'ip_address' => $request?->ip(),
                'user_agent' => $userAgent,
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::error('Gagal mencatat audit log.', [
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<mixed>  $details
     * @return array<mixed>
     */
    private static function sanitizeDetails(array $details): array
    {
        $sanitized = [];

        foreach ($details as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::FORBIDDEN_KEYS, true)) {
                continue;
            }

            $sanitized[$key] = is_array($value)
                ? self::sanitizeDetails($value)
                : $value;
        }

        return $sanitized;
    }
}
