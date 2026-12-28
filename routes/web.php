<?php

use App\Http\Controllers\Admin\AuditLogController as AdminAuditLogController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\CorrectionController as AdminCorrectionController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\ExamController as AdminExamController;
use App\Http\Controllers\Admin\MonitoringController as AdminMonitoringController;
use App\Http\Controllers\Admin\ProfileController as AdminProfileController;
use App\Http\Controllers\Admin\QuestionController as AdminQuestionController;
use App\Http\Controllers\Admin\QuestionImportController as AdminQuestionImportController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\Admin\ResultController as AdminResultController;
use App\Http\Controllers\Admin\UnmatchedParticipantController as AdminUnmatchedParticipantController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Participant\AuthController as ParticipantAuthController;
use App\Http\Controllers\Participant\DashboardController as ParticipantDashboardController;
use App\Http\Controllers\Participant\ExamController as ParticipantExamController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', [ParticipantAuthController::class, 'home'])->name('home');

// Symlink-free media endpoint for question images, options, and import previews.
Route::get('/media/{path}', [MediaController::class, 'show'])
    ->where('path', '.*')
    ->name('media.show');

// Participant Auth
Route::get('/login', [ParticipantAuthController::class, 'showLogin'])->name('participant.login');
Route::post('/login', [ParticipantAuthController::class, 'login'])
    ->middleware('throttle:participant-login')
    ->name('participant.login.attempt');
Route::post('/logout', [ParticipantAuthController::class, 'logout'])
    ->middleware('auth:participant')
    ->name('participant.logout');

// Participant Protected Area (Single Session + No Store)
Route::middleware(['auth:participant', 'participant.single_session', 'no.store'])->group(function () {
    Route::get('/dashboard', [ParticipantDashboardController::class, 'index'])->name('participant.dashboard');
    Route::post('/exams/{exam}/start', [ParticipantExamController::class, 'start'])->name('participant.exams.start');
    Route::get('/exams/{session}', [ParticipantExamController::class, 'show'])->name('participant.exams.show');
    Route::post('/exams/{session}/answers', [ParticipantExamController::class, 'saveAnswers'])
        ->middleware('throttle:exam-autosave')
        ->name('participant.exams.answers');
    Route::post('/exams/{session}/ping', [ParticipantExamController::class, 'ping'])
        ->middleware('throttle:exam-ping')
        ->name('participant.exams.ping');
    Route::post('/exams/{session}/submit', [ParticipantExamController::class, 'submit'])
        ->middleware('throttle:exam-submit')
        ->name('participant.exams.submit');
    Route::get('/exams/{session}/result', [ParticipantExamController::class, 'result'])->name('participant.exams.result');
});

// Admin / Panitia
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])
        ->middleware('throttle:admin-login')
        ->name('login.attempt');

    Route::middleware(['auth:web', 'no.store', 'password.changed'])->group(function () {
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

        // Accessible by both Admin and Panitia (read-only monitoring & results, plus own profile password)
        Route::middleware('role:admin,panitia')->group(function () {
            Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
            Route::get('monitoring', [AdminMonitoringController::class, 'index'])->name('monitoring');
            Route::get('monitoring/data', [AdminMonitoringController::class, 'data'])
                ->middleware('throttle:monitoring-data')
                ->name('monitoring.data');
            Route::get('monitoring/export/csv', [AdminMonitoringController::class, 'exportCsv'])->name('monitoring.export.csv');
            Route::get('monitoring/participants/{participant}', [AdminMonitoringController::class, 'detail'])->name('monitoring.detail');
            Route::get('results', [AdminResultController::class, 'index'])->name('results');
            Route::get('results/export/csv', [AdminResultController::class, 'exportCsv'])->name('results.export.csv');
            Route::get('results/export/pdf', [AdminResultController::class, 'exportPdf'])->name('results.export.pdf');
            Route::get('results/exports/{exportJob}/download', [AdminResultController::class, 'downloadExport'])->name('results.exports.download');

            Route::get('profile', [AdminProfileController::class, 'edit'])->name('profile.edit');
            Route::put('profile/password', [AdminProfileController::class, 'updatePassword'])->name('profile.password');
        });

        // Admin-only management routes
        Route::middleware('role:admin')->group(function () {
            Route::get('dashboard/data', [AdminDashboardController::class, 'data'])
                ->middleware('throttle:dashboard-data')
                ->name('dashboard.data');
            Route::get('participants/unmatched', [AdminUnmatchedParticipantController::class, 'index'])->name('participants.unmatched');
            Route::get('participants/unmatched/export/csv', [AdminUnmatchedParticipantController::class, 'exportCsv'])->name('participants.unmatched.export.csv');
            Route::resource('exams', AdminExamController::class)->except(['show']);
            Route::post('exams/{exam}/publish', [AdminExamController::class, 'publish'])->name('exams.publish');
            Route::post('exams/{exam}/duplicate', [AdminExamController::class, 'duplicate'])->name('exams.duplicate');
            Route::get('exams/{exam}/analysis', [AdminExamController::class, 'analysis'])->name('exams.analysis');
            Route::post('exams/{exam}/toggle-score', [AdminExamController::class, 'toggleScore'])->name('exams.toggle-score');
            Route::post('exams/{exam}/warm-cache', [AdminExamController::class, 'warmCache'])->name('exams.warm-cache');

            Route::get('exams/{exam}/corrections', [AdminCorrectionController::class, 'index'])->name('exams.corrections.index');
            Route::post('exams/{exam}/corrections/key', [AdminCorrectionController::class, 'updateKey'])->name('exams.corrections.key');
            Route::post('exams/{exam}/corrections/annul', [AdminCorrectionController::class, 'annul'])->name('exams.corrections.annul');

            Route::get('exams/{exam}/questions/import', [AdminQuestionImportController::class, 'showForm'])->name('exams.questions.import');
            Route::get('exams/{exam}/questions/import/sample-docx', [AdminQuestionImportController::class, 'downloadSampleDocx'])->name('exams.questions.import.sample-docx');
            Route::post('exams/{exam}/questions/import/preview', [AdminQuestionImportController::class, 'preview'])->name('exams.questions.import.preview');
            Route::post('exams/{exam}/questions/import/commit', [AdminQuestionImportController::class, 'commit'])->name('exams.questions.import.commit');
            Route::post('exams/{exam}/questions/import/cancel', [AdminQuestionImportController::class, 'cancel'])->name('exams.questions.import.cancel');

            Route::get('exams/{exam}/questions/preview', [AdminQuestionController::class, 'preview'])->name('exams.questions.preview');
            Route::delete('exams/{exam}/questions/bulk-delete', [AdminQuestionController::class, 'bulkDestroy'])->name('exams.questions.bulk-destroy');
            Route::patch('exams/{exam}/questions/{question}/reorder', [AdminQuestionController::class, 'reorder'])->name('exams.questions.reorder');
            Route::post('exams/{exam}/questions/{question}/duplicate', [AdminQuestionController::class, 'duplicate'])->name('exams.questions.duplicate');
            Route::delete('exams/{exam}/questions/{questionId}/force', [AdminQuestionController::class, 'forceDestroy'])->name('exams.questions.force-destroy');
            Route::resource('exams.questions', AdminQuestionController::class)->except(['show']);

            Route::post('participants/{participant}/reset-session', [AdminMonitoringController::class, 'resetSession'])->name('participants.reset-session');
            Route::post('sessions/{session}/force-finish', [AdminMonitoringController::class, 'forceFinish'])->name('sessions.force-finish');
            Route::post('sessions/{session}/add-time', [AdminMonitoringController::class, 'addTime'])->name('sessions.add-time');
            Route::post('monitoring/bulk-add-time', [AdminMonitoringController::class, 'bulkAddTime'])->name('monitoring.bulk-add-time');

            Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
            Route::post('users', [AdminUserController::class, 'store'])->name('users.store');
            Route::put('users/{user}', [AdminUserController::class, 'update'])->name('users.update');
            Route::patch('users/{user}/toggle-active', [AdminUserController::class, 'toggleActive'])->name('users.toggle-active');
            Route::post('users/{user}/reset-password', [AdminUserController::class, 'resetPassword'])->name('users.reset-password');
            Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');

            Route::get('results/{session}', [AdminResultController::class, 'show'])->name('results.show');
            Route::post('exams/{exam}/finalize', [AdminResultController::class, 'finalize'])->name('exams.finalize');
            Route::post('exams/{exam}/reopen-finalization', [AdminResultController::class, 'reopen'])->name('exams.reopen-finalization');

            Route::get('audit-logs', [AdminAuditLogController::class, 'index'])->name('audit-logs.index');
        });
    });
});
