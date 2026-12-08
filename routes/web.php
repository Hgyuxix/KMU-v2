<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\LayananController;
use App\Http\Controllers\PermohonanController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DokumenController;
use App\Http\Controllers\ApprovalWorkflowController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\VerifikasiController;
use App\Http\Controllers\AccountPasswordController;
use App\Http\Controllers\AccountSettingsController;

Route::get('/', function () {
    if (!auth()->check()) {
        return redirect()->route('login');
    }

    return match (auth()->user()->role) {
        'admin'     => redirect()->route('admin.users.index'),
        'kecamatan' => redirect()->route('dashboard'),
        'kelurahan', 'fo' => redirect()->route('kelurahan.index'),
        'kasi_pemerintahan', 'lurah', 'kasi_umum', 'sekcam', 'camat' => redirect()->route('workflow.index'),
        default     => redirect()->route('login'),
    };
});

Route::get('/layanan', [LayananController::class, 'index'])
    ->name('layanan.index');
Route::get('/layanan/{layanan}', [LayananController::class, 'show'])
    ->name('layanan.show');
Route::get('/verifikasi/{token}', [VerifikasiController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{24}')
    ->middleware('throttle:verification')
    ->name('verifikasi.show');
Route::get('/verifikasi/{invalid}', [VerifikasiController::class, 'unavailable'])
    ->where('invalid', '.*')
    ->middleware('throttle:verification')
    ->name('verifikasi.invalid');

Route::middleware('guest')
    ->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])
        ->name('login');

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('login.process');
});

Route::middleware(['auth', 'active', 'auth.session'])->group(function () {

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/akun', [AccountSettingsController::class, 'edit'])
        ->name('account.settings');
    Route::patch('/akun/profil', [AccountSettingsController::class, 'updateProfile'])
        ->middleware('throttle:5,1')
        ->name('account.profile.update');
    Route::redirect('/akun/password', '/akun')
        ->name('account.password.edit');
    Route::patch('/akun/password', [AccountPasswordController::class, 'update'])
        ->middleware('throttle:5,1')
        ->name('account.password.update');

    Route::middleware('role:admin')->group(function () {
        Route::get('/admin/users',[UserManagementController::class, 'index'])
            ->name('admin.users.index');
        Route::get('/admin/users/create',[UserManagementController::class, 'create'])
            ->name('admin.users.create');
        Route::post('/admin/users',[UserManagementController::class, 'store'])
            ->name('admin.users.store');
        Route::get('/admin/users/{user}/edit',[UserManagementController::class, 'edit'])
            ->name('admin.users.edit');
        Route::patch('/admin/users/{user}',[UserManagementController::class, 'update'])
            ->name('admin.users.update');
        Route::patch('/admin/users/{user}/toggle-status',[UserManagementController::class, 'toggleStatus'])
            ->name('admin.users.toggle-status');
        Route::get('/admin/kelurahan/pejabat', [\App\Http\Controllers\Admin\KelurahanPejabatController::class, 'index'])
            ->name('admin.kelurahan.pejabat.index');
        Route::patch('/admin/kelurahan/{kelurahan}/pejabat', [\App\Http\Controllers\Admin\KelurahanPejabatController::class, 'update'])
            ->name('admin.kelurahan.pejabat.update');
        Route::patch('/admin/kelurahan-pejabat/camat', [\App\Http\Controllers\Admin\KelurahanPejabatController::class, 'updateCamat'])
            ->name('admin.kelurahan.pejabat.update-camat');
    });

    Route::middleware('role:kelurahan,fo')->group(function () {
        Route::get('/kelurahan/pengajuan', [PermohonanController::class, 'index'])
            ->name('kelurahan.index');
        Route::get('/kelurahan/pengajuan/{permohonan}/ditolak', [PermohonanController::class, 'showRejected'])
            ->name('kelurahan.pengajuan.ditolak');
        Route::get('/kelurahan/pengajuan/{permohonan}/revisi',[PermohonanController::class, 'editRevisi']
            )->name('kelurahan.pengajuan.revisi');
        Route::patch('/kelurahan/pengajuan/{permohonan}/revisi',[PermohonanController::class, 'updateRevisi'])
            ->name('kelurahan.pengajuan.revisi.update');
        Route::get('/kelurahan/pengajuan/{permohonan}/pernyataan/{persyaratan}', [PermohonanController::class, 'printCitizenStatement'])
            ->name('permohonan.statement.print');
        Route::post('/kelurahan/ocr-ktp', [\App\Http\Controllers\OcrController::class, 'scanKtp'])
            ->middleware('throttle:10,1')
            ->name('kelurahan.ocr-ktp');
    });

    Route::middleware('role:fo')->group(function () {
        Route::get('/layanan/{layanan}/ajukan', [PermohonanController::class, 'create'])
            ->name('permohonan.create');

        Route::post('/layanan/{layanan}/ajukan', [PermohonanController::class, 'store'])
            ->name('permohonan.store');

        Route::get(
            '/kelurahan/pengajuan/{permohonan}/ttd-warga',
            [PermohonanController::class, 'ttdWarga']
        )->name('kelurahan.pengajuan.ttd-warga');

        Route::post(
            '/kelurahan/pengajuan/{permohonan}/ttd-warga',
            [PermohonanController::class, 'uploadTtdWarga']
        )->name('kelurahan.pengajuan.ttd-warga.upload');

        Route::post(
            '/kelurahan/pengajuan/{permohonan}/arsip-surat',
            [PermohonanController::class, 'uploadArsipSurat']
        )->name('kelurahan.pengajuan.arsip-surat.upload');

        Route::post(
            '/kelurahan/pengajuan/{permohonan}/pencabutan',
            [PermohonanController::class, 'pencabutan']
        )->name('kelurahan.pengajuan.pencabutan');

        Route::get('/kelurahan/pengajuan/{permohonan}/detail', [PermohonanController::class, 'detail'])
            ->name('kelurahan.pengajuan.detail');
    });

    Route::middleware('role:kelurahan,kecamatan,fo,kasi_pemerintahan,lurah,kasi_umum,sekcam,camat')->group(function () {
        Route::get('/permohonan/{permohonan}/preview', [PermohonanController::class, 'preview'])
            ->name('permohonan.preview');
        Route::get('/dokumen/{uuid}', [DokumenController::class, 'show'])
            ->whereUuid('uuid')
            ->name('dokumen.file');
    });

    Route::middleware('role:kasi_pemerintahan,lurah,kasi_umum,sekcam,camat')->prefix('workflow')->name('workflow.')->group(function () {
        Route::get('/', [ApprovalWorkflowController::class, 'index'])
            ->name('index');
        Route::get('/permohonan/{permohonan}', [ApprovalWorkflowController::class, 'show'])
            ->name('show');
        Route::patch('/permohonan/{permohonan}/approve', [ApprovalWorkflowController::class, 'approve'])
            ->name('approve');
        Route::patch('/permohonan/{permohonan}/reject', [ApprovalWorkflowController::class, 'reject'])
            ->name('reject');
        Route::patch('/permohonan/{permohonan}/revisi', [ApprovalWorkflowController::class, 'requestRevision'])
            ->name('revisi');
        Route::patch('/dokumen/{uuid}/status', [ApprovalWorkflowController::class, 'updateDocumentStatus'])
            ->whereUuid('uuid')->name('document.status');
    });

    Route::middleware('role:lurah,camat')->group(function () {
        Route::post('/pencabutan/{pencabutan}/konfirmasi', [PermohonanController::class, 'konfirmasiPencabutan'])
            ->name('pencabutan.konfirmasi');
    });

    Route::middleware('role:fo')->patch('/kelurahan/pengajuan/{permohonan}/kirim', [ApprovalWorkflowController::class, 'submit'])->name('workflow.submit');

    Route::middleware('role:fo')->patch(
        '/kelurahan/pengajuan/{permohonan}/finalisasi',
        [ApprovalWorkflowController::class, 'markComplete']
    )->name('workflow.finalize');

    Route::middleware('role:kecamatan')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->name('dashboard');
        Route::get('/dashboard/pengajuan/{permohonan}', [DashboardController::class, 'show'])
            ->name('dashboard.pengajuan.show');
    });

});
