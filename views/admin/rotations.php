<?php
declare(strict_types=1);

use MyVyu\Helpers;
use MyVyu\LayoutRegistry;

$displayBase = $settings['display_base_url'] ?? '';
?>

<div class="sec-head">
  <div>
    <div class="sec-kicker">AUTOMATED MULTI-SCREEN PLAYLISTS · /R/&lt;TOKEN&gt;</div>
    <h1 class="sec-title">Screen Rotations</h1>
  </div>
  <div class="sec-actions">
    <a class="btn btn-emerald" href="/rotations/new">+ New Rotation Playlist</a>
  </div>
</div>

<?php if (empty($rotations)): ?>
  <div class="form-card"><p style="margin:0;">No rotation playlists configured yet. Create one to cycle through multiple configured pages automatically on a single display URL.</p></div>
<?php else: ?>
  <div class="pages-list">
    <?php foreach ($rotations as $r): ?>
      <?php
        $url = Helpers::rotationUrlForToken((string)$r['slug_token'], $displayBase);
        $enabled = (int)$r['enabled'] === 1;
        $orients = LayoutRegistry::orientationsOf(array_map(static fn(array $s): string => (string)$s['layout_id'], $r['slides']));
        $slideNames = array_map(static fn(array $s): string => $s['title'] . ' (' . ((int)$s['duration_seconds'] > 0 ? $s['duration_seconds'] : (int)$r['interval_seconds']) . 's)', $r['slides']);
      ?>
      <article class="page-row type-personal_dashboard <?= $enabled ? '' : 'disabled' ?>">
        <div>
          <div class="page-badges">
            <span class="badge badge-emerald">ROTATION · <?= count($r['slides']) ?> SLIDES</span>
            <span class="badge badge-muted">DEFAULT <?= (int)$r['interval_seconds'] ?>S</span>
            <span class="badge badge-muted"><?= Helpers::e(strtoupper((string)$r['transition'])) ?></span>
            <span class="badge badge-muted"><?= ($r['transition_scope'] ?? 'page') === 'widgets' ? 'WIDGETS' : 'WHOLE PAGE' ?></span>
            <?php if ((int)($r['content_scale'] ?? 100) > 100): ?>
              <span class="badge badge-muted">SCALE <?= (int)$r['content_scale'] ?>%</span>
            <?php endif; ?>
            <?php if ((int)($r['text_scale'] ?? 100) > 100): ?>
              <span class="badge badge-muted">TEXT <?= (int)$r['text_scale'] ?>%</span>
            <?php endif; ?>
            <?php if (count($orients) > 1): ?>
              <span class="badge badge-amber" title="This playlist has both landscape and portrait pages. Pages that don't match the display's orientation may not render correctly.">MIXED ORIENTATION</span>
            <?php elseif ($orients === ['portrait']): ?>
              <span class="badge badge-violet">PORTRAIT</span>
            <?php endif; ?>
            <?php if (!$enabled): ?><span class="badge badge-alert">DISABLED</span><?php endif; ?>
          </div>
          <h2 class="page-name"><?= Helpers::e((string)$r['name']) ?></h2>
          <div class="page-sources-line">
            <?= $slideNames ? Helpers::e(implode('  →  ', $slideNames)) : 'No pages added to playlist yet' ?>
          </div>
        </div>

        <div class="url-box">
          <span class="url-label">Unique Unguessable Rotation URL</span>
          <div class="url-input-row">
            <input type="text" readonly class="url-code" id="rot-url-<?= (int)$r['id'] ?>" value="<?= Helpers::e($url) ?>" />
            <button type="button" class="btn btn-sm" data-copy-target="rot-url-<?= (int)$r['id'] ?>">Copy</button>
            <a class="btn btn-sm btn-emerald" href="<?= Helpers::e($url) ?>" target="_blank" rel="noopener">Launch</a>
          </div>
        </div>

        <div class="row-actions">
          <a class="btn btn-sm" href="/rotations/<?= (int)$r['id'] ?>/edit">Edit Playlist</a>
          <form method="post" action="/rotations/<?= (int)$r['id'] ?>/rotate" style="display:inline;" onsubmit="return confirm('Rotate playlist URL token?');">
            <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
            <button type="submit" class="btn btn-sm">Rotate Link</button>
          </form>
          <form method="post" action="/rotations/<?= (int)$r['id'] ?>/delete" style="display:inline;" onsubmit="return confirm('Delete this rotation playlist?');">
            <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
          </form>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
