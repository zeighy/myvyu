<?php
declare(strict_types=1);

namespace MyVyu\Repositories;

use MyVyu\Database;
use MyVyu\Helpers;
use MyVyu\LayoutRegistry;
use PDO;

final class PageRepository
{
    public static function all(): array
    {
        $pages = Database::pdo()->query('SELECT * FROM pages ORDER BY id ASC')->fetchAll();
        foreach ($pages as &$p) {
            $p['config'] = self::decodeJson($p['config_json'] ?? '{}');
            $p['slots'] = self::slotsForPage((int)$p['id']);
        }
        return $pages;
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM pages WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['config'] = self::decodeJson($row['config_json'] ?? '{}');
        $row['slots'] = self::slotsForPage((int)$row['id']);
        return $row;
    }

    public static function findByToken(string $token): ?array
    {
        $token = trim($token);
        if ($token === '' || !preg_match('/^[A-Za-z0-9_-]{16,128}$/', $token)) {
            return null;
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM pages WHERE slug_token = ? AND enabled = 1');
        $stmt->execute([$token]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['config'] = self::decodeJson($row['config_json'] ?? '{}');
        $row['slots'] = self::slotsForPage((int)$row['id']);
        return $row;
    }

    /**
     * Returns associative map keyed by slot_key => slot + attached widget metadata.
     */
    public static function slotsForPage(int $pageId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT ps.slot_key, ps.widget_id, ps.slot_config_json,
                    w.type AS widget_type, w.name AS widget_name, w.config_json AS widget_config_json,
                    w.cache_ttl AS widget_cache_ttl, w.enabled AS widget_enabled
             FROM page_slots ps
             INNER JOIN widgets w ON w.id = ps.widget_id
             WHERE ps.page_id = ?'
        );
        $stmt->execute([$pageId]);
        $map = [];
        foreach ($stmt->fetchAll() as $r) {
            $map[(string)$r['slot_key']] = [
                'slot_key' => (string)$r['slot_key'],
                'widget_id' => (int)$r['widget_id'],
                'slot_config' => self::decodeJson($r['slot_config_json'] ?? '{}'),
                'widget' => [
                    'id' => (int)$r['widget_id'],
                    'type' => (string)$r['widget_type'],
                    'name' => (string)$r['widget_name'],
                    'config' => self::decodeJson($r['widget_config_json'] ?? '{}'),
                    'cache_ttl' => (int)$r['widget_cache_ttl'],
                    'enabled' => (int)$r['widget_enabled'],
                ],
            ];
        }
        return $map;
    }

    public static function create(array $data, array $slotAssignments): int
    {
        $pdo = Database::pdo();
        $now = gmdate('c');
        $layout = LayoutRegistry::get((string)($data['layout_id'] ?? 'fusion_briefing'));

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO pages (slug_token, layout_id, title, subtitle, theme, texture, timezone, refresh_seconds, config_json, enabled, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                Helpers::generateToken(),
                $layout['id'],
                trim((string)($data['title'] ?? 'Untitled Display')),
                trim((string)($data['subtitle'] ?? '')),
                ($data['theme'] ?? '') === 'daylight-glass' ? 'daylight-glass' : 'night-slate',
                in_array($data['texture'] ?? '', ['subpixel', 'scanlines', 'clean'], true) ? $data['texture'] : 'subpixel',
                Helpers::safeTimezone($data['timezone'] ?? null),
                max(30, (int)($data['refresh_seconds'] ?? 300)),
                json_encode($data['config'] ?? [], JSON_UNESCAPED_SLASHES),
                !empty($data['enabled']) ? 1 : 0,
                $now,
                $now,
            ]);
            $pageId = (int)$pdo->lastInsertId();
            self::syncSlots($pdo, $pageId, $layout['id'], $slotAssignments);
            $pdo->commit();
            return $pageId;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function update(int $id, array $data, array $slotAssignments): void
    {
        $pdo = Database::pdo();
        $layout = LayoutRegistry::get((string)($data['layout_id'] ?? 'fusion_briefing'));

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'UPDATE pages
                 SET layout_id = ?, title = ?, subtitle = ?, theme = ?, texture = ?, timezone = ?,
                     refresh_seconds = ?, config_json = ?, enabled = ?, updated_at = ?
                 WHERE id = ?'
            );
            $stmt->execute([
                $layout['id'],
                trim((string)($data['title'] ?? 'Untitled Display')),
                trim((string)($data['subtitle'] ?? '')),
                ($data['theme'] ?? '') === 'daylight-glass' ? 'daylight-glass' : 'night-slate',
                in_array($data['texture'] ?? '', ['subpixel', 'scanlines', 'clean'], true) ? $data['texture'] : 'subpixel',
                Helpers::safeTimezone($data['timezone'] ?? null),
                max(30, (int)($data['refresh_seconds'] ?? 300)),
                json_encode($data['config'] ?? [], JSON_UNESCAPED_SLASHES),
                !empty($data['enabled']) ? 1 : 0,
                gmdate('c'),
                $id,
            ]);
            self::syncSlots($pdo, $id, $layout['id'], $slotAssignments);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function clonePage(int $id): ?int
    {
        $orig = self::findById($id);
        if (!$orig) {
            return null;
        }
        $slotAssign = [];
        foreach ($orig['slots'] as $k => $s) {
            $slotAssign[$k] = [
                'widget_id' => (int)$s['widget_id'],
                'slot_config' => $s['slot_config'],
            ];
        }
        return self::create([
            'layout_id' => $orig['layout_id'],
            'title' => $orig['title'] . ' (Copy)',
            'subtitle' => $orig['subtitle'],
            'theme' => $orig['theme'],
            'texture' => $orig['texture'],
            'timezone' => $orig['timezone'],
            'refresh_seconds' => (int)$orig['refresh_seconds'],
            'config' => $orig['config'],
            'enabled' => (int)$orig['enabled'] === 1,
        ], $slotAssign);
    }

    public static function rotateToken(int $id): string
    {
        $tok = Helpers::generateToken();
        $stmt = Database::pdo()->prepare('UPDATE pages SET slug_token = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$tok, gmdate('c'), $id]);
        return $tok;
    }

    public static function delete(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM pages WHERE id = ?');
        $stmt->execute([$id]);
    }

    private static function syncSlots(PDO $pdo, int $pageId, string $layoutId, array $assignments): void
    {
        $del = $pdo->prepare('DELETE FROM page_slots WHERE page_id = ?');
        $del->execute([$pageId]);

        $validSlots = array_keys(LayoutRegistry::get($layoutId)['slots']);
        $ins = $pdo->prepare('INSERT INTO page_slots (page_id, slot_key, widget_id, slot_config_json) VALUES (?, ?, ?, ?)');

        foreach ($validSlots as $slotKey) {
            $entry = $assignments[$slotKey] ?? null;
            if (!is_array($entry)) {
                continue;
            }
            $wid = (int)($entry['widget_id'] ?? 0);
            if ($wid <= 0) {
                continue;
            }
            $slotCfg = is_array($entry['slot_config'] ?? null) ? $entry['slot_config'] : [];
            $ins->execute([$pageId, $slotKey, $wid, json_encode($slotCfg, JSON_UNESCAPED_SLASHES)]);
        }
    }

    private static function decodeJson(string $json): array
    {
        $d = json_decode($json, true);
        return is_array($d) ? $d : [];
    }
}
