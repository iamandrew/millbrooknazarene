<?php

namespace Concrete\Package\MillbrookLinks;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Data\QRMatrix;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use RuntimeException;

class QrGenerator
{
    public function __construct()
    {
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
    }

    /**
     * @return string PNG binary
     */
    public function png(string $url, string $foreground, string $background, bool $includeLogo, int $scale = 12): string
    {
        [$fg, $bg] = $this->validatedColours($foreground, $background);

        $options = new QROptions([
            'eccLevel' => EccLevel::H,
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'scale' => $scale,
            'imageBase64' => false,
            'outputBase64' => false,
            'imageTransparent' => false,
            'bgColor' => $bg,
            'addQuietzone' => true,
            'quietzoneSize' => 4,
            'addLogoSpace' => $includeLogo,
            'logoSpaceWidth' => $includeLogo ? 13 : null,
            'moduleValues' => $this->moduleValues($fg, $bg, false),
            'returnResource' => true,
        ]);

        $qr = new QRCode($options);
        $image = $qr->render($url);
        if (!$image) {
            throw new RuntimeException('Unable to generate QR image.');
        }

        if ($includeLogo) {
            $this->overlayLogo($image, $fg, $bg);
        }

        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);

        if ($png === false || $png === '') {
            throw new RuntimeException('Unable to encode QR PNG.');
        }

        return $png;
    }

    /**
     * @return string SVG markup
     */
    public function svg(string $url, string $foreground, string $background, bool $includeLogo): string
    {
        [$fg, $bg] = $this->validatedColours($foreground, $background);
        $fgHex = sprintf('#%02X%02X%02X', $fg[0], $fg[1], $fg[2]);
        $bgHex = sprintf('#%02X%02X%02X', $bg[0], $bg[1], $bg[2]);

        $options = new QROptions([
            'eccLevel' => EccLevel::H,
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => false,
            'svgAddXmlHeader' => true,
            'addQuietzone' => true,
            'quietzoneSize' => 4,
            'addLogoSpace' => $includeLogo,
            'logoSpaceWidth' => $includeLogo ? 13 : null,
            'moduleValues' => $this->moduleValues($fgHex, $bgHex, true),
            'svgDefs' => sprintf(
                '<style>rect{shape-rendering:crispEdges}</style><rect id="bg" width="100%%" height="100%%" fill="%s"/>',
                $bgHex
            ),
        ]);

        $svg = (new QRCode($options))->render($url);
        if (!is_string($svg) || $svg === '') {
            throw new RuntimeException('Unable to generate QR SVG.');
        }

        // Ensure a solid background rect exists for print/edit apps.
        if (strpos($svg, 'id="bg"') === false && preg_match('/<svg[^>]*>/', $svg, $match, PREG_OFFSET_CAPTURE)) {
            $insertAt = $match[0][1] + strlen($match[0][0]);
            $svg = substr($svg, 0, $insertAt)
                . sprintf('<rect width="100%%" height="100%%" fill="%s"/>', $bgHex)
                . substr($svg, $insertAt);
        }

        if ($includeLogo) {
            $svg = $this->injectLogoIntoSvg($svg, $fg, $bg);
        }

        return $svg;
    }

    /**
     * @return array{0:array{int,int,int},1:array{int,int,int}}
     */
    private function validatedColours(string $foreground, string $background): array
    {
        $contrast = Contrast::evaluate($foreground, $background);
        if (!$contrast['ok']) {
            throw new RuntimeException($contrast['message']);
        }

        $fg = Contrast::parseHex($foreground);
        $bg = Contrast::parseHex($background);
        if ($fg === null || $bg === null) {
            throw new RuntimeException('Invalid QR colours.');
        }

        return [$fg, $bg];
    }

    /**
     * @param array{int,int,int}|string $fg
     * @param array{int,int,int}|string $bg
     */
    private function moduleValues($fg, $bg, bool $forSvg): array
    {
        $darkTypes = [
            QRMatrix::M_DATA_DARK,
            QRMatrix::M_FINDER_DARK,
            QRMatrix::M_ALIGNMENT_DARK,
            QRMatrix::M_TIMING_DARK,
            QRMatrix::M_FORMAT_DARK,
            QRMatrix::M_VERSION_DARK,
            QRMatrix::M_DARKMODULE,
            QRMatrix::M_FINDER_DOT,
            QRMatrix::M_SEPARATOR_DARK,
        ];
        $lightTypes = [
            QRMatrix::M_DATA,
            QRMatrix::M_FINDER,
            QRMatrix::M_ALIGNMENT,
            QRMatrix::M_TIMING,
            QRMatrix::M_FORMAT,
            QRMatrix::M_VERSION,
            QRMatrix::M_SEPARATOR,
            QRMatrix::M_QUIETZONE,
            QRMatrix::M_LOGO,
        ];

        $moduleValues = [];
        foreach ($darkTypes as $type) {
            $moduleValues[$type] = $fg;
        }
        foreach ($lightTypes as $type) {
            $moduleValues[$type] = $bg;
        }

        return $moduleValues;
    }

    /**
     * @param resource|\GdImage $image
     * @param array{int,int,int} $foregroundRgb
     * @param array{int,int,int} $backgroundRgb
     */
    private function overlayLogo($image, array $foregroundRgb, array $backgroundRgb): void
    {
        $mark = $this->buildLogoMark(180, $foregroundRgb, $backgroundRgb);
        if (!$mark) {
            return;
        }

        $qrSize = imagesx($image);
        $padSize = (int) max(1, round($qrSize * 0.24));
        $logoSize = (int) max(1, round($qrSize * 0.18));
        $padX = (int) (($qrSize - $padSize) / 2);
        $logoX = (int) (($qrSize - $logoSize) / 2);

        $padColor = imagecolorallocate($image, $backgroundRgb[0], $backgroundRgb[1], $backgroundRgb[2]);
        imagefilledrectangle($image, $padX, $padX, $padX + $padSize - 1, $padX + $padSize - 1, $padColor);

        $scaled = imagecreatetruecolor($logoSize, $logoSize);
        imagecopyresampled($scaled, $mark, 0, 0, 0, 0, $logoSize, $logoSize, imagesx($mark), imagesy($mark));
        imagecopy($image, $scaled, $logoX, $logoX, 0, 0, $logoSize, $logoSize);
        imagedestroy($scaled);
        imagedestroy($mark);
    }

    /**
     * @param array{int,int,int} $foregroundRgb
     * @param array{int,int,int} $backgroundRgb
     */
    private function injectLogoIntoSvg(string $svg, array $foregroundRgb, array $backgroundRgb): string
    {
        if (!preg_match('/viewBox="0 0 ([0-9.]+) ([0-9.]+)"/', $svg, $match)) {
            return $svg;
        }

        $size = (float) $match[1];
        $padSize = $size * 0.24;
        $logoSize = $size * 0.18;
        $padX = ($size - $padSize) / 2;
        $logoX = ($size - $logoSize) / 2;
        $bgHex = sprintf('#%02X%02X%02X', $backgroundRgb[0], $backgroundRgb[1], $backgroundRgb[2]);

        $mark = $this->buildLogoMark(256, $foregroundRgb, $backgroundRgb);
        if (!$mark) {
            return $svg;
        }

        ob_start();
        imagepng($mark);
        $png = ob_get_clean();
        imagedestroy($mark);
        if ($png === false || $png === '') {
            return $svg;
        }

        $href = 'data:image/png;base64,' . base64_encode($png);
        $overlay = sprintf(
            '<rect x="%1$.3f" y="%1$.3f" width="%2$.3f" height="%2$.3f" fill="%3$s"/>'
            . '<image x="%4$.3f" y="%4$.3f" width="%5$.3f" height="%5$.3f" href="%6$s"/>',
            $padX,
            $padSize,
            $bgHex,
            $logoX,
            $logoSize,
            $href
        );

        return preg_replace('/<\/svg>\s*$/', $overlay . '</svg>', $svg, 1) ?: $svg;
    }

    /**
     * @param array{int,int,int} $foregroundRgb
     * @param array{int,int,int} $backgroundRgb
     * @return resource|\GdImage|null
     */
    private function buildLogoMark(int $size, array $foregroundRgb, array $backgroundRgb)
    {
        $logoPath = dirname(__DIR__) . '/images/logo-wheel.png';
        if (!is_file($logoPath)) {
            return null;
        }

        $logo = @imagecreatefrompng($logoPath);
        if (!$logo) {
            return null;
        }

        $mark = imagecreatetruecolor($size, $size);
        $bg = imagecolorallocate($mark, $backgroundRgb[0], $backgroundRgb[1], $backgroundRgb[2]);
        $fg = imagecolorallocate($mark, $foregroundRgb[0], $foregroundRgb[1], $foregroundRgb[2]);
        imagefilledrectangle($mark, 0, 0, $size, $size, $bg);
        imagecopyresampled($mark, $logo, 0, 0, 0, 0, $size, $size, imagesx($logo), imagesy($logo));

        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $rgba = imagecolorat($mark, $x, $y);
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;
                $luma = (0.2126 * $r) + (0.7152 * $g) + (0.0722 * $b);
                imagesetpixel($mark, $x, $y, $luma >= 140 ? $fg : $bg);
            }
        }

        imagedestroy($logo);

        return $mark;
    }
}
