<?php
declare(strict_types=1);

use MyVyu\AppearanceRegistry;
use MyVyu\Helpers;

$app = $appearance ?? AppearanceRegistry::get();
$curPreset = (string)($app['preset'] ?? 'huddashi_default');
$curColors = $app['colors'] ?? AppearanceRegistry::defaults()['colors'];
$curMotion = $app['motion'] ?? AppearanceRegistry::defaults()['motion'];
$presetsList = $presets ?? AppearanceRegistry::presets();
$colorFieldsList = $colorFields ?? AppearanceRegistry::colorFields();
$bgEffectsList = $bgEffects ?? AppearanceRegistry::backgroundEffects();
$bgBlursList = $bgBlurs ?? AppearanceRegistry::backgroundBlurs();
$motionSpeedsList = $motionSpeeds ?? AppearanceRegistry::motionSpeeds();
$weatherOverridesList = $weatherOverrides ?? AppearanceRegistry::weatherOverrides();
$presetsJson = Helpers::jsonForHtml($presetsList);
?>

<div class="sec-head">
  <div>
    <div class="sec-kicker">GLOBAL APPEARANCE, MOTION &amp; SYSTEM CONTROL</div>
    <h1 class="sec-title">System Settings</h1>
  </div>
  <form method="post" action="/settings/reset-appearance" onsubmit="return confirm('Restore Huddashi Default theme colors and ambient animations?');">
    <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
    <button type="submit" class="btn btn-secondary">Reset Theme &amp; Motion to Default</button>
  </form>
</div>

<form method="post" action="/settings/save" id="settings-form">
  <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
  <input type="hidden" name="appearance_preset" id="appearance-preset-input" value="<?= Helpers::e($curPreset) ?>" />

  <!-- 1. GLOBAL THEME PALETTE & PRESETS -->
  <div class="form-card" style="margin-bottom:22px;">
    <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px;flex-wrap:wrap;margin-bottom:12px;">
      <div>
        <div class="sec-kicker">GLOBAL DISPLAY THEME &amp; KEY COLORS</div>
        <div class="field-hint" style="margin-top:3px;">Applies globally to all display pages and rotations without altering widget layouts. Pick a preset or switch to Custom to tune any color individually.</div>
      </div>
      <span class="badge" id="preset-status-badge" style="font-size:10px;letter-spacing:0.1em;text-transform:uppercase;">
        <?= $curPreset === 'custom' ? 'CUSTOM PALETTE' : Helpers::e(strtoupper($presetsList[$curPreset]['name'] ?? 'HUDDASHI DEFAULT')) ?>
      </span>
    </div>

    <!-- Live Miniature Display Wall Preview -->
    <div class="theme-studio-preview" id="theme-preview"
      style="--pv-lit:<?= Helpers::e($curColors['bg_lit']) ?>;--pv-mid:<?= Helpers::e($curColors['bg_mid']) ?>;--pv-deep:<?= Helpers::e($curColors['bg_deep']) ?>;--pv-paper:<?= Helpers::e($curColors['paper_bg']) ?>;--pv-pri:<?= Helpers::e($curColors['primary']) ?>;--pv-sec:<?= Helpers::e($curColors['secondary']) ?>;--pv-ter:<?= Helpers::e($curColors['tertiary']) ?>;--pv-alt:<?= Helpers::e($curColors['alert']) ?>;">
      <div class="pv-hairline" id="pv-hairline"></div>
      <div class="pv-wash" id="pv-wash"></div>
      <div class="pv-sheen" id="pv-sheen"></div>
      <div class="pv-left">
        <div class="pv-kicker">AMBIENT WALL LIVE PREVIEW</div>
        <div class="pv-clock-row">
          <span class="pv-time">17:15</span>
          <span style="font-size:10px;font-weight:700;letter-spacing:0.12em;opacity:0.86;"><i class="pv-dot" id="pv-dot"></i>LIVE DISPLAY</span>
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
        <div class="pv-paper-head">
          <span>MATTE PAPER</span>
          <span style="font-size:9px;opacity:0.6;">3 ACTIVE</span>
        </div>
        <div class="pv-paper-row is-pri">Primary Signal Highlight</div>
        <div class="pv-paper-row">Secondary Accent Border</div>
        <div class="pv-paper-row is-alt">Urgent Alert Notice</div>
      </div>
      <span class="pv-effect-tag" id="pv-effect-tag"><?= Helpers::e(strtoupper((string)($curMotion['bg_effect'] ?? 'motes'))) ?> · <?= Helpers::e(strtoupper((string)($curMotion['motion_speed'] ?? 'calm'))) ?></span>
    </div>

    <!-- Preset Swatch Cards -->
    <div class="preset-grid" id="preset-grid">
      <?php foreach ($presetsList as $pid => $p): ?>
        <?php $pc = $p['colors']; ?>
        <button type="button" class="preset-card <?= $curPreset === $pid ? 'active' : '' ?>" data-preset-id="<?= Helpers::e($pid) ?>">
          <div class="preset-swatches">
            <span style="background:<?= Helpers::e($pc['bg_lit']) ?>;"></span>
            <span style="background:<?= Helpers::e($pc['bg_deep']) ?>;"></span>
            <span style="background:<?= Helpers::e($pc['primary']) ?>;"></span>
            <span style="background:<?= Helpers::e($pc['secondary']) ?>;"></span>
            <span style="background:<?= Helpers::e($pc['paper_bg']) ?>;"></span>
          </div>
          <div class="preset-cat"><?= Helpers::e($p['category']) ?></div>
          <div class="preset-name"><?= Helpers::e($p['name']) ?></div>
          <div class="preset-tag"><?= Helpers::e($p['tagline']) ?></div>
        </button>
      <?php endforeach; ?>

      <button type="button" class="preset-card <?= $curPreset === 'custom' ? 'active' : '' ?>" data-preset-id="custom">
        <div class="preset-swatches" id="custom-card-swatches">
          <span style="background:<?= Helpers::e($curColors['bg_lit']) ?>;"></span>
          <span style="background:<?= Helpers::e($curColors['bg_deep']) ?>;"></span>
          <span style="background:<?= Helpers::e($curColors['primary']) ?>;"></span>
          <span style="background:<?= Helpers::e($curColors['secondary']) ?>;"></span>
          <span style="background:<?= Helpers::e($curColors['paper_bg']) ?>;"></span>
        </div>
        <div class="preset-cat">USER DEFINED</div>
        <div class="preset-name">Custom Palette</div>
        <div class="preset-tag">Fine-tune each wall surface &amp; accent color individually below.</div>
      </button>
    </div>

    <!-- Individual Color Pickers (Always accessible; editing switches to Custom automatically) -->
    <div class="sec-kicker" style="margin-bottom:8px;">KEY COLOR TOKENS <span style="font-weight:500;opacity:0.75;">(EDITING ANY COLOR SWITCHES TO CUSTOM)</span></div>
    <div class="color-custom-grid" id="color-custom-grid">
      <?php foreach ($colorFieldsList as $key => $meta): ?>
        <?php $val = (string)($curColors[$key] ?? '#2098B7'); ?>
        <div class="color-field">
          <label for="col-<?= Helpers::e($key) ?>"><?= Helpers::e($meta['group']) ?> · <?= Helpers::e($meta['label']) ?></label>
          <div class="color-input-pair">
            <input type="color" id="col-<?= Helpers::e($key) ?>" value="<?= Helpers::e($val) ?>" data-color-picker="<?= Helpers::e($key) ?>" />
            <input type="text" name="appearance_colors[<?= Helpers::e($key) ?>]" value="<?= Helpers::e($val) ?>" data-color-hex="<?= Helpers::e($key) ?>" maxlength="7" spellcheck="false" />
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- 2. GLOBAL AMBIENT ANIMATIONS & EFFECTS -->
  <div class="form-card" style="margin-bottom:22px;">
    <div class="sec-kicker" style="margin-bottom:6px;">AMBIENT BACKGROUND EFFECTS &amp; ANIMATION CONTROLS</div>
    <p class="field-hint" style="margin:0 0 14px;">
      Toggle individual ambient motion layers on or off, choose an alternative calm background effect, or reduce motion globally.
    </p>

    <div class="form-grid">
      <div class="field">
        <label for="motion-bg-effect">Ambient Background Canvas Effect</label>
        <select id="motion-bg-effect" name="motion_bg_effect">
          <?php $curEff = (string)($curMotion['bg_effect'] ?? 'motes'); ?>
          <?php foreach ($bgEffectsList as $eid => $emeta): ?>
            <option value="<?= Helpers::e($eid) ?>" <?= $curEff === $eid ? 'selected' : '' ?>><?= Helpers::e($emeta['label']) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="field-hint" id="bg-effect-desc"><?= Helpers::e($bgEffectsList[$curEff]['desc'] ?? '') ?></span>
      </div>

      <div class="field">
        <label for="motion-speed">Global Animation Pace</label>
        <select id="motion-speed" name="motion_speed">
          <?php $curSpd = (string)($curMotion['motion_speed'] ?? 'calm'); ?>
          <?php foreach ($motionSpeedsList as $sid => $slabel): ?>
            <option value="<?= Helpers::e($sid) ?>" <?= $curSpd === $sid ? 'selected' : '' ?>><?= Helpers::e($slabel) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="field-hint">"Still / Reduced Motion" freezes all continuous background movement while keeping crisp data updates.</span>
      </div>

      <div class="field" id="custom-bg-url-wrap" style="grid-column: 1 / -1; <?= $curEff === 'custom_url' ? '' : 'display:none;' ?> padding:14px; background:#f8fafb; border:1px solid rgba(32,39,44,0.16); border-left:3px solid #C7C03F;">
        <label for="motion-custom-bg-url">Custom Background Webpage URL (Iframe)</label>
        <input id="motion-custom-bg-url" type="url" name="motion_custom_bg_url" value="<?= Helpers::e((string)($curMotion['custom_bg_url'] ?? '')) ?>" placeholder="https://example.com/ambient-scene" />
        <div style="margin-top:8px; padding:9px 11px; background:rgba(199, 192, 63, 0.14); border-left:3px solid #AD8830; font-size:11px; line-height:1.45; color:#4b3f16;">
          <strong>Iframe Compatibility Notice:</strong> The site or service you enter <strong>must allow being embedded inside an iframe</strong> on another site. Many mainstream websites send <code>X-Frame-Options: DENY/SAMEORIGIN</code> or strict <code>Content-Security-Policy: frame-ancestors</code> headers and will show a blank or refused frame in the browser. Self-hosted scenes, shaders, or embed-friendly pages work best. The iframe is non-interactive and renders beneath Frosted Background Blur, Weather Atmosphere, and all widgets.
        </div>
      </div>

      <div class="field">
        <label for="motion-bg-blur">Frosted Background Blur</label>
        <select id="motion-bg-blur" name="motion_bg_blur">
          <?php $curBlur = (string)($curMotion['bg_blur'] ?? 'off'); ?>
          <?php foreach ($bgBlursList as $bid => $blabel): ?>
            <option value="<?= Helpers::e($bid) ?>" <?= $curBlur === $bid ? 'selected' : '' ?>><?= Helpers::e($blabel) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="field-hint">Places a theme-tinted frosted glass blur directly over background animations while keeping all widgets razor sharp.</span>
      </div>

      <div class="field">
        <label for="motion-wx-override">Weather-Reactive Sky Condition</label>
        <select id="motion-wx-override" name="weather_override">
          <?php $curWxOv = (string)($curMotion['weather_override'] ?? 'auto'); ?>
          <?php foreach ($weatherOverridesList as $wid => $wlabel): ?>
            <option value="<?= Helpers::e($wid) ?>" <?= $curWxOv === $wid ? 'selected' : '' ?>><?= Helpers::e($wlabel) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="field-hint">Auto adapts live to Clear Sunbeams, Starry Night, Partly Cloudy, Overcast, Fog, Drizzle, Rain, Snowfall, and Thunderstorm — or pin any condition.</span>
      </div>
    </div>

    <div class="motion-toggle-grid">
      <label class="motion-toggle-card">
        <input type="checkbox" name="enable_light_wash" value="1" id="tog-wash" <?= !empty($curMotion['enable_light_wash']) ? 'checked' : '' ?> />
        <div>
          <div class="motion-toggle-title">Ambient Light Wash Drift</div>
          <div class="motion-toggle-desc">Soft slow-drifting radial light gradients behind the slate wall.</div>
        </div>
      </label>

      <label class="motion-toggle-card">
        <input type="checkbox" name="enable_sheen" value="1" id="tog-sheen" <?= !empty($curMotion['enable_sheen']) ? 'checked' : '' ?> />
        <div>
          <div class="motion-toggle-title">Diagonal Slate Sheen</div>
          <div class="motion-toggle-desc">Periodic subtle architectural glass light sweep across the backdrop.</div>
        </div>
      </label>

      <label class="motion-toggle-card">
        <input type="checkbox" name="enable_second_hairline" value="1" id="tog-hairline" <?= !empty($curMotion['enable_second_hairline']) ? 'checked' : '' ?> />
        <div>
          <div class="motion-toggle-title">60-Second Top Hairline</div>
          <div class="motion-toggle-desc">Luminous 2.5px minute progress rule with leading flare along the top edge.</div>
        </div>
      </label>

      <label class="motion-toggle-card">
        <input type="checkbox" name="enable_weather_reactive" value="1" id="tog-weather" <?= !empty($curMotion['enable_weather_reactive']) ? 'checked' : '' ?> />
        <div>
          <div class="motion-toggle-title">Weather-Reactive Sky Atmosphere</div>
          <div class="motion-toggle-desc">Enables atmospheric sky effects for sun, night stars, clouds, fog, drizzle, rain, snow, and storms.</div>
        </div>
      </label>

      <label class="motion-toggle-card">
        <input type="checkbox" name="enable_pulse_dots" value="1" id="tog-pulse" <?= !empty($curMotion['enable_pulse_dots']) ? 'checked' : '' ?> />
        <div>
          <div class="motion-toggle-title">Breathing Dots &amp; Clock Colons</div>
          <div class="motion-toggle-desc">Gentle pulse on live indicators, blinking clock colons, and Today calendar glow.</div>
        </div>
      </label>

      <label class="motion-toggle-card">
        <input type="checkbox" name="enable_widget_cycle" value="1" id="tog-cycle" <?= !empty($curMotion['enable_widget_cycle']) ? 'checked' : '' ?> />
        <div>
          <div class="motion-toggle-title">Automatic Widget Focus Cycling</div>
          <div class="motion-toggle-desc">Cycles featured News stories, Weather 7-day highlights, and headline tickers automatically.</div>
        </div>
      </label>
    </div>
  </div>

  <!-- 3. DISPLAY ENDPOINT & DEFAULTS -->
  <div class="form-card" style="margin-bottom:18px;">
    <div class="sec-kicker" style="margin-bottom:14px;">DISPLAY ENDPOINT &amp; DEFAULTS</div>
    <div class="form-grid">
      <div class="field">
        <label for="set-base">Custom Display Base URL (Optional)</label>
        <input id="set-base" type="url" name="display_base_url" value="<?= Helpers::e((string)($settings['display_base_url'] ?? '')) ?>" placeholder="http://192.168.1.50:8080" />
        <span class="field-hint">Leave blank to auto-derive from the current host on port <?= Helpers::e((string)(getenv('MYVYU_DISPLAY_PORT') ?: '8080')) ?>.</span>
      </div>

      <div class="field">
        <label for="set-tz">Default Timezone</label>
        <select id="set-tz" name="default_timezone">
          <?php
            $curTz = (string)($settings['default_timezone'] ?? 'America/New_York');
            $tzList = Helpers::commonTimezones();
            if (!in_array($curTz, $tzList, true)) array_unshift($tzList, $curTz);
          ?>
          <?php foreach ($tzList as $tz): ?>
            <option value="<?= Helpers::e($tz) ?>" <?= $curTz === $tz ? 'selected' : '' ?>><?= Helpers::e($tz) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </div>

  <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
    <button type="submit" class="btn btn-primary">Save All Settings</button>
    <span class="field-hint">Active displays automatically pick up theme and motion changes on their next refresh (or immediately on reload).</span>
  </div>
</form>

<div class="form-card" style="margin-top:26px; border-top-color:#97363B;">
  <div class="sec-kicker" style="margin-bottom:8px;">PER-WIDGET CACHE &amp; SECURITY</div>
  <p class="field-hint" style="margin:0 0 14px;">
    Each external widget caches its own parsed payload in SQLite (`widget_cache`) according to its configured TTL so multiple screens and rotations reuse data cleanly without re-fetching.
    <br />Admin Password Auth: <strong><?= !empty($hasPassword) ? 'Enabled via MYVYU_ADMIN_PASSWORD' : 'Open on internal Admin port (set MYVYU_ADMIN_PASSWORD env var to enable login)' ?></strong>.
  </p>
  <form method="post" action="/settings/clear-cache">
    <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
    <button type="submit" class="btn btn-danger">Clear All Widget &amp; HTTP Caches Now</button>
  </form>
</div>

<script>
(function () {
  const PRESETS = <?= $presetsJson ?>;
  const EFFECT_DESCS = <?= Helpers::jsonForHtml(array_map(static fn($e) => $e['desc'], $bgEffectsList)) ?>;

  const presetInput = document.getElementById('appearance-preset-input');
  const statusBadge = document.getElementById('preset-status-badge');
  const preview = document.getElementById('theme-preview');
  const customSwatches = document.getElementById('custom-card-swatches');
  const cards = Array.from(document.querySelectorAll('.preset-card'));

  const varMap = {
    bg_lit: '--pv-lit',
    bg_mid: '--pv-mid',
    bg_deep: '--pv-deep',
    paper_bg: '--pv-paper',
    primary: '--pv-pri',
    secondary: '--pv-sec',
    tertiary: '--pv-ter',
    alert: '--pv-alt',
  };

  function getCurrentColors() {
    const out = {};
    Object.keys(varMap).forEach((k) => {
      const hex = document.querySelector(`[data-color-hex="${k}"]`);
      if (hex) out[k] = hex.value.trim();
    });
    return out;
  }

  function refreshPreview() {
    const c = getCurrentColors();
    Object.entries(varMap).forEach(([k, cssVar]) => {
      if (/^#[0-9a-fA-F]{6}$/.test(c[k] || '')) {
        preview.style.setProperty(cssVar, c[k]);
      }
    });
    if (customSwatches) {
      const spans = customSwatches.querySelectorAll('span');
      const order = ['bg_lit', 'bg_deep', 'primary', 'secondary', 'paper_bg'];
      order.forEach((k, idx) => {
        if (spans[idx] && /^#[0-9a-fA-F]{6}$/.test(c[k] || '')) {
          spans[idx].style.background = c[k];
        }
      });
    }
    const wash = document.getElementById('pv-wash');
    const sheen = document.getElementById('pv-sheen');
    const hair = document.getElementById('pv-hairline');
    const dot = document.getElementById('pv-dot');
    const effTag = document.getElementById('pv-effect-tag');
    const effSel = document.getElementById('motion-bg-effect');
    const spdSel = document.getElementById('motion-speed');

    if (wash) wash.style.display = document.getElementById('tog-wash')?.checked ? '' : 'none';
    if (sheen) sheen.style.display = document.getElementById('tog-sheen')?.checked ? '' : 'none';
    if (hair) hair.style.display = document.getElementById('tog-hairline')?.checked ? '' : 'none';
    if (dot) dot.style.boxShadow = document.getElementById('tog-pulse')?.checked ? '0 0 8px var(--pv-pri)' : 'none';
    if (effTag && effSel && spdSel) {
      effTag.textContent = `${effSel.value.toUpperCase()} · ${spdSel.value.toUpperCase()}`;
    }
    const descEl = document.getElementById('bg-effect-desc');
    if (descEl && effSel && EFFECT_DESCS[effSel.value]) {
      descEl.textContent = EFFECT_DESCS[effSel.value];
    }
    const customWrap = document.getElementById('custom-bg-url-wrap');
    if (customWrap && effSel) {
      customWrap.style.display = effSel.value === 'custom_url' ? '' : 'none';
    }
  }

  function selectPreset(id) {
    presetInput.value = id;
    cards.forEach((c) => c.classList.toggle('active', c.getAttribute('data-preset-id') === id));
    if (id !== 'custom' && PRESETS[id]) {
      const cols = PRESETS[id].colors;
      Object.entries(cols).forEach(([k, val]) => {
        const picker = document.querySelector(`[data-color-picker="${k}"]`);
        const hex = document.querySelector(`[data-color-hex="${k}"]`);
        if (picker) picker.value = val;
        if (hex) hex.value = val.toUpperCase();
      });
      if (statusBadge) statusBadge.textContent = PRESETS[id].name.toUpperCase();
    } else {
      if (statusBadge) statusBadge.textContent = 'CUSTOM PALETTE';
    }
    refreshPreview();
  }

  cards.forEach((card) => {
    card.addEventListener('click', () => {
      selectPreset(card.getAttribute('data-preset-id') || 'huddashi_default');
    });
  });

  document.querySelectorAll('[data-color-picker]').forEach((picker) => {
    const key = picker.getAttribute('data-color-picker');
    const hex = document.querySelector(`[data-color-hex="${key}"]`);
    picker.addEventListener('input', () => {
      if (hex) hex.value = picker.value.toUpperCase();
      selectPreset('custom');
    });
  });

  document.querySelectorAll('[data-color-hex]').forEach((hex) => {
    const key = hex.getAttribute('data-color-hex');
    const picker = document.querySelector(`[data-color-picker="${key}"]`);
    hex.addEventListener('input', () => {
      const v = hex.value.trim();
      if (/^#[0-9a-fA-F]{6}$/.test(v)) {
        if (picker) picker.value = v;
        selectPreset('custom');
      }
    });
  });

  ['motion-bg-effect', 'motion-speed', 'tog-wash', 'tog-sheen', 'tog-hairline', 'tog-pulse'].forEach((id) => {
    const el = document.getElementById(id);
    if (el) el.addEventListener('change', refreshPreview);
  });

  refreshPreview();
})();
</script>
