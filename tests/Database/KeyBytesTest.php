<?php
namespace Tests\Database;

use Framework\Database\Database;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use ReflectionMethod;

/**
 * The max bytes of a Key, from the version of each Server and its InnoDB variables
 */
class KeyBytesTest extends TestCase {

    #[DataProvider("providerKeyBytes")]
    public function testTheKeyLimitOfTheServer(
        string $version,
        ?string $prefix,
        ?string $format,
        int $expected,
    ): void {
        $method = new ReflectionMethod(Database::class, "getKeyBytesFor");
        $this->assertSame($expected, $method->invoke(null, $version, $prefix, $format));
    }

    /**
     * A null is a variable the Server does not have. MariaDB 10.3 to 10.5 keep both as
     * text with no effect, empty unless an old config file still sets them
     * @return array<string,array{string,string|null,string|null,int}>
     */
    public static function providerKeyBytes(): array {
        return [
            "MySQL 5.6"                => [ "5.6.51", "OFF", "Antelope", 767 ],
            "MySQL 5.6 with both on"   => [ "5.6.51-log", "ON", "Barracuda", 3072 ],
            "MySQL 5.7"                => [ "5.7.44", "ON", "Barracuda", 3072 ],
            "MySQL 8"                  => [ "8.0.40", null, null, 3072 ],
            "MariaDB 10.1"             => [ "10.1.48-MariaDB", "OFF", "Antelope", 767 ],
            "MariaDB 10.2"             => [ "10.2.44-MariaDB", "ON", "Barracuda", 3072 ],
            "MariaDB 10.2 turned off"  => [ "10.2.44-MariaDB", "OFF", "Barracuda", 767 ],
            "MariaDB 10.4"             => [ "10.4.34-MariaDB-1:10.4.34+maria~ubu2004", "", "", 3072 ],
            "MariaDB 10.5, old config" => [ "10.5.27-MariaDB", "1", "Antelope", 3072 ],
            "MariaDB 10.6"             => [ "10.6.20-MariaDB", null, null, 3072 ],
        ];
    }
}
