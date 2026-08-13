<?php

namespace Formcraft\Concerns;

use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * Image-specific upload behaviour: detecting image files, resizing on
 * upload, and generating an optional thumbnail alongside the original.
 * Used by FileManager.
 */
trait HandlesImages
{
    /**
     * Supported image extensions, optionally including uppercase variants.
     */
    public static function getImageExtensions(bool $lowerUpper = true): array
    {
        $extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];

        if ($lowerUpper) {
            $extensions = array_merge($extensions, array_map('strtoupper', $extensions));
        }

        return $extensions;
    }

    /**
     * Whether a given original file extension belongs to a supported image type.
     */
    protected function extensionIsImage(string $extension): bool
    {
        return in_array($extension, static::getImageExtensions(), true);
    }

    /**
     * Resize and save the uploaded image, plus its thumbnail (into
     * $thumbDirectory) if one was requested. Old-file/old-thumbnail
     * removal already happened in FileManager::upload() before this runs.
     */
    protected function uploadImage(string $thumbDirectory): void
    {
        $manager = new ImageManager(new Driver);
        $image = $manager->read($this->file);

        if ($this->size) {
            [$width, $height] = explode('x', strtolower($this->size));
            $image->resize($width, $height);
        }

        $image->save($this->path . '/' . $this->filename);

        if ($this->thumb) {
            [$thumbWidth, $thumbHeight] = explode('x', strtolower($this->thumb));

            $thumbnail = $manager->read($this->file);
            $thumbnail->resize($thumbWidth, $thumbHeight);
            $thumbnail->save($thumbDirectory . '/' . $this->thumbFilename);
        }
    }
}
