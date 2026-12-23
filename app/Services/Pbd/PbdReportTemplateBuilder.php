<?php

namespace App\Services\Pbd;

use App\Models\PbdPlan;

class PbdReportTemplateBuilder
{
    /**
     * Build complete structured sections_json deterministically from paired data.
     *
     * @param  array<string, mixed>  $paired
     * @return array<string, mixed>
     */
    public function buildAll(PbdPlan $plan, array $paired): array
    {
        return [
            'intro_analysis' => $this->buildIntroAnalysis($plan, $paired),
            'rkjm' => $this->buildRkjm($plan, $paired),
            'rkt_programs' => $this->buildRktPrograms($plan, $paired),
            'monev_closing' => $this->buildMonevClosing($plan, $paired),
        ];
    }

    /**
     * Build a single section cleanly.
     *
     * @param  array<string, mixed>  $paired
     * @return array<string, mixed>
     */
    public function buildSection(string $sectionKey, PbdPlan $plan, array $paired): array
    {
        return match ($sectionKey) {
            'intro_analysis' => $this->buildIntroAnalysis($plan, $paired),
            'rkjm' => $this->buildRkjm($plan, $paired),
            'rkt_programs' => $this->buildRktPrograms($plan, $paired),
            'monev_closing' => $this->buildMonevClosing($plan, $paired),
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $paired
     * @return array<string, mixed>
     */
    private function buildIntroAnalysis(PbdPlan $plan, array $paired): array
    {
        $school = $paired['school'];
        $rapor = $paired['rapor'];
        $tahunRapor = (int) $plan->tahun_rapor;
        $tahunPlan = (int) $plan->tahun_perencanaan;
        $namaSekolah = (string) $school['nama_sekolah'];
        $rkjmStart = $plan->report?->tahun_rkjm_mulai ?? $tahunPlan;
        $rkjmEnd = $plan->report?->tahun_rkjm_selesai ?? ($tahunPlan + 3);
        $dapodikTanggal = $school['downloaded_at'] ? " (diunduh {$school['downloaded_at']})" : '';
        $updateRapor = $plan->tanggal_update_rapor ? " ({$plan->tanggal_update_rapor})" : '';

        $mainIndicators = $rapor['main_indicators'] ?? [];
        $subMap = $rapor['sub_indicators_map'] ?? [];

        // Extract top highlights for background paragraph
        $baikList = [];
        $perluBenahiList = [];
        foreach ($mainIndicators as $ind) {
            $level = $ind['capaian_level'] ?? 'tidak_tersedia';
            $kode = $ind['kode_indikator'] ?? '';
            $nama = $ind['nama_indikator'] ?? '';
            $skor = $ind['skor_sekarang'] ?? '-';
            $perubahan = $ind['perubahan_skor_label'] ?? '';
            if ($level === 'baik' && count($baikList) < 3) {
                $baikList[] = "{$nama} ({$skor})";
            } elseif (in_array($level, ['belum_memadai', 'kurang'], true) && count($perluBenahiList) < 4) {
                $perluBenahiList[] = "{$nama} ({$skor})";
            } elseif (($ind['perubahan_arah'] ?? '') === 'turun' && count($perluBenahiList) < 4) {
                $perluBenahiList[] = "{$nama} ({$skor}"
                    .($perubahan !== '' ? ", {$perubahan}" : '').')';
            }
            unset($kode);
        }

        $kataPengantar = [
            "Puji syukur ke hadirat Tuhan Yang Maha Esa atas rahmat-Nya sehingga Laporan Perencanaan Berbasis Data (PBD) {$namaSekolah} dapat disusun. Dokumen ini merangkum hasil Rapor Pendidikan Tahun {$tahunRapor}{$updateRapor} dan profil satuan pendidikan{$dapodikTanggal} menjadi rencana perbaikan layanan yang terukur.",
            'Penyusunan mengikuti alur Identifikasi, Refleksi, dan Benahi. Hasilnya dituangkan ke dalam arah pengembangan empat tahun (RKJM), rencana kerja tahunan (RKTS/RKT), rancangan anggaran (RKAS), serta perangkat monitoring dan evaluasi. Dokumen bersifat dinamis dan dapat disesuaikan apabila jumlah murid, pagu dana, atau kondisi sekolah berubah.',
            'Terima kasih disampaikan kepada pendidik, komite sekolah, orang tua/wali, pengawas sekolah, dan Dinas Pendidikan yang mendukung peningkatan mutu layanan. Saran perbaikan sangat diharapkan demi kemajuan satuan pendidikan.',
        ];

        $sorotanBaik = $baikList !== []
            ? 'menunjukkan capaian positif pada '.implode(', ', $baikList).'.'
            : 'memberikan gambaran baseline mutu layanan pendidikan yang dapat dipertahankan dan ditingkatkan.';
        $sorotanKurang = $perluBenahiList !== []
            ? 'Di sisi lain, terdapat aspek yang memerlukan perhatian prioritas, terutama '.implode(', ', $perluBenahiList).'.'
            : 'Di sisi lain, penguatan berkelanjutan tetap diperlukan pada indikator berkategori Sedang agar naik ke kategori Baik.';

        $latarBelakang = [
            'Mutu pendidikan ditentukan oleh mutu layanan yang benar-benar dirasakan murid setiap hari: kualitas pembelajaran, rasa aman, penghargaan terhadap keberagaman, serta ketersediaan sumber daya yang dikelola dengan baik. Agar perbaikan tidak didasarkan pada kebiasaan atau perkiraan, satuan pendidikan perlu merencanakan programnya berdasarkan data yang dapat dipertanggungjawabkan.',
            'Rapor Pendidikan menyajikan hasil Asesmen Nasional, Survei Lingkungan Belajar, dan sumber data lain dalam indikator yang dapat dibandingkan. Perencanaan Berbasis Data (PBD) memanfaatkan data tersebut melalui tiga langkah: Identifikasi (memahami kondisi), Refleksi (menemukan akar masalah dan menetapkan prioritas), dan Benahi (merencanakan, menganggarkan, melaksanakan, serta mengevaluasi perbaikan).',
            "Rapor Pendidikan {$tahunRapor} {$namaSekolah} {$sorotanBaik} {$sorotanKurang} Laporan ini disusun untuk mempertahankan capaian yang sudah baik sekaligus menangani kelemahan secara terukur pada periode {$rkjmStart}–{$rkjmEnd}.",
        ];

        $dasarHukum = [
            'Undang-Undang Nomor 20 Tahun 2003 tentang Sistem Pendidikan Nasional.',
            'Peraturan Pemerintah Nomor 57 Tahun 2021 tentang Standar Nasional Pendidikan, sebagaimana diubah dengan Peraturan Pemerintah Nomor 4 Tahun 2022.',
            'Peraturan Pemerintah Nomor 17 Tahun 2010 tentang Pengelolaan dan Penyelenggaraan Pendidikan beserta perubahannya.',
            'Peraturan Menteri Pendidikan, Kebudayaan, Riset, dan Teknologi Nomor 9 Tahun 2022 tentang Evaluasi Sistem Pendidikan.',
            'Peraturan Menteri Pendidikan, Kebudayaan, Riset, dan Teknologi Nomor 47 Tahun 2023 tentang Standar Pengelolaan.',
            'Peraturan Menteri Pendidikan Dasar dan Menengah tentang Standar Proses yang berlaku.',
            'Peraturan Menteri Pendidikan Dasar dan Menengah tentang Budaya Sekolah Aman dan Nyaman.',
            'Peraturan Menteri Pendidikan Dasar dan Menengah tentang Petunjuk Teknis Pengelolaan Dana BOSP yang berlaku.',
            'Peraturan Menteri Pendidikan dan Kebudayaan Nomor 75 Tahun 2016 tentang Komite Sekolah.',
        ];

        $tujuanPbd = [
            "Memetakan kondisi layanan pendidikan berdasarkan Rapor Pendidikan {$tahunRapor} dan profil satuan pendidikan.",
            'Menemukan akar masalah dan menetapkan prioritas perbaikan secara bersama.',
            "Menyusun RKJM {$rkjmStart}–{$rkjmEnd}, RKTS/RKT {$tahunPlan}, dan rancangan RKAS yang selaras dengan prioritas.",
            'Menjadi acuan pelaksanaan, monitoring, evaluasi, dan pelaporan kepada pemangku kepentingan.',
        ];

        $manfaatPbd = [
            'Bagi murid: memperoleh pembelajaran yang lebih bermakna dan lingkungan yang aman serta inklusif.',
            'Bagi pendidik: memiliki fokus pengembangan kompetensi dan kolaborasi refleksi yang jelas.',
            'Bagi kepala sekolah: memiliki dasar pengambilan keputusan dan penggunaan anggaran yang akuntabel.',
            'Bagi komite, orang tua, dan dinas: memiliki bahan dukungan serta pengawasan yang transparan.',
        ];

        // Build per-indicator narrative analyses
        $indicatorAnalyses = [];
        foreach ($mainIndicators as $ind) {
            $kode = (string) ($ind['kode_indikator'] ?? '-');
            $nama = (string) ($ind['nama_indikator'] ?? '-');
            $capaian = (string) ($ind['capaian_label'] ?? 'Tidak tersedia');
            $skor = (string) ($ind['skor_sekarang'] ?? '-');
            $perubahan = (string) ($ind['perubahan_skor_label'] ?? 'Tidak dapat dibandingkan');
            $kab = (string) ($ind['peringkat_kab_kota'] ?? '-');
            $nas = (string) ($ind['peringkat_nasional'] ?? '-');

            if (($ind['capaian_level'] ?? '') === 'tidak_tersedia') {
                continue;
            }

            $subs = $subMap[$kode] ?? [];
            $weakSub = null;
            foreach ($subs as $sub) {
                if ($sub['skor_sekarang_numeric'] === null) {
                    continue;
                }
                if ($weakSub === null || (float) $sub['skor_sekarang_numeric'] < (float) $weakSub['skor_sekarang_numeric']) {
                    $weakSub = $sub;
                }
            }

            $weakNote = $weakSub
                ? " Subindikator yang paling perlu penguatan adalah {$weakSub['nama_indikator']} ({$weakSub['skor_sekarang']})."
                : '';

            $arah = [];
            if ($weakSub) {
                $arah[] = "Memfokuskan program penguatan pada aspek {$weakSub['nama_indikator']} melalui kolaborasi guru dan pendampingan terukur.";
            }
            $arah[] = 'Melakukan refleksi berkala di komunitas belajar sekolah berbasis bukti hasil belajar atau survei warga sekolah.';
            $arah[] = 'Mendokumentasikan praktik baik dan mengevaluasi progres setiap semester.';

            $posisi = ($kab !== '-' || $nas !== '-')
                ? "Posisi relatif: kabupaten/kota {$kab}; nasional {$nas}."
                : '';

            $indicatorAnalyses[] = [
                'kode' => $kode,
                'nama' => $nama,
                'identifikasi' => "Capaian {$nama} ({$kode}) berada pada kategori {$capaian} dengan skor {$skor} ({$perubahan}).{$weakNote}",
                'refleksi' => ($ind['capaian_level'] ?? '') === 'baik'
                    ? 'Capaian baik ini menjadi modal penting untuk dipertahankan dan direplikasikan pada aspek lain melalui penguatan rutinitas dan komunitas belajar.'
                    : 'Akar persoalan perlu ditindaklanjuti melalui penguatan kompetensi pendidik, pembiasaan budaya sekolah positif, serta dukungan sarana yang relevan.',
                'arah_benahi' => $arah,
                'posisi_relatif' => $posisi,
            ];
        }

        // Priority table
        $priorityTable = [];
        $urutan = 1;
        foreach ($rapor['priority_indicators'] ?? [] as $p) {
            $reason = trim((string) ($p['akar_masalah'] ?? ''));
            $perub = trim((string) ($p['perubahan_skor_label'] ?? ''));
            $alasanUtama = "Capaian {$p['capaian_label']} (skor {$p['skor']}"
                .($perub !== '' && $perub !== '-' ? ", {$perub}" : '')
                .')'
                .($reason !== '' && $reason !== '-' ? "; akar utama: {$reason}" : '');

            $priorityTable[] = [
                'urutan' => (string) $urutan++,
                'prioritas' => "{$p['nama']} ({$p['kode']})",
                'alasan_utama' => $alasanUtama,
            ];
        }

        if ($priorityTable === []) {
            foreach (array_slice($mainIndicators, 0, 5) as $ind) {
                $priorityTable[] = [
                    'urutan' => (string) $urutan++,
                    'prioritas' => "{$ind['nama_indikator']} ({$ind['kode_indikator']})",
                    'alasan_utama' => "Capaian {$ind['capaian_label']} (skor {$ind['skor_sekarang']})",
                ];
            }
        }

        return [
            'kata_pengantar' => $kataPengantar,
            'latar_belakang' => $latarBelakang,
            'dasar_hukum' => $dasarHukum,
            'tujuan_pbd' => $tujuanPbd,
            'manfaat_pbd' => $manfaatPbd,
            'catatan_validasi_dapodik' => array_values($school['validation_notes'] ?? []),
            'indicator_analyses' => $indicatorAnalyses,
            'priority_table' => $priorityTable,
        ];
    }

    /**
     * @param  array<string, mixed>  $paired
     * @return array<string, mixed>
     */
    private function buildRkjm(PbdPlan $plan, array $paired): array
    {
        $school = $paired['school'];
        $rapor = $paired['rapor'];
        $rkas = $paired['rkas_summary'];
        $ptkTotal = count($school['ptk'] ?? []);
        $muridTotal = (int) ($school['peserta_didik']['jenis_kelamin']['total'] ?? 0);
        $s1Plus = (int) ($school['ptk_summary']['kualifikasi_s1_plus'] ?? 0);
        $brokenCount = (int) ($school['sarana_summary']['total_tidak_laik'] ?? 0);

        $kekuatan = [];
        if ($ptkTotal > 0) {
            $kekuatan[] = $s1Plus > 0
                ? "{$s1Plus} dari {$ptkTotal} PTK berkualifikasi akademik minimal S1/D4"
                : "Didukung oleh {$ptkTotal} pendidik dan tenaga kependidikan aktif";
        }
        $kekuatan[] = 'Rombongan belajar dan sarana dasar pembelajaran telah tersedia';
        foreach (($rapor['main_indicators'] ?? []) as $ind) {
            if (($ind['capaian_level'] ?? '') === 'baik' && count($kekuatan) < 5) {
                $kekuatan[] = "{$ind['nama_indikator']} berkategori Baik ({$ind['skor_sekarang']})";
            }
        }

        $kelemahan = [];
        foreach (($rapor['main_indicators'] ?? []) as $ind) {
            if (in_array($ind['capaian_level'] ?? '', ['belum_memadai', 'kurang'], true) && count($kelemahan) < 4) {
                $kelemahan[] = "{$ind['nama_indikator']} masih berkategori {$ind['capaian_label']} ({$ind['skor_sekarang']})";
            }
        }
        if ($brokenCount > 0) {
            $kelemahan[] = "Terdapat {$brokenCount} unit sarana tercatat tidak laik pakai di Dapodik";
        }
        foreach (array_slice($school['validation_notes'] ?? [], 0, 2) as $note) {
            if (count($kelemahan) < 6) {
                $kelemahan[] = mb_substr((string) $note, 0, 110);
            }
        }
        if ($kelemahan === []) {
            $kelemahan[] = 'Sebagian indikator mutu masih berada pada kategori Sedang dan perlu peningkatan bertahap';
        }

        $peluang = [
            "Dukungan dana {$plan->sumber_dana_acuan} dan pelatihan daring melalui platform Kemendikdasmen",
            'Kemitraan dengan puskesmas, komite sekolah, orang tua, dan pemangku kepentingan daerah',
            'Komunitas belajar gugus/MGMP untuk pengembangan kompetensi pendidik',
            'Pemanfaatan teknologi informasi dalam perencanaan, pembelajaran, dan pelaporan',
        ];

        $ancaman = [
            'Risiko bencana alam, keselamatan lingkungan, dan dampak perubahan iklim',
            'Paparan perundungan, konten digital negatif, serta perilaku tidak sehat pada remaja',
            'Keterbatasan ruang anggaran apabila terjadi perubahan pagu atau jumlah murid',
            'Fluktuasi harga barang/jasa daerah yang memengaruhi perencanaan biaya',
        ];

        $strategiSwot = [
            ['label' => 'Kekuatan–Peluang (SO)', 'arah' => 'Memanfaatkan pendidik aktif dan pelatihan daring/MGMP untuk penguatan literasi, numerasi, dan kualitas pembelajaran.'],
            ['label' => 'Kelemahan–Peluang (WO)', 'arah' => 'Menggandeng puskesmas, pengawas, dan komite untuk memperkuat iklim keamanan, sanitasi, dan ketertiban data Dapodik.'],
            ['label' => 'Kekuatan–Ancaman (ST)', 'arah' => 'Mengoptimalkan sarana pembelajaran dan kepemimpinan sekolah untuk program kesiapsiagaan bencana serta pencegahan kekerasan.'],
            ['label' => 'Kelemahan–Ancaman (WT)', 'arah' => 'Menetapkan prosedur tertulis, skala prioritas anggaran ketat, serta pemantauan berkala terhadap sarana dan mutu layanan.'],
        ];

        // 4-year targets from numeric main indicators
        $sasaran = [];
        foreach (($rapor['main_indicators'] ?? []) as $ind) {
            if ($ind['skor_sekarang_numeric'] === null) {
                continue;
            }
            $base = (float) $ind['skor_sekarang_numeric'];
            $isPct = str_contains((string) ($ind['skor_sekarang'] ?? ''), '%');
            $isSmallScale = $ind['kode_indikator'] === 'D.19' && $base <= 10;
            $maxVal = $isSmallScale ? 10.0 : 100.0;
            $step = $isSmallScale ? 0.5 : 3.0;

            $fmt = static fn (float $v) => $isSmallScale
                ? number_format(min($maxVal, $v), 1, ',', '.')
                : number_format(min($maxVal, $v), 0, ',', '.').($isPct ? '%' : '');

            $sasaran[] = [
                'kode' => (string) ($ind['kode_indikator'] ?? '-'),
                'indikator' => (string) ($ind['nama_indikator'] ?? '-'),
                'baseline' => (string) ($ind['skor_sekarang'] ?? '-'),
                'y1' => $fmt($base + $step),
                'y2' => $fmt($base + $step * 2),
                'y3' => $fmt($base + $step * 3),
                'y4' => $fmt($base + $step * 4),
            ];
            if (count($sasaran) >= 14) {
                break;
            }
        }

        $petaJalan = [
            ['bidang' => 'Keamanan & Iklim', 'y1' => 'Kanal lapor, SOP, sosialisasi', 'y2' => 'Penguatan agen perubahan murid', 'y3' => 'Evaluasi kebijakan berkala', 'y4' => 'Budaya sekolah aman mapan'],
            ['bidang' => 'Pembelajaran', 'y1' => 'Kesepakatan kelas & observasi', 'y2' => 'Pembelajaran terdiferensiasi', 'y3' => 'Asesmen holistik terintegrasi', 'y4' => 'Praktik baik terdokumentasi'],
            ['bidang' => 'Literasi & Numerasi', 'y1' => 'Diagnostik & klinik belajar', 'y2' => 'Integrasi lintas mata pelajaran', 'y3' => 'Projek kontekstual berbasis data', 'y4' => 'Konsolidasi capaian unggul'],
            ['bidang' => 'Karakter & Kebinekaan', 'y1' => 'Pembiasaan 7 Kebiasaan & toleransi', 'y2' => 'Kolaborasi orang tua & masyarakat', 'y3' => 'Kepemimpinan murid aktif', 'y4' => 'Evaluasi profil lulusan'],
            ['bidang' => 'SDM & PTK', 'y1' => 'Penguatan komunitas belajar', 'y2' => 'Pelatihan terarah sesuai rapor', 'y3' => 'Mentor sejawat internal', 'y4' => 'Berbagi praktik baik antarsekolah'],
            ['bidang' => 'Sarana & Digitalisasi', 'y1' => 'Perbaikan prioritas, K3 & data', 'y2' => 'Penguatan TIK & konektivitas', 'y3' => 'Pengayaan lab & perpustakaan', 'y4' => 'Pemeliharaan berkelanjutan'],
        ];

        $honorLimit = ! empty($school['is_swasta']) ? '40% (swasta)' : '20% (negeri)';
        $arahAnggaran = 'Pendanaan bersumber terutama dari '.$plan->sumber_dana_acuan
            .', dilengkapi dukungan lain yang sah dan tidak mengikat. Total rancangan anggaran tahun berjalan sebesar Rp '
            .number_format((float) $rkas['grand_total'], 0, ',', '.')
            .($muridTotal > 0 ? " untuk melayani {$muridTotal} peserta didik." : '.')
            ." Setiap tahun komposisi belanja ditinjau dengan menjaga minimal 10% untuk penyediaan buku, pemeliharaan sarana dan prasarana maksimal 20%, serta pembayaran honor non-ASN maksimal {$honorLimit} sesuai petunjuk teknis yang berlaku.";

        return [
            'visi' => 'Terwujudnya peserta didik yang beriman, cakap literasi dan numerasi, bernalar kritis, serta saling menghargai dalam lingkungan sekolah yang aman, nyaman, dan inklusif.',
            'misi' => [
                'Menyelenggarakan pembelajaran yang berpusat pada murid dengan penguatan literasi dan numerasi.',
                'Membangun budaya sekolah yang aman, nyaman, inklusif, dan bebas dari kekerasan.',
                'Menumbuhkan keimanan, kebiasaan baik, penalaran kritis, dan kepedulian terhadap lingkungan.',
                'Meningkatkan kompetensi pendidik dan tenaga kependidikan melalui refleksi serta komunitas belajar.',
                'Mengelola sumber daya dan anggaran sekolah secara partisipatif, transparan, dan akuntabel.',
            ],
            'tujuan_empat_tahun' => [
                'Meningkatkan proporsi murid yang mencapai kompetensi minimum literasi dan numerasi.',
                'Menjamin setiap murid merasa terlindungi dan memiliki kanal pelaporan yang aman dan dipercaya.',
                'Meningkatkan kualitas pembelajaran terutama manajemen kelas dan pemanfaatan asesmen formatif.',
                'Memperkuat karakter, iklim kebinekaan, kesetaraan gender, dan kesiapsiagaan bencana.',
                'Meningkatkan partisipasi aktif orang tua, murid, dan komite dalam pengelolaan sekolah.',
            ],
            'swot' => [
                'kekuatan' => $kekuatan,
                'kelemahan' => $kelemahan,
                'peluang' => $peluang,
                'ancaman' => $ancaman,
            ],
            'strategi_swot' => $strategiSwot,
            'sasaran_empat_tahun' => $sasaran,
            'peta_jalan' => $petaJalan,
            'arah_anggaran' => $arahAnggaran,
        ];
    }

    /**
     * @param  array<string, mixed>  $paired
     * @return array<string, mixed>
     */
    private function buildRktPrograms(PbdPlan $plan, array $paired): array
    {
        $timMonev = $paired['tim_monev_default'] ?? [];
        $defaultPj = fn (string $namaProg): string => $this->suggestPenanggungJawab($namaProg, $timMonev);

        $programs = [];
        foreach ($paired['programs'] ?? [] as $prog) {
            $butuhBiaya = (bool) ($prog['butuh_biaya'] ?? false);
            $namaProg = (string) ($prog['nama'] ?? 'Program Kegiatan');
            $pj = $defaultPj($namaProg);
            $penjelasan = trim((string) ($prog['penjelasan_implementasi'] ?? ''));

            $tahapan = [
                ['langkah' => 'Perencanaan kegiatan, penyusunan jadwal, dan penetapan tim pelaksana', 'bukti' => 'Rencana / SK / Undangan'],
                ['langkah' => 'Pelaksanaan inti program sesuai sasaran dan jadwal yang ditetapkan', 'bukti' => 'Daftar hadir / dokumen'],
                ['langkah' => 'Pendampingan, pemantauan mutu, dan pencatatan tindak lanjut', 'bukti' => 'Foto / catatan kegiatan'],
                ['langkah' => 'Evaluasi ketercapaian indikator dan pelaporan pertanggungjawaban', 'bukti' => 'Laporan evaluasi'],
            ];

            $programs[] = [
                'kode' => (string) $prog['kode'],
                'rkjp_item_id' => $prog['rkjp_item_id'],
                'nama_program' => $namaProg,
                'dasar_masalah' => (string) ($prog['akar_masalah'] ?: $prog['identifikasi']),
                'tujuan' => $penjelasan !== '' ? $penjelasan : "Meningkatkan capaian mutu layanan melalui {$namaProg}.",
                'sasaran' => 'Seluruh warga sekolah sesuai fokus program',
                'waktu' => (string) ($prog['waktu_label'] ?: "Tahun {$plan->tahun_perencanaan}"),
                'penanggung_jawab' => $pj,
                'indikator_keberhasilan' => 'Kegiatan terlaksana sesuai rencana dan terdokumentasi',
                'sumber_dana' => $butuhBiaya ? $plan->sumber_dana_acuan : 'Non-anggaran',
                'tahapan' => $tahapan,
                'risiko_antisipasi' => 'Jadwal berbenturan diatasi dengan penjadwalan ulang pada bulan yang sama atau berikutnya; keterbatasan sumber daya diatasi melalui optimalisasi tim internal dan kemitraan.',
            ];
        }

        return [
            'prinsip_penyusunan' => "RKTS/RKT {$plan->tahun_perencanaan} menjabarkan RKJM ke dalam program kerja tahunan yang terukur. Kegiatan mencakup aspek pembelajaran, pengembangan profesional PTK, serta pengelolaan sumber daya. Kegiatan berbiaya disinkronkan langsung dengan Lembar Kerja Rancangan ARKAS untuk diinput ke aplikasi desktop ARKAS.",
            'programs' => $programs,
        ];
    }

    /**
     * @param  array<string, mixed>  $paired
     * @return array<string, mixed>
     */
    private function buildMonevClosing(PbdPlan $plan, array $paired): array
    {
        $tahun = (int) $plan->tahun_perencanaan;
        $rapor = $paired['rapor'];
        $rkas = $paired['rkas_summary'];
        $programs = $paired['programs'] ?? [];
        $school = $paired['school'];

        $progCount = count($programs);
        $grandTotalFormatted = 'Rp '.number_format((float) $rkas['grand_total'], 0, ',', '.');
        $priorityNames = array_map(
            static fn (array $p) => "{$p['nama']} ({$p['kode']})",
            array_slice($rapor['priority_indicators'] ?? [], 0, 3)
        );

        $kesimpulan = [
            "Analisis Rapor Pendidikan {$plan->tahun_rapor} memetakan {$rapor['counts']['total']} indikator: {$rapor['counts']['baik']} Baik, {$rapor['counts']['sedang']} Sedang, {$rapor['counts']['kurang']} Kurang, dan {$rapor['counts']['belum_memadai']} Belum Memadai.",
            $priorityNames !== []
                ? 'Prioritas utama pembenahan difokuskan pada '.implode(', ', $priorityNames).'.'
                : 'Prioritas utama pembenahan diarahkan pada peningkatan mutu pembelajaran, literasi, numerasi, dan iklim keamanan.',
            "RKTS/RKT {$tahun} memuat {$progCount} program kegiatan yang terhubung langsung ke Rancangan RKAS dengan total anggaran {$grandTotalFormatted}.",
            'Seluruh komponen belanja telah diuji terhadap batas ketentuan pengelolaan Dana BOSP untuk memastikan kepatuhan dan akuntabilitas.',
            'Keberhasilan pelaksanaan membutuhkan kolaborasi konsisten antara kepala sekolah, pendidik, bendahara, komite, orang tua, dan Dinas Pendidikan.',
        ];

        $rekomendasi = [
            'Menjalankan program non-anggaran dan kebijakan perlindungan murid sejak awal tahun ajaran tanpa menunggu pencairan dana.',
            'Melaksanakan rapat refleksi PBD secara partisipatif untuk memvalidasi akar masalah dan menyepakati target capaian tahunan.',
        ];
        if (! empty($school['validation_notes'])) {
            $rekomendasi[] = 'Memutakhirkan dan memverifikasi ketidaksesuaian data Dapodik (rombongan belajar, sarana/sanitasi, atau akses internet) sebelum periode cut-off.';
        } else {
            $rekomendasi[] = 'Menjaga konsistensi dan pemutakhiran data Dapodik secara berkala setiap semester.';
        }
        $rekomendasi[] = 'Menyesuaikan Rancangan RKAS apabila terdapat pembaruan pagu resmi, jumlah peserta didik, atau standar harga satuan daerah.';

        return [
            'monev_tujuan' => 'Monitoring memastikan seluruh kegiatan berjalan sesuai jadwal dan anggaran; evaluasi menilai apakah kegiatan mampu memperbaiki akar masalah mutu; aktualisasi mendokumentasikan bukti pelaksanaan secara transparan dan akuntabel.',
            'monev_mekanisme' => [
                'Monitoring bulanan: tim PBD memeriksa kemajuan pelaksanaan kegiatan dan realisasi anggaran.',
                'Evaluasi triwulanan: meninjau hasil asesmen internal, observasi kelas, serta umpan balik murid dan guru.',
                'Evaluasi semester: rapat tinjauan bersama komite sekolah dan pengawas pembina.',
                'Evaluasi tahunan: membandingkan capaian terhadap Rapor Pendidikan terbaru untuk menyusun revisi rencana tahun berikutnya.',
            ],
            'tim_monev' => $paired['tim_monev_default'] ?? [],
            'jadwal_monev' => [
                ['waktu' => "Januari {$tahun}", 'agenda' => 'Sosialisasi rencana dan baseline internal', 'keluaran' => 'Berita acara & SK tim'],
                ['waktu' => "Maret {$tahun}", 'agenda' => 'Evaluasi Triwulan I', 'keluaran' => 'Catatan tindak lanjut'],
                ['waktu' => "Juni {$tahun}", 'agenda' => 'Evaluasi Semester I', 'keluaran' => 'Laporan tengah tahun'],
                ['waktu' => "September {$tahun}", 'agenda' => 'Evaluasi Triwulan III', 'keluaran' => 'Penyesuaian kegiatan'],
                ['waktu' => "Desember {$tahun}", 'agenda' => 'Evaluasi Tahunan & Refleksi PBD', 'keluaran' => 'Laporan akhir & bahan tahun berikutnya'],
            ],
            'manajemen_risiko' => [
                ['risiko' => 'Penyaluran dana terlambat', 'dampak' => 'Kegiatan berbiaya tertunda', 'mitigasi' => 'Dahulukan kegiatan non-anggaran dan jadwalkan ulang di ARKAS', 'pemilik' => 'Bendahara BOS'],
                ['risiko' => 'Guru merangkap banyak tugas tambahan', 'dampak' => 'Pelaksanaan tidak konsisten', 'mitigasi' => 'Bagi peran proporsional dan integrasikan agenda rapat', 'pemilik' => 'Kepala Sekolah'],
                ['risiko' => 'Partisipasi orang tua/komite rendah', 'dampak' => 'Dukungan program lemah', 'mitigasi' => 'Jadwal fleksibel dan komunikasi personal lebih awal', 'pemilik' => 'Wali Kelas & Komite'],
                ['risiko' => 'Keterbatasan akses internet/perangkat TIK', 'dampak' => 'Pelatihan daring terhambat', 'mitigasi' => 'Unduh materi luring dan optimalkan komunitas belajar tatap muka', 'pemilik' => 'Koordinator Kurikulum'],
                ['risiko' => 'Perubahan harga satuan barang/jasa', 'dampak' => 'Selisih pagu kegiatan', 'mitigasi' => 'Lakukan pergeseran/perubahan RKAS sesuai ketentuan juknis', 'pemilik' => 'Bendahara BOS'],
            ],
            'kesimpulan' => $kesimpulan,
            'rekomendasi' => $rekomendasi,
            'penutup' => 'Perbaikan mutu pendidikan merupakan kerja bersama yang berkelanjutan. Dengan data sebagai dasar, refleksi yang jujur, dan pelaksanaan yang konsisten, satuan pendidikan diharapkan terus berkembang menjadi tempat belajar yang aman, nyaman, inklusif, dan bermutu bagi seluruh peserta didik.',
        ];
    }

    /**
     * @param  array<int, array{peran: string, nama: string, tugas: string}>  $timMonev
     */
    private function suggestPenanggungJawab(string $namaProgram, array $timMonev): string
    {
        $lower = strtolower($namaProgram);
        if (str_contains($lower, 'sarana') || str_contains($lower, 'prasarana') || str_contains($lower, 'jamban') || str_contains($lower, 'bencana')) {
            return 'Wakil Kepala Sekolah Sarpras / Sarana Prasarana';
        }
        if (str_contains($lower, 'keamanan') || str_contains($lower, 'perundungan') || str_contains($lower, 'rokok') || str_contains($lower, 'ekstrakurikuler') || str_contains($lower, 'gender') || str_contains($lower, 'kebinekaan')) {
            return 'Wakil Kepala Sekolah Kesiswaan';
        }
        if (str_contains($lower, 'anggaran') || str_contains($lower, 'daya') || str_contains($lower, 'listrik') || str_contains($lower, 'internet') || str_contains($lower, 'siplah') || str_contains($lower, 'arkas')) {
            return 'Bendahara BOS';
        }
        if (str_contains($lower, 'literasi') || str_contains($lower, 'perpustakaan') || str_contains($lower, 'buku')) {
            return 'Kepala Perpustakaan / Guru Bahasa';
        }
        if (str_contains($lower, 'numerasi') || str_contains($lower, 'pembelajaran') || str_contains($lower, 'kelas') || str_contains($lower, 'kurikulum')) {
            return 'Wakil Kepala Sekolah Kurikulum';
        }
        unset($timMonev);

        return 'Kepala Sekolah';
    }
}
