<?php

namespace App\Http\Controllers\Participant;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Participant;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        /** @var Participant $participant */
        $participant = Auth::guard('participant')->user();

        $exams = Exam::query()
            ->where('event_slug', $participant->event_slug)
            ->where('jenjang', $participant->jenjang)
            ->where('bidang_lomba', $participant->bidang_lomba)
            ->where('is_active', true)
            ->whereNotNull('published_at')
            ->withCount('questions')
            ->orderBy('start_at')
            ->get();

        $sessionsByExamId = ExamSession::query()
            ->where('participant_id', $participant->id)
            ->whereIn('exam_id', $exams->pluck('id'))
            ->get()
            ->keyBy('exam_id');

        return view('participant.dashboard', [
            'participant' => $participant,
            'exams' => $exams,
            'sessionsByExamId' => $sessionsByExamId,
            'serverNowMs' => now()->getTimestampMs(),
        ]);
    }
}
