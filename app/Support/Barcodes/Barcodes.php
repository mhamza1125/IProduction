<?php

namespace App\Support\Barcodes;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use InvalidArgumentException;
use Picqer\Barcode\BarcodeGeneratorSVG;
use Picqer\Barcode\Types\TypeCode128;

/**
 * Code 128 and QR codes as SVG (P14), generated locally (no service). Code 128
 * takes printable ASCII; QR any text.
 */
class Barcodes
{
    public const TYPES = ['code128' => 'Code 128', 'qr' => 'QR code'];

    public function svg(string $type, string $value, int $height = 40): string
    {
        return $type === 'qr' ? $this->qr($value, $height * 2) : $this->code128($value, $height);
    }

    public function code128(string $value, int $height = 40): string
    {
        if ($value === '' || preg_match('/[^\x20-\x7E]/', $value)) {
            throw new InvalidArgumentException('Code 128 takes printable characters only.');
        }

        return (new BarcodeGeneratorSVG)->getBarcode($value, BarcodeGeneratorSVG::TYPE_CODE_128, 2, $height);
    }

    /** Bars and spaces of the Code 128 symbol (for tests and checks): "1" bar module, "0" space module. */
    public function code128Modules(string $value): string
    {
        $out = '';
        foreach ((new TypeCode128)->getBarcode($value)->getBars() as $bar) {
            $out .= str_repeat($bar->isBar() ? '1' : '0', $bar->getWidth());
        }

        return $out;
    }

    public function qr(string $value, int $size = 120): string
    {
        if ($value === '') {
            throw new InvalidArgumentException('Nothing to encode.');
        }

        return (new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd)))->writeString($value);
    }

    /** As an <img> data URI (works on screen and in PDFs). */
    public function dataUri(string $type, string $value, int $height = 40): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($this->svg($type, $value, $height));
    }
}
