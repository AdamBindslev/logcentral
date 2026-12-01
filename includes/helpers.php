<?php
/**
 * Hjælpefunktioner til formatering, URL'er og visning
 */

function h(?string $str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function format_site_title_html(string $title): string {
    $parts = explode('//', $title, 2);
    if (count($parts) === 2) {
        return h(trim($parts[0])) . ' <span class="title-slash">//</span> ' . h(trim($parts[1]));
    }
    return h($title);
}

function format_analog_date(string $datetime): string {
    $ts = strtotime($datetime);
    if (!$ts) {
        return '';
    }
    return date('Y.m.d', $ts);
}

function format_iso_date(string $datetime): string {
    $ts = strtotime($datetime);
    if (!$ts) {
        return '';
    }
    return date('Y-m-d', $ts);
}

function format_danish_month(int $year, int $month): string {
    $months = [
        1 => 'januar', 2 => 'februar', 3 => 'marts', 4 => 'april',
        5 => 'maj', 6 => 'juni', 7 => 'juli', 8 => 'august',
        9 => 'september', 10 => 'oktober', 11 => 'november', 12 => 'december',
    ];
    $m = $months[$month] ?? sprintf('%02d', $month);
    return $m . ' ' . $year;
}

function format_danish_month_short(int $year, int $month): string {
    $months = [
        1 => 'jan.', 2 => 'feb.', 3 => 'mar.', 4 => 'apr.',
        5 => 'maj', 6 => 'jun.', 7 => 'jul.', 8 => 'aug.',
        9 => 'sep.', 10 => 'okt.', 11 => 'nov.', 12 => 'dec.',
    ];
    $m = $months[$month] ?? sprintf('%02d', $month);
    return $m . ' ' . $year;
}

function parse_date_filter(?string $raw): ?array {
    $raw = trim((string)$raw);
    if ($raw === '') {
        return null;
    }

    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
        $y = (int)$m[1];
        $mo = (int)$m[2];
        $d = (int)$m[3];
        if ($y >= 1970 && $y <= 2100 && checkdate($mo, $d, $y)) {
            $ymd = sprintf('%04d-%02d-%02d', $y, $mo, $d);
            return [
                'type' => 'day',
                'value' => $ymd,
                'start' => $ymd . ' 00:00:00',
                'end' => $ymd . ' 23:59:59',
                'year' => $y,
                'month' => $mo,
                'day' => $d,
            ];
        }
        return null;
    }

    if (preg_match('/^(\d{4})-(\d{2})$/', $raw, $m)) {
        $y = (int)$m[1];
        $mo = (int)$m[2];
        if ($y >= 1970 && $y <= 2100 && $mo >= 1 && $mo <= 12) {
            $ym = sprintf('%04d-%02d', $y, $mo);
            $lastDay = (int)date('t', mktime(0, 0, 0, $mo, 1, $y));
            return [
                'type' => 'month',
                'value' => $ym,
                'start' => $ym . '-01 00:00:00',
                'end' => sprintf('%s-%02d 23:59:59', $ym, $lastDay),
                'year' => $y,
                'month' => $mo,
            ];
        }
        return null;
    }

    return null;
}

function build_board_url(array $params = []): string {
    $clean = [];
    foreach ($params as $k => $v) {
        if ($v === null || $v === '' || ($k === 'page' && (int)$v <= 1)) {
            continue;
        }
        $clean[$k] = $v;
    }
    $qs = http_build_query($clean);
    return BASE_PATH . '/' . ($qs !== '' ? '?' . $qs : '');
}

function format_danish_date(string $datetime): string {
    $ts = strtotime($datetime);
    if (!$ts) {
        return '';
    }
    $months = [
        1 => 'jan.', 2 => 'feb.', 3 => 'mar.', 4 => 'apr.',
        5 => 'maj', 6 => 'jun.', 7 => 'jul.', 8 => 'aug.',
        9 => 'sep.', 10 => 'okt.', 11 => 'nov.', 12 => 'dec.',
    ];
    $d = (int)date('j', $ts);
    $m = $months[(int)date('n', $ts)] ?? date('m', $ts);
    $y = date('Y', $ts);
    return sprintf('%d. %s %s', $d, $m, $y);
}

function format_relative_time(?string $datetime): string {
    if (!$datetime) {
        return 'Aldrig';
    }
    $ts = strtotime($datetime);
    if (!$ts) {
        return 'Ukendt';
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return 'Lige nu';
    }
    if ($diff < 3600) {
        $m = (int)floor($diff / 60);
        return $m . ' min. siden';
    }
    if ($diff < 86400) {
        $h = (int)floor($diff / 3600);
        return $h . ' t. siden';
    }
    $d = (int)floor($diff / 86400);
    if ($d === 1) {
        return '1 dag siden';
    }
    if ($d < 30) {
        return $d . ' dage siden';
    }
    return format_analog_date($datetime);
}

function slugify(string $text): string {
    $map = [
        'æ' => 'ae', 'ø' => 'oe', 'å' => 'aa',
        'Æ' => 'ae', 'Ø' => 'oe', 'Å' => 'aa',
    ];
    $text = strtr($text, $map);
    $text = strtolower($text);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim((string)$text, '-');
    return $text !== '' ? $text : 'fotolog';
}

function unique_feed_slug(string $base, ?int $excludeId = null): string {
    $pdo = get_db();
    $slug = slugify($base);
    $candidate = $slug;
    $i = 2;
    while (true) {
        if ($excludeId !== null) {
            $stmt = $pdo->prepare('SELECT id FROM feeds WHERE slug = :s AND id != :id LIMIT 1');
            $stmt->execute([':s' => $candidate, ':id' => $excludeId]);
        } else {
            $stmt = $pdo->prepare('SELECT id FROM feeds WHERE slug = :s LIMIT 1');
            $stmt->execute([':s' => $candidate]);
        }
        if ($stmt->fetch() === false) {
            return $candidate;
        }
        $candidate = $slug . '-' . $i;
        $i++;
    }
}

function get_client_ip_hash(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return hash('sha256', $ip . '|' . AUTH_SECRET);
}

function get_item_image_src(array $item): string {
    if (!empty($item['thumb_file'])) {
        $fullPath = THUMBS_DIR . '/' . basename($item['thumb_file']);
        if (is_file($fullPath)) {
            return THUMBS_URL . '/' . rawurlencode(basename($item['thumb_file']));
        }
    }
    return (string)($item['image_url'] ?? '');
}

function get_display_domain(string $url): string {
    $host = parse_url($url, PHP_URL_HOST);
    if (!$host) {
        return $url;
    }
    return preg_replace('/^www\./i', '', $host);
}

function is_safe_http_url(string $url): bool {
    $url = trim($url);
    if ($url === '' || strlen($url) > 2048) {
        return false;
    }
    $parts = parse_url($url);
    if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
        return false;
    }
    $scheme = strtolower($parts['scheme']);
    return $scheme === 'http' || $scheme === 'https';
}

function get_active_feeds_with_stats(): array {
    $pdo = get_db();
    $sql = "
        SELECT f.*,
               COUNT(i.id) AS item_count,
               MAX(i.published_at) AS latest_item_at
        FROM feeds f
        LEFT JOIN items i ON i.feed_id = f.id
        WHERE f.is_active = 1
        GROUP BY f.id
        ORDER BY COALESCE(MAX(i.published_at), f.created_at) DESC, f.title ASC
    ";
    return $pdo->query($sql)->fetchAll();
}

function get_board_items(int $limit, int $offset, ?string $feedSlug = null, ?array $dateFilter = null): array {
    $pdo = get_db();
    $where = ['f.is_active = 1'];
    $params = [];

    if ($feedSlug !== null && $feedSlug !== '') {
        $where[] = 'f.slug = :slug';
        $params[':slug'] = $feedSlug;
    }
    if ($dateFilter !== null) {
        $where[] = 'i.published_at BETWEEN :date_start AND :date_end';
        $params[':date_start'] = $dateFilter['start'];
        $params[':date_end'] = $dateFilter['end'];
    }

    $sql = "
        SELECT i.*, f.title AS feed_title, f.slug AS feed_slug, f.author AS feed_author, f.site_url AS feed_site_url
        FROM items i
        INNER JOIN feeds f ON f.id = i.feed_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY i.published_at DESC, i.id DESC
        LIMIT :lim OFFSET :off
    ";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function count_board_items(?string $feedSlug = null, ?array $dateFilter = null): int {
    $pdo = get_db();
    $where = ['f.is_active = 1'];
    $params = [];

    if ($feedSlug !== null && $feedSlug !== '') {
        $where[] = 'f.slug = :slug';
        $params[':slug'] = $feedSlug;
    }
    if ($dateFilter !== null) {
        $where[] = 'i.published_at BETWEEN :date_start AND :date_end';
        $params[':date_start'] = $dateFilter['start'];
        $params[':date_end'] = $dateFilter['end'];
    }

    $sql = "
        SELECT COUNT(i.id)
        FROM items i
        INNER JOIN feeds f ON f.id = i.feed_id
        WHERE " . implode(' AND ', $where);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

function count_board_feed_sources(?string $feedSlug = null, ?array $dateFilter = null): int {
    $pdo = get_db();
    $where = ['f.is_active = 1'];
    $params = [];

    if ($feedSlug !== null && $feedSlug !== '') {
        $where[] = 'f.slug = :slug';
        $params[':slug'] = $feedSlug;
    }
    if ($dateFilter !== null) {
        $where[] = 'i.published_at BETWEEN :date_start AND :date_end';
        $params[':date_start'] = $dateFilter['start'];
        $params[':date_end'] = $dateFilter['end'];
    }

    $sql = "
        SELECT COUNT(DISTINCT i.feed_id)
        FROM items i
        INNER JOIN feeds f ON f.id = i.feed_id
        WHERE " . implode(' AND ', $where);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

function get_adjacent_active_dates(string $dateYmd, ?string $feedSlug = null): array {
    $pdo = get_db();
    $feedWhere = '';
    $baseParams = [];
    if ($feedSlug !== null && $feedSlug !== '') {
        $feedWhere = ' AND f.slug = :slug';
        $baseParams[':slug'] = $feedSlug;
    }

    $stmtPrev = $pdo->prepare("
        SELECT MAX(substr(i.published_at, 1, 10))
        FROM items i
        INNER JOIN feeds f ON f.id = i.feed_id
        WHERE f.is_active = 1{$feedWhere} AND i.published_at < :day_start
    ");
    $stmtPrev->execute(array_merge($baseParams, [':day_start' => $dateYmd . ' 00:00:00']));
    $prev = $stmtPrev->fetchColumn();

    $stmtNext = $pdo->prepare("
        SELECT MIN(substr(i.published_at, 1, 10))
        FROM items i
        INNER JOIN feeds f ON f.id = i.feed_id
        WHERE f.is_active = 1{$feedWhere} AND i.published_at > :day_end
    ");
    $stmtNext->execute(array_merge($baseParams, [':day_end' => $dateYmd . ' 23:59:59']));
    $next = $stmtNext->fetchColumn();

    return [
        'prev' => is_string($prev) && $prev !== '' ? $prev : null,
        'next' => is_string($next) && $next !== '' ? $next : null,
    ];
}

function get_archive_months(?string $feedSlug = null): array {
    $pdo = get_db();
    $where = ['f.is_active = 1', "length(i.published_at) >= 7"];
    $params = [];

    if ($feedSlug !== null && $feedSlug !== '') {
        $where[] = 'f.slug = :slug';
        $params[':slug'] = $feedSlug;
    }

    $sql = "
        SELECT substr(i.published_at, 1, 7) AS ym,
               COUNT(i.id) AS item_count,
               COUNT(DISTINCT i.feed_id) AS feed_count
        FROM items i
        INNER JOIN feeds f ON f.id = i.feed_id
        WHERE " . implode(' AND ', $where) . "
        GROUP BY ym
        ORDER BY ym DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $months = [];
    foreach ($rows as $row) {
        if (preg_match('/^(\d{4})-(\d{2})$/', (string)$row['ym'], $m)) {
            $months[] = [
                'ym' => (string)$row['ym'],
                'year' => (int)$m[1],
                'month' => (int)$m[2],
                'item_count' => (int)$row['item_count'],
                'feed_count' => (int)$row['feed_count'],
            ];
        }
    }
    return $months;
}

function get_archive_month_days(int $year, int $month, ?string $feedSlug = null): array {
    $pdo = get_db();
    $ym = sprintf('%04d-%02d', $year, $month);
    $lastDay = (int)date('t', mktime(0, 0, 0, $month, 1, $year));

    $where = [
        'f.is_active = 1',
        'i.published_at BETWEEN :start AND :end',
    ];
    $params = [
        ':start' => $ym . '-01 00:00:00',
        ':end' => sprintf('%s-%02d 23:59:59', $ym, $lastDay),
    ];

    if ($feedSlug !== null && $feedSlug !== '') {
        $where[] = 'f.slug = :slug';
        $params[':slug'] = $feedSlug;
    }

    $sql = "
        SELECT substr(i.published_at, 1, 10) AS day_ymd,
               COUNT(i.id) AS item_count,
               COUNT(DISTINCT i.feed_id) AS feed_count
        FROM items i
        INNER JOIN feeds f ON f.id = i.feed_id
        WHERE " . implode(' AND ', $where) . "
        GROUP BY day_ymd
        ORDER BY day_ymd ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $days = [];
    foreach ($stmt->fetchAll() as $row) {
        $days[(string)$row['day_ymd']] = [
            'item_count' => (int)$row['item_count'],
            'feed_count' => (int)$row['feed_count'],
        ];
    }
    return $days;
}

function get_feed_by_slug(string $slug): ?array {
    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT * FROM feeds WHERE slug = :s AND is_active = 1 LIMIT 1');
    $stmt->execute([':s' => $slug]);
    $row = $stmt->fetch();
    return $row !== false ? $row : null;
}

function get_effective_site_title(): string {
    $t = trim(get_setting('site_title', SITE_TITLE));
    return $t !== '' ? $t : SITE_TITLE;
}

function get_effective_site_subtitle(): string {
    return trim(get_setting('site_subtitle', SITE_SUBTITLE));
}
