<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Restore hanya dapat dijalankan dari command line.\n");
    exit(1);
}

if (in_array('--help', $argv ?? [], true)) {
    echo "Usage: php database/restore.php --file=storage/backups/file.sql --yes\n";
    echo "Environment: DB_HOST, DB_PORT, DB_USER, DB_PASS, MYSQL_BIN\n";
    exit(0);
}

$options = getopt('', ['file:', 'yes', 'help']);
$file = (string) ($options['file'] ?? '');
$confirmed = isset($options['yes']);

if ($file === '' || !is_file($file) || filesize($file) === 0) {
    fwrite(STDERR, "File backup tidak ditemukan atau kosong. Gunakan --file=path.sql.\n");
    exit(1);
}
if (!$confirmed) {
    fwrite(STDERR, "Restore akan menimpa database. Jalankan ulang dengan --yes setelah memastikan backup aman.\n");
    exit(2);
}

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '';
$mysql = (string) (getenv('MYSQL_BIN') ?: 'mysql');

$command = [
    $mysql,
    '--host=' . $host,
    '--port=' . $port,
    '--user=' . $user,
    '--default-character-set=utf8mb4',
    '--binary-mode',
];

$env = getenv();
$env['MYSQL_PWD'] = $pass;

$descriptors = [
    0 => ['file', $file, 'rb'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];

$process = @proc_open($command, $descriptors, $pipes, null, $env);
if (!is_resource($process)) {
    fwrite(STDERR, "Gagal menjalankan {$mysql}. Pastikan MySQL client tools tersedia atau set MYSQL_BIN.\n");
    exit(1);
}

$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);

if ($exitCode !== 0) {
    fwrite(STDERR, "Restore gagal (exit {$exitCode}). " . trim((string) $stderr) . "\n");
    exit(1);
}

echo 'RESTORE_OK file=' . $file . ' host=' . $host . PHP_EOL;
if (trim((string) $stdout) !== '') {
    echo trim((string) $stdout) . PHP_EOL;
}
