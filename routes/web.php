<?php

use App\Http\Controllers\SchedulePrintController;
use App\Http\Controllers\SsoAuthController;
use Illuminate\Support\Facades\Route;
use App\Models\StudentPhoto;
use App\Support\StudentPhotoService;
use App\Models\DataCorrectionRequest;
use App\Support\DataCorrectionService;

Route::get('/', fn() => redirect()->away(config('services.portal.url')));

Route::middleware('guest')->group(function () {
    Route::get('/masuk', [SsoAuthController::class, 'showLogin'])->name('login');   // nama "login" dipakai Passport untuk mengarahkan tamu
    Route::post('/masuk', [SsoAuthController::class, 'login'])->name('sso.login');
});
Route::middleware('auth')->group(function () {
    Route::get('/akun/ganti-password', [SsoAuthController::class, 'showChangePassword'])->name('sso.password');
    Route::post('/akun/ganti-password', [SsoAuthController::class, 'changePassword'])->name('sso.password.update');
    Route::post('/keluar', [SsoAuthController::class, 'logout'])->name('sso.logout');
    Route::get('/akun', [SsoAuthController::class, 'home'])->name('sso.home');
    Route::get('/jadwal-cetak/{type}', [SchedulePrintController::class, 'show'])
        ->whereIn('type', ['kelas', 'guru'])->middleware('signed')->name('jadwal.cetak');
});
Route::get('/staff/student-photo/{photo}', function (StudentPhoto $photo) {
    abort_unless(auth()->user()?->account_type === 'staff' && StudentPhotoService::disk()->exists($photo->path), 404);
    return StudentPhotoService::disk()->response($photo->path, null, ['Cache-Control' => 'private, no-store']);
})->middleware('auth')->name('staff.student-photo');

Route::get('/staff/correction-kk/{req}', function (DataCorrectionRequest $req) {
    abort_unless(auth()->user()?->account_type === 'staff' && $req->kk_path && DataCorrectionService::disk()->exists($req->kk_path), 404);
    return DataCorrectionService::disk()->response($req->kk_path, null, ['Cache-Control' => 'private, no-store']);
})->middleware('auth')->name('staff.correction-kk');
