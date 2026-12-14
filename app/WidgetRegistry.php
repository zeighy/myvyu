<?php
declare(strict_types=1);

namespace MyVyu;

/**
 * Defines all modular Huddashi Widget Types, their slot size compatibility,
 * default cache TTLs, and size-aware display modes.
 * Adaptive widgets can be placed flexibly across slots and automatically reshape
 * for strips, headers/banners, compact panels, and large hero/full-stage spreads.
 */
final class WidgetRegistry
{
    public static function all(): array
    {
        $allSizes = ['full_stage', 'hero', 'tall', 'panel', 'wide', 'banner', 'strip'];

        $widgets = [
            'clock_horizon' => [
                'type' => 'clock_horizon',
                'badge' => 'CLK',
                'label' => 'Clock & Date Horizon',
                'description' => 'Live timezone clock & date display. Adapts from single-line footer strip or header horizon to a large statement clock in hero slots.',
                'cacheable' => false,
                'default_ttl' => 0,
                'compatible_sizes' => $allSizes,
                'slot_modes' => [
                    'auto' => 'Auto-fit slot',
                    'compact' => 'Compact inline',
                ],
                'slot_modes_by_size' => [
                    'full_stage' => ['auto' => 'Large Statement Clock'],
                    'hero'       => ['auto' => 'Large Statement Clock'],
                    'tall'       => ['auto' => 'Statement Clock Column'],
                    'panel'      => ['auto' => 'Date & Clock Card'],
                    'wide'       => ['auto' => 'Header Date & Clock', 'compact' => 'Compact Inline'],
                    'banner'     => ['auto' => 'Full-Width Horizon Banner'],
                    'strip'      => ['auto' => 'Single-Line Date & Time'],
                ],
            ],
            'weather' => [
                'type' => 'weather',
                'badge' => 'WX',
                'label' => 'Weather Telemetry',
                'description' => 'Self-contained Open-Meteo location. Adapts into Strip, Banner, Horizon, Editorial Brief, 7-Day Expanding Spread, or Full HUD.',
                'cacheable' => true,
                'default_ttl' => 600,
                'compatible_sizes' => $allSizes,
                'slot_modes' => [
                    'auto' => 'Auto-adapt to slot',
                    'hud' => 'Full Atmospheric HUD (Full-Stage)',
                    'horizon' => 'Weather Horizon + 7-Day Micro Strip',
                    'banner' => 'Single-Row Weather Banner',
                    'brief' => 'Editorial Atmospheric Brief',
                    'forecast_7d' => 'Upcoming 7-Day Range Rail',
                    'compact' => 'Compact Current Readout',
                    'strip' => 'Single-Line Weather Strip',
                ],
                'slot_modes_by_size' => [
                    'full_stage' => ['auto' => 'Full Atmospheric HUD', 'forecast_7d' => '7-Day Expanding Spread'],
                    'hero'       => ['auto' => '7-Day Expanding Spread', 'brief' => 'Editorial Atmospheric Brief'],
                    'tall'       => ['auto' => 'Auto (Brief on Paper / 7-Day on Slate)', 'forecast_7d' => '7-Day Expanding Spread', 'brief' => 'Editorial Atmospheric Brief'],
                    'panel'      => ['auto' => 'Auto (Brief on Paper / 7-Day on Slate)', 'brief' => 'Editorial Atmospheric Brief', 'forecast_7d' => 'Compact 7-Day Rail', 'compact' => 'Compact Current Readout'],
                    'wide'       => ['auto' => 'Weather Horizon + 7-Day Micro Strip', 'compact' => 'Compact Current Readout'],
                    'banner'     => ['auto' => 'Single-Row Weather Banner', 'compact' => 'Compact Current Readout'],
                    'strip'      => ['auto' => 'Single-Line Weather Strip'],
                ],
            ],
            'weather_hud' => [
                'type' => 'weather_hud',
                'badge' => 'HUD',
                'label' => 'Full Atmospheric Weather HUD',
                'description' => 'Dedicated full-stage spread: multi-city tabs, orbital reticle, solar daylight arc, wind compass, 6 atmospheric metrics, and 12-hour cubic Bézier spline.',
                'cacheable' => true,
                'default_ttl' => 600,
                'compatible_sizes' => ['full_stage'],
                'slot_modes' => [
                    'auto' => 'Full Atmospheric HUD',
                ],
                'slot_modes_by_size' => [
                    'full_stage' => ['auto' => 'Full Atmospheric HUD'],
                ],
            ],
            'calendar' => [
                'type' => 'calendar',
                'badge' => 'CAL',
                'label' => 'Calendar (iCal + CalDAV)',
                'description' => 'Self-contained iCal (.ics / webcal://) feeds, CalDAV (Basic Auth, no OAuth), plus local pinned events. Adapts from next-event strip/header to agenda or 2-week grid.',
                'cacheable' => true,
                'default_ttl' => 600,
                'compatible_sizes' => $allSizes,
                'slot_modes' => [
                    'auto' => 'Auto-adapt to slot',
                    'grid_2w' => 'Two-Week Grid',
                    'grid_1w' => 'Single-Week Grid',
                    'agenda' => 'Vertical Upcoming Agenda',
                    'strip' => 'Next Event Strip',
                ],
                'slot_modes_by_size' => [
                    'full_stage' => ['auto' => 'Two-Week Grid', 'grid_1w' => 'Single-Week Grid', 'agenda' => 'Vertical Upcoming Agenda'],
                    'hero'       => ['auto' => 'Two-Week Grid', 'grid_1w' => 'Single-Week Grid', 'agenda' => 'Vertical Upcoming Agenda'],
                    'tall'       => ['auto' => 'Vertical Upcoming Agenda', 'grid_1w' => 'Single-Week Grid'],
                    'panel'      => ['auto' => 'Vertical Upcoming Agenda'],
                    'wide'       => ['auto' => 'Upcoming Event Header'],
                    'banner'     => ['auto' => 'Upcoming Events Banner'],
                    'strip'      => ['auto' => 'Single-Line Next Event'],
                ],
            ],
            'headlines' => [
                'type' => 'headlines',
                'badge' => 'RSS',
                'label' => 'Headlines Wire (RSS / Atom)',
                'description' => 'Self-contained multi-feed RSS 2.0 / Atom news wire with smooth expanding reading excerpts & thumbnails. Scales to a cycling headline ticker in headers and footer strips.',
                'cacheable' => true,
                'default_ttl' => 900,
                'compatible_sizes' => $allSizes,
                'slot_modes' => [
                    'auto' => 'Auto-adapt to slot',
                    'editorial' => 'Full Editorial Wire + Expanding Reading',
                    'compact' => 'Compact Headlines List',
                    'ticker' => 'Single-Line Cycling Ticker',
                ],
                'slot_modes_by_size' => [
                    'full_stage' => ['auto' => 'Full Editorial Wire + Photos', 'compact' => 'Compact Headlines List'],
                    'hero'       => ['auto' => 'Full Editorial Wire + Photos', 'compact' => 'Compact Headlines List'],
                    'tall'       => ['auto' => 'Full Editorial Wire + Photos', 'compact' => 'Compact Headlines List'],
                    'panel'      => ['auto' => 'Compact Headlines List'],
                    'wide'       => ['auto' => 'Cycling Headline Header'],
                    'banner'     => ['auto' => 'Cycling Headline Banner'],
                    'strip'      => ['auto' => 'Single-Line Cycling Ticker'],
                ],
            ],
            'todos' => [
                'type' => 'todos',
                'badge' => 'TDO',
                'label' => 'To-Do List (Local / Shareable / Sync)',
                'description' => 'Local checklist with shareable /list/<token> CRUD link, OR live sync from Todoist, Home Assistant, Vikunja, or CalDAV VTODO. Spreads across 2 columns in wide hero slots.',
                'cacheable' => false,
                'default_ttl' => 0,
                'compatible_sizes' => $allSizes,
                'slot_modes' => [
                    'auto' => 'Auto-adapt to slot',
                    'full' => 'Editorial Checklist + Progress',
                    'compact' => 'Compact Open Tasks',
                ],
                'slot_modes_by_size' => [
                    'full_stage' => ['auto' => 'Multi-Column Checklist + Progress'],
                    'hero'       => ['auto' => 'Responsive Checklist + Progress', 'compact' => 'Compact Open Tasks'],
                    'tall'       => ['auto' => 'Editorial Checklist + Progress', 'compact' => 'Compact Open Tasks'],
                    'panel'      => ['auto' => 'Compact Checklist + Progress'],
                    'wide'       => ['auto' => 'Open Task Header Summary'],
                    'banner'     => ['auto' => 'Horizontal Tasks Banner'],
                    'strip'      => ['auto' => 'Single-Line Open Task Summary'],
                ],
            ],
            'reminders' => [
                'type' => 'reminders',
                'badge' => 'REM',
                'label' => '3-State Reminders',
                'description' => 'Glanceable Huddashi 3-state reminder blocks (Urgent crimson, Due emerald, Upcoming slate, Done muted) with optional tap-to-toggle and shareable link.',
                'cacheable' => false,
                'default_ttl' => 0,
                'compatible_sizes' => $allSizes,
                'slot_modes' => [
                    'auto' => 'Auto-adapt to slot',
                    'blocks' => '3-State Color Blocks',
                    'compact' => 'Compact Priority Strip',
                ],
                'slot_modes_by_size' => [
                    'full_stage' => ['auto' => 'Multi-Column 3-State Blocks'],
                    'hero'       => ['auto' => 'Responsive 3-State Blocks'],
                    'tall'       => ['auto' => '3-State Color Blocks'],
                    'panel'      => ['auto' => 'Compact 3-State Blocks'],
                    'wide'       => ['auto' => 'Priority Alert Header'],
                    'banner'     => ['auto' => 'Horizontal Priority Banner'],
                    'strip'      => ['auto' => 'Single-Line Priority Alert'],
                ],
            ],
            'transit' => [
                'type' => 'transit',
                'badge' => 'TRN',
                'label' => 'Transit Departures & Alerts',
                'description' => 'Live transit status & stop countdowns for Toronto (TTC), London (TfL), NYC (MTA), Boston (MBTA), Chicago (CTA), plus generic RSS/JSON or manual lines.',
                'cacheable' => true,
                'default_ttl' => 120,
                'compatible_sizes' => $allSizes,
                'slot_modes' => [
                    'auto' => 'Auto-adapt to slot',
                    'board' => 'Full Departure Board',
                    'ticker' => 'Horizontal Route Strip',
                ],
                'slot_modes_by_size' => [
                    'full_stage' => ['auto' => 'Multi-Column Departure Board'],
                    'hero'       => ['auto' => 'Responsive Departure Board'],
                    'tall'       => ['auto' => 'Full Departure Board'],
                    'panel'      => ['auto' => 'Compact Departure Board'],
                    'wide'       => ['auto' => 'Compact Route Header'],
                    'banner'     => ['auto' => 'Horizontal Route Status Banner'],
                    'strip'      => ['auto' => 'Single-Line Route Ticker'],
                ],
            ],
            'markets' => [
                'type' => 'markets',
                'badge' => 'MKT',
                'label' => 'Markets & Crypto Ticker',
                'description' => 'Live stocks, ETFs, FX (Yahoo Finance) and crypto (CoinGecko) quotes with 24h change and sparklines — zero API keys required.',
                'cacheable' => true,
                'default_ttl' => 300,
                'compatible_sizes' => $allSizes,
                'slot_modes' => [
                    'auto' => 'Auto-adapt to slot',
                    'board' => 'Market Board + Sparklines',
                    'ticker' => 'Horizontal Quote Strip',
                ],
                'slot_modes_by_size' => [
                    'full_stage' => ['auto' => 'Multi-Column Market Board'],
                    'hero'       => ['auto' => 'Responsive Market Board + Sparklines'],
                    'tall'       => ['auto' => 'Market Board + Sparklines'],
                    'panel'      => ['auto' => 'Compact Market Board'],
                    'wide'       => ['auto' => 'Compact Quote Header'],
                    'banner'     => ['auto' => 'Horizontal Quote Banner'],
                    'strip'      => ['auto' => 'Single-Line Quote Ticker'],
                ],
            ],
            'world_clocks' => [
                'type' => 'world_clocks',
                'badge' => 'WLD',
                'label' => 'World Clocks Horizon',
                'description' => 'Multi-city live timezone clocks with day/night solar indicators and UTC offsets.',
                'cacheable' => false,
                'default_ttl' => 0,
                'compatible_sizes' => $allSizes,
                'slot_modes' => [
                    'auto' => 'Auto-adapt to slot',
                ],
                'slot_modes_by_size' => [
                    'full_stage' => ['auto' => 'Full-Stage World Clocks Grid'],
                    'hero'       => ['auto' => 'Multi-City Clock Grid'],
                    'tall'       => ['auto' => 'Multi-City Clock Grid'],
                    'panel'      => ['auto' => 'Compact Clock Grid'],
                    'wide'       => ['auto' => 'Compact Header Clocks'],
                    'banner'     => ['auto' => 'Full-Width World Clocks Bar'],
                    'strip'      => ['auto' => 'Single-Line City Times'],
                ],
            ],
            'photo_frame' => [
                'type' => 'photo_frame',
                'badge' => 'IMG',
                'label' => 'Ambient Photo / Art Frame',
                'description' => 'Calm crossfading gallery of custom image URLs or live Wikimedia Picture of the Day with whisper-quiet micro-drift.',
                'cacheable' => true,
                'default_ttl' => 3600,
                'compatible_sizes' => ['full_stage', 'hero', 'tall', 'panel', 'banner', 'wide'],
                'slot_modes' => [
                    'auto' => 'Full Bleed Ambient Frame',
                ],
                'slot_modes_by_size' => [
                    'full_stage' => ['auto' => 'Full Bleed Ambient Frame'],
                    'hero'       => ['auto' => 'Full Bleed Ambient Frame'],
                    'tall'       => ['auto' => 'Full Bleed Ambient Frame'],
                    'panel'      => ['auto' => 'Full Bleed Ambient Frame'],
                    'banner'     => ['auto' => 'Panoramic Header Frame'],
                    'wide'       => ['auto' => 'Panoramic Header Frame'],
                ],
            ],
            'custom_html' => [
                'type' => 'custom_html',
                'badge' => 'EMB',
                'label' => 'Custom HTML / JS Widget',
                'description' => 'Paste trusted HTML, CSS, or JavaScript to run inside a slot (sandboxed iframe by default, or direct inline mount).',
                'cacheable' => false,
                'default_ttl' => 0,
                'compatible_sizes' => $allSizes,
                'slot_modes' => [
                    'auto' => 'Configured Render Mode',
                ],
                'slot_modes_by_size' => [
                    'full_stage' => ['auto' => 'Configured Render Mode'],
                    'hero'       => ['auto' => 'Configured Render Mode'],
                    'tall'       => ['auto' => 'Configured Render Mode'],
                    'panel'      => ['auto' => 'Configured Render Mode'],
                    'wide'       => ['auto' => 'Configured Render Mode'],
                    'banner'     => ['auto' => 'Configured Render Mode'],
                    'strip'      => ['auto' => 'Configured Render Mode'],
                ],
            ],
            'notes' => [
                'type' => 'notes',
                'badge' => 'TXT',
                'label' => 'Editorial Note / Brief',
                'description' => 'Custom Huddashi typographic note, house bulletin, or daily focus statement. Adapts from single-line banner/strip to full editorial brief card.',
                'cacheable' => false,
                'default_ttl' => 0,
                'compatible_sizes' => $allSizes,
                'slot_modes' => [
                    'auto' => 'Auto-adapt to slot',
                ],
                'slot_modes_by_size' => [
                    'full_stage' => ['auto' => 'Full-Stage Editorial Brief'],
                    'hero'       => ['auto' => 'Editorial Brief Card'],
                    'tall'       => ['auto' => 'Editorial Brief Card'],
                    'panel'      => ['auto' => 'Compact Brief Card'],
                    'wide'       => ['auto' => 'Header Bulletin Summary'],
                    'banner'     => ['auto' => 'Horizontal Bulletin Banner'],
                    'strip'      => ['auto' => 'Single-Line Bulletin Strip'],
                ],
            ],
        ];

        // The full page slot takes every widget and offers all of its large variations.
        // Full-stage entries come first, so its 'auto' is the default.
        foreach ($widgets as &$widget) {
            $bySize = $widget['slot_modes_by_size'];
            $widget['compatible_sizes'][] = 'full_page';
            $widget['slot_modes_by_size']['full_page'] = ($bySize['full_stage'] ?? []) + ($bySize['hero'] ?? []);
        }
        unset($widget);

        return $widgets;
    }

    public static function get(string $type): array
    {
        $all = self::all();
        return $all[$type] ?? [
            'type' => $type,
            'badge' => strtoupper(substr($type, 0, 3)),
            'label' => ucfirst(str_replace('_', ' ', $type)),
            'description' => '',
            'cacheable' => false,
            'default_ttl' => 0,
            'compatible_sizes' => ['panel'],
            'slot_modes' => ['auto' => 'Auto-adapt'],
            'slot_modes_by_size' => [],
        ];
    }

    public static function isCompatible(string $widgetType, string $slotSize): bool
    {
        $meta = self::get($widgetType);
        return in_array($slotSize, $meta['compatible_sizes'] ?? [], true);
    }

    public static function modesForSize(string $widgetType, string $slotSize): array
    {
        $meta = self::get($widgetType);
        if (!empty($meta['slot_modes_by_size'][$slotSize]) && is_array($meta['slot_modes_by_size'][$slotSize])) {
            return $meta['slot_modes_by_size'][$slotSize];
        }
        return $meta['slot_modes'] ?? ['auto' => 'Auto-adapt'];
    }

    public static function sanitizeMode(string $widgetType, string $slotSize, string $mode): string
    {
        $allowed = self::modesForSize($widgetType, $slotSize);
        return array_key_exists($mode, $allowed) ? $mode : 'auto';
    }
}
