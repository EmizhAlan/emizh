<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Emizh\Classes\Auth;
use Emizh\Classes\Csrf;
use Emizh\Classes\RateLimit;

if (!isPost()) {
    adminRedirect('./');
}

Csrf::requireValid();

if (!Auth::ownerExists()) {
    $_SESSION['flash_error'] = 'Владелец ещё не создан.';
    adminRedirect('./');
}

$username = trim((string)($_POST['username'] ?? ''));
$password = (string)($_POST['password'] ?? '');

if ($username === '' || $password === '') {
    $_SESSION['flash_error'] = 'Заполните все поля.';
    adminRedirect('./');
}

// ↓↓↓ ЭТИ ДВЕ СТРОКИ У ТЕБЯ ПРОПУЩЕНЫ ↓↓↓
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$rateKey = 'login:' . $ip . ':' . mb_strtolower($username);
// ↑↑↑ ЭТИ ДВЕ СТРОКИ У ТЕБЯ ПРОПУЩЕНЫ ↑↑↑

if (!RateLimit::check($rateKey)) {
    $wait = RateLimit::secondsUntilRetry($rateKey);
    $_SESSION['_rate_hint'] = ['until' => time() + $wait];
    adminRedirect('./');
}

if (!Auth::login($username, $password)) {
    RateLimit::hit($rateKey);
    $wait = RateLimit::secondsUntilRetry($rateKey);
    if ($wait > 0) {
        $_SESSION['_rate_hint'] = ['until' => time() + $wait];
    }
    sleep(1);
    $_SESSION['flash_error'] = 'Неверный логин или пароль.';
    adminRedirect('./');
}

unset($_SESSION['_rate_hint']);
RateLimit::clear($rateKey);

$_SESSION['flash_success'] = 'Вы вошли в админку.';
adminRedirect('dashboard.php');