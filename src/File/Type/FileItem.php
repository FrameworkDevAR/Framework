<?php
namespace Framework\File\Type;

use Framework\File\Storage;
use Framework\File\FileType;
use Framework\File\Image;

/**
 * The File Item
 */
class FileItem {

    public string $name         = "";
    public string $path         = "";
    public string $mvPath       = "";

    public bool   $canSelect    = false;
    public bool   $isBack       = false;
    public bool   $isDir        = false;
    public bool   $isImage      = false;
    public bool   $isTransparent = false;
    public bool   $isFile        = false;
    public bool   $isPDF         = false;
    public bool   $isAudio       = false;
    public bool   $isDocument    = false;

    public string $icon          = "";
    public string $color         = "";
    public string $source        = "";
    public string $url           = "";
    public string $thumb         = "";
    public int    $width         = 0;
    public int    $height        = 0;
    public int    $size          = 0;
    public int    $total         = 0;
    public int    $modifiedTime  = 0;



    /**
     * Creates a File/Document instance, reading what it shows from the File
     * @param string $name
     * @param string $path
     * @param bool   $isDir
     * @param string $sourcePath
     * @param string $sourceUrl
     * @param string $thumbPath
     * @param string $thumbUrl
     * @return FileItem
     */
    public static function createFile(
        string $name,
        string $path,
        bool $isDir,
        string $sourcePath,
        string $sourceUrl,
        string $thumbPath,
        string $thumbUrl,
    ): FileItem {
        [ $imgWidth, $imgHeight ] = Image::getSize($sourcePath);

        // The Directories show what they have inside and the Files their size
        return self::create(
            name:          $name,
            path:          $path,
            isDir:         $isDir,
            sourceUrl:     $sourceUrl,
            thumbUrl:      $thumbUrl,
            hasThumb:      !$isDir && Storage::fileExists($thumbPath),
            isTransparent: Image::hasTransparency($sourcePath),
            width:         $imgWidth,
            height:        $imgHeight,
            size:          $isDir ? 0 : Storage::getFileSize($sourcePath),
            total:         $isDir ? count(Storage::getAllInDir($sourcePath)) : 0,
            modifiedTime:  Storage::getModifiedTime($sourcePath),
        );
    }

    /**
     * Creates a File/Document instance with what is already known of the File
     * @param string $name
     * @param string $path
     * @param bool   $isDir
     * @param string $sourceUrl
     * @param string $thumbUrl
     * @param bool   $hasThumb      Optional.
     * @param bool   $isTransparent Optional.
     * @param int    $width         Optional.
     * @param int    $height        Optional.
     * @param int    $size          Optional.
     * @param int    $total         Optional.
     * @param int    $modifiedTime  Optional.
     * @return FileItem
     */
    public static function create(
        string $name,
        string $path,
        bool $isDir,
        string $sourceUrl,
        string $thumbUrl,
        bool $hasThumb = false,
        bool $isTransparent = false,
        int $width = 0,
        int $height = 0,
        int $size = 0,
        int $total = 0,
        int $modifiedTime = 0,
    ): FileItem {
        // An SVG has no thumb, as it can not be resized, and it is drawn at any size anyway
        $isSVG   = !$isDir && FileType::isSVG($name);
        $isImage = !$isDir && FileType::isImage($name) && $hasThumb;

        $item = new FileItem();

        $item->name          = $name;
        $item->path          = $path;
        $item->mvPath        = $path !== "" ? $path : "/";

        $item->canSelect     = !$isDir;
        $item->isBack        = false;
        $item->isDir         = $isDir;
        $item->isImage       = $isImage || $isSVG;
        $item->isTransparent = $isSVG || $isTransparent;
        $item->isFile        = !$isImage && !$isSVG;
        $item->isPDF         = FileType::isPDF($name);
        $item->isAudio       = FileType::isAudio($name);
        $item->isDocument    = FileType::isDocument($name);

        $item->icon          = $isDir ? "directory" : FileType::getIcon($name);
        $item->color         = FileType::getColor($item->icon);
        $item->source        = $sourceUrl;
        $item->url           = $sourceUrl;
        $item->thumb         = $isSVG ? $sourceUrl : $thumbUrl;
        $item->width         = $width;
        $item->height        = $height;
        $item->size          = $size;
        $item->total         = $total;
        $item->modifiedTime  = $modifiedTime;
        return $item;
    }

    /**
     * Creates a Back instance
     * @param string $path
     * @return FileItem
     */
    public static function createBack(string $path): FileItem {
        $dir  = Storage::getDirectory($path);
        $item = new FileItem();

        $item->name      = "...";
        $item->path      = $dir !== "." ? $dir : "";
        $item->mvPath    = $dir !== "." ? $dir : "/";
        $item->canSelect = false;
        $item->isBack    = true;
        $item->isFile    = true;
        $item->icon      = "back";
        $item->color     = FileType::getColor($item->icon);
        return $item;
    }
}
