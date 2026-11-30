<?php
declare(strict_types=1);

use MyVyu\Helpers;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="csrf-token" content="<?= Helpers::e($csrf) ?>" />
  <title><?= Helpers::e($pageTitle ?? 'Admin') ?> — myvyu Admin</title>
  <link rel="stylesheet" href="<?= Helpers::e(Helpers::asset('/assets/huddashi.css', 'public_admin')) ?>" />
  <link rel="stylesheet" href="<?= Helpers::e(Helpers::asset('/assets/admin.css', 'public_admin')) ?>" />
</head>
<body>
  <header class="adm-header">
    <div class="adm-header-inner">
      <a class="adm-brand" href="/">
        <span class="adm-brand-mark" aria-hidden="true"></span>
        <span class="adm-brand-word"><strong>myvyu</strong> admin</span>
        <span class="adm-brand-tag">Internal Console · Port <?= Helpers::e((string)(getenv('MYVYU_ADMIN_PORT') ?: '8081')) ?></span>
      </a>
      <nav class="adm-nav" aria-label="Admin Navigation">
        <a href="/" class="<?= ($activeNav ?? '') === 'pages' ? 'active' : '' ?>">Display Pages</a>
        <a href="/widgets" class="<?= ($activeNav ?? '') === 'widgets' ? 'active' : '' ?>">Widgets</a>
        <a href="/rotations" class="<?= ($activeNav ?? '') === 'rotations' ? 'active' : '' ?>">Rotations</a>
        <a href="/settings" class="<?= ($activeNav ?? '') === 'settings' ? 'active' : '' ?>">Settings</a>
        <?php if (!empty($hasPassword)): ?>
          <form method="post" action="/logout" style="display:inline; margin-left:8px;">
            <input type="hidden" name="_csrf" value="<?= Helpers::e($csrf) ?>" />
            <button type="submit" class="btn btn-sm" style="color:#eaf4fa; border-color:rgba(230,250,252,0.3);">Sign Out</button>
          </form>
        <?php endif; ?>
      </nav>
    </div>
  </header>

  <main class="adm-main">
    <?php if (!empty($flash)): ?>
      <div class="adm-flash <?= Helpers::e((string)($flash['type'] ?? 'info')) ?>">
        <span><?= Helpers::e((string)($flash['message'] ?? '')) ?></span>
      </div>
    <?php endif; ?>

    <?= $content ?>
  </main>

  <footer class="adm-footer">
    myvyu · Huddashi Layout &amp; Cached Widget Platform · Display Port <?= Helpers::e((string)(getenv('MYVYU_DISPLAY_PORT') ?: '8080')) ?> / Admin Port <?= Helpers::e((string)(getenv('MYVYU_ADMIN_PORT') ?: '8081')) ?>
  </footer>

  <script src="<?= Helpers::e(Helpers::asset('/assets/admin.js', 'public_admin')) ?>"></script>
</body>
</html>
