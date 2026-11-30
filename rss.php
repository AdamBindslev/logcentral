<?php
/**
 * Samlet RSS 2.0 feed for Logcentral
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';

$siteTitle = get_effective_site_title();
$items = get_board_items(40, 0, null);

header('Content-Type: application/rss+xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
  <channel>
    <title><![CDATA[<?= $siteTitle ?>]]></title>
    <link><?= h(BASE_URL) ?>/</link>
    <description><![CDATA[<?= SITE_DESCRIPTION ?>]]></description>
    <language>da-DK</language>
    <atom:link href="<?= h(BASE_URL) ?>/rss.php" rel="self" type="application/rss+xml" />
    <?php if (!empty($items)): ?>
      <lastBuildDate><?= date(DATE_RSS, strtotime($items[0]['published_at'])) ?></lastBuildDate>
    <?php endif; ?>

    <?php foreach ($items as $it):
        $pubDate = date(DATE_RSS, strtotime($it['published_at']));
        $imgUrl = $it['image_url'];
        $sourceLabel = $it['feed_title'];
        $author = $it['author'] !== '' ? $it['author'] : $sourceLabel;
        $desc = '<p><a href="' . h($it['link']) . '"><img src="' . h($imgUrl) . '" alt="' . h($it['title']) . '" /></a></p>';
        if (!empty($it['location'])) {
            $desc .= '<p><em>⌖ ' . h($it['location']) . '</em></p>';
        }
        $desc .= '<p>Fra <a href="' . h($it['feed_site_url'] ?: $it['link']) . '">' . h($sourceLabel) . '</a> — <a href="' . h($it['link']) . '">Åbn originalt opslag</a>.</p>';
    ?>
      <item>
        <title><![CDATA[<?= $it['title'] ?> — <?= $sourceLabel ?>]]></title>
        <link><?= h($it['link']) ?></link>
        <guid isPermaLink="false"><?= h(sha1($it['feed_id'] . '|' . $it['guid'])) ?></guid>
        <pubDate><?= $pubDate ?></pubDate>
        <author><![CDATA[<?= $author ?>]]></author>
        <description><![CDATA[<?= $desc ?>]]></description>
        <enclosure url="<?= h($imgUrl) ?>" length="0" type="image/jpeg" />
      </item>
    <?php endforeach; ?>
  </channel>
</rss>
