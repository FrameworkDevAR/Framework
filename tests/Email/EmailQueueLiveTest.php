<?php
namespace Tests\Email;

use Framework\Date\Date;
use Framework\Email\Email;
use Framework\Email\EmailContent;
use Framework\Email\EmailQueue;
use Framework\Email\EmailResult;
use Tests\Email\Fixture\TestEmail;
use Tests\Email\Fixture\TestTemplateEmail;
use Tests\Email\Fixture\TestEmailSender;
use Framework\Email\Schema\EmailContentEntity;
use Framework\Email\Schema\EmailQueueRequest;
use Framework\System\EmailCode;

use Tests\LiveTestCase;
use Tests\TestHelpers;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The Email Queue, which holds what is to be sent and what became of it
 *
 * Sending is left to answer InactiveSend, which is what the config of this
 * repository says, so a test reaches the whole of the queue without a single
 * email leaving the machine.
 */
class EmailQueueLiveTest extends LiveTestCase {
    use TestHelpers;

    private const SendTo = "queue@framework.test";


    protected function setUp(): void {
        parent::setUp();
        $this->migrateOnce();

        $this->query("DELETE FROM `email_queue`");
        $this->query("DELETE FROM `email_content`");
    }

    protected function tearDown(): void {
        $this->setConfig("EMAIL_LIMIT", 0);
        $this->setConfig("EMAIL_ACTIVE", false);
        Email::setSender();
        TestEmailSender::reset();
        TestEmail::$version    = 0;
        TestEmail::$withLayout = true;
    }

    /**
     * Returns the Content the Queue is given, which is what an app looks up
     * @param string $subject Optional.
     * @param string $message Optional.
     * @return EmailContentEntity
     */
    private function content(
        string $subject = "The subject",
        string $message = "The message",
    ): EmailContentEntity {
        return new EmailContentEntity(
            emailCode: EmailCode::Test,
            subject:   $subject,
            message:   $message,
        );
    }



    public function testAnEmailIsQueued(): void {
        $this->assertTrue(EmailQueue::add($this->content(), self::SendTo));

        $emails = EmailQueue::getAllUnsent();
        $this->assertCount(1, $emails);
        $this->assertSame(EmailCode::Test, $emails[0]->emailCode);
        $this->assertSame("The subject", $emails[0]->subject);
        $this->assertSame("The message", $emails[0]->message);
        $this->assertSame([ self::SendTo ], $emails[0]->sendTo->toStrings());
    }

    public function testAMessageIsQueuedRendered(): void {
        $this->assertTrue(TestEmail::send(self::SendTo, "en", "John"));

        $emails = EmailQueue::getAllUnsent();
        $this->assertCount(1, $emails);
        $this->assertSame(EmailCode::Test, $emails[0]->emailCode);
        $this->assertSame("Hello John", $emails[0]->subject);
        $this->assertSame(TestEmail::getBody("en", [ "name" => "John" ]), $emails[0]->message);
        $this->assertSame([ self::SendTo ], $emails[0]->sendTo->toStrings());
    }

    /**
     * The version of the class and whether its Content was edited, and the subject that is sent
     * @param int    $version
     * @param bool   $isEdited
     * @param string $subject
     * @return void
     */
    #[DataProvider("providerContents")]
    public function testAnEmailWithAVersionIsSentWithItsContent(
        int $version,
        bool $isEdited,
        string $subject,
    ): void {
        TestEmail::$version = $version;
        if ($isEdited) {
            ob_start();
            EmailContent::migrateContents([ "Test" => TestEmail::class ]);
            ob_end_clean();
            $this->query("UPDATE `email_content` SET `subject` = 'Edited {{name}}', `message` = 'Bye'");
        }

        $this->assertTrue(TestEmail::send(self::SendTo, "en", "John", 7));

        $emails = EmailQueue::getAllUnsent();
        $this->assertSame($subject, $emails[0]->subject);
        $this->assertSame($isEdited && $version > 0, $emails[0]->message === "Bye");
        $this->assertSame(7, $emails[0]->dataID);
    }

    /**
     * @return array<string,array{int,bool,string}>
     */
    public static function providerContents(): array {
        return [
            "with a version the content is sent"      => [ 2, true, "Edited John" ],
            "with no content the class is sent"       => [ 2, false, "Hello John" ],
            "with no version the content is not used" => [ 0, true, "Hello John" ],
        ];
    }

    #[DataProvider("providerLayouts")]
    public function testAMessageIsQueuedWithItsLayout(bool $withLayout): void {
        TestEmail::$withLayout = $withLayout;
        $this->assertTrue(TestEmail::send(self::SendTo, "en", "John"));

        $this->assertSame(!$withLayout, EmailQueue::getAllUnsent()[0]->withoutLayout);
    }

    /**
     * Whether an email goes out in the layout of the template
     * @return array<string,array{bool}>
     */
    public static function providerLayouts(): array {
        return [
            "with the layout"    => [ true ],
            "without the layout" => [ false ],
        ];
    }

    public function testAnEmailThatCanNotWaitIsSentNow(): void {
        $this->assertTrue(TestTemplateEmail::send());

        $this->assertCount(0, EmailQueue::getAllUnsent());
    }

    public function testAnEmailIsAddedWithItsCode(): void {
        $this->assertTrue(EmailQueue::addEmail(EmailCode::Test, self::SendTo, "A subject", "A message", dataID: 3));

        $emails = EmailQueue::getAllUnsent();
        $this->assertSame("A subject", $emails[0]->subject);
        $this->assertSame("A message", $emails[0]->message);
        $this->assertSame(3, $emails[0]->dataID);
    }

    public function testAnEmailSentNowLeavesItSent(): void {
        $this->assertTrue(EmailQueue::addEmail(EmailCode::Test, self::SendTo, "A subject", "A message", sendNow: true));

        $this->assertCount(0, EmailQueue::getAllUnsent());
    }

    public function testTheTextGivenWinsOverTheContent(): void {
        EmailQueue::add($this->content(), self::SendTo, "Another message", "Another subject");

        $emails = EmailQueue::getAllUnsent();
        $this->assertSame("Another subject", $emails[0]->subject);
        $this->assertSame("Another message", $emails[0]->message);
    }

    public function testNobodyToSendToQueuesNothing(): void {
        $this->assertFalse(EmailQueue::add($this->content(), []));

        $this->assertCount(0, EmailQueue::getAllUnsent());
    }

    public function testSeveralAddressesAreOneEmail(): void {
        EmailQueue::add($this->content(), [ self::SendTo, "other@framework.test" ]);

        $emails = EmailQueue::getAllUnsent();
        $this->assertCount(1, $emails);
        $this->assertSame(
            [ self::SendTo, "other@framework.test" ],
            $emails[0]->sendTo->toStrings(),
        );
    }

    public function testSendingNowLeavesItSent(): void {
        $this->assertTrue(EmailQueue::add($this->content(), self::SendTo, sendNow: true));

        $this->assertCount(0, EmailQueue::getAllUnsent());
        $emails = EmailQueue::getList(new EmailQueueRequest());
        $this->assertSame(EmailResult::InactiveSend, $emails[0]->emailResult);
    }



    public function testASendMarksTheResult(): void {
        EmailQueue::add($this->content(), self::SendTo);
        $email = EmailQueue::getAllUnsent()[0];

        EmailQueue::send($email, sendAlways: false);

        $sent = EmailQueue::getByID($email->id);
        $this->assertSame(EmailResult::InactiveSend, $sent->emailResult);
        $this->assertTrue($sent->sentTime->isNotEmpty());
    }

    public function testAnEmailThatGoesOutIsMarkedAsSent(): void {
        // The Sender of the tests takes the email rather than delivering it,
        // so the queue is walked the way it is with a provider set up
        $this->setConfig("EMAIL_ACTIVE", true);
        Email::setSender(TestEmailSender::class);
        EmailQueue::add($this->content(), self::SendTo);
        $email = EmailQueue::getAllUnsent()[0];

        EmailQueue::send($email, sendAlways: true);

        $this->assertSame(
            EmailResult::Sent,
            EmailQueue::getByID($email->id)->emailResult,
        );
        $this->assertSame(self::SendTo, TestEmailSender::getLast()["toEmail"]);
    }

    #[DataProvider("providerLayouts")]
    public function testAnEmailGoesOutInItsLayout(bool $withLayout): void {
        $this->setConfig("EMAIL_ACTIVE", true);
        Email::setSender(TestEmailSender::class);
        EmailQueue::addEmail(EmailCode::Test, self::SendTo, "A subject", "A message", withoutLayout: !$withLayout);

        EmailQueue::send(EmailQueue::getAllUnsent()[0], sendAlways: true);

        // The layout of this repository is an HTML table, which an email without it never has
        $body = TestEmailSender::getLast()["body"];
        $this->assertStringContainsString("A message", $body);
        $this->assertSame($withLayout, str_contains($body, "<table"));
    }

    public function testASendToNobodyHasNoEmails(): void {
        // The row is there with an empty list, which add() would have refused,
        // so the send has nothing to walk over and marks it as such
        EmailQueue::add($this->content(), self::SendTo);
        $email = EmailQueue::getAllUnsent()[0];
        $this->query(
            "UPDATE `email_queue` SET `sendTo` = '[]' WHERE `EMAIL_QUEUE_ID` = {$email->id}",
        );

        EmailQueue::send(EmailQueue::getByID($email->id), sendAlways: false);

        $this->assertSame(EmailResult::NoEmails, EmailQueue::getByID($email->id)->emailResult);
    }

    public function testSendingAllEmptiesTheQueue(): void {
        EmailQueue::add($this->content(), self::SendTo);
        EmailQueue::add($this->content(), "other@framework.test");

        EmailQueue::sendAll();

        $this->assertCount(0, EmailQueue::getAllUnsent());
    }

    public function testTheUnsentAreTheOnesOfThisEnvironment(): void {
        EmailQueue::add($this->content(), self::SendTo);
        EmailQueue::add($this->content(), "other@framework.test");
        $this->query("UPDATE `email_queue` SET `env` = 'production' WHERE `sendTo` LIKE '%other%'");

        $unsent = EmailQueue::getAllUnsent();
        $this->assertCount(1, $unsent);
        $this->assertSame("local", $unsent[0]->env);
    }

    public function testSendingAnEmptyQueueIsFine(): void {
        EmailQueue::sendAll();

        $this->assertSame(0, EmailQueue::getEntityTotal());
    }

    public function testTheConfigLimitCapsTheQueue(): void {
        $this->setConfig("EMAIL_LIMIT", 1);
        EmailQueue::add($this->content(), self::SendTo);
        EmailQueue::add($this->content(), "other@framework.test");

        $this->assertCount(1, EmailQueue::getAllUnsent());

        // A limit of zero is the one of this repository, and means no limit
        $this->setConfig("EMAIL_LIMIT", 0);
        $this->assertCount(2, EmailQueue::getAllUnsent());
    }



    public function testMarkingAsSentWritesTheTime(): void {
        EmailQueue::add($this->content(), self::SendTo);
        $emailQueueID = EmailQueue::getAllUnsent()[0]->id;

        EmailQueue::markAsSent($emailQueueID, EmailResult::Sent);

        $email = EmailQueue::getByID($emailQueueID);
        $this->assertSame(EmailResult::Sent, $email->emailResult);
        $this->assertTrue($email->sentTime->isNotEmpty());
    }

    public function testMarkingAsNotSentRequeuesIt(): void {
        EmailQueue::add($this->content(), self::SendTo);
        $emailQueueID = EmailQueue::getAllUnsent()[0]->id;
        EmailQueue::markAsSent($emailQueueID, EmailResult::Sent);
        $this->assertCount(0, EmailQueue::getAllUnsent());

        EmailQueue::markAsNotSent($emailQueueID);

        $email = EmailQueue::getByID($emailQueueID);
        $this->assertSame(EmailResult::NotProcessed, $email->emailResult);
        $this->assertTrue($email->sentTime->isEmpty());
        $this->assertCount(1, EmailQueue::getAllUnsent());
    }

    public function testSeveralAreRequeuedAtOnce(): void {
        EmailQueue::add($this->content(), self::SendTo, sendNow: true);
        EmailQueue::add($this->content(), "other@framework.test", sendNow: true);
        $emailQueueIDs = EmailQueue::getEmailQueueIDs();

        EmailQueue::markAsNotSent($emailQueueIDs);

        $this->assertCount(2, EmailQueue::getAllUnsent());
    }



    /**
     * An email queued some days back, and whether the delete reaches it
     * @param int  $days
     * @param bool $survives
     * @return void
     */
    #[DataProvider("providerDeleteOld")]
    public function testTheOldEmailsAreDeleted(int $days, bool $survives): void {
        EmailQueue::add($this->content(), self::SendTo);
        $emailQueueID = EmailQueue::getAllUnsent()[0]->id;
        $this->query(
            "UPDATE `email_queue` SET `createdTime` = UNIX_TIMESTAMP() - $days * 86400 " .
            "WHERE `EMAIL_QUEUE_ID` = $emailQueueID",
        );

        EmailQueue::deleteOld();

        $this->assertSame($survives, EmailQueue::exists($emailQueueID));
    }

    /**
     * @return array<string,array{int,bool}>
     */
    public static function providerDeleteOld(): array {
        return [
            "older than the 90 of the config" => [ 91, false ],
            "younger than it"                 => [ 89, true ],
        ];
    }

    public function testTheListIsSearched(): void {
        EmailQueue::add($this->content(), self::SendTo);
        EmailQueue::add($this->content(), "other@framework.test");

        $request = new EmailQueueRequest(search: "other@");
        $this->assertSame(1, EmailQueue::getTotal($request));
        $this->assertSame(
            [ "other@framework.test" ],
            EmailQueue::getList($request)[0]->sendTo->toStrings(),
        );
    }

    public function testTheListIsFilteredByResult(): void {
        EmailQueue::add($this->content(), self::SendTo, sendNow: true);
        EmailQueue::add($this->content(), "other@framework.test");

        $request = new EmailQueueRequest(results: [ EmailResult::NotProcessed->name ]);
        $this->assertSame(1, EmailQueue::getTotal($request));
    }

    public function testTheListIsFilteredByData(): void {
        EmailQueue::add($this->content(), self::SendTo, dataID: 42);
        EmailQueue::add($this->content(), "other@framework.test", dataID: 7);

        $this->assertSame(1, EmailQueue::getTotal(new EmailQueueRequest(dataID: 42)));
        $this->assertSame(2, EmailQueue::getTotal(new EmailQueueRequest()));
    }



    public function testTheUnsentIDsAreTheOnesSinceTheTimeOldestFirst(): void {
        EmailQueue::add($this->content(), self::SendTo);
        EmailQueue::add($this->content(), "older@framework.test");
        EmailQueue::add($this->content(), "sent@framework.test", sendNow: true);
        [ $newID, $olderID, $sentID ] = EmailQueue::getEmailQueueIDs();
        $this->query(
            "UPDATE `email_queue` SET `sendTime` = UNIX_TIMESTAMP() - 7200 " .
            "WHERE `EMAIL_QUEUE_ID` = $olderID",
        );

        $this->assertSame([ $newID ], EmailQueue::getUnsentIDs(Date::now()->subtract(hours: 1)));
        $this->assertSame(
            [ $olderID, $newID ],
            EmailQueue::getUnsentIDs(Date::now()->subtract(hours: 3)),
        );
        $this->assertNotContains($sentID, EmailQueue::getUnsentIDs(Date::now()->subtract(hours: 3)));
    }

    /**
     * Which Email is sent alone, whether it is sent and the result it is left with
     * @param string      $which
     * @param bool        $isSent
     * @param EmailResult $expected
     * @return void
     */
    #[DataProvider("providerSendOne")]
    public function testOneEmailIsSentAlone(string $which, bool $isSent, EmailResult $expected): void {
        EmailQueue::add($this->content(), self::SendTo, sendNow: $which === "sent");
        $emailQueueID = EmailQueue::getEmailQueueIDs()[0];
        if ($which === "sent") {
            EmailQueue::markAsSent($emailQueueID, EmailResult::Sent);
        }
        if ($which === "production" || $which === "no env") {
            $env = $which === "production" ? "production" : "";
            $this->query("UPDATE `email_queue` SET `env` = '$env'");
        }
        $sendID = $which === "missing" ? $emailQueueID + 1 : $emailQueueID;

        $this->assertSame($isSent, EmailQueue::sendOne($sendID));
        $this->assertSame($expected, EmailQueue::getByID($emailQueueID)->emailResult);
    }

    /**
     * @return array<string,array{string,bool,EmailResult}>
     */
    public static function providerSendOne(): array {
        return [
            "one not sent is sent"        => [ "unsent", true, EmailResult::InactiveSend ],
            "one already sent is left"    => [ "sent", false, EmailResult::Sent ],
            "one that is not there fails" => [ "missing", false, EmailResult::NotProcessed ],
            "one of production is left"   => [ "production", false, EmailResult::NotProcessed ],
            "one without an env is left"  => [ "no env", false, EmailResult::NotProcessed ],
        ];
    }
}
