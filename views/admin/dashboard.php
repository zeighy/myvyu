<?php
declare(strict_types=1);

use MyVyu\Helpers;
use MyVyu\LayoutRegistry;
use MyVyu\WidgetRegistry;

$displayBase = $settings['display_base_url'] ?? '';
?>

<div class="kpi-strip">
  <div class="kpi-box">
    <small>Configured Pages</small>
    <strong><?= count($pages) ?></strong>
  </div>
  <div class="kpi-box">
    <small>Reusable Widgets</small>
    <strong><?= (int)$widgetCount ?></strong>
  </div>
  <div class="kpi-box">
    <small>Screen Rotations</small>
    <strong><?= (int)$rotationCount ?></strong>
  </div>
  <div class="kpi-box">
    <small>Cached Widgets</small>
    <strong><?= (int)$cachedCount ?></strong>
  </div>
</div>

<div class="sec-head">
  <div>
    <div class="sec-kicker">ARCHITECTURAL LAYOUTS · SLOTTED REUSABLE WIDGETS</div>
    <h1 class="sec-title">Display Pages</h1>
  </div>
  <div class="sec-actions">
    <a class="btn btn-primary" href="/pages/new">+ New Display Page</a>
    <a class="btn" href="/widgets">Manage Widgets</a>
    <a class="btn btn-emerald" href="/rotations">Screen Rotations</a>
  </div>
</div>

<?php if (empty($pages)): ?>
  <div class="form-card"><p style="margin:0;">No display pages configured yet.</p></div>
<?php else: ?>
  <div class="pages-list">
    <?php foreach ($pages as $p): ?>
      <?php
        $lay = LayoutRegistry::get((string)$p['layout_id']);
        $url = Helpers::displayUrlForToken((string)$p['slug_token'], $displayBase);
        $enabled = (int)$p['enabled'] === 1;
        $slotParts = [];
        foreach ($p['slots'] as $sk => $s) {
            $wm = WidgetRegistry::get((string)$s['widget']['type']);
            $slotParts[] = '[' . $wm['badge'] . '] ' . $s['widget']['name'];
        }
      ?>
      <article class="page-row <?= $enabled ? '' : 'disabled' ?>">
        <div>
          <div class="page-badges">
            <span class="badge badge-cyan"><?= Helpers::e($lay['code'] . ' · ' . $lay['label']) ?></span>
            <?php if (($lay['orientation'] ?? 'landscape') === 'portrait'): ?><span class="badge badge-violet">PORTRAIT 9:16</span><?php endif; ?>
            <span class="badge badge-muted"><?= Helpers::e(strtoupper((string)$p['theme'])) ?></span>
            <span class="badge badge-muted"><?= Helpers::e((string)$p['timezone']) ?></span>
            <?php
              $ov = is_array($p['config']['appearance_override'] ?? null) ? $p['config']['appearance_override'] : [];
              if (!empty($ov['override_colors'])):
            ?><span class="badge" style="background:rgba(106,103,165,0.16);color:#484480;">CUSTOM COLORS</span><?php endif; ?>
            <?php if (($ov['bg_effect'] ?? 'inherit') !== 'inherit'): ?>
              <span class="badge" style="background:rgba(32,152,183,0.14);color:#1a6d85;">BG: <?= Helpers::e(strtoupper((string)$ov['bg_effect'])) ?></span>
            <?php endif; ?>
            <?php if (($ov['bg_blur'] ?? 'inherit') !== 'inherit'): ?>
              <span class="badge badge-muted">FROST: <?= Helpers::e(strtoupper((string)$ov['bg_blur'])) ?></span>
            <?php endif; ?>
            <?php if (!$enabled): ?><span class="badge badge-alert">DISABLED</span><?php endif; ?>
          </div>
          <h2 class="page-name"><?= Helpers::e((string)$p['title']) ?></h2>
          <div class="page-sources-line">
            <?= $slotParts ? Helpers::e(implode('  ·  ', $slotParts)) : 'No widgets assigned to layout slots yet' ?>
          </div>
        </div>

        <div class="url-box">
          <span class="url-label">Unique Unguessable Page URL</span>
          <div class="url-input-row">
            <input type="text" readonly class="url-code" id="url-<?= (int)$p['id'] ?>" value="<?= Helpers::e($url) ?>" />
            <button type="button" class="btn btn-sm" data-copy-target="url-<?= (int)$p['id'] ?>">Copy</button>
            <a class="btn btn-sm btn-primary" href="<?= Helpers::e($url) ?>" target="_blank" rel="noopener">Open</a>
          </div>
        </div>

        <div class="row-actions">
          <a class="btn btn-sm" href="/pages/<?= (int)$p['id'] ?>/edit">Layout &amp; Slots</a>
          <form method="post" action="/pages/<?= (int)$p['id'] ?>/clone" style="display:inline;">
            <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
            <button type="submit" class="btn btn-sm">Clone</button>
          </form>
          <form method="post" action="/pages/<?= (int)$p['id'] ?>/rotate" style="display:inline;" onsubmit="return confirm('Rotate link token? Previous URL will stop working.');">
            <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
            <button type="submit" class="btn btn-sm">Rotate Link</button>
          </form>
          <form method="post" action="/pages/<?= (int)$p['id'] ?>/delete" style="display:inline;" onsubmit="return confirm('Delete this display page?');">
            <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
          </form>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
