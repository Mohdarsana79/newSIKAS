/**
 * Pemutar audio streaming PCM 24kHz 16-bit signed Little-Endian mono berbasis Web Audio API.
 * Memutar potongan audio pertama seketika saat tiba dari server (gapless) tanpa menunggu
 * seluruh file audio selesai dibuat.
 */

export function extractAlignedPcm16(
    incoming: Uint8Array,
    leftoverByte: number | null,
): { samples: Float32Array; nextLeftover: number | null } {
    const totalBytes = incoming.length + (leftoverByte !== null ? 1 : 0);
    if (totalBytes < 2) {
        const onlyByte =
            leftoverByte !== null
                ? leftoverByte
                : incoming.length === 1
                  ? incoming[0]
                  : null;
        return { samples: new Float32Array(0), nextLeftover: onlyByte };
    }

    const usableBytes = totalBytes - (totalBytes % 2);
    const sampleCount = usableBytes / 2;
    const samples = new Float32Array(sampleCount);

    const byteAt = (index: number): number => {
        if (leftoverByte !== null) {
            return index === 0 ? leftoverByte : incoming[index - 1];
        }
        return incoming[index];
    };

    for (let i = 0; i < sampleCount; i++) {
        const low = byteAt(i * 2);
        const high = byteAt(i * 2 + 1);
        const u16 = low | (high << 8);
        const signed = (u16 << 16) >> 16;
        samples[i] = signed / 32768;
    }

    const nextLeftover = totalBytes % 2 === 1 ? byteAt(totalBytes - 1) : null;

    return { samples, nextLeftover };
}

export function concatUint8Arrays(chunks: Uint8Array[]): Uint8Array {
    let total = 0;
    for (const c of chunks) {
        total += c.length;
    }
    const merged = new Uint8Array(total);
    let offset = 0;
    for (const c of chunks) {
        merged.set(c, offset);
        offset += c.length;
    }
    return merged;
}

export interface PcmPlayOptions {
    sampleRate?: number;
    playbackRate?: number;
    signal?: AbortSignal;
    onFirstChunk?: () => void;
    onComplete?: (fullPcm: Uint8Array) => void;
    onEnded?: () => void;
}

export class PcmStreamPlayer {
    private ctx: AudioContext | null = null;
    private activeNodes = new Set<AudioBufferSourceNode>();
    private playToken = 0;

    private getContext(): AudioContext | null {
        if (typeof window === 'undefined') return null;
        if (!this.ctx || this.ctx.state === 'closed') {
            const AudioCtxCtor =
                window.AudioContext ||
                (window as unknown as { webkitAudioContext?: typeof AudioContext })
                    .webkitAudioContext;
            if (!AudioCtxCtor) return null;
            this.ctx = new AudioCtxCtor();
        }
        return this.ctx;
    }

    /**
     * Membuka kunci AudioContext tepat saat pengguna menekan tombol (user gesture),
     * sehingga putar otomatis beberapa detik kemudian tidak diblokir kebijakan autoplay browser.
     */
    public unlock(): void {
        const ctx = this.getContext();
        if (ctx && ctx.state === 'suspended') {
            void ctx.resume().catch(() => {
                // Abaikan bila browser belum mengizinkan resume
            });
        }
    }

    public stop(): void {
        this.playToken += 1;
        this.activeNodes.forEach((node) => {
            try {
                node.onended = null;
                node.stop();
                node.disconnect();
            } catch {
                // Abaikan bila node sudah berhenti
            }
        });
        this.activeNodes.clear();
    }

    public dispose(): void {
        this.stop();
        if (this.ctx && this.ctx.state !== 'closed') {
            void this.ctx.close().catch(() => {
                // Abaikan
            });
        }
        this.ctx = null;
    }

    public async playBuffer(pcmBytes: Uint8Array, options: PcmPlayOptions = {}): Promise<void> {
        this.stop();
        const token = this.playToken;
        const ctx = this.getContext();
        if (!ctx) {
            throw new Error('Web Audio API tidak tersedia di browser ini.');
        }

        if (ctx.state === 'suspended') {
            await ctx.resume();
        }

        const sampleRate = options.sampleRate ?? 24000;
        const playbackRate = options.playbackRate ?? 1;
        const { samples } = extractAlignedPcm16(pcmBytes, null);

        if (samples.length === 0 || this.playToken !== token) {
            options.onEnded?.();
            return;
        }

        const buffer = ctx.createBuffer(1, samples.length, sampleRate);
        buffer.getChannelData(0).set(samples);

        const source = ctx.createBufferSource();
        source.buffer = buffer;
        source.playbackRate.value = playbackRate;
        source.connect(ctx.destination);

        this.activeNodes.add(source);
        source.onended = () => {
            this.activeNodes.delete(source);
            if (this.playToken === token) {
                options.onEnded?.();
            }
        };

        options.onFirstChunk?.();
        source.start(ctx.currentTime + 0.01);
    }

    public async playStream(
        reader: ReadableStreamDefaultReader<Uint8Array>,
        options: PcmPlayOptions = {},
    ): Promise<boolean> {
        this.stop();
        const token = this.playToken;
        const ctx = this.getContext();
        if (!ctx) {
            throw new Error('Web Audio API tidak tersedia di browser ini.');
        }

        if (ctx.state === 'suspended') {
            await ctx.resume();
        }

        const sampleRate = options.sampleRate ?? 24000;
        const playbackRate = options.playbackRate ?? 1;
        let nextStartTime = ctx.currentTime + 0.025;
        let leftoverByte: number | null = null;
        let firstChunkTriggered = false;
        let streamDone = false;
        const collectedChunks: Uint8Array[] = [];

        const finishIfIdle = () => {
            if (streamDone && this.activeNodes.size === 0 && this.playToken === token) {
                options.onEnded?.();
            }
        };

        const scheduleSamples = (samples: Float32Array) => {
            if (samples.length === 0 || this.playToken !== token) return;

            const buffer = ctx.createBuffer(1, samples.length, sampleRate);
            buffer.getChannelData(0).set(samples);

            const source = ctx.createBufferSource();
            source.buffer = buffer;
            source.playbackRate.value = playbackRate;
            source.connect(ctx.destination);

            const startAt = Math.max(ctx.currentTime + 0.02, nextStartTime);
            nextStartTime = startAt + buffer.duration / playbackRate;

            this.activeNodes.add(source);
            source.onended = () => {
                this.activeNodes.delete(source);
                finishIfIdle();
            };

            if (!firstChunkTriggered) {
                firstChunkTriggered = true;
                options.onFirstChunk?.();
            }

            source.start(startAt);
        };

        try {
            while (true) {
                if (this.playToken !== token || options.signal?.aborted) {
                    try {
                        await reader.cancel();
                    } catch {
                        // Abaikan
                    }
                    return firstChunkTriggered;
                }

                const { value, done } = await reader.read();
                if (done) {
                    break;
                }
                if (!value || value.length === 0) {
                    continue;
                }

                collectedChunks.push(value);
                const { samples, nextLeftover } = extractAlignedPcm16(value, leftoverByte);
                leftoverByte = nextLeftover;
                scheduleSamples(samples);
            }
        } finally {
            streamDone = true;
        }

        if (this.playToken !== token) {
            return firstChunkTriggered;
        }

        if (collectedChunks.length > 0) {
            options.onComplete?.(concatUint8Arrays(collectedChunks));
        }

        finishIfIdle();
        return firstChunkTriggered;
    }
}
