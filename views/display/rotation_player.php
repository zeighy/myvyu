<?php
declare(strict_types=1);

use MyVyu\AppearanceRegistry;
use MyVyu\Helpers;
use MyVyu\Repositories\RotationRepository;

$appearance = AppearanceRegistry::get();

$slides = [];
foreach ($rotation['slides'] as $s) {
    $slides[] = [
        'title' => (string)$s['title'],
        'token' => (string)$s['slug_token'],
        'url' => '/v/' . rawurlencode((string)$s['slug_token']) . '?embedded=1',
        'duration' => (int)$s['duration_seconds'] > 0 ? (int)$s['duration_seconds'] : (int)$rotation['interval_seconds'],
    ];
}
$transition = (string)($rotation['transition'] ?? 'crossfade');
$transitionScope = (string)($rotation['transition_scope'] ?? 'page');
$contentScale = RotationRepository::sanitizeContentScale($rotation['content_scale'] ?? 100);
$textScale = RotationRepository::sanitizeTextScale($rotation['text_scale'] ?? 100);

$rotJson = Helpers::jsonForHtml([
    'token' => (string)$rotation['slug_token'],
    'name' => (string)$rotation['name'],
    'interval' => (int)$rotation['interval_seconds'],
    'transition' => $transition,
    'transition_scope' => $transitionScope,
    'content_scale' => $contentScale,
    'text_scale' => $textScale,
    'show_indicator' => (int)$rotation['show_indicator'] === 1,
    'slides' => $slides,
]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= Helpers::e((string)$rotation['name']) ?> — myvyu Rotation</title>
  <link rel="stylesheet" href="<?= Helpers::e(Helpers::asset('/assets/huddashi.css')) ?>" />
  <style id="myvyu-appearance-vars"><?= AppearanceRegistry::cssVariablesBlock($appearance) ?></style>
  <style>
    html, body {
      width: 100%;
      height: 100%;
      margin: 0;
      padding: 0;
      overflow: hidden;
      background: var(--aw-slate-deep, #0F1F2B);
      font-family: var(--hd-font-editorial);
    }

    .rot-stage {
      --rot-scale: 1;
      position: relative;
      width: 100%;
      height: 100%;
      overflow: hidden;
      background: var(--aw-slate-deep, #0F1F2B);
    }

    /* Content Scale: each slide is laid out on a virtual canvas of (stage / scale)
       CSS px, then enlarged by the scale so it exactly fills the stage. The frame is
       centred before scaling so transition transforms (zoom, slide) keep their origin. */
    .rot-frame {
      position: absolute;
      left: calc(50% - 50% / var(--rot-scale));
      top: calc(50% - 50% / var(--rot-scale));
      width: calc(100% / var(--rot-scale));
      height: calc(100% / var(--rot-scale));
      scale: var(--rot-scale);
      transform-origin: 50% 50%;
      border: none;
      opacity: 0;
      pointer-events: none;
      z-index: 1;
      transform: translate3d(0, 0, 0) scale(1);
      clip-path: inset(0 0 0 0);
      will-change: opacity, transform, clip-path;
      transition: none;
    }

    .rot-frame.is-active {
      opacity: 1;
      pointer-events: auto;
      z-index: 3;
      transform: translate3d(0, 0, 0) scale(1);
      clip-path: inset(0 0 0 0);
    }

    .rot-frame.is-incoming {
      z-index: 4;
      pointer-events: none;
    }

    .rot-frame.is-outgoing {
      z-index: 2;
      pointer-events: none;
    }

    .rot-frame.is-outgoing-hold {
      opacity: 1;
      z-index: 2;
      pointer-events: none;
    }

    .rot-frame.no-trans {
      transition: none !important;
    }

    /* ======================================================================
       WHOLE-PAGE TRANSITION CHOREOGRAPHY (data-scope="page")
       Zero-overshoot damped motion across all 6 styles
       ====================================================================== */

    /* 1) Crossfade */
    .rot-stage[data-scope="page"][data-transition="crossfade"] .rot-frame.is-animating {
      transition: opacity 800ms cubic-bezier(0.22, 1, 0.36, 1);
    }
    .rot-stage[data-scope="page"][data-transition="crossfade"] .rot-frame.is-incoming {
      opacity: 0;
    }
    .rot-stage[data-scope="page"][data-transition="crossfade"] .rot-frame.is-outgoing {
      opacity: 0;
    }

    /* 2) Architectural Slide (directional parallax glide) */
    .rot-stage[data-scope="page"][data-transition="slide"] .rot-frame.is-animating {
      transition:
        transform 840ms cubic-bezier(0.22, 1, 0.36, 1),
        opacity 840ms cubic-bezier(0.22, 1, 0.36, 1);
    }
    .rot-stage[data-scope="page"][data-transition="slide"][data-dir="1"] .rot-frame.is-incoming {
      opacity: 1;
      transform: translate3d(100%, 0, 0);
    }
    .rot-stage[data-scope="page"][data-transition="slide"][data-dir="1"] .rot-frame.is-outgoing {
      opacity: 0.42;
      transform: translate3d(-24%, 0, 0);
    }
    .rot-stage[data-scope="page"][data-transition="slide"][data-dir="-1"] .rot-frame.is-incoming {
      opacity: 1;
      transform: translate3d(-100%, 0, 0);
    }
    .rot-stage[data-scope="page"][data-transition="slide"][data-dir="-1"] .rot-frame.is-outgoing {
      opacity: 0.42;
      transform: translate3d(24%, 0, 0);
    }

    /* 3) Editorial Rise & Settle */
    .rot-stage[data-scope="page"][data-transition="rise"] .rot-frame.is-animating {
      transition:
        transform 820ms cubic-bezier(0.22, 1, 0.36, 1),
        opacity 760ms cubic-bezier(0.22, 1, 0.36, 1);
    }
    .rot-stage[data-scope="page"][data-transition="rise"] .rot-frame.is-incoming {
      opacity: 0;
      transform: translate3d(0, 48px, 0);
    }
    .rot-stage[data-scope="page"][data-transition="rise"] .rot-frame.is-outgoing {
      opacity: 0;
      transform: translate3d(0, -32px, 0);
    }

    /* 4) Linear Architectural Wipe */
    .rot-stage[data-scope="page"][data-transition="wipe"] .rot-frame.is-animating {
      transition: clip-path 780ms cubic-bezier(0.25, 0.8, 0.25, 1);
    }
    .rot-stage[data-scope="page"][data-transition="wipe"][data-dir="1"] .rot-frame.is-incoming {
      opacity: 1;
      clip-path: inset(0 0 0 100%);
    }
    .rot-stage[data-scope="page"][data-transition="wipe"][data-dir="-1"] .rot-frame.is-incoming {
      opacity: 1;
      clip-path: inset(0 100% 0 0);
    }
    .rot-stage[data-scope="page"][data-transition="wipe"] .rot-frame.is-outgoing {
      opacity: 1;
      clip-path: inset(0 0 0 0);
    }

    /* 5) Spatial Depth Zoom */
    .rot-stage[data-scope="page"][data-transition="zoom"] .rot-frame.is-animating {
      transition:
        transform 820ms cubic-bezier(0.22, 1, 0.36, 1),
        opacity 780ms cubic-bezier(0.22, 1, 0.36, 1);
    }
    .rot-stage[data-scope="page"][data-transition="zoom"] .rot-frame.is-incoming {
      opacity: 0;
      transform: scale(1.06);
    }
    .rot-stage[data-scope="page"][data-transition="zoom"] .rot-frame.is-outgoing {
      opacity: 0;
      transform: scale(0.94);
    }

    /* 6) Instant Cut */
    .rot-stage[data-transition="cut"] .rot-frame {
      transition: none !important;
    }

    /* ======================================================================
       INDIVIDUAL WIDGETS MODE (data-scope="widgets")
       Backdrop blends calmly while widgets choreograph inside each frame
       ====================================================================== */
    .rot-stage[data-scope="widgets"] .rot-frame.is-backdrop-blend {
      transition: opacity 260ms cubic-bezier(0.22, 1, 0.36, 1);
    }

    /* Bottom Dwell Progress Hairline */
    .rot-progress {
      position: fixed;
      left: 0;
      bottom: 0;
      height: 2.5px;
      width: 0%;
      background: linear-gradient(90deg, var(--hd-ed-cyan), var(--hd-ed-signal));
      z-index: 50;
      pointer-events: none;
    }

    /* Whisper-Quiet Rotation HUD (Bottom-Right so top editorial headers stay 100% clear) */
    .rot-hud {
      position: fixed;
      bottom: 10px;
      right: 14px;
      z-index: 60;
      display: flex;
      align-items: center;
      gap: 5px;
      opacity: 0.20;
      transition: opacity 220ms var(--hd-ease-out);
    }
    .rot-hud:hover { opacity: 1; }

    .rot-pill {
      border: 1px solid rgba(35, 42, 47, 0.22);
      background: rgba(243, 244, 243, 0.88);
      color: #20272c;
      font-family: inherit;
      font-size: 9px;
      font-weight: 700;
      letter-spacing: 0.09em;
      text-transform: uppercase;
      padding: 4px 8px;
      cursor: pointer;
    }
    .rot-pill:hover { background: #20272c; color: #ffffff; }
    .rot-pill.label { cursor: default; background: rgba(15, 31, 43, 0.84); color: #eaf4fa; border-color: rgba(230, 250, 252, 0.24); }
    .rot-pill.label:hover { background: rgba(15, 31, 43, 0.92); color: #eaf4fa; }

    @media (prefers-reduced-motion: reduce) {
      .rot-frame,
      .rot-frame.is-animating,
      .rot-frame.is-backdrop-blend {
        transition-duration: 0.01ms !important;
      }
    }
  </style>
</head>
<body>
  <div class="rot-stage" id="rot-stage"
       data-transition="<?= Helpers::e($transition) ?>"
       data-scope="<?= Helpers::e($transitionScope) ?>"
       data-dir="1"
       style="--rot-scale: <?= number_format($contentScale / 100, 2, '.', '') ?>;">
    <iframe class="rot-frame is-active" id="frame-a" title="Display Slide A"></iframe>
    <iframe class="rot-frame" id="frame-b" title="Display Slide B"></iframe>
  </div>

  <?php if ((int)$rotation['show_indicator'] === 1): ?>
    <div class="rot-progress" id="rot-progress" aria-hidden="true"></div>
  <?php endif; ?>

  <nav class="rot-hud" aria-label="Rotation Controls">
    <span class="rot-pill label" id="rot-label">1 / <?= count($slides) ?></span>
    <button type="button" class="rot-pill" id="rot-prev">Prev</button>
    <button type="button" class="rot-pill" id="rot-pause">Pause</button>
    <button type="button" class="rot-pill" id="rot-next">Next</button>
    <button type="button" class="rot-pill" id="rot-fs">Fullscreen</button>
  </nav>

  <script>
    (function () {
      let config = <?= $rotJson ?>;
      let idx = 0;
      let paused = false;
      let usingA = true;
      let slideStart = performance.now();
      let isTransitioning = false;
      let transitionSeq = 0;

      const stage = document.getElementById('rot-stage');
      const fA = document.getElementById('frame-a');
      const fB = document.getElementById('frame-b');
      const prog = document.getElementById('rot-progress');
      const lbl = document.getElementById('rot-label');
      const pauseBtn = document.getElementById('rot-pause');

      const PAGE_TRANSITION_MS = {
        crossfade: 840,
        slide: 880,
        rise: 860,
        wipe: 820,
        zoom: 860,
        cut: 20,
      };

      function getTransition() {
        return config.transition || 'crossfade';
      }

      function getScope() {
        return config.transition_scope === 'widgets' ? 'widgets' : 'page';
      }

      function getContentScale() {
        const pct = Number(config.content_scale) || 100;
        return Math.min(200, Math.max(100, pct));
      }

      function syncStageAttrs(dir) {
        stage.setAttribute('data-transition', getTransition());
        stage.setAttribute('data-scope', getScope());
        stage.setAttribute('data-dir', dir < 0 ? '-1' : '1');
        stage.style.setProperty('--rot-scale', (getContentScale() / 100).toFixed(2));
      }

      function buildSlideUrl(slide, scope, anim, dir) {
        const params = [];
        const scalePct = getContentScale();
        if (scalePct !== 100) {
          params.push(`content_scale=${scalePct}`);
        }
        const textPct = Number(config.text_scale) || 100;
        if (textPct !== 100) {
          params.push(`text_scale=${encodeURIComponent(textPct)}`);
        }
        if (scope === 'widgets' && anim !== 'cut') {
          params.push(`rot_scope=widgets&rot_anim=${encodeURIComponent(anim)}&rot_dir=${dir < 0 ? -1 : 1}`);
        }
        if (!params.length) return slide.url;
        const sep = slide.url.includes('?') ? '&' : '?';
        return `${slide.url}${sep}${params.join('&')}`;
      }

      function clearFrameClasses(frame) {
        frame.classList.remove('is-active', 'is-incoming', 'is-outgoing', 'is-outgoing-hold', 'is-animating', 'is-backdrop-blend', 'no-trans');
      }

      function updateLabel() {
        const s = config.slides[idx];
        if (lbl && s) {
          lbl.textContent = `${idx + 1}/${config.slides.length} · ${s.title}`;
        }
      }

      function waitFrameLoad(frame, url, seq) {
        return new Promise((resolve) => {
          let settled = false;
          const finish = () => {
            if (settled) return;
            settled = true;
            frame.onload = null;
            clearTimeout(safety);
            // Allow one animation frame for MyVyuWidgets.mount() to populate slots
            requestAnimationFrame(() => requestAnimationFrame(() => resolve(seq === transitionSeq)));
          };
          const safety = setTimeout(finish, 5000);
          frame.onload = finish;
          frame.src = url;
        });
      }

      function waitMs(ms) {
        return new Promise((resolve) => setTimeout(resolve, ms));
      }

      function nextPaint() {
        return new Promise((resolve) => {
          let done = false;
          const finish = () => { if (!done) { done = true; resolve(); } };
          setTimeout(finish, 45);
          requestAnimationFrame(() => requestAnimationFrame(finish));
        });
      }

      function getChildTransition(frame) {
        try {
          return frame.contentWindow && frame.contentWindow.MyVyuTransition ? frame.contentWindow.MyVyuTransition : null;
        } catch (e) {
          return null;
        }
      }

      async function showSlide(nextIdx, immediate, dir = 1) {
        if (!config.slides.length) return;
        const seq = ++transitionSeq;
        idx = ((nextIdx % config.slides.length) + config.slides.length) % config.slides.length;
        const slide = config.slides[idx];
        const anim = getTransition();
        const scope = getScope();

        syncStageAttrs(dir);
        updateLabel();
        if (prog) prog.style.width = '0%';

        // Initial boot slide
        if (immediate) {
          isTransitioning = true;
          clearFrameClasses(fA);
          clearFrameClasses(fB);
          fA.classList.add('is-active');
          usingA = true;

          const url = buildSlideUrl(slide, scope, anim, 1);
          const ok = await waitFrameLoad(fA, url, seq);
          if (!ok) return;

          if (scope === 'widgets' && anim !== 'cut') {
            const ctrl = getChildTransition(fA);
            if (ctrl) {
              await ctrl.enter(anim, 1);
            }
          }
          if (seq !== transitionSeq) return;
          slideStart = performance.now();
          isTransitioning = false;
          return;
        }

        isTransitioning = true;
        const incoming = usingA ? fB : fA;
        const outgoing = usingA ? fA : fB;

        // Keep incoming completely hidden while loading the next page
        clearFrameClasses(incoming);
        incoming.classList.add('no-trans');

        const url = buildSlideUrl(slide, scope, anim, dir);
        const ok = await waitFrameLoad(incoming, url, seq);
        if (!ok) return;

        // Instant cut (either scope)
        if (anim === 'cut') {
          clearFrameClasses(incoming);
          clearFrameClasses(outgoing);
          incoming.classList.add('is-active');
          usingA = !usingA;
          outgoing.src = 'about:blank';
          slideStart = performance.now();
          isTransitioning = false;
          return;
        }

        // MODE A: INDIVIDUAL WIDGETS CHOREOGRAPHY
        if (scope === 'widgets') {
          const inCtrl = getChildTransition(incoming);
          const outCtrl = getChildTransition(outgoing);

          // Ensure incoming widgets are held in pre-enter state (cancels child failsafe)
          if (inCtrl) {
            inCtrl.prepareEnter(anim, dir);
          }

          // 1) Stagger outgoing widgets out on the current page
          if (outCtrl) {
            await outCtrl.exit(anim, dir);
          }
          if (seq !== transitionSeq) return;

          // 2) Seamlessly crossfade the calm ambient backdrop to the incoming page over outgoing backdrop
          clearFrameClasses(outgoing);
          outgoing.classList.add('is-outgoing-hold');
          incoming.classList.remove('no-trans');
          incoming.classList.add('is-backdrop-blend');
          void stage.offsetWidth;
          await nextPaint();
          if (seq !== transitionSeq) return;

          incoming.classList.add('is-active');
          usingA = !usingA;

          // 3) Slightly into the backdrop blend, stagger incoming widgets in one by one
          await waitMs(90);
          if (seq !== transitionSeq) return;

          if (inCtrl) {
            await inCtrl.enter(anim, dir);
          }
          if (seq !== transitionSeq) return;

          // 4) Clean up old iframe to free canvas & timer CPU on kiosk displays
          clearFrameClasses(outgoing);
          incoming.classList.remove('is-backdrop-blend');
          outgoing.src = 'about:blank';
          slideStart = performance.now();
          isTransitioning = false;
          return;
        }

        // MODE B: WHOLE-PAGE TRANSITION
        clearFrameClasses(outgoing);
        outgoing.classList.add('is-active', 'no-trans');
        incoming.classList.add('is-incoming', 'no-trans');

        // Commit initial starting poses to the compositor before enabling CSS transitions
        void stage.offsetWidth;
        await nextPaint();
        if (seq !== transitionSeq) return;

        incoming.classList.remove('no-trans');
        outgoing.classList.remove('no-trans');
        incoming.classList.add('is-animating');
        outgoing.classList.add('is-animating');

        // Trigger whole-page transition
        incoming.classList.remove('is-incoming');
        incoming.classList.add('is-active');
        outgoing.classList.remove('is-active');
        outgoing.classList.add('is-outgoing');
        usingA = !usingA;

        const dur = PAGE_TRANSITION_MS[anim] || 640;
        await waitMs(dur);
        if (seq !== transitionSeq) return;

        clearFrameClasses(outgoing);
        incoming.classList.remove('is-animating');
        outgoing.src = 'about:blank';
        slideStart = performance.now();
        isTransitioning = false;
      }

      function tick(now) {
        const slide = config.slides[idx];
        if (slide && !paused && !isTransitioning && config.slides.length > 1) {
          const durMs = Math.max(5, Number(slide.duration) || 30) * 1000;
          const elapsed = now - slideStart;
          if (prog) prog.style.width = Math.min(100, (elapsed / durMs) * 100).toFixed(2) + '%';
          if (elapsed >= durMs) {
            showSlide(idx + 1, false, 1);
          }
        }
        requestAnimationFrame(tick);
      }

      document.getElementById('rot-prev').addEventListener('click', () => showSlide(idx - 1, false, -1));
      document.getElementById('rot-next').addEventListener('click', () => showSlide(idx + 1, false, 1));
      pauseBtn.addEventListener('click', () => {
        paused = !paused;
        pauseBtn.textContent = paused ? 'Resume' : 'Pause';
        if (!paused) slideStart = performance.now();
      });
      document.getElementById('rot-fs').addEventListener('click', () => {
        if (!document.fullscreenElement) document.documentElement.requestFullscreen?.().catch(() => {});
        else document.exitFullscreen?.().catch(() => {});
      });

      // Refresh playlist config every 5 minutes without interrupting playback
      setInterval(async () => {
        try {
          const res = await fetch('/api/r/' + encodeURIComponent(config.token), { cache: 'no-store' });
          if (!res.ok) return;
          const fresh = await res.json();
          if (fresh && Array.isArray(fresh.slides) && fresh.slides.length) {
            config = fresh;
            syncStageAttrs(1);
            if (idx >= config.slides.length) idx = 0;
            updateLabel();
          }
        } catch (e) {}
      }, 300000);

      window.MyVyuRotationPlayer = {
        setTransition(anim, scope) {
          if (anim) config.transition = anim;
          if (scope) config.transition_scope = scope;
          syncStageAttrs(1);
        },
        next() { return showSlide(idx + 1, false, 1); },
        prev() { return showSlide(idx - 1, false, -1); },
        pause(v) {
          paused = Boolean(v);
          pauseBtn.textContent = paused ? 'Resume' : 'Pause';
        },
      };

      showSlide(0, true, 1);
      requestAnimationFrame(tick);
    })();
  </script>
</body>
</html>
