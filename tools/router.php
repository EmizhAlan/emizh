<?php

declare(strict_types=1);

/**
 * Маршрутизатор встроенного сервера PHP (см. tools/serve.php).
 *
 * Повторяет правила из src/.htaccess: закрывает служебные папки
 * classes/ и defaults/, файл bootstrap.php и скрытые файлы
 * (.htaccess, .git и т.п.). Для остального возвращает false,
 * чтобы сервер отдал запрос как обычно.
 */

$uri  = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));

$segments = array_values(array_filter(
    explode('/', $path),
    static fn(string $segment): bool => $segment !== ''
));

$blocked = false;

// Скрытые файлы и папки (начинаются с точки)
foreach ($segments as $segment) {
    if ($segment[0] === '.') {
        $blocked = true;
        break;
    }
}

// Служебные пути из .htaccess
if (!$blocked && $segments !== []) {
    $first = strtolower($segments[0]);
    if (in_array($first, ['classes', 'defaults'], true) || $first === 'bootstrap.php') {
        $blocked = true;
    }
}

if ($blocked) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Not Found';
    return true;
}

return false;