<?php
namespace Tests\File;

use Framework\File\SFTPStorage;
use Framework\File\Storage;
use Tests\TestHelpers;

use PHPUnit\Framework\TestCase;

/**
 * Runs against a real SFTP server, given in the environment, and skips without one:
 *
 *     SFTP_TEST_HOST=10.1.0.55 SFTP_TEST_USERNAME=drive-dev \
 *     SFTP_TEST_KEY_FILE=~/.ssh/id_rsa SFTP_TEST_PATH=files vendor/bin/phpunit tests/File/SFTPStorageLiveTest.php
 *
 * Everything is written in a folder of its own inside SFTP_TEST_PATH, which is deleted after.
 */
class SFTPStorageLiveTest extends TestCase {
    use TestHelpers;

    private string $base  = "";
    private string $local = "";


    protected function setUp(): void {
        $host = (string)getenv("SFTP_TEST_HOST");
        if ($host === "") {
            $this->markTestSkipped("SFTP_TEST_HOST is not set");
        }

        $this->setConfig("SFTP_HOST", $host);
        $this->setConfig("SFTP_PORT", (int)getenv("SFTP_TEST_PORT"));
        $this->setConfig("SFTP_USERNAME", (string)getenv("SFTP_TEST_USERNAME"));
        $this->setConfig("SFTP_KEY_FILE", (string)getenv("SFTP_TEST_KEY_FILE"));
        $this->setConfig("SFTP_HOST_KEY", (string)getenv("SFTP_TEST_HOST_KEY"));
        SFTPStorage::disconnect();

        $path        = (string)getenv("SFTP_TEST_PATH");
        $this->base  = Storage::parsePath($path, "framework-test-" . uniqid());
        $this->local = sys_get_temp_dir() . "/sftp-test-" . uniqid();
        mkdir($this->local);
    }

    protected function tearDown(): void {
        if ($this->base !== "") {
            SFTPStorage::deleteDir($this->base);
            SFTPStorage::disconnect();
        }
        if ($this->local !== "") {
            Storage::deleteDir($this->local);
        }
    }


    public function testWritesReadsAndDeletesAFile(): void {
        $path = "{$this->base}/a/b/notes.txt";

        $this->assertTrue(SFTPStorage::writeFile($path, "contents"));
        $this->assertTrue(SFTPStorage::fileExists($path));
        $this->assertTrue(SFTPStorage::isDir("{$this->base}/a/b"));
        $this->assertSame("contents", SFTPStorage::readFile($path));
        $this->assertSame(8, SFTPStorage::getFileSize($path));
        $this->assertGreaterThan(0, SFTPStorage::getModifiedTime($path));

        $this->assertTrue(SFTPStorage::deleteFile($path));
        $this->assertFalse(SFTPStorage::fileExists($path));
        $this->assertFalse(SFTPStorage::deleteFile($path));
    }

    public function testUploadsAndDownloadsAFile(): void {
        $source = "{$this->local}/source.bin";
        $target = "{$this->local}/target.bin";
        file_put_contents($source, random_bytes(300000));

        $this->assertTrue(SFTPStorage::uploadFile("{$this->base}/up/file.bin", $source));
        $this->assertTrue(SFTPStorage::downloadFile("{$this->base}/up/file.bin", $target));
        $this->assertFileEquals($source, $target);

        $this->assertFalse(SFTPStorage::uploadFile("{$this->base}/up/none.bin", "{$this->local}/none"));
    }

    public function testWritesABlockAtAByte(): void {
        $block = "{$this->local}/block.txt";
        $path  = "{$this->base}/blocks.txt";
        SFTPStorage::writeFile($path, "first-old-tail");

        file_put_contents($block, "second");
        $this->assertTrue(SFTPStorage::writeAt($path, $block, 6));
        $this->assertSame("first-second", SFTPStorage::readFile($path));

        $this->assertTrue(SFTPStorage::writeAt($path, $block, 12));
        $this->assertSame("first-secondsecond", SFTPStorage::readFile($path));

        $this->assertFalse(SFTPStorage::writeAt("{$this->base}/none.txt", $block, 0));
        $this->assertFalse(SFTPStorage::writeAt($path, $block, -1));
    }

    public function testMovesAndCopiesReplacingTheTarget(): void {
        SFTPStorage::writeFile("{$this->base}/from.txt", "new");
        SFTPStorage::writeFile("{$this->base}/to/target.txt", "old");

        $this->assertTrue(SFTPStorage::moveFile("{$this->base}/from.txt", "{$this->base}/to/target.txt"));
        $this->assertFalse(SFTPStorage::fileExists("{$this->base}/from.txt"));
        $this->assertSame("new", SFTPStorage::readFile("{$this->base}/to/target.txt"));

        $this->assertTrue(SFTPStorage::copyFile("{$this->base}/to/target.txt", "{$this->base}/copy/c.txt"));
        $this->assertSame("new", SFTPStorage::readFile("{$this->base}/copy/c.txt"));
        $this->assertSame("new", SFTPStorage::readFile("{$this->base}/to/target.txt"));

        $this->assertTrue(SFTPStorage::moveFile("{$this->base}/copy", "{$this->base}/moved"));
        $this->assertSame("new", SFTPStorage::readFile("{$this->base}/moved/c.txt"));
    }

    public function testListsAndDeletesDirectories(): void {
        SFTPStorage::writeFile("{$this->base}/list/b.txt", "b");
        SFTPStorage::writeFile("{$this->base}/list/a.txt", "a");
        SFTPStorage::writeFile("{$this->base}/list/sub/c.txt", "c");
        $this->assertTrue(SFTPStorage::createDir("{$this->base}/list/empty"));
        $this->assertFalse(SFTPStorage::createDir("{$this->base}/list/empty"));

        $list = "{$this->base}/list";
        $this->assertSame([ "a.txt", "b.txt", "empty", "sub" ], SFTPStorage::getFilesInDir($list));
        $this->assertSame([ "$list/a.txt", "$list/b.txt", "$list/empty", "$list/sub" ], SFTPStorage::getAllInDir($list));
        $this->assertSame([ "$list/empty", "$list/sub" ], SFTPStorage::getDirectoriesInDir($list));
        $this->assertSame([ "$list/a.txt", "$list/b.txt", "$list/sub/c.txt" ], SFTPStorage::getFilesInDir($list, recursive: true));

        $entries = SFTPStorage::getEntriesInDir($list);
        $this->assertSame([ "a.txt", "b.txt", "empty", "sub" ], array_column($entries, "name"));
        $this->assertSame([ false, false, true, true ], array_column($entries, "isDir"));
        $this->assertGreaterThan(0, $entries[0]["time"]);
        $this->assertSame(1, $entries[0]["size"]);

        $this->assertTrue(SFTPStorage::emptyDir("$list/sub"));
        $this->assertSame([], SFTPStorage::getFilesInDir("$list/sub"));

        $this->assertTrue(SFTPStorage::deleteDir($list));
        $this->assertFalse(SFTPStorage::fileExists($list));
        $this->assertTrue(SFTPStorage::deleteDir($list));
    }

    public function testRefusesAnotherHostKey(): void {
        $this->setConfig("SFTP_HOST_KEY", "ssh-ed25519 AAAAnotTheKeyOfTheServer");
        SFTPStorage::disconnect();

        $this->assertFalse(SFTPStorage::writeFile("{$this->base}/key.txt", "text"));
        $this->assertTrue($this->getPrivateStaticProperty(SFTPStorage::class, "failed"));
    }
}
