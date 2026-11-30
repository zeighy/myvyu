<?php
declare(strict_types=1);

namespace MyVyu\Services;

use MyVyu\Database;
use MyVyu\Helpers;

final class WeatherService
{
    /**
     * Search cities using Open-Meteo Geocoding API (for Admin UI).
     */
    public static function geocode(string $query): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return [];
        }
        $url = 'https://geocoding-api.open-meteo.com/v1/search?name=' . rawurlencode($query) . '&count=8&language=en&format=json';
        $res = HttpClient::getCached($url, 3600);
        if (!$res['ok']) {
            return [];
        }
        $json = json_decode($res['body'], true);
        if (!is_array($json) || empty($json['results']) || !is_array($json['results'])) {
            return [];
        }
        $out = [];
        foreach ($json['results'] as $r) {
            $regionParts = array_filter([
                $r['admin1'] ?? '',
                $r['country_code'] ?? '',
            ]);
            $out[] = [
                'name' => (string)($r['name'] ?? ''),
                'region' => implode(', ', $regionParts),
                'latitude' => round((float)($r['latitude'] ?? 0), 4),
                'longitude' => round((float)($r['longitude'] ?? 0), 4),
                'elevation_ft' => (int)round(((float)($r['elevation'] ?? 0)) * 3.28084),
                'timezone' => (string)($r['timezone'] ?? 'UTC'),
            ];
        }
        return $out;
    }

    /**
     * Fetch complete live weather + air quality payload for a weather source.
     */
    public static function fetch(array $source, ?string $overrideUnits = null, bool $forceRefresh = false): array
    {
        $cfg = $source['config'] ?? [];
        $lat = (float)($cfg['latitude'] ?? 40.7128);
        $lon = (float)($cfg['longitude'] ?? -74.0060);
        $city = (string)($cfg['city'] ?? $source['name'] ?? 'Local');
        $region = (string)($cfg['region'] ?? '');
        $tz = Helpers::safeTimezone((string)($cfg['timezone'] ?? 'America/New_York'));
        $units = strtoupper((string)($overrideUnits ?: ($cfg['units'] ?? 'F'))) === 'C' ? 'C' : 'F';
        $elevFt = (int)($cfg['elevation_ft'] ?? 0);
        $climateTag = (string)($cfg['climate_tag'] ?? 'LOCAL STATION');

        $ttl = max(120, (int)Database::getSetting('weather_cache_ttl', '600'));

        // Always fetch in Fahrenheit + mph + inch internally, then convert cleanly if C requested
        // (Actually fetching in requested units or storing both F and C makes °F/°C toggle instant!)
        $forecastUrl = sprintf(
            'https://api.open-meteo.com/v1/forecast?latitude=%s&longitude=%s&timezone=%s'
            . '&temperature_unit=fahrenheit&wind_speed_unit=mph&precipitation_unit=inch'
            . '&current=temperature_2m,relative_humidity_2m,apparent_temperature,is_day,precipitation,weather_code,surface_pressure,wind_speed_10m,wind_direction_10m,wind_gusts_10m,cloud_cover'
            . '&hourly=temperature_2m,relative_humidity_2m,dew_point_2m,apparent_temperature,precipitation_probability,precipitation,weather_code,visibility,wind_speed_10m,wind_direction_10m,uv_index'
            . '&daily=weather_code,temperature_2m_max,temperature_2m_min,sunrise,sunset,uv_index_max,precipitation_sum,precipitation_probability_max,wind_speed_10m_max,wind_direction_10m_dominant'
            . '&forecast_days=7',
            rawurlencode((string)$lat),
            rawurlencode((string)$lon),
            rawurlencode($tz)
        );

        $aqiUrl = sprintf(
            'https://air-quality-api.open-meteo.com/v1/air-quality?latitude=%s&longitude=%s&timezone=%s&current=us_aqi,pm2_5',
            rawurlencode((string)$lat),
            rawurlencode((string)$lon),
            rawurlencode($tz)
        );

        $wxRes = HttpClient::getCached($forecastUrl, $ttl, $forceRefresh);
        $aqiRes = HttpClient::getCached($aqiUrl, $ttl * 2, $forceRefresh);

        if (!$wxRes['ok']) {
            return self::fallbackPayload($source, $city, $region, $lat, $lon, $elevFt, $tz, $units, $climateTag, $wxRes['error']);
        }

        $wx = json_decode($wxRes['body'], true);
        if (!is_array($wx) || empty($wx['current'])) {
            return self::fallbackPayload($source, $city, $region, $lat, $lon, $elevFt, $tz, $units, $climateTag, 'Unexpected weather response');
        }

        $aqiData = $aqiRes['ok'] ? (json_decode($aqiRes['body'], true) ?: []) : [];
        $usAqi = isset($aqiData['current']['us_aqi']) ? (int)round((float)$aqiData['current']['us_aqi']) : null;
        $pm25 = isset($aqiData['current']['pm2_5']) ? round((float)$aqiData['current']['pm2_5'], 1) : null;

        $cur = $wx['current'];
        $hourlyRaw = $wx['hourly'] ?? [];
        $dailyRaw = $wx['daily'] ?? [];

        $curCode = (int)($cur['weather_code'] ?? 0);
        $isDay = ((int)($cur['is_day'] ?? 1)) === 1;
        $wmo = self::mapWmo($curCode, $isDay);

        $tempF = round((float)($cur['temperature_2m'] ?? 0));
        $feelsF = round((float)($cur['apparent_temperature'] ?? $tempF));
        $humidity = (int)round((float)($cur['relative_humidity_2m'] ?? 50));
        $windMph = (int)round((float)($cur['wind_speed_10m'] ?? 0));
        $windDeg = (int)round((float)($cur['wind_direction_10m'] ?? 0));
        $windDir = self::degToCompass($windDeg);
        $pressureHpa = (float)($cur['surface_pressure'] ?? 1013.25);
        $pressureIn = round($pressureHpa * 0.02953, 2);

        // Find current hour index in hourly array
        $nowTimeStr = (string)($cur['time'] ?? '');
        $hourTimes = $hourlyRaw['time'] ?? [];
        $startIdx = 0;
        if ($nowTimeStr !== '' && count($hourTimes) > 0) {
            $nowPrefix = substr($nowTimeStr, 0, 13);
            foreach ($hourTimes as $idx => $ht) {
                if (str_starts_with((string)$ht, $nowPrefix)) {
                    $startIdx = $idx;
                    break;
                }
            }
        }

        $curDewF = isset($hourlyRaw['dew_point_2m'][$startIdx]) ? round((float)$hourlyRaw['dew_point_2m'][$startIdx]) : ($tempF - 12);
        $curVisM = isset($hourlyRaw['visibility'][$startIdx]) ? (float)$hourlyRaw['visibility'][$startIdx] : 16093.0;
        $curVisMi = round(min(25.0, $curVisM / 1609.344), 1);
        $curUv = isset($hourlyRaw['uv_index'][$startIdx]) ? round((float)$hourlyRaw['uv_index'][$startIdx], 1) : 0.0;
        $curPrecipProb = isset($hourlyRaw['precipitation_probability'][$startIdx]) ? (int)$hourlyRaw['precipitation_probability'][$startIdx] : 0;
        $curPrecipIn = round((float)($cur['precipitation'] ?? 0.0), 2);

        // Next 12 hours
        $hourly = [];
        for ($i = 0; $i < 12; $i++) {
            $idx = $startIdx + $i;
            if (!isset($hourTimes[$idx])) {
                break;
            }
            $hTime = (string)$hourTimes[$idx];
            $hh = (int)substr($hTime, 11, 2);
            $hCode = (int)($hourlyRaw['weather_code'][$idx] ?? $curCode);
            $hWmo = self::mapWmo($hCode, $hh >= 6 && $hh < 20);
            $hTempF = round((float)($hourlyRaw['temperature_2m'][$idx] ?? $tempF));
            $hFeelsF = round((float)($hourlyRaw['apparent_temperature'][$idx] ?? $hTempF));
            $hPrecipProb = (int)($hourlyRaw['precipitation_probability'][$idx] ?? 0);
            $hPrecipIn = round((float)($hourlyRaw['precipitation'][$idx] ?? 0), 2);
            $hWindMph = (int)round((float)($hourlyRaw['wind_speed_10m'][$idx] ?? $windMph));
            $hWindDeg = (int)round((float)($hourlyRaw['wind_direction_10m'][$idx] ?? $windDeg));

            $hourly[] = [
                'time_iso' => $hTime,
                'label' => $i === 0 ? 'NOW' : sprintf('%02d:00', $hh),
                'temp_f' => (int)$hTempF,
                'temp_c' => self::fToC($hTempF),
                'feels_f' => (int)$hFeelsF,
                'feels_c' => self::fToC($hFeelsF),
                'precip_prob' => $hPrecipProb,
                'precip_in' => $hPrecipIn,
                'wind_mph' => $hWindMph,
                'wind_kmh' => (int)round($hWindMph * 1.60934),
                'wind_deg' => $hWindDeg,
                'wind_dir' => self::degToCompass($hWindDeg),
                'uv' => round((float)($hourlyRaw['uv_index'][$idx] ?? 0), 1),
                'humidity' => (int)round((float)($hourlyRaw['relative_humidity_2m'][$idx] ?? $humidity)),
                'icon' => $hWmo['icon'],
                'mood' => $hWmo['mood'],
                'cond' => $hWmo['label'],
            ];
        }

        // 7-day forecast
        $daily = [];
        $dayDates = $dailyRaw['time'] ?? [];
        $rainDays = 0;
        $tzObj = new \DateTimeZone($tz);
        $weekMinF = 999;
        $weekMaxF = -999;

        foreach ($dayDates as $dIdx => $dateStr) {
            $dt = \DateTimeImmutable::createFromFormat('Y-m-d', (string)$dateStr, $tzObj);
            $hiF = (int)round((float)($dailyRaw['temperature_2m_max'][$dIdx] ?? $tempF));
            $loF = (int)round((float)($dailyRaw['temperature_2m_min'][$dIdx] ?? ($tempF - 10)));
            $weekMinF = min($weekMinF, $loF);
            $weekMaxF = max($weekMaxF, $hiF);

            $dCode = (int)($dailyRaw['weather_code'][$dIdx] ?? 0);
            $dWmo = self::mapWmo($dCode, true);
            $dProb = (int)($dailyRaw['precipitation_probability_max'][$dIdx] ?? 0);
            $dSum = round((float)($dailyRaw['precipitation_sum'][$dIdx] ?? 0), 2);
            if ($dProb >= 40 || $dSum >= 0.05) {
                $rainDays++;
            }

            $sunriseIso = (string)($dailyRaw['sunrise'][$dIdx] ?? '');
            $sunsetIso = (string)($dailyRaw['sunset'][$dIdx] ?? '');
            $dWindMph = (int)round((float)($dailyRaw['wind_speed_10m_max'][$dIdx] ?? $windMph));
            $dWindDeg = (int)round((float)($dailyRaw['wind_direction_10m_dominant'][$dIdx] ?? $windDeg));

            $sunriseStr = strlen($sunriseIso) >= 16 ? substr($sunriseIso, 11, 5) : '07:00';
            $sunsetStr = strlen($sunsetIso) >= 16 ? substr($sunsetIso, 11, 5) : '17:00';
            $dWindKmh = (int)round($dWindMph * 1.60934);
            $dWindDir = self::degToCompass($dWindDeg);
            $dMm = round($dSum * 25.4, 1);
            $dUv = round((float)($dailyRaw['uv_index_max'][$dIdx] ?? 0), 1);

            $precipNote = $dProb >= 55
                ? sprintf('%d%% chance of precipitation', $dProb)
                : ($dProb >= 25 ? sprintf('Slight %d%% chance of showers', $dProb) : 'Mostly dry conditions expected');
            $windNote = $units === 'C'
                ? sprintf('winds up to %d km/h %s', $dWindKmh, $dWindDir)
                : sprintf('winds up to %d mph %s', $dWindMph, $dWindDir);

            $daily[] = [
                'date' => (string)$dateStr,
                'dow' => $dIdx === 0 ? 'TODAY' : strtoupper($dt ? $dt->format('D') : 'DAY'),
                'full_day' => $dIdx === 0 ? 'TODAY' : strtoupper($dt ? $dt->format('l · M d') : 'DAY'),
                'day_num' => $dt ? $dt->format('d') : '',
                'hi_f' => $hiF,
                'lo_f' => $loF,
                'hi_c' => self::fToC($hiF),
                'lo_c' => self::fToC($loF),
                'precip_prob' => $dProb,
                'precip_in' => $dSum,
                'precip_mm' => $dMm,
                'uv_max' => $dUv,
                'wind_mph' => $dWindMph,
                'wind_kmh' => $dWindKmh,
                'wind_deg' => $dWindDeg,
                'wind_dir' => $dWindDir,
                'sunrise' => $sunriseStr,
                'sunset' => $sunsetStr,
                'icon' => $dWmo['icon'],
                'mood' => $dWmo['mood'],
                'cond' => $dWmo['label'],
                'summary' => sprintf('%s — %s, %s.', $dWmo['label'], $precipNote, $windNote),
            ];
        }

        // Solar progress for today
        $todaySunrise = $daily[0]['sunrise'] ?? '07:00';
        $todaySunset = $daily[0]['sunset'] ?? '17:00';
        $solar = self::computeSolarArc($todaySunrise, $todaySunset, $tz);

        // Coordinates label
        $latDir = $lat >= 0 ? 'N' : 'S';
        $lonDir = $lon >= 0 ? 'E' : 'W';
        $coordsLabel = sprintf(
            '%.2f° %s · %.2f° %s%s · %s',
            abs($lat),
            $latDir,
            abs($lon),
            $lonDir,
            $elevFt > 0 ? (' · ELEV ' . $elevFt . ' FT') : '',
            strtoupper($climateTag)
        );

        // Synthesize editorial brief lines from live telemetry
        $brief = self::synthesizeBrief($city, $tempF, $daily, $hourly, $windMph, $windDir, $usAqi, $units);

        return [
            'ok' => true,
            'stale' => $wxRes['stale'],
            'fetched_at' => $wxRes['fetched_at'],
            'source_id' => (int)($source['id'] ?? 0),
            'city' => $city,
            'region' => $region,
            'timezone' => $tz,
            'units' => $units,
            'coords_label' => $coordsLabel,
            'current' => [
                'temp_f' => (int)$tempF,
                'temp_c' => self::fToC($tempF),
                'feels_f' => (int)$feelsF,
                'feels_c' => self::fToC($feelsF),
                'hi_f' => $daily[0]['hi_f'] ?? (int)$tempF,
                'lo_f' => $daily[0]['lo_f'] ?? (int)$tempF,
                'hi_c' => $daily[0]['hi_c'] ?? self::fToC($tempF),
                'lo_c' => $daily[0]['lo_c'] ?? self::fToC($tempF),
                'cond' => $wmo['label'],
                'icon' => $wmo['icon'],
                'mood' => $wmo['mood'],
                'humidity' => $humidity,
                'dew_f' => (int)$curDewF,
                'dew_c' => self::fToC($curDewF),
                'precip_prob' => $curPrecipProb,
                'precip_in' => $curPrecipIn,
                'precip_mm' => round($curPrecipIn * 25.4, 1),
                'pressure_in' => $pressureIn,
                'pressure_hpa' => (int)round($pressureHpa),
                'pressure_desc' => $pressureHpa >= 1020 ? 'High ridge' : ($pressureHpa <= 1005 ? 'Low trough' : 'Steady pressure'),
                'uv' => $curUv,
                'uv_max' => $daily[0]['uv_max'] ?? $curUv,
                'uv_level' => self::uvLabel($curUv),
                'vis_mi' => $curVisMi,
                'vis_km' => round($curVisMi * 1.60934, 1),
                'wind_mph' => $windMph,
                'wind_kmh' => (int)round($windMph * 1.60934),
                'wind_deg' => $windDeg,
                'wind_dir' => $windDir,
                'aqi' => $usAqi,
                'aqi_label' => self::aqiLabel($usAqi),
                'pm25' => $pm25,
                'cloud_cover' => (int)round((float)($cur['cloud_cover'] ?? 0)),
            ],
            'solar' => $solar,
            'hourly' => $hourly,
            'daily' => $daily,
            'week_min_f' => $weekMinF === 999 ? (int)$tempF - 10 : $weekMinF,
            'week_max_f' => $weekMaxF === -999 ? (int)$tempF + 10 : $weekMaxF,
            'rain_days' => $rainDays,
            'brief' => $brief,
        ];
    }

    private static function computeSolarArc(string $sunrise, string $sunset, string $tz): array
    {
        $tzObj = new \DateTimeZone($tz);
        $now = new \DateTimeImmutable('now', $tzObj);
        [$srH, $srM] = array_map('intval', explode(':', $sunrise . ':0'));
        [$ssH, $ssM] = array_map('intval', explode(':', $sunset . ':0'));

        $srMin = $srH * 60 + $srM;
        $ssMin = $ssH * 60 + $ssM;
        $nowMin = ((int)$now->format('G')) * 60 + ((int)$now->format('i'));

        $durMin = max(60, $ssMin - $srMin);
        $progress = max(0.0, min(1.0, ($nowMin - $srMin) / $durMin));

        $h = intdiv($durMin, 60);
        $m = $durMin % 60;

        return [
            'sunrise' => $sunrise,
            'sunset' => $sunset,
            'duration_label' => sprintf('%dH %02dM', $h, $m),
            'progress' => round($progress, 3),
            'is_daylight' => $nowMin >= $srMin && $nowMin <= $ssMin,
        ];
    }

    private static function synthesizeBrief(
        string $city,
        float $tempF,
        array $daily,
        array $hourly,
        int $windMph,
        string $windDir,
        ?int $aqi,
        string $units
    ): array {
        $today = $daily[0] ?? null;
        $hi = $today ? ($units === 'C' ? $today['hi_c'] : $today['hi_f']) : (int)round($tempF);
        $lo = $today ? ($units === 'C' ? $today['lo_c'] : $today['lo_f']) : (int)round($tempF - 8);
        $u = '°' . $units;

        // Find wettest upcoming day
        $wetDay = null;
        foreach ($daily as $d) {
            if ($d['precip_prob'] >= 45) {
                $wetDay = $d;
                break;
            }
        }

        // Headline
        if ($wetDay && $wetDay['dow'] === 'TODAY') {
            $headline = "WET CONDITIONS\nACROSS " . strtoupper($city);
        } elseif ($wetDay) {
            $headline = "CALM START\n" . $wetDay['dow'] . " SHOWERS";
        } else {
            $headline = "STEADY SKIES\nCLEAR HORIZON";
        }

        // Next 12h rain window
        $rainHour = null;
        foreach ($hourly as $h) {
            if ($h['precip_prob'] >= 45) {
                $rainHour = $h;
                break;
            }
        }

        $line1 = sprintf(
            '<strong>%s today:</strong> %s with a peak near <strong>%d%s</strong> and overnight low around <strong>%d%s</strong>.',
            Helpers::e($city),
            Helpers::e(strtolower($today['cond'] ?? 'clear conditions')),
            $hi,
            Helpers::e($u),
            $lo,
            Helpers::e($u)
        );

        if ($rainHour) {
            $line2 = sprintf(
                '<strong>Precipitation watch:</strong> Rain probability rises to <strong>%d%%</strong> around <strong>%s</strong> (%s).',
                $rainHour['precip_prob'],
                $rainHour['label'],
                strtolower($rainHour['cond'])
            );
        } elseif ($wetDay) {
            $line2 = sprintf(
                '<strong>7-day outlook:</strong> Mostly dry through the short term; next notable rain risk arrives <strong>%s (%d%%)</strong>.',
                $wetDay['dow'],
                $wetDay['precip_prob']
            );
        } else {
            $line2 = '<strong>7-day outlook:</strong> Dry ridge holds steady across the upcoming week with minimal precipitation risk.';
        }

        $aqiPart = $aqi !== null ? sprintf(' Air quality reads <strong>%d AQI (%s)</strong>.', $aqi, self::aqiLabel($aqi)) : '';
        $windVal = $units === 'C' ? (int)round($windMph * 1.60934) . ' km/h' : $windMph . ' mph';
        $line3 = sprintf(
            '<strong>Atmosphere:</strong> Surface winds <strong>%s at %s</strong>.%s',
            $windDir,
            $windVal,
            $aqiPart
        );

        return [
            'headline' => $headline,
            'peak_f' => $today['hi_f'] ?? (int)round($tempF),
            'peak_c' => $today['hi_c'] ?? self::fToC($tempF),
            'lines' => [$line1, $line2, $line3],
        ];
    }

    private static function fallbackPayload(
        array $source,
        string $city,
        string $region,
        float $lat,
        float $lon,
        int $elevFt,
        string $tz,
        string $units,
        string $climateTag,
        ?string $error
    ): array {
        return [
            'ok' => false,
            'stale' => true,
            'error' => $error ?: 'Weather feed unavailable',
            'fetched_at' => time(),
            'source_id' => (int)($source['id'] ?? 0),
            'city' => $city,
            'region' => $region,
            'timezone' => $tz,
            'units' => $units,
            'coords_label' => sprintf('%.2f° · %.2f° · %s', $lat, $lon, strtoupper($climateTag)),
            'current' => [
                'temp_f' => 0, 'temp_c' => 0, 'feels_f' => 0, 'feels_c' => 0,
                'hi_f' => 0, 'lo_f' => 0, 'hi_c' => 0, 'lo_c' => 0,
                'cond' => 'TELEMETRY OFFLINE', 'icon' => 'cloud', 'mood' => 'cloud',
                'humidity' => 0, 'dew_f' => 0, 'dew_c' => 0,
                'precip_prob' => 0, 'precip_in' => 0, 'precip_mm' => 0,
                'pressure_in' => 0, 'pressure_hpa' => 0, 'pressure_desc' => 'Offline',
                'uv' => 0, 'uv_max' => 0, 'uv_level' => 'N/A',
                'vis_mi' => 0, 'vis_km' => 0,
                'wind_mph' => 0, 'wind_kmh' => 0, 'wind_deg' => 0, 'wind_dir' => 'N',
                'aqi' => null, 'aqi_label' => 'N/A', 'pm25' => null, 'cloud_cover' => 0,
            ],
            'solar' => ['sunrise' => '--:--', 'sunset' => '--:--', 'duration_label' => '--', 'progress' => 0.5, 'is_daylight' => true],
            'hourly' => [],
            'daily' => [],
            'week_min_f' => 30,
            'week_max_f' => 70,
            'rain_days' => 0,
            'brief' => [
                'headline' => "WEATHER FEED\nUNAVAILABLE",
                'peak_f' => 0,
                'peak_c' => 0,
                'lines' => [
                    '<strong>Upstream error:</strong> ' . ($error ?: 'Could not reach Open-Meteo API.'),
                    'Verify container outbound network connectivity or retry from Admin UI.',
                    'Cached telemetry will be used automatically once available.',
                ],
            ],
        ];
    }

    public static function fToC(float $f): int
    {
        return (int)round(($f - 32.0) * 5.0 / 9.0);
    }

    public static function degToCompass(int $deg): string
    {
        $dirs = ['N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW'];
        return $dirs[(int)round((($deg % 360) + 360) % 360 / 22.5) % 16];
    }

    public static function uvLabel(float $uv): string
    {
        if ($uv < 3) return 'LOW';
        if ($uv < 6) return 'MOD';
        if ($uv < 8) return 'HIGH';
        if ($uv < 11) return 'V.HIGH';
        return 'EXTREME';
    }

    public static function aqiLabel(?int $aqi): string
    {
        if ($aqi === null) return 'N/A';
        if ($aqi <= 50) return 'Good';
        if ($aqi <= 100) return 'Moderate';
        if ($aqi <= 150) return 'Sensitive';
        if ($aqi <= 200) return 'Unhealthy';
        return 'Hazardous';
    }

    public static function mapWmo(int $code, bool $isDay = true): array
    {
        return match (true) {
            $code === 0 => ['label' => $isDay ? 'CLEAR SKIES' : 'CLEAR NIGHT', 'icon' => $isDay ? 'sun' : 'moon', 'mood' => $isDay ? 'clear' : 'clear_night'],
            in_array($code, [1, 2], true) => ['label' => 'PARTLY CLOUDY', 'icon' => 'partly', 'mood' => 'partly'],
            $code === 3 => ['label' => 'OVERCAST', 'icon' => 'cloud', 'mood' => 'cloud'],
            in_array($code, [45, 48], true) => ['label' => 'MIST & FOG', 'icon' => 'fog', 'mood' => 'fog'],
            in_array($code, [51, 53, 55, 56, 57], true) => ['label' => 'LIGHT DRIZZLE', 'icon' => 'rain', 'mood' => 'drizzle'],
            in_array($code, [61, 63, 65, 66, 67, 80, 81, 82], true) => ['label' => 'RAIN SHOWERS', 'icon' => 'rain', 'mood' => 'rain'],
            in_array($code, [71, 73, 75, 77, 85, 86], true) => ['label' => 'SNOWFALL', 'icon' => 'snow', 'mood' => 'snow'],
            in_array($code, [95, 96, 99], true) => ['label' => 'THUNDERSTORM', 'icon' => 'storm', 'mood' => 'storm'],
            default => ['label' => 'VARIABLE SKIES', 'icon' => 'partly', 'mood' => 'partly'],
        };
    }
}
