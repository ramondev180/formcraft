<?php

namespace Formcraft\Concerns;

/**
 * Filesystem helpers for creating and recursively removing directories.
 * Used by FileManager; every method here can also be called statically
 * (e.g. FileManager::removeDirectory($path)) via FileManager::__callStatic().
 */
trait ManagesDirectories
{
    /**
     * Create a directory if it doesn't already exist.
     *
     * @param string|null $location Defaults to $this->path.
     */
    public function makeDirectory(?string $location = null): bool
    {
        $location = $location ?: $this->path;

        if (file_exists($location)) {
            return true;
        }

        return mkdir($location, 0755, true);
    }

    /**
     * Recursively delete a directory and everything inside it.
     *
     * @param string|null $location Defaults to $this->path.
     */
    public function removeDirectory(?string $location = null): void
    {
        $location = $location ?: $this->path;

        if (!is_dir($location)) {
            throw new \InvalidArgumentException("{$location} must be a directory");
        }

        if (!str_ends_with($location, '/')) {
            $location .= '/';
        }

        foreach (glob($location . '*', GLOB_MARK) as $file) {
            is_dir($file) ? static::removeDirectory($file) : unlink($file);
        }

        rmdir($location);
    }
}
