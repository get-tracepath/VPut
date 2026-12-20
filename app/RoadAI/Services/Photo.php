<?php

namespace App\RoadAI\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Photo
{
    const RULE = 'bail|nullable|file|max:3072|mimetypes:image/jpeg,image/png,image/webp|dimensions:max_width=4096,max_height=4096';

    public static function store(UploadedFile $file, string $field): string
    {
        try {
            $path = self::reencode($file, $field === 'picture');
            if ($path) {
                return $path;
            }
        } catch (\Throwable $e) {
            logger()->warning('RoadAI photo', ['type' => $e::class]);
        }
        throw ValidationException::withMessages([$field => 'Не удалось сохранить фото. Проверьте доступ к хранилищу.']);
    }

    /** Decode and resample user avatars; never retain original metadata or EXIF. */
    private static function reencode(UploadedFile $file, bool $avatar): string
    {
        $source = imagecreatefromstring(file_get_contents($file->getRealPath()));
        if (! $source) {
            throw new \RuntimeException('Invalid image');
        }
        $scale = min(1, ($avatar ? 1024 : 2048) / max(imagesx($source), imagesy($source)));
        $width = max(1, (int) round(imagesx($source) * $scale));
        $height = max(1, (int) round(imagesy($source) * $scale));
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        $temporary = tmpfile();
        if (! $temporary) {
            throw new \RuntimeException('Temporary file unavailable');
        }
        try {
            if (! imagepng($image, $temporary, 6) || ! rewind($temporary)) {
                throw new \RuntimeException('Image encoding failed');
            }
            $path = ($avatar ? 'road-avatars/' : 'road-cars/sanitized/').Str::uuid().'.png';
            if (! Storage::disk('local')->put($path, $temporary)) {
                throw new \RuntimeException('Image storage failed');
            }

            return $path;
        } finally {
            fclose($temporary);
        }
    }
}
