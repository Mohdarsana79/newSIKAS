/**
 * Utilitas pembersih teks jawaban SIKAS AI Copilot agar pelafalan TTS (Bahasa Indonesia)
 * terdengar natural seperti manusia berbicara — tanpa membacakan tabel HTML mentah,
 * simbol Markdown, kode, atau URL.
 */

export type SpeechSanitizeMode = 'browser' | 'neural';

export interface SpeechSanitizeOptions {
    mode?: SpeechSanitizeMode;
    maxChars?: number;
}

const COMMON_ABBREVIATIONS: Array<[RegExp, string]> = [
    [/\bs\.d\.(?=\s|$|[,;:!?])/gi, 'sampai dengan'],
    [/\bs\/d(?=\s|$|[,;:!?])/gi, 'sampai dengan'],
    [/\bdst\.?(?=\s|$|[,;:!?])/gi, 'dan seterusnya'],
    [/\bdll\.?(?=\s|$|[,;:!?])/gi, 'dan lain-lain'],
    [/\bmis\.\s*/gi, 'misalnya '],
    [/\bNo\.\s*/g, 'Nomor '],
    [/\bTA\s+(\d{4})\b/g, 'Tahun Anggaran $1'],
];

const BROWSER_ACRONYM_REPLACEMENTS: Array<[RegExp, string]> = [
    [/\bSIPLah\b/gi, 'Siplah'],
    [/\bSiLPA\b/gi, 'Silpa'],
    [/\bBOSDA\b/gi, 'Bosda'],
    [/\bBOSP\b/g, 'B O S P'],
    [/\bRKAS\b/g, 'R K A S'],
    [/\bBKU\b/g, 'B K U'],
    [/\bBKP\b/g, 'B K P'],
    [/\bNTPN\b/g, 'N T P N'],
    [/\bNPSN\b/g, 'N P S N'],
    [/\bNPWP\b/g, 'N P W P'],
    [/\bSPJ\b/g, 'S P J'],
    [/\bLPKB\b/g, 'L P K B'],
    [/\bBAST\b/g, 'B A S T'],
    [/\bSP2B\b/g, 'S P 2 B'],
    [/\bSPMTH\b/g, 'S P M T H'],
    [/\bSPTJ\b/g, 'S P T J'],
    [/\bPPh\b/g, 'P P H'],
    [/\bPPN\b/g, 'P P N'],
    [/\bATK\b/g, 'A T K'],
];

const TABLE_SUMMARY_SENTENCE = 'Rincian lengkapnya sudah saya susun rapi di tabel layar ya.';

/**
 * Mengubah format Rupiah (mis. "Rp 15.000.000", "Rp800.000,00") menjadi format numerik
 * bersih ("15000000 rupiah") khusus untuk Web Speech API browser lokal.
 */
function normalizeRupiahForBrowserSpeech(text: string): string {
    return text.replace(
        /Rp\.?\s*(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?/gi,
        (_match, integerPart: string, decimalPart?: string) => {
            const plainInt = integerPart.replace(/\./g, '');
            if (decimalPart && Number(decimalPart) > 0) {
                return `${plainInt} koma ${decimalPart} rupiah`;
            }
            return `${plainInt} rupiah`;
        },
    );
}

/**
 * Mengganti blok tabel HTML (<table ...>...</table>) dengan 1 kalimat ringkas alami
 * SEBELUM tag HTML lain dibersihkan, sehingga deretan angka di sel tabel tidak dibacakan mentah.
 */
function replaceHtmlTables(text: string): string {
    return text.replace(/<table\b[\s\S]*?<\/table>/gi, `\n${TABLE_SUMMARY_SENTENCE}\n`);
}

/**
 * Mengganti blok tabel Markdown dengan kalimat ringkas agar TTS tidak membaca sel satu per satu.
 */
function replaceMarkdownTables(text: string): string {
    const lines = text.split(/\r?\n/);
    const output: string[] = [];
    let inTable = false;

    for (let i = 0; i < lines.length; i++) {
        const line = lines[i].trim();
        const looksLikeTableRow =
            /^\|.*\|$/.test(line) ||
            (line.includes('|') && /^[\s|:-]+$/.test(lines[i + 1]?.trim() ?? ''));
        const isSeparatorRow = /^[\s|:-]+$/.test(line) && line.includes('-') && line.includes('|');

        if (looksLikeTableRow || isSeparatorRow) {
            if (!inTable) {
                inTable = true;
                output.push(TABLE_SUMMARY_SENTENCE);
            }
            continue;
        }

        if (inTable && line === '') {
            inTable = false;
            continue;
        }

        inTable = false;
        output.push(lines[i]);
    }

    return output.join('\n');
}

function decodeCommonHtmlEntities(text: string): string {
    return text
        .replace(/&nbsp;/gi, ' ')
        .replace(/&amp;/gi, ' dan ')
        .replace(/&quot;/gi, '"')
        .replace(/&#39;|&apos;/gi, "'")
        .replace(/&lt;/gi, ' ')
        .replace(/&gt;/gi, ' ');
}

/**
 * Memotong teks lisan panjang secara cerdas pada batas kalimat terakhir <= maxChars
 * agar Neural TTS cepat merespons dan hemat kuota API.
 */
export function trimForNeuralSpeech(text: string, maxChars = 900): string {
    const cleaned = text.trim();
    if (!cleaned || cleaned.length <= maxChars) {
        return cleaned;
    }

    const closingNote = ' Selengkapnya bisa dilihat langsung di layar ya.';
    const budget = Math.max(120, maxChars - closingNote.length);
    const slice = cleaned.slice(0, budget);

    // Cari akhir kalimat terakhir (. ! ?) di dalam batas karakter
    const sentenceMatches = [...slice.matchAll(/[.!?](?=\s|$)/g)];
    if (sentenceMatches.length > 0) {
        const lastMatch = sentenceMatches[sentenceMatches.length - 1];
        const cutIndex = (lastMatch.index ?? 0) + 1;
        if (cutIndex >= Math.floor(budget * 0.45)) {
            return `${slice.slice(0, cutIndex).trim()}${closingNote}`;
        }
    }

    // Fallback: potong pada batas kata terakhir
    const lastSpace = slice.lastIndexOf(' ');
    const safeCut = lastSpace > Math.floor(budget * 0.5) ? slice.slice(0, lastSpace) : slice;
    const trimmed = safeCut.replace(/[,;:\s]+$/, '');

    return `${trimmed}.${closingNote}`;
}

export function sanitizeTextForSpeech(
    raw: string,
    options: SpeechSanitizeOptions = {},
): string {
    if (!raw || typeof raw !== 'string') return '';

    const mode: SpeechSanitizeMode = options.mode ?? 'browser';
    let text = raw;

    // 1. Hapus blok kode fenced & inline code backticks
    text = text.replace(/```[\s\S]*?```/g, ' ');
    text = text.replace(/`([^`]+)`/g, '$1');

    // 2. Ringkas tabel HTML (<table...>...</table>) dan tabel Markdown sebelum stripping tag
    text = replaceHtmlTables(text);
    text = replaceMarkdownTables(text);

    // 3. Ubah tag pemisah blok HTML menjadi jeda kalimat, lalu hapus sisa tag HTML & decode entitas
    text = text.replace(/<(?:br|\/p|\/div|\/li|\/h[1-6])\b[^>]*>/gi, '. ');
    text = text.replace(/<[^>]+>/g, ' ');
    text = decodeCommonHtmlEntities(text);

    // 4. Ubah link Markdown [label](url) -> label, dan hapus URL mentah
    text = text.replace(/\[([^\]]+)\]\(([^)]+)\)/g, '$1');
    text = text.replace(/https?:\/\/\S+/gi, '');

    // 5. Hapus heading, blockquote, garis pemisah, dan penekanan Markdown
    text = text.replace(/^\s*[-*_]{3,}\s*$/gm, ' ');
    text = text.replace(/^\s*#{1,6}\s*/gm, '');
    text = text.replace(/^\s*>\s*/gm, '');
    text = text.replace(/(\*\*|__)(.*?)\1/g, '$2');
    text = text.replace(/(\*|_)(.*?)\1/g, '$2');
    text = text.replace(/~~(.*?)~~/g, '$1');

    // 6. Ubah bullet list menjadi jeda kalimat agar intonasi natural
    text = text.replace(/^\s*[-*•]\s+/gm, '. ');
    text = text.replace(/^\s*(\d+)\.\s+/gm, '$1. ');

    // 7. Hapus emoji & simbol non-lisan
    text = text.replace(
        /[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}\u{FE0F}\u{200D}]/gu,
        ' ',
    );

    // 8. Normalisasi singkatan umum (berlaku untuk browser & neural)
    for (const [pattern, replacement] of COMMON_ABBREVIATIONS) {
        text = text.replace(pattern, replacement);
    }

    // 9. Normalisasi khusus sesuai mesin suara
    if (mode === 'browser') {
        text = normalizeRupiahForBrowserSpeech(text);
        text = text.replace(/(\d+)\s*%/g, '$1 persen');
        for (const [pattern, replacement] of BROWSER_ACRONYM_REPLACEMENTS) {
            text = text.replace(pattern, replacement);
        }
    } else {
        // Neural TTS membaca nominal Rupiah dan akronim dengan lebih alami tanpa ejaan kaku per huruf
        text = text.replace(/(\d+)\s*%/g, '$1 persen');
    }

    // 10. Rapikan tanda baca, duplikasi kalimat tabel, & spasi
    text = text.replace(/\s*&\s*/g, ' dan ');
    text = text.replace(/\r?\n+/g, '. ');
    text = text.replace(/[|*_~`#]/g, ' ');
    text = text.replace(/(\s*\.){2,}/g, '.');
    text = text.replace(/([:!?;,])\s*\./g, '$1');
    text = text.replace(/^\s*[.,;:]+\s*/, '');
    text = text.replace(/\s+/g, ' ').trim();

    // Hindari kalimat ringkasan tabel disebut berulang berurutan
    const escapedSummary = TABLE_SUMMARY_SENTENCE.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    text = text.replace(
        new RegExp(`(${escapedSummary}\\s*){2,}`, 'g'),
        `${TABLE_SUMMARY_SENTENCE} `,
    ).trim();

    if (mode === 'neural') {
        const maxChars = options.maxChars ?? 900;
        text = trimForNeuralSpeech(text, maxChars);
    }

    return text;
}

/**
 * Memecah teks lisan menjadi potongan kalimat pendek agar Web Speech API di Chrome
 * tidak berhenti di tengah jalan pada respons panjang.
 */
export function splitSpeechChunks(text: string, maxLength = 220): string[] {
    const cleaned = text.trim();
    if (!cleaned) return [];
    if (cleaned.length <= maxLength) return [cleaned];

    const sentences = cleaned
        .split(/(?<=[.!?])\s+/)
        .map((s) => s.trim())
        .filter(Boolean);

    const chunks: string[] = [];
    let current = '';

    const pushLongSentence = (sentence: string) => {
        const words = sentence.split(/\s+/);
        let buf = '';
        for (const word of words) {
            if (!buf) {
                buf = word;
            } else if (buf.length + 1 + word.length <= maxLength) {
                buf += ` ${word}`;
            } else {
                chunks.push(buf);
                buf = word;
            }
        }
        if (buf) {
            chunks.push(buf);
        }
    };

    for (const sentence of sentences) {
        if (sentence.length > maxLength) {
            if (current) {
                chunks.push(current);
                current = '';
            }
            pushLongSentence(sentence);
            continue;
        }

        if (!current) {
            current = sentence;
        } else if (current.length + 1 + sentence.length <= maxLength) {
            current += ` ${sentence}`;
        } else {
            chunks.push(current);
            current = sentence;
        }
    }

    if (current) {
        chunks.push(current);
    }

    return chunks;
}
