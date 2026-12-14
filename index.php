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
$reviewed = 0; $ready = 0;
foreach ($POSTERS as $p) {
    if (!poster_file($p)) continue;
    $ready++;
    if (!empty($feedback[$p['id']]['status'])) $reviewed++;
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
<link rel="stylesheet" href="assets/app.css?v=5">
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
    <p class="progress"><strong id="reviewedCount"><?= $reviewed ?></strong> of <?= $ready ?> reviewed<?php if ($coming): ?><span class="coming"><?= $coming ?> more coming</span><?php endif; ?></p>
    <div class="finish" data-finish data-total="<?= $ready ?>">
      <button type="button" class="btn btn-primary btn-finish" data-finish-btn>I&rsquo;m done, send my review</button>
      <p class="finish-note" data-finish-note><?= $lastSent ? 'Review sent ' . h($lastSent) . '. You can still make changes and send again.' : 'When you have finished, press this to send your review.' ?></p>
    </div>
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
      <p><?= h($CONFIG['collection']) ?> · Tap a poster to zoom in. Approve it or ask for changes, press Save, and when you’re finished press “I’m done”.</p>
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
          <div class="info-actions">
          <p class="status status-<?= h($st ?: 'none') ?>" data-status><?= h(status_label($st)) ?></p>
          <form class="review" data-review>
            <div class="choice" role="group" aria-label="Your decision">
              <button type="button" class="btn btn-approve<?= $st === 'approved' ? ' is-on' : '' ?>" data-set="approved" aria-pressed="<?= $st === 'approved' ? 'true' : 'false' ?>">Approve</button>
              <button type="button" class="btn btn-changes<?= $st === 'changes' ? ' is-on' : '' ?>" data-set="changes" aria-pressed="<?= $st === 'changes' ? 'true' : 'false' ?>">Needs changes</button>
            </div>
            <label class="sr-only" for="c<?= h($id) ?>">Comment on poster <?= h($id) ?></label>
            <textarea id="c<?= h($id) ?>" name="comment" rows="2" maxlength="2000" placeholder="Add a comment (optional)"></textarea>
            <button type="submit" class="btn btn-primary btn-send">Save</button>
            <p class="saved" data-saved role="status" aria-live="polite"></p>
          </form>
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
    <div class="finish finish-bottom" data-finish data-total="<?= $ready ?>">
      <button type="button" class="btn btn-primary btn-finish" data-finish-btn>I&rsquo;m done, send my review</button>
      <p class="finish-note" data-finish-note><?= $lastSent ? 'Review sent ' . h($lastSent) . '. You can still make changes and send again.' : 'When you have finished, press this to send your review.' ?></p>
    </div>
    <?php if ($coming): ?><p class="more-coming"><?= $coming ?> more poster<?= $coming === 1 ? '' : 's' ?> will appear here as the artwork is finished.</p><?php endif; ?>
  </main>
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
<script src="assets/app.js?v=4"></script>
<?php endif; ?>
</body>
</html>
