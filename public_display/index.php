<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use MyVyu\Helpers;
use MyVyu\Repositories\PageRepository;
use MyVyu\Repositories\RotationRepository;
use MyVyu\Repositories\WidgetRepository;
use MyVyu\Services\PageDataAssembler;
use MyVyu\Services\TaskSyncService;
use MyVyu\Services\WidgetDataService;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$uriPath = rtrim($uriPath, '/') ?: '/';

// 1) Page JSON API: GET /api/v/{token}
if (preg_match('#^/api/v/([A-Za-z0-9_-]{16,128})$#', $uriPath, $m)) {
    $page = PageRepository::findByToken($m[1]);
    if (!$page) {
        Helpers::jsonResponse(['error' => 'Display page not found'], 404);
    }
    Helpers::jsonResponse(PageDataAssembler::assemble($page, false), 200);
}

// 2) Kiosk Widget Item Toggle API: POST /api/v/{token}/toggle
if ($method === 'POST' && preg_match('#^/api/v/([A-Za-z0-9_-]{16,128})/toggle$#', $uriPath, $m)) {
    $page = PageRepository::findByToken($m[1]);
    if (!$page) {
        Helpers::jsonResponse(['error' => 'Display page not found'], 404);
    }
    $body = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($body)) {
        Helpers::jsonResponse(['error' => 'Invalid JSON'], 400);
    }
    $wid = (int)($body['widget_id'] ?? 0);
    $iid = (int)($body['item_id'] ?? 0);
    $extId = trim((string)($body['external_id'] ?? ''));

    // Ensure the widget is actually mounted on this page and allows kiosk toggling
    $allowedWidget = null;
    foreach ($page['slots'] as $s) {
        if ((int)$s['widget_id'] === $wid && in_array($s['widget']['type'], ['todos', 'reminders'], true)) {
            $cfg = $s['widget']['config'] ?? [];
            if (!isset($cfg['allow_kiosk_toggle']) || (bool)$cfg['allow_kiosk_toggle']) {
                $allowedWidget = $s['widget'];
            }
            break;
        }
    }
    if (!$allowedWidget) {
        Helpers::jsonResponse(['error' => 'Toggle not permitted'], 403);
    }
    if ($iid <= 0 && $extId !== '') {
        // Verify the external_id actually belongs to this widget's currently synced items
        $resolved = WidgetDataService::resolve($allowedWidget, false);
        $allowedExtIds = array_map(
            static fn(array $it): string => (string)($it['external_id'] ?? ''),
            is_array($resolved['items'] ?? null) ? $resolved['items'] : []
        );
        if (!in_array($extId, $allowedExtIds, true)) {
            Helpers::jsonResponse(['error' => 'External task not found on this widget'], 403);
        }
        $ok = TaskSyncService::completeExternal($allowedWidget['config'] ?? [], $extId);
        if ($ok) {
            WidgetRepository::invalidateCache($wid);
            Helpers::jsonResponse(['ok' => true, 'external' => true, 'completed' => true]);
        }
        Helpers::jsonResponse(['error' => 'External completion unsupported or failed'], 400);
    }
    if ($iid <= 0) {
        Helpers::jsonResponse(['error' => 'Toggle not permitted'], 403);
    }
    $res = WidgetRepository::toggleItem($iid, $wid);
    if (!$res) {
        Helpers::jsonResponse(['error' => 'Item not found'], 404);
    }
    Helpers::jsonResponse(array_merge(['ok' => true], $res));
}

// 2b) Shareable List CRUD API: GET/POST /api/list/{share_token}
if (preg_match('#^/api/list/([A-Za-z0-9_-]{16,128})$#', $uriPath, $m)) {
    $widget = WidgetRepository::findByShareToken($m[1]);
    if (!$widget) {
        Helpers::jsonResponse(['error' => 'Shared list not found'], 404);
    }
    $wid = (int)$widget['id'];
    $itemType = (string)$widget['type'] === 'reminders' ? 'reminder' : 'todo';

    if ($method === 'POST') {
        $body = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($body)) {
            Helpers::jsonResponse(['error' => 'Invalid JSON'], 400);
        }
        $action = (string)($body['action'] ?? '');
        if ($action === 'add' && trim((string)($body['title'] ?? '')) !== '') {
            if (count(WidgetRepository::itemsForWidget($wid, $itemType)) >= 250) {
                Helpers::jsonResponse(['ok' => false, 'error' => 'Shared list item limit reached (250)'], 400);
            }
            WidgetRepository::addItem($wid, $itemType, $body);
        } elseif ($action === 'toggle') {
            WidgetRepository::toggleItem((int)($body['item_id'] ?? 0), $wid);
        } elseif ($action === 'update') {
            WidgetRepository::updateItem((int)($body['item_id'] ?? 0), $wid, $body);
        } elseif ($action === 'delete') {
            WidgetRepository::deleteItemForWidget((int)($body['item_id'] ?? 0), $wid);
        }
    }

    Helpers::jsonResponse([
        'ok' => true,
        'name' => (string)$widget['name'],
        'type' => (string)$widget['type'],
        'items' => WidgetRepository::itemsForWidget($wid, $itemType),
    ]);
}

// 2c) Shareable List Standalone Web UI: GET /list/{share_token}
if (preg_match('#^/list/([A-Za-z0-9_-]{16,128})$#', $uriPath, $m)) {
    $widget = WidgetRepository::findByShareToken($m[1]);
    if (!$widget) {
        http_response_code(404);
        $standbyCode = '404';
        $standbyMsg = 'SHARED LIST NOT FOUND OR DISABLED';
        require dirname(__DIR__) . '/views/display/standby.php';
        exit;
    }
    header('Cache-Control: no-store, no-cache, must-revalidate');
    $itemType = (string)$widget['type'] === 'reminders' ? 'reminder' : 'todo';
    $items = WidgetRepository::itemsForWidget((int)$widget['id'], $itemType);
    require dirname(__DIR__) . '/views/display/shared_list.php';
    exit;
}

// 3) Rotation JSON API: GET /api/r/{token}
if (preg_match('#^/api/r/([A-Za-z0-9_-]{16,128})$#', $uriPath, $m)) {
    $rot = RotationRepository::findByToken($m[1]);
    if (!$rot) {
        Helpers::jsonResponse(['error' => 'Rotation not found'], 404);
    }
    $slides = [];
    foreach ($rot['slides'] as $s) {
        $slides[] = [
            'title' => (string)$s['title'],
            'token' => (string)$s['slug_token'],
            'url' => '/v/' . rawurlencode((string)$s['slug_token']) . '?embedded=1',
            'duration' => (int)$s['duration_seconds'] > 0 ? (int)$s['duration_seconds'] : (int)$rot['interval_seconds'],
        ];
    }
    Helpers::jsonResponse([
        'token' => (string)$rot['slug_token'],
        'name' => (string)$rot['name'],
        'interval' => (int)$rot['interval_seconds'],
        'transition' => (string)$rot['transition'],
        'transition_scope' => (string)($rot['transition_scope'] ?? 'page'),
        'content_scale' => RotationRepository::sanitizeContentScale($rot['content_scale'] ?? 100),
        'text_scale' => RotationRepository::sanitizeTextScale($rot['text_scale'] ?? 100),
        'show_indicator' => (int)$rot['show_indicator'] === 1,
        'slides' => $slides,
    ]);
}

// 4) Render Rotation Playlist Player: GET /r/{token}
if (preg_match('#^/r/([A-Za-z0-9_-]{16,128})$#', $uriPath, $m)) {
    $rotation = RotationRepository::findByToken($m[1]);
    if (!$rotation || empty($rotation['slides'])) {
        http_response_code(404);
        $standbyCode = '404';
        $standbyMsg = 'ROTATION CHANNEL NOT FOUND';
        require dirname(__DIR__) . '/views/display/standby.php';
        exit;
    }
    header('Cache-Control: no-store, no-cache, must-revalidate');
    require dirname(__DIR__) . '/views/display/rotation_player.php';
    exit;
}

// 5) Render Configured Layout Page: GET /v/{token}
if (preg_match('#^/v/([A-Za-z0-9_-]{16,128})$#', $uriPath, $m)) {
    $page = PageRepository::findByToken($m[1]);
    if (!$page) {
        http_response_code(404);
        $standbyCode = '404';
        $standbyMsg = 'DISPLAY CHANNEL NOT FOUND';
        require dirname(__DIR__) . '/views/display/standby.php';
        exit;
    }
    header('Cache-Control: no-store, no-cache, must-revalidate');
    $data = PageDataAssembler::assemble($page, false);
    require dirname(__DIR__) . '/views/display/page_shell.php';
    exit;
}

// 6) Neutral Standby Screen
http_response_code($uriPath === '/' ? 200 : 404);
$standbyCode = $uriPath === '/' ? 'MYVYU' : '404';
$standbyMsg = $uriPath === '/'
    ? 'AMBIENT DISPLAY NODE · STANDBY'
    : 'DISPLAY CHANNEL NOT FOUND';
require dirname(__DIR__) . '/views/display/standby.php';
