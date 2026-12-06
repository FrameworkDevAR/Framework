<?php
namespace Tests\Email;

use Framework\Email\EmailContent;
use Framework\Email\EmailMessage;
use Framework\System\EmailCode;

use Tests\Email\Fixture\TestEmail;
use Tests\LiveTestCase;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The Email Contents, the text of each email in each language
 *
 * The texts come from the Email Messages, and the build of this repository has
 * none, so the migration is given the one of the tests, whose code is Test.
 */
class EmailContentLiveTest extends LiveTestCase {

    protected function setUp(): void {
        parent::setUp();
        $this->migrateOnce();

        $this->query("DELETE FROM `email_content`");
    }

    protected function tearDown(): void {
        TestEmail::$version = 0;
    }

    /**
     * Runs the migration with the given Email Messages, which prints what it did
     * @param array<string,class-string<EmailMessage>> $messages Optional.
     * @return string
     */
    private function migrateMessages(array $messages = [ "Test" => TestEmail::class ]): string {
        ob_start();
        try {
            EmailContent::migrateContents($messages);
        } finally {
            $output = ob_get_clean();
        }
        return (string)$output;
    }



    public function testAnEmailMessageBecomesARow(): void {
        $this->assertStringContainsString("Updated 1 emails", $this->migrateMessages());

        $content = EmailContent::get(EmailCode::Test, "en");
        $this->assertSame("Hello {{name}}", $content->subject);
        $this->assertSame("Hello <b>{{name}}</b>!\n\nWelcome to {{site}}.", $content->message);
        $this->assertSame("An email of the tests", $content->description);
        $this->assertSame("English", $content->languageName);
        $this->assertSame(0, $content->version);
        $this->assertSame(1, $content->position);
    }

    public function testThereIsNothingToUpdate(): void {
        // The migration of the build finds no Email Messages here
        ob_start();
        try {
            EmailContent::migrateData();
        } finally {
            $output = (string)ob_get_clean();
        }

        $this->assertStringContainsString("No emails updated", $output);
        $this->assertFalse(EmailContent::get(EmailCode::Test, "en")->exists());
    }

    /**
     * The version of the class and the one its row was left with, and what the row holds
     * after the class is migrated again
     * @param int    $classVersion
     * @param int    $rowVersion
     * @param string $subject
     * @param int    $version
     * @return void
     */
    #[DataProvider("providerVersions")]
    public function testTheVersionSaysWhichTextIsKept(
        int $classVersion,
        int $rowVersion,
        string $subject,
        int $version,
    ): void {
        TestEmail::$version = $classVersion;
        $this->migrateMessages();
        $this->query("UPDATE `email_content` SET `subject` = 'Edited', `version` = $rowVersion");

        $this->migrateMessages();

        $content = EmailContent::get(EmailCode::Test, "en");
        $this->assertSame($subject, $content->subject);
        $this->assertSame($version, $content->version);
        $this->assertSame(1, EmailContent::getEntityTotal());
    }

    /**
     * @return array<string,array{int,int,string,int}>
     */
    public static function providerVersions(): array {
        return [
            "with no version the class is written again" => [ 0, 3, "Hello {{name}}", 0 ],
            "a lower one is replaced by the class"       => [ 2, 1, "Hello {{name}}", 2 ],
            "the same one is kept"                       => [ 2, 2, "Edited", 2 ],
            "a higher one is kept"                       => [ 2, 3, "Edited", 3 ],
        ];
    }

    /**
     * The version of the class and the texts given, and what the row holds after the edit
     * @param int    $classVersion
     * @param string $subject
     * @param bool   $isEdited
     * @param string $expected
     * @param int    $version
     * @return void
     */
    #[DataProvider("providerEdit")]
    public function testAContentWithAVersionIsEdited(
        int $classVersion,
        string $subject,
        bool $isEdited,
        string $expected,
        int $version,
    ): void {
        TestEmail::$version = $classVersion;
        $this->migrateMessages();
        $content = EmailContent::get(EmailCode::Test, "en");

        $this->assertSame($isEdited, EmailContent::edit($content->id, $subject, $content->message));

        $content = EmailContent::get(EmailCode::Test, "en");
        $this->assertSame($expected, $content->subject);
        $this->assertSame($version, $content->version);
    }

    /**
     * @return array<string,array{int,string,bool,string,int}>
     */
    public static function providerEdit(): array {
        return [
            "one with no version is left alone" => [ 0, "Edited", false, "Hello {{name}}", 0 ],
            "a change raises the version"       => [ 2, "Edited", true, "Edited", 3 ],
            "the same texts leave it as it was" => [ 2, "Hello {{name}}", true, "Hello {{name}}", 2 ],
        ];
    }

    public function testTheReplyToIsEditedWithoutAVersion(): void {
        TestEmail::$version = 2;
        $this->migrateMessages();
        $content = EmailContent::get(EmailCode::Test, "en");

        EmailContent::edit($content->id, $content->subject, $content->message, "reply@framework.test");
        $content = EmailContent::get(EmailCode::Test, "en");
        $this->assertSame("reply@framework.test", $content->replyTo);
        $this->assertSame(2, $content->version);

        // Not given, it is kept
        EmailContent::edit($content->id, "Edited", $content->message);
        $content = EmailContent::get(EmailCode::Test, "en");
        $this->assertSame("reply@framework.test", $content->replyTo);
        $this->assertSame(3, $content->version);
    }

    public function testAContentThatIsNotThereIsNotEdited(): void {
        $this->assertFalse(EmailContent::edit(0, "Edited", "Edited"));
    }

    public function testAnEmailThatIsGoneIsRemoved(): void {
        $this->migrateMessages();
        $this->migrateMessages([]);

        $this->assertSame(0, EmailContent::getEntityTotal());
    }

    public function testALanguageFallsBackToTheRoot(): void {
        $this->migrateMessages();

        // Only en is set up here, and it is the root, so asking in any other
        // language comes back with it rather than with nothing
        $this->assertSame("Hello {{name}}", EmailContent::get(EmailCode::Test, "pt")->subject);
    }

    public function testNoCodeAtAllFindsNothing(): void {
        // The condition of an Enum drops the case that has no value, which
        // would leave the query asking for every code, so the code is looked
        // up by its name instead
        $this->migrateMessages();

        $this->assertFalse(EmailContent::get(EmailCode::None, "en")->exists());
    }



    /**
     * A message as it is written, and the HTML it is rendered into
     * @param string $message
     * @param string $expected
     * @return void
     */
    #[DataProvider("providerRender")]
    public function testTheMessageIsRendered(string $message, string $expected): void {
        $this->assertSame($expected, EmailContent::render($message));
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function providerRender(): array {
        return [
            "a line break"          => [ "One\nTwo", "One<br>Two" ],
            "a paragraph"           => [ "One\n\nTwo", "One<br><br>Two" ],
            "three breaks are two"  => [ "One\n\n\nTwo", "One<br><br>Two" ],
            "four breaks are two"   => [ "One\n\n\n\nTwo", "One<br><br>Two" ],
            "html is left as it is" => [ "<p>One</p>\n\n<p>Two</p>", "<p>One</p>\n\n<p>Two</p>" ],
            "html of an editor"     => [ "<p>One</p>\n<p>Two<br>\nThree</p>", "<p>One</p>\n<p>Two<br>\nThree</p>" ],
            "one html paragraph"    => [ "<p>One\nTwo</p>", "<p>One\nTwo</p>" ],
            "an empty paragraph"    => [ "<p></p>\n\n<p>One</p>", "\n\n<p>One</p>" ],
            "text with a bold"      => [ "<b>One</b>\n\nTwo", "<b>One</b><br><br>Two" ],
            "text with a link"      => [ "<a href=\"#\">One</a>\nTwo", "<a href=\"#\">One</a><br>Two" ],
            "html of a list"        => [ "<ul>\n<li>One</li>\n</ul>", "<ul>\n<li>One</li>\n</ul>" ],
            "nothing"               => [ "", "" ],
        ];
    }

    /**
     * A message as it is stored, and the HTML an editor is given
     * @param string $message
     * @param string $expected
     * @return void
     */
    #[DataProvider("providerToEditorHtml")]
    public function testTheMessageIsGivenToAnEditor(string $message, string $expected): void {
        $this->assertSame($expected, EmailContent::toEditorHtml($message));
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function providerToEditorHtml(): array {
        return [
            "a line"                => [ "One", "<p>One</p>" ],
            "a line break"          => [ "One\nTwo", "<p>One<br>Two</p>" ],
            "two paragraphs"        => [ "One\n\nTwo", "<p>One</p>\n\n<p>Two</p>" ],
            "extra empty lines"     => [ "One\n\n\n\nTwo\n", "<p>One</p>\n\n<p>Two</p>" ],
            "html is left as it is" => [ "<p>One</p>\n<p>Two</p>", "<p>One</p>\n<p>Two</p>" ],
            "text with a bold"      => [ "<b>One</b>\n\nTwo", "<p><b>One</b></p>\n\n<p>Two</p>" ],
            "nothing"               => [ "", "" ],
        ];
    }

    public function testTheMessageIsFilledIn(): void {
        $this->assertSame(
            "Hello Ana",
            EmailContent::render("Hello {{name}}", [ "name" => "Ana" ]),
        );
    }
}
