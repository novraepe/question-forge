<?php

namespace App\Actions;

class PrivateStorage
{
    public static function diskName(mixed $name): ?string
    {
        if (! is_string($name) || $name === '' || $name === 'public') {
            return null;
        }

        $disk = config('filesystems.disks.'.$name);
        if (! is_array($disk) || ($disk['visibility'] ?? null) === 'public') {
            return null;
        }

        if (($disk['driver'] ?? null) === 'local' && is_string($disk['root'] ?? null)) {
            $root = self::directory($disk['root']);

            foreach ([public_path(), storage_path('app/public')] as $public) {
                if (str_starts_with($root, self::directory($public))) {
                    return null;
                }
            }
        }

        return $name;
    }

    private static function directory(string $path): string
    {
        return rtrim(str_replace('\\', '/', realpath($path) ?: $path), '/').'/';
    }
}
