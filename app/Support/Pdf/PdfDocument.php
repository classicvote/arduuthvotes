<?php

namespace App\Support\Pdf;

use RuntimeException;

/**
 * A small PDF 1.4 writer for the election reports: A4 pages, the standard
 * Helvetica fonts, filled and outlined rectangles, lines, text and one
 * embedded PNG logo. It avoids a third-party PDF dependency.
 */
class PdfDocument
{
    public const PAGE_WIDTH = 595.28;

    public const PAGE_HEIGHT = 841.89;

    private const FONT_REGULAR = 'F1';

    private const FONT_BOLD = 'F2';

    /** @var array<int, int> */
    private const HELVETICA_WIDTHS = [
        32 => 278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];

    /** @var array<int, int> */
    private const HELVETICA_BOLD_WIDTHS = [
        32 => 278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
        611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584,
    ];

    /** @var list<string> */
    private array $pages = [];

    private int $current = -1;

    /** @var array{width: int, height: int, colors: int, colorSpace: string, data: string}|null */
    private ?array $image = null;

    public function __construct(private string $title = 'Report') {}

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->current = count($this->pages) - 1;
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    /**
     * Run a callback on every page, for footers that need the page count.
     *
     * @param  callable(self, int, int): void  $callback
     */
    public function eachPage(callable $callback): void
    {
        $total = count($this->pages);
        foreach (array_keys($this->pages) as $index) {
            $this->current = $index;
            $callback($this, $index + 1, $total);
        }
    }

    /**
     * Draw text with its baseline at $y measured from the top of the page.
     *
     * @param  array{0: float, 1: float, 2: float}  $color  RGB components from 0 to 1.
     */
    public function text(float $x, float $y, string $text, float $size = 10, bool $bold = false, array $color = [0.06, 0.09, 0.16], string $align = 'left'): void
    {
        $encoded = $this->encode($text);
        $width = $this->measureEncoded($encoded, $size, $bold);
        $x = match ($align) {
            'right' => $x - $width,
            'center' => $x - $width / 2,
            default => $x,
        };

        $this->write(sprintf(
            "BT %s rg /%s %s Tf %s %s Td (%s) Tj ET\n",
            $this->rgb($color),
            $bold ? self::FONT_BOLD : self::FONT_REGULAR,
            $this->number($size),
            $this->number($x),
            $this->number(self::PAGE_HEIGHT - $y),
            $this->escape($encoded),
        ));
    }

    /**
     * Wrap text to a width; returns the lines drawn.
     *
     * @param  array{0: float, 1: float, 2: float}  $color
     * @return list<string>
     */
    public function wrappedText(float $x, float $y, float $width, string $text, float $size = 10, bool $bold = false, array $color = [0.06, 0.09, 0.16], float $lineHeight = 13): array
    {
        $lines = $this->wrap($text, $width, $size, $bold);
        foreach ($lines as $index => $line) {
            $this->text($x, $y + $index * $lineHeight, $line, $size, $bold, $color);
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    public function wrap(string $text, float $width, float $size = 10, bool $bold = false): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/', trim($text)) ?: [] as $word) {
            $candidate = $line === '' ? $word : "{$line} {$word}";
            if ($line !== '' && $this->measure($candidate, $size, $bold) > $width) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $candidate;
            }
        }

        if ($line !== '') {
            $lines[] = $line;
        }

        return $lines === [] ? [''] : $lines;
    }

    public function measure(string $text, float $size, bool $bold = false): float
    {
        return $this->measureEncoded($this->encode($text), $size, $bold);
    }

    /**
     * @param  array{0: float, 1: float, 2: float}|null  $fill
     * @param  array{0: float, 1: float, 2: float}|null  $stroke
     */
    public function rect(float $x, float $y, float $width, float $height, ?array $fill = null, ?array $stroke = null, float $lineWidth = 0.75): void
    {
        $operations = '';
        if ($fill !== null) {
            $operations .= $this->rgb($fill).' rg ';
        }

        if ($stroke !== null) {
            $operations .= $this->rgb($stroke).' RG '.$this->number($lineWidth).' w ';
        }

        $operator = match (true) {
            $fill !== null && $stroke !== null => 'B',
            $fill !== null => 'f',
            default => 'S',
        };

        $this->write(sprintf(
            "q %s%s %s %s %s re %s Q\n",
            $operations,
            $this->number($x),
            $this->number(self::PAGE_HEIGHT - $y - $height),
            $this->number($width),
            $this->number($height),
            $operator,
        ));
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $color
     */
    public function line(float $x1, float $y1, float $x2, float $y2, array $color = [0.82, 0.84, 0.86], float $width = 0.75): void
    {
        $this->write(sprintf(
            "q %s RG %s w %s %s m %s %s l S Q\n",
            $this->rgb($color),
            $this->number($width),
            $this->number($x1),
            $this->number(self::PAGE_HEIGHT - $y1),
            $this->number($x2),
            $this->number(self::PAGE_HEIGHT - $y2),
        ));
    }

    /**
     * Use a non-interlaced 8-bit greyscale or RGB PNG as the report logo.
     * Unsupported images are skipped rather than failing the report.
     */
    public function loadPng(string $path): bool
    {
        $contents = is_file($path) ? file_get_contents($path) : false;
        if ($contents === false || ! str_starts_with($contents, "\x89PNG\r\n\x1a\n")) {
            return false;
        }

        $offset = 8;
        $header = null;
        $data = '';
        while ($offset + 8 <= strlen($contents)) {
            $length = unpack('N', substr($contents, $offset, 4))[1];
            $type = substr($contents, $offset + 4, 4);
            $chunk = substr($contents, $offset + 8, $length);
            if ($type === 'IHDR') {
                $header = unpack('Nwidth/Nheight/Cdepth/Ccolor/Ccompression/Cfilter/Cinterlace', $chunk);
            } elseif ($type === 'IDAT') {
                $data .= $chunk;
            } elseif ($type === 'IEND') {
                break;
            }

            $offset += 12 + $length;
        }

        if ($header === null || $header['depth'] !== 8 || $header['interlace'] !== 0 || ! in_array($header['color'], [0, 2], true)) {
            return false;
        }

        $this->image = [
            'width' => $header['width'],
            'height' => $header['height'],
            'colors' => $header['color'] === 2 ? 3 : 1,
            'colorSpace' => $header['color'] === 2 ? 'DeviceRGB' : 'DeviceGray',
            'data' => $data,
        ];

        return true;
    }

    public function image(float $x, float $y, float $width, float $height): void
    {
        if ($this->image === null) {
            return;
        }

        $this->write(sprintf(
            "q %s 0 0 %s %s %s cm /Im1 Do Q\n",
            $this->number($width),
            $this->number($height),
            $this->number($x),
            $this->number(self::PAGE_HEIGHT - $y - $height),
        ));
    }

    public function render(): string
    {
        if ($this->pages === []) {
            $this->addPage();
        }

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $resources = '<< /Font << /F1 3 0 R /F2 4 0 R >>';
        $nextObject = 5;

        if ($this->image !== null) {
            $imageObject = $nextObject++;
            $objects[$imageObject] = [
                sprintf(
                    '<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /%s /BitsPerComponent 8 /Filter /FlateDecode /DecodeParms << /Predictor 15 /Colors %d /BitsPerComponent 8 /Columns %d >> /Length %d >>',
                    $this->image['width'],
                    $this->image['height'],
                    $this->image['colorSpace'],
                    $this->image['colors'],
                    $this->image['width'],
                    strlen($this->image['data']),
                ),
                $this->image['data'],
            ];
            $resources .= " /XObject << /Im1 {$imageObject} 0 R >>";
        }

        $resources .= ' >>';
        $pageReferences = [];
        foreach ($this->pages as $content) {
            $compressed = gzcompress($content);
            if ($compressed === false) {
                throw new RuntimeException('The report page could not be compressed.');
            }

            $contentObject = $nextObject++;
            $pageObject = $nextObject++;
            $objects[$contentObject] = ['<< /Filter /FlateDecode /Length '.strlen($compressed).' >>', $compressed];
            $objects[$pageObject] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources %s /Contents %d 0 R >>',
                $this->number(self::PAGE_WIDTH),
                $this->number(self::PAGE_HEIGHT),
                $resources,
                $contentObject,
            );
            $pageReferences[] = "{$pageObject} 0 R";
        }

        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $pageReferences).'] /Count '.count($pageReferences).' >>';
        $infoObject = $nextObject;
        $objects[$infoObject] = sprintf('<< /Title (%s) /Producer (ARD-UUTH e-vote) >>', $this->escape($this->encode($this->title)));
        ksort($objects);

        $output = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $number => $object) {
            $offsets[$number] = strlen($output);
            $output .= "{$number} 0 obj\n";
            $output .= is_array($object) ? "{$object[0]}\nstream\n{$object[1]}\nendstream\n" : "{$object}\n";
            $output .= "endobj\n";
        }

        $xref = strlen($output);
        $output .= 'xref'."\n".'0 '.(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $output .= sprintf("%010d 00000 n \n", $offset);
        }

        return $output.'trailer'."\n".'<< /Size '.(count($objects) + 1)." /Root 1 0 R /Info {$infoObject} 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    private function write(string $operations): void
    {
        if ($this->current < 0) {
            $this->addPage();
        }

        $this->pages[$this->current] .= $operations;
    }

    private function encode(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);

        return $converted === false ? preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '' : $converted;
    }

    private function measureEncoded(string $encoded, float $size, bool $bold): float
    {
        $widths = $bold ? self::HELVETICA_BOLD_WIDTHS : self::HELVETICA_WIDTHS;
        $total = 0;
        foreach (str_split($encoded) as $character) {
            $total += $widths[ord($character)] ?? 556;
        }

        return $total * $size / 1000;
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $text);
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $color
     */
    private function rgb(array $color): string
    {
        return implode(' ', array_map(fn (float $component): string => $this->number($component), $color));
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.') ?: '0';
    }
}
