<?php
declare(strict_types=1);

use MyVyu\Helpers;

$code = $standbyCode ?? 'MYVYU';
$msg = $standbyMsg ?? 'AMBIENT DISPLAY NODE · STANDBY';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>myvyu — Standby</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@200;300;600;700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="/assets/huddashi.css" />
  <link rel="stylesheet" href="/assets/display-core.css" />
  <style>
    .standby-wrap {
      position: relative;
      width: 100vw;
      height: 100vh;
      display: grid;
      place-items: center;
      background: linear-gradient(150deg, #2D3F4D 0%, #1A2D3B 46%, #0F1F2B 100%);
      overflow: hidden;
    }
    .standby-core {
      position: relative;
      z-index: 2;
      max-width: 560px;
      padding: 28px 36px;
      border-top: 3px solid rgba(230, 250, 252, 0.52);
      border-bottom: 1px solid rgba(230, 250, 252, 0.18);
    }
    .standby-kicker {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 10px;
      font-weight: 700;
      letter-spacing: 0.16em;
      text-transform: uppercase;
      color: var(--hd-ed-signal);
      margin-bottom: 14px;
    }
    .standby-title {
      margin: 0;
      font-size: clamp(46px, 6vw, 84px);
      font-weight: 200;
      letter-spacing: 0.08em;
      color: #ffffff;
      line-height: 0.95;
    }
    .standby-sub {
      margin: 14px 0 0;
      font-size: 11px;
      font-weight: 600;
      letter-spacing: 0.14em;
      text-transform: uppercase;
      color: rgba(206, 228, 240, 0.72);
    }
    .standby-note {
      margin: 12px 0 0;
      font-size: 12px;
      line-height: 1.5;
      color: rgba(206, 228, 240, 0.56);
    }
  </style>
</head>
<body data-texture="subpixel">
  <main class="standby-wrap">
    <div class="ambient-light-wash" aria-hidden="true"></div>
    <div class="slate-sheen" aria-hidden="true"></div>
    <section class="standby-core">
      <div class="standby-kicker"><i class="pulse-dot" aria-hidden="true"></i><span>DISPLAY ENDPOINT ACTIVE</span></div>
      <h1 class="standby-title"><?= Helpers::e($code) ?></h1>
      <p class="standby-sub"><?= Helpers::e($msg) ?></p>
      <p class="standby-note">Point your ambient display browser to a unique page URL configured in the internal administration console.</p>
    </section>
  </main>
</body>
</html>
