/* ==========================================================================
   myvyu — Huddashi Display Core Runtime
   Live TZ clock, 60s hairline, atmospheric sky canvas, SVG glyphs, auto-sync
   ========================================================================== */

(function () {
  'use strict';

  const MyVyuDisplay = {};

  /* === 1. Crisp Inline SVG Weather Glyphs (Zero Unicode Emojis) === */
  MyVyuDisplay.weatherSvgInner = function (icon, strokeColor) {
    const c = strokeColor || 'currentColor';
    switch (icon) {
      case 'sun':
        return `
          <g class="wx-svg-sun-rays" stroke="${c}">
            <line x1="22" y1="4" x2="22" y2="9"/>
            <line x1="22" y1="35" x2="22" y2="40"/>
            <line x1="4" y1="22" x2="9" y2="22"/>
            <line x1="35" y1="22" x2="40" y2="22"/>
            <line x1="9.3" y1="9.3" x2="12.8" y2="12.8"/>
            <line x1="31.2" y1="31.2" x2="34.7" y2="34.7"/>
            <line x1="34.7" y1="9.3" x2="31.2" y2="12.8"/>
            <line x1="12.8" y1="31.2" x2="9.3" y2="34.7"/>
          </g>
          <circle cx="22" cy="22" r="7.5" stroke="${c}"/>
        `;
      case 'moon':
        return `
          <path d="M29.5 27.5A10.5 10.5 0 0 1 16.5 14.5a10.5 10.5 0 1 0 13 13Z" stroke="${c}"/>
          <circle cx="32" cy="12" r="1.2" fill="${c}" stroke="none"/>
          <circle cx="36" cy="18" r="0.9" fill="${c}" stroke="none"/>
        `;
      case 'partly':
        return `
          <g class="wx-svg-sun-rays" stroke="${c}" opacity="0.88">
            <line x1="16" y1="5" x2="16" y2="8.5"/>
            <line x1="5" y1="16" x2="8.5" y2="16"/>
            <line x1="8.2" y1="8.2" x2="10.8" y2="10.8"/>
            <line x1="23.8" y1="8.2" x2="21.2" y2="10.8"/>
          </g>
          <circle cx="16" cy="16" r="5" stroke="${c}"/>
          <path class="wx-svg-cloud" d="M15 32h17a6.5 6.5 0 0 0 .8-12.9A8.2 8.2 0 0 0 17 17.8a5.6 5.6 0 0 0-2 14.2Z" stroke="${c}" fill="rgba(16,33,45,0.28)"/>
        `;
      case 'cloud':
        return `
          <path class="wx-svg-cloud-b" d="M11 26h15a5 5 0 0 0 .5-10A6.5 6.5 0 0 0 14 14.5a4.5 4.5 0 0 0-3 11.5Z" stroke="${c}" opacity="0.5"/>
          <path class="wx-svg-cloud" d="M13 33h19a6.8 6.8 0 0 0 .9-13.5A8.6 8.6 0 0 0 16.4 18a5.8 5.8 0 0 0-3.4 15Z" stroke="${c}"/>
        `;
      case 'fog':
        return `
          <path class="wx-svg-cloud" d="M12 24h20a5.8 5.8 0 0 0 .7-11.5A7.6 7.6 0 0 0 18 11.2 5.2 5.2 0 0 0 12 24Z" stroke="${c}"/>
          <line x1="8" y1="29.5" x2="36" y2="29.5" stroke="${c}" opacity="0.75"/>
          <line x1="12" y1="34.5" x2="32" y2="34.5" stroke="${c}" opacity="0.55"/>
        `;
      case 'rain':
        return `
          <path class="wx-svg-cloud" d="M12 25h20a5.8 5.8 0 0 0 .7-11.5A7.6 7.6 0 0 0 18 12.2 5.2 5.2 0 0 0 12 25Z" stroke="${c}"/>
          <line class="wx-svg-drop"    x1="15" y1="29" x2="13.5" y2="35" stroke="var(--hd-ed-cyan)"/>
          <line class="wx-svg-drop d2" x1="22" y1="29" x2="20.5" y2="35" stroke="var(--hd-ed-cyan)"/>
          <line class="wx-svg-drop d3" x1="29" y1="29" x2="27.5" y2="35" stroke="var(--hd-ed-cyan)"/>
        `;
      case 'snow':
        return `
          <path class="wx-svg-cloud" d="M12 25h20a5.8 5.8 0 0 0 .7-11.5A7.6 7.6 0 0 0 18 12.2 5.2 5.2 0 0 0 12 25Z" stroke="${c}"/>
          <circle class="wx-svg-drop"    cx="15" cy="31" r="1.4" fill="${c}" stroke="none"/>
          <circle class="wx-svg-drop d2" cx="22" cy="32" r="1.4" fill="${c}" stroke="none"/>
          <circle class="wx-svg-drop d3" cx="29" cy="31" r="1.4" fill="${c}" stroke="none"/>
        `;
      case 'storm':
        return `
          <path class="wx-svg-cloud" d="M12 24h20a5.8 5.8 0 0 0 .7-11.5A7.6 7.6 0 0 0 18 11.2 5.2 5.2 0 0 0 12 24Z" stroke="${c}"/>
          <polyline points="23,25 19,32 23.5,32 20.5,39" stroke="#C7C03F" stroke-width="2"/>
        `;
      default:
        return MyVyuDisplay.weatherSvgInner('partly', c);
    }
  };

  /* === 2. Live Timezone Clock & 60-Second Top Progress Hairline === */
  MyVyuDisplay.startClock = function (opts) {
    const tz = opts.timezone || 'UTC';
    const format = opts.clockFormat || '24h';
    const hhEl = document.getElementById(opts.hhId || 'hd-hh');
    const mmEl = document.getElementById(opts.mmId || 'hd-mm');
    const ampmEl = opts.ampmId ? document.getElementById(opts.ampmId) : null;
    const dateEl = opts.dateId ? document.getElementById(opts.dateId) : null;
    const lineEl = document.getElementById(opts.hairlineId || 'second-hairline');

    function tick() {
      const now = new Date();
      try {
        const parts = new Intl.DateTimeFormat('en-US', {
          timeZone: tz,
          hour: '2-digit',
          minute: '2-digit',
          second: '2-digit',
          weekday: 'long',
          month: '2-digit',
          day: '2-digit',
          hour12: format === '12h',
        }).formatToParts(now);

        const map = {};
        parts.forEach((p) => { map[p.type] = p.value; });

        if (hhEl && map.hour) hhEl.textContent = map.hour;
        if (mmEl && map.minute) mmEl.textContent = map.minute;
        if (ampmEl) ampmEl.textContent = map.dayPeriod ? map.dayPeriod.toUpperCase() : '';
        if (dateEl && map.weekday && map.month && map.day) {
          dateEl.textContent = `${map.weekday.toUpperCase()} ${map.month}.${map.day}`;
        }
      } catch (e) {
        if (hhEl) hhEl.textContent = String(now.getHours()).padStart(2, '0');
        if (mmEl) mmEl.textContent = String(now.getMinutes()).padStart(2, '0');
      }

      if (lineEl) {
        const sec = now.getSeconds() + now.getMilliseconds() / 1000;
        lineEl.style.width = ((sec / 60) * 100).toFixed(2) + '%';
      }
    }

    tick();
    setInterval(tick, 250);
  };

  /* === 2b. Global Appearance & Ambient Motion Sync === */
  MyVyuDisplay.appearance = null;
  let skyCanvasRestart = null;

  MyVyuDisplay.applyAppearance = function (appearance) {
    if (!appearance || typeof appearance !== 'object') return;
    MyVyuDisplay.appearance = appearance;

    const c = appearance.colors || {};
    const rgb = appearance.rgb || {};
    const root = document.documentElement;
    const setVar = (name, val) => { if (val) root.style.setProperty(name, val); };

    setVar('--aw-slate-lit', c.bg_lit);
    setVar('--aw-slate-mid', c.bg_mid);
    setVar('--aw-slate-deep', c.bg_deep);
    setVar('--hd-night-lit', c.bg_lit);
    setVar('--hd-night-mid', c.bg_mid);
    setVar('--hd-night-shadow', c.bg_deep);
    setVar('--hd-night-deep', c.bg_deep);
    setVar('--aw-paper', c.paper_bg);
    setVar('--hd-ed-paper', c.paper_bg);
    setVar('--hd-ed-signal', c.primary);
    setVar('--hd-ed-emerald', c.primary);
    setVar('--hd-ed-cyan', c.secondary);
    if (appearance.secondary_deep) setVar('--hd-ed-deep-teal', appearance.secondary_deep);
    setVar('--hd-ed-violet', c.tertiary);
    setVar('--hd-clin-alert', c.alert);
    setVar('--hd-signal-rgb', rgb.primary);
    setVar('--hd-cyan-rgb', rgb.secondary);
    setVar('--hd-violet-rgb', rgb.tertiary);
    setVar('--hd-alert-rgb', rgb.alert);
    setVar('--hd-lit-rgb', rgb.bg_lit);
    setVar('--hd-mid-rgb', rgb.bg_mid);
    setVar('--hd-deep-rgb', rgb.bg_deep);

    const m = appearance.motion || {};
    const body = document.body;
    if (body) {
      body.setAttribute('data-anim-wash', m.enable_light_wash === false ? '0' : '1');
      body.setAttribute('data-anim-sheen', m.enable_sheen === false ? '0' : '1');
      body.setAttribute('data-anim-hairline', m.enable_second_hairline === false ? '0' : '1');
      body.setAttribute('data-anim-pulse', m.enable_pulse_dots === false ? '0' : '1');
      body.setAttribute('data-anim-weather', m.enable_weather_reactive === false ? '0' : '1');
      body.setAttribute('data-motion-speed', m.motion_speed || 'calm');
      body.setAttribute('data-bg-blur', m.bg_blur || 'off');
    }

    const vp = document.getElementById('wall-viewport');
    if (vp && m.weather_override && m.weather_override !== 'auto') {
      vp.setAttribute('data-mood', m.weather_override);
    }

    const customBg = document.getElementById('ambient-custom-bg');
    if (customBg) {
      const wantCustom = m.bg_effect === 'custom_url' && typeof m.custom_bg_url === 'string' && /^https?:\/\//i.test(m.custom_bg_url);
      if (wantCustom) {
        if (customBg.getAttribute('src') !== m.custom_bg_url) {
          customBg.setAttribute('src', m.custom_bg_url);
        }
        customBg.classList.add('is-active');
      } else {
        customBg.classList.remove('is-active');
        if (customBg.hasAttribute('src')) {
          customBg.removeAttribute('src');
        }
      }
    }

    if (typeof skyCanvasRestart === 'function') {
      skyCanvasRestart();
    }
  };

  /* === 3. Living Multi-Mode & Full-Weather Atmospheric Sky Canvas === */
  MyVyuDisplay.startSkyCanvas = function (canvasId, getMood, isLightGlass) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    // Optional foreground weather canvas (sits above the frosted blur veil, under widgets)
    const wxCanvas = document.getElementById('ambient-weather-canvas');
    const wxCtx = wxCanvas ? wxCanvas.getContext('2d') : null;

    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let w = 0, h = 0, dpr = 1;
    let rafId = null;
    let simTime = 0;
    let lastTs = 0;

    const motes = Array.from({ length: 28 }, (_, i) => ({
      x: Math.random(),
      y: Math.random(),
      r: 0.9 + (i % 4) * 0.55,
      vx: 0.00018 + (i % 5) * 0.00008,
      vy: -0.00006 + ((i % 3) - 1) * 0.00005,
      phase: Math.random() * Math.PI * 2,
    }));

    const nodes = Array.from({ length: 26 }, (_, i) => ({
      x: Math.random(),
      y: Math.random(),
      vx: ((i % 2 === 0 ? 1 : -1) * (0.00010 + (i % 5) * 0.00003)),
      vy: ((i % 3 === 0 ? 1 : -1) * (0.00008 + (i % 4) * 0.00003)),
      r: 1.1 + (i % 3) * 0.45,
      phase: Math.random() * Math.PI * 2,
    }));

    const drops = Array.from({ length: 70 }, (_, i) => ({
      x: Math.random(),
      y: Math.random(),
      len: 10 + (i % 5) * 3.5,
      speed: 0.0075 + (i % 6) * 0.0018,
      alpha: 0.16 + (i % 4) * 0.055,
    }));

    const flakes = Array.from({ length: 52 }, (_, i) => ({
      x: Math.random(),
      y: Math.random(),
      r: 1.1 + (i % 4) * 0.75,
      vy: 0.00075 + (i % 5) * 0.00028,
      swayAmp: 0.00035 + (i % 4) * 0.00015,
      swaySpd: 0.55 + (i % 5) * 0.18,
      phase: Math.random() * Math.PI * 2,
      alpha: 0.22 + (i % 4) * 0.10,
    }));

    const stars = Array.from({ length: 44 }, (_, i) => ({
      x: (i * 0.137 + Math.random() * 0.1) % 1,
      y: Math.random() * 0.76,
      r: 0.65 + (i % 4) * 0.35,
      spd: 0.65 + (i % 5) * 0.35,
      phase: Math.random() * Math.PI * 2,
    }));

    const clouds = Array.from({ length: 8 }, (_, i) => ({
      x: (i / 8) + Math.random() * 0.08,
      y: 0.08 + (i % 3) * 0.13 + Math.random() * 0.04,
      rx: 0.20 + (i % 3) * 0.08,
      ry: 0.055 + (i % 2) * 0.032,
      vx: 0.000055 + (i % 4) * 0.000024,
      alpha: 0.085 + (i % 3) * 0.032,
    }));

    const fogBands = Array.from({ length: 5 }, (_, i) => ({
      y: 0.42 + i * 0.12,
      h: 0.14 + (i % 2) * 0.05,
      spd: 0.16 + i * 0.05,
      phase: i * 1.4,
      alpha: 0.055 + (i % 3) * 0.022,
    }));

    // 1) Randomized living Circuit Board traces (orthogonal + 45-deg PCB routing that regenerates organically)
    const pcbDirs = [
      { x: 1, y: 0 }, { x: -1, y: 0 }, { x: 0, y: 1 }, { x: 0, y: -1 },
      { x: 0.707, y: 0.707 }, { x: -0.707, y: 0.707 }, { x: 0.707, y: -0.707 }, { x: -0.707, y: -0.707 },
    ];
    function spawnCircuitTrace(initial) {
      const gridStep = 0.04;
      const snap = (v) => Math.round(v / gridStep) * gridStep;
      const fromEdge = Math.random() < 0.45;
      let cx, cy, dirIdx;
      if (fromEdge) {
        const edge = Math.floor(Math.random() * 4);
        if (edge === 0) { cx = 0; cy = snap(0.08 + Math.random() * 0.84); dirIdx = 0; }
        else if (edge === 1) { cx = 1; cy = snap(0.08 + Math.random() * 0.84); dirIdx = 1; }
        else if (edge === 2) { cx = snap(0.08 + Math.random() * 0.84); cy = 0; dirIdx = 2; }
        else { cx = snap(0.08 + Math.random() * 0.84); cy = 1; dirIdx = 3; }
      } else {
        cx = snap(0.08 + Math.random() * 0.84);
        cy = snap(0.08 + Math.random() * 0.84);
        dirIdx = Math.floor(Math.random() * 4);
      }
      const pts = [{ x: cx, y: cy }];
      const segCount = 4 + Math.floor(Math.random() * 4);
      for (let s = 0; s < segCount; s++) {
        const d = pcbDirs[dirIdx];
        const isDiag = dirIdx >= 4;
        const len = isDiag
          ? (0.04 + Math.random() * 0.055)
          : (0.09 + Math.random() * 0.18);
        cx = Math.max(-0.02, Math.min(1.02, cx + d.x * len));
        cy = Math.max(-0.02, Math.min(1.02, cy + d.y * len));
        pts.push({ x: cx, y: cy });
        // Alternate cleanly between orthogonal and 45-degree chamfer bends
        if (!isDiag) {
          const diagChoices = dirIdx === 0 ? [4, 6] : (dirIdx === 1 ? [5, 7] : (dirIdx === 2 ? [4, 5] : [6, 7]));
          dirIdx = diagChoices[Math.floor(Math.random() * diagChoices.length)];
        } else {
          const orthoChoices = dirIdx === 4 ? [0, 2] : (dirIdx === 5 ? [1, 2] : (dirIdx === 6 ? [0, 3] : [1, 3]));
          dirIdx = orthoChoices[Math.floor(Math.random() * orthoChoices.length)];
        }
      }
      return {
        pts,
        prog: initial ? Math.random() * 1.45 : -0.15 - Math.random() * 0.25,
        speed: 0.20 + Math.random() * 0.22,
        usePrimary: Math.random() < 0.65,
      };
    }
    const circuitTraces = Array.from({ length: 22 }, () => spawnCircuitTrace(true));

    // 6) Deep Ocean Rising Bubbles
    const bubbles = Array.from({ length: 56 }, (_, i) => {
      const tier = i % 10 === 0 ? 2 : (i % 3 === 0 ? 1 : 0); // mostly small/med, occasional large hero bubble
      return {
        x: Math.random(),
        y: Math.random(),
        r: tier === 2 ? (8.5 + Math.random() * 6.5) : (tier === 1 ? (4.0 + Math.random() * 3.8) : (1.6 + Math.random() * 2.0)),
        vy: tier === 2 ? (0.00055 + Math.random() * 0.0003) : (tier === 1 ? (0.00075 + Math.random() * 0.00045) : (0.00095 + Math.random() * 0.0006)),
        wobbleAmp: tier === 2 ? 0.00055 : (tier === 1 ? 0.00042 : 0.00028),
        wobbleSpd: 0.75 + Math.random() * 0.95,
        phase: Math.random() * Math.PI * 2,
        tier,
      };
    });

    // 2) FTL Warp 3D starfield
    const warpStars = Array.from({ length: 150 }, (_, i) => ({
      x: (Math.random() - 0.5) * 2.0,
      y: (Math.random() - 0.5) * 2.0,
      z: Math.random(),
      pz: 0,
      tint: i % 5,
    }));

    // 3) Digital Telemetry Rain columns
    const matrixGlyphs = '0123456789ABCDEF<>+=-:アイウエオカキクケコサシスセソタチツテトナニヌネノ';
    const matrixCols = Array.from({ length: 46 }, (_, i) => ({
      xFrac: (i + 0.5) / 46,
      y: Math.random() * 1.4 - 0.2,
      speed: 0.18 + (i % 6) * 0.048,
      len: 10 + (i % 9) * 2,
      seed: i * 31 + 7,
    }));

    // 4) Orbital Radar transient blips
    const radarBlips = Array.from({ length: 14 }, (_, i) => ({
      angle: (i / 14) * Math.PI * 2 + Math.random() * 0.35,
      dist: 0.16 + ((i * 0.19) % 0.72),
      r: 2.2 + (i % 3) * 1.0,
      isPrimary: i % 3 === 0,
    }));

    // 5) Rising Luminous Embers
    const embers = Array.from({ length: 58 }, (_, i) => ({
      x: Math.random(),
      y: Math.random(),
      r: 1.0 + (i % 4) * 0.85,
      vy: 0.00055 + (i % 5) * 0.00032,
      sway: 0.00045 + (i % 4) * 0.00022,
      spd: 0.65 + (i % 5) * 0.24,
      phase: Math.random() * Math.PI * 2,
      tier: i % 3,
    }));

    function resize() {
      // When the rotation player enlarges this page (Content Scale), render the canvas
      // at the enlarged resolution so ambient particles stay crisp.
      const contentScale = Math.max(1, (Number(document.body?.dataset.contentScale) || 100) / 100);
      dpr = Math.min((window.devicePixelRatio || 1) * contentScale, 3);
      const rect = canvas.getBoundingClientRect();
      w = Math.max(1, rect.width);
      h = Math.max(1, rect.height);
      canvas.width = Math.round(w * dpr);
      canvas.height = Math.round(h * dpr);
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      if (wxCanvas && wxCtx) {
        wxCanvas.width = Math.round(w * dpr);
        wxCanvas.height = Math.round(h * dpr);
        wxCtx.setTransform(dpr, 0, 0, dpr, 0, 0);
      }
    }

    resize();
    window.addEventListener('resize', resize);

    function getRgb() {
      const rgb = MyVyuDisplay.appearance?.rgb || {};
      return {
        primary: rgb.primary || '0, 214, 137',
        secondary: rgb.secondary || '32, 152, 183',
        tertiary: rgb.tertiary || '106, 103, 165',
      };
    }

    function drawRibbons(t, pal) {
      for (let r = 0; r < 2; r++) {
        ctx.beginPath();
        const baseY = h * (0.48 + r * 0.24);
        const amp = 10 + r * 6;
        for (let x = 0; x <= w; x += 28) {
          const y = baseY + Math.sin(x * 0.0045 + t * (0.32 + r * 0.12) + r * 1.6) * amp;
          if (x === 0) ctx.moveTo(x, y);
          else ctx.lineTo(x, y);
        }
        if (isLightGlass) {
          ctx.strokeStyle = r === 0 ? `rgba(${pal.secondary}, 0.26)` : `rgba(${pal.primary}, 0.22)`;
          ctx.lineWidth = 1.4;
        } else {
          ctx.strokeStyle = r === 0 ? 'rgba(255, 255, 255, 0.12)' : `rgba(${pal.secondary}, 0.18)`;
          ctx.lineWidth = 1.2;
        }
        ctx.stroke();
      }
    }

    function drawWeatherLayer(wCtx, mood, t, mult, isStatic, pal) {
      if (mood === 'rain' || mood === 'drizzle' || mood === 'storm') {
        const count = mood === 'drizzle' ? 30 : (mood === 'storm' ? 70 : 52);
        const speedMul = mood === 'drizzle' ? 0.62 : (mood === 'storm' ? 1.38 : 1.0);
        const slant = mood === 'storm' ? 0.28 : 0.18;
        wCtx.lineWidth = mood === 'drizzle' ? 0.85 : 1.05;
        for (let i = 0; i < count; i++) {
          const d = drops[i];
          if (!isStatic) {
            d.y += d.speed * speedMul * mult;
            d.x -= d.speed * speedMul * slant * mult;
            if (d.y > 1.08) { d.y = -0.05; d.x = Math.random() * 1.18; }
          }
          const px = d.x * w;
          const py = d.y * h;
          const len = d.len * (mood === 'drizzle' ? 0.72 : (mood === 'storm' ? 1.25 : 1.0));
          wCtx.strokeStyle = isLightGlass
            ? `rgba(${pal.secondary}, ${(d.alpha * 1.15).toFixed(3)})`
            : `rgba(224, 240, 250, ${d.alpha.toFixed(3)})`;
          wCtx.beginPath();
          wCtx.moveTo(px, py);
          wCtx.lineTo(px - len * (slant + 0.04), py + len);
          wCtx.stroke();
        }
        // Subtle, calm distant sheet lightning shimmer on storm
        if (mood === 'storm' && !isStatic) {
          const cycle = t % 9.5;
          let flash = 0;
          if (cycle > 8.6 && cycle < 8.82) flash = Math.sin(((cycle - 8.6) / 0.22) * Math.PI) * 0.11;
          else if (cycle > 8.95 && cycle < 9.12) flash = Math.sin(((cycle - 8.95) / 0.17) * Math.PI) * 0.07;
          if (flash > 0.005) {
            const lg = wCtx.createRadialGradient(w * 0.32, h * 0.12, 10, w * 0.32, h * 0.18, w * 0.52);
            lg.addColorStop(0, `rgba(235, 244, 255, ${flash.toFixed(3)})`);
            lg.addColorStop(1, 'rgba(235, 244, 255, 0)');
            wCtx.fillStyle = lg;
            wCtx.fillRect(0, 0, w, h * 0.65);
          }
        }
      } else if (mood === 'snow') {
        for (const f of flakes) {
          if (!isStatic) {
            f.y += f.vy * mult;
            f.x += Math.sin(t * f.swaySpd + f.phase) * f.swayAmp * mult;
            if (f.y > 1.05) { f.y = -0.04; f.x = Math.random(); }
            if (f.x < -0.04) f.x = 1.04;
            if (f.x > 1.04) f.x = -0.04;
          }
          const px = f.x * w;
          const py = f.y * h;
          const grad = wCtx.createRadialGradient(px, py, 0, px, py, f.r * 2.1);
          const col = isLightGlass ? pal.secondary : '240, 248, 255';
          grad.addColorStop(0, `rgba(${col}, ${f.alpha.toFixed(3)})`);
          grad.addColorStop(1, `rgba(${col}, 0)`);
          wCtx.fillStyle = grad;
          wCtx.beginPath();
          wCtx.arc(px, py, f.r * 2.1, 0, Math.PI * 2);
          wCtx.fill();
        }
      } else if (mood === 'fog') {
        for (const b of fogBands) {
          const shiftX = Math.sin(t * b.spd + b.phase) * w * 0.08;
          const cy = b.y * h;
          const bh = b.h * h;
          const grad = wCtx.createLinearGradient(0, cy - bh, 0, cy + bh);
          const a = b.alpha * (0.76 + 0.24 * Math.sin(t * 0.35 + b.phase));
          grad.addColorStop(0, 'rgba(235, 244, 250, 0)');
          grad.addColorStop(0.5, `rgba(235, 244, 250, ${a.toFixed(3)})`);
          grad.addColorStop(1, 'rgba(235, 244, 250, 0)');
          wCtx.fillStyle = grad;
          wCtx.fillRect(shiftX - w * 0.1, cy - bh, w * 1.2, bh * 2);
        }
      } else if (mood === 'partly') {
        // Soft diffused daylight peek behind 4 distinct drifting cloud puffs (no strong sunbeams)
        const sunPulse = 0.88 + 0.12 * Math.sin(t * 0.32);
        const sg = wCtx.createRadialGradient(w * 0.16, h * 0.10, 12, w * 0.16, h * 0.10, w * 0.34);
        sg.addColorStop(0, `rgba(255, 242, 214, ${(0.12 * sunPulse).toFixed(3)})`);
        sg.addColorStop(0.5, `rgba(255, 232, 195, ${(0.045 * sunPulse).toFixed(3)})`);
        sg.addColorStop(1, 'rgba(255, 232, 195, 0)');
        wCtx.fillStyle = sg;
        wCtx.fillRect(0, 0, w * 0.6, h * 0.55);

        // 4 clearly separated, airy sunlit cloud puffs drifting across open sky
        for (let i = 0; i < 4; i++) {
          const c = clouds[i];
          if (!isStatic) {
            c.x += c.vx * 1.35 * mult;
            if (c.x - c.rx > 1.12) c.x = -c.rx - 0.08;
          }
          const cx = c.x * w;
          const cy = (0.12 + (i % 3) * 0.13) * h;
          const rad = c.rx * w * 0.88;
          const lobes = [
            { dx: 0, dy: 0, s: 1.0, a: 0.155 },
            { dx: -rad * 0.36, dy: rad * 0.05, s: 0.72, a: 0.12 },
            { dx: rad * 0.38, dy: rad * 0.04, s: 0.76, a: 0.13 },
          ];
          for (const lb of lobes) {
            wCtx.save();
            wCtx.translate(cx + lb.dx, cy + lb.dy);
            wCtx.scale(1, 0.36);
            const r = rad * lb.s;
            const grad = wCtx.createRadialGradient(0, -r * 0.18, r * 0.06, 0, 0, r);
            grad.addColorStop(0, `rgba(255, 251, 245, ${lb.a.toFixed(3)})`);
            grad.addColorStop(0.6, `rgba(236, 244, 250, ${(lb.a * 0.48).toFixed(3)})`);
            grad.addColorStop(1, 'rgba(236, 244, 250, 0)');
            wCtx.fillStyle = grad;
            wCtx.beginPath();
            wCtx.arc(0, 0, r, 0, Math.PI * 2);
            wCtx.fill();
            wCtx.restore();
          }
        }
      } else if (mood === 'cloud') {
        // Full overcast canopy blanket across upper sky + slow layered cloud deck (no sunbreak)
        const canopy = wCtx.createLinearGradient(0, 0, 0, h * 0.58);
        canopy.addColorStop(0, isLightGlass ? 'rgba(130, 148, 162, 0.24)' : 'rgba(182, 198, 210, 0.16)');
        canopy.addColorStop(0.55, isLightGlass ? 'rgba(130, 148, 162, 0.10)' : 'rgba(160, 178, 192, 0.075)');
        canopy.addColorStop(1, 'rgba(160, 178, 192, 0)');
        wCtx.fillStyle = canopy;
        wCtx.fillRect(0, 0, w, h * 0.58);

        // 8 dense, wide overlapping cloud strata drifting smoothly across top half
        for (let i = 0; i < clouds.length; i++) {
          const c = clouds[i];
          if (!isStatic) {
            c.x += c.vx * 0.78 * mult;
            if (c.x - c.rx * 1.3 > 1.12) c.x = -c.rx * 1.3 - 0.05;
          }
          const cx = c.x * w;
          const cy = c.y * h;
          const rad = c.rx * w * 1.35;
          wCtx.save();
          wCtx.translate(cx, cy);
          wCtx.scale(1, (c.ry * h * 1.25) / Math.max(1, rad));
          const grad = wCtx.createRadialGradient(0, 0, rad * 0.08, 0, 0, rad);
          const a = c.alpha * 1.35;
          grad.addColorStop(0, `rgba(216, 226, 234, ${a.toFixed(3)})`);
          grad.addColorStop(0.55, `rgba(194, 208, 218, ${(a * 0.55).toFixed(3)})`);
          grad.addColorStop(1, 'rgba(194, 208, 218, 0)');
          wCtx.fillStyle = grad;
          wCtx.beginPath();
          wCtx.arc(0, 0, rad, 0, Math.PI * 2);
          wCtx.fill();
          wCtx.restore();
        }
      } else if (mood === 'clear_night') {
        for (const s of stars) {
          const tw = 0.22 + 0.62 * (0.5 + 0.5 * Math.sin(t * s.spd + s.phase));
          wCtx.fillStyle = `rgba(240, 246, 255, ${(tw * 0.72).toFixed(3)})`;
          wCtx.beginPath();
          wCtx.arc(s.x * w, s.y * h, s.r, 0, Math.PI * 2);
          wCtx.fill();
        }
      } else if (mood === 'clear') {
        // Radiant golden solar corona + naturally feathered tapered sun-ray cones + warm shimmer
        const sx = w * 0.06;
        const sy = h * 0.02;
        const maxDim = Math.max(w, h);
        const breathe = 0.88 + 0.12 * Math.sin(t * 0.36);

        const outer = wCtx.createRadialGradient(sx, sy, 4, sx, sy, maxDim * 0.68);
        outer.addColorStop(0, `rgba(255, 248, 224, ${(0.34 * breathe).toFixed(3)})`);
        outer.addColorStop(0.16, `rgba(255, 230, 168, ${(0.20 * breathe).toFixed(3)})`);
        outer.addColorStop(0.42, `rgba(255, 212, 138, ${(0.085 * breathe).toFixed(3)})`);
        outer.addColorStop(0.75, `rgba(255, 200, 128, ${(0.02 * breathe).toFixed(3)})`);
        outer.addColorStop(1, 'rgba(255, 200, 128, 0)');
        wCtx.fillStyle = outer;
        wCtx.fillRect(0, 0, w, h);

        const core = wCtx.createRadialGradient(sx, sy, 0, sx, sy, w * 0.11);
        core.addColorStop(0, `rgba(255, 254, 244, ${(0.50 * breathe).toFixed(3)})`);
        core.addColorStop(0.35, `rgba(255, 238, 192, ${(0.24 * breathe).toFixed(3)})`);
        core.addColorStop(1, 'rgba(255, 238, 192, 0)');
        wCtx.fillStyle = core;
        wCtx.beginPath();
        wCtx.arc(sx, sy, w * 0.11, 0, Math.PI * 2);
        wCtx.fill();

        wCtx.save();
        wCtx.translate(sx, sy);
        const rayAngles = [0.22, 0.44, 0.68, 0.94, 1.18];
        for (let i = 0; i < rayAngles.length; i++) {
          const theta = rayAngles[i] + Math.sin(t * 0.14 + i * 1.3) * 0.03;
          const len = maxDim * (0.68 + (i % 2) * 0.22);
          const halfArc = 0.055 + (i % 3) * 0.018;
          const baseA = (0.042 + 0.022 * Math.sin(t * 0.30 + i * 1.7)) * breathe;
          const layers = [
            { mult: 1.75, a: baseA * 0.28 },
            { mult: 1.15, a: baseA * 0.48 },
            { mult: 0.58, a: baseA * 0.72 },
          ];
          for (const ly of layers) {
            const a1 = theta - halfArc * ly.mult;
            const a2 = theta + halfArc * ly.mult;
            const rg = wCtx.createRadialGradient(0, 0, maxDim * 0.02, 0, 0, len);
            rg.addColorStop(0, `rgba(255, 244, 210, ${(ly.a * 1.4).toFixed(3)})`);
            rg.addColorStop(0.45, `rgba(255, 234, 184, ${(ly.a * 0.65).toFixed(3)})`);
            rg.addColorStop(1, 'rgba(255, 234, 184, 0)');
            wCtx.fillStyle = rg;
            wCtx.beginPath();
            wCtx.moveTo(0, 0);
            wCtx.arc(0, 0, len, a1, a2);
            wCtx.closePath();
            wCtx.fill();
          }
        }
        wCtx.restore();

        const flares = [
          { d: 0.22, r: 28, a: 0.05 },
          { d: 0.36, r: 15, a: 0.07 },
          { d: 0.52, r: 42, a: 0.036 },
        ];
        for (const fl of flares) {
          const fx = sx + w * fl.d * 0.90 + Math.sin(t * 0.20) * 6;
          const fy = sy + h * fl.d * 0.86 + Math.cos(t * 0.16) * 5;
          const fg = wCtx.createRadialGradient(fx, fy, fl.r * 0.15, fx, fy, fl.r);
          fg.addColorStop(0, `rgba(255, 245, 214, ${(fl.a * 0.4 * breathe).toFixed(3)})`);
          fg.addColorStop(0.75, `rgba(255, 232, 180, ${(fl.a * breathe).toFixed(3)})`);
          fg.addColorStop(1, 'rgba(255, 232, 180, 0)');
          wCtx.fillStyle = fg;
          wCtx.beginPath();
          wCtx.arc(fx, fy, fl.r, 0, Math.PI * 2);
          wCtx.fill();
        }
      }
    }

    function draw(ts) {
      rafId = null;
      const m = MyVyuDisplay.appearance?.motion || {};
      const effect = m.bg_effect || 'motes';
      const speedMode = m.motion_speed || 'calm';
      const weatherEnabled = m.enable_weather_reactive !== false;
      const isStatic = prefersReduced || speedMode === 'reduced';
      const mult = speedMode === 'slow' ? 0.55 : (speedMode === 'crisp' ? 1.4 : 1.0);

      if (lastTs === 0) lastTs = ts;
      const dt = Math.min(0.08, Math.max(0, (ts - lastTs) * 0.001));
      lastTs = ts;
      if (!isStatic) simTime += dt * mult;
      const t = simTime;

      ctx.clearRect(0, 0, w, h);
      if (wxCtx) wxCtx.clearRect(0, 0, w, h);
      const noBaseCanvas = effect === 'none' || effect === 'custom_url';
      if (noBaseCanvas && !weatherEnabled) {
        canvas.style.display = 'none';
        if (wxCanvas) wxCanvas.style.display = 'none';
        return;
      }
      canvas.style.display = noBaseCanvas ? 'none' : '';
      if (wxCanvas) wxCanvas.style.display = weatherEnabled ? '' : 'none';

      const pal = getRgb();
      const rawMood = (typeof getMood === 'function' ? getMood() : 'clear') || 'clear';
      const mood = weatherEnabled
        ? ((m.weather_override && m.weather_override !== 'auto') ? m.weather_override : rawMood)
        : '';

      const isPrecip = mood === 'rain' || mood === 'drizzle' || mood === 'snow' || mood === 'storm';

      if (effect === 'aurora') {
        // Silky continuous flowing aurora ribbons (single closed paths per band -> zero vertical seams)
        ctx.save();
        ctx.globalCompositeOperation = isLightGlass ? 'source-over' : 'screen';
        const curtains = [
          { baseY: 0.34, amp: 0.095, freq: 2.4, spd: 0.32, ph: 0.2, hFrac: 0.32, rgb: pal.primary,   a: isLightGlass ? 0.20 : 0.28 },
          { baseY: 0.48, amp: 0.085, freq: 2.9, spd: 0.25, ph: 2.1, hFrac: 0.30, rgb: pal.secondary, a: isLightGlass ? 0.18 : 0.26 },
          { baseY: 0.27, amp: 0.075, freq: 2.0, spd: 0.20, ph: 4.3, hFrac: 0.26, rgb: pal.tertiary,  a: isLightGlass ? 0.16 : 0.24 },
        ];
        const steps = 48;
        for (const cur of curtains) {
          const pts = [];
          let minY = h, maxY = 0;
          for (let i = 0; i <= steps; i++) {
            const nx = i / steps;
            const x = nx * w;
            const wave =
              Math.sin(nx * Math.PI * cur.freq + t * cur.spd + cur.ph) * cur.amp +
              Math.sin(nx * Math.PI * (cur.freq * 1.85) - t * (cur.spd * 0.7) + cur.ph * 1.4) * (cur.amp * 0.36);
            const foldY = (cur.baseY + wave) * h;
            const colH = cur.hFrac * h * (0.72 + 0.30 * Math.sin(nx * 6.2 + t * 0.45 + cur.ph));
            const topY = foldY - colH;
            const botY = foldY + colH * 0.14;
            if (topY < minY) minY = topY;
            if (botY > maxY) maxY = botY;
            pts.push({ x, topY, foldY, botY });
          }

          // Smooth outer haze + crisp luminous core ribbon
          const passes = [
            { blur: 28, alphaMul: 0.72, topMul: 1.15, botMul: 1.25 },
            { blur: 10, alphaMul: 0.55, topMul: 0.52, botMul: 0.55 },
          ];
          for (const pass of passes) {
            ctx.save();
            if ('filter' in ctx) ctx.filter = `blur(${pass.blur}px)`;
            const peakA = cur.a * pass.alphaMul;
            const grad = ctx.createLinearGradient(0, maxY, 0, minY);
            grad.addColorStop(0, `rgba(${cur.rgb}, 0)`);
            grad.addColorStop(0.20, `rgba(${cur.rgb}, ${peakA.toFixed(3)})`);
            grad.addColorStop(0.55, `rgba(${cur.rgb}, ${(peakA * 0.48).toFixed(3)})`);
            grad.addColorStop(1, `rgba(${cur.rgb}, 0)`);
            ctx.fillStyle = grad;

            ctx.beginPath();
            for (let i = 0; i < pts.length; i++) {
              const p = pts[i];
              const y = p.foldY - (p.foldY - p.topY) * pass.topMul;
              if (i === 0) ctx.moveTo(p.x, y);
              else ctx.lineTo(p.x, y);
            }
            for (let i = pts.length - 1; i >= 0; i--) {
              const p = pts[i];
              const y = p.foldY + (p.botY - p.foldY) * pass.botMul;
              ctx.lineTo(p.x, y);
            }
            ctx.closePath();
            ctx.fill();
            ctx.restore();
          }
        }
        ctx.restore();
      } else if (effect === 'constellation') {
        const linkDist = Math.min(185, Math.max(115, w * 0.11));
        for (const n of nodes) {
          if (!isStatic) {
            n.x = (n.x + n.vx * mult + 1) % 1;
            n.y = (n.y + n.vy * mult + 1) % 1;
          }
        }
        ctx.lineWidth = 0.85;
        for (let i = 0; i < nodes.length; i++) {
          const a = nodes[i];
          const ax = a.x * w, ay = a.y * h;
          for (let j = i + 1; j < nodes.length; j++) {
            const b = nodes[j];
            const bx = b.x * w, by = b.y * h;
            const d = Math.hypot(ax - bx, ay - by);
            if (d < linkDist) {
              const alpha = (1 - d / linkDist) * (isLightGlass ? 0.22 : 0.16);
              ctx.strokeStyle = `rgba(${pal.secondary}, ${alpha.toFixed(3)})`;
              ctx.beginPath();
              ctx.moveTo(ax, ay);
              ctx.lineTo(bx, by);
              ctx.stroke();
            }
          }
        }
        for (const n of nodes) {
          const alpha = 0.22 + 0.22 * (0.5 + 0.5 * Math.sin(t * 0.9 + n.phase));
          ctx.fillStyle = `rgba(${pal.primary}, ${(alpha * (isLightGlass ? 0.8 : 0.9)).toFixed(3)})`;
          ctx.beginPath();
          ctx.arc(n.x * w, n.y * h, n.r, 0, Math.PI * 2);
          ctx.fill();
        }
      } else if (effect === 'grid_pulse') {
        const step = Math.max(54, Math.round(w / 24));
        for (let gx = step * 0.5; gx < w; gx += step) {
          for (let gy = step * 0.5; gy < h; gy += step) {
            const wave = 0.5 + 0.5 * Math.sin((gx * 0.008 + gy * 0.006) - t * 0.85);
            const alpha = (isLightGlass ? 0.08 : 0.06) + wave * (isLightGlass ? 0.16 : 0.14);
            ctx.fillStyle = wave > 0.72
              ? `rgba(${pal.primary}, ${alpha.toFixed(3)})`
              : `rgba(${pal.secondary}, ${alpha.toFixed(3)})`;
            ctx.beginPath();
            ctx.arc(gx, gy, 0.9 + wave * 0.7, 0, Math.PI * 2);
            ctx.fill();
          }
        }
      } else if (effect === 'circuit') {
        // Randomized living PCB traces that route, pulse with energy, fade out, and respawn dynamically
        ctx.save();
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        for (let idx = 0; idx < circuitTraces.length; idx++) {
          let tr = circuitTraces[idx];
          if (!isStatic) {
            tr.prog += tr.speed * dt * mult;
            if (tr.prog > 1.55) {
              tr = spawnCircuitTrace(false);
              circuitTraces[idx] = tr;
            }
          }
          if (tr.prog < 0) continue;

          const pts = tr.pts;
          if (pts.length < 2) continue;
          const col = tr.usePrimary ? pal.primary : pal.secondary;

          // Smooth fade-in as trace activates and smooth fade-out after pulse finishes
          const lifeIn = Math.min(1, tr.prog / 0.18);
          const lifeOut = tr.prog > 1.12 ? Math.max(0, 1 - (tr.prog - 1.12) / 0.43) : 1;
          const traceLife = lifeIn * lifeOut;
          if (traceLife <= 0.01) continue;

          const segs = [];
          let totalLen = 0;
          for (let i = 0; i < pts.length - 1; i++) {
            const x1 = pts[i].x * w, y1 = pts[i].y * h;
            const x2 = pts[i + 1].x * w, y2 = pts[i + 1].y * h;
            const d = Math.hypot(x2 - x1, y2 - y1);
            segs.push({ x1, y1, x2, y2, len: d, start: totalLen });
            totalLen += d;
          }
          if (totalLen < 10) continue;

          // Etched trace line
          ctx.beginPath();
          ctx.moveTo(segs[0].x1, segs[0].y1);
          for (const sg of segs) ctx.lineTo(sg.x2, sg.y2);
          ctx.strokeStyle = `rgba(${col}, ${((isLightGlass ? 0.18 : 0.17) * traceLife).toFixed(3)})`;
          ctx.lineWidth = 1.25;
          ctx.stroke();

          // Solder-pad vias at endpoints and bends
          for (let i = 0; i < pts.length; i++) {
            const px = pts[i].x * w, py = pts[i].y * h;
            const isEnd = i === 0 || i === pts.length - 1;
            ctx.beginPath();
            ctx.arc(px, py, isEnd ? 3.4 : 2.0, 0, Math.PI * 2);
            ctx.fillStyle = `rgba(${col}, ${((isLightGlass ? 0.28 : 0.26) * traceLife).toFixed(3)})`;
            ctx.fill();
            if (isEnd) {
              ctx.strokeStyle = `rgba(${col}, ${((isLightGlass ? 0.36 : 0.40) * traceLife).toFixed(3)})`;
              ctx.lineWidth = 1;
              ctx.stroke();
            }
          }

          const sampleAt = (dist) => {
            const clamped = Math.max(0, Math.min(totalLen, dist));
            for (const sg of segs) {
              if (clamped <= sg.start + sg.len || sg === segs[segs.length - 1]) {
                const f = sg.len > 0 ? (clamped - sg.start) / sg.len : 0;
                return { x: sg.x1 + (sg.x2 - sg.x1) * f, y: sg.y1 + (sg.y2 - sg.y1) * f };
              }
            }
            return { x: segs[0].x1, y: segs[0].y1 };
          };

          // Traveling electrical packet with glowing comet tail
          if (tr.prog <= 1.22) {
            const headDist = tr.prog * totalLen;
            const tailLen = Math.min(125, totalLen * 0.30);
            const steps = 12;
            for (let k = 0; k < steps; k++) {
              const d0 = headDist - (k / steps) * tailLen;
              const d1 = headDist - ((k + 1) / steps) * tailLen;
              if (d0 < 0 || d1 > totalLen) continue;
              const p0 = sampleAt(d0);
              const p1 = sampleAt(d1);
              const fade = (1 - k / steps) * traceLife;
              ctx.strokeStyle = `rgba(${col}, ${(fade * (isLightGlass ? 0.58 : 0.78)).toFixed(3)})`;
              ctx.lineWidth = 1.4 + fade * 1.5;
              ctx.beginPath();
              ctx.moveTo(p0.x, p0.y);
              ctx.lineTo(p1.x, p1.y);
              ctx.stroke();
            }
            if (headDist >= 0 && headDist <= totalLen) {
              const hp = sampleAt(headDist);
              const hg = ctx.createRadialGradient(hp.x, hp.y, 0, hp.x, hp.y, 14);
              hg.addColorStop(0, `rgba(255, 255, 255, ${((isLightGlass ? 0.68 : 0.94) * traceLife).toFixed(3)})`);
              hg.addColorStop(0.35, `rgba(${col}, ${(0.58 * traceLife).toFixed(3)})`);
              hg.addColorStop(1, `rgba(${col}, 0)`);
              ctx.fillStyle = hg;
              ctx.beginPath();
              ctx.arc(hp.x, hp.y, 14, 0, Math.PI * 2);
              ctx.fill();
            }
          }
        }
        ctx.restore();
      } else if (effect === 'dot_wave') {
        // 3D perspective Ocean Surface Dot-Wave matrix rolling across dual intersecting swells
        ctx.save();
        const cols = 42;
        const rows = 20;
        const horizonY = h * 0.28;
        const camDist = 2.6;
        for (let r = rows - 1; r >= 0; r--) {
          // Depth from far (0) to near (1)
          const depth = r / (rows - 1);
          const z = 0.65 + (1 - depth) * 2.4;
          const persp = camDist / z;
          const baseY = horizonY + Math.pow(depth, 1.35) * (h * 0.84);
          const rowSpread = w * (0.62 + depth * 0.82);
          const startX = (w - rowSpread) * 0.5;

          for (let c = 0; c < cols; c++) {
            const nx = c / (cols - 1);
            const wx = (nx - 0.5) * 9.0;
            const wz = depth * 6.5;
            const swell =
              Math.sin(wx * 0.95 + t * 1.05 + wz * 0.65) * 0.58 +
              Math.cos(wx * 0.55 - t * 0.72 + wz * 1.15) * 0.42;
            const px = startX + nx * rowSpread;
            const py = baseY - swell * (14 + depth * 28);
            if (px < -10 || px > w + 10 || py < -10 || py > h + 10) continue;

            // Crests glow brighter in primary; troughs shift softly toward secondary
            const crest = Math.max(0, Math.min(1, (swell + 1) * 0.5));
            const dotR = (0.75 + depth * 2.1) * (0.78 + crest * 0.42);
            const alpha = (0.12 + depth * 0.42) * (0.45 + crest * 0.75) * (isLightGlass ? 0.8 : 1.0);
            const rgb = crest > 0.58 ? pal.primary : pal.secondary;
            ctx.fillStyle = `rgba(${rgb}, ${alpha.toFixed(3)})`;
            ctx.beginPath();
            ctx.arc(px, py, dotR, 0, Math.PI * 2);
            ctx.fill();
          }
        }
        ctx.restore();
      } else if (effect === 'bubbles') {
        // Deep Ocean Rising Bubbles — translucent glass-like spheres with crisp rim & specular glint
        ctx.save();
        // Faint undulating underwater caustic shimmer near the top surface
        for (let k = 0; k < 3; k++) {
          const cx = w * (0.22 + k * 0.28) + Math.sin(t * 0.35 + k * 2.1) * w * 0.05;
          const cg = ctx.createRadialGradient(cx, 0, 8, cx, h * 0.08, w * 0.28);
          cg.addColorStop(0, `rgba(${pal.secondary}, ${isLightGlass ? 0.09 : 0.11})`);
          cg.addColorStop(1, `rgba(${pal.secondary}, 0)`);
          ctx.fillStyle = cg;
          ctx.fillRect(0, 0, w, h * 0.45);
        }

        for (const b of bubbles) {
          if (!isStatic) {
            b.y -= b.vy * mult;
            b.x += Math.sin(t * b.wobbleSpd + b.phase) * b.wobbleAmp * mult;
            if (b.y < -0.06) { b.y = 1.06; b.x = Math.random(); }
            if (b.x < -0.04) b.x = 1.04;
            if (b.x > 1.04) b.x = -0.04;
          }
          const px = b.x * w;
          const py = b.y * h;
          const edgeFade = Math.min(1, (1.06 - b.y) * 5.0) * Math.min(1, (b.y + 0.04) * 4.5);
          const baseA = (b.tier === 2 ? 0.44 : (b.tier === 1 ? 0.36 : 0.28)) * edgeFade * (isLightGlass ? 0.9 : 1.0);
          if (baseA < 0.02) continue;

          const rgb = b.tier === 2 ? pal.primary : pal.secondary;
          // Subtle soft translucent body fill (darker center, luminous rim)
          const bg = ctx.createRadialGradient(px - b.r * 0.28, py - b.r * 0.28, b.r * 0.08, px, py, b.r);
          bg.addColorStop(0, `rgba(255, 255, 255, ${(baseA * 0.24).toFixed(3)})`);
          bg.addColorStop(0.62, `rgba(${rgb}, ${(baseA * 0.14).toFixed(3)})`);
          bg.addColorStop(1, `rgba(${rgb}, ${(baseA * 0.52).toFixed(3)})`);
          ctx.fillStyle = bg;
          ctx.beginPath();
          ctx.arc(px, py, b.r, 0, Math.PI * 2);
          ctx.fill();

          // Crisp glass rim
          ctx.strokeStyle = `rgba(235, 250, 255, ${(baseA * 0.65).toFixed(3)})`;
          ctx.lineWidth = b.tier === 2 ? 1.15 : 0.8;
          ctx.stroke();

          // Upper-left specular highlight arc/dot for realistic underwater bubble shine
          if (b.r >= 3.2) {
            ctx.fillStyle = `rgba(255, 255, 255, ${(baseA * 1.15).toFixed(3)})`;
            ctx.beginPath();
            ctx.arc(px - b.r * 0.34, py - b.r * 0.34, Math.max(0.9, b.r * 0.22), 0, Math.PI * 2);
            ctx.fill();
          }
        }
        ctx.restore();
      } else if (effect === 'warp') {
        // 3D FTL Starfield Warp — stars streaking radially outward from vanishing point
        const cx = w * 0.42;
        const cy = h * 0.48;
        const focal = Math.min(w, h) * 0.75;
        const warpSpeed = 0.0085 * mult;
        ctx.save();
        ctx.lineCap = 'round';
        for (const st of warpStars) {
          const prevZ = st.z;
          if (!isStatic) {
            st.z -= warpSpeed * (0.55 + (1 - st.z) * 1.35);
            if (st.z <= 0.02) {
              st.x = (Math.random() - 0.5) * 2.0;
              st.y = (Math.random() - 0.5) * 2.0;
              st.z = 0.96 + Math.random() * 0.04;
              continue;
            }
          }
          const sx = cx + (st.x / st.z) * focal;
          const sy = cy + (st.y / st.z) * focal;
          const trailZ = Math.min(1, isStatic ? st.z + 0.045 : prevZ + warpSpeed * 2.6);
          const px = cx + (st.x / trailZ) * focal;
          const py = cy + (st.y / trailZ) * focal;
          if (sx < -60 || sx > w + 60 || sy < -60 || sy > h + 60) {
            st.x = (Math.random() - 0.5) * 2.0;
            st.y = (Math.random() - 0.5) * 2.0;
            st.z = 0.96 + Math.random() * 0.04;
            continue;
          }
          const closeness = Math.max(0, Math.min(1, 1 - st.z));
          const alpha = (0.14 + closeness * 0.72) * (isLightGlass ? 0.75 : 1.0);
          const rgb = st.tint === 0 ? pal.primary : (st.tint === 1 ? pal.secondary : (isLightGlass ? pal.tertiary : '235, 246, 255'));
          ctx.strokeStyle = `rgba(${rgb}, ${alpha.toFixed(3)})`;
          ctx.lineWidth = 0.7 + closeness * 2.0;
          ctx.beginPath();
          ctx.moveTo(px, py);
          ctx.lineTo(sx, sy);
          ctx.stroke();
        }
        ctx.restore();
      } else if (effect === 'matrix') {
        // Digital Telemetry Rain — falling themed glyph streams with bright leading heads
        const fontSize = Math.max(12, Math.round(w / 115));
        ctx.save();
        ctx.font = `600 ${fontSize}px Consolas, "SFMono-Regular", monospace`;
        ctx.textAlign = 'center';
        const stepY = fontSize * 1.25;
        for (const col of matrixCols) {
          if (!isStatic) {
            col.y += (col.speed * dt * mult);
            if (col.y - (col.len * stepY) / h > 1.06) {
              col.y = -0.05 - Math.random() * 0.4;
            }
          }
          const x = col.xFrac * w;
          const headY = col.y * h;
          const tick = Math.floor(t * 7 + col.seed);
          for (let j = 0; j < col.len; j++) {
            const gy = headY - j * stepY;
            if (gy < -stepY || gy > h + stepY) continue;
            const ch = matrixGlyphs[(col.seed + j * 13 + (j === 0 ? tick : Math.floor(tick / 4))) % matrixGlyphs.length];
            const fade = 1 - j / col.len;
            if (j === 0) {
              ctx.fillStyle = isLightGlass
                ? `rgba(${pal.primary}, 0.72)`
                : 'rgba(245, 252, 255, 0.78)';
            } else {
              const rgb = j < 3 ? pal.primary : pal.secondary;
              ctx.fillStyle = `rgba(${rgb}, ${(fade * fade * (isLightGlass ? 0.34 : 0.42)).toFixed(3)})`;
            }
            ctx.fillText(ch, x, gy);
          }
        }
        ctx.restore();
      } else if (effect === 'radar') {
        // Orbital Radar Sweep — concentric rings + rotating luminous sweep illuminating blips
        const cx = w * 0.36;
        const cy = h * 0.50;
        const maxR = Math.min(w, h) * 0.62;
        const sweepAngle = (t * 0.55) % (Math.PI * 2);
        ctx.save();
        // Concentric range rings & crosshairs
        ctx.strokeStyle = `rgba(${pal.secondary}, ${isLightGlass ? 0.16 : 0.14})`;
        ctx.lineWidth = 1;
        for (let r = 1; r <= 4; r++) {
          ctx.beginPath();
          ctx.arc(cx, cy, (maxR / 4) * r, 0, Math.PI * 2);
          ctx.stroke();
        }
        ctx.strokeStyle = `rgba(${pal.secondary}, ${isLightGlass ? 0.12 : 0.10})`;
        ctx.beginPath();
        ctx.moveTo(cx - maxR, cy); ctx.lineTo(cx + maxR, cy);
        ctx.moveTo(cx, cy - maxR); ctx.lineTo(cx, cy + maxR);
        ctx.stroke();

        // Trailing wedge sweep (multi-slice soft trail)
        const wedgeArc = 0.85;
        const slices = 18;
        for (let s = 0; s < slices; s++) {
          const f0 = s / slices;
          const f1 = (s + 1) / slices;
          const a0 = sweepAngle - wedgeArc * f1;
          const a1 = sweepAngle - wedgeArc * f0;
          const alpha = Math.pow(1 - f0, 2.2) * (isLightGlass ? 0.16 : 0.22);
          ctx.fillStyle = `rgba(${pal.primary}, ${alpha.toFixed(3)})`;
          ctx.beginPath();
          ctx.moveTo(cx, cy);
          ctx.arc(cx, cy, maxR, a0, a1);
          ctx.closePath();
          ctx.fill();
        }
        // Crisp leading beam edge
        ctx.strokeStyle = `rgba(${pal.primary}, ${isLightGlass ? 0.55 : 0.68})`;
        ctx.lineWidth = 1.6;
        ctx.beginPath();
        ctx.moveTo(cx, cy);
        ctx.lineTo(cx + Math.cos(sweepAngle) * maxR, cy + Math.sin(sweepAngle) * maxR);
        ctx.stroke();

        // Blips illuminate right as beam passes and decay smoothly
        for (const b of radarBlips) {
          let delta = (sweepAngle - b.angle) % (Math.PI * 2);
          if (delta < 0) delta += Math.PI * 2;
          const glow = Math.max(0, 1 - delta / (Math.PI * 1.45));
          if (glow <= 0.02) continue;
          const bx = cx + Math.cos(b.angle) * (b.dist * maxR);
          const by = cy + Math.sin(b.angle) * (b.dist * maxR);
          const rgb = b.isPrimary ? pal.primary : pal.secondary;
          const bg = ctx.createRadialGradient(bx, by, 0, bx, by, b.r * 5);
          bg.addColorStop(0, `rgba(${rgb}, ${(glow * 0.85).toFixed(3)})`);
          bg.addColorStop(0.4, `rgba(${rgb}, ${(glow * 0.35).toFixed(3)})`);
          bg.addColorStop(1, `rgba(${rgb}, 0)`);
          ctx.fillStyle = bg;
          ctx.beginPath();
          ctx.arc(bx, by, b.r * 5, 0, Math.PI * 2);
          ctx.fill();
          ctx.fillStyle = `rgba(255, 255, 255, ${(glow * 0.9).toFixed(3)})`;
          ctx.beginPath();
          ctx.arc(bx, by, b.r * 0.7, 0, Math.PI * 2);
          ctx.fill();
        }
        ctx.restore();
      } else if (effect === 'topo') {
        // Topographic Contour Waves — morphing elevation contour curves across the wall
        ctx.save();
        const lines = 11;
        for (let k = 0; k < lines; k++) {
          const frac = k / (lines - 1);
          const baseY = h * (0.08 + frac * 0.86);
          ctx.beginPath();
          for (let x = 0; x <= w; x += 24) {
            const nx = x / w;
            const y = baseY
              + Math.sin(nx * 5.2 + t * 0.32 + k * 0.55) * (24 + (k % 3) * 10)
              + Math.cos(nx * 9.6 - t * 0.22 + k * 0.9) * 11;
            if (x === 0) ctx.moveTo(x, y);
            else ctx.lineTo(x, y);
          }
          const isMajor = k % 3 === 0;
          const rgb = isMajor ? pal.primary : pal.secondary;
          ctx.strokeStyle = `rgba(${rgb}, ${(isMajor ? (isLightGlass ? 0.24 : 0.26) : (isLightGlass ? 0.13 : 0.14)).toFixed(3)})`;
          ctx.lineWidth = isMajor ? 1.5 : 0.95;
          ctx.stroke();
        }
        ctx.restore();
      } else if (effect === 'embers') {
        // Rising Luminous Embers — glowing sparks drifting upward with thermal sway
        ctx.save();
        ctx.globalCompositeOperation = isLightGlass ? 'source-over' : 'screen';
        for (const em of embers) {
          if (!isStatic) {
            em.y -= em.vy * mult;
            em.x += Math.sin(t * em.spd + em.phase) * em.sway * mult;
            if (em.y < -0.05) { em.y = 1.05; em.x = Math.random(); }
            if (em.x < -0.04) em.x = 1.04;
            if (em.x > 1.04) em.x = -0.04;
          }
          const px = em.x * w;
          const py = em.y * h;
          // Brighter in lower/mid frame, softly fading out near top
          const heightFade = Math.min(1, em.y * 1.45) * Math.min(1, (1.05 - em.y) * 5.0);
          const flicker = 0.62 + 0.38 * Math.sin(t * 3.4 + em.phase);
          const a = heightFade * flicker * (isLightGlass ? 0.55 : 0.78);
          if (a < 0.02) continue;
          const rgb = em.tier === 0 ? pal.primary : (em.tier === 1 ? pal.secondary : pal.tertiary);
          const glowR = em.r * 5.2;
          const eg = ctx.createRadialGradient(px, py, 0, px, py, glowR);
          eg.addColorStop(0, `rgba(255, 250, 238, ${(a * 0.9).toFixed(3)})`);
          eg.addColorStop(0.28, `rgba(${rgb}, ${(a * 0.68).toFixed(3)})`);
          eg.addColorStop(1, `rgba(${rgb}, 0)`);
          ctx.fillStyle = eg;
          ctx.beginPath();
          ctx.arc(px, py, glowR, 0, Math.PI * 2);
          ctx.fill();
        }
        ctx.restore();
      } else if (effect === 'ribbons_only') {
        drawRibbons(t, pal);
      } else if (effect === 'motes') {
        drawRibbons(t, pal);
        // Show floating motes unless precipitation or starfield is actively rendering
        if (!isPrecip && mood !== 'clear_night') {
          for (const mo of motes) {
            if (!isStatic) {
              mo.x = (mo.x + mo.vx * mult) % 1;
              mo.y = (mo.y + mo.vy * mult + 1) % 1;
            }
            const alpha = 0.16 + 0.18 * (0.5 + 0.5 * Math.sin(t * 1.1 + mo.phase));
            ctx.fillStyle = isLightGlass
              ? `rgba(${pal.secondary}, ${(alpha * 0.9).toFixed(3)})`
              : `rgba(255, 255, 255, ${(alpha * 0.82).toFixed(3)})`;
            ctx.beginPath();
            ctx.arc(mo.x * w, mo.y * h, mo.r, 0, Math.PI * 2);
            ctx.fill();
          }
        }
      }

      if (weatherEnabled && mood) {
        drawWeatherLayer(wxCtx || ctx, mood, t, mult, isStatic, pal);
      }

      if (!isStatic) {
        rafId = requestAnimationFrame(draw);
      }
    }

    skyCanvasRestart = function () {
      if (rafId !== null) {
        cancelAnimationFrame(rafId);
        rafId = null;
      }
      lastTs = 0;
      rafId = requestAnimationFrame(draw);
    };

    rafId = requestAnimationFrame(draw);
  };

  /* === 5. Silent Background JSON Refresh === */
  MyVyuDisplay.startAutoRefresh = function (token, intervalSec, onData) {
    const ms = Math.max(30, Number(intervalSec) || 300) * 1000;
    setInterval(async () => {
      try {
        const res = await fetch('/api/v/' + encodeURIComponent(token), { cache: 'no-store' });
        if (!res.ok) return;
        const json = await res.json();
        if (json && json.page && typeof onData === 'function') {
          onData(json);
        }
      } catch (e) {
        // Keep current rendered data calmly until next cycle
      }
    }, ms);
  };

  /* === 6. Per-Widget Choreographed Rotation Transition Controller === */
  const VALID_ANIMS = new Set(['crossfade', 'slide', 'rise', 'wipe', 'zoom', 'cut']);
  let rotFailsafeTimer = null;
  let rotCleanupTimer = null;

  function collectAnimTargets() {
    const slots = Array.from(document.querySelectorAll('.hd-slot'));
    const bleeds = Array.from(document.querySelectorAll('.bleed-word'));
    return { slots, bleeds };
  }

  function applyStaggerDelays(stepMs, reverse) {
    const { slots, bleeds } = collectAnimTargets();
    // Only count populated or surfaced slots so empty transparent slots do not waste stagger beats
    const active = slots.filter((el) => el.childElementCount > 0 || el.dataset.surface === 'paper' || el.dataset.surface === 'dark-slate');
    const ordered = reverse ? active.slice().reverse() : active;
    const maxStep = ordered.length > 1 ? Math.min(stepMs, Math.floor(480 / (ordered.length - 1))) : 0;

    slots.forEach((el) => el.style.setProperty('--rot-delay', '0ms'));
    ordered.forEach((el, i) => {
      el.style.setProperty('--rot-delay', (i * maxStep) + 'ms');
    });
    const lastDelay = ordered.length > 0 ? (ordered.length - 1) * maxStep : 0;
    bleeds.forEach((el) => el.style.setProperty('--rot-delay', Math.min(lastDelay, 180) + 'ms'));
    return lastDelay;
  }

  function clearRotTimers() {
    if (rotFailsafeTimer) { clearTimeout(rotFailsafeTimer); rotFailsafeTimer = null; }
    if (rotCleanupTimer) { clearTimeout(rotCleanupTimer); rotCleanupTimer = null; }
  }

  function nextPaint() {
    return new Promise((resolve) => {
      let done = false;
      const finish = () => { if (!done) { done = true; resolve(); } };
      setTimeout(finish, 45);
      requestAnimationFrame(() => requestAnimationFrame(finish));
    });
  }

  const MyVyuTransition = {
    prepareEnter(anim, dir) {
      clearRotTimers();
      const style = VALID_ANIMS.has(anim) ? anim : 'crossfade';
      const direction = dir === -1 || dir === '-1' ? '-1' : '1';
      if (style === 'cut') {
        this.reset();
        return;
      }
      document.body.setAttribute('data-rot-anim', style);
      document.body.setAttribute('data-rot-dir', direction);
      document.body.setAttribute('data-rot-stage', 'pre-enter');
      applyStaggerDelays(110, false);
    },

    async enter(anim, dir) {
      clearRotTimers();
      const style = VALID_ANIMS.has(anim) ? anim : (document.body.getAttribute('data-rot-anim') || 'crossfade');
      const direction = dir === -1 || dir === '-1' ? '-1' : (dir === 1 || dir === '1' ? '1' : (document.body.getAttribute('data-rot-dir') || '1'));
      if (style === 'cut') {
        this.reset();
        return;
      }
      document.body.setAttribute('data-rot-anim', style);
      document.body.setAttribute('data-rot-dir', direction);
      document.body.setAttribute('data-rot-stage', 'pre-enter');
      const maxDelay = applyStaggerDelays(110, false);
      void document.body.offsetWidth;
      await nextPaint();
      document.body.setAttribute('data-rot-stage', 'entering');

      const totalMs = maxDelay + 660;
      await new Promise((resolve) => {
        rotCleanupTimer = setTimeout(() => {
          this.reset();
          resolve();
        }, totalMs);
      });
    },

    async exit(anim, dir) {
      clearRotTimers();
      const style = VALID_ANIMS.has(anim) ? anim : 'crossfade';
      const direction = dir === -1 || dir === '-1' ? '-1' : '1';
      if (style === 'cut') {
        return;
      }
      document.body.setAttribute('data-rot-anim', style);
      document.body.setAttribute('data-rot-dir', direction);
      document.body.setAttribute('data-rot-stage', 'pre-exit');
      const maxDelay = applyStaggerDelays(95, false);
      void document.body.offsetWidth;
      await nextPaint();
      document.body.setAttribute('data-rot-stage', 'exiting');

      const totalMs = maxDelay + 540;
      await new Promise((resolve) => {
        rotCleanupTimer = setTimeout(() => resolve(), totalMs);
      });
    },

    reset() {
      clearRotTimers();
      document.body.removeAttribute('data-rot-stage');
      document.body.removeAttribute('data-rot-anim');
      document.body.removeAttribute('data-rot-dir');
      const { slots, bleeds } = collectAnimTargets();
      slots.forEach((el) => el.style.removeProperty('--rot-delay'));
      bleeds.forEach((el) => el.style.removeProperty('--rot-delay'));
    },
  };

  // Failsafe: if a page was opened directly with ?rot_scope=widgets without a parent player calling enter()
  if (document.body && document.body.getAttribute('data-rot-stage') === 'pre-enter') {
    rotFailsafeTimer = setTimeout(() => {
      if (document.body.getAttribute('data-rot-stage') === 'pre-enter') {
        MyVyuTransition.enter();
      }
    }, 1800);
  }

  window.MyVyuDisplay = MyVyuDisplay;
  window.MyVyuTransition = MyVyuTransition;
})();
