/**
 * Bangun URL gambar kop/logo sekolah melalui endpoint media Laravel (/kop-media/{filename})
 * agar pratinjau tetap tampil andal meskipun symlink public/storage belum dibuat atau rusak.
 */
export function getKopMediaUrl(path?: string | null): string | null {
    if (!path || typeof path !== 'string') {
        return null;
    }

    const trimmed = path.trim();
    if (!trimmed) {
        return null;
    }

    if (
        trimmed.startsWith('data:') ||
        trimmed.startsWith('blob:') ||
        trimmed.startsWith('http://') ||
        trimmed.startsWith('https://') ||
        trimmed.startsWith('/kop-media/')
    ) {
        return trimmed;
    }

    const normalized = trimmed
        .replace(/\\/g, '/')
        .replace(/^\/+/, '')
        .replace(/^public\//i, '');

    const match = normalized.match(/^(?:kop_surat\/)?([A-Za-z0-9._-]+)$/);
    if (match) {
        return `/kop-media/${encodeURIComponent(match[1])}`;
    }

    return `/storage/${normalized}`;
}
