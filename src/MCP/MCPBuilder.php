<?php
namespace Framework\MCP;

use Framework\Analysis\Attr\NotTested;
use Framework\Builder\Builder;
use Framework\Discovery\Discovery;
use Framework\Discovery\Type\DiscoveryBuilder;
use Framework\Discovery\Type\DiscoveryClass;
use Framework\MCP\Attr\MCPTool;
use Framework\MCP\Attr\MCPToolset;
use Framework\MCP\MCPSignature;
use Framework\Discovery\Attr\Priority;
use Framework\Utils\Strings;

use ReflectionClass;

/**
 * The MCP Builder
 * @phpstan-type ToolData array{
 *   className:    string,
 *   method:       string,
 *   requestParam: string,
 *   name:         string,
 *   access:       string,
 *   addSpace:     bool,
 * }
 * @phpstan-type ToolResult array{
 *   hasTools: bool,
 *   tools:    list<ToolData>,
 *   total:    int,
 * }
 */
#[Priority(Priority::Lowest)]
class MCPBuilder implements DiscoveryBuilder {

    private const NamePattern = '/^[a-zA-Z0-9_-]{1,64}$/';



    /**
     * Generates the code
     * @return int
     */
    #[\Override]
    #[NotTested("It generates a file")]
    public static function generateCode(): int {
        $data = self::collectTools(Discovery::findClasses());
        return Builder::generateCode("MCPTools", $data);
    }

    /**
     * Destroys the Code
     * @return int
     */
    #[\Override]
    public static function destroyCode(): int {
        return 1;
    }



    /**
     * Returns the name of a Tool from its Class and its Method, like task_search for TaskMCP
     * @param string $className
     * @param string $methodName
     * @return string
     */
    public static function getToolName(string $className, string $methodName): string {
        $title  = self::getToolset($className)->title ?? "";
        $prefix = self::getClassPrefix($className);
        if ($title !== "") {
            $prefix = self::getToolsetName($title);
        }
        return $prefix . "_" . Strings::toSnakeCase($methodName);
    }

    /**
     * Returns the title of a Tool from its Class and its Method, like Task: Search for TaskMCP
     * @param string $className
     * @param string $methodName
     * @return string
     */
    public static function getToolTitle(string $className, string $methodName): string {
        $prefix = self::getToolset($className)->title ?? "";
        if ($prefix === "") {
            $prefix = self::getClassTitle($className);
        }
        $method = Strings::replace(Strings::toSnakeCase($methodName), "_", " ");
        return $prefix . ": " . Strings::upperCaseFirst($method);
    }

    /**
     * Returns the start of the names of the Tools of the given Class, like task for TaskMCP
     * @param string $className
     * @return string
     */
    public static function getClassPrefix(string $className): string {
        $prefix = Strings::substringAfter($className, "\\");
        return Strings::toSnakeCase(Strings::stripEnd($prefix, "MCP"));
    }

    /**
     * Returns the start of the names of the Tools of a Toolset from its title, like pms_log
     * @param string $title
     * @return string
     */
    public static function getToolsetName(string $title): string {
        $name = Strings::toLowerCase(Strings::trim($title));
        return Strings::replacePattern($name, '/\s+/', "_");
    }

    /**
     * Returns the start of the titles of the Tools of the given Class, like Task for TaskMCP
     * @param string $className
     * @return string
     */
    public static function getClassTitle(string $className): string {
        $prefix = Strings::replace(self::getClassPrefix($className), "_", " ");
        return Strings::upperCaseFirst($prefix);
    }

    /**
     * Returns the Toolset of the given Class, if it has one
     * @param string $className
     * @return MCPToolset|null
     */
    private static function getToolset(string $className): ?MCPToolset {
        if (!class_exists($className)) {
            return null;
        }
        $reflection = new ReflectionClass($className);
        $attribute  = $reflection->getAttributes(MCPToolset::class)[0] ?? null;
        return $attribute?->newInstance();
    }

    /**
     * Collects the Tools from the given Classes
     * @param list<DiscoveryClass> $classes
     * @return ToolResult
     */
    public static function collectTools(array $classes): array {
        $tools = [];
        $names = [];

        foreach ($classes as $class) {
            $methods = $class->getMethods();

            $total = count($tools);
            if (count($methods) > 0 && $total > 0 && isset($tools[$total - 1])) {
                $tools[$total - 1]["addSpace"] = true;
            }

            foreach ($methods as $method) {
                $attributes = $method->getAttributes(MCPTool::class);
                if (!isset($attributes[0])) {
                    continue;
                }

                /** @var MCPTool */
                $tool = $attributes[0]->newInstance();
                $name = $tool->name;
                if ($name === "") {
                    $name = self::getToolName($class->getName(), $method->getName());
                }

                // The clients only accept these names, and a repeated one could not be called
                if (!Strings::match($name, self::NamePattern) || isset($names[$name])) {
                    continue;
                }
                // An Assistant can not know what a Tool without a description is for
                $requestParam = MCPSignature::getArguments($method);
                if ($requestParam === null || MCPSignature::getDescription($method) === "") {
                    continue;
                }

                // A param that the Request does not have is a mistake that would never be sent
                $unknown = MCPSignature::getUnknownParams($method);
                if (count($unknown) > 0) {
                    $inputs = Strings::join($unknown, ", ");
                    print("- Skipping the $name tool, as its Request has no $inputs\n");
                    continue;
                }

                $names[$name] = true;
                $tools[] = [
                    "className"    => $class->getFullyQualifiedName(),
                    "method"       => $method->getName(),
                    "requestParam" => $requestParam,
                    "name"         => "\"$name\"",
                    "access"       => $tool->access->toString(),
                    "addSpace"     => false,
                ];
            }
        }

        // Align the Names
        $length = 0;
        foreach ($tools as $tool) {
            $length = max($length, Strings::length($tool["name"]));
        }
        foreach ($tools as $index => $tool) {
            $tools[$index]["name"] = Strings::padRight($tool["name"], $length);
        }

        $total = count($tools);
        return [
            "hasTools" => $total > 0,
            "tools"    => $tools,
            "total"    => $total,
        ];
    }
}
