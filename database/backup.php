<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Backup hanya dapat dijalankan dari command line.\n");
    exit(1);
}

if (in_array('--help', $argv ?? [], true)) {
    echo "Usage: php database/backup.php [--keep=N] [--dir=/path/to/backups]\n";
    echo "Environment: BACKUP_DIR, BACKUP_RETENTION_DAYS, MYSQLDUMP_BIN\n";
    exit(0);
}

require_once dirname(__DIR__) . '/config/config.php';

$options = getopt('', ['keep:', 'dir:']);
$backupDir = (string) ($options['dir'] ?? getenv('BACKUP_DIR') ?: dirname(__DIR__) . '/storage/backups');
$retention = (int) ($options['keep'] ?? getenv('BACKUP_RETENTION_DAYS') ?: 14);
$retention = max(1, $retention);
$mysqldump = (string) (getenv('MYSQLDUMP_BIN') ?: 'mysqldump');

if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
    fwrite(STDERR, "Tidak dapat membuat folder backup: {$backupDir}\n");
    exit(1);
}
if (!is_writable($backupDir)) {
    fwrite(STDERR, "Folder backup tidak writable: {$backupDir}\n");
    exit(1);
}
@chmod($backupDir, 0700);

$lockPath = $backupDir . '/.backup.lock';
$lock = fopen($lockPath, 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Backup lain sedang berjalan.\n");
    exit(1);
}

$stamp = date('Ymd_His');
$baseName = DB_NAME . '_' . $stamp;
$tmpPath = $backupDir . '/' . $baseName . '.sql.tmp';
$finalPath = $backupDir . '/' . $baseName . '.sql';

$command = [
    $mysqldump,
    '--host=' . DB_HOST,
    '--port=' . DB_PORT,
    '--user=' . DB_USER,
    '--single-transaction',
    '--quick',
    '--triggers',
    '--no-tablespaces',
    '--default-character-set=' . DB_CHARSET,
    '--databases',
    DB_NAME,
];

$env = getenv();
$env['MYSQL_PWD'] = DB_PASS;

$descriptors = [
    1 => ['file', $tmpPath, 'wb'],
    2 => ['pipe', 'w'],
];

$process = @proc_open($command, $descriptors, $pipes, null, $env);
if (!is_resource($process)) {
    fwrite(STDERR, "Gagal menjalankan {$mysqldump}. Pastikan MySQL client tools tersedia atau set MYSQLDUMP_BIN.\n");
    @unlink($tmpPath);
    exit(1);
}

$stderr = stream_get_contents($pipes[2]);
fclose($pipes[2]);
$exitCode = proc_close($process);

if ($exitCode !== 0 || !is_file($tmpPath) || filesize($tmpPath) === 0) {
    @unlink($tmpPath);
    $detail = trim((string) $stderr);
    fwrite(STDERR, "Backup gagal (exit {$exitCode})." . ($detail !== '' ? " {$detail}" : '') . "\n");
    exit(1);
}

rename($tmpPath, $finalPath);
@chmod($finalPath, 0600);
$hash = hash_file('sha256', $finalPath);
if ($hash === false) {
    fwrite(STDERR, "Backup dibuat tetapi checksum gagal: {$finalPath}\n");
    exit(1);
}
file_put_contents($finalPath . '.sha256', $hash . '  ' . basename($finalPath) . PHP_EOL, LOCK_EX);
@chmod($finalPath . '.sha256', 0600);

$files = glob($backupDir . '/' . DB_NAME . '_*.sql') ?: [];
rsort($files, SORT_STRING);
foreach (array_slice($files, $retention) as $oldFile) {
    @unlink($oldFile);
    @unlink($oldFile . '.sha256');
}

flock($lock, LOCK_UN);
fclose($lock);
@unlink($lockPath);

echo 'BACKUP_OK path=' . $finalPath
    . ' bytes=' . filesize($finalPath)
    . ' sha256=' . $hash
    . ' retention=' . $retention . PHP_EOL;
