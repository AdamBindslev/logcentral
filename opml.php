<?php
/**
 * OPML 2.0 eksport af alle aktive fotologs på opslagstavlen
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';

$siteTitle = get_effective_site_title();
$feeds = get_active_feeds_with_stats();

header('Content-Type: text/x-opml; charset=utf-8');
header('Content-Disposition: inline; filename="logcentral.opml"');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<opml version="2.0">
  <head>
    <title><?= h($siteTitle) ?></title>
    <dateCreated><?= gmdate('D, d M Y H:i:s') ?> GMT</dateCreated>
  </head>
  <body>
    <outline text="<?= h($siteTitle) ?>" title="<?= h($siteTitle) ?>">
      <?php foreach ($feeds as $f): ?>
        <outline type="rss" text="<?= h($f['title']) ?>" title="<?= h($f['title']) ?>" xmlUrl="<?= h($f['feed_url']) ?>"<?php if (!empty($f['site_url'])): ?> htmlUrl="<?= h($f['site_url']) ?>"<?php endif; ?> />
      <?php endforeach; ?>
    </outline>
  </body>
</opml>
