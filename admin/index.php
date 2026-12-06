<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/feed_fetcher.php';

start_admin_session();

$flashSuccess = '';
$flashError = '';

// Håndter login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $flashError = 'Ugyldig session. Genindlæs siden og prøv igen.';
    } else {
        $res = attempt_pin_login(trim((string)($_POST['pin'] ?? '')));
        if ($res['ok']) {
            header('Location: ' . BASE_PATH . '/admin/');
            exit;
        }
        $flashError = $res['error'] ?? 'Login fejlede.';
    }
}

$loggedIn = is_admin_logged_in();

// 1-kliks database-backup
if ($loggedIn && ($_GET['action'] ?? '') === 'backup') {
    if (is_file(DB_PATH)) {
        $fname = 'logcentral-backup-' . date('Y-m-d') . '.db';
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $fname . '"');
        header('Content-Length: ' . filesize(DB_PATH));
        readfile(DB_PATH);
        exit;
    }
}

// Admin POST-handlinger
if ($loggedIn && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $flashError = 'Ugyldig CSRF-token. Prøv igen.';
    } else {
        $pdo = get_db();

        if ($action === 'logout') {
            clear_auth_cookie();
            header('Location: ' . BASE_PATH . '/admin/');
            exit;
        }

        if ($action === 'add_feed') {
            $feedUrl = trim((string)($_POST['feed_url'] ?? ''));
            $title = trim((string)($_POST['title'] ?? ''));
            $author = trim((string)($_POST['author'] ?? ''));
            $siteUrl = trim((string)($_POST['site_url'] ?? ''));

            if (!is_safe_http_url($feedUrl)) {
                $flashError = 'Ugyldig RSS/Atom-URL.';
            } else {
                $exists = $pdo->prepare('SELECT id FROM feeds WHERE feed_url = :u');
                $exists->execute([':u' => $feedUrl]);
                if ($exists->fetch() !== false) {
                    $flashError = 'Dette RSS-feed er allerede tilføjet.';
                } else {
                    $slugBase = $title !== '' ? $title : get_display_domain($feedUrl);
                    $slug = unique_feed_slug($slugBase);
                    $ins = $pdo->prepare('
                        INSERT INTO feeds (slug, title, author, site_url, feed_url, is_active)
                        VALUES (:slug, :title, :author, :site_url, :feed_url, 1)
                    ');
                    $ins->execute([
                        ':slug' => $slug,
                        ':title' => $title,
                        ':author' => $author,
                        ':site_url' => $siteUrl,
                        ':feed_url' => $feedUrl,
                    ]);
                    $newId = (int)$pdo->lastInsertId();
                    $res = refresh_single_feed($newId);
                    if ($res['ok']) {
                        // Opdater slug hvis titlen blev auto-opdaget
                        if ($title === '') {
                            $fRow = $pdo->prepare('SELECT title FROM feeds WHERE id = :id');
                            $fRow->execute([':id' => $newId]);
                            $autoTitle = (string)$fRow->fetchColumn();
                            if ($autoTitle !== '') {
                                $newSlug = unique_feed_slug($autoTitle, $newId);
                                $pdo->prepare('UPDATE feeds SET slug = :s WHERE id = :id')->execute([':s' => $newSlug, ':id' => $newId]);
                            }
                        }
                        $flashSuccess = sprintf('Fotolog tilføjet og hentet (%d fotoopslag fundet).', (int)$res['count']);
                    } else {
                        $flashError = 'Feedet blev gemt, men første hentning fejlede: ' . $res['error'];
                    }
                }
            }
        }

        if ($action === 'refresh_feed') {
            $feedId = (int)($_POST['feed_id'] ?? 0);
            $res = refresh_single_feed($feedId);
            if ($res['ok']) {
                $deleted = (int)($res['deleted'] ?? 0);
                $flashSuccess = $deleted > 0
                    ? sprintf('Feed opdateret (%d fotoopslag, %d slettede fjernet).', (int)$res['count'], $deleted)
                    : sprintf('Feed opdateret (%d fotoopslag).', (int)$res['count']);
            } else {
                $flashError = 'Opdatering fejlede: ' . $res['error'];
            }
        }

        if ($action === 'refresh_all') {
            $results = refresh_all_active_feeds();
            $ok = count(array_filter($results, fn($r) => $r['ok']));
            $err = count($results) - $ok;
            $deletedTotal = array_sum(array_map(fn($r) => (int)($r['deleted'] ?? 0), $results));
            $flashSuccess = $deletedTotal > 0
                ? sprintf('Opdatering færdig: %d feeds OK, %d fejl (%d slettede opslag fjernet).', $ok, $err, $deletedTotal)
                : sprintf('Opdatering færdig: %d feeds OK, %d fejl.', $ok, $err);
        }

        if ($action === 'toggle_feed') {
            $feedId = (int)($_POST['feed_id'] ?? 0);
            $pdo->prepare('UPDATE feeds SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = :id')
                ->execute([':id' => $feedId]);
            $flashSuccess = 'Feed-status opdateret.';
        }

        if ($action === 'delete_feed') {
            $feedId = (int)($_POST['feed_id'] ?? 0);
            $pdo->prepare('DELETE FROM feeds WHERE id = :id')->execute([':id' => $feedId]);
            $pruned = prune_orphan_thumbnails();
            $flashSuccess = sprintf('Feed og dets opslag slettet (%d ubrugte thumbnails ryddet).', $pruned);
        }

        if ($action === 'approve_submission') {
            $subId = (int)($_POST['submission_id'] ?? 0);
            $stmt = $pdo->prepare("SELECT * FROM submissions WHERE id = :id AND status = 'pending'");
            $stmt->execute([':id' => $subId]);
            $sub = $stmt->fetch();
            if ($sub) {
                $exists = $pdo->prepare('SELECT id FROM feeds WHERE feed_url = :u');
                $exists->execute([':u' => $sub['feed_url']]);
                if ($exists->fetch() === false) {
                    $slug = unique_feed_slug($sub['name']);
                    $ins = $pdo->prepare('
                        INSERT INTO feeds (slug, title, site_url, feed_url, description, is_active)
                        VALUES (:slug, :title, :site_url, :feed_url, :desc, 1)
                    ');
                    $ins->execute([
                        ':slug' => $slug,
                        ':title' => $sub['name'],
                        ':site_url' => $sub['site_url'],
                        ':feed_url' => $sub['feed_url'],
                        ':desc' => $sub['note'],
                    ]);
                    $newId = (int)$pdo->lastInsertId();
                    $res = refresh_single_feed($newId);
                    $pdo->prepare("UPDATE submissions SET status = 'approved' WHERE id = :id")->execute([':id' => $subId]);
                    if ($res['ok']) {
                        $flashSuccess = sprintf('Forslag godkendt og hentet (%d fotoopslag).', (int)$res['count']);
                    } else {
                        $flashError = 'Forslag godkendt og tilføjet, men hentning gav fejl: ' . $res['error'];
                    }
                } else {
                    $pdo->prepare("UPDATE submissions SET status = 'approved' WHERE id = :id")->execute([':id' => $subId]);
                    $flashSuccess = 'Feedet fandtes allerede — forslag markeret som behandlet.';
                }
            }
        }

        if ($action === 'reject_submission') {
            $subId = (int)($_POST['submission_id'] ?? 0);
            $pdo->prepare("UPDATE submissions SET status = 'rejected' WHERE id = :id")->execute([':id' => $subId]);
            $flashSuccess = 'Forslag afvist.';
        }

        if ($action === 'save_settings') {
            $newTitle = trim((string)($_POST['site_title'] ?? ''));
            $newSubtitle = trim((string)($_POST['site_subtitle'] ?? ''));
            $allowSub = !empty($_POST['allow_submissions']) ? '1' : '0';
            $lockdown = !empty($_POST['lockdown_mode']) ? '1' : '0';

            if ($newTitle !== '') {
                set_setting('site_title', $newTitle);
            }
            set_setting('site_subtitle', $newSubtitle);
            set_setting('allow_submissions', $allowSub);
            set_setting('lockdown_mode', $lockdown);
            $flashSuccess = 'Indstillinger gemt.';
        }

        if ($action === 'change_pin') {
            $newPin = trim((string)($_POST['new_pin'] ?? ''));
            $confirmPin = trim((string)($_POST['confirm_pin'] ?? ''));
            if (strlen($newPin) < 4) {
                $flashError = 'PIN-koden skal være mindst 4 tegn.';
            } elseif ($newPin !== $confirmPin) {
                $flashError = 'De to PIN-koder er ikke ens.';
            } else {
                set_setting('pin_hash', password_hash($newPin, PASSWORD_DEFAULT));
                set_setting('pin_is_default', '0');
                set_auth_cookie();
                $flashSuccess = 'PIN-kode opdateret.';
            }
        }

        if ($action === 'rotate_cron_token') {
            set_setting('cron_token', bin2hex(random_bytes(16)));
            $flashSuccess = 'Ny cron-nøgle genereret.';
        }
    }
}

$tab = (string)($_GET['tab'] ?? 'feeds');
$csrfToken = get_csrf_token();
$siteTitle = get_effective_site_title();

$feeds = [];
$pendingSubmissions = [];
$pendingCount = 0;

if ($loggedIn) {
    $pdo = get_db();
    $feeds = $pdo->query("
        SELECT f.*, COUNT(i.id) AS item_count
        FROM feeds f
        LEFT JOIN items i ON i.feed_id = f.id
        GROUP BY f.id
        ORDER BY f.is_active DESC, f.title ASC
    ")->fetchAll();

    $pendingSubmissions = $pdo->query("
        SELECT * FROM submissions WHERE status = 'pending' ORDER BY created_at DESC
    ")->fetchAll();
    $pendingCount = count($pendingSubmissions);
}
?>
<!DOCTYPE html>
<html lang="da">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin — <?= h($siteTitle) ?></title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/svg+xml" href="<?= h(BASE_PATH) ?>/assets/icons/favicon.svg">
    <link rel="stylesheet" href="<?= h(BASE_PATH) ?>/assets/css/style.css?v=1">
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
                                <a href="<?= h(BASE_PATH) ?>/admin/">ADMIN <span class="title-slash">//</span> KURATOR</a>
                            </h1>
                            <p class="site-subtitle"><?= h($siteTitle) ?></p>
                        </div>
                        <nav class="site-nav">
                            <a href="<?= h(BASE_PATH) ?>/">← TIL OPSLAGSTAVLEN</a>
                            <?php if ($loggedIn): ?>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                    <input type="hidden" name="action" value="logout">
                                    <button type="submit" class="btn btn-sm btn-secondary">LOG UD</button>
                                </form>
                            <?php endif; ?>
                        </nav>
                    </div>
                    <div class="header-rule-bottom" aria-hidden="true"></div>
                </header>

                <?php if (!$loggedIn): ?>
                    <div class="site-container-narrow">
                        <section class="paper-sheet">
                            <h2 class="sheet-heading">KURATOR-LOGIN</h2>
                            <p class="sheet-lead">Indtast din PIN-kode for at administrere tilknyttede fotologs og indsendte forslag.</p>

                            <?php if ($flashError !== ''): ?>
                                <div class="alert alert-error"><?= h($flashError) ?></div>
                            <?php endif; ?>

                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                <input type="hidden" name="action" value="login">
                                <div class="form-group">
                                    <label for="pin">PIN-kode</label>
                                    <input type="password" id="pin" name="pin" class="form-input" inputmode="numeric" autocomplete="current-password" autofocus required placeholder="••••">
                                </div>
                                <button type="submit" class="btn">Log ind →</button>
                            </form>
                        </section>
                    </div>
                <?php else: ?>
                    <?php if (get_setting('pin_is_default', '0') === '1'): ?>
                        <div class="alert alert-warning">
                            <strong>Sikkerhedstip:</strong> Du bruger stadig standard PIN-koden (<code>1234</code>). Skift den med det samme under <a href="?tab=settings">Indstillinger</a>.
                        </div>
                    <?php endif; ?>

                    <?php if ($flashSuccess !== ''): ?>
                        <div class="alert alert-success"><?= h($flashSuccess) ?></div>
                    <?php endif; ?>
                    <?php if ($flashError !== ''): ?>
                        <div class="alert alert-error"><?= h($flashError) ?></div>
                    <?php endif; ?>

                    <nav class="admin-tabs">
                        <a href="?tab=feeds" class="admin-tab <?= $tab === 'feeds' ? 'active' : '' ?>">FOTOLOGS (<?= count($feeds) ?>)</a>
                        <a href="?tab=submissions" class="admin-tab <?= $tab === 'submissions' ? 'active' : '' ?>">FORSLAG (<?= $pendingCount ?>)</a>
                        <a href="?tab=settings" class="admin-tab <?= $tab === 'settings' ? 'active' : '' ?>">INDSTILLINGER</a>
                    </nav>

                    <?php if ($tab === 'feeds'): ?>
                        <section class="paper-sheet">
                            <h2 class="sheet-heading">TILFØJ FOTOLOG (RSS / ATOM)</h2>
                            <p class="sheet-lead">Indtast RSS-adressen. Titel, forfatter og hjemmeside hentes automatisk, hvis felterne står tomme.</p>

                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                <input type="hidden" name="action" value="add_feed">
                                <div class="form-group">
                                    <label for="feed_url">RSS / Atom URL *</label>
                                    <input type="url" id="feed_url" name="feed_url" class="form-input" required placeholder="https://eksempel.dk/rss.php">
                                </div>
                                <div class="form-group">
                                    <label for="title">Titel (valgfri — udfyldes ellers fra feedet)</label>
                                    <input type="text" id="title" name="title" class="form-input" placeholder="F.eks. Adams Fotologbog">
                                </div>
                                <div class="form-group">
                                    <label for="author">Fotograf / Forfatter (valgfri)</label>
                                    <input type="text" id="author" name="author" class="form-input" placeholder="F.eks. Adam Bindslev">
                                </div>
                                <div class="form-group">
                                    <label for="site_url">Hjemmeside URL (valgfri)</label>
                                    <input type="url" id="site_url" name="site_url" class="form-input" placeholder="https://eksempel.dk">
                                </div>
                                <button type="submit" class="btn">Tilføj & hent feed →</button>
                            </form>
                        </section>

                        <section class="paper-sheet">
                            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1rem;">
                                <h2 class="sheet-heading" style="margin:0;">TILKNYTTEDE FOTOLOGS</h2>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                    <input type="hidden" name="action" value="refresh_all">
                                    <button type="submit" class="btn btn-sm">↻ Opdater alle feeds nu</button>
                                </form>
                            </div>

                            <?php if (empty($feeds)): ?>
                                <p class="sheet-lead">Ingen feeds tilføjet endnu.</p>
                            <?php else: ?>
                                <div style="overflow-x:auto;">
                                    <table class="admin-table">
                                        <thead>
                                            <tr>
                                                <th>Fotolog</th>
                                                <th>Status</th>
                                                <th>Fotos</th>
                                                <th>Sidst hentet</th>
                                                <th>Handlinger</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($feeds as $f): ?>
                                                <tr>
                                                    <td>
                                                        <strong><?= h($f['title'] ?: get_display_domain($f['feed_url'])) ?></strong><br>
                                                        <small style="color:var(--ink-muted);"><?= h($f['feed_url']) ?></small>
                                                        <?php if ($f['last_status'] === 'error' && !empty($f['last_error'])): ?>
                                                            <br><small style="color:var(--ink-red);">Fejl: <?= h($f['last_error']) ?></small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if (!(int)$f['is_active']): ?>
                                                            <span class="badge badge-paused">Pauset</span>
                                                        <?php elseif ($f['last_status'] === 'error'): ?>
                                                            <span class="badge badge-err">Fejl</span>
                                                        <?php else: ?>
                                                            <span class="badge badge-ok">Aktiv</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?= (int)$f['item_count'] ?></td>
                                                    <td><?= h(format_relative_time($f['last_fetched_at'])) ?></td>
                                                    <td>
                                                        <div class="inline-actions">
                                                            <form method="post">
                                                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                                                <input type="hidden" name="action" value="refresh_feed">
                                                                <input type="hidden" name="feed_id" value="<?= (int)$f['id'] ?>">
                                                                <button type="submit" class="btn btn-sm btn-secondary">↻ Hent</button>
                                                            </form>
                                                            <form method="post">
                                                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                                                <input type="hidden" name="action" value="toggle_feed">
                                                                <input type="hidden" name="feed_id" value="<?= (int)$f['id'] ?>">
                                                                <button type="submit" class="btn btn-sm btn-secondary"><?= (int)$f['is_active'] ? 'Pause' : 'Aktivér' ?></button>
                                                            </form>
                                                            <form method="post" onsubmit="return confirm('Slet denne fotolog og alle dens cachede opslag?');">
                                                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                                                <input type="hidden" name="action" value="delete_feed">
                                                                <input type="hidden" name="feed_id" value="<?= (int)$f['id'] ?>">
                                                                <button type="submit" class="btn btn-sm btn-danger">Slet</button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </section>

                    <?php elseif ($tab === 'submissions'): ?>
                        <section class="paper-sheet">
                            <h2 class="sheet-heading">INDSENDTE FORSLAG</h2>
                            <p class="sheet-lead">Besøgende kan foreslå deres fotolog via <code>/submit.php</code>. Godkend eller afvis her.</p>

                            <?php if (empty($pendingSubmissions)): ?>
                                <p>Der er ingen afventende forslag lige nu.</p>
                            <?php else: ?>
                                <div style="overflow-x:auto;">
                                    <table class="admin-table">
                                        <thead>
                                            <tr>
                                                <th>Fotolog & beskrivelse</th>
                                                <th>RSS-feed</th>
                                                <th>Modtaget</th>
                                                <th>Handling</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($pendingSubmissions as $s): ?>
                                                <tr>
                                                    <td>
                                                        <strong><?= h($s['name']) ?></strong>
                                                        <?php if ($s['site_url'] !== ''): ?>
                                                            <br><a href="<?= h($s['site_url']) ?>" target="_blank" rel="noopener"><?= h($s['site_url']) ?> ↗</a>
                                                        <?php endif; ?>
                                                        <?php if ($s['note'] !== ''): ?>
                                                            <p style="margin-top:0.35rem; color:var(--ink-muted);"><?= h($s['note']) ?></p>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><a href="<?= h($s['feed_url']) ?>" target="_blank" rel="noopener"><?= h($s['feed_url']) ?></a></td>
                                                    <td><?= h(format_relative_time($s['created_at'])) ?></td>
                                                    <td>
                                                        <div class="inline-actions">
                                                            <form method="post">
                                                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                                                <input type="hidden" name="action" value="approve_submission">
                                                                <input type="hidden" name="submission_id" value="<?= (int)$s['id'] ?>">
                                                                <button type="submit" class="btn btn-sm">✓ Godkend & hent</button>
                                                            </form>
                                                            <form method="post">
                                                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                                                <input type="hidden" name="action" value="reject_submission">
                                                                <input type="hidden" name="submission_id" value="<?= (int)$s['id'] ?>">
                                                                <button type="submit" class="btn btn-sm btn-danger">Afvis</button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </section>

                    <?php elseif ($tab === 'settings'): ?>
                        <section class="paper-sheet">
                            <h2 class="sheet-heading">GENERELLE INDSTILLINGER</h2>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                <input type="hidden" name="action" value="save_settings">

                                <div class="form-group">
                                    <label for="site_title">Opslagstavlens titel</label>
                                    <input type="text" id="site_title" name="site_title" class="form-input" value="<?= h(get_effective_site_title()) ?>">
                                    <p class="form-hint">Brug <code>//</code> i titlen for at få den karakteristiske røde skråstreg.</p>
                                </div>

                                <div class="form-group">
                                    <label for="site_subtitle">Undertitel</label>
                                    <input type="text" id="site_subtitle" name="site_subtitle" class="form-input" value="<?= h(get_effective_site_subtitle()) ?>">
                                </div>

                                <div class="form-group">
                                    <label style="display:flex; align-items:center; gap:0.5rem; text-transform:none; cursor:pointer;">
                                        <input type="checkbox" name="allow_submissions" value="1" <?= get_setting('allow_submissions', '1') === '1' ? 'checked' : '' ?>>
                                        Tillad at besøgende foreslår nye fotologs (<code>/submit.php</code>)
                                    </label>
                                </div>

                                <div class="form-group">
                                    <label style="display:flex; align-items:center; gap:0.5rem; text-transform:none; cursor:pointer;">
                                        <input type="checkbox" name="lockdown_mode" value="1" <?= get_setting('lockdown_mode', '0') === '1' ? 'checked' : '' ?>>
                                        🔒 Lockdown Mode (lås for alle nye logins — dine nuværende enheder forbliver logget ind)
                                    </label>
                                </div>

                                <button type="submit" class="btn">Gem indstillinger</button>
                            </form>
                        </section>

                        <section class="paper-sheet">
                            <h2 class="sheet-heading">SKIFT PIN-KODE</h2>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                <input type="hidden" name="action" value="change_pin">
                                <div class="form-group">
                                    <label for="new_pin">Ny PIN-kode (mindst 4 tegn)</label>
                                    <input type="password" id="new_pin" name="new_pin" class="form-input" required minlength="4">
                                </div>
                                <div class="form-group">
                                    <label for="confirm_pin">Bekræft ny PIN-kode</label>
                                    <input type="password" id="confirm_pin" name="confirm_pin" class="form-input" required minlength="4">
                                </div>
                                <button type="submit" class="btn">Opdater PIN-kode</button>
                            </form>
                        </section>

                        <section class="paper-sheet">
                            <h2 class="sheet-heading">CRONJOB & BACKUP</h2>
                            <p class="sheet-lead">
                                Opslagstavlen opdaterer automatisk forældede feeds ved sidevisning, men du kan også sætte et cronjob op (f.eks. hvert 15. eller 30. minut):
                            </p>
                            <div class="form-group">
                                <label>HTTP Cron-URL (med hemmelig nøgle)</label>
                                <input type="text" class="form-input" readonly value="<?= h(BASE_URL . '/cron.php?token=' . get_setting('cron_token', '')) ?>" onclick="this.select()">
                                <p class="form-hint">Eller via CLI på serveren: <code>php <?= h(BASE_DIR) ?>/cron.php</code></p>
                            </div>
                            <div class="inline-actions">
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                    <input type="hidden" name="action" value="rotate_cron_token">
                                    <button type="submit" class="btn btn-sm btn-secondary">↻ Generér ny cron-nøgle</button>
                                </form>
                                <a href="<?= h(BASE_PATH) ?>/admin/?action=backup" class="btn btn-sm">⬇ Download SQLite-backup</a>
                                <a href="<?= h(BASE_PATH) ?>/check.php" target="_blank" class="btn btn-sm btn-secondary">Server-tjek (check.php)</a>
                            </div>
                        </section>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
