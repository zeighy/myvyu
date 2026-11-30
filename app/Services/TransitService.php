<?php
declare(strict_types=1);

namespace MyVyu\Services;

use MyVyu\Database;

final class TransitService
{
    public const MODES = [
        'ttc'    => 'Toronto — TTC (Live Subway Status + Stop Countdowns)',
        'tfl'    => 'London — TfL (Live Tube / Elizabeth / DLR Status)',
        'mta'    => 'New York — MTA (Live Subway Alerts)',
        'mbta'   => 'Boston — MBTA (Live Stop Predictions & Alerts)',
        'cta'    => 'Chicago — CTA (Live Train & Bus Alerts)',
        'rss'    => 'Generic RSS Transit Alerts',
        'json'   => 'Generic JSON Departures Feed',
        'manual' => 'Configured Route Lines Only',
    ];

    /**
     * Fetch live transit arrivals, line statuses, and service alerts across supported agencies.
     */
    public static function fetch(array $source, bool $forceRefresh = false): array
    {
        $cfg = $source['config'] ?? [];
        $mode = (string)($cfg['mode'] ?? 'manual');
        $manualLines = is_array($cfg['lines'] ?? null) ? $cfg['lines'] : [];
        $url = trim((string)($cfg['url'] ?? ''));
        $stopIds = self::parseCsv((string)($cfg['stop_ids'] ?? ''));
        $routeFilter = array_map('strtoupper', self::parseCsv((string)($cfg['routes'] ?? '')));
        $ttl = max(45, (int)($source['cache_ttl'] ?? Database::getSetting('transit_cache_ttl', '120')));

        $live = [];
        $error = null;
        $agencyLabel = (string)($cfg['heading'] ?? $source['name'] ?? 'TRANSIT STATUS');

        switch ($mode) {
            case 'ttc':
                [$live, $error] = self::fetchTtc($stopIds, $routeFilter, $ttl, $forceRefresh);
                break;
            case 'tfl':
                [$live, $error] = self::fetchTfl($stopIds, $routeFilter, $ttl, $forceRefresh);
                break;
            case 'mta':
                [$live, $error] = self::fetchMta($routeFilter, $ttl, $forceRefresh);
                break;
            case 'mbta':
                [$live, $error] = self::fetchMbta($stopIds, $routeFilter, $ttl, $forceRefresh);
                break;
            case 'cta':
                [$live, $error] = self::fetchCta($routeFilter, $ttl, $forceRefresh);
                break;
            case 'rss':
                if ($url !== '') {
                    $res = HttpClient::getCached($url, $ttl, $forceRefresh);
                    if (!$res['ok']) {
                        $error = $res['error'];
                    } else {
                        $parsed = NewsService::parseFeedXml($res['body'], strtoupper((string)($source['name'] ?? 'TRANSIT')));
                        foreach (array_slice($parsed, 0, 6) as $item) {
                            $live[] = [
                                'line' => 'ALERT',
                                'destination' => $item['title'],
                                'frequency' => $item['ago'],
                                'status' => 'Advisory',
                                'severity' => 'advisory',
                                'note' => $item['summary'],
                            ];
                        }
                    }
                }
                break;
            case 'json':
                if ($url !== '') {
                    $res = HttpClient::getCached($url, $ttl, $forceRefresh);
                    if (!$res['ok']) {
                        $error = $res['error'];
                    } else {
                        $json = json_decode($res['body'], true);
                        if (is_array($json)) {
                            $list = isset($json['departures']) && is_array($json['departures'])
                                ? $json['departures']
                                : (isset($json['lines']) && is_array($json['lines']) ? $json['lines'] : (array_is_list($json) ? $json : []));
                            foreach (array_slice($list, 0, 8) as $row) {
                                if (!is_array($row)) continue;
                                $live[] = [
                                    'line' => (string)($row['line'] ?? $row['route'] ?? $row['id'] ?? 'TRN'),
                                    'destination' => (string)($row['destination'] ?? $row['headsign'] ?? $row['title'] ?? ''),
                                    'frequency' => (string)($row['eta'] ?? $row['minutes'] ?? $row['frequency'] ?? ''),
                                    'status' => (string)($row['status'] ?? 'Live'),
                                    'severity' => 'ok',
                                    'note' => (string)($row['platform'] ?? $row['note'] ?? ''),
                                ];
                            }
                        }
                    }
                }
                break;
        }

        // Append configured fallback / custom lines (in manual mode, or alongside live feeds if configured)
        $merged = array_merge($live, $manualLines);

        return [
            'ok' => $error === null || count($merged) > 0,
            'name' => $agencyLabel,
            'mode' => $mode,
            'lines' => array_slice($merged, 0, 10),
            'error' => $error,
        ];
    }

    /**
     * Toronto Transit Commission (TTC):
     * 1) Live Bus/Streetcar arrival predictions via Umo IQ public JSON feed (for configured TTC stop IDs)
     * 2) Live Subway Line 1/2/4 status + active service alerts via alerts.ttc.ca/api/alerts/live-alerts
     *
     * @return array{0:array, 1:?string}
     */
    private static function fetchTtc(array $stopIds, array $routeFilter, int $ttl, bool $forceRefresh): array
    {
        $rows = [];
        $errors = [];

        // A) Live next-vehicle countdowns for any configured TTC stop IDs (4-5 digit pole numbers)
        foreach (array_slice($stopIds, 0, 4) as $sid) {
            $predUrl = 'https://retro.umoiq.com/service/publicJSONFeed?command=predictions&a=ttc&stopId=' . rawurlencode($sid);
            $res = HttpClient::getCached($predUrl, min(60, $ttl), $forceRefresh);
            if (!$res['ok']) {
                $errors[] = "TTC stop {$sid}: " . ($res['error'] ?? 'failed');
                continue;
            }
            $json = json_decode($res['body'], true);
            $preds = $json['predictions'] ?? [];
            if (is_array($preds) && isset($preds['routeTag'])) {
                $preds = [$preds];
            }
            if (!is_array($preds)) continue;

            foreach ($preds as $p) {
                if (!is_array($p)) continue;
                $rTag = strtoupper((string)($p['routeTag'] ?? ''));
                if ($routeFilter && !in_array($rTag, $routeFilter, true)) {
                    continue;
                }
                $stopTitle = (string)($p['stopTitle'] ?? ('Stop ' . $sid));
                $dirs = $p['direction'] ?? [];
                if (is_array($dirs) && isset($dirs['prediction'])) {
                    $dirs = [$dirs];
                }
                if (!is_array($dirs)) continue;

                foreach ($dirs as $dir) {
                    if (!is_array($dir)) continue;
                    $pList = $dir['prediction'] ?? [];
                    if (is_array($pList) && isset($pList['minutes'])) {
                        $pList = [$pList];
                    }
                    $mins = [];
                    foreach (array_slice(is_array($pList) ? $pList : [], 0, 3) as $item) {
                        if (isset($item['minutes'])) {
                            $m = (int)$item['minutes'];
                            $mins[] = $m <= 0 ? 'DUE' : ($m . 'm');
                        }
                    }
                    if (!$mins) continue;
                    $firstMin = (int)($pList[0]['minutes'] ?? 99);
                    $rows[] = [
                        'line' => $rTag ?: 'TTC',
                        'destination' => (string)($dir['title'] ?? $p['routeTitle'] ?? $stopTitle),
                        'frequency' => implode(', ', $mins),
                        'next_min' => $firstMin <= 0 ? 'DUE' : (string)$firstMin,
                        'next_unit' => $firstMin <= 0 ? '' : 'MIN',
                        'following' => array_slice($mins, 1),
                        'status' => $firstMin <= 4 ? 'Approaching' : 'Live',
                        'severity' => $firstMin <= 4 ? 'live' : 'ok',
                        'note' => $stopTitle,
                    ];
                }
            }
        }

        // B) Live TTC Subway status & active route alerts
        $alertUrl = 'https://alerts.ttc.ca/api/alerts/live-alerts';
        $aRes = HttpClient::getCached($alertUrl, max(90, $ttl), $forceRefresh);
        if (!$aRes['ok']) {
            $errors[] = 'TTC alerts: ' . ($aRes['error'] ?? 'failed');
        } else {
            $aJson = json_decode($aRes['body'], true);
            $activeRoutes = is_array($aJson['routes'] ?? null) ? $aJson['routes'] : [];

            // Summarize core subway lines (Line 1, 2, 4)
            $subwayNames = [
                '1' => 'Line 1 Yonge-University',
                '2' => 'Line 2 Bloor-Danforth',
                '4' => 'Line 4 Sheppard',
            ];
            $subwayAlertMap = [];
            $otherAlerts = [];

            foreach ($activeRoutes as $al) {
                if (!is_array($al)) continue;
                $r = strtoupper(trim((string)($al['route'] ?? '')));
                $rType = (string)($al['routeType'] ?? '');
                $sev = strtolower((string)($al['severity'] ?? ''));
                $effect = (string)($al['effectDesc'] ?? $al['alertType'] ?? 'Alert');
                $text = trim((string)($al['headerText'] ?? $al['title'] ?? ''));
                if ($text === '') continue;

                // Filter to Current alerts if activePeriodGroup is present
                $groups = is_array($al['activePeriodGroup'] ?? null) ? $al['activePeriodGroup'] : [];
                if ($groups && !in_array('Current', $groups, true)) {
                    continue;
                }

                if (isset($subwayNames[$r]) && $rType === 'Subway') {
                    if (!isset($subwayAlertMap[$r])) {
                        $subwayAlertMap[$r] = [
                            'effect' => $effect,
                            'severity' => $sev === 'critical' ? 'alert' : 'advisory',
                            'text' => $text,
                        ];
                    }
                } elseif (!$routeFilter || in_array($r, $routeFilter, true)) {
                    $otherAlerts[] = [
                        'line' => $r !== '' ? $r : 'TTC',
                        'destination' => self::shorten($text, 78),
                        'frequency' => strtoupper(self::shorten($effect, 18)),
                        'status' => $sev === 'critical' ? 'Disruption' : 'Advisory',
                        'severity' => $sev === 'critical' ? 'alert' : 'advisory',
                        'note' => trim(($al['stopStart'] ?? '') . ($al['stopEnd'] ? ' ↔ ' . $al['stopEnd'] : '')),
                    ];
                }
            }

            foreach ($subwayNames as $code => $fullName) {
                if ($routeFilter && !in_array($code, $routeFilter, true)) {
                    continue;
                }
                if (isset($subwayAlertMap[$code])) {
                    $info = $subwayAlertMap[$code];
                    $rows[] = [
                        'line' => 'L' . $code,
                        'destination' => $fullName,
                        'frequency' => strtoupper(self::shorten($info['effect'], 18)),
                        'status' => $info['severity'] === 'alert' ? 'Alert' : 'Advisory',
                        'severity' => $info['severity'],
                        'note' => self::shorten($info['text'], 96),
                        'detail' => self::shorten($info['text'], 220),
                    ];
                } else {
                    $rows[] = [
                        'line' => 'L' . $code,
                        'destination' => $fullName,
                        'frequency' => 'NORMAL SERVICE',
                        'status' => 'On Time',
                        'severity' => 'ok',
                        'note' => 'Subway · Good Service',
                    ];
                }
            }

            foreach (array_slice($otherAlerts, 0, 4) as $oa) {
                $rows[] = $oa;
            }
        }

        return [$rows, $errors ? implode('; ', $errors) : null];
    }

    /**
     * London Transport for London (TfL) — Live Tube, DLR, Elizabeth Line & Overground Status + optional StopPoint arrivals.
     */
    private static function fetchTfl(array $stopIds, array $routeFilter, int $ttl, bool $forceRefresh): array
    {
        $rows = [];
        $errors = [];

        // Optional StopPoint live arrivals
        foreach (array_slice($stopIds, 0, 2) as $sid) {
            $u = 'https://api.tfl.gov.uk/StopPoint/' . rawurlencode($sid) . '/Arrivals';
            $res = HttpClient::getCached($u, min(60, $ttl), $forceRefresh);
            if ($res['ok']) {
                $arr = json_decode($res['body'], true);
                if (is_array($arr)) {
                    usort($arr, static fn($a, $b) => ((int)($a['timeToStation'] ?? 9999)) <=> ((int)($b['timeToStation'] ?? 9999)));
                    foreach (array_slice($arr, 0, 4) as $item) {
                        $mins = (int)round(((int)($item['timeToStation'] ?? 0)) / 60);
                        $rows[] = [
                            'line' => strtoupper((string)($item['lineName'] ?? 'TFL')),
                            'destination' => (string)($item['destinationName'] ?? $item['towards'] ?? ''),
                            'frequency' => $mins <= 0 ? 'DUE' : ($mins . 'm'),
                            'next_min' => $mins <= 0 ? 'DUE' : (string)$mins,
                            'next_unit' => $mins <= 0 ? '' : 'MIN',
                            'following' => [],
                            'status' => $mins <= 3 ? 'Approaching' : 'Live',
                            'severity' => $mins <= 3 ? 'live' : 'ok',
                            'note' => (string)($item['platformName'] ?? $item['stationName'] ?? ''),
                        ];
                    }
                }
            }
        }

        $u = 'https://api.tfl.gov.uk/Line/Mode/tube,dlr,elizabeth-line,overground/Status';
        $res = HttpClient::getCached($u, max(120, $ttl), $forceRefresh);
        if (!$res['ok']) {
            $errors[] = 'TfL: ' . ($res['error'] ?? 'failed');
        } else {
            $lines = json_decode($res['body'], true);
            if (is_array($lines)) {
                // Prioritize disrupted lines first, then good service
                usort($lines, static function ($a, $b) {
                    $sa = (int)($a['lineStatuses'][0]['statusSeverity'] ?? 10);
                    $sb = (int)($b['lineStatuses'][0]['statusSeverity'] ?? 10);
                    return $sa <=> $sb;
                });
                foreach ($lines as $ln) {
                    $id = strtoupper((string)($ln['id'] ?? ''));
                    $name = (string)($ln['name'] ?? $id);
                    if ($routeFilter && !in_array($id, $routeFilter, true) && !in_array(strtoupper($name), $routeFilter, true)) {
                        continue;
                    }
                    $st = $ln['lineStatuses'][0] ?? [];
                    $sevNum = (int)($st['statusSeverity'] ?? 10);
                    $desc = (string)($st['statusSeverityDescription'] ?? 'Good Service');
                    $reason = trim((string)($st['reason'] ?? ''));
                    $rows[] = [
                        'line' => strtoupper(substr($name, 0, 5)),
                        'destination' => $name,
                        'frequency' => strtoupper($desc),
                        'status' => $sevNum === 10 ? 'On Time' : ($sevNum <= 6 ? 'Disruption' : 'Advisory'),
                        'severity' => $sevNum === 10 ? 'ok' : ($sevNum <= 6 ? 'alert' : 'advisory'),
                        'note' => $reason !== '' ? self::shorten($reason, 92) : strtoupper((string)($ln['modeName'] ?? 'Tube')),
                    ];
                }
            }
        }

        return [array_slice($rows, 0, 8), $errors ? implode('; ', $errors) : null];
    }

    /**
     * New York City MTA — Live Subway Alerts JSON.
     */
    private static function fetchMta(array $routeFilter, int $ttl, bool $forceRefresh): array
    {
        $u = 'https://api-endpoint.mta.info/Dataservice/mtagtfsfeeds/camsys%2Fsubway-alerts.json';
        $res = HttpClient::getCached($u, max(120, $ttl), $forceRefresh);
        if (!$res['ok']) {
            return [[], 'MTA: ' . ($res['error'] ?? 'failed')];
        }
        $json = json_decode($res['body'], true);
        $entities = is_array($json['entity'] ?? null) ? $json['entity'] : [];
        $now = time();
        $rows = [];
        $seen = [];

        foreach ($entities as $ent) {
            $al = $ent['alert'] ?? null;
            if (!is_array($al)) continue;

            // Check if currently active
            $active = true;
            if (!empty($al['active_period']) && is_array($al['active_period'])) {
                $active = false;
                foreach ($al['active_period'] as $ap) {
                    $st = (int)($ap['start'] ?? 0);
                    $en = (int)($ap['end'] ?? 0);
                    if ($st <= $now && ($en === 0 || $en >= $now)) {
                        $active = true;
                        break;
                    }
                }
            }
            if (!$active) continue;

            $routeIds = [];
            foreach (($al['informed_entity'] ?? []) as $ie) {
                if (!empty($ie['route_id'])) {
                    $routeIds[] = strtoupper((string)$ie['route_id']);
                }
            }
            $routeIds = array_values(array_unique($routeIds));
            if ($routeFilter && !array_intersect($routeFilter, $routeIds)) {
                continue;
            }
            $badge = $routeIds ? implode('/', array_slice($routeIds, 0, 3)) : 'MTA';
            $header = trim((string)($al['header_text']['translation'][0]['text'] ?? ''));
            if ($header === '') continue;
            $key = md5($badge . $header);
            if (isset($seen[$key])) continue;
            $seen[$key] = true;

            $rows[] = [
                'line' => $badge,
                'destination' => self::shorten($header, 82),
                'frequency' => 'LIVE ALERT',
                'status' => str_contains(strtolower($header), 'delay') || str_contains(strtolower($header), 'suspend') ? 'Delay' : 'Advisory',
                'severity' => str_contains(strtolower($header), 'suspend') || str_contains(strtolower($header), 'no ') ? 'alert' : 'advisory',
                'note' => 'NYC Subway Service Alert',
            ];
            if (count($rows) >= 7) break;
        }

        if (empty($rows)) {
            $rows[] = [
                'line' => 'MTA',
                'destination' => $routeFilter ? ('Lines ' . implode(', ', $routeFilter)) : 'NYC Subway Network',
                'frequency' => 'GOOD SERVICE',
                'status' => 'On Time',
                'severity' => 'ok',
                'note' => 'No active delays reported',
            ];
        }

        return [$rows, null];
    }

    /**
     * Boston MBTA v3 API — Live Stop Predictions & Service Alerts.
     */
    private static function fetchMbta(array $stopIds, array $routeFilter, int $ttl, bool $forceRefresh): array
    {
        $rows = [];
        $errors = [];

        if ($stopIds) {
            $u = 'https://api-v3.mbta.com/predictions?filter[stop]=' . rawurlencode(implode(',', array_slice($stopIds, 0, 3)))
               . ($routeFilter ? '&filter[route]=' . rawurlencode(implode(',', $routeFilter)) : '')
               . '&sort=departure_time&page[limit]=8';
            $res = HttpClient::getCached($u, min(60, $ttl), $forceRefresh);
            if (!$res['ok']) {
                $errors[] = 'MBTA predictions: ' . ($res['error'] ?? 'failed');
            } else {
                $json = json_decode($res['body'], true);
                $now = time();
                foreach (($json['data'] ?? []) as $item) {
                    $attr = $item['attributes'] ?? [];
                    $tStr = (string)($attr['departure_time'] ?? $attr['arrival_time'] ?? '');
                    if ($tStr === '') continue;
                    $ts = strtotime($tStr);
                    if (!$ts || $ts < $now - 30) continue;
                    $mins = max(0, (int)round(($ts - $now) / 60));
                    $routeId = (string)($item['relationships']['route']['data']['id'] ?? 'MBTA');
                    $rows[] = [
                        'line' => strtoupper($routeId),
                        'destination' => (string)($attr['status'] ?? ($attr['direction_id'] === 0 ? 'Outbound' : 'Inbound')),
                        'frequency' => $mins <= 0 ? 'DUE' : ($mins . 'm'),
                        'next_min' => $mins <= 0 ? 'DUE' : (string)$mins,
                        'next_unit' => $mins <= 0 ? '' : 'MIN',
                        'following' => [],
                        'status' => $mins <= 4 ? 'Approaching' : 'Live',
                        'severity' => $mins <= 4 ? 'live' : 'ok',
                        'note' => 'Stop ' . (string)($item['relationships']['stop']['data']['id'] ?? ''),
                    ];
                }
            }
        }

        // Also pull active MBTA alerts
        $au = 'https://api-v3.mbta.com/alerts?filter[activity]=BOARD&page[limit]=6'
            . ($routeFilter ? '&filter[route]=' . rawurlencode(implode(',', $routeFilter)) : '');
        $aRes = HttpClient::getCached($au, max(120, $ttl), $forceRefresh);
        if ($aRes['ok']) {
            $aJson = json_decode($aRes['body'], true);
            foreach (($aJson['data'] ?? []) as $al) {
                $attr = $al['attributes'] ?? [];
                $head = trim((string)($attr['short_header'] ?? $attr['header'] ?? ''));
                if ($head === '') continue;
                $rows[] = [
                    'line' => strtoupper((string)($attr['informed_entity'][0]['route'] ?? 'MBTA')),
                    'destination' => self::shorten($head, 80),
                    'frequency' => strtoupper((string)($attr['effect'] ?? 'ALERT')),
                    'status' => ((int)($attr['severity'] ?? 3)) >= 6 ? 'Disruption' : 'Advisory',
                    'severity' => ((int)($attr['severity'] ?? 3)) >= 6 ? 'alert' : 'advisory',
                    'note' => (string)($attr['service_effect'] ?? 'MBTA Service Alert'),
                ];
            }
        }

        if (empty($rows)) {
            $rows[] = [
                'line' => 'MBTA',
                'destination' => $routeFilter ? ('Routes ' . implode(', ', $routeFilter)) : 'Boston MBTA Network',
                'frequency' => 'NORMAL SERVICE',
                'status' => 'On Time',
                'severity' => 'ok',
                'note' => 'No active boarding alerts',
            ];
        }

        return [array_slice($rows, 0, 8), $errors ? implode('; ', $errors) : null];
    }

    /**
     * Chicago CTA — Live Train & Bus Customer Alerts API.
     */
    private static function fetchCta(array $routeFilter, int $ttl, bool $forceRefresh): array
    {
        $u = 'https://www.transitchicago.com/api/1.0/alerts.aspx?outputType=JSON'
           . ($routeFilter ? '&routeid=' . rawurlencode(implode(',', $routeFilter)) : '');
        $res = HttpClient::getCached($u, max(120, $ttl), $forceRefresh);
        if (!$res['ok']) {
            return [[], 'CTA: ' . ($res['error'] ?? 'failed')];
        }
        $json = json_decode($res['body'], true);
        $alerts = $json['CTAAlerts']['Alert'] ?? [];
        if (is_array($alerts) && isset($alerts['AlertId'])) {
            $alerts = [$alerts];
        }
        $rows = [];
        foreach (array_slice(is_array($alerts) ? $alerts : [], 0, 7) as $al) {
            if (!is_array($al)) continue;
            $svc = $al['ImpactedService']['Service'] ?? [];
            if (is_array($svc) && isset($svc['ServiceId'])) $svc = [$svc];
            $line = strtoupper((string)($svc[0]['ServiceId'] ?? 'CTA'));
            $major = ((string)($al['MajorAlert'] ?? '0')) === '1';
            $rows[] = [
                'line' => substr($line, 0, 6),
                'destination' => self::shorten((string)($al['Headline'] ?? 'CTA Alert'), 78),
                'frequency' => strtoupper((string)($al['Impact'] ?? 'ALERT')),
                'status' => $major ? 'Major Alert' : 'Advisory',
                'severity' => $major ? 'alert' : 'advisory',
                'note' => self::shorten((string)($al['ShortDescription'] ?? ''), 92),
            ];
        }
        if (empty($rows)) {
            $rows[] = [
                'line' => 'CTA',
                'destination' => 'Chicago Transit Network',
                'frequency' => 'NORMAL SERVICE',
                'status' => 'On Time',
                'severity' => 'ok',
                'note' => 'No active alerts',
            ];
        }
        return [$rows, null];
    }

    private static function parseCsv(string $raw): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', $raw) ?: []), static fn(string $s): bool => $s !== ''));
    }

    private static function shorten(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if (mb_strlen($text) <= $max) return $text;
        return rtrim(mb_substr($text, 0, $max - 1), " .,;:") . '…';
    }
}
