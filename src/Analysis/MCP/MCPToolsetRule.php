<?php
namespace Framework\Analysis\MCP;

use Framework\Utils\Strings;

use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Rules\IdentifierRuleError;

use PhpParser\Node;

/**
 * The MCP Toolset Rule
 * @implements Rule<CollectedDataNode>
 */
class MCPToolsetRule implements Rule {

    private const TitlePattern = '/^[a-zA-Z0-9 _-]{1,48}$/';



    /**
     * Returns the type of node this rule is interested in
     * @return class-string<CollectedDataNode>
     */
    #[\Override]
    public function getNodeType(): string {
        return CollectedDataNode::class;
    }

    /**
     * Processes the node and returns an array of errors if any
     * @param CollectedDataNode $node
     * @param Scope             $scope
     * @return list<IdentifierRuleError>
     */
    #[\Override]
    public function processNode(Node $node, Scope $scope): array {
        $names  = [];
        $errors = [];

        foreach ($node->get(MCPToolsetCollector::class) as $fileData) {
            foreach ($fileData as $toolset) {
                $className = $toolset["className"];
                $messages  = [];

                if (!$toolset["hasTools"]) {
                    $messages[] = "The #[MCPToolset] of {$className} is not needed, " .
                        "as it has no MCP Tools.";
                } elseif ($toolset["isDefault"]) {
                    $messages[] = "The #[MCPToolset] of {$className} is not needed, " .
                        "as its title is the one of the Class.";
                }

                // The title is also the name of the Tools, where the clients only take some
                // characters, and two Toolsets with one name make Tools with the same names
                $title  = $toolset["title"];
                $prefix = $toolset["prefix"];
                if ($title !== "" && !Strings::match($title, self::TitlePattern)) {
                    $messages[] = "The title '{$title}' of the #[MCPToolset] of {$className} " .
                        "can only have letters, numbers, spaces, '_' and '-'.";
                }
                if (isset($names[$prefix])) {
                    $messages[] = "The MCP Toolset name '{$prefix}' of {$className} " .
                        "is also the one of {$names[$prefix]}.";
                }
                $names[$prefix] ??= $className;

                foreach ($messages as $message) {
                    $errors[] = RuleErrorBuilder::message($message)
                        ->file($toolset["file"])
                        ->line($toolset["line"])
                        ->identifier("framework.mcpToolset")
                        ->build();
                }
            }
        }
        return $errors;
    }
}
