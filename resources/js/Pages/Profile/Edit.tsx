import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import BottomSheet from '@/Components/Mobile/BottomSheet';
import { MobileCardList, MobileListItem } from '@/Components/Mobile/MobileCardList';
import MobileHealthGauge from '@/Components/Mobile/MobileHealthGauge';
import IconTile from '@/Components/ui/IconTile';
import PageHeader from '@/Components/ui/PageHeader';
import StatusBadge from '@/Components/ui/StatusBadge';
import useColorMode from '@/Hooks/useColorMode';
import { AiLlmConfig, PageProps } from '@/types';
import { Head, Link } from '@inertiajs/react';
import {
    Brain,
    Building2,
    KeyRound,
    LockKeyhole,
    LogOut,
    Moon,
    ShieldCheck,
    Sun,
    UserRound,
    Volume2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import AiLlmProviderForm from './Partials/AiLlmProviderForm';
import AiVoiceApiForm from './Partials/AiVoiceApiForm';
import ProfileHeroCard from './Partials/ProfileHeroCard';
import SecurityCodeForm from './Partials/SecurityCodeForm';
import UpdatePasswordForm from './Partials/UpdatePasswordForm';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm';

type ProfileMobileSheet = 'biodata' | 'password' | 'deepseek' | 'voice' | 'security' | null;

export default function Edit({
    auth,
    sekolah,
    mustVerifyEmail,
    status,
    hasDeepSeekKey = false,
    ttsProvider = 'browser',
    hasGeminiKey = false,
    hasOpenAiKey = false,
    aiLlmConfig,
}: PageProps<{
    mustVerifyEmail: boolean;
    status?: string;
    hasDeepSeekKey?: boolean;
    ttsProvider?: 'browser' | 'edge' | 'gemini' | 'openai';
    hasGeminiKey?: boolean;
    hasOpenAiKey?: boolean;
    aiLlmConfig?: AiLlmConfig;
}>) {
    const hasAiConfigured = Boolean(aiLlmConfig?.isConfigured ?? hasDeepSeekKey);
    const activeAiSummary = aiLlmConfig?.activeSummary;
    const isNeuralVoiceActive =
        ttsProvider === 'edge' ||
        (ttsProvider === 'gemini' && hasGeminiKey) ||
        (ttsProvider === 'openai' && hasOpenAiKey);
    const [securityEnabled, setSecurityEnabled] = useState(
        Boolean(auth.user.is_security_code_enabled),
    );
    const [activeSheet, setActiveSheet] = useState<ProfileMobileSheet>(null);
    const [colorMode, setColorMode] = useColorMode();
    const isDark = colorMode === 'dark';

    useEffect(() => {
        setSecurityEnabled(Boolean(auth.user.is_security_code_enabled));
    }, [auth.user.is_security_code_enabled]);

    // Hitung skor kesiapan akun & keamanan (ala Financial Health 92% Finora)
    const readinessChecks = [
        Boolean(auth.user.name && auth.user.email),
        Boolean(sekolah?.nama_sekolah),
        !mustVerifyEmail || Boolean(auth.user.email_verified_at),
        Boolean(securityEnabled),
        Boolean(hasAiConfigured),
    ];
    const readinessScore = Math.round(
        (readinessChecks.filter(Boolean).length / readinessChecks.length) * 100,
    );
    const readinessLabel =
        readinessScore >= 80
            ? 'Sangat Baik'
            : readinessScore >= 60
                ? 'Baik'
                : 'Perlu Lengkapi';

    return (
        <AuthenticatedLayout>
            <Head title="Profil Pengguna" />

            {/* === TAMPILAN ANDROID FINTECH (< md) — Layar 8 Finora === */}
            <div className="space-y-4 md:hidden">
                {/* Identitas Pengguna */}
                <div className="sikas-mobile-card flex items-center gap-3.5 p-4">
                    <span className="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-emerald-600 via-teal-500 to-brand-500 text-[20px] font-extrabold text-white shadow-md ring-2 ring-lime-300 ring-offset-2 ring-offset-white dark:ring-offset-[#15131F]">
                        {auth.user.name ? auth.user.name.charAt(0).toUpperCase() : 'U'}
                    </span>
                    <div className="min-w-0 flex-1">
                        <h2 className="truncate text-[16px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                            {auth.user.name}
                        </h2>
                        <p className="truncate text-[12px] font-medium text-slate-500 dark:text-slate-400">
                            {auth.user.email}
                        </p>
                        {sekolah?.nama_sekolah && (
                            <p className="mt-1 inline-flex items-center gap-1 text-[11px] font-bold text-emerald-700 dark:text-lime-300">
                                <Building2 className="h-3 w-3 shrink-0" />
                                <span className="truncate">{sekolah.nama_sekolah}</span>
                            </p>
                        )}
                    </div>
                </div>

                {/* Kartu Skor Kesiapan Akun & Keamanan dengan Circular Gauge Animasi */}
                <MobileHealthGauge
                    title="Kesiapan & Keamanan Akun"
                    statusLabel={readinessLabel}
                    subtitle={
                        readinessScore === 100
                            ? 'Semua proteksi 2FA, AI Copilot, & profil sekolah aktif.'
                            : 'Aktifkan kode keamanan 2FA & Provider AI untuk skor maksimal.'
                    }
                    percentage={readinessScore}
                />

                {/* Daftar Pengaturan Berkelompok ala Finora Profile */}
                <MobileCardList>
                    <MobileListItem
                        index={0}
                        tone="mint"
                        icon={<UserRound className="h-5 w-5" />}
                        title="Informasi Pribadi"
                        subtitle="Nama lengkap, username, & alamat email"
                        onClick={() => setActiveSheet('biodata')}
                        showChevron
                    />
                    <MobileListItem
                        index={1}
                        tone="sky"
                        icon={<LockKeyhole className="h-5 w-5" />}
                        title="Kata Sandi"
                        subtitle="Perbarui password login secara berkala"
                        onClick={() => setActiveSheet('password')}
                        showChevron
                    />
                    <MobileListItem
                        index={2}
                        tone="amber"
                        icon={<KeyRound className="h-5 w-5" />}
                        title="Keamanan & Kode 2FA"
                        subtitle={securityEnabled ? 'Kode keamanan aktif' : 'Belum diaktifkan'}
                        badge={
                            <StatusBadge tone={securityEnabled ? 'success' : 'warning'} dot={false}>
                                {securityEnabled ? 'Aktif' : 'Nonaktif'}
                            </StatusBadge>
                        }
                        onClick={() => setActiveSheet('security')}
                        showChevron
                    />
                    <MobileListItem
                        index={3}
                        tone="violet"
                        icon={<Brain className="h-5 w-5" />}
                        title="AI Copilot & Audit (LLM)"
                        subtitle={
                            hasAiConfigured
                                ? activeAiSummary?.source === 'bendahara'
                                    ? `Mengikuti Bendahara (${activeAiSummary.label || 'AI'})`
                                    : `${activeAiSummary?.label || 'Provider AI'} aktif`
                                : 'Atur DeepSeek, Gemini, atau 9router'
                        }
                        badge={
                            <StatusBadge tone={hasAiConfigured ? 'violet' : 'neutral'} dot={false}>
                                {hasAiConfigured ? 'Terhubung' : 'Opsional'}
                            </StatusBadge>
                        }
                        onClick={() => setActiveSheet('deepseek')}
                        showChevron
                    />
                    <MobileListItem
                        index={4}
                        tone="sky"
                        icon={<Volume2 className="h-5 w-5" />}
                        title="Suara AI Copilot (Neural TTS)"
                        subtitle={
                            isNeuralVoiceActive
                                ? ttsProvider === 'edge'
                                    ? 'Edge Neural · 12 karakter (Gratis & Cepat)'
                                    : ttsProvider === 'gemini'
                                      ? 'Gemini Neural · 30 karakter aktif'
                                      : 'OpenAI Neural · 11 karakter aktif'
                                : 'Mode suara browser (gratis)'
                        }
                        badge={
                            <StatusBadge tone={isNeuralVoiceActive ? 'success' : 'neutral'} dot={false}>
                                {isNeuralVoiceActive ? 'Neural' : 'Browser'}
                            </StatusBadge>
                        }
                        onClick={() => setActiveSheet('voice')}
                        showChevron
                    />
                    <MobileListItem
                        index={5}
                        tone="peach"
                        icon={isDark ? <Sun className="h-5 w-5" /> : <Moon className="h-5 w-5" />}
                        title="Tampilan Tema"
                        subtitle={isDark ? 'Mode Gelap aktif' : 'Mode Terang (Finora) aktif'}
                        meta={isDark ? 'Gelap' : 'Terang'}
                        onClick={() => setColorMode(isDark ? 'light' : 'dark')}
                    />
                </MobileCardList>

                {/* Tombol Keluar ala Finora Profile */}
                <Link
                    href={route('logout')}
                    method="post"
                    as="button"
                    className="flex min-h-[50px] w-full items-center justify-center gap-2 rounded-full bg-emerald-50 px-5 py-3 text-[13.5px] font-extrabold text-emerald-800 ring-1 ring-emerald-200/80 transition active:scale-[0.97] dark:bg-rose-500/15 dark:text-rose-300 dark:ring-rose-500/25"
                >
                    <LogOut className="h-4 w-4" />
                    <span>Keluar dari newSIKAS</span>
                </Link>

                {/* Draggable Bottom Sheets untuk tiap form profil */}
                <BottomSheet
                    open={activeSheet === 'biodata'}
                    onClose={() => setActiveSheet(null)}
                    title="Informasi Pribadi"
                    subtitle="Perbarui nama, username, dan email"
                >
                    <UpdateProfileInformationForm mustVerifyEmail={mustVerifyEmail} status={status} />
                </BottomSheet>

                <BottomSheet
                    open={activeSheet === 'password'}
                    onClose={() => setActiveSheet(null)}
                    title="Ubah Kata Sandi"
                    subtitle="Gunakan password yang kuat dan unik"
                >
                    <UpdatePasswordForm />
                </BottomSheet>

                <BottomSheet
                    open={activeSheet === 'security'}
                    onClose={() => setActiveSheet(null)}
                    title="Keamanan & Kode 2FA"
                    subtitle="Proteksi tambahan saat masuk akun"
                >
                    <SecurityCodeForm onStatusChange={setSecurityEnabled} />
                </BottomSheet>

                <BottomSheet
                    open={activeSheet === 'deepseek'}
                    onClose={() => setActiveSheet(null)}
                    title="Konfigurasi Provider AI (LLM)"
                    subtitle="DeepSeek, Google Gemini, atau 9router / AI Lokal"
                >
                    <AiLlmProviderForm />
                </BottomSheet>

                <BottomSheet
                    open={activeSheet === 'voice'}
                    onClose={() => setActiveSheet(null)}
                    title="Suara AI Copilot (Neural TTS)"
                    subtitle="Pilih Gemini (30 suara) atau OpenAI (11 suara)"
                >
                    <AiVoiceApiForm />
                </BottomSheet>
            </div>

            {/* === TAMPILAN DESKTOP & TABLET (>= md, 100% utuh) === */}
            <div className="hidden space-y-4 md:block">
                <PageHeader
                    className="animate-rise"
                    breadcrumb={[
                        { label: 'Dashboard' },
                        { label: 'Pengaturan' },
                        { label: 'Profil Pengguna' },
                    ]}
                    icon={
                        <IconTile tone="violet" size="lg">
                            <ShieldCheck />
                        </IconTile>
                    }
                    title="Pengaturan Profil"
                    badge={
                        <StatusBadge tone="violet" dot={false}>
                            Akun
                        </StatusBadge>
                    }
                    subtitle="Kelola biodata, kata sandi, konfigurasi provider AI, dan keamanan akun pribadi Anda di satu tempat."
                />

                {/* Baris 1: Hero Identitas Pengguna + 3 Status Ringkas */}
                <div className="animate-rise" style={{ animationDelay: '40ms' }}>
                    <ProfileHeroCard
                        user={auth.user}
                        sekolah={sekolah}
                        hasAiConfigured={hasAiConfigured}
                        aiSummary={activeAiSummary}
                        isSecurityCodeEnabled={securityEnabled}
                        mustVerifyEmail={mustVerifyEmail}
                    />
                </div>

                {/* Baris 2: Bento Grid Asimetris 7:5 — Biodata & Kata Sandi */}
                <div className="grid grid-cols-1 items-stretch gap-4 xl:grid-cols-12">
                    <div
                        className="animate-rise xl:col-span-7"
                        style={{ animationDelay: '90ms' }}
                    >
                        <UpdateProfileInformationForm
                            mustVerifyEmail={mustVerifyEmail}
                            status={status}
                        />
                    </div>

                    <div
                        className="animate-rise xl:col-span-5"
                        style={{ animationDelay: '130ms' }}
                    >
                        <UpdatePasswordForm />
                    </div>
                </div>

                {/* Baris 3: Bento Grid Asimetris 7:5 — Konfigurasi Provider AI & Keamanan Akun */}
                <div className="grid grid-cols-1 items-stretch gap-4 xl:grid-cols-12">
                    <div
                        className="animate-rise xl:col-span-7"
                        style={{ animationDelay: '170ms' }}
                    >
                        <AiLlmProviderForm />
                    </div>

                    <div
                        className="animate-rise xl:col-span-5"
                        style={{ animationDelay: '210ms' }}
                    >
                        <SecurityCodeForm onStatusChange={setSecurityEnabled} />
                    </div>
                </div>

                {/* Baris 4: Konfigurasi Suara AI Copilot (Neural TTS) */}
                <div className="animate-rise" style={{ animationDelay: '250ms' }}>
                    <AiVoiceApiForm />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
