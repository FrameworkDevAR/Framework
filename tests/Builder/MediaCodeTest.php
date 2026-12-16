<?php
namespace Tests\Builder;

use Framework\Builder\Builder;
use Framework\Database\Builder\MediaCode;
use Framework\Database\Model\Field;
use Framework\Database\Model\FieldType;
use Framework\Database\SchemaModel;
use Framework\Discovery\Package;
use Framework\File\Storage;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use ReflectionMethod;

/**
 * The Media Code, which writes the class that puts a file into a column
 */
class MediaCodeTest extends TestCase {

    public static function setUpBeforeClass(): void {
        $method = new ReflectionMethod(Builder::class, "loadTemplates");
        $method->invoke(null);
    }

    /**
     * Builds a model with one file field of the given type
     * @param FieldType $type
     * @param bool      $jsonFiles Optional.
     * @param bool      $withOwner Optional.
     * @return SchemaModel
     */
    private function modelWithFile(
        FieldType $type,
        bool $jsonFiles = false,
        bool $withOwner = false,
    ): SchemaModel {
        $fields = [
            Field::create(name: "crateID", type: FieldType::Number, isID: true),
            Field::create(name: "image", type: $type),
        ];
        if ($withOwner) {
            $fields[] = Field::create(name: "clientID", dbName: "CLIENT_ID", type: FieldType::Number);
        }

        // Set on the field rather than asked of create(), the same as the
        // attribute does when the build reads a model
        $fields[1]->isFile    = true;
        $fields[1]->jsonFiles = $jsonFiles;
        $fields[1]->fileOwner = $withOwner ? "clientID" : "";

        return new SchemaModel(
            name:       "Crate",
            namespace:  "Tests\\Builder\\Generated",
            mainFields: $fields,
        );
    }



    /**
     * A file field, and how the generated code is told to write it
     * @param FieldType $type
     * @param bool      $jsonFiles
     * @param string    $expected  The one of the three flags that is set
     * @return void
     */
    #[DataProvider("providerFileFields")]
    public function testTheFieldSaysHowItIsWritten(
        FieldType $type,
        bool $jsonFiles,
        string $expected,
    ): void {
        $fields = MediaCode::getFields([ $this->modelWithFile($type, jsonFiles: $jsonFiles) ]);

        $this->assertCount(1, $fields);
        foreach ([ "isSet", "isReplace", "isJSON" ] as $flag) {
            $this->assertSame($flag === $expected, $fields[0][$flag], "$flag on a $expected field");
        }
    }

    /**
     * A file named inside text is replaced where it is written; one in a json
     * list is rewritten through that list; anything else is the whole value
     * @return array<string,array{FieldType,bool,string}>
     */
    public static function providerFileFields(): array {
        return [
            "a string column"    => [ FieldType::String, false, "isSet" ],
            "a text column"      => [ FieldType::Text, false, "isReplace" ],
            "a long text column" => [ FieldType::LongText, false, "isReplace" ],
            "a json column"      => [ FieldType::JSON, false, "isReplace" ],
            "a json of files"    => [ FieldType::JSON, true, "isJSON" ],
            "text holding files" => [ FieldType::Text, true, "isJSON" ],
        ];
    }

    public function testTheFieldIsNamedWithItsModel(): void {
        $fields = MediaCode::getFields([ $this->modelWithFile(FieldType::String) ]);

        $this->assertSame("Crate", $fields[0]["name"]);
        $this->assertSame("crateQuery", $fields[0]["query"]);
        $this->assertSame("crate", $fields[0]["tableName"]);
        $this->assertSame("image", $fields[0]["fieldName"]);
    }

    public function testAFieldThatHoldsNoFileIsPassedOver(): void {
        $model = new SchemaModel(
            name:       "Crate",
            namespace:  "Tests\\Builder\\Generated",
            mainFields: [ Field::create(name: "name", type: FieldType::String) ],
        );

        $this->assertSame([], MediaCode::getFields([ $model ]));
    }

    public function testEveryModelIsWalked(): void {
        $fields = MediaCode::getFields([
            $this->modelWithFile(FieldType::String),
            $this->modelWithFile(FieldType::Text),
        ]);

        $this->assertCount(2, $fields);
        $this->assertTrue($fields[0]["isSet"]);
        $this->assertTrue($fields[1]["isReplace"]);
    }

    public function testNoModelsMeanNoFields(): void {
        $this->assertSame([], MediaCode::getFields([]));
    }





    /**
     * Renders the class for a model with one file field of the given type
     * @param FieldType $type
     * @param bool      $jsonFiles Optional.
     * @return string
     */
    private function codeFor(FieldType $type, bool $jsonFiles = false): string {
        $fields   = MediaCode::getFields([ $this->modelWithFile($type, jsonFiles: $jsonFiles) ]);
        $hasText  = false;
        $hasWhole = false;
        $hasJSON  = false;
        foreach ($fields as $field) {
            if ($field["isReplace"]) {
                $hasText = true;
            }
            if ($field["isWhole"]) {
                $hasWhole = true;
            }
            if ($field["isJSON"]) {
                $hasJSON = true;
            }
        }

        return Builder::render("MediaSchema", [
            "fields"     => $fields,
            "hasFields"  => count($fields) > 0,
            "hasReplace" => true,
            "hasText"    => $hasText,
            "hasWhole"   => $hasWhole,
            "hasJSON"    => $hasJSON,
            "total"      => count($fields),
        ]);
    }

    public function testAJsonOfFilesAsksForTheConditionWhole(): void {
        // The condition binds a value and has no column of its own, so it is
        // given as an Expression, which is what took the place of whereExp
        $code = $this->codeFor(FieldType::JSON, jsonFiles: true);

        $this->assertStringContainsString("use Framework\\Database\\Query\\Exp;", $code);
        $this->assertStringContainsString('->where(Exp::jsonValid("`image`"))', $code);
        $this->assertStringContainsString(
            '->where(Exp::jsonSearch("`image`", $old)->isNotNull())',
            $code,
        );
        $this->assertStringNotContainsString("whereExp", $code);
    }

    public function testTheFilesInsideADirectoryChangeWithIt(): void {
        // A Directory renamed, moved or deleted takes the Files inside it along, matching
        // only the start of the path and with its case, not any text that is like it
        $code = $this->codeFor(FieldType::String);

        $this->assertStringContainsString('Assign::replacePrefix($oldDir, $newDir)', $code);
        $this->assertSame(2, substr_count(
            $code,
            '->where(Exp::create("LEFT(`image`, ?)", $length), Op::Equal, $oldDir, caseSensitive: true)',
        ));
    }

    public function testAPathInsideATextIsReplacedWithBothSlashes(): void {
        // A JSON saved by the Desktop keeps its slashes and an older one escapes them, so the
        // quoted Path is looked for both ways, with the Files of a Directory too
        $code = $this->codeFor(FieldType::JSON);

        $this->assertStringContainsString('self::getTexts($old, $new, withDir: true)', $code);
        $this->assertStringContainsString('self::getTexts($old, "")', $code);
        $this->assertStringContainsString('foreach ([ "/", "\\\\/" ] as $slash)', $code);
        $this->assertSame(2, substr_count(
            $code,
            '->where(Exp::create("LOCATE(?, `image`)", $oldText), Op::GreaterThan, 0)',
        ));
        $this->assertStringNotContainsString("Op::Like", $code);
    }

    public function testAPathInsideTheHtmlOfAJsonIsReplaced(): void {
        // The quotes of the html are escaped in the JSON, so the Path ends with a backslash
        $code = $this->codeFor(FieldType::JSON);

        $this->assertStringContainsString(
            '$result[] = [ "\"$oldText\\\\\"", "\"$newText\\\\\"" ];',
            $code,
        );
    }

    /**
     * A file field, and whether its whole value can be a Path besides naming one inside
     * @param FieldType $type
     * @param bool      $jsonFiles
     * @param bool      $expected
     * @return void
     */
    #[DataProvider("providerWholeFields")]
    public function testATextCanBeJustThePath(
        FieldType $type,
        bool $jsonFiles,
        bool $expected,
    ): void {
        $fields = MediaCode::getFields([ $this->modelWithFile($type, jsonFiles: $jsonFiles) ]);
        $code   = $this->codeFor($type, jsonFiles: $jsonFiles);

        // The File and the ones of a Directory, when it is replaced and when it is removed,
        // and only in a text that ends like a File, so a written one is left as it is
        $this->assertSame($expected, $fields[0]["isWhole"]);
        $this->assertSame(
            $expected ? 4 : 0,
            substr_count($code, '->where(Exp::create("`image` $isPath"))'),
        );
        $this->assertSame($expected ? 2 : 0, substr_count($code, "\$isPath = \"REGEXP"));
    }

    /**
     * @return array<string,array{FieldType,bool,bool}>
     */
    public static function providerWholeFields(): array {
        return [
            "a string column"    => [ FieldType::String, false, false ],
            "a text column"      => [ FieldType::Text, false, true ],
            "a long text column" => [ FieldType::LongText, false, true ],
            "a json column"      => [ FieldType::JSON, false, false ],
            "text holding files" => [ FieldType::Text, true, false ],
        ];
    }

    public function testTheRowsAreTheOnesOfTheOwner(): void {
        // Each ID has its own Media, with the same Paths as the others, so a Path only
        // changes in the rows of the ID that the File is in
        $fields = MediaCode::getFields([ $this->modelWithFile(FieldType::String, withOwner: true) ]);

        $this->assertTrue($fields[0]["hasOwner"]);
        $this->assertSame("`CLIENT_ID` = ?", $fields[0]["ownerWhere"]);
    }

    public function testAModelWithoutTheOwnerChangesEveryRow(): void {
        $fields = MediaCode::getFields([ $this->modelWithFile(FieldType::String) ]);

        $this->assertFalse($fields[0]["hasOwner"]);
        $this->assertSame("", $fields[0]["ownerWhere"]);
    }

    public function testTheOwnerIsAskedInEveryUpdate(): void {
        $fields = MediaCode::getFields([ $this->modelWithFile(FieldType::JSON, withOwner: true) ]);
        $code   = Builder::render("MediaSchema", [
            "fields"     => $fields,
            "hasFields"  => true,
            "hasReplace" => true,
            "hasText"    => true,
            "hasWhole"   => false,
            "hasJSON"    => false,
            "total"      => 1,
        ]);

        $this->assertStringContainsString("int \$id = 0", $code);
        $this->assertSame(2, substr_count(
            $code,
            '->where(Exp::create("`CLIENT_ID` = ?", $id), condition: $id > 0)',
        ));
    }

    public function testAFieldThatIsNotATextHasNoTexts(): void {
        $code = $this->codeFor(FieldType::String);

        $this->assertStringNotContainsString("getTexts", $code);
    }

    public function testAFieldThatIsNoJsonAsksForNoJsonExpression(): void {
        $code = $this->codeFor(FieldType::String);

        $this->assertStringNotContainsString("Exp::json", $code);
        $this->assertStringNotContainsString("Assign::json", $code);
    }
    public function testTheGeneratedCodeParses(): void {
        // It writes into the build directory, which is gitignored and holds
        // what ./framework build already put there
        ob_start();
        $written = MediaCode::generateCode();
        ob_get_clean();

        $this->assertSame(1, $written);

        $code = Storage::readFile(Package::getBuildPath(), "MediaSchema.php");
        $this->assertNotSame("", $code);
        $this->assertStringContainsString("class MediaSchema", $code);

        $error = null;
        try {
            token_get_all($code, TOKEN_PARSE);
        } catch (\ParseError $e) {
            $error = $e->getMessage();
        }
        $this->assertNull($error, "the media schema does not parse: $error");
    }

    public function testThereIsNothingToDestroy(): void {
        // The class is written into the build directory, which the build empties
        $this->assertSame(1, MediaCode::destroyCode());
    }
}
