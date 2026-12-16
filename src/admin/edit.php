<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Emizh\Classes\Auth;
use Emizh\Classes\Site;
use Emizh\Classes\Page;
use Emizh\Classes\Version;

Auth::requireLogin();

$username = Auth::currentUser();
$slug = trim((string)($_GET['slug'] ?? ''));

if ($slug === '' || !Page::isValidSlug($slug)) {
    $_SESSION['flash_error'] = 'Некорректный адрес страницы.';
    adminRedirect('dashboard.php');
}

$page = Page::load($slug);

if ($page === null) {
    $_SESSION['flash_error'] = 'Страница не найдена.';
    adminRedirect('dashboard.php');
}

$site = Site::load();

?><!DOCTYPE html>
<html lang="ru" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Редактирование: <?= htmlspecialchars($page->title(), ENT_QUOTES, 'UTF-8') ?> — emizh</title>
    <link rel="stylesheet" href="../assets/app.css">
    <link rel="stylesheet" href="../assets/admin.css">
</head>
<body class="admin-body">

<div class="admin-container admin-container-wide">

    <div class="admin-topbar">
        <div class="admin-topbar-title">
            <?= adminBack('dashboard.php') ?>
        </div>
        <div class="admin-topbar-user">
            <?= htmlspecialchars((string)$username, ENT_QUOTES, 'UTF-8') ?>
        </div>
    </div>

    <?= adminFlash() ?>

    <div class="admin-card">
        <div class="admin-card-header">
            <div>
                <h1 class="admin-title">Редактирование страницы</h1>
                <p class="admin-subtitle">
                    Адрес: <code>/<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?></code>
                    <?php if ($slug === $site->homePage()): ?>
                        <span class="admin-badge">главная</span>
                    <?php endif; ?>
                </p>
            </div>
            <div class="admin-card-actions">
                <a href="../?page=<?= urlencode($slug) ?>" target="_blank" class="admin-btn admin-btn-small admin-btn-secondary">Посмотреть на сайте</a>
                <a href="dashboard.php" class="admin-btn admin-btn-small admin-btn-secondary">Отмена</a>
            </div>
        </div>

        <form method="post" action="save.php" class="admin-editor-form" id="editor-form" data-preview-key="<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?>">
            <?= csrfField() ?>
            <input type="hidden" name="original_slug" value="<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?>">

            <!-- Верхняя панель: Заголовок и Слаг -->
            <div class="admin-editor-meta">
                <label class="admin-label">
                    <span>Заголовок</span>
                    <input type="text" id="input-title" name="title" value="<?= htmlspecialchars($page->title(), ENT_QUOTES, 'UTF-8') ?>" required maxlength="200" autocomplete="off">
                </label>
                <label class="admin-label">
                    <span>Адрес (слаг)</span>
                    <div style="display:flex; gap:6px; align-items:flex-end;">
                        <input type="text" id="input-slug" name="slug" value="<?= htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') ?>" required maxlength="64" pattern="[a-z0-9-]{1,64}" autocomplete="off" title="Только строчные латинские буквы, цифры и дефис" style="flex:1;">
                        <button type="button" id="btn-regenerate-slug" class="admin-btn admin-btn-small admin-btn-secondary" title="Сгенерировать слаг из заголовка" style="margin-bottom:1px;">↺</button>
                    </div>
                </label>
            </div>

            <!-- Поле ввода на всю ширину -->
            <div class="admin-editor-main" style="margin-bottom: 20px;">
                <label class="admin-label">
                    <span>Содержание (markdown)</span>
                    <textarea name="content" id="editor-content" required spellcheck="false"><?= htmlspecialchars($page->content(), ENT_QUOTES, 'UTF-8') ?></textarea>
                </label>
                <div class="admin-editor-counter" id="editor-counter"></div>
                
                <!-- Кнопка загрузки картинки -->
                <div class="admin-upload-zone">
                    <input type="file" id="image-upload" accept="image/*" style="display: none;">
                    <button type="button" class="admin-btn admin-btn-small admin-btn-secondary" onclick="document.getElementById('image-upload').click()">
                        Вставить картинку
                    </button>
                    <span id="upload-status"></span>
                </div>
            </div>

            <!-- Предпросмотр под редактором -->
            <div class="admin-editor-preview-section">
            <div class="admin-editor-preview-header">
                <span>Предпросмотр</span>
                <div style="display:flex;gap:6px;">
                    <a href="../?page=<?= urlencode($slug) ?>" target="_blank" class="admin-btn admin-btn-small admin-btn-secondary">Посмотреть на сайте</a>
                    <a href="preview_page.php?key=<?= urlencode($slug) ?>" class="admin-btn admin-btn-small admin-btn-secondary" data-preview-open>Предпросмотр в новой вкладке ↗</a>
                </div>
            </div>
                <div class="admin-editor-preview-body markdown" id="editor-preview"></div>
            </div>

            <div class="admin-editor-actions">
                <span class="admin-editor-draft-status" id="editor-draft-status" aria-live="polite"></span>
                <span class="admin-editor-shortcut" aria-hidden="true"><kbd>Ctrl</kbd>+<kbd>S</kbd></span>
                <button type="submit" class="admin-btn" title="Сохранить (Ctrl+S)">Сохранить</button>
                <a href="dashboard.php" class="admin-btn admin-btn-secondary">Отмена</a>
            </div>
        </form>
    </div>

    <div class="admin-footer">
        emizh <?= htmlspecialchars(Version::current(), ENT_QUOTES, 'UTF-8') ?>
    </div>

</div>

<script src="../assets/preview-live.js"></script>
<script src="../assets/admin-editor.js"></script>
<script src="../assets/admin-slug.js"></script>
<script src="../assets/admin-ui.js"></script>
<script>
(function () {
    var slugs = <?= json_encode(
        array_values(array_filter(
            array_keys(Page::loadAll()),
            fn($s) => $s !== $slug  // исключаем текущую страницу
        )),
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    ) ?>;
    var titleInput = document.getElementById('input-title');
    var slugInput = document.getElementById('input-slug');
    var btnRegenerate = document.getElementById('btn-regenerate-slug');

    // Отслеживаем ручное редактирование слага
    var manuallyEdited = false;
    slugInput.addEventListener('input', function () {
        manuallyEdited = true;
    });

    // Кнопка «Сгенерировать из заголовка» — безопасна, не перезаписывает
    // при авто-обновлении (на edit-странице авто-обновления нет).
    btnRegenerate.addEventListener('click', function () {
        var title = titleInput.value.trim();
        if (title === '') return;
        slugInput.value = EmizhSlug.fromTitle(title, slugs);
        manuallyEdited = false;
    });
})();
</script>

</body>
</html>