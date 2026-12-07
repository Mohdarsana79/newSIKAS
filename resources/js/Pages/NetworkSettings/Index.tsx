import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { useEffect, useRef, useState } from 'react';
import PageHeader from '@/Components/ui/PageHeader';
import Surface from '@/Components/ui/Surface';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import StatCard from '@/Components/StatCard';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import MobileNetworkSettingsView, { type NetworkFeedbackState } from '@/Components/Mobile/MobileNetworkSettingsView';
import usePermission from '@/Hooks/usePermission';
import { extractAxiosErrorData, extractAxiosErrorMessage } from '@/lib/axiosError';

export interface NetworkAccessInfo {
    port: number;
    lan_urls: string[];
    current_host_url: string;
    app_url: string;
    force_https: boolean;
    trusted_proxies: string;
    env_location: 'programdata' | 'root';
    firewall: {
        supported: boolean;
        open: boolean | null;
        rule_name: string;
        message: string;
    };
}

interface NetworkSettingsPageProps {
    networkAccess: NetworkAccessInfo;
}

function isLocalOrPrivateHost(hostname: string): boolean {
    const normalized = hostname.toLowerCase().replace(/^\[|\]$/g, '');
    if (normalized === 'localhost' || normalized === '127.0.0.1' || normalized === '::1' || normalized === '0.0.0.0') {
        return true;
    }

    const ipv4Match = normalized.match(/^(\d{1,3})\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})$/);
    if (!ipv4Match) {
        return false;
    }

    const [a, b] = [Number(ipv4Match[1]), Number(ipv4Match[2])];
    return (
        a === 10 ||
        a === 127 ||
        (a === 192 && b === 168) ||
        (a === 172 && b >= 16 && b <= 31) ||
        (a === 169 && b === 254)
    );
}

function isPublicDomainUrl(url: string | null | undefined): boolean {
    if (!url) {
        return false;
    }
    try {
        const parsed = new URL(url);
        return (parsed.protocol === 'http:' || parsed.protocol === 'https:') && !isLocalOrPrivateHost(parsed.hostname);
    } catch {
        return false;
    }
}

export default function NetworkSettingsIndex({ networkAccess }: NetworkSettingsPageProps) {
    const { canWrite: canWriteModule } = usePermission();
    const canWrite = canWriteModule('network_settings');
    const [netState, setNetState] = useState<NetworkAccessInfo>(networkAccess);
    const [copiedValue, setCopiedValue] = useState<string | null>(null);
    const [publicUrlInput, setPublicUrlInput] = useState(
        isPublicDomainUrl(networkAccess.app_url) ? networkAccess.app_url : '',
    );
    const [forceHttpsInput, setForceHttpsInput] = useState(Boolean(networkAccess.force_https));
    const [savingNetwork, setSavingNetwork] = useState(false);
    const [openingFirewall, setOpeningFirewall] = useState(false);
    const [networkFeedback, setNetworkFeedback] = useState<NetworkFeedbackState | null>(null);
    const copyTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => {
        return () => {
            if (copyTimerRef.current) {
                clearTimeout(copyTimerRef.current);
            }
        };
    }, []);

    const markCopied = (valueToCopy: string) => {
        setCopiedValue(valueToCopy);
        if (copyTimerRef.current) {
            clearTimeout(copyTimerRef.current);
        }
        copyTimerRef.current = setTimeout(() => {
            setCopiedValue((prev) => (prev === valueToCopy ? null : prev));
        }, 2000);
    };

    const handleCopy = async (valueToCopy: string) => {
        try {
            if (navigator.clipboard?.writeText) {
                await navigator.clipboard.writeText(valueToCopy);
                markCopied(valueToCopy);
                return;
            }
        } catch {
            // Lanjut ke fallback execCommand (berguna di Android lewat HTTP LAN non-HTTPS)
        }

        try {
            const textarea = document.createElement('textarea');
            textarea.value = valueToCopy;
            textarea.setAttribute('readonly', '');
            textarea.style.position = 'fixed';
            textarea.style.opacity = '0';
            textarea.style.pointerEvents = 'none';
            document.body.appendChild(textarea);
            textarea.select();
            textarea.setSelectionRange(0, valueToCopy.length);
            const copied = document.execCommand('copy');
            document.body.removeChild(textarea);
            if (copied) {
                markCopied(valueToCopy);
                return;
            }
        } catch {
            // Fallback terakhir ke prompt manual
        }

        window.prompt('Salin teks berikut:', valueToCopy);
    };

    const handleSaveNetworkSettings = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!canWrite) return;
        setSavingNetwork(true);
        setNetworkFeedback(null);

        try {
            const res = await axios.post(route('network-settings.update'), {
                app_url: publicUrlInput.trim() === '' ? null : publicUrlInput.trim(),
                force_https: forceHttpsInput,
            });
            if (res.data?.networkAccess) {
                const updated = res.data.networkAccess as NetworkAccessInfo;
                setNetState(updated);
                setPublicUrlInput(isPublicDomainUrl(updated.app_url) ? updated.app_url : '');
                setForceHttpsInput(Boolean(updated.force_https));
            }
            setNetworkFeedback({
                tone: 'success',
                text: res.data?.message || 'Pengaturan akses jaringan berhasil disimpan.',
            });
        } catch (err: unknown) {
            setNetworkFeedback({
                tone: 'error',
                text: extractAxiosErrorMessage(err, 'Gagal menyimpan pengaturan jaringan.'),
            });
        } finally {
            setSavingNetwork(false);
        }
    };

    const handleOpenFirewall = async () => {
        if (!canWrite) return;
        setOpeningFirewall(true);
        setNetworkFeedback(null);

        try {
            const res = await axios.post(route('network-settings.firewall-open'));
            if (res.data?.firewall) {
                setNetState((prev) => ({ ...prev, firewall: res.data.firewall }));
            }
            setNetworkFeedback({
                tone: 'success',
                text: res.data?.message || 'Port firewall berhasil dibuka.',
            });
        } catch (err: unknown) {
            const data = extractAxiosErrorData<{
                message?: string;
                manual_command?: string;
                firewall?: NetworkAccessInfo['firewall'];
            }>(err);
            if (data?.firewall) {
                setNetState((prev) => ({ ...prev, firewall: data.firewall! }));
            }
            setNetworkFeedback({
                tone: 'error',
                text: extractAxiosErrorMessage(err, 'Gagal membuka port firewall otomatis.'),
                cmd: data?.manual_command || null,
            });
        } finally {
            setOpeningFirewall(false);
        }
    };

    const firewallLabel = !netState.firewall.supported
        ? 'Non-Windows'
        : netState.firewall.open === true
          ? 'Terbuka'
          : netState.firewall.open === false
            ? 'Perlu Izin'
            : 'Tidak Diketahui';

    const hasCustomDomain = isPublicDomainUrl(netState.app_url);

    return (
        <AuthenticatedLayout>
            <Head title="Pengaturan Jaringan" />

            <MobileNetworkSettingsView
                netState={netState}
                copiedValue={copiedValue}
                publicUrlInput={publicUrlInput}
                onPublicUrlChange={setPublicUrlInput}
                forceHttpsInput={forceHttpsInput}
                onForceHttpsChange={setForceHttpsInput}
                savingNetwork={savingNetwork}
                openingFirewall={openingFirewall}
                networkFeedback={networkFeedback}
                firewallLabel={firewallLabel}
                hasCustomDomain={hasCustomDomain}
                onCopy={handleCopy}
                onOpenFirewall={handleOpenFirewall}
                onSaveNetworkSettings={handleSaveNetworkSettings}
                canWrite={canWrite}
            />

            <div className="hidden space-y-5 md:block">
                <PageHeader
                    title="Pengaturan Jaringan"
                    subtitle="Kelola alamat akses jaringan lokal (WiFi/LAN sekolah), izin Windows Firewall, serta domain publik / HTTPS untuk akses jarak jauh."
                    breadcrumb={[
                        { label: 'Sistem' },
                        { label: 'Pengaturan Jaringan' },
                    ]}
                    badge={
                        <StatusBadge tone={netState.firewall.open === false ? 'warning' : 'success'} dot>
                            {netState.env_location === 'programdata' ? 'Mode Terproteksi (.exe)' : 'Mode Konfigurasi Root'}
                        </StatusBadge>
                    }
                />

                {/* 4 Kartu Ringkasan Status */}
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div className="animate-rise" style={{ animationDelay: '0ms' }}>
                        <StatCard
                            tone="violet"
                            title="PORT SERVER AKTIF"
                            value={`:${netState.port}`}
                            description={`Host saat ini: ${netState.current_host_url}`}
                            icon={
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M5 12h14M12 5l7 7-7 7" />
                                </svg>
                            }
                        />
                    </div>
                    <div className="animate-rise" style={{ animationDelay: '70ms' }}>
                        <StatCard
                            tone="mint"
                            title="IP JARINGAN LOKAL"
                            value={`${netState.lan_urls.length} Alamat`}
                            description={netState.lan_urls[0] || 'Belum terhubung ke WiFi/LAN'}
                            icon={
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.14 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0" />
                                </svg>
                            }
                        />
                    </div>
                    <div className="animate-rise" style={{ animationDelay: '140ms' }}>
                        <StatCard
                            tone={netState.firewall.open === false ? 'amber' : 'sky'}
                            title="WINDOWS FIREWALL"
                            value={firewallLabel}
                            description={`Aturan: ${netState.firewall.rule_name}`}
                            icon={
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                </svg>
                            }
                        />
                    </div>
                    <div className="animate-rise" style={{ animationDelay: '210ms' }}>
                        <StatCard
                            tone="peach"
                            title="DOMAIN & HTTPS"
                            value={hasCustomDomain ? 'Domain Publik' : 'Otomatis (Dinamis)'}
                            description={netState.force_https ? 'FORCE_HTTPS: Aktif' : 'Mendukung HTTP LAN & HTTPS Proxy'}
                            icon={
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" />
                                </svg>
                            }
                        />
                    </div>
                </div>

                {/* Panel Utama Pengaturan Jaringan */}
                <div className="animate-rise" style={{ animationDelay: '240ms' }}>
                    <Surface
                        title="Akses Jaringan Sekolah & Mode Online"
                        subtitle="Bagikan tautan LAN ke Kepala Sekolah atau perangkat lain dalam satu jaringan, atau konfigurasikan domain tetap tanpa menyunting file .env manual."
                        icon={
                            <IconTile tone="mint" size="md">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" />
                                </svg>
                            </IconTile>
                        }
                    >
                        <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                            {/* Kolom 1: Link Akses Jaringan Sekolah (LAN) & Status Firewall */}
                            <div className="space-y-4">
                                <div>
                                    <p className="text-[11px] font-extrabold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">
                                        Alamat Akses Jaringan Lokal (LAN / WiFi Sekolah)
                                    </p>
                                    {netState.lan_urls.length > 0 ? (
                                        <div className="mt-2 space-y-2">
                                            {netState.lan_urls.map((lanUrl) => (
                                                <div
                                                    key={lanUrl}
                                                    className="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-slate-100 bg-slate-50/80 px-3.5 py-2.5 dark:border-white/10 dark:bg-white/[0.03]"
                                                >
                                                    <code className="break-all select-all text-[12px] font-bold text-brand-600 dark:text-brand-300">
                                                        {lanUrl}
                                                    </code>
                                                    <SecondaryButton
                                                        type="button"
                                                        onClick={() => handleCopy(lanUrl)}
                                                        className="shrink-0 !py-1 !px-3 !text-[10.5px]"
                                                    >
                                                        {copiedValue === lanUrl ? 'Tersalin ✓' : 'Salin Link'}
                                                    </SecondaryButton>
                                                </div>
                                            ))}
                                        </div>
                                    ) : (
                                        <div className="mt-2 rounded-2xl border border-amber-200/70 bg-amber-50/60 px-3.5 py-2.5 text-[11px] font-medium text-amber-700 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-300">
                                            IP jaringan lokal tidak terdeteksi. Pastikan komputer terhubung ke WiFi/kabel LAN sekolah.
                                        </div>
                                    )}
                                    <p className="mt-2 text-[10.5px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                        Port aktif server: <strong className="text-slate-700 dark:text-slate-200">{netState.port}</strong>. Aplikasi otomatis menyesuaikan link dan aset tanpa perlu mengubah kode saat diakses lewat LAN maupun <code className="font-semibold">ngrok</code> / Cloudflare Tunnel.
                                    </p>
                                </div>

                                {netState.firewall.supported && (
                                    <div className="rounded-2xl border border-slate-100 bg-slate-50/70 p-3.5 dark:border-white/10 dark:bg-white/[0.02]">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="min-w-0 flex-1">
                                                <p className="text-[11.5px] font-extrabold text-slate-800 dark:text-slate-100">
                                                    Status Windows Firewall (Port {netState.port})
                                                </p>
                                                <p className="mt-0.5 text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                                    {netState.firewall.message}
                                                </p>
                                            </div>
                                            {canWrite && netState.firewall.open !== true && (
                                                <SecondaryButton
                                                    type="button"
                                                    onClick={handleOpenFirewall}
                                                    disabled={openingFirewall}
                                                    className="shrink-0"
                                                >
                                                    {openingFirewall ? 'Membuka...' : `Buka Port ${netState.port}`}
                                                </SecondaryButton>
                                            )}
                                        </div>
                                    </div>
                                )}
                            </div>

                            {/* Kolom 2: Pengaturan Opsional Domain Publik / Tunnel */}
                            <form
                                onSubmit={handleSaveNetworkSettings}
                                className="space-y-3.5 rounded-2xl border border-slate-100 bg-slate-50/50 p-4 dark:border-white/10 dark:bg-white/[0.02]"
                            >
                                <div>
                                    <p className="text-[11px] font-extrabold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">
                                        Domain Publik / Reverse Proxy (Opsional)
                                    </p>
                                    <p className="mt-0.5 text-[10.5px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                        Isi setelah domain diarahkan ke server lewat <strong>Cloudflare Tunnel</strong> atau <strong>DNS + Reverse Proxy (Caddy/Nginx)</strong>. Mengisi kolom ini saja tidak otomatis meng-onlinekan domain. Kosongkan bila memakai IP LAN atau URL acak <code className="font-semibold">ngrok</code>.
                                    </p>
                                </div>

                                <div>
                                    <InputLabel htmlFor="public_app_url" value="URL Domain Publik (Opsional)" />
                                    <TextInput
                                        id="public_app_url"
                                        type="url"
                                        value={publicUrlInput}
                                        onChange={(e) => setPublicUrlInput(e.target.value)}
                                        placeholder="https://sikas.sekolahanda.sch.id"
                                        className="mt-1 block w-full"
                                        disabled={!canWrite || savingNetwork}
                                    />
                                </div>

                                <label className={`flex items-start gap-2.5 rounded-xl border border-slate-100 bg-white/70 p-3 dark:border-white/10 dark:bg-white/[0.02] ${canWrite ? 'cursor-pointer' : 'cursor-not-allowed opacity-75'}`}>
                                    <input
                                        type="checkbox"
                                        checked={forceHttpsInput}
                                        onChange={(e) => setForceHttpsInput(e.target.checked)}
                                        disabled={!canWrite || savingNetwork}
                                        className="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                                    />
                                    <span className="text-[10.5px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                                        <strong className="block text-slate-800 dark:text-slate-100">
                                            Paksa Skema HTTPS (FORCE_HTTPS)
                                        </strong>
                                        Aktifkan hanya jika seluruh akses wajib HTTPS. Biarkan nonaktif bila masih mengakses lewat IP LAN HTTP dan proxy HTTPS bersamaan.
                                    </span>
                                </label>

                                {canWrite && (
                                    <div className="flex justify-end">
                                        <PrimaryButton type="submit" disabled={savingNetwork}>
                                            {savingNetwork ? 'Menyimpan...' : 'Simpan Pengaturan Jaringan'}
                                        </PrimaryButton>
                                    </div>
                                )}
                            </form>
                        </div>

                        {networkFeedback && (
                            <div
                                className={`mt-4 rounded-2xl border px-4 py-3 text-[11px] font-semibold ${
                                    networkFeedback.tone === 'success'
                                        ? 'border-emerald-200 bg-emerald-50/70 text-emerald-700 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-300'
                                        : 'border-rose-200 bg-pastel-rose/60 text-rose-600 dark:border-rose-500/20 dark:bg-rose-500/10 dark:text-rose-300'
                                }`}
                            >
                                <p>{networkFeedback.text}</p>
                                {networkFeedback.cmd && (
                                    <div className="mt-2 flex flex-col gap-2 sm:flex-row sm:items-center">
                                        <code className="flex-1 select-all rounded-lg bg-slate-900 px-3 py-2 text-[10px] font-mono text-lime-300">
                                            {networkFeedback.cmd}
                                        </code>
                                        <SecondaryButton
                                            type="button"
                                            onClick={() => handleCopy(networkFeedback.cmd!)}
                                            className="shrink-0 !py-1.5 !px-3 !text-[10.5px]"
                                        >
                                            {copiedValue === networkFeedback.cmd ? 'Tersalin ✓' : 'Salin Perintah'}
                                        </SecondaryButton>
                                    </div>
                                )}
                            </div>
                        )}
                    </Surface>
                </div>

                {/* Panduan Singkat Penggunaan */}
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 animate-rise" style={{ animationDelay: '300ms' }}>
                    <Surface
                        title="1. Akses Satu Jaringan Sekolah (WiFi / LAN)"
                        subtitle="Untuk Kepala Sekolah atau laptop bendahara lain tanpa internet publik."
                        icon={
                            <IconTile tone="sky" size="md">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M3 15a4 4 0 004 4h9a5 5 0 10-.1-9.999 5.002 5.002 0 10-9.78 2.096A4.001 4.001 0 003 15z" />
                                </svg>
                            </IconTile>
                        }
                    >
                        <ol className="list-decimal space-y-1.5 pl-4 text-[11px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                            <li>Pastikan komputer server dan perangkat lain terhubung ke jaringan WiFi atau kabel LAN sekolah yang sama.</li>
                            <li>Pastikan status <strong>Windows Firewall</strong> pada port <code className="font-semibold">{netState.port}</code> berstatus <strong>Terbuka</strong> (klik tombol Buka Port di atas jika belum).</li>
                            <li>Buka alamat IP lokal yang tercantum di atas melalui browser Chrome/Edge/HP Android.</li>
                        </ol>
                    </Surface>

                    <Surface
                        title="2. Uji Coba Cepat dari Luar Sekolah (ngrok)"
                        subtitle="Cocok untuk demo singkat tanpa membeli domain atau menyewa VPS."
                        icon={
                            <IconTile tone="violet" size="md">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                </svg>
                            </IconTile>
                        }
                    >
                        <ol className="list-decimal space-y-1.5 pl-4 text-[11px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                            <li>Biarkan kolom <strong>URL Domain Publik</strong> kosong dan <strong>FORCE_HTTPS</strong> nonaktif.</li>
                            <li>Jalankan tunnel mengarah ke port aktif server: <code className="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10.5px] dark:bg-white/10">ngrok http {netState.port}</code>.</li>
                            <li>Bagikan link HTTPS yang diberikan <code className="font-semibold">ngrok</code> (alamat berubah setiap tunnel dimulai ulang pada paket gratis).</li>
                        </ol>
                    </Surface>

                    <Surface
                        title="3. Server Sekolah + Domain (Cloudflare Tunnel)"
                        subtitle="Disarankan untuk PC sekolah: tidak perlu IP Publik statis & tanpa setting router."
                        icon={
                            <IconTile tone="mint" size="md">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4" />
                                </svg>
                            </IconTile>
                        }
                    >
                        <ol className="list-decimal space-y-1.5 pl-4 text-[11px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                            <li>Beli domain sekolah (mis. <code className="font-semibold">sekolahanda.sch.id</code>) lalu arahkan Nameserver ke akun <strong>Cloudflare</strong> (gratis).</li>
                            <li>Pasang <code className="font-semibold">cloudflared</code> di PC server sekolah, lalu buat Tunnel dengan <em>Public Hostname</em> <code className="font-semibold">sikas.sekolahanda.sch.id</code> → <code className="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10.5px] dark:bg-white/10">http://localhost:{netState.port}</code>.</li>
                            <li>Isi <code className="font-semibold">https://sikas.sekolahanda.sch.id</code> di kolom <strong>URL Domain Publik</strong> di atas. Biarkan <strong>FORCE_HTTPS</strong> nonaktif agar akses IP LAN lokal tetap berjalan berdampingan.</li>
                        </ol>
                    </Surface>

                    <Surface
                        title="4. Windows VPS + Domain Sendiri (Online 24 Jam)"
                        subtitle="Aplikasi dipasang di VPS cloud dengan IP Publik statis & SSL otomatis."
                        icon={
                            <IconTile tone="peach" size="md">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01" />
                                </svg>
                            </IconTile>
                        }
                    >
                        <ol className="list-decimal space-y-1.5 pl-4 text-[11px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                            <li>Install SIKAS + PostgreSQL di Windows VPS, lalu buat <strong>DNS A Record</strong> domain (<code className="font-semibold">sikas</code> → IP Publik VPS).</li>
                            <li>Buka hanya port <code className="font-semibold">80</code> &amp; <code className="font-semibold">443</code> di Firewall VPS (biarkan port <code className="font-semibold">{netState.port}</code> tertutup dari publik), lalu pasang Reverse Proxy SSL (mis. <strong>Caddy</strong> / Nginx) mengarah ke <code className="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10.5px] dark:bg-white/10">127.0.0.1:{netState.port}</code>.</li>
                            <li>Isi URL domain HTTPS di atas lalu aktifkan <strong>Paksa Skema HTTPS (FORCE_HTTPS)</strong>. Untuk data ARKAS di VPS, gunakan fitur upload <code className="font-semibold">arkas.db</code> di menu konfigurasi ARKAS.</li>
                        </ol>
                    </Surface>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
