<?php
/**
 * Server-tjek for Logcentral (kræver admin-login)
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

if (!is_admin_logged_in()) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Log ind på /admin/ først for at køre server-tjek.";
    exit;
}

$checks = [
    'PHP 8.0+' => [
        'ok' => version_compare(PHP_VERSION, '8.0.0', '>='),
        'detail' => 'Installeret: ' . PHP_VERSION,
    ],
    'PDO SQLite (pdo_sqlite)' => [
        'ok' => extension_loaded('pdo_sqlite'),
        'detail' => extension_loaded('pdo_sqlite') ? 'Aktiveret' : 'Mangler — kræves til databasen',
    ],
    'SimpleXML & libxml' => [
        'ok' => extension_loaded('simplexml') && extension_loaded('libxml'),
        'detail' => extension_loaded('simplexml') ? 'Aktiveret' : 'Mangler — kræves til RSS/Atom-parsing',
    ],
    'cURL eller allow_url_fopen' => [
        'ok' => function_exists('curl_init') || (bool)ini_get('allow_url_fopen'),
        'detail' => function_exists('curl_init') ? 'cURL aktiveret (anbefalet)' : ((bool)ini_get('allow_url_fopen') ? 'allow_url_fopen aktiveret' : 'Ingen HTTP-klient tilgængelig'),
    ],
    'GD-udvidelse (lokal thumbnail-cache)' => [
        'ok' => extension_loaded('gd') && function_exists('imagecreatefromstring'),
        'detail' => extension_loaded('gd') ? 'Aktiveret (thumbnails caches lokalt)' : 'Mangler — falder tilbage til eksterne billeder',
    ],
    'Skriveadgang til data/' => [
        'ok' => is_dir(DATA_DIR) && is_writable(DATA_DIR),
        'detail' => DATA_DIR,
    ],
    'Skriveadgang til cache/thumbs/' => [
        'ok' => is_dir(THUMBS_DIR) && is_writable(THUMBS_DIR),
        'detail' => THUMBS_DIR,
    ],
];
?>
<!DOCTYPE html>
<html lang="da">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Server-tjek — Logcentral</title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/svg+xml" href="<?= h(BASE_PATH) ?>/assets/icons/favicon.svg">
    <link rel="stylesheet" href="<?= h(BASE_PATH) ?>/assets/css/style.css?v=1">
</head>
<body>
    <div class="site-container-narrow">
        <div class="board-wrapper">
            <section class="paper-sheet" style="margin-bottom:0;">
                <h1 class="sheet-heading">SERVER-TJEK // DIAGNOSTIK</h1>
                <p class="sheet-lead">Kontrol af serverkrav og skriverettigheder for Logcentral.</p>

                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Krav</th>
                            <th>Status</th>
                            <th>Detaljer</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($checks as $label => $c): ?>
                            <tr>
                                <td><strong><?= h($label) ?></strong></td>
                                <td>
                                    <?php if ($c['ok']): ?>
                                        <span class="badge badge-ok">OK</span>
                                    <?php else: ?>
                                        <span class="badge badge-err">FEJL</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= h($c['detail']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <p style="margin-top:1.5rem;">
                    <a href="<?= h(BASE_PATH) ?>/admin/" class="btn btn-secondary">← Tilbage til Admin</a>
                </p>
            </section>
        </div>
    </div>
</body>
</html>
