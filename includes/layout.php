<?php
/**
 * Fælles analogt layout (header, navigation og diskret kolofon)
 * Indeholder bevidst INGEN offentlige links til /admin/.
 */

function render_page_start(string $pageTitle, string $activeNav = 'board', ?string $metaDescription = null): void {
    $siteTitle = get_effective_site_title();
    $siteSubtitle = get_effective_site_subtitle();
    $desc = $metaDescription ?? SITE_DESCRIPTION;
    $fullTitle = $pageTitle !== '' ? ($pageTitle . ' — ' . $siteTitle) : $siteTitle;
    $allowSubmissions = get_setting('allow_submissions', '1') === '1';
    ?>
<!DOCTYPE html>
<html lang="da">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($fullTitle) ?></title>
    <meta name="description" content="<?= h($desc) ?>">
    <link rel="icon" type="image/svg+xml" href="<?= h(BASE_PATH) ?>/assets/icons/favicon.svg">
    <link rel="alternate" type="application/rss+xml" title="<?= h($siteTitle) ?> (RSS)" href="<?= h(BASE_URL) ?>/rss.php">
    <link rel="stylesheet" href="<?= h(BASE_PATH) ?>/assets/css/style.css?v=1">
    <?php if (COUNTER_DEV_ID !== ''): ?>
        <script src="https://cdn.counter.dev/script.js" data-id="<?= h(COUNTER_DEV_ID) ?>" data-utcoffset="1"></script>
    <?php endif; ?>
</head>
<body>
    <div class="site-container">
        <div class="board-wrapper">
            <div class="board-content">
                <header class="site-header">
                    <div class="header-rule-top" aria-hidden="true"></div>
                    <div class="site-header-inner">
                        <div class="header-brand">
                            <h1 class="site-title">
                                <a href="<?= h(BASE_PATH) ?>/"><?= format_site_title_html($siteTitle) ?></a>
                            </h1>
                            <?php if ($siteSubtitle !== ''): ?>
                                <p class="site-subtitle"><?= h($siteSubtitle) ?></p>
                            <?php endif; ?>
                        </div>
                        <nav class="site-nav" aria-label="Hovednavigation">
                            <a href="<?= h(BASE_PATH) ?>/" class="<?= $activeNav === 'board' ? 'active' : '' ?>">OPSLAGSTAVLE</a>
                            <a href="<?= h(BASE_PATH) ?>/directory.php" class="<?= $activeNav === 'directory' ? 'active' : '' ?>">VEJVISER</a>
                            <?php if ($allowSubmissions): ?>
                                <a href="<?= h(BASE_PATH) ?>/submit.php" class="<?= $activeNav === 'submit' ? 'active' : '' ?>">FORESLÅ FOTOLOG</a>
                            <?php endif; ?>
                            <a href="<?= h(BASE_PATH) ?>/rss.php" title="Samlet RSS-feed">RSS</a>
                            <a href="<?= h(BASE_PATH) ?>/opml.php" title="Download OPML til din RSS-læser">OPML</a>
                        </nav>
                    </div>
                    <div class="header-rule-bottom" aria-hidden="true"></div>
                </header>
                <main>
    <?php
}

function render_page_end(): void {
    ?>
                </main>
                <footer class="site-footer">
                    <div class="footer-rule" aria-hidden="true"></div>
                    <div class="footer-inner">
                        <div class="footer-colophon">
                            ET ASOCIALT SOCIALT MEDIE // ALLE BILLEDER TILHØRER DE ENKELTE FOTOGRAFER
                        </div>
                        <div class="footer-links">
                            <a href="<?= h(BASE_PATH) ?>/rss.php">RSS 2.0</a>
                            <span aria-hidden="true">·</span>
                            <a href="<?= h(BASE_PATH) ?>/opml.php">OPML</a>
                            <?php if (COLOPHON_REPO_URL !== ''): ?>
                                <span aria-hidden="true">·</span>
                                <a href="<?= h(COLOPHON_REPO_URL) ?>" target="_blank" rel="noopener">KILDEKODE</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </footer>
            </div>
        </div>
    </div>
</body>
</html>
    <?php
}
