<?php
namespace Tests\Analysis\Fixture\MCP;

use Framework\Auth\Schema\CredentialDeviceRequest;
use Framework\MCP\Attr\MCPTool;
use Framework\System\Access;

class Tools {

    /**
     * Lists the Devices
     * @param CredentialDeviceRequest $request
     * @mcp-param playerID The Player of the Device
     * @mcp-param deviceID Required. The Device
     * @mcp-param amount
     * @return void
     * @mcp-return list The Devices
     */
    #[MCPTool(Access::API)]
    public static function getAll(CredentialDeviceRequest $request): void {
    }

    /**
     * Gets a Device
     * @param CredentialDeviceRequest $request
     * @mcp-param missing  Not in the Request
     * @mcp-param playerID
     * @mcp-param deviceID required the Device
     * @return void
     */
    #[MCPTool(Access::API)]
    public static function getOne(CredentialDeviceRequest $request): void {
    }

    /**
     * @param CredentialDeviceRequest $request
     * @return void
     */
    #[MCPTool(Access::API)]
    public static function undescribed(CredentialDeviceRequest $request): void {
    }

    /**
     * Not a Tool
     * @param CredentialDeviceRequest $request
     * @mcp-param playerID The Player
     * @return void
     */
    public static function notTool(CredentialDeviceRequest $request): void {
    }
}
