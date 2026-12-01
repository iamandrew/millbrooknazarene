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
        $contrast = Contrast::evaluate($foreground, $background);
        if (!$contrast['ok']) {
            throw new RuntimeException($contrast['message']);
        }

        $fg = Contrast::parseHex($foreground);
        $bg = Contrast::parseHex($background);
        if ($fg === null || $bg === null) {
            throw new RuntimeException('Invalid QR colours.');
        }

        $moduleValues = [];
        foreach ([
            QRMatrix::M_DATA_DARK,
            QRMatrix::M_FINDER_DARK,
            QRMatrix::M_ALIGNMENT_DARK,
            QRMatrix::M_TIMING_DARK,
            QRMatrix::M_FORMAT_DARK,
            QRMatrix::M_VERSION_DARK,
            QRMatrix::M_DARKMODULE,
            QRMatrix::M_FINDER_DOT,
            QRMatrix::M_SEPARATOR_DARK,
        ] as $type) {
            $moduleValues[$type] = $fg;
        }
        foreach ([
            QRMatrix::M_DATA,
            QRMatrix::M_FINDER,
            QRMatrix::M_ALIGNMENT,
            QRMatrix::M_TIMING,
            QRMatrix::M_FORMAT,
            QRMatrix::M_VERSION,
            QRMatrix::M_SEPARATOR,
            QRMatrix::M_QUIETZONE,
            QRMatrix::M_LOGO,
        ] as $type) {
            $moduleValues[$type] = $bg;
        }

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
            'moduleValues' => $moduleValues,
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
     * @param resource|\GdImage $image
     */
    private function overlayLogo($image, array $foregroundRgb, array $backgroundRgb): void
    {
        $logoPath = dirname(__DIR__) . '/images/logo-wheel.png';
        if (!is_file($logoPath)) {
            return;
        }

        $logo = @imagecreatefrompng($logoPath);
        if (!$logo) {
            return;
        }

        $qrSize = imagesx($image);
        $padSize = (int) max(1, round($qrSize * 0.24));
        $logoSize = (int) max(1, round($qrSize * 0.18));
        $padX = (int) (($qrSize - $padSize) / 2);
        $logoX = (int) (($qrSize - $logoSize) / 2);

        $padColor = imagecolorallocate($image, $backgroundRgb[0], $backgroundRgb[1], $backgroundRgb[2]);
        imagefilledrectangle($image, $padX, $padX, $padX + $padSize - 1, $padX + $padSize - 1, $padColor);

        $mark = imagecreatetruecolor($logoSize, $logoSize);
        $bg = imagecolorallocate($mark, $backgroundRgb[0], $backgroundRgb[1], $backgroundRgb[2]);
        imagefilledrectangle($mark, 0, 0, $logoSize, $logoSize, $bg);
        imagecopyresampled($mark, $logo, 0, 0, 0, 0, $logoSize, $logoSize, imagesx($logo), imagesy($logo));

        // Source asset is white-on-black; paint bright pixels in the QR foreground colour.
        $fg = imagecolorallocate($mark, $foregroundRgb[0], $foregroundRgb[1], $foregroundRgb[2]);
        for ($y = 0; $y < $logoSize; $y++) {
            for ($x = 0; $x < $logoSize; $x++) {
                $rgba = imagecolorat($mark, $x, $y);
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;
                $luma = (0.2126 * $r) + (0.7152 * $g) + (0.0722 * $b);
                if ($luma >= 140) {
                    imagesetpixel($mark, $x, $y, $fg);
                } else {
                    imagesetpixel($mark, $x, $y, $bg);
                }
            }
        }

        imagecopy($image, $mark, $logoX, $logoX, 0, 0, $logoSize, $logoSize);
        imagedestroy($mark);
        imagedestroy($logo);
    }
}
