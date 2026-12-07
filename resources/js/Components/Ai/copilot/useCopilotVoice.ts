import axios from 'axios';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { sanitizeTextForSpeech, splitSpeechChunks } from './copilotSpeechSanitizer';
import { PcmStreamPlayer } from './pcmStreamPlayer';

export type CopilotTtsProvider = 'browser' | 'edge' | 'gemini' | 'openai';

export interface NeuralVoiceCharacter {
    id: string;
    name: string;
    gender: 'female' | 'male' | string;
    tone: string;
    description: string;
}

export interface NeuralVoiceStyle {
    id: string;
    label: string;
    description: string;
}

export interface CopilotTtsConfig {
    provider: CopilotTtsProvider;
    configured_provider: CopilotTtsProvider;
    has_gemini_key: boolean;
    has_openai_key: boolean;
    default_voice: string;
    default_style: string;
    voices: NeuralVoiceCharacter[];
    styles: NeuralVoiceStyle[];
}

export interface CopilotVoicePreferences {
    autoSpeak: boolean;
    voiceURI: string;
    rate: number;
    style: string;
    neuralVoices: Partial<Record<'edge' | 'gemini' | 'openai', string>>;
}

export interface CopilotVoiceOption {
    voiceURI: string;
    name: string;
    lang: string;
    isNatural: boolean;
    isIndonesian: boolean;
}

export interface SpeakMessageOptions {
    /**
     * Dipanggil tepat pada milidetik pertama audio mulai berbunyi (atau saat fallback dimulai),
     * digunakan oleh mode Sinkron Cerdas agar bubble teks tampil bersamaan dengan suara AI.
     */
    onFirstAudioReady?: () => void;
}

interface BrowserSpeechRecognitionAlternative {
    transcript: string;
}

interface BrowserSpeechRecognitionResult {
    isFinal: boolean;
    length: number;
    [index: number]: BrowserSpeechRecognitionAlternative;
}

interface BrowserSpeechRecognitionEvent {
    resultIndex: number;
    results: {
        length: number;
        [index: number]: BrowserSpeechRecognitionResult;
    };
}

interface BrowserSpeechRecognitionErrorEvent {
    error: string;
}

interface BrowserSpeechRecognition {
    lang: string;
    continuous: boolean;
    interimResults: boolean;
    maxAlternatives: number;
    onstart: (() => void) | null;
    onend: (() => void) | null;
    onresult: ((event: BrowserSpeechRecognitionEvent) => void) | null;
    onerror: ((event: BrowserSpeechRecognitionErrorEvent) => void) | null;
    start: () => void;
    stop: () => void;
    abort: () => void;
}

type SpeechRecognitionConstructor = new () => BrowserSpeechRecognition;

const VOICE_PREFS_STORAGE_KEY = 'sikas_copilot_voice_prefs';
export const VOICE_SPEED_OPTIONS = [0.85, 1, 1.15, 1.3] as const;
const STT_SILENCE_AUTO_SEND_MS = 3500;
const STT_INITIAL_NO_SPEECH_MS = 8000;
const STT_MAX_AUTO_RESTARTS = 8;

const DEFAULT_PREFS: CopilotVoicePreferences = {
    autoSpeak: false,
    voiceURI: '',
    rate: 1,
    style: 'santai',
    neuralVoices: {},
};

const DEFAULT_TTS_CONFIG: CopilotTtsConfig = {
    provider: 'browser',
    configured_provider: 'browser',
    has_gemini_key: false,
    has_openai_key: false,
    default_voice: '',
    default_style: 'santai',
    voices: [],
    styles: [
        { id: 'santai', label: 'Santai & Ramah', description: 'Hangat, akrab, jeda napas alami' },
        { id: 'profesional', label: 'Profesional & Tenang', description: 'Jelas, berwibawa, tenang' },
        { id: 'ceria', label: 'Ceria & Bersemangat', description: 'Antusias, positif, hidup' },
        { id: 'tegas', label: 'Tegas & Ringkas', description: 'Mantap, lugas, fokus inti' },
    ],
};

function loadStoredPrefs(): CopilotVoicePreferences {
    if (typeof window === 'undefined') return DEFAULT_PREFS;
    try {
        const raw = localStorage.getItem(VOICE_PREFS_STORAGE_KEY);
        if (!raw) return DEFAULT_PREFS;
        const parsed = JSON.parse(raw);
        const rate = Number(parsed?.rate);
        const neuralVoices =
            parsed?.neuralVoices && typeof parsed.neuralVoices === 'object'
                ? {
                      edge:
                          typeof parsed.neuralVoices.edge === 'string'
                              ? parsed.neuralVoices.edge
                              : undefined,
                      gemini:
                          typeof parsed.neuralVoices.gemini === 'string'
                              ? parsed.neuralVoices.gemini
                              : undefined,
                      openai:
                          typeof parsed.neuralVoices.openai === 'string'
                              ? parsed.neuralVoices.openai
                              : undefined,
                  }
                : {};

        return {
            autoSpeak: Boolean(parsed?.autoSpeak),
            voiceURI: typeof parsed?.voiceURI === 'string' ? parsed.voiceURI : '',
            rate: Number.isFinite(rate) && rate >= 0.7 && rate <= 1.5 ? rate : 1,
            style: typeof parsed?.style === 'string' && parsed.style ? parsed.style : 'santai',
            neuralVoices,
        };
    } catch {
        return DEFAULT_PREFS;
    }
}

function getSpeechRecognitionCtor(): SpeechRecognitionConstructor | null {
    if (typeof window === 'undefined') return null;
    const w = window as unknown as {
        SpeechRecognition?: SpeechRecognitionConstructor;
        webkitSpeechRecognition?: SpeechRecognitionConstructor;
    };
    return w.SpeechRecognition || w.webkitSpeechRecognition || null;
}

function resolveSafeRoute(name: string, fallbackPath: string): string {
    try {
        if (typeof route === 'function') {
            return route(name);
        }
    } catch {
        // Fallback aman saat HMR sebelum Ziggy ter-refresh
    }
    return fallbackPath;
}

function getCsrfHeaders(): Record<string, string> {
    if (typeof document === 'undefined') return {};
    const headers: Record<string, string> = {};

    const metaToken = document
        .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.getAttribute('content');
    if (metaToken) {
        headers['X-CSRF-TOKEN'] = metaToken;
    }

    const xsrfMatch = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    if (xsrfMatch?.[1]) {
        headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrfMatch[1]);
    }

    return headers;
}

function isNaturalVoiceName(name: string): boolean {
    return /natural|online|neural|wavenet/i.test(name);
}

function isIndonesianLang(lang: string): boolean {
    return /^id([-_]|$)/i.test(lang.trim());
}

function scoreVoice(voice: SpeechSynthesisVoice): number {
    const idLang = isIndonesianLang(voice.lang);
    const natural = isNaturalVoiceName(voice.name);
    if (idLang && natural) return 100;
    if (idLang && /google/i.test(voice.name)) return 80;
    if (idLang) return 60;
    if (natural) return 20;
    return 0;
}

function mapSttErrorToIndonesian(errorCode: string): string {
    switch (errorCode) {
        case 'not-allowed':
        case 'service-not-allowed':
            return 'Izin mikrofon ditolak browser. Pastikan izin mikrofon aktif dan aplikasi dibuka melalui localhost atau HTTPS.';
        case 'no-speech':
            return 'Suara tidak terdeteksi. Silakan tekan mikrofon lagi dan bicara lebih dekat.';
        case 'audio-capture':
            return 'Perangkat mikrofon tidak ditemukan pada komputer/HP ini.';
        case 'network':
            return 'Layanan pengenal suara browser terkendala jaringan. Periksa koneksi internet Anda.';
        case 'aborted':
            return '';
        default:
            return 'Gagal memproses suara mikrofon. Silakan coba lagi.';
    }
}

export function useCopilotVoice() {
    const browserTtsSupported = typeof window !== 'undefined' && 'speechSynthesis' in window;
    const sttSupported = useMemo(() => getSpeechRecognitionCtor() !== null, []);

    const [prefs, setPrefs] = useState<CopilotVoicePreferences>(() => loadStoredPrefs());
    const [ttsConfig, setTtsConfig] = useState<CopilotTtsConfig>(DEFAULT_TTS_CONFIG);
    const [voices, setVoices] = useState<SpeechSynthesisVoice[]>([]);
    const [speakingMessageId, setSpeakingMessageId] = useState<string | null>(null);
    const [synthesizingMessageId, setSynthesizingMessageId] = useState<string | null>(null);
    const [ttsNotice, setTtsNotice] = useState<string | null>(null);
    const [isListening, setIsListening] = useState(false);
    const [sttError, setSttError] = useState<string | null>(null);

    const speechSessionRef = useRef(0);
    const recognitionRef = useRef<BrowserSpeechRecognition | null>(null);
    const listeningSessionIdRef = useRef(0);
    const listeningActiveRef = useRef(false);
    const committedTranscriptRef = useRef('');
    const latestTranscriptRef = useRef('');
    const hasHeardSpeechRef = useRef(false);
    const restartCountRef = useRef(0);
    const silenceTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const onAutoSendRef = useRef<((finalText: string) => void) | null>(null);
    const playerRef = useRef<PcmStreamPlayer | null>(null);
    const htmlAudioRef = useRef<HTMLAudioElement | null>(null);
    const abortControllerRef = useRef<AbortController | null>(null);
    const pcmCacheRef = useRef<Map<string, Uint8Array>>(new Map());
    const mp3CacheRef = useRef<Map<string, string>>(new Map());

    const getPlayer = useCallback((): PcmStreamPlayer => {
        if (!playerRef.current) {
            playerRef.current = new PcmStreamPlayer();
        }
        return playerRef.current;
    }, []);

    const unlockAudio = useCallback(() => {
        getPlayer().unlock();
    }, [getPlayer]);

    const isNeuralProvider =
        ttsConfig.provider === 'edge' ||
        ttsConfig.provider === 'gemini' ||
        ttsConfig.provider === 'openai';
    const ttsSupported = browserTtsSupported || isNeuralProvider;

    const activeNeuralVoiceId = useMemo(() => {
        if (!isNeuralProvider) return '';
        const providerKey = ttsConfig.provider as 'edge' | 'gemini' | 'openai';
        const stored = prefs.neuralVoices[providerKey];
        if (stored && ttsConfig.voices.some((v) => v.id === stored)) {
            return stored;
        }
        return ttsConfig.default_voice || ttsConfig.voices[0]?.id || '';
    }, [isNeuralProvider, ttsConfig, prefs.neuralVoices]);

    // Fetch backend Neural TTS config
    const refreshTtsConfig = useCallback(async () => {
        if (typeof window === 'undefined') return;
        try {
            const url = resolveSafeRoute('api.ai.copilot.tts-config', '/api/ai/copilot/tts-config');
            const res = await axios.get<CopilotTtsConfig>(url);
            if (res.data && res.data.provider) {
                setTtsConfig(res.data);
            }
        } catch {
            // Biarkan fallback ke browser mode bila gagal mengambil konfigurasi
        }
    }, []);

    useEffect(() => {
        void refreshTtsConfig();
    }, [refreshTtsConfig]);

    // Persist preferences
    useEffect(() => {
        if (typeof window === 'undefined') return;
        try {
            localStorage.setItem(VOICE_PREFS_STORAGE_KEY, JSON.stringify(prefs));
        } catch {
            // Abaikan bila localStorage tidak tersedia
        }
    }, [prefs]);

    // Load available browser TTS voices (and react to async voiceschanged)
    useEffect(() => {
        if (!browserTtsSupported) return;
        const synth = window.speechSynthesis;

        const refreshVoices = () => {
            const list = synth.getVoices();
            if (list && list.length > 0) {
                const sorted = [...list].sort((a, b) => scoreVoice(b) - scoreVoice(a));
                setVoices(sorted);
            }
        };

        refreshVoices();
        synth.addEventListener?.('voiceschanged', refreshVoices);
        return () => {
            synth.removeEventListener?.('voiceschanged', refreshVoices);
        };
    }, [browserTtsSupported]);

    const voiceOptions: CopilotVoiceOption[] = useMemo(() => {
        const indonesian = voices.filter((v) => isIndonesianLang(v.lang));
        const pool = indonesian.length > 0 ? indonesian : voices.slice(0, 12);
        return pool.map((v) => ({
            voiceURI: v.voiceURI,
            name: v.name,
            lang: v.lang,
            isNatural: isNaturalVoiceName(v.name),
            isIndonesian: isIndonesianLang(v.lang),
        }));
    }, [voices]);

    const hasNaturalIndonesianVoice = useMemo(
        () => voiceOptions.some((v) => v.isIndonesian && v.isNatural),
        [voiceOptions],
    );

    const resolveSelectedBrowserVoice = useCallback((): SpeechSynthesisVoice | null => {
        if (voices.length === 0) return null;
        if (prefs.voiceURI) {
            const exact = voices.find((v) => v.voiceURI === prefs.voiceURI);
            if (exact) return exact;
        }
        return voices[0] ?? null;
    }, [voices, prefs.voiceURI]);

    const stopSpeaking = useCallback(() => {
        speechSessionRef.current += 1;

        if (abortControllerRef.current) {
            abortControllerRef.current.abort();
            abortControllerRef.current = null;
        }

        if (playerRef.current) {
            playerRef.current.stop();
        }

        if (htmlAudioRef.current) {
            try {
                htmlAudioRef.current.pause();
                htmlAudioRef.current.currentTime = 0;
            } catch {
                // Abaikan
            }
            htmlAudioRef.current = null;
        }

        if (browserTtsSupported) {
            try {
                window.speechSynthesis.cancel();
            } catch {
                // Abaikan error cancel browser
            }
        }

        setSynthesizingMessageId(null);
        setSpeakingMessageId(null);
    }, [browserTtsSupported]);

    const speakWithBrowser = useCallback(
        (
            messageId: string,
            rawContent: string,
            sessionId: number,
            onFirstAudioReady?: () => void,
        ) => {
            if (!browserTtsSupported) {
                setSpeakingMessageId(null);
                setSynthesizingMessageId(null);
                onFirstAudioReady?.();
                return;
            }

            const spokenText = sanitizeTextForSpeech(rawContent, { mode: 'browser' });
            const chunks = splitSpeechChunks(spokenText);
            if (chunks.length === 0) {
                setSpeakingMessageId(null);
                setSynthesizingMessageId(null);
                onFirstAudioReady?.();
                return;
            }

            const synth = window.speechSynthesis;
            try {
                synth.cancel();
            } catch {
                // Abaikan
            }

            const selectedVoice = resolveSelectedBrowserVoice();
            setSynthesizingMessageId(null);
            setSpeakingMessageId(messageId);
            onFirstAudioReady?.();

            const speakChunkAt = (idx: number) => {
                if (speechSessionRef.current !== sessionId) return;
                if (idx >= chunks.length) {
                    setSpeakingMessageId(null);
                    return;
                }

                const utterance = new SpeechSynthesisUtterance(chunks[idx]);
                utterance.lang = selectedVoice?.lang || 'id-ID';
                if (selectedVoice) {
                    utterance.voice = selectedVoice;
                }
                utterance.rate = prefs.rate;
                utterance.pitch = 1;

                utterance.onend = () => {
                    if (speechSessionRef.current !== sessionId) return;
                    speakChunkAt(idx + 1);
                };
                utterance.onerror = () => {
                    if (speechSessionRef.current !== sessionId) return;
                    setSpeakingMessageId(null);
                };

                synth.speak(utterance);
            };

            speakChunkAt(0);
        },
        [browserTtsSupported, prefs.rate, resolveSelectedBrowserVoice],
    );

    const speakMessage = useCallback(
        (messageId: string, rawContent: string, options: SpeakMessageOptions = {}) => {
            if (!ttsSupported) {
                options.onFirstAudioReady?.();
                return;
            }

            stopSpeaking();
            setTtsNotice(null);

            const currentSession = speechSessionRef.current;
            let readyFired = false;
            const fireReadyOnce = () => {
                if (readyFired) return;
                readyFired = true;
                options.onFirstAudioReady?.();
            };

            // Jalur Browser TTS langsung
            if (!isNeuralProvider) {
                speakWithBrowser(messageId, rawContent, currentSession, fireReadyOnce);
                return;
            }

            // Jalur Neural TTS Streaming (Gemini SSE / OpenAI PCM 24kHz) + cache memori + fallback browser
            const spokenText = sanitizeTextForSpeech(rawContent, {
                mode: 'neural',
                maxChars: 900,
            });
            if (!spokenText) {
                fireReadyOnce();
                return;
            }

            const provider = ttsConfig.provider as 'edge' | 'gemini' | 'openai';
            const voiceId = activeNeuralVoiceId;
            const styleId = prefs.style || 'santai';
            const speed = prefs.rate;
            const cacheKey = `${provider}|${voiceId}|${styleId}|${speed}|${spokenText}`;

            // Jalur khusus Edge Neural TTS (MP3 ringan & cepat + HTML5 Audio + cache Blob URL)
            if (provider === 'edge') {
                const playMp3BlobUrl = (blobUrl: string) => {
                    if (speechSessionRef.current !== currentSession) return;
                    const audio = new Audio(blobUrl);
                    htmlAudioRef.current = audio;

                    audio.onplaying = () => {
                        if (speechSessionRef.current !== currentSession) return;
                        setSynthesizingMessageId(null);
                        setSpeakingMessageId(messageId);
                        fireReadyOnce();
                    };
                    audio.onended = () => {
                        if (speechSessionRef.current !== currentSession) return;
                        htmlAudioRef.current = null;
                        setSpeakingMessageId(null);
                    };
                    audio.onerror = () => {
                        if (speechSessionRef.current !== currentSession) return;
                        htmlAudioRef.current = null;
                        setTtsNotice('Pemutaran Edge Neural gagal. Beralih ke suara browser.');
                        speakWithBrowser(messageId, rawContent, currentSession, fireReadyOnce);
                    };

                    void audio
                        .play()
                        .then(() => {
                            if (speechSessionRef.current !== currentSession) return;
                            setSynthesizingMessageId(null);
                            setSpeakingMessageId(messageId);
                            fireReadyOnce();
                        })
                        .catch(() => {
                            if (speechSessionRef.current !== currentSession) return;
                            htmlAudioRef.current = null;
                            setSynthesizingMessageId(null);
                            setSpeakingMessageId(null);
                            setTtsNotice(
                                'Browser memblokir putar otomatis audio. Klik tombol Bacakan untuk memutar.',
                            );
                            fireReadyOnce();
                        });
                };

                const cachedMp3Url = mp3CacheRef.current.get(cacheKey);
                if (cachedMp3Url) {
                    playMp3BlobUrl(cachedMp3Url);
                    return;
                }

                const controller = new AbortController();
                abortControllerRef.current = controller;
                setSynthesizingMessageId(messageId);

                const ttsUrl = resolveSafeRoute('api.ai.copilot.tts', '/api/ai/copilot/tts');

                axios
                    .post<Blob>(
                        ttsUrl,
                        {
                            text: spokenText,
                            voice: voiceId,
                            style: styleId,
                            speed,
                        },
                        {
                            responseType: 'blob',
                            signal: controller.signal,
                        },
                    )
                    .then((res) => {
                        if (speechSessionRef.current !== currentSession) return;
                        abortControllerRef.current = null;

                        const blob = res.data;
                        if (!blob || blob.size === 0 || blob.type.includes('application/json')) {
                            throw new Error('Respons audio Edge Neural tidak valid.');
                        }

                        const blobUrl = URL.createObjectURL(blob);
                        mp3CacheRef.current.set(cacheKey, blobUrl);
                        playMp3BlobUrl(blobUrl);
                    })
                    .catch(async (error: unknown) => {
                        if (speechSessionRef.current !== currentSession) return;
                        abortControllerRef.current = null;
                        setSynthesizingMessageId(null);

                        if (axios.isCancel(error)) {
                            fireReadyOnce();
                            return;
                        }

                        let notice =
                            'Edge Neural TTS sedang terkendala. Beralih otomatis ke suara browser.';
                        if (axios.isAxiosError(error) && error.response?.data instanceof Blob) {
                            try {
                                const errText = await error.response.data.text();
                                const parsed = JSON.parse(errText);
                                if (typeof parsed?.message === 'string' && parsed.message.trim()) {
                                    notice = parsed.message.trim();
                                }
                            } catch {
                                // Gunakan pesan default
                            }
                        }

                        setTtsNotice(notice);
                        speakWithBrowser(messageId, rawContent, currentSession, fireReadyOnce);
                    });
                return;
            }

            const playbackRate = provider === 'gemini' ? speed : 1;

            const player = getPlayer();
            player.unlock();

            // 1. Cek cache PCM di memori browser (putar instan 0ms!)
            const cachedPcm = pcmCacheRef.current.get(cacheKey);
            if (cachedPcm && cachedPcm.length > 0) {
                setSynthesizingMessageId(null);
                setSpeakingMessageId(messageId);
                void player
                    .playBuffer(cachedPcm, {
                        sampleRate: 24000,
                        playbackRate,
                        onFirstChunk: () => {
                            if (speechSessionRef.current !== currentSession) return;
                            fireReadyOnce();
                        },
                        onEnded: () => {
                            if (speechSessionRef.current !== currentSession) return;
                            setSpeakingMessageId(null);
                        },
                    })
                    .catch(() => {
                        if (speechSessionRef.current !== currentSession) return;
                        setTtsNotice('Pemutaran audio Neural gagal. Beralih ke suara browser.');
                        speakWithBrowser(messageId, rawContent, currentSession, fireReadyOnce);
                    });
                return;
            }

            // 2. Streaming real-time dari endpoint /api/ai/copilot/tts/stream
            const controller = new AbortController();
            abortControllerRef.current = controller;
            setSynthesizingMessageId(messageId);

            const streamUrl = resolveSafeRoute(
                'api.ai.copilot.tts-stream',
                '/api/ai/copilot/tts/stream',
            );

            void (async () => {
                try {
                    const response = await fetch(streamUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/octet-stream, application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            ...getCsrfHeaders(),
                        },
                        body: JSON.stringify({
                            text: spokenText,
                            voice: voiceId,
                            style: styleId,
                            speed,
                        }),
                        signal: controller.signal,
                    });

                    if (speechSessionRef.current !== currentSession) return;

                    if (!response.ok || !response.body) {
                        let errMessage =
                            'Neural TTS sedang sibuk atau kuota tercapai. Beralih otomatis ke suara browser.';
                        try {
                            const errJson = await response.json();
                            if (typeof errJson?.message === 'string' && errJson.message.trim()) {
                                errMessage = errJson.message.trim();
                            }
                        } catch {
                            // Gunakan pesan default
                        }
                        throw new Error(errMessage);
                    }

                    const sampleRateHeader = Number(response.headers.get('X-Tts-Sample-Rate'));
                    const sampleRate =
                        Number.isFinite(sampleRateHeader) && sampleRateHeader >= 8000
                            ? sampleRateHeader
                            : 24000;

                    const reader = response.body.getReader();
                    const receivedAudio = await player.playStream(reader, {
                        sampleRate,
                        playbackRate,
                        signal: controller.signal,
                        onFirstChunk: () => {
                            if (speechSessionRef.current !== currentSession) return;
                            setSynthesizingMessageId(null);
                            setSpeakingMessageId(messageId);
                            fireReadyOnce();
                        },
                        onComplete: (fullPcm) => {
                            if (fullPcm.length > 0) {
                                pcmCacheRef.current.set(cacheKey, fullPcm);
                            }
                        },
                        onEnded: () => {
                            if (speechSessionRef.current !== currentSession) return;
                            setSpeakingMessageId(null);
                        },
                    });

                    if (speechSessionRef.current !== currentSession) return;
                    abortControllerRef.current = null;

                    if (!receivedAudio) {
                        throw new Error('Aliran audio Neural TTS kosong. Beralih ke suara browser.');
                    }
                } catch (error: unknown) {
                    if (speechSessionRef.current !== currentSession) return;
                    abortControllerRef.current = null;
                    setSynthesizingMessageId(null);

                    if (error instanceof DOMException && error.name === 'AbortError') {
                        fireReadyOnce();
                        return;
                    }

                    const notice =
                        error instanceof Error && error.message
                            ? error.message
                            : 'Neural TTS sedang sibuk atau kuota tercapai. Beralih otomatis ke suara browser.';
                    setTtsNotice(notice);
                    speakWithBrowser(messageId, rawContent, currentSession, fireReadyOnce);
                }
            })();
        },
        [
            ttsSupported,
            stopSpeaking,
            isNeuralProvider,
            ttsConfig.provider,
            activeNeuralVoiceId,
            prefs.style,
            prefs.rate,
            getPlayer,
            speakWithBrowser,
        ],
    );

    const speakSample = useCallback(() => {
        speakMessage(
            '__sample__',
            'Halo! Saya SIKAS AI Copilot. Gimana kabar pembukuan hari ini? Kalau mau cek saldo kas, realisasi RKAS, atau pajak BOSP, bilang saja ya, saya siap bantu.',
        );
    }, [speakMessage]);

    const clearSilenceTimer = useCallback(() => {
        if (silenceTimerRef.current) {
            clearTimeout(silenceTimerRef.current);
            silenceTimerRef.current = null;
        }
    }, []);

    const teardownRecognition = useCallback(
        (abort = false) => {
            listeningSessionIdRef.current += 1;
            listeningActiveRef.current = false;
            clearSilenceTimer();

            const rec = recognitionRef.current;
            recognitionRef.current = null;
            if (rec) {
                rec.onstart = null;
                rec.onresult = null;
                rec.onerror = null;
                rec.onend = null;
                try {
                    if (abort) {
                        rec.abort();
                    } else {
                        rec.stop();
                    }
                } catch {
                    // Abaikan bila sudah berhenti
                }
            }
            setIsListening(false);
        },
        [clearSilenceTimer],
    );

    const stopListening = useCallback(() => {
        onAutoSendRef.current = null;
        teardownRecognition(true);
    }, [teardownRecognition]);

    const finishListeningAndSend = useCallback(() => {
        const finalText = latestTranscriptRef.current.trim();
        const sendCallback = onAutoSendRef.current;
        onAutoSendRef.current = null;
        teardownRecognition(false);

        if (finalText && sendCallback) {
            sendCallback(finalText);
        }
    }, [teardownRecognition]);

    const startListening = useCallback(
        (
            baseText: string,
            onTranscript: (combinedText: string) => void,
            onAutoSend?: (finalText: string) => void,
        ) => {
            const Ctor = getSpeechRecognitionCtor();
            if (!Ctor) {
                setSttError(
                    'Browser ini belum mendukung dikte suara. Gunakan Google Chrome atau Microsoft Edge.',
                );
                return;
            }

            // Pre-unlock AudioContext tepat saat klik mikrofon (user gesture) agar balasan Auto-Speak
            // setelah auto-kirim 3,5 detik kemudian tidak diblokir kebijakan autoplay browser.
            unlockAudio();
            stopSpeaking();
            setSttError(null);
            teardownRecognition(true);

            const sessionId = listeningSessionIdRef.current + 1;
            listeningSessionIdRef.current = sessionId;
            listeningActiveRef.current = true;
            committedTranscriptRef.current = baseText.trim();
            latestTranscriptRef.current = baseText.trim();
            hasHeardSpeechRef.current = false;
            restartCountRef.current = 0;
            onAutoSendRef.current = onAutoSend ?? null;

            const scheduleSilenceDeadline = (delayMs: number) => {
                clearSilenceTimer();
                silenceTimerRef.current = setTimeout(() => {
                    if (listeningSessionIdRef.current !== sessionId || !listeningActiveRef.current) {
                        return;
                    }
                    const textToSubmit = latestTranscriptRef.current.trim();
                    const sendCb = onAutoSendRef.current;
                    onAutoSendRef.current = null;
                    teardownRecognition(false);

                    if (textToSubmit && hasHeardSpeechRef.current && sendCb) {
                        sendCb(textToSubmit);
                    }
                }, delayMs);
            };

            const launchSegment = () => {
                if (listeningSessionIdRef.current !== sessionId || !listeningActiveRef.current) {
                    return;
                }

                const recognition = new Ctor();
                recognition.lang = 'id-ID';
                recognition.continuous = true;
                recognition.interimResults = true;
                recognition.maxAlternatives = 1;

                recognition.onstart = () => {
                    if (listeningSessionIdRef.current !== sessionId) return;
                    setIsListening(true);
                };

                recognition.onresult = (event: BrowserSpeechRecognitionEvent) => {
                    if (listeningSessionIdRef.current !== sessionId || !listeningActiveRef.current) {
                        return;
                    }

                    let segmentTranscript = '';
                    for (let i = 0; i < event.results.length; i++) {
                        const part = event.results[i]?.[0]?.transcript ?? '';
                        segmentTranscript += part;
                    }

                    const cleanedSegment = segmentTranscript.trim();
                    const prefix = committedTranscriptRef.current;
                    const combined = prefix
                        ? cleanedSegment
                            ? `${prefix} ${cleanedSegment}`
                            : prefix
                        : cleanedSegment;

                    latestTranscriptRef.current = combined;
                    onTranscript(combined);

                    if (cleanedSegment.length > 0) {
                        hasHeardSpeechRef.current = true;
                        // Reset timer 3,5 detik setiap kali ada kata baru terdeteksi
                        scheduleSilenceDeadline(STT_SILENCE_AUTO_SEND_MS);
                    }
                };

                recognition.onerror = (event: BrowserSpeechRecognitionErrorEvent) => {
                    if (listeningSessionIdRef.current !== sessionId) return;

                    // Pada mode continuous Chrome/Edge, 'no-speech' wajar muncul saat pengguna jeda napas —
                    // biarkan auto-resume & timer 3,5 detik yang menanganinya tanpa memutus sesi.
                    if (event.error === 'no-speech' || event.error === 'aborted') {
                        return;
                    }

                    const msg = mapSttErrorToIndonesian(event.error);
                    if (msg) {
                        setSttError(msg);
                    }
                    onAutoSendRef.current = null;
                    teardownRecognition(true);
                };

                recognition.onend = () => {
                    if (listeningSessionIdRef.current !== sessionId) return;

                    if (listeningActiveRef.current) {
                        // Browser menutup sesi lebih awal sebelum jeda 3,5 detik selesai:
                        // simpan teks yang sudah masuk dan sambung ulang otomatis agar tidak terpotong.
                        committedTranscriptRef.current = latestTranscriptRef.current.trim();
                        if (restartCountRef.current < STT_MAX_AUTO_RESTARTS) {
                            restartCountRef.current += 1;
                            launchSegment();
                            return;
                        }

                        // Batas auto-restart tercapai -> akhiri & kirim jika sudah ada ucapan
                        finishListeningAndSend();
                        return;
                    }

                    setIsListening(false);
                    recognitionRef.current = null;
                };

                recognitionRef.current = recognition;
                try {
                    recognition.start();
                } catch {
                    if (hasHeardSpeechRef.current) {
                        finishListeningAndSend();
                    } else {
                        onAutoSendRef.current = null;
                        teardownRecognition(true);
                        setSttError(
                            'Tidak dapat memulai mikrofon. Coba klik tombol mikrofon sekali lagi.',
                        );
                    }
                }
            };

            setIsListening(true);
            // Batas aman awal jika mikrofon diklik tapi tidak ada suara sama sekali (8 detik)
            scheduleSilenceDeadline(STT_INITIAL_NO_SPEECH_MS);
            launchSegment();
        },
        [
            unlockAudio,
            stopSpeaking,
            teardownRecognition,
            clearSilenceTimer,
            finishListeningAndSend,
        ],
    );

    const toggleListening = useCallback(
        (
            baseText: string,
            onTranscript: (combinedText: string) => void,
            onAutoSend?: (finalText: string) => void,
        ) => {
            if (isListening) {
                if (hasHeardSpeechRef.current && latestTranscriptRef.current.trim()) {
                    finishListeningAndSend();
                } else {
                    stopListening();
                }
            } else {
                startListening(baseText, onTranscript, onAutoSend);
            }
        },
        [isListening, finishListeningAndSend, stopListening, startListening],
    );

    const toggleAutoSpeak = useCallback(() => {
        setPrefs((prev) => {
            const nextAuto = !prev.autoSpeak;
            if (!nextAuto) {
                stopSpeaking();
            }
            return { ...prev, autoSpeak: nextAuto };
        });
    }, [stopSpeaking]);

    const setVoiceURI = useCallback((voiceURI: string) => {
        setPrefs((prev) => ({ ...prev, voiceURI }));
    }, []);

    const setNeuralVoiceId = useCallback(
        (voiceId: string) => {
            if (
                ttsConfig.provider !== 'edge' &&
                ttsConfig.provider !== 'gemini' &&
                ttsConfig.provider !== 'openai'
            ) {
                return;
            }
            const providerKey = ttsConfig.provider;
            setPrefs((prev) => ({
                ...prev,
                neuralVoices: {
                    ...prev.neuralVoices,
                    [providerKey]: voiceId,
                },
            }));
        },
        [ttsConfig.provider],
    );

    const setVoiceStyle = useCallback((style: string) => {
        setPrefs((prev) => ({ ...prev, style }));
    }, []);

    const setRate = useCallback((rate: number) => {
        setPrefs((prev) => ({ ...prev, rate }));
    }, []);

    // Cleanup on unmount
    useEffect(() => {
        const cache = pcmCacheRef.current;
        const mp3Cache = mp3CacheRef.current;
        return () => {
            speechSessionRef.current += 1;
            if (abortControllerRef.current) {
                abortControllerRef.current.abort();
            }
            if (playerRef.current) {
                playerRef.current.dispose();
                playerRef.current = null;
            }
            if (htmlAudioRef.current) {
                try {
                    htmlAudioRef.current.pause();
                } catch {
                    // Abaikan
                }
                htmlAudioRef.current = null;
            }
            if (browserTtsSupported) {
                try {
                    window.speechSynthesis.cancel();
                } catch {
                    // Abaikan
                }
            }
            if (silenceTimerRef.current) {
                clearTimeout(silenceTimerRef.current);
                silenceTimerRef.current = null;
            }
            listeningActiveRef.current = false;
            if (recognitionRef.current) {
                try {
                    recognitionRef.current.abort();
                } catch {
                    // Abaikan
                }
            }
            cache.clear();
            mp3Cache.forEach((blobUrl) => URL.revokeObjectURL(blobUrl));
            mp3Cache.clear();
        };
    }, [browserTtsSupported]);

    return {
        ttsSupported,
        sttSupported,
        ttsConfig,
        isNeuralProvider,
        refreshTtsConfig,
        unlockAudio,
        autoSpeak: prefs.autoSpeak,
        voiceURI: prefs.voiceURI,
        neuralVoiceId: activeNeuralVoiceId,
        voiceStyle: prefs.style,
        rate: prefs.rate,
        voiceOptions,
        hasNaturalIndonesianVoice,
        speakingMessageId,
        synthesizingMessageId,
        isSpeaking: speakingMessageId !== null || synthesizingMessageId !== null,
        ttsNotice,
        clearTtsNotice: () => setTtsNotice(null),
        isListening,
        sttError,
        clearSttError: () => setSttError(null),
        toggleAutoSpeak,
        setVoiceURI,
        setNeuralVoiceId,
        setVoiceStyle,
        setRate,
        speakMessage,
        speakSample,
        stopSpeaking,
        toggleListening,
        stopListening,
        finishListeningAndSend,
    };
}
