<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/feed_fetcher.php';
require_once __DIR__ . '/includes/layout.php';

// Letvægts automatisk opdatering af forældede feeds (kræver ikke cronjob)
maybe_refresh_stale_feeds(2);

$filterSlug = trim((string)($_GET['fotolog'] ?? ''));
$activeFeed = null;
if ($filterSlug !== '') {
    $activeFeed = get_feed_by_slug($filterSlug);
    if (!$activeFeed) {
        $filterSlug = '';
    }
}

$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * POSTS_PER_PAGE;

$feeds = get_active_feeds_with_stats();
$totalItems = count_board_items($filterSlug !== '' ? $filterSlug : null);
$totalPages = max(1, (int)ceil($totalItems / POSTS_PER_PAGE));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * POSTS_PER_PAGE;
}

$items = get_board_items(POSTS_PER_PAGE, $offset, $filterSlug !== '' ? $filterSlug : null);

$pageTitle = $activeFeed ? $activeFeed['title'] : '';
render_page_start($pageTitle, 'board');
?>

<div class="board-status-bar">
    <div class="board-status-left">
        <?php if ($activeFeed): ?>
            <span>FILTER: <span class="status-accent"><?= h($activeFeed['title']) ?></span></span>
            <span>(<?= $totalItems ?> <?= $totalItems === 1 ? 'foto' : 'fotos' ?>)</span>
            <?php if (!empty($activeFeed['site_url'])): ?>
                <a href="<?= h($activeFeed['site_url']) ?>" target="_blank" rel="noopener" class="filter-reset-link">Besøg fotolog ↗</a>
            <?php endif; ?>
            <a href="<?= h(BASE_PATH) ?>/" class="filter-reset-link">× Vis alle</a>
        <?php else: ?>
            <span>OPSLAGSTAVLE // <span class="status-accent"><?= count($feeds) ?></span> <?= count($feeds) === 1 ? 'FOTOLOG' : 'FOTOLOGS' ?></span>
            <span>· <?= $totalItems ?> <?= $totalItems === 1 ? 'OPSLAG' : 'OPSLAG' ?></span>
        <?php endif; ?>
    </div>

    <?php if (!empty($feeds)): ?>
        <form method="get" action="<?= h(BASE_PATH) ?>/" class="filter-form">
            <label for="fotolog-filter" class="hp-field">Filtrér på fotolog</label>
            <select id="fotolog-filter" name="fotolog" class="filter-select" onchange="this.form.submit()">
                <option value="">Alle fotologs (<?= count($feeds) ?>)</option>
                <?php foreach ($feeds as $f): ?>
                    <option value="<?= h($f['slug']) ?>" <?= $filterSlug === $f['slug'] ? 'selected' : '' ?>>
                        <?= h($f['title']) ?> (<?= (int)$f['item_count'] ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <noscript><button type="submit" class="btn btn-sm">Vis</button></noscript>
        </form>
    <?php endif; ?>
</div>

<?php if (empty($items)): ?>
    <section class="paper-sheet">
        <h2 class="sheet-heading">OPSLAGSTAVLEN ER TOM ENDNU</h2>
        <p class="sheet-lead">
            <?php if ($activeFeed): ?>
                Der er endnu ingen fotoopslag hentet fra <?= h($activeFeed['title']) ?>.
            <?php elseif (empty($feeds)): ?>
                Der er endnu ikke tilknyttet nogen fotologs til opslagstavlen. Når kuratoren tilføjer de første RSS-feeds, dukker billederne automatisk op her.
            <?php else: ?>
                De tilknyttede fotologs har endnu ikke publiceret opslag med billeder.
            <?php endif; ?>
        </p>
        <?php if ($activeFeed): ?>
            <a href="<?= h(BASE_PATH) ?>/" class="btn btn-secondary">← Tilbage til hele opslagstavlen</a>
        <?php elseif (get_setting('allow_submissions', '1') === '1'): ?>
            <a href="<?= h(BASE_PATH) ?>/submit.php" class="btn">Foreslå din fotolog →</a>
        <?php endif; ?>
    </section>
<?php else: ?>
    <section class="pinboard-grid" aria-label="Fotoopslag">
        <?php foreach ($items as $item):
            $imgSrc = get_item_image_src($item);
            $sourceName = $item['feed_title'];
            $authorDisplay = !empty($item['author']) && strcasecmp($item['author'], $sourceName) !== 0
                ? $item['author'] . ' · ' . $sourceName
                : $sourceName;
            $domain = get_display_domain($item['link']);
        ?>
            <article class="photo-card">
                <a href="<?= h($item['link']) ?>" target="_blank" rel="noopener" class="photo-card-link" title="Åbn opslaget hos <?= h($sourceName) ?>">
                    <div class="photo-frame">
                        <img src="<?= h($imgSrc) ?>" alt="<?= h($item['title']) ?>" loading="lazy" decoding="async">
                    </div>
                    <div class="photo-meta">
                        <div class="photo-date-line">
                            <time class="photo-date" datetime="<?= h(date('c', strtotime($item['published_at']))) ?>">
                                <?= h(format_analog_date($item['published_at'])) ?>
                            </time>
                            <?php if (!empty($item['location'])): ?>
                                <span class="photo-location" title="<?= h($item['location']) ?>">⌖ <?= h($item['location']) ?></span>
                            <?php endif; ?>
                        </div>
                        <h2 class="photo-title"><?= h($item['title']) ?></h2>
                    </div>
                </a>
                <div class="photo-source-row">
                    <a href="<?= h(BASE_PATH) ?>/?fotolog=<?= urlencode($item['feed_slug']) ?>" class="photo-source-filter" title="Vis kun opslag fra <?= h($sourceName) ?>">
                        <?= h($authorDisplay) ?>
                    </a>
                    <a href="<?= h($item['link']) ?>" target="_blank" rel="noopener" class="photo-external-cue" title="Åbn på <?= h($domain) ?>">
                        <?= h($domain) ?> ↗
                    </a>
                </div>
            </article>
        <?php endforeach; ?>
    </section>

    <?php if ($totalPages > 1):
        $baseQuery = $filterSlug !== '' ? ('fotolog=' . urlencode($filterSlug) . '&') : '';
    ?>
        <nav class="pagination" aria-label="Sideinddeling">
            <?php if ($page > 1): ?>
                <a href="<?= h(BASE_PATH) ?>/?<?= $baseQuery ?>page=<?= $page - 1 ?>" class="page-btn">← NYERE</a>
            <?php else: ?>
                <span class="page-btn disabled">← NYERE</span>
            <?php endif; ?>

            <span class="page-indicator">SIDE <?= $page ?> AF <?= $totalPages ?></span>

            <?php if ($page < $totalPages): ?>
                <a href="<?= h(BASE_PATH) ?>/?<?= $baseQuery ?>page=<?= $page + 1 ?>" class="page-btn">ÆLDRE →</a>
            <?php else: ?>
                <span class="page-btn disabled">ÆLDRE →</span>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php render_page_end(); ?>
