<?php

declare(strict_types=1);

const USER_AVATAR_MAX_BYTES = 2097152;

function save_user_avatar(array $file): string
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        $message = match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran foto maksimal 2 MB.',
            UPLOAD_ERR_NO_FILE => 'Pilih foto terlebih dahulu.',
            default => 'Foto gagal diunggah. Silakan coba lagi.',
        };
        throw new RuntimeException($message);
    }

    $temporaryPath = (string) ($file['tmp_name'] ?? '');
    if ($temporaryPath === '' || !is_uploaded_file($temporaryPath)) {
        throw new RuntimeException('Berkas foto tidak valid.');
    }

    $size = filesize($temporaryPath);
    if ($size === false || $size < 1 || $size > USER_AVATAR_MAX_BYTES) {
        throw new RuntimeException('Ukuran foto maksimal 2 MB.');
    }

    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
    $image = @getimagesize($temporaryPath);
    if (!is_string($mime) || !isset($extensions[$mime]) || $image === false || ($image['mime'] ?? '') !== $mime) {
        throw new RuntimeException('Format foto harus JPG, PNG, atau WebP yang valid.');
    }

    $width = (int) ($image[0] ?? 0);
    $height = (int) ($image[1] ?? 0);
    if ($width < 1 || $height < 1 || $width > 4000 || $height > 4000 || $width * $height > 16000000) {
        throw new RuntimeException('Resolusi foto terlalu besar. Maksimal 4.000 × 4.000 piksel.');
    }

    $directory = dirname(__DIR__) . '/storage/uploads/avatars';
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Folder penyimpanan foto tidak dapat dibuat.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($temporaryPath, $directory . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('Foto tidak dapat disimpan.');
    }

    return $filename;
}

function delete_user_avatar(?string $filename): bool
{
    if ($filename === null || $filename === '') {
        return true;
    }
    if (!preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $filename)) {
        return false;
    }

    $path = dirname(__DIR__) . '/storage/uploads/avatars/' . $filename;
    return !is_file($path) || unlink($path);
}

function user_avatar_markup(array $user, string $class = 'avatar'): string
{
    $class = e($class);
    if (!empty($user['avatar_path']) && (int) ($user['id'] ?? 0) > 0) {
        return '<img class="' . $class . ' avatar-photo" src="avatar.php?id='
            . (int) $user['id'] . '" alt="" aria-hidden="true">';
    }

    $initials = name_initials((string) ($user['nama'] ?? ''));
    return '<span class="' . $class . '" aria-hidden="true">' . e($initials ?: 'U') . '</span>';
}
