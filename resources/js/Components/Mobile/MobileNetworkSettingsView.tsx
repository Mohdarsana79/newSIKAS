import IconTile from '@/Components/ui/IconTile';
import PillTabs from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import type { NetworkAccessInfo } from '@/Pages/NetworkSettings/Index';
import { TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { AnimatePresence, motion } from 'framer-motion';
import {
    AlertTriangle,
    BookOpen,
    Check,
    ChevronDown,
    Copy,
    ExternalLink,
    Globe,
    Lock,
    Server,
    ShieldAlert,
    ShieldCheck,
    Wifi,
    WifiOff,
    Zap,
} from 'lucide-react';
import React, { useState } from 'react';

export interface NetworkFeedbackState {
    tone: 'success' | 'error';
    text: string;
    cmd?: string | null;
}

interface MobileNetworkSettingsViewProps {
    netState: NetworkAccessInfo;
    copiedValue: string | null;
    publicUrlInput: string;
    onPublicUrlChange: (value: string) => void;
    forceHttpsInput: boolean;
    onForceHttpsChange: (checked: boolean) => void;
    savingNetwork: boolean;
    openingFirewall: boolean;
    networkFeedback: NetworkFeedbackState | null;
    firewallLabel: string;
    hasCustomDomain: boolean;
    onCopy: (value: string) => void;
    onOpenFirewall: () => void;
    onSaveNetworkSettings: (e: React.FormEvent) => void;
    canWrite?: boolean;
}

type GuideKey = 'lan' | 'ngrok' | 'cloudflare' | 'vps';

/**
 * Tampilan Mobile (< md) halaman Pengaturan Jaringan (Jaringan LAN) bergaya Neo-Bento Dark Emerald:
 * - Hero Dark Emerald menampilkan mode env, port aktif, jumlah alamat LAN, Firewall & status Domain/HTTPS
 * - Segmented Switcher: Akses & Domain | Panduan (4 skenario accordion)
 * - Kartu URL LAN tap-untuk-salin + tombol Buka (44px tap target)
 */
export default function MobileNetworkSettingsView({
    netState,
    copiedValue,
    publicUrlInput,
    onPublicUrlChange,
    forceHttpsInput,
    onForceHttpsChange,
    savingNetwork,
    openingFirewall,
    networkFeedback,
    firewallLabel,
    hasCustomDomain,
    onCopy,
    onOpenFirewall,
    onSaveNetworkSettings,
    canWrite = true,
}: MobileNetworkSettingsViewProps) {
    const [activeTab, setActiveTab] = useState<'access' | 'guide'>('access');
    const [openGuide, setOpenGuide] = useState<GuideKey | null>('lan');

    const toggleGuide = (key: GuideKey) => {
        setOpenGuide((prev) => (prev === key ? null : key));
    };

    const guides: Array<{
        key: GuideKey;
        title: string;
        subtitle: string;
        tone: 'sky' | 'violet' | 'mint' | 'peach';
        badge: string;
        icon: React.ReactNode;
        steps: React.ReactNode[];
    }> = [
        {
            key: 'lan',
            title: '1. Satu Jaringan Sekolah (WiFi / LAN)',
            subtitle: 'Untuk Kepala Sekolah atau laptop bendahara lain tanpa internet publik.',
            tone: 'sky',
            badge: 'Lokal',
            icon: <Wifi className="h-4 w-4" />,
            steps: [
                <span key="1">
                    Pastikan komputer server dan perangkat lain terhubung ke jaringan WiFi atau kabel LAN sekolah yang sama.
                </span>,
                <span key="2">
                    Pastikan status <strong>Windows Firewall</strong> pada port{' '}
                    <code className="font-semibold">{netState.port}</code> berstatus <strong>Terbuka</strong> (ketuk tombol
                    Buka Port di tab Akses jika belum).
                </span>,
                <span key="3">
                    Buka alamat IP lokal yang tercantum di tab <strong>Akses &amp; Domain</strong> melalui browser Chrome/Edge/HP Android.
                </span>,
            ],
        },
        {
            key: 'ngrok',
            title: '2. Uji Coba dari Luar Sekolah (ngrok)',
            subtitle: 'Cocok untuk demo singkat tanpa membeli domain atau menyewa VPS.',
            tone: 'violet',
            badge: 'Sementara',
            icon: <Zap className="h-4 w-4" />,
            steps: [
                <span key="1">
                    Biarkan kolom <strong>URL Domain Publik</strong> kosong dan <strong>FORCE_HTTPS</strong> nonaktif.
                </span>,
                <span key="2">
                    Jalankan tunnel ke port aktif:{' '}
                    <button
                        type="button"
                        onClick={() => onCopy(`ngrok http ${netState.port}`)}
                        className="mt-1 inline-flex items-center gap-1.5 rounded-lg bg-slate-100 px-2 py-1 font-mono text-[10.5px] font-bold text-slate-800 active:scale-95 dark:bg-white/10 dark:text-lime-300"
                    >
                        <span>ngrok http {netState.port}</span>
                        {copiedValue === `ngrok http ${netState.port}` ? (
                            <Check className="h-3 w-3 text-emerald-500" />
                        ) : (
                            <Copy className="h-3 w-3 opacity-60" />
                        )}
                    </button>
                </span>,
                <span key="3">
                    Bagikan link HTTPS yang diberikan <code className="font-semibold">ngrok</code> (alamat berubah setiap tunnel dimulai ulang pada paket gratis).
                </span>,
            ],
        },
        {
            key: 'cloudflare',
            title: '3. Server Sekolah + Cloudflare Tunnel',
            subtitle: 'Disarankan untuk PC sekolah: tanpa IP Publik statis & tanpa setting router.',
            tone: 'mint',
            badge: 'Rekomendasi',
            icon: <Globe className="h-4 w-4" />,
            steps: [
                <span key="1">
                    Beli domain sekolah (mis. <code className="font-semibold">sekolahanda.sch.id</code>) lalu arahkan Nameserver ke akun <strong>Cloudflare</strong> (gratis).
                </span>,
                <span key="2">
                    Pasang <code className="font-semibold">cloudflared</code> di PC server sekolah, lalu buat Tunnel dengan <em>Public Hostname</em>{' '}
                    <code className="font-semibold">sikas.sekolahanda.sch.id</code> →{' '}
                    <code className="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10.5px] dark:bg-white/10">
                        http://localhost:{netState.port}
                    </code>.
                </span>,
                <span key="3">
                    Isi <code className="font-semibold">https://sikas.sekolahanda.sch.id</code> di kolom <strong>URL Domain Publik</strong>. Biarkan <strong>FORCE_HTTPS</strong> nonaktif agar akses IP LAN lokal tetap berjalan berdampingan.
                </span>,
            ],
        },
        {
            key: 'vps',
            title: '4. Windows VPS + Domain Sendiri',
            subtitle: 'Aplikasi dipasang di VPS cloud dengan IP Publik statis & SSL otomatis.',
            tone: 'peach',
            badge: '24 Jam',
            icon: <Server className="h-4 w-4" />,
            steps: [
                <span key="1">
                    Install SIKAS + PostgreSQL di Windows VPS, lalu buat <strong>DNS A Record</strong> domain (<code className="font-semibold">sikas</code> → IP Publik VPS).
                </span>,
                <span key="2">
                    Buka hanya port <code className="font-semibold">80</code> &amp; <code className="font-semibold">443</code> di Firewall VPS (biarkan port{' '}
                    <code className="font-semibold">{netState.port}</code> tertutup dari publik), lalu pasang Reverse Proxy SSL (<strong>Caddy</strong> / Nginx) ke{' '}
                    <code className="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10.5px] dark:bg-white/10">
                        127.0.0.1:{netState.port}
                    </code>.
                </span>,
                <span key="3">
                    Isi URL domain HTTPS lalu aktifkan <strong>Paksa Skema HTTPS (FORCE_HTTPS)</strong>.
                </span>,
            ],
        },
    ];

    return (
        <div className="space-y-3.5 pb-2 md:hidden">
            {/* Neo-Bento Dark Emerald Hero Card */}
            <div className="relative overflow-hidden rounded-[26px] bg-gradient-to-br from-[#064e3b] via-[#047857] to-[#0f766e] p-4 text-white shadow-[0_18px_40px_-14px_rgba(6,78,59,0.48)]">
                <div className="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-lime-300/15 blur-2xl" />
                <div className="pointer-events-none absolute -bottom-14 left-6 h-32 w-32 rounded-full bg-emerald-300/15 blur-2xl" />

                <div className="relative flex items-start justify-between gap-2">
                    <div className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-[0.12em] text-lime-200 backdrop-blur-sm">
                        <Wifi className="h-3 w-3" />
                        <span>
                            {netState.env_location === 'programdata' ? 'Mode Terproteksi (.exe)' : 'Konfigurasi Root'}
                        </span>
                    </div>

                    <span className="inline-flex shrink-0 items-center gap-1 rounded-full border border-white/20 bg-black/20 px-2.5 py-1 font-mono text-[10.5px] font-extrabold text-lime-200 text-sikas-num">
                        Port :{netState.port}
                    </span>
                </div>

                <div className="relative mt-3 flex items-baseline gap-2">
                    <span className="font-mono text-2xl font-extrabold tracking-tight text-sikas-num">
                        {netState.lan_urls.length} Alamat LAN
                    </span>
                    <span className="truncate text-[11px] font-semibold text-emerald-100/85">
                        {netState.lan_urls.length > 0 ? 'Siap dibagikan' : 'Offline LAN'}
                    </span>
                </div>
                <p className="relative mt-0.5 truncate font-mono text-[10.5px] font-medium text-emerald-100/75">
                    Host: {netState.current_host_url}
                </p>

                {/* 2 Glass Micro-Tiles */}
                <div className="relative mt-3.5 grid grid-cols-2 gap-2.5">
                    <div className="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                        <p className="text-[10px] font-bold uppercase tracking-[0.1em] text-emerald-100/80">
                            Firewall
                        </p>
                        <p className="mt-1 truncate text-[13px] font-extrabold text-white">
                            {firewallLabel}
                        </p>
                        <p className="mt-0.5 truncate text-[10px] font-medium text-emerald-100/70">
                            {netState.firewall.rule_name}
                        </p>
                    </div>
                    <div className="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                        <p className="text-[10px] font-bold uppercase tracking-[0.1em] text-emerald-100/80">
                            Domain &amp; HTTPS
                        </p>
                        <p className="mt-1 truncate text-[13px] font-extrabold text-white">
                            {hasCustomDomain ? 'Domain Publik' : 'Otomatis'}
                        </p>
                        <p className="mt-0.5 truncate text-[10px] font-medium text-emerald-100/70">
                            {netState.force_https ? 'FORCE_HTTPS: Aktif' : 'HTTP LAN + Proxy'}
                        </p>
                    </div>
                </div>
            </div>

            {/* Segmented Mode Switcher */}
            <PillTabs
                ariaLabel="Navigasi Pengaturan Jaringan"
                variant="segmented"
                fullWidth
                value={activeTab}
                onChange={(key) => setActiveTab(key as 'access' | 'guide')}
                items={[
                    { key: 'access', label: 'Akses & Domain' },
                    {
                        key: 'guide',
                        label: (
                            <span className="inline-flex items-center gap-1.5">
                                <BookOpen className="h-3.5 w-3.5" />
                                <span>Panduan (4)</span>
                            </span>
                        ),
                    },
                ]}
            />

            {/* Feedback Banner */}
            {networkFeedback && (
                <div
                    className={`rounded-[22px] border px-4 py-3 text-[11.5px] font-semibold shadow-sm ${
                        networkFeedback.tone === 'success'
                            ? 'border-emerald-200 bg-emerald-50/90 text-emerald-800 dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:text-emerald-200'
                            : 'border-rose-200 bg-rose-50/90 text-rose-700 dark:border-rose-500/25 dark:bg-rose-500/10 dark:text-rose-200'
                    }`}
                >
                    <p className="leading-relaxed">{networkFeedback.text}</p>
                    {networkFeedback.cmd && (
                        <div className="mt-2.5 space-y-2">
                            <code className="block break-all select-all rounded-xl bg-slate-900 px-3 py-2.5 font-mono text-[10.5px] text-lime-300">
                                {networkFeedback.cmd}
                            </code>
                            <SecondaryButton
                                type="button"
                                onClick={() => onCopy(networkFeedback.cmd!)}
                                className="min-h-[44px] w-full justify-center"
                            >
                                {copiedValue === networkFeedback.cmd ? 'Perintah Tersalin ✓' : 'Salin Perintah'}
                            </SecondaryButton>
                        </div>
                    )}
                </div>
            )}

            {activeTab === 'access' && (
                <div className="space-y-3.5">
                    {/* Daftar Alamat Jaringan Lokal (LAN / WiFi) */}
                    <div className="rounded-[24px] border border-slate-200/85 bg-white p-4 shadow-[0_8px_24px_-12px_rgba(15,23,42,0.12)] dark:border-white/10 dark:bg-[#191627]">
                        <div className="mb-3 flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2.5">
                                <IconTile tone="mint" size="sm">
                                    <Wifi className="h-4 w-4" />
                                </IconTile>
                                <div>
                                    <h2 className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                        Alamat Jaringan Lokal (LAN)
                                    </h2>
                                    <p className="text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                        Ketuk kartu untuk menyalin tautan WiFi sekolah
                                    </p>
                                </div>
                            </div>
                            <span className="shrink-0 rounded-full bg-emerald-50 px-2 py-0.5 font-mono text-[10px] font-extrabold text-emerald-700 dark:bg-emerald-500/15 dark:text-lime-300">
                                {netState.lan_urls.length} Link
                            </span>
                        </div>

                        {netState.lan_urls.length > 0 ? (
                            <div className="space-y-2.5">
                                {netState.lan_urls.map((lanUrl) => {
                                    const isCopied = copiedValue === lanUrl;
                                    return (
                                        <motion.div
                                            key={lanUrl}
                                            whileTap={TAP_CARD}
                                            role="button"
                                            tabIndex={0}
                                            onClick={() => onCopy(lanUrl)}
                                            onKeyDown={(e) => {
                                                if (e.key === 'Enter' || e.key === ' ') {
                                                    e.preventDefault();
                                                    onCopy(lanUrl);
                                                }
                                            }}
                                            className={`flex min-h-[56px] cursor-pointer items-center justify-between gap-2.5 rounded-2xl border px-3.5 py-2.5 transition-colors ${
                                                isCopied
                                                    ? 'border-emerald-400 bg-emerald-50/85 dark:border-emerald-500/50 dark:bg-emerald-500/15'
                                                    : 'border-slate-200/80 bg-slate-50/80 active:bg-slate-100 dark:border-white/10 dark:bg-white/[0.04]'
                                            }`}
                                        >
                                            <div className="min-w-0 flex-1">
                                                <code className="block break-all font-mono text-[12px] font-bold text-brand-700 dark:text-lime-300">
                                                    {lanUrl}
                                                </code>
                                                <div className="mt-1 flex items-center gap-1.5">
                                                    {isCopied ? (
                                                        <span className="inline-flex items-center gap-1 rounded-full bg-emerald-600 px-2 py-0.5 text-[9.5px] font-extrabold text-white">
                                                            <Check className="h-2.5 w-2.5" />
                                                            Tersalin ke clipboard
                                                        </span>
                                                    ) : (
                                                        <span className="inline-flex items-center gap-1 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                                                            <Copy className="h-3 w-3" />
                                                            Ketuk untuk salin
                                                        </span>
                                                    )}
                                                </div>
                                            </div>

                                            <a
                                                href={lanUrl}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                onClick={(e) => e.stopPropagation()}
                                                aria-label={`Buka ${lanUrl} di tab baru`}
                                                className="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center gap-1 rounded-xl border border-slate-200 bg-white px-2.5 text-[11px] font-bold text-slate-700 shadow-sm active:scale-95 dark:border-white/10 dark:bg-white/10 dark:text-slate-200"
                                            >
                                                <ExternalLink className="h-3.5 w-3.5" />
                                                <span>Buka</span>
                                            </a>
                                        </motion.div>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="flex items-start gap-2.5 rounded-2xl border border-amber-200/80 bg-amber-50/75 p-3.5 text-[11.5px] font-medium text-amber-800 dark:border-amber-500/25 dark:bg-amber-500/10 dark:text-amber-200">
                                <WifiOff className="mt-0.5 h-4 w-4 shrink-0" />
                                <span className="leading-relaxed">
                                    IP jaringan lokal tidak terdeteksi. Pastikan komputer server terhubung ke WiFi/kabel LAN sekolah.
                                </span>
                            </div>
                        )}

                        <p className="mt-3 text-[10.5px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                            Port aktif server: <strong className="text-slate-700 dark:text-slate-200">{netState.port}</strong>. Link dan aset menyesuaikan otomatis saat diakses lewat LAN maupun <code className="font-semibold">ngrok</code> / Cloudflare Tunnel.
                        </p>
                    </div>

                    {/* Kartu Status Windows Firewall */}
                    {netState.firewall.supported && (
                        <div className="rounded-[24px] border border-slate-200/85 bg-white p-4 shadow-[0_8px_24px_-12px_rgba(15,23,42,0.12)] dark:border-white/10 dark:bg-[#191627]">
                            <div className="flex items-start justify-between gap-2.5">
                                <div className="flex items-start gap-2.5">
                                    <IconTile tone={netState.firewall.open === false ? 'amber' : 'sky'} size="sm">
                                        {netState.firewall.open === true ? (
                                            <ShieldCheck className="h-4 w-4" />
                                        ) : (
                                            <ShieldAlert className="h-4 w-4" />
                                        )}
                                    </IconTile>
                                    <div className="min-w-0">
                                        <h2 className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                            Windows Firewall (Port {netState.port})
                                        </h2>
                                        <p className="mt-0.5 text-[11px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                            {netState.firewall.message}
                                        </p>
                                    </div>
                                </div>
                                <StatusBadge
                                    tone={netState.firewall.open === true ? 'success' : netState.firewall.open === false ? 'warning' : 'neutral'}
                                    dot
                                >
                                    {firewallLabel}
                                </StatusBadge>
                            </div>

                            {canWrite && netState.firewall.open !== true && (
                                <motion.div whileTap={TAP_BUTTON} className="mt-3">
                                    <SecondaryButton
                                        type="button"
                                        onClick={onOpenFirewall}
                                        disabled={openingFirewall}
                                        className="min-h-[44px] w-full justify-center"
                                    >
                                        <AlertTriangle className="mr-1.5 h-4 w-4 text-amber-500" />
                                        {openingFirewall ? 'Membuka Port Firewall...' : `Buka Port ${netState.port} Otomatis`}
                                    </SecondaryButton>
                                </motion.div>
                            )}
                        </div>
                    )}

                    {/* Form Domain Publik / Reverse Proxy (Opsional) */}
                    <form
                        onSubmit={onSaveNetworkSettings}
                        className="space-y-3.5 rounded-[24px] border border-slate-200/85 bg-white p-4 shadow-[0_8px_24px_-12px_rgba(15,23,42,0.12)] dark:border-white/10 dark:bg-[#191627]"
                    >
                        <div className="flex items-start gap-2.5">
                            <IconTile tone="peach" size="sm">
                                <Globe className="h-4 w-4" />
                            </IconTile>
                            <div>
                                <h2 className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                    Domain Publik &amp; HTTPS (Opsional)
                                </h2>
                                <p className="mt-0.5 text-[10.5px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                    Isi setelah domain diarahkan lewat <strong>Cloudflare Tunnel</strong> atau <strong>Reverse Proxy</strong>. Kosongkan jika memakai IP LAN atau <code className="font-semibold">ngrok</code>.
                                </p>
                            </div>
                        </div>

                        <div>
                            <InputLabel htmlFor="mobile_public_app_url" value="URL Domain Publik (Opsional)" />
                            <TextInput
                                id="mobile_public_app_url"
                                type="url"
                                value={publicUrlInput}
                                onChange={(e) => onPublicUrlChange(e.target.value)}
                                placeholder="https://sikas.sekolahanda.sch.id"
                                className="mt-1 block min-h-[44px] w-full"
                                disabled={!canWrite || savingNetwork}
                            />
                        </div>

                        <label className={`flex min-h-[44px] items-start gap-3 rounded-2xl border border-slate-200/80 bg-slate-50/75 p-3.5 dark:border-white/10 dark:bg-white/[0.03] ${canWrite ? 'cursor-pointer' : 'cursor-not-allowed opacity-75'}`}>
                            <input
                                type="checkbox"
                                checked={forceHttpsInput}
                                onChange={(e) => onForceHttpsChange(e.target.checked)}
                                disabled={!canWrite || savingNetwork}
                                className="mt-0.5 h-5 w-5 shrink-0 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                            />
                            <span className="text-[11px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                                <strong className="flex items-center gap-1.5 text-slate-800 dark:text-slate-100">
                                    <Lock className="h-3.5 w-3.5 text-emerald-600 dark:text-lime-300" />
                                    <span>Paksa Skema HTTPS (FORCE_HTTPS)</span>
                                </strong>
                                Aktifkan hanya jika seluruh akses wajib HTTPS. Biarkan nonaktif bila masih mengakses lewat IP LAN HTTP dan proxy HTTPS bersamaan.
                            </span>
                        </label>

                        {canWrite && (
                            <PrimaryButton
                                type="submit"
                                disabled={savingNetwork}
                                className="min-h-[44px] w-full justify-center"
                            >
                                {savingNetwork ? 'Menyimpan...' : 'Simpan Pengaturan Jaringan'}
                            </PrimaryButton>
                        )}
                    </form>
                </div>
            )}

            {activeTab === 'guide' && (
                <div className="space-y-2.5">
                    {guides.map((guide) => {
                        const isOpen = openGuide === guide.key;
                        return (
                            <div
                                key={guide.key}
                                className="overflow-hidden rounded-[22px] border border-slate-200/85 bg-white shadow-[0_6px_18px_-10px_rgba(15,23,42,0.1)] dark:border-white/10 dark:bg-[#191627]"
                            >
                                <button
                                    type="button"
                                    onClick={() => toggleGuide(guide.key)}
                                    aria-expanded={isOpen}
                                    className="flex min-h-[56px] w-full items-center justify-between gap-2.5 px-4 py-3 text-left transition-colors active:bg-slate-50 dark:active:bg-white/[0.03]"
                                >
                                    <div className="flex min-w-0 flex-1 items-center gap-2.5">
                                        <IconTile tone={guide.tone} size="sm">
                                            {guide.icon}
                                        </IconTile>
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center gap-1.5">
                                                <h3 className="truncate text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                                    {guide.title}
                                                </h3>
                                                <span className="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-slate-600 dark:bg-white/10 dark:text-slate-300">
                                                    {guide.badge}
                                                </span>
                                            </div>
                                            <p className="mt-0.5 line-clamp-1 text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                                {guide.subtitle}
                                            </p>
                                        </div>
                                    </div>
                                    <ChevronDown
                                        className={`h-4 w-4 shrink-0 text-slate-400 transition-transform duration-200 ${
                                            isOpen ? 'rotate-180 text-emerald-600 dark:text-lime-300' : ''
                                        }`}
                                    />
                                </button>

                                <AnimatePresence initial={false}>
                                    {isOpen && (
                                        <motion.div
                                            initial={{ height: 0, opacity: 0 }}
                                            animate={{ height: 'auto', opacity: 1 }}
                                            exit={{ height: 0, opacity: 0 }}
                                            transition={{ duration: 0.2 }}
                                            className="overflow-hidden border-t border-slate-100 dark:border-white/10"
                                        >
                                            <ol className="list-decimal space-y-2 px-4 py-3.5 pl-8 text-[11.5px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                                                {guide.steps.map((step, idx) => (
                                                    <li key={idx}>{step}</li>
                                                ))}
                                            </ol>
                                        </motion.div>
                                    )}
                                </AnimatePresence>
                            </div>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
