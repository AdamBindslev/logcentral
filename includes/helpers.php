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

function get_board_items(int $limit, int $offset, ?string $feedSlug = null): array {
    $pdo = get_db();
    if ($feedSlug !== null && $feedSlug !== '') {
        $stmt = $pdo->prepare("
            SELECT i.*, f.title AS feed_title, f.slug AS feed_slug, f.author AS feed_author, f.site_url AS feed_site_url
            FROM items i
            INNER JOIN feeds f ON f.id = i.feed_id
            WHERE f.is_active = 1 AND f.slug = :slug
            ORDER BY i.published_at DESC, i.id DESC
            LIMIT :lim OFFSET :off
        ");
        $stmt->bindValue(':slug', $feedSlug, PDO::PARAM_STR);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    $stmt = $pdo->prepare("
        SELECT i.*, f.title AS feed_title, f.slug AS feed_slug, f.author AS feed_author, f.site_url AS feed_site_url
        FROM items i
        INNER JOIN feeds f ON f.id = i.feed_id
        WHERE f.is_active = 1
        ORDER BY i.published_at DESC, i.id DESC
        LIMIT :lim OFFSET :off
    ");
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function count_board_items(?string $feedSlug = null): int {
    $pdo = get_db();
    if ($feedSlug !== null && $feedSlug !== '') {
        $stmt = $pdo->prepare("
            SELECT COUNT(i.id)
            FROM items i
            INNER JOIN feeds f ON f.id = i.feed_id
            WHERE f.is_active = 1 AND f.slug = :slug
        ");
        $stmt->execute([':slug' => $feedSlug]);
        return (int)$stmt->fetchColumn();
    }
    return (int)$pdo->query("
        SELECT COUNT(i.id)
        FROM items i
        INNER JOIN feeds f ON f.id = i.feed_id
        WHERE f.is_active = 1
    ")->fetchColumn();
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
