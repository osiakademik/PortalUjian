<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Participant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ParticipantSyncController extends Controller
{
    public function sync(Request $request): JsonResponse
    {
        $externalId = $request->input('external_id');
        $existing = is_numeric($externalId)
            ? Participant::query()->where('external_id', (int) $externalId)->first()
            : null;

        $validated = $request->validate([
            'external_id' => ['required', 'integer', 'min:1'],
            'registration_code' => ['required', 'string', 'max:100'],
            'username' => [
                'required',
                'string',
                'max:100',
                Rule::unique('participants', 'username')->ignore($existing?->id),
            ],
            'password_hash' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'jenjang' => ['required', 'string', 'max:50'],
            'bidang_lomba' => ['required', 'string', 'max:100'],
            'asal_sekolah' => ['required', 'string', 'max:255'],
            'kabupaten_kota' => ['required', 'string', 'max:255'],
            'event_slug' => ['required', 'string', 'max:150'],
            'event_exam_date' => ['nullable', 'date'],
        ]);

        // Store password_hash verbatim from OsiAkademicWebApp (never re-hash!).
        $participant = Participant::query()->updateOrCreate(
            ['external_id' => (int) $validated['external_id']],
            [
                'registration_code' => $validated['registration_code'],
                'username' => $validated['username'],
                'password_hash' => $validated['password_hash'],
                'name' => $validated['name'],
                'jenjang' => $validated['jenjang'],
                'bidang_lomba' => $validated['bidang_lomba'],
                'asal_sekolah' => $validated['asal_sekolah'],
                'kabupaten_kota' => $validated['kabupaten_kota'],
                'event_slug' => $validated['event_slug'],
                'event_exam_date' => $validated['event_exam_date'] ?? null,
            ],
        );

        $statusCode = $participant->wasRecentlyCreated ? 201 : 200;

        return response()->json([
            'status' => 'ok',
            'external_id' => (int) $participant->external_id,
        ], $statusCode);
    }
}
