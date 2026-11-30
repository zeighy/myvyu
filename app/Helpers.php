<?php
declare(strict_types=1);

namespace MyVyu;

final class Helpers
{
    public static function generateToken(int $bytes = 24): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    public static function e(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Safely encode a value as JSON for embedding inside HTML <script> tags
     * (escapes </script>, quotes, HTML special characters, and invalid UTF-8).
     */
    public static function jsonForHtml(mixed $value): string
    {
        $encoded = json_encode(
            $value,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
        );
        return is_string($encoded) ? $encoded : 'null';
    }

    /**
     * Start a hardened PHP session for the Admin console.
     */
    public static function startAdminSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        session_name('myvyu_admin');
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /**
     * Protect the Admin console against DNS rebinding attacks by validating the HTTP Host header.
     * - If MYVYU_ADMIN_ALLOWED_HOSTS is set, only those hostnames/IPs (plus localhost) are permitted.
     * - When no admin password is set (default localhost-only setup), only localhost / 127.0.0.1 / ::1 are permitted.
     */
    public static function isAllowedAdminHost(?string $rawHost, bool $hasPassword): bool
    {
        $host = strtolower(trim((string)$rawHost));
        if ($host === '') {
            return false;
        }
        if (str_starts_with($host, '[')) {
            $end = strpos($host, ']');
            if ($end === false) {
                return false;
            }
            $host = substr($host, 1, $end - 1);
        } else {
            $host = (string)preg_replace('/:\d+$/', '', $host);
        }
        $host = rtrim($host, '.');
        if ($host === '' || preg_match('/[\s\/\\\\@]/', $host)) {
            return false;
        }

        $localHosts = ['localhost', '127.0.0.1', '::1'];
        $envRaw = trim((string)(getenv('MYVYU_ADMIN_ALLOWED_HOSTS') ?: ''));
        if ($envRaw !== '') {
            $allowed = $localHosts;
            foreach (explode(',', $envRaw) as $entry) {
                $e = rtrim(strtolower(trim($entry)), '.');
                $e = trim($e, '[]');
                if ($e !== '') {
                    $allowed[] = $e;
                }
            }
            return in_array($host, $allowed, true);
        }

        if (!$hasPassword) {
            return in_array($host, $localHosts, true);
        }

        return true;
    }

    public static function asset(string $path, string $publicDir = 'public_display'): string
    {
        $clean = '/' . ltrim($path, '/');
        $full = dirname(__DIR__) . '/' . $publicDir . $clean;
        $ver = is_file($full) ? (string)filemtime($full) : '1';
        return $clean . '?v=' . $ver;
    }

    public static function jsonResponse(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        $encoded = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        echo is_string($encoded) ? $encoded : '{}';
        exit;
    }

    public static function redirect(string $url): never
    {
        header('Location: ' . $url, true, 303);
        exit;
    }

    public static function csrfToken(): string
    {
        self::startAdminSession();
        if (empty($_SESSION['myvyu_csrf'])) {
            $_SESSION['myvyu_csrf'] = bin2hex(random_bytes(24));
        }
        return (string)$_SESSION['myvyu_csrf'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        self::startAdminSession();
        $expected = $_SESSION['myvyu_csrf'] ?? '';
        return is_string($token) && $expected !== '' && hash_equals($expected, $token);
    }

    public static function flash(string $type, string $message): void
    {
        self::startAdminSession();
        $_SESSION['myvyu_flash'] = ['type' => $type, 'message' => $message];
    }

    public static function consumeFlash(): ?array
    {
        self::startAdminSession();
        if (!isset($_SESSION['myvyu_flash'])) {
            return null;
        }
        $f = $_SESSION['myvyu_flash'];
        unset($_SESSION['myvyu_flash']);
        return is_array($f) ? $f : null;
    }

    public static function isValidHttpUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === '') {
            return false;
        }
        if (str_starts_with(strtolower($url), 'webcal://')) {
            $url = 'https://' . substr($url, 9);
        }
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        return in_array($scheme, ['http', 'https'], true) && !empty($parts['host']);
    }

    /**
     * Whether RFC1918 / ULA private LAN hosts are permitted for self-hosted integrations
     * (e.g. Home Assistant, local CalDAV, Vikunja). Loopback & link-local/metadata IPs
     * remain blocked even when enabled.
     */
    public static function allowPrivateNetworks(): bool
    {
        $v = strtolower(trim((string)(getenv('MYVYU_ALLOW_PRIVATE_NETWORKS') ?: '')));
        return in_array($v, ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * Resolve and validate an outbound HTTP/HTTPS URL against SSRF targets.
     * Always blocks loopback, link-local (cloud metadata 169.254.169.254), unspecified,
     * and reserved/multicast IPs. Blocks RFC1918 private LAN IPs unless explicitly opted in.
     *
     * @return array{ok:bool, host?:string, port?:int, ip?:string, scheme?:string, error?:string}
     */
    public static function resolveSafeHttpTarget(string $url): array
    {
        $url = self::normalizeUrl($url);
        if (!self::isValidHttpUrl($url)) {
            return ['ok' => false, 'error' => 'Invalid HTTP/HTTPS URL'];
        }
        $parts = parse_url($url);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower(trim((string)($parts['host'] ?? ''), '[]'));
        $port = isset($parts['port']) ? (int)$parts['port'] : ($scheme === 'https' ? 443 : 80);

        if ($host === '' || $port < 1 || $port > 65535) {
            return ['ok' => false, 'error' => 'Invalid host or port'];
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return ['ok' => false, 'error' => 'Loopback host blocked'];
        }

        $allowPrivate = self::allowPrivateNetworks();
        $ips = [];

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $ips[] = $host;
        } elseif (ctype_digit($host)) {
            // Reject decimal/integer IP representations like 2130706433
            return ['ok' => false, 'error' => 'Numeric IP literal blocked'];
        } else {
            $recs = @dns_get_record($host, DNS_A | DNS_AAAA);
            if (is_array($recs)) {
                foreach ($recs as $r) {
                    if (!empty($r['ip'])) $ips[] = (string)$r['ip'];
                    if (!empty($r['ipv6'])) $ips[] = (string)$r['ipv6'];
                }
            }
            if (empty($ips)) {
                $fallback = @gethostbynamel($host);
                if (is_array($fallback)) {
                    foreach ($fallback as $ip) {
                        $ips[] = (string)$ip;
                    }
                }
            }
        }

        if (empty($ips)) {
            return ['ok' => false, 'error' => 'Could not resolve host'];
        }

        $chosenIp = null;
        foreach ($ips as $ip) {
            if (!self::isSafeOutboundIp($ip, $allowPrivate)) {
                return ['ok' => false, 'error' => 'Blocked restricted IP address'];
            }
            if ($chosenIp === null) {
                $chosenIp = $ip;
            }
        }

        return [
            'ok' => true,
            'host' => $host,
            'port' => $port,
            'ip' => $chosenIp,
            'scheme' => $scheme,
        ];
    }

    public static function isSafeOutboundIp(string $ip, bool $allowPrivate = false): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        // IPv4
        if (strlen($packed) === 4) {
            $b = array_values(unpack('C4', $packed));
            // Always block: 0.0.0.0/8 (unspecified), 127.0.0.0/8 (loopback),
            // 169.254.0.0/16 (link-local / cloud metadata), 198.18.0.0/15 (benchmarking),
            // 224.0.0.0/4+ (multicast/reserved)
            if (
                $b[0] === 0
                || $b[0] === 127
                || ($b[0] === 169 && $b[1] === 254)
                || ($b[0] === 198 && ($b[1] === 18 || $b[1] === 19))
                || $b[0] >= 224
            ) {
                return false;
            }
            // CGNAT 100.64.0.0/10
            if ($b[0] === 100 && $b[1] >= 64 && $b[1] <= 127 && !$allowPrivate) {
                return false;
            }
            // RFC1918 private networks: 10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16
            $isPrivate = ($b[0] === 10)
                || ($b[0] === 172 && $b[1] >= 16 && $b[1] <= 31)
                || ($b[0] === 192 && $b[1] === 168);
            if ($isPrivate && !$allowPrivate) {
                return false;
            }
            return true;
        }

        // IPv6
        if (strlen($packed) === 16) {
            // Unspecified (::) and Loopback (::1)
            if ($packed === str_repeat("\0", 16) || $packed === (str_repeat("\0", 15) . "\1")) {
                return false;
            }
            // AWS IMDSv2 IPv6 metadata address (fd00:ec2::254) — always blocked even when allowPrivate=true
            if ($packed === @inet_pton('fd00:ec2::254')) {
                return false;
            }
            // Deprecated IPv4-compatible IPv6 (::a.b.c.d) -> validate embedded IPv4
            if (substr($packed, 0, 12) === str_repeat("\0", 12)) {
                $v4 = @inet_ntop(substr($packed, 12, 4));
                return is_string($v4) && self::isSafeOutboundIp($v4, $allowPrivate);
            }
            // IPv4-mapped IPv6 (::ffff:a.b.c.d) -> validate embedded IPv4
            if (substr($packed, 0, 12) === (str_repeat("\0", 10) . "\xff\xff")) {
                $v4 = @inet_ntop(substr($packed, 12, 4));
                return is_string($v4) && self::isSafeOutboundIp($v4, $allowPrivate);
            }
            // IPv4-translated SIIT (::ffff:0:a.b.c.d) -> validate embedded IPv4
            if (substr($packed, 0, 12) === (str_repeat("\0", 8) . "\xff\xff\0\0")) {
                $v4 = @inet_ntop(substr($packed, 12, 4));
                return is_string($v4) && self::isSafeOutboundIp($v4, $allowPrivate);
            }
            // Well-Known NAT64 prefix (64:ff9b::/96) -> validate embedded IPv4
            if (substr($packed, 0, 12) === ("\x00\x64\xff\x9b" . str_repeat("\0", 8))) {
                $v4 = @inet_ntop(substr($packed, 12, 4));
                return is_string($v4) && self::isSafeOutboundIp($v4, $allowPrivate);
            }
            // Local-Use NAT64 prefix (64:ff9b:1::/48) -> block unless private allowed
            if (substr($packed, 0, 6) === "\x00\x64\xff\x9b\x00\x01") {
                return false;
            }
            // 6to4 (2002::/16) -> validate embedded IPv4 in bytes 2..5
            if ($packed[0] === "\x20" && $packed[1] === "\x02") {
                $v4 = @inet_ntop(substr($packed, 2, 4));
                return is_string($v4) && self::isSafeOutboundIp($v4, $allowPrivate);
            }
            $b0 = ord($packed[0]);
            $b1 = ord($packed[1]);
            // Multicast (ff00::/8), Link-local (fe80::/10), and deprecated Site-local (fec0::/10)
            if ($b0 === 0xff || ($b0 === 0xfe && ($b1 & 0xc0) === 0x80) || ($b0 === 0xfe && ($b1 & 0xc0) === 0xc0)) {
                return false;
            }
            // Unique Local Address (fc00::/7)
            if (($b0 & 0xfe) === 0xfc && !$allowPrivate) {
                return false;
            }
            return true;
        }

        return false;
    }

    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);
        if (str_starts_with(strtolower($url), 'webcal://')) {
            return 'https://' . substr($url, 9);
        }
        return $url;
    }

    public static function safeTimezone(?string $tz, string $fallback = 'America/New_York'): string
    {
        $tz = trim((string)$tz);
        if ($tz !== '' && in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            return $tz;
        }
        $envTz = getenv('TZ') ?: $fallback;
        return in_array($envTz, \DateTimeZone::listIdentifiers(), true) ? $envTz : 'UTC';
    }

    public static function displayBaseUrl(?string $configuredBase = null): string
    {
        $base = trim((string)($configuredBase ?? ''));
        if ($base === '') {
            $envBase = trim((string)(getenv('MYVYU_DISPLAY_BASE_URL') ?: ''));
            if ($envBase !== '') {
                $base = $envBase;
            }
        }
        if ($base !== '') {
            return rtrim($base, '/');
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $hostHeader = $_SERVER['HTTP_HOST'] ?? 'localhost:8081';
        $hostOnly = preg_replace('/:\d+$/', '', $hostHeader) ?: 'localhost';
        $displayPort = getenv('MYVYU_DISPLAY_PORT') ?: '8080';
        return sprintf('%s://%s:%s', $scheme, $hostOnly, $displayPort);
    }

    public static function displayUrlForToken(string $token, ?string $configuredBase = null): string
    {
        return self::displayBaseUrl($configuredBase) . '/v/' . rawurlencode($token);
    }

    public static function rotationUrlForToken(string $token, ?string $configuredBase = null): string
    {
        return self::displayBaseUrl($configuredBase) . '/r/' . rawurlencode($token);
    }

    public static function listUrlForToken(string $token, ?string $configuredBase = null): string
    {
        return self::displayBaseUrl($configuredBase) . '/list/' . rawurlencode($token);
    }

    public static function humanAge(?int $timestamp): string
    {
        if (!$timestamp) {
            return 'Never';
        }
        $diff = max(0, time() - $timestamp);
        if ($diff < 60) return $diff . 's ago';
        if ($diff < 3600) return intdiv($diff, 60) . 'm ago';
        if ($diff < 86400) return intdiv($diff, 3600) . 'h ago';
        return intdiv($diff, 86400) . 'd ago';
    }

    public static function commonTimezones(): array
    {
        return [
            'America/New_York',
            'America/Toronto',
            'America/Chicago',
            'America/Denver',
            'America/Los_Angeles',
            'America/Vancouver',
            'America/Anchorage',
            'Pacific/Honolulu',
            'Europe/London',
            'Europe/Paris',
            'Europe/Berlin',
            'Europe/Amsterdam',
            'Asia/Tokyo',
            'Asia/Singapore',
            'Australia/Sydney',
            'UTC',
        ];
    }
}
