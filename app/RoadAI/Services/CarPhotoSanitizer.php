<?php

namespace App\RoadAI\Services;

use App\Models\Car;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class CarPhotoSanitizer
{
    public static function pending()
    {
        return Car::whereNotNull('image_path')->where('image_path', 'not like', 'road-cars/sanitized/%');
    }

    public static function sanitize(Car $car): bool
    {
        $old = $car->image_path;
        $disk = Storage::disk('local');
        // Only files in the application-owned directory can be migrated.
        if (! is_string($old) || ! str_starts_with($old, 'road-cars/') || str_contains($old, '..') || ! $disk->exists($old)) {
            return false;
        }
        $root = realpath($disk->path('road-cars'));
        $path = realpath($disk->path($old));
        if (! $root || ! $path || ! str_starts_with($path, $root.DIRECTORY_SEPARATOR) || ! is_file($path) || is_link($disk->path($old)) || filesize($path) > 3072 * 1024) {
            return false;
        }
        $file = new UploadedFile($path, basename($path), null, null, true);
        if (validator(['image' => $file], ['image' => Photo::RULE])->fails()) {
            return false;
        }
        $new = Photo::store($file, 'image');
        try {
            $saved = DB::transaction(function () use ($car, $old, $new) {
                $current = Car::lockForUpdate()->find($car->id);
                if (! $current || $current->image_path !== $old) {
                    return false;
                }
                $current->image_path = $new;
                $current->saveOrFail();

                return true;
            });
        } catch (\Throwable $e) {
            $disk->delete($new);
            throw $e;
        }
        if (! $saved) {
            $disk->delete($new);
            return false;
        }
        if (! Car::where('image_path', $old)->exists()) {
            $disk->delete($old);
        }

        return true;
    }
}
