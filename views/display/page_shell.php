<?php
declare(strict_types=1);

use MyVyu\AppearanceRegistry;
use MyVyu\Helpers;
use MyVyu\LayoutRegistry;
use MyVyu\Repositories\RotationRepository;

$p = $data['page'];
$appearance = $data['appearance'] ?? AppearanceRegistry::get();
$motion = $appearance['motion'] ?? [];
$layoutId = $p['layout_id'];
$orientation = LayoutRegistry::orientation((string)$layoutId);
$theme = $p['theme'] === 'daylight-glass' ? 'daylight-glass' : 'night-slate';
$texture = ($p['texture'] ?? 'subpixel') === 'clean' ? 'off' : (string)$p['texture'];
$rotScope = ($_GET['rot_scope'] ?? '') === 'widgets' ? 'widgets' : 'page';
$rotAnim = in_array($_GET['rot_anim'] ?? '', ['crossfade', 'slide', 'rise', 'wipe', 'zoom', 'cut'], true)
    ? (string)$_GET['rot_anim']
    : 'crossfade';
$rotDir = (($_GET['rot_dir'] ?? '1') === '-1') ? '-1' : '1';
$preEnter = $rotScope === 'widgets' && $rotAnim !== 'cut';
// Content scale applied by the rotation player (virtual canvas enlarged to fill the screen)
$contentScale = RotationRepository::sanitizeContentScale($_GET['content_scale'] ?? 100);
// Text size boost (from the rotation, or ?text_scale= on a direct page link)
$textScale = RotationRepository::sanitizeTextScale($_GET['text_scale'] ?? 100);
$initialJson = Helpers::jsonForHtml($data);
$bodyMotionAttrs = sprintf(
    ' data-anim-wash="%s" data-anim-sheen="%s" data-anim-hairline="%s" data-anim-pulse="%s" data-anim-weather="%s" data-motion-speed="%s" data-bg-blur="%s"',
    !empty($motion['enable_light_wash']) ? '1' : '0',
    !empty($motion['enable_sheen']) ? '1' : '0',
    !empty($motion['enable_second_hairline']) ? '1' : '0',
    !empty($motion['enable_pulse_dots']) ? '1' : '0',
    !empty($motion['enable_weather_reactive']) ? '1' : '0',
    Helpers::e((string)($motion['motion_speed'] ?? 'calm')),
    Helpers::e((string)($motion['bg_blur'] ?? 'off'))
);
?>
<!DOCTYPE html>
<html lang="en"<?= $textScale !== 100 ? ' style="' . Helpers::e(RotationRepository::textScaleCssVars($textScale)) . '"' : '' ?>>
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= Helpers::e($p['title']) ?> — myvyu</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@200;300;400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="<?= Helpers::e(Helpers::asset('/assets/huddashi.css')) ?>" />
  <link rel="stylesheet" href="<?= Helpers::e(Helpers::asset('/assets/display-core.css')) ?>" />
  <link rel="stylesheet" href="<?= Helpers::e(Helpers::asset('/assets/layouts.css')) ?>" />
  <link rel="stylesheet" href="<?= Helpers::e(Helpers::asset('/assets/widgets.css')) ?>" />
  <style id="myvyu-appearance-vars"><?= AppearanceRegistry::cssVariablesBlock($appearance) ?></style>
</head>
<body data-layout="<?= Helpers::e($layoutId) ?>" data-orientation="<?= Helpers::e($orientation) ?>" data-content-scale="<?= (int)$contentScale ?>" data-text-scale="<?= (int)$textScale ?>" data-theme="<?= Helpers::e($theme) ?>" data-texture="<?= Helpers::e($texture) ?>"<?= $bodyMotionAttrs ?><?= $preEnter ? ' data-rot-stage="pre-enter" data-rot-anim="' . Helpers::e($rotAnim) . '" data-rot-dir="' . Helpers::e($rotDir) . '"' : '' ?>>
<?php if ($orientation === 'any'): ?>
  <script>
    // This layout fits both orientations, so styling follows the actual screen
    (function () {
      const screenIsPortrait = window.matchMedia('(orientation: portrait)');
      const apply = () => { document.body.dataset.orientation = screenIsPortrait.matches ? 'portrait' : 'landscape'; };
      screenIsPortrait.addEventListener('change', apply);
      apply();
    })();
  </script>
<?php endif; ?>
<?php
  $effMood = (!empty($motion['weather_override']) && $motion['weather_override'] !== 'auto') ? (string)$motion['weather_override'] : (string)$p['mood'];
  $customBgActive = (($motion['bg_effect'] ?? '') === 'custom_url') && !empty($motion['custom_bg_url']);
  $customBgUrl = $customBgActive ? (string)$motion['custom_bg_url'] : '';
?>
  <div class="layout-root layout-<?= Helpers::e($layoutId) ?>" id="wall-viewport" data-mood="<?= Helpers::e($effMood) ?>">
    <div class="ambient-light-wash" aria-hidden="true"></div>
    <div class="slate-sheen" aria-hidden="true"></div>
    <iframe id="ambient-custom-bg" class="ambient-custom-bg<?= $customBgActive ? ' is-active' : '' ?>"<?= $customBgActive ? ' src="' . Helpers::e($customBgUrl) . '"' : '' ?> title="Custom Background" sandbox="allow-scripts" referrerpolicy="no-referrer" allow="autoplay" aria-hidden="true"></iframe>
    <canvas id="ambient-sky-canvas" aria-hidden="true"></canvas>
    <div class="ambient-frost-veil" aria-hidden="true"></div>
    <canvas id="ambient-weather-canvas" aria-hidden="true"></canvas>
    <div class="second-hairline" id="second-hairline" aria-hidden="true"></div>

    <?php if ($layoutId === 'full_page'): ?>
      <main class="layout-zone zone-full">
        <div class="hd-slot" data-slot="full" data-surface="slate"></div>
      </main>

    <?php elseif ($layoutId === 'fusion_briefing'): ?>
      <section class="layout-zone zone-left">
        <div class="zone-header-pair">
          <div class="hd-slot" data-slot="header_left" data-surface="slate"></div>
          <div class="hd-slot" data-slot="header_right" data-surface="slate"></div>
        </div>
        <div class="hd-slot" data-slot="main_left" data-surface="slate"></div>
        <footer class="slot-footer-wrap">
          <div class="bleed-word"><?= Helpers::e($p['title']) ?></div>
          <div class="hd-slot" data-slot="footer_strip" data-surface="slate"></div>
        </footer>
      </section>
      <aside class="layout-zone zone-right">
        <div class="hd-slot" data-slot="right_rail" data-surface="paper"></div>
      </aside>

    <?php elseif ($layoutId === 'fusion_briefing_left'): ?>
      <aside class="layout-zone zone-side-left">
        <div class="hd-slot" data-slot="left_rail" data-surface="paper"></div>
      </aside>
      <section class="layout-zone zone-main-right">
        <div class="zone-header-pair">
          <div class="hd-slot" data-slot="header_left" data-surface="slate"></div>
          <div class="hd-slot" data-slot="header_right" data-surface="slate"></div>
        </div>
        <div class="hd-slot" data-slot="main_right" data-surface="slate"></div>
        <footer class="slot-footer-wrap">
          <div class="bleed-word"><?= Helpers::e($p['title']) ?></div>
          <div class="hd-slot" data-slot="footer_strip" data-surface="slate"></div>
        </footer>
      </section>

    <?php elseif ($layoutId === 'fusion_split'): ?>
      <section class="layout-zone zone-left">
        <div class="zone-header-pair">
          <div class="hd-slot" data-slot="header_left" data-surface="slate"></div>
          <div class="hd-slot" data-slot="header_right" data-surface="slate"></div>
        </div>
        <div class="hd-slot" data-slot="main_left" data-surface="slate"></div>
        <footer class="slot-footer-wrap">
          <div class="bleed-word"><?= Helpers::e($p['title']) ?></div>
          <div class="hd-slot" data-slot="footer_strip" data-surface="slate"></div>
        </footer>
      </section>
      <aside class="layout-zone zone-right">
        <div class="hd-slot" data-slot="right_top" data-surface="paper"></div>
        <div class="hd-slot" data-slot="right_bottom" data-surface="dark-slate"></div>
      </aside>

    <?php elseif ($layoutId === 'fusion_split_left'): ?>
      <aside class="layout-zone zone-side-left">
        <div class="hd-slot" data-slot="left_top" data-surface="paper"></div>
        <div class="hd-slot" data-slot="left_bottom" data-surface="dark-slate"></div>
      </aside>
      <section class="layout-zone zone-main-right">
        <div class="zone-header-pair">
          <div class="hd-slot" data-slot="header_left" data-surface="slate"></div>
          <div class="hd-slot" data-slot="header_right" data-surface="slate"></div>
        </div>
        <div class="hd-slot" data-slot="main_right" data-surface="slate"></div>
        <footer class="slot-footer-wrap">
          <div class="bleed-word"><?= Helpers::e($p['title']) ?></div>
          <div class="hd-slot" data-slot="footer_strip" data-surface="slate"></div>
        </footer>
      </section>

    <?php elseif ($layoutId === 'hud_showcase'): ?>
      <section class="layout-zone zone-stage">
        <div class="hd-slot" data-slot="stage_main" data-surface="slate"></div>
      </section>
      <aside class="layout-zone zone-right">
        <div class="hd-slot" data-slot="right_top" data-surface="paper"></div>
        <div class="hd-slot" data-slot="right_bottom" data-surface="dark-slate"></div>
      </aside>

    <?php elseif ($layoutId === 'hud_showcase_left'): ?>
      <aside class="layout-zone zone-side-left">
        <div class="hd-slot" data-slot="left_top" data-surface="paper"></div>
        <div class="hd-slot" data-slot="left_bottom" data-surface="dark-slate"></div>
      </aside>
      <section class="layout-zone zone-stage">
        <div class="hd-slot" data-slot="stage_main" data-surface="slate"></div>
      </section>

    <?php elseif ($layoutId === 'dual_horizon'): ?>
      <header class="layout-zone zone-banner">
        <div class="hd-slot" data-slot="top_bar" data-surface="slate"></div>
      </header>
      <main class="layout-zone zone-cols">
        <div class="hd-slot" data-slot="col_left" data-surface="slate"></div>
        <div class="hd-slot" data-slot="col_right" data-surface="paper"></div>
      </main>
      <footer class="layout-zone zone-footer">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;min-width:0;">
          <div class="bleed-word" style="font-size:calc(22px * var(--mv-text-md, 1));flex:none;"><?= Helpers::e($p['title']) ?></div>
          <div class="hd-slot" data-slot="footer_strip" data-surface="slate" style="flex:1;min-width:0;min-height:22px;container-type:inline-size;"></div>
        </div>
      </footer>

    <?php elseif ($layoutId === 'tri_column'): ?>
      <header class="layout-zone zone-banner">
        <div class="hd-slot" data-slot="top_bar" data-surface="slate"></div>
      </header>
      <main class="layout-zone zone-cols">
        <div class="hd-slot" data-slot="col_1" data-surface="slate"></div>
        <div class="hd-slot" data-slot="col_2" data-surface="slate"></div>
        <div class="hd-slot" data-slot="col_3" data-surface="paper"></div>
      </main>
      <footer class="layout-zone zone-footer">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;min-width:0;">
          <div class="bleed-word" style="font-size:calc(22px * var(--mv-text-md, 1));flex:none;"><?= Helpers::e($p['title']) ?></div>
          <div class="hd-slot" data-slot="footer_strip" data-surface="slate" style="flex:1;min-width:0;min-height:22px;container-type:inline-size;"></div>
        </div>
      </footer>

    <?php elseif ($layoutId === 'portrait_briefing'): ?>
      <header class="layout-zone zone-header-pair">
        <div class="hd-slot" data-slot="header_left" data-surface="slate"></div>
        <div class="hd-slot" data-slot="header_right" data-surface="slate"></div>
      </header>
      <section class="layout-zone zone-portrait-stage">
        <div class="hd-slot" data-slot="main_stage" data-surface="slate"></div>
      </section>
      <aside class="layout-zone zone-portrait-lower">
        <div class="hd-slot" data-slot="lower_rail" data-surface="paper"></div>
      </aside>
      <footer class="layout-zone zone-footer">
        <div class="bleed-word"><?= Helpers::e($p['title']) ?></div>
        <div class="hd-slot" data-slot="footer_strip" data-surface="slate"></div>
      </footer>

    <?php elseif ($layoutId === 'portrait_split'): ?>
      <header class="layout-zone zone-banner">
        <div class="hd-slot" data-slot="top_bar" data-surface="slate"></div>
      </header>
      <section class="layout-zone zone-portrait-stage">
        <div class="hd-slot" data-slot="main_stage" data-surface="slate"></div>
      </section>
      <aside class="layout-zone zone-portrait-lower is-pair">
        <div class="hd-slot" data-slot="lower_left" data-surface="paper"></div>
        <div class="hd-slot" data-slot="lower_right" data-surface="dark-slate"></div>
      </aside>
      <footer class="layout-zone zone-footer">
        <div class="bleed-word"><?= Helpers::e($p['title']) ?></div>
        <div class="hd-slot" data-slot="footer_strip" data-surface="slate"></div>
      </footer>

    <?php elseif ($layoutId === 'portrait_showcase'): ?>
      <section class="layout-zone zone-stage zone-portrait-stage">
        <div class="hd-slot" data-slot="stage_main" data-surface="slate"></div>
      </section>
      <aside class="layout-zone zone-portrait-lower is-pair">
        <div class="hd-slot" data-slot="lower_left" data-surface="paper"></div>
        <div class="hd-slot" data-slot="lower_right" data-surface="dark-slate"></div>
      </aside>
      <footer class="layout-zone zone-footer">
        <div class="bleed-word"><?= Helpers::e($p['title']) ?></div>
        <div class="hd-slot" data-slot="footer_strip" data-surface="slate"></div>
      </footer>
    <?php endif; ?>
  </div>

  <script src="<?= Helpers::e(Helpers::asset('/assets/display-core.js')) ?>"></script>
  <script src="<?= Helpers::e(Helpers::asset('/assets/widgets.js')) ?>"></script>
  <script>
    (function () {
      const initial = <?= $initialJson ?>;
      const isGlass = initial.page.theme === 'daylight-glass';
      MyVyuDisplay.applyAppearance(initial.appearance);
      MyVyuWidgets.mount(initial);
      MyVyuDisplay.startSkyCanvas('ambient-sky-canvas', () => MyVyuWidgets.state?.page?.mood || 'clear', isGlass);
      MyVyuDisplay.startAutoRefresh(initial.page.token, initial.page.refresh_seconds, (fresh) => {
        if (fresh.appearance) MyVyuDisplay.applyAppearance(fresh.appearance);
        MyVyuWidgets.update(fresh);
      });
    })();
  </script>
</body>
</html>
