<?php
/**
 * RSS 2.0 & Atom feed-henter, Fotologbog-parser og lokal thumbnail-cache
 */

const FETCH_USER_AGENT = 'Logcentral/1.0 (+https://github.com/AdamBindslev/logcentral)';
const MAX_FEED_BYTES = 5 * 1024 * 1024;   // 5 MB
const MAX_IMAGE_BYTES = 15 * 1024 * 1024; // 15 MB

/**
 * Validerer URL og beskytter mod SSRF (blokerer private/lokale IP'er medmindre ALLOW_LOCAL_FEEDS=true)
 */
function validate_fetch_url(string $url): array {
    if (!is_safe_http_url($url)) {
        return ['ok' => false, 'error' => 'Ugyldig URL (skal starte med http:// eller https://).'];
    }

    if (ALLOW_LOCAL_FEEDS === true) {
        return ['ok' => true];
    }

    $host = (string)parse_url($url, PHP_URL_HOST);
    $host = trim($host, '[]');
    if ($host === '' || strtolower($host) === 'localhost') {
        return ['ok' => false, 'error' => 'Lokale adresser er ikke tilladt.'];
    }

    $ips = [];
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $ips[] = $host;
    } else {
        $resolved = @gethostbynamel($host);
        if (is_array($resolved)) {
            $ips = array_merge($ips, $resolved);
        }
        if (function_exists('dns_get_record')) {
            $aaaa = @dns_get_record($host, DNS_AAAA);
            if (is_array($aaaa)) {
                foreach ($aaaa as $rec) {
                    if (!empty($rec['ipv6'])) {
                        $ips[] = $rec['ipv6'];
                    }
                }
            }
        }
    }

    if (empty($ips)) {
        return ['ok' => false, 'error' => 'Kunne ikke slå domænet op via DNS.'];
    }

    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return ['ok' => false, 'error' => 'URL peger på en privat eller reserveret IP-adresse.'];
        }
    }

    return ['ok' => true];
}

/**
 * Henter indhold via cURL (foretrukket) eller stream context med størrelses- og redirect-sikkerhed.
 */
function http_fetch_bytes(string $url, int $maxBytes = MAX_FEED_BYTES, int $timeout = 12): array {
    $check = validate_fetch_url($url);
    if (!$check['ok']) {
        return ['ok' => false, 'error' => $check['error'], 'body' => '', 'http_code' => 0];
    }

    if (function_exists('curl_init')) {
        $ch = curl_init();
        $body = '';
        $aborted = false;

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT => $timeout + 5,
            CURLOPT_USERAGENT => FETCH_USER_AGENT,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/rss+xml, application/atom+xml, application/xml, text/xml, image/*, */*;q=0.8',
            ],
            CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$body, &$aborted, $maxBytes): int {
                $len = strlen($chunk);
                if (strlen($body) + $len > $maxBytes) {
                    $aborted = true;
                    return 0;
                }
                $body .= $chunk;
                return $len;
            },
        ]);

        curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $effectiveUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);

        if ($aborted) {
            return ['ok' => false, 'error' => 'Svaret overskred maks. tilladte filstørrelse.', 'body' => '', 'http_code' => $code];
        }
        if ($err !== '') {
            return ['ok' => false, 'error' => 'Netværksfejl: ' . $err, 'body' => '', 'http_code' => $code];
        }
        if ($code < 200 || $code >= 300) {
            return ['ok' => false, 'error' => "Serveren svarede med HTTP {$code}.", 'body' => '', 'http_code' => $code];
        }
        if ($effectiveUrl !== '' && $effectiveUrl !== $url) {
            $redirCheck = validate_fetch_url($effectiveUrl);
            if (!$redirCheck['ok']) {
                return ['ok' => false, 'error' => 'Redirect til ikke-tilladt adresse blokeret.', 'body' => '', 'http_code' => $code];
            }
        }

        return ['ok' => true, 'error' => '', 'body' => $body, 'http_code' => $code];
    }

    // Fallback til file_get_contents
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => $timeout,
            'max_redirects' => 5,
            'header' => "User-Agent: " . FETCH_USER_AGENT . "\r\n",
        ],
    ]);
    $data = @file_get_contents($url, false, $ctx, 0, $maxBytes + 1);
    if ($data === false) {
        return ['ok' => false, 'error' => 'Kunne ikke hente URL.', 'body' => '', 'http_code' => 0];
    }
    if (strlen($data) > $maxBytes) {
        return ['ok' => false, 'error' => 'Svaret overskred maks. tilladte filstørrelse.', 'body' => '', 'http_code' => 200];
    }
    return ['ok' => true, 'error' => '', 'body' => $data, 'http_code' => 200];
}

/**
 * Løser relative billed-URL'er i forhold til en base-URL.
 */
function resolve_url(string $maybeRelative, string $baseUrl): string {
    $maybeRelative = trim(html_entity_decode($maybeRelative, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($maybeRelative === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $maybeRelative)) {
        return $maybeRelative;
    }
    if (str_starts_with($maybeRelative, '//')) {
        $scheme = parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https';
        return $scheme . ':' . $maybeRelative;
    }
    $base = parse_url($baseUrl);
    if (!$base || empty($base['host'])) {
        return $maybeRelative;
    }
    $scheme = $base['scheme'] ?? 'https';
    $port = isset($base['port']) ? ':' . $base['port'] : '';
    $origin = $scheme . '://' . $base['host'] . $port;
    if (str_starts_with($maybeRelative, '/')) {
        return $origin . $maybeRelative;
    }
    $path = $base['path'] ?? '/';
    $dir = rtrim(dirname($path), '/');
    return $origin . ($dir !== '' ? $dir : '') . '/' . $maybeRelative;
}

/**
 * Renser Fotologbogs analoge præfiks fra titlen (f.eks. "[2026.11.30 // KØBENHAVN] Morgensol" -> "Morgensol")
 * og udtrækker eventuel lokation hvis ikke fundet andetsteds.
 */
function parse_analog_title(string $rawTitle): array {
    $title = trim(html_entity_decode(strip_tags($rawTitle), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $location = '';

    // Mønster 1: [2026.11.30 // Lokation] Titel  eller  [2026.11.30] Titel
    if (preg_match('/^\[(\d{4}[.\-\/]\d{2}[.\-\/]\d{2})(?:\s*(?:\/\/|—|-|·)\s*([^\]]+))?\]\s*(.*)$/u', $title, $m)) {
        if (!empty($m[2])) {
            $location = trim($m[2]);
        }
        $clean = trim($m[3]);
        if ($clean !== '') {
            $title = $clean;
        }
    } elseif (preg_match('/^\d{4}\.\d{2}\.\d{2}\s*(?:\/\/|—|-)\s*(.+)$/u', $title, $m)) {
        $clean = trim($m[1]);
        if ($clean !== '') {
            $title = $clean;
        }
    }

    return ['title' => $title !== '' ? $title : 'Uden titel', 'location' => $location];
}

/**
 * Udtrækker lokation fra Fotologbogs beskrivelse (f.eks. "<p><em>⌖ København, Vesterbro</em></p>")
 */
function extract_location_from_html(string $html): string {
    if (preg_match('/⌖\s*([^<\n\r]+)/u', $html, $m)) {
        return trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    return '';
}

/**
 * Finder første billed-URL i HTML-tekst.
 */
function extract_first_image_from_html(string $html, string $baseUrl): string {
    if (preg_match('/<img\b[^>]*\bsrc=["\']([^"\']+)["\']/i', $html, $m)) {
        return resolve_url($m[1], $baseUrl);
    }
    return '';
}

/**
 * Parser RSS 2.0 eller Atom XML til struktureret metadata + opslag (kun opslag med billede).
 */
function parse_feed_xml(string $xmlString, string $feedUrl): array {
    $xmlString = trim($xmlString);
    if ($xmlString === '') {
        return ['ok' => false, 'error' => 'Tomt svar fra feedet.'];
    }

    libxml_use_internal_errors(true);
    $xml = simplexml_load_string($xmlString, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
    if ($xml === false) {
        libxml_clear_errors();
        return ['ok' => false, 'error' => 'Ugyldigt XML/RSS-format.'];
    }

    $rootName = strtolower($xml->getName());
    $channelMeta = [
        'title' => '',
        'site_url' => '',
        'description' => '',
        'author' => '',
    ];
    $items = [];

    if ($rootName === 'rss' && isset($xml->channel)) {
        $ch = $xml->channel;
        $channelMeta['title'] = trim((string)$ch->title);
        $channelMeta['site_url'] = trim((string)$ch->link);
        $channelMeta['description'] = trim(strip_tags((string)$ch->description));
        $baseUrl = $channelMeta['site_url'] !== '' ? $channelMeta['site_url'] : $feedUrl;

        foreach ($ch->item as $item) {
            $link = trim((string)$item->link);
            $guid = trim((string)$item->guid);
            if ($guid === '') {
                $guid = $link !== '' ? $link : md5((string)$item->title . (string)$item->pubDate);
            }
            if ($link === '' && is_safe_http_url($guid)) {
                $link = $guid;
            }
            if (!is_safe_http_url($link)) {
                continue;
            }

            $nsContent = $item->children('http://purl.org/rss/1.0/modules/content/');
            $nsMedia = $item->children('http://search.yahoo.com/mrss/');
            $nsDc = $item->children('http://purl.org/dc/elements/1.1/');

            $descHtml = (string)$item->description;
            $contentHtml = isset($nsContent->encoded) ? (string)$nsContent->encoded : '';
            $combinedHtml = $contentHtml !== '' ? $contentHtml : $descHtml;

            // Find billede i prioriteret rækkefølge: enclosure -> media:content -> media:thumbnail -> <img>
            $imageUrl = '';
            if (isset($item->enclosure)) {
                foreach ($item->enclosure as $enc) {
                    $type = strtolower((string)($enc['type'] ?? ''));
                    $encUrl = (string)($enc['url'] ?? '');
                    if ($encUrl !== '' && ($type === '' || str_starts_with($type, 'image/'))) {
                        $imageUrl = resolve_url($encUrl, $link);
                        break;
                    }
                }
            }
            if ($imageUrl === '' && isset($nsMedia->content)) {
                foreach ($nsMedia->content as $mc) {
                    $mcUrl = (string)($mc['url'] ?? '');
                    $medium = strtolower((string)($mc['medium'] ?? ''));
                    $type = strtolower((string)($mc['type'] ?? ''));
                    if ($mcUrl !== '' && ($medium === '' || $medium === 'image' || str_starts_with($type, 'image/'))) {
                        $imageUrl = resolve_url($mcUrl, $link);
                        break;
                    }
                }
            }
            if ($imageUrl === '' && isset($nsMedia->thumbnail)) {
                $mtUrl = (string)($nsMedia->thumbnail['url'] ?? '');
                if ($mtUrl !== '') {
                    $imageUrl = resolve_url($mtUrl, $link);
                }
            }
            if ($imageUrl === '') {
                $imageUrl = extract_first_image_from_html($combinedHtml, $link);
            }
            if ($imageUrl === '' && $descHtml !== '' && $descHtml !== $combinedHtml) {
                $imageUrl = extract_first_image_from_html($descHtml, $link);
            }

            // Kun opslag med billede
            if (!is_safe_http_url($imageUrl)) {
                continue;
            }

            $parsedTitle = parse_analog_title((string)$item->title);
            $location = extract_location_from_html($descHtml . "\n" . $contentHtml);
            if ($location === '' && $parsedTitle['location'] !== '') {
                $location = $parsedTitle['location'];
            }

            $author = trim((string)$item->author);
            if ($author === '' && isset($nsDc->creator)) {
                $author = trim((string)$nsDc->creator);
            }
            if ($author !== '' && $channelMeta['author'] === '') {
                $channelMeta['author'] = $author;
            }

            $pubTs = strtotime((string)$item->pubDate);
            if (!$pubTs && isset($nsDc->date)) {
                $pubTs = strtotime((string)$nsDc->date);
            }
            $publishedAt = $pubTs ? date('Y-m-d H:i:s', $pubTs) : date('Y-m-d H:i:s');

            $items[] = [
                'guid' => $guid,
                'title' => $parsedTitle['title'],
                'link' => $link,
                'author' => $author,
                'location' => $location,
                'image_url' => $imageUrl,
                'published_at' => $publishedAt,
            ];
        }
    } elseif ($rootName === 'feed') {
        // Atom 1.0
        $channelMeta['title'] = trim((string)$xml->title);
        $channelMeta['description'] = trim(strip_tags((string)$xml->subtitle));
        if (isset($xml->author->name)) {
            $channelMeta['author'] = trim((string)$xml->author->name);
        }
        foreach ($xml->link as $lnk) {
            $rel = (string)($lnk['rel'] ?? 'alternate');
            if ($rel === 'alternate' && !empty($lnk['href'])) {
                $channelMeta['site_url'] = trim((string)$lnk['href']);
                break;
            }
        }
        $baseUrl = $channelMeta['site_url'] !== '' ? $channelMeta['site_url'] : $feedUrl;

        foreach ($xml->entry as $entry) {
            $link = '';
            $imageUrl = '';
            foreach ($entry->link as $lnk) {
                $rel = (string)($lnk['rel'] ?? 'alternate');
                $href = trim((string)($lnk['href'] ?? ''));
                $type = strtolower((string)($lnk['type'] ?? ''));
                if ($rel === 'alternate' && $href !== '' && $link === '') {
                    $link = resolve_url($href, $baseUrl);
                } elseif ($rel === 'enclosure' && $href !== '' && ($type === '' || str_starts_with($type, 'image/'))) {
                    $imageUrl = resolve_url($href, $baseUrl);
                }
            }
            if (!is_safe_http_url($link)) {
                continue;
            }

            $guid = trim((string)$entry->id);
            if ($guid === '') {
                $guid = $link;
            }

            $nsMedia = $entry->children('http://search.yahoo.com/mrss/');
            if ($imageUrl === '' && isset($nsMedia->content)) {
                $mcUrl = (string)($nsMedia->content['url'] ?? '');
                if ($mcUrl !== '') {
                    $imageUrl = resolve_url($mcUrl, $link);
                }
            }
            if ($imageUrl === '' && isset($nsMedia->thumbnail)) {
                $mtUrl = (string)($nsMedia->thumbnail['url'] ?? '');
                if ($mtUrl !== '') {
                    $imageUrl = resolve_url($mtUrl, $link);
                }
            }

            $contentHtml = (string)$entry->content;
            $summaryHtml = (string)$entry->summary;
            if ($imageUrl === '') {
                $imageUrl = extract_first_image_from_html($contentHtml !== '' ? $contentHtml : $summaryHtml, $link);
            }
            if (!is_safe_http_url($imageUrl)) {
                continue;
            }

            $parsedTitle = parse_analog_title((string)$entry->title);
            $location = extract_location_from_html($contentHtml . "\n" . $summaryHtml);
            if ($location === '' && $parsedTitle['location'] !== '') {
                $location = $parsedTitle['location'];
            }

            $author = isset($entry->author->name) ? trim((string)$entry->author->name) : $channelMeta['author'];
            $dateStr = (string)$entry->published !== '' ? (string)$entry->published : (string)$entry->updated;
            $pubTs = strtotime($dateStr);
            $publishedAt = $pubTs ? date('Y-m-d H:i:s', $pubTs) : date('Y-m-d H:i:s');

            $items[] = [
                'guid' => $guid,
                'title' => $parsedTitle['title'],
                'link' => $link,
                'author' => $author,
                'location' => $location,
                'image_url' => $imageUrl,
                'published_at' => $publishedAt,
            ];
        }
    } else {
        return ['ok' => false, 'error' => 'Ukendt feed-format (understøtter RSS 2.0 og Atom).'];
    }

    // Sorter nyeste først og begræns til MAX_ITEMS_PER_FEED
    usort($items, fn($a, $b) => strcmp($b['published_at'], $a['published_at']));
    $items = array_slice($items, 0, MAX_ITEMS_PER_FEED);

    return [
        'ok' => true,
        'meta' => $channelMeta,
        'items' => $items,
    ];
}

/**
 * Downloader et eksternt billede og gemmer en optimeret ~800px thumbnail i cache/thumbs/.
 * Returnerer filnavn (f.eks. "a1b2c3.jpg") eller null ved fejl/manglende GD.
 */
function ensure_cached_thumbnail(string $imageUrl): ?string {
    if (!extension_loaded('gd') || !function_exists('imagecreatefromstring')) {
        return null;
    }

    if (!is_dir(THUMBS_DIR)) {
        @mkdir(THUMBS_DIR, 0775, true);
    }

    $filename = sha1($imageUrl) . '.jpg';
    $destPath = THUMBS_DIR . '/' . $filename;

    if (is_file($destPath) && filesize($destPath) > 0) {
        return $filename;
    }

    $res = http_fetch_bytes($imageUrl, MAX_IMAGE_BYTES, 12);
    if (!$res['ok'] || $res['body'] === '') {
        return null;
    }

    $info = @getimagesizefromstring($res['body']);
    if ($info === false) {
        return null;
    }

    $src = @imagecreatefromstring($res['body']);
    if ($src === false) {
        return null;
    }

    $origW = imagesx($src);
    $origH = imagesy($src);
    if ($origW <= 0 || $origH <= 0) {
        imagedestroy($src);
        return null;
    }

    $maxW = THUMB_MAX_WIDTH;
    if ($origW > $maxW) {
        $newW = $maxW;
        $newH = (int)round($origH * ($maxW / $origW));
    } else {
        $newW = $origW;
        $newH = $origH;
    }

    $dst = imagecreatetruecolor($newW, $newH);
    // Hvid baggrund hvis kildebilledet er PNG/WebP med transparens
    $white = imagecolorallocate($dst, 251, 247, 238);
    imagefill($dst, 0, 0, $white);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
    imagedestroy($src);

    $tmpPath = $destPath . '.tmp.' . getmypid();
    $saved = @imagejpeg($dst, $tmpPath, THUMB_QUALITY);
    imagedestroy($dst);

    if ($saved && is_file($tmpPath)) {
        @rename($tmpPath, $destPath);
        return $filename;
    }

    @unlink($tmpPath);
    return null;
}

/**
 * Henter og opdaterer ét enkelt feed i SQLite-databasen.
 */
function refresh_single_feed(int $feedId): array {
    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT * FROM feeds WHERE id = :id');
    $stmt->execute([':id' => $feedId]);
    $feed = $stmt->fetch();
    if (!$feed) {
        return ['ok' => false, 'error' => 'Feed ikke fundet.', 'count' => 0, 'deleted' => 0];
    }

    $now = date('Y-m-d H:i:s');
    $http = http_fetch_bytes($feed['feed_url'], MAX_FEED_BYTES, 12);
    if (!$http['ok']) {
        $upd = $pdo->prepare('UPDATE feeds SET last_fetched_at = :now, last_status = :st, last_error = :err WHERE id = :id');
        $upd->execute([':now' => $now, ':st' => 'error', ':err' => $http['error'], ':id' => $feedId]);
        return ['ok' => false, 'error' => $http['error'], 'count' => 0, 'deleted' => 0];
    }

    $parsed = parse_feed_xml($http['body'], $feed['feed_url']);
    if (!$parsed['ok']) {
        $upd = $pdo->prepare('UPDATE feeds SET last_fetched_at = :now, last_status = :st, last_error = :err WHERE id = :id');
        $upd->execute([':now' => $now, ':st' => 'error', ':err' => $parsed['error'], ':id' => $feedId]);
        return ['ok' => false, 'error' => $parsed['error'], 'count' => 0, 'deleted' => 0];
    }

    $preThumbsStmt = $pdo->prepare("SELECT DISTINCT thumb_file FROM items WHERE feed_id = :id AND thumb_file IS NOT NULL AND thumb_file != ''");
    $preThumbsStmt->execute([':id' => $feedId]);
    $preFeedThumbs = $preThumbsStmt->fetchAll(PDO::FETCH_COLUMN);

    $meta = $parsed['meta'];
    $newTitle = $feed['title'] !== '' ? $feed['title'] : ($meta['title'] ?: get_display_domain($feed['feed_url']));
    $newSiteUrl = $feed['site_url'] !== '' ? $feed['site_url'] : $meta['site_url'];
    $newDesc = $feed['description'] !== '' ? $feed['description'] : $meta['description'];
    $newAuthor = $feed['author'] !== '' ? $feed['author'] : $meta['author'];

    $preparedItems = [];
    $activeGuids = [];
    foreach ($parsed['items'] as $it) {
        $guid = (string)$it['guid'];
        if ($guid === '' || isset($activeGuids[$guid])) {
            continue;
        }
        $activeGuids[$guid] = true;
        $preparedItems[] = [
            'guid' => $guid,
            'title' => $it['title'],
            'link' => $it['link'],
            'author' => $it['author'] !== '' ? $it['author'] : $newAuthor,
            'location' => $it['location'],
            'image_url' => $it['image_url'],
            'thumb_file' => ensure_cached_thumbnail($it['image_url']),
            'published_at' => $it['published_at'],
        ];
    }

    $deletedCount = 0;
    try {
        $pdo->beginTransaction();

        $upd = $pdo->prepare('
            UPDATE feeds
            SET title = :title,
                site_url = :site_url,
                description = :desc,
                author = :author,
                last_fetched_at = :now,
                last_status = :st,
                last_error = NULL
            WHERE id = :id
        ');
        $upd->execute([
            ':title' => $newTitle,
            ':site_url' => $newSiteUrl,
            ':desc' => $newDesc,
            ':author' => $newAuthor,
            ':now' => $now,
            ':st' => 'ok',
            ':id' => $feedId,
        ]);

        $upsert = $pdo->prepare('
            INSERT INTO items (feed_id, guid, title, link, author, location, image_url, thumb_file, published_at)
            VALUES (:feed_id, :guid, :title, :link, :author, :location, :image_url, :thumb_file, :published_at)
            ON CONFLICT(feed_id, guid) DO UPDATE SET
                title = excluded.title,
                link = excluded.link,
                author = excluded.author,
                location = excluded.location,
                image_url = excluded.image_url,
                thumb_file = CASE
                    WHEN items.image_url = excluded.image_url THEN COALESCE(excluded.thumb_file, items.thumb_file)
                    ELSE excluded.thumb_file
                END,
                published_at = excluded.published_at
        ');

        foreach ($preparedItems as $it) {
            $upsert->execute([
                ':feed_id' => $feedId,
                ':guid' => $it['guid'],
                ':title' => $it['title'],
                ':link' => $it['link'],
                ':author' => $it['author'],
                ':location' => $it['location'],
                ':image_url' => $it['image_url'],
                ':thumb_file' => $it['thumb_file'],
                ':published_at' => $it['published_at'],
            ]);
        }

        $guids = array_keys($activeGuids);
        if (empty($guids)) {
            $delStmt = $pdo->prepare('DELETE FROM items WHERE feed_id = ?');
            $delStmt->execute([$feedId]);
        } else {
            $placeholders = implode(',', array_fill(0, count($guids), '?'));
            $delStmt = $pdo->prepare("DELETE FROM items WHERE feed_id = ? AND guid NOT IN ({$placeholders})");
            $delStmt->execute(array_merge([$feedId], $guids));
        }
        $deletedCount = $delStmt->rowCount();

        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Databasefejl ved opdatering af feed.', 'count' => 0, 'deleted' => 0];
    }

    $prunedThumbs = prune_orphan_thumbnails($preFeedThumbs, 60);

    return [
        'ok' => true,
        'error' => '',
        'count' => count($preparedItems),
        'deleted' => $deletedCount,
        'pruned_thumbs' => $prunedThumbs,
    ];
}

/**
 * Opdaterer alle aktive feeds (bruges af cron.php og "Opdater alle" i admin).
 */
function refresh_all_active_feeds(): array {
    $pdo = get_db();
    $feeds = $pdo->query('SELECT id, title FROM feeds WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
    $results = [];
    foreach ($feeds as $f) {
        $res = refresh_single_feed((int)$f['id']);
        $results[] = [
            'id' => (int)$f['id'],
            'title' => $f['title'],
            'ok' => $res['ok'],
            'error' => $res['error'] ?? '',
            'count' => $res['count'] ?? 0,
            'deleted' => $res['deleted'] ?? 0,
        ];
    }
    return $results;
}

/**
 * Letvægts on-demand opdatering af forældede feeds (maks 2 ad gangen med fillås),
 * så siden fungerer uden cronjob på almindelige webhoteller.
 */
function maybe_refresh_stale_feeds(int $maxFeedsPerRequest = 2): void {
    $lockPath = DATA_DIR . '/.refresh.lock';
    $fp = @fopen($lockPath, 'c');
    if (!$fp) {
        return;
    }
    if (!flock($fp, LOCK_EX | LOCK_NB)) {
        fclose($fp);
        return;
    }

    try {
        $pdo = get_db();
        $cutoff = date('Y-m-d H:i:s', time() - (FEED_REFRESH_MINUTES * 60));
        $stmt = $pdo->prepare("
            SELECT id
            FROM feeds
            WHERE is_active = 1
              AND (last_fetched_at IS NULL OR last_fetched_at < :cutoff)
            ORDER BY COALESCE(last_fetched_at, '1970-01-01 00:00:00') ASC
            LIMIT :lim
        ");
        $stmt->bindValue(':cutoff', $cutoff, PDO::PARAM_STR);
        $stmt->bindValue(':lim', $maxFeedsPerRequest, PDO::PARAM_INT);
        $stmt->execute();
        $staleIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        foreach ($staleIds as $fid) {
            refresh_single_feed((int)$fid);
        }
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

/**
 * Sletter ubrugte thumbnails fra cache/thumbs/ (kaldes ved feed-synkronisering og når et feed slettes).
 */
function prune_orphan_thumbnails(array $immediateCandidates = [], int $minAgeSeconds = 0): int {
    if (!is_dir(THUMBS_DIR)) {
        return 0;
    }
    $pdo = get_db();
    $used = $pdo->query("SELECT DISTINCT thumb_file FROM items WHERE thumb_file IS NOT NULL AND thumb_file != ''")->fetchAll(PDO::FETCH_COLUMN);
    $usedSet = array_flip($used);
    $immediateSet = array_flip(array_map('basename', $immediateCandidates));
    $cutoffTime = $minAgeSeconds > 0 ? (time() - $minAgeSeconds) : 0;

    $deleted = 0;
    foreach (glob(THUMBS_DIR . '/*.jpg') ?: [] as $file) {
        $base = basename($file);
        if (!isset($usedSet[$base])) {
            $canDelete = $minAgeSeconds <= 0
                || isset($immediateSet[$base])
                || ((@filemtime($file) ?: 0) < $cutoffTime);
            if ($canDelete && @unlink($file)) {
                $deleted++;
            }
        }
    }
    return $deleted;
}
