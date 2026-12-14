<?php
declare(strict_types=1);

use MyVyu\Helpers;
use MyVyu\LayoutRegistry;
use MyVyu\Repositories\RotationRepository;

$action = $isEdit ? ('/rotations/' . (int)$rotation['id'] . '/update') : '/rotations/create';
$slides = $rotation['slides'] ?? [];
if (empty($slides) && !empty($allPages)) {
    $slides = [['page_id' => (int)$allPages[0]['id'], 'duration_seconds' => 0]];
}

// Intended screen orientation of every page, from its layout
$pageOrientation = [];
foreach ($allPages as $p) {
    $pageOrientation[(int)$p['id']] = LayoutRegistry::orientation((string)$p['layout_id']);
}
$slideOrientations = [];
foreach ($slides as $sl) {
    $slideOrientations[] = $pageOrientation[(int)$sl['page_id']] ?? 'landscape';
}
$isMixedOrientation = count(array_unique(array_diff($slideOrientations, ['any']))) > 1;

$pageOptions = static function (int $selectedId) use ($allPages, $pageOrientation): string {
    $html = '';
    foreach ($allPages as $p) {
        $lay = LayoutRegistry::get((string)$p['layout_id']);
        $orient = $pageOrientation[(int)$p['id']];
        $html .= sprintf(
            '<option value="%d" data-orientation="%s"%s>%s</option>',
            (int)$p['id'],
            Helpers::e($orient),
            (int)$p['id'] === $selectedId ? ' selected' : '',
            Helpers::e($p['title'] . '  [' . $lay['code'] . ' · ' . LayoutRegistry::orientationLabel($orient) . ' · ' . $lay['label'] . ']')
        );
    }
    return $html;
};
$orientChip = static function (string $orient): string {
    return sprintf(
        '<span class="badge %s slide-orient" data-slide-orient>%s</span>',
        ['portrait' => 'badge-violet', 'any' => 'badge-muted'][$orient] ?? 'badge-cyan',
        Helpers::e(LayoutRegistry::orientationLabel($orient))
    );
};
?>

<div class="sec-head">
  <div>
    <div class="sec-kicker"><?= $isEdit ? 'EDIT SCREEN ROTATION PLAYLIST' : 'NEW ROTATION PLAYLIST' ?></div>
    <h1 class="sec-title"><?= Helpers::e($isEdit ? $rotation['name'] : 'New Screen Rotation') ?></h1>
  </div>
  <div class="sec-actions">
    <a class="btn" href="/rotations">Back to Rotations</a>
  </div>
</div>

<form method="post" action="<?= Helpers::e($action) ?>">
  <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />

  <div class="form-card">
    <div class="sec-kicker" style="margin-bottom:12px;">01 · PLAYLIST SETTINGS</div>
    <div class="form-grid">
      <div class="field">
        <label>Rotation Name</label>
        <input type="text" name="name" value="<?= Helpers::e((string)($rotation['name'] ?? '')) ?>" placeholder="e.g., Living Room Wall Rotation" required />
      </div>
      <div class="field">
        <label>Default Dwell Interval (Seconds)</label>
        <input type="number" name="interval_seconds" min="5" max="3600" value="<?= (int)($rotation['interval_seconds'] ?? 30) ?>" />
      </div>
      <div class="field">
        <label>Transition Animation (Zero-Overshoot)</label>
        <?php $curTrans = (string)($rotation['transition'] ?? 'crossfade'); ?>
        <select name="transition">
          <option value="crossfade" <?= $curTrans === 'crossfade' ? 'selected' : '' ?>>Damped Crossfade — Smooth opacity dissolve</option>
          <option value="slide" <?= $curTrans === 'slide' ? 'selected' : '' ?>>Architectural Slide — Directional horizontal glide</option>
          <option value="rise" <?= $curTrans === 'rise' ? 'selected' : '' ?>>Editorial Rise &amp; Settle — Vertical lift &amp; settle</option>
          <option value="wipe" <?= $curTrans === 'wipe' ? 'selected' : '' ?>>Linear Architectural Wipe — Crisp curtain sweep</option>
          <option value="zoom" <?= $curTrans === 'zoom' ? 'selected' : '' ?>>Spatial Depth Zoom — Subtle depth scale dissolve</option>
          <option value="cut" <?= $curTrans === 'cut' ? 'selected' : '' ?>>Instant Cut — Immediate zero-motion swap</option>
        </select>
      </div>
      <div class="field">
        <label>Transition Scope</label>
        <?php $curScope = (string)($rotation['transition_scope'] ?? 'page'); ?>
        <select name="transition_scope">
          <option value="page" <?= $curScope === 'page' ? 'selected' : '' ?>>Whole Page — Transition entire layout as one frame</option>
          <option value="widgets" <?= $curScope === 'widgets' ? 'selected' : '' ?>>Individual Widgets — Staggered widget exit &amp; entrance</option>
        </select>
        <div class="field-hint">In Individual Widgets mode, outgoing widgets animate out in sequence while the ambient backdrop stays calm, then the next page's widgets animate in individually.</div>
      </div>
      <div class="field">
        <label>Content Scale</label>
        <?php $curScale = RotationRepository::sanitizeContentScale($rotation['content_scale'] ?? 100); ?>
        <select name="content_scale">
          <?php foreach (RotationRepository::CONTENT_SCALES as $pct => $scaleLabel): ?>
            <option value="<?= (int)$pct ?>" <?= $curScale === (int)$pct ? 'selected' : '' ?>><?= Helpers::e($scaleLabel) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="field-hint">Enlarges the whole page — text, icons, spacing — for small high-resolution screens. Keep the display browser at 100% zoom: each page is laid out on a smaller virtual canvas and scaled up to fill the screen, and widgets show fewer, larger items so nothing overlaps or runs off screen.</div>
      </div>
      <div class="field">
        <label>Text Size</label>
        <?php $curText = RotationRepository::sanitizeTextScale($rotation['text_scale'] ?? 100); ?>
        <select name="text_scale">
          <?php foreach (RotationRepository::TEXT_SCALES as $pct => $textLabel): ?>
            <option value="<?= (int)$pct ?>" <?= $curText === (int)$pct ? 'selected' : '' ?>><?= Helpers::e($textLabel) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="field-hint">Boosts text on top of Content Scale for reading at a glance from across the room. Small labels and body text grow the most; clocks and big temperatures grow a little. Longer lists show fewer rows. Wall panels around 15–17" at 1080p: try Content Scale 150–175% with Text Size 140–150%.</div>
      </div>
    </div>
    <div style="display:flex; gap:20px; margin-top:8px;">
      <label class="check-row"><input type="checkbox" name="show_indicator" value="1" <?= !empty($rotation['show_indicator']) ? 'checked' : '' ?> /> Show Subtle Bottom Progress Hairline</label>
      <label class="check-row"><input type="checkbox" name="enabled" value="1" <?= !empty($rotation['enabled']) ? 'checked' : '' ?> /> Playlist Enabled</label>
    </div>
  </div>

  <div class="form-card">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
      <div class="sec-kicker">02 · PLAYLIST SLIDE SEQUENCE</div>
      <button type="button" class="btn btn-sm btn-emerald" id="btn-add-slide">+ Add Page Slide</button>
    </div>
    <p class="field-hint" style="margin:0 0 10px;">
      Shared widgets across slides read directly from their per-widget SQLite cache — zero redundant API requests during rotation. Set Duration to <code>0</code> to use the playlist default interval.
    </p>

    <div class="orientation-notice" id="rotation-orientation-notice" role="status" aria-live="polite"<?= $isMixedOrientation ? '' : ' hidden' ?>>
      <span class="on-icon" aria-hidden="true">!</span>
      <span><strong>Mixed screen orientations.</strong> This playlist has both landscape and portrait pages. Each page is designed for its own orientation, so pages that don't match the display's orientation may not render correctly. You can still save it as is.</span>
    </div>

    <div id="rotation-slide-rows">
      <?php foreach ($slides as $sl): ?>
        <div class="slide-edit-row">
          <div class="field">
            <label>Display Page</label>
            <select name="slide_page_id[]" data-slide-page>
              <?= $pageOptions((int)$sl['page_id']) ?>
            </select>
          </div>
          <?= $orientChip($pageOrientation[(int)$sl['page_id']] ?? 'landscape') ?>
          <div class="field">
            <label>Dwell (s, 0=Default)</label>
            <input type="number" name="slide_duration[]" min="0" max="3600" value="<?= (int)($sl['duration_seconds'] ?? 0) ?>" />
          </div>
          <button type="button" class="btn btn-sm btn-danger" data-remove-slide style="margin-top:16px;">Remove</button>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div style="display:flex; gap:10px;">
    <button type="submit" class="btn btn-emerald"><?= $isEdit ? 'Save Rotation' : 'Create Rotation' ?></button>
    <a class="btn" href="/rotations">Cancel</a>
  </div>
</form>

<template id="rotation-slide-template">
  <div class="slide-edit-row">
    <div class="field">
      <label>Display Page</label>
      <select name="slide_page_id[]" data-slide-page>
        <?= $pageOptions(!empty($allPages) ? (int)$allPages[0]['id'] : 0) ?>
      </select>
    </div>
    <?= $orientChip(!empty($allPages) ? ($pageOrientation[(int)$allPages[0]['id']] ?? 'landscape') : 'landscape') ?>
    <div class="field">
      <label>Dwell (s, 0=Default)</label>
      <input type="number" name="slide_duration[]" min="0" max="3600" value="0" />
    </div>
    <button type="button" class="btn btn-sm btn-danger" data-remove-slide style="margin-top:16px;">Remove</button>
  </div>
</template>
