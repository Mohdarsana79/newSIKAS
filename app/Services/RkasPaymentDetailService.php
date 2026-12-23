<?php

namespace App\Services;

use App\Config\VariantConfig;
use Illuminate\Support\Collection;

class RkasPaymentDetailService
{
    /** @var array<int, string> */
    public const TAHAP_1_MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni'];

    /** @var array<int, string> */
    public const TAHAP_2_MONTHS = ['Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public const UNASSIGNED_KEY = '__unassigned__';

    public const UNASSIGNED_LABEL = 'Belum Diisi / Tanpa Rekening';

    /** @var array<int, string> */
    private const RECIPIENT_TEXT_FIELDS = [
        'raw_rekening',
        'raw_nama',
        'raw_bank',
        'raw_jabatan',
        'status_penerima',
        'golongan',
    ];

    /**
     * Bangun dataset agregasi Detail Pembayaran berdasarkan rekening dan nama penerima.
     *
     * @return array<string, mixed>
     */
    public function build(
        string $variant,
        int|string $penganggaranId,
        bool $isPerubahan = false,
        ?int $requestedTahap = null,
        ?string $requestedBulan = null,
        bool $includeUnassigned = true,
        ?string $bankFilter = null,
        ?string $searchFilter = null,
        bool $useArkasUraian = false,
    ): array {
        $penganggaranClass = VariantConfig::getModelClass('penganggaran', $variant);
        $itemClass = VariantConfig::getModelClass($isPerubahan ? 'rkas_perubahan' : 'rkas', $variant);
        $fk = VariantConfig::penganggaranFk($variant);

        if ($itemClass === null) {
            abort(404);
        }

        $penganggaran = $penganggaranClass::with('sekolah')->findOrFail($penganggaranId);
        $penganggaran->setAttribute('sumber_dana', VariantConfig::title($variant));

        [$tahap, $allowedTahaps] = $this->resolveTahapRules($variant, $isPerubahan, $requestedTahap);
        $tahapMonths = $tahap === 1 ? self::TAHAP_1_MONTHS : self::TAHAP_2_MONTHS;
        $bulan = ($requestedBulan !== null && in_array($requestedBulan, $tahapMonths, true))
            ? $requestedBulan
            : 'Semua';
        $activeMonths = $bulan === 'Semua' ? $tahapMonths : [$bulan];

        $rawItems = $itemClass::with(['kodeKegiatan', 'rekeningBelanja'])
            ->where($fk, $penganggaran->id)
            ->whereIn('bulan', $tahapMonths)
            ->orderBy('id')
            ->get();

        $murniItems = collect();
        if ($isPerubahan) {
            $murniClass = VariantConfig::getModelClass('rkas', $variant);
            if ($murniClass !== null) {
                $murniItems = $murniClass::with(['kodeKegiatan', 'rekeningBelanja'])
                    ->where($fk, $penganggaran->id)
                    ->orderBy('id')
                    ->get();
            }
        }

        $normalizedBankFilter = $this->cleanText($bankFilter);
        if (strcasecmp($normalizedBankFilter, 'Semua') === 0) {
            $normalizedBankFilter = '';
        }
        $normalizedSearch = mb_strtolower($this->cleanText($searchFilter));

        $fallbackIndexes = $this->buildFallbackIndexes($rawItems, $murniItems, $tahapMonths);
        $preparedRows = $this->prepareRows($rawItems, $useArkasUraian, $fallbackIndexes);

        // Daftar bank diambil dari periode aktif sebelum filter bank/search diterapkan
        $availableBanks = $this->extractAvailableBanks($preparedRows, $activeMonths);

        // Agregasi per grup penerima terlebih dahulu agar semantik filter grup di Web UI dan export PDF/Excel identik
        $activePeriodRows = $preparedRows->filter(
            fn (array $row): bool => in_array($row['bulan'], $activeMonths, true)
        );
        $allActiveRecipients = $this->aggregateRecipients($activePeriodRows, $tahapMonths);
        $recipients = $this->filterRecipients(
            $allActiveRecipients,
            $includeUnassigned,
            $normalizedBankFilter,
            $normalizedSearch,
        );
        $summary = $this->buildSummary($recipients);

        $tahapRecipients = $this->aggregateRecipients($preparedRows, $tahapMonths);
        $filteredTrendRecipients = $this->filterRecipients(
            $tahapRecipients,
            $includeUnassigned,
            $normalizedBankFilter,
            $normalizedSearch,
        );
        $monthlyTrend = $this->buildMonthlyTrend($filteredTrendRecipients, $tahapMonths);
        $trendEntries = $this->buildTrendEntries($filteredTrendRecipients, $tahapMonths);

        return [
            'anggaran' => $penganggaran->toArray(),
            'recipients' => $recipients,
            'summary' => $summary,
            'monthly_trend' => $monthlyTrend,
            'trend_entries' => $trendEntries,
            'banks' => $availableBanks,
            'filters' => [
                'tahap' => $tahap,
                'bulan' => $bulan,
                'allowed_tahaps' => $allowedTahaps,
                'tahap_months' => $tahapMonths,
                'is_perubahan' => $isPerubahan,
                'is_silpa' => $this->isSilpaVariant($variant),
                'include_unassigned' => $includeUnassigned,
                'bank' => $normalizedBankFilter !== '' ? $normalizedBankFilter : 'Semua',
                'search' => $this->cleanText($searchFilter),
            ],
        ];
    }

    /**
     * Aturan penguncian tahap mengikuti perilaku TabRincianPencairan.
     *
     * @return array{0: int, 1: array<int, int>}
     */
    private function resolveTahapRules(string $variant, bool $isPerubahan, ?int $requestedTahap): array
    {
        if ($isPerubahan) {
            return [2, [2]];
        }

        if ($this->isSilpaVariant($variant)) {
            $tahap = in_array($requestedTahap, [1, 2], true) ? $requestedTahap : 1;

            return [$tahap, [1, 2]];
        }

        return [1, [1]];
    }

    private function isSilpaVariant(string $variant): bool
    {
        return in_array($variant, [VariantConfig::SILPA, VariantConfig::KINERJA_SILPA], true);
    }

    /**
     * Bangun indeks fallback penerima dari tabel aktif (gabungan/bulan lain) serta tabel RKAS Murni
     * untuk menjaga paritas tampilan saat RKAS Perubahan disalin dari RKAS Awal.
     *
     * @param  Collection<int, mixed>  $sameTableItems
     * @param  Collection<int, mixed>  $murniItems
     * @param  array<int, string>  $tahapMonths
     * @return array<string, array<string, array<string, mixed>>>
     */
    private function buildFallbackIndexes(Collection $sameTableItems, Collection $murniItems, array $tahapMonths): array
    {
        $indexes = [
            'same_gabungan' => [],
            'murni_gabungan' => [],
            'murni_exact_month' => [],
            'murni_exact_tahap' => [],
            'murni_exact_any' => [],
            'murni_loose_month' => [],
            'murni_loose_tahap' => [],
            'murni_loose_any' => [],
            'same_exact' => [],
            'same_loose' => [],
        ];

        $register = static function (string $bucket, ?string $key, array $meta) use (&$indexes): void {
            if ($key !== null && ! isset($indexes[$bucket][$key])) {
                $indexes[$bucket][$key] = $meta;
            }
        };

        foreach ($sameTableItems as $item) {
            $meta = $this->extractRecipientMetadata($item);
            if ($meta === null) {
                continue;
            }

            $keys = $this->makeLookupKeys($item);
            $register('same_gabungan', $keys['gabungan'], $meta);
            $register('same_exact', $keys['exact'], $meta);
            $register('same_loose', $keys['loose'], $meta);
        }

        foreach ($murniItems as $item) {
            $meta = $this->extractRecipientMetadata($item);
            if ($meta === null) {
                continue;
            }

            $keys = $this->makeLookupKeys($item);
            $inTahap = in_array((string) $item->bulan, $tahapMonths, true);

            $register('murni_gabungan', $keys['gabungan'], $meta);
            $register('murni_exact_month', $keys['exact_month'], $meta);
            $register('murni_exact_any', $keys['exact'], $meta);
            $register('murni_loose_month', $keys['loose_month'], $meta);
            $register('murni_loose_any', $keys['loose'], $meta);

            if ($inTahap) {
                $register('murni_exact_tahap', $keys['exact'], $meta);
                $register('murni_loose_tahap', $keys['loose'], $meta);
            }
        }

        return $indexes;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extractRecipientMetadata(mixed $item): ?array
    {
        $rekening = $this->cleanText($item->nomor_rekening ?? null);
        $nama = $this->cleanText($item->nama_penerima ?? null);

        if ($rekening === '' && $nama === '') {
            return null;
        }

        return [
            'raw_rekening' => $rekening,
            'raw_nama' => $nama,
            'raw_bank' => $this->cleanText($item->bank ?? null),
            'raw_jabatan' => $this->cleanText($item->jabatan ?? null),
            'status_penerima' => $this->cleanText($item->status_penerima ?? null),
            'golongan' => $this->cleanText($item->golongan ?? null),
            'ada_npwp' => (bool) ($item->ada_npwp ?? false),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyRecipientMetadata(): array
    {
        return [
            'raw_rekening' => '',
            'raw_nama' => '',
            'raw_bank' => '',
            'raw_jabatan' => '',
            'status_penerima' => '',
            'golongan' => '',
            'ada_npwp' => false,
        ];
    }

    /**
     * @return array{gabungan: ?string, exact: string, exact_month: string, loose: string, loose_month: string}
     */
    private function makeLookupKeys(mixed $item): array
    {
        $kodeId = (string) ($item->kode_id ?? '0');
        $rekId = (string) ($item->kode_rekening_id ?? '0');
        $prefix = "{$kodeId}|{$rekId}";
        $normUraian = $this->normalizeLookupText((string) ($item->uraian ?? ''));
        $harga = (string) ((float) ($item->harga_satuan ?? 0));
        $bulan = (string) ($item->bulan ?? '');
        $normGabungan = $this->normalizeLookupText((string) ($item->uraian_gabungan ?? ''));

        return [
            'gabungan' => $normGabungan !== '' ? "{$rekId}|{$normGabungan}" : null,
            'exact' => "{$prefix}|{$normUraian}|{$harga}",
            'exact_month' => "{$prefix}|{$normUraian}|{$harga}|{$bulan}",
            'loose' => "{$prefix}|{$normUraian}",
            'loose_month' => "{$prefix}|{$normUraian}|{$bulan}",
        ];
    }

    /**
     * @param  array<string, array<string, array<string, mixed>>>  $indexes
     * @return array<string, mixed>
     */
    private function resolveRecipientMetadata(mixed $item, array $indexes): array
    {
        $own = $this->extractRecipientMetadata($item);
        $keys = $this->makeLookupKeys($item);

        $orderedCandidates = [
            $keys['gabungan'] !== null ? ($indexes['same_gabungan'][$keys['gabungan']] ?? null) : null,
            $indexes['murni_exact_month'][$keys['exact_month']] ?? null,
            $indexes['murni_exact_tahap'][$keys['exact']] ?? null,
            $indexes['murni_exact_any'][$keys['exact']] ?? null,
            $indexes['murni_loose_month'][$keys['loose_month']] ?? null,
            $indexes['murni_loose_tahap'][$keys['loose']] ?? null,
            $indexes['murni_loose_any'][$keys['loose']] ?? null,
            $keys['gabungan'] !== null ? ($indexes['murni_gabungan'][$keys['gabungan']] ?? null) : null,
            $indexes['same_exact'][$keys['exact']] ?? null,
            $indexes['same_loose'][$keys['loose']] ?? null,
        ];

        if ($own === null) {
            foreach ($orderedCandidates as $candidate) {
                if ($candidate !== null) {
                    return $candidate;
                }
            }

            return $this->emptyRecipientMetadata();
        }

        // Jika baris sudah memiliki nama ATAU rekening sendiri, hanya lengkapi atribut yang kosong
        // bila kandidat fallback merujuk orang/rekening yang identik agar tidak mencampur penerima berbeda.
        foreach ($orderedCandidates as $candidate) {
            if ($candidate === null || ! $this->isSameIdentity($own, $candidate)) {
                continue;
            }

            foreach (self::RECIPIENT_TEXT_FIELDS as $field) {
                if ($own[$field] === '' && $candidate[$field] !== '') {
                    $own[$field] = $candidate[$field];
                }
            }
            if (! $own['ada_npwp'] && $candidate['ada_npwp']) {
                $own['ada_npwp'] = true;
            }
            break;
        }

        return $own;
    }

    /**
     * @param  array<string, mixed>  $primary
     * @param  array<string, mixed>  $candidate
     */
    private function isSameIdentity(array $primary, array $candidate): bool
    {
        $pRek = $this->normalizeAccountNumber((string) $primary['raw_rekening']);
        $cRek = $this->normalizeAccountNumber((string) $candidate['raw_rekening']);
        $pNama = $this->normalizeLookupText((string) $primary['raw_nama']);
        $cNama = $this->normalizeLookupText((string) $candidate['raw_nama']);

        if ($pRek !== '' && $cRek !== '' && $pRek !== $cRek) {
            return false;
        }
        if ($pNama !== '' && $cNama !== '' && $pNama !== $cNama) {
            return false;
        }

        return ($pRek !== '' && $pRek === $cRek) || ($pNama !== '' && $pNama === $cNama);
    }

    /**
     * Normalisasi seluruh baris RKAS yang bernilai anggaran > 0.
     *
     * @param  Collection<int, mixed>  $rawItems
     * @param  array<string, array<string, array<string, mixed>>>  $fallbackIndexes
     * @return Collection<int, array<string, mixed>>
     */
    private function prepareRows(Collection $rawItems, bool $useArkasUraian, array $fallbackIndexes): Collection
    {
        return $rawItems
            ->map(function ($item) use ($useArkasUraian, $fallbackIndexes): ?array {
                $penghasilan = round((float) $item->jumlah * (float) $item->harga_satuan, 2);
                if ($penghasilan <= 0) {
                    return null;
                }

                // Nominal bruto & pajak selalu berasal strictly dari baris tabel aktif (bukan Murni)
                $ppn = round((float) ($item->pot_ppn ?? 0), 2);
                $pph23 = round((float) ($item->pot_pph23 ?? 0), 2);
                $pph21 = round((float) ($item->pot_pph21 ?? 0) + (float) ($item->pot_pph21_narasumber ?? 0), 2);
                $pajak = round($ppn + $pph23 + $pph21, 2);
                $diterima = round($penghasilan - $pajak, 2);

                $recipient = $this->resolveRecipientMetadata($item, $fallbackIndexes);
                $rawRek = $recipient['raw_rekening'];
                $rawNama = $recipient['raw_nama'];

                $isUnassigned = ($rawRek === '' && $rawNama === '');
                $groupKey = $isUnassigned
                    ? self::UNASSIGNED_KEY
                    : $this->makeRecipientKey($rawRek, $rawNama);

                $uraian = filled($item->uraian_gabungan)
                    ? trim((string) $item->uraian_gabungan)
                    : ($useArkasUraian && filled($item->uraian_arkas)
                        ? trim((string) $item->uraian_arkas)
                        : trim((string) ($item->uraian ?? '')));

                return [
                    'id' => (int) $item->id,
                    'bulan' => (string) $item->bulan,
                    'kode_rekening' => (string) (optional($item->rekeningBelanja)->kode_rekening ?? '-'),
                    'kode_kegiatan' => (string) (optional($item->kodeKegiatan)->kode ?? '-'),
                    'uraian' => $uraian !== '' ? $uraian : '-',
                    'group_key' => $groupKey,
                    'is_unassigned' => $isUnassigned,
                    'raw_rekening' => $rawRek,
                    'raw_nama' => $rawNama,
                    'raw_bank' => $recipient['raw_bank'],
                    'raw_jabatan' => $recipient['raw_jabatan'],
                    'status_penerima' => $recipient['status_penerima'],
                    'golongan' => $recipient['golongan'],
                    'ada_npwp' => $recipient['ada_npwp'],
                    'penghasilan' => $penghasilan,
                    'pot_ppn' => $ppn,
                    'pot_pph23' => $pph23,
                    'pot_pph21' => $pph21,
                    'pajak' => $pajak,
                    'diterima' => $diterima,
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $activeMonths
     * @return array<int, string>
     */
    private function extractAvailableBanks(Collection $rows, array $activeMonths): array
    {
        return $rows
            ->filter(fn (array $row): bool => in_array($row['bulan'], $activeMonths, true) && $row['raw_bank'] !== '')
            ->pluck('raw_bank')
            ->unique(fn (string $bank): string => mb_strtolower($bank))
            ->sort(fn (string $a, string $b): int => strnatcasecmp($a, $b))
            ->values()
            ->all();
    }

    /**
     * Saring grup penerima secara identik dengan logika filter di halaman web.
     *
     * @param  array<int, array<string, mixed>>  $recipients
     * @return array<int, array<string, mixed>>
     */
    private function filterRecipients(
        array $recipients,
        bool $includeUnassigned,
        string $bankFilter,
        string $searchLower,
    ): array {
        return array_values(array_filter(
            $recipients,
            function (array $recipient) use ($includeUnassigned, $bankFilter, $searchLower): bool {
                if (! $includeUnassigned && $recipient['is_unassigned']) {
                    return false;
                }

                if ($bankFilter !== '' && strcasecmp((string) $recipient['bank'], $bankFilter) !== 0) {
                    return false;
                }

                if ($searchLower !== '') {
                    return str_contains($this->buildRecipientSearchBlob($recipient), $searchLower);
                }

                return true;
            }
        ));
    }

    /**
     * @param  array<string, mixed>  $recipient
     */
    private function buildRecipientSearchBlob(array $recipient): string
    {
        $parts = [
            (string) $recipient['nama_penerima'],
            (string) $recipient['nomor_rekening'],
            (string) $recipient['bank'],
            (string) $recipient['jabatan'],
        ];

        foreach ($recipient['items'] as $item) {
            $parts[] = (string) $item['uraian'];
            $parts[] = (string) $item['kode_rekening'];
            $parts[] = (string) $item['kode_kegiatan'];
        }

        return mb_strtolower(implode(' ', $parts));
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $tahapMonths
     * @return array<int, array<string, mixed>>
     */
    private function aggregateRecipients(Collection $rows, array $tahapMonths): array
    {
        $groups = [];
        $monthOrder = array_flip($tahapMonths);

        foreach ($rows as $row) {
            $key = $row['group_key'];
            $isUnassigned = $row['is_unassigned'];

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'key' => $key,
                    'is_unassigned' => $isUnassigned,
                    'nomor_rekening' => $row['raw_rekening'] !== '' ? $row['raw_rekening'] : '-',
                    'nama_penerima' => $isUnassigned
                        ? self::UNASSIGNED_LABEL
                        : ($row['raw_nama'] !== '' ? $row['raw_nama'] : 'Tanpa Nama'),
                    'bank' => $row['raw_bank'] !== '' ? $row['raw_bank'] : '-',
                    'jabatan' => $row['raw_jabatan'] !== '' ? $row['raw_jabatan'] : '-',
                    'status_penerima' => $row['status_penerima'] !== '' ? $row['status_penerima'] : null,
                    'golongan' => $row['golongan'] !== '' ? $row['golongan'] : null,
                    'ada_npwp' => $row['ada_npwp'],
                    'penghasilan' => 0.0,
                    'pot_ppn' => 0.0,
                    'pot_pph23' => 0.0,
                    'pot_pph21' => 0.0,
                    'pajak' => 0.0,
                    'diterima' => 0.0,
                    'item_count' => 0,
                    'months' => [],
                    'items' => [],
                ];
            } else {
                if ($groups[$key]['bank'] === '-' && $row['raw_bank'] !== '') {
                    $groups[$key]['bank'] = $row['raw_bank'];
                }
                if ($groups[$key]['jabatan'] === '-' && $row['raw_jabatan'] !== '') {
                    $groups[$key]['jabatan'] = $row['raw_jabatan'];
                }
                if ($groups[$key]['status_penerima'] === null && $row['status_penerima'] !== '') {
                    $groups[$key]['status_penerima'] = $row['status_penerima'];
                }
                if ($groups[$key]['golongan'] === null && $row['golongan'] !== '') {
                    $groups[$key]['golongan'] = $row['golongan'];
                }
                if (! $groups[$key]['ada_npwp'] && $row['ada_npwp']) {
                    $groups[$key]['ada_npwp'] = true;
                }
            }

            $groups[$key]['penghasilan'] = round($groups[$key]['penghasilan'] + $row['penghasilan'], 2);
            $groups[$key]['pot_ppn'] = round($groups[$key]['pot_ppn'] + $row['pot_ppn'], 2);
            $groups[$key]['pot_pph23'] = round($groups[$key]['pot_pph23'] + $row['pot_pph23'], 2);
            $groups[$key]['pot_pph21'] = round($groups[$key]['pot_pph21'] + $row['pot_pph21'], 2);
            $groups[$key]['pajak'] = round($groups[$key]['pajak'] + $row['pajak'], 2);
            $groups[$key]['diterima'] = round($groups[$key]['diterima'] + $row['diterima'], 2);
            $groups[$key]['item_count']++;

            if (! in_array($row['bulan'], $groups[$key]['months'], true)) {
                $groups[$key]['months'][] = $row['bulan'];
            }

            $groups[$key]['items'][] = [
                'id' => $row['id'],
                'bulan' => $row['bulan'],
                'kode_rekening' => $row['kode_rekening'],
                'kode_kegiatan' => $row['kode_kegiatan'],
                'uraian' => $row['uraian'],
                'penghasilan' => $row['penghasilan'],
                'pot_ppn' => $row['pot_ppn'],
                'pot_pph23' => $row['pot_pph23'],
                'pot_pph21' => $row['pot_pph21'],
                'pajak' => $row['pajak'],
                'diterima' => $row['diterima'],
            ];
        }

        $result = array_values($groups);

        foreach ($result as &$recipient) {
            usort(
                $recipient['months'],
                fn (string $a, string $b): int => ($monthOrder[$a] ?? 99) <=> ($monthOrder[$b] ?? 99)
            );
            usort(
                $recipient['items'],
                fn (array $a, array $b): int => ($monthOrder[$a['bulan']] ?? 99) <=> ($monthOrder[$b['bulan']] ?? 99)
                    ?: ($a['id'] <=> $b['id'])
            );
        }
        unset($recipient);

        usort($result, function (array $a, array $b): int {
            if ($a['is_unassigned'] !== $b['is_unassigned']) {
                return $a['is_unassigned'] ? 1 : -1;
            }

            return ($b['penghasilan'] <=> $a['penghasilan'])
                ?: strnatcasecmp((string) $a['nama_penerima'], (string) $b['nama_penerima']);
        });

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $recipients
     * @return array<string, float|int>
     */
    private function buildSummary(array $recipients): array
    {
        $totalPenghasilan = 0.0;
        $totalPpn = 0.0;
        $totalPph23 = 0.0;
        $totalPph21 = 0.0;
        $totalPajak = 0.0;
        $totalDiterima = 0.0;
        $totalItems = 0;
        $assignedRecipientCount = 0;
        $unassignedItemCount = 0;
        $unassignedPenghasilan = 0.0;

        foreach ($recipients as $recipient) {
            $totalPenghasilan += $recipient['penghasilan'];
            $totalPpn += $recipient['pot_ppn'];
            $totalPph23 += $recipient['pot_pph23'];
            $totalPph21 += $recipient['pot_pph21'];
            $totalPajak += $recipient['pajak'];
            $totalDiterima += $recipient['diterima'];
            $totalItems += $recipient['item_count'];

            if ($recipient['is_unassigned']) {
                $unassignedItemCount = (int) $recipient['item_count'];
                $unassignedPenghasilan = round((float) $recipient['penghasilan'], 2);
            } else {
                $assignedRecipientCount++;
            }
        }

        return [
            'total_penghasilan' => round($totalPenghasilan, 2),
            'total_ppn' => round($totalPpn, 2),
            'total_pph23' => round($totalPph23, 2),
            'total_pph21' => round($totalPph21, 2),
            'total_pajak' => round($totalPajak, 2),
            'total_diterima' => round($totalDiterima, 2),
            'recipient_count' => count($recipients),
            'assigned_recipient_count' => $assignedRecipientCount,
            'unassigned_item_count' => $unassignedItemCount,
            'unassigned_penghasilan' => $unassignedPenghasilan,
            'total_items' => $totalItems,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $recipients
     * @param  array<int, string>  $tahapMonths
     * @return array<int, array{bulan: string, penghasilan: float, pajak: float, diterima: float, item_count: int}>
     */
    private function buildMonthlyTrend(array $recipients, array $tahapMonths): array
    {
        $byMonth = [];
        foreach ($tahapMonths as $bulan) {
            $byMonth[$bulan] = [
                'bulan' => $bulan,
                'penghasilan' => 0.0,
                'pajak' => 0.0,
                'diterima' => 0.0,
                'item_count' => 0,
            ];
        }

        foreach ($recipients as $recipient) {
            foreach ($recipient['items'] as $item) {
                $bulan = $item['bulan'];
                if (! isset($byMonth[$bulan])) {
                    continue;
                }

                $byMonth[$bulan]['penghasilan'] = round($byMonth[$bulan]['penghasilan'] + $item['penghasilan'], 2);
                $byMonth[$bulan]['pajak'] = round($byMonth[$bulan]['pajak'] + $item['pajak'], 2);
                $byMonth[$bulan]['diterima'] = round($byMonth[$bulan]['diterima'] + $item['diterima'], 2);
                $byMonth[$bulan]['item_count']++;
            }
        }

        return array_values($byMonth);
    }

    /**
     * Ringkasan per (grup penerima, bulan) agar grafik tren 6 bulan tetap reaktif terhadap filter UI
     * meskipun user sedang memilih satu bulan spesifik.
     *
     * @param  array<int, array<string, mixed>>  $recipients
     * @param  array<int, string>  $tahapMonths
     * @return array<int, array<string, mixed>>
     */
    private function buildTrendEntries(array $recipients, array $tahapMonths): array
    {
        $entries = [];
        $monthOrder = array_flip($tahapMonths);

        foreach ($recipients as $recipient) {
            $searchBlob = $this->buildRecipientSearchBlob($recipient);
            $byMonth = [];

            foreach ($recipient['items'] as $item) {
                $bulan = $item['bulan'];
                if (! isset($monthOrder[$bulan])) {
                    continue;
                }

                if (! isset($byMonth[$bulan])) {
                    $byMonth[$bulan] = [
                        'bulan' => $bulan,
                        'is_unassigned' => $recipient['is_unassigned'],
                        'bank' => $recipient['bank'],
                        'search_blob' => $searchBlob,
                        'penghasilan' => 0.0,
                        'pajak' => 0.0,
                        'diterima' => 0.0,
                        'item_count' => 0,
                    ];
                }

                $byMonth[$bulan]['penghasilan'] = round($byMonth[$bulan]['penghasilan'] + $item['penghasilan'], 2);
                $byMonth[$bulan]['pajak'] = round($byMonth[$bulan]['pajak'] + $item['pajak'], 2);
                $byMonth[$bulan]['diterima'] = round($byMonth[$bulan]['diterima'] + $item['diterima'], 2);
                $byMonth[$bulan]['item_count']++;
            }

            foreach ($byMonth as $entry) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    private function cleanText(?string $value): string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '-' ? '' : $trimmed;
    }

    private function normalizeAccountNumber(string $rekening): string
    {
        return preg_replace('/[\s\-]+/', '', mb_strtolower($rekening)) ?? '';
    }

    private function normalizeLookupText(string $text): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim($text))) ?? '';
    }

    private function makeRecipientKey(string $rekening, string $nama): string
    {
        return 'acc:'.$this->normalizeAccountNumber($rekening).'|name:'.$this->normalizeLookupText($nama);
    }
}
