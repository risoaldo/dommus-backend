<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;

/**
 * Recodifica as fotos em JPEG: remove o EXIF (inclusive GPS) e corrige a orientação (seção 9).
 */
class ImageStorage
{
    private const QUALITY = 85;

    private const PROPERTY_MAX_SIZE = 1920;

    private const AVATAR_MAX_SIZE = 512;

    public function __construct(private ImageManager $manager) {}

    public function storePropertyImage(int $propertyId, UploadedFile $file): string
    {
        return $this->store($file, "properties/{$propertyId}/".Str::uuid().'.jpg', self::PROPERTY_MAX_SIZE);
    }

    public function storeAvatar(int $userId, UploadedFile $file): string
    {
        return $this->store($file, "avatars/{$userId}-".Str::random(12).'.jpg', self::AVATAR_MAX_SIZE);
    }

    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '' && ! Str::startsWith($path, ['http://', 'https://'])) {
            Storage::disk('public')->delete($path);
        }
    }

    private function store(UploadedFile $file, string $path, int $maxSize): string
    {
        $encoded = $this->manager->read($file->getRealPath())
            ->scaleDown($maxSize, $maxSize)
            ->toJpeg(self::QUALITY);

        Storage::disk('public')->put($path, (string) $encoded);

        return $path;
    }
}
