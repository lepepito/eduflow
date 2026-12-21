<?php

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode as Generator;
use chillerlan\QRCode\QROptions;

/** QR code en SVG : net à toutes les tailles, sans extension image de PHP. */
final class QrCode
{
    /** URI `data:` à placer dans une balise img, à l'écran comme dans un PDF. */
    public static function dataUri(string $text): string
    {
        return (new Generator(new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => true,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => false,
            'connectPaths' => true,
        ])))->render($text);
    }
}
