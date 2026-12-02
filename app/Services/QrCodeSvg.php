<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Minimal self-contained ISO/IEC 18004 QR Code SVG generator (Byte mode, EC Level M, Versions 1-8).
 * Designed for rendering WeChat Pay code_url strings locally with zero external dependencies.
 */
final class QrCodeSvg {
    /**
     * Capacity & EC block definitions for Error Correction Level M (Versions 1..8).
     * Each entry: [version, dataCodewords, ecPerBlock, group1Blocks, group1Data, group2Blocks, group2Data, alignCenters]
     */
    private const VERSIONS_M = [
        1 => [16, 10, 1, 16, 0, 0, []],
        2 => [28, 16, 1, 28, 0, 0, [6, 18]],
        3 => [44, 26, 1, 44, 0, 0, [6, 22]],
        4 => [64, 18, 2, 32, 0, 0, [6, 26]],
        5 => [86, 24, 2, 43, 0, 0, [6, 30]],
        6 => [108, 16, 4, 27, 0, 0, [6, 34]],
        7 => [124, 18, 4, 31, 0, 0, [6, 22, 38]],
        8 => [154, 22, 2, 38, 2, 39, [6, 24, 42]],
    ];

    /** Precomputed 15-bit format info for EC Level M (00) with Mask 0..7 (already XORed with 0x5412). */
    private const FORMAT_INFO_M = [
        0 => 0x5412,
        1 => 0x5125,
        2 => 0x5E7C,
        3 => 0x5B4B,
        4 => 0x45F9,
        5 => 0x40CE,
        6 => 0x4F97,
        7 => 0x4AA0,
    ];

    /** Precomputed 18-bit version info for Versions 7..8. */
    private const VERSION_INFO = [
        7 => 0x07C94,
        8 => 0x085BC,
    ];

    /**
     * Render an inline SVG string for the given payload, or empty string if unsupported/too long.
     */
    public static function render(string $text, int $size = 180, int $quietZone = 3): string {
        $matrix = self::encodeMatrix($text);
        if ($matrix === null) {
            return '';
        }

        $n = count($matrix);
        $total = $n + $quietZone * 2;
        $paths = [];
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if ($matrix[$r][$c]) {
                    $x = $c + $quietZone;
                    $y = $r + $quietZone;
                    $paths[] = "M{$x},{$y}h1v1h-1z";
                }
            }
        }

        $d = implode('', $paths);
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size
            . '" viewBox="0 0 ' . $total . ' ' . $total . '" shape-rendering="crispEdges" role="img" aria-label="支付二维码">'
            . '<rect width="' . $total . '" height="' . $total . '" fill="#ffffff"/>'
            . '<path d="' . $d . '" fill="#0f172a"/>'
            . '</svg>';
    }

    /**
     * @return array<int, array<int, bool>>|null
     */
    public static function encodeMatrix(string $text): ?array {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $len = count($bytes);
        if ($len === 0) {
            return null;
        }

        $version = 0;
        foreach (self::VERSIONS_M as $v => $spec) {
            // Byte mode: 4-bit mode + 8-bit char count (Versions 1-9) + 8*len bits
            if ($len + 2 <= $spec[0]) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            return null;
        }

        [$dataCap, $ecPerBlock, $g1Count, $g1Data, $g2Count, $g2Data, $align] = self::VERSIONS_M[$version];
        $codewords = self::buildFinalCodewords($bytes, $dataCap, $ecPerBlock, $g1Count, $g1Data, $g2Count, $g2Data);

        $size = $version * 4 + 17;
        $modules = array_fill(0, $size, array_fill(0, $size, false));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        self::drawFinder($modules, $reserved, 0, 0);
        self::drawFinder($modules, $reserved, 0, $size - 7);
        self::drawFinder($modules, $reserved, $size - 7, 0);

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $dark = ($i % 2) === 0;
            self::setFunction($modules, $reserved, 6, $i, $dark);
            self::setFunction($modules, $reserved, $i, 6, $dark);
        }

        // Alignment patterns
        $alignCount = count($align);
        for ($i = 0; $i < $alignCount; $i++) {
            for ($j = 0; $j < $alignCount; $j++) {
                $r = $align[$i];
                $c = $align[$j];
                if ($reserved[$r][$c]) {
                    continue;
                }
                self::drawAlignment($modules, $reserved, $r, $c);
            }
        }

        // Reserve format info areas & dark module
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }
        self::setFunction($modules, $reserved, $size - 8, 8, true);

        // Version info (Versions 7+)
        if (isset(self::VERSION_INFO[$version])) {
            $vBits = self::VERSION_INFO[$version];
            for ($i = 0; $i < 18; $i++) {
                $bit = (($vBits >> $i) & 1) === 1;
                $a = intdiv($i, 3);
                $b = $size - 11 + ($i % 3);
                self::setFunction($modules, $reserved, $a, $b, $bit);
                self::setFunction($modules, $reserved, $b, $a, $bit);
            }
        }

        // Place data bits in upward/downward 2-column zigzag
        $bits = [];
        foreach ($codewords as $cw) {
            for ($b = 7; $b >= 0; $b--) {
                $bits[] = (($cw >> $b) & 1) === 1;
            }
        }
        $bitIdx = 0;
        $bitCount = count($bits);
        $upward = true;
        for ($col = $size - 1; $col >= 1; $col -= 2) {
            if ($col === 6) {
                $col = 5;
            }
            for ($step = 0; $step < $size; $step++) {
                $row = $upward ? ($size - 1 - $step) : $step;
                for ($offset = 0; $offset < 2; $offset++) {
                    $c = $col - $offset;
                    if ($reserved[$row][$c]) {
                        continue;
                    }
                    $bit = $bitIdx < $bitCount ? $bits[$bitIdx++] : false;
                    // Apply Mask 0: (row + col) % 2 === 0
                    if ((($row + $c) % 2) === 0) {
                        $bit = !$bit;
                    }
                    $modules[$row][$c] = $bit;
                }
            }
            $upward = !$upward;
        }

        // Write format information for EC Level M, Mask 0
        self::drawFormatInfo($modules, self::FORMAT_INFO_M[0]);

        return $modules;
    }

    private static function buildFinalCodewords(
        array $bytes,
        int $dataCap,
        int $ecPerBlock,
        int $g1Count,
        int $g1Data,
        int $g2Count,
        int $g2Data
    ): array {
        $bitStream = [];
        // Mode indicator: Byte (0100)
        self::pushBits($bitStream, 0b0100, 4);
        // Character count indicator (8 bits for versions 1-9)
        self::pushBits($bitStream, count($bytes), 8);
        foreach ($bytes as $b) {
            self::pushBits($bitStream, $b, 8);
        }
        // Terminator (up to 4 zero bits)
        $maxBits = $dataCap * 8;
        $termLen = min(4, $maxBits - count($bitStream));
        self::pushBits($bitStream, 0, $termLen);
        // Pad to byte boundary
        while (count($bitStream) % 8 !== 0) {
            $bitStream[] = 0;
        }

        $dataCodewords = [];
        for ($i = 0, $n = count($bitStream); $i < $n; $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bitStream[$i + $j];
            }
            $dataCodewords[] = $val;
        }
        // Pad codewords 0xEC, 0x11 alternating
        $pad = [0xEC, 0x11];
        $padIdx = 0;
        while (count($dataCodewords) < $dataCap) {
            $dataCodewords[] = $pad[$padIdx % 2];
            $padIdx++;
        }

        // Split into RS blocks
        $dataBlocks = [];
        $ecBlocks = [];
        $gen = self::rsGenerator($ecPerBlock);
        $offset = 0;
        for ($i = 0; $i < $g1Count; $i++) {
            $block = array_slice($dataCodewords, $offset, $g1Data);
            $offset += $g1Data;
            $dataBlocks[] = $block;
            $ecBlocks[] = self::rsRemainder($block, $gen);
        }
        for ($i = 0; $i < $g2Count; $i++) {
            $block = array_slice($dataCodewords, $offset, $g2Data);
            $offset += $g2Data;
            $dataBlocks[] = $block;
            $ecBlocks[] = self::rsRemainder($block, $gen);
        }

        // Interleave data codewords then EC codewords
        $result = [];
        $maxDataLen = max($g1Data, $g2Data);
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $block) {
                if ($i < count($block)) {
                    $result[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $block) {
                $result[] = $block[$i];
            }
        }

        return $result;
    }

    private static function pushBits(array &$bits, int $value, int $length): void {
        for ($i = $length - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    private static function gfMul(int $a, int $b): int {
        $p = 0;
        for ($i = 0; $i < 8; $i++) {
            if (($b & 1) !== 0) {
                $p ^= $a;
            }
            $hi = ($a & 0x80) !== 0;
            $a = ($a << 1) & 0xFF;
            if ($hi) {
                $a ^= 0x1D;
            }
            $b >>= 1;
        }
        return $p;
    }

    private static function rsGenerator(int $degree): array {
        $poly = [1];
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            for ($j = 0, $n = count($poly); $j < $n; $j++) {
                $next[$j] ^= $poly[$j];
                $next[$j + 1] ^= self::gfMul($poly[$j], $root);
            }
            $poly = $next;
            $root = self::gfMul($root, 2);
        }
        return $poly;
    }

    private static function rsRemainder(array $data, array $gen): array {
        $degree = count($gen) - 1;
        $rem = array_fill(0, $degree, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($rem);
            $rem[] = 0;
            for ($i = 0; $i < $degree; $i++) {
                $rem[$i] ^= self::gfMul($gen[$i + 1], $factor);
            }
        }
        return $rem;
    }

    private static function setFunction(array &$modules, array &$reserved, int $r, int $c, bool $dark): void {
        $modules[$r][$c] = $dark;
        $reserved[$r][$c] = true;
    }

    private static function drawFinder(array &$modules, array &$reserved, int $top, int $left): void {
        $size = count($modules);
        for ($dr = -1; $dr <= 7; $dr++) {
            for ($dc = -1; $dc <= 7; $dc++) {
                $r = $top + $dr;
                $c = $left + $dc;
                if ($r < 0 || $r >= $size || $c < 0 || $c >= $size) {
                    continue;
                }
                $inBorder = $dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6;
                $dark = $inBorder && (
                    $dr === 0 || $dr === 6 || $dc === 0 || $dc === 6
                    || ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4)
                );
                self::setFunction($modules, $reserved, $r, $c, $dark);
            }
        }
    }

    private static function drawAlignment(array &$modules, array &$reserved, int $centerR, int $centerC): void {
        for ($dr = -2; $dr <= 2; $dr++) {
            for ($dc = -2; $dc <= 2; $dc++) {
                $dist = max(abs($dr), abs($dc));
                self::setFunction($modules, $reserved, $centerR + $dr, $centerC + $dc, $dist !== 1);
            }
        }
    }

    private static function drawFormatInfo(array &$modules, int $format): void {
        $size = count($modules);
        // Copy 1: around top-left finder
        $coords1 = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
        ];
        // Copy 2: bottom-left and top-right
        $coords2 = [
            [$size - 1, 8], [$size - 2, 8], [$size - 3, 8], [$size - 4, 8],
            [$size - 5, 8], [$size - 6, 8], [$size - 7, 8],
            [8, $size - 8], [8, $size - 7], [8, $size - 6], [8, $size - 5],
            [8, $size - 4], [8, $size - 3], [8, $size - 2], [8, $size - 1],
        ];
        for ($i = 0; $i < 15; $i++) {
            $bit = (($format >> (14 - $i)) & 1) === 1;
            $modules[$coords1[$i][0]][$coords1[$i][1]] = $bit;
            $modules[$coords2[$i][0]][$coords2[$i][1]] = $bit;
        }
    }
}
