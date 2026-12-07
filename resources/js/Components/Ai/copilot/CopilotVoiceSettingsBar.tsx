import React, { useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import { ExternalLink, Loader2, Sparkles, Square, Volume2, X } from 'lucide-react';
import {
    CopilotTtsConfig,
    CopilotVoiceOption,
    VOICE_SPEED_OPTIONS,
} from './useCopilotVoice';

export interface CopilotVoiceSettingsBarProps {
    ttsConfig: CopilotTtsConfig;
    isNeuralProvider: boolean;
    neuralVoiceId: string;
    voiceStyle: string;
    voiceURI: string;
    rate: number;
    voiceOptions: CopilotVoiceOption[];
    hasNaturalIndonesianVoice: boolean;
    isPlayingSample: boolean;
    isSynthesizingSample: boolean;
    onChangeNeuralVoiceId: (voiceId: string) => void;
    onChangeVoiceStyle: (style: string) => void;
    onChangeVoiceURI: (voiceURI: string) => void;
    onChangeRate: (rate: number) => void;
    onToggleSample: () => void;
    onClose: () => void;
}

type GenderFilter = 'all' | 'female' | 'male';

export default function CopilotVoiceSettingsBar({
    ttsConfig,
    isNeuralProvider,
    neuralVoiceId,
    voiceStyle,
    voiceURI,
    rate,
    voiceOptions,
    hasNaturalIndonesianVoice,
    isPlayingSample,
    isSynthesizingSample,
    onChangeNeuralVoiceId,
    onChangeVoiceStyle,
    onChangeVoiceURI,
    onChangeRate,
    onToggleSample,
    onClose,
}: CopilotVoiceSettingsBarProps) {
    const [genderFilter, setGenderFilter] = useState<GenderFilter>('all');

    const filteredNeuralVoices = useMemo(() => {
        if (genderFilter === 'all') return ttsConfig.voices;
        return ttsConfig.voices.filter((v) => v.gender === genderFilter);
    }, [ttsConfig.voices, genderFilter]);

    const selectedNeuralVoice = useMemo(
        () => ttsConfig.voices.find((v) => v.id === neuralVoiceId) ?? ttsConfig.voices[0] ?? null,
        [ttsConfig.voices, neuralVoiceId],
    );

    const femaleCount = useMemo(
        () => ttsConfig.voices.filter((v) => v.gender === 'female').length,
        [ttsConfig.voices],
    );
    const maleCount = useMemo(
        () => ttsConfig.voices.filter((v) => v.gender === 'male').length,
        [ttsConfig.voices],
    );

    const providerLabel =
        ttsConfig.provider === 'edge'
            ? `Edge Neural · ${ttsConfig.voices.length} Suara`
            : ttsConfig.provider === 'gemini'
              ? `Gemini Neural · ${ttsConfig.voices.length} Suara`
              : ttsConfig.provider === 'openai'
                ? `OpenAI Neural · ${ttsConfig.voices.length} Suara`
                : 'Mode Browser (Gratis)';

    const profileUrl = typeof route === 'function' ? route('profile.edit') : '/profile';

    return (
        <div className="space-y-2.5 border-b border-slate-200/80 bg-white/95 px-4 py-3 text-[11px] dark:border-white/10 dark:bg-[#171524]">
            {/* Header Bar */}
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-1.5">
                    {isNeuralProvider ? (
                        <Sparkles className="h-3.5 w-3.5 text-sky-500 dark:text-lime-300" />
                    ) : (
                        <Volume2 className="h-3.5 w-3.5 text-brand-600 dark:text-lime-300" />
                    )}
                    <span className="font-extrabold text-slate-800 dark:text-white">
                        Karakter &amp; Pengaturan Suara
                    </span>
                    <span
                        className={`rounded-full px-2 py-0.5 text-[9.5px] font-extrabold ${
                            ttsConfig.provider === 'edge'
                                ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-200'
                                : ttsConfig.provider === 'gemini'
                                  ? 'bg-sky-100 text-sky-800 dark:bg-sky-500/20 dark:text-sky-200'
                                  : ttsConfig.provider === 'openai'
                                    ? 'bg-violet-100 text-violet-800 dark:bg-violet-500/20 dark:text-violet-200'
                                    : 'bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-300'
                        }`}
                    >
                        {providerLabel}
                    </span>
                </div>
                <button
                    type="button"
                    onClick={onClose}
                    aria-label="Tutup pengaturan suara"
                    className="inline-flex h-6 w-6 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-white/10 dark:hover:text-white"
                >
                    <X className="h-3.5 w-3.5" />
                </button>
            </div>

            {isNeuralProvider ? (
                <div className="space-y-2.5">
                    {/* Filter Gender + Pemilih Karakter Neural */}
                    <div className="space-y-1.5">
                        <div className="flex flex-wrap items-center justify-between gap-1.5">
                            <label
                                htmlFor="copilot_neural_voice_select"
                                className="text-[9.5px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500"
                            >
                                Karakter Suara ({filteredNeuralVoices.length})
                            </label>
                            <div className="inline-flex items-center gap-1 rounded-lg bg-slate-100 p-0.5 dark:bg-white/5">
                                {(
                                    [
                                        { id: 'all', label: `Semua (${ttsConfig.voices.length})` },
                                        { id: 'female', label: `Wanita (${femaleCount})` },
                                        { id: 'male', label: `Pria (${maleCount})` },
                                    ] as const
                                ).map((tab) => (
                                    <button
                                        key={tab.id}
                                        type="button"
                                        onClick={() => setGenderFilter(tab.id)}
                                        className={`rounded-md px-2 py-0.5 text-[9.5px] font-extrabold transition ${
                                            genderFilter === tab.id
                                                ? 'bg-white text-slate-900 shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                                : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'
                                        }`}
                                    >
                                        {tab.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <select
                            id="copilot_neural_voice_select"
                            value={neuralVoiceId}
                            onChange={(e) => onChangeNeuralVoiceId(e.target.value)}
                            className="h-8 w-full rounded-xl border border-slate-200 bg-slate-50 px-2.5 text-[11px] font-bold text-slate-700 focus:border-lime-400 focus:outline-none focus:ring-2 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                        >
                            {filteredNeuralVoices.map((v) => (
                                <option key={v.id} value={v.id}>
                                    {v.name} · {v.gender === 'female' ? 'Wanita' : 'Pria'} ({v.tone}) —{' '}
                                    {v.description}
                                </option>
                            ))}
                        </select>

                        {selectedNeuralVoice && (
                            <p className="text-[10px] font-medium text-slate-500 dark:text-slate-400">
                                <span className="font-extrabold text-slate-700 dark:text-slate-200">
                                    {selectedNeuralVoice.name}
                                </span>{' '}
                                ({selectedNeuralVoice.gender === 'female' ? 'Wanita' : 'Pria'} ·{' '}
                                {selectedNeuralVoice.tone}): {selectedNeuralVoice.description}
                            </p>
                        )}
                    </div>

                    {/* Pemilih Gaya/Mood Bicara */}
                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-12">
                        <div className="sm:col-span-7">
                            <span className="mb-1 block text-[9.5px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                Gaya Bicara
                            </span>
                            <div className="grid grid-cols-2 gap-1">
                                {ttsConfig.styles.map((st) => {
                                    const active = voiceStyle === st.id;
                                    return (
                                        <button
                                            key={st.id}
                                            type="button"
                                            title={st.description}
                                            onClick={() => onChangeVoiceStyle(st.id)}
                                            className={`truncate rounded-xl px-2 py-1.5 text-[10px] font-extrabold transition ${
                                                active
                                                    ? 'bg-sky-500 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                                    : 'border border-slate-200 bg-slate-50 text-slate-600 hover:bg-slate-100 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                                            }`}
                                        >
                                            {st.label}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="sm:col-span-5">
                            <span className="mb-1 block text-[9.5px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                Kecepatan
                            </span>
                            <div className="grid grid-cols-4 gap-1">
                                {VOICE_SPEED_OPTIONS.map((spd) => {
                                    const active = Math.abs(rate - spd) < 0.01;
                                    return (
                                        <button
                                            key={spd}
                                            type="button"
                                            onClick={() => onChangeRate(spd)}
                                            className={`h-8 rounded-xl text-[10.5px] font-extrabold transition ${
                                                active
                                                    ? 'bg-lime-400 text-slate-950 shadow-sm'
                                                    : 'border border-slate-200 bg-slate-50 text-slate-600 hover:bg-slate-100 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                                            }`}
                                        >
                                            {spd}x
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    </div>
                </div>
            ) : (
                <div className="grid grid-cols-1 gap-2 sm:grid-cols-12">
                    <div className="sm:col-span-7">
                        <label
                            htmlFor="copilot_voice_select"
                            className="mb-1 block text-[9.5px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500"
                        >
                            Pilihan Suara Browser
                        </label>
                        <select
                            id="copilot_voice_select"
                            value={voiceURI}
                            onChange={(e) => onChangeVoiceURI(e.target.value)}
                            className="h-8 w-full rounded-xl border border-slate-200 bg-slate-50 px-2.5 text-[11px] font-bold text-slate-700 focus:border-lime-400 focus:outline-none focus:ring-2 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                        >
                            <option value="">Otomatis (Suara Indonesia Terbaik)</option>
                            {voiceOptions.map((opt) => (
                                <option key={opt.voiceURI} value={opt.voiceURI}>
                                    {opt.name}
                                    {opt.isNatural ? ' (Natural)' : ''} · {opt.lang}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="sm:col-span-5">
                        <span className="mb-1 block text-[9.5px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                            Kecepatan
                        </span>
                        <div className="grid grid-cols-4 gap-1">
                            {VOICE_SPEED_OPTIONS.map((spd) => {
                                const active = Math.abs(rate - spd) < 0.01;
                                return (
                                    <button
                                        key={spd}
                                        type="button"
                                        onClick={() => onChangeRate(spd)}
                                        className={`h-8 rounded-xl text-[10.5px] font-extrabold transition ${
                                            active
                                                ? 'bg-lime-400 text-slate-950 shadow-sm'
                                                : 'border border-slate-200 bg-slate-50 text-slate-600 hover:bg-slate-100 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                                        }`}
                                    >
                                        {spd}x
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                </div>
            )}

            {/* Footer Actions & Link Profil */}
            <div className="flex flex-wrap items-center justify-between gap-2 pt-0.5">
                <div className="flex flex-wrap items-center gap-2 text-[10px] font-medium text-slate-500 dark:text-slate-400">
                    {isNeuralProvider ? (
                        <Link
                            href={profileUrl}
                            className="inline-flex items-center gap-1 font-bold text-sky-600 hover:underline dark:text-sky-300"
                        >
                            <span>Ganti Provider / API Key di Profil</span>
                            <ExternalLink className="h-2.5 w-2.5" />
                        </Link>
                    ) : (
                        <>
                            <span>
                                {hasNaturalIndonesianVoice
                                    ? 'Suara Natural browser aktif.'
                                    : 'Ingin 41 karakter suara mirip manusia?'}
                            </span>
                            <Link
                                href={profileUrl}
                                className="inline-flex items-center gap-1 font-extrabold text-brand-600 hover:underline dark:text-lime-300"
                            >
                                <span>Aktifkan Neural TTS di Profil</span>
                                <ExternalLink className="h-2.5 w-2.5" />
                            </Link>
                        </>
                    )}
                </div>

                <button
                    type="button"
                    onClick={onToggleSample}
                    className={`inline-flex items-center gap-1.5 rounded-xl px-2.5 py-1 text-[10.5px] font-extrabold transition ${
                        isPlayingSample || isSynthesizingSample
                            ? 'bg-rose-500 text-white hover:bg-rose-600'
                            : 'bg-slate-900 text-white hover:bg-slate-800 dark:bg-lime-400 dark:text-slate-950 dark:hover:bg-lime-300'
                    }`}
                >
                    {isSynthesizingSample ? (
                        <>
                            <Loader2 className="h-3 w-3 animate-spin" />
                            <span>Menyiapkan...</span>
                        </>
                    ) : isPlayingSample ? (
                        <>
                            <Square className="h-3 w-3 fill-current" />
                            <span>Hentikan</span>
                        </>
                    ) : (
                        <>
                            <Volume2 className="h-3 w-3" />
                            <span>Uji Suara</span>
                        </>
                    )}
                </button>
            </div>
        </div>
    );
}
