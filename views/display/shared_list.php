<?php
declare(strict_types=1);

use MyVyu\Helpers;

$isReminder = (string)$widget['type'] === 'reminders';
$heading = (string)($widget['config']['heading'] ?? $widget['name']);
$token = (string)$widget['share_token'];
$initialItemsJson = Helpers::jsonForHtml($items);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
  <title><?= Helpers::e($widget['name']) ?> — Shared List</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="<?= Helpers::e(Helpers::asset('/assets/huddashi.css')) ?>" />
  <style>
    :root {
      --sl-bg: #10212D;
      --sl-paper: #F3F4F3;
      --sl-ink: #20272C;
      --sl-muted: #606D75;
      --sl-border: rgba(32, 39, 44, 0.14);
      --sl-cyan: #2098B7;
      --sl-emerald: #34B88D;
      --sl-alert: #97363B;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      min-height: 100vh;
      font-family: var(--hd-font-editorial);
      background: linear-gradient(155deg, #2D3F4D 0%, #10212D 100%);
      color: var(--sl-ink);
      padding: 18px 14px 48px;
    }
    .sl-wrap {
      max-width: 680px;
      margin: 0 auto;
      background: var(--sl-paper);
      border-top: 4px solid var(--sl-emerald);
      box-shadow: 0 18px 48px rgba(4, 10, 15, 0.42);
      padding: 22px 20px 26px;
    }
    .sl-kicker {
      font-size: 10px;
      font-weight: 700;
      letter-spacing: 0.14em;
      text-transform: uppercase;
      color: var(--sl-cyan);
    }
    .sl-head {
      display: flex;
      justify-content: space-between;
      align-items: flex-end;
      gap: 12px;
      border-bottom: 2px solid var(--sl-ink);
      padding-bottom: 12px;
      margin-bottom: 16px;
    }
    .sl-title {
      margin: 4px 0 0;
      font-size: 24px;
      font-weight: 800;
      letter-spacing: -0.02em;
      text-transform: uppercase;
      line-height: 1.05;
    }
    .sl-count {
      font-size: 11px;
      font-weight: 700;
      letter-spacing: 0.10em;
      text-transform: uppercase;
      color: var(--sl-muted);
      white-space: nowrap;
    }
    .sl-add {
      display: grid;
      grid-template-columns: 1fr;
      gap: 10px;
      background: #ffffff;
      border: 1px solid var(--sl-border);
      padding: 14px;
      margin-bottom: 18px;
    }
    .sl-add-row {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 8px;
    }
    @media (max-width: 520px) {
      .sl-add-row { grid-template-columns: 1fr 1fr; }
    }
    input[type="text"], select {
      width: 100%;
      padding: 9px 10px;
      font: 500 13px/1.3 var(--hd-font-editorial);
      color: var(--sl-ink);
      background: #f8f9f9;
      border: 1px solid rgba(32, 39, 44, 0.22);
      border-radius: 0;
    }
    input[type="text"]:focus, select:focus {
      outline: none;
      border-color: var(--sl-cyan);
      background: #ffffff;
    }
    .sl-btn {
      appearance: none;
      border: 1px solid var(--sl-ink);
      background: var(--sl-ink);
      color: #ffffff;
      font: 700 11px/1 var(--hd-font-editorial);
      letter-spacing: 0.11em;
      text-transform: uppercase;
      padding: 10px 14px;
      cursor: pointer;
    }
    .sl-btn:hover { background: var(--sl-cyan); border-color: var(--sl-cyan); }
    .sl-btn-ghost {
      background: transparent;
      color: var(--sl-ink);
      border-color: rgba(32, 39, 44, 0.28);
      padding: 6px 9px;
      font-size: 10px;
    }
    .sl-btn-ghost:hover { background: var(--sl-ink); color: #fff; border-color: var(--sl-ink); }
    .sl-btn-danger { color: var(--sl-alert); border-color: rgba(151, 54, 59, 0.35); }
    .sl-btn-danger:hover { background: var(--sl-alert); color: #fff; border-color: var(--sl-alert); }

    .sl-list { display: flex; flex-direction: column; gap: 8px; }
    .sl-item {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      background: #ffffff;
      border: 1px solid var(--sl-border);
      border-left: 4px solid var(--sl-cyan);
      padding: 11px 12px;
      transition: opacity 200ms ease;
    }
    .sl-item.prio-high, .sl-item.st-urgent { border-left-color: var(--sl-alert); }
    .sl-item.st-due { border-left-color: var(--sl-emerald); }
    .sl-item.prio-low { border-left-color: #9aa5ad; }
    .sl-item.done { opacity: 0.52; border-left-color: #9aa5ad; }
    .sl-item.done .sl-item-title { text-decoration: line-through; }
    .sl-left { display: flex; align-items: center; gap: 11px; flex: 1; min-width: 0; }
    .sl-check {
      width: 20px; height: 20px;
      border: 2px solid var(--sl-ink);
      background: transparent;
      display: inline-grid;
      place-items: center;
      flex: none;
      cursor: pointer;
      padding: 0;
    }
    .sl-item.done .sl-check { background: var(--sl-emerald); border-color: var(--sl-emerald); }
    .sl-item.done .sl-check::after {
      content: "";
      width: 5px; height: 9px;
      border: solid #ffffff;
      border-width: 0 2.2px 2.2px 0;
      transform: rotate(45deg) translate(-1px, -1px);
    }
    .sl-text { min-width: 0; flex: 1; }
    .sl-item-title { font-size: 14px; font-weight: 600; word-break: break-word; }
    .sl-item-meta {
      margin-top: 3px;
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      font-size: 10px;
      font-weight: 700;
      letter-spacing: 0.09em;
      text-transform: uppercase;
      color: var(--sl-muted);
    }
    .sl-tag {
      background: rgba(32, 152, 183, 0.12);
      color: #1c5f73;
      padding: 2px 6px;
    }
    .sl-actions { display: flex; gap: 6px; flex: none; }
    .sl-empty { text-align: center; padding: 28px 12px; color: var(--sl-muted); font-size: 13px; }
    .sl-foot {
      margin-top: 18px;
      padding-top: 10px;
      border-top: 1px solid var(--sl-border);
      display: flex;
      justify-content: space-between;
      font-size: 10px;
      font-weight: 600;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      color: var(--sl-muted);
    }
  </style>
</head>
<body>
  <main class="sl-wrap">
    <div class="sl-kicker">SHARED LIST · LIVE WALL SYNC</div>
    <header class="sl-head">
      <h1 class="sl-title"><?= Helpers::e($heading) ?></h1>
      <div class="sl-count" id="sl-count"></div>
    </header>

    <form class="sl-add" id="sl-add-form">
      <input type="text" id="sl-title" placeholder="<?= $isReminder ? 'Add a new reminder...' : 'Add a new task...' ?>" required />
      <div class="sl-add-row">
        <?php if ($isReminder): ?>
          <input type="text" id="sl-sub" placeholder="Detail note (optional)" />
          <input type="text" id="sl-due" placeholder="Due (e.g. TODAY 18:00)" />
          <select id="sl-state">
            <option value="due">Due (Emerald)</option>
            <option value="urgent">Urgent (Crimson)</option>
            <option value="upcoming">Upcoming</option>
          </select>
        <?php else: ?>
          <input type="text" id="sl-cat" placeholder="Category (HOME, SHOP...)" />
          <input type="text" id="sl-due" placeholder="Due (TODAY, FRI...)" />
          <select id="sl-prio">
            <option value="normal">Normal Priority</option>
            <option value="high">High Priority</option>
            <option value="low">Low Priority</option>
          </select>
        <?php endif; ?>
      </div>
      <div>
        <button type="submit" class="sl-btn">+ Add Item</button>
      </div>
    </form>

    <section class="sl-list" id="sl-list"></section>

    <footer class="sl-foot">
      <span id="sl-status">Connected · Changes sync to display automatically</span>
      <span><?= Helpers::e($widget['name']) ?></span>
    </footer>
  </main>

  <script>
    (function () {
      const TOKEN = <?= Helpers::jsonForHtml($token) ?>;
      const IS_REMINDER = <?= $isReminder ? 'true' : 'false' ?>;
      let items = <?= $initialItemsJson ?>;

      const listEl = document.getElementById('sl-list');
      const countEl = document.getElementById('sl-count');
      const statusEl = document.getElementById('sl-status');

      function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
      }

      function setStatus(msg) {
        statusEl.textContent = msg;
      }

      async function api(payload) {
        const res = await fetch('/api/list/' + encodeURIComponent(TOKEN), {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
        });
        const json = await res.json();
        if (json && Array.isArray(json.items)) {
          items = json.items;
          render();
        }
        return json;
      }

      function render() {
        const openCount = items.filter(it => !(Number(it.completed) === 1 || it.state === 'done')).length;
        countEl.textContent = `${openCount} OPEN · ${items.length} TOTAL`;

        if (!items.length) {
          listEl.innerHTML = `<div class="sl-empty">No items on this list yet. Add one above!</div>`;
          return;
        }

        listEl.innerHTML = items.map(it => {
          const isDone = Number(it.completed) === 1 || it.state === 'done';
          const cls = ['sl-item', isDone ? 'done' : '', IS_REMINDER ? ('st-' + (it.state || 'due')) : ('prio-' + (it.priority || 'normal'))].filter(Boolean).join(' ');
          return `
            <article class="${cls}" data-id="${it.id}">
              <div class="sl-left">
                <button type="button" class="sl-check" data-action="toggle" aria-label="Toggle complete"></button>
                <div class="sl-text">
                  <div class="sl-item-title">${esc(it.title)}</div>
                  <div class="sl-item-meta">
                    ${it.category ? `<span class="sl-tag">${esc(it.category)}</span>` : ''}
                    ${it.subtitle ? `<span>${esc(it.subtitle)}</span>` : ''}
                    ${it.due_label ? `<span>${esc(it.due_label)}</span>` : ''}
                    ${IS_REMINDER ? `<span>${esc((it.state || 'due').toUpperCase())}</span>` : (it.priority === 'high' ? `<span style="color:#97363B;">HIGH</span>` : '')}
                  </div>
                </div>
              </div>
              <div class="sl-actions">
                <button type="button" class="sl-btn sl-btn-ghost" data-action="edit">Edit</button>
                <button type="button" class="sl-btn sl-btn-ghost sl-btn-danger" data-action="delete">Del</button>
              </div>
            </article>
          `;
        }).join('');
      }

      document.getElementById('sl-add-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const titleEl = document.getElementById('sl-title');
        const title = titleEl.value.trim();
        if (!title) return;
        setStatus('Saving...');
        const body = { action: 'add', title, due_label: document.getElementById('sl-due').value.trim() };
        if (IS_REMINDER) {
          body.subtitle = document.getElementById('sl-sub').value.trim();
          body.state = document.getElementById('sl-state').value;
        } else {
          body.category = document.getElementById('sl-cat').value.trim();
          body.priority = document.getElementById('sl-prio').value;
        }
        await api(body);
        titleEl.value = '';
        document.getElementById('sl-due').value = '';
        if (IS_REMINDER) document.getElementById('sl-sub').value = '';
        else document.getElementById('sl-cat').value = '';
        setStatus('Saved · Wall display will pick up changes automatically');
      });

      listEl.addEventListener('click', async (e) => {
        const btn = e.target.closest('[data-action]');
        if (!btn) return;
        const row = btn.closest('.sl-item');
        const id = Number(row?.dataset.id || 0);
        const item = items.find(i => Number(i.id) === id);
        if (!id || !item) return;

        const act = btn.dataset.action;
        if (act === 'toggle') {
          setStatus('Updating...');
          await api({ action: 'toggle', item_id: id });
          setStatus('Updated');
        } else if (act === 'edit') {
          const nextTitle = prompt('Edit item title:', item.title);
          if (nextTitle === null || !nextTitle.trim()) return;
          const nextDue = prompt('Due label (optional):', item.due_label || '');
          setStatus('Updating...');
          await api({ action: 'update', item_id: id, title: nextTitle.trim(), due_label: nextDue !== null ? nextDue.trim() : item.due_label });
          setStatus('Saved');
        } else if (act === 'delete') {
          if (!confirm(`Delete "${item.title}"?`)) return;
          setStatus('Deleting...');
          await api({ action: 'delete', item_id: id });
          setStatus('Deleted');
        }
      });

      render();
    })();
  </script>
</body>
</html>
