<?php
require __DIR__ . '/inc/bootstrap.php';

$error = '';
if (!is_setup($CONFIG)) {
    $error = 'This page is not set up yet. Open config.php and set the PIN and admin password.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pin'])) {
    if (is_locked('pin')) {
        $error = 'Too many tries. Please wait 15 minutes and try again.';
    } elseif (check_csrf($_POST['csrf'] ?? null) && hash_equals((string)$CONFIG['reviewer_pin'], trim((string)$_POST['pin']))) {
        record_attempt('pin', true);
        session_regenerate_id(true);
        $_SESSION['reviewer'] = true;
        header('Location: ./'); exit;
    } else {
        record_attempt('pin', false);
        $error = 'That PIN is not right. Please try again.';
    }
}
$authed = !empty($_SESSION['reviewer']);
$feedback = $authed ? read_json('feedback.json') : [];
$logo = is_file(__DIR__ . '/images/logo.svg') ? 'images/logo.svg' : (is_file(__DIR__ . '/images/logo.png') ? 'images/logo.png' : null);
$reviewed = 0; $ready = 0; $nApproved = 0; $nChanges = 0;
foreach ($POSTERS as $p) {
    if (!poster_file($p)) continue;
    $ready++;
    $s = $feedback[$p['id']]['status'] ?? '';
    if ($s !== '') $reviewed++;
    if ($s === 'approved') $nApproved++;
    if ($s === 'changes') $nChanges++;
}
$coming = count($POSTERS) - $ready;
$submitted = $feedback['_meta']['submitted'] ?? [];
$lastSent = $submitted ? date('M j, g:i a', (int)end($submitted)) : '';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= h($CONFIG['page_title']) ?> · Albert Printing</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo+Black&family=Inter:wght@400;500;600&family=Playfair+Display:wght@700&display=swap">
<link rel="stylesheet" href="assets/app.css?v=6">
</head>
<body>
<?php if (!$authed): ?>
<main class="gate">
  <form class="gate-card" method="post" autocomplete="off">
    <?php if ($logo): ?><img class="gate-logo" src="<?= h($logo) ?>" alt="Albert Printing"><?php else: ?>
    <div class="text-logo"><span>ALBERT</span><small>PRINTING</small></div><?php endif; ?>
    <h1><?= h($CONFIG['page_title']) ?></h1>
    <p>Please enter the PIN you were given to review the posters.</p>
    <?php if ($error): ?><p class="gate-error" role="alert"><?= h($error) ?></p><?php endif; ?>
    <label for="pin">PIN</label>
    <input id="pin" name="pin" type="password" inputmode="numeric" required autofocus>
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <button type="submit" class="btn btn-primary">Open the posters</button>
  </form>
</main>
<?php else: ?>
<div class="layout">
  <aside class="sidebar" aria-label="Poster list">
    <div class="brand">
      <?php if ($logo): ?><img src="<?= h($logo) ?>" alt="Albert Printing"><?php else: ?>
      <div class="text-logo"><span>ALBERT</span><small>PRINTING</small></div>
      <p class="tagline">Creative Digital Solutions</p><?php endif; ?>
    </div>
    <p class="progress"><strong data-reviewed><?= $reviewed ?></strong> of <?= $ready ?> reviewed<?php if ($coming): ?><span class="coming"><?= $coming ?> more coming</span><?php endif; ?></p>
    <nav>
      <ol class="poster-nav">
        <?php foreach ($POSTERS as $p): $st = $feedback[$p['id']]['status'] ?? ''; ?>
        <?php if (poster_file($p)): ?>
        <li><a href="#p<?= h($p['id']) ?>" data-nav="<?= h($p['id']) ?>">
          <span class="dot dot-<?= h($st ?: 'none') ?>" aria-hidden="true"></span>
          <span class="nav-num">Poster <?= h($p['id']) ?></span>
          <span class="nav-title"><?= h($p['title']) ?></span>
        </a></li>
        <?php else: ?>
        <li><span class="nav-item is-pending">
          <span class="dot dot-none" aria-hidden="true"></span>
          <span class="nav-num">Poster <?= h($p['id']) ?></span>
          <span class="nav-title"><?= h($p['title']) ?> · coming soon</span>
        </span></li>
        <?php endif; ?>
        <?php endforeach; ?>
      </ol>
    </nav>
  </aside>

  <main class="content">
    <header class="page-head">
      <h1><?= h($CONFIG['page_title']) ?></h1>
      <p><?= h($CONFIG['collection']) ?> · Tap a poster to zoom in, then approve it or ask for changes.</p>
    </header>

    <div class="gallery">
      <?php foreach ($POSTERS as $p):
        $id = $p['id']; $has = (bool)poster_file($p);
        if (!$has) continue;
        $shape = poster_shape($p);
        $fb = $feedback[$id] ?? []; $st = $fb['status'] ?? ''; $comments = $fb['comments'] ?? []; ?>
      <article class="card<?= $shape['landscape'] ? ' is-landscape' : '' ?>" id="p<?= h($id) ?>" data-id="<?= h($id) ?>">
        <?php if ($has): ?>
        <button type="button" class="frame" data-zoom="image.php?id=<?= h($id) ?>&amp;size=full" data-thumb="image.php?id=<?= h($id) ?>&amp;size=thumb" aria-label="Zoom in on poster <?= h($id) ?>, <?= h($p['title']) ?>">
          <img src="image.php?id=<?= h($id) ?>&amp;size=thumb" alt="Poster <?= h($id) ?>: <?= h($p['title']) ?>" loading="lazy" width="<?= (int)$shape['tw'] ?>" height="<?= (int)$shape['th'] ?>">
          <span class="zoom-hint"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5L21 21M10.5 7.5v6M7.5 10.5h6"/></svg>Zoom</span>
        </button>
        <?php else: ?>
        <div class="frame frame-empty"><span>Artwork coming soon</span></div>
        <?php endif; ?>
        <div class="info">
          <div class="info-text">
          <p class="num">No. <?= h($id) ?> / <?= count($POSTERS) ?> · <?= h($p['ref']) ?></p>
          <h2><?= h($p['title']) ?></h2>
          <p class="desc"><?= h($p['desc']) ?></p>
          </div>
          <?php if ($has): ?>
          <div class="info-actions" data-review data-status="<?= h($st) ?>">
            <div class="choice" role="group" aria-label="Your decision on poster <?= h($id) ?>">
              <button type="button" class="btn btn-approve<?= $st === 'approved' ? ' is-on' : '' ?>" data-approve aria-pressed="<?= $st === 'approved' ? 'true' : 'false' ?>">
                <svg class="tick" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                <span data-label><?= $st === 'approved' ? 'Approved' : 'Approve' ?></span>
              </button>
              <button type="button" class="btn btn-changes<?= $st === 'changes' ? ' is-on' : '' ?>" data-changes aria-pressed="<?= $st === 'changes' ? 'true' : 'false' ?>" aria-expanded="false" aria-controls="box<?= h($id) ?>">
                <svg class="pen" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16z"/></svg>
                <span>Needs changes</span>
              </button>
            </div>
            <form class="change-box" id="box<?= h($id) ?>" data-change-form hidden>
              <label for="c<?= h($id) ?>">What would you like changed?</label>
              <textarea id="c<?= h($id) ?>" name="comment" rows="3" maxlength="2000" required placeholder="For example: make the verse bigger"></textarea>
              <div class="change-row">
                <button type="button" class="btn btn-cancel" data-cancel>Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
              </div>
            </form>
            <p class="saved" data-saved role="status" aria-live="polite"></p>
            <ul class="comments" data-comments>
              <?php foreach (array_reverse($comments) as $c): if (trim($c['comment']) === '') continue; ?>
              <li><span><?= h(date('M j, g:i a', (int)$c['at'])) ?></span><?= h($c['comment']) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
          <?php endif; ?>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
    <?php if ($coming): ?><p class="more-coming"><?= $coming ?> more poster<?= $coming === 1 ? '' : 's' ?> will appear here as the artwork is finished.</p><?php endif; ?>
  </main>
</div>

<div class="dock<?= $reviewed >= $ready && $ready ? ' is-complete' : '' ?>" data-dock data-total="<?= $ready ?>" role="region" aria-label="Review progress">
  <ol class="steps">
    <li class="step is-done"><span class="step-n">1</span>Look at each poster</li>
    <li class="step<?= $reviewed >= $ready && $ready ? ' is-done' : '' ?>" data-step2><span class="step-n">2</span>Approve or ask for changes</li>
    <li class="step" data-step3><span class="step-n">3</span>Send your review</li>
  </ol>
  <div class="dock-progress">
    <p class="dock-count"><strong data-reviewed><?= $reviewed ?></strong> of <?= $ready ?> reviewed
      <span class="dock-split"><span class="pill pill-approved"><span data-n-approved><?= $nApproved ?></span> approved</span> <span class="pill pill-changes"><span data-n-changes><?= $nChanges ?></span> need changes</span></span></p>
    <div class="bar" aria-hidden="true"><span data-bar style="width: <?= $ready ? round($reviewed / $ready * 100) : 0 ?>%"></span></div>
  </div>
  <div class="dock-send">
    <button type="button" class="btn btn-send-review" data-send-review<?= $reviewed >= $ready && $ready ? '' : ' disabled' ?>>Send my review</button>
    <p class="dock-note" data-dock-note><?= $lastSent ? 'Sent ' . h($lastSent) . '. Changes? Send again.' : ($reviewed >= $ready && $ready ? 'All done. Ready to send.' : 'Turns green when every poster is reviewed.') ?></p>
  </div>
</div>

<div class="viewer" id="viewer" hidden role="dialog" aria-modal="true" aria-label="Poster zoom">
  <div class="viewer-stage" id="stage"><img id="viewerImg" alt=""></div>
  <div class="viewer-bar">
    <button type="button" class="vbtn" data-v="prev" aria-label="Previous poster"><svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg></button>
    <button type="button" class="vbtn" data-v="out" aria-label="Zoom out"><svg viewBox="0 0 24 24"><path d="M5 12h14"/></svg></button>
    <button type="button" class="vbtn" data-v="reset" aria-label="Fit to screen"><svg viewBox="0 0 24 24"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg></button>
    <button type="button" class="vbtn" data-v="in" aria-label="Zoom in"><svg viewBox="0 0 24 24"><path d="M5 12h14M12 5v14"/></svg></button>
    <button type="button" class="vbtn" data-v="next" aria-label="Next poster"><svg viewBox="0 0 24 24"><path d="M9 5l7 7-7 7"/></svg></button>
    <a class="vbtn vlink" id="fullLink" href="#" target="_blank" rel="noopener">Full size</a>
  </div>
  <p class="viewer-title" id="viewerTitle"></p>
  <button type="button" class="vbtn viewer-close" data-v="close" aria-label="Close"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
</div>
<script>window.REVIEW = { csrf: <?= json_encode(csrf_token()) ?> };</script>
<script src="assets/app.js?v=7"></script>
<?php endif; ?>
</body>
</html>
