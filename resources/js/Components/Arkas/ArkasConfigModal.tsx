import { useEffect, useRef, useState } from 'react';
import axios from 'axios';
import Modal from '@/Components/Modal';
import TextInput from '@/Components/TextInput';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { SharedArkasStatus } from '@/types';

type ArkasMode = 'local' | 'online';
type ArkasConfigTab = ArkasMode | 'helper';
type ArkasSource = SharedArkasStatus['source'];

interface LastUploadMeta {
    uploaded_at: string | null;
    size_bytes: number | null;
    sha256: string | null;
    via: string | null;
    device_name: string | null;
    uploaded_by: string | null;
    years: string[];
}

interface AgentMeta {
    has_token: boolean;
    has_helper_token: boolean;
    can_copy_helper_token: boolean;
    helper_token_preview: string | null;
    has_pin: boolean;
    token_created_at: string | null;
    helper_token_created_at: string | null;
    pin_updated_at: string | null;
}

interface HelperMeta {
    binary_exists: boolean;
    binary_size: string | null;
    binary_updated_at: string | null;
}

interface ArkasMetaState {
    active_mode: ArkasMode;
    active_path: string;
    source: ArkasSource;
    exists: boolean;
    uploaded_exists: boolean;
    uploaded_at: string | null;
    uploaded_size: string | null;
    last_upload: LastUploadMeta | null;
    agent: AgentMeta;
    helper: HelperMeta;
    max_upload_mb: number;
    chunk_size_mb: number;
}

interface ArkasConfigModalProps {
    show: boolean;
    onClose: () => void;
    canWrite: boolean;
    onStatusChange?: (status: SharedArkasStatus) => void;
}

const DEFAULT_META: ArkasMetaState = {
    active_mode: 'local',
    active_path: '',
    source: 'none',
    exists: false,
    uploaded_exists: false,
    uploaded_at: null,
    uploaded_size: null,
    last_upload: null,
    agent: {
        has_token: false,
        has_helper_token: false,
        can_copy_helper_token: false,
        helper_token_preview: null,
        has_pin: false,
        token_created_at: null,
        helper_token_created_at: null,
        pin_updated_at: null,
    },
    helper: {
        binary_exists: false,
        binary_size: null,
        binary_updated_at: null,
    },
    max_upload_mb: 500,
    chunk_size_mb: 2,
};

function decodeAxiosError(err: unknown, fallback: string): string {
    if (axios.isCancel(err)) {
        return 'Proses unggahan dibatalkan.';
    }

    if (!axios.isAxiosError(err)) {
        return err instanceof Error && err.message ? err.message : fallback;
    }

    if (!err.response) {
        return 'Koneksi ke server terputus atau diblokir browser (cek jaringan / HTTPS Mixed Content).';
    }

    const status = err.response.status;
    const data = err.response.data as
        | { message?: string; errors?: Record<string, string[] | string> }
        | string
        | undefined;

    if (data && typeof data === 'object') {
        if (data.errors && typeof data.errors === 'object') {
            const firstErr = Object.values(data.errors).flat().find((v) => typeof v === 'string' && v.trim() !== '');
            if (firstErr) {
                return `HTTP ${status}: ${firstErr}`;
            }
        }
        if (typeof data.message === 'string' && data.message.trim() !== '') {
            return `HTTP ${status}: ${data.message}`;
        }
    }

    if (status === 413) {
        return 'HTTP 413 (Payload Too Large): Potongan unggahan ditolak server/proxy. Periksa batas upload Nginx/PHP.';
    }
    if (status === 419) {
        return 'HTTP 419: Sesi login / CSRF kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    }
    if (status === 403) {
        return 'HTTP 403: Akun Anda tidak memiliki izin Kelola Koneksi Database ARKAS.';
    }
    if (status === 429) {
        return 'HTTP 429: Terlalu banyak percobaan. Tunggu beberapa saat lalu coba lagi.';
    }
    if (status >= 500) {
        return `HTTP ${status}: Terjadi kesalahan atau timeout di server saat memproses arkas.db.`;
    }

    return `${fallback} (HTTP ${status}).`;
}

async function computeSha256Optional(file: File): Promise<string | null> {
    if (typeof window === 'undefined' || !window.crypto?.subtle) {
        return null;
    }

    // Hindari konsumsi RAM berlebih di browser untuk file sangat besar (> 150 MB)
    if (file.size > 150 * 1024 * 1024) {
        return null;
    }

    try {
        const buffer = await file.arrayBuffer();
        const digest = await window.crypto.subtle.digest('SHA-256', buffer);
        return Array.from(new Uint8Array(digest))
            .map((b) => b.toString(16).padStart(2, '0'))
            .join('');
    } catch {
        return null;
    }
}

export default function ArkasConfigModal({
    show,
    onClose,
    canWrite,
    onStatusChange,
}: ArkasConfigModalProps) {
    const [activeTab, setActiveTab] = useState<ArkasConfigTab>('local');
    const [arkasPath, setArkasPath] = useState('');
    const [meta, setMeta] = useState<ArkasMetaState>(DEFAULT_META);
    const [isLoadingMeta, setIsLoadingMeta] = useState(false);

    const [selectedDbFile, setSelectedDbFile] = useState<File | null>(null);
    const [isUploading, setIsUploading] = useState(false);
    const [uploadPercent, setUploadPercent] = useState(0);
    const [uploadStage, setUploadStage] = useState('');
    const abortControllerRef = useRef<AbortController | null>(null);
    const fileInputRef = useRef<HTMLInputElement | null>(null);

    const [isSaving, setIsSaving] = useState(false);
    const [isSwitchingMode, setIsSwitchingMode] = useState(false);

    const [agentPin, setAgentPin] = useState('');
    const [isSavingPin, setIsSavingPin] = useState(false);
    const [isDownloadingAgent, setIsDownloadingAgent] = useState(false);
    const [isRevokingToken, setIsRevokingToken] = useState(false);
    const [isDownloadingHelperExe, setIsDownloadingHelperExe] = useState(false);
    const [isGeneratingPairing, setIsGeneratingPairing] = useState(false);
    const [pairingData, setPairingData] = useState<{ code: string; formatted_code: string; expires_at: string } | null>(null);
    const [pairingRemainingSec, setPairingRemainingSec] = useState(0);
    const [copiedPairing, setCopiedPairing] = useState(false);
    const [isGeneratingHelperToken, setIsGeneratingHelperToken] = useState(false);
    const [isRevealingHelperToken, setIsRevealingHelperToken] = useState(false);
    const [revealedHelperToken, setRevealedHelperToken] = useState<string | null>(null);
    const [showHelperToken, setShowHelperToken] = useState(false);
    const [copiedHelperToken, setCopiedHelperToken] = useState(false);
    const [isRevokingHelperToken, setIsRevokingHelperToken] = useState(false);

    const [errorMsg, setErrorMsg] = useState('');
    const [feedbackMsg, setFeedbackMsg] = useState('');

    const isBusy =
        isSaving ||
        isUploading ||
        isSwitchingMode ||
        isSavingPin ||
        isDownloadingAgent ||
        isRevokingToken ||
        isDownloadingHelperExe ||
        isGeneratingPairing ||
        isGeneratingHelperToken ||
        isRevealingHelperToken ||
        isRevokingHelperToken;

    const fetchInfo = async (syncTab = false) => {
        setIsLoadingMeta(true);
        try {
            const res = await axios.get(route('arkas-tools.get-path'));
            const nextMode: ArkasMode = res.data.active_mode === 'online' ? 'online' : 'local';
            const nextMeta: ArkasMetaState = {
                active_mode: nextMode,
                active_path: res.data.active_path || '',
                source: (res.data.source || 'none') as ArkasSource,
                exists: Boolean(res.data.exists),
                uploaded_exists: Boolean(res.data.uploaded_exists),
                uploaded_at: res.data.uploaded_at || null,
                uploaded_size: res.data.uploaded_size || null,
                last_upload: res.data.last_upload || null,
                agent: {
                    has_token: Boolean(res.data.agent?.has_token),
                    has_helper_token: Boolean(res.data.agent?.has_helper_token),
                    can_copy_helper_token: Boolean(res.data.agent?.can_copy_helper_token),
                    helper_token_preview: res.data.agent?.helper_token_preview || null,
                    has_pin: Boolean(res.data.agent?.has_pin),
                    token_created_at: res.data.agent?.token_created_at || null,
                    helper_token_created_at: res.data.agent?.helper_token_created_at || null,
                    pin_updated_at: res.data.agent?.pin_updated_at || null,
                },
                helper: {
                    binary_exists: Boolean(res.data.helper?.binary_exists),
                    binary_size: res.data.helper?.binary_size || null,
                    binary_updated_at: res.data.helper?.binary_updated_at || null,
                },
                max_upload_mb: Number(res.data.max_upload_mb || 500),
                chunk_size_mb: Number(res.data.chunk_size_mb || 2),
            };
            setArkasPath(res.data.path || '');
            setMeta(nextMeta);
            if (syncTab) {
                setActiveTab(nextMode);
            }
            onStatusChange?.({
                active_mode: nextMeta.active_mode,
                source: nextMeta.source,
                exists: nextMeta.exists,
            });
        } catch (err) {
            setErrorMsg(decodeAxiosError(err, 'Gagal mengambil status konfigurasi ARKAS.'));
        } finally {
            setIsLoadingMeta(false);
        }
    };

    useEffect(() => {
        if (!show) {
            setPairingData(null);
            setPairingRemainingSec(0);
            setCopiedPairing(false);
            setRevealedHelperToken(null);
            setShowHelperToken(false);
            setCopiedHelperToken(false);
            return;
        }
        setErrorMsg('');
        setFeedbackMsg('');
        setSelectedDbFile(null);
        setAgentPin('');
        setUploadPercent(0);
        setUploadStage('');
        void fetchInfo(true);
    }, [show]);

    useEffect(() => {
        if (!pairingData) return;
        const tick = () => {
            const diffSec = Math.max(0, Math.floor((Date.parse(pairingData.expires_at) - Date.now()) / 1000));
            setPairingRemainingSec(diffSec);
            if (diffSec <= 0) {
                setPairingData(null);
                setCopiedPairing(false);
            }
        };
        tick();
        const timer = window.setInterval(tick, 1000);
        return () => window.clearInterval(timer);
    }, [pairingData]);

    const handleSwitchMode = async (mode: ArkasMode) => {
        setIsSwitchingMode(true);
        setErrorMsg('');
        setFeedbackMsg('');
        try {
            const res = await axios.post(route('arkas-tools.set-mode'), { mode });
            await fetchInfo(false);
            setActiveTab(mode);
            setFeedbackMsg(res.data.message || 'Mode sumber database ARKAS berhasil diubah.');
        } catch (err) {
            setErrorMsg(decodeAxiosError(err, 'Gagal mengubah mode sumber ARKAS.'));
        } finally {
            setIsSwitchingMode(false);
        }
    };

    const handleSaveLocalPath = async () => {
        setIsSaving(true);
        setErrorMsg('');
        setFeedbackMsg('');
        try {
            const res = await axios.post(route('arkas-tools.save-path'), {
                path: arkasPath,
                activate_local: true,
            });
            await fetchInfo(false);
            setFeedbackMsg(res.data.message || 'Mode PC Lokal diaktifkan & path berhasil disimpan.');
        } catch (err) {
            setErrorMsg(decodeAxiosError(err, 'Gagal menyimpan path lokal ARKAS.'));
        } finally {
            setIsSaving(false);
        }
    };

    const handleCancelUpload = () => {
        abortControllerRef.current?.abort();
    };

    const handleChunkedUpload = async () => {
        if (!selectedDbFile) return;

        const maxBytes = meta.max_upload_mb * 1024 * 1024;
        if (selectedDbFile.size > maxBytes) {
            setErrorMsg(`Ukuran file melebihi batas maksimal (${meta.max_upload_mb} MB).`);
            return;
        }

        setIsUploading(true);
        setErrorMsg('');
        setFeedbackMsg('');
        setUploadPercent(0);
        setUploadStage('Menyiapkan unggahan...');

        const controller = new AbortController();
        abortControllerRef.current = controller;

        try {
            const chunkSizeBytes = Math.max(1, Math.min(4, meta.chunk_size_mb)) * 1024 * 1024;
            const totalChunks = Math.ceil(selectedDbFile.size / chunkSizeBytes);

            setUploadStage('Menghitung checksum file...');
            const sha256 = await computeSha256Optional(selectedDbFile);

            setUploadStage('Membuat sesi unggahan...');
            const initRes = await axios.post(
                route('arkas-tools.upload-init'),
                {
                    filename: selectedDbFile.name,
                    total_size: selectedDbFile.size,
                    chunk_size: chunkSizeBytes,
                    total_chunks: totalChunks,
                    sha256,
                },
                { signal: controller.signal },
            );

            if (initRes.data.already_up_to_date) {
                setUploadPercent(100);
                setUploadStage('Sudah paling baru');
                setSelectedDbFile(null);
                if (fileInputRef.current) fileInputRef.current.value = '';
                await fetchInfo(false);
                setFeedbackMsg(initRes.data.message || 'Database arkas.db di server sudah identik.');
                return;
            }

            const uploadId: string = initRes.data.upload_id;
            const chunkUrl = route('arkas-tools.upload-chunk');

            for (let idx = 0; idx < totalChunks; idx++) {
                const start = idx * chunkSizeBytes;
                const end = Math.min(selectedDbFile.size, start + chunkSizeBytes);
                const blobSlice = selectedDbFile.slice(start, end);

                let attempt = 0;
                const maxAttempts = 3;
                while (attempt < maxAttempts) {
                    attempt++;
                    setUploadStage(
                        attempt > 1
                            ? `Mengulang bagian ${idx + 1}/${totalChunks} (percobaan ${attempt}/${maxAttempts})...`
                            : `Mengunggah bagian ${idx + 1} dari ${totalChunks}...`,
                    );

                    const formData = new FormData();
                    formData.append('upload_id', uploadId);
                    formData.append('chunk_index', String(idx));
                    formData.append('chunk', blobSlice, `chunk_${idx}.part`);

                    try {
                        await axios.post(chunkUrl, formData, {
                            signal: controller.signal,
                            timeout: 120000,
                        });
                        break;
                    } catch (chunkErr) {
                        if (axios.isCancel(chunkErr)) {
                            throw chunkErr;
                        }
                        const status = axios.isAxiosError(chunkErr) ? chunkErr.response?.status : undefined;
                        if (status && [401, 403, 404, 413, 419, 422, 429].includes(status)) {
                            throw chunkErr;
                        }
                        if (attempt >= maxAttempts) {
                            throw chunkErr;
                        }
                        await new Promise((resolve) => setTimeout(resolve, attempt * 1500));
                    }
                }

                const pct = Math.min(95, Math.round(((idx + 1) / totalChunks) * 95));
                setUploadPercent(pct);
            }

            setUploadStage('Menggabungkan & memverifikasi dekripsi SQLCipher...');
            const finalRes = await axios.post(
                route('arkas-tools.upload-finalize'),
                { upload_id: uploadId },
                { signal: controller.signal, timeout: 120000 },
            );

            setUploadPercent(100);
            setUploadStage('Selesai');
            setSelectedDbFile(null);
            if (fileInputRef.current) fileInputRef.current.value = '';
            await fetchInfo(false);
            setFeedbackMsg(finalRes.data.message || 'Database arkas.db berhasil diunggah dan diverifikasi.');
        } catch (err) {
            setErrorMsg(decodeAxiosError(err, 'Gagal mengunggah file arkas.db.'));
        } finally {
            abortControllerRef.current = null;
            setIsUploading(false);
        }
    };

    const handleRemoveUploadedDb = async () => {
        setIsUploading(true);
        setErrorMsg('');
        setFeedbackMsg('');
        try {
            const res = await axios.delete(route('arkas-tools.remove-uploaded-db'));
            await fetchInfo(false);
            setFeedbackMsg(res.data.message || 'File arkas.db unggahan dihapus.');
        } catch (err) {
            setErrorMsg(decodeAxiosError(err, 'Gagal menghapus file unggahan.'));
        } finally {
            setIsUploading(false);
        }
    };

    const handleSaveAgentPin = async () => {
        setIsSavingPin(true);
        setErrorMsg('');
        setFeedbackMsg('');
        try {
            const res = await axios.post(route('arkas-tools.agent-pin'), { pin: agentPin });
            setAgentPin('');
            await fetchInfo(false);
            setFeedbackMsg(res.data.message || 'PIN Sinkronisasi Agent berhasil disimpan.');
        } catch (err) {
            setErrorMsg(decodeAxiosError(err, 'Gagal menyimpan PIN Sinkronisasi Agent.'));
        } finally {
            setIsSavingPin(false);
        }
    };

    const downloadBlobFile = async ({
        method,
        url,
        filename,
        mimeType,
        fallbackError,
    }: {
        method: 'get' | 'post';
        url: string;
        filename: string;
        mimeType: string;
        fallbackError: string;
    }): Promise<boolean> => {
        try {
            const res =
                method === 'post'
                    ? await axios.post(url, {}, { responseType: 'blob' })
                    : await axios.get(url, { responseType: 'blob' });
            const blob = new Blob([res.data], { type: mimeType });
            const objectUrl = window.URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = objectUrl;
            link.setAttribute('download', filename);
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.URL.revokeObjectURL(objectUrl);
            return true;
        } catch (err) {
            if (axios.isAxiosError(err) && err.response?.data instanceof Blob) {
                try {
                    const text = await err.response.data.text();
                    const parsed = JSON.parse(text) as { message?: string };
                    if (parsed.message) {
                        setErrorMsg(`HTTP ${err.response.status}: ${parsed.message}`);
                        return false;
                    }
                } catch {
                    // fallback to standard decoder
                }
            }
            setErrorMsg(decodeAxiosError(err, fallbackError));
            return false;
        }
    };

    const handleDownloadAgent = async () => {
        setIsDownloadingAgent(true);
        setErrorMsg('');
        setFeedbackMsg('');
        try {
            const ok = await downloadBlobFile({
                method: 'post',
                url: route('arkas-tools.agent-download'),
                filename: 'SIKAS-Arkas-Sync.bat',
                mimeType: 'application/octet-stream',
                fallbackError: 'Gagal mengunduh Agent Sync Tool.',
            });
            if (ok) {
                await fetchInfo(false);
                setFeedbackMsg('Token baru dibuat & SIKAS-Arkas-Sync.bat berhasil diunduh. File .bat lama otomatis nonaktif.');
            }
        } finally {
            setIsDownloadingAgent(false);
        }
    };

    const handleRevokeToken = async () => {
        setIsRevokingToken(true);
        setErrorMsg('');
        setFeedbackMsg('');
        try {
            const res = await axios.delete(route('arkas-tools.agent-revoke'));
            await fetchInfo(false);
            setFeedbackMsg(res.data.message || 'Token Agent berhasil dicabut.');
        } catch (err) {
            setErrorMsg(decodeAxiosError(err, 'Gagal mencabut token Agent.'));
        } finally {
            setIsRevokingToken(false);
        }
    };

    const handleDownloadHelperExe = async () => {
        setIsDownloadingHelperExe(true);
        setErrorMsg('');
        setFeedbackMsg('');
        try {
            const ok = await downloadBlobFile({
                method: 'get',
                url: route('arkas-tools.helper-download-exe'),
                filename: 'SIKAS-ARKAS-Helper.exe',
                mimeType: 'application/octet-stream',
                fallbackError: 'Gagal mengunduh SIKAS-ARKAS-Helper.exe.',
            });
            if (ok) {
                setFeedbackMsg('SIKAS-ARKAS-Helper.exe berhasil diunduh.');
            }
        } finally {
            setIsDownloadingHelperExe(false);
        }
    };

    const handleGeneratePairingCode = async () => {
        setIsGeneratingPairing(true);
        setErrorMsg('');
        setFeedbackMsg('');
        setCopiedPairing(false);
        try {
            const res = await axios.post(route('arkas-tools.helper-pairing-code'));
            const code = String(res.data.pairing_code || '');
            const formatted = String(res.data.formatted_code || code);
            const expiresAt = String(res.data.expires_at || '');
            setPairingData({ code, formatted_code: formatted, expires_at: expiresAt });
            setPairingRemainingSec(Number(res.data.ttl_seconds || 300));
            setFeedbackMsg('Kode Pairing 6 Digit siap digunakan (berlaku 5 menit, hanya 1× pakai).');
        } catch (err) {
            setErrorMsg(decodeAxiosError(err, 'Gagal membuat Kode Pairing 6 Digit.'));
        } finally {
            setIsGeneratingPairing(false);
        }
    };

    const copyTextReliable = async (text: string): Promise<boolean> => {
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(text);
                return true;
            }
        } catch {
            // fallback below
        }

        try {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.focus();
            ta.select();
            const ok = document.execCommand('copy');
            ta.remove();
            return ok;
        } catch {
            return false;
        }
    };

    const handleCopyPairingCode = async () => {
        if (!pairingData?.code) return;
        const ok = await copyTextReliable(pairingData.code);
        setCopiedPairing(ok);
        if (ok) {
            window.setTimeout(() => setCopiedPairing(false), 2000);
        }
    };

    const handleGenerateHelperToken = async () => {
        setIsGeneratingHelperToken(true);
        setErrorMsg('');
        setFeedbackMsg('');
        setCopiedHelperToken(false);
        try {
            const res = await axios.post(route('arkas-tools.helper-generate-token'));
            const token = String(res.data.token || '');
            setRevealedHelperToken(token);
            setShowHelperToken(true);
            setMeta((prev) => ({
                ...prev,
                agent: {
                    has_token: Boolean(res.data.agent?.has_token),
                    has_helper_token: Boolean(res.data.agent?.has_helper_token),
                    can_copy_helper_token: Boolean(res.data.agent?.can_copy_helper_token),
                    helper_token_preview: res.data.agent?.helper_token_preview || null,
                    has_pin: Boolean(res.data.agent?.has_pin),
                    token_created_at: res.data.agent?.token_created_at || null,
                    helper_token_created_at: res.data.agent?.helper_token_created_at || null,
                    pin_updated_at: res.data.agent?.pin_updated_at || null,
                },
            }));
            setFeedbackMsg(
                res.data.message ||
                    'Token Helper baru berhasil dibuat, disimpan (hash SHA-256 & terenkripsi), dan siap disalin.',
            );
        } catch (err) {
            setErrorMsg(decodeAxiosError(err, 'Gagal membuat Token Helper baru.'));
        } finally {
            setIsGeneratingHelperToken(false);
        }
    };

    const fetchRevealedHelperToken = async (): Promise<string | null> => {
        if (revealedHelperToken) return revealedHelperToken;
        setIsRevealingHelperToken(true);
        setErrorMsg('');
        try {
            const res = await axios.post(route('arkas-tools.helper-reveal-token'));
            const token = String(res.data.token || '');
            if (!token) return null;
            setRevealedHelperToken(token);
            return token;
        } catch (err) {
            setErrorMsg(decodeAxiosError(err, 'Gagal mengambil Token Helper tersimpan.'));
            return null;
        } finally {
            setIsRevealingHelperToken(false);
        }
    };

    const handleToggleRevealHelperToken = async () => {
        if (showHelperToken) {
            setShowHelperToken(false);
            return;
        }
        const token = await fetchRevealedHelperToken();
        if (token) {
            setShowHelperToken(true);
        }
    };

    const handleCopyHelperToken = async () => {
        const token = await fetchRevealedHelperToken();
        if (!token) return;
        const ok = await copyTextReliable(token);
        if (ok) {
            setCopiedHelperToken(true);
            setFeedbackMsg('Token Helper berhasil disalin ke clipboard.');
            window.setTimeout(() => setCopiedHelperToken(false), 2000);
        } else {
            setErrorMsg('Browser tidak mengizinkan penyalinan otomatis. Tampilkan token lalu salin secara manual.');
        }
    };

    const handleRevokeHelperToken = async () => {
        setIsRevokingHelperToken(true);
        setErrorMsg('');
        setFeedbackMsg('');
        try {
            const res = await axios.delete(route('arkas-tools.helper-revoke'));
            setPairingData(null);
            setPairingRemainingSec(0);
            setCopiedPairing(false);
            setRevealedHelperToken(null);
            setShowHelperToken(false);
            setCopiedHelperToken(false);
            await fetchInfo(false);
            setFeedbackMsg(res.data.message || 'Token ARKAS Auto-Fill Helper berhasil dicabut.');
        } catch (err) {
            setErrorMsg(decodeAxiosError(err, 'Gagal mencabut token Helper.'));
        } finally {
            setIsRevokingHelperToken(false);
        }
    };

    const sourceLabel: Record<ArkasSource, string> = {
        manual: 'Path Manual Server',
        uploaded: 'File Unggahan Server (VPS)',
        auto: 'Auto-Detect Windows Lokal',
        manual_missing: 'Path Manual Tidak Ditemukan',
        uploaded_missing: 'Belum Ada File Unggahan',
        none: 'Belum Terhubung',
    };

    return (
        <Modal show={show} onClose={() => !isBusy && onClose()} maxWidth="2xl">
            <div className="relative overflow-hidden">
                <div className="pointer-events-none absolute -right-10 -top-16 h-40 w-40 rounded-full bg-brand-500/10 blur-3xl" />

                {/* Header */}
                <div className="relative flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/5">
                    <div className="flex items-center gap-3">
                        <span className="flex h-10 w-10 items-center justify-center rounded-2xl bg-pastel-lavender text-brand-600 dark:bg-brand-500/15 dark:text-brand-300">
                            <svg className="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                                <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z" />
                            </svg>
                        </span>
                        <div>
                            <h2 className="text-[14px] font-extrabold text-slate-900 dark:text-white">
                                Konfigurasi Database ARKAS
                            </h2>
                            <p className="text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                Pilih mode sumber <code className="rounded bg-slate-100 px-1 py-0.5 text-[9.5px] font-bold text-brand-600 dark:bg-white/10 dark:text-brand-300">arkas.db</code> secara eksplisit: PC Lokal atau Online / VPS.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={() => !isBusy && onClose()}
                        className="flex h-7 w-7 items-center justify-center rounded-xl bg-slate-50 text-slate-400 transition hover:bg-slate-100 hover:text-slate-800 dark:bg-white/5 dark:hover:bg-white/10 dark:hover:text-white"
                        aria-label="Tutup"
                    >
                        <svg className="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2.5} strokeLinecap="round">
                            <path d="M18 6 6 18M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div className="max-h-[78vh] space-y-4 overflow-y-auto px-6 py-5">
                    {/* Status Banner */}
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-slate-100 bg-slate-50/80 px-4 py-3 text-[11px] dark:border-white/10 dark:bg-white/[0.03]">
                        <div>
                            <p className="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                Mode Sumber Aktif Saat Ini
                            </p>
                            <p className="mt-0.5 text-[12px] font-extrabold text-slate-800 dark:text-white">
                                {meta.active_mode === 'online' ? 'Mode Online / VPS (File Unggahan)' : 'Mode PC Lokal (Jalur Server)'}
                            </p>
                        </div>
                        <span
                            className={`rounded-full px-2.5 py-1 text-[10px] font-bold ${
                                isLoadingMeta
                                    ? 'bg-slate-200 text-slate-600 dark:bg-white/10 dark:text-slate-300'
                                    : meta.exists
                                      ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300'
                                      : 'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300'
                            }`}
                        >
                            {isLoadingMeta ? 'Memuat...' : sourceLabel[meta.source]}
                        </span>
                    </div>

                    {/* 3 Tab Switcher */}
                    <div className="grid grid-cols-3 gap-1.5 rounded-2xl bg-slate-100/80 p-1.5 dark:bg-white/[0.04]">
                        <button
                            type="button"
                            onClick={() => {
                                setActiveTab('local');
                                setErrorMsg('');
                                setFeedbackMsg('');
                            }}
                            disabled={isBusy}
                            className={`flex items-center justify-center gap-1.5 rounded-xl px-2.5 py-2 text-[11px] font-bold transition ${
                                activeTab === 'local'
                                    ? 'bg-white text-slate-900 shadow-sm dark:bg-[#252438] dark:text-white'
                                    : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'
                            }`}
                        >
                            <span>1. Mode PC Lokal</span>
                            {meta.active_mode === 'local' && (
                                <span className="rounded-full bg-emerald-500/15 px-1.5 py-0.5 text-[8.5px] font-extrabold text-emerald-600 dark:text-emerald-300">
                                    AKTIF
                                </span>
                            )}
                        </button>
                        <button
                            type="button"
                            onClick={() => {
                                setActiveTab('online');
                                setErrorMsg('');
                                setFeedbackMsg('');
                            }}
                            disabled={isBusy}
                            className={`flex items-center justify-center gap-1.5 rounded-xl px-2.5 py-2 text-[11px] font-bold transition ${
                                activeTab === 'online'
                                    ? 'bg-white text-slate-900 shadow-sm dark:bg-[#252438] dark:text-white'
                                    : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'
                            }`}
                        >
                            <span>2. Online / VPS</span>
                            {meta.active_mode === 'online' && (
                                <span className="rounded-full bg-emerald-500/15 px-1.5 py-0.5 text-[8.5px] font-extrabold text-emerald-600 dark:text-emerald-300">
                                    AKTIF
                                </span>
                            )}
                        </button>
                        <button
                            type="button"
                            onClick={() => {
                                setActiveTab('helper');
                                setErrorMsg('');
                                setFeedbackMsg('');
                            }}
                            disabled={isBusy}
                            className={`flex items-center justify-center gap-1.5 rounded-xl px-2.5 py-2 text-[11px] font-bold transition ${
                                activeTab === 'helper'
                                    ? 'bg-white text-slate-900 shadow-sm dark:bg-[#252438] dark:text-white'
                                    : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'
                            }`}
                        >
                            <span>3. Auto-Fill RKAS &amp; BKU</span>
                        </button>
                    </div>

                    {!canWrite ? (
                        <div className="rounded-2xl border border-amber-200/70 bg-amber-50/70 px-4 py-3 text-[11px] font-medium text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-300">
                            Akun Anda hanya memiliki izin baca. Pengaturan path, unggahan database, dan Agent Sync hanya dapat diubah oleh akun dengan hak <strong>Kelola Koneksi &amp; Upload DB ARKAS</strong>.
                        </div>
                    ) : activeTab === 'local' ? (
                        /* ================= TAB 1: MODE PC LOKAL ================= */
                        <div className="space-y-4 rounded-2xl border border-slate-100 bg-slate-50/40 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                            <div>
                                <p className="text-[11.5px] font-extrabold text-slate-800 dark:text-white">
                                    Jalur File Lokal Server (Satu Perangkat dengan ARKAS)
                                </p>
                                <p className="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                    Gunakan mode ini jika newSIKAS terpasang di PC/server Windows yang sama dengan aplikasi ARKAS Desktop.
                                </p>
                            </div>

                            <div>
                                <label className="mb-1.5 block text-[10px] font-extrabold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">
                                    Path File arkas.db (Kosongkan untuk Auto-Detect Windows)
                                </label>
                                <TextInput
                                    className="w-full"
                                    placeholder="C:\Users\NAMA_USER\AppData\Roaming\Arkas\arkas.db"
                                    value={arkasPath}
                                    onChange={(e) => setArkasPath(e.target.value)}
                                    disabled={isBusy}
                                />
                                <p className="mt-1.5 text-[9.5px] font-medium leading-relaxed text-slate-400 dark:text-slate-500">
                                    Contoh lokasi umum:{' '}
                                    <span className="select-all font-semibold text-slate-500 dark:text-slate-400">
                                        C:\Users\NAMA_USER\AppData\Roaming\Arkas\arkas.db
                                    </span>
                                </p>
                            </div>

                            <div className="flex flex-wrap items-center justify-end gap-2 pt-1">
                                <PrimaryButton type="button" onClick={handleSaveLocalPath} disabled={isBusy}>
                                    {isSaving ? 'Menyimpan...' : 'Aktifkan Mode PC Lokal & Simpan Path'}
                                </PrimaryButton>
                            </div>
                        </div>
                    ) : activeTab === 'helper' ? (
                        /* ================= TAB 3: AUTO-FILL RKAS & BKU KE ARKAS 4 ================= */
                        <div className="space-y-4">
                            <div className="rounded-2xl border border-indigo-200/70 bg-indigo-50/70 px-4 py-3 text-[11px] dark:border-indigo-500/20 dark:bg-indigo-500/10">
                                <p className="font-extrabold text-indigo-800 dark:text-indigo-200">
                                    Auto-Fill RKAS &amp; BKU ke ARKAS 4.3.3 (Desktop Helper v2.2)
                                </p>
                                <p className="mt-1 text-[10px] font-medium leading-relaxed text-indigo-700/90 dark:text-indigo-200/80">
                                    Mengisi form RKAS (Awal, Perubahan &amp; Pergeseran), BKU Belanja (3 langkah, perorangan/toko, nomor telepon, multi-item &amp; multi-kegiatan), serta Auto-Fill <strong>Lapor Pajak</strong> lintas bulan &amp; multi-NTPN langsung melalui frontend <strong>ARKAS 4.3.3</strong> tanpa menyentuh <code className="font-bold">arkas.db</code> dan <strong>tidak pernah menekan Simpan otomatis</strong>. Bekerja untuk SIKAS Lokal maupun Online.
                                </p>
                            </div>

                            {/* Step 1: PIN */}
                            <div className="rounded-2xl border border-slate-200/80 bg-white/70 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                                <div className="grid grid-cols-1 gap-2 sm:grid-cols-[1fr_auto]">
                                    <div>
                                        <label className="mb-1 block text-[9.5px] font-extrabold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">
                                            1. PIN Sinkronisasi (4–6 Digit Angka)
                                            {meta.agent.has_pin && (
                                                <span className="ml-2 font-bold normal-case text-emerald-600 dark:text-emerald-400">
                                                    • Sudah diatur ({meta.agent.pin_updated_at})
                                                </span>
                                            )}
                                        </label>
                                        <TextInput
                                            type="password"
                                            inputMode="numeric"
                                            maxLength={6}
                                            className="w-full"
                                            placeholder={
                                                meta.agent.has_pin
                                                    ? 'Isi PIN baru jika ingin mengubah (4-6 digit)'
                                                    : 'Contoh: 123456'
                                            }
                                            value={agentPin}
                                            onChange={(e) => setAgentPin(e.target.value.replace(/\D/g, '').slice(0, 6))}
                                            disabled={isBusy}
                                        />
                                    </div>
                                    <div className="flex items-end">
                                        <SecondaryButton
                                            type="button"
                                            onClick={handleSaveAgentPin}
                                            disabled={agentPin.length < 4 || isBusy}
                                            className="w-full justify-center sm:w-auto"
                                        >
                                            {isSavingPin ? 'Menyimpan...' : meta.agent.has_pin ? 'Ubah PIN' : 'Simpan PIN'}
                                        </SecondaryButton>
                                    </div>
                                </div>
                                <p className="mt-1.5 text-[9.5px] font-medium text-slate-400 dark:text-slate-500">
                                    PIN sama dengan Agent Sync dan tidak pernah disimpan di file maupun log komputer.
                                </p>
                            </div>

                            {/* Step 2: Download .exe & sikas-helper.json */}
                            <div className="rounded-2xl border border-slate-200/80 bg-white/70 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <p className="text-[11.5px] font-extrabold text-slate-800 dark:text-slate-100">
                                            2. Unduh Aplikasi Helper &amp; Hubungkan
                                        </p>
                                        <p className="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                            Token Helper terpisah dari token <code className="font-bold">.bat</code> Agent Sync sehingga keduanya bisa aktif bersamaan.
                                        </p>
                                    </div>
                                    <span
                                        className={`rounded-full px-2 py-0.5 text-[9.5px] font-bold ${
                                            meta.agent.has_helper_token
                                                ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300'
                                                : 'bg-slate-200 text-slate-600 dark:bg-white/10 dark:text-slate-400'
                                        }`}
                                    >
                                        {meta.agent.has_helper_token ? 'Token Helper Aktif' : 'Belum Ada Token Helper'}
                                    </span>
                                </div>

                                <div className="mt-3 flex flex-wrap items-center gap-2">
                                    <PrimaryButton
                                        type="button"
                                        onClick={handleGenerateHelperToken}
                                        disabled={!meta.agent.has_pin || isBusy}
                                    >
                                        {isGeneratingHelperToken
                                            ? 'Membuat Token...'
                                            : meta.agent.has_helper_token
                                              ? 'Buat Token Baru'
                                              : 'Buat Token Helper'}
                                    </PrimaryButton>

                                    <SecondaryButton
                                        type="button"
                                        onClick={handleDownloadHelperExe}
                                        disabled={!meta.helper.binary_exists || isBusy}
                                    >
                                        {isDownloadingHelperExe
                                            ? 'Mengunduh...'
                                            : meta.helper.binary_exists
                                              ? `Unduh .exe (${meta.helper.binary_size})`
                                              : '.exe Belum Tersedia'}
                                    </SecondaryButton>

                                    <SecondaryButton
                                        type="button"
                                        onClick={handleGeneratePairingCode}
                                        disabled={!meta.agent.has_pin || isBusy}
                                    >
                                        {isGeneratingPairing ? 'Membuat Kode...' : 'Buat Kode Pairing (6 Digit)'}
                                    </SecondaryButton>

                                    {meta.agent.has_helper_token && (
                                        <SecondaryButton
                                            type="button"
                                            onClick={handleRevokeHelperToken}
                                            disabled={isBusy}
                                            className="!text-rose-600 dark:!text-rose-300"
                                        >
                                            {isRevokingHelperToken ? 'Mencabut...' : 'Cabut Token Helper'}
                                        </SecondaryButton>
                                    )}
                                </div>

                                {meta.agent.has_helper_token && (
                                    <div className="mt-3 rounded-xl border border-emerald-200/80 bg-emerald-50/70 px-3.5 py-3 dark:border-emerald-500/25 dark:bg-emerald-500/10">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <p className="text-[10px] font-extrabold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">
                                                Token Helper Tersimpan (Hash SHA-256 &amp; Terenkripsi)
                                            </p>
                                            {meta.agent.helper_token_created_at && (
                                                <span className="text-[9.5px] font-semibold text-emerald-700/80 dark:text-emerald-300/80">
                                                    Dibuat: {meta.agent.helper_token_created_at}
                                                </span>
                                            )}
                                        </div>

                                        <div className="mt-2 flex flex-col gap-2 sm:flex-row sm:items-center">
                                            <code className="block flex-1 overflow-x-auto rounded-lg border border-emerald-200/80 bg-white px-3 py-2 font-mono text-[11px] font-bold tracking-wide text-slate-800 dark:border-emerald-500/20 dark:bg-slate-900/60 dark:text-emerald-100">
                                                {showHelperToken && revealedHelperToken
                                                    ? revealedHelperToken
                                                    : meta.agent.helper_token_preview || '••••••••••••••••••••••••••••••••'}
                                            </code>

                                            {(meta.agent.can_copy_helper_token || revealedHelperToken) && (
                                                <div className="flex shrink-0 items-center gap-1.5">
                                                    <SecondaryButton
                                                        type="button"
                                                        onClick={handleToggleRevealHelperToken}
                                                        disabled={isRevealingHelperToken}
                                                        className="px-3 py-1.5 text-[10.5px]"
                                                    >
                                                        {isRevealingHelperToken
                                                            ? 'Memuat...'
                                                            : showHelperToken
                                                              ? 'Sembunyikan'
                                                              : 'Tampilkan'}
                                                    </SecondaryButton>
                                                    <PrimaryButton
                                                        type="button"
                                                        onClick={handleCopyHelperToken}
                                                        disabled={isRevealingHelperToken}
                                                        className="px-3 py-1.5 text-[10.5px]"
                                                    >
                                                        {copiedHelperToken ? 'Tersalin ✓' : 'Salin Token'}
                                                    </PrimaryButton>
                                                </div>
                                            )}
                                        </div>

                                        {!meta.agent.can_copy_helper_token && !revealedHelperToken && (
                                            <p className="mt-2 text-[9.5px] font-semibold text-amber-700 dark:text-amber-300">
                                                Token lama hanya tersimpan sebagai hash. Klik <strong>Buat Token Baru</strong> agar token bisa disalin ulang kapan saja.
                                            </p>
                                        )}
                                    </div>
                                )}

                                {pairingData && pairingRemainingSec > 0 && (
                                    <div className="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-indigo-200/80 bg-indigo-50/80 px-3.5 py-2.5 dark:border-indigo-500/30 dark:bg-indigo-500/10">
                                        <div>
                                            <p className="text-[9.5px] font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-300">
                                                Kode Pairing 6 Digit • 1× Pakai
                                            </p>
                                            <p className="mt-0.5 font-mono text-2xl font-black tracking-[0.2em] text-indigo-900 dark:text-white">
                                                {pairingData.formatted_code}
                                            </p>
                                            <p className="text-[9.5px] font-medium text-indigo-700/80 dark:text-indigo-200/80">
                                                Berlaku {String(Math.floor(pairingRemainingSec / 60)).padStart(2, '0')}:
                                                {String(pairingRemainingSec % 60).padStart(2, '0')} — masukkan di aplikasi .exe bersama PIN.
                                            </p>
                                        </div>
                                        <SecondaryButton type="button" onClick={handleCopyPairingCode}>
                                            {copiedPairing ? 'Tersalin ✓' : 'Salin Kode'}
                                        </SecondaryButton>
                                    </div>
                                )}

                                <p className="mt-2 text-[9.5px] font-medium text-slate-400 dark:text-slate-500">
                                    Klik <strong>Buat Token Helper</strong> untuk menyimpan token (hash SHA-256 &amp; terenkripsi) yang bisa disalin kapan saja, atau gunakan <strong>Kode Pairing 6 Digit</strong> saat menjalankan <code className="font-bold">.exe</code>.
                                </p>

                                {!meta.helper.binary_exists && (
                                    <p className="mt-2 rounded-lg border border-amber-200/70 bg-amber-50/70 px-2.5 py-1.5 text-[9.5px] font-medium text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-300">
                                        Binary <code className="font-bold">SIKAS-ARKAS-Helper.exe</code> belum dibuild/diletakkan di server. Setelah Fase Build selesai, tombol unduh akan aktif otomatis.
                                    </p>
                                )}
                            </div>

                            {/* Step 3: Panduan singkat */}
                            <div className="rounded-2xl border border-slate-100 bg-slate-50/60 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                                <p className="text-[11px] font-extrabold text-slate-800 dark:text-slate-100">
                                    3. Cara Penggunaan Singkat
                                </p>
                                <ol className="mt-1.5 list-decimal space-y-1 pl-4 text-[10px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                                    <li>Atur PIN (4–6 digit), lalu klik <strong>Buat Token Helper</strong> dan <strong>Salin Token</strong> (atau buat <strong>Kode Pairing 6 Digit</strong>).</li>
                                    <li>Unduh dan jalankan <code className="font-bold">SIKAS-ARKAS-Helper.exe</code> → isi URL Server, tempel Token Helper (atau Kode Pairing) &amp; ketik PIN → klik <strong>Hubungkan</strong>.</li>
                                    <li>Pilih tab <strong>RKAS</strong> atau <strong>BKU</strong>, buka form terkait di ARKAS 4, pilih item di Helper, klik <strong>Isi Form</strong>, periksa hasilnya lalu klik <strong>Simpan</strong> sendiri di ARKAS.</li>
                                </ol>
                            </div>
                        </div>
                    ) : (
                        /* ================= TAB 2: MODE ONLINE / VPS ================= */
                        <div className="space-y-4">
                            {meta.active_mode !== 'online' && (
                                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50/80 px-4 py-3 dark:border-amber-500/25 dark:bg-amber-500/10">
                                    <div className="max-w-md">
                                        <p className="text-[11px] font-extrabold text-amber-800 dark:text-amber-200">
                                            Mode Online / VPS belum aktif
                                        </p>
                                        <p className="mt-0.5 text-[10px] font-medium text-amber-700/80 dark:text-amber-300/80">
                                            Saat ini sistem masih membaca jalur PC Lokal. Aktifkan Mode Online agar file unggahan / Agent Sync mulai dipakai.
                                        </p>
                                    </div>
                                    <PrimaryButton
                                        type="button"
                                        onClick={() => handleSwitchMode('online')}
                                        disabled={isBusy}
                                    >
                                        {isSwitchingMode ? 'Mengaktifkan...' : 'Aktifkan Mode Online / VPS'}
                                    </PrimaryButton>
                                </div>
                            )}

                            {/* Panel A: Browser Chunked Upload */}
                            <div className="rounded-2xl border border-dashed border-slate-200 bg-slate-50/50 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <p className="text-[11.5px] font-extrabold text-slate-800 dark:text-slate-100">
                                            A. Unggah Manual arkas.db (Chunked Upload Anti-Gagal)
                                        </p>
                                        <p className="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                            File dipecah otomatis per {meta.chunk_size_mb} MB (maks {meta.max_upload_mb} MB) sehingga aman di balik Cloudflare Tunnel / Nginx.
                                        </p>
                                    </div>
                                    {meta.uploaded_exists && (
                                        <button
                                            type="button"
                                            onClick={handleRemoveUploadedDb}
                                            disabled={isBusy}
                                            className="shrink-0 rounded-lg bg-rose-50 px-2.5 py-1 text-[10px] font-bold text-rose-600 transition hover:bg-rose-100 dark:bg-rose-500/15 dark:text-rose-300"
                                        >
                                            Hapus File
                                        </button>
                                    )}
                                </div>

                                <div className="mt-2.5 rounded-xl border border-sky-200/70 bg-sky-50/60 px-3 py-2 text-[10px] font-medium text-sky-800 dark:border-sky-500/20 dark:bg-sky-500/10 dark:text-sky-200">
                                    <strong>Penting:</strong> Tutup aplikasi ARKAS Desktop terlebih dahulu sebelum memilih <code className="font-bold">arkas.db</code> agar transaksi terbaru di file <code className="font-bold">-wal</code> ikut tersimpan.
                                </div>

                                {meta.uploaded_exists && (
                                    <div className="mt-3 rounded-xl border border-emerald-200/70 bg-emerald-50/60 px-3 py-2.5 text-[10.5px] dark:border-emerald-500/20 dark:bg-emerald-500/10">
                                        <p className="font-bold text-emerald-700 dark:text-emerald-300">
                                            File tersimpan di server ({meta.uploaded_size} • {meta.uploaded_at})
                                        </p>
                                        {meta.last_upload && (
                                            <p className="mt-0.5 text-[9.5px] font-medium text-emerald-700/80 dark:text-emerald-300/80">
                                                Sumber: {meta.last_upload.via === 'agent' ? 'Agent Sync' : 'Browser Web'}
                                                {meta.last_upload.device_name ? ` (${meta.last_upload.device_name})` : ''}
                                                {meta.last_upload.years?.length > 0 ? ` • Tahun: ${meta.last_upload.years.join(', ')}` : ''}
                                            </p>
                                        )}
                                    </div>
                                )}

                                <div className="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                                    <input
                                        ref={fileInputRef}
                                        type="file"
                                        accept=".db,.sqlite,.sqlite3"
                                        onChange={(e) => setSelectedDbFile(e.target.files?.[0] || null)}
                                        disabled={isBusy}
                                        className="block w-full text-[11px] text-slate-500 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-[10.5px] file:font-bold file:text-brand-700 hover:file:bg-brand-100 dark:text-slate-400 dark:file:bg-brand-500/20 dark:file:text-brand-300"
                                    />
                                    {isUploading ? (
                                        <SecondaryButton
                                            type="button"
                                            onClick={handleCancelUpload}
                                            className="shrink-0 justify-center !text-rose-600 dark:!text-rose-300"
                                        >
                                            Batalkan
                                        </SecondaryButton>
                                    ) : (
                                        <SecondaryButton
                                            type="button"
                                            onClick={handleChunkedUpload}
                                            disabled={!selectedDbFile || isBusy}
                                            className="shrink-0 justify-center"
                                        >
                                            Unggah .db
                                        </SecondaryButton>
                                    )}
                                </div>

                                {isUploading && (
                                    <div className="mt-3 space-y-1.5">
                                        <div className="flex items-center justify-between text-[10px] font-bold text-slate-600 dark:text-slate-300">
                                            <span>{uploadStage}</span>
                                            <span>{uploadPercent}%</span>
                                        </div>
                                        <div className="h-2 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-white/10">
                                            <div
                                                className="h-full rounded-full bg-gradient-to-r from-brand-500 to-lime-400 transition-all duration-200"
                                                style={{ width: `${uploadPercent}%` }}
                                            />
                                        </div>
                                    </div>
                                )}
                            </div>

                            {/* Panel B: Agent Sync Tool untuk Laptop ARKAS Operator */}
                            <div className="rounded-2xl border border-slate-200/80 bg-white/70 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <p className="text-[11.5px] font-extrabold text-slate-800 dark:text-slate-100">
                                            B. Agent Sync Laptop ARKAS (Untuk Operator Windows)
                                        </p>
                                        <p className="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                            Unduh 1 file <code className="font-bold">SIKAS-Arkas-Sync.bat</code> (tanpa instalasi) untuk sinkronisasi 1-klik atau mode pantau otomatis saat ARKAS ditutup.
                                        </p>
                                    </div>
                                    <span
                                        className={`rounded-full px-2 py-0.5 text-[9.5px] font-bold ${
                                            meta.agent.has_token
                                                ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300'
                                                : 'bg-slate-200 text-slate-600 dark:bg-white/10 dark:text-slate-400'
                                        }`}
                                    >
                                        {meta.agent.has_token ? 'Token Aktif' : 'Belum Ada Token'}
                                    </span>
                                </div>

                                {/* Step 1: PIN */}
                                <div className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-[1fr_auto]">
                                    <div>
                                        <label className="mb-1 block text-[9.5px] font-extrabold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">
                                            1. PIN Sinkronisasi Agent (4–6 Digit Angka)
                                            {meta.agent.has_pin && (
                                                <span className="ml-2 font-bold normal-case text-emerald-600 dark:text-emerald-400">
                                                    • Sudah diatur ({meta.agent.pin_updated_at})
                                                </span>
                                            )}
                                        </label>
                                        <TextInput
                                            type="password"
                                            inputMode="numeric"
                                            maxLength={6}
                                            className="w-full"
                                            placeholder={meta.agent.has_pin ? 'Isi PIN baru jika ingin mengubah (4-6 digit)' : 'Contoh: 123456'}
                                            value={agentPin}
                                            onChange={(e) => setAgentPin(e.target.value.replace(/\D/g, '').slice(0, 6))}
                                            disabled={isBusy}
                                        />
                                    </div>
                                    <div className="flex items-end">
                                        <SecondaryButton
                                            type="button"
                                            onClick={handleSaveAgentPin}
                                            disabled={agentPin.length < 4 || isBusy}
                                            className="w-full justify-center sm:w-auto"
                                        >
                                            {isSavingPin ? 'Menyimpan...' : meta.agent.has_pin ? 'Ubah PIN' : 'Simpan PIN'}
                                        </SecondaryButton>
                                    </div>
                                </div>

                                {/* Step 2: Download & Revoke */}
                                <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3 dark:border-white/5">
                                    <PrimaryButton
                                        type="button"
                                        onClick={handleDownloadAgent}
                                        disabled={!meta.agent.has_pin || isBusy}
                                    >
                                        {isDownloadingAgent
                                            ? 'Membuat File...'
                                            : meta.agent.has_token
                                              ? 'Reset Token & Download .bat Baru'
                                              : 'Buat Token & Download SIKAS-Arkas-Sync.bat'}
                                    </PrimaryButton>

                                    {meta.agent.has_token && (
                                        <SecondaryButton
                                            type="button"
                                            onClick={handleRevokeToken}
                                            disabled={isBusy}
                                            className="!text-rose-600 dark:!text-rose-300"
                                        >
                                            {isRevokingToken ? 'Mencabut...' : 'Cabut Akses Agent'}
                                        </SecondaryButton>
                                    )}
                                </div>

                                <p className="mt-2 text-[9.5px] font-medium leading-relaxed text-slate-400 dark:text-slate-500">
                                    {!meta.agent.has_pin
                                        ? 'Simpan PIN 4–6 digit terlebih dahulu untuk mengaktifkan tombol unduh Agent Tool.'
                                        : 'Kirim file .bat ke laptop pemegang ARKAS. Saat dijalankan, operator cukup mengetik PIN lalu memilih Sync 1x atau Mode Pantau Otomatis.'}
                                </p>
                            </div>
                        </div>
                    )}

                    {/* Feedback & Error */}
                    {feedbackMsg && (
                        <div className="rounded-xl border border-emerald-200 bg-emerald-50/70 px-3.5 py-2.5 text-[10.5px] font-semibold text-emerald-700 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-300">
                            {feedbackMsg}
                        </div>
                    )}

                    {errorMsg && (
                        <div className="rounded-xl border border-rose-200 bg-pastel-rose/60 px-3.5 py-2.5 text-[10.5px] font-semibold text-rose-600 dark:border-rose-500/20 dark:bg-rose-500/10 dark:text-rose-300">
                            {errorMsg}
                        </div>
                    )}

                    {/* Footer */}
                    <div className="flex justify-end gap-2 border-t border-slate-100 pt-3 dark:border-white/5">
                        <SecondaryButton type="button" onClick={onClose} disabled={isBusy}>
                            Tutup
                        </SecondaryButton>
                    </div>
                </div>
            </div>
        </Modal>
    );
}
