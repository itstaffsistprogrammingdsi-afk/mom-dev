<?php

use App\Http\Controllers\ActionItemController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BranchController as AdminBranchController;
use App\Http\Controllers\Admin\DivisionController as AdminDivisionController;
use App\Http\Controllers\Admin\RoleController as AdminRoleController;
use App\Http\Controllers\Admin\TemplateController as AdminTemplateController;
use App\Http\Controllers\Admin\TopicController as AdminTopicController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\CollabTokenController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DecisionController;
use App\Http\Controllers\DivisionController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\MeetingAdminController;
use App\Http\Controllers\MeetingAiController;
use App\Http\Controllers\MeetingAttendanceController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\MeetingEditRequestController;
use App\Http\Controllers\MeetingEncryptionController;
use App\Http\Controllers\MeetingExportController;
use App\Http\Controllers\MeetingShareController;
use App\Http\Controllers\MeetingShareUnlockController;
use App\Http\Controllers\MeetingSignatureController;
use App\Http\Controllers\MeetingTrackoController;
use App\Http\Controllers\MobileAppController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PeopleController;
use App\Http\Controllers\QuickNoteController;
use App\Http\Controllers\RelatedController;
use App\Http\Controllers\TopicController;
use App\Http\Controllers\TrackoIntegrationController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('health');

Route::get('unduh/apk', [MobileAppController::class, 'download'])
    ->middleware('throttle:30,1')
    ->name('mobile.apk');

Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'dashboard' : 'login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('pencarian-global', GlobalSearchController::class)
        ->middleware('throttle:60,1')
        ->name('global-search');

    Route::get('notulen', [MeetingController::class, 'index'])->name('meetings.index');
    Route::get('notulen/buat', [MeetingController::class, 'create'])->name('meetings.create');
    Route::post('notulen', [MeetingController::class, 'store'])->name('meetings.store');
    Route::get('notulen/{meeting}', [MeetingController::class, 'show'])->name('meetings.show');
    Route::get('notulen/{meeting}/sunting', [MeetingController::class, 'edit'])->name('meetings.edit');
    Route::patch('notulen/{meeting}/autosave', [MeetingController::class, 'autosave'])->name('meetings.autosave');
    Route::patch('notulen/{meeting}', [MeetingController::class, 'update'])->name('meetings.update');
    Route::delete('notulen/{meeting}', [MeetingController::class, 'destroy'])->name('meetings.destroy');
    Route::post('notulen/{meeting}/finalkan', [MeetingController::class, 'finalize'])->name('meetings.finalize');
    Route::post('notulen/{meeting}/kunci', [MeetingController::class, 'lock'])->name('meetings.lock');
    Route::post('notulen/{meeting}/buka-kunci', [MeetingController::class, 'unlock'])->name('meetings.unlock');
    Route::post('notulen/{meeting}/versi/{version}/pulihkan', [MeetingController::class, 'restoreVersion'])->name('meetings.versions.restore');

    Route::post('notulen/{meeting}/tanda-tangan/{role}', [MeetingSignatureController::class, 'store'])
        ->whereIn('role', ['creator', 'approver'])
        ->name('meeting-signatures.store');
    Route::delete('notulen/{meeting}/tanda-tangan/{role}', [MeetingSignatureController::class, 'destroy'])
        ->whereIn('role', ['creator', 'approver'])
        ->name('meeting-signatures.destroy');

    Route::patch('notulen/{meeting}/admin-dokumen', [MeetingAdminController::class, 'update'])
        ->name('meeting-admins.update');
    Route::post('notulen/{meeting}/permintaan-edit', [MeetingEditRequestController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('meetings.edit-requests.store');
    Route::patch('notulen/{meeting}/permintaan-edit/{editRequest}', [MeetingEditRequestController::class, 'update'])
        ->name('meetings.edit-requests.update');
    Route::patch('notulen/{meeting}/peserta/{participant}/kehadiran', [MeetingAttendanceController::class, 'update'])
        ->name('meeting-participants.attendance');
    Route::get('tanda-tangan/{signature}', [MeetingSignatureController::class, 'show'])->name('meeting-signatures.show');

    Route::post('notulen/{meeting}/lampiran', [AttachmentController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('attachments.store');
    Route::get('lampiran/{attachment}', [AttachmentController::class, 'download'])
        ->middleware('throttle:120,1')
        ->name('attachments.download');
    Route::delete('lampiran/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');

    Route::get('notulen/{meeting}/ekspor/pdf', [MeetingExportController::class, 'pdf'])
        ->middleware('throttle:30,1')
        ->name('meetings.export.pdf');
    Route::get('notulen/{meeting}/ekspor/word', [MeetingExportController::class, 'docx'])
        ->middleware('throttle:30,1')
        ->name('meetings.export.word');
    Route::post('notulen/{meeting}/bagikan', [MeetingShareController::class, 'send'])
        ->middleware('throttle:20,1')
        ->name('meetings.share');
    Route::get('notulen/{meeting}/buka', [MeetingShareUnlockController::class, 'show'])
        ->name('meetings.share-unlock');
    Route::post('notulen/{meeting}/buka', [MeetingShareUnlockController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('meetings.share-unlock.store');

    Route::patch('notulen/{meeting}/password-dokumen', [MeetingEncryptionController::class, 'updatePassword'])
        ->middleware('throttle:10,1')
        ->name('meetings.encryption.password');
    Route::post('notulen/{meeting}/enkripsi-dibuka', [MeetingEncryptionController::class, 'unlocked'])
        ->middleware('throttle:30,1')
        ->name('meetings.encryption.unlock');

    Route::post('notulen/{meeting}/ai/resume', [MeetingAiController::class, 'generate'])
        ->middleware('throttle:10,1')
        ->name('meetings.ai.generate');
    Route::get('notulen/{meeting}/ai/resume/status', [MeetingAiController::class, 'status'])
        ->middleware('throttle:120,1')
        ->name('meetings.ai.status');
    Route::post('ai-summaries/{aiSummary}/approve', [MeetingAiController::class, 'approve'])->name('ai-summaries.approve');
    Route::post('ai-summaries/{aiSummary}/reject', [MeetingAiController::class, 'reject'])->name('ai-summaries.reject');
    Route::patch('ai-summaries/{aiSummary}', [MeetingAiController::class, 'update'])->name('ai-summaries.update');
    Route::post('ai-summaries/{aiSummary}/terapkan', [MeetingAiController::class, 'applyToMeeting'])->name('ai-summaries.apply');

    Route::get('quick-notes', [QuickNoteController::class, 'index'])->name('quick-notes.index');
    Route::get('quick-notes/buat', [QuickNoteController::class, 'create'])->name('quick-notes.create');
    Route::post('quick-notes', [QuickNoteController::class, 'store'])->name('quick-notes.store');
    Route::get('quick-notes/{quickNote}/foto/{photo}', [QuickNoteController::class, 'photoItem'])->name('quick-notes.photo-item');
    Route::get('quick-notes/{quickNote}/foto', [QuickNoteController::class, 'photo'])->name('quick-notes.photo');
    Route::get('quick-notes/{quickNote}', [QuickNoteController::class, 'show'])->name('quick-notes.show');
    Route::get('quick-notes/{quickNote}/sunting', [QuickNoteController::class, 'edit'])->name('quick-notes.edit');
    Route::patch('quick-notes/{quickNote}', [QuickNoteController::class, 'update'])->name('quick-notes.update');
    Route::delete('quick-notes/{quickNote}', [QuickNoteController::class, 'destroy'])->name('quick-notes.destroy');
    Route::post('quick-notes/{quickNote}/respons', [QuickNoteController::class, 'respond'])->name('quick-notes.respond');

    Route::get('terkait-saya', RelatedController::class)->name('related.index');

    Route::get('topik', [TopicController::class, 'index'])->name('topics.index');
    Route::get('topik/id/{topic}', [TopicController::class, 'show'])->name('topics.show-id');
    Route::get('topik/{topic:slug}', [TopicController::class, 'show'])->name('topics.show');

    Route::get('divisi/id/{division}', [DivisionController::class, 'show'])->name('divisions.show-id');
    Route::get('divisi/{division:slug}', [DivisionController::class, 'show'])->name('divisions.show');
    Route::get('orang/{user}', [PeopleController::class, 'show'])->name('people.show');

    Route::get('tugas', [ActionItemController::class, 'index'])->name('action-items.index');
    Route::post('notulen/{meeting}/keputusan', [DecisionController::class, 'store'])->name('decisions.store');
    Route::patch('keputusan/{decision}', [DecisionController::class, 'update'])->name('decisions.update');
    Route::delete('keputusan/{decision}', [DecisionController::class, 'destroy'])->name('decisions.destroy');

    Route::post('notulen/{meeting}/tugas', [ActionItemController::class, 'store'])->name('action-items.store');
    Route::patch('tugas/{actionItem}', [ActionItemController::class, 'update'])->name('action-items.update');
    Route::delete('tugas/{actionItem}', [ActionItemController::class, 'destroy'])->name('action-items.destroy');
    Route::patch('tugas/{actionItem}/pic', [ActionItemController::class, 'linkPic'])->name('action-items.pic');
    Route::patch('tugas/{actionItem}/status', [ActionItemController::class, 'updateStatus'])->name('action-items.status');
    Route::post('tugas/{actionItem}/feedback', [ActionItemController::class, 'storeFeedback'])->name('action-items.feedback.store');
    Route::get('tugas/{actionItem}/respons/{feedback}/foto', [ActionItemController::class, 'feedbackPhoto'])->name('action-items.feedback.photo');

    Route::get('tracko/boards', [TrackoIntegrationController::class, 'boards'])->name('tracko.boards');
    Route::post('tugas/{actionItem}/tracko', [TrackoIntegrationController::class, 'store'])
        ->name('action-items.tracko.store');

    Route::post('notulen/{meeting}/tracko', [MeetingTrackoController::class, 'store'])
        ->name('meetings.tracko.store');
    Route::get('notulen/{meeting}/tracko/status', [MeetingTrackoController::class, 'status'])
        ->name('meetings.tracko.status');
    Route::post('notulen/{meeting}/tracko/retry', [MeetingTrackoController::class, 'retry'])
        ->name('meetings.tracko.retry');

    Route::get('notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifikasi/baca-semua', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('notifikasi/{notification}/baca', [NotificationController::class, 'markRead'])->name('notifications.read');

    Route::post('collab/token/{meeting}', CollabTokenController::class)
        ->middleware('throttle:30,1')
        ->name('collab.token');

    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('cabang', [AdminBranchController::class, 'index'])->name('branches.index');
        Route::post('cabang', [AdminBranchController::class, 'store'])->name('branches.store');
        Route::patch('cabang/{branch}', [AdminBranchController::class, 'update'])->name('branches.update');
        Route::delete('cabang/{branch}', [AdminBranchController::class, 'destroy'])->name('branches.destroy');

        Route::get('peran', [AdminRoleController::class, 'index'])->name('roles.index');

        Route::middleware('permission:admin.roles')->group(function () {
            Route::post('peran', [AdminRoleController::class, 'store'])->name('roles.store');
            Route::patch('peran/{role}', [AdminRoleController::class, 'update'])->name('roles.update');
            Route::delete('peran/{role}', [AdminRoleController::class, 'destroy'])->name('roles.destroy');
        });

        Route::middleware('permission:admin.manage')->group(function () {
            Route::get('divisi', [AdminDivisionController::class, 'index'])->name('divisions.index');
            Route::post('divisi', [AdminDivisionController::class, 'store'])->name('divisions.store');
            Route::patch('divisi/{division}', [AdminDivisionController::class, 'update'])->name('divisions.update');
            Route::delete('divisi/{division}', [AdminDivisionController::class, 'destroy'])->name('divisions.destroy');

            Route::get('topik', [AdminTopicController::class, 'index'])->name('topics.index');
            Route::post('topik', [AdminTopicController::class, 'store'])->name('topics.store');
            Route::patch('topik/{topic}/status', [AdminTopicController::class, 'toggleStatus'])->name('topics.toggle');

            Route::get('template', [AdminTemplateController::class, 'index'])->name('templates.index');
            Route::post('template', [AdminTemplateController::class, 'store'])->name('templates.store');
            Route::get('template/{template}/sunting', [AdminTemplateController::class, 'edit'])->name('templates.edit');
            Route::patch('template/{template}', [AdminTemplateController::class, 'update'])->name('templates.update');
            Route::patch('template/{template}/status', [AdminTemplateController::class, 'toggleStatus'])->name('templates.toggle');

            Route::get('pengguna', [AdminUserController::class, 'index'])->name('users.index');
            Route::post('pengguna', [AdminUserController::class, 'store'])->name('users.store');
            Route::post('pengguna/tracko-sync', [AdminUserController::class, 'syncTracko'])->name('users.tracko-sync');
            Route::patch('pengguna/{user}', [AdminUserController::class, 'update'])->name('users.update');
            Route::delete('pengguna/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
        });

        Route::middleware('permission:admin.audit')->group(function () {
            Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
            Route::get('log-sistem', [AuditLogController::class, 'index'])->name('system-logs.index');
        });
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
