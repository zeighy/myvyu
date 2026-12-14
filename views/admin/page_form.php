<?php
declare(strict_types=1);

use MyVyu\AppearanceRegistry;
use MyVyu\Helpers;
use MyVyu\LayoutRegistry;
use MyVyu\WidgetRegistry;

$action = $isEdit ? ('/pages/' . (int)$page['id'] . '/update') : '/pages/create';
$allLayouts = LayoutRegistry::all();
$globalApp = $globalAppearance ?? AppearanceRegistry::get();
$presetsList = $presets ?? AppearanceRegistry::presets();
$colorFieldsList = $colorFields ?? AppearanceRegistry::colorFields();
$bgEffectsList = $bgEffects ?? AppearanceRegistry::backgroundEffects();
$bgBlursList = $bgBlurs ?? AppearanceRegistry::backgroundBlurs();

$ov = is_array($page['config']['appearance_override'] ?? null) ? $page['config']['appearance_override'] : [];
$ovColorsOn = !empty($ov['override_colors']);
$ovPreset = (string)($ov['preset'] ?? ($globalApp['preset'] ?? 'huddashi_default'));
$ovColors = (!empty($ov['colors']) && is_array($ov['colors']))
    ? array_merge($globalApp['colors'], $ov['colors'])
    : $globalApp['colors'];
$ovBgEffect = (string)($ov['bg_effect'] ?? 'inherit');
$ovCustomBgUrl = (string)($ov['custom_bg_url'] ?? '');
$ovBgBlur = (string)($ov['bg_blur'] ?? 'inherit');
$hasAnyOverride = $ovColorsOn || $ovBgEffect !== 'inherit' || $ovBgBlur !== 'inherit';

$globalEffectLabel = $bgEffectsList[$globalApp['motion']['bg_effect'] ?? 'motes']['label'] ?? 'Default';
$globalBlurLabel = $bgBlursList[$globalApp['motion']['bg_blur'] ?? 'off'] ?? 'Off';
$globalPresetName = ($globalApp['preset'] ?? '') === 'custom'
    ? 'Custom Palette'
    : ($presetsList[$globalApp['preset'] ?? 'huddashi_default']['name'] ?? 'Huddashi Default');
$presetsJson = Helpers::jsonForHtml($presetsList);
$safeExistingSlots = [];
foreach (($page['slots'] ?? []) as $slotKey => $slotVal) {
    $safeExistingSlots[$slotKey] = [
        'widget_id' => (int)($slotVal['widget_id'] ?? 0),
        'slot_config' => is_array($slotVal['slot_config'] ?? null) ? $slotVal['slot_config'] : [],
    ];
}
// Playlists this page belongs to whose other pages use a different orientation
$curOrient = LayoutRegistry::orientation((string)($page['layout_id'] ?? 'fusion_briefing'));
$mixedRotations = $curOrient === 'any' ? [] : array_values(array_map(
    static fn(array $rc): string => $rc['name'],
    array_filter($rotationContext ?? [], static fn(array $rc): bool => (bool)array_diff($rc['others'], [$curOrient]))
));

$builderJson = Helpers::jsonForHtml([
    'layouts' => $allLayouts,
    'widgets' => array_map(static fn(array $w): array => [
        'id' => (int)$w['id'],
        'type' => (string)$w['type'],
        'name' => (string)$w['name'],
    ], $allWidgets),
    'widgetMeta' => WidgetRegistry::all(),
    'existingSlots' => $safeExistingSlots,
    'rotationContext' => $rotationContext ?? [],
]);
?>

<div class="sec-head">
  <div>
    <div class="sec-kicker"><?= $isEdit ? 'EDIT PAGE LAYOUT & WIDGET SLOTS' : 'COMPOSE NEW AMBIENT SCREEN' ?></div>
    <h1 class="sec-title"><?= Helpers::e($isEdit ? $page['title'] : 'New Display Page') ?></h1>
  </div>
  <div class="sec-actions">
    <a class="btn" href="/">Back to Pages</a>
  </div>
</div>

<form method="post" action="<?= Helpers::e($action) ?>">
  <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
  <input type="hidden" name="layout_id" id="input-layout-id" value="<?= Helpers::e((string)($page['layout_id'] ?? 'fusion_briefing')) ?>" />

  <!-- STEP 1: VISUAL LAYOUT PICKER -->
  <div class="form-card">
    <div class="sec-kicker" style="margin-bottom:12px;">01 · CHOOSE HUDDASHI ARCHITECTURAL LAYOUT</div>
    <?php foreach (['any' => 'One widget across the whole screen', 'landscape' => '16:9 — wide wall displays & TVs', 'portrait' => '9:16 — vertically mounted displays (set the screen to portrait in the device or kiosk settings)'] as $orientKey => $orientHeading): ?>
    <div class="layout-orient-head">
      <span class="badge <?= ['portrait' => 'badge-violet', 'any' => 'badge-muted'][$orientKey] ?? 'badge-cyan' ?>"><?= Helpers::e(LayoutRegistry::orientationLabel($orientKey)) ?></span>
      <span><?= Helpers::e($orientHeading) ?></span>
    </div>
    <div class="layout-picker-grid">
      <?php foreach ($allLayouts as $lid => $lay): ?>
        <?php if (($lay['orientation'] ?? 'landscape') !== $orientKey) continue; ?>
        <div class="layout-pick-card <?= ($page['layout_id'] ?? '') === $lid ? 'active' : '' ?>" data-pick-layout="<?= Helpers::e($lid) ?>">
          <div class="mini-wireframe wf-<?= Helpers::e($lid) ?>" aria-hidden="true">
            <?php if ($lid === 'full_page'): ?>
              <div class="wf-s"></div>
            <?php elseif ($lid === 'fusion_briefing'): ?>
              <div style="display:grid;grid-template-rows:14px 1fr;gap:3px;">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:3px;"><div class="wf-s"></div><div class="wf-d"></div></div>
                <div class="wf-s"></div>
              </div>
              <div class="wf-p"></div>
            <?php elseif ($lid === 'fusion_briefing_left'): ?>
              <div class="wf-p"></div>
              <div style="display:grid;grid-template-rows:14px 1fr;gap:3px;">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:3px;"><div class="wf-s"></div><div class="wf-d"></div></div>
                <div class="wf-s"></div>
              </div>
            <?php elseif ($lid === 'fusion_split'): ?>
              <div style="display:grid;grid-template-rows:14px 1fr;gap:3px;">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:3px;"><div class="wf-s"></div><div class="wf-d"></div></div>
                <div class="wf-s"></div>
              </div>
              <div style="display:grid;grid-template-rows:1fr 1fr;gap:3px;"><div class="wf-p"></div><div class="wf-d"></div></div>
            <?php elseif ($lid === 'fusion_split_left'): ?>
              <div style="display:grid;grid-template-rows:1fr 1fr;gap:3px;"><div class="wf-p"></div><div class="wf-d"></div></div>
              <div style="display:grid;grid-template-rows:14px 1fr;gap:3px;">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:3px;"><div class="wf-s"></div><div class="wf-d"></div></div>
                <div class="wf-s"></div>
              </div>
            <?php elseif ($lid === 'hud_showcase'): ?>
              <div class="wf-d"></div>
              <div style="display:grid;grid-template-rows:0.8fr 1.2fr;gap:3px;"><div class="wf-p"></div><div class="wf-s"></div></div>
            <?php elseif ($lid === 'hud_showcase_left'): ?>
              <div style="display:grid;grid-template-rows:0.8fr 1.2fr;gap:3px;"><div class="wf-p"></div><div class="wf-s"></div></div>
              <div class="wf-d"></div>
            <?php elseif ($lid === 'dual_horizon'): ?>
              <div class="wf-d"></div>
              <div style="display:grid;grid-template-columns:1fr 1fr;gap:3px;"><div class="wf-s"></div><div class="wf-p"></div></div>
            <?php elseif ($lid === 'tri_column'): ?>
              <div class="wf-d"></div>
              <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:3px;"><div class="wf-s"></div><div class="wf-s"></div><div class="wf-p"></div></div>
            <?php elseif ($lid === 'portrait_briefing'): ?>
              <div style="display:grid;grid-template-columns:1fr 1fr;gap:3px;"><div class="wf-s"></div><div class="wf-d"></div></div>
              <div class="wf-s"></div>
              <div class="wf-p"></div>
              <div class="wf-f"></div>
            <?php elseif ($lid === 'portrait_split'): ?>
              <div class="wf-d"></div>
              <div class="wf-s"></div>
              <div style="display:grid;grid-template-columns:1fr 1fr;gap:3px;"><div class="wf-p"></div><div class="wf-d"></div></div>
              <div class="wf-f"></div>
            <?php elseif ($lid === 'portrait_showcase'): ?>
              <div class="wf-d"></div>
              <div style="display:grid;grid-template-columns:1fr 1fr;gap:3px;"><div class="wf-p"></div><div class="wf-s"></div></div>
              <div class="wf-f"></div>
            <?php endif; ?>
          </div>
          <div>
            <div style="font-size:9px;font-weight:700;letter-spacing:0.12em;color:#2098B7;"><?= Helpers::e($lay['code']) ?> · <?= count($lay['slots']) ?> <?= count($lay['slots']) === 1 ? 'SLOT' : 'SLOTS' ?></div>
            <div style="font-size:12px;font-weight:700;margin-top:2px;"><?= Helpers::e($lay['label']) ?></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>

    <div class="orientation-notice" id="page-orientation-notice" role="status" aria-live="polite"<?= $mixedRotations ? '' : ' hidden' ?>>
      <span class="on-icon" aria-hidden="true">!</span>
      <span><strong>Mixed screen orientations.</strong> This page is in <span data-notice-rotations><?= Helpers::e(implode(', ', $mixedRotations)) ?></span>, which also <span data-notice-verb><?= count($mixedRotations) > 1 ? 'have' : 'has' ?></span> pages in the other orientation. Pages that don't match the display's orientation may not render correctly. You can still save it as is.</span>
    </div>

    <div class="form-grid-3">
      <div class="field">
        <label for="p-title">Page Title</label>
        <input id="p-title" type="text" name="title" value="<?= Helpers::e((string)($page['title'] ?? '')) ?>" placeholder="e.g., Living Room Overview" required />
      </div>
      <div class="field">
        <label for="p-sub">Header Subtitle</label>
        <input id="p-sub" type="text" name="subtitle" value="<?= Helpers::e((string)($page['subtitle'] ?? '')) ?>" placeholder="e.g., AMBIENT OVERVIEW" />
      </div>
      <div class="field">
        <label for="p-theme">Substrate Theme</label>
        <select id="p-theme" name="theme">
          <option value="night-slate" <?= ($page['theme'] ?? '') === 'night-slate' ? 'selected' : '' ?>>Night Slate + Matte Paper</option>
          <option value="daylight-glass" <?= ($page['theme'] ?? '') === 'daylight-glass' ? 'selected' : '' ?>>Daylight Glass</option>
        </select>
      </div>
      <div class="field">
        <label for="p-tex">Screen Tactility</label>
        <select id="p-tex" name="texture">
          <option value="subpixel" <?= ($page['texture'] ?? '') === 'subpixel' ? 'selected' : '' ?>>Subpixel Grid</option>
          <option value="scanlines" <?= ($page['texture'] ?? '') === 'scanlines' ? 'selected' : '' ?>>Scanlines</option>
          <option value="clean" <?= ($page['texture'] ?? '') === 'clean' ? 'selected' : '' ?>>Clean</option>
        </select>
      </div>
      <div class="field">
        <label for="p-tz">Timezone</label>
        <select id="p-tz" name="timezone">
          <?php
            $curTz = (string)($page['timezone'] ?? 'America/New_York');
            $tzs = Helpers::commonTimezones();
            if (!in_array($curTz, $tzs, true)) array_unshift($tzs, $curTz);
          ?>
          <?php foreach ($tzs as $tz): ?>
            <option value="<?= Helpers::e($tz) ?>" <?= $curTz === $tz ? 'selected' : '' ?>><?= Helpers::e($tz) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="p-ref">Background Sync (Seconds)</label>
        <input id="p-ref" type="number" name="refresh_seconds" min="30" max="3600" value="<?= (int)($page['refresh_seconds'] ?? 300) ?>" />
      </div>
    </div>
    <label class="check-row" style="margin-top:8px;">
      <input type="checkbox" name="enabled" value="1" <?= !empty($page['enabled']) ? 'checked' : '' ?> /> Page Enabled on Display Port
    </label>
  </div>

  <!-- STEP 2: DYNAMIC SLOT ASSIGNMENT -->
  <div class="form-card">
    <div class="sec-kicker" style="margin-bottom:8px;">02 · SLOT REUSABLE WIDGETS INTO LAYOUT</div>
    <p class="field-hint" style="margin:0 0 14px;">
      Only widgets compatible with each slot's size class appear in that slot's dropdown (adaptive widgets fit most slots; specialized spreads like Full Atmospheric Weather HUD require a Full-Stage slot).
      Need another copy of a widget? <a href="/widgets">Open Widget Library</a>.
    </p>
    <div class="slot-builder-grid" id="slot-builder-grid"></div>
  </div>

  <!-- STEP 3: OPTIONAL PER-PAGE APPEARANCE & BACKGROUND OVERRIDE -->
  <div class="form-card" style="margin-top:18px;">
    <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px;flex-wrap:wrap;margin-bottom:10px;">
      <div>
        <div class="sec-kicker">03 · PAGE APPEARANCE &amp; BACKGROUND OVERRIDE (OPTIONAL)</div>
        <p class="field-hint" style="margin:3px 0 0;">
          By default this page inherits Global Settings (<strong><?= Helpers::e($globalPresetName) ?></strong>). Override theme colors, ambient background / custom iframe URL, or frosted blur just for this page below.
        </p>
      </div>
      <div style="display:flex;align-items:center;gap:8px;">
        <span class="badge" id="pg-ov-badge" style="font-size:10px;letter-spacing:0.1em;text-transform:uppercase;">
          <?= $hasAnyOverride ? 'PAGE OVERRIDE ACTIVE' : 'INHERITING GLOBAL' ?>
        </span>
        <button type="button" class="btn btn-sm" id="pg-ov-reset-btn">Inherit All Global</button>
      </div>
    </div>

    <input type="hidden" name="page_appearance_preset" id="pg-appearance-preset" value="<?= Helpers::e($ovPreset) ?>" />

    <!-- Background Effect & Frosted Blur Overrides -->
    <div class="form-grid" style="margin-bottom:14px;">
      <div class="field">
        <label for="pg-bg-effect">Background Effect Override</label>
        <select id="pg-bg-effect" name="page_bg_effect">
          <option value="inherit" <?= $ovBgEffect === 'inherit' ? 'selected' : '' ?>>Inherit Global Setting (<?= Helpers::e($globalEffectLabel) ?>)</option>
          <?php foreach ($bgEffectsList as $eid => $emeta): ?>
            <option value="<?= Helpers::e($eid) ?>" <?= $ovBgEffect === $eid ? 'selected' : '' ?>><?= Helpers::e($emeta['label']) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="field-hint" id="pg-bg-effect-desc">
          <?= $ovBgEffect === 'inherit' ? 'Follows whatever background effect is configured in Global Settings.' : Helpers::e($bgEffectsList[$ovBgEffect]['desc'] ?? '') ?>
        </span>
      </div>

      <div class="field">
        <label for="pg-bg-blur">Frosted Background Blur Override</label>
        <select id="pg-bg-blur" name="page_bg_blur">
          <option value="inherit" <?= $ovBgBlur === 'inherit' ? 'selected' : '' ?>>Inherit Global Setting (<?= Helpers::e($globalBlurLabel) ?>)</option>
          <?php foreach ($bgBlursList as $bid => $blabel): ?>
            <option value="<?= Helpers::e($bid) ?>" <?= $ovBgBlur === $bid ? 'selected' : '' ?>><?= Helpers::e($blabel) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="field-hint">Sits over this page's background animation or custom iframe, beneath Weather Atmosphere and widgets.</span>
      </div>

      <div class="field" id="pg-custom-bg-wrap" style="grid-column:1 / -1; <?= $ovBgEffect === 'custom_url' ? '' : 'display:none;' ?> padding:14px; background:#f8fafb; border:1px solid rgba(32,39,44,0.16); border-left:3px solid #C7C03F;">
        <label for="pg-custom-bg-url">Custom Background Webpage URL (Iframe)</label>
        <input id="pg-custom-bg-url" type="url" name="page_custom_bg_url" value="<?= Helpers::e($ovCustomBgUrl) ?>" placeholder="https://example.com/ambient-scene" />
        <div style="margin-top:8px; padding:9px 11px; background:rgba(199, 192, 63, 0.14); border-left:3px solid #AD8830; font-size:11px; line-height:1.45; color:#4b3f16;">
          <strong>Iframe Compatibility Notice:</strong> The target site or service <strong>must allow being embedded inside an iframe</strong> on another site (sites with <code>X-Frame-Options: DENY/SAMEORIGIN</code> or strict <code>CSP frame-ancestors</code> will be blocked by the browser).
        </div>
      </div>
    </div>

    <!-- Optional Theme Colors Override -->
    <label class="motion-toggle-card" style="margin-bottom:14px;">
      <input type="checkbox" name="page_override_colors" value="1" id="pg-ov-colors-chk" <?= $ovColorsOn ? 'checked' : '' ?> />
      <div>
        <div class="motion-toggle-title">Override Global Theme Colors for This Page</div>
        <div class="motion-toggle-desc">Unchecked: inherits the global color palette (<?= Helpers::e($globalPresetName) ?>). Checked: pick a dedicated preset or custom color mix for this page only.</div>
      </div>
    </label>

    <div id="pg-colors-studio" style="<?= $ovColorsOn ? '' : 'display:none;' ?>">
      <div class="theme-studio-preview" id="pg-theme-preview"
        style="--pv-lit:<?= Helpers::e($ovColors['bg_lit']) ?>;--pv-mid:<?= Helpers::e($ovColors['bg_mid']) ?>;--pv-deep:<?= Helpers::e($ovColors['bg_deep']) ?>;--pv-paper:<?= Helpers::e($ovColors['paper_bg']) ?>;--pv-pri:<?= Helpers::e($ovColors['primary']) ?>;--pv-sec:<?= Helpers::e($ovColors['secondary']) ?>;--pv-ter:<?= Helpers::e($ovColors['tertiary']) ?>;--pv-alt:<?= Helpers::e($ovColors['alert']) ?>;">
        <div class="pv-hairline"></div>
        <div class="pv-wash"></div>
        <div class="pv-sheen"></div>
        <div class="pv-left">
          <div class="pv-kicker">PAGE THEME OVERRIDE PREVIEW</div>
          <div class="pv-clock-row">
            <span class="pv-time">18:30</span>
            <span style="font-size:10px;font-weight:700;letter-spacing:0.12em;opacity:0.86;"><i class="pv-dot"></i>CUSTOM SCREEN</span>
          </div>
          <div class="pv-chips">
            <span class="pv-chip pri">SIGNAL</span>
            <span class="pv-chip">SECONDARY</span>
            <span class="pv-chip ter">NIGHT</span>
            <span class="pv-chip alt">ALERT</span>
          </div>
          <div class="pv-bar"><i></i></div>
        </div>
        <div class="pv-right">
          <div class="pv-paper-head"><span>MATTE PAPER</span><span style="font-size:9px;opacity:0.6;">PAGE ONLY</span></div>
          <div class="pv-paper-row is-pri">Primary Signal Highlight</div>
          <div class="pv-paper-row">Secondary Accent Border</div>
          <div class="pv-paper-row is-alt">Urgent Alert Notice</div>
        </div>
      </div>

      <div class="preset-grid" id="pg-preset-grid">
        <?php foreach ($presetsList as $pid => $pr): ?>
          <?php $pc = $pr['colors']; ?>
          <button type="button" class="preset-card <?= $ovPreset === $pid ? 'active' : '' ?>" data-pg-preset="<?= Helpers::e($pid) ?>">
            <div class="preset-swatches">
              <span style="background:<?= Helpers::e($pc['bg_lit']) ?>;"></span>
              <span style="background:<?= Helpers::e($pc['bg_deep']) ?>;"></span>
              <span style="background:<?= Helpers::e($pc['primary']) ?>;"></span>
              <span style="background:<?= Helpers::e($pc['secondary']) ?>;"></span>
              <span style="background:<?= Helpers::e($pc['paper_bg']) ?>;"></span>
            </div>
            <div class="preset-cat"><?= Helpers::e($pr['category']) ?></div>
            <div class="preset-name"><?= Helpers::e($pr['name']) ?></div>
            <div class="preset-tag"><?= Helpers::e($pr['tagline']) ?></div>
          </button>
        <?php endforeach; ?>

        <button type="button" class="preset-card <?= $ovPreset === 'custom' ? 'active' : '' ?>" data-pg-preset="custom">
          <div class="preset-swatches" id="pg-custom-swatches">
            <span style="background:<?= Helpers::e($ovColors['bg_lit']) ?>;"></span>
            <span style="background:<?= Helpers::e($ovColors['bg_deep']) ?>;"></span>
            <span style="background:<?= Helpers::e($ovColors['primary']) ?>;"></span>
            <span style="background:<?= Helpers::e($ovColors['secondary']) ?>;"></span>
            <span style="background:<?= Helpers::e($ovColors['paper_bg']) ?>;"></span>
          </div>
          <div class="preset-cat">PAGE DEFINED</div>
          <div class="preset-name">Custom Palette</div>
          <div class="preset-tag">Pick individual wall &amp; accent hex colors below.</div>
        </button>
      </div>

      <div class="color-custom-grid">
        <?php foreach ($colorFieldsList as $ck => $cmeta): ?>
          <?php $cval = (string)($ovColors[$ck] ?? '#2098B7'); ?>
          <div class="color-field">
            <label for="pg-col-<?= Helpers::e($ck) ?>"><?= Helpers::e($cmeta['group']) ?> · <?= Helpers::e($cmeta['label']) ?></label>
            <div class="color-input-pair">
              <input type="color" id="pg-col-<?= Helpers::e($ck) ?>" value="<?= Helpers::e($cval) ?>" data-pg-picker="<?= Helpers::e($ck) ?>" />
              <input type="text" name="page_appearance_colors[<?= Helpers::e($ck) ?>]" value="<?= Helpers::e($cval) ?>" data-pg-hex="<?= Helpers::e($ck) ?>" maxlength="7" spellcheck="false" />
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div style="display:flex; gap:10px;">
    <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Save Page Layout' : 'Create Display Page' ?></button>
    <a class="btn" href="/">Cancel</a>
  </div>
</form>

<script type="application/json" id="myvyu-layout-builder-data"><?= $builderJson ?></script>
<script>
(function () {
  const PRESETS = <?= $presetsJson ?>;
  const EFFECT_DESCS = <?= Helpers::jsonForHtml(array_map(static fn($e) => $e['desc'], $bgEffectsList)) ?>;

  const chkColors = document.getElementById('pg-ov-colors-chk');
  const studio = document.getElementById('pg-colors-studio');
  const presetInput = document.getElementById('pg-appearance-preset');
  const preview = document.getElementById('pg-theme-preview');
  const customSwatches = document.getElementById('pg-custom-swatches');
  const cards = Array.from(document.querySelectorAll('[data-pg-preset]'));
  const bgSel = document.getElementById('pg-bg-effect');
  const blurSel = document.getElementById('pg-bg-blur');
  const bgDesc = document.getElementById('pg-bg-effect-desc');
  const customBgWrap = document.getElementById('pg-custom-bg-wrap');
  const badge = document.getElementById('pg-ov-badge');
  const resetBtn = document.getElementById('pg-ov-reset-btn');

  const varMap = {
    bg_lit: '--pv-lit', bg_mid: '--pv-mid', bg_deep: '--pv-deep', paper_bg: '--pv-paper',
    primary: '--pv-pri', secondary: '--pv-sec', tertiary: '--pv-ter', alert: '--pv-alt',
  };

  function syncUi() {
    const colorsOn = Boolean(chkColors?.checked);
    if (studio) studio.style.display = colorsOn ? '' : 'none';
    const eff = bgSel?.value || 'inherit';
    const blur = blurSel?.value || 'inherit';
    if (customBgWrap) customBgWrap.style.display = eff === 'custom_url' ? '' : 'none';
    if (bgDesc) {
      bgDesc.textContent = eff === 'inherit'
        ? 'Follows whatever background effect is configured in Global Settings.'
        : (EFFECT_DESCS[eff] || '');
    }
    if (badge) {
      const active = colorsOn || eff !== 'inherit' || blur !== 'inherit';
      badge.textContent = active ? 'PAGE OVERRIDE ACTIVE' : 'INHERITING GLOBAL';
    }
    const cols = {};
    Object.keys(varMap).forEach((k) => {
      const hex = document.querySelector(`[data-pg-hex="${k}"]`);
      if (hex && /^#[0-9a-fA-F]{6}$/.test(hex.value.trim())) {
        cols[k] = hex.value.trim();
        if (preview) preview.style.setProperty(varMap[k], cols[k]);
      }
    });
    if (customSwatches) {
      const spans = customSwatches.querySelectorAll('span');
      ['bg_lit', 'bg_deep', 'primary', 'secondary', 'paper_bg'].forEach((k, i) => {
        if (spans[i] && cols[k]) spans[i].style.background = cols[k];
      });
    }
  }

  function selectPreset(id) {
    if (presetInput) presetInput.value = id;
    cards.forEach((c) => c.classList.toggle('active', c.getAttribute('data-pg-preset') === id));
    if (id !== 'custom' && PRESETS[id]) {
      Object.entries(PRESETS[id].colors).forEach(([k, val]) => {
        const p = document.querySelector(`[data-pg-picker="${k}"]`);
        const h = document.querySelector(`[data-pg-hex="${k}"]`);
        if (p) p.value = val;
        if (h) h.value = val.toUpperCase();
      });
    }
    syncUi();
  }

  cards.forEach((c) => c.addEventListener('click', () => selectPreset(c.getAttribute('data-pg-preset') || 'huddashi_default')));
  document.querySelectorAll('[data-pg-picker]').forEach((p) => {
    const k = p.getAttribute('data-pg-picker');
    const h = document.querySelector(`[data-pg-hex="${k}"]`);
    p.addEventListener('input', () => { if (h) h.value = p.value.toUpperCase(); selectPreset('custom'); });
  });
  document.querySelectorAll('[data-pg-hex]').forEach((h) => {
    const k = h.getAttribute('data-pg-hex');
    const p = document.querySelector(`[data-pg-picker="${k}"]`);
    h.addEventListener('input', () => {
      const v = h.value.trim();
      if (/^#[0-9a-fA-F]{6}$/.test(v)) { if (p) p.value = v; selectPreset('custom'); }
    });
  });

  if (chkColors) chkColors.addEventListener('change', syncUi);
  if (bgSel) bgSel.addEventListener('change', syncUi);
  if (blurSel) blurSel.addEventListener('change', syncUi);
  if (resetBtn) {
    resetBtn.addEventListener('click', () => {
      if (chkColors) chkColors.checked = false;
      if (bgSel) bgSel.value = 'inherit';
      if (blurSel) blurSel.value = 'inherit';
      const urlIn = document.getElementById('pg-custom-bg-url');
      if (urlIn) urlIn.value = '';
      syncUi();
    });
  }

  syncUi();
})();
</script>
