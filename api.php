<?php
// Saves one review (decision and/or comment) and emails a notice.
require __DIR__ . '/inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

function fail(int $code, string $msg): void { http_response_code($code); echo json_encode(['ok' => false, 'error' => $msg]); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(405, 'POST only');
if (empty($_SESSION['reviewer'])) fail(403, 'Please enter the PIN again.');
if (!check_csrf($_POST['csrf'] ?? null)) fail(403, 'Your session expired. Please reload the page.');

/* ---- "I'm done, send my review": one summary email of everything ---- */
if (($_POST['action'] ?? '') === 'finish') {
    if (!empty($_SESSION['last_finish']) && time() - $_SESSION['last_finish'] < 30) fail(429, 'Your review was just sent. Please wait a moment before sending again.');
    $fb = read_json('feedback.json');
    $lines = []; $counts = ['approved' => 0, 'changes' => 0, 'none' => 0];
    foreach ($POSTERS as $p) {
        if (!poster_file($p)) continue;
        $e = $fb[$p['id']] ?? [];
        $s = $e['status'] ?? '';
        $counts[$s ?: 'none']++;
        $lines[] = "No. {$p['id']}  {$p['title']}  ({$p['ref']})";
        $lines[] = "    " . status_label($s);
        foreach (($e['comments'] ?? []) as $c) {
            if (trim($c['comment']) === '') continue;
            $lines[] = "    - " . str_replace("\n", "\n      ", $c['comment']) . "  [" . date('M j, g:i a', (int)$c['at']) . "]";
        }
        $lines[] = '';
    }
    $now = time();
    update_json('feedback.json', function (array $d) use ($now) {
        $d['_meta']['submitted'][] = $now;
        return $d;
    });
    $_SESSION['last_finish'] = $now;

    $body  = "The poster review has been sent.\n\n";
    $body .= "{$counts['approved']} approved, {$counts['changes']} need changes, {$counts['none']} not reviewed.\n\n";
    $body .= implode("\n", $lines);
    $body .= "\nFull results: " . rtrim((string)$CONFIG['base_url'], '/') . "/results.php\n";
    $sent = false;
    $to = (string)$CONFIG['notify_email'];
    if (filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $subject = "Poster review complete: {$counts['approved']} approved, {$counts['changes']} need changes";
        $from = filter_var($CONFIG['mail_from'], FILTER_VALIDATE_EMAIL) ? $CONFIG['mail_from'] : 'noreply@localhost';
        $headers = "From: Poster Review <{$from}>\r\nContent-Type: text/plain; charset=UTF-8\r\n";
        $sent = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
    }
    echo json_encode(['ok' => true, 'emailed' => $sent, 'when' => date('M j, g:i a', $now), 'counts' => $counts]);
    exit;
}

$id = preg_replace('/[^0-9]/', '', (string)($_POST['id'] ?? ''));
$poster = poster_by_id($POSTERS, $id);
if (!$poster || !poster_file($poster)) fail(400, 'Unknown poster');

$status = (string)($_POST['status'] ?? '');
if (!in_array($status, ['', 'approved', 'changes'], true)) fail(400, 'Unknown decision');
$comment = trim(str_replace("\r", '', (string)($_POST['comment'] ?? '')));
$comment = mb_substr($comment, 0, 2000);
if ($status === '' && $comment === '') fail(400, 'Choose Approve or Needs changes, or write a comment.');

// throttle: at most one save per second per session
if (!empty($_SESSION['last_save']) && microtime(true) - $_SESSION['last_save'] < 1.0) fail(429, 'Please wait a moment.');
$_SESSION['last_save'] = microtime(true);

$now = time();
$data = update_json('feedback.json', function (array $d) use ($id, $status, $comment, $now) {
    $e = $d[$id] ?? ['status' => '', 'updated' => 0, 'comments' => []];
    if ($status !== '') $e['status'] = $status;
    $e['updated'] = $now;
    $e['comments'][] = ['status' => $status, 'comment' => $comment, 'at' => $now];
    $d[$id] = $e;
    return $d;
});
$entry = $data[$id];

$visible = array_values(array_filter(array_reverse($entry['comments']), fn($c) => trim($c['comment']) !== ''));
$reviewed = 0; $nA = 0; $nC = 0;
foreach ($POSTERS as $p) {
    if (!poster_file($p)) continue;
    $s = $data[$p['id']]['status'] ?? '';
    if ($s !== '') $reviewed++;
    if ($s === 'approved') $nA++;
    if ($s === 'changes') $nC++;
}
echo json_encode([
    'ok' => true,
    'status' => $entry['status'],
    'statusLabel' => status_label($entry['status']),
    'reviewed' => $reviewed, 'approved' => $nA, 'changes' => $nC,
    'comments' => array_map(fn($c) => ['when' => date('M j, g:i a', (int)$c['at']), 'text' => $c['comment']], $visible),
]);
