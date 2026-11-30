<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$allowSubmissions = get_setting('allow_submissions', '1') === '1';
$error = '';
$success = '';

$name = '';
$feedUrl = '';
$siteUrl = '';
$note = '';

if ($allowSubmissions && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $honeypot = trim((string)($_POST['website_confirm'] ?? ''));
    $csrf = (string)($_POST['csrf_token'] ?? '');

    $name = trim((string)($_POST['name'] ?? ''));
    $feedUrl = trim((string)($_POST['feed_url'] ?? ''));
    $siteUrl = trim((string)($_POST['site_url'] ?? ''));
    $note = trim((string)($_POST['note'] ?? ''));

    if ($honeypot !== '') {
        // Stille afvisning af spam-bot
        $success = 'Tak for dit forslag! Det er nu sendt til godkendelse.';
        $name = $feedUrl = $siteUrl = $note = '';
    } elseif (!verify_csrf_token($csrf)) {
        $error = 'Ugyldig formularsession. Prøv at genindlæse siden og send igen.';
    } elseif ($name === '' || mb_strlen($name) > 120) {
        $error = 'Angiv venligst et navn på dig eller din fotolog (maks. 120 tegn).';
    } elseif (!is_safe_http_url($feedUrl)) {
        $error = 'Angiv venligst en gyldig RSS- eller Atom-URL (skal starte med https:// eller http://).';
    } elseif ($siteUrl !== '' && !is_safe_http_url($siteUrl)) {
        $error = 'Hjemmeside-URL skal være en gyldig http:// eller https:// adresse.';
    } else {
        $pdo = get_db();
        $ipHash = get_client_ip_hash();

        // Rate limit: maks 3 forslag pr. time pr. IP
        $cutoff = date('Y-m-d H:i:s', time() - 3600);
        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM submissions WHERE ip_hash = :ip AND created_at > :cut');
        $cntStmt->execute([':ip' => $ipHash, ':cut' => $cutoff]);
        if ((int)$cntStmt->fetchColumn() >= 3) {
            $error = 'Du har sendt flere forslag for nylig. Vent venligst lidt før du sender flere.';
        } else {
            // Tjek om feed allerede findes
            $existsFeed = $pdo->prepare('SELECT id FROM feeds WHERE feed_url = :u LIMIT 1');
            $existsFeed->execute([':u' => $feedUrl]);
            $existsSub = $pdo->prepare("SELECT id FROM submissions WHERE feed_url = :u AND status = 'pending' LIMIT 1");
            $existsSub->execute([':u' => $feedUrl]);

            if ($existsFeed->fetch() !== false) {
                $error = 'Denne RSS-adresse er allerede tilknyttet opslagstavlen.';
            } elseif ($existsSub->fetch() !== false) {
                $error = 'Denne RSS-adresse afventer allerede godkendelse.';
            } else {
                $ins = $pdo->prepare('
                    INSERT INTO submissions (name, site_url, feed_url, note, status, ip_hash)
                    VALUES (:name, :site_url, :feed_url, :note, :status, :ip_hash)
                ');
                $ins->execute([
                    ':name' => $name,
                    ':site_url' => $siteUrl,
                    ':feed_url' => $feedUrl,
                    ':note' => mb_substr($note, 0, 500),
                    ':status' => 'pending',
                    ':ip_hash' => $ipHash,
                ]);
                $success = 'Tak for dit forslag! Din fotolog er nu sendt til godkendelse hos kuratoren.';
                $name = $feedUrl = $siteUrl = $note = '';
            }
        }
    }
}

$csrfToken = get_csrf_token();
render_page_start('Foreslå fotolog', 'submit', 'Foreslå din egen Fotologbog eller fotoblog til opslagstavlen.');
?>

<div class="site-container-narrow">
    <section class="paper-sheet">
        <h2 class="sheet-heading">FORESLÅ DIN FOTOLOG</h2>
        <p class="sheet-lead">
            Har du sat din egen <strong>Fotologbog</strong> op — eller driver du en personlig fotoblog med RSS-feed?
            Send din RSS-adresse her, så kigger kuratoren på den og hænger den op på opslagstavlen.
        </p>

        <?php if (!$allowSubmissions): ?>
            <div class="alert alert-warning">
                Indsendelse af nye fotologs er midlertidigt lukket af kuratoren.
            </div>
        <?php else: ?>
            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?= h($error) ?></div>
            <?php endif; ?>
            <?php if ($success !== ''): ?>
                <div class="alert alert-success"><?= h($success) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= h(BASE_PATH) ?>/submit.php">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                <div class="hp-field" aria-hidden="true">
                    <label for="website_confirm">Lad dette felt stå tomt</label>
                    <input type="text" id="website_confirm" name="website_confirm" tabindex="-1" autocomplete="off">
                </div>

                <div class="form-group">
                    <label for="name">Navn eller titel på din fotolog *</label>
                    <input type="text" id="name" name="name" class="form-input" required maxlength="120" value="<?= h($name) ?>" placeholder="F.eks. Anna // Fotologbog">
                </div>

                <div class="form-group">
                    <label for="feed_url">RSS- eller Atom-feed URL *</label>
                    <input type="url" id="feed_url" name="feed_url" class="form-input" required value="<?= h($feedUrl) ?>" placeholder="https://ditdomaene.dk/rss.php">
                    <p class="form-hint">På en standard Fotologbog finder du feedet på <code>/rss.php</code> eller <code>/feed.xml</code>.</p>
                </div>

                <div class="form-group">
                    <label for="site_url">Link til din fotolog (valgfrit)</label>
                    <input type="url" id="site_url" name="site_url" class="form-input" value="<?= h($siteUrl) ?>" placeholder="https://ditdomaene.dk">
                    <p class="form-hint">Hentes ellers automatisk fra dit RSS-feed.</p>
                </div>

                <div class="form-group">
                    <label for="note">Kort hilsen eller beskrivelse (valgfrit)</label>
                    <textarea id="note" name="note" rows="3" class="form-textarea" maxlength="500" placeholder="Hvad fotograferer du typisk?"><?= h($note) ?></textarea>
                </div>

                <button type="submit" class="btn">Send forslag til godkendelse →</button>
            </form>
        <?php endif; ?>
    </section>
</div>

<?php render_page_end(); ?>
