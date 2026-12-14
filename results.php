<?php
// Your private results page: every poster's decision and comments.
require __DIR__ . '/inc/bootstrap.php';

$error = '';
if (isset($_GET['logout'])) { unset($_SESSION['admin']); header('Location: results.php'); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    if (!is_setup($CONFIG)) {
        $error = 'Set the PIN and admin password in config.php first.';
    } elseif (is_locked('admin')) {
        $error = 'Too many tries. Please wait 15 minutes.';
    } elseif (check_csrf($_POST['csrf'] ?? null) && hash_equals((string)$CONFIG['admin_password'], (string)$_POST['password'])) {
        record_attempt('admin', true);
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        header('Location: results.php'); exit;
    } else {
        record_attempt('admin', false);
        $error = 'Wrong password.';
    }
}
$admin = !empty($_SESSION['admin']);
$fb = $admin ? read_json('feedback.json') : [];
$counts = ['approved' => 0, 'changes' => 0, 'none' => 0];
foreach ($POSTERS as $p) { if (!poster_file($p)) continue; $s = $fb[$p['id']]['status'] ?? ''; $counts[$s ?: 'none']++; }
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Review results · <?= h($CONFIG['page_title']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo+Black&family=Inter:wght@400;500;600&display=swap">
<link rel="stylesheet" href="assets/app.css?v=5">
</head>
<body class="results-body">
<?php if (!$admin): ?>
<main class="gate">
  <form class="gate-card" method="post" autocomplete="off">
    <h1>Review results</h1>
    <p>Enter your admin password.</p>
    <?php if ($error): ?><p class="gate-error" role="alert"><?= h($error) ?></p><?php endif; ?>
    <label for="password">Password</label>
    <input id="password" name="password" type="password" required autofocus>
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <button type="submit" class="btn btn-primary">Open results</button>
  </form>
</main>
<?php else: ?>
<main class="results">
  <header class="results-head">
    <h1>Review results</h1>
    <p>
      <span class="pill pill-approved"><?= $counts['approved'] ?> approved</span>
      <span class="pill pill-changes"><?= $counts['changes'] ?> need changes</span>
      <span class="pill pill-none"><?= $counts['none'] ?> not reviewed</span>
      <?php $subs = $fb['_meta']['submitted'] ?? []; ?>
      <span class="muted"><?= $subs ? 'Review sent ' . h(date('M j, g:i a', (int)end($subs))) . (count($subs) > 1 ? ' (sent ' . count($subs) . ' times)' : '') : 'Review not sent yet' ?></span>
      <a href="results.php?logout=1" class="logout">Log out</a>
    </p>
  </header>
  <table class="results-table">
    <thead><tr><th scope="col">No.</th><th scope="col">Poster</th><th scope="col">Decision</th><th scope="col">Comments</th><th scope="col">Last update</th></tr></thead>
    <tbody>
    <?php foreach ($POSTERS as $p): $e = $fb[$p['id']] ?? []; $s = $e['status'] ?? ''; ?>
      <tr>
        <td><?= h($p['id']) ?></td>
        <td><strong><?= h($p['title']) ?></strong><br><span class="muted"><?= h($p['ref']) ?><?= poster_file($p) ? '' : ' · no artwork yet' ?></span></td>
        <td><span class="pill pill-<?= h($s ?: 'none') ?>"><?= h(status_label($s)) ?></span></td>
        <td>
          <?php $cs = array_filter($e['comments'] ?? [], fn($c) => trim($c['comment']) !== ''); ?>
          <?php if (!$cs): ?><span class="muted">None</span><?php else: ?>
          <ul class="results-comments">
            <?php foreach (array_reverse($cs) as $c): ?>
            <li><span class="muted"><?= h(date('M j, g:i a', (int)$c['at'])) ?><?= $c['status'] ? ' · ' . h(status_label($c['status'])) : '' ?></span><br><?= nl2br(h($c['comment'])) ?></li>
            <?php endforeach; ?>
          </ul><?php endif; ?>
        </td>
        <td><?= !empty($e['updated']) ? h(date('M j, g:i a', (int)$e['updated'])) : '<span class="muted">-</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</main>
<?php endif; ?>
</body>
</html>
