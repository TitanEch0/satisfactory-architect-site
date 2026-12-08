<?php
/*
 * One-shot deploy of the site (the subscription has no shell access).
 *
 *   1. upload release.zip to <root>/deploy/release.zip
 *   2. upload this file as <root>/public/_deploy-<random>.php with __TOKEN__ and __SHA256__ replaced
 *   3. call https://satisfactory.example.com/_deploy-<random>.php?token=<token>
 *
 * It unpacks the zip, swaps <root>/app, refreshes <root>/public (keeps files that are not part of the release),
 * creates config.php/data on the first run, and deletes itself in every case.
 */
declare(strict_types=1);

const TOKEN = '__TOKEN__';
const SHA256 = '__SHA256__';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
register_shutdown_function(fn () => @unlink(__FILE__));

$root = dirname(__DIR__);
$log = [];
$out = function (int $status, array $extra = []) use (&$log): never {
    http_response_code($status);
    echo json_encode(['ok' => $status === 200, 'log' => $log] + $extra, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
};

// the placeholders must have been replaced with a random token and the release checksum (the template is public)
if (!preg_match('/^[A-Za-z0-9]{32,}$/', TOKEN) || !preg_match('/^[a-f0-9]{64}$/', SHA256) || !is_writable(__DIR__)) {
    $out(500, ['error' => 'runner not prepared']);
}
if (!hash_equals(TOKEN, (string) ($_GET['token'] ?? ''))) {
    $out(403);
}

// one run at a time (a retried request must not swap directories twice)
$lockFile = @fopen($root . '/deploy/.deploy.lock', 'c');
if ($lockFile === false || !flock($lockFile, LOCK_EX | LOCK_NB)) {
    $out(409, ['error' => 'deploy already running']);
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir) || is_link($dir)) {
        @unlink($dir);
        return;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($dir);
}

function rcopy(string $src, string $dst): int
{
    $n = 0;
    if (!is_dir($dst)) {
        mkdir($dst, 0755, true);
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $f) {
        $target = $dst . '/' . substr($f->getPathname(), strlen($src) + 1);
        if ($f->isDir()) {
            if (!is_dir($target)) {
                mkdir($target, 0755, true);
            }
        } else {
            copy($f->getPathname(), $target) || throw new RuntimeException("copy failed: $target");
            chmod($target, 0644);
            $n++;
        }
    }
    return $n;
}

try {
    $zipFile = "$root/deploy/release.zip";
    if (!is_file($zipFile)) {
        throw new RuntimeException('release.zip missing');
    }
    $sha = hash_file('sha256', $zipFile);
    if (!hash_equals(SHA256, $sha)) {
        throw new RuntimeException("sha256 mismatch: $sha");
    }
    $log[] = 'zip ok (' . filesize($zipFile) . ' bytes)';

    $staging = "$root/deploy/staging";
    rrmdir($staging);
    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) {
        throw new RuntimeException('cannot open zip');
    }
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if (str_contains($name, '..') || str_starts_with($name, '/')) {
            throw new RuntimeException("unsafe path in zip: $name");
        }
    }
    $zip->extractTo($staging) || throw new RuntimeException('extract failed');
    $zip->close();
    foreach (['app/api.php', 'app/bootstrap.php', 'public/index.html', 'public/api/index.php', 'public/.htaccess'] as $must) {
        if (!is_file("$staging/$must")) {
            throw new RuntimeException("release incomplete: $must");
        }
    }
    $log[] = 'extracted';

    // consistent database backup before the new code migrates the schema
    if (is_file("$root/data/community.sqlite")) {
        $backup = "$root/deploy/community-" . date('Ymd-His') . '.sqlite';
        $pdo = new PDO('sqlite:' . "$root/data/community.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('VACUUM INTO ' . $pdo->quote($backup));
        $pdo = null;
        chmod($backup, 0600);
        $log[] = 'db backup ' . basename($backup) . ' (' . filesize($backup) . ' bytes)';
        // keep the 5 newest backups
        $backups = glob("$root/deploy/community-*.sqlite") ?: [];
        rsort($backups);
        foreach (array_slice($backups, 5) as $old) {
            unlink($old);
        }
    }

    // app: swap the whole directory
    $prev = "$root/deploy/app-prev";
    rrmdir($prev);
    if (is_dir("$root/app")) {
        rename("$root/app", $prev);
    }
    rename("$staging/app", "$root/app");
    $log[] = 'app swapped';

    // public: replace the hashed bundle, overwrite the rest, keep foreign files
    rrmdir("$root/public/_app");
    $log[] = 'public: ' . rcopy("$staging/public", "$root/public") . ' files';

    if (!is_file("$root/config.php")) {
        copy("$staging/config.example.php", "$root/config.php");
        chmod("$root/config.php", 0600);
        $log[] = 'config.php created from example';
    }
    if (!is_dir("$root/data")) {
        mkdir("$root/data", 0700);
        $log[] = 'data/ created';
    }
    copy("$staging/VERSION", "$root/VERSION");
    foreach (glob("$root/public/envcheck-*.php") ?: [] as $f) {
        unlink($f);
        $log[] = 'removed ' . basename($f);
    }
    rrmdir($staging);

    // smoke test: database + migrations
    require "$root/app/bootstrap.php";
    $log[] = 'db schema version ' . db()->query('PRAGMA user_version')->fetchColumn();
    $log[] = 'version ' . trim((string) file_get_contents("$root/VERSION"));
    $out(200);
} catch (Throwable $e) {
    $log[] = 'ERROR: ' . $e->getMessage();
    $out(500);
}
