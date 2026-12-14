const ALLOWED_TAGS = new Set([
    'div',
    'section',
    'article',
    'header',
    'footer',
    'main',
    'aside',
    'h1',
    'h2',
    'h3',
    'h4',
    'h5',
    'h6',
    'p',
    'br',
    'hr',
    'strong',
    'b',
    'em',
    'i',
    'u',
    's',
    'small',
    'span',
    'mark',
    'ul',
    'ol',
    'li',
    'dl',
    'dt',
    'dd',
    'table',
    'thead',
    'tbody',
    'tfoot',
    'tr',
    'th',
    'td',
    'caption',
    'blockquote',
    'code',
    'pre',
]);

const DANGEROUS_TAGS = new Set([
    'script',
    'style',
    'iframe',
    'object',
    'embed',
    'svg',
    'math',
    'form',
    'input',
    'textarea',
    'select',
    'button',
    'link',
    'meta',
    'base',
    'template',
    'noscript',
    'audio',
    'video',
    'source',
    'canvas',
]);

const ALLOWED_SCOPE_VALUES = new Set(['col', 'row', 'colgroup', 'rowgroup']);
const SAFE_CLASS_TOKEN_RE = /^[a-zA-Z0-9_:\/\[\]\.\-%#!,]+$/;

function stripMarkdownFences(raw: string | null): string {
    if (!raw) return '';
    return raw
        .replace(/^```(?:html)?\s*/i, '')
        .replace(/\s*```$/i, '')
        .trim();
}

function sanitizeClassAttr(rawClass: string): string {
    const safeTokens = rawClass
        .trim()
        .split(/\s+/)
        .filter(
            (token) =>
                token !== '' &&
                SAFE_CLASS_TOKEN_RE.test(token) &&
                !/(?:javascript:|expression\()/i.test(token),
        );
    return safeTokens.join(' ');
}

function sanitizeNodeChildren(parent: Node): void {
    const children = Array.from(parent.childNodes);

    for (const child of children) {
        if (child.nodeType === Node.COMMENT_NODE) {
            parent.removeChild(child);
            continue;
        }

        if (child.nodeType !== Node.ELEMENT_NODE) {
            continue;
        }

        const el = child as Element;
        const tag = el.tagName.toLowerCase();

        if (DANGEROUS_TAGS.has(tag)) {
            parent.removeChild(el);
            continue;
        }

        sanitizeNodeChildren(el);

        if (!ALLOWED_TAGS.has(tag)) {
            while (el.firstChild) {
                parent.insertBefore(el.firstChild, el);
            }
            parent.removeChild(el);
            continue;
        }

        const preserved: Record<string, string> = {};

        const rawClass = el.getAttribute('class');
        if (rawClass) {
            const safeClass = sanitizeClassAttr(rawClass);
            if (safeClass) {
                preserved.class = safeClass;
            }
        }

        for (const spanAttr of ['colspan', 'rowspan'] as const) {
            const val = el.getAttribute(spanAttr)?.trim();
            if (val && /^\d{1,3}$/.test(val)) {
                preserved[spanAttr] = val;
            }
        }

        const scopeVal = el.getAttribute('scope')?.trim().toLowerCase();
        if (scopeVal && ALLOWED_SCOPE_VALUES.has(scopeVal)) {
            preserved.scope = scopeVal;
        }

        for (const attr of Array.from(el.attributes)) {
            el.removeAttribute(attr.name);
        }

        for (const [attrName, attrVal] of Object.entries(preserved)) {
            el.setAttribute(attrName, attrVal);
        }
    }
}

/**
 * Sanitasi HTML laporan AI RKAS di sisi browser (defense-in-depth)
 * sebelum dirender via dangerouslySetInnerHTML atau printWindow.document.write.
 */
export function sanitizeAiReportHtml(raw: string | null): string {
    const cleaned = stripMarkdownFences(raw);
    if (!cleaned) return '';

    const doc = new DOMParser().parseFromString(cleaned, 'text/html');
    sanitizeNodeChildren(doc.body);

    return doc.body.innerHTML.trim();
}

/**
 * Mengekstrak teks polos dari HTML laporan AI menggunakan DOMParser tanpa
 * menyentuh elemen DOM aktif (mencegah XSS via off-DOM innerHTML parsing).
 */
export function extractPlainTextFromAiHtml(raw: string | null): string {
    const safeHtml = sanitizeAiReportHtml(raw);
    if (!safeHtml) return '';

    const doc = new DOMParser().parseFromString(safeHtml, 'text/html');
    return (doc.body.textContent || '').trim();
}
