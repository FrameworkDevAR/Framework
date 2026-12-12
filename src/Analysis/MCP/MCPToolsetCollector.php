<?php
namespace Framework\Analysis\MCP;

use Framework\MCP\Attr\MCPTool;
use Framework\MCP\Attr\MCPToolset;
use Framework\MCP\MCPBuilder;

use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\InClassNode;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;

/**
 * The MCP Toolset Collector
 * @phpstan-type ToolsetData array{
 *   prefix:    string,
 *   title:     string,
 *   className: string,
 *   isDefault: bool,
 *   hasTools:  bool,
 *   file:      string,
 *   line:      int,
 * }
 * @implements Collector<InClassNode,ToolsetData>
 */
class MCPToolsetCollector implements Collector {

    /**
     * Returns the type of node this collector is interested in
     * @return class-string<InClassNode>
     */
    #[\Override]
    public function getNodeType(): string {
        return InClassNode::class;
    }

    /**
     * Processes the node and returns the data of its Toolset, if it has one
     * @param InClassNode $node
     * @param Scope       $scope
     * @return ToolsetData|null
     */
    #[\Override]
    public function processNode(Node $node, Scope $scope): array|null {
        $class     = $node->getOriginalNode();
        $className = $node->getClassReflection()->getName();

        foreach ($class->attrGroups as $group) {
            foreach ($group->attrs as $attr) {
                if ($attr->name->toString() !== MCPToolset::class) {
                    continue;
                }

                $title  = $this->getArgument($attr->args, "title", 0);
                $prefix = MCPBuilder::getClassPrefix($className);
                if ($title !== "") {
                    $prefix = MCPBuilder::getToolsetName($title);
                }

                // A Toolset that only repeats the title the Class already gives is not needed
                $isDefault = $title === "" || $title === MCPBuilder::getClassTitle($className);
                return [
                    "prefix"    => $prefix,
                    "title"     => $title,
                    "className" => $className,
                    "isDefault" => $isDefault,
                    "hasTools"  => $this->hasTools($class),
                    "file"      => $scope->getFile(),
                    "line"      => $attr->getStartLine(),
                ];
            }
        }
        return null;
    }

    /**
     * Returns the text of the given Argument, by its name or its position
     * @param array<int,Arg|mixed> $args
     * @param string               $name
     * @param int                  $position
     * @return string
     */
    private function getArgument(array $args, string $name, int $position): string {
        foreach ($args as $index => $arg) {
            if (!$arg instanceof Arg || !$arg->value instanceof String_) {
                continue;
            }
            $isNamed = $arg->name !== null && $arg->name->toString() === $name;
            $isAt    = $arg->name === null && $index === $position;
            if ($isNamed || $isAt) {
                return $arg->value->value;
            }
        }
        return "";
    }

    /**
     * Returns true if the given Class has a method with the MCP Tool Attribute
     * @param ClassLike $class
     * @return bool
     */
    private function hasTools(ClassLike $class): bool {
        foreach ($class->stmts as $stmt) {
            if (!$stmt instanceof ClassMethod) {
                continue;
            }
            foreach ($stmt->attrGroups as $group) {
                foreach ($group->attrs as $attr) {
                    if ($attr->name->toString() === MCPTool::class) {
                        return true;
                    }
                }
            }
        }
        return false;
    }
}
