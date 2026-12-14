/* ==========================================================================
   myvyu v2 Admin UI Helpers (Copy URL, Widget Refresh, Geocode, Layout Slots)
   ========================================================================== */

(function () {
  'use strict';

  // Copy display / rotation link buttons
  document.querySelectorAll('[data-copy-target]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const id = btn.getAttribute('data-copy-target');
      const input = document.getElementById(id);
      if (!input) return;
      try { await navigator.clipboard.writeText(input.value); }
      catch (e) { input.select(); document.execCommand('copy'); }
      const orig = btn.textContent;
      btn.textContent = 'Copied';
      setTimeout(() => { btn.textContent = orig; }, 1500);
    });
  });

  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

  // Live per-widget test & cache refresh buttons
  document.querySelectorAll('[data-refresh-widget]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const wid = btn.getAttribute('data-refresh-widget');
      const out = document.getElementById('w-res-' + wid);
      if (!out) return;
      out.className = 'test-result show';
      out.textContent = 'Refreshing live widget data & cache...';
      try {
        const res = await fetch('/api/refresh-widget/' + encodeURIComponent(wid), {
          method: 'POST',
          headers: { 'X-CSRF-Token': csrfToken },
          cache: 'no-store',
        });
        const json = await res.json();
        out.className = 'test-result show ' + (json.ok ? 'ok' : 'err');
        out.textContent = json.summary || (json.ok ? 'Widget refreshed' : 'Widget error');
      } catch (e) {
        out.className = 'test-result show err';
        out.textContent = 'Request failed: ' + e.message;
      }
    });
  });

  // Weather city geocoding helper (for both weather and weather_hud widgets)
  const geoBtn = document.getElementById('btn-geo-search');
  const geoInput = document.getElementById('geo-query');
  const geoBox = document.getElementById('geo-results');
  const hudLocArea = document.getElementById('hud-locations-text');

  async function runGeoSearch() {
    if (!geoInput || !geoBox) return;
    const q = geoInput.value.trim();
    if (q.length < 2) return;
    geoBox.className = 'geo-results show';
    geoBox.innerHTML = '<div class="geo-item">Searching Open-Meteo geocoder...</div>';
    try {
      const res = await fetch('/api/geocode?q=' + encodeURIComponent(q), {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrfToken },
        cache: 'no-store',
      });
      const json = await res.json();
      const rows = json.results || [];
      if (!rows.length) {
        geoBox.innerHTML = '<div class="geo-item">No matching cities found.</div>';
        return;
      }
      geoBox.innerHTML = rows.map((r, i) => `
        <div class="geo-item" data-gidx="${i}">
          <span><strong>${esc(r.name)}</strong> ${r.region ? '· ' + esc(r.region) : ''}</span>
          <span style="font-family:var(--hd-font-mono);font-size:11px;color:#55636c;">${r.latitude}, ${r.longitude} · ${esc(r.timezone)}</span>
        </div>
      `).join('');

      geoBox.querySelectorAll('.geo-item').forEach((el) => {
        el.addEventListener('click', () => {
          const item = rows[Number(el.dataset.gidx)];
          if (!item) return;
          if (hudLocArea) {
            const line = `${item.name} | ${item.latitude} | ${item.longitude} | ${item.timezone} | ${item.elevation_ft} | LOCAL STATION`;
            hudLocArea.value = (hudLocArea.value.trim() ? hudLocArea.value.trim() + '\n' : '') + line;
          } else {
            setVal('wx-city', item.name);
            setVal('wx-region', item.region);
            setVal('wx-lat', item.latitude);
            setVal('wx-lon', item.longitude);
            setVal('wx-elev', item.elevation_ft);
            setVal('wx-tz', item.timezone);
            const nameInput = document.getElementById('w-name');
            if (nameInput && !nameInput.value.trim()) {
              nameInput.value = `Weather — ${item.name}`;
            }
          }
          geoBox.className = 'geo-results';
        });
      });
    } catch (e) {
      geoBox.innerHTML = '<div class="geo-item">Geocoding lookup failed.</div>';
    }
  }

  function setVal(id, val) {
    const el = document.getElementById(id);
    if (el) el.value = val ?? '';
  }

  function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
  }

  if (geoBtn) geoBtn.addEventListener('click', runGeoSearch);
  if (geoInput) {
    geoInput.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') { e.preventDefault(); runGeoSearch(); }
    });
  }

  // Interactive Layout Slot Builder on Page Form
  const layoutDataEl = document.getElementById('myvyu-layout-builder-data');
  const slotGridEl = document.getElementById('slot-builder-grid');
  const layoutCards = document.querySelectorAll('[data-pick-layout]');
  const layoutInput = document.getElementById('input-layout-id');

  if (layoutDataEl && slotGridEl && layoutInput) {
    const meta = JSON.parse(layoutDataEl.textContent || '{}');
    const layouts = meta.layouts || {};
    const widgets = meta.widgets || [];
    const widgetMeta = meta.widgetMeta || {};
    const existingSlots = meta.existingSlots || {};
    const rotationContext = meta.rotationContext || [];
    const pageOrientNotice = document.getElementById('page-orientation-notice');

    // Remind (never block) when the chosen layout's orientation differs from other pages
    // in a playlist this page belongs to.
    function refreshPageOrientationNotice(orient) {
      if (!pageOrientNotice) return;
      const names = rotationContext
        .filter((rc) => orient !== 'any' && (rc.others || []).some((o) => o !== orient))
        .map((rc) => rc.name);
      pageOrientNotice.hidden = names.length === 0;
      const list = pageOrientNotice.querySelector('[data-notice-rotations]');
      if (list) list.textContent = names.join(', ');
      const verb = pageOrientNotice.querySelector('[data-notice-verb]');
      if (verb) verb.textContent = names.length > 1 ? 'have' : 'has';
    }

    // When switching layouts, a slot with no assignment of its own inherits the widget from
    // its counterpart (mirrored landscape variants, and landscape <-> portrait equivalents).
    const SLOT_ALIASES = {
      left_rail: ['right_rail', 'lower_rail'],
      right_rail: ['left_rail', 'lower_rail'],
      left_top: ['right_top', 'lower_left'],
      right_top: ['left_top', 'lower_left'],
      left_bottom: ['right_bottom', 'lower_right'],
      right_bottom: ['left_bottom', 'lower_right'],
      main_right: ['main_left', 'main_stage', 'full'],
      main_left: ['main_right', 'main_stage', 'full'],
      main_stage: ['main_left', 'main_right', 'full'],
      stage_main: ['full'],
      full: ['main_left', 'main_right', 'main_stage', 'stage_main'],
      lower_rail: ['right_rail', 'left_rail'],
      lower_left: ['right_top', 'left_top'],
      lower_right: ['right_bottom', 'left_bottom'],
    };

    function renderSlotBuilder(layoutId) {
      const lay = layouts[layoutId];
      if (!lay) return;
      layoutInput.value = layoutId;
      layoutCards.forEach((c) => c.classList.toggle('active', c.getAttribute('data-pick-layout') === layoutId));
      refreshPageOrientationNotice(lay.orientation || 'landscape');

      const entries = Object.entries(lay.slots || {});
      slotGridEl.innerHTML = entries.map(([slotKey, spec]) => {
        const aliasKey = (SLOT_ALIASES[slotKey] || []).find((k) => Number(existingSlots[k]?.widget_id || 0) > 0);
        const current = existingSlots[slotKey] || (aliasKey ? existingSlots[aliasKey] : null) || {};
        const currentWid = Number(current.widget_id || 0);
        const currentMode = current.slot_config?.mode || 'auto';

        const compatible = widgets.filter((w) => {
          const wm = widgetMeta[w.type] || {};
          return Array.isArray(wm.compatible_sizes) && wm.compatible_sizes.includes(spec.size);
        });

        const selectedWidget = compatible.find((w) => Number(w.id) === currentWid);
        const getModesForSlot = (wtype) => {
          if (!wtype || !widgetMeta[wtype]) return { auto: 'Auto-adapt' };
          const bySize = widgetMeta[wtype].slot_modes_by_size || {};
          return bySize[spec.size] || widgetMeta[wtype].slot_modes || { auto: 'Auto-adapt' };
        };
        const modeMap = selectedWidget ? getModesForSlot(selectedWidget.type) : { auto: 'Auto-adapt' };
        const safeMode = Object.prototype.hasOwnProperty.call(modeMap, currentMode) ? currentMode : 'auto';

        const isPortrait = lay.orientation === 'portrait';
        const sizeNote = {
          strip: 'Single-line footer bar (~32px tall)',
          wide: 'Compact header slot (left/right half)',
          banner: 'Full-width horizontal top banner',
          panel: isPortrait ? 'Side-by-side lower panel' : 'Half-height side panel',
          tall: isPortrait ? 'Full-width lower editorial panel' : 'Full-height vertical column',
          hero: 'Primary main stage',
          full_stage: isPortrait ? 'Tall upper showcase stage' : 'Full-height dedicated showcase stage',
          full_page: 'The entire screen',
        }[spec.size] || '';

        return `
          <div class="slot-card" data-slot-box="${esc(slotKey)}" data-slot-size="${esc(spec.size)}">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:4px;">
              <strong style="font-size:13px;">${esc(spec.label)}</strong>
              <div style="display:flex; gap:4px;">
                <span class="badge badge-cyan">${esc(spec.size.toUpperCase())}</span>
                <span class="badge badge-muted">${esc(spec.surface.toUpperCase())}</span>
              </div>
            </div>
            ${sizeNote ? `<div class="field-hint" style="margin:0 0 8px;">${esc(sizeNote)} · ${compatible.length} compatible widget(s)</div>` : ''}
            <div class="form-grid" style="gap:10px;">
              <div class="field">
                <label>Assigned Widget</label>
                <select name="slot_widget[${esc(slotKey)}]" data-slot-select="${esc(slotKey)}">
                  <option value="">— Empty Slot —</option>
                  ${compatible.map((w) => {
                    const wm = widgetMeta[w.type] || {};
                    return `<option value="${w.id}" data-wtype="${esc(w.type)}" ${Number(w.id) === currentWid ? 'selected' : ''}>[${esc(wm.badge || w.type)}] ${esc(w.name)}</option>`;
                  }).join('')}
                </select>
              </div>
              <div class="field">
                <label>Slot Display Mode</label>
                <select name="slot_mode[${esc(slotKey)}]" data-mode-select="${esc(slotKey)}">
                  ${Object.entries(modeMap).map(([mk, ml]) => `<option value="${esc(mk)}" ${mk === safeMode ? 'selected' : ''}>${esc(ml)}</option>`).join('')}
                </select>
              </div>
            </div>
          </div>
        `;
      }).join('');

      // Update mode dropdown when widget changes (filtered strictly to this slot's size)
      slotGridEl.querySelectorAll('[data-slot-select]').forEach((sel) => {
        sel.addEventListener('change', () => {
          const sk = sel.getAttribute('data-slot-select');
          const box = sel.closest('[data-slot-size]');
          const slotSize = box ? box.getAttribute('data-slot-size') : '';
          const opt = sel.options[sel.selectedIndex];
          const wtype = opt ? opt.getAttribute('data-wtype') : '';
          const modeSel = slotGridEl.querySelector(`[data-mode-select="${sk}"]`);
          const bySize = (wtype && widgetMeta[wtype]?.slot_modes_by_size) ? widgetMeta[wtype].slot_modes_by_size : {};
          const modes = (slotSize && bySize[slotSize]) ? bySize[slotSize] : ((wtype && widgetMeta[wtype]?.slot_modes) ? widgetMeta[wtype].slot_modes : { auto: 'Auto-adapt' });
          if (modeSel) {
            modeSel.innerHTML = Object.entries(modes).map(([mk, ml]) => `<option value="${esc(mk)}">${esc(ml)}</option>`).join('');
          }
          existingSlots[sk] = { widget_id: Number(sel.value) || 0, slot_config: { mode: 'auto' } };
        });
      });
    }

    layoutCards.forEach((c) => {
      c.addEventListener('click', () => renderSlotBuilder(c.getAttribute('data-pick-layout')));
    });

    renderSlotBuilder(layoutInput.value || 'fusion_briefing');
  }

  // Rotation Slide Row Adder
  const addSlideBtn = document.getElementById('btn-add-slide');
  const slideRowsEl = document.getElementById('rotation-slide-rows');
  const slideTpl = document.getElementById('rotation-slide-template');
  const orientNotice = document.getElementById('rotation-orientation-notice');
  if (addSlideBtn && slideRowsEl && slideTpl) {
    addSlideBtn.addEventListener('click', () => {
      const wrap = document.createElement('div');
      wrap.innerHTML = slideTpl.innerHTML.trim();
      const row = wrap.firstElementChild;
      if (row) {
        slideRowsEl.appendChild(row);
        bindSlideRow(row);
        refreshOrientation();
      }
    });
    slideRowsEl.querySelectorAll('.slide-edit-row').forEach(bindSlideRow);
    refreshOrientation();
    window.addEventListener('pageshow', refreshOrientation);
  }

  function bindSlideRow(row) {
    const del = row.querySelector('[data-remove-slide]');
    if (del) del.addEventListener('click', () => { row.remove(); refreshOrientation(); });
    const sel = row.querySelector('[data-slide-page]');
    if (sel) sel.addEventListener('change', refreshOrientation);
  }

  // Keep each row's orientation chip in sync, and show the reminder while the playlist
  // mixes landscape and portrait pages. Saving is never blocked.
  function refreshOrientation() {
    if (!slideRowsEl) return;
    const seen = new Set();
    slideRowsEl.querySelectorAll('.slide-edit-row').forEach((row) => {
      const sel = row.querySelector('[data-slide-page]');
      const opt = sel && sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex] : null;
      const chip = row.querySelector('[data-slide-orient]');
      if (!opt) {
        if (chip) chip.hidden = true;
        return;
      }
      const attr = opt.getAttribute('data-orientation');
      const orient = attr === 'portrait' || attr === 'any' ? attr : 'landscape';
      if (orient !== 'any') seen.add(orient);
      if (chip) {
        chip.hidden = false;
        chip.textContent = { portrait: 'Portrait', any: 'Either' }[orient] || 'Landscape';
        chip.classList.toggle('badge-violet', orient === 'portrait');
        chip.classList.toggle('badge-muted', orient === 'any');
        chip.classList.toggle('badge-cyan', orient === 'landscape');
      }
    });
    if (orientNotice) orientNotice.hidden = seen.size < 2;
  }
})();
