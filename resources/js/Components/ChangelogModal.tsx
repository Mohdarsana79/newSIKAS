import Modal from '@/Components/Modal';
import IconTile from '@/Components/ui/IconTile';
import type { PageProps } from '@/types';
import { usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeftRight,
    Bell,
    CheckCircle2,
    Database,
    FileText,
    Globe,
    Image,
    LayoutGrid,
    Megaphone,
    MessageSquarePlus,
    Moon,
    Printer,
    Search,
    Smartphone,
    Sparkles,
    Upload,
    UserCheck,
    Wrench,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

type ChangelogKind = 'update' | 'fix';
type ChangelogTab = 'all' | ChangelogKind;

interface ChangelogEntry {
    id: string;
    kind: ChangelogKind;
    tag: string;
    title: string;
    description: string;
    icon: LucideIcon;
}

const CHANGELOG_ENTRIES: ChangelogEntry[] = [
    // Pembaruan (15)
    {
        id: 'ui-ux',
        kind: 'update',
        tag: 'Antarmuka',
        title: 'Pembaruan Tampilan UI/UX',
        description:
            'Desain antarmuka aplikasi diperbarui dengan gaya Neo-Bento yang lebih modern, bersih, dan nyaman di berbagai ukuran layar.',
        icon: LayoutGrid,
    },
    {
        id: 'kop-builder',
        kind: 'update',
        tag: 'Profil',
        title: 'Kop Surat Builder',
        description:
            'Penyusun kop surat pada menu Profil Sekolah untuk memudahkan pembuatan kop surat resmi secara mandiri.',
        icon: FileText,
    },
    {
        id: 'sk-surat',
        kind: 'update',
        tag: 'Dokumen',
        title: 'Fitur SK & Surat',
        description:
            'Unggah templat dokumen Word (.docx) sendiri untuk SK, surat, atau lampiran LPJ; sistem membaca tag secara otomatis untuk pengisian formulir.',
        icon: FileText,
    },
    {
        id: 'role-kepsek',
        kind: 'update',
        tag: 'Hak Akses',
        title: 'Role Akun Kepala Sekolah',
        description:
            'Akun khusus Kepala Sekolah untuk memudahkan peninjauan perencanaan RKAS Awal dan RKAS Perubahan.',
        icon: UserCheck,
    },
    {
        id: 'konfirmasi-tarik-arkas',
        kind: 'update',
        tag: 'ARKAS',
        title: 'Modal Konfirmasi Tarik ARKAS',
        description:
            'Menampilkan peringatan selisih data apabila terdapat perubahan atau pergeseran pada ARKAS yang belum tersinkronisasi dengan newSIKAS.',
        icon: AlertCircle,
    },
    {
        id: 'akses-jaringan',
        kind: 'update',
        tag: 'Jaringan',
        title: 'Fitur Akses Jaringan (Mode Online)',
        description:
            'newSIKAS kini dapat diakses dari luar jaringan sekolah melalui IP Publik, hosting, VPS, layanan tunnel (Cloudflare Tunnel/ngrok), maupun server lokal.',
        icon: Globe,
    },
    {
        id: 'cek-anggaran',
        kind: 'update',
        tag: 'Penganggaran',
        title: 'Cek Anggaran',
        description:
            'Pengecekan kesesuaian anggaran langsung dari data ARKAS saat melakukan input penganggaran baru.',
        icon: CheckCircle2,
    },
    {
        id: 'cek-penerimaan',
        kind: 'update',
        tag: 'Penerimaan',
        title: 'Cek Penerimaan Dana',
        description:
            'Pemeriksaan data penerimaan dana langsung dari ARKAS agar pencatatan dana masuk lebih akurat.',
        icon: CheckCircle2,
    },
    {
        id: 'auto-backup',
        kind: 'update',
        tag: 'Keamanan',
        title: 'Auto Backup Sistem',
        description:
            'Pencadangan database otomatis secara berkala untuk menjaga keamanan data dan mencegah risiko kehilangan data.',
        icon: Database,
    },
    {
        id: 'poster-transparansi',
        kind: 'update',
        tag: 'Publikasi',
        title: 'Poster Transparansi',
        description:
            'Fitur pembuatan dan pencetakan poster transparansi penggunaan dana BOSP siap cetak.',
        icon: Image,
    },
    {
        id: 'portal-transparansi',
        kind: 'update',
        tag: 'Publik',
        title: 'Halaman Portal Transparansi',
        description:
            'Halaman publik agar masyarakat dapat melihat langsung laporan dan realisasi penggunaan dana BOSP.',
        icon: Globe,
    },
    {
        id: 'notif-update',
        kind: 'update',
        tag: 'Sistem',
        title: 'Notifikasi Update Aplikasi',
        description:
            'Pemberitahuan otomatis apabila tersedia pembaruan versi terbaru aplikasi.',
        icon: Bell,
    },
    {
        id: 'form-pengaduan',
        kind: 'update',
        tag: 'Dukungan',
        title: 'Form Pengaduan',
        description:
            'Formulir pengaduan langsung pada halaman Beranda untuk menghubungi tim pengembang.',
        icon: MessageSquarePlus,
    },
    {
        id: 'cetak-spj',
        kind: 'update',
        tag: 'Pelaporan',
        title: 'Halaman Cetak SPJ Terpadu',
        description:
            'Halaman khusus untuk menyusun bendel, mendesain cover LPJ modern, dan mencetak laporan SPJ dalam satu alur.',
        icon: Printer,
    },
    {
        id: 'pergeseran-anggaran',
        kind: 'update',
        tag: 'Anggaran',
        title: 'Fitur Pergeseran Anggaran',
        description:
            'Mendukung proses pergeseran anggaran sesuai kode rekening belanja yang ditentukan.',
        icon: ArrowLeftRight,
    },
    // Perbaikan (6)
    {
        id: 'fix-upload-kop',
        kind: 'fix',
        tag: 'Profil',
        title: 'Penonaktifan Upload Gambar Kop',
        description:
            'Opsi unggah gambar kop sekolah dinonaktifkan dan digantikan sepenuhnya oleh fitur Kop Surat Builder.',
        icon: Image,
    },
    {
        id: 'fix-kop-dokumen',
        kind: 'fix',
        tag: 'Cetak',
        title: 'Kop Surat di Penganggaran & Penatausahaan',
        description:
            'Dokumen penganggaran dan penatausahaan kini otomatis menggunakan pengaturan kop surat yang tersimpan pada Kop Surat Builder.',
        icon: FileText,
    },
    {
        id: 'fix-dark-mode',
        kind: 'fix',
        tag: 'Tema',
        title: 'Penyempurnaan Mode Gelap (Dark Mode)',
        description:
            'Perbaikan kontras warna dan keterbacaan komponen pada Mode Gelap agar lebih halus dan nyaman dipandang.',
        icon: Moon,
    },
    {
        id: 'fix-tarik-arkas',
        kind: 'fix',
        tag: 'ARKAS',
        title: 'Peningkatan Tarik Data ARKAS',
        description:
            'Menyandingkan uraian ARKAS dengan uraian newSIKAS sehingga penarikan data tidak menimpa data yang sudah ada dan meminimalkan kesalahan input.',
        icon: ArrowLeftRight,
    },
    {
        id: 'fix-upload-arkas-db',
        kind: 'fix',
        tag: 'Database',
        title: 'Perbaikan Upload Arkas.db',
        description:
            'Memperbaiki stabilitas proses unggah berkas Arkas.db baik saat mode online maupun offline.',
        icon: Upload,
    },
    {
        id: 'fix-android-ui',
        kind: 'fix',
        tag: 'Mobile',
        title: 'Optimasi UI pada Mode Android',
        description:
            'Perbaikan tata letak antarmuka agar lebih rapi, responsif, dan nyaman dioperasikan melalui perangkat Android.',
        icon: Smartphone,
    },
    {
        id: 'fix-libre-office',
        kind: 'fix',
        tag: 'Cetak',
        title: 'Perbaikan Kompatibilitas LibreOffice',
        description:
            'Perbaikan pada fungsi LibreOffice pada saat melakukan cetak kustom template.',
        icon: Printer,
    },
    {
        id: 'fix-pembaharuan',
        kind: 'fix',
        tag: 'Update',
        title: 'Perbaikan Fitur Update Pembaharuan',
        description:
            'Perbaiki fitur pembaharuan yang gagal memuat autobackup tapi tetap berjalan sukses',
        icon: Database,
    },
];

function ChangelogBentoCard({ entry }: { entry: ChangelogEntry }) {
    const Icon = entry.icon;
    const isUpdate = entry.kind === 'update';

    return (
        <article
            className={`group flex items-start gap-3 rounded-2xl border p-3.5 transition ${
                isUpdate
                    ? 'border-emerald-200/80 bg-emerald-50/55 hover:border-emerald-300 hover:bg-emerald-50 dark:border-emerald-500/20 dark:bg-emerald-500/[0.06] dark:hover:border-lime-400/35 dark:hover:bg-emerald-500/[0.1]'
                    : 'border-amber-200/80 bg-amber-50/55 hover:border-amber-300 hover:bg-amber-50 dark:border-amber-500/20 dark:bg-amber-500/[0.06] dark:hover:border-amber-400/35 dark:hover:bg-amber-500/[0.1]'
            }`}
        >
            <div
                className={`mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border shadow-sm ${
                    isUpdate
                        ? 'border-emerald-200 bg-white text-emerald-700 dark:border-lime-400/25 dark:bg-lime-400/15 dark:text-lime-300'
                        : 'border-amber-200 bg-white text-amber-700 dark:border-amber-400/25 dark:bg-amber-400/15 dark:text-amber-300'
                }`}
            >
                <Icon className="h-4 w-4" />
            </div>

            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-1.5">
                    <span
                        className={`rounded-md px-1.5 py-0.5 text-[9.5px] font-black uppercase tracking-wider ${
                            isUpdate
                                ? 'bg-emerald-600/10 text-emerald-800 dark:bg-lime-400/20 dark:text-lime-300'
                                : 'bg-amber-600/10 text-amber-800 dark:bg-amber-400/20 dark:text-amber-300'
                        }`}
                    >
                        {isUpdate ? 'Baru' : 'Fix'}
                    </span>
                    <span className="rounded-md bg-white/80 px-1.5 py-0.5 text-[9.5px] font-bold text-slate-600 ring-1 ring-slate-200/70 dark:bg-white/[0.06] dark:text-slate-300 dark:ring-white/10">
                        {entry.tag}
                    </span>
                </div>

                <h4 className="mt-1.5 text-[13px] font-extrabold leading-snug text-slate-900 dark:text-white">
                    {entry.title}
                </h4>
                <p className="mt-1 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                    {entry.description}
                </p>
            </div>
        </article>
    );
}

export default function ChangelogModal() {
    const { flash } = usePage<PageProps<{ flash?: { show_changelog?: boolean } }>>().props;
    const [isOpen, setIsOpen] = useState(false);
    const [activeTab, setActiveTab] = useState<ChangelogTab>('all');
    const [searchQuery, setSearchQuery] = useState('');

    useEffect(() => {
        // Tampilkan modal secara otomatis ketika flash.show_changelog bernilai true
        if (flash?.show_changelog) {
            setIsOpen(true);
        }
    }, [flash]);

    const closeModal = () => {
        setIsOpen(false);
        window.dispatchEvent(new Event('changelog_closed'));
    };

    const totalUpdates = useMemo(
        () => CHANGELOG_ENTRIES.filter((e) => e.kind === 'update').length,
        [],
    );
    const totalFixes = useMemo(
        () => CHANGELOG_ENTRIES.filter((e) => e.kind === 'fix').length,
        [],
    );

    const normalizedQuery = searchQuery.trim().toLowerCase();

    const filteredEntries = useMemo(
        () =>
            CHANGELOG_ENTRIES.filter((entry) => {
                if (activeTab !== 'all' && entry.kind !== activeTab) {
                    return false;
                }
                if (!normalizedQuery) return true;
                return (
                    entry.title.toLowerCase().includes(normalizedQuery) ||
                    entry.description.toLowerCase().includes(normalizedQuery) ||
                    entry.tag.toLowerCase().includes(normalizedQuery)
                );
            }),
        [activeTab, normalizedQuery],
    );

    const visibleUpdates = useMemo(
        () => filteredEntries.filter((e) => e.kind === 'update'),
        [filteredEntries],
    );
    const visibleFixes = useMemo(
        () => filteredEntries.filter((e) => e.kind === 'fix'),
        [filteredEntries],
    );

    const filterTabs: Array<{ key: ChangelogTab; label: string; count: number }> = [
        { key: 'all', label: 'Semua', count: CHANGELOG_ENTRIES.length },
        { key: 'update', label: 'Pembaruan', count: totalUpdates },
        { key: 'fix', label: 'Perbaikan', count: totalFixes },
    ];

    return (
        <Modal
            show={isOpen}
            onClose={closeModal}
            maxWidth="6xl"
            ariaLabelledBy="changelog-modal-title"
        >
            <div className="flex flex-col bg-white md:h-[92dvh] md:max-h-[92dvh] md:overflow-hidden md:rounded-[26px] dark:bg-[#15131F]">
                {/* Inset Dark Emerald Hero Card (aman di bawah drag-handle Android, ringkas 1-baris di Desktop) */}
                <div className="px-4 pt-1.5 md:px-6 md:pt-5">
                    <div className="relative overflow-hidden rounded-[22px] border border-emerald-950/70 bg-gradient-to-br from-[#06241B] via-[#072B21] to-[#0B3B2D] p-4 text-white shadow-lg md:px-5 md:py-4 dark:border-emerald-400/20">
                        <div className="pointer-events-none -right-10 -top-10 absolute h-36 w-36 rounded-full bg-lime-400/15 blur-3xl" />
                        <div className="pointer-events-none -bottom-10 -left-10 absolute h-28 w-28 rounded-full bg-emerald-400/10 blur-3xl" />

                        <div className="relative flex items-start justify-between gap-3 lg:items-center">
                            <div className="flex min-w-0 flex-1 flex-col gap-3.5 lg:flex-row lg:items-center lg:justify-between">
                                <div className="flex min-w-0 items-start gap-3">
                                    <IconTile tone="lime" size="md">
                                        <Megaphone />
                                    </IconTile>
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h2
                                                id="changelog-modal-title"
                                                className="text-base font-black tracking-tight text-white md:text-lg"
                                            >
                                                Informasi Rilis
                                            </h2>
                                            <span className="rounded-full bg-lime-400/15 px-2.5 py-0.5 text-[11px] font-extrabold text-lime-300 ring-1 ring-lime-400/30">
                                                SIKAS V.2026.31
                                            </span>
                                        </div>
                                        <p className="mt-0.5 text-xs leading-relaxed text-emerald-100/80">
                                            Ringkasan fitur baru, penyempurnaan sistem, dan perbaikan performa terbaru.
                                        </p>
                                    </div>
                                </div>

                                {/* Compact Hero KPI Strip */}
                                <div className="grid grid-cols-3 gap-2 lg:shrink-0">
                                    <div className="rounded-xl border border-white/10 bg-white/[0.06] px-3 py-1.5 lg:px-3.5 lg:py-2">
                                        <div className="text-[9.5px] font-bold uppercase tracking-wider text-emerald-200/75">
                                            Total Rilis
                                        </div>
                                        <div className="sikas-num mt-0.5 text-sm font-black text-white">
                                            {CHANGELOG_ENTRIES.length} item
                                        </div>
                                    </div>
                                    <div className="rounded-xl border border-white/10 bg-white/[0.06] px-3 py-1.5 lg:px-3.5 lg:py-2">
                                        <div className="text-[9.5px] font-bold uppercase tracking-wider text-emerald-200/75">
                                            Pembaruan
                                        </div>
                                        <div className="sikas-num mt-0.5 text-sm font-black text-lime-300">
                                            {totalUpdates} fitur
                                        </div>
                                    </div>
                                    <div className="rounded-xl border border-white/10 bg-white/[0.06] px-3 py-1.5 lg:px-3.5 lg:py-2">
                                        <div className="text-[9.5px] font-bold uppercase tracking-wider text-emerald-200/75">
                                            Perbaikan
                                        </div>
                                        <div className="sikas-num mt-0.5 text-sm font-black text-amber-300">
                                            {totalFixes} fix
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <button
                                type="button"
                                onClick={closeModal}
                                aria-label="Tutup informasi rilis"
                                className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-white/15 bg-white/10 text-white/85 transition hover:bg-white/20 hover:text-white md:h-9 md:w-9"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                    </div>

                    {/* Interactive Segmented Tabs + Quick Search */}
                    <div className="mt-3 flex flex-col gap-2.5 border-b border-slate-100 pb-3 sm:flex-row sm:items-center sm:justify-between dark:border-white/[0.08]">
                        <div className="flex items-center gap-1 overflow-x-auto rounded-2xl border border-slate-200/80 bg-slate-100/80 p-1 dark:border-white/10 dark:bg-white/[0.04]">
                            {filterTabs.map((tab) => {
                                const active = activeTab === tab.key;
                                return (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        onClick={() => setActiveTab(tab.key)}
                                        className={`inline-flex min-h-[38px] shrink-0 items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-extrabold transition sm:min-h-0 ${
                                            active
                                                ? 'bg-slate-900 text-lime-300 shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                                : 'text-slate-600 hover:bg-white/80 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-white/[0.08] dark:hover:text-white'
                                        }`}
                                    >
                                        <span>{tab.label}</span>
                                        <span
                                            className={`rounded-full px-1.5 py-0.5 text-[10px] font-black leading-none ${
                                                active
                                                    ? 'bg-white/15 text-lime-200 dark:bg-slate-950/15 dark:text-slate-950'
                                                    : 'bg-slate-200/80 text-slate-600 dark:bg-white/10 dark:text-slate-300'
                                            }`}
                                        >
                                            {tab.count}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>

                        <div className="relative w-full sm:w-64">
                            <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400 dark:text-slate-500" />
                            <input
                                type="text"
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                placeholder="Cari fitur (mis. ARKAS, SPJ, Android)..."
                                className="min-h-[42px] w-full rounded-xl border border-slate-200/90 bg-slate-50/90 py-1.5 pl-9 pr-9 text-xs font-semibold text-slate-800 placeholder:text-slate-400 focus:border-brand-500 focus:ring-brand-500/30 sm:min-h-[38px] dark:border-white/10 dark:bg-white/[0.04] dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-lime-400/60 dark:focus:ring-lime-400/20"
                            />
                            {searchQuery && (
                                <button
                                    type="button"
                                    onClick={() => setSearchQuery('')}
                                    aria-label="Bersihkan pencarian rilis"
                                    className="absolute right-1.5 top-1/2 inline-flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-200/70 hover:text-slate-700 sm:h-6 sm:w-6 dark:hover:bg-white/10 dark:hover:text-white"
                                >
                                    <X className="h-3.5 w-3.5" />
                                </button>
                            )}
                        </div>
                    </div>
                </div>

                {/* Scrollable Neo-Bento Cards Body */}
                <div className="space-y-5 p-4 md:sikas-scroll md:flex-1 md:overflow-y-auto md:px-6 md:py-4">
                    {filteredEntries.length === 0 ? (
                        <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-slate-200 bg-slate-50/70 px-4 py-8 text-center dark:border-white/10 dark:bg-white/[0.02]">
                            <IconTile tone="slate" size="md">
                                <Search />
                            </IconTile>
                            <div className="mt-2.5 text-sm font-extrabold text-slate-800 dark:text-white">
                                Catatan rilis tidak ditemukan
                            </div>
                            <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                Coba gunakan kata kunci lain atau ubah filter kategori.
                            </p>
                            <button
                                type="button"
                                onClick={() => {
                                    setActiveTab('all');
                                    setSearchQuery('');
                                }}
                                className="mt-3 inline-flex min-h-[40px] items-center rounded-xl bg-slate-900 px-3.5 py-1.5 text-xs font-extrabold text-lime-300 transition hover:bg-slate-800 dark:bg-lime-400 dark:text-slate-950"
                            >
                                Reset Filter
                            </button>
                        </div>
                    ) : (
                        <>
                            {visibleUpdates.length > 0 && (
                                <section className="space-y-2.5">
                                    <div className="flex items-center justify-between gap-2">
                                        <h3 className="flex items-center gap-2 text-xs font-black uppercase tracking-wider text-emerald-800 dark:text-lime-300">
                                            <Sparkles className="h-4 w-4 shrink-0" />
                                            <span>Pembaruan Fitur</span>
                                        </h3>
                                        <span className="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[10.5px] font-extrabold text-emerald-800 dark:bg-lime-400/15 dark:text-lime-300">
                                            {visibleUpdates.length} item
                                        </span>
                                    </div>
                                    <div className="grid grid-cols-1 gap-2.5 md:grid-cols-2 lg:grid-cols-3 md:gap-3">
                                        {visibleUpdates.map((entry) => (
                                            <ChangelogBentoCard key={entry.id} entry={entry} />
                                        ))}
                                    </div>
                                </section>
                            )}

                            {visibleFixes.length > 0 && (
                                <section className="space-y-2.5">
                                    <div className="flex items-center justify-between gap-2">
                                        <h3 className="flex items-center gap-2 text-xs font-black uppercase tracking-wider text-amber-800 dark:text-amber-300">
                                            <Wrench className="h-4 w-4 shrink-0" />
                                            <span>Perbaikan &amp; Optimasi</span>
                                        </h3>
                                        <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-[10.5px] font-extrabold text-amber-800 dark:bg-amber-400/15 dark:text-amber-300">
                                            {visibleFixes.length} item
                                        </span>
                                    </div>
                                    <div className="grid grid-cols-1 gap-2.5 md:grid-cols-2 lg:grid-cols-3 md:gap-3">
                                        {visibleFixes.map((entry) => (
                                            <ChangelogBentoCard key={entry.id} entry={entry} />
                                        ))}
                                    </div>
                                </section>
                            )}
                        </>
                    )}
                </div>

                {/* Sticky Mobile / Standard Desktop Footer */}
                <div className="sticky bottom-0 z-10 flex flex-col gap-2 border-t border-slate-100 bg-white/95 px-4 py-3 backdrop-blur-md sm:flex-row sm:items-center sm:justify-between sm:px-6 md:static dark:border-white/[0.08] dark:bg-[#15131F]/95">
                    <span className="text-center text-[11px] font-semibold text-slate-500 sm:text-left dark:text-slate-400">
                        Menampilkan {filteredEntries.length} dari {CHANGELOG_ENTRIES.length} catatan rilis
                    </span>
                    <button
                        type="button"
                        onClick={closeModal}
                        className="inline-flex min-h-[44px] w-full items-center justify-center rounded-2xl bg-slate-900 px-5 py-2.5 text-xs font-black text-lime-300 shadow-sm transition hover:bg-slate-800 sm:min-h-[40px] sm:w-auto dark:bg-lime-400 dark:text-slate-950 dark:hover:bg-lime-300"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </Modal>
    );
}
