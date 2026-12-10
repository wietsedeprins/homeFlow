<?php

namespace App\Domain\QrCodes;

use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** Renders a QR code as SVG (no image extension needed; sharp at any print size). */
final class QrCodeImage
{
    public static function svg(string $content, int $size = 320): string
    {
        $style = new RendererStyle($size, 2, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(15, 23, 42)));
        $writer = new Writer(new ImageRenderer($style, new SvgImageBackEnd));

        return $writer->writeString($content);
    }

    public static function dataUri(string $content, int $size = 320): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($content, $size));
    }
}
