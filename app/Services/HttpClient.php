<?php
declare(strict_types=1);

namespace MyVyu\Services;

use MyVyu\Database;
use MyVyu\Helpers;

final class HttpClient
{
    /**
     * Fetch a URL with SQLite caching and stale-while-error fallback.
     *
     * @return array{ok:bool, body:string, status:int, cached:bool, stale:bool, fetched_at:int, error:?string}
     */
    public static function getCached(string $url, int $ttlSeconds = 600, bool $forceRefresh = false): array
    {
        $url = Helpers::normalizeUrl($url);
        if (!Helpers::isValidHttpUrl($url)) {
            return [
                'ok' => false,
                'body' => '',
                'status' => 0,
                'cached' => false,
                'stale' => false,
                'fetched_at' => time(),
                'error' => 'Invalid HTTP/HTTPS URL',
            ];
        }

        $key = hash('sha256', $url);
        $now = time();
        $pdo = Database::pdo();

        $stmt = $pdo->prepare('SELECT body, status_code, fetched_at, expires_at, error_msg FROM http_cache WHERE cache_key = ?');
        $stmt->execute([$key]);
        $cached = $stmt->fetch();

        if (!$forceRefresh && $cached && (int)$cached['expires_at'] > $now && (int)$cached['status_code'] >= 200 && (int)$cached['status_code'] < 300) {
            return [
                'ok' => true,
                'body' => (string)$cached['body'],
                'status' => (int)$cached['status_code'],
                'cached' => true,
                'stale' => false,
                'fetched_at' => (int)$cached['fetched_at'],
                'error' => null,
            ];
        }

        // Perform SSRF-checked live request with manual redirect validation
        $res = self::executeSafeCurl('GET', $url, [
            'Accept: application/json, application/xml, text/xml, text/calendar, */*;q=0.8',
        ], null, null, null, 10);

        if ($res['ok']) {
            $expires = $now + max(30, $ttlSeconds);
            $up = $pdo->prepare(
                'INSERT OR REPLACE INTO http_cache (cache_key, body, status_code, fetched_at, expires_at, error_msg)
                 VALUES (?, ?, ?, ?, ?, NULL)'
            );
            $up->execute([$key, $res['body'], $res['status'], $now, $expires]);

            return [
                'ok' => true,
                'body' => $res['body'],
                'status' => $res['status'],
                'cached' => false,
                'stale' => false,
                'fetched_at' => $now,
                'error' => null,
            ];
        }

        $errMsg = $res['error'] ?? ('HTTP ' . $res['status']);

        // Stale-while-error fallback if we have older cached data
        if ($cached && (string)$cached['body'] !== '') {
            return [
                'ok' => true,
                'body' => (string)$cached['body'],
                'status' => (int)$cached['status_code'],
                'cached' => true,
                'stale' => true,
                'fetched_at' => (int)$cached['fetched_at'],
                'error' => $errMsg,
            ];
        }

        return [
            'ok' => false,
            'body' => '',
            'status' => $res['status'],
            'cached' => false,
            'stale' => false,
            'fetched_at' => $now,
            'error' => $errMsg,
        ];
    }

    /**
     * Perform an HTTP request with custom method, headers, Basic Auth, or body (for CalDAV, Todoist, Home Assistant, Vikunja).
     *
     * @param array<int, string> $headers
     * @return array{ok:bool, body:string, status:int, error:?string}
     */
    public static function request(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        ?string $basicUser = null,
        ?string $basicPass = null,
        int $timeout = 10
    ): array {
        $url = Helpers::normalizeUrl($url);
        if (!Helpers::isValidHttpUrl($url)) {
            return ['ok' => false, 'body' => '', 'status' => 0, 'error' => 'Invalid HTTP/HTTPS URL'];
        }
        return self::executeSafeCurl($method, $url, $headers, $body, $basicUser, $basicPass, $timeout);
    }

    /**
     * Execute an outbound HTTP/HTTPS request with DNS-pinned SSRF protection on every hop.
     *
     * @param array<int, string> $headers
     * @return array{ok:bool, body:string, status:int, error:?string}
     */
    private static function executeSafeCurl(
        string $method,
        string $url,
        array $headers,
        ?string $body,
        ?string $basicUser,
        ?string $basicPass,
        int $timeout
    ): array {
        $currentUrl = $url;
        $initialParts = parse_url($url);
        $initialScheme = strtolower((string)($initialParts['scheme'] ?? ''));
        $initialHost = strtolower(trim((string)($initialParts['host'] ?? ''), '[]'));
        $initialPort = isset($initialParts['port']) ? (int)$initialParts['port'] : ($initialScheme === 'https' ? 443 : 80);
        $maxRedirects = 4;
        $maxBodyBytes = 4 * 1024 * 1024; // 4 MiB response cap (guards against large payloads & gzip bombs)

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            $target = Helpers::resolveSafeHttpTarget($currentUrl);
            if (!$target['ok']) {
                return ['ok' => false, 'body' => '', 'status' => 0, 'error' => $target['error'] ?? 'Blocked outbound URL'];
            }

            $scheme = (string)$target['scheme'];
            $host = (string)$target['host'];
            $port = (int)$target['port'];
            $ip = (string)$target['ip'];
            $resolveIp = str_contains($ip, ':') ? ('[' . $ip . ']') : $ip;

            // Strip Authorization headers / Basic Auth on cross-host, cross-port, or https->http downgrade redirects
            $keepAuth = ($host === $initialHost)
                && ($port === $initialPort)
                && !($initialScheme === 'https' && $scheme !== 'https');
            $sendHeaders = $keepAuth
                ? $headers
                : array_values(array_filter($headers, static fn(string $h): bool => !str_starts_with(strtolower(trim($h)), 'authorization:')));

            $redirectLocation = null;
            $respBuf = '';
            $bodyExceeded = false;
            $ch = curl_init($currentUrl);
            $opts = [
                CURLOPT_CUSTOMREQUEST => strtoupper($method),
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROXY => '',
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_USERAGENT => 'myvyu-ambient/2.0',
                CURLOPT_ENCODING => '',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_HTTPHEADER => $sendHeaders,
                CURLOPT_HEADERFUNCTION => static function ($ch, string $headerLine) use (&$redirectLocation): int {
                    if (stripos($headerLine, 'Location:') === 0) {
                        $redirectLocation = trim(substr($headerLine, 9));
                    }
                    return strlen($headerLine);
                },
                CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$respBuf, &$bodyExceeded, $maxBodyBytes): int {
                    $len = strlen($chunk);
                    if (strlen($respBuf) + $len > $maxBodyBytes) {
                        $bodyExceeded = true;
                        return 0; // Abort transfer
                    }
                    $respBuf .= $chunk;
                    return $len;
                },
            ];
            // Only attach CURLOPT_RESOLVE for hostnames (IP literals need no DNS pinning and IPv6 literals fail curl's host:port:addr parser)
            if (filter_var($host, FILTER_VALIDATE_IP) === false) {
                $opts[CURLOPT_RESOLVE] = ["{$host}:{$port}:{$resolveIp}"];
            }
            if (defined('CURLOPT_PROTOCOLS_STR')) {
                $opts[CURLOPT_PROTOCOLS_STR] = 'http,https';
            } elseif (defined('CURLOPT_PROTOCOLS')) {
                $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
            }
            if ($body !== null) {
                $opts[CURLOPT_POSTFIELDS] = $body;
            }
            if ($keepAuth && $basicUser !== null && $basicUser !== '') {
                $opts[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC;
                $opts[CURLOPT_USERPWD] = $basicUser . ':' . ($basicPass ?? '');
            }
            curl_setopt_array($ch, $opts);

            curl_exec($ch);
            $errno = curl_errno($ch);
            $err = curl_error($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);

            if ($bodyExceeded) {
                return ['ok' => false, 'body' => '', 'status' => $status, 'error' => 'Response exceeded maximum allowed size'];
            }
            if ($errno !== 0) {
                return ['ok' => false, 'body' => '', 'status' => $status, 'error' => $err];
            }

            if (in_array($status, [301, 302, 303, 307, 308], true) && is_string($redirectLocation) && $redirectLocation !== '' && $hop < $maxRedirects) {
                $nextUrl = self::resolveRedirectUrl($currentUrl, $redirectLocation);
                if ($nextUrl === null) {
                    return ['ok' => false, 'body' => '', 'status' => $status, 'error' => 'Invalid redirect location'];
                }
                if ($status === 303 || (($status === 301 || $status === 302) && strtoupper($method) === 'POST')) {
                    $method = 'GET';
                    $body = null;
                }
                $currentUrl = $nextUrl;
                continue;
            }

            if ($status >= 200 && $status < 300) {
                return ['ok' => true, 'body' => $respBuf, 'status' => $status, 'error' => null];
            }

            return [
                'ok' => false,
                'body' => $respBuf,
                'status' => $status,
                'error' => 'HTTP ' . $status,
            ];
        }

        return ['ok' => false, 'body' => '', 'status' => 0, 'error' => 'Too many redirects'];
    }

    private static function resolveRedirectUrl(string $baseUrl, string $location): ?string
    {
        $location = trim($location);
        if ($location === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $base = parse_url($baseUrl);
        if (!is_array($base) || empty($base['scheme']) || empty($base['host'])) {
            return null;
        }
        $scheme = strtolower((string)$base['scheme']);
        $host = (string)$base['host'];
        $port = isset($base['port']) ? (':' . $base['port']) : '';
        if (str_starts_with($location, '//')) {
            return $scheme . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $scheme . '://' . $host . $port . $location;
        }
        $basePath = (string)($base['path'] ?? '/');
        $dir = rtrim(substr($basePath, 0, (int)strrpos($basePath, '/') + 1), '/');
        return $scheme . '://' . $host . $port . $dir . '/' . $location;
    }
}
