<?php
declare(strict_types=1);

use MyVyu\Helpers;
use MyVyu\WidgetRegistry;

$allTypes = WidgetRegistry::all();
?>

<div class="sec-head">
  <div>
    <div class="sec-kicker">CONFIGURE ONCE · CACHE PER WIDGET · REUSE ACROSS SCREENS</div>
    <h1 class="sec-title">Reusable Widgets</h1>
  </div>
  <div class="sec-actions">
    <a class="btn btn-primary" href="/widgets/new?type=weather">+ Weather</a>
    <a class="btn btn-primary" href="/widgets/new?type=weather_hud">+ Weather HUD</a>
    <a class="btn btn-emerald" href="/widgets/new?type=calendar">+ Calendar</a>
    <a class="btn" href="/widgets/new?type=headlines">+ Headlines</a>
    <a class="btn" href="/widgets/new?type=todos">+ To-Dos</a>
    <a class="btn" href="/widgets/new?type=reminders">+ Reminders</a>
    <a class="btn" href="/widgets/new?type=transit">+ Transit</a>
    <a class="btn" href="/widgets/new?type=markets">+ Markets</a>
    <a class="btn" href="/widgets/new?type=world_clocks">+ World Clocks</a>
    <a class="btn" href="/widgets/new?type=photo_frame">+ Photo Frame</a>
    <a class="btn" href="/widgets/new?type=custom_html">+ Custom HTML</a>
    <a class="btn" href="/widgets/new?type=clock_horizon">+ Clock</a>
    <a class="btn" href="/widgets/new?type=notes">+ Note</a>
  </div>
</div>

<!-- Type Filter Strip -->
<div style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:18px;">
  <a class="btn btn-sm <?= $filterType === '' ? 'btn-primary' : '' ?>" href="/widgets">All (<?= count($widgets) ?>)</a>
  <?php foreach ($allTypes as $tKey => $tm): ?>
    <a class="btn btn-sm <?= $filterType === $tKey ? 'btn-primary' : '' ?>" href="/widgets?type=<?= Helpers::e($tKey) ?>">
      <?= Helpers::e($tm['badge'] . ' · ' . $tm['label']) ?>
    </a>
  <?php endforeach; ?>
</div>

<?php if (empty($widgets)): ?>
  <div class="form-card"><p style="margin:0;">No widgets found for this filter.</p></div>
<?php else: ?>
  <div class="sources-grid">
    <?php foreach ($widgets as $w): ?>
      <?php
        $meta = WidgetRegistry::get((string)$w['type']);
        $cfg = $w['config'] ?? [];
        $usedOn = $usage[(int)$w['id']] ?? 0;
        $cacheable = !empty($meta['cacheable']) && (int)$w['cache_ttl'] > 0;
        $fetchedAt = !empty($w['cache_fetched_at']) ? (int)$w['cache_fetched_at'] : null;
        $isFresh = $fetchedAt && ((int)($w['cache_expires_at'] ?? 0) > time());
      ?>
      <article class="source-card type-<?= Helpers::e((string)$w['type']) ?>">
        <div>
          <div class="page-badges">
            <span class="badge badge-cyan"><?= Helpers::e($meta['badge'] . ' · ' . $meta['label']) ?></span>
            <span class="badge badge-muted">USED ON <?= $usedOn ?> PAGE<?= $usedOn === 1 ? '' : 'S' ?></span>
            <?php if ($cacheable): ?>
              <span class="badge <?= $isFresh ? 'badge-emerald' : 'badge-muted' ?>">
                <?= $fetchedAt ? ('CACHED ' . Helpers::humanAge($fetchedAt) . ' · TTL ' . (int)$w['cache_ttl'] . 'S') : ('TTL ' . (int)$w['cache_ttl'] . 'S · COLD') ?>
              </span>
            <?php else: ?>
              <span class="badge badge-muted">LOCAL / LIVE</span>
            <?php endif; ?>
          </div>

          <h2 class="page-name" style="font-size:16px; margin-bottom:6px;"><?= Helpers::e((string)$w['name']) ?></h2>

          <div class="source-meta-detail">
            <?php if ($w['type'] === 'weather'): ?>
              <?= Helpers::e(($cfg['city'] ?? '') . (!empty($cfg['region']) ? ', ' . $cfg['region'] : '')) ?> · <?= Helpers::e((string)($cfg['latitude'] ?? '')) ?>, <?= Helpers::e((string)($cfg['longitude'] ?? '')) ?> · °<?= Helpers::e((string)($cfg['units'] ?? 'F')) ?>
            <?php elseif ($w['type'] === 'weather_hud'): ?>
              <?= count($cfg['locations'] ?? []) ?> location(s): <?= Helpers::e(implode(', ', array_column($cfg['locations'] ?? [], 'city'))) ?> · Exclusive to Full-Stage slots
            <?php elseif ($w['type'] === 'calendar'): ?>
              <?= count($cfg['feeds'] ?? []) ?> iCal feed(s)<?= !empty($cfg['caldav_url']) ? ' + CalDAV' : '' ?> · <?= (int)($cfg['weeks'] ?? 2) ?> week horizon · <?= Helpers::e((string)($cfg['timezone'] ?? '')) ?>
            <?php elseif ($w['type'] === 'headlines'): ?>
              <?= count($cfg['feeds'] ?? []) ?> RSS/Atom feed(s) · Max <?= (int)($cfg['max_items'] ?? 6) ?> stories
            <?php elseif ($w['type'] === 'transit'): ?>
              <?= Helpers::e(strtoupper((string)($cfg['mode'] ?? 'manual'))) ?><?= !empty($cfg['stop_ids']) ? (' · Stops: ' . Helpers::e((string)$cfg['stop_ids'])) : '' ?><?= !empty($cfg['routes']) ? (' · Routes: ' . Helpers::e((string)$cfg['routes'])) : '' ?>
            <?php elseif ($w['type'] === 'markets'): ?>
              <?= Helpers::e(implode(', ', $cfg['symbols'] ?? [])) ?> · <?= Helpers::e(strtoupper((string)($cfg['currency'] ?? 'usd'))) ?>
            <?php elseif ($w['type'] === 'world_clocks'): ?>
              <?= count($cfg['cities'] ?? []) ?> city clock(s) · <?= Helpers::e((string)($cfg['clock_format'] ?? '24h')) ?>
            <?php elseif ($w['type'] === 'photo_frame'): ?>
              <?= ($cfg['source_mode'] ?? 'wikimedia_potd') === 'wikimedia_potd' ? 'Wikimedia POTD' : 'Custom Gallery' ?> · <?= count($cfg['photos'] ?? []) ?> custom photo(s)
            <?php elseif ($w['type'] === 'custom_html'): ?>
              Render mode: <?= Helpers::e(strtoupper((string)($cfg['render_mode'] ?? 'iframe'))) ?>
            <?php elseif ($w['type'] === 'todos'): ?>
              Source: <?= Helpers::e(strtoupper((string)($cfg['source_mode'] ?? 'local'))) ?><?= !empty($w['share_token']) ? ' · Shareable /list/ link enabled' : '' ?>
            <?php elseif ($w['type'] === 'clock_horizon'): ?>
              Timezone <?= Helpers::e((string)($cfg['timezone'] ?? '')) ?> · <?= Helpers::e((string)($cfg['clock_format'] ?? '24h')) ?>
            <?php else: ?>
              Fits: <?= Helpers::e(implode(', ', $meta['compatible_sizes'] ?? [])) ?>
            <?php endif; ?>
          </div>
        </div>

        <div class="test-result" id="w-res-<?= (int)$w['id'] ?>"></div>

        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
          <button type="button" class="btn btn-sm" data-refresh-widget="<?= (int)$w['id'] ?>">
            <?= $cacheable ? 'Refresh Cache' : 'Test Widget' ?>
          </button>
          <div style="display:flex; gap:6px;">
            <a class="btn btn-sm btn-primary" href="/widgets/<?= (int)$w['id'] ?>/edit">
              <?= in_array($w['type'], ['todos', 'reminders', 'calendar'], true) ? 'Edit &amp; Items' : 'Configure' ?>
            </a>
            <form method="post" action="/widgets/<?= (int)$w['id'] ?>/clone" style="display:inline;">
              <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
              <button type="submit" class="btn btn-sm" title="Duplicate this widget with its own dataset">Clone Copy</button>
            </form>
            <form method="post" action="/widgets/<?= (int)$w['id'] ?>/delete" style="display:inline;" onsubmit="return confirm('Delete this widget? It will be removed from any page slots using it.');">
              <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
              <button type="submit" class="btn btn-sm btn-danger">Delete</button>
            </form>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
