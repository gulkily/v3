<?php

declare(strict_types=1);

namespace ForumRewrite\Host;

/**
 * Runs the three requests of a host check against a site address (HostCheck). Used by
 * `./v3 host check`; the System status button does the same from the browser.
 */
final class HostCheckClient
{
    /**
     * @param (\Closure(string, int): array{body: ?string, ms: int, error: string})|null $get fetches a URL with a timeout in seconds
     * @param (\Closure(int): void)|null $sleep
     */
    public function __construct(private readonly ?\Closure $get = null, private readonly ?\Closure $sleep = null)
    {
    }

    /**
     * @param \Closure(string): void $say progress lines
     * @return array{ok: bool, text: string}
     */
    public function check(string $url, int $timeoutSeconds, \Closure $say): array
    {
        $get = $this->get ?? self::httpGet(...);
        $address = $url . '/api/host_check';

        $say('Asking ' . $address . '?run=1');
        $started = $get($address . '?run=1', $timeoutSeconds);
        if ($started['body'] === null) {
            return self::failed('start the check', $started['error'], $address . '?run=1');
        }
        $fields = self::fields($started['body']);
        if (($fields['Host-Check'] ?? '') === 'wait') {
            return ['ok' => false, 'text' => 'A check ran a moment ago. Try again in ' . ($fields['Retry-After'] ?? '30') . " seconds.\n"];
        }
        if (($fields['Host-Check'] ?? '') !== 'started' || !isset($fields['Token'])) {
            return self::failed('start the check', 'unexpected answer: ' . trim($started['body']), $address . '?run=1');
        }
        $wait = (int) ($fields['Wait-Seconds'] ?? (HostCheck::WAIT_SECONDS + 2));
        $say('Answered in ' . $started['ms'] . ' ms. Waiting ' . $wait . ' seconds for the site to finish its work.');
        // When the answer itself waited for the work, part of the wait is already over.
        ($this->sleep ?? static function (int $seconds): void { sleep($seconds); })(max(1, $wait - intdiv($started['ms'], 1000)));

        $reportAddress = $address . '?token=' . rawurlencode($fields['Token']) . '&elapsed=' . $started['ms'];
        $report = $get($reportAddress, $timeoutSeconds);
        if ($report['body'] === null) {
            return self::failed('read the result', $report['error'], $address);
        }
        $result = self::fields($report['body']);

        return ['ok' => ($result['Host-Check'] ?? '') === 'done', 'text' => $report['body']];
    }

    /** @return array<string, string> */
    public static function fields(string $text): array
    {
        $fields = [];
        foreach (explode("\n", $text) as $line) {
            $parts = explode(': ', $line, 2);
            if (count($parts) === 2) {
                $fields[trim($parts[0])] = trim($parts[1]);
            }
        }

        return $fields;
    }

    /** @return array{ok: bool, text: string} */
    private static function failed(string $step, string $error, string $address): array
    {
        return ['ok' => false, 'text' => "The host check could not " . $step . ".\nDetails:\n  Step: " . $step . "\n  Address: " . $address . "\n  Error: " . $error . "\n"];
    }

    /**
     * One GET over a plain socket. It stops reading at Content-Length, so the time is when the
     * answer was complete, not when the site closed the connection: that difference is what
     * the check measures.
     *
     * @return array{body: ?string, ms: int, error: string}
     */
    private static function httpGet(string $url, int $timeoutSeconds): array
    {
        $parts = parse_url($url);
        $secure = ($parts['scheme'] ?? '') === 'https';
        $host = (string) ($parts['host'] ?? '');
        $port = (int) ($parts['port'] ?? ($secure ? 443 : 80));
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        $start = hrtime(true);
        $elapsed = static fn (): int => (int) round((hrtime(true) - $start) / 1e6);
        $limit = ' (limit ' . $timeoutSeconds . ' s)';
        $context = stream_context_create(['ssl' => ['peer_name' => $host, 'SNI_enabled' => true]]);
        $socket = @stream_socket_client(($secure ? 'ssl://' : 'tcp://') . $host . ':' . $port, $code, $message, $timeoutSeconds, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            return ['body' => null, 'ms' => $elapsed(), 'error' => 'could not connect to ' . $host . ':' . $port . ': ' . trim((string) $message) . $limit];
        }
        try {
            stream_set_timeout($socket, $timeoutSeconds);
            $authority = $host . (isset($parts['port']) ? ':' . $port : '');
            fwrite($socket, 'GET ' . $path . " HTTP/1.1\r\nHost: " . $authority . "\r\nUser-Agent: v3-host-check\r\nAccept: text/plain\r\nConnection: close\r\n\r\n");
            $response = '';
            $length = null;
            $headerEnd = false;
            while (!feof($socket)) {
                $chunk = fread($socket, 8192);
                if ($chunk === false || ($chunk === '' && (stream_get_meta_data($socket)['timed_out'] ?? false))) {
                    return ['body' => null, 'ms' => $elapsed(), 'error' => 'no complete answer' . $limit];
                }
                $response .= $chunk;
                if ($headerEnd === false && ($headerEnd = strpos($response, "\r\n\r\n")) !== false
                    && preg_match('/\r\nContent-Length: (\d+)/i', substr($response, 0, $headerEnd), $match) === 1) {
                    $length = (int) $match[1];
                }
                if ($headerEnd !== false && $length !== null && strlen($response) >= $headerEnd + 4 + $length) {
                    break;
                }
            }
            $ms = $elapsed();
        } finally {
            fclose($socket);
        }
        if ($headerEnd === false || preg_match('#^HTTP/\S+ (\d{3})#', $response, $match) !== 1) {
            return ['body' => null, 'ms' => $ms, 'error' => 'the site sent no HTTP answer'];
        }
        if ($match[1] !== '200') {
            return ['body' => null, 'ms' => $ms, 'error' => 'the site answered ' . strtok($response, "\r\n")];
        }
        $body = substr($response, $headerEnd + 4);

        return ['body' => $length !== null ? substr($body, 0, $length) : $body, 'ms' => $ms, 'error' => ''];
    }
}
