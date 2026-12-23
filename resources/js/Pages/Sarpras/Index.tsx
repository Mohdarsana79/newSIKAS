import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import PageHeader from '@/Components/ui/PageHeader';
import { PillTabs } from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router } from '@inertiajs/react';
import axios from 'axios';
import { motion } from 'framer-motion';
import {
    Building2,
    ClipboardList,
    History,
    LayoutDashboard,
    Loader2,
    Lock,
    Package,
    UserCheck,
} from 'lucide-react';
import { useState } from 'react';
import InventarisTab from './Partials/InventarisTab';
import KebutuhanTab from './Partials/KebutuhanTab';
import MutasiTab from './Partials/MutasiTab';
import RingkasanTab from './Partials/RingkasanTab';
import RuanganKirTab from './Partials/RuanganKirTab';
import {
    SARPRAS_INPUT_CLASS,
    SARPRAS_LABEL_CLASS,
    SARPRAS_SELECT_CLASS,
    SarprasInlineAlert,
    SarprasModalShell,
    SarprasSectionCard,
    extractApiError,
    notifySarpras,
} from './Partials/SarprasModalShell';
import {
    PbdPlanOption,
    SarprasBarang,
    SarprasKebutuhan,
    SarprasMeta,
    SarprasMutasi,
    SarprasPtkOption,
    SarprasRuangan,
    SarprasSummary,
} from './types';

type TabKey = 'ringkasan' | 'ruangan' | 'inventaris' | 'mutasi' | 'kebutuhan';

export interface InventarisJumpFilters {
    ruangan?: string;
    kib?: string;
    kondisi?: string;
    nonce?: number;
}

interface SekolahSarpras {
    nama_sekolah: string;
    npsn: string;
    pengurus_barang_ptk_id?: number | null;
    pengurus_barang_nama?: string | null;
    pengurus_barang_nip?: string | null;
    pengurus_barang_jenis_id?: string | null;
    pengurus_barang_jabatan?: string | null;
    pengurus_barang_sk?: string | null;
}

interface Props {
    summary: SarprasSummary;
    ruangans: SarprasRuangan[];
    barangs: SarprasBarang[];
    mutasis: SarprasMutasi[];
    kebutuhans: SarprasKebutuhan[];
    ptkOptions: SarprasPtkOption[];
    pbdPlans: PbdPlanOption[];
    sekolah: SekolahSarpras | null;
    meta: SarprasMeta;
    canWrite: boolean;
    canPushPbd: boolean;
}

const JABATAN_SUGGESTIONS = [
    'Pengurus Barang',
    'Wakasek Sarpras',
    'Operator Sarpras',
    'Pengurus Barang Pembantu',
];

export default function Index({
    summary,
    ruangans,
    barangs,
    mutasis,
    kebutuhans,
    ptkOptions,
    pbdPlans,
    sekolah,
    meta,
    canWrite,
    canPushPbd,
}: Props) {
    const [activeTab, setActiveTab] = useState<TabKey>('ringkasan');
    const [inventarisFilters, setInventarisFilters] = useState<InventarisJumpFilters | null>(null);

    // Pengurus Barang Modal
    const [showPengurusModal, setShowPengurusModal] = useState(false);
    const [savingPengurus, setSavingPengurus] = useState(false);
    const [pengurusError, setPengurusError] = useState<string | null>(null);
    const [pengurusForm, setPengurusForm] = useState({
        pengurus_barang_ptk_id: '',
        pengurus_barang_nama: '',
        pengurus_barang_nip: '',
        pengurus_barang_jenis_id: 'NIP',
        pengurus_barang_jabatan: 'Pengurus Barang',
        pengurus_barang_sk: '',
    });

    const openPengurusModal = () => {
        setPengurusError(null);
        setPengurusForm({
            pengurus_barang_ptk_id: sekolah?.pengurus_barang_ptk_id ? String(sekolah.pengurus_barang_ptk_id) : '',
            pengurus_barang_nama: sekolah?.pengurus_barang_nama ?? '',
            pengurus_barang_nip: sekolah?.pengurus_barang_nip ?? '',
            pengurus_barang_jenis_id: sekolah?.pengurus_barang_jenis_id || 'NIP',
            pengurus_barang_jabatan: sekolah?.pengurus_barang_jabatan || 'Pengurus Barang',
            pengurus_barang_sk: sekolah?.pengurus_barang_sk ?? '',
        });
        setShowPengurusModal(true);
    };

    const handleSavePengurus = async (e: React.FormEvent) => {
        e.preventDefault();
        setSavingPengurus(true);
        setPengurusError(null);
        try {
            await axios.put(route('sarpras.pengurus-barang.update'), {
                pengurus_barang_ptk_id: pengurusForm.pengurus_barang_ptk_id === '' ? null : Number(pengurusForm.pengurus_barang_ptk_id),
                pengurus_barang_nama: pengurusForm.pengurus_barang_nama.trim() || null,
                pengurus_barang_nip: pengurusForm.pengurus_barang_nip.trim() || null,
                pengurus_barang_jenis_id: pengurusForm.pengurus_barang_jenis_id || 'NIP',
                pengurus_barang_jabatan: pengurusForm.pengurus_barang_jabatan.trim() || null,
                pengurus_barang_sk: pengurusForm.pengurus_barang_sk.trim() || null,
            });
            setShowPengurusModal(false);
            notifySarpras('Data Pengurus Barang berhasil disimpan.');
            router.reload({ only: ['sekolah'] });
        } catch (err: unknown) {
            setPengurusError(extractApiError(err, 'Gagal menyimpan data Pengurus Barang.'));
        } finally {
            setSavingPengurus(false);
        }
    };

    const jumpToInventaris = (filters?: { ruangan?: string; kib?: string; kondisi?: string }) => {
        setInventarisFilters(
            filters ? { ...filters, nonce: Date.now() } : { nonce: Date.now() },
        );
        setActiveTab('inventaris');
    };

    const renderTabBadge = (tabKey: TabKey, count: number) => (
        <span
            className={`sikas-num rounded-full px-1.5 py-0.5 text-[10px] font-extrabold leading-none ${
                activeTab === tabKey
                    ? 'bg-white/20 text-white dark:bg-slate-900/15 dark:text-slate-900'
                    : 'bg-slate-200/80 text-slate-600 dark:bg-white/10 dark:text-slate-300'
            }`}
        >
            {count}
        </span>
    );

    const tabItems = [
        {
            key: 'ringkasan',
            label: (
                <>
                    <LayoutDashboard className="h-3.5 w-3.5" />
                    Ringkasan
                </>
            ),
        },
        {
            key: 'ruangan',
            label: (
                <>
                    <Building2 className="h-3.5 w-3.5" />
                    Ruangan &amp; KIR
                </>
            ),
            badge: renderTabBadge('ruangan', ruangans.length),
        },
        {
            key: 'inventaris',
            label: (
                <>
                    <Package className="h-3.5 w-3.5" />
                    Inventaris Barang
                </>
            ),
            badge: renderTabBadge('inventaris', summary.total_item),
        },
        {
            key: 'mutasi',
            label: (
                <>
                    <History className="h-3.5 w-3.5" />
                    Riwayat Mutasi
                </>
            ),
            badge: renderTabBadge('mutasi', mutasis.length),
        },
        {
            key: 'kebutuhan',
            label: (
                <>
                    <ClipboardList className="h-3.5 w-3.5" />
                    Usulan Kebutuhan
                </>
            ),
            badge: renderTabBadge('kebutuhan', summary.total_usulan),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Sarpras & KIR Sekolah" />

            <div className="space-y-4 sm:space-y-5">
                <PageHeader
                    title="Sarpras & KIR Sekolah"
                    subtitle={`${sekolah?.nama_sekolah ?? 'Satuan Pendidikan'}${sekolah?.npsn ? ` • NPSN ${sekolah.npsn}` : ''} — Inventaris kumulatif lintas-tahun terintegrasi Dapodik, BKU, Stiker QR & PBD ARKAS.`}
                    breadcrumb={[
                        { label: 'Beranda', href: route('dashboard') },
                        { label: 'Sarpras & KIR' },
                    ]}
                    icon={
                        <IconTile tone="lime" size="md">
                            <Building2 />
                        </IconTile>
                    }
                    badge={
                        <div className="flex flex-wrap items-center gap-1.5">
                            <StatusBadge tone="violet" dot>
                                {summary.total_unit.toLocaleString('id-ID')} Unit Aktif
                            </StatusBadge>
                            {sekolah?.pengurus_barang_nama && (
                                <StatusBadge tone="info" dot={false}>
                                    <UserCheck className="h-3 w-3" />
                                    Pengurus: {sekolah.pengurus_barang_nama}
                                </StatusBadge>
                            )}
                            {!canWrite && (
                                <StatusBadge tone="warning" dot={false}>
                                    <Lock className="h-3 w-3" />
                                    Mode Baca Saja
                                </StatusBadge>
                            )}
                        </div>
                    }
                    actions={
                        canWrite ? (
                            <SecondaryButton
                                type="button"
                                onClick={openPengurusModal}
                                className="px-3.5 py-2"
                            >
                                <UserCheck className="h-3.5 w-3.5 text-brand-500 dark:text-lime-300" />
                                Pengurus Barang
                            </SecondaryButton>
                        ) : undefined
                    }
                />

                <Surface padding="sm">
                    <PillTabs
                        variant="solid"
                        items={tabItems}
                        value={activeTab}
                        onChange={(k) => setActiveTab(k as TabKey)}
                        ariaLabel="Navigasi modul Sarpras dan KIR"
                    />
                </Surface>

                <motion.div
                    key={activeTab}
                    initial={{ opacity: 0, y: 8 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ duration: 0.18, ease: [0.22, 1, 0.36, 1] }}
                >
                    {activeTab === 'ringkasan' && (
                        <RingkasanTab
                            summary={summary}
                            onJumpToKebutuhan={() => setActiveTab('kebutuhan')}
                            onJumpToInventaris={jumpToInventaris}
                            onJumpToRuangan={() => setActiveTab('ruangan')}
                            onJumpToMutasi={() => setActiveTab('mutasi')}
                        />
                    )}
                    {activeTab === 'ruangan' && (
                        <RuanganKirTab
                            ruangans={ruangans}
                            ptkOptions={ptkOptions}
                            meta={meta}
                            canWrite={canWrite}
                            onViewRoomAssets={(ruanganId) => jumpToInventaris({ ruangan: String(ruanganId) })}
                        />
                    )}
                    {activeTab === 'inventaris' && (
                        <InventarisTab
                            barangs={barangs}
                            ruangans={ruangans}
                            meta={meta}
                            canWrite={canWrite}
                            initialFilters={inventarisFilters}
                        />
                    )}
                    {activeTab === 'mutasi' && (
                        <MutasiTab mutasis={mutasis} meta={meta} />
                    )}
                    {activeTab === 'kebutuhan' && (
                        <KebutuhanTab
                            kebutuhans={kebutuhans}
                            ruangans={ruangans}
                            pbdPlans={pbdPlans}
                            meta={meta}
                            canWrite={canWrite}
                            canPushPbd={canPushPbd}
                        />
                    )}
                </motion.div>
            </div>

            {/* Modal Pengaturan Pengurus Barang */}
            <SarprasModalShell
                show={showPengurusModal}
                onClose={() => !savingPengurus && setShowPengurusModal(false)}
                disabledClose={savingPengurus}
                size="compact"
                maxWidth="xl"
                tone="violet"
                asForm
                onSubmit={handleSavePengurus}
                icon={<UserCheck />}
                title="Pengurus Barang Sekolah"
                subtitle="Digunakan sebagai penandatangan Buku Inventaris, Usulan Kebutuhan, dan fallback KIR bila PJ ruangan kosong."
                footer={
                    <>
                        <span className="text-[11px] font-medium text-slate-400">
                            Tersimpan terpusat di profil sekolah.
                        </span>
                        <div className="flex items-center gap-2">
                            <SecondaryButton type="button" onClick={() => setShowPengurusModal(false)} disabled={savingPengurus}>
                                Batal
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={savingPengurus}>
                                {savingPengurus && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                                {savingPengurus ? 'Menyimpan...' : 'Simpan Pengurus'}
                            </PrimaryButton>
                        </div>
                    </>
                }
            >
                <div className="space-y-3.5">
                    <SarprasInlineAlert message={pengurusError} onDismiss={() => setPengurusError(null)} />

                    <SarprasSectionCard title="Identitas Penandatangan Sarpras" icon={<UserCheck />} tone="violet">
                        <div className="space-y-3">
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Pilih dari Data PTK (opsional)</label>
                                <select
                                    value={pengurusForm.pengurus_barang_ptk_id}
                                    onChange={(e) => {
                                        const selected = ptkOptions.find((p) => String(p.id) === e.target.value);
                                        setPengurusForm((prev) => ({
                                            ...prev,
                                            pengurus_barang_ptk_id: e.target.value,
                                            pengurus_barang_nama: selected?.nama ?? prev.pengurus_barang_nama,
                                            pengurus_barang_nip:
                                                !prev.pengurus_barang_nip && selected?.nuptk
                                                    ? selected.nuptk
                                                    : prev.pengurus_barang_nip,
                                            pengurus_barang_jenis_id:
                                                !prev.pengurus_barang_nip && selected?.nuptk
                                                    ? 'NUPTK'
                                                    : prev.pengurus_barang_jenis_id,
                                        }));
                                    }}
                                    className={`${SARPRAS_SELECT_CLASS} mt-1`}
                                >
                                    <option value="">-- Pilih dari Data PTK --</option>
                                    {ptkOptions.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.nama}{p.nuptk ? ` (${p.nuptk})` : ''}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Nama Pengurus Barang</label>
                                <input
                                    type="text"
                                    value={pengurusForm.pengurus_barang_nama}
                                    onChange={(e) => setPengurusForm({ ...pengurusForm, pengurus_barang_nama: e.target.value })}
                                    placeholder="Nama lengkap beserta gelar"
                                    className={`${SARPRAS_INPUT_CLASS} mt-1`}
                                />
                            </div>

                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Jabatan di Dokumen PDF</label>
                                <input
                                    type="text"
                                    value={pengurusForm.pengurus_barang_jabatan}
                                    onChange={(e) => setPengurusForm({ ...pengurusForm, pengurus_barang_jabatan: e.target.value })}
                                    placeholder="mis. Pengurus Barang / Wakasek Sarpras"
                                    className={`${SARPRAS_INPUT_CLASS} mt-1`}
                                />
                                <div className="mt-2 flex flex-wrap gap-1.5">
                                    {JABATAN_SUGGESTIONS.map((jab) => (
                                        <button
                                            key={jab}
                                            type="button"
                                            onClick={() => setPengurusForm({ ...pengurusForm, pengurus_barang_jabatan: jab })}
                                            className={`rounded-full px-2.5 py-1 text-[10px] font-bold transition ${
                                                pengurusForm.pengurus_barang_jabatan === jab
                                                    ? 'bg-slate-900 text-lime-300 dark:bg-lime-400 dark:text-slate-950'
                                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-white/10 dark:text-slate-300'
                                            }`}
                                        >
                                            {jab}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <div>
                                    <label className={SARPRAS_LABEL_CLASS}>Jenis ID</label>
                                    <select
                                        value={pengurusForm.pengurus_barang_jenis_id}
                                        onChange={(e) => setPengurusForm({ ...pengurusForm, pengurus_barang_jenis_id: e.target.value })}
                                        className={`${SARPRAS_SELECT_CLASS} mt-1`}
                                    >
                                        <option value="NIP">NIP</option>
                                        <option value="NUPTK">NUPTK</option>
                                    </select>
                                </div>
                                <div className="sm:col-span-2">
                                    <label className={SARPRAS_LABEL_CLASS}>Nomor {pengurusForm.pengurus_barang_jenis_id}</label>
                                    <input
                                        type="text"
                                        value={pengurusForm.pengurus_barang_nip}
                                        onChange={(e) => setPengurusForm({ ...pengurusForm, pengurus_barang_nip: e.target.value })}
                                        placeholder="Opsional"
                                        className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1`}
                                    />
                                </div>
                            </div>

                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Nomor SK Penunjukan (opsional)</label>
                                <input
                                    type="text"
                                    value={pengurusForm.pengurus_barang_sk}
                                    onChange={(e) => setPengurusForm({ ...pengurusForm, pengurus_barang_sk: e.target.value })}
                                    placeholder="mis. 421.3/012/SK/2026"
                                    className={`${SARPRAS_INPUT_CLASS} mt-1`}
                                />
                            </div>
                        </div>
                    </SarprasSectionCard>
                </div>
            </SarprasModalShell>
        </AuthenticatedLayout>
    );
}
