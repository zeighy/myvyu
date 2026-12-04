<?php
declare(strict_types=1);

namespace MyVyu;

use PDO;

final class Database
{
    private const SCHEMA_VERSION = '5';
    private static ?PDO $pdo = null;

    public static function path(): string
    {
        $dir = rtrim(getenv('MYVYU_DATA_DIR') ?: (dirname(__DIR__) . '/data'), '/');
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        return $dir . '/myvyu.sqlite';
    }

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $pdo = new PDO('sqlite:' . self::path(), null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ]);

        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA foreign_keys = ON;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');

        self::$pdo = $pdo;
        self::migrate($pdo);
        self::seedIfEmpty($pdo);

        return self::$pdo;
    }

    private static function migrate(PDO $pdo): void
    {
        $hasSettings = (bool)$pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'settings'")->fetchColumn();
        if ($hasSettings) {
            $curVer = $pdo->query("SELECT value FROM settings WHERE key = 'schema_version'")->fetchColumn();
            if ($curVer === self::SCHEMA_VERSION) {
                return;
            }
        } else {
            $pdo->exec('CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);');
            $curVer = false;
        }

        // Only wipe explicit legacy v1 prototype databases — never wipe missing or newer versions
        if ($curVer === '1') {
            $pdo->exec('PRAGMA foreign_keys = OFF;');
            foreach (['rotation_pages', 'rotations', 'page_slots', 'widget_cache', 'widget_items', 'widgets', 'page_sources', 'sources', 'reminders', 'todos', 'pinned_events', 'pages'] as $tbl) {
                $pdo->exec("DROP TABLE IF EXISTS {$tbl};");
            }
            $pdo->exec("DELETE FROM settings WHERE key = 'initialized';");
            $pdo->exec('PRAGMA foreign_keys = ON;');
        }

        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS widgets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    type TEXT NOT NULL,
    name TEXT NOT NULL,
    config_json TEXT NOT NULL DEFAULT '{}',
    cache_ttl INTEGER NOT NULL DEFAULT 600,
    share_token TEXT NULL,
    enabled INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS widget_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    widget_id INTEGER NOT NULL,
    item_type TEXT NOT NULL,
    title TEXT NOT NULL,
    subtitle TEXT NOT NULL DEFAULT '',
    category TEXT NOT NULL DEFAULT '',
    state TEXT NOT NULL DEFAULT 'due',
    priority TEXT NOT NULL DEFAULT 'normal',
    due_label TEXT NOT NULL DEFAULT '',
    event_date TEXT NOT NULL DEFAULT '',
    start_time TEXT NOT NULL DEFAULT '',
    end_time TEXT NOT NULL DEFAULT '',
    accent TEXT NOT NULL DEFAULT 'cyan',
    completed INTEGER NOT NULL DEFAULT 0,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    FOREIGN KEY (widget_id) REFERENCES widgets(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS widget_cache (
    widget_id INTEGER PRIMARY KEY,
    payload_json TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'ok',
    error_msg TEXT NULL,
    fetched_at INTEGER NOT NULL,
    expires_at INTEGER NOT NULL,
    FOREIGN KEY (widget_id) REFERENCES widgets(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS pages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slug_token TEXT NOT NULL UNIQUE,
    layout_id TEXT NOT NULL DEFAULT 'fusion_briefing',
    title TEXT NOT NULL,
    subtitle TEXT NOT NULL DEFAULT '',
    theme TEXT NOT NULL DEFAULT 'night-slate',
    texture TEXT NOT NULL DEFAULT 'subpixel',
    timezone TEXT NOT NULL DEFAULT 'America/New_York',
    refresh_seconds INTEGER NOT NULL DEFAULT 300,
    config_json TEXT NOT NULL DEFAULT '{}',
    enabled INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS page_slots (
    page_id INTEGER NOT NULL,
    slot_key TEXT NOT NULL,
    widget_id INTEGER NOT NULL,
    slot_config_json TEXT NOT NULL DEFAULT '{}',
    PRIMARY KEY (page_id, slot_key),
    FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE,
    FOREIGN KEY (widget_id) REFERENCES widgets(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS rotations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slug_token TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    interval_seconds INTEGER NOT NULL DEFAULT 30,
    transition TEXT NOT NULL DEFAULT 'crossfade',
    transition_scope TEXT NOT NULL DEFAULT 'page',
    content_scale INTEGER NOT NULL DEFAULT 100,
    text_scale INTEGER NOT NULL DEFAULT 100,
    show_indicator INTEGER NOT NULL DEFAULT 1,
    enabled INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS rotation_pages (
    rotation_id INTEGER NOT NULL,
    page_id INTEGER NOT NULL,
    duration_seconds INTEGER NOT NULL DEFAULT 0,
    sort_order INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (rotation_id, sort_order),
    FOREIGN KEY (rotation_id) REFERENCES rotations(id) ON DELETE CASCADE,
    FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS http_cache (
    cache_key TEXT PRIMARY KEY,
    body TEXT NOT NULL,
    status_code INTEGER NOT NULL DEFAULT 200,
    fetched_at INTEGER NOT NULL,
    expires_at INTEGER NOT NULL,
    error_msg TEXT NULL
);

CREATE TABLE IF NOT EXISTS login_attempts (
    bucket TEXT PRIMARY KEY,
    failures INTEGER NOT NULL DEFAULT 0,
    lock_until INTEGER NOT NULL DEFAULT 0,
    updated_at INTEGER NOT NULL DEFAULT 0
);

CREATE INDEX IF NOT EXISTS idx_pages_token ON pages(slug_token);
CREATE INDEX IF NOT EXISTS idx_rotations_token ON rotations(slug_token);
CREATE INDEX IF NOT EXISTS idx_widgets_type ON widgets(type);
CREATE INDEX IF NOT EXISTS idx_widget_items_wid ON widget_items(widget_id);
CREATE INDEX IF NOT EXISTS idx_page_slots_widget ON page_slots(widget_id);
SQL);

        // Non-destructive additive column migrations for existing v2 databases
        $rotCols = array_column($pdo->query('PRAGMA table_info(rotations)')->fetchAll(), 'name');
        if (!in_array('transition_scope', $rotCols, true)) {
            $pdo->exec("ALTER TABLE rotations ADD COLUMN transition_scope TEXT NOT NULL DEFAULT 'page';");
        }
        if (!in_array('content_scale', $rotCols, true)) {
            $pdo->exec('ALTER TABLE rotations ADD COLUMN content_scale INTEGER NOT NULL DEFAULT 100;');
        }
        if (!in_array('text_scale', $rotCols, true)) {
            $pdo->exec('ALTER TABLE rotations ADD COLUMN text_scale INTEGER NOT NULL DEFAULT 100;');
        }
        $widCols = array_column($pdo->query('PRAGMA table_info(widgets)')->fetchAll(), 'name');
        if (!in_array('share_token', $widCols, true)) {
            $pdo->exec('ALTER TABLE widgets ADD COLUMN share_token TEXT NULL;');
        }
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_widgets_share_token ON widgets(share_token) WHERE share_token IS NOT NULL;');

        $stmt = $pdo->prepare('INSERT OR REPLACE INTO settings (key, value) VALUES (?, ?)');
        $stmt->execute(['schema_version', self::SCHEMA_VERSION]);
    }

    private static function seedIfEmpty(PDO $pdo): void
    {
        $seeded = $pdo->query("SELECT value FROM settings WHERE key = 'initialized'")->fetchColumn();
        if ($seeded === '1') {
            return;
        }

        $now = gmdate('c');
        $defaultTz = Helpers::safeTimezone(getenv('TZ') ?: 'America/New_York');

        $pdo->exec('BEGIN IMMEDIATE;');
        try {
            // Re-check inside exclusive write transaction to prevent duplicate seeding on concurrent boot
            if ($pdo->query("SELECT value FROM settings WHERE key = 'initialized'")->fetchColumn() === '1') {
                $pdo->exec('COMMIT;');
                return;
            }
            $setSetting = $pdo->prepare('INSERT OR REPLACE INTO settings (key, value) VALUES (?, ?)');
            foreach ([
                'initialized' => '1',
                'display_base_url' => '',
                'default_timezone' => $defaultTz,
            ] as $k => $v) {
                $setSetting->execute([$k, $v]);
            }

            // 1) Seed Reusable Self-Contained Widgets
            $insW = $pdo->prepare(
                'INSERT INTO widgets (type, name, config_json, cache_ttl, enabled, created_at, updated_at)
                 VALUES (?, ?, ?, ?, 1, ?, ?)'
            );

            $insW->execute([
                'clock_horizon',
                'Clock — Local Horizon',
                json_encode(['timezone' => $defaultTz, 'clock_format' => '24h', 'kicker' => 'AMBIENT HORIZON', 'subtitle' => 'LIVE DISPLAY']),
                0, $now, $now,
            ]);
            $wClock = (int)$pdo->lastInsertId();

            $insW->execute([
                'weather',
                'Weather — New York',
                json_encode([
                    'city' => 'New York', 'region' => 'NY, US',
                    'latitude' => 40.7128, 'longitude' => -74.0060,
                    'elevation_ft' => 33, 'units' => 'F',
                    'timezone' => 'America/New_York', 'climate_tag' => 'HUMID SUBTROPICAL',
                ]),
                600, $now, $now,
            ]);
            $wWxNy = (int)$pdo->lastInsertId();

            $insW->execute([
                'weather',
                'Weather — Toronto',
                json_encode([
                    'city' => 'Toronto', 'region' => 'ON, CA',
                    'latitude' => 43.6532, 'longitude' => -79.3832,
                    'elevation_ft' => 249, 'units' => 'C',
                    'timezone' => 'America/Toronto', 'climate_tag' => 'GREAT LAKES CONTINENTAL',
                ]),
                600, $now, $now,
            ]);
            $wWxTor = (int)$pdo->lastInsertId();

            $insW->execute([
                'weather_hud',
                'Weather HUD — New York & Toronto',
                json_encode([
                    'units' => 'F',
                    'locations' => [
                        ['city' => 'New York', 'region' => 'NY, US', 'latitude' => 40.7128, 'longitude' => -74.0060, 'elevation_ft' => 33, 'timezone' => 'America/New_York', 'climate_tag' => 'HUMID SUBTROPICAL'],
                        ['city' => 'Toronto', 'region' => 'ON, CA', 'latitude' => 43.6532, 'longitude' => -79.3832, 'elevation_ft' => 249, 'timezone' => 'America/Toronto', 'climate_tag' => 'GREAT LAKES CONTINENTAL'],
                    ],
                ]),
                600, $now, $now,
            ]);
            $wWxHud = (int)$pdo->lastInsertId();

            $insW->execute([
                'calendar',
                'Calendar — Home & Holidays',
                json_encode([
                    'timezone' => $defaultTz,
                    'weeks' => 2,
                    'feeds' => [
                        ['label' => 'US Holidays', 'url' => 'https://calendar.google.com/calendar/ical/en.usa%23holiday%40group.v.calendar.google.com/public/basic.ics', 'color' => 'cyan'],
                    ],
                    'include_all_day' => true,
                ]),
                600, $now, $now,
            ]);
            $wCal = (int)$pdo->lastInsertId();

            $insW->execute([
                'headlines',
                'News — Local & World Wire',
                json_encode([
                    'heading' => 'LOCAL HEADLINES',
                    'kicker' => 'B01 · LIVE WIRE',
                    'max_items' => 6,
                    'ambient_cycle' => true,
                    'feeds' => [
                        ['label' => 'NPR NEWS', 'url' => 'https://feeds.npr.org/1001/rss.xml'],
                        ['label' => 'BBC WORLD', 'url' => 'https://feeds.bbci.co.uk/news/rss.xml'],
                    ],
                ]),
                900, $now, $now,
            ]);
            $wNews = (int)$pdo->lastInsertId();

            $insW->execute([
                'todos',
                'Tasks — Daily To-Do List',
                json_encode([
                    'heading' => 'TASKS & TO-DO LIST',
                    'kicker' => 'P01 · DAILY CHECKLIST',
                    'allow_kiosk_toggle' => true,
                ]),
                0, $now, $now,
            ]);
            $wTodos = (int)$pdo->lastInsertId();

            $insW->execute([
                'reminders',
                'Reminders — Priority Alerts',
                json_encode([
                    'heading' => 'REMINDERS',
                    'allow_kiosk_toggle' => true,
                ]),
                0, $now, $now,
            ]);
            $wRem = (int)$pdo->lastInsertId();

            $insW->execute([
                'transit',
                'Transit — Toronto TTC',
                json_encode([
                    'heading' => 'TTC TRANSIT STATUS',
                    'mode' => 'ttc',
                    'stop_ids' => '',
                    'routes' => '',
                    'url' => '',
                    'lines' => [],
                ]),
                120, $now, $now,
            ]);
            $wTransit = (int)$pdo->lastInsertId();

            $insW->execute([
                'notes',
                'Brief — Household Bulletin',
                json_encode([
                    'kicker' => 'N01 · HOUSEHOLD BRIEF',
                    'heading' => 'TODAY\'S FOCUS',
                    'stat' => 'OK',
                    'stat_label' => 'HOME STATUS',
                    'lines' => [
                        '<strong>Ambient Rotation Active:</strong> This display cycles across configured Huddashi screens automatically.',
                        '<strong>Shared Widgets:</strong> Weather, Calendar, and Headlines cache once per widget and reuse cleanly across screens.',
                        '<strong>Customize Anytime:</strong> Add more cities, iCal feeds, or layouts from the internal Admin console.',
                    ],
                ]),
                0, $now, $now,
            ]);
            $wNote = (int)$pdo->lastInsertId();

            // 2) Seed Widget Items (Pinned Events for Calendar, Tasks for Todos, Alerts for Reminders)
            $insItem = $pdo->prepare(
                'INSERT INTO widget_items (widget_id, item_type, title, subtitle, category, state, priority, due_label, event_date, start_time, end_time, accent, completed, sort_order, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            $tzObj = new \DateTimeZone($defaultTz);
            $today = new \DateTimeImmutable('now', $tzObj);
            $sampleEvents = [
                [0, '09:30', '10:15', 'Morning Standup & Sync', 'Studio', 'emerald'],
                [0, '15:00', '16:00', 'Design System Review', 'Room 2B', 'cyan'],
                [1, '11:00', '12:00', 'Architecture Planning', 'Main Desk', 'cyan'],
                [2, '18:30', '20:00', 'Dinner with Friends', 'Downtown', 'emerald'],
                [3, '10:00', '10:45', 'Weekly Ops Check-in', 'Remote', 'cyan'],
                [5, '09:00', '11:00', 'Farmers Market Run', 'Central Plaza', 'emerald'],
                [7, '14:00', '15:00', 'Quarterly Roadmap Prep', 'Office', 'cyan'],
                [9, '16:30', '17:30', 'Dentist Appointment', 'East Clinic', 'violet'],
            ];
            foreach ($sampleEvents as $idx => [$offset, $st, $et, $title, $loc, $accent]) {
                $d = $today->modify(($offset >= 0 ? '+' : '') . $offset . ' days')->format('Y-m-d');
                $insItem->execute([$wCal, 'event', $title, $loc, '', 'upcoming', 'normal', '', $d, $st, $et, $accent, 0, $idx + 1, $now, $now]);
            }

            $sampleTodos = [
                ['Add personal Google/iCloud iCal link to Calendar widget', 'SETUP', 'high', 0, 'TODAY'],
                ['Drop off dry cleaning before 6 PM', 'ERRANDS', 'high', 0, 'TOMORROW'],
                ['Review weekly grocery & pantry checklist', 'HOME', 'normal', 0, 'THIS WEEK'],
                ['Back up home NAS photo archive', 'TECH', 'normal', 0, 'FRI'],
                ['Schedule winter HVAC filter swap', 'HOME', 'low', 0, 'NEXT WEEK'],
                ['Mount wall display in hallway frame', 'SETUP', 'normal', 1, 'DONE'],
            ];
            foreach ($sampleTodos as $idx => [$title, $cat, $prio, $done, $due]) {
                $insItem->execute([$wTodos, 'todo', $title, '', $cat, 'due', $prio, $due, '', '', '', 'cyan', $done, $idx + 1, $now, $now]);
            }

            $sampleReminders = [
                ['Confirm travel itinerary & boarding pass', 'Check flight gate 24h prior', 'urgent', 'TODAY · 18:00'],
                ['Water indoor plants & check smart sensors', 'Living room & patio', 'due', 'DUE TODAY'],
                ['Submit utility meter reading', 'Monthly billing portal', 'due', 'TOMORROW'],
                ['Renew annual library & transit pass', 'Auto-renew disabled', 'upcoming', 'NEXT WEEK'],
                ['Order replacement espresso filter', 'Kitchen supplies', 'done', 'COMPLETED'],
            ];
            foreach ($sampleReminders as $idx => [$title, $sub, $state, $due]) {
                $insItem->execute([$wRem, 'reminder', $title, $sub, '', $state, 'normal', $due, '', '', '', 'cyan', $state === 'done' ? 1 : 0, $idx + 1, $now, $now]);
            }

            // 3) Seed 4 Preconfigured Pages Using Different Architectural Layouts + Reused Widgets
            $insPage = $pdo->prepare(
                'INSERT INTO pages (slug_token, layout_id, title, subtitle, theme, texture, timezone, refresh_seconds, config_json, enabled, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)'
            );
            $insSlot = $pdo->prepare(
                'INSERT INTO page_slots (page_id, slot_key, widget_id, slot_config_json) VALUES (?, ?, ?, ?)'
            );

            // Page 1: Basic Overview (fusion_briefing)
            $insPage->execute([Helpers::generateToken(), 'fusion_briefing', 'Basic Overview', 'AMBIENT OVERVIEW', 'night-slate', 'subpixel', $defaultTz, 300, '{}', $now, $now]);
            $pOverview = (int)$pdo->lastInsertId();
            $insSlot->execute([$pOverview, 'header_left',  $wClock,   json_encode(['mode' => 'auto'])]);
            $insSlot->execute([$pOverview, 'header_right', $wWxNy,    json_encode(['mode' => 'horizon'])]);
            $insSlot->execute([$pOverview, 'main_left',    $wCal,     json_encode(['mode' => 'grid_2w'])]);
            $insSlot->execute([$pOverview, 'right_rail',   $wNews,    json_encode(['mode' => 'editorial'])]);
            $insSlot->execute([$pOverview, 'footer_strip', $wTransit, json_encode(['mode' => 'ticker'])]);

            // Page 2: Local Weather Spread (hud_showcase)
            $insPage->execute([Helpers::generateToken(), 'hud_showcase', 'Local Weather Spread', 'ATMOSPHERIC HUD', 'night-slate', 'subpixel', $defaultTz, 300, '{}', $now, $now]);
            $pWeather = (int)$pdo->lastInsertId();
            $insSlot->execute([$pWeather, 'stage_main',   $wWxHud, json_encode(['mode' => 'auto'])]);
            $insSlot->execute([$pWeather, 'right_top',    $wWxNy,  json_encode(['mode' => 'brief'])]);
            $insSlot->execute([$pWeather, 'right_bottom', $wWxNy,  json_encode(['mode' => 'forecast_7d'])]);

            // Page 3: Personal Dashboard (fusion_split)
            $insPage->execute([Helpers::generateToken(), 'fusion_split', 'Personal Dashboard', 'PERSONAL BRIEFING', 'night-slate', 'subpixel', $defaultTz, 300, '{}', $now, $now]);
            $pPersonal = (int)$pdo->lastInsertId();
            $insSlot->execute([$pPersonal, 'header_left',  $wClock,   json_encode(['mode' => 'auto'])]);
            $insSlot->execute([$pPersonal, 'header_right', $wWxNy,    json_encode(['mode' => 'compact'])]);
            $insSlot->execute([$pPersonal, 'main_left',    $wCal,     json_encode(['mode' => 'grid_2w'])]);
            $insSlot->execute([$pPersonal, 'right_top',    $wTodos,   json_encode(['mode' => 'full'])]);
            $insSlot->execute([$pPersonal, 'right_bottom', $wRem,     json_encode(['mode' => 'blocks'])]);
            $insSlot->execute([$pPersonal, 'footer_strip', $wTransit, json_encode(['mode' => 'ticker'])]);

            // Page 4: Toronto Weather & Wire (dual_horizon — demonstrates reusing widgets & a second weather city!)
            $insPage->execute([Helpers::generateToken(), 'dual_horizon', 'Toronto Weather & Wire', 'CITY BRIEFING', 'night-slate', 'subpixel', 'America/Toronto', 300, '{}', $now, $now]);
            $pToronto = (int)$pdo->lastInsertId();
            $insSlot->execute([$pToronto, 'top_bar',      $wClock,   json_encode(['mode' => 'compact'])]);
            $insSlot->execute([$pToronto, 'col_left',     $wWxTor,   json_encode(['mode' => 'forecast_7d'])]);
            $insSlot->execute([$pToronto, 'col_right',    $wNews,    json_encode(['mode' => 'editorial'])]);
            $insSlot->execute([$pToronto, 'footer_strip', $wTransit, json_encode(['mode' => 'ticker'])]);

            // 4) Seed a Starter Rotation Playlist (/r/<token>)
            $insRot = $pdo->prepare(
                'INSERT INTO rotations (slug_token, name, interval_seconds, transition, show_indicator, enabled, created_at, updated_at)
                 VALUES (?, ?, ?, ?, 1, 1, ?, ?)'
            );
            $insRot->execute([Helpers::generateToken(), 'Living Room Wall Rotation', 25, 'crossfade', $now, $now]);
            $rotId = (int)$pdo->lastInsertId();

            $insRp = $pdo->prepare('INSERT INTO rotation_pages (rotation_id, page_id, duration_seconds, sort_order) VALUES (?, ?, ?, ?)');
            $insRp->execute([$rotId, $pOverview, 25, 1]);
            $insRp->execute([$rotId, $pWeather,  25, 2]);
            $insRp->execute([$rotId, $pPersonal, 25, 3]);
            $insRp->execute([$rotId, $pToronto,  20, 4]);

            $pdo->exec('COMMIT;');
        } catch (\Throwable $e) {
            try {
                $pdo->exec('ROLLBACK;');
            } catch (\Throwable) {
                // Ignore rollback failure if no transaction active
            }
            throw $e;
        }
    }

    /**
     * Check SQLite-backed IP + global login throttling without sleeping FPM workers.
     * Returns seconds remaining in lockout (0 if allowed).
     */
    public static function loginLockRemaining(string $clientIp): int
    {
        $now = time();
        $pdo = self::pdo();
        $stmt = $pdo->prepare('SELECT MAX(lock_until) FROM login_attempts WHERE bucket IN (?, ?)');
        $stmt->execute(['ip:' . $clientIp, 'global']);
        $lockUntil = (int)($stmt->fetchColumn() ?: 0);
        return $lockUntil > $now ? ($lockUntil - $now) : 0;
    }

    public static function recordLoginFailure(string $clientIp): int
    {
        $now = time();
        $pdo = self::pdo();
        // Prune stale buckets older than 1 hour
        $pdo->prepare('DELETE FROM login_attempts WHERE updated_at < ?')->execute([$now - 3600]);

        $limits = [
            'ip:' . $clientIp => ['max' => 5, 'lock' => 30],
            'global'          => ['max' => 20, 'lock' => 30],
        ];
        $maxWait = 0;

        foreach ($limits as $bucket => $cfg) {
            $sel = $pdo->prepare('SELECT failures, lock_until, updated_at FROM login_attempts WHERE bucket = ?');
            $sel->execute([$bucket]);
            $row = $sel->fetch();
            $fails = ($row && ($now - (int)$row['updated_at']) < 600) ? ((int)$row['failures'] + 1) : 1;
            $lockUntil = ($row && (int)$row['lock_until'] > $now) ? (int)$row['lock_until'] : 0;
            if ($fails >= $cfg['max']) {
                $lockUntil = $now + $cfg['lock'];
                $fails = 0;
            }
            $up = $pdo->prepare(
                'INSERT OR REPLACE INTO login_attempts (bucket, failures, lock_until, updated_at) VALUES (?, ?, ?, ?)'
            );
            $up->execute([$bucket, $fails, $lockUntil, $now]);
            if ($lockUntil > $now) {
                $maxWait = max($maxWait, $lockUntil - $now);
            }
        }
        return $maxWait;
    }

    public static function clearLoginFailures(string $clientIp): void
    {
        $pdo = self::pdo();
        $pdo->prepare('DELETE FROM login_attempts WHERE bucket = ?')->execute(['ip:' . $clientIp]);
        $pdo->prepare('UPDATE login_attempts SET failures = 0, lock_until = 0 WHERE bucket = ?')->execute(['global']);
    }

    public static function getSetting(string $key, string $default = ''): string
    {
        $stmt = self::pdo()->prepare('SELECT value FROM settings WHERE key = ?');
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return $val === false ? $default : (string)$val;
    }

    public static function setSetting(string $key, string $value): void
    {
        $stmt = self::pdo()->prepare('INSERT OR REPLACE INTO settings (key, value) VALUES (?, ?)');
        $stmt->execute([$key, $value]);
    }

    public static function allSettings(): array
    {
        $rows = self::pdo()->query('SELECT key, value FROM settings')->fetchAll();
        $out = [];
        foreach ($rows as $row) {
            $out[$row['key']] = $row['value'];
        }
        return $out;
    }

    public static function clearAllCaches(): int
    {
        $pdo = self::pdo();
        $c1 = $pdo->exec('DELETE FROM widget_cache') ?: 0;
        $c2 = $pdo->exec('DELETE FROM http_cache') ?: 0;
        return $c1 + $c2;
    }
}
