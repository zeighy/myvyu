<?php
declare(strict_types=1);

namespace MyVyu\Services;

final class MarketsService
{
    private const CRYPTO_MAP = [
        'BTC'  => ['id' => 'bitcoin',  'name' => 'Bitcoin'],
        'ETH'  => ['id' => 'ethereum', 'name' => 'Ethereum'],
        'SOL'  => ['id' => 'solana',   'name' => 'Solana'],
        'ADA'  => ['id' => 'cardano',  'name' => 'Cardano'],
        'XRP'  => ['id' => 'ripple',   'name' => 'XRP'],
        'DOGE' => ['id' => 'dogecoin', 'name' => 'Dogecoin'],
        'AVAX' => ['id' => 'avalanche-2', 'name' => 'Avalanche'],
        'LINK' => ['id' => 'chainlink', 'name' => 'Chainlink'],
        'LTC'  => ['id' => 'litecoin', 'name' => 'Litecoin'],
    ];

    /**
     * Fetch live stock/ETF/FX quotes (Yahoo Finance chart API) and crypto prices (CoinGecko) — zero API keys.
     */
    public static function fetch(array $cfg, int $ttl = 300, bool $forceRefresh = false): array
    {
        $rawSymbols = is_array($cfg['symbols'] ?? null) ? $cfg['symbols'] : [];
        if (empty($rawSymbols)) {
            $rawSymbols = ['SPY', 'XIU.TO', 'CAD=X', 'BTC', 'ETH'];
        }
        $currency = strtolower((string)($cfg['currency'] ?? 'usd'));
        if (!in_array($currency, ['usd', 'cad', 'eur', 'gbp'], true)) {
            $currency = 'usd';
        }
        $ttl = max(60, $ttl);

        $cryptoEntries = [];
        $stockEntries = [];
        foreach (array_slice($rawSymbols, 0, 10) as $sym) {
            $clean = strtoupper(trim((string)$sym));
            if ($clean === '') continue;
            $bare = preg_replace('/-USD$|-CAD$/', '', $clean);
            if (isset(self::CRYPTO_MAP[$bare]) && ($clean === $bare || str_ends_with($clean, '-USD') || str_ends_with($clean, '-CAD'))) {
                $cryptoEntries[$bare] = self::CRYPTO_MAP[$bare];
            } else {
                $stockEntries[] = $clean;
            }
        }

        $quotes = [];
        $errors = [];

        // 1) Stock / ETF / Index / FX via Yahoo Finance public chart endpoint
        foreach ($stockEntries as $sym) {
            $url = 'https://query1.finance.yahoo.com/v8/finance/chart/' . rawurlencode($sym) . '?range=5d&interval=1h';
            $res = HttpClient::getCached($url, $ttl, $forceRefresh);
            if (!$res['ok']) {
                $errors[] = "{$sym}: " . ($res['error'] ?? 'failed');
                continue;
            }
            $json = json_decode($res['body'], true);
            $result = $json['chart']['result'][0] ?? null;
            if (!is_array($result) || empty($result['meta'])) {
                $errors[] = "{$sym}: no quote data";
                continue;
            }
            $meta = $result['meta'];
            $price = (float)($meta['regularMarketPrice'] ?? 0);
            $prev = (float)($meta['chartPreviousClose'] ?? $meta['previousClose'] ?? $price);
            $chg = $price - $prev;
            $pct = $prev > 0 ? (($chg / $prev) * 100.0) : 0.0;
            $closes = array_values(array_filter(
                (array)($result['indicators']['quote'][0]['close'] ?? []),
                static fn($v): bool => is_numeric($v)
            ));
            $spark = self::downsample($closes, 20);
            $curCode = strtoupper((string)($meta['currency'] ?? 'USD'));
            $hiVal = $closes ? max($closes) : $price;
            $loVal = $closes ? min($closes) : $price;

            $quotes[] = [
                'symbol' => (string)($meta['symbol'] ?? $sym),
                'name' => (string)($meta['shortName'] ?? $meta['longName'] ?? $sym),
                'price' => $price,
                'price_fmt' => self::formatPrice($price, $curCode),
                'high_fmt' => self::formatPrice((float)$hiVal, $curCode),
                'low_fmt' => self::formatPrice((float)$loVal, $curCode),
                'range_label' => '5D RANGE',
                'change' => round($chg, 2),
                'change_pct' => round($pct, 2),
                'currency' => $curCode,
                'asset_type' => 'equity',
                'spark' => $spark,
            ];
        }

        // 2) Crypto via CoinGecko /coins/markets (includes 7-day sparkline + 24h high/low, zero API key)
        if ($cryptoEntries) {
            $ids = implode(',', array_map(static fn(array $c): string => $c['id'], $cryptoEntries));
            $url = 'https://api.coingecko.com/api/v3/coins/markets?vs_currency=' . rawurlencode($currency)
                 . '&ids=' . rawurlencode($ids) . '&sparkline=true&price_change_percentage=24h';
            $res = HttpClient::getCached($url, $ttl, $forceRefresh);
            if (!$res['ok']) {
                $errors[] = 'CoinGecko: ' . ($res['error'] ?? 'failed');
            } else {
                $json = json_decode($res['body'], true);
                $byId = [];
                if (is_array($json)) {
                    foreach ($json as $row) {
                        if (is_array($row) && !empty($row['id'])) {
                            $byId[(string)$row['id']] = $row;
                        }
                    }
                }
                $curUp = strtoupper($currency);
                foreach ($cryptoEntries as $sym => $info) {
                    $row = $byId[$info['id']] ?? null;
                    if (!is_array($row) || !isset($row['current_price'])) continue;
                    $price = (float)$row['current_price'];
                    $pct = (float)($row['price_change_percentage_24h'] ?? 0);
                    $hi = (float)($row['high_24h'] ?? $price);
                    $lo = (float)($row['low_24h'] ?? $price);
                    $rawSpark = is_array($row['sparkline_in_7d']['price'] ?? null) ? $row['sparkline_in_7d']['price'] : [];
                    $quotes[] = [
                        'symbol' => $sym,
                        'name' => $info['name'],
                        'price' => $price,
                        'price_fmt' => self::formatPrice($price, $curUp),
                        'high_fmt' => self::formatPrice($hi, $curUp),
                        'low_fmt' => self::formatPrice($lo, $curUp),
                        'range_label' => '24H RANGE',
                        'change' => round($price * ($pct / 100.0), 2),
                        'change_pct' => round($pct, 2),
                        'currency' => $curUp,
                        'asset_type' => 'crypto',
                        'spark' => self::downsample($rawSpark, 20),
                    ];
                }
            }
        }

        return [
            'ok' => count($quotes) > 0 || empty($errors),
            'quotes' => $quotes,
            'error' => $errors ? implode('; ', $errors) : null,
        ];
    }

    private static function downsample(array $vals, int $maxPts): array
    {
        $n = count($vals);
        if ($n <= $maxPts) {
            return array_map(static fn($v) => round((float)$v, 3), $vals);
        }
        $out = [];
        for ($i = 0; $i < $maxPts; $i++) {
            $idx = (int)round($i * ($n - 1) / ($maxPts - 1));
            $out[] = round((float)$vals[$idx], 3);
        }
        return $out;
    }

    private static function formatPrice(float $p, string $cur): string
    {
        $prefix = match (strtoupper($cur)) {
            'USD', 'CAD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            default => '',
        };
        if ($p >= 1000) return $prefix . number_format($p, 0);
        if ($p >= 10) return $prefix . number_format($p, 2);
        return $prefix . number_format($p, 4);
    }
}
