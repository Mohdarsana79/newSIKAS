<?php

namespace App\Services\Sarpras;

use App\Models\SarprasBarang;
use App\Models\SarprasRuangan;
use Illuminate\Support\Str;

class SarprasRegisterService
{
    private const KIB_PREFIX_MAP = [
        'kib_a' => 'A',
        'kib_b' => 'B',
        'kib_c' => 'C',
        'kib_d' => 'D',
        'kib_e' => 'E',
        'ekstrakomptabel' => 'X',
    ];

    public function generateKodeBarang(string $kategoriKib): string
    {
        $letter = self::KIB_PREFIX_MAP[$kategoriKib] ?? 'B';
        $prefix = "INV-{$letter}-";

        $existing = SarprasBarang::query()
            ->where('kode_barang', 'like', "{$prefix}%")
            ->pluck('kode_barang');

        $maxSeq = 0;
        foreach ($existing as $code) {
            if (preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', (string) $code, $m)) {
                $maxSeq = max($maxSeq, (int) $m[1]);
            }
        }

        return $prefix.str_pad((string) ($maxSeq + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * Allocate sequential register numbers within (kode_barang, tahun_perolehan).
     *
     * @return array{0: int, 1: int} [register_awal, register_akhir]
     */
    public function allocateRegisterRange(string $kodeBarang, int $tahunPerolehan, int $qty): array
    {
        $safeQty = max(1, $qty);
        $maxRegister = (int) SarprasBarang::query()
            ->where('kode_barang', $kodeBarang)
            ->where('tahun_perolehan', $tahunPerolehan)
            ->max('register_akhir');

        $start = $maxRegister + 1;

        return [$start, $start + $safeQty - 1];
    }

    public function generateRuanganCode(string $namaRuangan, string $jenis = 'lainnya'): string
    {
        $prefix = match ($jenis) {
            'kelas' => 'KLS',
            'guru' => 'GRU',
            'kepsek' => 'KPS',
            'tu' => 'TU',
            'perpustakaan' => 'PRP',
            'lab' => 'LAB',
            'uks' => 'UKS',
            'ibadah' => 'IBD',
            'sanitasi' => 'SNT',
            'gudang' => 'GDG',
            default => 'RNG',
        };

        $slug = strtoupper(Str::of($namaRuangan)->replaceMatches('/[^A-Za-z0-9]+/', '-')->trim('-')->limit(14, '')->toString());
        $base = $slug !== '' ? "{$prefix}-{$slug}" : $prefix;
        $candidate = Str::limit($base, 36, '');

        $i = 1;
        while (SarprasRuangan::where('kode_ruangan', $candidate)->exists()) {
            $suffix = '-'.$i;
            $candidate = Str::limit($base, 36 - strlen($suffix), '').$suffix;
            $i++;
        }

        return $candidate;
    }

    public function guessKategoriKibFromRekening(?string $kodeRekening, string $namaBarang = ''): string
    {
        $kode = trim((string) $kodeRekening);
        if (str_starts_with($kode, '5.2.01')) {
            return 'kib_a';
        }
        if (str_starts_with($kode, '5.2.02')) {
            return 'kib_b';
        }
        if (str_starts_with($kode, '5.2.03')) {
            return 'kib_c';
        }
        if (str_starts_with($kode, '5.2.04')) {
            return 'kib_d';
        }
        if (str_starts_with($kode, '5.2.05')) {
            return 'kib_e';
        }
        if (str_starts_with($kode, '5.1.')) {
            return 'ekstrakomptabel';
        }

        $lower = strtolower($namaBarang);
        if (preg_match('/\b(buku|koleksi|ensiklopedia|kamus|peta|globe|kitab)\b/', $lower)) {
            return 'kib_e';
        }
        if (preg_match('/\b(tanah|lahan|sertifikat)\b/', $lower)) {
            return 'kib_a';
        }
        if (preg_match('/\b(gedung|bangunan|ruang|pagar|rehab|wc|jamban)\b/', $lower)) {
            return 'kib_c';
        }
        if (preg_match('/\b(jaringan|instalasi|saluran|drainase|irigasi|jalan)\b/', $lower)) {
            return 'kib_d';
        }

        return 'kib_b';
    }

    public function guessJenisRuangan(string $namaRuangan): string
    {
        $lower = strtolower($namaRuangan);
        if (preg_match('/\b(wc|jamban|toilet|kamar mandi|sanitasi)\b/', $lower)) {
            return 'sanitasi';
        }
        if (preg_match('/\b(kelas|rombel)\b/', $lower)) {
            return 'kelas';
        }
        if (preg_match('/\b(lab|laboratorium|komputer|ipa|bahasa)\b/', $lower)) {
            return 'lab';
        }
        if (preg_match('/\b(perpus|perpustakaan)\b/', $lower)) {
            return 'perpustakaan';
        }
        if (preg_match('/\b(kepsek|kepala sekolah|pimpinan)\b/', $lower)) {
            return 'kepsek';
        }
        if (preg_match('/\b(guru)\b/', $lower)) {
            return 'guru';
        }
        if (preg_match('/\b(tu|tata usaha|admin|operator)\b/', $lower)) {
            return 'tu';
        }
        if (preg_match('/\b(uks|kesehatan)\b/', $lower)) {
            return 'uks';
        }
        if (preg_match('/\b(ibadah|mushola|musala|masjid)\b/', $lower)) {
            return 'ibadah';
        }
        if (preg_match('/\b(gudang)\b/', $lower)) {
            return 'gudang';
        }

        return 'lainnya';
    }
}
