<?php

declare(strict_types=1);

namespace TypechoPlugin\TypechoPro\Captcha;

if (!\defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * Dependency-free SVG CAPTCHA renderer.
 *
 * Characters come from built-in 5x7 bitmaps. Every run of filled cells becomes
 * a quadrilateral subpath. Rotation, scaling and shear are baked into the point
 * coordinates, then all subpaths are shuffled into one combined glyph path.
 * A static displacement filter roughens the glyph edges, while an optional
 * slow SMIL translation moves only a foreground noise group.
 */
final class SvgImage
{
    private const WIDTH = 240;
    private const HEIGHT = 70;
    private const CELL = 6.4;
    private const GLYPH_WIDTH = 5;
    private const GLYPH_HEIGHT = 7;
    private const GLYPH_CENTER_X = 2.5;
    private const GLYPH_CENTER_Y = 3.5;
    private const ORIGIN_X = 11.0;
    private const PITCH = 38.0;
    private const ALPHABET = '23456789ACDEFGHJKMNPQRTUVWXY';

    /**
     * 5x7 bitmaps: 0-9, the permitted letters, and arithmetic symbols.
     *
     * @var array<string, list<string>>
     */
    private const GLYPHS = [
        'a' => ['00000', '00000', '01110', '00001', '01111', '10001', '01111'],
        'c' => ['00000', '00000', '01111', '10000', '10000', '10000', '01111'],
        'd' => ['00001', '00001', '01111', '10001', '10001', '10001', '01111'],
        'e' => ['00000', '00000', '01110', '10001', '11111', '10000', '01111'],
        'f' => ['00110', '01001', '01000', '11100', '01000', '01000', '01000'],
        'g' => ['00000', '01111', '10001', '01111', '00001', '10001', '01110'],
        'h' => ['10000', '10000', '10110', '11001', '10001', '10001', '10001'],
        'j' => ['00100', '00000', '01100', '00100', '00100', '10100', '01000'],
        'k' => ['10000', '10000', '10010', '10100', '11000', '10100', '10010'],
        'm' => ['00000', '00000', '11010', '10101', '10101', '10101', '10101'],
        'n' => ['00000', '00000', '10110', '11001', '10001', '10001', '10001'],
        'p' => ['00000', '11110', '10001', '11110', '10000', '10000', '10000'],
        'q' => ['00000', '01111', '10001', '01111', '00001', '00001', '00001'],
        'r' => ['00000', '00000', '10110', '11001', '10000', '10000', '10000'],
        't' => ['01000', '01000', '11100', '01000', '01000', '01001', '00110'],
        'u' => ['00000', '00000', '10001', '10001', '10001', '10011', '01101'],
        'v' => ['00000', '00000', '10001', '10001', '10001', '01010', '00100'],
        'w' => ['00000', '00000', '10001', '10001', '10101', '10101', '01010'],
        'x' => ['00000', '00000', '10001', '01010', '00100', '01010', '10001'],
        'y' => ['00000', '10001', '10001', '01111', '00001', '10001', '01110'],
        '0' => [
            '01110',
            '10001',
            '10011',
            '10101',
            '11001',
            '10001',
            '01110',
        ],
        '1' => [
            '00100',
            '01100',
            '00100',
            '00100',
            '00100',
            '00100',
            '01110',
        ],
        '2' => [
            '01110',
            '10001',
            '00001',
            '00010',
            '00100',
            '01000',
            '11111',
        ],
        '3' => [
            '11110',
            '00001',
            '00001',
            '01110',
            '00001',
            '00001',
            '11110',
        ],
        '4' => [
            '00010',
            '00110',
            '01010',
            '10010',
            '11111',
            '00010',
            '00010',
        ],
        '5' => [
            '11111',
            '10000',
            '10000',
            '11110',
            '00001',
            '00001',
            '11110',
        ],
        '6' => [
            '00110',
            '01000',
            '10000',
            '11110',
            '10001',
            '10001',
            '01110',
        ],
        '7' => [
            '11111',
            '00001',
            '00010',
            '00100',
            '01000',
            '01000',
            '01000',
        ],
        '8' => [
            '01110',
            '10001',
            '10001',
            '01110',
            '10001',
            '10001',
            '01110',
        ],
        '9' => [
            '01110',
            '10001',
            '10001',
            '01111',
            '00001',
            '00010',
            '01100',
        ],
        'A' => [
            '01110',
            '10001',
            '10001',
            '11111',
            '10001',
            '10001',
            '10001',
        ],
        'C' => [
            '01110',
            '10001',
            '10000',
            '10000',
            '10000',
            '10001',
            '01110',
        ],
        'D' => [
            '11100',
            '10010',
            '10001',
            '10001',
            '10001',
            '10010',
            '11100',
        ],
        'E' => [
            '11111',
            '10000',
            '10000',
            '11110',
            '10000',
            '10000',
            '11111',
        ],
        'F' => [
            '11111',
            '10000',
            '10000',
            '11110',
            '10000',
            '10000',
            '10000',
        ],
        'G' => [
            '01110',
            '10001',
            '10000',
            '10111',
            '10001',
            '10001',
            '01111',
        ],
        'H' => [
            '10001',
            '10001',
            '10001',
            '11111',
            '10001',
            '10001',
            '10001',
        ],
        'J' => [
            '00111',
            '00010',
            '00010',
            '00010',
            '00010',
            '10010',
            '01100',
        ],
        'K' => [
            '10001',
            '10010',
            '10100',
            '11000',
            '10100',
            '10010',
            '10001',
        ],
        'M' => [
            '10001',
            '11011',
            '10101',
            '10101',
            '10001',
            '10001',
            '10001',
        ],
        'N' => [
            '10001',
            '11001',
            '10101',
            '10011',
            '10001',
            '10001',
            '10001',
        ],
        'P' => [
            '11110',
            '10001',
            '10001',
            '11110',
            '10000',
            '10000',
            '10000',
        ],
        'Q' => [
            '01110',
            '10001',
            '10001',
            '10001',
            '10101',
            '10010',
            '01101',
        ],
        'R' => [
            '11110',
            '10001',
            '10001',
            '11110',
            '10100',
            '10010',
            '10001',
        ],
        'T' => [
            '11111',
            '00100',
            '00100',
            '00100',
            '00100',
            '00100',
            '00100',
        ],
        'U' => [
            '10001',
            '10001',
            '10001',
            '10001',
            '10001',
            '10001',
            '01110',
        ],
        'V' => [
            '10001',
            '10001',
            '10001',
            '10001',
            '10001',
            '01010',
            '00100',
        ],
        'W' => [
            '10001',
            '10001',
            '10001',
            '10101',
            '10101',
            '11011',
            '10001',
        ],
        'X' => [
            '10001',
            '10001',
            '01010',
            '00100',
            '01010',
            '10001',
            '10001',
        ],
        'Y' => [
            '10001',
            '10001',
            '01010',
            '00100',
            '00100',
            '00100',
            '00100',
        ],
        '+' => [
            '00000',
            '00100',
            '00100',
            '11111',
            '00100',
            '00100',
            '00000',
        ],
        '-' => [
            '00000',
            '00000',
            '00000',
            '11111',
            '00000',
            '00000',
            '00000',
        ],
        '=' => [
            '00000',
            '00000',
            '11111',
            '00000',
            '11111',
            '00000',
            '00000',
        ],
        '?' => [
            '01110',
            '10001',
            '00001',
            '00010',
            '00100',
            '00000',
            '00100',
        ],
    ];

    /**
     * Render a 4–6 character mixed-case code or arithmetic prompt as standalone SVG.
     *
     * @throws \InvalidArgumentException When the input is not permitted.
     */
    public static function pluginRender(string $code, bool $animated = true): string
    {
        $isCode = \preg_match('/\A[' . self::ALPHABET . ']{4,6}\z/i', $code) === 1;
        $isArithmetic = \preg_match('/\A[2-9][+\-][2-9]=\?\z/', $code) === 1;

        if (!$isCode && !$isArithmetic) {
            throw new \InvalidArgumentException(
                'CAPTCHA input must be 4–6 characters from ' . self::ALPHABET
                . ' or an arithmetic prompt such as 7+8=?.'
            );
        }

        $characters = \str_split($code);
        $count = \count($characters);
        $firstX = $count === 6
            ? self::ORIGIN_X
            : (self::WIDTH - (($count - 1) * self::PITCH + self::GLYPH_WIDTH * self::CELL)) / 2;

        $subpaths = [];
        foreach ($characters as $index => $character) {
            foreach (self::pluginGlyphSubpaths($character, $index, $firstX) as $subpath) {
                $subpaths[] = $subpath;
            }
        }
        self::pluginShuffle($subpaths);

        $filterId = 'f' . \dechex(random_int(0x100000, 0xFFFFFF));
        $filterScale = random_int(15, 22) / 10;
        $frequencies = \sprintf(
            '%.3F %.2F',
            random_int(16, 28) / 1000,
            random_int(78, 92) / 100
        );
        $filterSeed = random_int(0, 9999);
        $animatedNoise = $animated ? self::pluginAnimation('translate', '0 0;3 -1.5;0 0;-3 1.5;0 0', 60, 80) : '';
        $glyphFloat = $animated ? self::pluginAnimation('translate', '0 0;0.8 -2.2;0 0;-0.8 2.2;0 0', 38, 48) : '';
        $glyphSway = $animated ? self::pluginAnimation('rotate', '0 120 35;0.6 120 35;0 120 35;-0.6 120 35;0 120 35', 45, 55) : '';

        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . self::WIDTH
            . '" height="' . self::HEIGHT
            . '" viewBox="0 0 ' . self::WIDTH . ' ' . self::HEIGHT . '">'
            . '<defs><filter id="' . $filterId
            . '" x="-10%" y="-10%" width="120%" height="120%"'
            . ' color-interpolation-filters="sRGB">'
            . '<feTurbulence type="fractalNoise" baseFrequency="' . $frequencies
            . '" numOctaves="1" seed="' . $filterSeed . '" result="n"/>'
            . '<feDisplacementMap in="SourceGraphic" in2="n" scale="' . $filterScale
            . '" xChannelSelector="R" yChannelSelector="G"/>'
            . '</filter></defs>'
            . '<rect width="' . self::WIDTH . '" height="' . self::HEIGHT . '" fill="#fdfdfb"/>'
            . '<path d="' . self::pluginNoisePath(random_int(3, 4)) . '" fill="none"'
            . ' stroke="#d6dde3" stroke-width="1.1" stroke-linecap="round"'
            . ' stroke-linejoin="round" opacity="0.85"/>'
            . '<g>' . $glyphFloat . '<g>' . $glyphSway
            . '<path d="' . \implode('', $subpaths) . '" fill="#1b2430"'
            . ' filter="url(#' . $filterId . ')"/></g></g>'
            . '<g fill="none" stroke="#c4ced7" stroke-width="1.05" stroke-linecap="round"'
            . ' opacity="0.6">' . $animatedNoise
            . '<path d="' . self::pluginNoisePath(2) . '"/></g>'
            . '</svg>';
    }

    /**
     * Smooth bounded motion for glyphs and interference, with no flashing.
     */
    private static function pluginAnimation(string $type, string $values, int $minimum, int $maximum): string
    {
        $duration = \sprintf('%.1F', random_int($minimum, $maximum) / 10);
        $spline = '0.45 0 0.55 1';

        return '<animateTransform attributeName="transform" type="' . $type . '"'
            . ' values="' . $values . '" dur="' . $duration . 's"'
            . ' repeatCount="indefinite" calcMode="spline"'
            . ' keyTimes="0;0.25;0.5;0.75;1"'
            . ' keySplines="' . $spline . ';' . $spline . ';' . $spline . ';' . $spline . '"/>';
    }

    /**
     * Build shuffled-ready filled subpaths for one character.
     *
     * @return list<string>
     */
    private static function pluginGlyphSubpaths(string $character, int $index, float $firstX): array
    {
        $glyph = self::GLYPHS[$character];
        $angle = \deg2rad(random_int(-55, 55) / 10);
        $cos = \cos($angle);
        $sin = \sin($angle);
        $scaleX = random_int(94, 106) / 100;
        $scaleY = random_int(94, 106) / 100;
        $shearX = random_int(-8, 8) / 100;
        $shearY = random_int(-8, 8) / 100;
        $baseX = $firstX + $index * self::PITCH + random_int(-6, 6) / 10;
        $baseY = 12.5 + random_int(-12, 12) / 10;

        $subpaths = [];
        foreach ($glyph as $row => $mask) {
            $column = 0;
            while ($column < self::GLYPH_WIDTH) {
                if ($mask[$column] !== '1') {
                    $column++;
                    continue;
                }

                $start = $column;
                while ($column < self::GLYPH_WIDTH && $mask[$column] === '1') {
                    $column++;
                }

                $x1 = $start - 0.04;
                $x2 = $column + 0.04;
                $y1 = $row - 0.04;
                $y2 = $row + 1 + 0.04;

                $corners = [
                    [$x1, $y1],
                    [$x2, $y1],
                    [$x2, $y2],
                    [$x1, $y2],
                ];
                $points = [];
                foreach ($corners as $corner) {
                    $dx = $corner[0] - self::GLYPH_CENTER_X;
                    $dy = $corner[1] - self::GLYPH_CENTER_Y;
                    $tx = $cos * $scaleX * $dx - $sin * $scaleY * $dy + $shearX * $dy;
                    $ty = $sin * $scaleX * $dx + $cos * $scaleY * $dy + $shearY * $dx;

                    $tx += random_int(-45, 45) / 1000;
                    $ty += random_int(-45, 45) / 1000;

                    $points[] = [
                        $baseX + (self::GLYPH_CENTER_X + $tx) * self::CELL,
                        $baseY + (self::GLYPH_CENTER_Y + $ty) * self::CELL,
                    ];
                }

                $subpaths[] = self::pluginPolygon($points);
            }
        }

        return $subpaths;
    }

    /**
     * Create light, harmless background or foreground lines.
     */
    private static function pluginNoisePath(int $lineCount): string
    {
        $segments = [];

        for ($line = 0; $line < $lineCount; $line++) {
            $x = random_int(6, 234);
            $y = random_int(8, 62);
            $segment = 'M' . $x . ' ' . $y;
            $bends = random_int(2, 4);

            for ($bend = 0; $bend < $bends; $bend++) {
                $x = \max(3, \min(237, $x + random_int(-30, 30)));
                $y = \max(3, \min(67, $y + random_int(-13, 13)));
                $segment .= ' L' . $x . ' ' . $y;
            }

            $segments[] = $segment;
        }

        return \implode('', $segments);
    }

    /**
     * @param list<array{0: float, 1: float}> $points
     */
    private static function pluginPolygon(array $points): string
    {
        $data = '';
        foreach ($points as $index => $point) {
            $data .= ($index === 0 ? 'M' : ' L')
                . self::pluginFormat($point[0]) . ' ' . self::pluginFormat($point[1]);
        }

        return $data . ' Z';
    }

    private static function pluginFormat(float $value): string
    {
        $formatted = \sprintf('%.2F', $value);
        $formatted = \rtrim(\rtrim($formatted, '0'), '.');

        return $formatted === '-0' ? '0' : $formatted;
    }

    /**
     * Fisher-Yates shuffle driven by the cryptographic RNG.
     *
     * @param list<string> $items
     */
    private static function pluginShuffle(array &$items): void
    {
        for ($i = \count($items) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            $swap = $items[$i];
            $items[$i] = $items[$j];
            $items[$j] = $swap;
        }
    }
}
