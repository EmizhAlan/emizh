<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Emizh\Classes\Auth;
use Emizh\Classes\Csrf;
use Emizh\Classes\Site;
use Emizh\Classes\Version;

Auth::requireLogin();

$username = Auth::currentUser();

// Загружаем сайт и все страницы
$site = Site::load();
$pages = $site->pages(); // ['slug' => Page]

?><!DOCTYPE html>
<html lang="ru" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Панель управления — emizh</title>
    <link rel="stylesheet" href="../assets/app.css">
    <link rel="stylesheet" href="../assets/admin.css">
</head>
<body class="admin-body">

<div class="admin-container admin-container-wide">

    <?= adminNav('dashboard') ?>

    <?= adminFlash() ?>

    <div class="admin-card">
        <div class="admin-card-header">
            <div>
                <h1 class="admin-title">Страницы</h1>
                <p class="admin-subtitle">
                    <?php if ($pages === []): ?>
                        На сайте пока нет ни одной страницы.
                    <?php else: ?>
                        Всего страниц: <strong><?= count($pages) ?></strong>.
                    <?php endif; ?>
                </p>
            </div>
            <div class="admin-card-actions">
                <a href="new.php" class="admin-btn">Создать страницу</a>
            </div>
        </div>

        <?php if ($pages === []): ?>

            <div class="admin-empty">
                <p>Пока пусто. Создайте первую страницу, чтобы начать.</p>
                <a href="new.php" class="admin-btn">Создать первую страницу</a>
            </div>

        <?php else: ?>

            <table class="admin-table" id="admin-pages-table" data-csrf="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                <thead>
                    <tr>
                        <th class="admin-table-drag"></th>
                        <th>Заголовок</th>
                        <th>Адрес</th>
                        <th>Обновлена</th>
                        <th class="admin-table-actions">Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pages as $slug => $page): ?>
                        <tr data-slug="<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?>">
                            <td class="admin-table-drag">
                                <span class="admin-drag-handle"
                                      draggable="true"
                                      tabindex="0"
                                      role="button"
                                      aria-label="Перетащить страницу «<?= htmlspecialchars($page->title(), ENT_QUOTES, 'UTF-8') ?>»"
                                      title="Перетащите, чтобы изменить порядок (Alt+↑ / Alt+↓)">⠿</span>
                            </td>
                            <td>
                                <strong><?= htmlspecialchars($page->title(), ENT_QUOTES, 'UTF-8') ?></strong>
                                <?php if ($slug === $site->homePage()): ?>
                                    <span class="admin-badge">главная</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <code>/<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?></code>
                            </td>
                            <td class="admin-table-muted">
                                <?= htmlspecialchars(self_formatDate($page->updated()), ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td class="admin-table-actions">
                                <?php
                                $allSlugs = array_keys($pages);
                                $pageIndex = array_search($slug, $allSlugs, true);
                                $isFirst = ($pageIndex === 0);
                                $isLast = ($pageIndex === count($allSlugs) - 1);
                                $isHome = ($slug === $site->homePage());
                                ?>
                                
                                <div class="admin-table-actions-group">
                                    <!-- Порядок -->
                                    <div class="admin-table-order">
                                        <form method="post" action="reorder.php" class="admin-order-form">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="slug" value="<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="up">
                                            <button type="submit" class="admin-icon-btn" title="Вверх" aria-label="Переместить вверх" <?= $isFirst ? 'disabled' : '' ?>>
                                                <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 13V3M3.5 7.5 8 3l4.5 4.5"/></svg>
                                            </button>
                                        </form>
                                        <form method="post" action="reorder.php" class="admin-order-form">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="slug" value="<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="down">
                                            <button type="submit" class="admin-icon-btn" title="Вниз" aria-label="Переместить вниз" <?= $isLast ? 'disabled' : '' ?>>
                                                <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3v10M3.5 8.5 8 13l4.5-4.5"/></svg>
                                            </button>
                                        </form>
                                    </div>

                                    <!-- Главная -->
                                    <?php if (!$isHome): ?>
                                        <form method="post" action="reorder.php" class="admin-order-form">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="slug" value="<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="make_home">
                                            <button type="submit" class="admin-icon-btn" title="Назначить главной" aria-label="Назначить главной">
                                                <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 1.8 1.9 3.9 4.3.6-3.1 3 .7 4.3L8 11.6l-3.8 2 .7-4.3-3.1-3 4.3-.6L8 1.8Z"/></svg>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <!-- Редактировать -->
                                    <a href="edit.php?slug=<?= urlencode($slug) ?>" class="admin-icon-btn" title="Редактировать" aria-label="Редактировать">
                                        <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11.3 2.3a1.6 1.6 0 0 1 2.3 2.3l-8 8L2 13.5l.9-3.6 8.4-7.6Z"/></svg>
                                    </a>

                                    <!-- В меню -->
                                    <form method="post" action="toggle_nav.php" class="admin-order-form">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="slug" value="<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?>">
                                        <button type="submit" class="admin-icon-btn<?= $page->showInNav() ? '' : ' is-off' ?>" title="<?= $page->showInNav() ? 'Скрыть из меню' : 'Показать в меню' ?>" aria-label="<?= $page->showInNav() ? 'Скрыть из меню' : 'Показать в меню' ?>">
                                            <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1.5 8s2.4-4.5 6.5-4.5S14.5 8 14.5 8 12.1 12.5 8 12.5 1.5 8 1.5 8Z"/><circle cx="8" cy="8" r="2"/></svg>
                                        </button>
                                    </form>

                                    <!-- Удалить -->
                                    <a href="delete.php?slug=<?= urlencode($slug) ?>"
                                       class="admin-icon-btn admin-icon-btn-danger"
                                       title="Удалить"
                                       aria-label="Удалить"
                                       data-confirm="#admin-confirm-modal"
                                       data-confirm-title="Удалить страницу?"
                                       data-confirm-message="Страница «<?= htmlspecialchars($page->title(), ENT_QUOTES, 'UTF-8') ?>» (адрес /<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?>) будет удалена навсегда. Действие нельзя отменить."
                                       <?= $isHome ? 'data-confirm-warning="Это главная страница сайта. После удаления главной станет другая страница (если они есть)."' : '' ?>
                                        data-confirm-submit="Удалить навсегда">
                                        <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 4h11M6.5 2h3M6 6.5v5M10 6.5v5M4 4l.6 9a1 1 0 0 0 1 .9h4.8a1 1 0 0 0 1-.9L12 4"/></svg>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

        <?php endif; ?>
    </div>

    <div class="admin-footer">
        emizh <?= htmlspecialchars(Version::current(), ENT_QUOTES, 'UTF-8') ?>
    </div>

</div>

<!-- Модалка подтверждения удаления -->
<div class="admin-modal" id="admin-confirm-modal" hidden role="dialog" aria-modal="true" aria-labelledby="admin-confirm-title">
    <div class="admin-modal-backdrop" data-modal-close></div>
    <div class="admin-modal-dialog">
        <h2 class="admin-modal-title" id="admin-confirm-title">Удалить страницу?</h2>
        <div class="admin-modal-body">
            <p data-confirm-message></p>
            <div class="admin-alert admin-alert-error" data-confirm-warning hidden></div>
        </div>
        <form method="post" action="delete.php" data-confirm-form>
            <?= csrfField() ?>
            <input type="hidden" name="slug" value="">
            <div class="admin-modal-actions">
                <button type="button" class="admin-btn admin-btn-secondary" data-modal-close>Отмена</button>
                <button type="button" class="admin-btn admin-btn-danger" data-confirm-submit-btn>Удалить навсегда</button>
            </div>
        </form>
    </div>
</div>

<script src="../assets/admin-ui.js"></script>
<script src="../assets/admin-dnd.js"></script>

</body>
</html>