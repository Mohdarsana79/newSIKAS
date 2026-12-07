import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { MobileCardList, MobileListItem } from '@/Components/Mobile/MobileCardList';
import DatePicker, { parseYmdDate } from '@/Components/DatePicker';
import {
    createModalPortalStyles,
    MODAL_SELECT_MAX_MENU_HEIGHT,
    useModalPortalHost,
} from '@/Components/Rkas/modalSelectPortal';
import StatCard from '@/Components/StatCard';
import IconTile from '@/Components/ui/IconTile';
import PageHeader from '@/Components/ui/PageHeader';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import { cn } from '@/lib/utils';
import type { PageProps } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { format } from 'date-fns';
import {
    Activity,
    AlertTriangle,
    Calendar,
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Download,
    Eye,
    Filter,
    History,
    RotateCcw,
    Search,
    ShieldAlert,
    SlidersHorizontal,
    Sparkles,
    Trash2,
    Users,
} from 'lucide-react';
import { FormEvent, useEffect, useMemo, useRef, useState } from 'react';
import Select, { ClassNamesConfig } from 'react-select';
import ActivityLogDetailModal from './Partials/ActivityLogDetailModal';
import ActivityLogPruneModal from './Partials/ActivityLogPruneModal';
import usePermission from '@/Hooks/usePermission';
import type {
    ActivityLogFilterOptions,
    ActivityLogFilters,
    ActivityLogItem,
    ActivityLogStats,
    PaginatedActivityLogs,
    SelectOption,
} from './types';
import { formatRoleLabel, getInitials, getStatusTone, SEVERITY_TONE, VARIANT_TONE } from './utils';

interface ActivityLogsPageProps {
    logs: PaginatedActivityLogs;
    filters: ActivityLogFilters;
    stats: ActivityLogStats;
    filterOptions: ActivityLogFilterOptions;
    canPrune: boolean;
}

const PER_PAGE_OPTIONS: SelectOption[] = [
    { value: '15', label: '15' },
    { value: '25', label: '25' },
    { value: '50', label: '50' },
];

function buildQueryParams(filters: ActivityLogFilters): Record<string, string | number> {
    const params: Record<string, string | number> = {};
    if (filters.search.trim()) params.search = filters.search.trim();
    if (filters.user_id) params.user_id = filters.user_id;
    if (filters.module) params.module = filters.module;
    if (filters.variant) params.variant = filters.variant;
    if (filters.action) params.action = filters.action;
    if (filters.severity) params.severity = filters.severity;
    if (filters.date_from) params.date_from = filters.date_from;
    if (filters.date_to) params.date_to = filters.date_to;
    if (filters.per_page && filters.per_page !== 25) params.per_page = filters.per_page;
    return params;
}

export default function ActivityLogsIndex({
    logs,
    filters,
    stats,
    filterOptions,
    canPrune: canPruneProp,
}: ActivityLogsPageProps) {
    const { canWrite } = usePermission();
    const canPrune = Boolean(canPruneProp && canWrite('activity_logs'));
    const { props } = usePage<PageProps<{ flash?: { success?: string; error?: string } }>>();
    const flash = props.flash;

    const [draftFilters, setDraftFilters] = useState<ActivityLogFilters>(filters);
    const [selectedLog, setSelectedLog] = useState<ActivityLogItem | null>(null);
    const [showPruneModal, setShowPruneModal] = useState(false);
    const [mobileFiltersOpen, setMobileFiltersOpen] = useState(false);

    useEffect(() => {
        setDraftFilters(filters);
    }, [filters]);

    const activeFilterCount = useMemo(() => {
        let count = 0;
        if (filters.search) count++;
        if (filters.user_id) count++;
        if (filters.module) count++;
        if (filters.variant) count++;
        if (filters.action) count++;
        if (filters.severity) count++;
        if (filters.date_from) count++;
        if (filters.date_to) count++;
        return count;
    }, [filters]);

    const advancedFilterCount = useMemo(() => {
        let count = 0;
        if (filters.user_id) count++;
        if (filters.module) count++;
        if (filters.variant) count++;
        if (filters.action) count++;
        if (filters.severity) count++;
        if (filters.date_from) count++;
        if (filters.date_to) count++;
        return count;
    }, [filters]);

    const applyFilters = (next: ActivityLogFilters) => {
        router.get(route('activity-logs.index'), buildQueryParams(next), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleSearchSubmit = (e: FormEvent) => {
        e.preventDefault();
        applyFilters(draftFilters);
    };

    const handleSelectChange = <K extends keyof ActivityLogFilters>(
        key: K,
        value: ActivityLogFilters[K],
    ) => {
        const next = { ...draftFilters, [key]: value };
        setDraftFilters(next);
        applyFilters(next);
    };

    const handleResetFilters = () => {
        const cleared: ActivityLogFilters = {
            search: '',
            user_id: '',
            module: '',
            variant: '',
            action: '',
            severity: '',
            date_from: '',
            date_to: '',
            per_page: 25,
        };
        setDraftFilters(cleared);
        applyFilters(cleared);
    };

    const parsedDateFrom = useMemo(() => parseYmdDate(draftFilters.date_from), [draftFilters.date_from]);
    const parsedDateTo = useMemo(() => parseYmdDate(draftFilters.date_to), [draftFilters.date_to]);
    const hasValidDateRange = !parsedDateFrom || !parsedDateTo || parsedDateFrom <= parsedDateTo;

    const userOptions = useMemo<SelectOption[]>(
        () =>
            filterOptions.users.map((u) => ({
                value: String(u.id),
                label: u.name,
                subLabel: u.username ? `@${u.username}` : undefined,
            })),
        [filterOptions.users],
    );

    const exportHref = useMemo(() => {
        const params = buildQueryParams(filters);
        delete params.per_page;
        return route('activity-logs.export', params);
    }, [filters]);

    const todayRatio = stats.total > 0 ? Math.min(100, Math.max(8, Math.round((stats.today / stats.total) * 100))) : 0;
    const criticalRatio =
        stats.total > 0
            ? Math.min(100, Math.max(stats.critical_or_security > 0 ? 12 : 0, Math.round((stats.critical_or_security / stats.total) * 100)))
            : 0;

    return (
        <AuthenticatedLayout>
            <Head title="Log Aktivitas (Audit Trail)" />

            <div className="space-y-4 pb-2 md:space-y-5 md:pb-0">
                {/* Mobile Neo-Bento Dark Emerald Hero & Quick Actions (< md) */}
                <div className="space-y-3 md:hidden">
                    <div className="relative overflow-hidden rounded-[26px] bg-gradient-to-br from-[#064e3b] via-[#047857] to-[#0f766e] p-4 text-white shadow-[0_18px_40px_-14px_rgba(6,78,59,0.48)]">
                        <div className="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-lime-300/15 blur-2xl" />
                        <div className="pointer-events-none absolute -bottom-14 left-6 h-32 w-32 rounded-full bg-emerald-300/15 blur-2xl" />

                        <div className="relative flex items-start justify-between gap-2">
                            <div className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-[0.12em] text-lime-200 backdrop-blur-sm">
                                <Sparkles className="h-3 w-3" />
                                <span>Audit Trail</span>
                            </div>

                            <span className="sikas-num inline-flex shrink-0 items-center gap-1 rounded-full border border-white/20 bg-black/20 px-2.5 py-1 font-mono text-[10.5px] font-extrabold text-lime-200">
                                {stats.active_users_7d.toLocaleString('id-ID')} Akun Aktif (7 Hr)
                            </span>
                        </div>

                        <div className="relative mt-3 flex items-baseline gap-2">
                            <span className="sikas-num font-mono text-2xl font-extrabold tracking-tight">
                                {stats.total.toLocaleString('id-ID')}
                            </span>
                            <span className="text-[11.5px] font-bold text-emerald-100/85">
                                Total Log Tercatat
                            </span>
                        </div>

                        <div className="relative mt-3.5 grid grid-cols-2 gap-2.5">
                            <div className="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                                <p className="text-[10px] font-bold uppercase tracking-[0.1em] text-emerald-100/80">
                                    Hari Ini
                                </p>
                                <p className="sikas-num mt-1 font-mono text-[15px] font-extrabold text-white">
                                    {stats.today.toLocaleString('id-ID')}
                                </p>
                                <p className="mt-0.5 truncate text-[10px] font-medium text-emerald-100/70">
                                    {stats.today > 0 ? 'Aktivitas terekam' : 'Belum ada mutasi'}
                                </p>
                            </div>
                            <div className="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                                <p className="text-[10px] font-bold uppercase tracking-[0.1em] text-emerald-100/80">
                                    Kritis (30 Hr)
                                </p>
                                <p
                                    className={`sikas-num mt-1 font-mono text-[15px] font-extrabold ${
                                        stats.critical_or_security > 0 ? 'text-amber-200' : 'text-white'
                                    }`}
                                >
                                    {stats.critical_or_security.toLocaleString('id-ID')}
                                </p>
                                <p className="mt-0.5 truncate text-[10px] font-medium text-emerald-100/70">
                                    {stats.critical_or_security > 0 ? 'Perlu dipantau' : 'Status aman'}
                                </p>
                            </div>
                        </div>
                    </div>

                    {/* Quick Actions Row */}
                    <div className={`grid gap-2.5 ${canPrune ? 'grid-cols-2' : 'grid-cols-1'}`}>
                        <a
                            href={exportHref}
                            className="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-2xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-extrabold text-slate-700 shadow-sm active:scale-95 dark:border-white/10 dark:bg-[#191627] dark:text-slate-200"
                        >
                            <Download className="h-4 w-4 text-emerald-500" />
                            <span>Ekspor CSV</span>
                        </a>

                        {canPrune && (
                            <button
                                type="button"
                                onClick={() => setShowPruneModal(true)}
                                className="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-2xl border border-rose-200/90 bg-rose-50/90 px-3.5 py-2.5 text-[12px] font-extrabold text-rose-600 shadow-sm active:scale-95 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"
                            >
                                <Trash2 className="h-4 w-4" />
                                <span>Bersihkan Log</span>
                            </button>
                        )}
                    </div>
                </div>

                {/* Desktop Header & 4 StatCards (>= md) */}
                <div className="hidden space-y-5 md:block">
                    <PageHeader
                        className="animate-rise"
                        breadcrumb={[{ label: 'Sistem' }, { label: 'Log Aktivitas' }]}
                        icon={
                            <IconTile tone="violet" size="lg">
                                <History />
                            </IconTile>
                        }
                        title="Log Aktivitas Pengguna"
                        subtitle="Rekam jejak audit aktivitas pengguna lintas modul dan 4 varian BOSP secara kronologis & immutable."
                        badge={
                            <StatusBadge tone="lime" dot={false}>
                                <Sparkles className="h-3 w-3" />
                                Audit Trail
                            </StatusBadge>
                        }
                        actions={
                            <>
                                <a
                                    href={exportHref}
                                    className="inline-flex items-center gap-2 rounded-2xl border border-slate-200/90 bg-white px-3.5 py-2 text-[12px] font-extrabold text-slate-700 shadow-sm transition hover:-translate-y-0.5 hover:border-brand-300 hover:text-brand-700 dark:border-white/10 dark:bg-[#15131F] dark:text-slate-200 dark:hover:border-brand-500/40 dark:hover:text-white"
                                >
                                    <Download className="h-3.5 w-3.5 text-emerald-500" />
                                    Ekspor CSV
                                </a>

                                {canPrune && (
                                    <button
                                        type="button"
                                        onClick={() => setShowPruneModal(true)}
                                        className="inline-flex items-center gap-2 rounded-2xl border border-rose-200/90 bg-rose-50/90 px-3.5 py-2 text-[12px] font-extrabold text-rose-600 shadow-sm transition hover:-translate-y-0.5 hover:bg-rose-100 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300 dark:hover:bg-rose-500/20"
                                    >
                                        <Trash2 className="h-3.5 w-3.5" />
                                        Bersihkan Log Lama
                                    </button>
                                )}
                            </>
                        }
                    />

                    {/* 4 Kartu KPI Neo-Bento */}
                    <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="animate-rise" style={{ animationDelay: '0ms' }}>
                            <StatCard
                                tone="violet"
                                title="TOTAL LOG TERCATAT"
                                value={stats.total.toLocaleString('id-ID')}
                                description="Seluruh jejak aktivitas tersimpan"
                                trend={{ value: 'Immutable', isPositive: true }}
                                progress={stats.total > 0 ? 100 : 0}
                                progressLabel="Aktif"
                                icon={<History />}
                            />
                        </div>
                        <div className="animate-rise" style={{ animationDelay: '60ms' }}>
                            <StatCard
                                tone="mint"
                                title="AKTIVITAS HARI INI"
                                value={stats.today.toLocaleString('id-ID')}
                                description="Mutasi & autentikasi tercatat hari ini"
                                trend={{
                                    value: stats.today > 0 ? 'Live' : 'Tenang',
                                    isPositive: true,
                                }}
                                progress={todayRatio}
                                progressLabel={`${stats.today} entri`}
                                icon={<Activity />}
                            />
                        </div>
                        <div className="animate-rise" style={{ animationDelay: '120ms' }}>
                            <StatCard
                                tone="rose"
                                title="KRITIS & KEAMANAN (30 HR)"
                                value={stats.critical_or_security.toLocaleString('id-ID')}
                                description="Gagal login, 403, restore, reset & prune"
                                trend={{
                                    value: stats.critical_or_security > 0 ? 'Perlu Pantau' : 'Aman',
                                    isPositive: stats.critical_or_security === 0,
                                }}
                                progress={criticalRatio}
                                progressLabel="30 hari"
                                icon={<ShieldAlert />}
                            />
                        </div>
                        <div className="animate-rise" style={{ animationDelay: '180ms' }}>
                            <StatCard
                                tone="sky"
                                title="PENGGUNA AKTIF (7 HR)"
                                value={stats.active_users_7d.toLocaleString('id-ID')}
                                description="Akun unik yang beraktivitas 7 hari terakhir"
                                trend={{ value: 'Kolaborasi', isPositive: true }}
                                progress={Math.min(100, Math.max(stats.active_users_7d > 0 ? 25 : 0, stats.active_users_7d * 25))}
                                progressLabel={`${stats.active_users_7d} akun`}
                                icon={<Users />}
                            />
                        </div>
                    </div>
                </div>

                {/* Flash Feedback */}
                {flash?.success && (
                    <div className="animate-rise flex items-center gap-2.5 rounded-2xl border border-emerald-200/90 bg-emerald-50/90 px-4 py-3 text-[12px] font-bold text-emerald-800 shadow-sm dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:text-emerald-200">
                        <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                        <span>{flash.success}</span>
                    </div>
                )}

                {flash?.error && (
                    <div className="animate-rise flex items-center gap-2.5 rounded-2xl border border-rose-200/90 bg-rose-50/90 px-4 py-3 text-[12px] font-bold text-rose-800 shadow-sm dark:border-rose-500/25 dark:bg-rose-500/10 dark:text-rose-200">
                        <AlertTriangle className="h-4 w-4 shrink-0 text-rose-600 dark:text-rose-400" />
                        <span>{flash.error}</span>
                    </div>
                )}

                {/* Floating Glass Filter Dock */}
                <form
                    onSubmit={handleSearchSubmit}
                    className="animate-rise space-y-3 rounded-[24px] border border-white/80 bg-white/85 p-3.5 shadow-nav ring-1 ring-slate-900/[0.03] backdrop-blur-xl sm:p-4 dark:border-white/10 dark:bg-[#15131F]/85"
                    style={{ animationDelay: '220ms' }}
                >
                    <div className="flex flex-col gap-2.5 lg:flex-row lg:items-center">
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <input
                                type="text"
                                aria-label="Cari log aktivitas"
                                value={draftFilters.search}
                                onChange={(e) => setDraftFilters((prev) => ({ ...prev, search: e.target.value }))}
                                placeholder="Cari aktivitas, nama, username, route, atau IP..."
                                className="min-h-[44px] w-full rounded-2xl border border-slate-200/80 bg-slate-50/70 py-2.5 pl-10 pr-4 text-[12px] font-semibold text-slate-800 placeholder:text-slate-400 focus:border-brand-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand-400/20 sm:min-h-0 dark:border-white/10 dark:bg-white/[0.04] dark:text-white dark:placeholder:text-slate-500 dark:focus:bg-white/[0.06]"
                            />
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <button
                                type="submit"
                                className="inline-flex min-h-[44px] flex-1 items-center justify-center gap-1.5 rounded-2xl bg-slate-900 px-4 py-2.5 text-[12px] font-extrabold text-lime-300 shadow-sm transition hover:bg-slate-800 sm:min-h-0 sm:flex-none dark:bg-lime-400 dark:text-slate-950 dark:hover:bg-lime-300"
                            >
                                <Filter className="h-3.5 w-3.5" />
                                Terapkan
                                {activeFilterCount > 0 && (
                                    <span className="ml-0.5 rounded-full bg-lime-400 px-1.5 py-0.5 text-[9.5px] font-extrabold text-slate-950 dark:bg-slate-950 dark:text-lime-300">
                                        {activeFilterCount}
                                    </span>
                                )}
                            </button>

                            <button
                                type="button"
                                onClick={() => setMobileFiltersOpen((prev) => !prev)}
                                aria-expanded={mobileFiltersOpen}
                                className={`inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-2xl border px-3.5 py-2.5 text-[12px] font-extrabold transition md:hidden ${
                                    mobileFiltersOpen || advancedFilterCount > 0
                                        ? 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-500/40 dark:bg-emerald-500/15 dark:text-lime-300'
                                        : 'border-slate-200/90 bg-white text-slate-700 dark:border-white/10 dark:bg-white/5 dark:text-slate-200'
                                }`}
                            >
                                <SlidersHorizontal className="h-3.5 w-3.5" />
                                <span>Filter</span>
                                {advancedFilterCount > 0 && (
                                    <span className="sikas-num rounded-full bg-emerald-600 px-1.5 py-0.5 text-[9.5px] font-extrabold text-white dark:bg-lime-400 dark:text-slate-950">
                                        {advancedFilterCount}
                                    </span>
                                )}
                                <ChevronDown
                                    className={`h-3.5 w-3.5 transition-transform duration-200 ${
                                        mobileFiltersOpen ? 'rotate-180' : ''
                                    }`}
                                />
                            </button>

                            {activeFilterCount > 0 && (
                                <button
                                    type="button"
                                    onClick={handleResetFilters}
                                    className="inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-2xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-bold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 sm:min-h-0 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10 dark:hover:text-white"
                                >
                                    <RotateCcw className="h-3.5 w-3.5" />
                                    Reset
                                </button>
                            )}
                        </div>
                    </div>

                    {/* Quick Severity Chips (Mobile < md) */}
                    <div className="no-scrollbar flex items-center gap-1.5 overflow-x-auto pb-0.5 md:hidden">
                        <button
                            type="button"
                            onClick={() => handleSelectChange('severity', '')}
                            className={`min-h-[36px] shrink-0 rounded-xl px-3 py-1 text-[11px] font-extrabold transition ${
                                draftFilters.severity === ''
                                    ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                    : 'bg-slate-100/80 text-slate-600 dark:bg-white/5 dark:text-slate-300'
                            }`}
                        >
                            Semua Tingkat
                        </button>
                        {filterOptions.severities.map((sev) => {
                            const active = draftFilters.severity === sev.value;
                            return (
                                <button
                                    key={sev.value}
                                    type="button"
                                    onClick={() => handleSelectChange('severity', active ? '' : sev.value)}
                                    className={`min-h-[36px] shrink-0 rounded-xl px-3 py-1 text-[11px] font-extrabold transition ${
                                        active
                                            ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                            : 'bg-slate-100/80 text-slate-600 dark:bg-white/5 dark:text-slate-300'
                                    }`}
                                >
                                    {sev.label}
                                </button>
                            );
                        })}
                    </div>

                    <div
                        className={`${
                            mobileFiltersOpen ? 'grid' : 'hidden md:grid'
                        } grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-[repeat(5,minmax(0,1fr))_minmax(0,1.2fr)_minmax(0,1.2fr)]`}
                    >
                        <FilterSelect
                            id="activity-filter-user"
                            label="Pengguna"
                            value={draftFilters.user_id}
                            onChange={(val) => handleSelectChange('user_id', val)}
                            placeholder="Semua Pengguna"
                            isSearchable
                            menuMinWidth={260}
                            options={userOptions}
                        />
                        <FilterSelect
                            id="activity-filter-module"
                            label="Modul"
                            value={draftFilters.module}
                            onChange={(val) => handleSelectChange('module', val)}
                            placeholder="Semua Modul"
                            isSearchable
                            options={filterOptions.modules}
                        />
                        <FilterSelect
                            id="activity-filter-variant"
                            label="Varian BOSP"
                            value={draftFilters.variant}
                            onChange={(val) => handleSelectChange('variant', val)}
                            placeholder="Semua Varian"
                            isSearchable
                            options={filterOptions.variants}
                        />
                        <FilterSelect
                            id="activity-filter-action"
                            label="Jenis Aksi"
                            value={draftFilters.action}
                            onChange={(val) => handleSelectChange('action', val)}
                            placeholder="Semua Aksi"
                            isSearchable
                            options={filterOptions.actions}
                        />
                        <FilterSelect
                            id="activity-filter-severity"
                            label="Tingkat"
                            value={draftFilters.severity}
                            onChange={(val) => handleSelectChange('severity', val)}
                            placeholder="Semua Tingkat"
                            isSearchable
                            options={filterOptions.severities}
                        />
                        <div>
                            <label
                                htmlFor="activity-filter-date-from"
                                className="mb-1 flex items-center gap-1 text-[9.5px] font-bold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500"
                            >
                                <Calendar className="h-3 w-3" />
                                Dari Tanggal
                            </label>
                            <DatePicker
                                id="activity-filter-date-from"
                                value={draftFilters.date_from}
                                onChange={(date) =>
                                    handleSelectChange('date_from', date ? format(date, 'yyyy-MM-dd') : '')
                                }
                                placeholder="Pilih tanggal..."
                                displayFormat="dd MMM yyyy"
                                maxDate={hasValidDateRange ? parsedDateTo : undefined}
                                clearable
                            />
                        </div>
                        <div>
                            <label
                                htmlFor="activity-filter-date-to"
                                className="mb-1 flex items-center gap-1 text-[9.5px] font-bold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500"
                            >
                                <Calendar className="h-3 w-3" />
                                Sampai Tanggal
                            </label>
                            <DatePicker
                                id="activity-filter-date-to"
                                value={draftFilters.date_to}
                                onChange={(date) =>
                                    handleSelectChange('date_to', date ? format(date, 'yyyy-MM-dd') : '')
                                }
                                placeholder="Pilih tanggal..."
                                displayFormat="dd MMM yyyy"
                                minDate={hasValidDateRange ? parsedDateFrom : undefined}
                                clearable
                            />
                        </div>
                    </div>
                </form>

                {/* Tabel Audit Trail */}
                <Surface
                    className="animate-rise"
                    title="Riwayat Aktivitas Kronologis"
                    subtitle={
                        logs.total > 0
                            ? `Menampilkan ${logs.from ?? 0}–${logs.to ?? 0} dari ${logs.total.toLocaleString('id-ID')} entri`
                            : 'Belum ada entri yang cocok dengan filter aktif'
                    }
                    icon={
                        <IconTile tone="ink" size="md">
                            <History />
                        </IconTile>
                    }
                    actions={
                        <div className="flex items-center gap-2">
                            <label
                                htmlFor="activity-filter-per-page"
                                className="text-[10.5px] font-bold text-slate-400 dark:text-slate-500"
                            >
                                Baris/Hal:
                            </label>
                            <div className="w-20">
                                <FilterSelect
                                    id="activity-filter-per-page"
                                    ariaLabel="Jumlah baris per halaman"
                                    value={String(draftFilters.per_page)}
                                    onChange={(val) => handleSelectChange('per_page', Number(val || 25))}
                                    options={PER_PAGE_OPTIONS}
                                    compact
                                />
                            </div>
                        </div>
                    }
                    padding="md"
                >
                    {logs.data.length === 0 ? (
                        <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-slate-200/90 bg-slate-50/60 px-6 py-14 text-center dark:border-white/10 dark:bg-white/[0.02]">
                            <IconTile tone="violet" size="lg">
                                <History />
                            </IconTile>
                            <p className="mt-3 text-[14px] font-extrabold text-slate-800 dark:text-white">
                                Tidak ada log aktivitas ditemukan
                            </p>
                            <p className="mt-1 max-w-md text-[12px] font-medium text-slate-500 dark:text-slate-400">
                                {activeFilterCount > 0
                                    ? 'Coba ubah atau reset filter pencarian Anda untuk melihat riwayat aktivitas lainnya.'
                                    : 'Aktivitas login, perubahan RKAS/BKU, persetujuan, backup, dan manajemen role akan tercatat otomatis di sini.'}
                            </p>
                            {activeFilterCount > 0 && (
                                <button
                                    type="button"
                                    onClick={handleResetFilters}
                                    className="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-slate-900 px-4 py-2 text-[12px] font-extrabold text-lime-300 transition hover:bg-slate-800 dark:bg-lime-400 dark:text-slate-950"
                                >
                                    <RotateCcw className="h-3.5 w-3.5" />
                                    Reset Semua Filter
                                </button>
                            )}
                        </div>
                    ) : (
                        <>
                            {/* Tampilan Android Timeline Card List (< md) */}
                            <div className="md:hidden">
                                <MobileCardList>
                                    {logs.data.map((item, idx) => {
                                        const tone =
                                            item.severity === 'critical'
                                                ? 'rose'
                                                : item.severity === 'warning'
                                                  ? 'amber'
                                                  : 'mint';
                                        const IconComponent =
                                            item.severity === 'critical' || item.severity === 'warning'
                                                ? ShieldAlert
                                                : Activity;

                                        return (
                                            <MobileListItem
                                                key={item.id}
                                                index={idx}
                                                tone={tone}
                                                icon={<IconComponent className="h-5 w-5" />}
                                                title={item.description || item.action_label || item.action}
                                                subtitle={`${item.actor_name || 'Sistem'} · ${item.module_label || item.module || 'Umum'}`}
                                                meta={item.created_at_human || item.created_at_formatted || '-'}
                                                badge={
                                                    <>
                                                        <StatusBadge tone={SEVERITY_TONE[item.severity]} dot={false}>
                                                            {item.severity_label}
                                                        </StatusBadge>
                                                        {item.action_label && (
                                                            <StatusBadge tone="neutral" dot={false}>
                                                                {item.action_label}
                                                            </StatusBadge>
                                                        )}
                                                        {item.variant_label && (
                                                            <StatusBadge
                                                                tone={(item.variant && VARIANT_TONE[item.variant]) || 'info'}
                                                                dot={false}
                                                            >
                                                                {item.variant_label}
                                                            </StatusBadge>
                                                        )}
                                                        {item.status_code !== null && (
                                                            <StatusBadge tone={getStatusTone(item.status_code)} dot={false}>
                                                                HTTP {item.status_code}
                                                            </StatusBadge>
                                                        )}
                                                    </>
                                                }
                                                onClick={() => setSelectedLog(item)}
                                                showChevron
                                            />
                                        );
                                    })}
                                </MobileCardList>
                            </div>

                            {/* Tabel Desktop (>= md) */}
                            <div className="sikas-scroll hidden overflow-x-auto md:block">
                                <table className="w-full min-w-[860px] border-separate border-spacing-y-1.5 text-left">
                                    <thead>
                                        <tr className="text-[9.5px] font-extrabold uppercase tracking-[0.16em] text-slate-400 dark:text-slate-500">
                                            <th className="px-3 py-2">Waktu</th>
                                            <th className="px-3 py-2">Pengguna</th>
                                            <th className="px-3 py-2">Modul &amp; Varian</th>
                                            <th className="px-3 py-2">Aktivitas</th>
                                            <th className="px-3 py-2">IP &amp; Status</th>
                                            <th className="px-3 py-2 text-right">Inspeksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {logs.data.map((item) => {
                                            const statusTone = getStatusTone(item.status_code);

                                            return (
                                                <tr
                                                    key={item.id}
                                                    onClick={() => setSelectedLog(item)}
                                                    className="group cursor-pointer rounded-2xl bg-slate-50/70 transition hover:bg-brand-50/50 dark:bg-white/[0.025] dark:hover:bg-white/[0.06]"
                                                >
                                                    <td className="rounded-l-2xl px-3 py-3 align-top">
                                                        <p className="text-sikas-num whitespace-nowrap text-[11.5px] font-extrabold text-slate-800 dark:text-slate-100">
                                                            {item.created_at_formatted || '-'}
                                                        </p>
                                                        <p className="mt-0.5 whitespace-nowrap text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                                                            {item.created_at_human || ''}
                                                        </p>
                                                    </td>

                                                    <td className="px-3 py-3 align-top">
                                                        <div className="flex items-center gap-2.5">
                                                            <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-slate-900 text-[10.5px] font-extrabold text-lime-300 dark:bg-brand-500/20 dark:text-brand-200">
                                                                {getInitials(item.actor_name)}
                                                            </div>
                                                            <div className="min-w-0">
                                                                <p className="max-w-[160px] truncate text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                                    {item.actor_name}
                                                                </p>
                                                                <p className="max-w-[160px] truncate text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                                                                    {formatRoleLabel(item.actor_role)}
                                                                    {item.actor_username ? ` · @${item.actor_username}` : ''}
                                                                </p>
                                                            </div>
                                                        </div>
                                                    </td>

                                                    <td className="px-3 py-3 align-top">
                                                        <div className="flex flex-col items-start gap-1">
                                                            <span className="text-[11.5px] font-extrabold text-slate-700 dark:text-slate-200">
                                                                {item.module_label}
                                                            </span>
                                                            {item.variant_label ? (
                                                                <StatusBadge
                                                                    tone={
                                                                        (item.variant && VARIANT_TONE[item.variant]) ||
                                                                        'neutral'
                                                                    }
                                                                    dot={false}
                                                                >
                                                                    {item.variant_label}
                                                                </StatusBadge>
                                                            ) : (
                                                                <StatusBadge tone="neutral" dot={false}>
                                                                    Global / Sistem
                                                                </StatusBadge>
                                                            )}
                                                        </div>
                                                    </td>

                                                    <td className="px-3 py-3 align-top">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <StatusBadge tone={SEVERITY_TONE[item.severity]}>
                                                                {item.severity_label}
                                                            </StatusBadge>
                                                            <span className="rounded-lg bg-white/90 px-2 py-0.5 text-[10px] font-extrabold text-slate-600 ring-1 ring-slate-200/80 dark:bg-white/5 dark:text-slate-300 dark:ring-white/10">
                                                                {item.action_label}
                                                            </span>
                                                        </div>
                                                        <p className="mt-1.5 max-w-[360px] text-[12px] font-semibold leading-snug text-slate-700 dark:text-slate-200">
                                                            {item.description}
                                                        </p>
                                                    </td>

                                                    <td className="px-3 py-3 align-top">
                                                        <p className="font-mono text-[11px] font-bold text-slate-600 dark:text-slate-300">
                                                            {item.ip_address || '-'}
                                                        </p>
                                                        <div className="mt-1 flex items-center gap-1.5">
                                                            {item.http_method && (
                                                                <span className="font-mono text-[9.5px] font-extrabold uppercase text-slate-400 dark:text-slate-500">
                                                                    {item.http_method}
                                                                </span>
                                                            )}
                                                            {item.status_code !== null && (
                                                                <StatusBadge tone={statusTone} dot={false}>
                                                                    {item.status_code}
                                                                </StatusBadge>
                                                            )}
                                                        </div>
                                                    </td>

                                                    <td className="rounded-r-2xl px-3 py-3 text-right align-top">
                                                        <button
                                                            type="button"
                                                            onClick={(e) => {
                                                                e.stopPropagation();
                                                                setSelectedLog(item);
                                                            }}
                                                            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200/90 bg-white px-2.5 py-1.5 text-[11px] font-extrabold text-slate-700 shadow-sm transition group-hover:border-brand-300 group-hover:text-brand-700 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:group-hover:border-brand-400/40 dark:group-hover:text-white"
                                                        >
                                                            <Eye className="h-3.5 w-3.5" />
                                                            Detail
                                                        </button>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            {/* Pagination Dock */}
                            {logs.last_page > 1 && (
                                <div className="mt-4 flex flex-col gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between dark:border-white/10">
                                    <p className="text-center text-[11.5px] font-semibold text-slate-500 sm:text-left dark:text-slate-400">
                                        Halaman <strong className="text-slate-800 dark:text-white">{logs.current_page}</strong> dari{' '}
                                        <strong className="text-slate-800 dark:text-white">{logs.last_page}</strong>
                                    </p>

                                    <div className="flex w-full items-center gap-2 sm:w-auto sm:flex-wrap sm:gap-1.5">
                                        <button
                                            type="button"
                                            disabled={!logs.prev_page_url}
                                            onClick={() =>
                                                logs.prev_page_url &&
                                                router.get(logs.prev_page_url, {}, { preserveState: true, preserveScroll: true })
                                            }
                                            className="inline-flex min-h-[44px] flex-1 items-center justify-center gap-1 rounded-xl border border-slate-200/90 bg-white px-3 py-2 text-[11.5px] font-bold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 sm:min-h-0 sm:flex-none sm:py-1.5 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10"
                                        >
                                            <ChevronLeft className="h-3.5 w-3.5" />
                                            Sebelumnya
                                        </button>

                                        {logs.links
                                            .slice(1, -1)
                                            .map((link, idx) => (
                                                <button
                                                    key={`${link.label}-${idx}`}
                                                    type="button"
                                                    disabled={!link.url || link.active}
                                                    onClick={() =>
                                                        link.url &&
                                                        router.get(link.url, {}, { preserveState: true, preserveScroll: true })
                                                    }
                                                    className={`hidden min-w-[32px] rounded-xl px-2.5 py-1.5 text-[11.5px] font-extrabold transition sm:inline-flex sm:items-center sm:justify-center ${
                                                        link.active
                                                            ? 'bg-slate-900 text-lime-300 shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                                            : link.url
                                                              ? 'border border-slate-200/80 bg-white text-slate-600 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                                                              : 'text-slate-400 dark:text-slate-600'
                                                    }`}
                                                >
                                                    {link.label}
                                                </button>
                                            ))}

                                        <button
                                            type="button"
                                            disabled={!logs.next_page_url}
                                            onClick={() =>
                                                logs.next_page_url &&
                                                router.get(logs.next_page_url, {}, { preserveState: true, preserveScroll: true })
                                            }
                                            className="inline-flex min-h-[44px] flex-1 items-center justify-center gap-1 rounded-xl border border-slate-200/90 bg-white px-3 py-2 text-[11.5px] font-bold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 sm:min-h-0 sm:flex-none sm:py-1.5 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10"
                                        >
                                            Berikutnya
                                            <ChevronRight className="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                </div>
                            )}
                        </>
                    )}
                </Surface>
            </div>

            <ActivityLogDetailModal log={selectedLog} onClose={() => setSelectedLog(null)} />
            {canPrune && (
                <ActivityLogPruneModal show={showPruneModal} onClose={() => setShowPruneModal(false)} />
            )}
        </AuthenticatedLayout>
    );
}

function FilterSelect({
    id,
    label,
    ariaLabel,
    value,
    onChange,
    placeholder,
    options,
    isSearchable = false,
    compact = false,
    menuMinWidth,
}: {
    id: string;
    label?: string;
    ariaLabel?: string;
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
    options: SelectOption[];
    isSearchable?: boolean;
    compact?: boolean;
    menuMinWidth?: number;
}) {
    const wrapperRef = useRef<HTMLDivElement>(null);
    const portalHost = useModalPortalHost(wrapperRef);
    const portalStyles = useMemo(
        () =>
            createModalPortalStyles<SelectOption>(
                portalHost,
                wrapperRef,
                compact ? 84 : menuMinWidth ?? 190,
                compact ? undefined : { autoWidth: true, maxWidth: 340 },
            ),
        [portalHost, compact, menuMinWidth],
    );

    const allOptions = useMemo<SelectOption[]>(
        () => (placeholder ? [{ value: '', label: placeholder }, ...options] : options),
        [placeholder, options],
    );

    const selectedOption = useMemo(
        () =>
            allOptions.find((opt) => opt.value === value) ??
            (value ? { value, label: value } : allOptions[0] ?? null),
        [allOptions, value],
    );

    const classNames = useMemo<ClassNamesConfig<SelectOption, false>>(
        () => ({
            container: () => 'relative w-full',
            control: ({ isFocused }) =>
                cn(
                    'flex cursor-pointer items-center rounded-xl border bg-white font-semibold shadow-sm transition dark:bg-white/5',
                    compact ? 'min-h-[34px] px-2.5 py-0.5 text-[11.5px]' : 'min-h-[41px] px-3 py-1.5 text-[12px]',
                    isFocused
                        ? 'border-lime-400 ring-4 ring-lime-200/60 dark:border-lime-400/70 dark:ring-lime-400/10'
                        : 'border-slate-200/90 hover:border-slate-300 dark:border-white/10 dark:hover:border-white/20',
                ),
            valueContainer: () => 'min-w-0 flex-1 overflow-hidden py-0.5 pr-1',
            placeholder: () => 'truncate text-[12px] font-medium text-slate-400 dark:text-slate-500',
            singleValue: ({ data }) =>
                cn(
                    'min-w-0 max-w-full truncate font-semibold',
                    compact ? 'text-[11.5px] font-bold' : 'text-[12px]',
                    data.value === ''
                        ? 'text-slate-500 dark:text-slate-400'
                        : 'text-slate-800 dark:text-white',
                ),
            input: () =>
                'text-[12px] font-semibold text-slate-800 dark:text-white [&_input]:!m-0 [&_input]:!border-0 [&_input]:!p-0 [&_input]:!outline-none [&_input]:!ring-0 [&_input]:!shadow-none',
            indicatorsContainer: () => cn('shrink-0 pl-1', compact ? 'gap-0.5' : 'gap-1'),
            indicatorSeparator: () => (compact ? 'hidden' : 'my-1.5 w-px bg-slate-200 dark:bg-white/10'),
            dropdownIndicator: ({ isFocused }) =>
                cn(
                    'rounded-lg p-0.5 transition',
                    isFocused
                        ? 'text-brand-600 dark:text-lime-300'
                        : 'text-slate-400 hover:text-slate-700 dark:text-slate-500 dark:hover:text-white',
                ),
            menu: () =>
                'my-1.5 overflow-hidden rounded-2xl border border-slate-200/90 bg-white p-1.5 shadow-float dark:border-white/10 dark:bg-[#1A1728]',
            menuList: () => 'sikas-scroll space-y-0.5 overflow-y-auto',
            option: ({ isSelected, isFocused }) =>
                cn(
                    'cursor-pointer rounded-xl px-3 py-2 text-left text-[12px] font-semibold transition',
                    isSelected
                        ? 'bg-pastel-lavender/90 text-brand-800 dark:bg-brand-500/25 dark:text-brand-200'
                        : isFocused
                          ? 'bg-slate-100 text-slate-900 dark:bg-white/10 dark:text-white'
                          : 'text-slate-700 dark:text-slate-200',
                ),
            noOptionsMessage: () => 'px-3 py-3 text-center text-[11px] font-medium text-slate-400 dark:text-slate-500',
        }),
        [compact],
    );

    return (
        <div>
            {label && (
                <label
                    htmlFor={id}
                    className="mb-1 block text-[9.5px] font-bold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500"
                >
                    {label}
                </label>
            )}
            <div ref={wrapperRef} className="relative w-full">
                <Select<SelectOption, false>
                    inputId={id}
                    unstyled
                    isClearable={false}
                    isSearchable={isSearchable}
                    aria-label={ariaLabel ?? label}
                    menuPlacement={compact ? 'auto' : 'bottom'}
                    menuPosition="fixed"
                    menuPortalTarget={portalHost}
                    menuShouldScrollIntoView={false}
                    maxMenuHeight={compact ? MODAL_SELECT_MAX_MENU_HEIGHT : 260}
                    styles={portalStyles}
                    classNames={classNames}
                    options={allOptions}
                    value={selectedOption}
                    placeholder={placeholder}
                    noOptionsMessage={() => 'Opsi tidak ditemukan'}
                    filterOption={(candidate, rawInput) => {
                        const query = rawInput.trim().toLowerCase();
                        if (!query) return true;
                        return (
                            candidate.label.toLowerCase().includes(query) ||
                            Boolean(candidate.data.subLabel?.toLowerCase().includes(query))
                        );
                    }}
                    formatOptionLabel={(opt, { context }) =>
                        opt.subLabel && context === 'menu' ? (
                            <div className="flex flex-col gap-0.5">
                                <span className="truncate text-[12px] font-semibold leading-snug">{opt.label}</span>
                                <span className="truncate font-mono text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                    {opt.subLabel}
                                </span>
                            </div>
                        ) : (
                            <span className="block truncate">{opt.label}</span>
                        )
                    }
                    onChange={(opt) => onChange(opt ? opt.value : '')}
                />
            </div>
        </div>
    );
}
