<?php
declare(strict_types=1);

namespace MyVyu;

/**
 * Global Display Appearance & Ambient Motion Registry.
 * Stores curated color presets, custom palette overrides, and ambient animation controls
 * in SQLite `settings` so every display page and rotation updates consistently.
 */
final class AppearanceRegistry
{
    public const SETTING_KEY = 'display_appearance_json';

    /**
     * All 8 customizable palette keys and their labels.
     */
    public static function colorFields(): array
    {
        return [
            'bg_lit'    => ['label' => 'Wall Highlight (Top-Left)', 'group' => 'Surfaces'],
            'bg_mid'    => ['label' => 'Wall Midtone',              'group' => 'Surfaces'],
            'bg_deep'   => ['label' => 'Wall Deep Shadow',          'group' => 'Surfaces'],
            'paper_bg'  => ['label' => 'Matte Paper Surface',       'group' => 'Surfaces'],
            'primary'   => ['label' => 'Primary Signal Accent',     'group' => 'Accents'],
            'secondary' => ['label' => 'Secondary Accent',          'group' => 'Accents'],
            'tertiary'  => ['label' => 'Tertiary / Night Accent',   'group' => 'Accents'],
            'alert'     => ['label' => 'Alert / Urgent Accent',     'group' => 'Accents'],
        ];
    }

    /**
     * Curated color presets: first 4 preserve the crisp architectural Huddashi feel
     * with different accent/tone pairings; next 4 introduce distinct ambient moods.
     */
    public static function presets(): array
    {
        return [
            'huddashi_default' => [
                'id' => 'huddashi_default',
                'name' => 'Huddashi Default',
                'tagline' => 'Night Slate · Signal Emerald & Cyan',
                'category' => 'Huddashi Core',
                'colors' => [
                    'bg_lit'    => '#2D3F4D',
                    'bg_mid'    => '#1A2D3B',
                    'bg_deep'   => '#0F1F2B',
                    'paper_bg'  => '#F3F4F3',
                    'primary'   => '#00D689',
                    'secondary' => '#2098B7',
                    'tertiary'  => '#6A67A5',
                    'alert'     => '#97363B',
                ],
            ],
            'nordic_ice' => [
                'id' => 'nordic_ice',
                'name' => 'Nordic Ice',
                'tagline' => 'Night Slate · Glacier Sky & Indigo',
                'category' => 'Huddashi Core',
                'colors' => [
                    'bg_lit'    => '#2B3B4E',
                    'bg_mid'    => '#192638',
                    'bg_deep'   => '#0E1724',
                    'paper_bg'  => '#F2F5F8',
                    'primary'   => '#38BDF8',
                    'secondary' => '#6366F1',
                    'tertiary'  => '#94A3B8',
                    'alert'     => '#B8404B',
                ],
            ],
            'amber_studio' => [
                'id' => 'amber_studio',
                'name' => 'Amber Studio',
                'tagline' => 'Architectural Graphite · Warm Brass',
                'category' => 'Huddashi Core',
                'colors' => [
                    'bg_lit'    => '#323438',
                    'bg_mid'    => '#202226',
                    'bg_deep'   => '#131518',
                    'paper_bg'  => '#F5F3EE',
                    'primary'   => '#E5A93C',
                    'secondary' => '#C97A40',
                    'tertiary'  => '#8C7A6B',
                    'alert'     => '#B5443C',
                ],
            ],
            'editorial_cobalt' => [
                'id' => 'editorial_cobalt',
                'name' => 'Swiss Cobalt',
                'tagline' => 'Deep Navy · Electric Azure & Cyan',
                'category' => 'Huddashi Core',
                'colors' => [
                    'bg_lit'    => '#203354',
                    'bg_mid'    => '#13213A',
                    'bg_deep'   => '#0A1324',
                    'paper_bg'  => '#F4F6F9',
                    'primary'   => '#3B82F6',
                    'secondary' => '#22D3EE',
                    'tertiary'  => '#818CF8',
                    'alert'     => '#C23B4B',
                ],
            ],
            'terracotta_dusk' => [
                'id' => 'terracotta_dusk',
                'name' => 'Terracotta Dusk',
                'tagline' => 'Warm Espresso · Sunset Clay & Sand',
                'category' => 'Atmospheres',
                'colors' => [
                    'bg_lit'    => '#42302B',
                    'bg_mid'    => '#2A1E1B',
                    'bg_deep'   => '#18100F',
                    'paper_bg'  => '#F6F1EA',
                    'primary'   => '#E87A5D',
                    'secondary' => '#D4A359',
                    'tertiary'  => '#A46A7A',
                    'alert'     => '#B83B3B',
                ],
            ],
            'amethyst_nocturne' => [
                'id' => 'amethyst_nocturne',
                'name' => 'Amethyst Nocturne',
                'tagline' => 'Midnight Plum · Soft Orchid & Blue',
                'category' => 'Atmospheres',
                'colors' => [
                    'bg_lit'    => '#32284A',
                    'bg_mid'    => '#1F1933',
                    'bg_deep'   => '#120E1F',
                    'paper_bg'  => '#F4F3F8',
                    'primary'   => '#C084FC',
                    'secondary' => '#60A5FA',
                    'tertiary'  => '#F472B6',
                    'alert'     => '#B83D56',
                ],
            ],
            'botanical_moss' => [
                'id' => 'botanical_moss',
                'name' => 'Botanical Moss',
                'tagline' => 'Forest Charcoal · Soft Sage & Olive',
                'category' => 'Atmospheres',
                'colors' => [
                    'bg_lit'    => '#273830',
                    'bg_mid'    => '#182620',
                    'bg_deep'   => '#0E1713',
                    'paper_bg'  => '#F2F4F0',
                    'primary'   => '#6EE7B7',
                    'secondary' => '#A3B86C',
                    'tertiary'  => '#6B8E9B',
                    'alert'     => '#B04640',
                ],
            ],
            'monochrome_ink' => [
                'id' => 'monochrome_ink',
                'name' => 'Monochrome Ink',
                'tagline' => 'Obsidian · Platinum & Mist Steel',
                'category' => 'Atmospheres',
                'colors' => [
                    'bg_lit'    => '#2B2D31',
                    'bg_mid'    => '#1B1D20',
                    'bg_deep'   => '#0E1012',
                    'paper_bg'  => '#F5F5F5',
                    'primary'   => '#E2E8F0',
                    'secondary' => '#94A3B8',
                    'tertiary'  => '#64748B',
                    'alert'     => '#B84A4A',
                ],
            ],
        ];
    }

    /**
     * Ambient canvas background effect styles.
     */
    public static function backgroundEffects(): array
    {
        return [
            'motes' => [
                'label' => 'Luminous Motes & Horizon Ribbons (Default)',
                'desc'  => 'Signature Huddashi drifting dust motes over twin calm atmospheric horizon waves.',
            ],
            'constellation' => [
                'label' => 'Constellation Hairline Mesh',
                'desc'  => 'Slowly drifting architectural nodes connected by whisper-thin geometric hairlines.',
            ],
            'aurora' => [
                'label' => 'Soft Aurora Curtains',
                'desc'  => 'Flowing undulating luminous aurora ribbons gliding smoothly across the backdrop.',
            ],
            'grid_pulse' => [
                'label' => 'Architectural Horizon Grid',
                'desc'  => 'Subtle minimalist coordinate dot-matrix with gently breathing intersection points.',
            ],
            'circuit' => [
                'label' => 'Circuit Board Electrical Pulses',
                'desc'  => 'Randomized living PCB traces with 45° bends, solder vias, and glowing electrical packets.',
            ],
            'warp' => [
                'label' => 'FTL Starfield Warp',
                'desc'  => '3D hyperdrive starfield accelerating radially outward into luminous light streaks.',
            ],
            'dot_wave' => [
                'label' => 'Ocean Surface Dot Wave',
                'desc'  => '3D perspective matrix of luminous dots rolling smoothly like an ocean surface.',
            ],
            'bubbles' => [
                'label' => 'Deep Ocean Rising Bubbles',
                'desc'  => 'Translucent glass-like bubbles with specular glints drifting up from the deep.',
            ],
            'matrix' => [
                'label' => 'Digital Telemetry Rain',
                'desc'  => 'Cascading columns of glowing hex and matrix glyphs with fading vertical trails.',
            ],
            'radar' => [
                'label' => 'Orbital Radar Sweep',
                'desc'  => 'Concentric range rings with a rotating luminous sweep illuminating fading target blips.',
            ],
            'topo' => [
                'label' => 'Topographic Contour Waves',
                'desc'  => 'Morphing architectural elevation contour lines flowing smoothly across the wall.',
            ],
            'embers' => [
                'label' => 'Rising Luminous Embers',
                'desc'  => 'Glowing sparks drifting upward with soft radial bloom and gentle thermal sway.',
            ],
            'ribbons_only' => [
                'label' => 'Horizon Ribbons Only (No Particles)',
                'desc'  => 'Twin sine-wave atmospheric ribbons with all floating particles turned off.',
            ],
            'custom_url' => [
                'label' => 'Custom Background URL (Iframe)',
                'desc'  => 'Embeds a custom webpage, shader, or live ambient URL behind your widgets (target site must allow iframe embedding).',
            ],
            'none' => [
                'label' => 'Off (Static Clean Wall)',
                'desc'  => 'Disables the ambient background canvas completely for pure stillness and minimal GPU usage.',
            ],
        ];
    }

    public static function motionSpeeds(): array
    {
        return [
            'calm'    => 'Calm (Default · 1×)',
            'slow'    => 'Ultra-Slow (0.55×)',
            'crisp'   => 'Brisk (1.4×)',
            'reduced' => 'Still / Reduced Motion',
        ];
    }

    public static function backgroundBlurs(): array
    {
        return [
            'off'   => 'Off (Default · Crisp Background)',
            'light' => 'Light Frost (Subtle Theme-Tinted Glass)',
            'heavy' => 'Heavy Frost (Deep Theme-Tinted Frosted Glass)',
        ];
    }

    public static function weatherOverrides(): array
    {
        return [
            'auto'        => 'Auto — Follow Live Weather (Default)',
            'clear'       => 'Clear Skies · Sunbeams',
            'clear_night' => 'Clear Night · Starfield',
            'partly'      => 'Partly Cloudy · Soft Wisps & Sunbreak',
            'cloud'       => 'Overcast · Drifting Cloud Strata',
            'fog'         => 'Mist & Fog · Layered Horizon Drift',
            'drizzle'     => 'Light Drizzle · Fine Needles',
            'rain'        => 'Rain Showers · Angled Streaks',
            'snow'        => 'Snowfall · Swaying Snowflakes',
            'storm'       => 'Thunderstorm · Heavy Rain & Distant Glow',
        ];
    }

    public static function defaults(): array
    {
        $defColors = self::presets()['huddashi_default']['colors'];
        return [
            'preset' => 'huddashi_default',
            'colors' => $defColors,
            'motion' => [
                'bg_effect'               => 'motes',
                'custom_bg_url'           => '',
                'bg_blur'                 => 'off',
                'motion_speed'            => 'calm',
                'weather_override'        => 'auto',
                'enable_light_wash'       => true,
                'enable_sheen'            => true,
                'enable_second_hairline'  => true,
                'enable_weather_reactive' => true,
                'enable_pulse_dots'       => true,
                'enable_widget_cycle'     => true,
            ],
        ];
    }

    /**
     * Load the active global appearance configuration merged cleanly with defaults.
     */
    public static function get(): array
    {
        $defaults = self::defaults();
        $raw = Database::getSetting(self::SETTING_KEY, '');
        if ($raw === '') {
            return self::enrich($defaults);
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return self::enrich($defaults);
        }
        return self::enrich(self::sanitize($decoded));
    }

    public static function save(array $input): array
    {
        $clean = self::sanitize($input);
        Database::setSetting(
            self::SETTING_KEY,
            (string)json_encode($clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
        return self::enrich($clean);
    }

    public static function resetToDefaults(): array
    {
        $def = self::defaults();
        Database::setSetting(
            self::SETTING_KEY,
            (string)json_encode($def, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
        return self::enrich($def);
    }

    /**
     * Sanitize per-page appearance overrides stored inside `pages.config_json['appearance_override']`.
     * Returns an empty array when everything inherits from Global Settings.
     */
    public static function sanitizePageOverride(array $in): array
    {
        $overrideColors = self::toBool($in['override_colors'] ?? false);
        $presets = self::presets();
        $defaults = self::defaults();

        $presetId = (string)($in['preset'] ?? 'huddashi_default');
        if ($presetId !== 'custom' && !isset($presets[$presetId])) {
            $presetId = 'huddashi_default';
        }
        $colors = [];
        if ($overrideColors) {
            if ($presetId !== 'custom') {
                $colors = $presets[$presetId]['colors'];
            } else {
                $rawColors = is_array($in['colors'] ?? null) ? $in['colors'] : [];
                foreach ($defaults['colors'] as $k => $fallback) {
                    $colors[$k] = self::sanitizeHex((string)($rawColors[$k] ?? ''), $fallback);
                }
            }
        }

        $effects = self::backgroundEffects();
        $bgEffect = (string)($in['bg_effect'] ?? 'inherit');
        if ($bgEffect !== 'inherit' && !isset($effects[$bgEffect])) {
            $bgEffect = 'inherit';
        }

        $customBgUrl = trim((string)($in['custom_bg_url'] ?? ''));
        if ($customBgUrl !== '' && (!preg_match('#^https?://#i', $customBgUrl) || strlen($customBgUrl) > 1024)) {
            $customBgUrl = '';
        }

        $blurs = self::backgroundBlurs();
        $bgBlur = (string)($in['bg_blur'] ?? 'inherit');
        if ($bgBlur !== 'inherit' && !isset($blurs[$bgBlur])) {
            $bgBlur = 'inherit';
        }

        if (!$overrideColors && $bgEffect === 'inherit' && $bgBlur === 'inherit') {
            return [];
        }

        return [
            'override_colors' => $overrideColors,
            'preset'          => $presetId,
            'colors'          => $colors,
            'bg_effect'       => $bgEffect,
            'custom_bg_url'   => $bgEffect === 'custom_url' ? $customBgUrl : '',
            'bg_blur'         => $bgBlur,
        ];
    }

    /**
     * Resolve effective appearance for a specific display page by merging its optional overrides
     * on top of the active Global Appearance configuration.
     */
    public static function resolveForPage(array $page): array
    {
        $global = self::get();
        $cfg = is_array($page['config'] ?? null) ? $page['config'] : [];
        $ov = is_array($cfg['appearance_override'] ?? null) ? $cfg['appearance_override'] : [];
        if (empty($ov)) {
            return $global;
        }

        $clean = self::sanitizePageOverride($ov);
        if (empty($clean)) {
            return $global;
        }

        $resolved = [
            'preset' => $global['preset'],
            'colors' => $global['colors'],
            'motion' => $global['motion'],
        ];

        if (!empty($clean['override_colors']) && !empty($clean['colors'])) {
            $resolved['preset'] = $clean['preset'];
            $resolved['colors'] = $clean['colors'];
        }
        if (($clean['bg_effect'] ?? 'inherit') !== 'inherit') {
            $resolved['motion']['bg_effect'] = $clean['bg_effect'];
            $resolved['motion']['custom_bg_url'] = $clean['bg_effect'] === 'custom_url'
                ? (string)($clean['custom_bg_url'] ?? '')
                : '';
        }
        if (($clean['bg_blur'] ?? 'inherit') !== 'inherit') {
            $resolved['motion']['bg_blur'] = $clean['bg_blur'];
        }

        return self::enrich($resolved);
    }

    public static function sanitize(array $in): array
    {
        $defaults = self::defaults();
        $presets = self::presets();
        $presetId = (string)($in['preset'] ?? $defaults['preset']);
        if ($presetId !== 'custom' && !isset($presets[$presetId])) {
            $presetId = 'huddashi_default';
        }

        if ($presetId !== 'custom') {
            $colors = $presets[$presetId]['colors'];
        } else {
            $rawColors = is_array($in['colors'] ?? null) ? $in['colors'] : [];
            $colors = [];
            foreach ($defaults['colors'] as $k => $fallback) {
                $colors[$k] = self::sanitizeHex((string)($rawColors[$k] ?? ''), $fallback);
            }
        }

        $mIn = is_array($in['motion'] ?? null) ? $in['motion'] : [];
        $effects = self::backgroundEffects();
        $speeds = self::motionSpeeds();
        $bgEffect = (string)($mIn['bg_effect'] ?? $defaults['motion']['bg_effect']);
        if (!isset($effects[$bgEffect])) {
            $bgEffect = 'motes';
        }
        $speed = (string)($mIn['motion_speed'] ?? $defaults['motion']['motion_speed']);
        if (!isset($speeds[$speed])) {
            $speed = 'calm';
        }
        $blurs = self::backgroundBlurs();
        $bgBlur = (string)($mIn['bg_blur'] ?? 'off');
        if (!isset($blurs[$bgBlur])) {
            $bgBlur = 'off';
        }
        $overrides = self::weatherOverrides();
        $wxOverride = (string)($mIn['weather_override'] ?? 'auto');
        if (!isset($overrides[$wxOverride])) {
            $wxOverride = 'auto';
        }

        $customBgUrl = trim((string)($mIn['custom_bg_url'] ?? ''));
        if ($customBgUrl !== '' && (!preg_match('#^https?://#i', $customBgUrl) || strlen($customBgUrl) > 1024)) {
            $customBgUrl = '';
        }

        return [
            'preset' => $presetId,
            'colors' => $colors,
            'motion' => [
                'bg_effect'               => $bgEffect,
                'custom_bg_url'           => $customBgUrl,
                'bg_blur'                 => $bgBlur,
                'motion_speed'            => $speed,
                'weather_override'        => $wxOverride,
                'enable_light_wash'       => self::toBool($mIn['enable_light_wash'] ?? $defaults['motion']['enable_light_wash']),
                'enable_sheen'            => self::toBool($mIn['enable_sheen'] ?? $defaults['motion']['enable_sheen']),
                'enable_second_hairline'  => self::toBool($mIn['enable_second_hairline'] ?? $defaults['motion']['enable_second_hairline']),
                'enable_weather_reactive' => self::toBool($mIn['enable_weather_reactive'] ?? $defaults['motion']['enable_weather_reactive']),
                'enable_pulse_dots'       => self::toBool($mIn['enable_pulse_dots'] ?? $defaults['motion']['enable_pulse_dots']),
                'enable_widget_cycle'     => self::toBool($mIn['enable_widget_cycle'] ?? $defaults['motion']['enable_widget_cycle']),
            ],
        ];
    }

    /**
     * Add derived RGB triplets and CSS variable block for zero-flicker SSR + live client sync.
     */
    public static function enrich(array $cfg): array
    {
        $c = $cfg['colors'];
        $cfg['rgb'] = [
            'primary'   => self::hexToRgbString($c['primary']),
            'secondary' => self::hexToRgbString($c['secondary']),
            'tertiary'  => self::hexToRgbString($c['tertiary']),
            'alert'     => self::hexToRgbString($c['alert']),
            'bg_lit'    => self::hexToRgbString($c['bg_lit']),
            'bg_mid'    => self::hexToRgbString($c['bg_mid']),
            'bg_deep'   => self::hexToRgbString($c['bg_deep']),
        ];
        $cfg['secondary_deep'] = self::darkenHex($c['secondary'], 0.30);
        $cfg['primary_muted']  = self::mixHex($c['primary'], '#34886E', 0.22);
        return $cfg;
    }

    /**
     * Build inline CSS `:root { ... }` override text for display views.
     */
    public static function cssVariablesBlock(?array $cfg = null): string
    {
        $a = $cfg ?? self::get();
        $c = $a['colors'];
        $rgb = $a['rgb'];
        $secDeep = $a['secondary_deep'] ?? self::darkenHex($c['secondary'], 0.30);

        $lines = [
            '--aw-slate-lit: ' . $c['bg_lit'] . ';',
            '--aw-slate-mid: ' . $c['bg_mid'] . ';',
            '--aw-slate-deep: ' . $c['bg_deep'] . ';',
            '--hd-night-lit: ' . $c['bg_lit'] . ';',
            '--hd-night-mid: ' . $c['bg_mid'] . ';',
            '--hd-night-shadow: ' . $c['bg_deep'] . ';',
            '--hd-night-deep: ' . $c['bg_deep'] . ';',
            '--aw-paper: ' . $c['paper_bg'] . ';',
            '--hd-ed-paper: ' . $c['paper_bg'] . ';',
            '--hd-ed-signal: ' . $c['primary'] . ';',
            '--hd-ed-emerald: ' . $c['primary'] . ';',
            '--hd-ed-cyan: ' . $c['secondary'] . ';',
            '--hd-ed-deep-teal: ' . $secDeep . ';',
            '--hd-ed-violet: ' . $c['tertiary'] . ';',
            '--hd-clin-alert: ' . $c['alert'] . ';',
            '--hd-signal-rgb: ' . $rgb['primary'] . ';',
            '--hd-cyan-rgb: ' . $rgb['secondary'] . ';',
            '--hd-violet-rgb: ' . $rgb['tertiary'] . ';',
            '--hd-alert-rgb: ' . $rgb['alert'] . ';',
            '--hd-lit-rgb: ' . ($rgb['bg_lit'] ?? '45, 63, 77') . ';',
            '--hd-mid-rgb: ' . ($rgb['bg_mid'] ?? '26, 45, 59') . ';',
            '--hd-deep-rgb: ' . ($rgb['bg_deep'] ?? '15, 31, 43') . ';',
        ];
        return ":root {\n  " . implode("\n  ", $lines) . "\n}";
    }

    public static function sanitizeHex(string $hex, string $fallback): string
    {
        $hex = strtoupper(trim($hex));
        if (preg_match('/^#[0-9A-F]{6}$/', $hex)) {
            return $hex;
        }
        if (preg_match('/^#([0-9A-F])([0-9A-F])([0-9A-F])$/', $hex, $m)) {
            return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
        }
        return $fallback;
    }

    public static function hexToRgbString(string $hex): string
    {
        $hex = ltrim(self::sanitizeHex($hex, '#00D689'), '#');
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        return "{$r}, {$g}, {$b}";
    }

    public static function darkenHex(string $hex, float $amount): string
    {
        $hex = ltrim(self::sanitizeHex($hex, '#2098B7'), '#');
        $r = max(0, min(255, (int)round(hexdec(substr($hex, 0, 2)) * (1.0 - $amount))));
        $g = max(0, min(255, (int)round(hexdec(substr($hex, 2, 2)) * (1.0 - $amount))));
        $b = max(0, min(255, (int)round(hexdec(substr($hex, 4, 2)) * (1.0 - $amount))));
        return sprintf('#%02X%02X%02X', $r, $g, $b);
    }

    public static function mixHex(string $hexA, string $hexB, float $weightB): string
    {
        $a = ltrim(self::sanitizeHex($hexA, '#00D689'), '#');
        $b = ltrim(self::sanitizeHex($hexB, '#34B88D'), '#');
        $w = max(0.0, min(1.0, $weightB));
        $r = (int)round(hexdec(substr($a, 0, 2)) * (1 - $w) + hexdec(substr($b, 0, 2)) * $w);
        $g = (int)round(hexdec(substr($a, 2, 2)) * (1 - $w) + hexdec(substr($b, 2, 2)) * $w);
        $bl = (int)round(hexdec(substr($a, 4, 2)) * (1 - $w) + hexdec(substr($b, 4, 2)) * $w);
        return sprintf('#%02X%02X%02X', $r, $g, $bl);
    }

    private static function toBool(mixed $v): bool
    {
        if (is_bool($v)) return $v;
        if (is_int($v)) return $v !== 0;
        $s = strtolower(trim((string)$v));
        return in_array($s, ['1', 'true', 'yes', 'on'], true);
    }
}
