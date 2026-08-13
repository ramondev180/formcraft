<?php

namespace Formcraft;

use Formcraft\Concerns\HandlesImages;
use Formcraft\Concerns\ManagesDirectories;

/**
 * Uploads, resizes, and removes files, with automatic image detection and
 * optional thumbnail generation. Every instance method can also be called
 * statically, e.g. FileManager::removeFile($path).
 *
 * Typical usage:
 *   $manager = new FileManager($request->file('avatar'));
 *   $manager->path = 'uploads/avatars';
 *   $manager->size = '800x800';
 *   $manager->filename = 'profile';             // optional - forces this name (extension is added automatically)
 *   $manager->thumb = '150x150';
 *   $manager->thumbPath = 'uploads/thumbs';      // optional - defaults to $path
 *   $manager->thumbFilename = 'profile-thumb';   // optional - defaults to "thumb_" + the main filename
 *   $manager->old = $user->avatar;               // previous filename, removed before upload
 *   $manager->oldThumb = $user->avatar_thumb;     // previous thumbnail filename, removed before upload
 *   $manager->upload();
 *
 *   $newFilename = $manager->filename;
 *   $newThumbFilename = $manager->thumbFilename; // set only when $thumb was configured
 */
class FileManager
{
    use HandlesImages;
    use ManagesDirectories;

    /** The uploaded file instance (e.g. an Illuminate\Http\UploadedFile). */
    protected $file;

    /** Directory the file will be uploaded into. */
    public $path;

    /**
     * Filename to save the file as. Set it before upload() to force a
     * specific name (the original extension is appended automatically if
     * missing); leave it null/empty to get an auto-generated unique name.
     * After upload() this holds the actual filename that was saved.
     */
    public $filename;

    /** Resize dimensions for images, formatted as "WIDTHxHEIGHT". */
    public $size;

    /** Whether the current file is a recognised image type. */
    protected $isImage;

    /**
     * Thumbnail dimensions, formatted as "WIDTHxHEIGHT" (images only).
     * Set this to have a thumbnail generated alongside the main file.
     */
    public $thumb;

    /** Directory the thumbnail is saved into. Defaults to $path when not set. */
    public $thumbPath;

    /**
     * Filename to save the thumbnail as. Same rules as $filename: set it
     * before upload() to force a name, otherwise one is derived from the
     * main file's filename ("thumb_" + filename). After upload() this
     * holds the actual thumbnail filename that was saved (only set when
     * $thumb was configured).
     */
    public $thumbFilename;

    /** Previous filename to remove (from $path) once the new upload succeeds. */
    public $old;

    /** Previous thumbnail filename to remove (from $thumbPath) once the new upload succeeds. */
    public $oldThumb;

    public function __construct($file = null)
    {
        $this->file = $file;

        if ($file) {
            $this->isImage = $this->extensionIsImage($file->getClientOriginalExtension());
        }
    }

    /**
     * Create the destination directories, remove any previous file/thumbnail,
     * then upload the new one (as an image - with an optional thumbnail - or
     * as a plain file).
     */
    public function upload(): void
    {
        if (!$this->makeDirectory($this->path)) {
            throw new \Exception('File could not been created.');
        }

        $thumbDirectory = $this->thumbnailDirectory();

        if ($this->thumb && !$this->makeDirectory($thumbDirectory)) {
            throw new \Exception('Thumbnail directory could not been created.');
        }

        $extension = $this->file->getClientOriginalExtension();
        $this->filename = $this->resolveFilename($this->filename, $extension);

        if ($this->thumb) {
            $this->thumbFilename = $this->resolveFilename(
                $this->thumbFilename ?: 'thumb_' . $this->filename,
                $extension
            );
        }

        if ($this->old) {
            $this->removeFile($this->path . '/' . $this->old);
        }

        if ($this->thumb && $this->oldThumb) {
            $this->removeFile($thumbDirectory . '/' . $this->oldThumb);
        }

        $this->isImage ? $this->uploadImage($thumbDirectory) : $this->uploadFile();
    }

    /**
     * Move a non-image file into place as-is.
     */
    protected function uploadFile(): void
    {
        $this->file->move($this->path, $this->filename);
    }

    /**
     * Remove a single file at an explicit path (or, when $path is omitted,
     * the current main file at $this->path/$this->old). This method never
     * guesses at a thumbnail's location - to remove a thumbnail, call it
     * again with that thumbnail's explicit path (upload() already does
     * this for you via $oldThumb).
     */
    public function removeFile(?string $path = null): void
    {
        $path = $path ?? ($this->path . '/' . $this->old);

        if (file_exists($path) && is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * The directory a thumbnail is saved into/read from: $thumbPath if
     * set, otherwise the same directory as the main file.
     */
    protected function thumbnailDirectory(): string
    {
        return $this->thumbPath ?: $this->path;
    }

    /**
     * A filename to save as: $desired (with the original extension appended
     * if it's missing one) when given, otherwise a generated unique name.
     */
    protected function resolveFilename(?string $desired, string $extension): string
    {
        if (!$desired) {
            return uniqid() . time() . '.' . $extension;
        }

        return str_ends_with(strtolower($desired), '.' . strtolower($extension))
            ? $desired
            : "{$desired}.{$extension}";
    }

    /**
     * Allow any instance method to also be called statically,
     * e.g. FileManager::makeDirectory('/some/path').
     */
    public static function __callStatic($method, $args)
    {
        return (new static)->$method(...$args);
    }
}
