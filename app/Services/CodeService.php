<?php

namespace App\Services;

use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use Picqer\Barcode\BarcodeGenerator;
use Picqer\Barcode\BarcodeGeneratorSVG;

class CodeService
{
    public function qrSvg(string $url, int $size = 360): string
    {
        return (new SvgWriter)->write($this->qr($url, $size))->getString();
    }

    public function qrPng(string $url, int $size = 360): string
    {
        return (new PngWriter)->write($this->qr($url, $size))->getString();
    }

    public function qrDataUri(string $url, int $size = 240): string
    {
        return (new PngWriter)->write($this->qr($url, $size))->getDataUri();
    }

    public function barcodeSvg(string $value, string $type = 'code128'): string
    {
        if ($type === 'qrcode') {
            return $this->qrSvg($value, 240);
        }

        return (new BarcodeGeneratorSVG)->getBarcode($value, $this->barcodeType($type), 2, 64, '#040B26');
    }

    private function qr(string $url, int $size): QrCode
    {
        return new QrCode(
            data: $url,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: 12,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            foregroundColor: new Color(4, 11, 38),
            backgroundColor: new Color(255, 255, 255),
        );
    }

    private function barcodeType(string $type): string
    {
        return match ($type) {
            'ean13' => BarcodeGenerator::TYPE_EAN_13,
            'ean8' => BarcodeGenerator::TYPE_EAN_8,
            'upca' => BarcodeGenerator::TYPE_UPC_A,
            'upce' => BarcodeGenerator::TYPE_UPC_E,
            default => BarcodeGenerator::TYPE_CODE_128,
        };
    }
}
