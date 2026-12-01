<?php

namespace Concrete\Package\MillbrookLinks;

class Contrast
{
    public static function parseHex(string $hex): ?array
    {
        $hex = trim($hex);
        if (!preg_match('/^#?[0-9A-Fa-f]{6}$/', $hex)) {
            return null;
        }

        $hex = ltrim($hex, '#');

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }

    public static function normalizeHex(string $hex): ?string
    {
        $rgb = self::parseHex($hex);
        if ($rgb === null) {
            return null;
        }

        return sprintf('#%02X%02X%02X', $rgb[0], $rgb[1], $rgb[2]);
    }

    public static function relativeLuminance(array $rgb): float
    {
        $channels = array_map(static function ($value) {
            $channel = $value / 255;

            return $channel <= 0.03928
                ? $channel / 12.92
                : (($channel + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return (0.2126 * $channels[0]) + (0.7152 * $channels[1]) + (0.0722 * $channels[2]);
    }

    public static function ratio(string $foreground, string $background): ?float
    {
        $fg = self::parseHex($foreground);
        $bg = self::parseHex($background);
        if ($fg === null || $bg === null) {
            return null;
        }

        $l1 = self::relativeLuminance($fg);
        $l2 = self::relativeLuminance($bg);
        $lighter = max($l1, $l2);
        $darker = min($l1, $l2);

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /**
     * @return array{ok:bool,warn:bool,ratio:?float,message:string}
     */
    public static function evaluate(string $foreground, string $background): array
    {
        $ratio = self::ratio($foreground, $background);
        if ($ratio === null) {
            return [
                'ok' => false,
                'warn' => false,
                'ratio' => null,
                'message' => 'Please choose two colours for the QR code.',
            ];
        }

        if ($ratio < 3.0) {
            return [
                'ok' => false,
                'warn' => false,
                'ratio' => $ratio,
                'message' => 'These colours are too similar. Pick a darker pattern colour or a lighter background so phones can read the code.',
            ];
        }

        if ($ratio < 4.5) {
            return [
                'ok' => true,
                'warn' => true,
                'ratio' => $ratio,
                'message' => 'These colours should work, but stronger contrast (like dark on white) is more reliable in print.',
            ];
        }

        return [
            'ok' => true,
            'warn' => false,
            'ratio' => $ratio,
            'message' => 'These colours look clear and easy to scan.',
        ];
    }
}
