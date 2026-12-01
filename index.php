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

$dateFilter = parse_date_filter($_GET['dato'] ?? null);
$isDayView = ($dateFilter !== null && $dateFilter['type'] === 'day');
$isMonthView = ($dateFilter !== null && $dateFilter['type'] === 'month');

$feeds = get_active_feeds_with_stats();
$totalItems = count_board_items($filterSlug !== '' ? $filterSlug : null, $dateFilter);

if ($isDayView) {
    $page = 1;
    $totalPages = 1;
    $items = get_board_items(200, 0, $filterSlug !== '' ? $filterSlug : null, $dateFilter);
    $daySourceCount = count_board_feed_sources($filterSlug !== '' ? $filterSlug : null, $dateFilter);
    $adjacentDates = get_adjacent_active_dates($dateFilter['value'], $filterSlug !== '' ? $filterSlug : null);
} else {
    $page = max(1, (int)($_GET['page'] ?? 1));
    $totalPages = max(1, (int)ceil($totalItems / POSTS_PER_PAGE));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * POSTS_PER_PAGE;
    $items = get_board_items(POSTS_PER_PAGE, $offset, $filterSlug !== '' ? $filterSlug : null, $dateFilter);
    $daySourceCount = 0;
    $adjacentDates = ['prev' => null, 'next' => null];
}

$titleParts = [];
if ($isDayView) {
    $titleParts[] = format_danish_date($dateFilter['value']);
} elseif ($isMonthView) {
    $titleParts[] = ucfirst(format_danish_month($dateFilter['year'], $dateFilter['month']));
}
if ($activeFeed) {
    $titleParts[] = $activeFeed['title'];
}
$pageTitle = implode(' · ', $titleParts);

render_page_start($pageTitle, 'board');
?>

<div class="board-status-bar">
    <div class="board-status-left">
        <?php if ($isDayView): ?>
            <span>DATO: <span class="status-accent"><?= h(format_danish_date($dateFilter['value'])) ?></span></span>
            <?php if ($activeFeed): ?>
                <span>· <span class="status-accent"><?= h($activeFeed['title']) ?></span></span>
            <?php endif; ?>
            <span>(<?= $totalItems ?> <?= $totalItems === 1 ? 'foto' : 'fotos' ?><?php if (!$activeFeed && $daySourceCount > 0): ?> · <?= $daySourceCount ?> <?= $daySourceCount === 1 ? 'fotolog' : 'fotologs' ?><?php endif; ?>)</span>
            <a href="<?= h(BASE_PATH) ?>/archive.php?maaned=<?= urlencode(substr($dateFilter['value'], 0, 7)) ?><?= $filterSlug !== '' ? '&fotolog=' . urlencode($filterSlug) : '' ?>" class="filter-reset-link">Kalender</a>
            <?php if ($activeFeed): ?>
                <a href="<?= h(build_board_url(['dato' => $dateFilter['value']])) ?>" class="filter-reset-link">× Alle på dagen</a>
            <?php endif; ?>
            <a href="<?= h(BASE_PATH) ?>/" class="filter-reset-link">× Vis alle</a>
        <?php elseif ($isMonthView): ?>
            <span>MÅNED: <span class="status-accent"><?= h(ucfirst(format_danish_month($dateFilter['year'], $dateFilter['month']))) ?></span></span>
            <?php if ($activeFeed): ?>
                <span>· <span class="status-accent"><?= h($activeFeed['title']) ?></span></span>
            <?php endif; ?>
            <span>(<?= $totalItems ?> <?= $totalItems === 1 ? 'foto' : 'fotos' ?>)</span>
            <a href="<?= h(BASE_PATH) ?>/archive.php?maaned=<?= urlencode($dateFilter['value']) ?><?= $filterSlug !== '' ? '&fotolog=' . urlencode($filterSlug) : '' ?>" class="filter-reset-link">Kalender</a>
            <a href="<?= h(BASE_PATH) ?>/" class="filter-reset-link">× Vis alle</a>
        <?php elseif ($activeFeed): ?>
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

    <div class="board-status-controls">
        <?php if (!empty($items)): ?>
            <div class="size-switcher" role="group" aria-label="Billedstørrelse">
                <button type="button" class="size-btn size-btn-large" data-size="large" aria-pressed="false" title="Store billeder">STOR</button>
                <button type="button" class="size-btn active" data-size="normal" aria-pressed="true" title="Normal størrelse">NORMAL</button>
                <button type="button" class="size-btn" data-size="compact" aria-pressed="false" title="Kompakt visning">KOMPAKT</button>
            </div>
        <?php endif; ?>

        <?php if (!empty($feeds)): ?>
            <form method="get" action="<?= h(BASE_PATH) ?>/" class="filter-form">
                <?php if ($dateFilter !== null): ?>
                    <input type="hidden" name="dato" value="<?= h($dateFilter['value']) ?>">
                <?php endif; ?>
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
</div>

<?php if (empty($items)): ?>
    <section class="paper-sheet">
        <h2 class="sheet-heading">
            <?php if ($isDayView): ?>
                INGEN FOTOS DEN <?= h(mb_strtoupper(format_danish_date($dateFilter['value']), 'UTF-8')) ?>
            <?php elseif ($isMonthView): ?>
                INGEN FOTOS I <?= h(mb_strtoupper(format_danish_month($dateFilter['year'], $dateFilter['month']), 'UTF-8')) ?>
            <?php else: ?>
                OPSLAGSTAVLEN ER TOM ENDNU
            <?php endif; ?>
        </h2>
        <p class="sheet-lead">
            <?php if ($isDayView && $activeFeed): ?>
                Der er ingen fotoopslag fra <?= h($activeFeed['title']) ?> denne dato.
            <?php elseif ($isDayView): ?>
                Der er ingen fotoopslag registreret på opslagstavlen denne dato.
            <?php elseif ($isMonthView): ?>
                Der er ingen fotoopslag registreret for den valgte måned.
            <?php elseif ($activeFeed): ?>
                Der er endnu ingen fotoopslag hentet fra <?= h($activeFeed['title']) ?>.
            <?php elseif (empty($feeds)): ?>
                Der er endnu ikke tilknyttet nogen fotologs til opslagstavlen. Når kuratoren tilføjer de første RSS-feeds, dukker billederne automatisk op her.
            <?php else: ?>
                De tilknyttede fotologs har endnu ikke publiceret opslag med billeder.
            <?php endif; ?>
        </p>
        <div class="inline-actions">
            <?php if ($dateFilter !== null): ?>
                <a href="<?= h(BASE_PATH) ?>/archive.php?maaned=<?= urlencode(substr($dateFilter['value'], 0, 7)) ?><?= $filterSlug !== '' ? '&fotolog=' . urlencode($filterSlug) : '' ?>" class="btn">← Tilbage til arkiv</a>
                <a href="<?= h(BASE_PATH) ?>/" class="btn btn-secondary">Vis hele opslagstavlen</a>
            <?php elseif ($activeFeed): ?>
                <a href="<?= h(BASE_PATH) ?>/" class="btn btn-secondary">← Tilbage til hele opslagstavlen</a>
            <?php elseif (get_setting('allow_submissions', '1') === '1'): ?>
                <a href="<?= h(BASE_PATH) ?>/submit.php" class="btn">Foreslå din fotolog →</a>
            <?php endif; ?>
        </div>
    </section>
<?php else: ?>
    <section id="pinboard-grid" class="pinboard-grid" data-size="normal" aria-label="Fotoopslag">
        <?php foreach ($items as $item):
            $imgSrc = get_item_image_src($item);
            $sourceName = $item['feed_title'];
            $authorDisplay = !empty($item['author']) && strcasecmp($item['author'], $sourceName) !== 0
                ? $item['author'] . ' · ' . $sourceName
                : $sourceName;
            $domain = get_display_domain($item['link']);
            $itemDateIso = format_iso_date($item['published_at']);
            $itemDateUrl = $itemDateIso !== ''
                ? build_board_url(['dato' => $itemDateIso, 'fotolog' => $filterSlug !== '' ? $filterSlug : null])
                : '';
            $sourceFilterUrl = build_board_url([
                'fotolog' => $item['feed_slug'],
                'dato' => $dateFilter !== null ? $dateFilter['value'] : null,
            ]);
        ?>
            <article class="photo-card">
                <a href="<?= h($item['link']) ?>" target="_blank" rel="noopener" class="photo-frame-link" title="Åbn opslaget hos <?= h($sourceName) ?>">
                    <div class="photo-frame">
                        <img src="<?= h($imgSrc) ?>" alt="<?= h($item['title']) ?>" loading="lazy" decoding="async">
                    </div>
                </a>
                <div class="photo-meta">
                    <div class="photo-date-line">
                        <?php if ($itemDateUrl !== ''): ?>
                            <a href="<?= h($itemDateUrl) ?>" class="photo-date" title="Se alle fotos fra <?= h(format_danish_date($item['published_at'])) ?>">
                                <time datetime="<?= h(date('c', strtotime($item['published_at']))) ?>">
                                    <?= h(format_analog_date($item['published_at'])) ?>
                                </time>
                            </a>
                        <?php else: ?>
                            <time class="photo-date" datetime="<?= h(date('c', strtotime($item['published_at']))) ?>">
                                <?= h(format_analog_date($item['published_at'])) ?>
                            </time>
                        <?php endif; ?>
                        <?php if (!empty($item['location'])): ?>
                            <span class="photo-location" title="<?= h($item['location']) ?>">⌖ <?= h($item['location']) ?></span>
                        <?php endif; ?>
                    </div>
                    <h2 class="photo-title">
                        <a href="<?= h($item['link']) ?>" target="_blank" rel="noopener" class="photo-title-link" title="Åbn opslaget hos <?= h($sourceName) ?>">
                            <?= h($item['title']) ?>
                        </a>
                    </h2>
                </div>
                <div class="photo-source-row">
                    <a href="<?= h($sourceFilterUrl) ?>" class="photo-source-filter" title="Vis kun opslag fra <?= h($sourceName) ?>">
                        <?= h($authorDisplay) ?>
                    </a>
                    <a href="<?= h($item['link']) ?>" target="_blank" rel="noopener" class="photo-external-cue" title="Åbn på <?= h($domain) ?>">
                        <?= h($domain) ?> ↗
                    </a>
                </div>
            </article>
        <?php endforeach; ?>
    </section>

    <script>
    (function () {
        var KEY = 'logcentral_board_size';
        var VALID = { large: true, normal: true, compact: true };
        var grid = document.getElementById('pinboard-grid');
        var buttons = document.querySelectorAll('.size-switcher .size-btn');
        if (!grid || !buttons.length) return;

        function isMobile() {
            return window.matchMedia && window.matchMedia('(max-width: 640px)').matches;
        }

        function applySize(rawSize, persist) {
            var size = VALID[rawSize] ? rawSize : 'normal';
            grid.setAttribute('data-size', size);
            var visualActive = (isMobile() && size === 'large') ? 'normal' : size;
            for (var i = 0; i < buttons.length; i++) {
                var active = buttons[i].getAttribute('data-size') === visualActive;
                buttons[i].classList.toggle('active', active);
                buttons[i].setAttribute('aria-pressed', active ? 'true' : 'false');
            }
            if (persist) {
                try { localStorage.setItem(KEY, size); } catch (e) {}
            }
        }

        var saved = 'normal';
        try {
            var stored = localStorage.getItem(KEY);
            if (stored && VALID[stored]) saved = stored;
        } catch (e) {}
        applySize(saved, false);

        for (var i = 0; i < buttons.length; i++) {
            buttons[i].addEventListener('click', function () {
                applySize(this.getAttribute('data-size'), true);
            });
        }

        if (window.matchMedia) {
            var mq = window.matchMedia('(max-width: 640px)');
            var onChange = function () { applySize(grid.getAttribute('data-size'), false); };
            if (mq.addEventListener) mq.addEventListener('change', onChange);
            else if (mq.addListener) mq.addListener(onChange);
        }
    })();
    </script>
<?php endif; ?>

<?php if ($isDayView): ?>
    <nav class="pagination day-nav" aria-label="Dag-navigation">
        <?php if ($adjacentDates['prev'] !== null): ?>
            <a href="<?= h(build_board_url(['dato' => $adjacentDates['prev'], 'fotolog' => $filterSlug !== '' ? $filterSlug : null])) ?>" class="page-btn">
                ← <?= h(format_danish_date($adjacentDates['prev'])) ?>
            </a>
        <?php else: ?>
            <span class="page-btn disabled">← ÆLDRE DAG</span>
        <?php endif; ?>

        <a href="<?= h(BASE_PATH) ?>/archive.php?maaned=<?= urlencode(substr($dateFilter['value'], 0, 7)) ?><?= $filterSlug !== '' ? '&fotolog=' . urlencode($filterSlug) : '' ?>" class="page-indicator day-nav-archive-link">
            TILBAGE TIL KALENDER
        </a>

        <?php if ($adjacentDates['next'] !== null): ?>
            <a href="<?= h(build_board_url(['dato' => $adjacentDates['next'], 'fotolog' => $filterSlug !== '' ? $filterSlug : null])) ?>" class="page-btn">
                <?= h(format_danish_date($adjacentDates['next'])) ?> →
            </a>
        <?php else: ?>
            <span class="page-btn disabled">NYERE DAG →</span>
        <?php endif; ?>
    </nav>
<?php elseif ($totalPages > 1): ?>
    <nav class="pagination" aria-label="Sideinddeling">
        <?php if ($page > 1): ?>
            <a href="<?= h(build_board_url(['fotolog' => $filterSlug !== '' ? $filterSlug : null, 'dato' => $dateFilter !== null ? $dateFilter['value'] : null, 'page' => $page - 1])) ?>" class="page-btn">← NYERE</a>
        <?php else: ?>
            <span class="page-btn disabled">← NYERE</span>
        <?php endif; ?>

        <span class="page-indicator">SIDE <?= $page ?> AF <?= $totalPages ?></span>

        <?php if ($page < $totalPages): ?>
            <a href="<?= h(build_board_url(['fotolog' => $filterSlug !== '' ? $filterSlug : null, 'dato' => $dateFilter !== null ? $dateFilter['value'] : null, 'page' => $page + 1])) ?>" class="page-btn">ÆLDRE →</a>
        <?php else: ?>
            <span class="page-btn disabled">ÆLDRE →</span>
        <?php endif; ?>
    </nav>
<?php endif; ?>

<?php render_page_end(); ?>
