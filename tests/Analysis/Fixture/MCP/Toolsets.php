<?php
namespace Tests\Analysis\Fixture\MCP;

use Framework\MCP\Attr\MCPTool;
use Framework\MCP\Attr\MCPToolset;
use Framework\System\Access;

#[MCPToolset("Devices")]
class ToolsetRight {
    #[MCPTool(Access::API, "Lists the Devices")]
    public static function search(): void {
    }
}

#[MCPToolset("Empty")]
class ToolsetEmpty {
    public static function helper(): void {
    }
}

#[MCPToolset("Bad: name")]
class ToolsetBadName {
    #[MCPTool(Access::API, "Lists the Bad")]
    public static function search(): void {
    }
}

#[MCPToolset("devices")]
class ToolsetSameName {
    #[MCPTool(Access::API, "Lists the Others")]
    public static function search(): void {
    }
}

#[MCPToolset("Toolset default")]
class ToolsetDefault {
    #[MCPTool(Access::API, "Lists the defaults")]
    public static function search(): void {
    }
}
