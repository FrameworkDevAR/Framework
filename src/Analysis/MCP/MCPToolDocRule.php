<?php
namespace Framework\Analysis\MCP;

use Framework\MCP\Attr\MCPTool;
use Framework\MCP\MCPSignature;
use Framework\Utils\Arrays;
use Framework\Utils\Strings;

use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Rules\IdentifierRuleError;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;

/**
 * The MCP Tool Doc Rule
 * @implements Rule<ClassMethod>
 */
class MCPToolDocRule implements Rule {

    private const TagPattern = '/@(mcp-param|mcp-return)[ \t]+(\w+)[ \t]*([^\n]*)/';



    /**
     * Returns the type of node this rule is interested in
     * @return class-string<ClassMethod>
     */
    #[\Override]
    public function getNodeType(): string {
        return ClassMethod::class;
    }

    /**
     * Processes the node and returns an array of errors if any
     * @param ClassMethod $node
     * @param Scope       $scope
     * @return list<IdentifierRuleError>
     */
    #[\Override]
    public function processNode(Node $node, Scope $scope): array {
        $classReflection = $scope->getClassReflection();
        $docComment      = $node->getDocComment();
        if ($classReflection === null) {
            return [];
        }

        $className  = $classReflection->getName();
        $methodName = $node->name->name;
        $isTool     = $this->isTool($node);
        $text       = $docComment?->getText() ?? "";
        $startLine  = $docComment?->getStartLine() ?? $node->getStartLine();
        $tags       = $this->getTags($text, $startLine);

        // The tags only mean something on a Tool, so on any other method they are a mistake
        if (!$isTool) {
            $errors = [];
            foreach ($tags as $tag) {
                $errors[] = $this->error(
                    "The @{$tag["tag"]} of {$methodName}() is only for a method with #[MCPTool].",
                    $tag["line"],
                );
            }
            return $errors;
        }
        $native = $classReflection->getNativeReflection();
        if (!$native->hasMethod($methodName)) {
            return [];
        }

        $method = $native->getMethod($methodName);
        $errors = [];
        if (MCPSignature::getDescription($method) === "") {
            $errors[] = $this->error(
                "The MCP Tool {$methodName}() needs a description in its doc comment.",
                $node->getStartLine(),
            );
        }

        $unknown = MCPSignature::getUnknownParams($method);
        $paging  = array_keys(MCPSignature::getListSchema());
        foreach ($tags as $tag) {
            if ($tag["tag"] !== MCPSignature::ParamTag) {
                continue;
            }

            $name = $tag["name"];
            if (Arrays::contains($unknown, $name)) {
                $errors[] = $this->error(
                    "The Request of the MCP Tool {$methodName}() has no input '{$name}'.",
                    $tag["line"],
                );
            } elseif ($tag["text"] === "" && !Arrays::contains($paging, $name)) {
                $errors[] = $this->error(
                    "The @mcp-param {$name} of {$methodName}() needs a text.",
                    $tag["line"],
                );
            } elseif ($this->isMisspelledRequired($tag["text"])) {
                $errors[] = $this->error(
                    "The @mcp-param {$name} of {$methodName}() must start with 'Required.'.",
                    $tag["line"],
                );
            }
        }
        return $errors;
    }

    /**
     * Returns true if the given Method has the MCP Tool Attribute
     * @param ClassMethod $node
     * @return bool
     */
    private function isTool(ClassMethod $node): bool {
        foreach ($node->attrGroups as $group) {
            foreach ($group->attrs as $attr) {
                $name = $attr->name->toString();
                if ($name === MCPTool::class || Strings::endsWith($name, "\\MCPTool") ||
                    $name === "MCPTool"
                ) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Returns the MCP tags of the given doc comment, with the line of each
     * @param string $text
     * @param int    $startLine
     * @return list<array{tag:string,name:string,text:string,line:int}>
     */
    private function getTags(string $text, int $startLine): array {
        $result = [];
        $flags  = PREG_SET_ORDER | PREG_OFFSET_CAPTURE;
        if (preg_match_all(self::TagPattern, $text, $matches, $flags) === false) {
            return $result;
        }
        foreach ($matches as $match) {
            $offset   = $match[0][1];
            $result[] = [
                "tag"  => $match[1][0],
                "name" => $match[2][0],
                "text" => trim($match[3][0]),
                "line" => $startLine + substr_count(substr($text, 0, $offset), "\n"),
            ];
        }
        return $result;
    }

    /**
     * Returns true if the given Text says that the input is required, but not as the Tools read it
     * @param string $text
     * @return bool
     */
    private function isMisspelledRequired(string $text): bool {
        if (Strings::startsWith($text, MCPSignature::Required)) {
            return false;
        }
        return Strings::startsWith(Strings::toLowerCase($text), "required");
    }

    /**
     * Returns an Error with the given Message at the given Line
     * @param string $message
     * @param int    $line
     * @return IdentifierRuleError
     */
    private function error(string $message, int $line): IdentifierRuleError {
        return RuleErrorBuilder::message($message)
            ->line($line)
            ->identifier("framework.mcpToolDoc")
            ->build();
    }
}
