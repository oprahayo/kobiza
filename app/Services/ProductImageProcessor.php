<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ProductImageProcessor
{
    public function store(UploadedFile $file, int $businessId): string
    {
        $source = imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if (! $source) {
            throw new RuntimeException('The uploaded product image could not be processed.');
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = min(1, 1600 / max($sourceWidth, $sourceHeight));
        $targetWidth = max(1, (int) round($sourceWidth * $scale));
        $targetHeight = max(1, (int) round($sourceHeight * $scale));
        $target = imagecreatetruecolor($targetWidth, $targetHeight);

        imagealphablending($target, false);
        imagesavealpha($target, true);
        $transparent = imagecolorallocatealpha($target, 255, 255, 255, 127);
        imagefilledrectangle($target, 0, 0, $targetWidth, $targetHeight, $transparent);
        imagecopyresampled(
            $target,
            $source,
            0,
            0,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $sourceWidth,
            $sourceHeight,
        );

        ob_start();
        $extension = function_exists('imagewebp') ? 'webp' : 'jpg';

        if ($extension === 'webp') {
            imagewebp($target, null, 82);
        } else {
            imagejpeg($target, null, 84);
        }

        $contents = ob_get_clean();
        imagedestroy($source);
        imagedestroy($target);

        if (! $contents) {
            throw new RuntimeException('The product image could not be compressed.');
        }

        $path = "businesses/{$businessId}/products/".Str::uuid().'.'.$extension;
        Storage::disk('public')->put($path, $contents);

        return $path;
    }
}
