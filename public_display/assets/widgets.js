/* ==========================================================================
   myvyu v2 — Adaptive Slot Widget Renderer
   Renders all 9 widget types dynamically according to slot size & surface
   ========================================================================== */

(function () {
  'use strict';

  function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
  }

  // Allow only basic inline formatting tags (<strong>, <em>, <br>) with zero attributes
  function safeRichLine(s) {
    return esc(s)
      .replace(/&lt;(\/?(?:strong|em|b|i))&gt;/gi, '<$1>')
      .replace(/&lt;br\s*\/?&gt;/gi, '<br/>');
  }

  const WidgetEngine = {
    state: null,
    hudState: {},   // per-slot active city/hour/units state
    cycleTickIdx: 0,
    cycleStart: performance.now(),
    CYCLE_MS: 9000,

    mount(initialData) {
      this.state = initialData;
      this.renderAll();
      this.watchFit();

      // Update clocks every 500ms
      setInterval(() => this.tickClocks(), 500);

      // Calm ambient focus cycle across cycling widgets (respects global motion settings)
      const loop = (now) => {
        const motion = window.MyVyuDisplay?.appearance?.motion || this.state?.appearance?.motion || {};
        const enabled = motion.enable_widget_cycle !== false && motion.motion_speed !== 'reduced';
        if (!enabled) {
          this.cycleStart = now;
          document.querySelectorAll('.w-cycle-bar').forEach((bar) => {
            bar.style.width = '0%';
          });
          requestAnimationFrame(loop);
          return;
        }
        const cycleMs = motion.motion_speed === 'slow' ? 14000 : (motion.motion_speed === 'crisp' ? 6500 : this.CYCLE_MS);
        const elapsed = now - this.cycleStart;
        const pct = Math.min(100, (elapsed / cycleMs) * 100);
        document.querySelectorAll('.w-cycle-bar').forEach((bar) => {
          bar.style.width = pct.toFixed(1) + '%';
        });
        if (elapsed >= cycleMs) {
          this.cycleStart = now;
          this.cycleTickIdx++;
          this.advanceCycles();
        }
        requestAnimationFrame(loop);
      };
      requestAnimationFrame(loop);
    },

    update(freshData) {
      this.state = freshData;
      const root = document.getElementById('wall-viewport');
      const wxOv = window.MyVyuDisplay?.appearance?.motion?.weather_override;
      if (root && (!wxOv || wxOv === 'auto') && freshData.page?.mood) {
        root.setAttribute('data-mood', freshData.page.mood);
      }
      this.renderAll();
    },

    renderAll() {
      const slots = this.state?.slots || {};
      const theme = this.state?.page?.theme || 'night-slate';
      Object.entries(slots).forEach(([slotKey, slotObj]) => {
        const el = document.querySelector(`.hd-slot[data-slot="${slotKey}"]`);
        if (!el) return;
        if (!slotObj) {
          el.innerHTML = '';
          return;
        }
        try {
          this.renderSlot(el, slotObj, theme);
        } catch (err) {
          console.error('[myvyu] slot render error:', slotKey, err);
          el.innerHTML = `<div class="slot-empty-placeholder">WIDGET RENDER ERROR</div>`;
        }
      });
      this.tickClocks();
      this.scheduleFit();
    },

    /* ==================== OVERFLOW FIT ====================
       Rows that would be sliced by the bottom edge of their panel are hidden whole
       instead, so tight slots (small screens, Content Scale, long feeds) show fewer
       complete items rather than a half-cut last row. The first row of each list and
       the currently highlighted row always stay visible. */
    FIT_ITEM_SELECTOR: [
      '.w-ed-line', '.w-ag-row', '.ev-item', '.w-wire-item', '.w-news-rail-item',
      '.w-todo-row', '.w-rem-row', '.w-day-card', '.w-mkt-row', '.w-mkt-card',
      '.w-tr-row', '.w-tr-card', '.w-wclk-card', '.w-wclk-station',
    ].join(','),

    watchFit() {
      const later = () => this.scheduleFit();
      window.addEventListener('resize', later);
      document.addEventListener('transitionend', later, true);
      document.addEventListener('load', (e) => {
        if (e.target && e.target.tagName === 'IMG') later();
      }, true);
      if (document.fonts && document.fonts.ready) document.fonts.ready.then(later).catch(() => {});
    },

    scheduleFit() {
      if (this._fitRaf) return;
      this._fitRaf = requestAnimationFrame(() => {
        this._fitRaf = 0;
        this.fitSlots();
      });
    },

    fitRow(bar) {
      const chips = Array.from(bar.children);
      if (chips.length < 2) return;
      chips.forEach((c) => c.classList.remove('is-fit-dropped'));
      const squeezed = (c) => c.scrollWidth > c.clientWidth + 1;
      for (let k = chips.length - 1; k > 0 && chips.some((c) => !c.classList.contains('is-fit-dropped') && squeezed(c)); k--) {
        chips[k].classList.add('is-fit-dropped');
      }
    },

    fitSlots() {
      document.querySelectorAll('.hd-slot').forEach((slot) => this.fitSlot(slot));
    },

    fitSlot(slot) {
      // Hero news stage: flag short stages so CSS can trim the title / excerpt, and drop
      // the excerpt on any story whose text still doesn't fit (long titles, large text).
      slot.querySelectorAll('.w-news-stage').forEach((stage) => {
        const h = stage.offsetHeight;
        const room = h < 190 ? 'cramped' : (h < 300 ? 'tight' : 'roomy');
        stage.querySelectorAll('.w-news-slide').forEach((slide) => {
          if (slide.dataset.room !== room) slide.dataset.room = room;
          const body = slide.querySelector('.w-news-stage-body');
          if (room !== 'cramped' && body && body.scrollHeight > body.clientHeight + 1) {
            slide.dataset.room = 'cramped';
          }
        });
      });
      // Single-line strips (footer/header transit, markets): drop trailing chips that would
      // otherwise be squeezed until their text is cut mid-word.
      slot.querySelectorAll('.w-strip-bar:not(.w-ticker-wrap)').forEach((bar) => this.fitRow(bar));
      const items = slot.querySelectorAll(this.FIT_ITEM_SELECTOR);
      if (!items.length) return;
      const clipCache = new Map();
      const clipBottomFor = (parent) => {
        if (clipCache.has(parent)) return clipCache.get(parent);
        let bottom = Infinity;
        for (let el = parent; el; el = el.parentElement) {
          const cs = getComputedStyle(el);
          if (cs.overflowY !== 'visible') {
            bottom = Math.min(bottom, el.getBoundingClientRect().bottom - (parseFloat(cs.borderBottomWidth) || 0));
          }
          if (el === slot) break;
        }
        clipCache.set(parent, bottom);
        return bottom;
      };
      items.forEach((item) => {
        const parent = item.parentElement;
        if (!parent) return;
        const isLead = parent.firstElementChild === item || item.classList.contains('active');
        const clipped = !isLead && item.getBoundingClientRect().bottom > clipBottomFor(parent) + 1;
        item.classList.toggle('is-fit-clipped', clipped);
      });
    },

    renderSlot(el, slotObj, theme) {
      const type = slotObj.widget.type;
      // A full page slot renders as a full stage
      const size = slotObj.size === 'full_page' ? 'full_stage' : slotObj.size;
      const surface = slotObj.surface;
      const mode = slotObj.mode || 'auto';
      const data = slotObj.data || {};
      const isGlass = theme === 'daylight-glass';
      el.setAttribute('data-slot-size', size || '');

      switch (type) {
        case 'clock_horizon':
          this.renderClock(el, slotObj, size, mode);
          break;
        case 'weather':
          this.renderWeather(el, slotObj, size, surface, mode, isGlass);
          break;
        case 'weather_hud':
          this.renderWeatherHud(el, slotObj);
          break;
        case 'calendar':
          this.renderCalendar(el, slotObj, size, mode);
          break;
        case 'headlines':
          this.renderHeadlines(el, slotObj, size, mode);
          break;
        case 'todos':
          this.renderTodos(el, slotObj, size);
          break;
        case 'reminders':
          this.renderReminders(el, slotObj, size);
          break;
        case 'transit':
          this.renderTransit(el, slotObj, size, mode);
          break;
        case 'markets':
          this.renderMarkets(el, slotObj, size, mode);
          break;
        case 'world_clocks':
          this.renderWorldClocks(el, slotObj, size);
          break;
        case 'photo_frame':
          this.renderPhotoFrame(el, slotObj, size);
          break;
        case 'custom_html':
          this.renderCustomHtml(el, slotObj);
          break;
        case 'notes':
          this.renderNotes(el, slotObj, size);
          break;
        default:
          el.innerHTML = `<div class="slot-empty-placeholder">${esc(type)}</div>`;
      }
    },

    /* ==================== 1. CLOCK HORIZON ==================== */
    renderClock(el, slotObj, size, mode) {
      const d = slotObj.data || {};
      const p = this.state.page;
      const isBanner = size === 'banner';
      const isStrip = size === 'strip';
      const isHero = size === 'hero' || size === 'tall' || size === 'full_stage';
      const isPanel = size === 'panel';
      const cls = ['w-clock', isBanner ? 'is-banner' : '', isStrip ? 'is-strip' : '', isHero ? 'is-hero' : '', isPanel ? 'is-panel' : ''].filter(Boolean).join(' ');
      const kicker = d.kicker || `WEEK ${this.state.now.week_num} · ${p.title.toUpperCase()}`;
      const sub = p.subtitle || d.subtitle || p.title;
      const tz = d.timezone || p.timezone;
      const fmt = d.clock_format || '24h';

      if (isHero) {
        el.innerHTML = `
          <div class="${cls}" data-clk-tz="${esc(tz)}" data-clk-fmt="${esc(fmt)}">
            <div class="w-clk-hero-top">
              <div class="w-clk-kicker">${esc(kicker)}</div>
              <div class="w-clk-kicker" data-clk-daymeta>WEEK ${esc(this.state.now.week_num)} · ${esc(tz)}</div>
            </div>
            <div class="w-clk-hero-center">
              <div class="w-clk-hero-time">
                <span data-clk-hh>${esc(d.hh || this.state.now.hh)}</span><span class="clock-colon">:</span><span data-clk-mm>${esc(d.mm || this.state.now.mm)}</span><span class="w-clk-sec" data-clk-ss>00</span><span class="w-clk-ampm" data-clk-ampm></span>
              </div>
              <h1 class="w-clk-date" data-clk-date>${esc(d.date_header || this.state.now.date_header)}</h1>
              <div class="w-clk-subrow">
                <i class="pulse-dot" aria-hidden="true"></i>
                <span class="w-clk-sub">${esc(sub)}</span>
              </div>
            </div>
            <div class="w-clk-daybar-wrap">
              <div class="w-clk-daybar-head">
                <span>DAYLIGHT HORIZON</span>
                <span data-clk-pct>0% OF DAY</span>
              </div>
              <div class="w-clk-daybar-track">
                <div class="w-clk-daybar-fill" data-clk-dayfill style="width:50%;"></div>
                <span class="w-clk-daybar-dot" data-clk-daydot style="left:50%;"></span>
              </div>
              <div class="w-clk-daybar-ticks">
                <span>00:00</span><span>06:00</span><span>12:00</span><span>18:00</span><span>24:00</span>
              </div>
            </div>
          </div>
        `;
        return;
      }

      if (isPanel) {
        el.innerHTML = `
          <div class="${cls}" data-clk-tz="${esc(tz)}" data-clk-fmt="${esc(fmt)}">
            <div class="w-clk-kicker">${esc(kicker)}</div>
            <div class="w-clk-panel-time">
              <i class="pulse-dot" aria-hidden="true"></i>
              <span data-clk-hh>${esc(d.hh || this.state.now.hh)}</span><span class="clock-colon">:</span><span data-clk-mm>${esc(d.mm || this.state.now.mm)}</span><span class="w-clk-sec" data-clk-ss>00</span><span class="w-clk-ampm" data-clk-ampm></span>
            </div>
            <h1 class="w-clk-date" data-clk-date>${esc(d.date_header || this.state.now.date_header)}</h1>
            <div class="w-clk-sub">${esc(sub)}</div>
            <div class="w-clk-daybar-track" style="margin-top:8px;">
              <div class="w-clk-daybar-fill" data-clk-dayfill style="width:50%;"></div>
            </div>
          </div>
        `;
        return;
      }

      if (isStrip) {
        el.innerHTML = `
          <div class="w-strip-bar" data-clk-tz="${esc(tz)}" data-clk-fmt="${esc(fmt)}">
            <span class="transit-chip">
              <span class="transit-badge" data-clk-date>${esc(d.date_header || this.state.now.date_header)}</span>
              <span class="w-strip-txt">${esc(sub)}</span>
              <span class="transit-eta"><span data-clk-hh>${esc(d.hh || this.state.now.hh)}</span>:<span data-clk-mm>${esc(d.mm || this.state.now.mm)}</span> <span data-clk-ampm></span></span>
            </span>
          </div>
        `;
        return;
      }

      el.innerHTML = `
        <div class="${cls}" data-clk-tz="${esc(tz)}" data-clk-fmt="${esc(fmt)}">
          <div>
            <div class="w-clk-kicker">${esc(kicker)}</div>
            <h1 class="w-clk-date" data-clk-date>${esc(d.date_header || this.state.now.date_header)}</h1>
          </div>
          <div class="w-clk-subrow">
            <span class="w-clk-sub">${esc(sub)}</span>
            <span class="w-clk-time">
              <i class="pulse-dot" aria-hidden="true"></i>
              <span data-clk-hh>${esc(d.hh || this.state.now.hh)}</span><span class="clock-colon">:</span><span data-clk-mm>${esc(d.mm || this.state.now.mm)}</span><span class="w-clk-ampm" data-clk-ampm></span>
            </span>
          </div>
        </div>
      `;
    },

    tickClocks() {
      const now = new Date();
      document.querySelectorAll('[data-clk-tz]').forEach((box) => {
        const tz = box.getAttribute('data-clk-tz') || 'UTC';
        const fmt = box.getAttribute('data-clk-fmt') || '24h';
        try {
          const parts = new Intl.DateTimeFormat('en-US', {
            timeZone: tz,
            hour: '2-digit', minute: '2-digit', second: '2-digit', weekday: 'long', month: '2-digit', day: '2-digit',
            hour12: fmt === '12h',
          }).formatToParts(now);
          const m = {};
          parts.forEach((p) => { m[p.type] = p.value; });
          const hh = box.querySelector('[data-clk-hh]');
          const mm = box.querySelector('[data-clk-mm]');
          const ss = box.querySelector('[data-clk-ss]');
          const ap = box.querySelector('[data-clk-ampm]');
          const dt = box.querySelector('[data-clk-date]');
          if (hh && m.hour) hh.textContent = m.hour;
          if (mm && m.minute) mm.textContent = m.minute;
          if (ss && m.second) ss.textContent = ':' + m.second;
          if (ap) ap.textContent = m.dayPeriod ? m.dayPeriod.toUpperCase() : '';
          if (dt && m.weekday && m.month && m.day) dt.textContent = `${m.weekday.toUpperCase()} ${m.month}.${m.day}`;

          // Update 24h day progress bar if present
          const fill = box.querySelector('[data-clk-dayfill]');
          const dot = box.querySelector('[data-clk-daydot]');
          const pctEl = box.querySelector('[data-clk-pct]');
          if (fill || dot || pctEl) {
            const p24 = new Intl.DateTimeFormat('en-US', { timeZone: tz, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(now);
            const h24 = Number(p24.find(x => x.type === 'hour')?.value || 0);
            const m24 = Number(p24.find(x => x.type === 'minute')?.value || 0);
            const pct = Math.max(0, Math.min(100, ((h24 * 60 + m24) / 1440) * 100));
            if (fill) fill.style.width = pct.toFixed(1) + '%';
            if (dot) dot.style.left = pct.toFixed(1) + '%';
            if (pctEl) pctEl.textContent = `${Math.round(pct)}% OF DAY`;
          }
        } catch (e) {}
      });

      // Tick World Clocks widgets (digital + live SVG analog clock hands + 24h solar bar)
      document.querySelectorAll('[data-wclk-tz]').forEach((card) => {
        const tz = card.getAttribute('data-wclk-tz') || 'UTC';
        const fmt = card.getAttribute('data-wclk-fmt') || '24h';
        try {
          const tStr = new Intl.DateTimeFormat('en-US', {
            timeZone: tz, hour: '2-digit', minute: '2-digit', hour12: fmt === '12h',
          }).format(now);
          const p24 = new Intl.DateTimeFormat('en-US', { timeZone: tz, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' }).formatToParts(now);
          const h24 = Number(p24.find(x => x.type === 'hour')?.value || 0);
          const m24 = Number(p24.find(x => x.type === 'minute')?.value || 0);
          const s24 = Number(p24.find(x => x.type === 'second')?.value || 0);
          const dayStr = new Intl.DateTimeFormat('en-US', { timeZone: tz, weekday: 'short', month: 'short', day: '2-digit' }).format(now).toUpperCase();
          const tzShort = new Intl.DateTimeFormat('en-US', { timeZone: tz, timeZoneName: 'short' }).formatToParts(now).find(p => p.type === 'timeZoneName')?.value || '';
          const isDay = h24 >= 6 && h24 < 19;

          const timeEl = card.querySelector('[data-wclk-time]');
          const dayEl = card.querySelector('[data-wclk-day]');
          const metaEl = card.querySelector('[data-wclk-meta]');
          const tzEl = card.querySelector('[data-wclk-tzshort]');
          if (timeEl) timeEl.textContent = tStr;
          if (dayEl) dayEl.textContent = isDay ? 'DAY' : 'NIGHT';
          if (metaEl) metaEl.textContent = `${dayStr}${tzShort ? ' · ' + tzShort : ''}`;
          if (tzEl) tzEl.textContent = tzShort;
          card.setAttribute('data-solar', isDay ? 'day' : 'night');

          // Rotate SVG analog hands if present
          const hHand = card.querySelector('[data-hand="h"]');
          const mHand = card.querySelector('[data-hand="m"]');
          const sHand = card.querySelector('[data-hand="s"]');
          if (hHand) hHand.setAttribute('transform', `rotate(${((h24 % 12) * 30 + m24 * 0.5).toFixed(1)} 50 50)`);
          if (mHand) mHand.setAttribute('transform', `rotate(${(m24 * 6 + s24 * 0.1).toFixed(1)} 50 50)`);
          if (sHand) sHand.setAttribute('transform', `rotate(${(s24 * 6).toFixed(1)} 50 50)`);

          // Update 24h daylight bar
          const pct = Math.max(0, Math.min(100, ((h24 * 60 + m24) / 1440) * 100));
          const bar = card.querySelector('[data-wclk-fill]');
          const dot = card.querySelector('[data-wclk-dot]');
          if (bar) bar.style.width = pct.toFixed(1) + '%';
          if (dot) dot.style.left = pct.toFixed(1) + '%';
        } catch (e) {}
      });

      const line = document.getElementById('second-hairline');
      if (line) {
        const sec = now.getSeconds() + now.getMilliseconds() / 1000;
        line.style.width = ((sec / 60) * 100).toFixed(2) + '%';
      }
    },

    /* ==================== 2. ADAPTIVE WEATHER ==================== */
    renderWeather(el, slotObj, size, surface, mode, isGlass) {
      const wx = slotObj.data;
      if (!wx || !wx.current) {
        el.innerHTML = `<div class="slot-empty-placeholder">WEATHER OFFLINE</div>`;
        return;
      }

      // Resolve effective adaptive view mode (strictly coerced so strip/banner/wide never spill)
      let eff = mode;
      if (size === 'strip') {
        eff = 'strip';
      } else if (size === 'banner') {
        eff = mode === 'compact' ? 'compact' : 'banner';
      } else if (size === 'wide') {
        eff = mode === 'compact' ? 'compact' : 'horizon';
      } else if (eff === 'auto') {
        if (size === 'full_stage') eff = 'hud';
        else if (surface === 'paper') eff = 'brief';
        else eff = 'forecast_7d';
      } else if (eff === 'hud' && size !== 'full_stage') {
        eff = 'forecast_7d';
      }

      if (eff === 'hud') {
        this.renderWeatherHud(el, {
          slot_key: slotObj.slot_key,
          data: { units: wx.units || 'F', locations: [wx] },
        });
        return;
      }

      const u = wx.units === 'C' ? 'C' : 'F';
      const cur = wx.current;
      const temp = u === 'C' ? cur.temp_c : cur.temp_f;
      const hi = u === 'C' ? cur.hi_c : cur.hi_f;
      const lo = u === 'C' ? cur.lo_c : cur.lo_f;
      const wind = u === 'C' ? `${cur.wind_kmh} KM/H` : `${cur.wind_mph} MPH`;
      const stroke = (isGlass && surface !== 'dark-slate') || surface === 'paper' ? '#364047' : 'rgba(255,255,255,0.92)';

      if (eff === 'strip') {
        el.innerHTML = `
          <div class="w-strip-bar">
            <span class="transit-chip">
              <span class="transit-badge">${esc(wx.city.toUpperCase())}</span>
              <span class="w-strip-txt">${temp}°${u} · ${esc(cur.cond)}</span>
              <span class="transit-eta">H ${hi}° / L ${lo}° · ${esc(wind)}</span>
            </span>
          </div>
        `;
        return;
      }

      if (eff === 'banner') {
        const nextDays = (wx.daily || []).slice(1, 5);
        el.innerHTML = `
          <div class="w-wx-banner">
            <div class="w-wx-banner-left">
              <svg width="36" height="36" viewBox="0 0 44 44" fill="none" stroke="${stroke}" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" style="flex:none;">${MyVyuDisplay.weatherSvgInner(cur.icon, stroke)}</svg>
              <div class="w-wx-temp" style="font-size:calc(clamp(30px,2.8vmax,46px) * var(--mv-text-lg, 1));">${temp}°</div>
              <div style="min-width:0; overflow:hidden;">
                <div class="w-wx-cond">${esc(wx.city.toUpperCase())} · ${esc(cur.cond)}</div>
                <div class="w-wx-meta">H ${hi}° · L ${lo}° · PRECIP ${cur.precip_prob}% · WIND ${esc(wind)}</div>
              </div>
            </div>
            <div class="w-wx-banner-days">
              ${nextDays.map((d) => {
                const dHi = u === 'C' ? d.hi_c : d.hi_f;
                const dLo = u === 'C' ? d.lo_c : d.lo_f;
                return `
                  <div class="w-wx-bday">
                    <span class="w-wx-bday-d">${esc(d.dow)}</span>
                    <strong>${dHi}°</strong><span class="w-wx-bday-l">${dLo}°</span>
                  </div>
                `;
              }).join('')}
            </div>
          </div>
        `;
        return;
      }

      if (eff === 'compact') {
        el.innerHTML = `
          <div class="w-wx-compact">
            <div class="w-wx-compact-inner">
              <svg width="36" height="36" viewBox="0 0 44 44" fill="none" stroke="${stroke}" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">${MyVyuDisplay.weatherSvgInner(cur.icon, stroke)}</svg>
              <div class="w-wx-temp" style="font-size:calc(clamp(34px,3.1vmax,52px) * var(--mv-text-lg, 1));">${temp}°</div>
              <div>
                <div class="w-wx-cond">${esc(wx.city.toUpperCase())}</div>
                <div class="w-wx-meta">${esc(cur.cond)} · H ${hi}° L ${lo}°</div>
              </div>
            </div>
          </div>
        `;
        return;
      }

      if (eff === 'brief') {
        const brief = wx.brief || {};
        const peak = u === 'C' ? (brief.peak_c ?? hi) : (brief.peak_f ?? hi);
        const lines = brief.lines || [];
        const focusIdx = this.cycleTickIdx % Math.max(1, lines.length);
        el.innerHTML = `
          <div class="w-fill">
            <div class="w-ed-meta">
              <span>W01 · ${esc(wx.city.toUpperCase())} BRIEF</span>
              <div class="w-cycle-bar"></div>
            </div>
            <div class="w-ed-hero">
              <h2 class="w-ed-title">${esc(brief.headline || 'ATMOSPHERIC\nOUTLOOK')}</h2>
              <div class="w-ed-stat">
                <strong>${peak}°</strong>
                <div class="w-ed-stat-side"><span>DAY<br/>PEAK</span><span class="w-ed-tri"></span></div>
              </div>
            </div>
            <div class="w-ed-reading" data-cycle-group="brief">
              ${lines.map((ln, i) => `<p class="w-ed-line ${i === focusIdx ? 'focus' : ''}">${safeRichLine(ln)}</p>`).join('')}
            </div>
          </div>
        `;
        return;
      }

      if (eff === 'forecast_7d') {
        const daily = wx.daily || [];
        const wMin = wx.week_min_f ?? 30;
        const wMax = Math.max(wMin + 8, wx.week_max_f ?? 80);
        const activeDay = this.cycleTickIdx % Math.max(1, Math.min(7, daily.length));
        const showTallHero = size === 'tall' || size === 'hero' || slotObj.size === 'full_page';
        const activeMood = daily[activeDay]?.mood || cur.mood || 'clear';

        el.innerHTML = `
          <div class="w-fill w-wx-spread" data-wx-mood="${esc(activeMood)}" data-wx-sync-wall="${showTallHero ? '1' : '0'}">
            <div class="w-wx-mood-wash" aria-hidden="true"></div>
            ${showTallHero ? `
              <div class="w-wx-tall-top">
                <div class="w-wx-hero">
                  <svg width="46" height="46" viewBox="0 0 44 44" fill="none" stroke="${stroke}" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">${MyVyuDisplay.weatherSvgInner(cur.icon, stroke)}</svg>
                  <div class="w-wx-temp">${temp}°</div>
                </div>
                <div style="text-align:right;">
                  <div class="w-wx-cond">${esc(wx.city.toUpperCase())} · ${esc(cur.cond)}</div>
                  <div class="w-wx-meta">FEELS ${u === 'C' ? cur.feels_c : cur.feels_f}° · HUM ${cur.humidity}% · WIND ${esc(wind)}${cur.aqi !== null ? ' · AQI ' + cur.aqi : ''}</div>
                </div>
              </div>
            ` : ''}
            <div class="w-slate-head">
              <h2>${showTallHero ? '7-DAY FORECAST' : esc(wx.city.toUpperCase()) + ' · 7 DAYS'}</h2>
              <span class="w-slate-badge">${wx.rain_days || 0} RAIN DAY${(wx.rain_days || 0) === 1 ? '' : 'S'}</span>
            </div>
            <div class="w-days-list ${showTallHero ? 'is-expandable' : ''}" data-cycle-group="days">
              ${daily.slice(0, 7).map((d, i) => {
                const dLo = u === 'C' ? d.lo_c : d.lo_f;
                const dHi = u === 'C' ? d.hi_c : d.hi_f;
                const leftPct = Math.max(0, Math.min(92, Math.round(((d.lo_f - wMin) / (wMax - wMin)) * 100)));
                const widthPct = Math.max(10, Math.min(100 - leftPct, Math.round(((d.hi_f - d.lo_f) / (wMax - wMin)) * 100)));
                const dWind = u === 'C' ? `${d.wind_kmh ?? 0} KM/H ${d.wind_dir || ''}` : `${d.wind_mph ?? 0} MPH ${d.wind_dir || ''}`;
                const dPrecipAmt = u === 'C' ? `${d.precip_mm ?? 0} MM` : `${d.precip_in ?? 0} IN`;
                return `
                  <div class="w-day-card ${i === activeDay ? 'active' : ''}" data-day-mood="${esc(d.mood || 'clear')}" data-cycle-idx="${i}">
                    <div class="w-day-row">
                      <span class="w-dr-day">${i === 0 ? '<i class="w-dr-pulse"></i>' : ''}${esc(d.dow)}</span>
                      <svg width="20" height="20" viewBox="0 0 44 44" fill="none" stroke="${stroke}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${MyVyuDisplay.weatherSvgInner(d.icon, stroke)}</svg>
                      <span class="w-dr-cond">${esc(d.cond)}</span>
                      <span class="w-dr-prec ${d.precip_prob >= 40 ? 'wet' : ''}">${d.precip_prob}%</span>
                      <div class="w-dr-range">
                        <span class="w-dr-lo">${dLo}°</span>
                        <div class="w-dr-track"><div class="w-dr-span" style="left:${leftPct}%; width:${widthPct}%;"></div></div>
                        <span class="w-dr-hi">${dHi}°</span>
                      </div>
                    </div>
                    ${showTallHero ? `
                      <div class="w-day-drawer">
                        <div class="w-day-drawer-inner">
                          <div class="w-day-sum">${esc(d.summary || d.cond)}</div>
                          <div class="w-day-chips">
                            <span>WIND <b>${esc(dWind.trim())}</b></span>
                            <span>PRECIP <b>${d.precip_prob}% · ${esc(dPrecipAmt)}</b></span>
                            <span>UV MAX <b>${esc(d.uv_max ?? 0)}</b></span>
                            <span>SUN <b>${esc(d.sunrise || '07:00')} – ${esc(d.sunset || '17:00')}</b></span>
                          </div>
                        </div>
                      </div>
                    ` : ''}
                  </div>
                `;
              }).join('')}
            </div>
          </div>
        `;

        // Allow calm click-to-inspect on any day row
        el.querySelectorAll('.w-day-card').forEach((card) => {
          card.addEventListener('click', () => {
            const grp = card.parentElement;
            if (!grp) return;
            Array.from(grp.children).forEach((c) => c.classList.toggle('active', c === card));
            this.syncWeatherMood(card);
            this.cycleStart = performance.now();
          });
        });
        return;
      }

      // Default: Weather Horizon + 7-Day Micro Strip
      const minF = wx.week_min_f ?? 30;
      const maxF = Math.max(minF + 10, wx.week_max_f ?? 75);
      el.innerHTML = `
        <div class="w-wx-horizon">
          <div class="w-wx-hero">
            <div class="w-wx-halo">
              <svg class="w-wx-ring" viewBox="0 0 64 64" fill="none">
                <circle class="hud-arc-ice" cx="32" cy="32" r="29" stroke="${isGlass ? 'rgba(75,61,55,0.28)' : 'rgba(181,213,237,0.34)'}" stroke-width="1" stroke-dasharray="10 7 3 7"/>
                <circle class="hud-arc-cyan" cx="32" cy="32" r="25.5" stroke="${isGlass ? '#79B146' : 'var(--hd-ed-cyan)'}" stroke-width="1.6" stroke-dasharray="42 120"/>
              </svg>
              <svg width="34" height="34" viewBox="0 0 44 44" fill="none" stroke="${stroke}" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">${MyVyuDisplay.weatherSvgInner(cur.icon, stroke)}</svg>
            </div>
            <div class="w-wx-temp">${temp}°</div>
          </div>
          <div class="w-wx-callout">
            <span class="w-wx-bracket"></span>
            <div>
              <div class="w-wx-cond">${esc(wx.city.toUpperCase())} · ${esc(cur.cond)}</div>
              <div class="w-wx-meta">HIGH ${hi}° · LOW ${lo}° · PRECIP ${cur.precip_prob}% · WIND ${esc(wind)}</div>
            </div>
          </div>
          <div class="w-wx-strip7">
            ${(wx.daily || []).slice(0, 7).map((d, i) => {
              const dHi = u === 'C' ? d.hi_c : d.hi_f;
              const dLo = u === 'C' ? d.lo_c : d.lo_f;
              const tPct = Math.max(20, Math.min(100, Math.round(((d.hi_f - minF) / (maxF - minF)) * 100)));
              const pPct = Math.max(8, Math.min(100, d.precip_prob || 0));
              return `
                <div class="w-wx-d7 ${i === 0 ? 'active' : ''}">
                  <div class="w-wx-d7-hd"><span>${esc(d.dow === 'TODAY' ? 'NOW' : d.dow)}</span><span>${esc(d.day_num)}</span></div>
                  <div class="w-wx-d7-bars"><div class="w-wx-bt" style="width:${tPct}%"></div><div class="w-wx-bp" style="width:${pPct}%"></div></div>
                  <div class="w-wx-hl">${dHi}°<span>${dLo}°</span></div>
                </div>
              `;
            }).join('')}
          </div>
        </div>
      `;
    },

    /* ==================== 3. FULL ATMOSPHERIC WEATHER HUD ==================== */
    renderWeatherHud(el, slotObj) {
      const sk = slotObj.slot_key;
      const d = slotObj.data || {};
      const locs = (d.locations || []).filter((l) => l && l.current);
      if (!locs.length) {
        el.innerHTML = `<div class="slot-empty-placeholder">WEATHER TELEMETRY UNAVAILABLE</div>`;
        return;
      }

      if (!this.hudState[sk]) {
        this.hudState[sk] = { locIdx: 0, hourIdx: 0, units: d.units || 'F' };
      }
      const hs = this.hudState[sk];
      if (hs.locIdx >= locs.length) hs.locIdx = 0;

      const wx = locs[hs.locIdx];
      const u = hs.units;
      const cur = wx.current;
      const hourly = wx.hourly || [];
      const focusH = hs.hourIdx > 0 && hourly[hs.hourIdx] ? hourly[hs.hourIdx] : null;

      const temp = focusH ? (u === 'C' ? focusH.temp_c : focusH.temp_f) : (u === 'C' ? cur.temp_c : cur.temp_f);
      const feels = focusH ? (u === 'C' ? focusH.feels_c : focusH.feels_f) : (u === 'C' ? cur.feels_c : cur.feels_f);
      const hi = u === 'C' ? cur.hi_c : cur.hi_f;
      const lo = u === 'C' ? cur.lo_c : cur.lo_f;
      const wDeg = focusH ? focusH.wind_deg : cur.wind_deg;
      const wDir = focusH ? focusH.wind_dir : cur.wind_dir;
      const wSpd = focusH ? (u === 'C' ? `${focusH.wind_kmh} KM/H` : `${focusH.wind_mph} MPH`) : (u === 'C' ? `${cur.wind_kmh} KM/H` : `${cur.wind_mph} MPH`);

      // Solar arc math
      const rawP = (wx.solar?.progress === null || wx.solar?.progress === undefined) ? 0.5 : Number(wx.solar.progress);
      const st = Math.max(0, Math.min(1, Number.isFinite(rawP) ? rawP : 0.5));
      const mt = 1 - st;
      const qx = mt * mt * 14 + 2 * mt * st * 90 + st * st * 166;
      const qy = mt * mt * 64 + 2 * mt * st * (-8) + st * st * 64;
      const c1x = 14 + st * (90 - 14);
      const c1y = 64 + st * (-8 - 64);

      // Hourly spline SVG
      const temps = hourly.map((h) => (u === 'C' ? h.temp_c : h.temp_f));
      const minT = temps.length ? Math.min(...temps) : 0;
      const maxT = temps.length ? Math.max(minT + 4, Math.max(...temps)) : 10;
      const step = hourly.length ? 1200 / hourly.length : 100;
      const pts = hourly.map((h, i) => {
        const tv = u === 'C' ? h.temp_c : h.temp_f;
        return { x: step * (i + 0.5), y: 92 - ((tv - minT) / (maxT - minT)) * 74 };
      });
      let pathD = '';
      if (pts.length) {
        pathD = `M ${pts[0].x.toFixed(1)} ${pts[0].y.toFixed(1)}`;
        for (let i = 0; i < pts.length - 1; i++) {
          const cx = ((pts[i].x + pts[i + 1].x) / 2).toFixed(1);
          pathD += ` C ${cx} ${pts[i].y.toFixed(1)}, ${cx} ${pts[i + 1].y.toFixed(1)}, ${pts[i + 1].x.toFixed(1)} ${pts[i + 1].y.toFixed(1)}`;
        }
      }
      const areaD = pts.length ? `${pathD} L ${pts[pts.length - 1].x.toFixed(1)} 104 L ${pts[0].x.toFixed(1)} 104 Z` : '';
      const activePt = pts[hs.hourIdx] || pts[0] || { x: 50, y: 50 };

      el.innerHTML = `
        <div class="w-hud">
          <header class="w-hud-top">
            <div>
              <div class="w-hud-kicker">${esc(wx.coords_label || '')}</div>
              <div class="w-hud-tabs">
                ${locs.map((l, i) => `<button type="button" class="w-hud-tab ${i === hs.locIdx ? 'active' : ''}" data-hud-loc="${i}">${esc(l.city)}</button>`).join('')}
              </div>
            </div>
            <div style="display:flex; align-items:center; gap:14px;" data-clk-tz="${esc(wx.timezone || this.state.page.timezone)}" data-clk-fmt="24h">
              <button type="button" class="w-hud-unit" data-hud-unit>°${u === 'F' ? 'F / °C' : 'C / °F'}</button>
              <div style="text-align:right;">
                <div class="w-clk-kicker" data-clk-date>${esc(this.state.now.date_header)}</div>
                <div class="w-clk-time" style="font-size:calc(clamp(22px,2vmax,34px) * var(--mv-text-lg, 1));">
                  <i class="pulse-dot"></i>
                  <span data-clk-hh>${esc(this.state.now.hh)}</span><span class="clock-colon">:</span><span data-clk-mm>${esc(this.state.now.mm)}</span>
                </div>
              </div>
            </div>
          </header>

          <section class="w-hud-hero">
            <div class="w-hud-reticle">
              <svg class="ret-bg" viewBox="0 0 180 180" fill="none">
                <circle cx="90" cy="90" r="84" stroke="rgba(181,213,237,0.16)" stroke-width="1"/>
                <circle class="arc-ccw" cx="90" cy="90" r="80" stroke="rgba(181,213,237,0.36)" stroke-width="1.2" stroke-dasharray="16 10 3 10"/>
                <circle class="arc-cw" cx="90" cy="90" r="71" stroke="var(--hd-ed-cyan)" stroke-width="2.2" stroke-dasharray="94 352"/>
                <circle class="arc-pulse" cx="90" cy="90" r="63" stroke="rgba(var(--hd-signal-rgb),0.58)" stroke-width="1.5" stroke-dasharray="48 348"/>
              </svg>
              <svg width="72" height="72" viewBox="0 0 44 44" fill="none" stroke="rgba(255,255,255,0.95)" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" style="position:relative;z-index:2;">${MyVyuDisplay.weatherSvgInner(focusH ? focusH.icon : cur.icon, 'rgba(255,255,255,0.95)')}</svg>
            </div>

            <div style="min-width:0;">
              <div style="font-size:calc(9.5px * var(--mv-text-sm, 1));font-weight:700;letter-spacing:0.14em;color:var(--hd-ed-signal);margin-bottom:6px;">
                ● ${focusH ? 'HOURLY PREVIEW · ' + esc(focusH.label) : 'LIVE ATMOSPHERIC TELEMETRY · NOW'}
              </div>
              <div style="display:flex; align-items:flex-end; gap:16px; min-width:0;">
                <div class="w-hud-bigtemp">${temp}°</div>
                <div class="w-wx-callout">
                  <span class="w-wx-bracket"></span>
                  <div>
                    <div class="w-wx-cond" style="font-size:calc(clamp(12px,1.1vmax,17px) * var(--mv-text-md, 1));">${esc(focusH ? focusH.cond : cur.cond)}</div>
                    <div class="w-wx-meta">FEELS LIKE ${feels}° · HIGH ${hi}° · LOW ${lo}°</div>
                  </div>
                </div>
              </div>
            </div>

            <div class="w-hud-inst">
              <div style="display:flex;flex-direction:column;justify-content:space-between;">
                <div class="w-m-k">SOLAR ARC · ${esc(wx.solar?.duration_label || '--')}</div>
                <svg viewBox="0 0 180 80" fill="none" style="width:100%;height:70px;overflow:visible;">
                  <line x1="6" y1="64" x2="174" y2="64" stroke="rgba(230,250,252,0.22)" stroke-width="1" stroke-dasharray="3 4"/>
                  <path d="M 14 64 Q 90 -8 166 64" stroke="rgba(181,213,237,0.28)" stroke-width="1.5"/>
                  <path d="M 14 64 Q ${c1x.toFixed(1)} ${c1y.toFixed(1)} ${qx.toFixed(1)} ${qy.toFixed(1)}" stroke="var(--hd-ed-cyan)" stroke-width="2.2"/>
                  <circle cx="${qx.toFixed(1)}" cy="${qy.toFixed(1)}" r="5" fill="var(--hd-ed-signal)"/>
                </svg>
                <div style="display:flex;justify-content:space-between;font-size:calc(9px * var(--mv-text-sm, 1));font-weight:600;opacity:0.82;">
                  <span>RISE ${esc(wx.solar?.sunrise || '--')}</span>
                  <span>SET ${esc(wx.solar?.sunset || '--')}</span>
                </div>
              </div>
              <div style="display:flex;flex-direction:column;align-items:center;justify-content:space-between;">
                <div class="w-m-k">WIND VECTOR</div>
                <svg viewBox="0 0 90 90" fill="none" style="width:76px;height:76px;">
                  <circle cx="45" cy="45" r="36" stroke="rgba(181,213,237,0.28)" stroke-width="1.2"/>
                  <text x="45" y="16" text-anchor="middle" fill="rgba(230,250,252,0.75)" font-size="8" font-weight="700">N</text>
                  <text x="76" y="48" text-anchor="middle" fill="rgba(230,250,252,0.45)" font-size="7.5">E</text>
                  <text x="45" y="80" text-anchor="middle" fill="rgba(230,250,252,0.45)" font-size="7.5">S</text>
                  <text x="14" y="48" text-anchor="middle" fill="rgba(230,250,252,0.45)" font-size="7.5">W</text>
                  <g style="transform-origin:45px 45px;transform:rotate(${wDeg}deg);">
                    <line x1="45" y1="64" x2="45" y2="23" stroke="var(--hd-ed-cyan)" stroke-width="2"/>
                    <polygon points="45,17 40.5,27 49.5,27" fill="var(--hd-ed-signal)"/>
                    <circle cx="45" cy="45" r="3.2" fill="#ffffff"/>
                  </g>
                </svg>
                <div style="font-size:calc(9.5px * var(--mv-text-sm, 1));font-weight:600;letter-spacing:0.08em;">${esc(wDir)} · ${esc(wSpd)}</div>
              </div>
            </div>
          </section>

          <section class="w-hud-metrics">
            <div class="w-m-cell">
              <span class="w-m-k">HUMIDITY</span>
              <span class="w-m-v">${focusH ? focusH.humidity : cur.humidity}<small>%</small></span>
              <span class="w-m-s">Dew point ${u === 'C' ? cur.dew_c : cur.dew_f}°</span>
              <div class="w-m-trk"><div class="w-m-fil" style="width:${cur.humidity}%;background:var(--hd-ed-cyan);"></div></div>
            </div>
            <div class="w-m-cell">
              <span class="w-m-k">PRECIPITATION</span>
              <span class="w-m-v">${focusH ? focusH.precip_prob : cur.precip_prob}<small>%</small></span>
              <span class="w-m-s">${u === 'C' ? cur.precip_mm + ' mm' : cur.precip_in + ' in'}</span>
              <div class="w-m-trk"><div class="w-m-fil" style="width:${Math.max(4, cur.precip_prob)}%;background:var(--hd-ed-violet);"></div></div>
            </div>
            <div class="w-m-cell">
              <span class="w-m-k">PRESSURE</span>
              <span class="w-m-v">${u === 'C' ? cur.pressure_hpa + '<small>hPa</small>' : cur.pressure_in + '<small>in</small>'}</span>
              <span class="w-m-s">${esc(cur.pressure_desc)}</span>
              <div class="w-m-trk"><div class="w-m-fil" style="width:68%;background:#7fc4de;"></div></div>
            </div>
            <div class="w-m-cell">
              <span class="w-m-k">UV INDEX</span>
              <span class="w-m-v">${focusH ? focusH.uv : cur.uv}<small>${esc(cur.uv_level)}</small></span>
              <span class="w-m-s">Peak ${cur.uv_max}</span>
              <div class="w-m-trk"><div class="w-m-fil" style="width:${Math.min(100, Math.round((cur.uv / 11) * 100))}%;background:var(--hd-ed-amber-alert);"></div></div>
            </div>
            <div class="w-m-cell">
              <span class="w-m-k">VISIBILITY</span>
              <span class="w-m-v">${u === 'C' ? cur.vis_km + '<small>KM</small>' : cur.vis_mi + '<small>MI</small>'}</span>
              <span class="w-m-s">${cur.vis_mi >= 8 ? 'Clear horizon' : 'Reduced'}</span>
              <div class="w-m-trk"><div class="w-m-fil" style="width:90%;background:var(--hd-ed-signal);"></div></div>
            </div>
            <div class="w-m-cell">
              <span class="w-m-k">AIR QUALITY</span>
              <span class="w-m-v">${cur.aqi !== null ? cur.aqi + '<small>AQI</small>' : 'N/A'}</span>
              <span class="w-m-s">${cur.aqi !== null ? esc(cur.aqi_label) : 'Unavailable'}</span>
              <div class="w-m-trk"><div class="w-m-fil" style="width:82%;background:var(--hd-ed-emerald);"></div></div>
            </div>
          </section>

          <section class="w-hud-hourly">
            <div class="w-slate-head" style="margin-bottom:6px;">
              <h2>HOURLY FORECAST · NEXT 12 HOURS</h2>
              <span class="w-slate-badge">${minT}° – ${Math.max(...temps, minT)}°</span>
            </div>
            <div class="w-hud-hstage">
              <div class="w-hud-curve">
                <svg viewBox="0 0 1200 104" preserveAspectRatio="none">
                  <defs><linearGradient id="spFill-${esc(sk)}" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="var(--hd-ed-cyan)" stop-opacity="0.32"/><stop offset="100%" stop-color="var(--hd-ed-cyan)" stop-opacity="0.01"/></linearGradient></defs>
                  ${areaD ? `<path d="${areaD}" fill="url(#spFill-${esc(sk)})"/>` : ''}
                  ${pathD ? `<path d="${pathD}" fill="none" stroke="var(--hd-ed-cyan)" stroke-width="2.4"/><path d="${pathD}" fill="none" stroke="#E6FAFC" stroke-width="2.6" class="spline-pulse-stroke"/>` : ''}
                  ${pts.map((pt, i) => `<circle cx="${pt.x.toFixed(1)}" cy="${pt.y.toFixed(1)}" r="${i === hs.hourIdx ? 5 : 2.6}" fill="${i === hs.hourIdx ? 'var(--hd-ed-signal)' : '#B5D5ED'}"/>`).join('')}
                  <line x1="${activePt.x.toFixed(1)}" y1="${activePt.y.toFixed(1)}" x2="${activePt.x.toFixed(1)}" y2="104" stroke="rgba(var(--hd-signal-rgb),0.45)" stroke-dasharray="3 3" stroke-width="1.2"/>
                </svg>
              </div>
              <div class="w-hud-hcols">
                ${hourly.map((h, i) => `
                  <button type="button" class="w-hcol ${i === hs.hourIdx ? 'active' : ''}" data-hud-hr="${i}">
                    <span class="w-hcol-t">${esc(h.label)}</span>
                    <span class="w-hcol-v">${u === 'C' ? h.temp_c : h.temp_f}°</span>
                    <div class="w-hcol-pw"><div class="w-hcol-pb" style="height:${Math.max(12, h.precip_prob || 0)}%"></div></div>
                    <span class="w-hcol-pt">${h.precip_prob}%</span>
                  </button>
                `).join('')}
              </div>
            </div>
          </section>

          <footer class="wall-bleed-foot">
            <div class="bleed-word">Atmospheric HUD</div>
            <span>${esc(wx.city.toUpperCase())} · CACHED WIDGET TELEMETRY</span>
          </footer>
        </div>
      `;

      el.querySelectorAll('[data-hud-loc]').forEach((b) => {
        b.addEventListener('click', () => {
          hs.locIdx = Number(b.getAttribute('data-hud-loc')) || 0;
          hs.hourIdx = 0;
          this.renderWeatherHud(el, slotObj);
          this.tickClocks();
        });
      });
      el.querySelectorAll('[data-hud-hr]').forEach((b) => {
        b.addEventListener('click', () => {
          hs.hourIdx = Number(b.getAttribute('data-hud-hr')) || 0;
          this.renderWeatherHud(el, slotObj);
        });
      });
      const uBtn = el.querySelector('[data-hud-unit]');
      if (uBtn) {
        uBtn.addEventListener('click', () => {
          hs.units = hs.units === 'F' ? 'C' : 'F';
          this.renderWeatherHud(el, slotObj);
        });
      }
    },

    /* ==================== 4. CALENDAR ==================== */
    renderCalendar(el, slotObj, size, mode) {
      const d = slotObj.data || {};
      const weeks = d.weeks || [];
      const upcoming = d.upcoming || [];

      let eff = mode;
      if (size === 'strip' || size === 'wide' || size === 'banner') {
        eff = 'strip';
      } else if (size === 'panel') {
        eff = 'agenda';
      } else if (eff === 'auto') {
        if (size === 'tall') eff = 'agenda';
        else eff = weeks.length === 1 ? 'grid_1w' : 'grid_2w';
      }

      if (eff === 'strip') {
        const maxEv = (el.clientWidth > 0 && el.clientWidth < 680) ? 1 : 2;
        const nextList = upcoming.slice(0, maxEv);
        el.innerHTML = `<div class="w-strip-bar">${
          nextList.length
            ? nextList.map((ev) => `<span class="transit-chip"><span class="transit-badge">${esc(ev.day_label)}</span><span class="w-strip-txt">${esc(ev.start_time)} · ${esc(ev.title)}</span></span>`).join('')
            : `<span class="w-strip-txt">NO UPCOMING EVENTS</span>`
        }</div>`;
        return;
      }

      if (eff === 'agenda') {
        el.innerHTML = `
          <div class="w-fill">
            <div class="w-slate-head">
              <h2>UPCOMING AGENDA</h2>
              <span class="w-slate-badge">${upcoming.length} SCHEDULED</span>
            </div>
            <div class="w-agenda-list">
              ${upcoming.length
                ? upcoming.slice(0, 9).map((ev) => `
                    <div class="w-ag-row ${ev.is_today ? 'today' : ''} ${esc(ev.accent || 'cyan')}">
                      <span class="w-ag-title">${esc(ev.title)}</span>
                      <span class="w-ag-meta">${esc(ev.day_label)} · ${esc(ev.start_time)}</span>
                    </div>
                  `).join('')
                : `<div class="slot-empty-placeholder">NO UPCOMING EVENTS</div>`}
            </div>
          </div>
        `;
        return;
      }

      // Grid 1w or 2w
      const sliceWeeks = eff === 'grid_1w' ? weeks.slice(0, 1) : weeks.slice(0, 2);
      el.innerHTML = `
        <div class="w-cal-grid-wrap ${sliceWeeks.length === 1 ? 'one-week' : ''}">
          ${sliceWeeks.map((w, wIdx) => `
            <section class="week-band ${wIdx > 0 ? 'week-band--next' : ''}">
              <div class="week-top-rule">
                <span class="week-title">${esc(w.label)} · ${esc(w.range)}</span>
                <div class="week-meta"><span>${wIdx === 0 ? w.remaining_count + ' REMAINING' : w.total_count + ' SCHEDULED'}</span></div>
              </div>
              <div class="week-cols">
                ${w.days.map((day) => {
                  const cls = ['d-col', day.is_today ? 'today' : '', day.is_past ? 'past' : ''].filter(Boolean).join(' ');
                  const nowRule = day.is_today ? `<div class="d-now-rule"><i></i>NOW</div>` : '';
                  const evHtml = day.events.length
                    ? `<ul class="d-events">${day.events.slice(0, 4).map((ev, eIdx) => {
                        const isFocus = day.is_today && eIdx === 0;
                        return `<li class="ev-item ${esc(ev.accent || 'cyan')} ${isFocus ? 'focus' : ''}"><small>${esc(ev.start_time)}${ev.end_time ? ' – ' + esc(ev.end_time) : ''}</small>${esc(ev.title)}</li>`;
                      }).join('')}</ul>`
                    : `<div class="d-open">OPEN</div>`;
                  return `<div class="${cls}"><div class="d-head"><span class="d-dow">${esc(day.dow)}</span><span class="d-num">${esc(day.num)}</span></div>${nowRule}${evHtml}</div>`;
                }).join('')}
              </div>
            </section>
          `).join('')}
        </div>
      `;
    },

    /* ==================== 5. HEADLINES WIRE ==================== */
    renderHeadlines(el, slotObj, size, mode) {
      const d = slotObj.data || {};
      const items = d.items || [];
      let eff = mode;
      if (size === 'strip' || size === 'wide' || size === 'banner') {
        eff = 'ticker';
      } else if (eff === 'auto') {
        if (size === 'panel') eff = 'compact';
        else eff = 'editorial';
      }

      if (eff === 'ticker') {
        const list = items.slice(0, 8);
        const activeIdx = list.length ? (this.cycleTickIdx % list.length) : 0;
        el.innerHTML = `<div class="w-strip-bar w-ticker-wrap" data-cycle-group="ticker">${
          list.length
            ? list.map((it, i) => `
                <span class="transit-chip w-ticker-slide ${i === activeIdx ? 'active' : ''}">
                  <span class="transit-badge">${esc(it.source)}</span>
                  <span class="w-strip-txt">${esc(it.title)}</span>
                  <span class="transit-eta">${esc(it.ago)}</span>
                </span>
              `).join('')
            : `<span class="w-strip-txt">WIRE OFFLINE</span>`
        }</div>`;
        return;
      }

      const isHero = size === 'hero' || size === 'full_stage';
      const isLarge = isHero || size === 'tall';
      const limit = size === 'panel' ? 3 : 6;
      const visible = items.slice(0, limit);
      const activeIdx = visible.length ? (this.cycleTickIdx % visible.length) : 0;
      const cycleAttr = d.ambient_cycle !== false ? 'data-cycle-group="wire"' : '';

      if (isHero) {
        const heroCycleAttr = d.ambient_cycle !== false ? 'data-cycle-group="news_hero"' : '';
        el.innerHTML = `
          <div class="w-fill w-news-hero-wrap">
            <div class="w-ed-meta" style="justify-content:space-between;">
              <span>${esc(d.kicker || 'B01 · LOCAL HEADLINES')}</span>
              <span data-news-counter>${visible.length ? `${String(activeIdx + 1).padStart(2, '0')} / ${String(visible.length).padStart(2, '0')}` : '00 / 00'} · ${esc(d.heading || 'LOCAL HEADLINES')}</span>
              <div class="w-cycle-bar"></div>
            </div>
            <div class="w-news-stage">
              ${visible.length
                ? visible.map((it, idx) => {
                    const reading = it.excerpt || it.summary || '';
                    const hasImg = Boolean(it.image);
                    return `
                      <article class="w-news-slide ${idx === activeIdx ? 'active' : ''} ${hasImg ? 'has-img' : 'no-img'}" data-news-idx="${idx}">
                        ${hasImg ? `
                          <div class="w-news-stage-media">
                            <img src="${esc(it.image)}" alt="" loading="eager" onerror="this.closest('.w-news-slide')?.classList.replace('has-img','no-img');this.parentElement?.remove();" />
                            <div class="w-news-media-cap">
                              <span>${esc(it.source)}</span>
                              <span>${esc(it.ago)}</span>
                            </div>
                          </div>
                        ` : ''}
                        <div class="w-news-stage-body">
                          <div class="w-news-stage-kick">
                            <span>${esc(it.source)}</span>
                            <span>${esc(it.ago)}</span>
                          </div>
                          <h2 class="w-news-stage-title">${esc(it.title)}</h2>
                          <div class="w-news-stage-rule"></div>
                          ${reading ? `<p class="w-news-stage-excerpt">${esc(reading)}</p>` : ''}
                        </div>
                      </article>
                    `;
                  }).join('')
                : `<div class="slot-empty-placeholder">NO HEADLINES LOADED</div>`}
            </div>
            <div class="w-news-rail" ${heroCycleAttr}>
              ${visible.map((it, idx) => `
                <button type="button" class="w-news-rail-item ${idx === activeIdx ? 'active' : ''}" data-news-idx="${idx}">
                  <div class="w-news-rail-kick">
                    <span>${String(idx + 1).padStart(2, '0')} · ${esc(it.source)}</span>
                    <span>${esc(it.ago)}</span>
                  </div>
                  <div class="w-news-rail-title">${esc(it.title)}</div>
                </button>
              `).join('')}
            </div>
          </div>
        `;

        el.querySelectorAll('.w-news-rail-item').forEach((btn) => {
          btn.addEventListener('click', () => {
            const grp = btn.parentElement;
            if (!grp) return;
            Array.from(grp.children).forEach((c) => c.classList.toggle('active', c === btn));
            this.syncNewsStage(btn);
            this.cycleStart = performance.now();
          });
        });
        return;
      }

      el.innerHTML = `
        <div class="w-fill">
          <div class="w-ed-meta">
            <span>${esc(d.kicker || 'B01 · LOCAL HEADLINES')}</span>
            <div class="w-cycle-bar"></div>
          </div>
          <div class="w-ed-hero">
            <h2 class="w-ed-title">${esc((d.heading || 'LOCAL HEADLINES').replace(' ', '\n'))}</h2>
            <div class="w-ed-stat">
              <strong>${visible.length}</strong>
              <div class="w-ed-stat-side"><span>WIRE<br/>STORIES</span><span class="w-ed-tri"></span></div>
            </div>
          </div>
          <div class="w-wire-list ${isLarge ? 'is-large' : ''}" ${cycleAttr}>
            ${visible.length
              ? visible.map((it, idx) => {
                  const reading = it.excerpt || it.summary || '';
                  const img = it.image ? `<img class="w-wire-thumb" src="${esc(it.image)}" alt="" loading="lazy" onerror="this.remove()" />` : '';
                  const hasDrawer = Boolean(reading || it.image);
                  return `
                    <article class="w-wire-item ${idx === activeIdx ? 'active' : ''}">
                      <div class="w-wire-kick"><span>${esc(it.source)}</span><span>${esc(it.ago)}</span></div>
                      <h3 class="w-wire-title">${esc(it.title)}</h3>
                      ${hasDrawer ? `
                        <div class="w-wire-drawer">
                          <div class="w-wire-drawer-inner ${it.image ? 'has-img' : ''}">
                            ${img}
                            ${reading ? `<p class="w-wire-excerpt">${esc(reading)}</p>` : ''}
                          </div>
                        </div>
                      ` : ''}
                    </article>
                  `;
                }).join('')
              : `<div class="slot-empty-placeholder">NO HEADLINES LOADED</div>`}
          </div>
        </div>
      `;

      // Click any headline to smoothly slide it open for reading
      el.querySelectorAll('.w-wire-item').forEach((item) => {
        item.addEventListener('click', () => {
          const grp = item.parentElement;
          if (!grp) return;
          Array.from(grp.children).forEach((c) => c.classList.toggle('active', c === item));
          this.cycleStart = performance.now();
        });
      });
    },

    /* ==================== 6. TO-DO LIST ==================== */
    renderTodos(el, slotObj, size) {
      const d = slotObj.data || {};
      const items = d.items || [];
      const open = items.filter((t) => !t.completed || Number(t.completed) === 0).length;
      const done = items.length - open;
      const pct = items.length ? Math.round((done / items.length) * 100) : 0;
      const canToggle = Boolean(d.allow_kiosk_toggle);

      if (size === 'strip') {
        const top = items.find((t) => !t.completed || Number(t.completed) === 0);
        el.innerHTML = `<div class="w-strip-bar"><span class="transit-chip"><span class="transit-badge">${open} OPEN</span><span class="w-strip-txt">${top ? esc(top.title) : 'ALL TASKS COMPLETE'}</span></span></div>`;
        return;
      }

      if (size === 'wide' || size === 'banner') {
        const openItems = items.filter((t) => !t.completed || Number(t.completed) === 0).slice(0, size === 'banner' ? 3 : 2);
        el.innerHTML = `
          <div class="w-hdr-summary">
            <div class="w-hdr-stat"><strong>${open}</strong><span>OPEN<br/>TASKS</span></div>
            <div class="w-hdr-items">
              ${openItems.length
                ? openItems.map((t) => `<div class="w-hdr-chip prio-${esc(t.priority || 'normal')}"><span class="w-strip-txt">${esc(t.title)}</span>${t.due_label ? `<small>${esc(t.due_label)}</small>` : ''}</div>`).join('')
                : `<div class="w-hdr-chip"><span class="w-strip-txt">All tasks complete</span></div>`}
            </div>
          </div>
        `;
        return;
      }

      const isHero = size === 'hero' || size === 'full_stage';
      const maxShown = isHero ? 10 : (size === 'panel' ? 6 : 8);
      const shown = items.slice(0, maxShown);
      const listCls = `w-todo-list ${isHero ? 'is-hero' : ''} ${isHero && shown.length >= 9 ? 'is-dense' : ''}`.trim();

      el.innerHTML = `
        <div class="w-fill">
          <div class="w-ed-meta">
            <span>${esc(d.kicker || 'P01 · TO-DO LIST')}</span>
            <span>${done} / ${items.length} DONE</span>
          </div>
          <div class="w-ed-hero">
            <h2 class="w-ed-title">${esc((d.heading || 'TASKS &\nTO-DO LIST').replace('& ', '&\n'))}</h2>
            <div class="w-ed-stat">
              <strong>${open}</strong>
              <div class="w-ed-stat-side"><span>OPEN<br/>TASKS</span><span class="w-ed-tri"></span></div>
            </div>
          </div>
          <div class="w-todo-prog"><div class="w-todo-prog-fill" style="width:${pct}%"></div></div>
          <div class="${listCls}">
            ${shown.map((t) => {
              const isDone = Number(t.completed) === 1 || t.completed === true;
              return `
                <div class="w-todo-row prio-${esc(t.priority || 'normal')} ${isDone ? 'done' : ''} ${canToggle ? 'interactive' : ''}" data-toggle-wid="${d.widget_id}" data-toggle-iid="${t.id || 0}" data-toggle-ext="${esc(t.external_id || '')}">
                  <div class="w-todo-left"><span class="w-todo-box"></span><span class="w-todo-txt">${esc(t.title)}</span></div>
                  <div class="w-todo-tags">
                    ${t.category ? `<span class="w-todo-cat">${esc(t.category)}</span>` : ''}
                    ${t.due_label ? `<span class="w-todo-due">${esc(t.due_label)}</span>` : ''}
                  </div>
                </div>
              `;
            }).join('')}
          </div>
        </div>
      `;

      if (canToggle) this.bindToggles(el, slotObj);
    },

    /* ==================== 7. 3-STATE REMINDERS ==================== */
    renderReminders(el, slotObj, size) {
      const d = slotObj.data || {};
      const items = d.items || [];
      const prio = items.filter((r) => r.state === 'urgent' || r.state === 'due').length;
      const canToggle = Boolean(d.allow_kiosk_toggle);

      if (size === 'strip') {
        const top = items.find((r) => r.state === 'urgent' || r.state === 'due');
        el.innerHTML = `<div class="w-strip-bar"><span class="transit-chip"><span class="transit-badge ${top?.state === 'urgent' ? 'alert' : 'advisory'}">${prio} PRIORITY</span><span class="w-strip-txt">${top ? esc(top.title) : 'ALL CLEAR'}</span></span></div>`;
        return;
      }

      if (size === 'wide' || size === 'banner') {
        const activeRems = items.filter((r) => r.state !== 'done').slice(0, size === 'banner' ? 3 : 2);
        el.innerHTML = `
          <div class="w-hdr-summary">
            <div class="w-hdr-stat"><strong>${prio}</strong><span>PRIORITY<br/>ALERTS</span></div>
            <div class="w-hdr-items">
              ${activeRems.length
                ? activeRems.map((r) => `<div class="w-hdr-chip st-${esc(r.state || 'due')}"><span class="w-strip-txt">${esc(r.title)}</span>${r.due_label ? `<small>${esc(r.due_label)}</small>` : ''}</div>`).join('')
                : `<div class="w-hdr-chip"><span class="w-strip-txt">All reminders clear</span></div>`}
            </div>
          </div>
        `;
        return;
      }

      const isHero = size === 'hero' || size === 'full_stage';
      const maxShown = isHero ? 8 : (size === 'panel' ? 4 : 6);
      const shown = items.slice(0, maxShown);
      const stackCls = `w-rem-stack ${isHero ? 'is-hero' : ''} ${isHero && shown.length >= 7 ? 'is-dense' : ''}`.trim();

      el.innerHTML = `
        <div class="w-fill">
          <div class="w-slate-head">
            <h2>${esc(d.heading || 'REMINDERS')}</h2>
            <span class="w-slate-badge">${prio} PRIORITY</span>
          </div>
          <div class="${stackCls}">
            ${shown.map((r) => {
              const st = r.state || 'upcoming';
              const pulse = (st === 'urgent' || st === 'due') ? `<i class="w-rem-pulse"></i>` : '';
              const sub = [r.due_label, r.subtitle].filter(Boolean).join(' · ');
              return `
                <div class="w-rem-row ${esc(st)} ${canToggle ? 'interactive' : ''}" data-toggle-wid="${d.widget_id}" data-toggle-iid="${r.id}">
                  <div class="w-rem-main">
                    <div class="w-rem-title">${pulse}<span class="w-rem-t">${esc(r.title)}</span></div>
                    ${sub ? `<div class="w-rem-sub">${esc(sub)}</div>` : ''}
                  </div>
                  <span class="w-rem-chk"></span>
                </div>
              `;
            }).join('')}
          </div>
        </div>
      `;

      if (canToggle) this.bindToggles(el, slotObj);
    },

    /* ==================== 8. TRANSIT ==================== */
    renderTransit(el, slotObj, size, mode) {
      const d = slotObj.data || {};
      const lines = d.lines || [];
      const isStrip = size === 'strip' || size === 'wide' || size === 'banner' || mode === 'ticker';
      const isHero = size === 'hero' || size === 'full_stage';
      const badgeCls = (tr) => {
        const sev = String(tr.severity || '').toLowerCase();
        const st = String(tr.status || '').toLowerCase();
        if (sev === 'alert' || st === 'disruption' || st === 'alert' || st === 'major alert') return 'alert';
        if (sev === 'advisory' || st === 'advisory' || st === 'delay') return 'advisory';
        if (sev === 'live') return 'live';
        return '';
      };

      // Parse primary countdown numeral + following departures cleanly (works with both structured and string frequencies)
      const parseArrival = (tr) => {
        if (tr.next_min !== undefined && tr.next_min !== '') {
          return {
            hasCountdown: true,
            primary: String(tr.next_min),
            unit: String(tr.next_unit || ''),
            following: Array.isArray(tr.following) ? tr.following : [],
          };
        }
        const raw = String(tr.frequency || '').trim();
        const parts = raw.split(/\s*,\s*/).filter(Boolean);
        if (parts.length && /^(DUE|\d+\s*m(?:in)?)$/i.test(parts[0])) {
          const isDue = /^DUE$/i.test(parts[0]);
          return {
            hasCountdown: true,
            primary: isDue ? 'DUE' : parts[0].replace(/[^0-9]/g, ''),
            unit: isDue ? '' : 'MIN',
            following: parts.slice(1),
          };
        }
        return { hasCountdown: false, primary: raw, unit: '', following: [] };
      };

      if (isStrip) {
        const maxItems = size === 'banner' ? 4 : ((el.clientWidth > 0 && el.clientWidth < 680) ? 2 : 3);
        el.innerHTML = `
          <div class="w-strip-bar ${size === 'banner' ? 'is-banner' : ''}">
            ${lines.slice(0, maxItems).map((tr) => `
              <span class="transit-chip">
                <span class="transit-badge ${badgeCls(tr)}">${esc(tr.line)}</span>
                <span class="w-strip-txt">${esc(tr.destination)}</span>
                <span class="transit-eta">${esc(tr.frequency)}</span>
              </span>
            `).join('')}
          </div>
        `;
        return;
      }

      if (isHero) {
        const shown = lines.slice(0, 7);
        const oddLead = shown.length > 2 && shown.length % 2 === 1;
        el.innerHTML = `
          <div class="w-fill">
            <div class="w-slate-head">
              <h2>${esc(d.heading || 'TRANSIT')}</h2>
              <span class="w-slate-badge">${lines.length} ACTIVE</span>
            </div>
            <div class="w-transit-hero-grid">
              ${shown.map((tr, i) => {
                const cls = badgeCls(tr);
                const arr = parseArrival(tr);
                const detail = tr.detail || tr.note || '';
                return `
                  <article class="w-tr-card sev-${cls || 'ok'} ${oddLead && i === 0 ? 'is-lead' : ''}">
                    <div class="w-tr-card-main">
                      <div class="w-tr-card-top">
                        <span class="transit-badge w-tr-badge-lg ${cls}">${esc(tr.line)}</span>
                        <span class="w-tr-status">${cls === 'live' ? '<i class="w-dr-pulse"></i>' : ''}${esc(tr.status || 'Live')}</span>
                      </div>
                      <div class="w-tr-dest">${esc(tr.destination)}</div>
                      ${detail ? `<div class="w-tr-detail">${esc(detail)}</div>` : ''}
                    </div>
                    <div class="w-tr-card-eta">
                      ${arr.hasCountdown ? `
                        <div class="w-tr-big-num"><strong>${esc(arr.primary)}</strong>${arr.unit ? `<span>${esc(arr.unit)}</span>` : ''}</div>
                        ${arr.following.length ? `<div class="w-tr-next">THEN ${esc(arr.following.join(' · '))}</div>` : ''}
                      ` : `
                        <div class="w-tr-state-pill sev-${cls || 'ok'}">${esc(arr.primary || tr.status || 'OK')}</div>
                      `}
                    </div>
                  </article>
                `;
              }).join('')}
            </div>
          </div>
        `;
        return;
      }

      // Compact single-column board for tall / panel slots
      const limit = size === 'panel' ? 5 : 7;
      el.innerHTML = `
        <div class="w-fill">
          <div class="w-slate-head">
            <h2>${esc(d.heading || 'TRANSIT')}</h2>
            <span class="w-slate-badge">${lines.length} ACTIVE</span>
          </div>
          <div class="w-transit-board">
            ${lines.slice(0, limit).map((tr) => {
              const cls = badgeCls(tr);
              const arr = parseArrival(tr);
              return `
                <div class="w-tr-row sev-${cls || 'ok'}">
                  <span class="transit-badge ${cls}">${esc(tr.line)}</span>
                  <div style="min-width:0;">
                    <div class="w-tr-row-dest">${esc(tr.destination)}</div>
                    ${tr.note ? `<div class="w-tr-row-note">${esc(tr.note)}</div>` : ''}
                  </div>
                  <div class="w-tr-row-eta">
                    ${arr.hasCountdown ? `
                      <span class="w-tr-row-primary">${cls === 'live' ? '<i class="w-dr-pulse"></i>' : ''}<strong>${esc(arr.primary)}</strong>${arr.unit ? `<small>${esc(arr.unit.toLowerCase())}</small>` : ''}</span>
                      ${arr.following.length ? `<span class="w-tr-row-sub">${esc(arr.following.join(' · '))}</span>` : ''}
                    ` : `<span class="transit-eta" style="font-size:calc(10px * var(--mv-text-sm, 1));">${esc(tr.frequency)}</span>`}
                  </div>
                </div>
              `;
            }).join('')}
          </div>
        </div>
      `;
    },

    /* ==================== 9. MARKETS & CRYPTO ==================== */
    renderMarkets(el, slotObj, size, mode) {
      const d = slotObj.data || {};
      const quotes = d.quotes || [];
      const isStrip = size === 'strip' || size === 'wide' || size === 'banner' || mode === 'ticker';
      const isHero = size === 'hero' || size === 'full_stage';

      if (isStrip) {
        const maxItems = size === 'banner' ? 5 : ((el.clientWidth > 0 && el.clientWidth < 680) ? 2 : 4);
        el.innerHTML = `<div class="w-strip-bar ${size === 'banner' ? 'is-banner' : ''}">${
          quotes.length
            ? quotes.slice(0, maxItems).map((q) => {
                const up = Number(q.change_pct) >= 0;
                return `<span class="transit-chip"><span class="transit-badge">${esc(q.symbol)}</span><span class="w-strip-txt">${esc(q.price_fmt)}</span><span class="w-mkt-pct ${up ? 'up' : 'down'}">${up ? '+' : ''}${Number(q.change_pct).toFixed(2)}%</span></span>`;
              }).join('')
            : `<span class="w-strip-txt">MARKETS OFFLINE</span>`
        }</div>`;
        return;
      }

      const buildSpark = (pts, up, wide) => {
        if (!Array.isArray(pts) || pts.length < 2) return '';
        const w = wide ? 240 : 76;
        const h = wide ? 56 : 22;
        const pad = wide ? 5 : 2;
        const min = Math.min(...pts);
        const max = Math.max(min + 0.0001, Math.max(...pts));
        const coords = pts.map((v, i) => {
          const x = (i / (pts.length - 1)) * w;
          const y = (h - pad) - ((v - min) / (max - min)) * (h - pad * 2);
          return `${x.toFixed(1)},${y.toFixed(1)}`;
        });
        const stroke = up ? 'var(--hd-ed-signal)' : '#e06c75';
        const fill = up ? 'rgba(var(--hd-signal-rgb), 0.14)' : 'rgba(224, 108, 117, 0.14)';
        const area = `0,${h} ${coords.join(' ')} ${w},${h}`;
        return `<svg class="${wide ? 'w-mkt-area-svg' : 'w-mkt-spark'}" viewBox="0 0 ${w} ${h}" preserveAspectRatio="none" fill="none">
          ${wide ? `<polygon points="${area}" fill="${fill}"/>` : ''}
          <polyline points="${coords.join(' ')}" stroke="${stroke}" stroke-width="${wide ? '2' : '1.6'}" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>`;
      };

      if (isHero) {
        const shown = quotes.slice(0, 7);
        const oddLead = shown.length > 2 && shown.length % 2 === 1;
        el.innerHTML = `
          <div class="w-fill">
            <div class="w-slate-head">
              <h2>${esc(d.heading || 'MARKETS & CRYPTO')}</h2>
              <span class="w-slate-badge">${quotes.length} QUOTES</span>
            </div>
            <div class="w-mkt-hero-grid">
              ${shown.length
                ? shown.map((q, i) => {
                    const up = Number(q.change_pct) >= 0;
                    const rangeText = (q.low_fmt && q.high_fmt) ? `${q.range_label || 'RANGE'} ${q.low_fmt} – ${q.high_fmt}` : (q.currency || '');
                    return `
                      <article class="w-mkt-card ${up ? 'is-up' : 'is-down'} ${oddLead && i === 0 ? 'is-lead' : ''}">
                        <div class="w-mkt-card-top">
                          <div class="w-mkt-sym">
                            <strong>${esc(q.symbol)}</strong>
                            <span>${esc(q.name)}</span>
                          </div>
                          <span class="w-mkt-pill ${up ? 'up' : 'down'}">${up ? '+' : ''}${Number(q.change_pct).toFixed(2)}%</span>
                        </div>
                        <div class="w-mkt-card-chart">${buildSpark(q.spark, up, true)}</div>
                        <div class="w-mkt-card-foot">
                          <strong class="w-mkt-big-price">${esc(q.price_fmt)}</strong>
                          <span class="w-mkt-range">${esc(rangeText)}</span>
                        </div>
                      </article>
                    `;
                  }).join('')
                : `<div class="slot-empty-placeholder">NO MARKET QUOTES LOADED</div>`}
            </div>
          </div>
        `;
        return;
      }

      // Compact single-column list for panel / tall slots
      const limit = size === 'panel' ? 5 : 7;
      el.innerHTML = `
        <div class="w-fill">
          <div class="w-slate-head">
            <h2>${esc(d.heading || 'MARKETS & CRYPTO')}</h2>
            <span class="w-slate-badge">${quotes.length} QUOTES</span>
          </div>
          <div class="w-mkt-list">
            ${quotes.length
              ? quotes.slice(0, limit).map((q) => {
                  const up = Number(q.change_pct) >= 0;
                  return `
                    <div class="w-mkt-row">
                      <div class="w-mkt-sym">
                        <strong>${esc(q.symbol)}</strong>
                        <span>${esc(q.name)}</span>
                      </div>
                      ${buildSpark(q.spark, up, false)}
                      <div class="w-mkt-val">
                        <strong>${esc(q.price_fmt)}</strong>
                        <span class="w-mkt-pct ${up ? 'up' : 'down'}">${up ? '+' : ''}${Number(q.change_pct).toFixed(2)}%</span>
                      </div>
                    </div>
                  `;
                }).join('')
              : `<div class="slot-empty-placeholder">NO MARKET QUOTES LOADED</div>`}
          </div>
        </div>
      `;
    },

    /* ==================== 10. WORLD CLOCKS ==================== */
    renderWorldClocks(el, slotObj, size) {
      const d = slotObj.data || {};
      const cities = d.cities || [];
      const fmt = d.clock_format || '24h';
      const isHero = size === 'hero' || size === 'tall' || size === 'full_stage';

      // Build minimalist Swiss/Huddashi SVG analog clock face (12 radial hairlines + live hands)
      const buildAnalogFace = () => {
        let ticks = '';
        for (let i = 0; i < 12; i++) {
          const ang = i * 30;
          const major = i % 3 === 0;
          ticks += `<line x1="50" y1="${major ? 6 : 8}" x2="50" y2="${major ? 14 : 12}" stroke="currentColor" stroke-width="${major ? 1.8 : 1}" opacity="${major ? 0.85 : 0.4}" transform="rotate(${ang} 50 50)"/>`;
        }
        return `
          <svg class="w-wclk-dial" viewBox="0 0 100 100" fill="none" aria-hidden="true">
            <circle cx="50" cy="50" r="46" stroke="currentColor" stroke-width="1" opacity="0.24"/>
            ${ticks}
            <line data-hand="h" x1="50" y1="50" x2="50" y2="25" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/>
            <line data-hand="m" x1="50" y1="50" x2="50" y2="16" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" opacity="0.92"/>
            <line data-hand="s" x1="50" y1="55" x2="50" y2="13" stroke="var(--hd-ed-cyan)" stroke-width="1" stroke-linecap="round"/>
            <circle cx="50" cy="50" r="2.6" fill="currentColor"/>
          </svg>
        `;
      };

      if (size === 'strip') {
        const maxC = (el.clientWidth > 0 && el.clientWidth < 680) ? 2 : 4;
        el.innerHTML = `
          <div class="w-strip-bar">
            ${cities.slice(0, maxC).map((c) => `
              <span class="transit-chip" data-wclk-tz="${esc(c.timezone)}" data-wclk-fmt="${esc(fmt)}">
                <span class="transit-badge">${esc(c.label.toUpperCase())}</span>
                <span class="transit-eta" data-wclk-time>--:--</span>
              </span>
            `).join('')}
          </div>
        `;
      } else if (size === 'banner' || size === 'wide') {
        const maxC = size === 'wide' ? 3 : 5;
        el.innerHTML = `
          <div class="w-wclk-row ${size === 'wide' ? 'is-compact' : ''}">
            ${cities.slice(0, maxC).map((c) => `
              <div class="w-wclk-chip" data-wclk-tz="${esc(c.timezone)}" data-wclk-fmt="${esc(fmt)}">
                <span class="w-wclk-city">${esc(c.label)}</span>
                <strong class="w-wclk-time" data-wclk-time>--:--</strong>
                ${size === 'banner' ? '<span class="w-wclk-meta" data-wclk-meta></span>' : ''}
              </div>
            `).join('')}
          </div>
        `;
      } else if (isHero) {
        el.innerHTML = `
          <div class="w-fill">
            <div class="w-slate-head">
              <h2>${esc(d.heading || 'WORLD CLOCKS')}</h2>
              <span class="w-slate-badge">${cities.length} ZONES</span>
            </div>
            <div class="w-wclk-hero-grid">
              ${cities.slice(0, 6).map((c) => `
                <article class="w-wclk-station" data-wclk-tz="${esc(c.timezone)}" data-wclk-fmt="${esc(fmt)}">
                  <div class="w-wclk-top">
                    <span class="w-wclk-city">${esc(c.label)}</span>
                    <span class="w-wclk-day" data-wclk-day></span>
                  </div>
                  <div class="w-wclk-dial-wrap">${buildAnalogFace()}</div>
                  <div class="w-wclk-readout">
                    <div class="w-wclk-big" data-wclk-time>--:--</div>
                    <div class="w-wclk-meta" data-wclk-meta></div>
                  </div>
                  <div class="w-wclk-bar">
                    <div class="w-wclk-bar-fill" data-wclk-fill style="width:50%;"></div>
                    <span class="w-wclk-bar-dot" data-wclk-dot style="left:50%;"></span>
                  </div>
                </article>
              `).join('')}
            </div>
          </div>
        `;
      } else {
        // Panel: clean 2x2 horological cards with mini 24h daylight bar
        el.innerHTML = `
          <div class="w-fill">
            <div class="w-slate-head">
              <h2>${esc(d.heading || 'WORLD CLOCKS')}</h2>
              <span class="w-slate-badge">${cities.length} ZONES</span>
            </div>
            <div class="w-wclk-grid">
              ${cities.slice(0, 4).map((c) => `
                <div class="w-wclk-card" data-wclk-tz="${esc(c.timezone)}" data-wclk-fmt="${esc(fmt)}">
                  <div class="w-wclk-top">
                    <span class="w-wclk-city">${esc(c.label)}</span>
                    <span class="w-wclk-day" data-wclk-day></span>
                  </div>
                  <div class="w-wclk-big" data-wclk-time>--:--</div>
                  <div class="w-wclk-meta" data-wclk-meta></div>
                  <div class="w-wclk-bar" style="margin-top:4px;">
                    <div class="w-wclk-bar-fill" data-wclk-fill style="width:50%;"></div>
                  </div>
                </div>
              `).join('')}
            </div>
          </div>
        `;
      }
      this.tickClocks();
    },

    /* ==================== 11. AMBIENT PHOTO FRAME ==================== */
    renderPhotoFrame(el, slotObj, size) {
      const d = slotObj.data || {};
      const photos = d.photos || [];
      if (!photos.length) {
        el.innerHTML = `<div class="slot-empty-placeholder">NO PHOTOS CONFIGURED</div>`;
        return;
      }
      const activeIdx = this.cycleTickIdx % photos.length;
      const fit = d.fit === 'contain' ? 'contain' : 'cover';

      el.innerHTML = `
        <div class="w-photo-stage" data-cycle-group="photos">
          ${photos.slice(0, 12).map((ph, i) => `
            <figure class="w-photo-slide ${i === activeIdx ? 'active' : ''}">
              <img src="${esc(ph.url)}" alt="${esc(ph.caption || '')}" style="object-fit:${fit};" />
              ${d.show_caption && (ph.caption || ph.credit) ? `
                <figcaption class="w-photo-cap">
                  ${ph.caption ? `<div class="w-photo-cap-t">${esc(ph.caption)}</div>` : ''}
                  ${ph.credit ? `<div class="w-photo-cap-c">${esc(ph.credit)}</div>` : ''}
                </figcaption>
              ` : ''}
            </figure>
          `).join('')}
        </div>
      `;
    },

    /* ==================== 12. CUSTOM HTML / JS EMBED ==================== */
    renderCustomHtml(el, slotObj) {
      const d = slotObj.data || {};
      const html = String(d.html || '');
      const css = String(d.css || '');
      const js = String(d.js || '');
      const mode = d.render_mode === 'inline' ? 'inline' : 'iframe';
      const heading = String(d.heading || 'Custom Widget');

      if (!html && !css && !js) {
        delete el.dataset.customSig;
        el.innerHTML = `<div class="slot-empty-placeholder">CUSTOM HTML WIDGET EMPTY</div>`;
        return;
      }

      // Preserve live iframe state & avoid re-executing inline JS timers/listeners on unchanged sync ticks
      const sig = `${mode}\u0000${heading}\u0000${css}\u0000${html}\u0000${js}`;
      if (el.dataset.customSig === sig && el.firstElementChild) {
        return;
      }
      el.dataset.customSig = sig;

      if (mode === 'inline') {
        el.innerHTML = `<div class="w-custom-inline">${css ? `<style>${css}</style>` : ''}${html}</div>`;
        if (js) {
          const s = document.createElement('script');
          s.textContent = js;
          el.appendChild(s);
        }
        return;
      }

      // Default: sandboxed iframe srcdoc filling the slot cleanly
      const doc = `<!DOCTYPE html><html><head><meta charset="utf-8"><style>html,body{margin:0;padding:0;width:100%;height:100%;overflow:hidden;background:transparent;color:#eaf4fa;font-family:"Montserrat",-apple-system,sans-serif;}${css}</style></head><body>${html}${js ? `<script>${js}<\/script>` : ''}</body></html>`;
      el.innerHTML = '';
      const ifr = document.createElement('iframe');
      ifr.className = 'w-custom-frame';
      ifr.setAttribute('sandbox', 'allow-scripts');
      ifr.setAttribute('title', heading);
      ifr.srcdoc = doc;
      el.appendChild(ifr);
    },

    /* ==================== 13. EDITORIAL NOTE ==================== */
    renderNotes(el, slotObj, size) {
      const d = slotObj.data || {};
      const lines = d.lines || [];
      if (size === 'strip' || size === 'wide' || size === 'banner') {
        const leadPlain = String(lines[0] || '').replace(/<[^>]+>/g, '').trim();
        el.innerHTML = `<div class="w-strip-bar"><span class="transit-chip"><span class="transit-badge">${esc(d.heading || 'NOTE')}</span>${leadPlain ? `<span class="w-strip-txt">${esc(leadPlain)}</span>` : ''}</span></div>`;
        return;
      }
      el.innerHTML = `
        <div class="w-fill">
          <div class="w-ed-meta"><span>${esc(d.kicker || 'N01 · BRIEF')}</span></div>
          <div class="w-ed-hero">
            <h2 class="w-ed-title">${esc(d.heading || 'BRIEFING')}</h2>
            ${d.stat ? `<div class="w-ed-stat"><strong>${esc(d.stat)}</strong><div class="w-ed-stat-side"><span>${esc(d.stat_label || '')}</span></div></div>` : ''}
          </div>
          <div class="w-ed-reading">
            ${lines.map((ln, i) => `<p class="w-ed-line ${i === 0 ? 'focus' : ''}">${safeRichLine(ln)}</p>`).join('')}
          </div>
        </div>
      `;
    },

    /* ==================== INTERACTIONS & CYCLING ==================== */
    bindToggles(container, slotObj) {
      container.querySelectorAll('[data-toggle-iid]').forEach((row) => {
        row.addEventListener('click', async () => {
          const wid = Number(row.getAttribute('data-toggle-wid'));
          const iid = Number(row.getAttribute('data-toggle-iid'));
          const extId = row.getAttribute('data-toggle-ext') || '';
          try {
            const res = await fetch('/api/v/' + encodeURIComponent(this.state.page.token) + '/toggle', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ widget_id: wid, item_id: iid, external_id: extId }),
            });
            if (!res.ok) return;
            const out = await res.json();
            if (!out.ok) return;
            const items = slotObj.data?.items || [];
            const item = iid > 0
              ? items.find((x) => Number(x.id) === iid)
              : items.find((x) => String(x.external_id || '') === extId);
            if (item) {
              if (out.item_type === 'reminder') {
                item.state = out.state;
                item.completed = out.completed ? 1 : 0;
              } else {
                item.completed = out.completed ? 1 : 0;
              }
              this.renderSlot(container, slotObj, this.state.page.theme);
            }
          } catch (e) {}
        });
      });
    },

    syncWeatherMood(activeCard) {
      if (!activeCard) return;
      const mood = activeCard.getAttribute('data-day-mood') || 'clear';
      const spread = activeCard.closest('.w-wx-spread');
      if (spread) {
        spread.setAttribute('data-wx-mood', mood);
        if (spread.getAttribute('data-wx-sync-wall') === '1') {
          const wxOv = window.MyVyuDisplay?.appearance?.motion?.weather_override;
          const vp = document.getElementById('wall-viewport');
          if (vp && (!wxOv || wxOv === 'auto')) vp.setAttribute('data-mood', mood);
          if (this.state?.page) this.state.page.mood = mood;
        }
      }
    },

    syncNewsStage(activeBtn) {
      if (!activeBtn) return;
      const idx = activeBtn.getAttribute('data-news-idx');
      const wrap = activeBtn.closest('.w-news-hero-wrap');
      if (!wrap || idx === null) return;
      const slides = wrap.querySelectorAll('.w-news-slide');
      slides.forEach((s) => s.classList.toggle('active', s.getAttribute('data-news-idx') === idx));
      const counter = wrap.querySelector('[data-news-counter]');
      if (counter && slides.length) {
        const suffix = counter.textContent.includes('·') ? counter.textContent.slice(counter.textContent.indexOf('·')) : '';
        counter.textContent = `${String(Number(idx) + 1).padStart(2, '0')} / ${String(slides.length).padStart(2, '0')} ${suffix}`.trim();
      }
    },

    advanceCycles() {
      document.querySelectorAll('[data-cycle-group]').forEach((grp) => {
        const children = Array.from(grp.children);
        // Only cycle through rows that are actually on screen (see OVERFLOW FIT)
        const pool = children.filter((c) => !c.classList.contains('is-fit-clipped'));
        if (pool.length < 2) return;
        const activeEl = pool[this.cycleTickIdx % pool.length];
        children.forEach((c) => {
          c.classList.toggle('active', c === activeEl);
          c.classList.toggle('focus', c === activeEl);
        });
        const kind = grp.getAttribute('data-cycle-group');
        if (kind === 'days') {
          this.syncWeatherMood(activeEl);
        } else if (kind === 'news_hero') {
          this.syncNewsStage(activeEl);
        }
      });
      this.scheduleFit();
    },
  };

  window.MyVyuWidgets = WidgetEngine;
})();
