<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Participant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View|RedirectResponse
    {
        if (Auth::guard('web')->user()?->isPanitia()) {
            return redirect()->route('admin.monitoring');
        }

        $stats = [
            'total_participants' => Participant::query()->count(),
            'active_exams' => Exam::query()->where('is_active', true)->count(),
            'in_progress_sessions' => ExamSession::query()->where('status', 'in_progress')->count(),
            'submitted_sessions' => ExamSession::query()->whereIn('status', ['submitted', 'auto_submitted', 'force_finished'])->count(),
        ];

        $recentExams = Exam::query()
            ->withCount(['questions', 'sessions'])
            ->orderByDesc('created_at')
            ->limit(8)
            ->get();

        return view('admin.dashboard', [
            'stats' => $stats,
            'recentExams' => $recentExams,
        ]);
    }
}
