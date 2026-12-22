<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Emizh\Classes\Auth;
use Emizh\Classes\LinkChecker;
use Emizh\Classes\Page;
use Emizh\Classes\Site;
use Emizh\Classes\Markdown;

/**
 * Полностраничный предпросмотр черновика.
 *
 * Открывается в отдельной вкладке из редактора. Показывает несохранённый
 * текст в окружении настоящего шаблона сайта и обновляется через
 * BroadcastChannel, пока вкладка редактора открыта.
 */

if (!Auth::isLoggedIn()) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Предпросмотр доступен только в панели управления.';
    exit;
}

/**
 * Экранирование для безопасного вывода в HTML.
 */
function previewE(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$site = Site::loadSafe();

$key = trim((string)($_GET['key'] ?? ''));
if (!preg_match('/^[a-zA-Z0-9_.-]{1,80}$/', $key)) {
    $key = '';
}

$draft = null;
$drafts = $_SESSION['preview_draft'] ?? [];
if ($key !== '' && is_array($drafts) && isset($drafts[$key]) && is_array($drafts[$key])) {
    $draft = $drafts[$key];
}

// Если черновика ещё нет — показываем сохранённую версию страницы (если она есть)
$savedPage = ($key !== '') ? $site->pageBySlug($key) : null;

if ($draft !== null) {
    $title   = (string)($draft['title'] ?? '');
    $content = (string)($draft['content'] ?? '');
    $updated = (int)($draft['updated'] ?? 0);
    $hasContent = true;
} elseif ($savedPage !== null) {
    $title   = $savedPage->title();
    $content = $savedPage->content();
    $updated = 0;
    $hasContent = true;
} else {
    $title   = '';
    $content = '';
    $updated = 0;
    $hasContent = false;
}

$markdown    = new Markdown();
$checker     = new LinkChecker();
$issues      = $checker->check($content, array_keys(Page::loadAll()));
$siteTitle   = $site->title();
$theme       = $site->theme();
$accentColor = $site->accentColor();
$fullTitle   = $title !== '' ? $title . ' — ' . $siteTitle : $siteTitle;

$initialStatus = $updated > 0
    ? 'Обновлён в ' . date('H:i', $updated)
    : 'Ожидание правок…';

?><!DOCTYPE html>
<html lang="ru" data-theme="<?= previewE($theme) ?>" style="--accent: <?= previewE($accentColor) ?>; --accent-hover: <?= previewE($site->accentHoverColor()) ?>; --accent-soft: <?= previewE($site->accentSoftColor()) ?>; --accent-contrast: <?= previewE($site->accentOnColor()) ?>; --font: <?= previewE($site->fontStack()) ?>;">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= previewE($fullTitle) ?></title>
    <?php if ($site->faviconIco() !== ''): ?>
        <link rel="icon" type="image/x-icon" href="../media.php?file=<?= urlencode(basename($site->faviconIco())) ?>">
    <?php elseif ($site->favicon() !== ''): ?>
        <?php $faviconExt = strtolower(pathinfo($site->favicon(), PATHINFO_EXTENSION)); ?>
        <?php if ($faviconExt === 'svg'): ?>
            <link rel="icon" type="image/svg+xml" href="../media.php?file=<?= urlencode(basename($site->favicon())) ?>">
        <?php else: ?>
            <link rel="icon" type="image/png" href="../media.php?file=<?= urlencode(basename($site->favicon())) ?>">
        <?php endif; ?>
    <?php elseif ($site->logo() !== ''): ?>
        <link rel="icon" type="image/png" href="../media.php?file=<?= urlencode(basename($site->logo())) ?>">
    <?php endif; ?>
    <?php $googleFontUrl = $site->googleFontStylesheet(); ?>
    <?php if ($googleFontUrl !== null): ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="stylesheet" href="<?= previewE($googleFontUrl) ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="../assets/app.css">
    <?php if ($site->customCss() !== ''): ?>
        <style><?= str_ireplace('</style', '<\\/style', $site->customCss()) ?></style>
    <?php endif; ?>
    <script src="../assets/theme.js"></script>
</head>
<body class="is-preview" data-preview-key="<?= previewE($key) ?>">

<div class="preview-banner">
    <div class="container preview-banner-inner">
        <span class="preview-banner-badge">Черновик</span>
        <span class="preview-banner-note">Изменения видны сразу, но ещё не сохранены на сайте.</span>
        <span class="preview-banner-status" id="preview-status" aria-live="polite"><?= previewE($initialStatus) ?></span>
    </div>
</div>

<header class="site-header">
    <div class="container">
        <a href="../" class="site-title" style="display: flex; align-items: center; gap: 12px; text-decoration: none;">
            <?php if ($site->logo() !== '' && $site->showLogoInHeader()): ?>
                <img src="../media.php?file=<?= urlencode(basename($site->logo())) ?>"
                     alt="<?= previewE($siteTitle) ?>"
                     style="height: 32px; width: auto; display: block;">
            <?php endif; ?>
            <span><?= previewE($siteTitle) ?></span>
        </a>

        <div class="site-header-actions">
            <nav class="site-nav">
                <?php foreach ($site->navPages() as $slug => $navPage): ?>
                    <?php $isActive = $key !== '' && $slug === $key; ?>
                    <a href="../?page=<?= urlencode($slug) ?>" class="nav-link<?= $isActive ? ' is-active' : '' ?>">
                        <?= previewE($navPage->title()) ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <button type="button" class="theme-toggle" id="theme-toggle" aria-label="Переключить тему" title="Переключить тему">
                <svg class="theme-toggle-icon theme-toggle-icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <circle cx="12" cy="12" r="4"></circle>
                    <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"></path>
                </svg>
                <svg class="theme-toggle-icon theme-toggle-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
                </svg>
            </button>
        </div>
    </div>
</header>

<main class="site-main">
    <div class="container">
        <article class="page">
            <h1 class="page-title" id="preview-title"><?= previewE($title !== '' ? $title : 'Без названия') ?></h1>
            <div class="markdown" id="preview-content">
                <?php if ($hasContent): ?>
                    <?= LinkChecker::toHtml($issues) ?>
                    <?= $markdown->render($content) ?>
                <?php else: ?>
                    <p class="preview-empty">Черновик не найден. Вернитесь в редактор и начните печатать — эта страница обновится автоматически.</p>
                <?php endif; ?>
            </div>
        </article>
    </div>
</main>

<footer class="site-footer">
    <div class="container">
        <span><?= previewE($siteTitle) ?></span>
        <?php if ($site->author() !== ''): ?>
            <span> · <?= previewE($site->author()) ?></span>
        <?php endif; ?>
        <span class="version">предпросмотр</span>
    </div>
</footer>

<script src="../assets/preview-live.js" defer></script>

</body>
</html>
