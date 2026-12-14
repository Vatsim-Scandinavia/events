<?php

namespace App\Services\Auth;

/**
 * Where to land after signing in, given as `?return=`. Only a path on this site is accepted, so a
 * crafted link can't send people elsewhere.
 */
class ReturnPath
{
    /**
     * The path, or null when it isn't a path on this site. Control characters are refused
     * outright, as browsers strip some of them from URLs.
     */
    public static function from(mixed $path): ?string
    {
        if (! is_string($path)) {
            return null;
        }

        if (! str_starts_with($path, '/')) {
            return null;
        }

        if (str_starts_with($path, '//')) {
            return null;
        }

        if (str_contains($path, '\\')) {
            return null;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $path)) {
            return null;
        }

        return $path;
    }

    /**
     * Remember a valid path as the intended URL, for after signing in.
     */
    public static function remember(mixed $path): void
    {
        $path = self::from($path);

        if ($path !== null) {
            redirect()->setIntendedUrl(url($path));
        }
    }
}
