import DangerButton from '@/Components/DangerButton';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/ui/StatusBadge';
import type { PageProps } from '@/types';
import { router, useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import {
    AlertCircle,
    AudioLines,
    CheckCircle2,
    ExternalLink,
    Globe,
    Loader2,
    ShieldCheck,
    Sparkles,
    Trash2,
    Volume2,
    Zap,
} from 'lucide-react';
import { FormEventHandler, ReactNode, useState } from 'react';
import {
    ProfileCardShell,
    ProfilePasswordInput,
    ProfileSavedPill,
} from './ProfileUiPrimitives';

type TtsProviderId = 'browser' | 'edge' | 'gemini' | 'openai';

interface ProviderOption {
    value: TtsProviderId;
    name: string;
    tag: string;
    description: string;
    icon: ReactNode;
}

const PROVIDER_OPTIONS: ProviderOption[] = [
    {
        value: 'edge',
        name: 'Microsoft Edge Neural TTS',
        tag: 'Rekomendasi · Gratis Rp 0 · Cepat · 12 Suara',
        description:
            '12 karakter suara jernih (Gadis, Ardi + 10 suara Multilingual), tanpa API Key, dan cepat untuk sinkron teks & suara bersamaan.',
        icon: <Zap className="h-4 w-4" />,
    },
    {
        value: 'openai',
        name: 'OpenAI gpt-4o-mini-tts',
        tag: '11 Karakter · Streaming Cepat (~1 dtk)',
        description:
            '11 karakter suara natural dengan kontrol emosi/intonasi dan streaming real-time sangat cepat (~Rp 240/menit).',
        icon: <AudioLines className="h-4 w-4" />,
    },
    {
        value: 'gemini',
        name: 'Google Gemini 2.5 Flash TTS',
        tag: '30 Karakter · Proses ~15–25 dtk',
        description:
            '30 karakter suara ekspresif (free tier Google AI Studio), namun server preview Google membutuhkan waktu sintesis lebih lama (~15–25 detik).',
        icon: <Sparkles className="h-4 w-4" />,
    },
    {
        value: 'browser',
        name: 'Suara Browser (Web Speech API)',
        tag: 'Gratis Rp 0 · Instan Lokal',
        description:
            'Menggunakan mesin suara bawaan browser tanpa server (disarankan Microsoft Edge untuk suara Gadis/Ardi lokal).',
        icon: <Globe className="h-4 w-4" />,
    },
];

export default function AiVoiceApiForm({ className = '' }: { className?: string }) {
    const pageProps = usePage<
        PageProps<{
            ttsProvider?: TtsProviderId;
            hasGeminiKey?: boolean;
            hasOpenAiKey?: boolean;
        }>
    >().props;

    const initialProvider: TtsProviderId =
        pageProps.ttsProvider === 'edge' ||
        pageProps.ttsProvider === 'gemini' ||
        pageProps.ttsProvider === 'openai'
            ? pageProps.ttsProvider
            : 'browser';
    const hasGeminiKey = Boolean(pageProps.hasGeminiKey);
    const hasOpenAiKey = Boolean(pageProps.hasOpenAiKey);

    const [testLoading, setTestLoading] = useState(false);
    const [clearingProvider, setClearingProvider] = useState<'gemini' | 'openai' | null>(null);
    const [testResult, setTestResult] = useState<{
        type: 'success' | 'error' | null;
        message: string;
    }>({ type: null, message: '' });

    const { data, setData, post, processing, errors, recentlySuccessful, reset } = useForm({
        tts_provider: initialProvider,
        gemini_api_key: '',
        openai_api_key: '',
    });

    const isNeuralActive =
        initialProvider === 'edge' ||
        (initialProvider === 'gemini' && hasGeminiKey) ||
        (initialProvider === 'openai' && hasOpenAiKey);

    const activeBadgeLabel =
        initialProvider === 'edge'
            ? 'Edge Neural · 12 Suara'
            : initialProvider === 'gemini' && hasGeminiKey
              ? 'Gemini Neural · 30 Suara'
              : initialProvider === 'openai' && hasOpenAiKey
                ? 'OpenAI Neural · 11 Suara'
                : 'Mode Browser (Gratis)';

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        setTestResult({ type: null, message: '' });
        post(route('profile.tts-settings'), {
            preserveScroll: true,
            onSuccess: () => {
                reset('gemini_api_key', 'openai_api_key');
            },
        });
    };

    const handleTestConnection = async (provider: 'edge' | 'gemini' | 'openai') => {
        setTestLoading(true);
        setTestResult({ type: null, message: '' });

        const rawKey =
            provider === 'gemini'
                ? data.gemini_api_key
                : provider === 'openai'
                  ? data.openai_api_key
                  : '';

        try {
            const response = await axios.post(route('profile.tts-test'), {
                provider,
                api_key: rawKey || undefined,
            });

            if (response.data.success) {
                setTestResult({
                    type: 'success',
                    message: response.data.message || 'Koneksi Neural TTS berhasil!',
                });
            } else {
                setTestResult({
                    type: 'error',
                    message: response.data.message || 'Koneksi gagal. Periksa kembali API Key Anda.',
                });
            }
        } catch (error: unknown) {
            const axiosMessage =
                axios.isAxiosError(error) && error.response?.data?.message
                    ? String(error.response.data.message)
                    : 'Gagal menghubungi endpoint uji koneksi suara.';
            setTestResult({
                type: 'error',
                message: axiosMessage,
            });
        } finally {
            setTestLoading(false);
        }
    };

    const handleClearKey = (provider: 'gemini' | 'openai') => {
        setClearingProvider(provider);
        setTestResult({ type: null, message: '' });

        router.post(
            route('profile.tts-settings'),
            {
                tts_provider: data.tts_provider === provider ? 'browser' : data.tts_provider,
                clear_gemini_key: provider === 'gemini',
                clear_openai_key: provider === 'openai',
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    if (provider === 'gemini') {
                        setData('gemini_api_key', '');
                    } else {
                        setData('openai_api_key', '');
                    }
                    if (data.tts_provider === provider) {
                        setData('tts_provider', 'browser');
                    }
                },
                onFinish: () => {
                    setClearingProvider(null);
                },
            },
        );
    };

    return (
        <ProfileCardShell
            tone="sky"
            icon={<Volume2 />}
            title="Suara AI Copilot (Neural TTS · 53 Karakter)"
            subtitle="Pilih Microsoft Edge Neural (Gratis & Cepat), OpenAI, atau Gemini untuk suara manusiawi di SIKAS AI Copilot. Otomatis fallback ke browser bila jaringan terkendala."
            badge={
                isNeuralActive ? (
                    <StatusBadge tone="success" dot={false}>
                        <ShieldCheck className="h-3.5 w-3.5" />
                        {activeBadgeLabel}
                    </StatusBadge>
                ) : (
                    <StatusBadge tone="neutral" dot={false}>
                        {activeBadgeLabel}
                    </StatusBadge>
                )
            }
            className={className}
        >
            <form onSubmit={submit} className="flex flex-1 flex-col justify-between gap-5">
                <div className="space-y-4">
                    {/* Pilihan Provider */}
                    <div>
                        <span className="mb-1.5 block text-[10px] font-extrabold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">
                            Mesin Suara Aktif
                        </span>
                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            {PROVIDER_OPTIONS.map((opt) => {
                                const selected = data.tts_provider === opt.value;
                                const keySaved =
                                    (opt.value === 'gemini' && hasGeminiKey) ||
                                    (opt.value === 'openai' && hasOpenAiKey);

                                return (
                                    <button
                                        key={opt.value}
                                        type="button"
                                        onClick={() => {
                                            setData('tts_provider', opt.value);
                                            setTestResult({ type: null, message: '' });
                                        }}
                                        className={`flex flex-col justify-between gap-2 rounded-2xl border p-3 text-left transition-all duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 ${
                                            selected
                                                ? 'border-sky-400 bg-sky-50/70 shadow-sm dark:border-sky-400/50 dark:bg-sky-400/10'
                                                : 'border-slate-200/80 bg-slate-50/60 hover:border-slate-300 hover:bg-white dark:border-white/10 dark:bg-white/[0.02] dark:hover:border-white/20 dark:hover:bg-white/[0.05]'
                                        }`}
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <span
                                                className={`inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-xl transition ${
                                                    selected
                                                        ? 'bg-sky-500 text-white'
                                                        : 'bg-white text-slate-500 ring-1 ring-slate-200/70 dark:bg-white/5 dark:text-slate-400 dark:ring-white/10'
                                                }`}
                                            >
                                                {opt.icon}
                                            </span>
                                            <CheckCircle2
                                                className={`h-4 w-4 shrink-0 transition ${
                                                    selected
                                                        ? 'text-sky-600 dark:text-sky-300'
                                                        : 'text-slate-300 dark:text-white/15'
                                                }`}
                                            />
                                        </div>
                                        <div>
                                            <div className="text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                {opt.name}
                                            </div>
                                            <div className="mt-1 flex flex-wrap items-center gap-1">
                                                <span
                                                    className={`rounded-full px-2 py-0.5 text-[9px] font-extrabold ${
                                                        selected
                                                            ? 'bg-sky-200/80 text-sky-900 dark:bg-sky-400/20 dark:text-sky-200'
                                                            : 'bg-slate-200/70 text-slate-600 dark:bg-white/10 dark:text-slate-300'
                                                    }`}
                                                >
                                                    {opt.tag}
                                                </span>
                                                {keySaved && (
                                                    <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-[9px] font-extrabold text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300">
                                                        Key Terpasang
                                                    </span>
                                                )}
                                            </div>
                                            <p className="mt-1.5 text-[10.5px] font-medium leading-snug text-slate-500 dark:text-slate-400">
                                                {opt.description}
                                            </p>
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                        <InputError message={errors.tts_provider} className="mt-1.5" />
                    </div>

                    {/* Panel Uji Cepat untuk Edge Neural (tanpa API Key) */}
                    {data.tts_provider === 'edge' && (
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-200/80 bg-emerald-50/60 p-4 dark:border-emerald-500/25 dark:bg-emerald-500/10">
                            <div className="space-y-0.5">
                                <p className="text-[12px] font-extrabold text-emerald-900 dark:text-emerald-200">
                                    Tanpa API Key · Siap Langsung Dipakai
                                </p>
                                <p className="text-[11px] font-medium text-emerald-700/90 dark:text-emerald-300/80">
                                    12 karakter Microsoft Neural (Gadis, Ardi + 10 Multilingual) dengan
                                    respons cepat agar teks dan suara muncul bersamaan.
                                </p>
                            </div>
                            <SecondaryButton
                                type="button"
                                disabled={testLoading}
                                onClick={() => handleTestConnection('edge')}
                            >
                                {testLoading ? (
                                    <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                                ) : (
                                    <Zap className="mr-1.5 h-3.5 w-3.5" />
                                )}
                                Uji Koneksi Edge Neural
                            </SecondaryButton>
                        </div>
                    )}

                    {/* Input API Key sesuai provider yang dipilih */}
                    {data.tts_provider === 'gemini' && (
                        <div className="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                            <div className="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                                <InputLabel
                                    htmlFor="gemini_api_key"
                                    value="Google Gemini API Key (AI Studio)"
                                />
                                <a
                                    href="https://aistudio.google.com/apikey"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center gap-1 rounded-full bg-sky-100 px-2.5 py-1 text-[10px] font-extrabold text-sky-700 transition hover:bg-sky-200/80 dark:bg-sky-500/15 dark:text-sky-300 dark:hover:bg-sky-500/25"
                                >
                                    Ambil API Key Gratis di Google AI Studio
                                    <ExternalLink className="h-3 w-3" />
                                </a>
                            </div>
                            <ProfilePasswordInput
                                id="gemini_api_key"
                                icon="key"
                                value={data.gemini_api_key}
                                onChange={(val) => setData('gemini_api_key', val)}
                                showLabel="Tampilkan Gemini API Key"
                                hideLabel="Sembunyikan Gemini API Key"
                                placeholder={
                                    hasGeminiKey
                                        ? '•••••••••••••••••••••••• (Kosongkan jika tetap pakai kunci tersimpan)'
                                        : 'AIzaSy...'
                                }
                                autoComplete="off"
                            />
                            <InputError message={errors.gemini_api_key} className="mt-1.5" />
                            <p className="mt-1.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                Kunci API Gemini ini juga dipakai bersama untuk fitur Gemini LLM di kartu Konfigurasi Provider AI.
                            </p>

                            <div className="mt-3 flex flex-wrap items-center gap-2">
                                <SecondaryButton
                                    type="button"
                                    disabled={
                                        testLoading || (!data.gemini_api_key && !hasGeminiKey)
                                    }
                                    onClick={() => handleTestConnection('gemini')}
                                >
                                    {testLoading ? (
                                        <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                                    ) : (
                                        <Sparkles className="mr-1.5 h-3.5 w-3.5" />
                                    )}
                                    Uji Koneksi Gemini
                                </SecondaryButton>

                                {hasGeminiKey && (
                                    <DangerButton
                                        type="button"
                                        disabled={clearingProvider === 'gemini'}
                                        onClick={() => handleClearKey('gemini')}
                                    >
                                        <Trash2 className="mr-1.5 h-3.5 w-3.5" />
                                        {clearingProvider === 'gemini'
                                            ? 'Menghapus...'
                                            : 'Hapus Kunci Gemini'}
                                    </DangerButton>
                                )}
                            </div>
                        </div>
                    )}

                    {data.tts_provider === 'openai' && (
                        <div className="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                            <div className="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                                <InputLabel htmlFor="openai_api_key" value="OpenAI API Key" />
                                <a
                                    href="https://platform.openai.com/api-keys"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center gap-1 rounded-full bg-sky-100 px-2.5 py-1 text-[10px] font-extrabold text-sky-700 transition hover:bg-sky-200/80 dark:bg-sky-500/15 dark:text-sky-300 dark:hover:bg-sky-500/25"
                                >
                                    Buka OpenAI API Keys
                                    <ExternalLink className="h-3 w-3" />
                                </a>
                            </div>
                            <ProfilePasswordInput
                                id="openai_api_key"
                                icon="key"
                                value={data.openai_api_key}
                                onChange={(val) => setData('openai_api_key', val)}
                                showLabel="Tampilkan OpenAI API Key"
                                hideLabel="Sembunyikan OpenAI API Key"
                                placeholder={
                                    hasOpenAiKey
                                        ? '•••••••••••••••••••••••• (Kosongkan jika tetap pakai kunci tersimpan)'
                                        : 'sk-proj-...'
                                }
                                autoComplete="off"
                            />
                            <InputError message={errors.openai_api_key} className="mt-1.5" />

                            <div className="mt-3 flex flex-wrap items-center gap-2">
                                <SecondaryButton
                                    type="button"
                                    disabled={
                                        testLoading || (!data.openai_api_key && !hasOpenAiKey)
                                    }
                                    onClick={() => handleTestConnection('openai')}
                                >
                                    {testLoading ? (
                                        <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                                    ) : (
                                        <AudioLines className="mr-1.5 h-3.5 w-3.5" />
                                    )}
                                    Uji Koneksi OpenAI
                                </SecondaryButton>

                                {hasOpenAiKey && (
                                    <DangerButton
                                        type="button"
                                        disabled={clearingProvider === 'openai'}
                                        onClick={() => handleClearKey('openai')}
                                    >
                                        <Trash2 className="mr-1.5 h-3.5 w-3.5" />
                                        {clearingProvider === 'openai'
                                            ? 'Menghapus...'
                                            : 'Hapus Kunci OpenAI'}
                                    </DangerButton>
                                )}
                            </div>
                        </div>
                    )}

                    {/* Hasil Uji Koneksi */}
                    {testResult.type && (
                        <div
                            className={`flex items-start gap-2 rounded-2xl border px-3.5 py-2.5 text-[12px] font-semibold ${
                                testResult.type === 'success'
                                    ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200'
                                    : 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200'
                            }`}
                        >
                            {testResult.type === 'success' ? (
                                <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" />
                            ) : (
                                <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
                            )}
                            <span>{testResult.message}</span>
                        </div>
                    )}
                </div>

                {/* Tombol Simpan */}
                <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4 dark:border-white/5">
                    <p className="text-[11px] font-medium text-slate-400 dark:text-slate-500">
                        Audio hasil sintesis di-cache otomatis 24 jam agar putar ulang &amp; tes
                        suara hemat kuota.
                    </p>
                    <div className="flex items-center gap-3">
                        <ProfileSavedPill show={recentlySuccessful} label="Pengaturan suara disimpan" />
                        <PrimaryButton disabled={processing}>
                            {processing ? 'Menyimpan...' : 'Simpan Pengaturan Suara'}
                        </PrimaryButton>
                    </div>
                </div>
            </form>
        </ProfileCardShell>
    );
}
