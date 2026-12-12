<?php
namespace Tests\Analysis;

use Framework\Analysis\MCP\MCPToolDocRule;
use Framework\Analysis\MCP\MCPToolsetCollector;
use Framework\Analysis\MCP\MCPToolsetRule;

use PHPStan\Collectors\Collector;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The MCP rules
 * @extends RuleTestCase<Rule>
 */
class MCPRulesTest extends RuleTestCase {
    use RuleHelpers;

    private const FixtureGroup = "MCP";


    /**
     * The Toolset rule reads what the collector gathered
     * @return list<Collector>
     */
    #[\Override]
    protected function getCollectors(): array {
        return [ new MCPToolsetCollector() ];
    }


    /**
     * A rule, the files it is run over, and what it has to say about them
     * @param string                  $ruleClass
     * @param list<string>            $fixtures
     * @param list<array{string,int}> $errors
     * @return void
     */
    #[DataProvider("providerRules")]
    public function testTheRuleReportsWhatItIsFor(
        string $ruleClass,
        array $fixtures,
        array $errors,
    ): void {
        $this->rule = $this->makeRule($ruleClass);

        $this->analyse($this->fixtures($fixtures), $errors);
    }

    /**
     * The first Tool is right, and each of the others has something to say
     * @return array<string,array{string,list<string>,list<array{string,int}>}>
     */
    public static function providerRules(): array {
        $fixture = "Tests\\Analysis\\Fixture\\MCP\\";

        return [
            "the doc of the tools" => [ MCPToolDocRule::class, [ "Tools" ], [
                [ "The Request of the MCP Tool getOne() has no input 'missing'.", 26 ],
                [ "The @mcp-param playerID of getOne() needs a text.", 27 ],
                [ "The @mcp-param deviceID of getOne() must start with 'Required.'.", 28 ],
                [ "The MCP Tool undescribed() needs a description in its doc comment.", 39 ],
                [ "The @mcp-param of notTool() is only for a method with #[MCPTool].", 46 ],
            ] ],

            "the toolsets"         => [ MCPToolsetRule::class, [ "Toolsets" ], [
                [ "The #[MCPToolset] of {$fixture}ToolsetEmpty is not needed, as it has no MCP Tools.", 15 ],
                [
                    "The title 'Bad: name' of the #[MCPToolset] of {$fixture}ToolsetBadName can only " .
                    "have letters, numbers, spaces, '_' and '-'.",
                    21,
                ],
                [
                    "The MCP Toolset name 'devices' of {$fixture}ToolsetSameName is also the one " .
                    "of {$fixture}ToolsetRight.",
                    28,
                ],
                [
                    "The #[MCPToolset] of {$fixture}ToolsetDefault is not needed, as its title " .
                    "is the one of the Class.",
                    35,
                ],
            ] ],
        ];
    }
}
