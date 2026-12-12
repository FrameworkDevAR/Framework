<?php
namespace Tests\Provider;

use Framework\Auth\Device;
use Framework\Notification\NotificationResult;
use Framework\Provider\OneSignal;
use Framework\System\NotificationProvider;
use Framework\Utils\Dictionary;

use Tests\LiveTestCase;
use Tests\TestHelpers;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The OneSignal Provider
 */
class OneSignalLiveTest extends LiveTestCase {
    use TestHelpers;

    private const CredentialID = 900011;
    private const PlayerID     = "4b1d2c3e-0000-4000-8000-000000000001";
    private const LocalID      = "local-4b1d2c3e-0000-4000-8000-000000000002";


    protected function setUp(): void {
        parent::setUp();
        $this->migrateOnce();
        foreach ([ self::PlayerID, self::LocalID ] as $playerID) {
            Device::removeByPlayer($playerID);
        }
    }



    public function testALocalIDIsNotSentAndItsDeviceIsRemoved(): void {
        Device::add(self::CredentialID, self::PlayerID, NotificationProvider::OneSignal);
        Device::add(self::CredentialID, self::LocalID, NotificationProvider::OneSignal);

        $result = $this->callPrivateStaticMethod(
            OneSignal::class,
            "getSendableIDs",
            [ self::PlayerID, self::LocalID ],
        );
        $this->assertSame([ self::PlayerID ], $result);

        $devices = Device::getAllForCredential(self::CredentialID, NotificationProvider::OneSignal);
        $this->assertSame([ self::PlayerID ], $devices);
    }

    public function testWithOnlyLocalIDsNothingIsPosted(): void {
        Device::add(self::CredentialID, self::LocalID, NotificationProvider::OneSignal);

        $output = OneSignal::sendToSome("A title", "A message", "", "", "task", 7, [ self::LocalID ]);
        $this->assertSame(NotificationResult::NoDevices, $output->result);
        $this->assertSame("", $output->externalID);

        $devices = Device::getAllForCredential(self::CredentialID, NotificationProvider::OneSignal);
        $this->assertSame([], $devices);
    }

    /**
     * @param array<string,mixed> $response
     * @param list<string>        $expected
     */
    #[DataProvider("providerInvalidIDs")]
    public function testTheInvalidIDsAreTakenFromTheErrors(array $response, array $expected): void {
        $result = $this->callPrivateStaticMethod(
            OneSignal::class,
            "getInvalidIDs",
            new Dictionary($response),
        );
        $this->assertSame($expected, $result);
    }

    /**
     * @return array<string,array{array<string,mixed>,list<string>}>
     */
    public static function providerInvalidIDs(): array {
        return [
            "no errors"      => [ [ "id" => "a-push" ], [] ],
            "a list of text" => [ [ "errors" => [ "Something failed" ] ], [] ],
            "invalid ids"    => [
                [ "id" => "a-push", "errors" => [ "invalid_player_ids" => [ "one", "two" ] ] ],
                [ "one", "two" ],
            ],
        ];
    }
}
