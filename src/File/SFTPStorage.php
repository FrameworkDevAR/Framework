<?php
namespace Framework\File;

use Framework\File\Storage;
use Framework\System\Config;

use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SFTP;
use Throwable;

/**
 * The SFTP Storage
 * https://phpseclib.com/docs/sftp
 */
class SFTPStorage {

    // The type that SFTP gives to a directory, as NET_SFTP_TYPE_DIRECTORY is only defined
    // once phpseclib connects
    private const DirectoryType = 2;

    private static ?SFTP $client = null;
    private static bool  $failed = false;


    /**
     * Returns true if a server is set for the SFTP Storage
     * @return bool
     */
    public static function isActive(): bool {
        return Config::getSftpHost() !== "";
    }

    /**
     * Connects to the server and returns the client
     * @return SFTP|null
     */
    private static function connect(): ?SFTP {
        if (self::$client !== null && self::$client->isConnected()) {
            return self::$client;
        }

        // A server that failed once is not tried again in the same request, as each try
        // would wait for the timeout
        if (self::$failed || !self::isActive() || !class_exists(SFTP::class)) {
            return null;
        }

        try {
            $key = PublicKeyLoader::load(Storage::readFile(Config::getSftpKeyFile()));
            $port = Config::getSftpPort();
            if ($port <= 0) {
                $port = 22;
            }
            $client = new SFTP(Config::getSftpHost(), $port, 10);

            // The host key is compared before the login, so the key of the api is never
            // sent to another server that answers for the host
            $hostKey = Config::getSftpHostKey();
            if ($hostKey !== "" && $client->getServerPublicHostKey() !== $hostKey) {
                self::$failed = true;
                return null;
            }
            if (!$client->login(Config::getSftpUsername(), $key)) {
                self::$failed = true;
                return null;
            }
        } catch (Throwable $e) {
            self::$failed = true;
            return null;
        }

        self::$client = $client;
        return $client;
    }

    /**
     * Closes the connection to the server
     * @return void
     */
    public static function disconnect(): void {
        self::$client?->disconnect();
        self::$client = null;
        self::$failed = false;
    }

    /**
     * Returns the path in the server of the given parts
     * @param int|string ...$pathParts
     * @return string
     */
    private static function getPath(int|string ...$pathParts): string {
        $path = Storage::parsePath(...$pathParts);
        if ($path === "") {
            return "";
        }
        return Storage::addFirstSlash($path);
    }



    /**
     * Returns true if given file exists
     * @param int|string ...$pathParts
     * @return bool
     */
    public static function fileExists(int|string ...$pathParts): bool {
        $path   = self::getPath(...$pathParts);
        $client = self::connect();
        if ($path === "" || $client === null) {
            return false;
        }
        return $client->file_exists($path);
    }

    /**
     * Returns true if the given path is a directory
     * @param int|string ...$pathParts
     * @return bool
     */
    public static function isDir(int|string ...$pathParts): bool {
        $path   = self::getPath(...$pathParts);
        $client = self::connect();
        if ($path === "" || $client === null) {
            return false;
        }
        return $client->is_dir($path);
    }

    /**
     * Returns the size of a file in bytes
     * @param int|string ...$pathParts
     * @return int
     */
    public static function getFileSize(int|string ...$pathParts): int {
        $path   = self::getPath(...$pathParts);
        $client = self::connect();
        if ($path === "" || $client === null || !$client->is_file($path)) {
            return 0;
        }
        $size = $client->filesize($path);
        return is_int($size) ? $size : 0;
    }

    /**
     * Returns the modified time of a file
     * @param int|string ...$pathParts
     * @return int
     */
    public static function getModifiedTime(int|string ...$pathParts): int {
        $path   = self::getPath(...$pathParts);
        $client = self::connect();
        if ($path === "" || $client === null) {
            return 0;
        }
        $time = $client->filemtime($path);
        return is_int($time) ? $time : 0;
    }



    /**
     * Reads the contents of a file
     * @param int|string ...$pathParts
     * @return string
     */
    public static function readFile(int|string ...$pathParts): string {
        $path   = self::getPath(...$pathParts);
        $client = self::connect();
        if ($path === "" || $client === null || !$client->is_file($path)) {
            return "";
        }
        $result = $client->get($path);
        return is_string($result) ? $result : "";
    }

    /**
     * Writes the given content in the given file, creating its directory
     * @param string $path
     * @param string $content
     * @return bool
     */
    public static function writeFile(string $path, string $content): bool {
        return self::put($path, $content, SFTP::SOURCE_STRING);
    }

    /**
     * Uploads the given local file to the given path, creating its directory
     * @param string $path
     * @param string $localPath
     * @return bool
     */
    public static function uploadFile(string $path, string $localPath): bool {
        if (!Storage::fileExists($localPath)) {
            return false;
        }
        return self::put($path, $localPath, SFTP::SOURCE_LOCAL_FILE);
    }

    /**
     * Writes the given local file in the given file, starting at the given byte
     * @param string $path
     * @param string $localPath
     * @param int    $offset
     * @return bool
     */
    public static function writeAt(string $path, string $localPath, int $offset): bool {
        $remotePath = self::getPath($path);
        $client     = self::connect();
        if ($remotePath === "" || $offset < 0 || $client === null) {
            return false;
        }
        if (!Storage::fileExists($localPath) || !$client->is_file($remotePath)) {
            return false;
        }

        // What is after the byte is replaced, like a block that is written again
        if (!$client->truncate($remotePath, $offset)) {
            return false;
        }
        return $client->put($remotePath, $localPath, SFTP::SOURCE_LOCAL_FILE, $offset);
    }

    /**
     * Downloads the given file to the given local path
     * @param string $path
     * @param string $localPath
     * @return bool
     */
    public static function downloadFile(string $path, string $localPath): bool {
        $remotePath = self::getPath($path);
        $client     = self::connect();
        if ($remotePath === "" || $localPath === "" || $client === null) {
            return false;
        }
        if ($client->get($remotePath, $localPath) !== false) {
            return true;
        }

        // A failed download can leave a part of the file behind
        Storage::deleteFile($localPath);
        return false;
    }

    /**
     * Writes the given data or local file in the given path
     * @param string $path
     * @param string $data
     * @param int    $mode
     * @return bool
     */
    private static function put(string $path, string $data, int $mode): bool {
        $remotePath = self::getPath($path);
        $client     = self::connect();
        if ($remotePath === "" || $client === null) {
            return false;
        }

        self::makeDir($client, Storage::getDirectory($remotePath));
        if ($client->put($remotePath, $data, $mode)) {
            return true;
        }

        // A write that fails, like one over the quota of the server, leaves the part it wrote
        $client->delete($remotePath, recursive: false);
        return false;
    }

    /**
     * Moves a file or a directory from one path to another, replacing what is there
     * @param string $fromPath
     * @param string $toPath
     * @return bool
     */
    public static function moveFile(string $fromPath, string $toPath): bool {
        $from   = self::getPath($fromPath);
        $to     = self::getPath($toPath);
        $client = self::connect();
        if ($from === "" || $to === "" || $client === null) {
            return false;
        }

        self::makeDir($client, Storage::getDirectory($to));
        try {
            return $client->posix_rename($from, $to);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Copies a file from one path to another
     * @param string $fromPath
     * @param string $toPath
     * @return bool
     */
    public static function copyFile(string $fromPath, string $toPath): bool {
        // SFTP can not copy in the server, so the file goes through a local one
        $localPath = tempnam(sys_get_temp_dir(), "sftp");
        if ($localPath === false) {
            return false;
        }

        $result = self::downloadFile($fromPath, $localPath);
        $result = $result && self::uploadFile($toPath, $localPath);
        Storage::deleteFile($localPath);
        return $result;
    }

    /**
     * Deletes the given file
     * @param string $path
     * @param string $name Optional.
     * @return bool
     */
    public static function deleteFile(string $path, string $name = ""): bool {
        $remotePath = self::getPath($path, $name);
        $client     = self::connect();
        if ($remotePath === "" || $client === null || !$client->is_file($remotePath)) {
            return false;
        }
        return $client->delete($remotePath, recursive: false);
    }



    /**
     * Returns the names of all the Files and Directories inside the given path
     * @param string $path
     * @return list<string>
     */
    private static function scanPath(string $path): array {
        $remotePath = self::getPath($path);
        $client     = self::connect();
        if ($remotePath === "" || $client === null || !$client->is_dir($remotePath)) {
            return [];
        }

        $names = $client->nlist($remotePath);
        if (!is_array($names)) {
            return [];
        }

        $result = [];
        foreach ($names as $name) {
            if (is_string($name) && $name !== "." && $name !== "..") {
                $result[] = $name;
            }
        }
        sort($result);
        return $result;
    }

    /**
     * Returns all the Files and Directories inside the given path
     * @param string $path
     * @return list<string>
     */
    public static function getAllInDir(string $path): array {
        $result = [];
        foreach (self::scanPath($path) as $name) {
            $result[] = Storage::parsePath($path, $name);
        }
        return $result;
    }

    /**
     * Returns the name, the type, the size and the modified time of what is inside the given path
     * @param string $path
     * @return list<array{name:string,isDir:bool,size:int,time:int}>
     */
    public static function getEntriesInDir(string $path): array {
        $remotePath = self::getPath($path);
        $client     = self::connect();
        if ($remotePath === "" || $client === null || !$client->is_dir($remotePath)) {
            return [];
        }

        // The whole directory comes in one call, instead of one for each file
        $list = $client->rawlist($remotePath);
        if (!is_array($list)) {
            return [];
        }

        $result = [];
        foreach ($list as $name => $attributes) {
            $name = (string)$name;
            if ($name === "." || $name === ".." || !is_array($attributes)) {
                continue;
            }
            $result[] = [
                "name"  => $name,
                "isDir" => ($attributes["type"] ?? 0) === self::DirectoryType,
                "size"  => is_int($attributes["size"] ?? null) ? $attributes["size"] : 0,
                "time"  => is_int($attributes["mtime"] ?? null) ? $attributes["mtime"] : 0,
            ];
        }
        usort($result, fn(array $a, array $b) => strcmp($a["name"], $b["name"]));
        return $result;
    }

    /**
     * Returns all the Directories inside the given path
     * @param string $path
     * @return list<string>
     */
    public static function getDirectoriesInDir(string $path): array {
        $result = [];
        foreach (self::getAllInDir($path) as $dirPath) {
            if (self::isDir($dirPath)) {
                $result[] = $dirPath;
            }
        }
        return $result;
    }

    /**
     * Returns all the Files inside the given path
     * @param string $path
     * @param bool   $recursive Optional.
     * @return list<string>
     */
    public static function getFilesInDir(string $path, bool $recursive = false): array {
        $client = self::connect();
        if ($path === "" || $client === null) {
            return [];
        }

        // Like the Storage, it gives the names inside the directory, and with the recursive the
        // paths of every file under it
        if (!$recursive) {
            return self::scanPath($path);
        }
        if (!self::isDir($path)) {
            return [ $path ];
        }

        $result = [];
        foreach (self::getAllInDir($path) as $filePath) {
            $result = array_merge($result, self::getFilesInDir($filePath, recursive: true));
        }
        return $result;
    }

    /**
     * Creates a directory at the given path if it doesn't exists
     * @param string $path
     * @return bool
     */
    public static function createDir(string $path): bool {
        $remotePath = self::getPath($path);
        $client     = self::connect();
        if ($remotePath === "" || $client === null) {
            return false;
        }
        return self::makeDir($client, $remotePath);
    }

    /**
     * Creates the given directory and its parents when they are missing
     * @param SFTP   $client
     * @param string $remotePath
     * @return bool
     */
    private static function makeDir(SFTP $client, string $remotePath): bool {
        if ($remotePath === "" || $remotePath === "/" || $client->is_dir($remotePath)) {
            return false;
        }
        return $client->mkdir($remotePath, recursive: true);
    }

    /**
     * Deletes a directory and its content
     * @param string $path
     * @return bool
     */
    public static function deleteDir(string $path): bool {
        $remotePath = self::getPath($path);
        $client     = self::connect();
        if ($remotePath === "" || $remotePath === "/" || $client === null) {
            return false;
        }
        if (!$client->file_exists($remotePath)) {
            return true;
        }

        return $client->delete($remotePath, recursive: true);
    }

    /**
     * Deletes all the content from a directory
     * @param string $path
     * @return bool
     */
    public static function emptyDir(string $path): bool {
        $result = true;
        foreach (self::getAllInDir($path) as $filePath) {
            if (!self::deleteDir($filePath)) {
                $result = false;
            }
        }
        return $result;
    }
}
