<?php

use App\Http\Controllers\AcademicYearController;
use App\Http\Controllers\BloodTypeController;
use App\Http\Controllers\CitizenshipController;
use App\Http\Controllers\ClassroomController;
use App\Http\Controllers\EducationLevelController;
use App\Http\Controllers\GenderController;
use App\Http\Controllers\IncomeCategoryController;
use App\Http\Controllers\MajorController;
use App\Http\Controllers\OccupationController;
use App\Http\Controllers\RelationshipTypeController;
use App\Http\Controllers\ReligionController;
use App\Http\Controllers\SocialPlatformController;
use App\Http\Controllers\StudentAchievementController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentDocumentController;
use App\Http\Controllers\StudentEducationHistoryController;
use App\Http\Controllers\StudentFamilyController;
use App\Http\Controllers\StudentHealthController;
use App\Http\Controllers\StudentSocialController;
use App\Http\Controllers\StudentStatusController;
use App\Http\Controllers\StudentVerificationController;
use App\Http\Controllers\StudentAccountController;
use App\Http\Controllers\WelcomeController;
use App\Http\Controllers\DashboardController;
use App\Http\Middleware\RedirectStudentsFromAdminPages;
use Illuminate\Support\Facades\Route;

// 1. ROUTE HALAMAN UTAMA (LANDING PAGE)
Route::middleware(['auth'])->group(function () {
    Route::get('/', [WelcomeController::class, 'index'])->name('home');
    Route::post('/students', [StudentController::class, 'store'])->name('students.store');
    // POST route supports multipart uploads and avoids duplicate Wayfinder routes.
    Route::post('/students/{student}', [StudentController::class, 'update'])->name('students.update');
    Route::get('/students/{student}/photo', [StudentController::class, 'photo'])->name('students.photo');
    Route::get('/students/{student}/documents/{document}/preview', [StudentDocumentController::class, 'preview'])->name('students.documents.preview');
    Route::delete('/students/{student}/documents/{document}', [StudentDocumentController::class, 'destroy'])->name('students.documents.destroy');
    Route::get('/students/{student}/documents/{document}/download', [StudentDocumentController::class, 'download'])->name('students.documents.download');
    Route::get('/student-education-histories/{studentEducationHistory}/certificate', [StudentEducationHistoryController::class, 'preview'])->name('student-education-histories.certificate');
    Route::get('/student-education-histories/{studentEducationHistory}/certificate/download', [StudentEducationHistoryController::class, 'download'])->name('student-education-histories.certificate.download');
    Route::delete('/student-education-histories/{studentEducationHistory}/certificate', [StudentEducationHistoryController::class, 'destroyCertificate'])->name('student-education-histories.certificate.destroy');
    Route::delete('/student-achievements/{achievement}/certificate', [StudentAchievementController::class, 'destroyCertificate'])->name('student-achievements.certificate.destroy');
});

// 2. ROUTE APLIKASI UTAMA (MEMBUTUHKAN AUTHENTICATION)
Route::middleware(['auth', 'verified'])->group(function () {

    Route::get('dashboard', DashboardController::class)->middleware(RedirectStudentsFromAdminPages::class)->name('dashboard');
    Route::get('dashboard/activities', [DashboardController::class, 'activities'])->middleware(RedirectStudentsFromAdminPages::class)->name('dashboard.activities');
    Route::get('dashboard/password-resets', [DashboardController::class, 'passwordResetHistory'])->middleware(RedirectStudentsFromAdminPages::class)->name('dashboard.password-resets');
    Route::get('dashboard/statistics-details', [DashboardController::class, 'statisticsDetails'])->middleware(RedirectStudentsFromAdminPages::class)->name('dashboard.statistics-details');

    // ==========================================
    // ROUTE SISWA (AKSES UMUM UNTUK USER TERAUTENTIKASI)
    // ==========================================
    // ==========================================
    // ROUTE MANAGEMENT SISWA (KHUSUS ADMIN / OPERATOR)
    // ==========================================
    Route::middleware([RedirectStudentsFromAdminPages::class, 'can:manage-students'])->group(function () {
        Route::post('/students/bulk/restore', [StudentController::class, 'bulkRestore'])->name('students.bulk-restore');

        // Custom Actions untuk Soft Deletes Siswa
        Route::post('/students/{id}/restore', [StudentController::class, 'restore'])->whereNumber('id')->name('students.restore');
        Route::delete('/students/{id}/force-delete', [StudentController::class, 'forceDelete'])->middleware('can:force-delete')->name('students.force-delete');

        // Route list (index) dan hapus (destroy) khusus Admin
        Route::get('/students', [StudentController::class, 'index'])->name('students.index');
        Route::post('/students/bulk/activate', [StudentController::class, 'bulkActivate'])->name('students.bulk-activate');
        Route::post('/students/bulk/delete', [StudentController::class, 'bulkDelete'])->name('students.bulk-delete');
        Route::post('/students/bulk/verify', [StudentVerificationController::class, 'bulk'])->middleware('can:verify-students')->name('students.bulk-verify');
        Route::post('/students/bulk/force-delete', [StudentController::class, 'bulkForceDelete'])->middleware('can:force-delete')->name('students.bulk-force-delete');
        Route::delete('/students/{student}', [StudentController::class, 'destroy'])->name('students.destroy');
        Route::get('/students/{student}/detail', [StudentController::class, 'detail'])->name('students.detail');
        
        // Route Untuk Mengelola Akun Siswa (Student Accounts)
        Route::get('/student-accounts', [StudentAccountController::class, 'index'])->name('student-accounts.index');
        Route::post('/students/{student}/create-account', [StudentAccountController::class, 'createAccount'])->name('students.create-account');
        Route::post('/students/{student}/reset-password', [StudentAccountController::class, 'resetPassword'])->name('students.reset-password');
        Route::post('/student-accounts/bulk-create', [StudentAccountController::class, 'bulkCreateAccounts'])->name('student-accounts.bulk-create');

        // Verifikasi Siswa
        Route::post('/students/{student}/verify', [StudentVerificationController::class, 'verify'])->middleware('can:verify-students')->name('students.verify');
        Route::post('/students/{student}/unverify', [StudentVerificationController::class, 'unverify'])->middleware('can:verify-students')->name('students.unverify');

        // Data Keluarga Siswa
        Route::get('/students/{student}/family', [StudentFamilyController::class, 'edit'])->name('students.family.edit');
        Route::post('/students/{student}/family', [StudentFamilyController::class, 'update'])->name('students.family.update');

        // Data Riwayat Pendidikan Siswa (Student Education History)
        Route::post('/students/{student}/education-histories', [StudentEducationHistoryController::class, 'store'])->name('students.education-histories.store');
        Route::put('/education-histories/{studentEducationHistory}', [StudentEducationHistoryController::class, 'update'])->name('education-histories.update');
        Route::delete('/education-histories/{studentEducationHistory}', [StudentEducationHistoryController::class, 'destroy'])->name('education-histories.destroy');

        // Data Media Sosial Siswa
        Route::post('/students/{student}/socials', [StudentSocialController::class, 'store'])->name('students.socials.store');
        Route::put('/student-socials/{studentSocial}', [StudentSocialController::class, 'update'])->name('student-socials.update');
        Route::delete('/student-socials/{studentSocial}', [StudentSocialController::class, 'destroy'])->name('student-socials.destroy');

        // Dokumen Siswa
        Route::post('/students/{student}/documents/{document}/verify', [StudentDocumentController::class, 'verify'])->middleware('can:verify-students')->name('students.documents.verify');
        Route::post('/students/{student}/documents', [StudentDocumentController::class, 'store']);

        // Data Kesehatan Siswa
        Route::post('/students/{student}/health', [StudentHealthController::class, 'storeOrUpdate'])->name('students.health.store');

        // Data Prestasi Siswa
        Route::post('/students/{student}/achievements', [StudentAchievementController::class, 'store'])->name('students.achievements.store');
        Route::put('/achievements/{achievement}', [StudentAchievementController::class, 'update'])->name('achievements.update');
        Route::delete('/achievements/{achievement}', [StudentAchievementController::class, 'destroy'])->name('achievements.destroy');

        Route::get('/student-achievements/{achievement}/certificate', [StudentAchievementController::class, 'downloadCertificate'])
        ->name('student-achievements.certificate');
    });

    // ==========================================
    // ROUTE AKADEMIK (KELAS & JURUSAN)
    // ==========================================
    Route::post('/classrooms/{id}/restore', [ClassroomController::class, 'restore'])->middleware([RedirectStudentsFromAdminPages::class, 'can:manage-academics'])->name('classrooms.restore');
    Route::delete('/classrooms/{id}/force-delete', [ClassroomController::class, 'forceDelete'])->middleware([RedirectStudentsFromAdminPages::class, 'can:manage-academics', 'can:force-delete'])->name('classrooms.force-delete');
    Route::resource('classrooms', ClassroomController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->middleware([RedirectStudentsFromAdminPages::class, 'can:manage-academics']);

    Route::resource('majors', MajorController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->middleware([RedirectStudentsFromAdminPages::class, 'can:manage-academics']);

    // ==========================================
    // ROUTE MASTER DATA
    // ==========================================
    Route::prefix('master')->name('master.')->middleware('can:manage-master-data')->group(function () {
        Route::resource('education-levels', EducationLevelController::class)->except(['create', 'edit', 'show']);
        Route::resource('social-platforms', SocialPlatformController::class)->except(['create', 'edit', 'show']);
        Route::resource('academic-years', AcademicYearController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('genders', GenderController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('religions', ReligionController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('income-categories', IncomeCategoryController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('occupations', OccupationController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('relationship-types', RelationshipTypeController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    // ==========================================
    // ROUTE EXPORT DATA SISWA (EXCEL)
    // ==========================================

    Route::get('/students/export', [StudentController::class, 'export'])->middleware([RedirectStudentsFromAdminPages::class, 'can:manage-students'])->name('students.export');

    // ==========================================
    // API / JSON RESOURCE ROUTES
    // ==========================================
    Route::apiResource('blood-types', BloodTypeController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('can:manage-master-data');
    Route::apiResource('citizenships', CitizenshipController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('can:manage-master-data');
    Route::apiResource('student-statuses', StudentStatusController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('can:manage-master-data');

    // ==========================================
    // ROUTE SETTINGS (PROFILE, SECURITY, APPEARANCE)
    // ==========================================
    require __DIR__.'/settings.php';
});

Route::fallback(fn () => redirect()->route('home'));
