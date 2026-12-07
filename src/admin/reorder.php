<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Emizh\Classes\Auth;
use Emizh\Classes\Csrf;
use Emizh\Classes\Page;
use Emizh\Classes\Site;

// AJAX-режим: возвращаем JSON вместо редиректа
$isAjax = isset($_GET['ajax'])
    || (isset($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

if ($isAjax) {
    header('Content-Type: application/json; charset=UTF-8');
}

/**
 * Ответ в AJAX-режиме или редирект с flash-сообщением в обычном.
 */
function reorderRespond(bool $isAjax, array $payload, ?string $flashError = null): never
{
    if ($isAjax) {
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($flashError !== null) {
        $_SESSION['flash_error'] = $flashError;
    }

    adminRedirect('dashboard.php');
}

// Для AJAX не отдаём HTML-редирект — сразу 401
if (!Auth::isLoggedIn()) {
    if ($isAjax) {
        http_response_code(401);
        echo json_encode(['error' => 'Требуется вход'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    Auth::requireLogin();
}

if (!isPost()) {
    reorderRespond($isAjax, ['error' => 'Метод не поддерживается'], 'Метод не поддерживается.');
}

if (!Csrf::verify()) {
    if ($isAjax) {
        http_response_code(419);
        echo json_encode(['error' => 'CSRF-токен недействителен'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    Csrf::requireValid();
}

$action = trim((string)($_POST['action'] ?? ''));
$site = Site::load();

// ---- Полная перестановка (drag & drop) ----

if ($action === 'reorder') {
    $raw = $_POST['order'] ?? [];
    if (!is_array($raw)) {
        reorderRespond($isAjax, ['error' => 'Некорректный формат порядка']);
    }

    $existing = array_keys($site->pages());
    $newOrder = [];

    foreach ($raw as $candidate) {
        $candidate = trim((string)$candidate);
        if (Page::isValidSlug($candidate) && in_array($candidate, $existing, true)) {
            $newOrder[] = $candidate;
        }
    }

    // Страницы, которых не оказалось в присланном списке, дописываем в конец
    foreach ($existing as $slug) {
        if (!in_array($slug, $newOrder, true)) {
            $newOrder[] = $slug;
        }
    }

    $site->setPageOrder($newOrder);
    $site->save();

    if (!$isAjax) {
        $_SESSION['flash_success'] = 'Порядок страниц обновлён.';
    }

    reorderRespond($isAjax, ['ok' => true, 'order' => $site->pageOrder()]);
}

// ---- Одиночные действия (кнопки ↑ ↓, сделать главной) ----

if (!in_array($action, ['up', 'down', 'make_home'], true)) {
    reorderRespond($isAjax, ['error' => 'Неизвестное действие'], 'Неизвестное действие.');
}

$slug = trim((string)($_POST['slug'] ?? ''));

if (!Page::isValidSlug($slug) || !Page::exists($slug)) {
    reorderRespond($isAjax, ['error' => 'Страница не найдена'], 'Страница не найдена.');
}

// Синхронизируем порядок на случай, если в site.json чего-то не хватает
$site->syncPageOrder();
$order = $site->pageOrder();

$index = array_search($slug, $order, true);
if ($index === false) {
    reorderRespond($isAjax, ['error' => 'Ошибка порядка страниц'], 'Ошибка порядка страниц.');
}

if ($action === 'up') {
    if ($index > 0) {
        // Меняем местами с предыдущей
        $temp = $order[$index - 1];
        $order[$index - 1] = $order[$index];
        $order[$index] = $temp;
        $site->setPageOrder($order);
        $site->save();
    }
} elseif ($action === 'down') {
    if ($index < count($order) - 1) {
        // Меняем местами со следующей
        $temp = $order[$index + 1];
        $order[$index + 1] = $order[$index];
        $order[$index] = $temp;
        $site->setPageOrder($order);
        $site->save();
    }
} elseif ($action === 'make_home') {
    $site->setHomePage($slug);
    $site->save();
}

if ($isAjax) {
    echo json_encode(['ok' => true, 'order' => $site->pageOrder()], JSON_UNESCAPED_UNICODE);
    exit;
}

$_SESSION['flash_success'] = $action === 'make_home'
    ? 'Страница назначена главной.'
    : 'Порядок страниц обновлён.';

adminRedirect('dashboard.php');