<?php
/**
 * Konfiguration for Logcentral
 */

date_default_timezone_set('Europe/Copenhagen');

// Indlæs lokale indstillinger hvis filen findes (ignoreres af git)
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

// Generelle indstillinger
if (!defined('SITE_TITLE')) define('SITE_TITLE', 'LOGCENTRAL // RSS');
if (!defined('SITE_SUBTITLE')) define('SITE_SUBTITLE', 'Et asocialt socialt medie — samlede fotologs via RSS.');
if (!defined('SITE_DESCRIPTION')) define('SITE_DESCRIPTION', 'Logcentral — fælles analog fotoopslagstavle der samler uafhængige fotologs via RSS.');
if (!defined('SITE_CURATOR')) define('SITE_CURATOR', 'Kurator');

// Valgfri statistik (f.eks. Counter.dev data-id – lad stå tom for ingen tracking)
if (!defined('COUNTER_DEV_ID')) define('COUNTER_DEV_ID', '');

// Link til projektets kildekode i sidens diskrete kolofon (lad stå tom for at skjule)
if (!defined('COLOPHON_REPO_URL')) define('COLOPHON_REPO_URL', 'https://github.com/AdamBindslev/logcentral');

// Stier på serveren
define('BASE_DIR', __DIR__);
define('DATA_DIR', BASE_DIR . '/data');
define('CACHE_DIR', BASE_DIR . '/cache');
define('THUMBS_DIR', CACHE_DIR . '/thumbs');
define('DB_PATH', DATA_DIR . '/logcentral.db');

// Sikkerhedsheaders
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

// URL-detektion (brug fast SITE_URL i config.local.php for maksimal sikkerhed)
if (defined('SITE_URL') && SITE_URL !== '') {
    $parsedSite = parse_url(rtrim(SITE_URL, '/'));
    $basePath = rtrim($parsedSite['path'] ?? '', '/');
    define('BASE_URL', rtrim(SITE_URL, '/'));
} else {
    $trustProxy = defined('TRUST_PROXY_HEADERS') && TRUST_PROXY_HEADERS === true;
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443) ||
        ($trustProxy && !empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') ||
        ($trustProxy && !empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on')
    );
    $protocol = $isHttps ? 'https://' : 'http://';
    $rawHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $host = preg_match('/^[a-zA-Z0-9.-]+(?::\d+)?$/', $rawHost) ? $rawHost : 'localhost';
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $basePath = rtrim($scriptDir, '/');
    if (substr($basePath, -6) === '/admin') {
        $basePath = substr($basePath, 0, -6);
    }
    define('BASE_URL', $protocol . $host . $basePath);
}

define('BASE_PATH', $basePath ?: '');
define('THUMBS_URL', BASE_PATH . '/cache/thumbs');

// Sikkerhed & PIN-kode (bruges KUN første gang databasen oprettes)
if (!defined('DEFAULT_PIN')) define('DEFAULT_PIN', '1234');
define('AUTH_SECRET', 'logcentral_fallback_secret_' . hash('sha256', __DIR__));

// Opslagstavle & cache-indstillinger
if (!defined('POSTS_PER_PAGE')) define('POSTS_PER_PAGE', 24);
if (!defined('FEED_REFRESH_MINUTES')) define('FEED_REFRESH_MINUTES', 30);
if (!defined('MAX_ITEMS_PER_FEED')) define('MAX_ITEMS_PER_FEED', 40);
if (!defined('THUMB_MAX_WIDTH')) define('THUMB_MAX_WIDTH', 800);
if (!defined('THUMB_QUALITY')) define('THUMB_QUALITY', 82);

// Tillad kun eksterne offentlige IP'er ved RSS/billede-hentning (sæt kun til true under lokal test)
if (!defined('ALLOW_LOCAL_FEEDS')) define('ALLOW_LOCAL_FEEDS', false);
