<?php
namespace Framework\MCP\Attr;

use Attribute;

/**
 * The MCP Toolset Attribute
 */
#[Attribute(Attribute::TARGET_CLASS)]
class MCPToolset {

    public string $title;



    /**
     * The MCP Toolset Attribute
     * @param string $title The start of the title and the name of each Tool of the Class.
     */
    public function __construct(string $title) {
        $this->title = $title;
    }
}
