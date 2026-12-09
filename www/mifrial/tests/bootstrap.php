<?php

declare(strict_types=1);

use Mifrial\Core\SmartTable\Tests\Support\TestDatabaseGuard;

$root = dirname(__DIR__);
$autoload = $root . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}

$configFile = $root . '/config/test.php';
if (!is_file($configFile)) {
    return;
}

$config = require $configFile;

// Тестовая БД пересоздаётся с нуля, но файловый кэш переживает прогоны.
// Ключи кэша содержат id строк, которые после DROP начинаются заново,
// поэтому старые записи могли бы вернуть чужой набор правил. Чистим только
// каталог внутри var/cache, чтобы не задеть боевой кэш при кривом конфиге.
$cache = $config['cache'] ?? null;
$cachePath = is_array($cache) && is_string($cache['path'] ?? null) ? $cache['path'] : '';
$testCacheRoot = realpath($root . '/var/cache');
$realCachePath = $cachePath === '' ? false : realpath($cachePath);
if (
    $testCacheRoot !== false
    && $realCachePath !== false
    && str_starts_with($realCachePath, $testCacheRoot . DIRECTORY_SEPARATOR)
) {
    removeDirectory($realCachePath);
}

$db = $config['db'] ?? null;
if (!is_array($db)) {
    return;
}

$portEnv = getenv('MIFRIAL_TEST_DB_PORT');
if (is_string($portEnv) && ctype_digit($portEnv)) {
    $db['port'] = (int) $portEnv;
}

$host = (string) ($db['host'] ?? '127.0.0.1');
$port = (int) ($db['port'] ?? 3306);
$database = (string) ($db['database'] ?? '');
$username = (string) ($db['username'] ?? '');
$password = (string) ($db['password'] ?? '');
$charset = (string) ($db['charset'] ?? 'utf8mb4');
if ($database === '') {
    return;
}

$dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $database, $charset);
try {
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 2,
    ]);
} catch (PDOException $exception) {
    // MySQL недоступен: unit-тесты должны работать и без него.
    return;
}

// Тестовый bootstrap сносит все таблицы БД из config/test.php. Если этот
// конфиг случайно указывает на dev-БД, лучше упасть до первого DROP.
TestDatabaseGuard::assertNotDevDatabase($host, $port, $database);
define(TestDatabaseGuard::MARKER, $database);

$tableNames = $pdo->query(
    "SELECT table_name FROM information_schema.tables "
    . "WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'",
)->fetchAll(PDO::FETCH_COLUMN);

$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
try {
    foreach ($tableNames as $tableName) {
        if (!is_string($tableName) || $tableName === '') {
            continue;
        }

        $quoted = '`' . str_replace('`', '``', $tableName) . '`';
        $pdo->exec('DROP TABLE IF EXISTS ' . $quoted);
    }
} finally {
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
}

/**
 * Удаляет каталог кэша вместе с содержимым.
 *
 * @param string $path Каталог.
 *
 * @return void
 */
function removeDirectory(string $path): void
{
    if (!is_dir($path) || is_link($path)) {
        return;
    }

    $iterator = new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS);
    foreach ($iterator as $entry) {
        $entryPath = $entry->getPathname();
        if ($entry->isDir() && !$entry->isLink()) {
            removeDirectory($entryPath);
            continue;
        }

        unlink($entryPath);
    }

    rmdir($path);
}
