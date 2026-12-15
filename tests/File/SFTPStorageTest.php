<?php
namespace Tests\File;

use Framework\File\SFTPStorage;
use Tests\TestHelpers;

use PHPUnit\Framework\TestCase;

class SFTPStorageTest extends TestCase {
    use TestHelpers;

    protected function setUp(): void {
        $this->setConfig("SFTP_HOST", "");
        SFTPStorage::disconnect();
    }

    protected function tearDown(): void {
        SFTPStorage::disconnect();
    }


    public function testIsActiveNeedsAHost(): void {
        $this->assertFalse(SFTPStorage::isActive());

        $this->setConfig("SFTP_HOST", "files.example.com");
        $this->assertTrue(SFTPStorage::isActive());
    }

    public function testEveryCallFailsWithoutAServer(): void {
        $local = tempnam(sys_get_temp_dir(), "sftp");
        $this->assertNotFalse($local);

        $this->assertFalse(SFTPStorage::fileExists("files/a.txt"));
        $this->assertFalse(SFTPStorage::isDir("files"));
        $this->assertSame(0, SFTPStorage::getFileSize("files/a.txt"));
        $this->assertSame(0, SFTPStorage::getModifiedTime("files/a.txt"));
        $this->assertSame("", SFTPStorage::readFile("files/a.txt"));
        $this->assertFalse(SFTPStorage::writeFile("files/a.txt", "text"));
        $this->assertFalse(SFTPStorage::uploadFile("files/a.txt", $local));
        $this->assertFalse(SFTPStorage::writeAt("files/a.txt", $local, 0));
        $this->assertFalse(SFTPStorage::downloadFile("files/a.txt", $local));
        $this->assertFalse(SFTPStorage::moveFile("files/a.txt", "files/b.txt"));
        $this->assertFalse(SFTPStorage::copyFile("files/a.txt", "files/b.txt"));
        $this->assertFalse(SFTPStorage::deleteFile("files/a.txt"));
        $this->assertSame([], SFTPStorage::getAllInDir("files"));
        $this->assertSame([], SFTPStorage::getEntriesInDir("files"));
        $this->assertSame([], SFTPStorage::getDirectoriesInDir("files"));
        $this->assertSame([], SFTPStorage::getFilesInDir("files"));
        $this->assertFalse(SFTPStorage::createDir("files/new"));
        $this->assertFalse(SFTPStorage::deleteDir("files/new"));
        $this->assertTrue(SFTPStorage::emptyDir("files/new"));
        @unlink($local);
    }

    public function testAnUnreachableServerIsNotTriedAgain(): void {
        $this->setConfig("SFTP_HOST", "127.0.0.1");
        $this->setConfig("SFTP_PORT", 1);
        $this->setConfig("SFTP_KEY_FILE", "");

        $this->assertFalse(SFTPStorage::fileExists("files/a.txt"));
        $this->assertTrue($this->getPrivateStaticProperty(SFTPStorage::class, "failed"));
        $this->assertFalse(SFTPStorage::isDir("files"));
    }
}
