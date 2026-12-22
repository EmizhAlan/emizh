<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use Emizh\Classes\Version;
use Emizh\Classes\Site;
use Emizh\Classes\Page;
use Emizh\Classes\Markdown;
use Emizh\Classes\Auth;

/**
 * Экранирование для безопасного вывода в HTML.
 */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ---- Загружаем сайт (безопасно: при повреждённом site.json — дефолт + лог) ----
$site = Site::loadSafe();

// ---- Определяем, какую страницу показывать ----
$requestedSlug = isset($_GET['page']) ? (string) $_GET['page'] : '';
$markdown = new Markdown();
$page = null;
$notFound = false;

if ($requestedSlug === '') {
    // Главная
    $page = $site->home();
} elseif (Page::isValidSlug($requestedSlug)) {
    // Конкретная страница
    $page = $site->pageBySlug($requestedSlug);
    if ($page === null) {
        $notFound = true;
    }
} else {
    // Некорректный слаг
    $notFound = true;
}

// ---- Мета для <head> ----
$siteTitle   = $site->title();
$pageTitle   = $page ? $page->title() : ($notFound ? 'Страница не найдена' : $siteTitle);
$fullTitle   = $page && $requestedSlug !== '' ? $pageTitle . ' — ' . $siteTitle : $siteTitle;
$description = $site->description();
$theme       = $site->theme();
$accentColor = $site->accentColor();

?><!DOCTYPE html>
<html lang="ru" data-theme="<?= e($theme) ?>" style="--accent: <?= e($accentColor) ?>; --accent-hover: <?= e($site->accentHoverColor()) ?>; --accent-soft: <?= e($site->accentSoftColor()) ?>; --accent-contrast: <?= e($site->accentOnColor()) ?>; --font: <?= e($site->fontStack()) ?>;">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($fullTitle) ?></title>
    <?php if ($site->faviconIco() !== ''): ?>
        <!-- Сгенерированный .ico из PNG -->
        <link rel="icon" type="image/x-icon" href="media.php?file=<?= urlencode(basename($site->faviconIco())) ?>">
    <?php elseif ($site->favicon() !== ''): ?>
        <?php $faviconExt = strtolower(pathinfo($site->favicon(), PATHINFO_EXTENSION)); ?>
        <?php if ($faviconExt === 'svg'): ?>
            <link rel="icon" type="image/svg+xml" href="media.php?file=<?= urlencode(basename($site->favicon())) ?>">
        <?php else: ?>
            <link rel="icon" type="image/png" href="media.php?file=<?= urlencode(basename($site->favicon())) ?>">
        <?php endif; ?>
    <?php elseif ($site->logo() !== ''): ?>
        <!-- Если favicon нет, но есть логотип, используем его -->
        <link rel="icon" type="image/png" href="media.php?file=<?= urlencode(basename($site->logo())) ?>">
    <?php endif; ?>
    <?php if ($description !== ''): ?>
        <meta name="description" content="<?= e($description) ?>">
    <?php endif; ?>
    <?php if ($site->author() !== ''): ?>
        <meta name="author" content="<?= e($site->author()) ?>">
    <?php endif; ?>
    <?php $googleFontUrl = $site->googleFontStylesheet(); ?>
    <?php if ($googleFontUrl !== null): ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="stylesheet" href="<?= e($googleFontUrl) ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="assets/app.css">
    <?php if ($site->customCss() !== ''): ?>
        <style><?= str_ireplace('</style', '<\\/style', $site->customCss()) ?></style>
    <?php endif; ?>
    <script src="assets/theme.js"></script>
</head>
<body>

<header class="site-header">
    <div class="container">
        <a href="./" class="site-title" style="display: flex; align-items: center; gap: 12px; text-decoration: none;">
            <?php if ($site->logo() !== '' && $site->showLogoInHeader()): ?>
                <img src="media.php?file=<?= urlencode(basename($site->logo())) ?>" 
                     alt="<?= e($siteTitle) ?>" 
                     style="height: 32px; width: auto; display: block;">
            <?php endif; ?>
            
            <span><?= e($siteTitle) ?></span>
        </a>

        <div class="site-header-actions">
            <nav class="site-nav">
                <?php foreach ($site->navPages() as $slug => $navPage): ?>
                    <?php
                        $isActive = $page !== null && $page->slug() === $slug;
                        $href = './?page=' . urlencode($slug);
                    ?>
                    <a href="<?= e($href) ?>" class="nav-link<?= $isActive ? ' is-active' : '' ?>">
                        <?= e($navPage->title()) ?>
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

        <?php if ($notFound): ?>

            <article class="page">
                <h1 class="page-title">Страница не найдена</h1>
                <p>Возможно, она была удалена или вы перешли по неверной ссылке.</p>
                <p><a href="./">← Вернуться на главную</a></p>
            </article>

        <?php elseif ($page === null): ?>

            <article class="page">
                <h1 class="page-title">Сайт пока пуст</h1>
                <p>Здесь пока нет ни одной страницы.</p>
            </article>

        <?php else: ?>

            <article class="page">
                <h1 class="page-title"><?= e($page->title()) ?></h1>
                <div class="markdown">
                    <?= $markdown->render($page->content()) ?>
                </div>
            </article>

        <?php endif; ?>

    </div>
</main>

<footer class="site-footer">
    <div class="container">
        <span><?= e($siteTitle) ?></span>
        <?php if ($site->author() !== ''): ?>
            <span> · <?= e($site->author()) ?></span>
        <?php endif; ?>
        <span class="version">emizh <?= e(Version::current()) ?></span>
    </div>
</footer>

</body>
</html>