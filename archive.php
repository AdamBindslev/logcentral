<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/layout.php';

$filterSlug = trim((string)($_GET['fotolog'] ?? ''));
$activeFeed = null;
if ($filterSlug !== '') {
    $activeFeed = get_feed_by_slug($filterSlug);
    if (!$activeFeed) {
        $filterSlug = '';
    }
}

$feeds = get_active_feeds_with_stats();
$archiveMonths = get_archive_months($filterSlug !== '' ? $filterSlug : null);

$requestedMonth = trim((string)($_GET['maaned'] ?? ''));
$year = (int)date('Y');
$month = (int)date('n');

if (preg_match('/^(\d{4})-(\d{2})$/', $requestedMonth, $m)) {
    $ry = (int)$m[1];
    $rm = (int)$m[2];
    if ($ry >= 1970 && $ry <= 2100 && $rm >= 1 && $rm <= 12) {
        $year = $ry;
        $month = $rm;
    }
} elseif (!empty($archiveMonths)) {
    $year = $archiveMonths[0]['year'];
    $month = $archiveMonths[0]['month'];
}

$currentYm = sprintf('%04d-%02d', $year, $month);
$monthDays = get_archive_month_days($year, $month, $filterSlug !== '' ? $filterSlug : null);

$monthItemCount = 0;
foreach ($monthDays as $dInfo) {
    $monthItemCount += $dInfo['item_count'];
}

$firstTs = mktime(0, 0, 0, $month, 1, $year);
$daysInMonth = (int)date('t', $firstTs);
$startWeekday = (int)date('N', $firstTs); // 1 = mandag, 7 = søndag
$leadingEmpty = $startWeekday - 1;

$prevTs = mktime(0, 0, 0, $month - 1, 1, $year);
$nextTs = mktime(0, 0, 0, $month + 1, 1, $year);
$prevYm = date('Y-m', $prevTs);
$nextYm = date('Y-m', $nextTs);

$latestAllowedYm = date('Y-m');
if (!empty($archiveMonths) && $archiveMonths[0]['ym'] > $latestAllowedYm) {
    $latestAllowedYm = $archiveMonths[0]['ym'];
}
$hasNextMonth = $nextYm <= $latestAllowedYm;

$todayYmd = date('Y-m-d');

$buildArchiveUrl = static function (string $ym, string $slug = ''): string {
    $params = ['maaned' => $ym];
    if ($slug !== '') {
        $params['fotolog'] = $slug;
    }
    return BASE_PATH . '/archive.php?' . http_build_query($params);
};

$pageTitle = 'Arkiv — ' . ucfirst(format_danish_month($year, $month));
render_page_start($pageTitle, 'archive', 'Kalenderarkiv over fotoopslag på opslagstavlen.');
?>

<div class="board-status-bar">
    <div class="board-status-left">
        <span>ARKIV // <span class="status-accent"><?= h(mb_strtoupper(format_danish_month($year, $month), 'UTF-8')) ?></span></span>
        <?php if ($activeFeed): ?>
            <span>· <?= h($activeFeed['title']) ?></span>
            <a href="<?= h($buildArchiveUrl($currentYm, '')) ?>" class="filter-reset-link">× Alle fotologs</a>
        <?php endif; ?>
    </div>

    <?php if (!empty($feeds)): ?>
        <form method="get" action="<?= h(BASE_PATH) ?>/archive.php" class="filter-form">
            <input type="hidden" name="maaned" value="<?= h($currentYm) ?>">
            <label for="archive-fotolog-filter" class="hp-field">Filtrér arkiv på fotolog</label>
            <select id="archive-fotolog-filter" name="fotolog" class="filter-select" onchange="this.form.submit()">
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

<?php if (empty($archiveMonths)): ?>
    <section class="paper-sheet">
        <h2 class="sheet-heading">ARKIVET ER TOMT ENDNU</h2>
        <p class="sheet-lead">
            <?php if ($activeFeed): ?>
                Der er endnu ingen fotoopslag i arkivet fra <?= h($activeFeed['title']) ?>.
            <?php else: ?>
                Der er endnu ingen fotoopslag i arkivet. Når de tilknyttede fotologs har publiceret billeder, dukker de op i kalenderen her.
            <?php endif; ?>
        </p>
        <a href="<?= h(BASE_PATH) ?>/" class="btn btn-secondary">← Tilbage til opslagstavlen</a>
    </section>
<?php else: ?>
    <section class="paper-sheet archive-sheet" aria-label="Månedskalender">
        <div class="calendar-header">
            <a href="<?= h($buildArchiveUrl($prevYm, $filterSlug)) ?>" class="page-btn calendar-nav-btn">← FORRIGE</a>
            <div class="calendar-title-block">
                <h2 class="sheet-heading calendar-month-title"><?= h(mb_strtoupper(format_danish_month($year, $month), 'UTF-8')) ?></h2>
                <p class="calendar-month-summary">
                    <?php if ($monthItemCount > 0): ?>
                        <?= $monthItemCount ?> <?= $monthItemCount === 1 ? 'foto' : 'fotos' ?> fordelt på <?= count($monthDays) ?> <?= count($monthDays) === 1 ? 'dag' : 'dage' ?>
                        · <a href="<?= h(build_board_url(['dato' => $currentYm, 'fotolog' => $filterSlug])) ?>" class="filter-reset-link">Se hele måneden →</a>
                    <?php else: ?>
                        Ingen fotos denne måned
                    <?php endif; ?>
                </p>
            </div>
            <?php if ($hasNextMonth): ?>
                <a href="<?= h($buildArchiveUrl($nextYm, $filterSlug)) ?>" class="page-btn calendar-nav-btn">NÆSTE →</a>
            <?php else: ?>
                <span class="page-btn calendar-nav-btn disabled">NÆSTE →</span>
            <?php endif; ?>
        </div>

        <div class="calendar-grid" role="grid" aria-label="<?= h(ucfirst(format_danish_month($year, $month))) ?>">
            <div class="calendar-weekday" role="columnheader">MAN</div>
            <div class="calendar-weekday" role="columnheader">TIR</div>
            <div class="calendar-weekday" role="columnheader">ONS</div>
            <div class="calendar-weekday" role="columnheader">TOR</div>
            <div class="calendar-weekday" role="columnheader">FRE</div>
            <div class="calendar-weekday" role="columnheader">LØR</div>
            <div class="calendar-weekday" role="columnheader">SØN</div>

            <?php for ($i = 0; $i < $leadingEmpty; $i++): ?>
                <div class="calendar-day calendar-day-pad" aria-hidden="true"></div>
            <?php endfor; ?>

            <?php for ($day = 1; $day <= $daysInMonth; $day++):
                $ymd = sprintf('%04d-%02d-%02d', $year, $month, $day);
                $info = $monthDays[$ymd] ?? null;
                $isToday = ($ymd === $todayYmd);
                $todayClass = $isToday ? ' is-today' : '';
            ?>
                <?php if ($info !== null):
                    $dayUrl = build_board_url(['dato' => $ymd, 'fotolog' => $filterSlug]);
                    $dayLabel = format_danish_date($ymd);
                    $tooltip = sprintf(
                        '%s — %d %s fra %d %s',
                        $dayLabel,
                        $info['item_count'],
                        $info['item_count'] === 1 ? 'foto' : 'fotos',
                        $info['feed_count'],
                        $info['feed_count'] === 1 ? 'fotolog' : 'fotologs'
                    );
                ?>
                    <a href="<?= h($dayUrl) ?>" class="calendar-day has-photos<?= $todayClass ?>" title="<?= h($tooltip) ?>">
                        <span class="calendar-day-num"><?= $day ?></span>
                        <span class="calendar-day-count"><?= $info['item_count'] ?></span>
                    </a>
                <?php else: ?>
                    <div class="calendar-day is-empty<?= $todayClass ?>">
                        <span class="calendar-day-num"><?= $day ?></span>
                    </div>
                <?php endif; ?>
            <?php endfor; ?>
        </div>
    </section>

    <section class="paper-sheet archive-months-sheet" aria-label="Alle måneder med fotos">
        <h3 class="archive-months-heading">MÅNEDER MED FOTOS</h3>
        <div class="archive-months-list">
            <?php foreach ($archiveMonths as $am):
                $isCurrent = ($am['ym'] === $currentYm);
            ?>
                <a href="<?= h($buildArchiveUrl($am['ym'], $filterSlug)) ?>"
                   class="archive-month-pill<?= $isCurrent ? ' active' : '' ?>">
                    <span class="archive-month-name"><?= h(format_danish_month_short($am['year'], $am['month'])) ?></span>
                    <span class="archive-month-count"><?= (int)$am['item_count'] ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php render_page_end(); ?>
