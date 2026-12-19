<?php

namespace App\RoadAI\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class Photo
{
    const RULE = 'bail|nullable|file|max:3072|mimetypes:image/jpeg,image/png,image/webp|dimensions:max_width=4096,max_height=4096';

    public static function store(UploadedFile $file, string $field): string
    {
        try {
            $path = $file->store($field === 'picture' ? 'road-avatars' : 'road-cars', 'local');
            if ($path) {
                return $path;
            }
        } catch (\Throwable $e) {
            logger()->warning('RoadAI photo', ['type' => $e::class]);
        }
        throw ValidationException::withMessages([$field => 'Не удалось сохранить фото. Проверьте доступ к хранилищу.']);
    }
}
