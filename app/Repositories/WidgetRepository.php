<?php
declare(strict_types=1);

namespace MyVyu\Repositories;

use MyVyu\Database;
use MyVyu\Helpers;
use MyVyu\WidgetRegistry;

final class WidgetRepository
{
    public static function all(?string $type = null): array
    {
        $pdo = Database::pdo();
        $sql = 'SELECT w.*, c.status AS cache_status, c.error_msg AS cache_error, c.fetched_at AS cache_fetched_at, c.expires_at AS cache_expires_at
                FROM widgets w
                LEFT JOIN widget_cache c ON c.widget_id = w.id';
        if ($type !== null && $type !== '') {
            $stmt = $pdo->prepare($sql . ' WHERE w.type = ? ORDER BY w.id ASC');
            $stmt->execute([$type]);
            $rows = $stmt->fetchAll();
        } else {
            $rows = $pdo->query($sql . ' ORDER BY w.type ASC, w.id ASC')->fetchAll();
        }
        foreach ($rows as &$r) {
            $r['config'] = json_decode((string)$r['config_json'], true) ?: [];
        }
        return $rows;
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT w.*, c.status AS cache_status, c.error_msg AS cache_error, c.fetched_at AS cache_fetched_at, c.expires_at AS cache_expires_at
             FROM widgets w
             LEFT JOIN widget_cache c ON c.widget_id = w.id
             WHERE w.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['config'] = json_decode((string)$row['config_json'], true) ?: [];
        return $row;
    }

    public static function findByShareToken(string $token): ?array
    {
        $token = trim($token);
        if ($token === '' || !preg_match('/^[A-Za-z0-9_-]{16,128}$/', $token)) {
            return null;
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM widgets WHERE share_token = ? AND enabled = 1');
        $stmt->execute([$token]);
        $row = $stmt->fetch();
        if (!$row || !in_array((string)$row['type'], ['todos', 'reminders'], true)) {
            return null;
        }
        $row['config'] = json_decode((string)$row['config_json'], true) ?: [];
        return $row;
    }

    public static function enableShareToken(int $id, bool $forceRotate = false): string
    {
        $existing = self::findById($id);
        if (!$forceRotate && $existing && !empty($existing['share_token'])) {
            return (string)$existing['share_token'];
        }
        $tok = Helpers::generateToken();
        $stmt = Database::pdo()->prepare('UPDATE widgets SET share_token = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$tok, gmdate('c'), $id]);
        return $tok;
    }

    public static function disableShareToken(int $id): void
    {
        $stmt = Database::pdo()->prepare('UPDATE widgets SET share_token = NULL, updated_at = ? WHERE id = ?');
        $stmt->execute([gmdate('c'), $id]);
    }

    public static function updateItem(int $itemId, int $widgetId, array $fields): bool
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM widget_items WHERE id = ? AND widget_id = ?');
        $stmt->execute([$itemId, $widgetId]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }
        $cut = static fn(string $v, int $max): string => function_exists('mb_substr') ? mb_substr($v, 0, $max, 'UTF-8') : substr($v, 0, $max);
        $title = isset($fields['title']) ? $cut(trim((string)$fields['title']), 240) : (string)$row['title'];
        if ($title === '') {
            return false;
        }
        $subtitle = isset($fields['subtitle']) ? $cut(trim((string)$fields['subtitle']), 300) : (string)$row['subtitle'];
        $category = isset($fields['category']) ? $cut(strtoupper(trim((string)$fields['category'])), 40) : (string)$row['category'];
        $dueLabel = isset($fields['due_label']) ? $cut(strtoupper(trim((string)$fields['due_label'])), 40) : (string)$row['due_label'];
        $priority = (isset($fields['priority']) && in_array($fields['priority'], ['high', 'normal', 'low'], true))
            ? (string)$fields['priority'] : (string)$row['priority'];
        $state = (isset($fields['state']) && in_array($fields['state'], ['urgent', 'due', 'upcoming', 'done'], true))
            ? (string)$fields['state'] : (string)$row['state'];
        $completed = isset($fields['completed']) ? (!empty($fields['completed']) ? 1 : 0) : (int)$row['completed'];

        $up = Database::pdo()->prepare(
            'UPDATE widget_items SET title = ?, subtitle = ?, category = ?, due_label = ?, priority = ?, state = ?, completed = ?, updated_at = ?
             WHERE id = ? AND widget_id = ?'
        );
        $up->execute([$title, $subtitle, $category, $dueLabel, $priority, $state, $completed, gmdate('c'), $itemId, $widgetId]);
        return true;
    }

    public static function deleteItemForWidget(int $itemId, int $widgetId): bool
    {
        $pdo = Database::pdo();
        $sel = $pdo->prepare('SELECT item_type FROM widget_items WHERE id = ? AND widget_id = ?');
        $sel->execute([$itemId, $widgetId]);
        $itemType = $sel->fetchColumn();
        if ($itemType === false) {
            return false;
        }
        $stmt = $pdo->prepare('DELETE FROM widget_items WHERE id = ? AND widget_id = ?');
        $stmt->execute([$itemId, $widgetId]);
        if ($itemType === 'event') {
            self::invalidateCache($widgetId);
        }
        return $stmt->rowCount() > 0;
    }

    public static function create(string $type, string $name, array $config, ?int $cacheTtl = null, bool $enabled = true): int
    {
        $meta = WidgetRegistry::get($type);
        $ttl = $cacheTtl !== null ? max(0, $cacheTtl) : (int)$meta['default_ttl'];
        $now = gmdate('c');
        $stmt = Database::pdo()->prepare(
            'INSERT INTO widgets (type, name, config_json, cache_ttl, enabled, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $type,
            trim($name),
            json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $ttl,
            $enabled ? 1 : 0,
            $now,
            $now,
        ]);
        return (int)Database::pdo()->lastInsertId();
    }

    public static function update(int $id, string $name, array $config, int $cacheTtl, bool $enabled = true): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE widgets SET name = ?, config_json = ?, cache_ttl = ?, enabled = ?, updated_at = ? WHERE id = ?'
        );
        $stmt->execute([
            trim($name),
            json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            max(0, $cacheTtl),
            $enabled ? 1 : 0,
            gmdate('c'),
            $id,
        ]);
        self::invalidateCache($id);
    }

    public static function cloneWidget(int $id): ?int
    {
        $orig = self::findById($id);
        if (!$orig) {
            return null;
        }
        $newId = self::create(
            (string)$orig['type'],
            (string)$orig['name'] . ' (Copy)',
            $orig['config'],
            (int)$orig['cache_ttl'],
            (int)$orig['enabled'] === 1
        );

        // Also copy any owned widget_items (todos / reminders / pinned events)
        $items = self::itemsForWidget($id);
        if (!empty($items)) {
            $now = gmdate('c');
            $ins = Database::pdo()->prepare(
                'INSERT INTO widget_items (widget_id, item_type, title, subtitle, category, state, priority, due_label, event_date, start_time, end_time, accent, completed, sort_order, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($items as $it) {
                $ins->execute([
                    $newId, $it['item_type'], $it['title'], $it['subtitle'], $it['category'],
                    $it['state'], $it['priority'], $it['due_label'], $it['event_date'],
                    $it['start_time'], $it['end_time'], $it['accent'], $it['completed'],
                    $it['sort_order'], $now, $now,
                ]);
            }
        }
        return $newId;
    }

    public static function delete(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM widgets WHERE id = ?');
        $stmt->execute([$id]);
    }

    public static function invalidateCache(int $widgetId): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM widget_cache WHERE widget_id = ?');
        $stmt->execute([$widgetId]);
    }

    public static function usageCounts(): array
    {
        $rows = Database::pdo()->query(
            'SELECT widget_id, COUNT(DISTINCT page_id) AS cnt FROM page_slots GROUP BY widget_id'
        )->fetchAll();
        $map = [];
        foreach ($rows as $r) {
            $map[(int)$r['widget_id']] = (int)$r['cnt'];
        }
        return $map;
    }

    /* ==================== WIDGET-OWNED ITEMS ==================== */

    public static function itemsForWidget(int $widgetId, ?string $itemType = null): array
    {
        $pdo = Database::pdo();
        $order = match ($itemType) {
            'todo' => "completed ASC, CASE priority WHEN 'high' THEN 0 WHEN 'normal' THEN 1 ELSE 2 END, sort_order ASC, id DESC",
            'reminder' => "CASE state WHEN 'urgent' THEN 0 WHEN 'due' THEN 1 WHEN 'upcoming' THEN 2 ELSE 3 END, sort_order ASC, id DESC",
            'event' => 'event_date ASC, start_time ASC, id ASC',
            default => 'sort_order ASC, id ASC',
        };
        if ($itemType !== null) {
            $stmt = $pdo->prepare("SELECT * FROM widget_items WHERE widget_id = ? AND item_type = ? ORDER BY {$order}");
            $stmt->execute([$widgetId, $itemType]);
            return $stmt->fetchAll();
        }
        $stmt = $pdo->prepare("SELECT * FROM widget_items WHERE widget_id = ? ORDER BY {$order}");
        $stmt->execute([$widgetId]);
        return $stmt->fetchAll();
    }

    public static function addItem(int $widgetId, string $itemType, array $fields): int
    {
        $cut = static fn(string $v, int $max): string => function_exists('mb_substr') ? mb_substr($v, 0, $max, 'UTF-8') : substr($v, 0, $max);
        $now = gmdate('c');
        $stmt = Database::pdo()->prepare(
            'INSERT INTO widget_items (widget_id, item_type, title, subtitle, category, state, priority, due_label, event_date, start_time, end_time, accent, completed, sort_order, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)'
        );
        $stmt->execute([
            $widgetId,
            $itemType,
            $cut(trim((string)($fields['title'] ?? '')), 240),
            $cut(trim((string)($fields['subtitle'] ?? '')), 300),
            $cut(strtoupper(trim((string)($fields['category'] ?? ''))), 40),
            in_array($fields['state'] ?? '', ['urgent', 'due', 'upcoming', 'done'], true) ? $fields['state'] : 'due',
            in_array($fields['priority'] ?? '', ['high', 'normal', 'low'], true) ? $fields['priority'] : 'normal',
            $cut(strtoupper(trim((string)($fields['due_label'] ?? ''))), 40),
            $cut(trim((string)($fields['event_date'] ?? '')), 20),
            $cut(trim((string)($fields['start_time'] ?? '')), 20),
            $cut(trim((string)($fields['end_time'] ?? '')), 20),
            in_array($fields['accent'] ?? '', ['cyan', 'emerald', 'violet', 'amber'], true) ? $fields['accent'] : 'cyan',
            !empty($fields['completed']) ? 1 : 0,
            $now,
            $now,
        ]);
        if ($itemType === 'event') {
            self::invalidateCache($widgetId);
        }
        return (int)Database::pdo()->lastInsertId();
    }

    public static function toggleItem(int $itemId, ?int $expectedWidgetId = null): ?array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT * FROM widget_items WHERE id = ?');
        $stmt->execute([$itemId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        if ($expectedWidgetId !== null && (int)$row['widget_id'] !== $expectedWidgetId) {
            return null;
        }
        if ($row['item_type'] === 'reminder') {
            $nextState = match ((string)$row['state']) {
                'upcoming' => 'due',
                'due'      => 'urgent',
                'urgent'   => 'done',
                default    => 'upcoming',
            };
            $nextDone = $nextState === 'done' ? 1 : 0;
            $upd = $pdo->prepare('UPDATE widget_items SET state = ?, completed = ?, updated_at = ? WHERE id = ?');
            $upd->execute([$nextState, $nextDone, gmdate('c'), $itemId]);
            return ['id' => $itemId, 'item_type' => 'reminder', 'state' => $nextState, 'completed' => $nextDone === 1];
        }
        $nextDone = (int)$row['completed'] === 1 ? 0 : 1;
        $upd = $pdo->prepare('UPDATE widget_items SET completed = ?, updated_at = ? WHERE id = ?');
        $upd->execute([$nextDone, gmdate('c'), $itemId]);
        return ['id' => $itemId, 'item_type' => (string)$row['item_type'], 'completed' => $nextDone === 1];
    }

    public static function deleteItem(int $itemId): ?int
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT widget_id, item_type FROM widget_items WHERE id = ?');
        $stmt->execute([$itemId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $del = $pdo->prepare('DELETE FROM widget_items WHERE id = ?');
        $del->execute([$itemId]);
        if ($row['item_type'] === 'event') {
            self::invalidateCache((int)$row['widget_id']);
        }
        return (int)$row['widget_id'];
    }
}
