<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Customer documents live on the private disk so they never get a public URL.
 * Files stored on the public disk by older versions can still be read and purged.
 */
class PrintStorage
{
    public const DISK = 'local';

    private const LEGACY_DISK = 'public';

    public static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    /** Absolute path of a stored file, or null when it no longer exists. */
    public static function path(?string $relativePath): ?string
    {
        $disk = self::diskHolding($relativePath);

        return $disk ? Storage::disk($disk)->path($relativePath) : null;
    }

    public static function exists(?string $relativePath): bool
    {
        return self::diskHolding($relativePath) !== null;
    }

    public static function delete(?string $relativePath): void
    {
        while ($disk = self::diskHolding($relativePath)) {
            if (!Storage::disk($disk)->delete($relativePath)) {
                return;
            }
        }
    }

    /** Move a file to a new relative path on the private disk. */
    public static function move(string $from, string $to): bool
    {
        $disk = self::diskHolding($from);
        if (!$disk) {
            return false;
        }

        if ($disk === self::DISK) {
            return self::disk()->move($from, $to);
        }

        $stream = Storage::disk($disk)->readStream($from);
        $stored = $stream && self::disk()->writeStream($to, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
        if ($stored) {
            Storage::disk($disk)->delete($from);
        }

        return (bool) $stored;
    }

    /** Delete files in a directory last modified before the given timestamp. */
    public static function purgeOlderThan(string $directory, int $timestamp): int
    {
        $count = 0;
        foreach ([self::DISK, self::LEGACY_DISK] as $name) {
            $disk = Storage::disk($name);
            foreach ($disk->files($directory) as $file) {
                if (basename($file) !== '.gitignore' && $disk->lastModified($file) < $timestamp && $disk->delete($file)) {
                    $count++;
                }
            }
        }

        return $count;
    }

    private static function diskHolding(?string $relativePath): ?string
    {
        if (!$relativePath || str_contains($relativePath, '..')) {
            return null;
        }

        foreach ([self::DISK, self::LEGACY_DISK] as $name) {
            if (Storage::disk($name)->exists($relativePath)) {
                return $name;
            }
        }

        return null;
    }
}
