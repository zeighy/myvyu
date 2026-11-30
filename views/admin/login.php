<?php
declare(strict_types=1);

use MyVyu\Helpers;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Sign In — myvyu Admin</title>
  <link rel="stylesheet" href="/assets/huddashi.css" />
  <link rel="stylesheet" href="/assets/admin.css" />
  <style>
    body { justify-content: center; align-items: center; background: linear-gradient(150deg, #2D3F4D 0%, #10212D 100%); }
    .login-box { width: 100%; max-width: 400px; background: #F3F4F3; padding: 28px; border-top: 4px solid #2098B7; }
    .login-box h1 { margin: 0 0 6px; font-weight: 300; letter-spacing: 0.08em; text-transform: uppercase; font-size: 24px; }
  </style>
</head>
<body>
  <div class="login-box">
    <div class="sec-kicker">MYVYU INTERNAL CONSOLE</div>
    <h1>Administrator</h1>
    <?php if (!empty($loginError)): ?>
      <div class="adm-flash error" style="margin-top:14px;"><?= Helpers::e($loginError) ?></div>
    <?php endif; ?>
    <form method="post" action="/login" style="margin-top:18px; display:grid; gap:14px;">
      <input type="hidden" name="_csrf" value="<?= Helpers::e(Helpers::csrfToken()) ?>" />
      <div class="field">
        <label for="pw">Password</label>
        <input id="pw" type="password" name="password" required autofocus />
      </div>
      <button type="submit" class="btn btn-primary" style="justify-content:center;">Sign In</button>
    </form>
  </div>
</body>
</html>
