<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Merapikan DOCX dengan mengubah XML-nya langsung, sehingga isi (gambar,
 * tabel, catatan kaki, dll.) tidak hilang.
 */
class DocumentFormatter
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const FONT = 'Times New Roman';

    // Ukuran dalam twip (1 cm = 567 twip)
    private const PAGE = ['w' => 11906, 'h' => 16838];           // A4
    private const MARGIN = ['top' => 2268, 'left' => 2268, 'bottom' => 1701, 'right' => 1701]; // 4-4-3-3 cm
    private const INDENT = 709;                                   // 1,25 cm

    // Urutan elemen wajib sesuai skema OOXML
    private const PPR = ['pStyle', 'keepNext', 'keepLines', 'pageBreakBefore', 'framePr', 'widowControl', 'numPr',
        'suppressLineNumbers', 'pBdr', 'shd', 'tabs', 'suppressAutoHyphens', 'kinsoku', 'wordWrap', 'overflowPunct',
        'topLinePunct', 'autoSpaceDE', 'autoSpaceDN', 'bidi', 'adjustRightInd', 'snapToGrid', 'spacing', 'ind',
        'contextualSpacing', 'mirrorIndents', 'suppressOverlap', 'jc', 'textDirection', 'textAlignment',
        'textboxTightWrap', 'outlineLvl', 'divId', 'cnfStyle', 'rPr', 'sectPr', 'pPrChange'];

    private const RPR = ['rStyle', 'rFonts', 'b', 'bCs', 'i', 'iCs', 'caps', 'smallCaps', 'strike', 'dstrike',
        'outline', 'shadow', 'emboss', 'imprint', 'noProof', 'snapToGrid', 'vanish', 'webHidden', 'color', 'spacing',
        'w', 'kern', 'position', 'sz', 'szCs', 'highlight', 'u', 'effect', 'bdr', 'shd', 'fitText', 'vertAlign',
        'rtl', 'cs', 'em', 'lang', 'eastAsianLayout', 'specVanish', 'oMath', 'rPrChange'];

    private DOMXPath $xpath;

    public function format(string $source, string $target): void
    {
        if (!copy($source, $target)) {
            throw new RuntimeException('Gagal menyalin dokumen.');
        }

        $zip = new ZipArchive();

        if ($zip->open($target) !== true) {
            throw new RuntimeException('Gagal membuka dokumen.');
        }

        $xml = $zip->getFromName('word/document.xml');
        $dom = new DOMDocument();

        if ($xml === false || !$dom->loadXML($xml, LIBXML_NONET)) {
            $zip->close();
            throw new RuntimeException('Isi dokumen tidak dapat dibaca.');
        }

        $headings = $this->headingStyles($zip->getFromName('word/styles.xml') ?: null);

        $this->xpath = new DOMXPath($dom);
        $this->xpath->registerNamespace('w', self::W);

        // Paragraf di dalam kotak teks sengaja tidak disentuh
        $paragraphs = iterator_to_array($this->xpath->query('//w:body//w:p[not(ancestor::w:txbxContent)]'));
        $coverEnd = $this->coverEnd($paragraphs);

        foreach ($paragraphs as $i => $p) {
            $this->paragraph($p, $headings, $i < $coverEnd);
        }

        foreach ($this->xpath->query('//w:sectPr[not(ancestor::w:sectPrChange)]') as $section) {
            $this->page($section);
        }

        $zip->addFromString('word/document.xml', $dom->saveXML());

        if (!$zip->close()) {
            throw new RuntimeException('Gagal menyimpan dokumen hasil.');
        }
    }

    /** Peta styleId => level heading (nama style Word selalu "heading N"). */
    private function headingStyles(?string $xml): array
    {
        $levels = [];
        $dom = new DOMDocument();

        if ($xml === null || !$dom->loadXML($xml, LIBXML_NONET)) {
            return $levels;
        }

        foreach ($dom->getElementsByTagNameNS(self::W, 'style') as $style) {
            $name = $style->getElementsByTagNameNS(self::W, 'name')->item(0);
            $value = $name?->getAttributeNS(self::W, 'val') ?? '';

            if (preg_match('/^(?:heading (\d)|title)$/i', $value, $match)) {
                $levels[$style->getAttributeNS(self::W, 'styleId')] = (int) ($match[1] ?? 1);
            }
        }

        return $levels;
    }

    private function text(DOMElement $p): string
    {
        $text = '';

        foreach ($this->xpath->query('.//w:t[not(ancestor::w:txbxContent)]', $p) as $t) {
            $text .= $t->textContent;
        }

        return trim($text);
    }

    /** Sampul = semua paragraf sebelum Kata Pengantar / Daftar Isi / BAB I. */
    private function coverEnd(array $paragraphs): int
    {
        foreach ($paragraphs as $i => $p) {
            if (preg_match('/^(kata pengantar|daftar isi|bab (i|1))\b/iu', $this->text($p))) {
                // Penanda yang terlalu jauh berarti dokumen tidak punya sampul
                return $i <= 40 ? $i : 0;
            }
        }

        return 0;
    }

    /** Judul yang diketik manual tanpa style Heading. */
    private function manualHeading(DOMElement $p): ?int
    {
        $text = $this->text($p);

        if (mb_strlen($text) > 100) {
            return null;
        }

        if (preg_match('/^(bab [ivxlc\d]+\b.*|kata pengantar|daftar isi|daftar pustaka)$/iu', $text)) {
            return 1;
        }

        // Subjudul bernomor (mis. "1.1 Latar Belakang") hanya bila ditebalkan
        $bold = $this->xpath->evaluate('count(w:r[w:t]/w:rPr/w:b[not(@w:val="0" or @w:val="false")])', $p) > 0;

        return $bold && preg_match('/^\d+(\.\d+)+\.?\s+\S/u', $text) ? 2 : null;
    }

    private function paragraph(DOMElement $p, array $headings, bool $isCover): void
    {
        $style = $this->xpath->evaluate('string(w:pPr/w:pStyle/@w:val)', $p);
        $level = $headings[$style] ?? ($isCover ? null : $this->manualHeading($p));
        $inTable = $this->xpath->evaluate('count(ancestor::w:tbl)', $p) > 0;
        $isList = $this->xpath->evaluate('count(w:pPr/w:numPr)', $p) > 0;
        $align = $this->xpath->evaluate('string(w:pPr/w:jc/@w:val)', $p);
        $isCode = false;

        foreach ($this->xpath->query('.//w:r[not(ancestor::w:txbxContent)]', $p) as $run) {
            $font = $this->xpath->evaluate('string(w:rPr/w:rFonts/@w:ascii)', $run);
            $mono = preg_match('/courier|consolas|mono/i', $font) === 1;
            $isCode = $isCode || $mono;
            $rPr = $this->child($run, 'rPr', ['rPr'], true);

            if (!$mono) {
                $this->set($rPr, 'rFonts', self::RPR, [
                    'ascii' => self::FONT, 'hAnsi' => self::FONT, 'cs' => self::FONT, 'eastAsia' => self::FONT,
                ], ['asciiTheme', 'hAnsiTheme', 'cstheme', 'eastAsiaTheme']);

                $size = $level === 1 ? '28' : '24'; // setengah poin: 14 pt / 12 pt
                $this->set($rPr, 'sz', self::RPR, ['val' => $size]);
                $this->set($rPr, 'szCs', self::RPR, ['val' => $size]);
            }

            if ($level !== null) {
                $this->set($rPr, 'b', self::RPR, ['val' => '1']);
                $this->set($rPr, 'color', self::RPR, ['val' => '000000'], ['themeColor', 'themeShade', 'themeTint']);
            }
        }

        $pPr = $this->child($p, 'pPr', ['pPr'], true);

        $this->set($pPr, 'spacing', self::PPR, ['line' => $inTable || $isCode ? '240' : '360', 'lineRule' => 'auto']);

        if ($level !== null) {
            $this->set($pPr, 'jc', self::PPR, ['val' => $level === 1 ? 'center' : 'left']);

            if (!$isList) {
                $this->set($pPr, 'ind', self::PPR, ['left' => '0', 'firstLine' => '0'], ['hanging']);
            }

            return;
        }

        if ($isCover && !$inTable && !$isList) {
            $this->set($pPr, 'jc', self::PPR, ['val' => 'center']);
            $this->set($pPr, 'ind', self::PPR, ['left' => '0', 'firstLine' => '0'], ['hanging']);

            return;
        }

        // Daftar, tabel, kode, dan teks rata tengah/kanan (mis. sampul) mempertahankan posisinya
        if ($inTable || $isCode || in_array($align, ['center', 'right', 'end'], true)) {
            return;
        }

        $this->set($pPr, 'jc', self::PPR, ['val' => 'both']);

        if ($isList) {
            return;
        }

        // Jangan menambah indentasi bila penulis sudah memakai Tab/spasi manual
        $manual = $this->xpath->evaluate('count(w:r[w:t or w:tab][1]/*[not(self::w:rPr)][1][self::w:tab])', $p) > 0
            || preg_match('/^\s/u', $this->xpath->evaluate('string((.//w:t)[1])', $p)) === 1;

        $this->set($pPr, 'ind', self::PPR, ['firstLine' => $manual ? '0' : (string) self::INDENT], ['hanging']);
    }

    private function page(DOMElement $section): void
    {
        $order = ['headerReference', 'footerReference', 'footnotePr', 'endnotePr', 'type', 'pgSz', 'pgMar',
            'paperSrc', 'pgBorders', 'lnNumType', 'pgNumType', 'cols', 'formProt', 'vAlign', 'noEndnote',
            'titlePg', 'textDirection', 'bidi', 'rtlGutter', 'docGrid', 'printerSettings', 'sectPrChange'];

        $landscape = $this->xpath->evaluate('string(w:pgSz/@w:orient)', $section) === 'landscape';

        $this->set($section, 'pgSz', $order, [
            'w' => (string) self::PAGE[$landscape ? 'h' : 'w'],
            'h' => (string) self::PAGE[$landscape ? 'w' : 'h'],
        ], ['code']);

        $this->set($section, 'pgMar', $order, array_map('strval', self::MARGIN));
    }

    private function set(DOMElement $parent, string $name, array $order, array $attributes, array $remove = []): void
    {
        $element = $this->child($parent, $name, $order);

        foreach ($remove as $attribute) {
            $element->removeAttributeNS(self::W, $attribute);
        }

        foreach ($attributes as $key => $value) {
            $element->setAttributeNS(self::W, "w:$key", $value);
        }
    }

    /** Ambil elemen anak, atau buat di posisi yang benar. */
    private function child(DOMElement $parent, string $name, array $order, bool $first = false): DOMElement
    {
        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement && $node->namespaceURI === self::W && $node->localName === $name) {
                return $node;
            }
        }

        $new = $parent->ownerDocument->createElementNS(self::W, "w:$name");
        $before = $first ? $parent->firstChild : null;

        if (!$first) {
            $position = array_search($name, $order, true);

            foreach ($parent->childNodes as $node) {
                if ($node instanceof DOMElement && array_search($node->localName, $order, true) > $position) {
                    $before = $node;
                    break;
                }
            }
        }

        $parent->insertBefore($new, $before);

        return $new;
    }
}
