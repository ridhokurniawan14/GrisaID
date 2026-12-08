<?php

use App\Http\Controllers\Api\V1\AcademicYearController;
use App\Http\Controllers\Api\V1\ClassroomController;
use App\Http\Controllers\Api\V1\StudentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Middleware\EnsureClientIsResourceOwner as ClientScope;
use App\Http\Controllers\Api\V1\MeController;
use Laravel\Passport\Http\Middleware\CheckToken;
use App\Http\Controllers\Api\V1\BrandingController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\PhotoController;
use App\Http\Controllers\Api\V1\CardController;
use App\Http\Controllers\Api\V1\CorrectionController;
use App\Http\Controllers\Api\V1\AnnouncementController;
use App\Http\Controllers\Api\V1\CalendarController;
use App\Http\Controllers\Api\V1\GateController;
use App\Http\Controllers\Api\V1\ContactsController;
use App\Http\Controllers\Api\V1\LeaveController;
use App\Http\Controllers\Api\V1\AlertController;
use App\Http\Controllers\Api\V1\JournalController;
use App\Http\Controllers\Api\V1\JournalMonitorController;
use App\Http\Controllers\Api\V1\ScheduleController;
use App\Http\Controllers\Api\V1\TeacherController;
use App\Http\Controllers\Api\V1\TeacherReviewController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\DisciplineController;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/ping', fn(Request $request) => response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
        'time' => now()->toIso8601String(),
    ]))->middleware(ClientScope::class)->name('ping');

    Route::get('/branding', BrandingController::class)->middleware('throttle:30,1')->name('branding');

    Route::middleware(['auth:api', CheckToken::using('me:read'), 'throttle:60,1'])->group(function () {
        Route::get('/me', MeController::class)->name('me');
        Route::get('/me/profile', ProfileController::class)->name('me.profile');
        Route::get('/me/photo', [PhotoController::class, 'show'])->name('me.photo');
        Route::get('/me/photo/file', [PhotoController::class, 'file'])->name('me.photo.file');
        Route::get('/me/card', [CardController::class, 'show'])->name('me.card');
        Route::get('/me/card/template/{side}', [CardController::class, 'template'])->name('me.card.template');
        Route::get('/me/corrections', [CorrectionController::class, 'index'])->name('me.corrections');
        Route::get('/me/announcements', [AnnouncementController::class, 'index'])->name('me.announcements');
        Route::get('/me/announcements/{id}/attachment', [AnnouncementController::class, 'attachment'])->whereNumber('id')->name('me.announcements.attachment');
        Route::get('/me/roster', [ContactsController::class, 'roster']);
        Route::get('/me/contacts', ContactsController::class);
        Route::get('/me/gate-token', [GateController::class, 'token'])->name('me.gate-token');
        Route::get('/me/teacher-profile', [TeacherController::class, 'profile']);
        Route::get('/me/class-dashboard', [TeacherController::class, 'dashboard']);
        Route::get('/me/class-attendance', [TeacherController::class, 'attendanceRecap']);
        Route::get('/me/class-attendance/day', [TeacherController::class, 'attendanceDay']);
        Route::get('me/leaves', [LeaveController::class, 'index']);
        Route::post('me/leaves', [LeaveController::class, 'store']);
        Route::delete('me/leaves/{id}', [LeaveController::class, 'destroy'])->whereNumber('id');
        Route::get('me/leaves/{id}/letter', [LeaveController::class, 'letter'])->whereNumber('id');
        Route::get('/me/calendar', [CalendarController::class, 'index']);
        Route::get('me/schedule', [ScheduleController::class, 'show']);
        Route::get('me/alerts', [AlertController::class, 'index']);
        Route::post('me/alerts/{id}/handle', [AlertController::class, 'handle'])->whereNumber('id');
        Route::get('me/journal', [JournalController::class, 'today']);
        Route::get('me/journal/history', [JournalController::class, 'history']);
        Route::post('me/journal', [JournalController::class, 'store']);
        Route::get('me/journal/monitor', [JournalMonitorController::class, 'index']);
        Route::get('me/journal/pdf', [JournalController::class, 'pdf']);
        Route::get('me/journal/recap', [JournalController::class, 'recap']);
        Route::get('me/journal/recap/pdf', [JournalController::class, 'recapPdf']);
        Route::get('me/reviews', [TeacherReviewController::class, 'index']);
        Route::post('me/reviews', [TeacherReviewController::class, 'store']);
        Route::get('me/reviews/mine', [TeacherReviewController::class, 'mine']);
        Route::get('me/reviews/overview', [TeacherReviewController::class, 'overview']);
        Route::get('me/reviews/teacher/{id}', [TeacherReviewController::class, 'teacher']);

        Route::prefix('me/reports')->group(function () {
            Route::get('meta', [ReportController::class, 'meta']);
            Route::get('students', [ReportController::class, 'students']);
            Route::get('mine', [ReportController::class, 'mine']);
            Route::get('homeroom', [ReportController::class, 'homeroom']);
            Route::get('inbox', [ReportController::class, 'inbox']);
            Route::post('/', [ReportController::class, 'store']);
            Route::get('{uuid}', [ReportController::class, 'show']);
            Route::post('{uuid}/status', [ReportController::class, 'update']);
            Route::post('{uuid}/notes', [ReportController::class, 'note']);
            Route::get('{uuid}/files/{id}', [ReportController::class, 'file']);
            Route::post('purge-rejected', [ReportController::class, 'purgeRejected']);  // taruh SEBELUM '{uuid}'
            Route::delete('{uuid}', [ReportController::class, 'destroy']);
        });

        Route::prefix('me/discipline')->group(function () {
            Route::get('meta', [DisciplineController::class, 'meta']);
            Route::get('students', [DisciplineController::class, 'students']);
            Route::get('overview', [DisciplineController::class, 'overview']);
            Route::get('mine', [DisciplineController::class, 'mine']);
            Route::get('homeroom', [DisciplineController::class, 'homeroom']);
            Route::get('students/{uuid}', [DisciplineController::class, 'show']);
            Route::post('students/{uuid}/letters', [DisciplineController::class, 'issue']);
            Route::post('records', [DisciplineController::class, 'store']);
            Route::post('records/{uuid}/void', [DisciplineController::class, 'void']);
            Route::get('letters/{uuid}/pdf', [DisciplineController::class, 'letterPdf']);
            Route::get('report/{uuid}/students', [DisciplineController::class, 'reportStudents']);
        });
    });
    Route::middleware(['auth:api', CheckToken::using('gate:scan'), 'throttle:120,1'])->group(function () {
        Route::post('/gate/scan', [GateController::class, 'scan'])->name('gate.scan');
        Route::get('/gate/students', [GateController::class, 'search']);
        Route::post('/gate/manual', [GateController::class, 'manual']);
        Route::get('/gate/today', [GateController::class, 'today']);
        Route::post('/gate/attendance/delete', [GateController::class, 'destroyMany']);
        Route::get('/gate/classes', [GateController::class, 'classes']);
        Route::get('/gate/summary', [GateController::class, 'summary']);
        Route::get('/gate/report', [GateController::class, 'report']);
        Route::get('/me/gate-status', [GateController::class, 'status']);
    });
    Route::middleware(['auth:api', CheckToken::using('profile:write'), 'throttle:5,60'])->group(function () {
        Route::post('/me/photo', [PhotoController::class, 'store'])->name('me.photo.store');
    });
    // throttle:max,MENIT — 10 per 60 MENIT hanya untuk pengajuan perbaikan data (jarang dipakai).
    Route::middleware(['auth:api', CheckToken::using('profile:write'), 'throttle:10,60'])->group(function () {
        Route::post('/me/corrections', [CorrectionController::class, 'store'])->name('me.corrections.store');
    });
    // Aksi wali kelas yang wajar dilakukan berulang (tandai sakit/izin per siswa, lengkapi nomor WA ortu): 120 per menit.
    Route::middleware(['auth:api', CheckToken::using('profile:write'), 'throttle:120,1'])->group(function () {
        Route::put('/me/roster/{uuid}/guardian', [TeacherController::class, 'saveGuardian']);
        Route::put('/me/class-attendance/day', [TeacherController::class, 'markAttendance']);
    });

    Route::middleware(ClientScope::using('students:read'))->group(function () {
        Route::get('/students', [StudentController::class, 'index'])->name('students.index');
        // {identifier} = UUID atau NISN (NIS memuat karakter "/", gunakan filter ?nis= pada daftar siswa)
        Route::get('/students/{identifier}', [StudentController::class, 'show'])
            ->where('identifier', '[0-9a-fA-F-]{10,36}')
            ->name('students.show');
    });

    Route::middleware(ClientScope::using('classes:read'))->group(function () {
        Route::get('/classes', [ClassroomController::class, 'index'])->name('classes.index');
    });

    Route::middleware(ClientScope::using('academic-years:read'))->group(function () {
        Route::get('/academic-years', [AcademicYearController::class, 'index'])->name('academic-years.index');
        Route::get('/academic-years/current', [AcademicYearController::class, 'current'])->name('academic-years.current');
    });
});
