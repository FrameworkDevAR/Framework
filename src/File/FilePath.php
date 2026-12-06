<?php
namespace Framework\File;

use Framework\Application;
use Framework\Discovery\DiscoveryConfig;
use Framework\Discovery\Package;
use Framework\Discovery\Type\DiscoveryBuilder;
use Framework\Discovery\Attr\ConsoleCommand;
use Framework\Builder\Builder;
use Framework\File\Storage;
use Framework\System\Config;
use Framework\Utils\Server;
use Framework\Utils\Strings;

/**
 * The File Paths
 * @phpstan-type FilePathData array{
 *   name:      string,
 *   title:     string,
 *   isPrivate: bool,
 * }
 */
class FilePath implements DiscoveryBuilder {

    private const Temp    = "temp";
    private const Source  = "source";
    private const Thumbs  = "thumbs";
    private const Avatars = "avatars";


    /** @var list<string> */
    private static array $paths        = [];

    /** @var list<string> */
    private static array $privatePaths = [];

    /** @var list<string> */
    private static array $directories  = [];


    /**
     * Registers a Path
     * @param string $name
     * @param bool   $isPrivate Optional.
     * @return void
     */
    public static function register(string $name, bool $isPrivate = false): void {
        if ($name === "" || $name === "example") {
            return;
        }
        if ($isPrivate) {
            self::$privatePaths[] = $name;
        } else {
            self::$paths[] = $name;
        }
    }

    /**
     * Registers a Directory
     * @param string $name
     * @return void
     */
    public static function registerDirectory(string $name): void {
        if ($name !== "" && $name !== "example") {
            self::$directories[] = $name;
        }
    }



    /**
     * Returns the base path used to store the files
     * @param bool $forFramework Optional.
     * @param bool $forBackend   Optional.
     * @param bool $forPrivate   Optional.
     * @return string
     */
    public static function getBasePath(
        bool $forFramework = false,
        bool $forBackend = false,
        bool $forPrivate = false,
    ): string {
        if ($forFramework) {
            $result = Package::getBasePath();
        } elseif ($forBackend) {
            $result = Application::getBasePath();
        } else {
            $result = Application::getIndexPath();
        }

        if ($forPrivate && !Server::isLocalHost()) {
            return Storage::getDirectory($result);
        }
        return $result;
    }

    /**
     * Returns the Files Path with the given path parts
     * @param int|string ...$pathParts
     * @return string
     */
    public static function getPath(int|string ...$pathParts): string {
        $basePath = self::getBasePath();
        return Storage::parsePath($basePath, Config::getFileDir(), ...$pathParts);
    }

    /**
     * Returns the Private Path
     * @param int|string ...$pathParts
     * @return string
     */
    public static function getPrivatePath(int|string ...$pathParts): string {
        $basePath = self::getBasePath(forPrivate: true);
        return Storage::parsePath($basePath, ...$pathParts);
    }

    /**
     * Returns the Files Path outside of the public folder with the given path parts
     * @param int|string ...$pathParts
     * @return string
     */
    public static function getPrivateFilesPath(int|string ...$pathParts): string {
        // In the localhost the private path is the public one, so the files are kept together
        $basePath = self::getBasePath(forPrivate: true);
        return Storage::parsePath($basePath, Config::getFileDir(), ...$pathParts);
    }

    /**
     * Returns the FTP Path
     * @param int|string ...$pathParts
     * @return string
     */
    public static function getFTPPath(int|string ...$pathParts): string {
        $basePath = self::getBasePath(forPrivate: true);
        return Storage::parsePath($basePath, Config::getFileFtp(), ...$pathParts);
    }



    /**
     * Returns the directory used to store the files
     * @param int|string ...$pathParts
     * @return string
     */
    public static function getDir(int|string ...$pathParts): string {
        return Storage::parsePath(Config::getFileDir(), ...$pathParts);
    }

    /**
     * Returns the directory used for the internal files
     * @param int|string ...$pathParts
     * @return string
     */
    public static function getInternalDir(int|string ...$pathParts): string {
        return Storage::parsePath(
            Application::getBaseDir(),
            Config::getFileDir(),
            ...$pathParts,
        );
    }

    /**
     * Returns the url for the given path
     * @param int|string ...$pathParts
     * @return string
     */
    public static function getUrl(int|string ...$pathParts): string {
        return Config::getFileUrl(Config::getFileDir(), ...$pathParts);
    }



    /**
     * Returns the system temp path
     * @param int|string ...$pathParts
     * @return string
     */
    public static function getSystemTempPath(int|string ...$pathParts): string {
        return Storage::parsePath(sys_get_temp_dir(), ...$pathParts);
    }

    /**
     * Returns the path used to store the temp files
     * @param int  $credentialID
     * @param bool $create       Optional.
     * @return string
     */
    public static function getTempPath(int $credentialID, bool $create = true): string {
        if ($credentialID <= 0) {
            return "";
        }

        $path   = self::getPath(self::Temp, $credentialID);
        $exists = Storage::fileExists($path);

        if (!$exists && $create) {
            Storage::createDir($path);
            return $path;
        }
        return $exists ? $path : "";
    }

    /**
     * Creates a url to the files temp directory
     * @param int        $credentialID
     * @param int|string ...$pathParts
     * @return string
     */
    public static function getTempUrl(
        int $credentialID,
        int|string ...$pathParts,
    ): string {
        if ($credentialID <= 0) {
            return "";
        }
        return Config::getFileUrl(self::Temp, $credentialID, ...$pathParts);
    }



    /**
     * Generates the code
     * @return int
     */
    #[\Override]
    public static function generateCode(): int {
        $paths = self::collectPaths();

        // Builds the code
        return Builder::generateCode("Path", [
            "paths" => $paths,
            "total" => count($paths),
        ]);
    }

    /**
     * Destroys the Code
     * @return int
     */
    #[\Override]
    public static function destroyCode(): int {
        return 1;
    }

    /**
     * Collects the Paths used to generate the code
     * @return list<FilePathData>
     */
    public static function collectPaths(): array {
        $basePaths = [ self::Source, self::Thumbs, self::Avatars ];
        $paths     = [];

        if (count(self::$paths) > 0) {
            $basePaths = array_merge($basePaths, self::$paths);
        }
        foreach ($basePaths as $basePath) {
            $paths[] = [
                "name"      => $basePath,
                "title"     => Strings::upperCaseFirst($basePath),
                "isPrivate" => false,
            ];
        }
        foreach (self::$privatePaths as $basePath) {
            $paths[] = [
                "name"      => $basePath,
                "title"     => Strings::upperCaseFirst($basePath),
                "isPrivate" => true,
            ];
        }
        return $paths;
    }



    /**
     * Ensures that the Paths are created
     * @return void
     */
    #[ConsoleCommand("ensurePaths")]
    public static function ensurePaths(): void {
        print("\nENSURE PATHS\n");

        DiscoveryConfig::load();
        $basePaths = [ self::Temp, self::Source, self::Thumbs, self::Avatars ];
        $paths     = [];

        if (count(self::$paths) > 0) {
            $basePaths = array_merge($basePaths, self::$paths);
        }
        foreach ($basePaths as $basePath) {
            $path = self::getPath($basePath);
            if (Storage::createDir($path)) {
                $paths[] = $basePath;
            }
        }
        foreach (self::$privatePaths as $basePath) {
            $path = self::getPrivateFilesPath($basePath);
            if (Storage::createDir($path)) {
                $paths[] = $basePath;
            }
        }

        $directories = self::createDirs();

        if (count($paths) > 0) {
            print("- Added " . count($paths) . " paths\n");
            print(Strings::join($paths, ", ") . "\n");
        }
        if (count($directories) > 0) {
            print("- Added " . count($directories) . " directories\n");
            print(Strings::join($directories, ", ") . "\n");
        }
        if (count($paths) === 0 && count($directories) === 0) {
            print("- No paths added\n");
        }
    }

    /**
     * Creates the Directories for the given ID
     * @param int $id Optional.
     * @return list<string>
     */
    public static function createDirs(int $id = 0): array {
        DiscoveryConfig::load();
        $basePaths = [ self::Source, self::Thumbs ];
        $result    = [];

        foreach ($basePaths as $basePath) {
            $path = self::getPath($basePath);
            if (Storage::createDir($path)) {
                $result[] = $basePath;
            }

            $path = self::getPath($basePath, $id);
            if (Storage::createDir($path)) {
                $result[] = "$basePath/$id";
            }

            foreach (self::$directories as $directory) {
                $path = self::getPath($basePath, $id, $directory);
                if (Storage::createDir($path)) {
                    $result[] = "$basePath/$id/$directory";
                }
            }
        }
        return $result;
    }
}
