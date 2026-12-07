import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import TabReguler from './TabReguler';
import PageHeader from '@/Components/ui/PageHeader';
import PillTabs from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';

export default function Index({ auth }: { auth: any }) {
    const routePrefix = usePage<any>().props.routePrefix || '';

    let activeTab = 'reguler';
    if (routePrefix === 'silpa-') activeTab = 'silpa';
    else if (routePrefix === 'kinerja-') activeTab = 'kinerja';
    else if (routePrefix === 'kinerja-silpa-') activeTab = 'kinerja_silpa';
    else if (routePrefix === 'bosda-') activeTab = 'bosda';

    const variantOptions = [
        { key: 'reguler', shortLabel: 'Reguler', label: 'BOSP Reguler', routeName: 'laporan.index' },
        { key: 'kinerja', shortLabel: 'Kinerja', label: 'BOSP Kinerja', routeName: 'kinerja-laporan.index' },
        { key: 'silpa', shortLabel: 'SiLPA Reg', label: 'SiLPA BOSP Reguler', routeName: 'silpa-laporan.index' },
        { key: 'kinerja_silpa', shortLabel: 'SiLPA Kin', label: 'SiLPA BOSP Kinerja', routeName: 'kinerja-silpa-laporan.index' },
        { key: 'bosda', shortLabel: 'BOSDA', label: 'BOS Daerah', routeName: 'bosda-laporan.index' },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Manajemen Laporan" />

            <div className="space-y-3 md:space-y-4">
                {/* Strip Switcher Varian BOSP ringkas khusus Android (< md) */}
                <div className="no-scrollbar -mx-1 flex items-center gap-1.5 overflow-x-auto px-1 md:hidden">
                    {variantOptions.map((item) => {
                        const isActive = activeTab === item.key;
                        return (
                            <button
                                key={item.key}
                                type="button"
                                onClick={() => {
                                    if (!isActive) router.visit(route(item.routeName));
                                }}
                                className={`min-h-[36px] shrink-0 rounded-full px-3.5 py-1.5 text-[11.5px] font-extrabold transition ${
                                    isActive
                                        ? 'bg-[#064e3b] text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                        : 'border border-slate-200/80 bg-white text-slate-600 dark:border-white/10 dark:bg-[#191627] dark:text-slate-300'
                                }`}
                            >
                                {item.shortLabel}
                            </button>
                        );
                    })}
                </div>

                <PageHeader
                    className="animate-rise hidden md:block"
                    breadcrumb={[
                        { label: 'Dashboard' },
                        { label: 'Fitur Pelengkap' },
                        { label: 'Laporan' },
                    ]}
                    title="Laporan & Pertanggungjawaban"
                    badge={
                        <StatusBadge tone="violet" dot={false}>
                            SPJ
                        </StatusBadge>
                    }
                    subtitle="Kelola dokumen SPMTH, SPTJ, SP2B, dan laporan keuangan lainnya dalam satu tempat."
                />

                <div className="animate-rise hidden md:block" style={{ animationDelay: '60ms' }}>
                    <Surface padding="sm">
                        <PillTabs
                            ariaLabel="Varian BOSP Laporan"
                            variant="solid"
                            value={activeTab}
                            items={variantOptions.map((v) => ({ key: v.key, label: v.label }))}
                            onChange={(key) => {
                                const found = variantOptions.find((v) => v.key === key);
                                if (found && activeTab !== found.key) {
                                    router.visit(route(found.routeName));
                                }
                            }}
                        />
                    </Surface>
                </div>

                <div className="animate-rise" style={{ animationDelay: '120ms' }}>
                    <TabReguler auth={auth} />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
