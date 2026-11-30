<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/layout.php';

$feeds = get_active_feeds_with_stats();
render_page_start('Vejviser', 'directory', 'Oversigt over alle tilknyttede fotologs på opslagstavlen.');
?>

<div class="board-status-bar">
    <div class="board-status-left">
        <span>VEJVISER // <span class="status-accent"><?= count($feeds) ?></span> TILKNYTTEDE <?= count($feeds) === 1 ? 'FOTOLOG' : 'FOTOLOGS' ?></span>
    </div>
    <div class="inline-actions">
        <a href="<?= h(BASE_PATH) ?>/opml.php" class="btn btn-sm btn-secondary">Download OPML</a>
        <a href="<?= h(BASE_PATH) ?>/rss.php" class="btn btn-sm btn-secondary">Samlet RSS</a>
        <?php if (get_setting('allow_submissions', '1') === '1'): ?>
            <a href="<?= h(BASE_PATH) ?>/submit.php" class="btn btn-sm">Foreslå fotolog</a>
        <?php endif; ?>
    </div>
</div>

<?php if (empty($feeds)): ?>
    <section class="paper-sheet">
        <h2 class="sheet-heading">INGEN FOTOLOGS ENDNU</h2>
        <p class="sheet-lead">Der er endnu ikke tilknyttet nogen fotologs til opslagstavlen.</p>
        <?php if (get_setting('allow_submissions', '1') === '1'): ?>
            <a href="<?= h(BASE_PATH) ?>/submit.php" class="btn">Foreslå din fotolog →</a>
        <?php endif; ?>
    </section>
<?php else: ?>
    <section class="directory-grid" aria-label="Tilknyttede fotologs">
        <?php foreach ($feeds as $f):
            $siteUrl = $f['site_url'] !== '' ? $f['site_url'] : $f['feed_url'];
            $domain = get_display_domain($siteUrl);
        ?>
            <article class="directory-card">
                <div>
                    <div class="directory-card-head">
                        <h2 class="directory-title">
                            <a href="<?= h($siteUrl) ?>" target="_blank" rel="noopener"><?= h($f['title']) ?> ↗</a>
                        </h2>
                        <span class="directory-count-badge"><?= (int)$f['item_count'] ?> fotos</span>
                    </div>
                    <p class="directory-meta">
                        <?php if ($f['author'] !== ''): ?>
                            Af <?= h($f['author']) ?> ·
                        <?php endif; ?>
                        <?= h($domain) ?>
                        <?php if (!empty($f['latest_item_at'])): ?>
                            · Seneste: <?= h(format_analog_date($f['latest_item_at'])) ?>
                        <?php endif; ?>
                    </p>
                    <?php if ($f['description'] !== ''): ?>
                        <p class="directory-desc" style="margin-top: 0.6rem;"><?= h($f['description']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="directory-actions">
                    <a href="<?= h(BASE_PATH) ?>/?fotolog=<?= urlencode($f['slug']) ?>" class="btn btn-sm">Se på tavlen</a>
                    <a href="<?= h($siteUrl) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-secondary">Besøg site ↗</a>
                    <a href="<?= h($f['feed_url']) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-secondary">RSS</a>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php render_page_end(); ?>
