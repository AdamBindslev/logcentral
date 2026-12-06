<?php
/**
 * Cron-script til baggrundsopdatering af alle aktive RSS-feeds.
 * Kan køres via CLI (`php cron.php`) eller HTTP (`cron.php?token=...`).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/feed_fetcher.php';

$isCli = PHP_SAPI === 'cli';

if (!$isCli) {
    $expectedToken = get_setting('cron_token', '');
    $givenToken = (string)($_GET['token'] ?? '');
    if ($expectedToken === '' || !hash_equals($expectedToken, $givenToken)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "403 Forbidden\n";
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
}

$results = refresh_all_active_feeds();
$okCount = 0;
$errCount = 0;

foreach ($results as $r) {
    if ($r['ok']) {
        $okCount++;
        $deleted = (int)($r['deleted'] ?? 0);
        if ($deleted > 0) {
            echo sprintf("[OK] %s (%d opslag, %d slettet)\n", $r['title'], $r['count'], $deleted);
        } else {
            echo sprintf("[OK] %s (%d opslag)\n", $r['title'], $r['count']);
        }
    } else {
        $errCount++;
        echo sprintf("[FEJL] %s: %s\n", $r['title'], $r['error']);
    }
}

echo sprintf("Færdig: %d OK, %d fejl.\n", $okCount, $errCount);
