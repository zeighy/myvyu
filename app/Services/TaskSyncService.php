<?php
declare(strict_types=1);

namespace MyVyu\Services;

final class TaskSyncService
{
    public const PROVIDERS = [
        'local'          => 'Local myvyu List (Editable in Admin & via Shareable Link)',
        'todoist'        => 'Todoist (API Token — No OAuth)',
        'home_assistant' => 'Home Assistant To-Do Entity (Long-Lived Token)',
        'vikunja'        => 'Vikunja Self-Hosted (API Token)',
        'caldav_vtodo'   => 'CalDAV Tasks / VTODO (Nextcloud, iCloud, Fastmail)',
    ];

    /**
     * Fetch tasks from an external task provider and normalize into myvyu's todo item schema.
     *
     * @return array{ok:bool, items:array, error:?string, provider:string}
     */
    public static function fetch(array $cfg): array
    {
        $provider = (string)($cfg['source_mode'] ?? 'local');
        return match ($provider) {
            'todoist'        => self::fetchTodoist($cfg),
            'home_assistant' => self::fetchHomeAssistant($cfg),
            'vikunja'        => self::fetchVikunja($cfg),
            'caldav_vtodo'   => self::fetchCalDavVtodo($cfg),
            default          => ['ok' => true, 'items' => [], 'error' => null, 'provider' => 'local'],
        };
    }

    /**
     * Optionally mark an external task completed when toggled from a kiosk screen.
     */
    public static function completeExternal(array $cfg, string $externalId): bool
    {
        $provider = (string)($cfg['source_mode'] ?? 'local');
        $token = trim((string)($cfg['api_token'] ?? ''));
        if ($externalId === '' || $token === '') {
            return false;
        }

        if ($provider === 'todoist') {
            $res = HttpClient::request(
                'POST',
                'https://api.todoist.com/rest/v2/tasks/' . rawurlencode($externalId) . '/close',
                ['Authorization: Bearer ' . $token]
            );
            return $res['ok'];
        }

        if ($provider === 'home_assistant') {
            $base = rtrim(trim((string)($cfg['service_url'] ?? '')), '/');
            $entity = trim((string)($cfg['project_id'] ?? ''));
            if ($base === '' || $entity === '') return false;
            $res = HttpClient::request(
                'POST',
                $base . '/api/services/todo/update_item',
                [
                    'Authorization: Bearer ' . $token,
                    'Content-Type: application/json',
                ],
                json_encode([
                    'entity_id' => $entity,
                    'item' => $externalId,
                    'status' => 'completed',
                ])
            );
            return $res['ok'];
        }

        return false;
    }

    private static function fetchTodoist(array $cfg): array
    {
        $token = trim((string)($cfg['api_token'] ?? ''));
        if ($token === '') {
            return ['ok' => false, 'items' => [], 'error' => 'Todoist API token required', 'provider' => 'todoist'];
        }
        $query = [];
        $proj = trim((string)($cfg['project_id'] ?? ''));
        $filter = trim((string)($cfg['filter_query'] ?? ''));
        if ($proj !== '') $query['project_id'] = $proj;
        if ($filter !== '') $query['filter'] = $filter;

        $url = 'https://api.todoist.com/rest/v2/tasks' . ($query ? ('?' . http_build_query($query)) : '');
        $res = HttpClient::request('GET', $url, [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
        ]);
        if (!$res['ok']) {
            return ['ok' => false, 'items' => [], 'error' => 'Todoist: ' . ($res['error'] ?? 'failed'), 'provider' => 'todoist'];
        }
        $rows = json_decode($res['body'], true);
        if (!is_array($rows)) {
            return ['ok' => false, 'items' => [], 'error' => 'Unexpected Todoist JSON', 'provider' => 'todoist'];
        }

        $items = [];
        foreach (array_slice($rows, 0, 20) as $r) {
            if (!is_array($r)) continue;
            $p = (int)($r['priority'] ?? 1);
            $prio = $p >= 4 ? 'high' : ($p === 1 ? 'low' : 'normal');
            $dueLabel = '';
            if (!empty($r['due']['string'])) {
                $dueLabel = strtoupper((string)$r['due']['string']);
            } elseif (!empty($r['due']['date'])) {
                $dueLabel = strtoupper((string)$r['due']['date']);
            }
            $labels = is_array($r['labels'] ?? null) ? $r['labels'] : [];
            $items[] = [
                'id' => 0,
                'external_id' => (string)($r['id'] ?? ''),
                'title' => (string)($r['content'] ?? ''),
                'category' => strtoupper((string)($labels[0] ?? 'TODOIST')),
                'priority' => $prio,
                'due_label' => $dueLabel,
                'completed' => !empty($r['is_completed']),
            ];
        }
        return ['ok' => true, 'items' => $items, 'error' => null, 'provider' => 'todoist'];
    }

    private static function fetchHomeAssistant(array $cfg): array
    {
        $base = rtrim(trim((string)($cfg['service_url'] ?? '')), '/');
        $token = trim((string)($cfg['api_token'] ?? ''));
        $entity = trim((string)($cfg['project_id'] ?? ''));
        if ($base === '' || $token === '' || $entity === '') {
            return ['ok' => false, 'items' => [], 'error' => 'Home Assistant URL, token, and todo entity_id required', 'provider' => 'home_assistant'];
        }

        $res = HttpClient::request(
            'POST',
            $base . '/api/services/todo/get_items?return_response=true',
            [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
            ],
            json_encode(['entity_id' => $entity])
        );
        if (!$res['ok']) {
            return ['ok' => false, 'items' => [], 'error' => 'Home Assistant: ' . ($res['error'] ?? 'failed'), 'provider' => 'home_assistant'];
        }
        $json = json_decode($res['body'], true);
        $rawItems = $json['service_response'][$entity]['items']
            ?? $json[$entity]['items']
            ?? [];

        $items = [];
        foreach (array_slice(is_array($rawItems) ? $rawItems : [], 0, 24) as $r) {
            if (!is_array($r)) continue;
            $status = strtolower((string)($r['status'] ?? 'needs_action'));
            $items[] = [
                'id' => 0,
                'external_id' => (string)($r['uid'] ?? $r['summary'] ?? ''),
                'title' => (string)($r['summary'] ?? ''),
                'category' => 'HA',
                'priority' => 'normal',
                'due_label' => !empty($r['due']) ? strtoupper((string)$r['due']) : '',
                'completed' => $status === 'completed',
            ];
        }
        return ['ok' => true, 'items' => $items, 'error' => null, 'provider' => 'home_assistant'];
    }

    private static function fetchVikunja(array $cfg): array
    {
        $base = rtrim(trim((string)($cfg['service_url'] ?? '')), '/');
        $token = trim((string)($cfg['api_token'] ?? ''));
        $projId = trim((string)($cfg['project_id'] ?? ''));
        if ($base === '' || $token === '') {
            return ['ok' => false, 'items' => [], 'error' => 'Vikunja URL and API token required', 'provider' => 'vikunja'];
        }

        $endpoint = $projId !== ''
            ? ($base . '/api/v1/projects/' . rawurlencode($projId) . '/tasks?sort_by=done&order_by=asc')
            : ($base . '/api/v1/tasks/all?sort_by=done&order_by=asc');
        $res = HttpClient::request('GET', $endpoint, [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
        ]);
        if (!$res['ok']) {
            return ['ok' => false, 'items' => [], 'error' => 'Vikunja: ' . ($res['error'] ?? 'failed'), 'provider' => 'vikunja'];
        }
        $rows = json_decode($res['body'], true);
        if (!is_array($rows)) {
            return ['ok' => false, 'items' => [], 'error' => 'Unexpected Vikunja JSON', 'provider' => 'vikunja'];
        }

        $items = [];
        foreach (array_slice($rows, 0, 20) as $r) {
            if (!is_array($r)) continue;
            $p = (int)($r['priority'] ?? 0);
            $prio = $p >= 3 ? 'high' : ($p === 1 ? 'low' : 'normal');
            $dueRaw = (string)($r['due_date'] ?? '');
            $dueLabel = ($dueRaw !== '' && !str_starts_with($dueRaw, '0001-')) ? strtoupper(substr($dueRaw, 0, 10)) : '';
            $items[] = [
                'id' => 0,
                'external_id' => (string)($r['id'] ?? ''),
                'title' => (string)($r['title'] ?? ''),
                'category' => 'VIKUNJA',
                'priority' => $prio,
                'due_label' => $dueLabel,
                'completed' => !empty($r['done']),
            ];
        }
        return ['ok' => true, 'items' => $items, 'error' => null, 'provider' => 'vikunja'];
    }

    private static function fetchCalDavVtodo(array $cfg): array
    {
        $url = trim((string)($cfg['service_url'] ?? ''));
        $user = trim((string)($cfg['username'] ?? ''));
        $pass = (string)($cfg['api_token'] ?? '');
        if ($url === '') {
            return ['ok' => false, 'items' => [], 'error' => 'CalDAV VTODO URL required', 'provider' => 'caldav_vtodo'];
        }

        $xmlBody = <<<'XML'
<?xml version="1.0" encoding="utf-8" ?>
<C:calendar-query xmlns:D="DAV:" xmlns:C="urn:ietf:params:xml:ns:caldav">
  <D:prop>
    <D:getetag/>
    <C:calendar-data/>
  </D:prop>
  <C:filter>
    <C:comp-filter name="VCALENDAR">
      <C:comp-filter name="VTODO"/>
    </C:comp-filter>
  </C:filter>
</C:calendar-query>
XML;

        $res = HttpClient::request(
            'REPORT',
            $url,
            ['Depth: 1', 'Content-Type: application/xml; charset=utf-8'],
            $xmlBody,
            $user !== '' ? $user : null,
            $user !== '' ? $pass : null,
            12
        );
        if (!$res['ok']) {
            return ['ok' => false, 'items' => [], 'error' => 'CalDAV VTODO: ' . ($res['error'] ?? 'failed'), 'provider' => 'caldav_vtodo'];
        }

        $blocks = IcalService::extractCalendarDataBlocks($res['body']);
        $items = [];
        foreach ($blocks as $ics) {
            $norm = preg_replace("/\r\n|\r/", "\n", $ics) ?? $ics;
            $unfolded = preg_replace("/\n[ \t]/", '', $norm) ?? $norm;
            $inTodo = false;
            $cur = [];
            foreach (explode("\n", $unfolded) as $line) {
                $t = trim($line);
                if ($t === 'BEGIN:VTODO') { $inTodo = true; $cur = []; continue; }
                if ($t === 'END:VTODO') {
                    if ($inTodo && !empty($cur['SUMMARY'])) {
                        $st = strtoupper((string)($cur['STATUS'] ?? 'NEEDS-ACTION'));
                        $pNum = (int)($cur['PRIORITY'] ?? 0);
                        $prio = ($pNum >= 1 && $pNum <= 4) ? 'high' : (($pNum >= 6) ? 'low' : 'normal');
                        $dueRaw = (string)($cur['DUE'] ?? '');
                        $dueLabel = $dueRaw !== '' ? strtoupper(substr($dueRaw, 0, 8)) : '';
                        $items[] = [
                            'id' => 0,
                            'external_id' => (string)($cur['UID'] ?? ''),
                            'title' => (string)$cur['SUMMARY'],
                            'category' => strtoupper((string)($cur['CATEGORIES'] ?? 'CALDAV')),
                            'priority' => $prio,
                            'due_label' => $dueLabel,
                            'completed' => $st === 'COMPLETED',
                        ];
                    }
                    $inTodo = false;
                    continue;
                }
                if (!$inTodo || !str_contains($line, ':')) continue;
                [$prop, $val] = explode(':', $line, 2);
                $pName = strtoupper(trim(explode(';', $prop, 2)[0]));
                $cur[$pName] = trim($val);
            }
        }

        usort($items, static fn($a, $b) => ((int)$a['completed']) <=> ((int)$b['completed']));
        return ['ok' => true, 'items' => array_slice($items, 0, 24), 'error' => null, 'provider' => 'caldav_vtodo'];
    }
}
