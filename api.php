<?php
// Saves one review (decision and/or comment) and emails a notice.
require __DIR__ . '/inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

function fail(int $code, string $msg): void { http_response_code($code); echo json_encode(['ok' => false, 'error' => $msg]); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(405, 'POST only');
if (empty($_SESSION['reviewer'])) fail(403, 'Please enter the PIN again.');
if (!check_csrf($_POST['csrf'] ?? null)) fail(403, 'Your session expired. Please reload the page.');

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

// email notice (best effort; never blocks the save)
$to = (string)$CONFIG['notify_email'];
if (filter_var($to, FILTER_VALIDATE_EMAIL)) {
    $label = $status !== '' ? status_label($status) : 'Comment';
    $subject = 'Poster review: No. ' . $id . ' ' . $poster['title'] . ' - ' . $label;
    $body  = "Poster No. {$id}: {$poster['title']} ({$poster['ref']})\n";
    $body .= "Decision: " . status_label($entry['status']) . "\n";
    if ($comment !== '') $body .= "\nComment:\n{$comment}\n";
    $body .= "\nAll feedback: " . rtrim((string)$CONFIG['base_url'], '/') . "/results.php\n";
    $from = filter_var($CONFIG['mail_from'], FILTER_VALIDATE_EMAIL) ? $CONFIG['mail_from'] : 'noreply@localhost';
    $headers = "From: Poster Review <{$from}>\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
}

$visible = array_values(array_filter(array_reverse($entry['comments']), fn($c) => trim($c['comment']) !== ''));
$reviewed = 0;
foreach ($data as $e) { if (!empty($e['status'])) $reviewed++; }
echo json_encode([
    'ok' => true,
    'status' => $entry['status'],
    'statusLabel' => status_label($entry['status']),
    'reviewed' => $reviewed,
    'comments' => array_map(fn($c) => ['when' => date('M j, g:i a', (int)$c['at']), 'text' => $c['comment']], $visible),
]);
