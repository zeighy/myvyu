<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use MyVyu\AppearanceRegistry;
use MyVyu\Database;
use MyVyu\Helpers;
use MyVyu\LayoutRegistry;
use MyVyu\Repositories\PageRepository;
use MyVyu\Repositories\RotationRepository;
use MyVyu\Repositories\WidgetRepository;
use MyVyu\Services\TaskSyncService;
use MyVyu\Services\TransitService;
use MyVyu\Services\WeatherService;
use MyVyu\Services\WidgetDataService;
use MyVyu\WidgetRegistry;

$adminPassword = trim((string)(getenv('MYVYU_ADMIN_PASSWORD') ?: ''));
if (!Helpers::isAllowedAdminHost($_SERVER['HTTP_HOST'] ?? null, $adminPassword !== '')) {
    http_response_code(421);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Host header not permitted for myvyu Admin. Use localhost/127.0.0.1, set MYVYU_ADMIN_PASSWORD, or configure MYVYU_ADMIN_ALLOWED_HOSTS.";
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

Helpers::startAdminSession();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$uriPath = rtrim($uriPath, '/') ?: '/';

// Optional Admin Password Auth
if ($adminPassword !== '') {
    if ($uriPath === '/logout' && $method === 'POST') {
        $csrfIn = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!Helpers::verifyCsrf(is_string($csrfIn) ? $csrfIn : null)) {
            http_response_code(403);
            echo 'Invalid CSRF token.';
            exit;
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        Helpers::redirect('/login');
    }
    if ($uriPath === '/login') {
        $loginError = null;
        if ($method === 'POST') {
            $csrfIn = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
            $clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
            $waitSec = Database::loginLockRemaining($clientIp);
            if ($waitSec > 0) {
                http_response_code(429);
                header('Retry-After: ' . $waitSec);
                $loginError = 'Too many failed attempts. Please wait ' . $waitSec . ' seconds.';
            } elseif (!Helpers::verifyCsrf(is_string($csrfIn) ? $csrfIn : null)) {
                http_response_code(403);
                $loginError = 'Invalid or expired form token. Please try again.';
            } elseif (hash_equals($adminPassword, (string)($_POST['password'] ?? ''))) {
                Database::clearLoginFailures($clientIp);
                session_regenerate_id(true);
                $_SESSION['myvyu_admin_auth'] = true;
                Helpers::redirect('/');
            } else {
                $lockedFor = Database::recordLoginFailure($clientIp);
                if ($lockedFor > 0) {
                    http_response_code(429);
                    header('Retry-After: ' . $lockedFor);
                    $loginError = 'Too many failed attempts. Please wait ' . $lockedFor . ' seconds.';
                } else {
                    http_response_code(401);
                    $loginError = 'Invalid administrator password.';
                }
            }
        }
        require dirname(__DIR__) . '/views/admin/login.php';
        exit;
    }
    if (empty($_SESSION['myvyu_admin_auth'])) {
        Helpers::redirect('/login');
    }
}

$submittedCsrf = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
if ($method === 'POST' && !Helpers::verifyCsrf(is_string($submittedCsrf) ? $submittedCsrf : null)) {
    http_response_code(403);
    echo 'Invalid CSRF token.';
    exit;
}

/* ============================================================================
   ADMIN JSON APIS (Geocode Lookup & Live Per-Widget Cache Refresh/Test)
   ============================================================================ */
if ($uriPath === '/api/geocode' && $method === 'POST') {
    $q = (string)($_POST['q'] ?? $_GET['q'] ?? '');
    Helpers::jsonResponse(['results' => WeatherService::geocode($q)]);
}

if (preg_match('#^/api/refresh-widget/(\d+)$#', $uriPath, $m) && $method === 'POST') {
    $widget = WidgetRepository::findById((int)$m[1]);
    if (!$widget) {
        Helpers::jsonResponse(['ok' => false, 'summary' => 'Widget not found'], 404);
    }
    $data = WidgetDataService::resolve($widget, true);
    $ok = (bool)($data['ok'] ?? true);
    $summary = match ((string)$widget['type']) {
        'weather' => $ok
            ? sprintf('%s: %d°F (%d°C), %s · Cached for %ds', $data['city'], $data['current']['temp_f'], $data['current']['temp_c'], $data['current']['cond'], (int)$widget['cache_ttl'])
            : ('Error: ' . ($data['error'] ?? 'failed')),
        'weather_hud' => $ok
            ? sprintf('Loaded %d location(s) (%s) · Cached for %ds', count($data['locations'] ?? []), implode(', ', array_column($data['locations'] ?? [], 'city')), (int)$widget['cache_ttl'])
            : ('Error: ' . ($data['error'] ?? 'failed')),
        'calendar' => sprintf('Synced %d upcoming events across %d week(s)%s', count($data['upcoming'] ?? []), count($data['weeks'] ?? []), !empty($data['errors']) ? ' (warnings: ' . implode('; ', $data['errors']) . ')' : ''),
        'headlines' => sprintf('Fetched %d live headlines · Cached for %ds', count($data['items'] ?? []), (int)$widget['cache_ttl']),
        'transit' => sprintf('Ready · %d transit route/alert lines', count($data['lines'] ?? [])),
        'todos' => sprintf('%d open / %d total tasks', (int)($data['open_count'] ?? 0), (int)($data['total_count'] ?? 0)),
        'reminders' => sprintf('%d priority / %d total reminders', (int)($data['priority_count'] ?? 0), (int)($data['total_count'] ?? 0)),
        default => 'Widget ready',
    };
    Helpers::jsonResponse(['ok' => $ok, 'summary' => $summary]);
}

$render = static function (string $view, array $vars = []) use ($adminPassword): void {
    $vars['flash'] = Helpers::consumeFlash();
    $vars['csrf'] = Helpers::csrfToken();
    $vars['hasPassword'] = $adminPassword !== '';
    $vars['settings'] = Database::allSettings();
    extract($vars, EXTR_SKIP);
    ob_start();
    require dirname(__DIR__) . '/views/admin/' . $view . '.php';
    $content = ob_get_clean();
    require dirname(__DIR__) . '/views/admin/layout.php';
    exit;
};

/* ============================================================================
   1. DISPLAY PAGES
   ============================================================================ */
if ($uriPath === '/' || $uriPath === '/pages') {
    $pages = PageRepository::all();
    $widgets = WidgetRepository::all();
    $rotations = RotationRepository::all();
    $cachedCount = count(array_filter($widgets, static fn(array $w): bool => !empty($w['cache_fetched_at'])));

    $render('dashboard', [
        'activeNav' => 'pages',
        'pageTitle' => 'Display Pages',
        'pages' => $pages,
        'widgetCount' => count($widgets),
        'rotationCount' => count($rotations),
        'cachedCount' => $cachedCount,
    ]);
}

if ($uriPath === '/pages/new' && $method === 'GET') {
    $layoutId = (string)($_GET['layout'] ?? 'fusion_briefing');
    $layout = LayoutRegistry::get($layoutId);
    $render('page_form', [
        'activeNav' => 'pages',
        'pageTitle' => 'New Display Page',
        'isEdit' => false,
        'page' => [
            'id' => 0,
            'layout_id' => $layout['id'],
            'title' => '',
            'subtitle' => '',
            'theme' => 'night-slate',
            'texture' => 'subpixel',
            'timezone' => Database::getSetting('default_timezone', 'America/New_York'),
            'refresh_seconds' => 300,
            'enabled' => 1,
            'config' => [],
            'slots' => [],
        ],
        'allWidgets' => WidgetRepository::all(),
        'globalAppearance' => AppearanceRegistry::get(),
        'presets' => AppearanceRegistry::presets(),
        'colorFields' => AppearanceRegistry::colorFields(),
        'bgEffects' => AppearanceRegistry::backgroundEffects(),
        'bgBlurs' => AppearanceRegistry::backgroundBlurs(),
    ]);
}

$parsePageConfig = static function (array $post, ?array $existing = null): array {
    $cfg = is_array($existing['config'] ?? null) ? $existing['config'] : [];
    $override = AppearanceRegistry::sanitizePageOverride([
        'override_colors' => !empty($post['page_override_colors']),
        'preset'          => (string)($post['page_appearance_preset'] ?? 'huddashi_default'),
        'colors'          => is_array($post['page_appearance_colors'] ?? null) ? $post['page_appearance_colors'] : [],
        'bg_effect'       => (string)($post['page_bg_effect'] ?? 'inherit'),
        'custom_bg_url'   => trim((string)($post['page_custom_bg_url'] ?? '')),
        'bg_blur'         => (string)($post['page_bg_blur'] ?? 'inherit'),
    ]);
    if (empty($override)) {
        unset($cfg['appearance_override']);
    } else {
        $cfg['appearance_override'] = $override;
    }
    return $cfg;
};

$parseSlots = static function (string $layoutId, array $post): array {
    $lay = LayoutRegistry::get($layoutId);
    $slotSpecs = $lay['slots'] ?? [];
    $slotWidgets = (array)($post['slot_widget'] ?? []);
    $slotModes = (array)($post['slot_mode'] ?? []);
    $out = [];
    foreach ($slotWidgets as $slotKey => $wid) {
        $sk = (string)$slotKey;
        $widInt = (int)$wid;
        if ($widInt <= 0 || !isset($slotSpecs[$sk])) {
            continue;
        }
        $w = WidgetRepository::findById($widInt);
        if (!$w) {
            continue;
        }
        $slotSize = (string)$slotSpecs[$sk]['size'];
        if (!WidgetRegistry::isCompatible((string)$w['type'], $slotSize)) {
            continue;
        }
        $safeMode = WidgetRegistry::sanitizeMode((string)$w['type'], $slotSize, (string)($slotModes[$sk] ?? 'auto'));
        $out[$sk] = [
            'widget_id' => $widInt,
            'slot_config' => ['mode' => $safeMode],
        ];
    }
    return $out;
};

if ($uriPath === '/pages/create' && $method === 'POST') {
    $layoutId = (string)($_POST['layout_id'] ?? 'fusion_briefing');
    $title = trim((string)($_POST['title'] ?? '')) ?: LayoutRegistry::get($layoutId)['label'];
    PageRepository::create([
        'layout_id' => $layoutId,
        'title' => $title,
        'subtitle' => trim((string)($_POST['subtitle'] ?? '')),
        'theme' => (string)($_POST['theme'] ?? 'night-slate'),
        'texture' => (string)($_POST['texture'] ?? 'subpixel'),
        'timezone' => (string)($_POST['timezone'] ?? 'America/New_York'),
        'refresh_seconds' => (int)($_POST['refresh_seconds'] ?? 300),
        'config' => $parsePageConfig($_POST, null),
        'enabled' => !empty($_POST['enabled']),
    ], $parseSlots($layoutId, $_POST));

    Helpers::flash('success', "Created display page \"{$title}\" with a unique display URL.");
    Helpers::redirect('/');
}

if (preg_match('#^/pages/(\d+)/edit$#', $uriPath, $m) && $method === 'GET') {
    $page = PageRepository::findById((int)$m[1]);
    if (!$page) {
        Helpers::flash('error', 'Page not found.');
        Helpers::redirect('/');
    }
    $render('page_form', [
        'activeNav' => 'pages',
        'pageTitle' => 'Configure Page — ' . $page['title'],
        'isEdit' => true,
        'page' => $page,
        'rotationContext' => RotationRepository::orientationContextForPage((int)$page['id']),
        'allWidgets' => WidgetRepository::all(),
        'globalAppearance' => AppearanceRegistry::get(),
        'presets' => AppearanceRegistry::presets(),
        'colorFields' => AppearanceRegistry::colorFields(),
        'bgEffects' => AppearanceRegistry::backgroundEffects(),
        'bgBlurs' => AppearanceRegistry::backgroundBlurs(),
    ]);
}

if (preg_match('#^/pages/(\d+)/update$#', $uriPath, $m) && $method === 'POST') {
    $id = (int)$m[1];
    $existing = PageRepository::findById($id);
    if (!$existing) {
        Helpers::flash('error', 'Page not found.');
        Helpers::redirect('/');
    }
    $title = trim((string)($_POST['title'] ?? '')) ?: $existing['title'];
    $nextLayoutId = (string)($_POST['layout_id'] ?? $existing['layout_id']);
    PageRepository::update($id, [
        'layout_id' => $nextLayoutId,
        'title' => $title,
        'subtitle' => trim((string)($_POST['subtitle'] ?? '')),
        'theme' => (string)($_POST['theme'] ?? 'night-slate'),
        'texture' => (string)($_POST['texture'] ?? 'subpixel'),
        'timezone' => (string)($_POST['timezone'] ?? 'America/New_York'),
        'refresh_seconds' => (int)($_POST['refresh_seconds'] ?? 300),
        'config' => $parsePageConfig($_POST, $existing),
        'enabled' => !empty($_POST['enabled']),
    ], $parseSlots($nextLayoutId, $_POST));

    Helpers::flash('success', "Updated layout and widget slots for \"{$title}\".");
    Helpers::redirect('/');
}

if (preg_match('#^/pages/(\d+)/clone$#', $uriPath, $m) && $method === 'POST') {
    $nid = PageRepository::clonePage((int)$m[1]);
    Helpers::flash($nid ? 'success' : 'error', $nid ? 'Cloned page with a brand-new unique display URL.' : 'Clone failed.');
    Helpers::redirect('/');
}

if (preg_match('#^/pages/(\d+)/rotate$#', $uriPath, $m) && $method === 'POST') {
    PageRepository::rotateToken((int)$m[1]);
    Helpers::flash('success', 'Rotated display page URL token.');
    Helpers::redirect('/');
}

if (preg_match('#^/pages/(\d+)/delete$#', $uriPath, $m) && $method === 'POST') {
    PageRepository::delete((int)$m[1]);
    Helpers::flash('success', 'Deleted display page.');
    Helpers::redirect('/');
}

/* ============================================================================
   2. REUSABLE SELF-CONTAINED WIDGETS
   ============================================================================ */
if ($uriPath === '/widgets' && $method === 'GET') {
    $filter = (string)($_GET['type'] ?? '');
    $render('widgets', [
        'activeNav' => 'widgets',
        'pageTitle' => 'Reusable Widgets',
        'widgets' => WidgetRepository::all($filter !== '' ? $filter : null),
        'usage' => WidgetRepository::usageCounts(),
        'filterType' => $filter,
    ]);
}

if ($uriPath === '/widgets/new' && $method === 'GET') {
    $type = (string)($_GET['type'] ?? 'weather');
    if (!isset(WidgetRegistry::all()[$type])) {
        $type = 'weather';
    }
    $meta = WidgetRegistry::get($type);
    $render('widget_form', [
        'activeNav' => 'widgets',
        'pageTitle' => 'New ' . $meta['label'],
        'isEdit' => false,
        'widget' => [
            'id' => 0,
            'type' => $type,
            'name' => '',
            'cache_ttl' => (int)$meta['default_ttl'],
            'enabled' => 1,
            'config' => [],
        ],
        'items' => [],
    ]);
}

$parseWidgetConfig = static function (string $type, array $post, ?array $existing = null): array {
    switch ($type) {
        case 'clock_horizon':
            return [
                'timezone' => Helpers::safeTimezone($post['timezone'] ?? null),
                'clock_format' => ($post['clock_format'] ?? '24h') === '12h' ? '12h' : '24h',
                'kicker' => strtoupper(trim((string)($post['kicker'] ?? 'AMBIENT HORIZON'))),
                'subtitle' => strtoupper(trim((string)($post['subtitle'] ?? 'LIVE DISPLAY'))),
            ];
        case 'weather':
            return [
                'city' => trim((string)($post['city'] ?? 'New York')),
                'region' => trim((string)($post['region'] ?? '')),
                'latitude' => (float)($post['latitude'] ?? 40.7128),
                'longitude' => (float)($post['longitude'] ?? -74.0060),
                'elevation_ft' => (int)($post['elevation_ft'] ?? 0),
                'units' => ($post['units'] ?? 'F') === 'C' ? 'C' : 'F',
                'timezone' => Helpers::safeTimezone($post['timezone'] ?? null),
                'climate_tag' => strtoupper(trim((string)($post['climate_tag'] ?? 'LOCAL STATION'))),
            ];
        case 'weather_hud':
            $rawLines = preg_split('/\r?\n/', trim((string)($post['locations_text'] ?? ''))) ?: [];
            $locs = [];
            foreach ($rawLines as $ln) {
                $ln = trim($ln);
                if ($ln === '') continue;
                $parts = array_map('trim', explode('|', $ln));
                if (count($parts) >= 3) {
                    $locs[] = [
                        'city' => $parts[0],
                        'latitude' => (float)$parts[1],
                        'longitude' => (float)$parts[2],
                        'timezone' => Helpers::safeTimezone($parts[3] ?? 'America/New_York'),
                        'elevation_ft' => (int)($parts[4] ?? 0),
                        'climate_tag' => strtoupper($parts[5] ?? 'LOCAL STATION'),
                    ];
                }
            }
            return [
                'units' => ($post['units'] ?? 'F') === 'C' ? 'C' : 'F',
                'locations' => $locs,
            ];
        case 'calendar':
            $rawLines = preg_split('/\r?\n/', trim((string)($post['feeds_text'] ?? ''))) ?: [];
            $feeds = [];
            foreach ($rawLines as $ln) {
                $ln = trim($ln);
                if ($ln === '') continue;
                $parts = array_map('trim', explode('|', $ln));
                if (count($parts) === 1) {
                    $feeds[] = ['label' => 'Calendar', 'url' => Helpers::normalizeUrl($parts[0]), 'color' => 'cyan'];
                } else {
                    $feeds[] = [
                        'label' => $parts[0] ?: 'Calendar',
                        'url' => Helpers::normalizeUrl($parts[1] ?? ''),
                        'color' => in_array($parts[2] ?? '', ['cyan', 'emerald', 'violet', 'amber'], true) ? $parts[2] : 'cyan',
                    ];
                }
            }
            $caldavPass = (string)($post['caldav_password'] ?? '');
            if ($caldavPass === '' && empty($post['clear_caldav_password']) && is_array($existing)) {
                $caldavPass = (string)($existing['caldav_password'] ?? '');
            }
            return [
                'timezone' => Helpers::safeTimezone($post['timezone'] ?? null),
                'weeks' => (int)($post['weeks'] ?? 2) === 1 ? 1 : 2,
                'include_all_day' => !empty($post['include_all_day']),
                'feeds' => $feeds,
                'caldav_url' => trim((string)($post['caldav_url'] ?? '')),
                'caldav_username' => trim((string)($post['caldav_username'] ?? '')),
                'caldav_password' => $caldavPass,
                'caldav_label' => trim((string)($post['caldav_label'] ?? 'CalDAV')) ?: 'CalDAV',
                'caldav_color' => in_array($post['caldav_color'] ?? '', ['cyan', 'emerald', 'violet', 'amber'], true) ? $post['caldav_color'] : 'emerald',
            ];
        case 'headlines':
            $rawLines = preg_split('/\r?\n/', trim((string)($post['feeds_text'] ?? ''))) ?: [];
            $feeds = [];
            foreach ($rawLines as $ln) {
                $ln = trim($ln);
                if ($ln === '') continue;
                if (str_contains($ln, '|')) {
                    [$lbl, $u] = array_map('trim', explode('|', $ln, 2));
                } else {
                    $lbl = 'NEWS';
                    $u = $ln;
                }
                if ($u !== '') {
                    $feeds[] = ['label' => strtoupper($lbl ?: 'NEWS'), 'url' => Helpers::normalizeUrl($u)];
                }
            }
            return [
                'heading' => strtoupper(trim((string)($post['heading'] ?? 'LOCAL HEADLINES'))),
                'kicker' => strtoupper(trim((string)($post['kicker'] ?? 'B01 · LIVE WIRE'))),
                'max_items' => max(2, min(12, (int)($post['max_items'] ?? 6))),
                'ambient_cycle' => !empty($post['ambient_cycle']),
                'feeds' => $feeds,
            ];
        case 'todos':
            $sourceMode = array_key_exists((string)($post['source_mode'] ?? 'local'), TaskSyncService::PROVIDERS)
                ? (string)$post['source_mode'] : 'local';
            $apiTok = trim((string)($post['api_token'] ?? ''));
            if ($apiTok === '' && empty($post['clear_api_token']) && is_array($existing)) {
                $apiTok = (string)($existing['api_token'] ?? '');
            }
            return [
                'heading' => strtoupper(trim((string)($post['heading'] ?? 'TASKS & TO-DO LIST'))),
                'kicker' => strtoupper(trim((string)($post['kicker'] ?? 'P01 · DAILY CHECKLIST'))),
                'allow_kiosk_toggle' => !empty($post['allow_kiosk_toggle']),
                'source_mode' => $sourceMode,
                'service_url' => trim((string)($post['service_url'] ?? '')),
                'username' => trim((string)($post['username'] ?? '')),
                'api_token' => $apiTok,
                'project_id' => trim((string)($post['project_id'] ?? '')),
                'filter_query' => trim((string)($post['filter_query'] ?? '')),
            ];
        case 'reminders':
            return [
                'heading' => strtoupper(trim((string)($post['heading'] ?? 'REMINDERS'))),
                'allow_kiosk_toggle' => !empty($post['allow_kiosk_toggle']),
            ];
        case 'transit':
            $mode = array_key_exists((string)($post['mode'] ?? 'manual'), TransitService::MODES)
                ? (string)$post['mode'] : 'manual';
            $rawLines = preg_split('/\r?\n/', trim((string)($post['lines_text'] ?? ''))) ?: [];
            $lines = [];
            foreach ($rawLines as $ln) {
                $ln = trim($ln);
                if ($ln === '') continue;
                $parts = array_map('trim', explode('|', $ln));
                $lines[] = [
                    'line' => $parts[0] ?? 'TRN',
                    'destination' => $parts[1] ?? '',
                    'frequency' => $parts[2] ?? '',
                    'status' => $parts[3] ?? 'On Time',
                    'note' => $parts[4] ?? '',
                ];
            }
            return [
                'heading' => strtoupper(trim((string)($post['heading'] ?? 'TRANSIT STATUS'))),
                'mode' => $mode,
                'stop_ids' => trim((string)($post['stop_ids'] ?? '')),
                'routes' => trim((string)($post['routes'] ?? '')),
                'url' => trim((string)($post['url'] ?? '')),
                'lines' => $lines,
            ];
        case 'markets':
            $rawSyms = preg_split('/[\r\n,;\s]+/', trim((string)($post['symbols_text'] ?? ''))) ?: [];
            $syms = array_values(array_filter(array_map('strtoupper', array_map('trim', $rawSyms)), static fn(string $s): bool => $s !== ''));
            return [
                'heading' => strtoupper(trim((string)($post['heading'] ?? 'MARKETS & CRYPTO'))),
                'kicker' => strtoupper(trim((string)($post['kicker'] ?? 'M01 · LIVE QUOTES'))),
                'currency' => in_array(strtolower((string)($post['currency'] ?? 'usd')), ['usd', 'cad', 'eur', 'gbp'], true)
                    ? strtolower((string)$post['currency']) : 'usd',
                'symbols' => $syms ?: ['SPY', 'XIU.TO', 'CAD=X', 'BTC', 'ETH'],
            ];
        case 'world_clocks':
            $rawLines = preg_split('/\r?\n/', trim((string)($post['cities_text'] ?? ''))) ?: [];
            $cities = [];
            foreach ($rawLines as $ln) {
                $ln = trim($ln);
                if ($ln === '') continue;
                $parts = array_map('trim', explode('|', $ln, 2));
                if (count($parts) === 2 && $parts[0] !== '') {
                    $cities[] = ['label' => $parts[0], 'timezone' => Helpers::safeTimezone($parts[1])];
                }
            }
            return [
                'heading' => strtoupper(trim((string)($post['heading'] ?? 'WORLD CLOCKS'))),
                'clock_format' => ($post['clock_format'] ?? '24h') === '12h' ? '12h' : '24h',
                'cities' => $cities ?: [
                    ['label' => 'Toronto', 'timezone' => 'America/Toronto'],
                    ['label' => 'London', 'timezone' => 'Europe/London'],
                    ['label' => 'Tokyo', 'timezone' => 'Asia/Tokyo'],
                ],
            ];
        case 'photo_frame':
            $rawLines = preg_split('/\r?\n/', trim((string)($post['photos_text'] ?? ''))) ?: [];
            $photos = [];
            foreach ($rawLines as $ln) {
                $ln = trim($ln);
                if ($ln === '') continue;
                $parts = array_map('trim', explode('|', $ln));
                if (!empty($parts[0])) {
                    $photos[] = [
                        'url' => $parts[0],
                        'caption' => $parts[1] ?? '',
                        'credit' => $parts[2] ?? '',
                    ];
                }
            }
            return [
                'heading' => strtoupper(trim((string)($post['heading'] ?? 'AMBIENT GALLERY'))),
                'source_mode' => ($post['source_mode'] ?? 'wikimedia_potd') === 'custom' ? 'custom' : 'wikimedia_potd',
                'fit' => ($post['fit'] ?? 'cover') === 'contain' ? 'contain' : 'cover',
                'show_caption' => !empty($post['show_caption']),
                'photos' => $photos,
            ];
        case 'custom_html':
            return [
                'heading' => trim((string)($post['heading'] ?? 'Custom Widget')),
                'render_mode' => ($post['render_mode'] ?? 'iframe') === 'inline' ? 'inline' : 'iframe',
                'html' => (string)($post['html_code'] ?? ''),
                'css' => (string)($post['css_code'] ?? ''),
                'js' => (string)($post['js_code'] ?? ''),
            ];
        case 'notes':
            $rawLines = preg_split('/\r?\n/', trim((string)($post['lines_text'] ?? ''))) ?: [];
            $lines = array_values(array_filter(array_map('trim', $rawLines), static fn(string $s): bool => $s !== ''));
            return [
                'kicker' => strtoupper(trim((string)($post['kicker'] ?? 'N01 · BRIEF'))),
                'heading' => strtoupper(trim((string)($post['heading'] ?? 'HOUSEHOLD BRIEF'))),
                'stat' => strtoupper(trim((string)($post['stat'] ?? ''))),
                'stat_label' => strtoupper(trim((string)($post['stat_label'] ?? ''))),
                'lines' => $lines,
            ];
    }
    return [];
};

if ($uriPath === '/widgets/create' && $method === 'POST') {
    $type = (string)($_POST['type'] ?? 'weather');
    if (!isset(WidgetRegistry::all()[$type])) {
        Helpers::flash('error', 'Unsupported widget type.');
        Helpers::redirect('/widgets');
    }
    $name = trim((string)($_POST['name'] ?? '')) ?: WidgetRegistry::get($type)['label'];
    $ttl = isset($_POST['cache_ttl']) ? max(0, (int)$_POST['cache_ttl']) : null;
    $id = WidgetRepository::create($type, $name, $parseWidgetConfig($type, $_POST), $ttl, !empty($_POST['enabled']));
    Helpers::flash('success', "Created widget \"{$name}\".");
    if (in_array($type, ['todos', 'reminders', 'calendar'], true)) {
        Helpers::redirect('/widgets/' . $id . '/edit');
    }
    Helpers::redirect('/widgets');
}

if (preg_match('#^/widgets/(\d+)/edit$#', $uriPath, $m) && $method === 'GET') {
    $widget = WidgetRepository::findById((int)$m[1]);
    if (!$widget) {
        Helpers::flash('error', 'Widget not found.');
        Helpers::redirect('/widgets');
    }
    $itemType = match ((string)$widget['type']) {
        'todos' => 'todo',
        'reminders' => 'reminder',
        'calendar' => 'event',
        default => null,
    };
    $render('widget_form', [
        'activeNav' => 'widgets',
        'pageTitle' => 'Edit Widget — ' . $widget['name'],
        'isEdit' => true,
        'widget' => $widget,
        'items' => $itemType ? WidgetRepository::itemsForWidget((int)$widget['id'], $itemType) : [],
    ]);
}

if (preg_match('#^/widgets/(\d+)/update$#', $uriPath, $m) && $method === 'POST') {
    $id = (int)$m[1];
    $existing = WidgetRepository::findById($id);
    if (!$existing) {
        Helpers::flash('error', 'Widget not found.');
        Helpers::redirect('/widgets');
    }
    $name = trim((string)($_POST['name'] ?? '')) ?: $existing['name'];
    $ttl = max(0, (int)($_POST['cache_ttl'] ?? $existing['cache_ttl']));
    WidgetRepository::update($id, $name, $parseWidgetConfig((string)$existing['type'], $_POST, $existing['config'] ?? []), $ttl, !empty($_POST['enabled']));
    Helpers::flash('success', "Updated widget \"{$name}\" and invalidated its cache.");
    Helpers::redirect('/widgets');
}

if (preg_match('#^/widgets/(\d+)/share/(enable|rotate|disable)$#', $uriPath, $m) && $method === 'POST') {
    $wid = (int)$m[1];
    $act = $m[2];
    if ($act === 'disable') {
        WidgetRepository::disableShareToken($wid);
        Helpers::flash('success', 'Disabled shareable list link.');
    } else {
        WidgetRepository::enableShareToken($wid, $act === 'rotate');
        Helpers::flash('success', $act === 'rotate' ? 'Rotated shareable list link.' : 'Enabled shareable list link.');
    }
    Helpers::redirect('/widgets/' . $wid . '/edit#share-link');
}

if (preg_match('#^/widgets/(\d+)/clone$#', $uriPath, $m) && $method === 'POST') {
    $nid = WidgetRepository::cloneWidget((int)$m[1]);
    Helpers::flash($nid ? 'success' : 'error', $nid ? 'Cloned widget copy — configure its alternate dataset below.' : 'Clone failed.');
    Helpers::redirect($nid ? ('/widgets/' . $nid . '/edit') : '/widgets');
}

if (preg_match('#^/widgets/(\d+)/delete$#', $uriPath, $m) && $method === 'POST') {
    WidgetRepository::delete((int)$m[1]);
    Helpers::flash('success', 'Deleted widget.');
    Helpers::redirect('/widgets');
}

// Widget-owned item management (Todos, Reminders, Calendar Pinned Events)
if (preg_match('#^/widgets/(\d+)/items/add$#', $uriPath, $m) && $method === 'POST') {
    $wid = (int)$m[1];
    $widget = WidgetRepository::findById($wid);
    if ($widget && trim((string)($_POST['title'] ?? '')) !== '') {
        $itemType = match ((string)$widget['type']) {
            'todos' => 'todo',
            'reminders' => 'reminder',
            'calendar' => 'event',
            default => null,
        };
        if ($itemType) {
            WidgetRepository::addItem($wid, $itemType, $_POST);
            Helpers::flash('success', 'Added item to widget.');
        }
    }
    Helpers::redirect('/widgets/' . $wid . '/edit#widget-items');
}

if (preg_match('#^/widgets/(\d+)/items/(\d+)/toggle$#', $uriPath, $m) && $method === 'POST') {
    WidgetRepository::toggleItem((int)$m[2], (int)$m[1]);
    Helpers::redirect('/widgets/' . (int)$m[1] . '/edit#widget-items');
}

if (preg_match('#^/widgets/(\d+)/items/(\d+)/delete$#', $uriPath, $m) && $method === 'POST') {
    WidgetRepository::deleteItemForWidget((int)$m[2], (int)$m[1]);
    Helpers::redirect('/widgets/' . (int)$m[1] . '/edit#widget-items');
}

/* ============================================================================
   3. SCREEN ROTATION PLAYLISTS (/r/<token>)
   ============================================================================ */
if ($uriPath === '/rotations' && $method === 'GET') {
    $render('rotations', [
        'activeNav' => 'rotations',
        'pageTitle' => 'Screen Rotations',
        'rotations' => RotationRepository::all(),
    ]);
}

if ($uriPath === '/rotations/new' && $method === 'GET') {
    $render('rotation_form', [
        'activeNav' => 'rotations',
        'pageTitle' => 'New Screen Rotation',
        'isEdit' => false,
        'rotation' => [
            'id' => 0,
            'name' => '',
            'interval_seconds' => 30,
            'transition' => 'crossfade',
            'transition_scope' => 'page',
            'content_scale' => 100,
            'text_scale' => 100,
            'show_indicator' => 1,
            'enabled' => 1,
            'slides' => [],
        ],
        'allPages' => PageRepository::all(),
    ]);
}

$parseSlides = static function (array $post): array {
    $pids = (array)($post['slide_page_id'] ?? []);
    $durs = (array)($post['slide_duration'] ?? []);
    $slides = [];
    foreach ($pids as $i => $pid) {
        $pidInt = (int)$pid;
        if ($pidInt > 0) {
            $slides[] = [
                'page_id' => $pidInt,
                'duration_seconds' => max(0, (int)($durs[$i] ?? 0)),
            ];
        }
    }
    return $slides;
};

if ($uriPath === '/rotations/create' && $method === 'POST') {
    $name = trim((string)($_POST['name'] ?? '')) ?: 'Ambient Rotation';
    RotationRepository::create([
        'name' => $name,
        'interval_seconds' => (int)($_POST['interval_seconds'] ?? 30),
        'transition' => (string)($_POST['transition'] ?? 'crossfade'),
        'transition_scope' => (string)($_POST['transition_scope'] ?? 'page'),
        'content_scale' => (int)($_POST['content_scale'] ?? 100),
        'text_scale' => (int)($_POST['text_scale'] ?? 100),
        'show_indicator' => !empty($_POST['show_indicator']),
        'enabled' => !empty($_POST['enabled']),
    ], $parseSlides($_POST));
    Helpers::flash('success', "Created rotation playlist \"{$name}\" with a unique /r/<token> URL.");
    Helpers::redirect('/rotations');
}

if (preg_match('#^/rotations/(\d+)/edit$#', $uriPath, $m) && $method === 'GET') {
    $rot = RotationRepository::findById((int)$m[1]);
    if (!$rot) {
        Helpers::flash('error', 'Rotation not found.');
        Helpers::redirect('/rotations');
    }
    $render('rotation_form', [
        'activeNav' => 'rotations',
        'pageTitle' => 'Edit Rotation — ' . $rot['name'],
        'isEdit' => true,
        'rotation' => $rot,
        'allPages' => PageRepository::all(),
    ]);
}

if (preg_match('#^/rotations/(\d+)/update$#', $uriPath, $m) && $method === 'POST') {
    $id = (int)$m[1];
    $existing = RotationRepository::findById($id);
    if (!$existing) {
        Helpers::flash('error', 'Rotation not found.');
        Helpers::redirect('/rotations');
    }
    $name = trim((string)($_POST['name'] ?? '')) ?: $existing['name'];
    RotationRepository::update($id, [
        'name' => $name,
        'interval_seconds' => (int)($_POST['interval_seconds'] ?? 30),
        'transition' => (string)($_POST['transition'] ?? 'crossfade'),
        'transition_scope' => (string)($_POST['transition_scope'] ?? 'page'),
        'content_scale' => (int)($_POST['content_scale'] ?? 100),
        'text_scale' => (int)($_POST['text_scale'] ?? 100),
        'show_indicator' => !empty($_POST['show_indicator']),
        'enabled' => !empty($_POST['enabled']),
    ], $parseSlides($_POST));
    Helpers::flash('success', "Updated rotation playlist \"{$name}\".");
    Helpers::redirect('/rotations');
}

if (preg_match('#^/rotations/(\d+)/rotate$#', $uriPath, $m) && $method === 'POST') {
    RotationRepository::rotateToken((int)$m[1]);
    Helpers::flash('success', 'Rotated playlist URL token.');
    Helpers::redirect('/rotations');
}

if (preg_match('#^/rotations/(\d+)/delete$#', $uriPath, $m) && $method === 'POST') {
    RotationRepository::delete((int)$m[1]);
    Helpers::flash('success', 'Deleted rotation playlist.');
    Helpers::redirect('/rotations');
}

/* ============================================================================
   4. GLOBAL SETTINGS
   ============================================================================ */
if ($uriPath === '/settings' && $method === 'GET') {
    $render('settings', [
        'activeNav' => 'settings',
        'pageTitle' => 'System Settings',
        'appearance' => AppearanceRegistry::get(),
        'presets' => AppearanceRegistry::presets(),
        'colorFields' => AppearanceRegistry::colorFields(),
        'bgEffects' => AppearanceRegistry::backgroundEffects(),
        'bgBlurs' => AppearanceRegistry::backgroundBlurs(),
        'motionSpeeds' => AppearanceRegistry::motionSpeeds(),
        'weatherOverrides' => AppearanceRegistry::weatherOverrides(),
    ]);
}

if ($uriPath === '/settings/save' && $method === 'POST') {
    Database::setSetting('display_base_url', trim((string)($_POST['display_base_url'] ?? '')));
    Database::setSetting('default_timezone', Helpers::safeTimezone($_POST['default_timezone'] ?? null));

    $preset = (string)($_POST['appearance_preset'] ?? 'huddashi_default');
    $colorsIn = is_array($_POST['appearance_colors'] ?? null) ? $_POST['appearance_colors'] : [];
    AppearanceRegistry::save([
        'preset' => $preset,
        'colors' => $colorsIn,
        'motion' => [
            'bg_effect'               => (string)($_POST['motion_bg_effect'] ?? 'motes'),
            'custom_bg_url'           => trim((string)($_POST['motion_custom_bg_url'] ?? '')),
            'bg_blur'                 => (string)($_POST['motion_bg_blur'] ?? 'off'),
            'motion_speed'            => (string)($_POST['motion_speed'] ?? 'calm'),
            'weather_override'        => (string)($_POST['weather_override'] ?? 'auto'),
            'enable_light_wash'       => !empty($_POST['enable_light_wash']),
            'enable_sheen'            => !empty($_POST['enable_sheen']),
            'enable_second_hairline'  => !empty($_POST['enable_second_hairline']),
            'enable_weather_reactive' => !empty($_POST['enable_weather_reactive']),
            'enable_pulse_dots'       => !empty($_POST['enable_pulse_dots']),
            'enable_widget_cycle'     => !empty($_POST['enable_widget_cycle']),
        ],
    ]);

    Helpers::flash('success', 'Saved global system, theme color, and ambient motion settings.');
    Helpers::redirect('/settings');
}

if ($uriPath === '/settings/reset-appearance' && $method === 'POST') {
    AppearanceRegistry::resetToDefaults();
    Helpers::flash('success', 'Restored Huddashi Default theme colors and ambient animations.');
    Helpers::redirect('/settings');
}

if ($uriPath === '/settings/clear-cache' && $method === 'POST') {
    $cleared = Database::clearAllCaches();
    Helpers::flash('success', "Cleared {$cleared} cached widget and HTTP entries.");
    Helpers::redirect('/settings');
}

Helpers::redirect('/');
