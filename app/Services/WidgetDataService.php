<?php
declare(strict_types=1);

namespace MyVyu\Services;

use DateTimeImmutable;
use DateTimeZone;
use MyVyu\Database;
use MyVyu\Helpers;
use MyVyu\Repositories\WidgetRepository;
use MyVyu\WidgetRegistry;

/**
 * Resolves any self-contained widget instance's runtime payload with per-widget SQLite caching.
 */
final class WidgetDataService
{
    /** @var array<int, array> Per-request memoization so reusing a widget twice on one page hits DB/network once */
    private static array $memo = [];

    public static function resolve(array $widget, bool $forceRefresh = false): array
    {
        $wid = (int)$widget['id'];
        if (!$forceRefresh && isset(self::$memo[$wid])) {
            return self::$memo[$wid];
        }

        $type = (string)$widget['type'];
        $meta = WidgetRegistry::get($type);
        $ttl = (int)($widget['cache_ttl'] ?? $meta['default_ttl']);
        $isExternalTodo = $type === 'todos' && (($widget['config']['source_mode'] ?? 'local') !== 'local');
        if ($isExternalTodo && $ttl <= 0) {
            $ttl = 300;
        }
        $isCacheable = (!empty($meta['cacheable']) || $isExternalTodo) && $ttl > 0;
        $now = time();
        $pdo = Database::pdo();

        // 1) Check SQLite per-widget cache
        $cachedRow = null;
        if ($isCacheable) {
            $stmt = $pdo->prepare('SELECT payload_json, status, error_msg, fetched_at, expires_at FROM widget_cache WHERE widget_id = ?');
            $stmt->execute([$wid]);
            $cachedRow = $stmt->fetch() ?: null;

            if (!$forceRefresh && $cachedRow && (int)$cachedRow['expires_at'] > $now && $cachedRow['status'] === 'ok') {
                $decoded = json_decode((string)$cachedRow['payload_json'], true);
                if (is_array($decoded)) {
                    $decoded['_cache'] = [
                        'hit' => true,
                        'stale' => false,
                        'fetched_at' => (int)$cachedRow['fetched_at'],
                        'expires_at' => (int)$cachedRow['expires_at'],
                    ];
                    return self::$memo[$wid] = $decoded;
                }
            }
        }

        // 2) Compute live payload (caught so a malformed upstream feed never 500s the display)
        try {
            $payload = self::computeLive($widget, $forceRefresh);
        } catch (\Throwable $e) {
            error_log('myvyu widget #' . $wid . ' (' . $type . ') failed: ' . $e->getMessage());
            $payload = ['ok' => false, 'error' => 'Feed parsing or refresh failed'];
        }
        $ok = (bool)($payload['ok'] ?? true);
        $err = isset($payload['error']) ? (string)$payload['error'] : null;

        // 3) Stale-while-error fallback if live failed and previous cache exists
        if (!$ok && $isCacheable && $cachedRow && !empty($cachedRow['payload_json'])) {
            $staleDecoded = json_decode((string)$cachedRow['payload_json'], true);
            if (is_array($staleDecoded)) {
                $staleDecoded['_cache'] = [
                    'hit' => true,
                    'stale' => true,
                    'error' => $err,
                    'fetched_at' => (int)$cachedRow['fetched_at'],
                    'expires_at' => (int)$cachedRow['expires_at'],
                ];
                return self::$memo[$wid] = $staleDecoded;
            }
        }

        // 4) Persist into SQLite widget_cache
        if ($isCacheable) {
            $expiresAt = $now + max(30, $ttl);
            $encodedPayload = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            $up = $pdo->prepare(
                'INSERT OR REPLACE INTO widget_cache (widget_id, payload_json, status, error_msg, fetched_at, expires_at)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $up->execute([
                $wid,
                is_string($encodedPayload) ? $encodedPayload : '{"ok":false,"error":"Serialization failed"}',
                $ok ? 'ok' : 'error',
                $err,
                $now,
                $expiresAt,
            ]);
            $payload['_cache'] = [
                'hit' => false,
                'stale' => !$ok,
                'fetched_at' => $now,
                'expires_at' => $expiresAt,
            ];
        } else {
            $payload['_cache'] = ['hit' => false, 'stale' => false, 'fetched_at' => $now, 'expires_at' => $now];
        }

        return self::$memo[$wid] = $payload;
    }

    private static function computeLive(array $widget, bool $forceRefresh): array
    {
        $type = (string)$widget['type'];
        $cfg = $widget['config'] ?? [];
        $wid = (int)$widget['id'];

        return match ($type) {
            'clock_horizon' => self::buildClock($widget),
            'weather'       => self::buildWeather($widget, $forceRefresh),
            'weather_hud'   => self::buildWeatherHud($widget, $forceRefresh),
            'calendar'      => self::buildCalendar($widget, $forceRefresh),
            'headlines'     => self::buildHeadlines($widget, $forceRefresh),
            'todos'         => self::buildTodos($widget),
            'reminders'     => self::buildReminders($widget),
            'transit'       => self::buildTransit($widget, $forceRefresh),
            'markets'       => self::buildMarkets($widget, $forceRefresh),
            'world_clocks'  => self::buildWorldClocks($widget),
            'photo_frame'   => self::buildPhotoFrame($widget, $forceRefresh),
            'custom_html'   => self::buildCustomHtml($widget),
            'notes'         => self::buildNotes($widget),
            default         => ['ok' => false, 'error' => "Unknown widget type: {$type}"],
        };
    }

    private static function buildClock(array $widget): array
    {
        $cfg = $widget['config'] ?? [];
        $tzName = Helpers::safeTimezone((string)($cfg['timezone'] ?? 'America/New_York'));
        $now = new DateTimeImmutable('now', new DateTimeZone($tzName));
        return [
            'ok' => true,
            'timezone' => $tzName,
            'clock_format' => (string)($cfg['clock_format'] ?? '24h'),
            'kicker' => (string)($cfg['kicker'] ?? ('WEEK ' . $now->format('W'))),
            'subtitle' => (string)($cfg['subtitle'] ?? $widget['name']),
            'date_header' => strtoupper($now->format('l m.d')),
            'hh' => $now->format('H'),
            'mm' => $now->format('i'),
        ];
    }

    private static function buildWeather(array $widget, bool $forceRefresh): array
    {
        $cfg = $widget['config'] ?? [];
        $units = strtoupper((string)($cfg['units'] ?? 'F')) === 'C' ? 'C' : 'F';
        return WeatherService::fetch([
            'id' => (int)$widget['id'],
            'name' => (string)$widget['name'],
            'config' => $cfg,
        ], $units, $forceRefresh);
    }

    private static function buildWeatherHud(array $widget, bool $forceRefresh): array
    {
        $cfg = $widget['config'] ?? [];
        $units = strtoupper((string)($cfg['units'] ?? 'F')) === 'C' ? 'C' : 'F';
        $locs = is_array($cfg['locations'] ?? null) ? $cfg['locations'] : [];
        if (empty($locs) && isset($cfg['latitude'], $cfg['longitude'])) {
            $locs = [$cfg];
        }
        $resolved = [];
        $anyOk = false;
        foreach ($locs as $idx => $loc) {
            if (!is_array($loc)) continue;
            $wx = WeatherService::fetch([
                'id' => (int)$widget['id'],
                'name' => (string)($loc['city'] ?? $widget['name']),
                'config' => $loc,
            ], $units, $forceRefresh);
            if (!empty($wx['ok'])) $anyOk = true;
            $resolved[] = $wx;
        }
        return [
            'ok' => $anyOk || count($resolved) === 0,
            'units' => $units,
            'locations' => $resolved,
            'error' => $anyOk ? null : 'Unable to fetch weather HUD locations',
        ];
    }

    private static function buildCalendar(array $widget, bool $forceRefresh): array
    {
        $cfg = $widget['config'] ?? [];
        $tzName = Helpers::safeTimezone((string)($cfg['timezone'] ?? 'America/New_York'));
        $tz = new DateTimeZone($tzName);
        $now = new DateTimeImmutable('now', $tz);
        $todayYmd = $now->format('Y-m-d');
        $weeksCount = (int)($cfg['weeks'] ?? 2) === 1 ? 1 : 2;
        $includeAllDay = !isset($cfg['include_all_day']) || (bool)$cfg['include_all_day'];

        $isoDow = (int)$now->format('N');
        $week1Start = $now->modify('-' . ($isoDow - 1) . ' days')->setTime(0, 0, 0);
        $windowEnd = $week1Start->modify('+' . (($weeksCount * 7) - 1) . ' days')->setTime(23, 59, 59);

        $eventsByDate = [];
        $errors = [];
        $feeds = is_array($cfg['feeds'] ?? null) ? $cfg['feeds'] : [];
        if (empty($feeds) && !empty($cfg['url'])) {
            $feeds = [['label' => $widget['name'], 'url' => $cfg['url'], 'color' => $cfg['color'] ?? 'cyan']];
        }

        foreach ($feeds as $f) {
            $u = trim((string)($f['url'] ?? ''));
            if ($u === '') continue;
            $res = IcalService::fetchEvents([
                'name' => (string)($f['label'] ?? $widget['name']),
                'config' => [
                    'url' => $u,
                    'color' => (string)($f['color'] ?? 'cyan'),
                    'include_all_day' => $includeAllDay,
                ],
            ], $week1Start, $windowEnd, $tzName, $forceRefresh);
            if (!$res['ok'] && !empty($res['error'])) {
                $errors[] = ($f['label'] ?? 'iCal') . ': ' . $res['error'];
            }
            foreach ($res['events'] as $ev) {
                $eventsByDate[$ev['date']][] = $ev;
            }
        }

        // Optional CalDAV collection (Basic Auth, no OAuth)
        if (!empty($cfg['caldav_url'])) {
            $cdRes = IcalService::fetchCalDavEvents([
                'url' => (string)$cfg['caldav_url'],
                'username' => (string)($cfg['caldav_username'] ?? ''),
                'password' => (string)($cfg['caldav_password'] ?? ''),
                'color' => (string)($cfg['caldav_color'] ?? 'emerald'),
                'label' => (string)($cfg['caldav_label'] ?? 'CalDAV'),
                'include_all_day' => $includeAllDay,
            ], $week1Start, $windowEnd, $tzName);
            if (!$cdRes['ok'] && !empty($cdRes['error'])) {
                $errors[] = $cdRes['error'];
            }
            foreach ($cdRes['events'] as $ev) {
                $eventsByDate[$ev['date']][] = $ev;
            }
        }

        // Merge pinned events owned by this calendar widget
        $pinned = WidgetRepository::itemsForWidget((int)$widget['id'], 'event');
        foreach ($pinned as $pe) {
            $d = (string)$pe['event_date'];
            if ($d < $week1Start->format('Y-m-d') || $d > $windowEnd->format('Y-m-d')) {
                continue;
            }
            $st = trim((string)$pe['start_time']);
            $eventsByDate[$d][] = [
                'date' => $d,
                'start_time' => $st !== '' ? $st : 'ALL DAY',
                'end_time' => trim((string)$pe['end_time']),
                'sort_time' => $st !== '' ? $st : '00:00',
                'all_day' => $st === '',
                'title' => (string)$pe['title'],
                'location' => (string)$pe['subtitle'],
                'accent' => (string)($pe['accent'] ?: 'cyan'),
                'source' => 'Pinned',
            ];
        }

        foreach ($eventsByDate as &$list) {
            usort($list, static fn(array $a, array $b): int => strcmp($a['sort_time'], $b['sort_time']));
        }
        unset($list);

        $weeks = [];
        $upcomingFlat = [];
        for ($w = 0; $w < $weeksCount; $w++) {
            $wStart = $week1Start->modify('+' . ($w * 7) . ' days');
            $wEnd = $wStart->modify('+6 days');
            $days = [];
            $remainingCount = 0;
            $totalCount = 0;

            for ($d = 0; $d < 7; $d++) {
                $cur = $wStart->modify('+' . $d . ' days');
                $ymd = $cur->format('Y-m-d');
                $dayEvs = $eventsByDate[$ymd] ?? [];
                $isPast = $ymd < $todayYmd;
                $isToday = $ymd === $todayYmd;
                $totalCount += count($dayEvs);
                if (!$isPast) {
                    $remainingCount += count($dayEvs);
                    foreach ($dayEvs as $ev) {
                        $upcomingFlat[] = array_merge($ev, [
                            'day_label' => $isToday ? 'TODAY' : strtoupper($cur->format('D M d')),
                            'is_today' => $isToday,
                        ]);
                    }
                }
                $days[] = [
                    'date' => $ymd,
                    'dow' => strtoupper($cur->format('D')),
                    'num' => $cur->format('d'),
                    'is_today' => $isToday,
                    'is_past' => $isPast,
                    'events' => $dayEvs,
                ];
            }

            $weeks[] = [
                'label' => $w === 0 ? 'THIS WEEK' : 'NEXT WEEK',
                'range' => strtoupper($wStart->format('M d') . ' – ' . $wEnd->format('M d')),
                'week_num' => (int)$wStart->format('W'),
                'remaining_count' => $remainingCount,
                'total_count' => $totalCount,
                'days' => $days,
            ];
        }

        return [
            'ok' => true,
            'timezone' => $tzName,
            'weeks' => $weeks,
            'upcoming' => array_slice($upcomingFlat, 0, 12),
            'week_span_label' => $weeksCount === 2
                ? sprintf('WEEK %d–%d', $weeks[0]['week_num'], $weeks[1]['week_num'])
                : sprintf('WEEK %d', $weeks[0]['week_num']),
            'errors' => $errors,
        ];
    }

    private static function buildHeadlines(array $widget, bool $forceRefresh): array
    {
        $cfg = $widget['config'] ?? [];
        $max = max(2, min(12, (int)($cfg['max_items'] ?? 6)));
        $res = NewsService::fetch([
            'name' => (string)$widget['name'],
            'config' => $cfg,
        ], $max, $forceRefresh);

        return [
            'ok' => $res['ok'],
            'heading' => (string)($cfg['heading'] ?? 'LOCAL HEADLINES'),
            'kicker' => (string)($cfg['kicker'] ?? 'B01 · LIVE WIRE'),
            'ambient_cycle' => !isset($cfg['ambient_cycle']) || (bool)$cfg['ambient_cycle'],
            'items' => $res['items'],
            'errors' => $res['errors'],
            'error' => !empty($res['errors']) ? implode('; ', $res['errors']) : null,
        ];
    }

    private static function buildTodos(array $widget): array
    {
        $cfg = $widget['config'] ?? [];
        $sourceMode = (string)($cfg['source_mode'] ?? 'local');
        $error = null;
        $ok = true;

        if ($sourceMode !== 'local') {
            $sync = TaskSyncService::fetch($cfg);
            $items = $sync['items'];
            $ok = $sync['ok'];
            $error = $sync['error'];
        } else {
            $items = WidgetRepository::itemsForWidget((int)$widget['id'], 'todo');
        }

        $open = 0;
        $done = 0;
        foreach ($items as $t) {
            if (!empty($t['completed'])) $done++;
            else $open++;
        }
        $supportsToggle = in_array($sourceMode, ['local', 'todoist', 'home_assistant'], true);
        return [
            'ok' => $ok,
            'widget_id' => (int)$widget['id'],
            'source_mode' => $sourceMode,
            'heading' => (string)($cfg['heading'] ?? 'TASKS & TO-DO LIST'),
            'kicker' => (string)($cfg['kicker'] ?? 'P01 · TO-DO LIST'),
            'allow_kiosk_toggle' => $supportsToggle && (!isset($cfg['allow_kiosk_toggle']) || (bool)$cfg['allow_kiosk_toggle']),
            'items' => $items,
            'open_count' => $open,
            'done_count' => $done,
            'total_count' => count($items),
            'error' => $error,
        ];
    }

    private static function buildReminders(array $widget): array
    {
        $cfg = $widget['config'] ?? [];
        $items = WidgetRepository::itemsForWidget((int)$widget['id'], 'reminder');
        $prio = 0;
        foreach ($items as $r) {
            if (in_array($r['state'], ['urgent', 'due'], true)) $prio++;
        }
        return [
            'ok' => true,
            'widget_id' => (int)$widget['id'],
            'heading' => (string)($cfg['heading'] ?? 'REMINDERS'),
            'allow_kiosk_toggle' => !isset($cfg['allow_kiosk_toggle']) || (bool)$cfg['allow_kiosk_toggle'],
            'items' => $items,
            'priority_count' => $prio,
            'total_count' => count($items),
        ];
    }

    private static function buildTransit(array $widget, bool $forceRefresh): array
    {
        $cfg = $widget['config'] ?? [];
        $res = TransitService::fetch([
            'name' => (string)$widget['name'],
            'cache_ttl' => (int)($widget['cache_ttl'] ?? 120),
            'config' => $cfg,
        ], $forceRefresh);
        return [
            'ok' => $res['ok'],
            'heading' => (string)($cfg['heading'] ?? 'TRANSIT'),
            'mode' => $res['mode'] ?? 'manual',
            'lines' => $res['lines'],
            'error' => $res['error'],
        ];
    }

    private static function buildMarkets(array $widget, bool $forceRefresh): array
    {
        $cfg = $widget['config'] ?? [];
        $ttl = (int)($widget['cache_ttl'] ?? 300);
        $res = MarketsService::fetch($cfg, $ttl, $forceRefresh);
        return [
            'ok' => $res['ok'],
            'heading' => (string)($cfg['heading'] ?? 'MARKETS & CRYPTO'),
            'kicker' => (string)($cfg['kicker'] ?? 'M01 · LIVE QUOTES'),
            'quotes' => $res['quotes'],
            'error' => $res['error'],
        ];
    }

    private static function buildWorldClocks(array $widget): array
    {
        $cfg = $widget['config'] ?? [];
        $cities = is_array($cfg['cities'] ?? null) && !empty($cfg['cities']) ? $cfg['cities'] : [
            ['label' => 'Toronto', 'timezone' => 'America/Toronto'],
            ['label' => 'London', 'timezone' => 'Europe/London'],
            ['label' => 'Tokyo', 'timezone' => 'Asia/Tokyo'],
            ['label' => 'San Francisco', 'timezone' => 'America/Los_Angeles'],
        ];
        return [
            'ok' => true,
            'heading' => (string)($cfg['heading'] ?? 'WORLD CLOCKS'),
            'clock_format' => (string)($cfg['clock_format'] ?? '24h'),
            'cities' => $cities,
        ];
    }

    private static function buildPhotoFrame(array $widget, bool $forceRefresh): array
    {
        $cfg = $widget['config'] ?? [];
        $mode = (string)($cfg['source_mode'] ?? 'custom');
        $photos = is_array($cfg['photos'] ?? null) ? $cfg['photos'] : [];
        $error = null;

        if ($mode === 'wikimedia_potd' || empty($photos)) {
            $today = gmdate('Y-m-d');
            $url = 'https://en.wikipedia.org/api/rest_v1/feed/featured/' . gmdate('Y/m/d');
            $res = HttpClient::getCached($url, 3600, $forceRefresh);
            if ($res['ok']) {
                $json = json_decode($res['body'], true);
                $img = $json['image'] ?? null;
                if (is_array($img) && !empty($img['image']['source'])) {
                    array_unshift($photos, [
                        'url' => (string)$img['image']['source'],
                        'caption' => (string)($img['description']['text'] ?? $img['title'] ?? ('Picture of the Day · ' . $today)),
                        'credit' => 'Wikimedia Commons · POTD',
                    ]);
                }
            } elseif (empty($photos)) {
                $error = 'Wikimedia POTD: ' . ($res['error'] ?? 'failed');
            }
        }

        return [
            'ok' => count($photos) > 0 || $error === null,
            'heading' => (string)($cfg['heading'] ?? 'AMBIENT GALLERY'),
            'show_caption' => !isset($cfg['show_caption']) || (bool)$cfg['show_caption'],
            'fit' => ($cfg['fit'] ?? 'cover') === 'contain' ? 'contain' : 'cover',
            'photos' => $photos,
            'error' => $error,
        ];
    }

    private static function buildCustomHtml(array $widget): array
    {
        $cfg = $widget['config'] ?? [];
        return [
            'ok' => true,
            'heading' => (string)($cfg['heading'] ?? ''),
            'render_mode' => ($cfg['render_mode'] ?? 'iframe') === 'inline' ? 'inline' : 'iframe',
            'html' => (string)($cfg['html'] ?? ''),
            'css' => (string)($cfg['css'] ?? ''),
            'js' => (string)($cfg['js'] ?? ''),
        ];
    }

    private static function buildNotes(array $widget): array
    {
        $cfg = $widget['config'] ?? [];
        return [
            'ok' => true,
            'kicker' => (string)($cfg['kicker'] ?? 'N01 · BRIEF'),
            'heading' => (string)($cfg['heading'] ?? $widget['name']),
            'stat' => (string)($cfg['stat'] ?? ''),
            'stat_label' => (string)($cfg['stat_label'] ?? ''),
            'lines' => is_array($cfg['lines'] ?? null) ? $cfg['lines'] : [],
        ];
    }
}
