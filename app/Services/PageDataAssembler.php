<?php
declare(strict_types=1);

namespace MyVyu\Services;

use DateTimeImmutable;
use DateTimeZone;
use MyVyu\AppearanceRegistry;
use MyVyu\Helpers;
use MyVyu\LayoutRegistry;

/**
 * Assembles the complete layout + slotted widget payloads for a display page.
 */
final class PageDataAssembler
{
    public static function assemble(array $page, bool $forceRefresh = false): array
    {
        $layout = LayoutRegistry::get((string)($page['layout_id'] ?? 'fusion_briefing'));
        $tzName = Helpers::safeTimezone((string)($page['timezone'] ?? 'America/New_York'));
        $now = new DateTimeImmutable('now', new DateTimeZone($tzName));

        $resolvedSlots = [];
        $pageMood = 'clear';

        foreach ($layout['slots'] as $slotKey => $slotSpec) {
            $assigned = $page['slots'][$slotKey] ?? null;
            if (!$assigned || empty($assigned['widget']) || (int)$assigned['widget']['enabled'] !== 1) {
                $resolvedSlots[$slotKey] = null;
                continue;
            }

            $widget = $assigned['widget'];
            $slotCfg = $assigned['slot_config'] ?? [];
            $data = self::sanitizeForDisplay(WidgetDataService::resolve($widget, $forceRefresh));

            // Extract ambient weather mood if any weather widget is present on the page
            if ($widget['type'] === 'weather' && !empty($data['current']['mood'])) {
                $pageMood = (string)$data['current']['mood'];
            } elseif ($widget['type'] === 'weather_hud' && !empty($data['locations'][0]['current']['mood'])) {
                $pageMood = (string)$data['locations'][0]['current']['mood'];
            }

            $resolvedSlots[$slotKey] = [
                'slot_key' => $slotKey,
                'size' => $slotSpec['size'],
                'surface' => $slotSpec['surface'],
                'mode' => (string)($slotCfg['mode'] ?? 'auto'),
                'widget' => [
                    'id' => (int)$widget['id'],
                    'type' => (string)$widget['type'],
                    'name' => (string)$widget['name'],
                    'cache_ttl' => (int)$widget['cache_ttl'],
                ],
                'data' => $data,
            ];
        }

        return [
            'page' => [
                'id' => (int)$page['id'],
                'token' => (string)$page['slug_token'],
                'layout_id' => $layout['id'],
                'layout_label' => $layout['label'],
                'title' => (string)$page['title'],
                'subtitle' => (string)$page['subtitle'],
                'theme' => (string)$page['theme'],
                'texture' => (string)$page['texture'],
                'timezone' => $tzName,
                'refresh_seconds' => (int)$page['refresh_seconds'],
                'mood' => $pageMood,
            ],
            'now' => [
                'iso' => $now->format('c'),
                'date_header' => strtoupper($now->format('l m.d')),
                'week_num' => (int)$now->format('W'),
                'hh' => $now->format('H'),
                'mm' => $now->format('i'),
            ],
            'slots' => $resolvedSlots,
            'appearance' => AppearanceRegistry::resolveForPage($page),
            'generated_at' => time(),
        ];
    }

    /**
     * Strip internal upstream hostnames, ports, or curl error details before sending widget payloads
     * to unauthenticated display clients (Admin still receives full diagnostics via WidgetDataService).
     */
    private static function sanitizeForDisplay(array $data): array
    {
        if (!empty($data['error']) && is_string($data['error'])) {
            $data['error'] = 'Upstream feed temporarily unavailable';
        }
        if (!empty($data['errors']) && is_array($data['errors'])) {
            $data['errors'] = ['One or more upstream feeds are temporarily unavailable'];
        }
        if (isset($data['_cache']['error']) && is_string($data['_cache']['error']) && $data['_cache']['error'] !== '') {
            $data['_cache']['error'] = 'Showing cached data';
        }
        return $data;
    }
}
