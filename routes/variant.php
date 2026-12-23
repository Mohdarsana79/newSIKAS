<?php

use App\Config\VariantConfig;
use App\Http\Controllers\AiCopilotController;
use App\Http\Controllers\ArkasAiDiagnosticController;
use App\Http\Controllers\ArkasSettingController;
use App\Http\Controllers\ArkasToolController;
use App\Http\Controllers\BapController;
use App\Http\Controllers\BastController;
use App\Http\Controllers\BeritaAcaraPenutupanController;
use App\Http\Controllers\BhmController;
use App\Http\Controllers\BhpController;
use App\Http\Controllers\BkuAuditController;
use App\Http\Controllers\BukuBankController;
use App\Http\Controllers\BukuKasPembantuTunaiController;
use App\Http\Controllers\BukuKasUmumController;
use App\Http\Controllers\BukuPajakController;
use App\Http\Controllers\BukuRobController;
use App\Http\Controllers\CetakSpjController;
use App\Http\Controllers\DatabaseController;
use App\Http\Controllers\DataPtkController;
use App\Http\Controllers\DokumenController;
use App\Http\Controllers\IntegrasiController;
use App\Http\Controllers\KodeKegiatanController;
use App\Http\Controllers\KwitansiController;
use App\Http\Controllers\KwitansiPerjisController;
use App\Http\Controllers\LaporanPenutupanKasController;
use App\Http\Controllers\LphController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PenatausahaanController;
use App\Http\Controllers\PenerimaanDanaController;
use App\Http\Controllers\PenganggaranApprovalController;
use App\Http\Controllers\PenganggaranController;
use App\Http\Controllers\PosterTransparansiController;
use App\Http\Controllers\ReferensiKodeController;
use App\Http\Controllers\RegistrasiPenutupanKasController;
use App\Http\Controllers\RekapitulasiController;
use App\Http\Controllers\RekapitulasiCustomTemplateController;
use App\Http\Controllers\RekapitulasiRealisasiController;
use App\Http\Controllers\RekeningBelanjaController;
use App\Http\Controllers\RekeningKoranController;
use App\Http\Controllers\RkasAiReviewController;
use App\Http\Controllers\RkasController;
use App\Http\Controllers\RkasPergeseranController;
use App\Http\Controllers\RkasPerubahanController;
use App\Http\Controllers\RkasReviewController;
use App\Http\Controllers\SekolahProfileController;
use App\Http\Controllers\ShpController;
use App\Http\Controllers\SkSuratController;
use App\Http\Controllers\Sp2bController;
use App\Http\Controllers\SpkController;
use App\Http\Controllers\SpmthController;
use App\Http\Controllers\SppdController;
use App\Http\Controllers\SppdPerjisController;
use App\Http\Controllers\SptjController;
use App\Http\Controllers\StsController;
use App\Http\Controllers\SuratPesananController;
use App\Http\Controllers\TandaTerimaController;
use App\Models\SpjTemplate;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Penganggaran
Route::get('/penganggaran/check-arkas', [PenganggaranController::class, 'checkArkas'])->name('penganggaran.check-arkas');
Route::resource('penganggaran', PenganggaranController::class);
Route::patch('/penganggaran/{id}/update-tanggal-perubahan', [PenganggaranController::class, 'updateTanggalPerubahan'])->name('penganggaran.update-tanggal-perubahan');
Route::patch('/penganggaran/{id}/update-tanggal-cetak', [PenganggaranController::class, 'updateTanggalCetak'])->name('penganggaran.update-tanggal-cetak');
Route::post('/penganggaran/{id}/submit', [PenganggaranApprovalController::class, 'submit'])->name('penganggaran.submit');
Route::post('/penganggaran/{id}/withdraw', [PenganggaranApprovalController::class, 'withdraw'])->name('penganggaran.withdraw');
Route::post('/penganggaran/{id}/reopen', [PenganggaranApprovalController::class, 'reopen'])->name('penganggaran.reopen');
Route::post('/penganggaran/{id}/approve', [PenganggaranApprovalController::class, 'approve'])->name('penganggaran.approve');
Route::post('/penganggaran/{id}/revise', [PenganggaranApprovalController::class, 'revise'])->name('penganggaran.revise');
Route::post('/penganggaran/{id}/unapprove', [PenganggaranApprovalController::class, 'unapprove'])->name('penganggaran.unapprove');
Route::post('/rkas/{id}/ai-executive-review', [RkasAiReviewController::class, 'review'])->name('rkas.ai-executive-review');
Route::post('/rkas-review/item', [RkasReviewController::class, 'store'])->name('rkas-review.store');
Route::post('/rkas-review/item/{id}/resubmit', [RkasReviewController::class, 'resubmit'])->name('rkas-review.resubmit');
Route::delete('/rkas-review/item/{id}', [RkasReviewController::class, 'destroy'])->name('rkas-review.destroy');
// RKAS
// Place specific routes BEFORE wildcard routes to prevent conflicts
Route::post('/rkas/update-group', [RkasController::class, 'updateGroup'])->name('rkas.updateGroup');
Route::post('/rkas/check-previous-perubahan', [RkasController::class, 'checkPreviousYearPerubahan'])->name('rkas.check-previous-perubahan');
Route::post('/rkas/copy-previous-perubahan', [RkasController::class, 'copyPreviousYearPerubahan'])->name('rkas.copy-previous-perubahan');
Route::delete('/rkas/delete-group', [RkasController::class, 'destroyGroup'])->name('rkas.destroyGroup');

Route::get('/rkas/{id}', [RkasController::class, 'index'])->name('rkas.index');
Route::post('/rkas/{id}/pergeseran/start', [RkasPergeseranController::class, 'startRkas'])->name('rkas.pergeseran.start');
Route::post('/rkas/{id}/pergeseran/submit', [RkasPergeseranController::class, 'submitRkas'])->name('rkas.pergeseran.submit');
Route::post('/rkas/{id}/pergeseran/cancel', [RkasPergeseranController::class, 'cancelRkas'])->name('rkas.pergeseran.cancel');
Route::post('/rkas/{id}/pergeseran/withdraw', [RkasPergeseranController::class, 'withdrawRkas'])->name('rkas.pergeseran.withdraw');
Route::post('/rkas/{id}/pergeseran/approve', [RkasPergeseranController::class, 'approveRkas'])->name('rkas.pergeseran.approve');
Route::post('/rkas/{id}/pergeseran/revise', [RkasPergeseranController::class, 'reviseRkas'])->name('rkas.pergeseran.revise');
Route::get('/rkas/{id}/pergeseran/history', [RkasPergeseranController::class, 'historyRkas'])->name('rkas.pergeseran.history');
Route::post('/rkas/{id}', [RkasController::class, 'store'])->name('rkas.store');
Route::get('/rkas/{id}/check-arkas', [RkasController::class, 'checkArkasRkas'])->name('rkas.check-arkas');
Route::post('/rkas/{id}/pull-arkas', [RkasController::class, 'pullArkasRkas'])->name('rkas.pull-arkas');
Route::get('/rkas/{id}/edit-data', [RkasController::class, 'getEditData'])->name('rkas.getEditData');
Route::put('/rkas/{id}', [RkasController::class, 'update'])->name('rkas.update');
Route::put('/rkas/{id}/rincian-pencairan', [RkasController::class, 'updateRincianPencairan'])->name('rkas.update-rincian-pencairan');
Route::post('/rkas/{id}/gabung-rincian', [RkasController::class, 'gabungRincian'])->name('rkas.gabung-rincian');
Route::put('/rkas/{id}/edit-gabung-rincian', [RkasController::class, 'editGabungRincian'])->name('rkas.edit-gabung-rincian');
Route::post('/rkas/{id}/ungabung-rincian', [RkasController::class, 'ungabungRincian'])->name('rkas.ungabung-rincian');
Route::delete('/rkas/{id}', [RkasController::class, 'destroy'])->name('rkas.destroy');
Route::get('/rkas/{id}/available-kwitansi', [RkasController::class, 'getAvailableKwitansi'])->name('rkas.available-kwitansi');
Route::put('/rkas/{id}/update-kwitansi', [RkasController::class, 'updateKwitansi'])->name('rkas.update-kwitansi');
Route::get('/rkas/{id}/summary', [RkasController::class, 'summary'])->name('rkas.summary');
Route::get('/rkas/{id}/export-pdf', [RkasController::class, 'exportPdf'])->name('rkas.export-pdf');
Route::get('/rkas/{id}/export-tahapan-v1-pdf', [RkasController::class, 'exportTahapanV1Pdf'])->name('rkas.export-tahapan-v1-pdf');
Route::get('/rkas/{id}/export-tahapan-v1-excel', [RkasController::class, 'exportExcelTahapanV1'])->name('rkas.export-tahapan-v1-excel');
Route::get('/rkas/{id}/export-tahapan-excel', [RkasController::class, 'exportExcelTahapan'])->name('rkas.export-tahapan-excel');
Route::get('/rkas/{id}/export-rekap-pdf', [RkasController::class, 'exportRekapPdf'])->name('rkas.export-rekap-pdf');
Route::get('/rkas/{id}/export-lembar-kerja-pdf', [RkasController::class, 'exportLembarKerjaPdf'])->name('rkas.export-lembar-kerja-pdf');
Route::get('/rkas/{id}/export-bulanan-pdf', [RkasController::class, 'exportBulananPdf'])->name('rkas.export-bulanan-pdf');
Route::get('/rkas/{id}/export-rincian-pdf', [RkasController::class, 'exportRincianPdf'])->name('rkas.export-rincian-pdf');
Route::get('/rkas/{id}/export-rincian-excel', [RkasController::class, 'exportRincianExcel'])->name('rkas.export-rincian-excel');
Route::get('/rkas/{id}/export-alur-kas-pdf', [RkasController::class, 'exportAlurKasPdf'])->name('rkas.export-alur-kas-pdf');
Route::get('/rkas/{id}/export-alur-kas-excel', [RkasController::class, 'exportAlurKasExcel'])->name('rkas.export-alur-kas-excel');
Route::get('/rkas/{id}/export-rp-pdf', [RkasController::class, 'exportRpPdf'])->name('rkas.export-rp-pdf');
Route::get('/rkas/{id}/export-rp-excel', [RkasController::class, 'exportRpExcel'])->name('rkas.export-rp-excel');
Route::get('/rkas/{id}/detail-pembayaran', [RkasController::class, 'detailPembayaran'])->name('rkas.detail-pembayaran');
Route::get('/rkas/{id}/detail-pembayaran/export-pdf', [RkasController::class, 'exportDetailPembayaranPdf'])->name('rkas.detail-pembayaran.export-pdf');
Route::get('/rkas/{id}/detail-pembayaran/export-excel', [RkasController::class, 'exportDetailPembayaranExcel'])->name('rkas.detail-pembayaran.export-excel');

// RKAS Perubahan
Route::get('/rkas-perubahan/{id}', [RkasPerubahanController::class, 'index'])->name('rkas-perubahan.index');
Route::post('/rkas-perubahan/{id}/pergeseran/start', [RkasPergeseranController::class, 'startRkasPerubahan'])->name('rkas-perubahan.pergeseran.start');
Route::post('/rkas-perubahan/{id}/pergeseran/submit', [RkasPergeseranController::class, 'submitRkasPerubahan'])->name('rkas-perubahan.pergeseran.submit');
Route::post('/rkas-perubahan/{id}/pergeseran/cancel', [RkasPergeseranController::class, 'cancelRkasPerubahan'])->name('rkas-perubahan.pergeseran.cancel');
Route::post('/rkas-perubahan/{id}/pergeseran/withdraw', [RkasPergeseranController::class, 'withdrawRkasPerubahan'])->name('rkas-perubahan.pergeseran.withdraw');
Route::post('/rkas-perubahan/{id}/pergeseran/approve', [RkasPergeseranController::class, 'approveRkasPerubahan'])->name('rkas-perubahan.pergeseran.approve');
Route::post('/rkas-perubahan/{id}/pergeseran/revise', [RkasPergeseranController::class, 'reviseRkasPerubahan'])->name('rkas-perubahan.pergeseran.revise');
Route::get('/rkas-perubahan/{id}/pergeseran/history', [RkasPergeseranController::class, 'historyRkasPerubahan'])->name('rkas-perubahan.pergeseran.history');
Route::get('/rkas-perubahan/{id}/check-arkas', [RkasPerubahanController::class, 'checkArkasRkasPerubahan'])->name('rkas-perubahan.check-arkas');
Route::post('/rkas-perubahan/{id}/pull-arkas', [RkasPerubahanController::class, 'pullArkasRkasPerubahan'])->name('rkas-perubahan.pull-arkas');
Route::post('/rkas-perubahan/salin', [RkasPerubahanController::class, 'salinDariRkas'])->name('rkas-perubahan.salin');
Route::post('/rkas-perubahan', [RkasPerubahanController::class, 'store'])->name('rkas-perubahan.store');
Route::get('/rkas-perubahan/{id}/edit', [RkasPerubahanController::class, 'edit'])->name('rkas-perubahan.edit');
Route::get('/rkas-perubahan/{id}/detail', [RkasPerubahanController::class, 'show'])->name('rkas-perubahan.show');
Route::put('/rkas-perubahan/{id}', [RkasPerubahanController::class, 'update'])->name('rkas-perubahan.update');
Route::put('/rkas-perubahan/{id}/rincian-pencairan', [RkasPerubahanController::class, 'updateRincianPencairan'])->name('rkas-perubahan.update-rincian-pencairan');
Route::post('/rkas-perubahan/{id}/gabung-rincian', [RkasPerubahanController::class, 'gabungRincian'])->name('rkas-perubahan.gabung-rincian');
Route::put('/rkas-perubahan/{id}/edit-gabung-rincian', [RkasPerubahanController::class, 'editGabungRincian'])->name('rkas-perubahan.edit-gabung-rincian');
Route::post('/rkas-perubahan/{id}/ungabung-rincian', [RkasPerubahanController::class, 'ungabungRincian'])->name('rkas-perubahan.ungabung-rincian');
Route::delete('/rkas-perubahan/{id}', [RkasPerubahanController::class, 'destroy'])->name('rkas-perubahan.destroy');
Route::delete('/rkas-perubahan/{id}/delete-all', [RkasPerubahanController::class, 'deleteAll'])->name('rkas-perubahan.destroy-all');
Route::delete('/rkas-perubahan/{id}/penganggaran', [RkasPerubahanController::class, 'destroyPenganggaran'])->name('rkas-perubahan.destroy-penganggaran');
Route::get('/rkas-perubahan/{id}/available-kwitansi', [RkasPerubahanController::class, 'getAvailableKwitansi'])->name('rkas-perubahan.available-kwitansi');
Route::put('/rkas-perubahan/{id}/update-kwitansi', [RkasPerubahanController::class, 'updateKwitansi'])->name('rkas-perubahan.update-kwitansi');
Route::get('/rkas-perubahan/{id}/summary', [RkasPerubahanController::class, 'summary'])->name('rkas-perubahan.summary');
Route::get('/rkas-perubahan/{id}/logs', [RkasPerubahanController::class, 'getLogs'])->name('rkas-perubahan.logs');
Route::get('/rkas-perubahan/{id}/export-pdf', [RkasPerubahanController::class, 'generateTahapanPdf'])->name('rkas-perubahan.export-pdf');
Route::get('/rkas-perubahan/{id}/export-tahapan-excel', [RkasPerubahanController::class, 'generateTahapanExcel'])->name('rkas-perubahan.export-tahapan-excel');
Route::get('/rkas-perubahan/{id}/export-tahapan-v1-pdf', [RkasPerubahanController::class, 'exportTahapanV1Pdf'])->name('rkas-perubahan.export-tahapan-v1-pdf');
Route::get('/rkas-perubahan/{id}/export-tahapan-v1-excel', [RkasPerubahanController::class, 'exportTahapanV1Excel'])->name('rkas-perubahan.export-tahapan-v1-excel');
Route::get('/rkas-perubahan/{id}/export-tahapan-v2-pdf', [RkasPerubahanController::class, 'exportTahapanV2Pdf'])->name('rkas-perubahan.export-tahapan-v2-pdf');
Route::get('/rkas-perubahan/{id}/export-tahapan-v2-excel', [RkasPerubahanController::class, 'exportTahapanV2Excel'])->name('rkas-perubahan.export-tahapan-v2-excel');
Route::get('/rkas-perubahan/{id}/export-lembar-kerja-pdf', [RkasPerubahanController::class, 'generateRkaDuaSatuPdf'])->name('rkas-perubahan.export-lembar-kerja-pdf');
Route::get('/rkas-perubahan/{id}/export-rekap-pdf', [RkasPerubahanController::class, 'generatePdfRkaRekap'])->name('rkas-perubahan.export-rekap-pdf');
Route::get('/rkas-perubahan/{id}/export-bulanan-pdf', [RkasPerubahanController::class, 'generatePdfBulanan'])->name('rkas-perubahan.export-bulanan-pdf');
Route::get('/rkas-perubahan/{id}/export-rincian-pdf', [RkasPerubahanController::class, 'exportRincianPdf'])->name('rkas-perubahan.export-rincian-pdf');
Route::get('/rkas-perubahan/{id}/export-rincian-excel', [RkasPerubahanController::class, 'exportRincianExcel'])->name('rkas-perubahan.export-rincian-excel');
Route::get('/rkas-perubahan/{id}/export-alur-kas-pdf', [RkasPerubahanController::class, 'exportAlurKasPdf'])->name('rkas-perubahan.export-alur-kas-pdf');
Route::get('/rkas-perubahan/{id}/export-alur-kas-excel', [RkasPerubahanController::class, 'exportAlurKasExcel'])->name('rkas-perubahan.export-alur-kas-excel');
Route::get('/rkas-perubahan/{id}/export-rp-pdf', [RkasPerubahanController::class, 'exportRpPdf'])->name('rkas-perubahan.export-rp-pdf');
Route::get('/rkas-perubahan/{id}/export-rp-excel', [RkasPerubahanController::class, 'exportRpExcel'])->name('rkas-perubahan.export-rp-excel');
Route::get('/rkas-perubahan/{id}/detail-pembayaran', [RkasPerubahanController::class, 'detailPembayaran'])->name('rkas-perubahan.detail-pembayaran');
Route::get('/rkas-perubahan/{id}/detail-pembayaran/export-pdf', [RkasPerubahanController::class, 'exportDetailPembayaranPdf'])->name('rkas-perubahan.detail-pembayaran.export-pdf');
Route::get('/rkas-perubahan/{id}/detail-pembayaran/export-excel', [RkasPerubahanController::class, 'exportDetailPembayaranExcel'])->name('rkas-perubahan.detail-pembayaran.export-excel');

// Penatausahaan
Route::prefix('penatausahaan')->name('penatausahaan.')->group(function () {
    Route::get('/', [PenatausahaanController::class, 'index'])->name('index'); // Matches penatausahaan.index
    Route::get('/rekapitulasi', [RekapitulasiController::class, 'index'])->name('rekapitulasi');
    Route::get('/bku/{tahun}/{bulan}', [BukuKasUmumController::class, 'index'])->name('bku');
    Route::get('/get-id', [PenatausahaanController::class, 'getPenganggaranId'])->name('get-id');
    Route::get('/get-data/{penganggaranId}', [PenerimaanDanaController::class, 'getByPenganggaran'])->name('get-data');
    Route::get('/check-arkas-bku/{penganggaranId}', [BukuKasUmumController::class, 'checkArkasBkuYearly'])->name('check-arkas-bku');
    Route::post('/pull-arkas-bku/{penganggaranId}', [BukuKasUmumController::class, 'pullArkasBkuYearly'])->name('pull-arkas-bku');
});

// BKU Rekap
Route::get('/penatausahaan/bku/rekap', [BukuKasUmumController::class, 'rekap'])->name('bku.rekap');

// Penerimaan Dana
Route::get('/penerimaan-dana/check-arkas/{penganggaranId}', [PenerimaanDanaController::class, 'checkArkas'])->name('penerimaan-dana.check-arkas');
Route::post('/penerimaan-dana', [PenerimaanDanaController::class, 'store'])->name('penerimaan-dana.store');
Route::delete('/penerimaan-dana/{id}', [PenerimaanDanaController::class, 'destroy'])->name('penerimaan-dana.destroy');

// STS
Route::post('sts/{id}/bayar', [StsController::class, 'bayar'])->name('sts.bayar');
Route::put('sts/{id}/bayar', [StsController::class, 'updateBayar'])->name('sts.update-bayar');
Route::get('/api/sts/by-tahun/{tahun}', [StsController::class, 'getByTahun'])->name('api.sts.by-tahun');
Route::get('/api/sts/years', [StsController::class, 'getAvailableYears'])->name('api.sts.years');
Route::post('/api/sts/add-to-bkp', [StsController::class, 'addToBukuBank'])->name('api.sts.add-to-bkp');
Route::resource('sts', StsController::class);

// Data Master
Route::post('sekolah-profile/{id}/upload-kop', [SekolahProfileController::class, 'uploadKop'])->name('sekolah-profile.upload-kop');
Route::post('sekolah-profile/{id}/kop-border-upload', [SekolahProfileController::class, 'updateKopBorderUpload'])->name('sekolah-profile.update-kop-border-upload');
Route::post('sekolah-profile/{id}/save-builder-kop', [SekolahProfileController::class, 'saveBuilderKop'])->name('sekolah-profile.save-builder-kop');
Route::post('sekolah-profile/{id}/kop-jenis', [SekolahProfileController::class, 'updateKopJenis'])->name('sekolah-profile.update-kop-jenis');
Route::post('sekolah-profile/{id}/kop-dokumen', [SekolahProfileController::class, 'updateKopDokumen'])->name('sekolah-profile.update-kop-dokumen');
Route::delete('sekolah-profile/{id}/delete-kop', [SekolahProfileController::class, 'destroyKop'])->name('sekolah-profile.delete-kop');
Route::resource('sekolah-profile', SekolahProfileController::class);
Route::get('kode-kegiatan/download-template', [KodeKegiatanController::class, 'downloadTemplate'])->name('kode-kegiatan.download-template');
Route::post('kode-kegiatan/import', [KodeKegiatanController::class, 'import'])->name('kode-kegiatan.import');
Route::post('kode-kegiatan/copy-year', [KodeKegiatanController::class, 'copyYear'])->name('kode-kegiatan.copy-year');
Route::resource('kode-kegiatan', KodeKegiatanController::class);
Route::get('rekening-belanja/download-template', [RekeningBelanjaController::class, 'downloadTemplate'])->name('rekening-belanja.download-template');
Route::post('rekening-belanja/import', [RekeningBelanjaController::class, 'import'])->name('rekening-belanja.import');
Route::post('rekening-belanja/copy-year', [RekeningBelanjaController::class, 'copyYear'])->name('rekening-belanja.copy-year');
Route::resource('rekening-belanja', RekeningBelanjaController::class);
Route::post('data-ptk/sync-arkas', [DataPtkController::class, 'syncArkas'])->name('data-ptk.sync-arkas');
Route::post('data-ptk/copy-year', [DataPtkController::class, 'copyYear'])->name('data-ptk.copy-year');
Route::resource('data-ptk', DataPtkController::class)->only(['index', 'store', 'update', 'destroy']);

// Fitur Pelengkap (Root level resources for Kwitansi/TandaTerima to match Sidebar names)
// Route::resource('kwitansi', KwitansiController::class); // Moved below to avoid conflict
// Route::resource('tanda-terima', TandaTerimaController::class); // Moved below to avoid conflict

// Arkas Tools
Route::get('/arkas-tools', [ArkasToolController::class, 'index'])->name('arkas-tools.index');
Route::get('/arkas-tools/search', [ArkasToolController::class, 'search'])->name('arkas-tools.search');
Route::get('/arkas-tools/by-rekening', [ArkasToolController::class, 'byRekening'])->name('arkas-tools.by-rekening');
Route::get('/arkas-tools/fetch-arkas', [ArkasToolController::class, 'fetchArkas'])->name('arkas-tools.fetch-arkas');
Route::post('/arkas-tools/sync', [ArkasToolController::class, 'sync'])->name('arkas-tools.sync');
Route::get('/arkas-tools/path', [ArkasSettingController::class, 'getPath'])->name('arkas-tools.get-path');
Route::post('/arkas-tools/path', [ArkasSettingController::class, 'savePath'])->name('arkas-tools.save-path');
Route::post('/arkas-tools/mode', [ArkasSettingController::class, 'setMode'])->name('arkas-tools.set-mode');
Route::post('/arkas-tools/upload-db', [ArkasSettingController::class, 'uploadDb'])->name('arkas-tools.upload-db');
Route::post('/arkas-tools/upload/init', [ArkasSettingController::class, 'uploadInit'])->name('arkas-tools.upload-init');
Route::post('/arkas-tools/upload/chunk', [ArkasSettingController::class, 'uploadChunk'])->name('arkas-tools.upload-chunk');
Route::post('/arkas-tools/upload/finalize', [ArkasSettingController::class, 'uploadFinalize'])->name('arkas-tools.upload-finalize');
Route::delete('/arkas-tools/upload-db', [ArkasSettingController::class, 'removeUploadedDb'])->name('arkas-tools.remove-uploaded-db');
Route::post('/arkas-tools/agent/pin', [ArkasSettingController::class, 'saveAgentPin'])->name('arkas-tools.agent-pin');
Route::post('/arkas-tools/agent/download', [ArkasSettingController::class, 'downloadAgentScript'])->name('arkas-tools.agent-download');
Route::delete('/arkas-tools/agent/token', [ArkasSettingController::class, 'revokeAgentToken'])->name('arkas-tools.agent-revoke');
Route::get('/arkas-tools/helper/download-exe', [ArkasSettingController::class, 'downloadHelperExe'])->name('arkas-tools.helper-download-exe');
Route::post('/arkas-tools/helper/download-config', [ArkasSettingController::class, 'downloadHelperConfig'])->name('arkas-tools.helper-download-config');
Route::post('/arkas-tools/helper/download-bundle', [ArkasSettingController::class, 'downloadHelperBundle'])->name('arkas-tools.helper-download-bundle');
Route::post('/arkas-tools/helper/token', [ArkasSettingController::class, 'generateHelperToken'])->name('arkas-tools.helper-generate-token');
Route::post('/arkas-tools/helper/token/reveal', [ArkasSettingController::class, 'revealHelperToken'])->name('arkas-tools.helper-reveal-token');
Route::post('/arkas-tools/helper/pairing-code', [ArkasSettingController::class, 'generateHelperPairingCode'])->name('arkas-tools.helper-pairing-code');
Route::delete('/arkas-tools/helper/token', [ArkasSettingController::class, 'revokeHelperToken'])->name('arkas-tools.helper-revoke');
Route::post('/arkas-tools/ai-diagnose', [ArkasAiDiagnosticController::class, 'diagnoseSystem'])->name('arkas-tools.ai-diagnose');
Route::post('/arkas-tools/ai-diagnose-context', [ArkasAiDiagnosticController::class, 'diagnoseContext'])->name('arkas-tools.ai-diagnose-context');

// Referensi Kode Routes
Route::get('/referensi-kode', [ReferensiKodeController::class, 'index'])->name('referensi-kode.index');
Route::get('/referensi-kode/fetch', [ReferensiKodeController::class, 'fetch'])->name('referensi-kode.fetch');
Route::post('/referensi-kode/sync', [ReferensiKodeController::class, 'sync'])->name('referensi-kode.sync');
Route::post('/referensi-kode/sync-all', [ReferensiKodeController::class, 'syncAll'])->name('referensi-kode.sync-all');
Route::post('/referensi-kode/copy-year', [ReferensiKodeController::class, 'copyYear'])->name('referensi-kode.copy-year');

// Laporan (Root level to match Sidebar 'laporan.index')
Route::get('/laporan', function () {
    $variant = app('variant') ?? 'reguler';

    return Inertia::render('FiturPelengkap/Laporan/Index', [
        'variant' => $variant,
        'routePrefix' => VariantConfig::routePrefix($variant),
        'penganggaranFk' => VariantConfig::penganggaranFk($variant),
    ]);
})->name('laporan.index');

// Poster Infografis Transparansi BOSP
Route::get('/poster-transparansi', [PosterTransparansiController::class, 'index'])->name('poster-transparansi.index');
Route::get('/api/poster-transparansi/data', [PosterTransparansiController::class, 'data'])->name('api.poster-transparansi.data');

// Cetak SPJ Terpadu & Studio Cover LPJ Modern
Route::get('/cetak-spj', [CetakSpjController::class, 'index'])->name('cetak-spj.index');
Route::get('/api/cetak-spj/manifest', [CetakSpjController::class, 'manifest'])->name('api.cetak-spj.manifest');
Route::post('/api/cetak-spj/preset', [CetakSpjController::class, 'savePreset'])->name('api.cetak-spj.preset.save');
Route::post('/api/cetak-spj/cover-photo', [CetakSpjController::class, 'uploadCoverPhoto'])->name('api.cetak-spj.cover-photo.upload');
Route::delete('/api/cetak-spj/cover-photo', [CetakSpjController::class, 'deleteCoverPhoto'])->name('api.cetak-spj.cover-photo.delete');
Route::post('/api/cetak-spj/attachments', [CetakSpjController::class, 'storeAttachment'])->name('api.cetak-spj.attachments.store');
Route::patch('/api/cetak-spj/attachments/{attachment}', [CetakSpjController::class, 'updateAttachment'])->whereNumber('attachment')->name('api.cetak-spj.attachments.update');
Route::delete('/api/cetak-spj/attachments/{attachment}', [CetakSpjController::class, 'destroyAttachment'])->whereNumber('attachment')->name('api.cetak-spj.attachments.destroy');
Route::get('/api/cetak-spj/attachments/{attachment}/stream', [CetakSpjController::class, 'streamAttachment'])->whereNumber('attachment')->name('api.cetak-spj.attachments.stream');

// Backup
Route::middleware(['role:bendahara'])->prefix('backup')->name('backup.')->group(function () {
    Route::get('/', [DatabaseController::class, 'index'])->name('index');
    Route::post('/create', [DatabaseController::class, 'backup'])->name('create');
    Route::post('/restore', [DatabaseController::class, 'restore'])->name('restore');
    Route::post('/restore-chunk/init', [DatabaseController::class, 'restoreChunkInit'])->name('restore-chunk.init');
    Route::post('/restore-chunk/upload', [DatabaseController::class, 'restoreChunkUpload'])->name('restore-chunk.upload');
    Route::post('/restore-chunk/finalize', [DatabaseController::class, 'restoreChunkFinalize'])->name('restore-chunk.finalize');
    Route::post('/restore-chunk/abort', [DatabaseController::class, 'restoreChunkAbort'])->name('restore-chunk.abort');
    Route::post('/restore-existing', [DatabaseController::class, 'restoreExisting'])->name('restore-existing');
    Route::get('/browse-restore-files', [DatabaseController::class, 'browseLocalBackupFiles'])->name('browse-restore-files');
    Route::post('/restore-local-path', [DatabaseController::class, 'restoreFromLocalPath'])->name('restore-local-path');
    Route::get('/download', [DatabaseController::class, 'download'])->name('download');
    Route::delete('/delete', [DatabaseController::class, 'delete'])->name('delete');
    Route::post('/validate-password', [DatabaseController::class, 'validatePassword'])->name('validate-password');
    Route::post('/reset', [DatabaseController::class, 'reset'])->name('reset');
    Route::post('/update-npsn', [DatabaseController::class, 'updateNpsn'])->name('update-npsn');
    Route::post('/auto-settings', [DatabaseController::class, 'updateAutoBackupSettings'])->name('auto-settings.update');
    Route::post('/auto-run', [DatabaseController::class, 'runAutoBackupNow'])->name('auto-run');
    Route::post('/auto-test-sync', [DatabaseController::class, 'testAutoBackupSync'])->name('auto-test-sync');
    Route::post('/auto-heartbeat', [DatabaseController::class, 'autoBackupHeartbeat'])
        ->middleware('throttle:6,1')
        ->name('auto-heartbeat');
    Route::post('/auto-retry-cloud', [DatabaseController::class, 'retryPendingCloudSync'])->name('auto-retry-cloud');
    Route::get('/browse-folders', [DatabaseController::class, 'browseLocalFolders'])->name('browse-folders');
    Route::post('/create-folder', [DatabaseController::class, 'createLocalFolder'])->name('create-folder');
    Route::post('/auto-scheduler/install', [DatabaseController::class, 'installWindowsScheduler'])->name('auto-scheduler.install');
    Route::post('/auto-scheduler/remove', [DatabaseController::class, 'removeWindowsScheduler'])->name('auto-scheduler.remove');
    Route::get('/storage-health', [DatabaseController::class, 'storageHealth'])->name('storage-health');
    Route::post('/storage/clean-temp', [DatabaseController::class, 'cleanTempStorage'])->name('storage.clean-temp');
    Route::post('/storage/clean-orphans', [DatabaseController::class, 'cleanOrphanStorage'])->name('storage.clean-orphans');
    Route::get('/storage/export-year-media/{tahun}', [DatabaseController::class, 'exportYearMedia'])->whereNumber('tahun')->name('storage.export-year-media');
    Route::post('/storage/prune-year-media', [DatabaseController::class, 'pruneYearMedia'])->name('storage.prune-year-media');
    Route::get('/external-storage', [DatabaseController::class, 'externalStorageStatus'])->name('external-storage.status');
    Route::post('/external-storage', [DatabaseController::class, 'updateExternalStoragePath'])->name('external-storage.update');
    Route::post('/external-storage/migrate', [DatabaseController::class, 'migrateLegacyStorage'])->name('external-storage.migrate');
});

// Integrasi
Route::prefix('integrasi')->name('integrasi.')->group(function () {
    Route::get('/api', [IntegrasiController::class, 'apiIndex'])->name('api.index');
    Route::put('/api', [IntegrasiController::class, 'apiUpdate'])->name('api.update');
    Route::post('/api/test-connection', [IntegrasiController::class, 'testConnection'])->name('api.test-connection');
    Route::get('/sync', [IntegrasiController::class, 'syncIndex'])->name('sync.index');
    Route::get('/sync/preview', [IntegrasiController::class, 'previewSyncData'])->name('sync.preview');
    Route::post('/sync', [IntegrasiController::class, 'syncStore'])->name('sync.store');
});

// Penbarikan / Setor Routes
Route::post('/penarikan-tunai', [BukuKasUmumController::class, 'storePenarikan'])->name('penarikan-tunai.store');
Route::delete('/penarikan-tunai/{id}', [BukuKasUmumController::class, 'destroyPenarikan'])->name('penarikan-tunai.destroy');

Route::post('/setor-tunai', [BukuKasUmumController::class, 'storeSetor'])->name('setor-tunai.store');
Route::delete('/setor-tunai/{id}', [BukuKasUmumController::class, 'destroySetor'])->name('setor-tunai.destroy');

// BKU Actions
Route::post('/bku/store', [BukuKasUmumController::class, 'store'])->name('bku.store');
Route::put('/bku/{id}', [BukuKasUmumController::class, 'update'])->name('bku.update');
Route::delete('/bku/{id}', [BukuKasUmumController::class, 'destroy'])->name('bku.destroy');
Route::post('/bku/tutup', [BukuKasUmumController::class, 'storePenutupan'])->name('bku.tutup');
Route::post('/bku/reopen', [BukuKasUmumController::class, 'reopen'])->name('bku.reopen');
Route::post('/bku/lapor-pajak/{id}', [BukuKasUmumController::class, 'laporPajak'])->whereNumber('id')->name('bku.lapor-pajak');
Route::post('/bku/lapor-pajak-daerah/{id}', [BukuKasUmumController::class, 'laporPajakDaerah'])->whereNumber('id')->name('bku.lapor-pajak-daerah');
Route::post('/bku/destroy-period', [BukuKasUmumController::class, 'destroyPeriod'])->name('bku.destroy-period');
Route::get('/bku/check-arkas/{penganggaranId}/{bulan}', [BukuKasUmumController::class, 'checkArkasBkuMonthly'])->name('bku.check-arkas');
Route::post('/bku/pull-arkas/{penganggaranId}/{bulan}', [BukuKasUmumController::class, 'pullArkasBkuMonthly'])->name('bku.pull-arkas');
Route::get('/api/bku/uraian', [BukuKasUmumController::class, 'getUraianItems'])->name('api.bku.uraian'); // Add API route as well since it was seen in frontend code
Route::get('/api/bku/trk-saldo-awal/{tahun}', [BukuKasUmumController::class, 'getTrkSaldoAwal'])->name('api.bku.trk-saldo-awal.get');
Route::post('/api/bku/trk-saldo-awal/save', [BukuKasUmumController::class, 'storeTrkSaldoAwal'])->name('api.bku.trk-saldo-awal.save');
Route::get('/api/bku/kegiatan-rekening', [BukuKasUmumController::class, 'getKegiatanRekening'])->name('api.bku.kegiatan-rekening');
Route::get('/api/bku/check-arkas-siplah', [BukuKasUmumController::class, 'checkArkasSiplah'])->name('api.bku.check-arkas-siplah');
Route::get('/api/bku/search-toko', [BukuKasUmumController::class, 'searchToko'])->name('api.bku.search-toko');
Route::get('/api/bku/search-penerima', [BukuKasUmumController::class, 'searchPenerima'])->name('api.bku.search-penerima');
Route::post('/api/bku/ai-generate-uraian', [BukuKasUmumController::class, 'generateAiUraian'])->name('api.bku.ai-generate-uraian');

// Notifications
Route::get('/api/notifications/pajak', [NotificationController::class, 'getPajakNotifications'])->name('api.notifications.pajak');
Route::get('/api/notifications/pajak/details', [NotificationController::class, 'getPajakDetails'])->name('api.notifications.pajak.details');

// API Routes for Penatausahaan (Inferred from context)
// Route::get('/api/realisasi/data', [RekapitulasiRealisasiController::class, 'getRealisasiData'])->name('api.realisasi.data');
// Route::get('/api/bkp-umum/data', [BukuKasUmumController::class, 'getRekapanBkuAjax'])->name('api.bkp-umum.data');

// Fitur Pelengkap Group for Laporan APIs
Route::prefix('fitur-pelengkap')->group(function () {
    // SPMTH API
    Route::get('/api/spmth', [SpmthController::class, 'index'])->name('api.spmth.index');
    Route::post('/api/spmth', [SpmthController::class, 'store'])->name('api.spmth.store');
    Route::get('/api/spmth/calculate', [SpmthController::class, 'calculate'])->name('api.spmth.calculate');
    Route::get('/api/spmth/tahun', [SpmthController::class, 'getTahunAnggaran'])->name('api.spmth.tahun');
    Route::put('/api/spmth/{id}', [SpmthController::class, 'update'])->name('api.spmth.update');
    Route::delete('/api/spmth/{id}', [SpmthController::class, 'destroy'])->name('api.spmth.destroy');

    // SPTJ API
    Route::get('/api/sptj', [SptjController::class, 'index'])->name('api.sptj.index');
    Route::post('/api/sptj', [SptjController::class, 'store'])->name('api.sptj.store');
    Route::put('/api/sptj/{id}', [SptjController::class, 'update'])->name('api.sptj.update');
    Route::delete('/api/sptj/{id}', [SptjController::class, 'destroy'])->name('api.sptj.destroy');
    Route::get('/api/sptj/calculate', [SptjController::class, 'calculate'])->name('api.sptj.calculate');
    Route::get('/api/sptj/tahun', [SptjController::class, 'getTahunAnggaran'])->name('api.sptj.tahun');

    Route::get('/api/sp2b', [Sp2bController::class, 'index'])->name('api.sp2b.index');
    Route::post('/api/sp2b', [Sp2bController::class, 'store'])->name('api.sp2b.store');
    Route::put('/api/sp2b/{id}', [Sp2bController::class, 'update'])->name('api.sp2b.update');
    Route::delete('/api/sp2b/{id}', [Sp2bController::class, 'destroy'])->name('api.sp2b.destroy');
    Route::get('/api/sp2b/calculate', [Sp2bController::class, 'calculate'])->name('api.sp2b.calculate');
    Route::get('/api/sp2b/tahun', [Sp2bController::class, 'getTahunAnggaran'])->name('api.sp2b.tahun');

    // LPH API
    Route::get('/api/lph', [LphController::class, 'index'])->name('api.lph.index');
    Route::post('/api/lph', [LphController::class, 'store'])->name('api.lph.store');
    Route::put('/api/lph/{id}', [LphController::class, 'update'])->name('api.lph.update');
    Route::delete('/api/lph/{id}', [LphController::class, 'destroy'])->name('api.lph.destroy');
    Route::get('/api/lph/calculate', [LphController::class, 'calculate'])->name('api.lph.calculate');
    Route::get('/api/lph/tahun', [LphController::class, 'getTahunAnggaran'])->name('api.lph.tahun');
});

// Kwitansi API & Routes
Route::get('/api/kwitansi/tahun', [KwitansiController::class, 'getTahunAnggaran'])->name('api.kwitansi.tahun');
Route::get('/api/bast/tahun', [BastController::class, 'getTahunAnggaran'])->name('api.bast.tahun');
Route::get('/api/bast/bku-available', [BastController::class, 'getAvailableBku'])->name('api.bast.bku-available');
Route::get('/api/kwitansi/check-available', [KwitansiController::class, 'checkAvailableData'])->name('api.kwitansi.check-available');
Route::get('/api/kwitansi/debug-count', [KwitansiController::class, 'debugDataCount'])->name('api.kwitansi.debug-count');
Route::get('/api/kwitansi/search', [KwitansiController::class, 'search'])->name('api.kwitansi.search'); // Main data fetch
Route::get('/api/kwitansi/print-settings', [KwitansiController::class, 'getPrintSettings'])->name('api.kwitansi.print-settings.get');
Route::post('/api/kwitansi/print-settings', [KwitansiController::class, 'savePrintSettings'])->name('api.kwitansi.print-settings.save');

// Kwitansi Actions
Route::post('/api/kwitansi/generate-batch', [KwitansiController::class, 'generateBatch'])->name('kwitansi.generate-batch');
Route::delete('/api/kwitansi/delete-all', [KwitansiController::class, 'deleteAll'])->name('kwitansi.delete-all');

Route::get('/kwitansi/{id}/preview', [KwitansiController::class, 'previewPdf'])->name('kwitansi.preview');
Route::get('/kwitansi/{id}/preview2', [KwitansiController::class, 'previewPdf2'])->name('kwitansi.preview2');
Route::get('/kwitansi/{id}/preview3', [KwitansiController::class, 'previewPdf3'])->name('kwitansi.preview3');
Route::get('/kwitansi/{id}/preview4', [KwitansiController::class, 'previewPdf4'])->name('kwitansi.preview4');
Route::get('/kwitansi/{id}/pdf', [KwitansiController::class, 'generatePdf'])->name('kwitansi.pdf');
Route::get('/kwitansi/{id}/pdf2', [KwitansiController::class, 'generatePdf2'])->name('kwitansi.pdf2');
Route::get('/kwitansi/{id}/pdf3', [KwitansiController::class, 'generatePdf3'])->name('kwitansi.pdf3');
Route::get('/kwitansi/{id}/pdf4', [KwitansiController::class, 'generatePdf4'])->name('kwitansi.pdf4');
Route::get('/kwitansi/download-all', [KwitansiController::class, 'downloadAll'])->name('kwitansi.download-all');
Route::get('/kwitansi/download-all2', [KwitansiController::class, 'downloadAll2'])->name('kwitansi.download-all2');
Route::get('/kwitansi/download-all3', [KwitansiController::class, 'downloadAll3'])->name('kwitansi.download-all3');
Route::get('/kwitansi/download-all4', [KwitansiController::class, 'downloadAll4'])->name('kwitansi.download-all4');
Route::get('/kwitansi/download-all-custom/{template}', [KwitansiController::class, 'downloadAllCustom'])->whereNumber('template')->name('kwitansi.custom.download-all');
Route::get('/kwitansi/{id}/custom/{template}/preview', [KwitansiController::class, 'previewCustomPdf'])->whereNumber(['id', 'template'])->name('kwitansi.custom.preview');
Route::get('/kwitansi/{id}/custom/{template}/pdf', [KwitansiController::class, 'generateCustomPdf'])->whereNumber(['id', 'template'])->name('kwitansi.custom.pdf');
Route::get('/kwitansi/{id}/custom/{template}/docx', [KwitansiController::class, 'generateCustomDocx'])->whereNumber(['id', 'template'])->name('kwitansi.custom.docx');

// Resource route MUST come after specific routes to avoid 'download-all' being treated as an ID
Route::resource('kwitansi', KwitansiController::class);

// BAST API & Routes
Route::get('/api/bast/search', [BastController::class, 'search'])->name('api.bast.search');
Route::post('/api/bast/kondisi/{id}', [BastController::class, 'updateKondisi'])->name('bast.kondisi.update');
Route::get('/bast/{id}/preview', [BastController::class, 'previewPdf'])->name('bast.preview');
Route::get('/bast/{id}/pdf', [BastController::class, 'generatePdf'])->name('bast.pdf');
Route::get('/bast/{id}/custom/{template}/preview', [BastController::class, 'previewCustomPdf'])->whereNumber(['id', 'template'])->name('bast.custom.preview');
Route::get('/bast/{id}/custom/{template}/pdf', [BastController::class, 'generateCustomPdf'])->whereNumber(['id', 'template'])->name('bast.custom.pdf');
Route::get('/bast/{id}/custom/{template}/docx', [BastController::class, 'generateCustomDocx'])->whereNumber(['id', 'template'])->name('bast.custom.docx');
Route::resource('bast', BastController::class);

// Surat Pesanan API & Routes
Route::get('/api/surat-pesanan/search', [SuratPesananController::class, 'search'])->name('api.surat-pesanan.search');
Route::get('/surat-pesanan/{id}/preview', [SuratPesananController::class, 'previewPdf'])->name('surat-pesanan.preview');
Route::get('/surat-pesanan/{id}/pdf', [SuratPesananController::class, 'generatePdf'])->name('surat-pesanan.pdf');
Route::get('/surat-pesanan/{id}/custom/{template}/preview', [SuratPesananController::class, 'previewCustomPdf'])->whereNumber(['id', 'template'])->name('surat-pesanan.custom.preview');
Route::get('/surat-pesanan/{id}/custom/{template}/pdf', [SuratPesananController::class, 'generateCustomPdf'])->whereNumber(['id', 'template'])->name('surat-pesanan.custom.pdf');
Route::get('/surat-pesanan/{id}/custom/{template}/docx', [SuratPesananController::class, 'generateCustomDocx'])->whereNumber(['id', 'template'])->name('surat-pesanan.custom.docx');
Route::get('/api/surat-pesanan/tahun', [SuratPesananController::class, 'getTahunAnggaran'])->name('api.surat-pesanan.tahun');
Route::get('/api/surat-pesanan/bku-available', [SuratPesananController::class, 'getAvailableBku'])->name('api.surat-pesanan.bku-available');
Route::resource('surat-pesanan', SuratPesananController::class);

// SHP (Surat Hasil Pemeriksaan) API & Routes
Route::get('/api/shp/tahun', [ShpController::class, 'getTahunAnggaran'])->name('api.shp.tahun');
Route::get('/api/shp/bku-available', [ShpController::class, 'getAvailableBku'])->name('api.shp.bku-available');
Route::get('/api/shp/search', [ShpController::class, 'search'])->name('api.shp.search');
Route::get('/shp/{id}/preview', [ShpController::class, 'previewPdf'])->name('shp.preview');
Route::get('/shp/{id}/pdf', [ShpController::class, 'generatePdf'])->name('shp.pdf');
Route::get('/shp/{id}/custom/{template}/preview', [ShpController::class, 'previewCustomPdf'])->whereNumber(['id', 'template'])->name('shp.custom.preview');
Route::get('/shp/{id}/custom/{template}/pdf', [ShpController::class, 'generateCustomPdf'])->whereNumber(['id', 'template'])->name('shp.custom.pdf');
Route::get('/shp/{id}/custom/{template}/docx', [ShpController::class, 'generateCustomDocx'])->whereNumber(['id', 'template'])->name('shp.custom.docx');
Route::resource('shp', ShpController::class)->except(['create', 'edit', 'show']);

// BAP (Berita Acara Pembayaran) API & Routes
Route::get('/api/bap/tahun', [BapController::class, 'getTahunAnggaran'])->name('api.bap.tahun');
Route::get('/api/bap/bku-available', [BapController::class, 'getAvailableBku'])->name('api.bap.bku-available');
Route::get('/api/bap/search', [BapController::class, 'search'])->name('api.bap.search');
Route::get('/bap/{id}/preview', [BapController::class, 'previewPdf'])->name('bap.preview');
Route::get('/bap/{id}/pdf', [BapController::class, 'generatePdf'])->name('bap.pdf');
Route::get('/bap/{id}/custom/{template}/preview', [BapController::class, 'previewCustomPdf'])->whereNumber(['id', 'template'])->name('bap.custom.preview');
Route::get('/bap/{id}/custom/{template}/pdf', [BapController::class, 'generateCustomPdf'])->whereNumber(['id', 'template'])->name('bap.custom.pdf');
Route::get('/bap/{id}/custom/{template}/docx', [BapController::class, 'generateCustomDocx'])->whereNumber(['id', 'template'])->name('bap.custom.docx');
Route::resource('bap', BapController::class)->except(['create', 'edit', 'show']);

// SPK (Surat Perintah Kerja) API & Routes
Route::get('/api/spk/tahun', [SpkController::class, 'getTahunAnggaran'])->name('api.spk.tahun');
Route::get('/api/spk/bku-available', [SpkController::class, 'getAvailableBku'])->name('api.spk.bku-available');
Route::get('/api/spk/search', [SpkController::class, 'search'])->name('api.spk.search');
Route::get('/spk/{id}/preview', [SpkController::class, 'previewPdf'])->name('spk.preview');
Route::get('/spk/{id}/pdf', [SpkController::class, 'generatePdf'])->name('spk.pdf');
Route::get('/spk/{id}/custom/{template}/preview', [SpkController::class, 'previewCustomPdf'])->whereNumber(['id', 'template'])->name('spk.custom.preview');
Route::get('/spk/{id}/custom/{template}/pdf', [SpkController::class, 'generateCustomPdf'])->whereNumber(['id', 'template'])->name('spk.custom.pdf');
Route::get('/spk/{id}/custom/{template}/docx', [SpkController::class, 'generateCustomDocx'])->whereNumber(['id', 'template'])->name('spk.custom.docx');
Route::resource('spk', SpkController::class)->except(['create', 'edit', 'show']);

// Rekening Koran (Catatan Mutasi & Arsip PDF/Gambar) API & Routes
Route::get('/api/rekening-koran/tahun', [RekeningKoranController::class, 'getTahunAnggaran'])->name('api.rekening-koran.tahun');
Route::get('/api/rekening-koran/defaults', [RekeningKoranController::class, 'getDefaults'])->name('api.rekening-koran.defaults');
Route::get('/api/rekening-koran/search', [RekeningKoranController::class, 'search'])->name('api.rekening-koran.search');
Route::get('/api/rekening-koran/arsip', [RekeningKoranController::class, 'arsipIndex'])->name('api.rekening-koran.arsip.index');
Route::post('/api/rekening-koran/arsip', [RekeningKoranController::class, 'arsipStore'])->name('api.rekening-koran.arsip.store');
Route::delete('/api/rekening-koran/arsip/{id}', [RekeningKoranController::class, 'arsipDestroy'])->whereNumber('id')->name('api.rekening-koran.arsip.destroy');
Route::get('/rekening-koran/arsip/{id}/file', [RekeningKoranController::class, 'arsipFile'])->whereNumber('id')->name('rekening-koran.arsip.file');
Route::get('/rekening-koran/arsip/{id}/pdf', [RekeningKoranController::class, 'arsipPdf'])->whereNumber('id')->name('rekening-koran.arsip.pdf');
Route::get('/rekening-koran/{id}/preview', [RekeningKoranController::class, 'previewPdf'])->whereNumber('id')->name('rekening-koran.preview');
Route::get('/rekening-koran/{id}/pdf', [RekeningKoranController::class, 'generatePdf'])->whereNumber('id')->name('rekening-koran.pdf');
Route::get('/rekening-koran/{id}/custom/{template}/preview', [RekeningKoranController::class, 'previewCustomPdf'])->whereNumber(['id', 'template'])->name('rekening-koran.custom.preview');
Route::get('/rekening-koran/{id}/custom/{template}/pdf', [RekeningKoranController::class, 'generateCustomPdf'])->whereNumber(['id', 'template'])->name('rekening-koran.custom.pdf');
Route::get('/rekening-koran/{id}/custom/{template}/docx', [RekeningKoranController::class, 'generateCustomDocx'])->whereNumber(['id', 'template'])->name('rekening-koran.custom.docx');
Route::resource('rekening-koran', RekeningKoranController::class)
    ->parameters(['rekening-koran' => 'id'])
    ->except(['create', 'edit', 'show']);

// SPPD & Kwitansi Perjis (Perjalanan Dinas) API & Routes
Route::get('/sppd-perjis', [SppdPerjisController::class, 'index'])->name('sppd-perjis.index');
Route::get('/api/sppd-perjis/tahun', [SppdPerjisController::class, 'getTahunAnggaran'])->name('api.sppd-perjis.tahun');
Route::get('/api/sppd-perjis/bku-options', [SppdPerjisController::class, 'getBkuOptions'])->name('api.sppd-perjis.bku-options');
Route::get('/api/sppd-perjis/ptk-options', [SppdPerjisController::class, 'getPtkOptions'])->name('api.sppd-perjis.ptk-options');
Route::get('/api/sppd-perjis/defaults', [SppdPerjisController::class, 'getDefaults'])->name('api.sppd-perjis.defaults');

Route::get('/api/sppd/search', [SppdController::class, 'search'])->name('api.sppd.search');
Route::get('/sppd/download-all', [SppdController::class, 'downloadAll'])->name('sppd.download-all');
Route::get('/sppd/download-all-custom/{template}', [SppdController::class, 'downloadAllCustom'])->whereNumber('template')->name('sppd.custom.download-all');
Route::get('/sppd/{id}/preview', [SppdController::class, 'previewPdf'])->whereNumber('id')->name('sppd.preview');
Route::get('/sppd/{id}/pdf', [SppdController::class, 'generatePdf'])->whereNumber('id')->name('sppd.pdf');
Route::get('/sppd/{id}/custom/{template}/preview', [SppdController::class, 'previewCustomPdf'])->whereNumber(['id', 'template'])->name('sppd.custom.preview');
Route::get('/sppd/{id}/custom/{template}/pdf', [SppdController::class, 'generateCustomPdf'])->whereNumber(['id', 'template'])->name('sppd.custom.pdf');
Route::get('/sppd/{id}/custom/{template}/docx', [SppdController::class, 'generateCustomDocx'])->whereNumber(['id', 'template'])->name('sppd.custom.docx');
Route::post('/sppd', [SppdController::class, 'store'])->name('sppd.store');
Route::put('/sppd/{id}', [SppdController::class, 'update'])->whereNumber('id')->name('sppd.update');
Route::delete('/sppd/{id}', [SppdController::class, 'destroy'])->whereNumber('id')->name('sppd.destroy');

Route::get('/api/kwitansi-perjis/search', [KwitansiPerjisController::class, 'search'])->name('api.kwitansi-perjis.search');
Route::get('/api/kwitansi-perjis/sppd-options', [KwitansiPerjisController::class, 'getSppdOptions'])->name('api.kwitansi-perjis.sppd-options');
Route::get('/kwitansi-perjis/download-all', [KwitansiPerjisController::class, 'downloadAll'])->name('kwitansi-perjis.download-all');
Route::get('/kwitansi-perjis/download-all-custom/{template}', [KwitansiPerjisController::class, 'downloadAllCustom'])->whereNumber('template')->name('kwitansi-perjis.custom.download-all');
Route::get('/kwitansi-perjis/{id}/preview', [KwitansiPerjisController::class, 'previewPdf'])->whereNumber('id')->name('kwitansi-perjis.preview');
Route::get('/kwitansi-perjis/{id}/pdf', [KwitansiPerjisController::class, 'generatePdf'])->whereNumber('id')->name('kwitansi-perjis.pdf');
Route::get('/kwitansi-perjis/{id}/custom/{template}/preview', [KwitansiPerjisController::class, 'previewCustomPdf'])->whereNumber(['id', 'template'])->name('kwitansi-perjis.custom.preview');
Route::get('/kwitansi-perjis/{id}/custom/{template}/pdf', [KwitansiPerjisController::class, 'generateCustomPdf'])->whereNumber(['id', 'template'])->name('kwitansi-perjis.custom.pdf');
Route::get('/kwitansi-perjis/{id}/custom/{template}/docx', [KwitansiPerjisController::class, 'generateCustomDocx'])->whereNumber(['id', 'template'])->name('kwitansi-perjis.custom.docx');
Route::post('/kwitansi-perjis', [KwitansiPerjisController::class, 'store'])->name('kwitansi-perjis.store');
Route::put('/kwitansi-perjis/{id}', [KwitansiPerjisController::class, 'update'])->whereNumber('id')->name('kwitansi-perjis.update');
Route::delete('/kwitansi-perjis/{id}', [KwitansiPerjisController::class, 'destroy'])->whereNumber('id')->name('kwitansi-perjis.destroy');

// Tanda Terima API & Routes
Route::get('/api/tanda-terima/tahun', [TandaTerimaController::class, 'getTahunAnggaran'])->name('api.tanda-terima.tahun');
Route::get('/api/tanda-terima/check-available', [TandaTerimaController::class, 'checkAvailableData'])->name('api.tanda-terima.check-available');
Route::get('/api/tanda-terima/search', [TandaTerimaController::class, 'search'])->name('api.tanda-terima.search');

Route::post('/api/tanda-terima/generate-batch', [TandaTerimaController::class, 'generateBatch'])->name('tanda-terima.generate-batch');
Route::delete('/api/tanda-terima/delete-all', [TandaTerimaController::class, 'deleteAll'])->name('tanda-terima.delete-all');

Route::get('/tanda-terima/{id}/preview', [TandaTerimaController::class, 'previewPdf'])->name('tanda-terima.preview');
Route::get('/tanda-terima/{id}/pdf', [TandaTerimaController::class, 'generatePdf'])->name('tanda-terima.pdf'); // Matches name used in controller/view
// Correcting name for route consistency if accessed directly
Route::get('/tanda-terima/download-all', [TandaTerimaController::class, 'downloadAll'])->name('tanda-terima.download-all');
Route::get('/tanda-terima/download-all-custom/{template}', [TandaTerimaController::class, 'downloadAllCustom'])->whereNumber('template')->name('tanda-terima.custom.download-all');
Route::get('/tanda-terima/{id}/custom/{template}/preview', [TandaTerimaController::class, 'previewCustomPdf'])->whereNumber(['id', 'template'])->name('tanda-terima.custom.preview');
Route::get('/tanda-terima/{id}/custom/{template}/pdf', [TandaTerimaController::class, 'generateCustomPdf'])->whereNumber(['id', 'template'])->name('tanda-terima.custom.pdf');
Route::get('/tanda-terima/{id}/custom/{template}/docx', [TandaTerimaController::class, 'generateCustomDocx'])->whereNumber(['id', 'template'])->name('tanda-terima.custom.docx');

// Resource route MUST come after specific routes
Route::resource('tanda-terima', TandaTerimaController::class);

// Dokumen
Route::get('/dokumen', [DokumenController::class, 'index'])->name('dokumen.index');
Route::get('/api/dokumen/data', [DokumenController::class, 'getData'])->name('api.dokumen.data');
Route::post('/dokumen', [DokumenController::class, 'store'])->name('dokumen.store');
Route::delete('/dokumen/{id}', [DokumenController::class, 'destroy'])->name('dokumen.destroy');

// Laporan PDF & Custom Template Routes
Route::get('/laporan/spmth/{id}/pdf', [SpmthController::class, 'generatePdf'])->name('laporan.spmth.pdf');
Route::get('/laporan/spmth/{id}/custom/{template}/preview', [SpmthController::class, 'previewCustomPdf'])->whereNumber(['id', 'template'])->name('laporan.spmth.custom.preview');
Route::get('/laporan/spmth/{id}/custom/{template}/pdf', [SpmthController::class, 'generateCustomPdf'])->whereNumber(['id', 'template'])->name('laporan.spmth.custom.pdf');
Route::get('/laporan/spmth/{id}/custom/{template}/docx', [SpmthController::class, 'generateCustomDocx'])->whereNumber(['id', 'template'])->name('laporan.spmth.custom.docx');

Route::get('/laporan/sptj/{id}/pdf', [SptjController::class, 'generatePdf'])->name('laporan.sptj.pdf');
Route::get('/laporan/sptj/{id}/custom/{template}/preview', [SptjController::class, 'previewCustomPdf'])->whereNumber(['id', 'template'])->name('laporan.sptj.custom.preview');
Route::get('/laporan/sptj/{id}/custom/{template}/pdf', [SptjController::class, 'generateCustomPdf'])->whereNumber(['id', 'template'])->name('laporan.sptj.custom.pdf');
Route::get('/laporan/sptj/{id}/custom/{template}/docx', [SptjController::class, 'generateCustomDocx'])->whereNumber(['id', 'template'])->name('laporan.sptj.custom.docx');

Route::get('/laporan/sp2b/{id}/pdf', [Sp2bController::class, 'generatePdf'])->name('laporan.sp2b.pdf');
Route::get('/laporan/sp2b/{id}/custom/{template}/preview', [Sp2bController::class, 'previewCustomPdf'])->whereNumber(['id', 'template'])->name('laporan.sp2b.custom.preview');
Route::get('/laporan/sp2b/{id}/custom/{template}/pdf', [Sp2bController::class, 'generateCustomPdf'])->whereNumber(['id', 'template'])->name('laporan.sp2b.custom.pdf');
Route::get('/laporan/sp2b/{id}/custom/{template}/docx', [Sp2bController::class, 'generateCustomDocx'])->whereNumber(['id', 'template'])->name('laporan.sp2b.custom.docx');

Route::get('/laporan/lph/{id}/pdf', [LphController::class, 'generatePdf'])->name('laporan.lph.pdf');
Route::get('/laporan/lph/{id}/custom/{template}/preview', [LphController::class, 'previewCustomPdf'])->whereNumber(['id', 'template'])->name('laporan.lph.custom.preview');
Route::get('/laporan/lph/{id}/custom/{template}/pdf', [LphController::class, 'generateCustomPdf'])->whereNumber(['id', 'template'])->name('laporan.lph.custom.pdf');
Route::get('/laporan/lph/{id}/custom/{template}/docx', [LphController::class, 'generateCustomDocx'])->whereNumber(['id', 'template'])->name('laporan.lph.custom.docx');

// Tanda Terima PDF (Previously defined, now consolidated above. Removing duplicate)
// Route::get('/tanda-terima/pdf', [TandaTerimaController::class, 'generatePdf'])->name('tanda_terima.pdf'); // Replaced by {id}/pdf above to be more standard

// API Routes for Rekapitulasi
Route::get('/api/rekapitulasi/pajak-settings', [RekapitulasiController::class, 'getPajakSettings'])->name('api.rekapitulasi.pajak-settings.get');
Route::post('/api/rekapitulasi/pajak-settings', [RekapitulasiController::class, 'savePajakSettings'])->name('api.rekapitulasi.pajak-settings.save');
Route::get('/api/rekapitulasi/penerbitan-cek/{tahun}', [RekapitulasiController::class, 'getPenerbitanCek'])->name('api.rekapitulasi.penerbitan-cek.get');
Route::post('/api/rekapitulasi/penerbitan-cek/{tahun}', [RekapitulasiController::class, 'savePenerbitanCek'])->name('api.rekapitulasi.penerbitan-cek.save');
Route::get('/api/bkp-bank/data', [BukuBankController::class, 'getBkpBankData'])->name('api.bkp-bank.data');
Route::get('/api/bkp-pembantu/data', [BukuKasPembantuTunaiController::class, 'getBkpPembantuData'])->name('api.bkp-pembantu.data');
Route::get('/api/bkp-umum/data', [BukuKasUmumController::class, 'getRekapanBkuAjax'])->name('api.bkp-umum.data');
Route::get('/api/bkp-pajak/data', [BukuPajakController::class, 'getBkpPajakData'])->name('api.bkp-pajak.data');
Route::get('/api/bkp-rob/data', [BukuRobController::class, 'getBkpRobData'])->name('api.bkp-rob.data');
Route::get('/api/bkp-reg/data', [RegistrasiPenutupanKasController::class, 'getBkpRegData'])->name('api.bkp-reg.data');
Route::get('/api/ba/data', [BeritaAcaraPenutupanController::class, 'getBeritaAcaraData'])->name('api.ba.data');
Route::get('/api/lpkb/data', [LaporanPenutupanKasController::class, 'getData'])->name('api.lpkb.data');
Route::post('/api/lpkb/nomor', [LaporanPenutupanKasController::class, 'saveNomorSurat'])->name('api.lpkb.save-nomor');
Route::get('/api/realisasi/data', [RekapitulasiRealisasiController::class, 'getRealisasiData'])->name('api.realisasi.data');
Route::get('/api/realisasi/rekening', [RekapitulasiRealisasiController::class, 'getRekapRealisasiPerRekeningData'])->name('api.realisasi.rekening');
Route::get('/api/bhp/data', [BhpController::class, 'getData'])->name('api.bhp.data');
Route::get('/api/bhm/data', [BhmController::class, 'getData'])->name('api.bhm.data');

// Printing Routes
Route::get('/bkp-bank/cetak', [BukuBankController::class, 'generateBkpBankPdf'])->name('bkp-bank.cetak');
Route::get('/bkp-bank/excel', [BukuBankController::class, 'generateBkpBankExcel'])->name('bkp-bank.excel');
Route::get('/bkp-pembantu/cetak', [BukuKasPembantuTunaiController::class, 'generateBkuPembantuTunaiPdf'])->name('bkp-pembantu.cetak');
Route::get('/bkp-pembantu/excel', [BukuKasPembantuTunaiController::class, 'generateBkuPembantuTunaiExcel'])->name('bkp-pembantu.excel');
Route::get('/bkp-umum/cetak/{tahun}/{bulan}', [BukuKasUmumController::class, 'generateBkpUmumPdfAction'])->name('bkp-umum.cetak');
Route::get('/bkp-umum/excel/{tahun}/{bulan}', [BukuKasUmumController::class, 'generateBkpUmumExcelAction'])->name('bkp-umum.excel');
Route::get('/bkp-pajak/cetak', [BukuPajakController::class, 'generateBkpPajakPdf'])->name('bkp-pajak.cetak');
Route::get('/bkp-pajak/excel', [BukuPajakController::class, 'generateBkpPajakExcel'])->name('bkp-pajak.excel');
Route::get('/bkp-rob/cetak', [BukuRobController::class, 'generateBkpRobPdf'])->name('bkp-rob.cetak');
Route::get('/bkp-reg/cetak', [RegistrasiPenutupanKasController::class, 'generateBkpRegPdf'])->name('bkp-reg.cetak');
Route::get('/ba/cetak', [BeritaAcaraPenutupanController::class, 'generateBeritaAcaraPdf'])->name('ba.cetak');
Route::get('/lpkb/cetak', [LaporanPenutupanKasController::class, 'generatePdf'])->name('lpkb.cetak');
Route::get('/realisasi/cetak', [RekapitulasiRealisasiController::class, 'generatePdf'])->name('realisasi.cetak');
Route::get('/rek-realisasi/cetak', [RekapitulasiRealisasiController::class, 'generateRekapRealisasiPerRekeningPdf'])->name('rek-realisasi.cetak');
Route::get('/bhp/cetak', [BhpController::class, 'generatePdf'])->name('bhp.cetak');
Route::get('/bhm/cetak', [BhmController::class, 'generatePdf'])->name('bhm.cetak');

// Custom Word (.docx) Template Print/Download Routes for 12 Rekapitulasi Documents
Route::get('/rekapitulasi/custom/{type}/{template}/pdf', [RekapitulasiCustomTemplateController::class, 'pdf'])
    ->whereIn('type', SpjTemplate::REKAPITULASI_TYPES)
    ->whereNumber('template')
    ->name('rekapitulasi.custom.pdf');
Route::get('/rekapitulasi/custom/{type}/{template}/docx', [RekapitulasiCustomTemplateController::class, 'docx'])
    ->whereIn('type', SpjTemplate::REKAPITULASI_TYPES)
    ->whereNumber('template')
    ->name('rekapitulasi.custom.docx');

// AI Pra-Audit Routes
Route::get('/api/bku-audit/status', [BkuAuditController::class, 'getStatus'])->name('api.bku-audit.status');
Route::post('/api/bku-audit/run', [BkuAuditController::class, 'runAudit'])->name('api.bku-audit.run');
Route::get('/bku-audit/pdf/{id}', [BkuAuditController::class, 'exportPdf'])->name('bku-audit.pdf');

// AI Copilot Routes
Route::post('/api/ai/copilot/chat', [AiCopilotController::class, 'chat'])
    ->middleware('throttle:30,1')
    ->name('api.ai.copilot.chat');
Route::post('/api/ai/copilot/commit', [AiCopilotController::class, 'commitTransaction'])->name('api.ai.copilot.commit');
Route::get('/api/ai/copilot/context', [AiCopilotController::class, 'getQuickContext'])->name('api.ai.copilot.context');

// SK & Surat (5 Varian Terisolasi)
Route::prefix('sk-surat')->name('sk-surat.')->group(function () {
    Route::get('/', [SkSuratController::class, 'index'])->name('index');
    Route::get('/tag-catalog', [SkSuratController::class, 'tagCatalog'])->name('tag-catalog');
    Route::get('/data-sources/options', [SkSuratController::class, 'dataSourceOptions'])->name('data-sources.options');
    Route::post('/data-sources/resolve', [SkSuratController::class, 'resolveDataSourceTags'])->name('data-sources.resolve');
    Route::post('/folder', [SkSuratController::class, 'storeFolder'])->name('folder.store');
    Route::put('/folder/{folder}', [SkSuratController::class, 'updateFolder'])->name('folder.update');
    Route::delete('/folder/{folder}', [SkSuratController::class, 'destroyFolder'])->name('folder.destroy');
    Route::get('/folder/{folder}', [SkSuratController::class, 'show'])->name('show');
    Route::post('/folder/{folder}/template', [SkSuratController::class, 'storeTemplate'])->name('template.store');
    Route::post('/template/{template}/rescan', [SkSuratController::class, 'rescanTemplate'])->name('template.rescan');
    Route::put('/template/{template}/tag-mapping', [SkSuratController::class, 'updateTemplateTagMapping'])->name('template.tag-mapping');
    Route::delete('/template/{template}', [SkSuratController::class, 'destroyTemplate'])->name('template.destroy');
    Route::post('/folder/{folder}/dokumen', [SkSuratController::class, 'storeDokumen'])->name('dokumen.store');
    Route::put('/dokumen/{dokumen}', [SkSuratController::class, 'updateDokumen'])->name('dokumen.update');
    Route::post('/folder/{folder}/upload-arsip', [SkSuratController::class, 'uploadArsip'])->name('dokumen.upload-arsip');
    Route::delete('/dokumen/{dokumen}', [SkSuratController::class, 'destroyDokumen'])->name('dokumen.destroy');
    Route::get('/dokumen/{dokumen}/download-docx', [SkSuratController::class, 'downloadDocx'])->name('dokumen.download-docx');
    Route::get('/dokumen/{dokumen}/export-pdf', [SkSuratController::class, 'exportPdf'])->name('dokumen.export-pdf');
    Route::get('/dokumen/{dokumen}/download-archive', [SkSuratController::class, 'downloadArchive'])->name('dokumen.download-archive');
});
