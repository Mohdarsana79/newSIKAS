import DangerButton from '@/Components/DangerButton';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import StatusBadge from '@/Components/ui/StatusBadge';
import type { AiLlmConfig, AiLlmProviderId, LocalAiPresetId, PageProps } from '@/types';
import { router, useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import {
    AlertCircle,
    AlertTriangle,
    Brain,
    CheckCircle2,
    Cpu,
    ExternalLink,
    Info,
    Loader2,
    Server,
    ShieldCheck,
    Sparkles,
    Trash2,
    Zap,
} from 'lucide-react';
import { FormEventHandler, ReactNode, useState } from 'react';
import {
    ProfileCardShell,
    ProfileModalShell,
    ProfilePasswordInput,
    ProfileSavedPill,
} from './ProfileUiPrimitives';

interface ProviderCardOption {
    id: AiLlmProviderId;
    name: string;
    tag: string;
    description: string;
    icon: ReactNode;
}

const PROVIDER_CARDS: ProviderCardOption[] = [
    {
        id: 'deepseek',
        name: 'DeepSeek',
        tag: 'R1 & V3 · Cloud',
        description: 'Stabil untuk audit BKU (deepseek-reasoner) dan Copilot/RKAS (deepseek-chat).',
        icon: <Cpu className="h-4 w-4" />,
    },
    {
        id: 'gemini',
        name: 'Google Gemini',
        tag: 'Shared Key · TTS + LLM',
        description: 'Memakai 1 Gemini API Key yang sama dengan Suara AI Copilot (Gemini TTS).',
        icon: <Sparkles className="h-4 w-4" />,
    },
    {
        id: 'local',
        name: '9router / AI Lokal',
        tag: 'OpenAI-Compatible',
        description: 'Hubungkan 9router, Ollama, LM Studio, atau gateway OpenAI-compatible lain.',
        icon: <Server className="h-4 w-4" />,
    },
];

const LOCAL_PRESETS: Array<{ id: LocalAiPresetId; label: string; baseUrl: string; hint: string }> = [
    {
        id: '9router',
        label: '9router',
        baseUrl: 'http://localhost:20128/v1',
        hint: 'Proxy/router AI lokal multi-akun dengan auto-fallback (default port 20128).',
    },
    {
        id: 'ollama',
        label: 'Ollama',
        baseUrl: 'http://localhost:11434/v1',
        hint: 'Menjalankan model AI offline di komputer lokal tanpa API key.',
    },
    {
        id: 'lmstudio',
        label: 'LM Studio',
        baseUrl: 'http://localhost:1234/v1',
        hint: 'Server AI lokal LM Studio (API key opsional).',
    },
    {
        id: 'custom',
        label: 'Custom URL',
        baseUrl: '',
        hint: 'Endpoint OpenAI-compatible di LAN atau server VPS (http/https).',
    },
];

const GEMINI_CHAT_PRESETS = ['gemini-2.5-flash', 'gemini-2.5-flash-lite', 'gemini-2.0-flash'];
const GEMINI_REASONER_PRESETS = ['gemini-2.5-pro', 'gemini-2.5-flash'];

export default function AiLlmProviderForm({ className = '' }: { className?: string }) {
    const pageProps = usePage<
        PageProps<{
            aiLlmConfig?: AiLlmConfig;
            hasDeepSeekKey?: boolean;
            hasGeminiKey?: boolean;
        }>
    >().props;

    const config: AiLlmConfig = pageProps.aiLlmConfig ?? {
        provider: 'deepseek',
        fallbackProvider: null,
        hasDeepSeekKey: Boolean(pageProps.hasDeepSeekKey),
        deepseekModelChat: 'deepseek-chat',
        deepseekModelReasoner: 'deepseek-reasoner',
        hasGeminiKey: Boolean(pageProps.hasGeminiKey),
        geminiModelChat: 'gemini-2.5-flash',
        geminiModelReasoner: 'gemini-2.5-pro',
        localPreset: '9router',
        localBaseUrl: 'http://localhost:20128/v1',
        localHasKey: false,
        localModelChat: '',
        localModelReasoner: '',
        hasLocalConfig: false,
        isConfigured: Boolean(pageProps.hasDeepSeekKey),
        activeSummary: {
            configured: Boolean(pageProps.hasDeepSeekKey),
            provider: pageProps.hasDeepSeekKey ? 'deepseek' : null,
            label: pageProps.hasDeepSeekKey ? 'DeepSeek' : null,
            source: pageProps.hasDeepSeekKey ? 'self' : null,
            chat_model: null,
            reasoner_model: null,
            fallback_provider: null,
            fallback_label: null,
        },
    };

    const [testLoading, setTestLoading] = useState(false);
    const [testModelLoading, setTestModelLoading] = useState(false);
    const [loadedModels, setLoadedModels] = useState<string[]>([]);
    const [modelClickTarget, setModelClickTarget] = useState<'chat' | 'reasoner'>('chat');
    const [confirmingClearTarget, setConfirmingClearTarget] = useState<AiLlmProviderId | null>(null);
    const [clearingKey, setClearingKey] = useState(false);
    const [testResult, setTestResult] = useState<{
        type: 'success' | 'error' | null;
        message: string;
    }>({ type: null, message: '' });

    const { data, setData, post, processing, errors, recentlySuccessful, reset } = useForm({
        ai_provider: config.provider,
        ai_fallback_provider: config.fallbackProvider ?? '',
        deepseek_api_key: '',
        deepseek_model_chat: config.deepseekModelChat || 'deepseek-chat',
        deepseek_model_reasoner: config.deepseekModelReasoner || 'deepseek-reasoner',
        gemini_api_key: '',
        gemini_model_chat: config.geminiModelChat || 'gemini-2.5-flash',
        gemini_model_reasoner: config.geminiModelReasoner || 'gemini-2.5-pro',
        local_ai_preset: config.localPreset || '9router',
        local_ai_base_url: config.localBaseUrl || 'http://localhost:20128/v1',
        local_ai_api_key: '',
        local_ai_model_chat: config.localModelChat || '',
        local_ai_model_reasoner: config.localModelReasoner || '',
    });

    const isProviderReady = (providerId: AiLlmProviderId): boolean => {
        if (providerId === 'deepseek') {
            return config.hasDeepSeekKey || data.deepseek_api_key.trim() !== '';
        }
        if (providerId === 'gemini') {
            return config.hasGeminiKey || data.gemini_api_key.trim() !== '';
        }
        return data.local_ai_base_url.trim() !== '' && data.local_ai_model_chat.trim() !== '';
    };

    const isSavedInDb = (providerId: AiLlmProviderId): boolean => {
        if (providerId === 'deepseek') return config.hasDeepSeekKey;
        if (providerId === 'gemini') return config.hasGeminiKey;
        return config.hasLocalConfig;
    };

    const handleSelectProvider = (providerId: AiLlmProviderId) => {
        setData((prev) => ({
            ...prev,
            ai_provider: providerId,
            ai_fallback_provider: prev.ai_fallback_provider === providerId ? '' : prev.ai_fallback_provider,
        }));
        setLoadedModels([]);
        setTestResult({ type: null, message: '' });
    };

    const handleSelectLocalPreset = (presetId: LocalAiPresetId) => {
        const preset = LOCAL_PRESETS.find((p) => p.id === presetId);
        setData((prev) => ({
            ...prev,
            local_ai_preset: presetId,
            local_ai_base_url: preset && preset.baseUrl ? preset.baseUrl : prev.local_ai_base_url,
        }));
        setLoadedModels([]);
        setTestResult({ type: null, message: '' });
    };

    const handleApplyLoadedModel = (modelId: string) => {
        if (data.ai_provider === 'gemini') {
            setData(modelClickTarget === 'chat' ? 'gemini_model_chat' : 'gemini_model_reasoner', modelId);
        } else if (data.ai_provider === 'local') {
            setData(modelClickTarget === 'chat' ? 'local_ai_model_chat' : 'local_ai_model_reasoner', modelId);
        }
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        setTestResult({ type: null, message: '' });
        post(route('profile.ai-settings'), {
            preserveScroll: true,
            onSuccess: () => {
                reset('deepseek_api_key', 'gemini_api_key', 'local_ai_api_key');
            },
        });
    };

    const confirmClearKey = () => {
        if (!confirmingClearTarget) return;
        setClearingKey(true);
        const clearFlags = {
            clear_deepseek_key: confirmingClearTarget === 'deepseek',
            clear_gemini_key: confirmingClearTarget === 'gemini',
            clear_local_ai_key: confirmingClearTarget === 'local',
        };

        router.post(
            route('profile.ai-settings'),
            {
                ...data,
                deepseek_api_key: '',
                gemini_api_key: '',
                local_ai_api_key: '',
                ...clearFlags,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    reset('deepseek_api_key', 'gemini_api_key', 'local_ai_api_key');
                    setTestResult({ type: null, message: '' });
                    setConfirmingClearTarget(null);
                },
                onFinish: () => {
                    setClearingKey(false);
                },
            },
        );
    };

    const activeChatModel =
        data.ai_provider === 'deepseek'
            ? data.deepseek_model_chat
            : data.ai_provider === 'gemini'
              ? data.gemini_model_chat
              : data.local_ai_model_chat;

    const currentTestApiKey =
        data.ai_provider === 'deepseek'
            ? data.deepseek_api_key
            : data.ai_provider === 'gemini'
              ? data.gemini_api_key
              : data.local_ai_api_key;

    const runAiTest = async (
        payload: { mode: 'models' | 'model'; model?: string },
        setLoading: (loading: boolean) => void,
        fallbackError: string,
        onSuccess: (responseData: { success?: boolean; message?: string; models?: string[] }) => void,
    ) => {
        setLoading(true);
        setTestResult({ type: null, message: '' });

        try {
            const response = await axios.post(route('profile.ai-test'), {
                provider: data.ai_provider,
                api_key: currentTestApiKey || undefined,
                base_url: data.ai_provider === 'local' ? data.local_ai_base_url : undefined,
                preset: data.ai_provider === 'local' ? data.local_ai_preset : undefined,
                ...payload,
            });
            onSuccess(response.data);
        } catch (error: unknown) {
            const axiosMessage =
                axios.isAxiosError(error) && error.response?.data?.message
                    ? String(error.response.data.message)
                    : fallbackError;
            setTestResult({
                type: 'error',
                message: axiosMessage,
            });
        } finally {
            setLoading(false);
        }
    };

    const handleTestConnection = async () => {
        setLoadedModels([]);
        await runAiTest(
            { mode: 'models' },
            setTestLoading,
            'Gagal menghubungi endpoint tes koneksi AI.',
            (resData) => {
                if (resData.success) {
                    const models: string[] = Array.isArray(resData.models) ? resData.models : [];
                    setLoadedModels(models);
                    setTestResult({
                        type: 'success',
                        message:
                            models.length > 0
                                ? `${resData.message} (${models.length} model tersedia)`
                                : resData.message || 'Koneksi AI berhasil terhubung!',
                    });
                } else {
                    setTestResult({
                        type: 'error',
                        message: resData.message || 'Koneksi gagal. Periksa konfigurasi provider Anda.',
                    });
                }
            },
        );
    };

    const handleTestModel = async () => {
        const targetModel = activeChatModel.trim();
        if (targetModel === '') return;

        await runAiTest(
            { mode: 'model', model: targetModel },
            setTestModelLoading,
            'Gagal menguji ketersediaan model AI.',
            (resData) => {
                setTestResult({
                    type: resData.success ? 'success' : 'error',
                    message:
                        resData.message ||
                        (resData.success
                            ? `Model "${targetModel}" siap digunakan.`
                            : `Model "${targetModel}" tidak tersedia.`),
                });
            },
        );
    };

    const canTestCurrentProvider =
        data.ai_provider === 'local'
            ? data.local_ai_base_url.trim() !== ''
            : isProviderReady(data.ai_provider);

    const activePresetMeta = LOCAL_PRESETS.find((p) => p.id === data.local_ai_preset);
    const activeBadgeLabel = config.activeSummary.configured
        ? config.activeSummary.source === 'bendahara'
            ? `Via Bendahara · ${config.activeSummary.label || 'AI'}`
            : `${config.activeSummary.label || 'AI'} · Aktif`
        : 'Belum Diatur';

    const fallbackNotReady =
        data.ai_fallback_provider !== '' &&
        !isProviderReady(data.ai_fallback_provider as AiLlmProviderId);

    return (
        <ProfileCardShell
            tone="violet"
            icon={<Brain />}
            title="Konfigurasi Provider AI (LLM)"
            subtitle="Pilih mesin AI untuk Copilot, Pra-Audit BKU, Telaah RKAS, PBD, dan Diagnostik ARKAS — dukung DeepSeek, Google Gemini, serta 9router / AI Lokal."
            badge={
                config.activeSummary.configured ? (
                    <StatusBadge tone="success" dot={false}>
                        <ShieldCheck className="h-3.5 w-3.5" />
                        {activeBadgeLabel}
                    </StatusBadge>
                ) : (
                    <StatusBadge tone="warning" dot={true}>
                        Belum Diatur
                    </StatusBadge>
                )
            }
            className={className}
        >
            <form onSubmit={submit} className="flex flex-1 flex-col justify-between gap-5">
                <div className="space-y-5">
                    {!isSavedInDb(config.provider) && config.activeSummary.source === 'bendahara' && (
                        <div className="flex items-start gap-2.5 rounded-2xl border border-sky-200/80 bg-sky-50/75 p-3 text-[11px] font-medium text-sky-900 dark:border-sky-400/20 dark:bg-sky-500/10 dark:text-sky-200">
                            <Info className="mt-0.5 h-4 w-4 shrink-0 text-sky-600 dark:text-sky-300" />
                            <span>
                                Saat ini akun Anda otomatis memakai konfigurasi AI sekolah dari akun{' '}
                                <strong>Bendahara ({config.activeSummary.label})</strong>. Anda tetap bisa
                                mengisi konfigurasi pribadi di bawah jika ingin memakai kunci/endpoint sendiri.
                            </span>
                        </div>
                    )}

                    {/* 1. Pilihan Provider Aktif */}
                    <div>
                        <span className="mb-2 block text-[10px] font-extrabold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">
                            Provider Utama Aktif
                        </span>
                        <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                            {PROVIDER_CARDS.map((opt) => {
                                const selected = data.ai_provider === opt.id;
                                const saved = isSavedInDb(opt.id);
                                const isActiveCard = config.provider === opt.id && saved;
                                return (
                                    <button
                                        key={opt.id}
                                        type="button"
                                        onClick={() => handleSelectProvider(opt.id)}
                                        className={`flex flex-col justify-between gap-2 rounded-2xl border p-3 text-left transition-all duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-lime-400 ${
                                            selected
                                                ? 'border-lime-400 bg-lime-50/70 shadow-sm dark:border-lime-400/50 dark:bg-lime-400/10'
                                                : 'border-slate-200/80 bg-slate-50/60 hover:border-slate-300 hover:bg-white dark:border-white/10 dark:bg-white/[0.02] dark:hover:border-white/20 dark:hover:bg-white/[0.05]'
                                        }`}
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <span
                                                className={`inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-xl transition ${
                                                    selected
                                                        ? 'bg-lime-400 text-slate-950'
                                                        : 'bg-white text-slate-500 ring-1 ring-slate-200/70 dark:bg-white/5 dark:text-slate-400 dark:ring-white/10'
                                                }`}
                                            >
                                                {opt.icon}
                                            </span>
                                            <CheckCircle2
                                                className={`h-4 w-4 shrink-0 transition ${
                                                    selected
                                                        ? 'text-lime-600 dark:text-lime-300'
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
                                                            ? 'bg-lime-200/90 text-slate-900 dark:bg-lime-400/20 dark:text-lime-200'
                                                            : 'bg-slate-200/70 text-slate-600 dark:bg-white/10 dark:text-slate-300'
                                                    }`}
                                                >
                                                    {opt.tag}
                                                </span>
                                                {isActiveCard ? (
                                                    <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-[9px] font-extrabold text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300">
                                                        Aktif
                                                    </span>
                                                ) : saved ? (
                                                    <span className="rounded-full bg-sky-100 px-2 py-0.5 text-[9px] font-extrabold text-sky-700 dark:bg-sky-500/20 dark:text-sky-300">
                                                        Tersimpan
                                                    </span>
                                                ) : (
                                                    <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[9px] font-extrabold text-amber-700 dark:bg-amber-500/20 dark:text-amber-300">
                                                        Belum Diatur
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
                        <InputError className="mt-1.5" message={errors.ai_provider} />
                    </div>

                    {/* 2A. Panel DeepSeek */}
                    {data.ai_provider === 'deepseek' && (
                        <div className="space-y-4 rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                            <div>
                                <div className="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                                    <InputLabel htmlFor="ai_deepseek_api_key" value="DeepSeek API Key" />
                                    <a
                                        href="https://platform.deepseek.com/api_keys"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="inline-flex items-center gap-1 rounded-full bg-pastel-lavender px-2.5 py-1 text-[10px] font-extrabold text-brand-600 transition hover:bg-brand-500/15 dark:bg-brand-500/15 dark:text-brand-300"
                                    >
                                        Dapatkan API Key DeepSeek
                                        <ExternalLink className="h-3 w-3" />
                                    </a>
                                </div>
                                <ProfilePasswordInput
                                    id="ai_deepseek_api_key"
                                    icon="key"
                                    className="font-mono text-[12px]"
                                    value={data.deepseek_api_key}
                                    onChange={(val) => setData('deepseek_api_key', val)}
                                    placeholder={
                                        config.hasDeepSeekKey
                                            ? '•••••••••••••••••••••••••••••••• (Kunci terenkripsi disimpan)'
                                            : 'sk-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx'
                                    }
                                    showLabel="Tampilkan DeepSeek API Key"
                                    hideLabel="Sembunyikan DeepSeek API Key"
                                />
                                <p className="mt-1.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                    {config.hasDeepSeekKey
                                        ? 'Biarkan kosong jika tidak ingin mengubah kunci API yang sudah tersimpan.'
                                        : 'Kunci disimpan terenkripsi dan tidak pernah dikirim ulang ke browser.'}
                                </p>
                                <InputError className="mt-1.5" message={errors.deepseek_api_key} />
                            </div>

                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <InputLabel htmlFor="deepseek_model_chat" value="Model Chat / Copilot" />
                                    <select
                                        id="deepseek_model_chat"
                                        value={data.deepseek_model_chat}
                                        onChange={(e) => setData('deepseek_model_chat', e.target.value)}
                                        className="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-800 shadow-sm focus:border-brand-400 focus:outline-none focus:ring-2 focus:ring-brand-200 dark:border-white/10 dark:bg-[#1E1B2E] dark:text-white"
                                    >
                                        <option value="deepseek-chat">deepseek-chat (V3 · Cepat)</option>
                                        <option value="deepseek-reasoner">deepseek-reasoner (R1 · Penalaran)</option>
                                    </select>
                                </div>
                                <div>
                                    <InputLabel htmlFor="deepseek_model_reasoner" value="Model Audit (Reasoner)" />
                                    <select
                                        id="deepseek_model_reasoner"
                                        value={data.deepseek_model_reasoner}
                                        onChange={(e) => setData('deepseek_model_reasoner', e.target.value)}
                                        className="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-800 shadow-sm focus:border-brand-400 focus:outline-none focus:ring-2 focus:ring-brand-200 dark:border-white/10 dark:bg-[#1E1B2E] dark:text-white"
                                    >
                                        <option value="deepseek-reasoner">deepseek-reasoner (R1 · Mendalam)</option>
                                        <option value="deepseek-chat">deepseek-chat (V3 · Cepat)</option>
                                    </select>
                                </div>
                            </div>

                            {config.hasDeepSeekKey && (
                                <div className="flex justify-end">
                                    <button
                                        type="button"
                                        onClick={() => setConfirmingClearTarget('deepseek')}
                                        className="inline-flex items-center gap-1.5 rounded-xl border border-rose-200/80 bg-pastel-rose/60 px-3 py-1.5 text-[10.5px] font-extrabold text-rose-600 transition hover:bg-pastel-rose dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-300"
                                    >
                                        <Trash2 className="h-3.5 w-3.5" />
                                        Hapus Kunci DeepSeek
                                    </button>
                                </div>
                            )}
                        </div>
                    )}

                    {/* 2B. Panel Google Gemini */}
                    {data.ai_provider === 'gemini' && (
                        <div className="space-y-4 rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                            <div className="flex items-start gap-2 rounded-xl border border-emerald-200/70 bg-emerald-50/70 px-3 py-2 text-[11px] font-semibold text-emerald-800 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-200">
                                <Zap className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                <span>
                                    {config.hasGeminiKey
                                        ? 'Gemini API Key sudah tersimpan dan dipakai bersama dengan Suara AI (Gemini TTS).'
                                        : 'Satu Google Gemini API Key ini otomatis dipakai bersama untuk Gemini LLM dan Suara AI (Gemini TTS).'}
                                </span>
                            </div>

                            <div>
                                <div className="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                                    <InputLabel htmlFor="ai_gemini_api_key" value="Google Gemini API Key" />
                                    <a
                                        href="https://aistudio.google.com/apikey"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="inline-flex items-center gap-1 rounded-full bg-sky-100 px-2.5 py-1 text-[10px] font-extrabold text-sky-700 transition hover:bg-sky-200/80 dark:bg-sky-500/15 dark:text-sky-300"
                                    >
                                        Ambil API Key di Google AI Studio
                                        <ExternalLink className="h-3 w-3" />
                                    </a>
                                </div>
                                <ProfilePasswordInput
                                    id="ai_gemini_api_key"
                                    icon="key"
                                    className="font-mono text-[12px]"
                                    value={data.gemini_api_key}
                                    onChange={(val) => setData('gemini_api_key', val)}
                                    placeholder={
                                        config.hasGeminiKey
                                            ? '•••••••••••••••••••••••• (Kosongkan jika tetap pakai kunci tersimpan)'
                                            : 'AIzaSy...'
                                    }
                                    showLabel="Tampilkan Gemini API Key"
                                    hideLabel="Sembunyikan Gemini API Key"
                                />
                                <InputError className="mt-1.5" message={errors.gemini_api_key} />
                            </div>

                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <InputLabel htmlFor="gemini_model_chat" value="Model Chat / Copilot" />
                                    <TextInput
                                        id="gemini_model_chat"
                                        value={data.gemini_model_chat}
                                        onChange={(e) => setData('gemini_model_chat', e.target.value)}
                                        placeholder="gemini-2.5-flash"
                                        className="mt-1 block w-full font-mono text-xs"
                                    />
                                    <div className="mt-1.5 flex flex-wrap gap-1">
                                        {GEMINI_CHAT_PRESETS.map((m) => (
                                            <button
                                                key={m}
                                                type="button"
                                                onClick={() => setData('gemini_model_chat', m)}
                                                className={`rounded-full px-2 py-0.5 font-mono text-[9.5px] font-bold transition ${
                                                    data.gemini_model_chat === m
                                                        ? 'bg-lime-300 text-slate-950'
                                                        : 'bg-slate-200/80 text-slate-600 hover:bg-slate-300/70 dark:bg-white/10 dark:text-slate-300'
                                                }`}
                                            >
                                                {m}
                                            </button>
                                        ))}
                                    </div>
                                    <InputError className="mt-1" message={errors.gemini_model_chat} />
                                </div>

                                <div>
                                    <InputLabel htmlFor="gemini_model_reasoner" value="Model Audit (Reasoner)" />
                                    <TextInput
                                        id="gemini_model_reasoner"
                                        value={data.gemini_model_reasoner}
                                        onChange={(e) => setData('gemini_model_reasoner', e.target.value)}
                                        placeholder="gemini-2.5-pro"
                                        className="mt-1 block w-full font-mono text-xs"
                                    />
                                    <div className="mt-1.5 flex flex-wrap gap-1">
                                        {GEMINI_REASONER_PRESETS.map((m) => (
                                            <button
                                                key={m}
                                                type="button"
                                                onClick={() => setData('gemini_model_reasoner', m)}
                                                className={`rounded-full px-2 py-0.5 font-mono text-[9.5px] font-bold transition ${
                                                    data.gemini_model_reasoner === m
                                                        ? 'bg-lime-300 text-slate-950'
                                                        : 'bg-slate-200/80 text-slate-600 hover:bg-slate-300/70 dark:bg-white/10 dark:text-slate-300'
                                                }`}
                                            >
                                                {m}
                                            </button>
                                        ))}
                                    </div>
                                    <InputError className="mt-1" message={errors.gemini_model_reasoner} />
                                </div>
                            </div>

                            {config.hasGeminiKey && (
                                <div className="flex justify-end">
                                    <button
                                        type="button"
                                        onClick={() => setConfirmingClearTarget('gemini')}
                                        className="inline-flex items-center gap-1.5 rounded-xl border border-rose-200/80 bg-pastel-rose/60 px-3 py-1.5 text-[10.5px] font-extrabold text-rose-600 transition hover:bg-pastel-rose dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-300"
                                    >
                                        <Trash2 className="h-3.5 w-3.5" />
                                        Hapus Kunci Gemini
                                    </button>
                                </div>
                            )}
                        </div>
                    )}

                    {/* 2C. Panel 9router / AI Lokal */}
                    {data.ai_provider === 'local' && (
                        <div className="space-y-4 rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                            <div>
                                <span className="mb-1.5 block text-[10px] font-extrabold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">
                                    Preset Gateway / AI Lokal
                                </span>
                                <div className="flex flex-wrap gap-1.5">
                                    {LOCAL_PRESETS.map((preset) => {
                                        const active = data.local_ai_preset === preset.id;
                                        return (
                                            <button
                                                key={preset.id}
                                                type="button"
                                                onClick={() => handleSelectLocalPreset(preset.id)}
                                                className={`rounded-full px-3 py-1 text-[11px] font-extrabold transition ${
                                                    active
                                                        ? 'bg-slate-900 text-white dark:bg-lime-400 dark:text-slate-950'
                                                        : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-100 dark:bg-white/5 dark:text-slate-300 dark:ring-white/10'
                                                }`}
                                            >
                                                {preset.label}
                                            </button>
                                        );
                                    })}
                                </div>
                                {activePresetMeta && (
                                    <p className="mt-1.5 text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                        {activePresetMeta.hint}
                                    </p>
                                )}
                            </div>

                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <InputLabel htmlFor="local_ai_base_url" value="Base URL Endpoint (OpenAI-Compatible)" />
                                    <TextInput
                                        id="local_ai_base_url"
                                        value={data.local_ai_base_url}
                                        onChange={(e) => setData('local_ai_base_url', e.target.value)}
                                        placeholder="http://localhost:20128/v1"
                                        className="mt-1 block w-full font-mono text-xs"
                                    />
                                    <p className="mt-1 text-[10px] text-slate-400 dark:text-slate-500">
                                        Contoh: <code className="font-mono">http://localhost:20128/v1</code> (9router) atau IP LAN / HTTPS VPS.
                                    </p>
                                    <InputError className="mt-1" message={errors.local_ai_base_url} />
                                </div>

                                <div>
                                    <InputLabel htmlFor="local_ai_api_key" value="API Key Gateway (Opsional)" />
                                    <ProfilePasswordInput
                                        id="local_ai_api_key"
                                        icon="key"
                                        className="mt-1 font-mono text-[12px]"
                                        value={data.local_ai_api_key}
                                        onChange={(val) => setData('local_ai_api_key', val)}
                                        placeholder={
                                            config.localHasKey
                                                ? '•••••••••••• (Tersimpan, kosongkan jika tetap)'
                                                : 'Kosongkan jika Ollama / tanpa auth'
                                        }
                                        showLabel="Tampilkan Local API Key"
                                        hideLabel="Sembunyikan Local API Key"
                                    />
                                    <InputError className="mt-1" message={errors.local_ai_api_key} />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <InputLabel htmlFor="local_ai_model_chat" value="Model Chat / Copilot (Wajib)" />
                                    <TextInput
                                        id="local_ai_model_chat"
                                        value={data.local_ai_model_chat}
                                        onChange={(e) => setData('local_ai_model_chat', e.target.value)}
                                        placeholder="mis. combo-default / qwen2.5:14b"
                                        className="mt-1 block w-full font-mono text-xs"
                                    />
                                    <InputError className="mt-1" message={errors.local_ai_model_chat} />
                                </div>

                                <div>
                                    <InputLabel htmlFor="local_ai_model_reasoner" value="Model Audit / Reasoner (Opsional)" />
                                    <TextInput
                                        id="local_ai_model_reasoner"
                                        value={data.local_ai_model_reasoner}
                                        onChange={(e) => setData('local_ai_model_reasoner', e.target.value)}
                                        placeholder="Kosongkan untuk samakan dengan Model Chat"
                                        className="mt-1 block w-full font-mono text-xs"
                                    />
                                    <InputError className="mt-1" message={errors.local_ai_model_reasoner} />
                                </div>
                            </div>

                            {config.localHasKey && (
                                <div className="flex justify-end">
                                    <button
                                        type="button"
                                        onClick={() => setConfirmingClearTarget('local')}
                                        className="inline-flex items-center gap-1.5 rounded-xl border border-rose-200/80 bg-pastel-rose/60 px-3 py-1.5 text-[10.5px] font-extrabold text-rose-600 transition hover:bg-pastel-rose dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-300"
                                    >
                                        <Trash2 className="h-3.5 w-3.5" />
                                        Hapus API Key Lokal
                                    </button>
                                </div>
                            )}
                        </div>
                    )}

                    {/* Daftar model hasil Test & Muat Model (untuk Gemini / Lokal) */}
                    {loadedModels.length > 0 && (data.ai_provider === 'gemini' || data.ai_provider === 'local') && (
                        <div className="rounded-2xl border border-slate-200/80 bg-white/80 p-3.5 dark:border-white/10 dark:bg-white/[0.03]">
                            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                <span className="text-[10.5px] font-extrabold text-slate-700 dark:text-slate-200">
                                    Klik model untuk mengisi:
                                </span>
                                <div className="inline-flex rounded-xl border border-slate-200 bg-slate-100 p-0.5 text-[10px] font-extrabold dark:border-white/10 dark:bg-white/5">
                                    <button
                                        type="button"
                                        onClick={() => setModelClickTarget('chat')}
                                        className={`rounded-lg px-2.5 py-1 transition ${
                                            modelClickTarget === 'chat'
                                                ? 'bg-white text-slate-900 shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                                : 'text-slate-500 dark:text-slate-300'
                                        }`}
                                    >
                                        Model Chat
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setModelClickTarget('reasoner')}
                                        className={`rounded-lg px-2.5 py-1 transition ${
                                            modelClickTarget === 'reasoner'
                                                ? 'bg-white text-slate-900 shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                                : 'text-slate-500 dark:text-slate-300'
                                        }`}
                                    >
                                        Model Audit
                                    </button>
                                </div>
                            </div>
                            <div className="flex max-h-32 flex-wrap gap-1.5 overflow-y-auto">
                                {loadedModels.map((modelId) => (
                                    <button
                                        key={modelId}
                                        type="button"
                                        onClick={() => handleApplyLoadedModel(modelId)}
                                        className="rounded-lg border border-slate-200/80 bg-slate-50 px-2 py-1 font-mono text-[10px] font-bold text-slate-700 transition hover:border-lime-400 hover:bg-lime-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:border-lime-400/50"
                                    >
                                        {modelId}
                                    </button>
                                ))}
                            </div>
                        </div>
                    )}

                    {/* 3. Provider Cadangan (Fallback Opsional) */}
                    <div className="rounded-2xl border border-slate-200/70 bg-white/60 p-3.5 dark:border-white/10 dark:bg-white/[0.02]">
                        <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <InputLabel
                                    htmlFor="ai_fallback_provider"
                                    value="Provider Cadangan (Fallback Opsional)"
                                />
                                <p className="mt-0.5 text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                    Hanya dipakai bila provider utama timeout, kuota habis (402), rate-limit (429), atau server error (5xx).
                                </p>
                            </div>
                            <select
                                id="ai_fallback_provider"
                                value={data.ai_fallback_provider}
                                onChange={(e) => setData('ai_fallback_provider', e.target.value)}
                                className="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-800 shadow-sm focus:border-brand-400 focus:outline-none focus:ring-2 focus:ring-brand-200 dark:border-white/10 dark:bg-[#1E1B2E] dark:text-white sm:w-56"
                            >
                                <option value="">Nonaktif (Default)</option>
                                {PROVIDER_CARDS.filter((p) => p.id !== data.ai_provider).map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                        {fallbackNotReady && (
                            <p className="mt-2 text-[10.5px] font-semibold text-amber-600 dark:text-amber-300">
                                Catatan: Provider cadangan yang dipilih belum memiliki kredensial/konfigurasi tersimpan sehingga tidak akan dijalankan sampai dikonfigurasi.
                            </p>
                        )}
                        <InputError className="mt-1" message={errors.ai_fallback_provider} />
                    </div>

                    {testResult.type && (
                        <div
                            className={`flex items-start gap-2.5 rounded-2xl border p-3.5 text-[11.5px] font-semibold ${
                                testResult.type === 'success'
                                    ? 'border-emerald-200/70 bg-pastel-mint text-emerald-700 dark:border-emerald-400/20 dark:bg-mint/10 dark:text-emerald-300'
                                    : 'border-rose-200/70 bg-pastel-rose text-rose-700 dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-300'
                            }`}
                        >
                            {testResult.type === 'success' ? (
                                <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-300" />
                            ) : (
                                <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-rose-600 dark:text-rose-300" />
                            )}
                            <span>{testResult.message}</span>
                        </div>
                    )}
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4 dark:border-white/5">
                    <div className="flex flex-wrap items-center gap-2.5">
                        <PrimaryButton disabled={processing}>
                            <Sparkles className="h-4 w-4" />
                            Simpan Pengaturan AI
                        </PrimaryButton>

                        <SecondaryButton
                            type="button"
                            onClick={handleTestConnection}
                            disabled={testLoading || testModelLoading || !canTestCurrentProvider}
                        >
                            {testLoading ? (
                                <>
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                    Menguji...
                                </>
                            ) : data.ai_provider === 'deepseek' ? (
                                'Uji Koneksi API'
                            ) : (
                                'Test & Muat Model'
                            )}
                        </SecondaryButton>

                        <SecondaryButton
                            type="button"
                            onClick={handleTestModel}
                            disabled={
                                testModelLoading ||
                                testLoading ||
                                !canTestCurrentProvider ||
                                activeChatModel.trim() === ''
                            }
                        >
                            {testModelLoading ? (
                                <>
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                    Menguji Model...
                                </>
                            ) : (
                                'Uji Model'
                            )}
                        </SecondaryButton>

                        <ProfileSavedPill show={recentlySuccessful} label="Tersimpan!" />
                    </div>
                </div>
            </form>

            <ProfileModalShell
                show={confirmingClearTarget !== null}
                onClose={() => !clearingKey && setConfirmingClearTarget(null)}
                closeable={!clearingKey}
                tone="rose"
                icon={<AlertTriangle />}
                titleId="ai-clear-modal-title"
                title={
                    confirmingClearTarget === 'gemini'
                        ? 'Hapus Kunci API Google Gemini?'
                        : confirmingClearTarget === 'local'
                          ? 'Hapus API Key AI Lokal / 9router?'
                          : 'Hapus Kunci API DeepSeek?'
                }
                subtitle="Kredensial terenkripsi untuk provider tersebut akan dihapus dari profil Anda."
                footer={
                    <>
                        <SecondaryButton
                            onClick={() => setConfirmingClearTarget(null)}
                            disabled={clearingKey}
                        >
                            Batal
                        </SecondaryButton>
                        <DangerButton onClick={confirmClearKey} disabled={clearingKey}>
                            {clearingKey ? 'Menghapus...' : 'Ya, Hapus Kunci'}
                        </DangerButton>
                    </>
                }
            >
                <p className="text-[11.5px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                    {confirmingClearTarget === 'gemini'
                        ? 'Menghapus Gemini API Key akan menonaktifkan Gemini LLM sekaligus Gemini Neural TTS pada profil Anda sampai kunci baru dimasukkan kembali.'
                        : 'Apakah Anda yakin ingin menghapus kunci API ini dari profil Anda?'}
                </p>
            </ProfileModalShell>
        </ProfileCardShell>
    );
}
