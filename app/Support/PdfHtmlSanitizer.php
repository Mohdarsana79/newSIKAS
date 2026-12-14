<?php

namespace App\Support;

class PdfHtmlSanitizer
{
    /** @var array<int, string> */
    private const ALLOWED_KOP_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's',
        'sub', 'sup', 'span', 'mark', 'h1', 'h2', 'h3', 'ul', 'ol', 'li',
    ];

    /** @var array<int, string> */
    private const ALLOWED_AI_REPORT_TAGS = [
        'div', 'section', 'article', 'header', 'footer', 'main', 'aside',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'br', 'hr',
        'strong', 'b', 'em', 'i', 'u', 's', 'small', 'span', 'mark',
        'ul', 'ol', 'li', 'dl', 'dt', 'dd',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption',
        'blockquote', 'code', 'pre',
    ];

    /** @var array<int, string> */
    private const DANGEROUS_HTML_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'svg', 'math',
        'form', 'input', 'textarea', 'select', 'button', 'link', 'meta',
        'base', 'template', 'noscript', 'audio', 'video', 'source', 'canvas',
    ];

    /** @var array<int, string> */
    private const ALLOWED_CSS_PROPERTIES = [
        'text-align',
        'font-family',
        'font-size',
        'line-height',
        'color',
        'background-color',
        'font-weight',
        'font-style',
        'text-decoration',
    ];

    /**
     * Bersihkan karakter Unicode tak terlihat (UTF-8 BOM, zero-width, directional/isolate marks,
     * replacement char) serta normalisasi karakter non-WinAnsi tertentu (minus sign, non-breaking
     * hyphen, thin spaces) yang oleh DomPDF Helvetica/Arial dirender menjadi tanda tanya literal '?'.
     *
     * Sengaja tidak mengubah tanda kutip lengkung menjadi kutip ASCII mentah pada HTML penuh
     * agar tidak merusak pembatas atribut HTML (mis. alt="Logo “Resmi”").
     */
    public static function sanitizeHtml(string $html): string
    {
        if ($html === '') {
            return '';
        }

        // Bersihkan byte UTF-8 rusak terlebih dahulu agar regex /u tidak gagal (PREG_BAD_UTF8_ERROR)
        $cleaned = @iconv('UTF-8', 'UTF-8//IGNORE', $html);
        if (! is_string($cleaned)) {
            $cleaned = $html;
        }

        // Hapus entitas HTML untuk karakter tak terlihat & replacement char
        $cleaned = preg_replace(
            '/&#(?:65279|x0*FEFF|8203|x0*200B|8204|x0*200C|8205|x0*200D|8206|x0*200E|8207|x0*200F|8234|8235|8236|8237|8238|x0*202[A-E]|8288|8289|8290|8291|8292|x0*206[0-4]|8294|8295|8296|8297|x0*206[6-9]|173|x0*AD|65533|x0*FFFD);|&(?:ZeroWidthSpace|zwnj|zwj|lrm|rlm|shy);/i',
            '',
            $cleaned
        ) ?? $cleaned;

        // Normalisasi entitas minus sign (&minus; / &#8722; / &#x2212;) dan non-breaking hyphen (&#8209; / &#x2011;)
        $cleaned = preg_replace(
            '/&minus;|&#(?:8722|x0*2212|8209|x0*2011);/i',
            '-',
            $cleaned
        ) ?? $cleaned;

        // Hapus karakter Unicode tak terlihat, kontrol bidi/isolate, soft hyphen, dan U+FFFD
        $cleaned = preg_replace(
            '/[\x{FEFF}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{00AD}\x{FFFD}]/u',
            '',
            $cleaned
        ) ?? $cleaned;

        // Normalisasi karakter non-WinAnsi yang pasti menjadi '?' di DomPDF Helvetica/Arial
        return strtr($cleaned, [
            "\u{2011}" => '-',
            "\u{2212}" => '-',
            "\u{2007}" => ' ',
            "\u{2009}" => ' ',
            "\u{200A}" => ' ',
            "\u{202F}" => ' ',
        ]);
    }

    /**
     * Sanitasi HTML kop surat (dari Tiptap Kop Builder) dengan allowlist tag & properti CSS
     * berbasis DOMDocument (aman dari XSS, PDF-JS, dan ReDoS), lalu memangkas blok kosong
     * di awal dan akhir kop termasuk format bersarang (<p><span><br></span></p>).
     */
    public static function sanitizeKopHtml(string $html): string
    {
        return self::sanitizeDomFragment(
            $html,
            'sikas-kop-root',
            self::ALLOWED_KOP_TAGS,
            allowExtendedReportAttrs: false,
            trimEmptyEdges: true,
        );
    }

    /**
     * Sanitasi output HTML laporan telaah RKAS dari AI dengan allowlist ketat tag Tailwind/tabel
     * dan pemblokiran elemen/atribut eksekusi skrip.
     */
    public static function sanitizeAiReportHtml(string $html): string
    {
        $stripped = preg_replace('/^```(?:html)?\s*/i', '', trim($html)) ?? trim($html);
        $stripped = preg_replace('/\s*```$/i', '', $stripped) ?? $stripped;

        return self::sanitizeDomFragment(
            $stripped,
            'sikas-ai-root',
            self::ALLOWED_AI_REPORT_TAGS,
            allowExtendedReportAttrs: true,
            trimEmptyEdges: false,
        );
    }

    /**
     * Memvalidasi konten berkas SVG sebelum disimpan agar bebas skrip, event handler,
     * foreignObject, DTD/XXE, dan tautan eksternal berbahaya.
     */
    public static function isSafeSvgContent(string $svgContent): bool
    {
        $trimmed = trim($svgContent);
        if ($trimmed === '' || preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $trimmed)) {
            return false;
        }

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $prevErrors = libxml_use_internal_errors(true);

        try {
            $loaded = $dom->loadXML($trimmed, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);
        }

        if (! $loaded || ! $dom->documentElement instanceof \DOMElement) {
            return false;
        }

        $rootTag = strtolower((string) ($dom->documentElement->localName ?: $dom->documentElement->tagName));
        if ($rootTag !== 'svg') {
            return false;
        }

        $xpath = new \DOMXPath($dom);
        $processingInstructions = $xpath->query('//processing-instruction()');
        if ($processingInstructions !== false && $processingInstructions->length > 0) {
            return false;
        }

        $forbiddenTags = [
            'script', 'foreignobject', 'iframe', 'object', 'embed', 'applet',
            'audio', 'video', 'meta', 'link', 'base', 'form', 'input', 'button',
            'set', 'animate', 'animatetransform', 'animatemotion', 'handler',
        ];

        $elements = $dom->getElementsByTagName('*');
        for ($i = 0; $i < $elements->length; $i++) {
            $el = $elements->item($i);
            if (! $el instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower((string) ($el->localName ?: $el->tagName));
            if (in_array($tag, $forbiddenTags, true)) {
                return false;
            }

            if ($tag === 'style' && self::hasDangerousSvgCssOrUrls((string) $el->textContent)) {
                return false;
            }

            foreach ($el->attributes as $attr) {
                $attrLocal = strtolower((string) ($attr->localName ?: $attr->name));
                $attrFull = strtolower((string) $attr->name);

                if (str_starts_with($attrLocal, 'on') || str_starts_with($attrFull, 'on')) {
                    return false;
                }

                $decoded = html_entity_decode((string) $attr->value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $compactVal = preg_replace('/[\x00-\x20\s]+/', '', $decoded) ?? $decoded;

                if (preg_match('/(?:javascript:|vbscript:|data:text\/html|data:image\/svg\+xml|expression\(|@import)/i', $compactVal)) {
                    return false;
                }

                if ($attrLocal === 'style' || preg_match('/url\s*\(/i', $decoded)) {
                    if (self::hasDangerousSvgCssOrUrls($decoded)) {
                        return false;
                    }
                }

                if (in_array($attrLocal, ['href', 'src', 'action', 'formaction'], true) || $attrFull === 'xlink:href') {
                    $trimmedRef = trim($decoded);
                    if ($trimmedRef !== ''
                        && ! str_starts_with($trimmedRef, '#')
                        && ! preg_match('/^data:image\/(?:png|jpeg|jpg|webp|gif);base64,[a-z0-9+\/=\s]+$/i', $trimmedRef)) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    protected static function hasDangerousSvgCssOrUrls(string $raw): bool
    {
        $withoutComments = preg_replace('/\/\*.*?\*\//s', '', $raw) ?? $raw;
        if (preg_match('/\\\\/', $withoutComments)) {
            return true;
        }

        $compact = preg_replace('/[\x00-\x20\s]+/', '', $withoutComments) ?? $withoutComments;
        if (preg_match('/(?:javascript:|vbscript:|expression\(|@import|behavior:|-moz-binding)/i', $compact)) {
            return true;
        }

        if (preg_match_all('/url\s*\(([^)]*)\)/i', $withoutComments, $matches)) {
            foreach ($matches[1] as $target) {
                $cleanTarget = trim(preg_replace('/[\x00-\x20]+/', '', $target) ?? $target, " \t\n\r\"'");
                if ($cleanTarget === '' || ! str_starts_with($cleanTarget, '#')) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $allowedTags
     */
    protected static function sanitizeDomFragment(
        string $html,
        string $rootId,
        array $allowedTags,
        bool $allowExtendedReportAttrs,
        bool $trimEmptyEdges,
    ): string {
        $cleaned = trim(self::sanitizeHtml($html));
        if ($cleaned === '') {
            return '';
        }

        $cleaned = preg_replace('/<\/?(?:html|head|body)\b[^>]*>/i', '', $cleaned) ?? $cleaned;

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $prevErrors = libxml_use_internal_errors(true);

        try {
            $dom->loadHTML(
                '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>'.$cleaned.'</body></html>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);
        }

        $root = $dom->getElementsByTagName('body')->item(0);

        if (! $root instanceof \DOMElement) {
            return '';
        }

        self::sanitizeNodeChildren($root, $dom, $allowedTags, $allowExtendedReportAttrs);
        if ($trimEmptyEdges) {
            self::trimEmptyEdgeNodes($root);
        }

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }

        return trim($output);
    }

    /**
     * @param  array<int, string>  $allowedTags
     */
    protected static function sanitizeNodeChildren(
        \DOMNode $parent,
        \DOMDocument $dom,
        array $allowedTags = self::ALLOWED_KOP_TAGS,
        bool $allowExtendedReportAttrs = false,
    ): void {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof \DOMComment) {
                $parent->removeChild($child);

                continue;
            }

            if (! $child instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            // Hapus elemen berbahaya beserta seluruh isinya
            if (in_array($tag, self::DANGEROUS_HTML_TAGS, true)) {
                $parent->removeChild($child);

                continue;
            }

            // Sanitasi anak terlebih dahulu sebelum keputusan unwrap
            self::sanitizeNodeChildren($child, $dom, $allowedTags, $allowExtendedReportAttrs);

            if (! in_array($tag, $allowedTags, true)) {
                // Unwrap tag tidak dikenal (pertahankan teks/anak aman di dalamnya)
                while ($child->firstChild !== null) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);

                continue;
            }

            $preservedAttrs = self::extractAllowedElementAttributes($child, $allowExtendedReportAttrs);

            $attrNames = [];
            foreach ($child->attributes as $attr) {
                $attrNames[] = $attr->name;
            }
            foreach ($attrNames as $attrName) {
                $child->removeAttribute($attrName);
            }

            foreach ($preservedAttrs as $attrName => $attrValue) {
                $child->setAttribute($attrName, $attrValue);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    protected static function extractAllowedElementAttributes(\DOMElement $element, bool $allowExtendedReportAttrs): array
    {
        $preserved = [];

        if ($element->hasAttribute('style')) {
            $safeStyle = self::sanitizeInlineStyle($element->getAttribute('style'));
            if ($safeStyle !== '') {
                $preserved['style'] = $safeStyle;
            }
        }

        if (! $allowExtendedReportAttrs) {
            return $preserved;
        }

        if ($element->hasAttribute('class')) {
            $safeClasses = [];
            foreach (preg_split('/\s+/', trim($element->getAttribute('class'))) ?: [] as $token) {
                if ($token !== ''
                    && preg_match('/^[a-zA-Z0-9_:\/\[\]\.\-%#!,]+$/', $token)
                    && ! preg_match('/(?:javascript:|expression\()/i', $token)) {
                    $safeClasses[] = $token;
                }
            }
            if ($safeClasses !== []) {
                $preserved['class'] = implode(' ', $safeClasses);
            }
        }

        foreach (['colspan', 'rowspan'] as $spanAttr) {
            if ($element->hasAttribute($spanAttr)) {
                $spanVal = trim($element->getAttribute($spanAttr));
                if (preg_match('/^\d{1,3}$/', $spanVal)) {
                    $preserved[$spanAttr] = $spanVal;
                }
            }
        }

        if ($element->hasAttribute('scope')) {
            $scopeVal = strtolower(trim($element->getAttribute('scope')));
            if (in_array($scopeVal, ['col', 'row', 'colgroup', 'rowgroup'], true)) {
                $preserved['scope'] = $scopeVal;
            }
        }

        return $preserved;
    }

    protected static function sanitizeInlineStyle(string $rawStyle): string
    {
        $safeDeclarations = [];
        $allowedLookup = array_fill_keys(self::ALLOWED_CSS_PROPERTIES, true);

        foreach (explode(';', $rawStyle) as $declaration) {
            $declaration = trim($declaration);
            if ($declaration === '' || ! str_contains($declaration, ':')) {
                continue;
            }

            [$prop, $val] = explode(':', $declaration, 2);
            $prop = strtolower(trim($prop));
            $val = trim($val);

            if (! isset($allowedLookup[$prop]) || $val === '') {
                continue;
            }

            // Tolak url(), expression(), @import, javascript:, atau karakter kontrol berbahaya
            if (preg_match('/(?:url\s*\(|expression\s*\(|javascript\s*:|@import|behavior\s*:|[\x00-\x1F])/i', $val)) {
                continue;
            }

            $safeDeclarations[] = "{$prop}: {$val}";
        }

        return implode('; ', $safeDeclarations);
    }

    protected static function trimEmptyEdgeNodes(\DOMElement $root): void
    {
        while ($root->firstChild !== null && self::isEmptyNode($root->firstChild)) {
            $root->removeChild($root->firstChild);
        }

        while ($root->lastChild !== null && self::isEmptyNode($root->lastChild)) {
            $root->removeChild($root->lastChild);
        }
    }

    protected static function isEmptyNode(\DOMNode $node): bool
    {
        if ($node instanceof \DOMText) {
            $stripped = preg_replace('/[\s\x{00A0}]+/u', '', $node->nodeValue ?? '');

            return $stripped === '';
        }

        if (! $node instanceof \DOMElement) {
            return true;
        }

        $text = preg_replace('/[\s\x{00A0}]+/u', '', $node->textContent ?? '');

        return $text === '';
    }
}
