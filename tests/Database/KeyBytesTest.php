<?php
namespace Tests\Database;

use Framework\Database\Database;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use ReflectionMethod;

/**
 * The max bytes of a Key, from what each Server says of its InnoDB variables
 */
class KeyBytesTest extends TestCase {

    #[DataProvider("providerKeyBytes")]
    public function testTheKeyLimitOfTheServer(?string $prefix, ?string $format, int $expected): void {
        $method = new ReflectionMethod(Database::class, "getKeyBytesFor");
        $this->assertSame($expected, $method->invoke(null, $prefix, $format));
    }

    /**
     * A null is a variable the Server does not have
     * @return array<string,array{string|null,string|null,int}>
     */
    public static function providerKeyBytes(): array {
        return [
            "MySQL 5.6"                  => [ "OFF", "Antelope", 767 ],
            "MySQL 5.6 with both on"     => [ "ON", "Barracuda", 3072 ],
            "MariaDB 10.1 without large" => [ "OFF", "Barracuda", 767 ],
            "MySQL 5.7 and MariaDB 10.2" => [ "ON", "Barracuda", 3072 ],
            "MariaDB 10.3 to 10.5"       => [ null, "", 3072 ],
            "MariaDB 10.3, an old value" => [ null, "Antelope", 3072 ],
            "MySQL 8 and MariaDB 10.6"   => [ null, null, 3072 ],
        ];
    }
}
