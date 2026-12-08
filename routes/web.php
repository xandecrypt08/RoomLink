<?php

use App\Http\Controllers\AcademicTermController;
use App\Http\Controllers\Admin\BuildingController;
use App\Http\Controllers\Admin\CampusController;
use App\Http\Controllers\Admin\ClassroomController;
use App\Http\Controllers\Admin\ClassSessionController;
use App\Http\Controllers\Admin\CollegeController;
use App\Http\Controllers\Admin\CurriculumController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FacilityController;
use App\Http\Controllers\Admin\FacultyController;
use App\Http\Controllers\Admin\FloorController;
use App\Http\Controllers\Admin\ProgramController;
use App\Http\Controllers\Admin\ProgramSubjectController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RoomController;
use App\Http\Controllers\Admin\RoomIssueController;
use App\Http\Controllers\Admin\RoomMaintenanceController;
use App\Http\Controllers\Admin\SectionController;
use App\Http\Controllers\Admin\SectionStudentImportController;
use App\Http\Controllers\Admin\StudentImportController;
use App\Http\Controllers\Admin\SubjectController;
use App\Http\Controllers\Admin\SubjectImportController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DocumentReadingController;
use App\Http\Controllers\Faculty\CancelAheadController;
use App\Http\Controllers\Faculty\CancelTodayController;
use App\Http\Controllers\Faculty\ClassNotHeldController;
use App\Http\Controllers\Faculty\ClassroomSessionController;
use App\Http\Controllers\Faculty\ClassroomTransferController;
use App\Http\Controllers\Faculty\FacultyDashboardController;
use App\Http\Controllers\Faculty\MyClassController;
use App\Http\Controllers\Faculty\MyScheduleController;
use App\Http\Controllers\Faculty\RoomIssueController as FacultyRoomIssueController;
use App\Http\Controllers\Faculty\RoomSelectionController;
use App\Http\Controllers\Faculty\TemporaryClassroomRequestController;
use App\Http\Controllers\Faculty\TemporaryClassroomRequestDecisionController;
use App\Http\Controllers\FacultyLocatorController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoomIssuePhotoController;
use App\Http\Controllers\Student\StudentDashboardController;
use App\Http\Controllers\TeachingLoadController;
use App\Http\Controllers\TimetableController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/* Authentication */
Route::middleware('guest')->group(function () {
    Route::get('/', [LoginController::class, 'showLogin'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.submit');
});

Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

/* Faculty locator (RLNK-29), open to every signed-in role */
Route::get('/faculty-locator', [FacultyLocatorController::class, 'index'])
    ->middleware('auth')
    ->name('faculty-locator.index');

/* Weekly timetables of rooms, sections and faculty */
Route::get('/timetable', TimetableController::class)
    ->middleware('auth')
    ->name('timetable');

/* Photo of a room issue, for administrators and its reporter */
Route::get('/room-issues/{roomIssue}/photo', RoomIssuePhotoController::class)
    ->middleware('auth')
    ->name('room-issues.photo');

/* Switch between semesters (admin and faculty) */
Route::post('/academic-term', [AcademicTermController::class, 'select'])
    ->middleware('auth')
    ->name('academic-term.select');

/* My Profile, for every role. What can be changed depends on the role (User::editableProfileFields). */
/* An import's photo or scanned PDF being read in the background. */
Route::middleware('auth')->group(function () {
    Route::get('/documents/reading/{reading}', [DocumentReadingController::class, 'show'])
        ->name('documents.reading');

    Route::get('/documents/reading/{reading}/status', [DocumentReadingController::class, 'status'])
        ->name('documents.reading.status');
});

Route::middleware('auth')->prefix('profile')->group(function () {
    Route::get('/', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::delete('/photo', [ProfileController::class, 'destroyPhoto'])->name('profile.photo.destroy');
    Route::get('/photos/{user}', [ProfileController::class, 'photo'])->name('profile.photo');
});

/*
 * Administrators: the Super Administrator manages everything; a College
 * Administrator only their college's records (the "college" middleware and
 * the forCollege scopes) and cannot change campuses, rooms or colleges.
 */
Route::middleware(['auth', 'admin', 'college'])->prefix('admin')->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('admin.dashboard');

    Route::get('/dashboard/live', [DashboardController::class, 'live'])
        ->name('admin.dashboard.live');

    Route::get('/notifications', [NotificationController::class, 'index'])
        ->name('admin.notifications.index');

    Route::post('/notifications/read', [NotificationController::class, 'markAllRead'])
        ->name('admin.notifications.read');

    /* Room issues (RLNK-33) and room maintenance (RLNK-34) */
    Route::resource('room-issues', RoomIssueController::class)->only(['index', 'show', 'update']);

    Route::post('/room-issues/{roomIssue}/replace-qr', [RoomIssueController::class, 'replaceQr'])
        ->name('room-issues.replace-qr');

    Route::post('/rooms/{room}/maintenance', [RoomMaintenanceController::class, 'store'])
        ->name('rooms.maintenance.store');

    /* Maintenance history can be deleted, one record or all the finished ones shown. */
    Route::delete('/reports/maintenance', [ReportController::class, 'clearMaintenance'])
        ->name('reports.maintenance.clear');

    Route::delete('/maintenance/{maintenance}', [ReportController::class, 'destroyMaintenance'])
        ->name('maintenance.destroy');

    Route::delete('/rooms/{room}/maintenance', [RoomMaintenanceController::class, 'destroy'])
        ->name('rooms.maintenance.destroy');

    /* Reports (RLNK-35, RLNK-36) */
    Route::get('/reports/utilization', [ReportController::class, 'utilization'])
        ->name('reports.utilization');

    Route::get('/reports/maintenance', [ReportController::class, 'maintenance'])
        ->name('reports.maintenance');

    /* Classroom Management: campuses, buildings, floors, rooms and facilities on one page. Every administrator can view them. */
    Route::get('/campuses', [ClassroomController::class, 'index'])
        ->name('classrooms.index');

    Route::resource('rooms', RoomController::class)->only('show');

    // Addresses of the separate lists this page replaced.
    Route::get('/classrooms', fn () => redirect()->route('classrooms.index'));
    Route::get('/campus-spaces', fn () => redirect()->route('classrooms.index'));

    foreach (['buildings', 'floors', 'rooms', 'facilities'] as $oldList) {
        Route::get("/{$oldList}", fn () => redirect()->route('classrooms.index'))
            ->name("{$oldList}.index");
    }

    /* Super Administrator only: campuses, buildings, floors, rooms, equipment, colleges and semesters. */
    Route::middleware('can:administer-system')->group(function () {
        Route::post('/academic-terms/{academicTerm}/current', [AcademicTermController::class, 'makeCurrent'])
            ->name('academic-terms.current');

        Route::post('/buildings/{building}/floors', [BuildingController::class, 'createFloors'])
            ->name('buildings.floors.store');

        Route::resource('campuses', CampusController::class)->only(['store', 'update', 'destroy']);

        Route::resource('buildings', BuildingController::class)->only(['store', 'update', 'destroy']);

        Route::resource('floors', FloorController::class)->only(['store', 'update', 'destroy']);

        Route::get('/rooms/{room}/qr/print', [RoomController::class, 'printQr'])
            ->name('rooms.qr.print');

        Route::get('/rooms/{room}/qr', [RoomController::class, 'qr'])
            ->name('rooms.qr');

        Route::post('/rooms/{room}/qr/regenerate', [RoomController::class, 'regenerateQr'])
            ->name('rooms.qr.regenerate');

        Route::resource('rooms', RoomController::class)->only(['store', 'edit', 'update', 'destroy']);

        Route::resource('facilities', FacilityController::class)->only(['store', 'update', 'destroy']);

        Route::resource('colleges', CollegeController::class)->only(['store', 'update', 'destroy']);
    });

    Route::resource('faculties', FacultyController::class);

    /* Colleges, programs and subjects on one page */
    Route::get('/curriculum', [CurriculumController::class, 'index'])
        ->name('curriculum.index');

    foreach (['colleges', 'programs', 'subjects'] as $oldList) {
        Route::get("/{$oldList}", fn (Request $request) => redirect()->route('curriculum.index', $request->only('program')))
            ->name("{$oldList}.index");
    }

    /* Import subjects from a curriculum document. Declared before the resource so "import" isn't read as a subject. */
    Route::get('/subjects/import', [SubjectImportController::class, 'create'])
        ->name('subjects.import.create');

    Route::post('/subjects/import/preview', [SubjectImportController::class, 'preview'])
        ->name('subjects.import.preview');

    Route::post('/subjects/import', [SubjectImportController::class, 'store'])
        ->name('subjects.import.store');

    Route::resource('subjects', SubjectController::class)->only(['store', 'update', 'destroy']);

    /* A program's subjects edited together, grouped by year and semester. */
    Route::get('/programs/{program}/subjects', [ProgramSubjectController::class, 'edit'])
        ->name('programs.subjects.edit');

    Route::put('/programs/{program}/subjects', [ProgramSubjectController::class, 'update'])
        ->name('programs.subjects.update');

    Route::resource('programs', ProgramController::class)->only(['store', 'update', 'destroy']);

    /* Sections are managed on the Class Sessions page. */
    Route::get('/sections', fn () => redirect()->route('schedules.index'))
        ->name('sections.index');

    Route::resource('sections', SectionController::class)->only(['store', 'update', 'destroy']);

    /* Put students in their sections from a class list (student ID, section). */
    Route::post('/sections/students/import', [SectionStudentImportController::class, 'store'])
        ->name('sections.students.import');

    /* Import a faculty member's teaching load. Declared before the resource so "import" isn't read as a schedule. */
    Route::get('/schedules/import', [TeachingLoadController::class, 'create'])
        ->name('schedules.import.create');

    Route::post('/schedules/import/preview', [TeachingLoadController::class, 'preview'])
        ->name('schedules.import.preview');

    Route::post('/schedules/import', [TeachingLoadController::class, 'store'])
        ->name('schedules.import.store');

    // Conflict warnings while a class is being filled in.
    Route::post('/schedules/import/check', [TeachingLoadController::class, 'check'])
        ->name('schedules.import.check');

    Route::post('/schedules/copy', [ClassSessionController::class, 'copy'])
        ->name('schedules.copy');

    Route::post('/schedules/check', [ClassSessionController::class, 'check'])
        ->name('schedules.check');

    Route::resource('schedules', ClassSessionController::class)->except('show');

    /* User accounts (RLNK-208). Accounts are deactivated first; only a deactivated account can be deleted. */
    Route::patch('/users/{user}/password', [UserController::class, 'resetPassword'])
        ->name('users.password');

    Route::patch('/users/{user}/active', [UserController::class, 'toggleActive'])
        ->name('users.active');

    /* Import students from a class list. Declared before the resource so "import" isn't read as an account. */
    Route::get('/users/import', [StudentImportController::class, 'create'])
        ->name('users.import.create');

    Route::post('/users/import/preview', [StudentImportController::class, 'preview'])
        ->name('users.import.preview');

    Route::post('/users/import', [StudentImportController::class, 'store'])
        ->name('users.import.store');

    Route::resource('users', UserController::class)->except('show');

});

Route::middleware(['auth', 'faculty'])->prefix('faculty')->group(function () {
    /* In-app QR scanner: reads the room code from a photo (public/js/qr-scanner.js) */
    Route::view('/scanner', 'faculty.scanner')
        ->name('faculty.scanner');

    /* Classroom sessions (RLNK-21, RLNK-22). Room QR codes open the scan page. */
    Route::get('/scan/{code}', [ClassroomSessionController::class, 'scan'])
        ->name('faculty.sessions.scan');

    Route::post('/sessions', [ClassroomSessionController::class, 'store'])
        ->name('faculty.sessions.store');

    Route::post('/sessions/{roomSession}/end', [ClassroomSessionController::class, 'end'])
        ->name('faculty.sessions.end');

    Route::get('/dashboard', [FacultyDashboardController::class, 'index'])
        ->name('faculty.dashboard');

    /* My Schedule: faculty upload their own teaching load */
    Route::get('/schedule', [MyScheduleController::class, 'index'])
        ->name('faculty.schedule.index');

    Route::get('/schedule/import', [TeachingLoadController::class, 'create'])
        ->name('faculty.schedule.import.create');

    Route::post('/schedule/import/preview', [TeachingLoadController::class, 'preview'])
        ->name('faculty.schedule.import.preview');

    Route::post('/schedule/import', [TeachingLoadController::class, 'store'])
        ->name('faculty.schedule.import.store');

    Route::post('/schedule/import/check', [TeachingLoadController::class, 'check'])
        ->name('faculty.schedule.import.check');

    /* Classroom transfer (RLNK-24) */
    Route::get('/transfer', [ClassroomTransferController::class, 'create'])
        ->name('faculty.transfer.create');

    Route::post('/transfer', [ClassroomTransferController::class, 'store'])
        ->name('faculty.transfer.store');

    /* Temporary classroom requests (RLNK-23) */
    Route::get('/temporary-requests', [TemporaryClassroomRequestController::class, 'index'])
        ->name('faculty.temporary-requests.index');

    Route::get('/temporary-requests/create', [TemporaryClassroomRequestController::class, 'create'])
        ->name('faculty.temporary-requests.create');

    Route::post('/temporary-requests', [TemporaryClassroomRequestController::class, 'store'])
        ->name('faculty.temporary-requests.store');

    /* Approve or reject a temporary classroom request (RLNK-27/28) */
    /* Start a session from an approved request, without scanning the room. */
    Route::post('/temporary-requests/{temporaryClassroomRequest}/start', [ClassroomSessionController::class, 'storeFromRequest'])
        ->name('faculty.temporary-requests.start');

    Route::post('/temporary-requests/{temporaryClassroomRequest}/approve', [TemporaryClassroomRequestDecisionController::class, 'approve'])
        ->name('faculty.temporary-requests.approve');

    Route::post('/temporary-requests/{temporaryClassroomRequest}/reject', [TemporaryClassroomRequestDecisionController::class, 'reject'])
        ->name('faculty.temporary-requests.reject');

    /* Report a room issue or damaged QR code (RLNK-31, RLNK-32) */
    Route::resource('issues', FacultyRoomIssueController::class)
        ->only(['index', 'create', 'store'])
        ->names('faculty.issues');

    /* Notifications (RLNK-30) */
    Route::get('/notifications', [NotificationController::class, 'index'])
        ->name('faculty.notifications.index');

    Route::post('/notifications/read', [NotificationController::class, 'markAllRead'])
        ->name('faculty.notifications.read');

    /* Manual room selection when a QR code can't be scanned (RLNK-18) */
    Route::get('/rooms', [RoomSelectionController::class, 'index'])
        ->name('faculty.rooms.index');

    /* Starting without the QR code needs a reason and is flagged for the admin */
    Route::get('/rooms/{room}/start', [ClassroomSessionController::class, 'manual'])
        ->name('faculty.rooms.start');

    Route::post('/rooms/{room}/start', [ClassroomSessionController::class, 'storeManual'])
        ->name('faculty.rooms.start.store');

    /* Faculty add and edit their own classes on My Schedule */
    Route::post('/schedule/classes', [MyClassController::class, 'store'])
        ->name('faculty.classes.store');

    Route::post('/schedule/classes/check', [MyClassController::class, 'check'])
        ->name('faculty.classes.check');

    Route::put('/schedule/classes/{classSession}', [MyClassController::class, 'update'])
        ->name('faculty.classes.update');

    Route::delete('/schedule/classes/{classSession}', [MyClassController::class, 'destroy'])
        ->name('faculty.classes.destroy');

    /* Class not held (RLNK-25) */
    Route::get('/schedules/{classSession}/not-held', [ClassNotHeldController::class, 'create'])
        ->name('faculty.not-held.create');

    Route::post('/schedules/{classSession}/not-held', [ClassNotHeldController::class, 'store'])
        ->name('faculty.not-held.store');

    /* Cancel all of today's classes at once (marked not held, with one reason) */
    Route::get('/schedules/cancel-today', [CancelTodayController::class, 'create'])
        ->name('faculty.cancel-today.create');

    Route::post('/schedules/cancel-today', [CancelTodayController::class, 'store'])
        ->name('faculty.cancel-today.store');

    /* Cancel classes on later days ahead of time, and restore them before their day */
    Route::get('/schedules/cancel-ahead', [CancelAheadController::class, 'index'])
        ->name('faculty.cancel-ahead.index');

    Route::post('/schedules/cancel-ahead', [CancelAheadController::class, 'store'])
        ->name('faculty.cancel-ahead.store');

    Route::delete('/cancellations/{roomSession}', [CancelAheadController::class, 'destroy'])
        ->name('faculty.cancel-ahead.destroy');
});

Route::middleware(['auth', 'student'])->prefix('student')->group(function () {
    Route::get('/dashboard', [StudentDashboardController::class, 'index'])
        ->name('student.dashboard');
});
