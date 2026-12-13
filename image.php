<?php
// Serves poster images only to people who entered the PIN (or the admin).
require __DIR__ . '/inc/bootstrap.php';

if (empty($_SESSION['reviewer']) && empty($_SESSION['admin'])) { http_response_code(403); exit; }

$id = preg_replace('/[^0-9]/', '', (string)($_GET['id'] ?? ''));
$p = poster_by_id($POSTERS, $id);
$src = $p ? poster_file($p) : null;
if (!$src) { http_response_code(404); exit; }

$size = ($_GET['size'] ?? 'thumb') === 'full' ? 'full' : 'thumb';
$file = $src;

if ($size === 'thumb' && function_exists('imagecreatefromjpeg')) {
    $dir = DATA_DIR . '/thumbs';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $thumb = $dir . '/' . $id . '.jpg';
    if (!is_file($thumb) || filemtime($thumb) < filemtime($src)) {
        $info = @getimagesize($src);
        $img = null;
        if ($info && $info[2] === IMAGETYPE_JPEG) $img = @imagecreatefromjpeg($src);
        elseif ($info && $info[2] === IMAGETYPE_PNG) $img = @imagecreatefrompng($src);
        if ($img) {
            $w = imagesx($img); $hgt = imagesy($img);
            $tw = min($w, thumb_width($w > $hgt)); $th = (int)round($hgt * $tw / $w);
            $t = imagecreatetruecolor($tw, $th);
            imagecopyresampled($t, $img, 0, 0, 0, 0, $tw, $th, $w, $hgt);
            imagejpeg($t, $thumb, 82);
            imagedestroy($t); imagedestroy($img);
        }
    }
    if (is_file($thumb)) $file = $thumb;
}

$type = (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'png') ? 'image/png' : 'image/jpeg';
$etag = '"' . md5($file . filemtime($file) . filesize($file)) . '"';
header('Content-Type: ' . $type);
header('Cache-Control: private, max-age=3600');
header('ETag: ' . $etag);
if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
header('Content-Length: ' . filesize($file));
readfile($file);
