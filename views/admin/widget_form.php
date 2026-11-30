<?php
declare(strict_types=1);

use MyVyu\Helpers;
use MyVyu\Services\TaskSyncService;
use MyVyu\Services\TransitService;
use MyVyu\WidgetRegistry;

$type = (string)$widget['type'];
$meta = WidgetRegistry::get($type);
$cfg = $widget['config'] ?? [];
$action = $isEdit ? ('/widgets/' . (int)$widget['id'] . '/update') : '/widgets/create';
?>

<div class="sec-head">
  <div>
    <div class="sec-kicker"><?= Helpers::e($meta['badge'] . ' · ' . $meta['label']) ?> · COMPATIBLE SLOTS: <?= Helpers::e(strtoupper(implode(', ', $meta['compatible_sizes']))) ?></div>
    <h1 class="sec-title"><?= Helpers::e($isEdit ? $widget['name'] : ('New ' . $meta['label'])) ?></h1>
  </div>
  <div class="sec-actions">
    <a class="btn" href="/widgets">Back to Widgets</a>
  </div>
</div>

<form method="post" action="<?= Helpers::e($action) ?>">
  <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
  <input type="hidden" name="type" value="<?= Helpers::e($type) ?>" />

  <div class="form-card">
    <div class="form-grid-3">
      <div class="field">
        <label for="w-name">Widget Instance Name</label>
        <input id="w-name" type="text" name="name" value="<?= Helpers::e((string)($widget['name'] ?? '')) ?>" placeholder="e.g., Weather — Toronto" required />
      </div>
      <div class="field">
        <label for="w-ttl">Per-Widget Cache TTL (Seconds)</label>
        <input id="w-ttl" type="number" name="cache_ttl" min="0" max="86400" value="<?= (int)($widget['cache_ttl'] ?? $meta['default_ttl']) ?>" <?= empty($meta['cacheable']) ? 'readonly' : '' ?> />
        <span class="field-hint"><?= !empty($meta['cacheable']) ? 'Cached once per widget and shared across all pages/rotations.' : 'Local widget — always instant without external HTTP.' ?></span>
      </div>
      <div class="field" style="justify-content:center;">
        <label>Status</label>
        <label class="check-row"><input type="checkbox" name="enabled" value="1" <?= !empty($widget['enabled']) ? 'checked' : '' ?> /> Widget Enabled</label>
      </div>
    </div>
  </div>

  <?php if ($type === 'clock_horizon'): ?>
    <div class="form-card">
      <div class="form-grid">
        <div class="field">
          <label>Timezone</label>
          <select name="timezone">
            <?php $curTz = (string)($cfg['timezone'] ?? 'America/New_York'); foreach (Helpers::commonTimezones() as $tz): ?>
              <option value="<?= Helpers::e($tz) ?>" <?= $curTz === $tz ? 'selected' : '' ?>><?= Helpers::e($tz) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label>Clock Format</label>
          <select name="clock_format">
            <option value="24h" <?= ($cfg['clock_format'] ?? '24h') === '24h' ? 'selected' : '' ?>>24-Hour</option>
            <option value="12h" <?= ($cfg['clock_format'] ?? '24h') === '12h' ? 'selected' : '' ?>>12-Hour</option>
          </select>
        </div>
        <div class="field">
          <label>Top Kicker Label</label>
          <input type="text" name="kicker" value="<?= Helpers::e((string)($cfg['kicker'] ?? 'AMBIENT HORIZON')) ?>" />
        </div>
        <div class="field">
          <label>Default Subtitle</label>
          <input type="text" name="subtitle" value="<?= Helpers::e((string)($cfg['subtitle'] ?? 'LIVE DISPLAY')) ?>" />
        </div>
      </div>
    </div>

  <?php elseif ($type === 'weather'): ?>
    <div class="form-card">
      <div class="sec-kicker" style="margin-bottom:12px;">CITY LOOKUP (OPEN-METEO GEOCODER)</div>
      <div class="field" style="margin-bottom:16px;">
        <label for="geo-query">Search Any City</label>
        <div style="display:flex; gap:8px;">
          <input id="geo-query" type="text" placeholder="e.g., Toronto, New York, Seattle, London, Tokyo..." style="flex:1;" />
          <button type="button" class="btn btn-primary" id="btn-geo-search">Lookup Coordinates</button>
        </div>
        <div class="geo-results" id="geo-results"></div>
      </div>
      <div class="form-grid-3">
        <div class="field"><label>City</label><input id="wx-city" type="text" name="city" value="<?= Helpers::e((string)($cfg['city'] ?? '')) ?>" required /></div>
        <div class="field"><label>Region</label><input id="wx-region" type="text" name="region" value="<?= Helpers::e((string)($cfg['region'] ?? '')) ?>" /></div>
        <div class="field"><label>Timezone</label><input id="wx-tz" type="text" name="timezone" value="<?= Helpers::e((string)($cfg['timezone'] ?? 'America/New_York')) ?>" required /></div>
        <div class="field"><label>Latitude</label><input id="wx-lat" type="text" name="latitude" value="<?= Helpers::e((string)($cfg['latitude'] ?? '40.7128')) ?>" required /></div>
        <div class="field"><label>Longitude</label><input id="wx-lon" type="text" name="longitude" value="<?= Helpers::e((string)($cfg['longitude'] ?? '-74.0060')) ?>" required /></div>
        <div class="field"><label>Elevation (ft)</label><input id="wx-elev" type="number" name="elevation_ft" value="<?= (int)($cfg['elevation_ft'] ?? 0) ?>" /></div>
        <div class="field">
          <label>Units</label>
          <select name="units">
            <option value="F" <?= ($cfg['units'] ?? 'F') === 'F' ? 'selected' : '' ?>>Imperial (°F, mph)</option>
            <option value="C" <?= ($cfg['units'] ?? 'F') === 'C' ? 'selected' : '' ?>>Metric (°C, km/h)</option>
          </select>
        </div>
        <div class="field"><label>Station Tag</label><input type="text" name="climate_tag" value="<?= Helpers::e((string)($cfg['climate_tag'] ?? 'LOCAL STATION')) ?>" /></div>
      </div>
    </div>

  <?php elseif ($type === 'weather_hud'): ?>
    <?php
      $locLines = [];
      foreach (($cfg['locations'] ?? []) as $l) {
          $locLines[] = implode(' | ', [$l['city'] ?? '', $l['latitude'] ?? '', $l['longitude'] ?? '', $l['timezone'] ?? 'UTC', $l['elevation_ft'] ?? 0, $l['climate_tag'] ?? 'LOCAL STATION']);
      }
    ?>
    <div class="form-card">
      <div class="sec-kicker" style="margin-bottom:12px;">MULTI-CITY WEATHER HUD LOCATIONS (FULL-STAGE EXCLUSIVE)</div>
      <div class="field" style="margin-bottom:14px;">
        <label for="geo-query">Quick Add City via Geocoder</label>
        <div style="display:flex; gap:8px;">
          <input id="geo-query" type="text" placeholder="Search city to append to list..." style="flex:1;" />
          <button type="button" class="btn btn-primary" id="btn-geo-search">Lookup &amp; Append</button>
        </div>
        <div class="geo-results" id="geo-results"></div>
      </div>
      <div class="form-grid">
        <div class="field full">
          <label>Locations (One per line: <code>CITY | LAT | LON | TIMEZONE | ELEV_FT | TAG</code>)</label>
          <textarea id="hud-locations-text" name="locations_text"><?= Helpers::e(implode("\n", $locLines)) ?></textarea>
        </div>
        <div class="field">
          <label>Default Units</label>
          <select name="units">
            <option value="F" <?= ($cfg['units'] ?? 'F') === 'F' ? 'selected' : '' ?>>Imperial (°F)</option>
            <option value="C" <?= ($cfg['units'] ?? 'F') === 'C' ? 'selected' : '' ?>>Metric (°C)</option>
          </select>
        </div>
      </div>
    </div>

  <?php elseif ($type === 'calendar'): ?>
    <?php
      $fLines = [];
      foreach (($cfg['feeds'] ?? []) as $f) {
          $fLines[] = implode(' | ', [$f['label'] ?? 'Calendar', $f['url'] ?? '', $f['color'] ?? 'cyan']);
      }
    ?>
    <div class="form-card">
      <div class="form-grid">
        <div class="field full">
          <label>iCal (.ics / webcal://) Feeds (One per line: <code>LABEL | URL | COLOR</code>)</label>
          <textarea name="feeds_text" placeholder="Personal | https://calendar.google.com/calendar/ical/.../basic.ics | cyan"><?= Helpers::e(implode("\n", $fLines)) ?></textarea>
          <span class="field-hint">Colors: <code>cyan</code>, <code>emerald</code>, <code>violet</code>, <code>amber</code>. You can also add local pinned events below after saving.</span>
        </div>
        <div class="field">
          <label>Timezone</label>
          <select name="timezone">
            <?php $curTz = (string)($cfg['timezone'] ?? 'America/New_York'); foreach (Helpers::commonTimezones() as $tz): ?>
              <option value="<?= Helpers::e($tz) ?>" <?= $curTz === $tz ? 'selected' : '' ?>><?= Helpers::e($tz) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label>Default Grid Horizon</label>
          <select name="weeks">
            <option value="2" <?= (int)($cfg['weeks'] ?? 2) === 2 ? 'selected' : '' ?>>2 Weeks (This Week + Next Week)</option>
            <option value="1" <?= (int)($cfg['weeks'] ?? 2) === 1 ? 'selected' : '' ?>>1 Week (Expanded)</option>
          </select>
        </div>
      </div>
      <label class="check-row"><input type="checkbox" name="include_all_day" value="1" <?= !isset($cfg['include_all_day']) || !empty($cfg['include_all_day']) ? 'checked' : '' ?> /> Include All-Day Events</label>
    </div>

    <div class="form-card">
      <div class="sec-kicker" style="margin-bottom:10px;">OPTIONAL · CALDAV SYNC (NO OAUTH — ICLOUD, NEXTCLOUD, FASTMAIL, RADICALE)</div>
      <div class="form-grid">
        <div class="field full">
          <label>CalDAV Calendar Collection URL</label>
          <input type="url" name="caldav_url" value="<?= Helpers::e((string)($cfg['caldav_url'] ?? '')) ?>" placeholder="https://caldav.icloud.com/... or https://cloud.example.com/remote.php/dav/calendars/user/personal/" />
        </div>
        <div class="field">
          <label>Username / Email</label>
          <input type="text" name="caldav_username" value="<?= Helpers::e((string)($cfg['caldav_username'] ?? '')) ?>" autocomplete="off" />
        </div>
        <div class="field">
          <label>App Password <?= !empty($cfg['caldav_password']) ? '(Saved — leave blank to keep)' : '' ?></label>
          <input type="password" name="caldav_password" value="" placeholder="<?= !empty($cfg['caldav_password']) ? '••••••••••••' : 'Paste app-specific password' ?>" autocomplete="new-password" />
          <?php if (!empty($cfg['caldav_password'])): ?>
            <label class="check-row" style="margin-top:4px;"><input type="checkbox" name="clear_caldav_password" value="1" /> Clear saved password</label>
          <?php endif; ?>
        </div>
        <div class="field"><label>Source Label</label><input type="text" name="caldav_label" value="<?= Helpers::e((string)($cfg['caldav_label'] ?? 'CalDAV')) ?>" /></div>
        <div class="field">
          <label>Accent Color</label>
          <select name="caldav_color">
            <?php $cc = (string)($cfg['caldav_color'] ?? 'emerald'); foreach (['cyan', 'emerald', 'violet', 'amber'] as $col): ?>
              <option value="<?= $col ?>" <?= $cc === $col ? 'selected' : '' ?>><?= ucfirst($col) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>

  <?php elseif ($type === 'headlines'): ?>
    <?php
      $fLines = [];
      foreach (($cfg['feeds'] ?? []) as $f) {
          $fLines[] = ($f['label'] ?? 'NEWS') . ' | ' . ($f['url'] ?? '');
      }
    ?>
    <div class="form-card">
      <div class="form-grid">
        <div class="field"><label>Display Heading</label><input type="text" name="heading" value="<?= Helpers::e((string)($cfg['heading'] ?? 'LOCAL HEADLINES')) ?>" /></div>
        <div class="field"><label>Top Kicker</label><input type="text" name="kicker" value="<?= Helpers::e((string)($cfg['kicker'] ?? 'B01 · LIVE WIRE')) ?>" /></div>
        <div class="field full">
          <label>RSS 2.0 / Atom Feeds (One per line: <code>LABEL | URL</code>)</label>
          <textarea name="feeds_text"><?= Helpers::e(implode("\n", $fLines)) ?></textarea>
        </div>
        <div class="field"><label>Max Stories</label><input type="number" name="max_items" min="2" max="12" value="<?= (int)($cfg['max_items'] ?? 6) ?>" /></div>
        <div class="field" style="justify-content:center;">
          <label>Ambient Motion</label>
          <label class="check-row"><input type="checkbox" name="ambient_cycle" value="1" <?= !isset($cfg['ambient_cycle']) || !empty($cfg['ambient_cycle']) ? 'checked' : '' ?> /> 9-Second Story Focus Cycle</label>
        </div>
      </div>
    </div>

  <?php elseif ($type === 'todos'): ?>
    <?php $srcMode = (string)($cfg['source_mode'] ?? 'local'); ?>
    <div class="form-card">
      <div class="form-grid">
        <div class="field"><label>Heading</label><input type="text" name="heading" value="<?= Helpers::e((string)($cfg['heading'] ?? 'TASKS & TO-DO LIST')) ?>" /></div>
        <div class="field"><label>Kicker</label><input type="text" name="kicker" value="<?= Helpers::e((string)($cfg['kicker'] ?? 'P01 · DAILY CHECKLIST')) ?>" /></div>
        <div class="field full">
          <label>Task Source</label>
          <select name="source_mode">
            <?php foreach (TaskSyncService::PROVIDERS as $pk => $plbl): ?>
              <option value="<?= Helpers::e($pk) ?>" <?= $srcMode === $pk ? 'selected' : '' ?>><?= Helpers::e($plbl) ?></option>
            <?php endforeach; ?>
          </select>
          <span class="field-hint">Use <strong>Local myvyu List</strong> for built-in items + a shareable <code>/list/&lt;token&gt;</code> CRUD link, or select Todoist / Home Assistant / Vikunja / CalDAV VTODO.</span>
        </div>
        <div class="field">
          <label>Service / CalDAV URL (Home Assistant, Vikunja, CalDAV)</label>
          <input type="url" name="service_url" value="<?= Helpers::e((string)($cfg['service_url'] ?? '')) ?>" placeholder="https://homeassistant.local:8123 or CalDAV URL" />
        </div>
        <div class="field">
          <label>Project ID / HA Entity ID (e.g. <code>todo.shopping_list</code>)</label>
          <input type="text" name="project_id" value="<?= Helpers::e((string)($cfg['project_id'] ?? '')) ?>" placeholder="Optional Todoist/Vikunja project or HA entity" />
        </div>
        <div class="field">
          <label>Username (CalDAV only) / Todoist Filter (Optional)</label>
          <input type="text" name="username" value="<?= Helpers::e((string)($cfg['username'] ?? '')) ?>" placeholder="CalDAV username" />
        </div>
        <div class="field">
          <label>API Token / App Password <?= !empty($cfg['api_token']) ? '(Saved — leave blank to keep)' : '' ?></label>
          <input type="password" name="api_token" value="" placeholder="<?= !empty($cfg['api_token']) ? '••••••••••••' : 'Paste API token or password' ?>" autocomplete="new-password" />
          <?php if (!empty($cfg['api_token'])): ?>
            <label class="check-row" style="margin-top:4px;"><input type="checkbox" name="clear_api_token" value="1" /> Clear saved token</label>
          <?php endif; ?>
        </div>
        <div class="field full">
          <label>Optional Todoist Filter Query</label>
          <input type="text" name="filter_query" value="<?= Helpers::e((string)($cfg['filter_query'] ?? '')) ?>" placeholder="e.g., today | overdue" />
        </div>
      </div>
      <label class="check-row"><input type="checkbox" name="allow_kiosk_toggle" value="1" <?= !isset($cfg['allow_kiosk_toggle']) || !empty($cfg['allow_kiosk_toggle']) ? 'checked' : '' ?> /> Allow Touch-to-Toggle on Display Screens (also closes Todoist / HA tasks)</label>
    </div>

  <?php elseif ($type === 'reminders'): ?>
    <div class="form-card">
      <div class="form-grid">
        <div class="field"><label>Heading</label><input type="text" name="heading" value="<?= Helpers::e((string)($cfg['heading'] ?? 'REMINDERS')) ?>" /></div>
      </div>
      <label class="check-row"><input type="checkbox" name="allow_kiosk_toggle" value="1" <?= !isset($cfg['allow_kiosk_toggle']) || !empty($cfg['allow_kiosk_toggle']) ? 'checked' : '' ?> /> Allow Touch-to-Toggle on Display Screens</label>
    </div>

  <?php elseif ($type === 'transit'): ?>
    <?php
      $tLines = [];
      foreach (($cfg['lines'] ?? []) as $ln) {
          $tLines[] = implode(' | ', [$ln['line'] ?? 'TRN', $ln['destination'] ?? '', $ln['frequency'] ?? '', $ln['status'] ?? 'On Time', $ln['note'] ?? '']);
      }
      $curMode = (string)($cfg['mode'] ?? 'ttc');
    ?>
    <div class="form-card">
      <div class="form-grid">
        <div class="field"><label>Heading</label><input type="text" name="heading" value="<?= Helpers::e((string)($cfg['heading'] ?? 'TRANSIT STATUS')) ?>" /></div>
        <div class="field">
          <label>Transit Agency / Feed Mode (Zero API Key)</label>
          <select name="mode">
            <?php foreach (TransitService::MODES as $mk => $mlbl): ?>
              <option value="<?= Helpers::e($mk) ?>" <?= $curMode === $mk ? 'selected' : '' ?>><?= Helpers::e($mlbl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label>Optional Stop ID(s) (Comma-separated)</label>
          <input type="text" name="stop_ids" value="<?= Helpers::e((string)($cfg['stop_ids'] ?? '')) ?>" placeholder="TTC pole IDs e.g. 3372, 14311 · MBTA place-pktrm · TfL NaPTAN" />
          <span class="field-hint">For TTC, enter the 4–5 digit stop ID from any TTC stop pole for live bus/streetcar countdowns alongside Subway Line 1/2/4 status.</span>
        </div>
        <div class="field">
          <label>Optional Route Filter (Comma-separated)</label>
          <input type="text" name="routes" value="<?= Helpers::e((string)($cfg['routes'] ?? '')) ?>" placeholder="e.g. 1, 2, 504 (TTC) · A, C, E (MTA) · Red (MBTA)" />
          <span class="field-hint">Leave blank to show all core lines &amp; active service alerts.</span>
        </div>
        <div class="field full"><label>Optional Custom RSS / JSON Feed URL (for RSS or JSON mode)</label><input type="url" name="url" value="<?= Helpers::e((string)($cfg['url'] ?? '')) ?>" /></div>
        <div class="field full">
          <label>Optional Manual / Fallback Lines (<code>LINE | DESTINATION | FREQUENCY | STATUS | NOTE</code>)</label>
          <textarea name="lines_text"><?= Helpers::e(implode("\n", $tLines)) ?></textarea>
        </div>
      </div>
    </div>

  <?php elseif ($type === 'markets'): ?>
    <div class="form-card">
      <div class="form-grid">
        <div class="field"><label>Heading</label><input type="text" name="heading" value="<?= Helpers::e((string)($cfg['heading'] ?? 'MARKETS & CRYPTO')) ?>" /></div>
        <div class="field">
          <label>Crypto Currency</label>
          <select name="currency">
            <?php $curC = strtolower((string)($cfg['currency'] ?? 'usd')); foreach (['usd' => 'USD ($)', 'cad' => 'CAD ($)', 'eur' => 'EUR (€)', 'gbp' => 'GBP (£)'] as $ck => $cl): ?>
              <option value="<?= $ck ?>" <?= $curC === $ck ? 'selected' : '' ?>><?= $cl ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field full">
          <label>Tickers / Symbols (Comma or newline separated)</label>
          <textarea name="symbols_text" placeholder="SPY, XIU.TO, CAD=X, AAPL, BTC, ETH"><?= Helpers::e(implode(', ', $cfg['symbols'] ?? ['SPY', 'XIU.TO', 'CAD=X', 'BTC', 'ETH'])) ?></textarea>
          <span class="field-hint">Supports Yahoo Finance symbols (<code>SPY</code>, <code>QQQ</code>, <code>XIU.TO</code>, <code>XEQT.TO</code>, <code>CAD=X</code>) and CoinGecko crypto (<code>BTC</code>, <code>ETH</code>, <code>SOL</code>, <code>DOGE</code>) — zero API keys.</span>
        </div>
      </div>
    </div>

  <?php elseif ($type === 'world_clocks'): ?>
    <?php
      $cLines = [];
      foreach (($cfg['cities'] ?? [
          ['label' => 'Toronto', 'timezone' => 'America/Toronto'],
          ['label' => 'London', 'timezone' => 'Europe/London'],
          ['label' => 'Tokyo', 'timezone' => 'Asia/Tokyo'],
          ['label' => 'San Francisco', 'timezone' => 'America/Los_Angeles'],
      ]) as $c) {
          $cLines[] = ($c['label'] ?? '') . ' | ' . ($c['timezone'] ?? 'UTC');
      }
    ?>
    <div class="form-card">
      <div class="form-grid">
        <div class="field"><label>Heading</label><input type="text" name="heading" value="<?= Helpers::e((string)($cfg['heading'] ?? 'WORLD CLOCKS')) ?>" /></div>
        <div class="field">
          <label>Clock Format</label>
          <select name="clock_format">
            <option value="24h" <?= ($cfg['clock_format'] ?? '24h') === '24h' ? 'selected' : '' ?>>24-Hour</option>
            <option value="12h" <?= ($cfg['clock_format'] ?? '24h') === '12h' ? 'selected' : '' ?>>12-Hour</option>
          </select>
        </div>
        <div class="field full">
          <label>Cities (One per line: <code>LABEL | IANA_TIMEZONE</code>)</label>
          <textarea name="cities_text"><?= Helpers::e(implode("\n", $cLines)) ?></textarea>
        </div>
      </div>
    </div>

  <?php elseif ($type === 'photo_frame'): ?>
    <?php
      $pLines = [];
      foreach (($cfg['photos'] ?? []) as $ph) {
          $pLines[] = implode(' | ', [$ph['url'] ?? '', $ph['caption'] ?? '', $ph['credit'] ?? '']);
      }
    ?>
    <div class="form-card">
      <div class="form-grid">
        <div class="field"><label>Heading</label><input type="text" name="heading" value="<?= Helpers::e((string)($cfg['heading'] ?? 'AMBIENT GALLERY')) ?>" /></div>
        <div class="field">
          <label>Image Source</label>
          <select name="source_mode">
            <option value="wikimedia_potd" <?= ($cfg['source_mode'] ?? 'wikimedia_potd') === 'wikimedia_potd' ? 'selected' : '' ?>>Live Wikimedia Picture of the Day (+ Custom URLs)</option>
            <option value="custom" <?= ($cfg['source_mode'] ?? '') === 'custom' ? 'selected' : '' ?>>Custom Photo URLs Only</option>
          </select>
        </div>
        <div class="field">
          <label>Image Fit</label>
          <select name="fit">
            <option value="cover" <?= ($cfg['fit'] ?? 'cover') === 'cover' ? 'selected' : '' ?>>Fill Slot (Cover)</option>
            <option value="contain" <?= ($cfg['fit'] ?? '') === 'contain' ? 'selected' : '' ?>>Fit Entire Image (Contain)</option>
          </select>
        </div>
        <div class="field" style="justify-content:center;">
          <label>Overlay</label>
          <label class="check-row"><input type="checkbox" name="show_caption" value="1" <?= !isset($cfg['show_caption']) || !empty($cfg['show_caption']) ? 'checked' : '' ?> /> Show Subtle Caption Gradient</label>
        </div>
        <div class="field full">
          <label>Photo URLs (One per line: <code>IMAGE_URL | CAPTION | CREDIT</code>)</label>
          <textarea name="photos_text" placeholder="https://example.com/photo.jpg | Morning Light | Personal Archive"><?= Helpers::e(implode("\n", $pLines)) ?></textarea>
        </div>
      </div>
    </div>

  <?php elseif ($type === 'custom_html'): ?>
    <div class="form-card" style="border-top-color:#AD8830;">
      <div class="sec-kicker" style="color:#AD8830; margin-bottom:8px;">OPERATOR-TRUSTED CODE NOTICE</div>
      <p class="field-hint" style="margin:0 0 14px;">
        Custom HTML/CSS/JS executes directly on the displaying browser device. Only paste code you trust. <strong>Sandboxed Iframe</strong> isolates styles and scripts cleanly inside the slot; <strong>Inline Mount</strong> runs directly inside the page DOM.
      </p>
      <div class="form-grid">
        <div class="field"><label>Widget Title</label><input type="text" name="heading" value="<?= Helpers::e((string)($cfg['heading'] ?? 'Custom Widget')) ?>" /></div>
        <div class="field">
          <label>Execution Mode</label>
          <select name="render_mode">
            <option value="iframe" <?= ($cfg['render_mode'] ?? 'iframe') === 'iframe' ? 'selected' : '' ?>>Sandboxed Iframe (Recommended)</option>
            <option value="inline" <?= ($cfg['render_mode'] ?? '') === 'inline' ? 'selected' : '' ?>>Direct Inline Slot Mount</option>
          </select>
        </div>
        <div class="field full"><label>HTML</label><textarea name="html_code" style="min-height:110px; font-family:monospace;"><?= Helpers::e((string)($cfg['html'] ?? '')) ?></textarea></div>
        <div class="field full"><label>CSS (Optional)</label><textarea name="css_code" style="min-height:80px; font-family:monospace;"><?= Helpers::e((string)($cfg['css'] ?? '')) ?></textarea></div>
        <div class="field full"><label>JavaScript (Optional)</label><textarea name="js_code" style="min-height:90px; font-family:monospace;"><?= Helpers::e((string)($cfg['js'] ?? '')) ?></textarea></div>
      </div>
    </div>

  <?php elseif ($type === 'notes'): ?>
    <div class="form-card">
      <div class="form-grid">
        <div class="field"><label>Kicker</label><input type="text" name="kicker" value="<?= Helpers::e((string)($cfg['kicker'] ?? 'N01 · BRIEF')) ?>" /></div>
        <div class="field"><label>Heading</label><input type="text" name="heading" value="<?= Helpers::e((string)($cfg['heading'] ?? 'HOUSEHOLD BRIEF')) ?>" /></div>
        <div class="field"><label>Big Stat (Optional)</label><input type="text" name="stat" value="<?= Helpers::e((string)($cfg['stat'] ?? '')) ?>" placeholder="e.g., OK or 100%" /></div>
        <div class="field"><label>Stat Label</label><input type="text" name="stat_label" value="<?= Helpers::e((string)($cfg['stat_label'] ?? '')) ?>" /></div>
        <div class="field full">
          <label>Editorial Lines (One paragraph per line)</label>
          <textarea name="lines_text"><?= Helpers::e(implode("\n", $cfg['lines'] ?? [])) ?></textarea>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <div style="display:flex; gap:10px; margin-bottom:28px;">
    <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Save Widget &amp; Clear Cache' : 'Create Widget' ?></button>
    <a class="btn" href="/widgets">Cancel</a>
  </div>
</form>

<!-- SHAREABLE CRUD LIST LINK (For Local Todos & Reminders) -->
<?php if ($isEdit && in_array($type, ['todos', 'reminders'], true) && (($cfg['source_mode'] ?? 'local') === 'local')): ?>
  <?php
    $shareTok = (string)($widget['share_token'] ?? '');
    $shareUrl = $shareTok !== '' ? Helpers::listUrlForToken($shareTok, $settings['display_base_url'] ?? '') : '';
  ?>
  <section class="form-card" id="share-link" style="border-top-color:#2098B7;">
    <div class="sec-kicker" style="margin-bottom:8px;">SHAREABLE LIST LINK (MOBILE-FRIENDLY CRUD · ZERO ADMIN ACCESS)</div>
    <p class="field-hint" style="margin:0 0 12px;">
      Generate a unique unguessable <code>/list/&lt;token&gt;</code> URL so anyone you share it with can add, edit, complete, or delete items on this list from their phone without accessing Admin.
    </p>
    <?php if ($shareUrl !== ''): ?>
      <div class="url-input-row" style="margin-bottom:10px;">
        <input type="text" readonly class="url-code" id="share-list-url" value="<?= Helpers::e($shareUrl) ?>" />
        <button type="button" class="btn btn-sm" data-copy-target="share-list-url">Copy</button>
        <a class="btn btn-sm btn-emerald" href="<?= Helpers::e($shareUrl) ?>" target="_blank" rel="noopener">Open List</a>
      </div>
      <div style="display:flex; gap:8px;">
        <form method="post" action="/widgets/<?= (int)$widget['id'] ?>/share/rotate" onsubmit="return confirm('Rotate link? The old shared URL will stop working.');">
          <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
          <button type="submit" class="btn btn-sm">Rotate Link</button>
        </form>
        <form method="post" action="/widgets/<?= (int)$widget['id'] ?>/share/disable" onsubmit="return confirm('Disable shareable list link?');">
          <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
          <button type="submit" class="btn btn-sm btn-danger">Disable Link</button>
        </form>
      </div>
    <?php else: ?>
      <form method="post" action="/widgets/<?= (int)$widget['id'] ?>/share/enable">
        <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
        <button type="submit" class="btn btn-primary btn-sm">Enable Shareable List Link</button>
      </form>
    <?php endif; ?>
  </section>
<?php endif; ?>

<!-- WIDGET-OWNED ITEMS MANAGER (For Todos, Reminders, and Calendar Pinned Events) -->
<?php if ($isEdit && in_array($type, ['todos', 'reminders', 'calendar'], true)): ?>
  <section class="form-card" id="widget-items" style="border-top-color:#33855B;">
    <div class="sec-kicker" style="margin-bottom:12px;">
      <?= $type === 'todos' ? 'TASKS OWNED BY THIS WIDGET' : ($type === 'reminders' ? 'REMINDERS OWNED BY THIS WIDGET' : 'PINNED EVENTS OWNED BY THIS CALENDAR WIDGET') ?>
    </div>

    <form method="post" action="/widgets/<?= (int)$widget['id'] ?>/items/add" style="display:grid; gap:12px; margin-bottom:16px;">
      <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
      <div class="form-grid-3">
        <div class="field">
          <label>Title</label>
          <input type="text" name="title" placeholder="Add new entry..." required />
        </div>
        <?php if ($type === 'todos'): ?>
          <div class="field"><label>Category</label><input type="text" name="category" placeholder="HOME, WORK..." /></div>
          <div class="field"><label>Due Tag</label><input type="text" name="due_label" placeholder="TODAY, FRI..." /></div>
          <div class="field">
            <label>Priority</label>
            <select name="priority"><option value="normal">Normal</option><option value="high">High</option><option value="low">Low</option></select>
          </div>
        <?php elseif ($type === 'reminders'): ?>
          <div class="field"><label>Detail Note</label><input type="text" name="subtitle" placeholder="Optional context..." /></div>
          <div class="field"><label>Due Label</label><input type="text" name="due_label" placeholder="TODAY · 18:00" /></div>
          <div class="field">
            <label>State</label>
            <select name="state"><option value="due">Due (Emerald)</option><option value="urgent">Urgent (Crimson)</option><option value="upcoming">Upcoming (Slate)</option></select>
          </div>
        <?php elseif ($type === 'calendar'): ?>
          <div class="field"><label>Event Date</label><input type="date" name="event_date" value="<?= date('Y-m-d') ?>" required /></div>
          <div class="field"><label>Start Time (24h)</label><input type="text" name="start_time" placeholder="14:00 or blank for All Day" /></div>
          <div class="field">
            <label>Accent</label>
            <select name="accent"><option value="cyan">Cyan</option><option value="emerald">Emerald</option><option value="violet">Violet</option><option value="amber">Amber</option></select>
          </div>
        <?php endif; ?>
      </div>
      <div><button type="submit" class="btn btn-emerald btn-sm">+ Add Item</button></div>
    </form>

    <div class="item-list">
      <?php if (empty($items)): ?>
        <p class="field-hint" style="padding:12px 0;">No items added to this widget yet.</p>
      <?php else: ?>
        <?php foreach ($items as $it): ?>
          <div class="item-row <?= ((int)$it['completed'] === 1 || $it['state'] === 'done') ? 'done' : '' ?>">
            <div style="min-width:0; flex:1;">
              <strong><?= Helpers::e((string)$it['title']) ?></strong>
              <div style="font-size:10.5px; color:#647078; margin-top:2px;">
                <?php if ($type === 'todos'): ?>
                  <?= Helpers::e(strtoupper((string)$it['priority'])) ?>
                  <?= $it['category'] ? (' · ' . Helpers::e((string)$it['category'])) : '' ?>
                  <?= $it['due_label'] ? (' · ' . Helpers::e((string)$it['due_label'])) : '' ?>
                <?php elseif ($type === 'reminders'): ?>
                  <?= Helpers::e(strtoupper((string)$it['state'])) ?>
                  <?= $it['due_label'] ? (' · ' . Helpers::e((string)$it['due_label'])) : '' ?>
                  <?= $it['subtitle'] ? (' · ' . Helpers::e((string)$it['subtitle'])) : '' ?>
                <?php else: ?>
                  <?= Helpers::e((string)$it['event_date']) ?> · <?= $it['start_time'] ? Helpers::e((string)$it['start_time']) : 'ALL DAY' ?>
                <?php endif; ?>
              </div>
            </div>
            <div style="display:flex; gap:6px;">
              <?php if ($type !== 'calendar'): ?>
                <form method="post" action="/widgets/<?= (int)$widget['id'] ?>/items/<?= (int)$it['id'] ?>/toggle">
                  <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
                  <button type="submit" class="btn btn-sm"><?= ((int)$it['completed'] === 1 || $it['state'] === 'done') ? 'Reopen' : 'Done' ?></button>
                </form>
              <?php endif; ?>
              <form method="post" action="/widgets/<?= (int)$widget['id'] ?>/items/<?= (int)$it['id'] ?>/delete">
                <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
                <button type="submit" class="btn btn-sm btn-danger">×</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </section>
<?php endif; ?>
