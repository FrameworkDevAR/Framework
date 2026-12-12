<?php
namespace Framework\Log;

use Framework\Framework;
use Framework\Application;
use Framework\Builder\Builder;
use Framework\Analysis\Attr\NotTested;
use Framework\Discovery\Package;
use Framework\Database\Query\Assign;
use Framework\Log\Schema\LogErrorSchema;
use Framework\Log\Schema\LogErrorRequest;
use Framework\Log\Schema\LogErrorColumn;
use Framework\Log\Schema\LogErrorQuery;
use Framework\System\Config;
use Framework\Date\Date;
use Framework\Utils\Arrays;
use Framework\Utils\Dictionary;
use Framework\Utils\Strings;

use ErrorException;

/**
 * The Errors Log
 */
class ErrorLog extends LogErrorSchema {

    private static bool   $loaded    = false;
    private static string $framePath = "";
    private static string $basePath  = "";
    private static bool   $isFatal   = false;


    /**
     * Initializes the Log
     * @return bool
     */
    #[NotTested("It registers a global handler")]
    public static function init(): bool {
        if (self::$loaded) {
            return false;
        }

        self::$loaded    = true;
        self::$framePath = Package::getBasePath();
        self::$basePath  = Application::getIndexPath();

        register_shutdown_function("\\Framework\\Log\\ErrorLog::shutdown");
        set_error_handler("\\Framework\\Log\\ErrorLog::handler");
        return true;
    }



    /**
     * Creates the List Query
     * @param LogErrorRequest $request
     * @return LogErrorQuery
     */
    #[\Override]
    protected static function createListQuery(LogErrorRequest $request): LogErrorQuery {
        $query = new LogErrorQuery();
        $query->search([
            LogErrorColumn::Description,
            LogErrorColumn::File,
        ], $request->search);

        $query->createdTime->inPeriod($request);

        if ($request->isResolved === "yes") {
            $query->isResolved->isTrue();
        } elseif ($request->isResolved === "no") {
            $query->isResolved->isFalse();
        }

        // The Desktop always sorts the list, and the Assistant gets the last ones first
        if ($request->orderBy === "") {
            $query->updatedTime->orderByDesc();
        }
        return $query;
    }

    /**
     * Marks the given Error(s) as Resolved
     * @param list<int>|int $logID
     * @return bool
     */
    public static function markResolved(array|int $logID): bool {
        $query = new LogErrorQuery();
        $query->logID->in(Arrays::toInts($logID));
        return self::editEntity($query, isResolved: true);
    }

    /**
     * Deletes the given Error(s)
     * @param list<int>|int $logID
     * @return bool
     */
    public static function delete(array|int $logID): bool {
        $query = new LogErrorQuery();
        $query->logID->in(Arrays::toInts($logID));
        return self::removeEntity($query);
    }

    /**
     * Deletes the items older than some days
     * @return bool
     */
    public static function deleteOld(): bool {
        $days  = Config::getErrorLogDeleteDays();
        $time  = Date::now()->subtract(days: $days);

        $query = new LogErrorQuery();
        $query->createdTime->lessThan($time);
        return self::removeEntity($query);
    }



    /**
     * Handles the PHP Shutdown
     * @return bool
     */
    public static function shutdown(): bool {
        $error = new Dictionary(error_get_last());
        if ($error->isEmpty()) {
            return false;
        }

        // Since PHP 8.5 a fatal error can come with the backtrace it had when it happened,
        // like one that ran out of time, while one that ran out of memory comes without it
        return self::handler(
            $error->getInt("type"),
            $error->getString("message"),
            $error->getString("file"),
            $error->getInt("line"),
            route: Framework::getRoute(),
            trace: $error->getValues("trace"),
        );
    }

    /**
     * Handles the PHP Error
     * @param int         $errorCode
     * @param string      $description
     * @param string      $filePath    Optional.
     * @param int         $line        Optional.
     * @param string      $route       Optional.
     * @param list<mixed> $trace       Optional.
     * @return bool
     */
    public static function handler(
        int $errorCode,
        string $description,
        string $filePath = "",
        int $line = 0,
        string $route = "",
        array $trace = [],
    ): bool {
        if (!self::hasPrimaryKey() || Builder::isBuilding()) {
            return false;
        }

        [ $errorText, $errorLevel ] = self::parseErrorCode($errorCode);

        $filePath    = self::getFilePath($filePath);
        $description = self::getDescription($description);
        [ $description, $backtrace ] = self::getBacktrace($description, $route, $trace);

        $query = new LogErrorQuery();
        $query->errorCode->equal($errorCode);
        $query->file->equalIf($filePath);
        $query->line->equalIf($line);
        $query->description->equal($description);
        $query->backtrace->equal($backtrace);

        if (self::getEntityTotal($query) > 0) {
            $query->updatedTime->orderByDesc();
            $query->limit(1);

            self::editEntity(
                $query,
                amount:      Assign::increase(1),
                isResolved:  false,
                updatedTime: Date::now(),
            );
        } else {
            self::createEntity(
                errorCode:   $errorCode,
                errorText:   $errorText,
                errorLevel:  $errorLevel,
                environment: Application::getEnvironment(),
                file:        $filePath,
                line:        $line,
                description: $description,
                backtrace:   $backtrace,
                amount:      1,
                isResolved:  false,
                updatedTime: Date::now(),
            );
        }
        return true;
    }

    /**
     * Logs a Fatal Error, which is what a trigger_error with an E_USER_ERROR did
     * @param string $description
     * @return void
     * @throws ErrorException When the Error can not be logged.
     */
    public static function fatal(string $description): void {
        // PHP 8.4 deprecated the E_USER_ERROR in trigger_error, which logged a second
        // error for each one. The caller is the file and line that the trigger had
        $caller   = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0] ?? [];
        $filePath = $caller["file"] ?? "";
        $line     = $caller["line"] ?? 0;

        // With the handler the request goes on, as it did with the trigger, and without
        // it, like in the console or when the Log can not be written, the error stops it.
        // The Log is written with a query, so one that fails while logging is not logged
        // again, as PHP did not call the handler again while it was running
        if (self::$loaded && !self::$isFatal) {
            self::$isFatal = true;
            try {
                $isLogged = self::handler(E_USER_ERROR, $description, $filePath, $line);
            } finally {
                self::$isFatal = false;
            }
            if ($isLogged) {
                return;
            }
        }
        throw new ErrorException($description, 0, E_USER_ERROR, $filePath, $line);
    }

    /**
     * Maps an Error Code into an Error word, and log location.
     * @param int $errorCode
     * @return array{string,int}
     */
    private static function parseErrorCode(int $errorCode): array {
        $errorText  = "";
        $errorLevel = 0;

        switch ($errorCode) {
        case E_PARSE:
        case E_ERROR:
        case E_CORE_ERROR:
        case E_COMPILE_ERROR:
        case E_USER_ERROR:
            $errorText  = "Fatal Error";
            $errorLevel = LOG_ERR;
            break;
        case E_WARNING:
        case E_USER_WARNING:
        case E_COMPILE_WARNING:
        case E_RECOVERABLE_ERROR:
            $errorText  = "Warning";
            $errorLevel = LOG_WARNING;
            break;
        case E_NOTICE:
        case E_USER_NOTICE:
            $errorText  = "Notice";
            $errorLevel = LOG_NOTICE;
            break;
        // The E_STRICT constant is deprecated since PHP 8.4, while the servers can still report it
        case 2048:
            $errorText  = "Strict";
            $errorLevel = LOG_NOTICE;
            break;
        case E_DEPRECATED:
        case E_USER_DEPRECATED:
            $errorText  = "Deprecated";
            $errorLevel = LOG_NOTICE;
            break;
        default:
            break;
        }
        return [ $errorText, $errorLevel ];
    }

    /**
     * Returns the File Path
     * @param string $filePath
     * @return string
     */
    private static function getFilePath(string $filePath): string {
        if (Strings::contains($filePath, self::$framePath)) {
            return Strings::replace($filePath, self::$framePath . "/", "framework/");
        }
        return Strings::replace($filePath, self::$basePath . "/", "");
    }

    /**
     * Parses and returns the Description
     * @param string $description
     * @return string
     */
    private static function getDescription(string $description): string {
        $description = Strings::replace($description, [ "'", "`" ], "");
        $description = Strings::replace($description, self::$framePath . "/", "Framework/");
        $description = Strings::replace($description, self::$basePath . "/", "");
        return $description;
    }

    /**
     * Parses and returns the Backtrace
     * @param string      $description
     * @param string      $route       Optional.
     * @param list<mixed> $fatalTrace  Optional.
     * @return array{string,string}
     */
    private static function getBacktrace(
        string $description,
        string $route = "",
        array $fatalTrace = [],
    ): array {
        if (Strings::contains($description, "Stack trace")) {
            $desParts    = Strings::split($description, "Stack trace:\n");
            $description = $desParts[0] ?? $description;
            $stacktrace  = $desParts[1] ?? "";

            $trace     = Strings::split($stacktrace, "\n");
            $trace     = Arrays::reverse($trace);
            $backtrace = "";
            $index     = 1;
            foreach ($trace as $item) {
                if (Strings::startsWith($item, "#") &&
                    !Strings::contains($item, "{main}")
                ) {
                    $line       = Strings::substringAfter($item, " ", useFirst: true);
                    $backtrace .= "#{$index}- $line\n";
                    $index     += 1;
                }
            }
            return [ $description, $backtrace ];
        }

        $backtrace = "";
        $index     = 1;

        // An error that ended the request, like running out of memory, is logged once
        // the script stopped, so its backtrace is only the shutdown, and the Route of
        // the request that the shutdown gives is what tells where it came from
        if ($route !== "") {
            $backtrace = "Route: $route\n";
        }

        // The backtrace of a fatal error is whole, while the one taken here starts with
        // the calls of this Log, which are left out
        $trace = $fatalTrace;
        $last  = 0;
        if (count($trace) === 0) {
            $trace = debug_backtrace();
            $last  = 2;
        }

        for ($i = count($trace) - 1; $i >= $last; $i -= 1) {
            $item     = new Dictionary($trace[$i] ?? []);
            $function = $item->getString("function");
            $file     = "<unknown file>";
            if ($item->hasValue("file")) {
                $file = self::getFilePath($item->getString("file"));
            }

            $line = "<unknown line>";
            if ($item->hasValue("line")) {
                $line = $item->getString("line");
            }

            $backtrace .= "#{$index}- ";
            $backtrace .= "$file ";
            $backtrace .= "($line) ";
            $backtrace .= " -> {$function}()" . "\n";
            $index     += 1;
        }
        return [ $description, $backtrace ];
    }
}
