<?php
declare(strict_types=1);

namespace MyVyu\Services;

use MyVyu\Database;

final class NewsService
{
    /**
     * Fetch and merge headlines (with multi-sentence excerpts and article thumbnails) from RSS 2.0 / Atom feeds.
     */
    public static function fetch(array $source, int $limit = 8, bool $forceRefresh = false): array
    {
        $cfg = $source['config'] ?? [];
        $feeds = $cfg['feeds'] ?? [];
        if (empty($feeds) && !empty($cfg['url'])) {
            $feeds = [['label' => $source['name'] ?? 'NEWS', 'url' => $cfg['url']]];
        }
        $maxItems = min($limit, max(1, (int)($cfg['max_items'] ?? $limit)));
        $ttl = max(120, (int)Database::getSetting('news_cache_ttl', '900'));

        $items = [];
        $errors = [];
        $fetchedAt = time();

        foreach ($feeds as $feed) {
            $url = trim((string)($feed['url'] ?? ''));
            $label = strtoupper(trim((string)($feed['label'] ?? $source['name'] ?? 'WIRE')));
            if ($url === '') {
                continue;
            }
            $res = HttpClient::getCached($url, $ttl, $forceRefresh);
            $fetchedAt = min($fetchedAt, $res['fetched_at']);
            if (!$res['ok']) {
                $errors[] = $label . ': ' . ($res['error'] ?? 'failed');
                continue;
            }
            $parsed = self::parseFeedXml($res['body'], $label);
            foreach ($parsed as $it) {
                $items[] = $it;
            }
        }

        // Deduplicate by normalized title and sort newest first
        $seen = [];
        $unique = [];
        foreach ($items as $it) {
            $k = mb_strtolower(trim($it['title']));
            if ($k === '' || isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $unique[] = $it;
        }

        usort($unique, static fn(array $a, array $b): int => $b['timestamp'] <=> $a['timestamp']);
        $unique = array_slice($unique, 0, $maxItems);

        return [
            'ok' => count($unique) > 0 || count($errors) === 0,
            'items' => $unique,
            'errors' => $errors,
            'fetched_at' => $fetchedAt,
        ];
    }

    public static function parseFeedXml(string $xmlString, string $sourceLabel): array
    {
        $prev = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $loaded = @$dom->loadXML($xmlString, LIBXML_NOCDATA | LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$loaded || !$dom->documentElement) {
            return [];
        }

        $items = [];

        // RSS 2.0 (<item>)
        $rssItems = $dom->getElementsByTagName('item');
        if ($rssItems->length > 0) {
            foreach ($rssItems as $node) {
                if (!$node instanceof \DOMElement) {
                    continue;
                }
                $title = self::cleanText(self::childText($node, 'title'));
                if ($title === '') {
                    continue;
                }
                $descRaw = self::childText($node, 'description');
                $encodedRaw = self::childTextByLocalName($node, 'encoded');
                $descClean = self::cleanReadingText($descRaw);
                $encClean = self::cleanReadingText($encodedRaw);
                $rich = mb_strlen($encClean) > mb_strlen($descClean) ? $encClean : $descClean;

                $pubRaw = self::childText($node, 'pubDate') ?: self::childText($node, 'date');
                $ts = $pubRaw !== '' ? (strtotime($pubRaw) ?: time()) : time();
                $link = trim(self::childText($node, 'link'));
                $image = self::extractImage($node, $encodedRaw . "\n" . $descRaw);

                $items[] = [
                    'source' => $sourceLabel,
                    'title' => $title,
                    'summary' => self::truncate($descClean ?: $rich, 160),
                    'excerpt' => self::truncateSentences($rich, 420),
                    'image' => $image,
                    'link' => $link,
                    'timestamp' => $ts,
                    'ago' => self::timeAgo($ts),
                ];
            }
            return $items;
        }

        // Atom (<entry>)
        $atomEntries = $dom->getElementsByTagName('entry');
        foreach ($atomEntries as $entry) {
            if (!$entry instanceof \DOMElement) {
                continue;
            }
            $title = self::cleanText(self::childText($entry, 'title'));
            if ($title === '') {
                continue;
            }
            $sumRaw = self::childText($entry, 'summary');
            $contentRaw = self::childText($entry, 'content');
            $sumClean = self::cleanReadingText($sumRaw);
            $contentClean = self::cleanReadingText($contentRaw);
            $rich = mb_strlen($contentClean) > mb_strlen($sumClean) ? $contentClean : $sumClean;

            $pubRaw = self::childText($entry, 'updated') ?: self::childText($entry, 'published');
            $ts = $pubRaw !== '' ? (strtotime($pubRaw) ?: time()) : time();
            $link = '';
            foreach ($entry->getElementsByTagName('link') as $lNode) {
                if ($lNode instanceof \DOMElement && $lNode->hasAttribute('href')) {
                    $rel = strtolower($lNode->getAttribute('rel'));
                    if ($rel === '' || $rel === 'alternate') {
                        $link = trim($lNode->getAttribute('href'));
                        break;
                    }
                }
            }
            $image = self::extractImage($entry, $contentRaw . "\n" . $sumRaw);

            $items[] = [
                'source' => $sourceLabel,
                'title' => $title,
                'summary' => self::truncate($sumClean ?: $rich, 160),
                'excerpt' => self::truncateSentences($rich, 420),
                'image' => $image,
                'link' => $link,
                'timestamp' => $ts,
                'ago' => self::timeAgo($ts),
            ];
        }

        return $items;
    }

    private static function extractImage(\DOMElement $item, string $htmlFallback): ?string
    {
        // 1) media:content / media:thumbnail
        foreach (['content', 'thumbnail'] as $local) {
            foreach ($item->getElementsByTagNameNS('*', $local) as $n) {
                if (!$n instanceof \DOMElement) continue;
                $url = trim($n->getAttribute('url'));
                $medium = strtolower($n->getAttribute('medium'));
                $type = strtolower($n->getAttribute('type'));
                if ($url !== '' && self::isImageUrl($url, $type, $medium)) {
                    return self::upgradeImageResolution($url);
                }
            }
        }
        // 2) RSS <enclosure type="image/...">
        foreach ($item->getElementsByTagName('enclosure') as $enc) {
            if (!$enc instanceof \DOMElement) continue;
            $url = trim($enc->getAttribute('url'));
            $type = strtolower($enc->getAttribute('type'));
            if ($url !== '' && (str_starts_with($type, 'image/') || self::isImageUrl($url, $type, ''))) {
                return self::upgradeImageResolution($url);
            }
        }
        // 3) First <img src="..."> inside description / content:encoded (skip 1x1 tracking pixels)
        if ($htmlFallback !== '' && preg_match_all('/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i', $htmlFallback, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $tag = strtolower($m[0]);
                $url = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (str_contains($tag, 'width="1"') || str_contains($tag, "width='1'") || str_contains($url, 'tracking') || str_contains($url, 'pixel')) {
                    continue;
                }
                if (preg_match('#^https?://#i', $url)) {
                    return self::upgradeImageResolution($url);
                }
            }
        }
        return null;
    }

    /**
     * Upgrade tiny RSS thumbnail URLs (e.g. BBC 240px) to crisp editorial sizes for hero display.
     */
    private static function upgradeImageResolution(string $url): string
    {
        if (str_contains($url, 'ichef.bbci.co.uk')) {
            return (string)preg_replace('#/(standard|news)/(240|320|480)/#', '/$1/976/', $url);
        }
        return $url;
    }

    private static function isImageUrl(string $url, string $type, string $medium): bool
    {
        if (!preg_match('#^https?://#i', $url)) {
            return false;
        }
        if ($medium === 'image' || str_starts_with($type, 'image/')) {
            return true;
        }
        return (bool)preg_match('/\.(jpe?g|png|webp|gif|avif)(\?|$)/i', $url) || str_contains($url, 'ichef.bbci.co.uk');
    }

    private static function childText(\DOMElement $parent, string $tagName): string
    {
        $nodes = $parent->getElementsByTagName($tagName);
        if ($nodes->length > 0 && $nodes->item(0) !== null) {
            return (string)$nodes->item(0)->textContent;
        }
        return '';
    }

    private static function childTextByLocalName(\DOMElement $parent, string $localName): string
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->localName === $localName) {
                return (string)$child->textContent;
            }
        }
        return '';
    }

    private static function cleanText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    private static function cleanReadingText(string $html): string
    {
        if ($html === '') return '';
        // Strip script/style/figcaption boilerplate before extracting clean sentences
        $clean = preg_replace('#<(script|style|figcaption|figure)[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
        $clean = preg_replace('#</(p|div|br|li)>#i', ' ', $clean) ?? $clean;
        $text = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        // Trim common syndication footers like "(Image credit: ...)" or "Copyright 2026 NPR"
        $text = preg_replace('/\s*\(Image credit:[^)]*\)/i', '', $text) ?? $text;
        $text = preg_replace('/\s*Copyright\s+\d{4}\s+NPR\.?.*$/i', '', $text) ?? $text;
        return trim($text);
    }

    private static function truncateSentences(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $slice = mb_substr($text, 0, $max);
        // Prefer cutting cleanly at the last sentence boundary if past 55% of budget
        if (preg_match('/^(.{' . (int)($max * 0.55) . ',}[.!?])\s/u', $slice, $m)) {
            return trim($m[1]);
        }
        return rtrim(preg_replace('/\s+\S*$/u', '', $slice) ?? $slice, " .,;:") . '…';
    }

    private static function truncate(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        return rtrim(mb_substr($text, 0, $max - 1), " .,;:") . '…';
    }

    private static function timeAgo(int $ts): string
    {
        $diff = max(0, time() - $ts);
        if ($diff < 60) return 'JUST NOW';
        if ($diff < 3600) return intdiv($diff, 60) . 'M AGO';
        if ($diff < 86400) return intdiv($diff, 3600) . 'H AGO';
        return intdiv($diff, 86400) . 'D AGO';
    }
}
