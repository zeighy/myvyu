<?php
declare(strict_types=1);

namespace MyVyu\Services;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use MyVyu\Database;
use MyVyu\Helpers;

final class IcalService
{
    /**
     * Fetch and parse an iCal (.ics) source for events falling within [$windowStart, $windowEnd].
     *
     * @return array{ok:bool, events:array, error:?string, fetched_at:int}
     */
    public static function fetchEvents(
        array $source,
        DateTimeImmutable $windowStart,
        DateTimeImmutable $windowEnd,
        string $targetTz,
        bool $forceRefresh = false
    ): array {
        $cfg = $source['config'] ?? [];
        $url = trim((string)($cfg['url'] ?? ''));
        if ($url === '') {
            return ['ok' => false, 'events' => [], 'error' => 'No iCal URL configured', 'fetched_at' => time()];
        }

        $ttl = max(60, (int)Database::getSetting('ical_cache_ttl', '600'));
        $res = HttpClient::getCached($url, $ttl, $forceRefresh);
        if (!$res['ok']) {
            return ['ok' => false, 'events' => [], 'error' => $res['error'], 'fetched_at' => $res['fetched_at']];
        }

        $accent = (string)($cfg['color'] ?? 'cyan');
        $includeAllDay = !isset($cfg['include_all_day']) || (bool)$cfg['include_all_day'];
        $events = self::parseIcs($res['body'], $windowStart, $windowEnd, $targetTz, $accent, $includeAllDay, (string)($source['name'] ?? 'Calendar'));

        return [
            'ok' => true,
            'events' => $events,
            'error' => $res['error'],
            'fetched_at' => $res['fetched_at'],
        ];
    }

    /**
     * Fetch events from a CalDAV calendar collection using RFC 4791 REPORT calendar-query (Basic Auth, no OAuth).
     * Works with Apple iCloud (app-specific password), Nextcloud, Fastmail, Radicale, Baïkal, Synology.
     *
     * @return array{ok:bool, events:array, error:?string, fetched_at:int}
     */
    public static function fetchCalDavEvents(
        array $caldavConfig,
        DateTimeImmutable $windowStart,
        DateTimeImmutable $windowEnd,
        string $targetTz
    ): array {
        $url = trim((string)($caldavConfig['url'] ?? ''));
        $user = trim((string)($caldavConfig['username'] ?? ''));
        $pass = (string)($caldavConfig['password'] ?? '');
        $accent = (string)($caldavConfig['color'] ?? 'emerald');
        $label = (string)($caldavConfig['label'] ?? 'CalDAV');
        $includeAllDay = !isset($caldavConfig['include_all_day']) || (bool)$caldavConfig['include_all_day'];

        if ($url === '') {
            return ['ok' => false, 'events' => [], 'error' => 'No CalDAV URL configured', 'fetched_at' => time()];
        }

        // Query slightly wider UTC window (+/- 1 day) so timezone boundary events are included
        $startUtc = $windowStart->modify('-1 day')->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
        $endUtc = $windowEnd->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');

        $xmlBody = <<<XML
<?xml version="1.0" encoding="utf-8" ?>
<C:calendar-query xmlns:D="DAV:" xmlns:C="urn:ietf:params:xml:ns:caldav">
  <D:prop>
    <D:getetag/>
    <C:calendar-data/>
  </D:prop>
  <C:filter>
    <C:comp-filter name="VCALENDAR">
      <C:comp-filter name="VEVENT">
        <C:time-range start="{$startUtc}" end="{$endUtc}"/>
      </C:comp-filter>
    </C:comp-filter>
  </C:filter>
</C:calendar-query>
XML;

        $res = HttpClient::request(
            'REPORT',
            $url,
            [
                'Depth: 1',
                'Content-Type: application/xml; charset=utf-8',
                'Accept: application/xml, text/xml',
            ],
            $xmlBody,
            $user !== '' ? $user : null,
            $user !== '' ? $pass : null,
            12
        );

        if (!$res['ok']) {
            return ['ok' => false, 'events' => [], 'error' => 'CalDAV: ' . ($res['error'] ?? 'request failed'), 'fetched_at' => time()];
        }

        $icsBlocks = self::extractCalendarDataBlocks($res['body']);
        $events = [];
        foreach ($icsBlocks as $ics) {
            foreach (self::parseIcs($ics, $windowStart, $windowEnd, $targetTz, $accent, $includeAllDay, $label) as $ev) {
                $events[] = $ev;
            }
        }

        return ['ok' => true, 'events' => $events, 'error' => null, 'fetched_at' => time()];
    }

    /**
     * Extract all <calendar-data> ICS payloads from a CalDAV multistatus XML response.
     *
     * @return array<int, string>
     */
    public static function extractCalendarDataBlocks(string $xml): array
    {
        $prev = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $loaded = @$dom->loadXML($xml, LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$loaded) {
            return str_contains($xml, 'BEGIN:VCALENDAR') ? [$xml] : [];
        }

        $blocks = [];
        $xpath = new \DOMXPath($dom);
        $nodes = $xpath->query('//*[local-name()="calendar-data"]');
        if ($nodes) {
            foreach ($nodes as $n) {
                $txt = trim((string)$n->textContent);
                if ($txt !== '' && str_contains($txt, 'BEGIN:VCALENDAR')) {
                    $blocks[] = $txt;
                }
            }
        }
        return $blocks;
    }

    /**
     * Parse raw RFC 5545 ICS text and expand basic RRULEs into the target window.
     */
    public static function parseIcs(
        string $icsText,
        DateTimeImmutable $windowStart,
        DateTimeImmutable $windowEnd,
        string $targetTz,
        string $accent = 'cyan',
        bool $includeAllDay = true,
        string $sourceName = 'Calendar'
    ): array {
        $tz = new DateTimeZone(Helpers::safeTimezone($targetTz));

        // Normalize line endings and unfold RFC 5545 folded lines
        $normalized = str_replace(["\r\n", "\r"], "\n", $icsText);
        $unfolded = preg_replace("/\n[ \t]/", '', $normalized) ?? $normalized;
        $lines = explode("\n", $unfolded);

        $inEvent = false;
        $raw = [];
        $events = [];

        foreach ($lines as $line) {
            $trim = trim($line);
            if ($trim === 'BEGIN:VEVENT') {
                $inEvent = true;
                $raw = ['exdates' => []];
                continue;
            }
            if ($trim === 'END:VEVENT') {
                if ($inEvent) {
                    $expanded = self::expandEvent($raw, $windowStart, $windowEnd, $tz, $accent, $includeAllDay, $sourceName);
                    foreach ($expanded as $ev) {
                        $events[] = $ev;
                    }
                }
                $inEvent = false;
                continue;
            }
            if (!$inEvent || $trim === '' || !str_contains($line, ':')) {
                continue;
            }

            [$propPart, $value] = explode(':', $line, 2);
            $segments = explode(';', $propPart);
            $propName = strtoupper(trim($segments[0]));
            $params = [];
            for ($i = 1, $n = count($segments); $i < $n; $i++) {
                if (str_contains($segments[$i], '=')) {
                    [$pk, $pv] = explode('=', $segments[$i], 2);
                    $params[strtoupper(trim($pk))] = trim($pv, "\" \t");
                }
            }

            switch ($propName) {
                case 'SUMMARY':
                    $raw['summary'] = self::unescapeIcs($value);
                    break;
                case 'LOCATION':
                    $raw['location'] = self::unescapeIcs($value);
                    break;
                case 'STATUS':
                    $raw['status'] = strtoupper(trim($value));
                    break;
                case 'DTSTART':
                    $raw['dtstart'] = ['value' => trim($value), 'params' => $params];
                    break;
                case 'DTEND':
                    $raw['dtend'] = ['value' => trim($value), 'params' => $params];
                    break;
                case 'RRULE':
                    $raw['rrule'] = trim($value);
                    break;
                case 'EXDATE':
                    foreach (explode(',', trim($value)) as $exv) {
                        $parsedEx = self::parseIcsDate(trim($exv), $params, $tz);
                        if ($parsedEx) {
                            $raw['exdates'][] = $parsedEx['dt']->format('Y-m-d');
                        }
                    }
                    break;
            }
        }

        return $events;
    }

    private static function expandEvent(
        array $raw,
        DateTimeImmutable $windowStart,
        DateTimeImmutable $windowEnd,
        DateTimeZone $tz,
        string $accent,
        bool $includeAllDay,
        string $sourceName
    ): array {
        if (empty($raw['dtstart']) || ($raw['status'] ?? '') === 'CANCELLED') {
            return [];
        }

        $startParsed = self::parseIcsDate($raw['dtstart']['value'], $raw['dtstart']['params'], $tz);
        if (!$startParsed) {
            return [];
        }

        $allDay = $startParsed['all_day'];
        if ($allDay && !$includeAllDay) {
            return [];
        }

        $startDt = $startParsed['dt'];
        $endDt = null;
        if (!empty($raw['dtend'])) {
            $endParsed = self::parseIcsDate($raw['dtend']['value'], $raw['dtend']['params'], $tz);
            if ($endParsed) {
                $endDt = $endParsed['dt'];
            }
        }

        $durationSec = 0;
        if ($endDt !== null && $endDt > $startDt) {
            $durationSec = $endDt->getTimestamp() - $startDt->getTimestamp();
        }

        $title = trim((string)($raw['summary'] ?? 'Untitled Event'));
        $location = trim((string)($raw['location'] ?? ''));
        $exdates = $raw['exdates'] ?? [];

        $occurrences = [];
        if (empty($raw['rrule'])) {
            $occurrences[] = $startDt;
        } else {
            $occurrences = self::expandRrule($startDt, (string)$raw['rrule'], $windowStart, $windowEnd, $tz);
        }

        $results = [];
        $winStartStr = $windowStart->format('Y-m-d');
        $winEndStr = $windowEnd->format('Y-m-d');

        foreach ($occurrences as $occStart) {
            $dateStr = $occStart->format('Y-m-d');
            if (in_array($dateStr, $exdates, true)) {
                continue;
            }

            // Multi-day all-day events span across days (RFC 5545 DTEND is exclusive for DATE)
            $spanDays = 1;
            if ($allDay && $durationSec >= 86400) {
                $spanDays = min(7, max(1, (int)round($durationSec / 86400)));
            }

            for ($d = 0; $d < $spanDays; $d++) {
                $curDay = $d === 0 ? $occStart : $occStart->modify("+{$d} days");
                $curDateStr = $curDay->format('Y-m-d');
                if ($curDateStr < $winStartStr || $curDateStr > $winEndStr) {
                    continue;
                }

                $endLabel = '';
                if (!$allDay && $durationSec > 0) {
                    $occEnd = $occStart->modify("+{$durationSec} seconds");
                    $endLabel = $occEnd->format('H:i');
                }

                $results[] = [
                    'date' => $curDateStr,
                    'start_time' => $allDay ? 'ALL DAY' : $occStart->format('H:i'),
                    'end_time' => $endLabel,
                    'sort_time' => $allDay ? '00:00' : $occStart->format('H:i'),
                    'all_day' => $allDay,
                    'title' => $title,
                    'location' => $location,
                    'accent' => $accent,
                    'source' => $sourceName,
                ];
            }
        }

        return $results;
    }

    private static function expandRrule(
        DateTimeImmutable $start,
        string $rruleStr,
        DateTimeImmutable $windowStart,
        DateTimeImmutable $windowEnd,
        DateTimeZone $tz
    ): array {
        $parts = [];
        foreach (explode(';', $rruleStr) as $seg) {
            if (str_contains($seg, '=')) {
                [$k, $v] = explode('=', $seg, 2);
                $parts[strtoupper(trim($k))] = strtoupper(trim($v));
            }
        }

        $freq = $parts['FREQ'] ?? '';
        if (!in_array($freq, ['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'], true)) {
            return [$start];
        }

        $intervalRaw = $parts['INTERVAL'] ?? '1';
        $interval = ctype_digit($intervalRaw) ? max(1, min(1000, (int)$intervalRaw)) : 1;
        $hasCount = isset($parts['COUNT']) && ctype_digit($parts['COUNT']);
        $countLimit = $hasCount ? max(1, min(100000, (int)$parts['COUNT'])) : null;
        $until = null;
        if (!empty($parts['UNTIL'])) {
            $u = self::parseIcsDate($parts['UNTIL'], [], $tz);
            if ($u) {
                $until = $u['dt'];
            }
        }

        $byDayMap = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7];
        $byDays = [];
        if (!empty($parts['BYDAY'])) {
            foreach (explode(',', $parts['BYDAY']) as $bd) {
                $code = substr($bd, -2);
                if (isset($byDayMap[$code])) {
                    $byDays[] = $byDayMap[$code];
                }
            }
            $byDays = array_values(array_unique($byDays));
            sort($byDays);
        }

        $results = [];
        $emitted = 0;
        $cursor = $start;
        $monthStep = 0;
        $startYear = (int)$start->format('Y');
        $startMonth = (int)$start->format('n');
        $startDay = (int)$start->format('j');
        $maxStop = $windowEnd->modify('+1 day');

        // Helper for non-drifting monthly advance (preserves 29th-31st anchor)
        $addMonthsAnchored = static function (int $stepIdx) use ($start, $startYear, $startMonth, $startDay, $interval): DateTimeImmutable {
            $totalMonths = ($startYear * 12 + ($startMonth - 1)) + ($stepIdx * $interval);
            $y = intdiv($totalMonths, 12);
            $m = ($totalMonths % 12) + 1;
            $daysInMonth = (int)(new DateTimeImmutable(sprintf('%04d-%02d-01', $y, $m), $start->getTimezone()))->format('t');
            return $start->setDate($y, $m, min($startDay, $daysInMonth));
        };

        // Fast-forward old recurring events near windowStart to stay O(1)
        if ($cursor < $windowStart) {
            if ($freq === 'YEARLY') {
                $yearsDiff = max(0, (int)$windowStart->format('Y') - $startYear - 1);
                $steps = intdiv($yearsDiff, $interval);
                if ($steps > 0) {
                    if ($countLimit !== null && $steps >= $countLimit) {
                        return [];
                    }
                    $cursor = $cursor->modify('+' . ($steps * $interval) . ' years');
                    if ($countLimit !== null) {
                        $emitted += $steps;
                    }
                }
            } elseif ($freq === 'MONTHLY') {
                $monthsDiff = max(0, (((int)$windowStart->format('Y') - $startYear) * 12) + ((int)$windowStart->format('n') - $startMonth) - 1);
                $steps = intdiv($monthsDiff, $interval);
                if ($steps > 0) {
                    if ($countLimit !== null && $steps >= $countLimit) {
                        return [];
                    }
                    $monthStep = $steps;
                    $cursor = $addMonthsAnchored($monthStep);
                    if ($countLimit !== null) {
                        $emitted += $steps;
                    }
                }
            } elseif ($freq === 'WEEKLY' && (count($byDays) === 0 || $countLimit === null)) {
                $daysDiff = max(0, (int)$cursor->diff($windowStart)->format('%r%a') - 14);
                $weeks = intdiv($daysDiff, 7 * $interval);
                if ($weeks > 0) {
                    if ($countLimit !== null && $weeks >= $countLimit) {
                        return [];
                    }
                    $cursor = $cursor->modify('+' . ($weeks * 7 * $interval) . ' days');
                    if ($countLimit !== null) {
                        $emitted += $weeks;
                    }
                }
            } elseif ($freq === 'DAILY') {
                $daysDiff = max(0, (int)$cursor->diff($windowStart)->format('%r%a') - 2);
                $steps = intdiv($daysDiff, $interval);
                if ($steps > 0) {
                    if ($countLimit !== null && $steps >= $countLimit) {
                        return [];
                    }
                    $cursor = $cursor->modify('+' . ($steps * $interval) . ' days');
                    if ($countLimit !== null) {
                        $emitted += $steps;
                    }
                }
            }
        }

        $guard = 0;
        while ($guard < 400 && $cursor <= $maxStop) {
            $guard++;
            if ($until !== null && $cursor > $until) {
                break;
            }
            if ($countLimit !== null && $emitted >= $countLimit) {
                break;
            }

            if ($freq === 'WEEKLY' && count($byDays) > 0) {
                $weekMon = $cursor->modify('monday this week')->setTime(
                    (int)$cursor->format('H'),
                    (int)$cursor->format('i'),
                    (int)$cursor->format('s')
                );
                foreach ($byDays as $isoDow) {
                    $cand = $weekMon->modify('+' . ($isoDow - 1) . ' days');
                    if ($cand < $start) {
                        continue;
                    }
                    if ($until !== null && $cand > $until) {
                        break 2;
                    }
                    if ($cand > $maxStop) {
                        continue;
                    }
                    $emitted++;
                    if ($cand >= $windowStart->modify('-1 day')) {
                        $results[] = $cand;
                    }
                    if ($countLimit !== null && $emitted >= $countLimit) {
                        break 2;
                    }
                }
                $cursor = $cursor->modify('+' . $interval . ' weeks');
                continue;
            }

            $emitted++;
            if ($cursor >= $windowStart->modify('-1 day')) {
                $results[] = $cursor;
            }

            if ($freq === 'MONTHLY') {
                $monthStep++;
                $cursor = $addMonthsAnchored($monthStep);
            } else {
                $cursor = match ($freq) {
                    'DAILY' => $cursor->add(new DateInterval('P' . $interval . 'D')),
                    'WEEKLY' => $cursor->add(new DateInterval('P' . $interval . 'W')),
                    'YEARLY' => $cursor->add(new DateInterval('P' . $interval . 'Y')),
                };
            }
        }

        return $results;
    }

    private static function parseIcsDate(string $val, array $params, DateTimeZone $targetTz): ?array
    {
        $val = trim($val);
        if ($val === '') {
            return null;
        }

        // All-day date: YYYYMMDD
        if (($params['VALUE'] ?? '') === 'DATE' || preg_match('/^\d{8}$/', $val)) {
            $dt = DateTimeImmutable::createFromFormat('!Ymd', substr($val, 0, 8), $targetTz);
            return $dt ? ['dt' => $dt, 'all_day' => true] : null;
        }

        // UTC datetime: YYYYMMDDTHHMMSSZ
        if (str_ends_with($val, 'Z')) {
            $dt = DateTimeImmutable::createFromFormat('!Ymd\THis\Z', $val, new DateTimeZone('UTC'));
            return $dt ? ['dt' => $dt->setTimezone($targetTz), 'all_day' => false] : null;
        }

        // Local or TZID datetime: YYYYMMDDTHHMMSS
        $srcTz = $targetTz;
        if (!empty($params['TZID'])) {
            $tzId = self::resolveWindowsOrIanaTz($params['TZID']);
            if (in_array($tzId, DateTimeZone::listIdentifiers(), true)) {
                $srcTz = new DateTimeZone($tzId);
            }
        }
        $dt = DateTimeImmutable::createFromFormat('!Ymd\THis', substr($val, 0, 15), $srcTz);
        return $dt ? ['dt' => $dt->setTimezone($targetTz), 'all_day' => false] : null;
    }

    private static function resolveWindowsOrIanaTz(string $tz): string
    {
        $map = [
            'Eastern Standard Time' => 'America/New_York',
            'Central Standard Time' => 'America/Chicago',
            'Mountain Standard Time' => 'America/Denver',
            'Pacific Standard Time' => 'America/Los_Angeles',
            'GMT Standard Time' => 'Europe/London',
            'W. Europe Standard Time' => 'Europe/Berlin',
            'Central Europe Standard Time' => 'Europe/Budapest',
            'Tokyo Standard Time' => 'Asia/Tokyo',
            'AUS Eastern Standard Time' => 'Australia/Sydney',
        ];
        return $map[$tz] ?? $tz;
    }

    private static function unescapeIcs(string $str): string
    {
        $clean = function_exists('mb_scrub')
            ? mb_scrub($str, 'UTF-8')
            : (string)@iconv('UTF-8', 'UTF-8//IGNORE', $str);
        return str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], $clean);
    }
}
