<?php

declare(strict_types=1);

namespace ForumRewrite\Host;

/**
 * Ends the response so the same request can keep working. One place for the rule, used by push
 * notices and the host check (docs/reference/host_check.md).
 */
final class AfterResponse
{
    /** fastcgi_finish_request() where PHP has it (php-fpm); false elsewhere. */
    public static function finish(): bool
    {
        return function_exists('fastcgi_finish_request') && fastcgi_finish_request();
    }

    /**
     * Sends what is buffered and asks the web server to pass it on. The response needs its own
     * Content-Length and `Connection: close` for a client to treat it as complete. Whether the
     * client really gets it before the request ends depends on the host; HostCheck measures it.
     */
    public static function flush(): void
    {
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }
        flush();
    }
}
