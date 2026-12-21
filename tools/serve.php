<?php

declare(strict_types=1);

/**
 * Локальный сервер для разработки emizh.
 *
 * Запускает встроенный сервер PHP с корнем src/ и маршрутизатором,
 * который повторяет правила src/.htaccess (закрывает classes/,
 * defaults/, bootstrap.php и скрытые файлы). Данные сайта (data/,
 * owner.json, emizh.log) создаются в корне проекта и не попадают в git.
 *
 * Использование:
 *
 *     php tools/serve.php                  # http://127.0.0.1:8000
 *     php tools/serve.php8080              # http://127.0.0.1:8080
 *     php tools/serve.php --port=9000
 *     php tools/serve.php --host=0.0.0.0 --port=8000
 */

$root    = dirname(__DIR__);
$docroot = $root . DIRECTORY_SEPARATOR . 'src';
$router  = $root . DIRECTORY_SEPARATOR . 'tools' . DIRECTORY_SEPARATOR . 'router.php';

$host = '127.0.0.1';
$port = 8000;

$usage = "Использование: php tools/serve.php [порт] [--host=127.0.0.1] [--port=8000]\n";

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--host=')) {
        $host = substr($arg, 7);
    } elseif (str_starts_with($arg, '--port=')) {
        $port = (int) substr($arg, 7);
    } elseif (ctype_digit($arg)) {
        $port = (int) $arg;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo $usage;
        exit(0);
    } else {
        fwrite(STDERR, 'Неизвестный аргумент: ' . $arg . "\n");
        fwrite(STDERR, $usage);
        exit(1);
    }
}

if ($host === '') {
    $host = '127.0.0.1';
}

if ($port < 1 || $port > 65535) {
    fwrite(STDERR, 'Некорректный порт: ' . $port . "\n");
    exit(1);
}

if (!is_dir($docroot) || !is_file($docroot . DIRECTORY_SEPARATOR . 'index.php')) {
    fwrite(STDERR, "Ошибка: не найдена папка src/ с index.php.\n");
    fwrite(STDERR, "Запускайте скрипт из корня проекта: php tools/serve.php\n");
    exit(1);
}

if (!is_file($router)) {
    fwrite(STDERR, 'Ошибка: не найден маршрутизатор tools/router.php.' . "\n");
    exit(1);
}

$displayHost = $host === '0.0.0.0' ? '127.0.0.1' : $host;
$baseUrl     = 'http://' . $displayHost . ':' . $port . '/';
$dataDir     = dirname($docroot) . DIRECTORY_SEPARATOR . 'data';

echo "=== emizh: локальный сервер ===\n";
echo "Сайт:       {$baseUrl}\n";
echo "Админка:    {$baseUrl}admin/\n";
echo "Корень:     {$docroot}\n";
echo "Данные:     {$dataDir}\n";
echo "Остановить: Ctrl+C\n\n";

$command = escapeshellarg(PHP_BINARY)
    . ' -S ' . escapeshellarg($host . ':' . $port)
    . ' -t ' . escapeshellarg($docroot)
    . ' ' . escapeshellarg($router);

passthru($command, $exitCode);
exit($exitCode);