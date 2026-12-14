<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores uploaded event banners on the public disk. Every banner is converted to
 * WebP, whatever it was uploaded as, and scaled down when it is wider than needed.
 */
class EventBanners
{
    private const string Disk = 'public';

    private const int MaxWidth = 2400;

    private const int Quality = 82;

    /**
     * 25 megapixels is a 6000×4000 photo, roughly 100 MB once decoded.
     */
    private const int MaxPixels = 25_000_000;

    /**
     * Convert and store an upload, returning its path on the public disk.
     *
     * @throws ValidationException when the file can't be read as an image or is too large to decode
     */
    public function store(UploadedFile $file): string
    {
        $image = GdImages::read(
            $file,
            self::MaxPixels,
            'banner',
            'That image is too large. Use one under 25 megapixels, like 6000×4000.',
            'That image couldn’t be read. Try saving it as a JPG or PNG.',
        );

        $path = 'banners/'.Str::uuid().'.webp';
        Storage::disk(self::Disk)->put($path, GdImages::encode($this->scaled($image), 'webp', self::Quality));

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(self::Disk)->delete($path);
        }
    }

    public function url(?string $path): ?string
    {
        return $path !== null ? Storage::disk(self::Disk)->url($path) : null;
    }

    private function scaled(GdImage $image): GdImage
    {
        if (imagesx($image) <= self::MaxWidth) {
            return $image;
        }

        return imagescale($image, self::MaxWidth, -1, IMG_BICUBIC) ?: $image;
    }
}
