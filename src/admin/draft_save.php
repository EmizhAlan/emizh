<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Emizh\Classes\Auth;
use Emizh\Classes\Csrf;

/**
 * Сохранение черновика предпросмотра в сессию.
 *
 * Черновик нужен, чтобы «Предпросмотр в новой вкладке» показывал
 * несохранённый текст, а не то, что лежит в data/pages/.
 * Отвечает JSON, вызывается из admin-editor.js.
 */

Auth::startSession();

header('Content-Type: application/json; charset=UTF-8');

/**
 * Ответ и выход.
 */
function draftReply(array $payload, int $status = 200): never
{
    if ($status !== 200) {
        http_response_code($status);
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!Auth::isLoggedIn()) {
    draftReply(['error' => 'Требуется вход'], 401);
}

if (!isPost() || !Csrf::verify()) {
    draftReply(['error' => 'CSRF-токен недействителен'], 419);
}

// Ключ черновика: слаг страницы или «new» для ещё не созданной
$key = trim((string)($_POST['key'] ?? ''));
if (!preg_match('/^[a-zA-Z0-9_.-]{1,80}$/', $key)) {
    draftReply(['error' => 'Некорректный ключ предпросмотра'], 422);
}

// Черновики живут в сессии, поэтому держим их компактными:
// каждый админский запрос распаковывает весь файл сессии целиком
const MAX_DRAFT_BYTES = 500000; // ~500 КБ на черновик
const MAX_DRAFTS = 6;           // сколько черновиков держать в сессии

$title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200);
$content = (string)($_POST['content'] ?? '');

if (strlen($content) > MAX_DRAFT_BYTES) {
    draftReply(['error' => 'Слишком большой текст для предпросмотра'], 413);
}

$drafts = $_SESSION['preview_draft'] ?? [];
if (!is_array($drafts)) {
    $drafts = [];
}

$drafts[$key] = [
    'title' => $title,
    'content' => $content,
    'updated' => time(),
];

// Вытесняем самые старые черновики, чтобы не раздувать сессию
if (count($drafts) > MAX_DRAFTS) {
    uasort($drafts, static fn(array $a, array $b): int => ($b['updated'] ?? 0) <=> ($a['updated'] ?? 0));
    $drafts = array_slice($drafts, 0, MAX_DRAFTS, true);
}

$_SESSION['preview_draft'] = $drafts;

// Освобождаем блокировку сессии: автосохранения идут часто,
// а параллельные запросы предпросмотра не должны ждать
session_write_close();

draftReply(['ok' => true, 'updated' => $drafts[$key]['updated']]);
