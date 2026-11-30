<?php
declare(strict_types=1);

namespace MyVyu;

/**
 * Defines all preconfigured Huddashi Architectural Layouts and their typed slots.
 * Includes mirrored Left variants for L01–L03 (L01L, L02L, L03L) for rotation variety.
 */
final class LayoutRegistry
{
    public static function all(): array
    {
        return [
            'fusion_briefing' => [
                'id' => 'fusion_briefing',
                'code' => 'L01',
                'label' => 'Asymmetric Fusion (Right Rail)',
                'description' => '64/36 split: dual top horizon + left hero stage, full-height matte paper editorial column on the right, optional footer strip.',
                'slots' => [
                    'header_left'  => ['label' => 'Top-Left Horizon',       'size' => 'wide',  'surface' => 'slate', 'required' => false],
                    'header_right' => ['label' => 'Top-Right Horizon',      'size' => 'wide',  'surface' => 'slate', 'required' => false],
                    'main_left'    => ['label' => 'Main Left Stage',        'size' => 'hero',  'surface' => 'slate', 'required' => true],
                    'right_rail'   => ['label' => 'Right Editorial Column', 'size' => 'tall',  'surface' => 'paper', 'required' => true],
                    'footer_strip' => ['label' => 'Footer Ticker Strip',    'size' => 'strip', 'surface' => 'slate', 'required' => false],
                ],
            ],
            'fusion_briefing_left' => [
                'id' => 'fusion_briefing_left',
                'code' => 'L01L',
                'label' => 'Asymmetric Fusion (Left Rail)',
                'description' => '36/64 mirrored split: full-height matte paper editorial column on the left, dual top horizon + right hero stage, optional footer strip.',
                'slots' => [
                    'left_rail'    => ['label' => 'Left Editorial Column',  'size' => 'tall',  'surface' => 'paper', 'required' => true],
                    'header_left'  => ['label' => 'Top-Left Horizon',       'size' => 'wide',  'surface' => 'slate', 'required' => false],
                    'header_right' => ['label' => 'Top-Right Horizon',      'size' => 'wide',  'surface' => 'slate', 'required' => false],
                    'main_right'   => ['label' => 'Main Right Stage',       'size' => 'hero',  'surface' => 'slate', 'required' => true],
                    'footer_strip' => ['label' => 'Footer Ticker Strip',    'size' => 'strip', 'surface' => 'slate', 'required' => false],
                ],
            ],
            'fusion_split' => [
                'id' => 'fusion_split',
                'code' => 'L02',
                'label' => 'Asymmetric Split (Right Panels)',
                'description' => '62/38 split: dual top horizon + left hero stage, matte paper upper-right panel and dark slate lower-right rail.',
                'slots' => [
                    'header_left'  => ['label' => 'Top-Left Horizon',          'size' => 'wide',  'surface' => 'slate',      'required' => false],
                    'header_right' => ['label' => 'Top-Right Horizon',         'size' => 'wide',  'surface' => 'slate',      'required' => false],
                    'main_left'    => ['label' => 'Main Left Stage',           'size' => 'hero',  'surface' => 'slate',      'required' => true],
                    'right_top'    => ['label' => 'Upper-Right Panel (Paper)', 'size' => 'panel', 'surface' => 'paper',      'required' => true],
                    'right_bottom' => ['label' => 'Lower-Right Rail (Slate)',  'size' => 'panel', 'surface' => 'dark-slate', 'required' => true],
                    'footer_strip' => ['label' => 'Footer Ticker Strip',       'size' => 'strip', 'surface' => 'slate',      'required' => false],
                ],
            ],
            'fusion_split_left' => [
                'id' => 'fusion_split_left',
                'code' => 'L02L',
                'label' => 'Asymmetric Split (Left Panels)',
                'description' => '38/62 mirrored split: matte paper upper-left panel + dark slate lower-left rail, paired with dual top horizon and right hero stage.',
                'slots' => [
                    'left_top'     => ['label' => 'Upper-Left Panel (Paper)',  'size' => 'panel', 'surface' => 'paper',      'required' => true],
                    'left_bottom'  => ['label' => 'Lower-Left Rail (Slate)',   'size' => 'panel', 'surface' => 'dark-slate', 'required' => true],
                    'header_left'  => ['label' => 'Top-Left Horizon',          'size' => 'wide',  'surface' => 'slate',      'required' => false],
                    'header_right' => ['label' => 'Top-Right Horizon',         'size' => 'wide',  'surface' => 'slate',      'required' => false],
                    'main_right'   => ['label' => 'Main Right Stage',          'size' => 'hero',  'surface' => 'slate',      'required' => true],
                    'footer_strip' => ['label' => 'Footer Ticker Strip',       'size' => 'strip', 'surface' => 'slate',      'required' => false],
                ],
            ],
            'hud_showcase' => [
                'id' => 'hud_showcase',
                'code' => 'L03',
                'label' => 'HUD Showcase (Right Panels)',
                'description' => '65/35 showcase with full-height Night-AR hero stage on the left, matte paper brief & dark slate rail on the right.',
                'slots' => [
                    'stage_main'   => ['label' => 'Full-Height Left HUD Stage', 'size' => 'full_stage', 'surface' => 'slate',      'required' => true],
                    'right_top'    => ['label' => 'Upper-Right Brief (Paper)',  'size' => 'panel',      'surface' => 'paper',      'required' => false],
                    'right_bottom' => ['label' => 'Lower-Right Rail (Slate)',   'size' => 'panel',      'surface' => 'dark-slate', 'required' => false],
                ],
            ],
            'hud_showcase_left' => [
                'id' => 'hud_showcase_left',
                'code' => 'L03L',
                'label' => 'HUD Showcase (Left Panels)',
                'description' => '35/65 mirrored showcase: matte paper brief & dark slate rail on the left, full-height Night-AR hero stage on the right.',
                'slots' => [
                    'left_top'     => ['label' => 'Upper-Left Brief (Paper)',    'size' => 'panel',      'surface' => 'paper',      'required' => false],
                    'left_bottom'  => ['label' => 'Lower-Left Rail (Slate)',     'size' => 'panel',      'surface' => 'dark-slate', 'required' => false],
                    'stage_main'   => ['label' => 'Full-Height Right HUD Stage', 'size' => 'full_stage', 'surface' => 'slate',      'required' => true],
                ],
            ],
            'dual_horizon' => [
                'id' => 'dual_horizon',
                'code' => 'L04',
                'label' => 'Dual Horizon (50/50 Split)',
                'description' => 'Full-width top horizon banner above balanced 50/50 Night Slate and Matte Paper vertical columns.',
                'slots' => [
                    'top_bar'      => ['label' => 'Top Full-Width Banner', 'size' => 'banner', 'surface' => 'slate', 'required' => false],
                    'col_left'     => ['label' => 'Left Column (Slate)',   'size' => 'tall',   'surface' => 'slate', 'required' => true],
                    'col_right'    => ['label' => 'Right Column (Paper)',  'size' => 'tall',   'surface' => 'paper', 'required' => true],
                    'footer_strip' => ['label' => 'Footer Ticker Strip',   'size' => 'strip',  'surface' => 'slate', 'required' => false],
                ],
            ],
            'tri_column' => [
                'id' => 'tri_column',
                'code' => 'L05',
                'label' => 'Tri-Column Wall',
                'description' => 'Full-width top horizon banner over three equal architectural columns (two slate + one matte paper editorial rail).',
                'slots' => [
                    'top_bar'      => ['label' => 'Top Full-Width Banner', 'size' => 'banner', 'surface' => 'slate', 'required' => false],
                    'col_1'        => ['label' => 'Column 1 (Slate)',      'size' => 'tall',   'surface' => 'slate', 'required' => true],
                    'col_2'        => ['label' => 'Column 2 (Slate)',      'size' => 'tall',   'surface' => 'slate', 'required' => true],
                    'col_3'        => ['label' => 'Column 3 (Paper)',      'size' => 'tall',   'surface' => 'paper', 'required' => true],
                    'footer_strip' => ['label' => 'Footer Ticker Strip',   'size' => 'strip',  'surface' => 'slate', 'required' => false],
                ],
            ],
        ];
    }

    public static function get(string $layoutId): array
    {
        $all = self::all();
        return $all[$layoutId] ?? $all['fusion_briefing'];
    }
}
