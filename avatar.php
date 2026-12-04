<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
require_once __DIR__ . '/includes/user_avatar.php';

$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!is_int($userId) || $userId < 1) {
    http_response_code(404);
    exit;
}
if ($userId !== (int) auth_user()['id'] && !can('user.manage')) {
    http_response_code(404);
    exit;
}

$stmt = $pdo->prepare('SELECT avatar_path FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$filename = $stmt->fetchColumn();
if (!is_string($filename) || !preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $filename)) {
    http_response_code(404);
    exit;
}

$path = __DIR__ . '/storage/uploads/avatars/' . $filename;
if (!is_file($path) || !is_readable($path)) {
    http_response_code(404);
    exit;
}

$mimeByExtension = [
    'jpg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
];
$extension = pathinfo($filename, PATHINFO_EXTENSION);
if (!isset($mimeByExtension[$extension])) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $mimeByExtension[$extension]);
header('Content-Length: ' . (string) filesize($path));
header('Cache-Control: private, no-cache, must-revalidate');
header('Content-Disposition: inline; filename="avatar.' . $extension . '"');
readfile($path);
