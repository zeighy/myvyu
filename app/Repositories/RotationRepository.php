<?php
declare(strict_types=1);

namespace MyVyu\Repositories;

use MyVyu\Database;
use MyVyu\Helpers;
use MyVyu\LayoutRegistry;
use PDO;

final class RotationRepository
{
    public const TRANSITIONS = ['crossfade', 'slide', 'rise', 'wipe', 'zoom', 'cut'];
    public const TRANSITION_SCOPES = ['page', 'widgets'];

    /**
     * Content scale presets (percent). The rotation player lays each slide out on a
     * smaller virtual canvas (viewport / scale) and enlarges it to fill the screen, so
     * small high-resolution panels get larger text without changing the device zoom.
     */
    public const CONTENT_SCALES = [
        100 => 'Native — 100% (large or distant-optimised screens)',
        115 => 'Comfortable — 115%',
        125 => 'Large — 125%',
        140 => 'Larger — 140%',
        150 => 'Wall Glance — 150%',
        165 => 'Wall Glance+ — 165%',
        175 => 'Across the Room — 175% (e.g. 1080p panel at 15–17")',
        200 => 'Maximum — 200% (1080p panel under 14", or 4K panels)',
    ];

    public static function sanitizeTransition(?string $val): string
    {
        return in_array($val ?? '', self::TRANSITIONS, true) ? (string)$val : 'crossfade';
    }

    public static function sanitizeScope(?string $val): string
    {
        return in_array($val ?? '', self::TRANSITION_SCOPES, true) ? (string)$val : 'page';
    }

    /**
     * Text size presets (percent). Multiplies widget typography on top of Content Scale:
     * small labels and body text get the full boost, mid-size titles about 60% of it and
     * large display figures (clock, temperatures) about 25%, so hierarchy is kept and
     * headline numbers don't overflow their slots.
     */
    public const TEXT_SCALES = [
        100 => 'Standard — 100%',
        115 => 'Comfortable — 115%',
        125 => 'Large — 125%',
        140 => 'Larger — 140%',
        150 => 'Extra Large — 150% (wall viewing)',
        175 => 'Huge — 175%',
        200 => 'Maximum — 200%',
    ];

    public static function sanitizeTextScale(mixed $val): int
    {
        $n = is_scalar($val) ? (int)$val : 100;
        return array_key_exists($n, self::TEXT_SCALES) ? $n : 100;
    }

    /**
     * CSS custom properties for a text scale: --mv-text-sm (≤16px text, full boost),
     * --mv-text-md (≤32px, 60%) and --mv-text-lg (display figures, 25%).
     */
    public static function textScaleCssVars(int $pct): string
    {
        $boost = max(0, self::sanitizeTextScale($pct) / 100 - 1);
        $fmt = static fn(float $f): string => rtrim(rtrim(number_format($f, 3, '.', ''), '0'), '.');
        return sprintf(
            '--mv-text-sm: %s; --mv-text-md: %s; --mv-text-lg: %s;',
            $fmt(1 + $boost),
            $fmt(1 + $boost * 0.6),
            $fmt(1 + $boost * 0.25)
        );
    }

    public static function sanitizeContentScale(mixed $val): int
    {
        $n = is_scalar($val) ? (int)$val : 100;
        return array_key_exists($n, self::CONTENT_SCALES) ? $n : 100;
    }

    public static function all(): array
    {
        $rows = Database::pdo()->query('SELECT * FROM rotations ORDER BY id ASC')->fetchAll();
        foreach ($rows as &$r) {
            $r['slides'] = self::slidesForRotation((int)$r['id']);
        }
        return $rows;
    }

    /**
     * Rotations that include a page, with the orientations of the playlist's other pages.
     * Lets the page editor warn when a layout change would mix orientations in a playlist.
     *
     * @return list<array{name: string, others: list<string>}>
     */
    public static function orientationContextForPage(int $pageId): array
    {
        $out = [];
        foreach (self::all() as $r) {
            $isMember = false;
            $otherLayouts = [];
            foreach ($r['slides'] as $s) {
                if ((int)$s['page_id'] === $pageId) {
                    $isMember = true;
                } else {
                    $otherLayouts[] = (string)$s['layout_id'];
                }
            }
            if ($isMember && $otherLayouts) {
                $out[] = ['name' => (string)$r['name'], 'others' => LayoutRegistry::orientationsOf($otherLayouts)];
            }
        }
        return $out;
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM rotations WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['slides'] = self::slidesForRotation((int)$row['id']);
        return $row;
    }

    public static function findByToken(string $token): ?array
    {
        $token = trim($token);
        if ($token === '' || !preg_match('/^[A-Za-z0-9_-]{16,128}$/', $token)) {
            return null;
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM rotations WHERE slug_token = ? AND enabled = 1');
        $stmt->execute([$token]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['slides'] = self::slidesForRotation((int)$row['id'], true);
        return $row;
    }

    public static function slidesForRotation(int $rotationId, bool $onlyEnabledPages = false): array
    {
        $sql = 'SELECT rp.page_id, rp.duration_seconds, rp.sort_order,
                       p.title, p.slug_token, p.layout_id, p.theme, p.enabled
                FROM rotation_pages rp
                INNER JOIN pages p ON p.id = rp.page_id
                WHERE rp.rotation_id = ?'
            . ($onlyEnabledPages ? ' AND p.enabled = 1' : '')
            . ' ORDER BY rp.sort_order ASC';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute([$rotationId]);
        return $stmt->fetchAll();
    }

    public static function create(array $data, array $slides): int
    {
        $pdo = Database::pdo();
        $now = gmdate('c');
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO rotations (slug_token, name, interval_seconds, transition, transition_scope, content_scale, text_scale, show_indicator, enabled, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                Helpers::generateToken(),
                trim((string)($data['name'] ?? 'Display Rotation')),
                max(5, (int)($data['interval_seconds'] ?? 30)),
                self::sanitizeTransition((string)($data['transition'] ?? 'crossfade')),
                self::sanitizeScope((string)($data['transition_scope'] ?? 'page')),
                self::sanitizeContentScale($data['content_scale'] ?? 100),
                self::sanitizeTextScale($data['text_scale'] ?? 100),
                !empty($data['show_indicator']) ? 1 : 0,
                !empty($data['enabled']) ? 1 : 0,
                $now,
                $now,
            ]);
            $rotId = (int)$pdo->lastInsertId();
            self::syncSlides($pdo, $rotId, $slides);
            $pdo->commit();
            return $rotId;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function update(int $id, array $data, array $slides): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'UPDATE rotations
                 SET name = ?, interval_seconds = ?, transition = ?, transition_scope = ?, content_scale = ?, text_scale = ?, show_indicator = ?, enabled = ?, updated_at = ?
                 WHERE id = ?'
            );
            $stmt->execute([
                trim((string)($data['name'] ?? 'Display Rotation')),
                max(5, (int)($data['interval_seconds'] ?? 30)),
                self::sanitizeTransition((string)($data['transition'] ?? 'crossfade')),
                self::sanitizeScope((string)($data['transition_scope'] ?? 'page')),
                self::sanitizeContentScale($data['content_scale'] ?? 100),
                self::sanitizeTextScale($data['text_scale'] ?? 100),
                !empty($data['show_indicator']) ? 1 : 0,
                !empty($data['enabled']) ? 1 : 0,
                gmdate('c'),
                $id,
            ]);
            self::syncSlides($pdo, $id, $slides);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function rotateToken(int $id): string
    {
        $tok = Helpers::generateToken();
        $stmt = Database::pdo()->prepare('UPDATE rotations SET slug_token = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$tok, gmdate('c'), $id]);
        return $tok;
    }

    public static function delete(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM rotations WHERE id = ?');
        $stmt->execute([$id]);
    }

    private static function syncSlides(PDO $pdo, int $rotationId, array $slides): void
    {
        $del = $pdo->prepare('DELETE FROM rotation_pages WHERE rotation_id = ?');
        $del->execute([$rotationId]);

        $ins = $pdo->prepare('INSERT INTO rotation_pages (rotation_id, page_id, duration_seconds, sort_order) VALUES (?, ?, ?, ?)');
        $order = 1;
        foreach ($slides as $s) {
            $pid = (int)($s['page_id'] ?? 0);
            if ($pid <= 0) continue;
            $dur = max(0, (int)($s['duration_seconds'] ?? 0));
            $ins->execute([$rotationId, $pid, $dur, $order++]);
        }
    }
}
