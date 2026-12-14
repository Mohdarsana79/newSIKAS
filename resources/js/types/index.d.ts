export type ModulePermissionLevel = 'none' | 'read' | 'write';

export interface PermissionMatrixData {
    modules: Record<string, ModulePermissionLevel>;
    abilities: Record<string, boolean>;
}

import { KopBorderStyle } from '@/lib/kopBorder';

export interface User {
    id: number;
    name: string;
    email: string;
    username: string;
    role?: string;
    role_name?: string;
    is_kepala_sekolah?: boolean;
    is_bendahara?: boolean;
    is_security_code_enabled: boolean;
    email_verified_at?: string;
}

export interface SharedSekolah {
    id: number;
    nama_sekolah: string;
    npsn: string;
    kop_surat?: string;
    kop_surat_upload?: string;
    kop_surat_builder?: string;
    kop_jenis?: 'upload' | 'builder' | string;
    kop_border?: KopBorderStyle;
    kop_border_upload?: KopBorderStyle;
    kop_dokumen?: Record<string, boolean>;
    kop_mode?: '1_logo' | '2_logo';
    kop_teks_html?: string;
    logo_daerah?: string;
    logo_sekolah?: string;
}

export interface SharedArkasStatus {
    active_mode: 'local' | 'online';
    source: 'manual' | 'uploaded' | 'auto' | 'manual_missing' | 'uploaded_missing' | 'none';
    exists: boolean;
}

export interface SharedSystemUpdate {
    currentVersion: string;
    latestVersion: string;
    hasUpdate: boolean;
    checkedAt: string | null;
}

export interface SharedExternalStorage {
    configured: boolean;
    available: boolean;
    writable: boolean;
    root_path: string | null;
    message: string | null;
    updated_at: string | null;
}

export type AiLlmProviderId = 'deepseek' | 'gemini' | 'local';

export type LocalAiPresetId = '9router' | 'ollama' | 'lmstudio' | 'custom';

export interface AiLlmSummary {
    configured: boolean;
    provider: AiLlmProviderId | null;
    label: string | null;
    source: 'self' | 'bendahara' | null;
    chat_model: string | null;
    reasoner_model: string | null;
    fallback_provider: AiLlmProviderId | null;
    fallback_label: string | null;
}

export interface AiLlmConfig {
    provider: AiLlmProviderId;
    fallbackProvider: AiLlmProviderId | null;
    hasDeepSeekKey: boolean;
    deepseekModelChat: string;
    deepseekModelReasoner: string;
    hasGeminiKey: boolean;
    geminiModelChat: string;
    geminiModelReasoner: string;
    localPreset: LocalAiPresetId;
    localBaseUrl: string;
    localHasKey: boolean;
    localModelChat: string;
    localModelReasoner: string;
    hasLocalConfig: boolean;
    isConfigured: boolean;
    activeSummary: AiLlmSummary;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
        permissions?: PermissionMatrixData & {
            has_custom_override?: boolean;
        };
    };
    sekolah?: SharedSekolah | null;
    arkasStatus?: SharedArkasStatus;
    systemUpdate?: SharedSystemUpdate;
    externalStorage?: SharedExternalStorage;
    flash?: {
        success?: string | null;
        warning?: string | null;
        error?: string | null;
        show_changelog?: unknown;
        arkas_sync_report?: unknown;
    };
};
