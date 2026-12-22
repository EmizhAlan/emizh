<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Emizh\Classes\Auth;
use Emizh\Classes\Csrf;
use Emizh\Classes\Site;
use Emizh\Classes\Storage;
use Emizh\Classes\Favicon;

Auth::requireLogin();
$site = Site::load();

// Расширения изображений, которые принимаются в настройках
$imageExts = ['png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'ico'];

if (isPost()) {
    Csrf::requireValid();

    // ---- Основные поля ----
    $title = trim((string)($_POST['title'] ?? ''));
    if ($title === '') {
        $_SESSION['flash_error'] = 'Название сайта не может быть пустым.';
        adminRedirect('settings.php');
    }

    $site->setTitle($title);
    $site->setAuthor(trim((string)($_POST['author'] ?? '')));
    $site->setDescription(trim((string)($_POST['description'] ?? '')));

    // ---- Оформление ----
    $accentColor = trim((string)($_POST['accentColor'] ?? ''));
    if (!Site::isValidColor($accentColor)) {
        $_SESSION['flash_error'] = 'Некорректный акцентный цвет. Используйте формат #rrggbb.';
        adminRedirect('settings.php');
    }
    $site->setAccentColor($accentColor);
    $site->setTheme((string)($_POST['theme'] ?? 'auto'));
    $site->setFont((string)($_POST['font'] ?? 'system-ui'));

    // ---- Загрузка файлов (логотип, favicon) ----
    $uploadFile = function (string $fileKey) use ($imageExts): ?string {
        if (!isset($_FILES[$fileKey]) || $_FILES[$fileKey]['error'] !== UPLOAD_ERR_OK) {
            return null;
        }

        $file = $_FILES[$fileKey];
        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, $imageExts, true)) {
            return null;
        }

        $randomName = $fileKey . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $uploadsDir = Storage::dataPath() . DIRECTORY_SEPARATOR . 'uploads';

        if (!is_dir($uploadsDir) && !mkdir($uploadsDir, 0755, true)) {
            return null;
        }

        if (move_uploaded_file($file['tmp_name'], $uploadsDir . DIRECTORY_SEPARATOR . $randomName)) {
            return 'uploads/' . $randomName;
        }

        return null;
    };

    if (isset($_POST['remove_logo'])) {
        $site->setLogo('');
    }
    if ($path = $uploadFile('logo')) {
        $site->setLogo($path);
    } elseif (!isset($_POST['remove_logo'])) {
        // Выбор одного из уже загруженных изображений
        $selectedLogo = trim((string)($_POST['logo_existing'] ?? ''));
        if ($selectedLogo !== '') {
            $name = basename($selectedLogo);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $validName = preg_match('/^[a-zA-Z0-9_\-]+\.[a-zA-Z0-9]+$/', $name) === 1;

            if (!$validName || !in_array($ext, $imageExts, true) || !Storage::fileExists('uploads/' . $name)) {
                $_SESSION['flash_error'] = 'Выбранный логотип не найден среди загруженных файлов.';
                adminRedirect('settings.php');
            }

            $site->setLogo('uploads/' . $name);
        }
    }

    // ---- Favicon ----
    $faviconChanged = false;

    if (isset($_POST['remove_favicon'])) {
        // Удаляем старый .ico, если он был сгенерирован
        if ($site->faviconIco() !== '') {
            @unlink(Storage::dataPath() . DIRECTORY_SEPARATOR . $site->faviconIco());
        }
        $site->setFavicon('');
        $site->setFaviconIco('');
        $faviconChanged = true;
    } elseif ($path = $uploadFile('favicon')) {
        $faviconChanged = true;

        // Если загружен PNG — генерируем .ico
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'png') {
            $icoPath = Favicon::generate($path);
            if ($icoPath !== null) {
                $site->setFavicon($path);
                $site->setFaviconIco($icoPath);
            } else {
                // Не удалось сгенерировать ICO — используем PNG напрямую
                $site->setFavicon($path);
                $site->setFaviconIco('');
            }
        } else {
            // SVG, JPG, ICO и т.д. — используем как есть
            $site->setFavicon($path);
            $site->setFaviconIco('');
        }
    }

    // ---- Пользовательские CSS-стили ----
    $customCss = (string) ($_POST['custom_css'] ?? '');
    if (mb_strlen($customCss, 'UTF-8') > Site::CUSTOM_CSS_MAX_LENGTH) {
        $_SESSION['flash_error'] = 'Дополнительные стили слишком длинные (максимум '
            . Site::CUSTOM_CSS_MAX_LENGTH . ' символов).';
        adminRedirect('settings.php');
    }
    $site->setCustomCss($customCss);

    $site->save();
    $_SESSION['flash_success'] = 'Настройки сохранены.';
    adminRedirect('settings.php');
}

$themes      = Site::themes();
$systemFonts = Site::systemFonts();
$googleFonts = Site::googleFonts();
$presets     = Site::colorPresets();

// Изображения из data/uploads для выбора готового логотипа
$uploadImages = [];
$uploadsDir = Storage::dataPath() . DIRECTORY_SEPARATOR . 'uploads';
foreach (Storage::listFiles('uploads') as $fileName) {
    $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $validName = preg_match('/^[a-zA-Z0-9_\-]+\.[a-zA-Z0-9]+$/', $fileName) === 1;
    if ($validName && in_array($ext, $imageExts, true)) {
        $uploadImages[] = $fileName;
    }
}

// Свежие загрузки — первыми
usort($uploadImages, static function (string $a, string $b) use ($uploadsDir): int {
    return (int) @filemtime($uploadsDir . DIRECTORY_SEPARATOR . $b)
        <=> (int) @filemtime($uploadsDir . DIRECTORY_SEPARATOR . $a);
});

$currentLogoName = basename($site->logo());

?><!DOCTYPE html>
<html lang="ru" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Настройки сайта — emizh</title>
    <?php $settingsGoogleFontUrl = $site->googleFontStylesheet(); ?>
    <?php if ($settingsGoogleFontUrl !== null): ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="stylesheet" href="<?= htmlspecialchars($settingsGoogleFontUrl, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="../assets/app.css">
    <link rel="stylesheet" href="../assets/admin.css">
</head>
<body class="admin-body">
<div class="admin-container admin-container-wide">
    <?= adminNav('settings') ?>

    <?= adminFlash() ?>

    <div class="admin-card">
        <div class="admin-card-header">
            <div>
                <h1 class="admin-title">Настройки сайта</h1>
                <p class="admin-subtitle">Название, оформление и мета-данные применяются ко всему сайту сразу.</p>
            </div>
            <div class="admin-card-actions">
                <a href="../" target="_blank" class="admin-btn admin-btn-small admin-btn-secondary">Открыть сайт</a>
            </div>
        </div>

        <form method="post" enctype="multipart/form-data" class="admin-form" id="settings-form">
            <?= csrfField() ?>

            <div class="admin-settings-grid">

                <!-- ЛЕВАЯ КОЛОНКА -->
                <div>
                    <div class="admin-settings-block">
                        <h3>Основное</h3>

                        <label class="admin-label">
                            <span>Название сайта</span>
                            <input type="text" name="title" id="settings-title" value="<?= htmlspecialchars($site->title(), ENT_QUOTES, 'UTF-8') ?>" required maxlength="120">
                        </label>

                        <label class="admin-label">
                            <span>Автор</span>
                            <input type="text" name="author" id="settings-author" value="<?= htmlspecialchars($site->author(), ENT_QUOTES, 'UTF-8') ?>" maxlength="120" placeholder="Показывается в подвале сайта">
                        </label>

                        <label class="admin-label">
                            <span>Описание (мета-тег description)</span>
                            <textarea name="description" maxlength="300" placeholder="Краткое описание сайта для поисковиков"><?= htmlspecialchars($site->description(), ENT_QUOTES, 'UTF-8') ?></textarea>
                        </label>
                    </div>

                    <div class="admin-settings-block">
                        <h3>Оформление</h3>

                        <label class="admin-label">
                            <span>Акцентный цвет</span>
                            <span class="admin-settings-color-row">
                                <input type="color" id="accent-color-picker" value="<?= htmlspecialchars($site->accentColor(), ENT_QUOTES, 'UTF-8') ?>" aria-label="Выбрать цвет">
                                <input type="text" name="accentColor" id="accent-color-text" value="<?= htmlspecialchars($site->accentColor(), ENT_QUOTES, 'UTF-8') ?>" pattern="#[0-9a-fA-F]{6}" maxlength="7" placeholder="#3b82f6" autocomplete="off">
                            </span>
                        </label>

                        <div class="admin-settings-presets">
                            <span class="admin-settings-presets-label">Готовые схемы</span>
                            <div class="admin-settings-presets-list">
                                <?php foreach ($presets as $preset): ?>
                                    <button type="button"
                                            class="settings-preset<?= $site->accentColor() === $preset['accent'] ? ' is-active' : '' ?>"
                                            data-color="<?= htmlspecialchars($preset['accent'], ENT_QUOTES, 'UTF-8') ?>"
                                            title="Применить схему «<?= htmlspecialchars($preset['label'], ENT_QUOTES, 'UTF-8') ?>»">
                                        <span class="settings-preset-swatch" style="background: <?= htmlspecialchars($preset['accent'], ENT_QUOTES, 'UTF-8') ?>"></span>
                                        <span class="settings-preset-name"><?= htmlspecialchars($preset['label'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <label class="admin-label">
                            <span>Тема</span>
                            <select name="theme" id="settings-theme">
                                <?php foreach ($themes as $key => $label): ?>
                                    <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" <?= $site->theme() === $key ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <p class="admin-settings-hint">
                            «Системная» следует теме браузера (prefers-color-scheme).
                            Посетитель также может переключить тему кнопкой в шапке сайта — выбор запоминается в его браузере.
                        </p>

                        <label class="admin-label">
                            <span>Шрифт</span>
                            <select name="font" id="settings-font">
                                <optgroup label="Системные">
                                    <?php foreach ($systemFonts as $key => $label): ?>
                                        <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"
                                                data-stack="<?= htmlspecialchars(Site::fontStackFor($key), ENT_QUOTES, 'UTF-8') ?>"
                                                <?= $site->font() === $key ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                                <optgroup label="Google Fonts">
                                    <?php foreach ($googleFonts as $key => $label): ?>
                                        <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"
                                                data-stack="<?= htmlspecialchars(Site::fontStackFor($key), ENT_QUOTES, 'UTF-8') ?>"
                                                data-google="<?= htmlspecialchars((string) Site::googleFontUrl($key), ENT_QUOTES, 'UTF-8') ?>"
                                                <?= $site->font() === $key ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            </select>
                        </label>
                        <p class="admin-settings-hint">
                            Шрифты Google Fonts подключаются с fonts.googleapis.com и загружаются только на страницах сайта.
                        </p>

                        <div class="admin-settings-font-preview">
                            <span class="admin-settings-font-preview-label">Предпросмотр шрифта</span>
                            <div class="admin-settings-font-sample" id="font-preview">Съешь ещё этих мягких французских булок, да выпей чаю · 0123456789</div>
                            <div class="admin-settings-font-name" id="font-preview-name"><?= htmlspecialchars($site->fontLabel(), ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>

                    <div class="admin-settings-block">
                        <h3>Дополнительные стили</h3>
                        <p class="admin-settings-hint">
                            CSS, который добавляется в <code>&lt;head&gt;</code> каждой страницы сайта.
                            Применяется после основных стилей, поэтому может их переопределять.
                        </p>

                        <label class="admin-label">
                            <textarea name="custom_css" id="settings-custom-css"
                                      class="admin-settings-css"
                                      maxlength="<?= Site::CUSTOM_CSS_MAX_LENGTH ?>"
                                      spellcheck="false"
                                      placeholder="Например:&#10;.site-title { letter-spacing: 0.02em; }&#10;.site-header { border-bottom: 1px solid #eee; }"><?= htmlspecialchars($site->customCss(), ENT_QUOTES, 'UTF-8') ?></textarea>
                        </label>
                        <p class="admin-settings-hint">
                            До <?= Site::CUSTOM_CSS_MAX_LENGTH ?> символов. Поддерживается живой предпросмотр справа.
                        </p>
                    </div>
                </div>

                <!-- ПРАВАЯ КОЛОНКА -->
                <div>
                    <div class="admin-settings-block">
                        <h3>Предпросмотр</h3>
                        <p class="admin-settings-hint">Так оформление выглядит на сайте. Обновляется сразу при изменении настроек.</p>

                        <div class="settings-preview" id="settings-preview"
                             data-theme="<?= htmlspecialchars($site->theme(), ENT_QUOTES, 'UTF-8') ?>"
                             style="--accent: <?= htmlspecialchars($site->accentColor(), ENT_QUOTES, 'UTF-8') ?>;
                                    --accent-hover: <?= htmlspecialchars($site->accentHoverColor(), ENT_QUOTES, 'UTF-8') ?>;
                                    --accent-soft: <?= htmlspecialchars($site->accentSoftColor(), ENT_QUOTES, 'UTF-8') ?>;
                                    --accent-contrast: <?= htmlspecialchars($site->accentOnColor(), ENT_QUOTES, 'UTF-8') ?>;
                                    --font: <?= htmlspecialchars($site->fontStack(), ENT_QUOTES, 'UTF-8') ?>;">
                            <div class="settings-preview-header">
                                <span class="settings-preview-title" id="preview-title"><?= htmlspecialchars($site->title(), ENT_QUOTES, 'UTF-8') ?></span>
                                <nav class="settings-preview-nav">
                                    <span class="settings-preview-link is-active">Главная</span>
                                    <span class="settings-preview-link">О проекте</span>
                                </nav>
                            </div>
                            <div class="settings-preview-body">
                                <h1>Заголовок страницы</h1>
                                <p>Пример текста с <a href="#" tabindex="-1">ссылкой</a> и <code>кодом</code>.</p>
                                <blockquote>Цитата в выбранном оформлении.</blockquote>
                                <button type="button" class="settings-preview-button">Кнопка</button>
                            </div>
                            <div class="settings-preview-footer">
                                <span id="preview-author"><?= htmlspecialchars($site->author(), ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <?php if ($site->customCss() !== ''): ?>
                                <style id="preview-custom-css"><?= $site->customCss() ?></style>
                            <?php else: ?>
                                <style id="preview-custom-css"></style>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="admin-settings-block">
                        <h3>Логотип в шапке сайта</h3>
                        <p class="admin-settings-hint">Появится слева от названия.</p>

                        <?php if ($site->logo() !== ''): ?>
                            <div class="admin-settings-thumb">
                                <img src="../media.php?file=<?= urlencode(basename($site->logo())) ?>" alt="Логотип">
                            </div>
                            <label class="admin-settings-check">
                                <input type="checkbox" name="remove_logo" value="1"> Удалить логотип
                            </label>
                        <?php endif; ?>

                        <input type="file" name="logo" accept="image/png,image/jpeg,image/gif,image/svg+xml,image/webp,image/x-icon" class="admin-settings-file">

                        <?php if ($uploadImages !== []): ?>
                            <p class="admin-settings-hint admin-settings-pick-hint">Или выберите из загруженных изображений:</p>
                            <div class="settings-logo-grid">
                                <?php foreach ($uploadImages as $imageName): ?>
                                    <label class="settings-logo-option"
                                           title="<?= htmlspecialchars($imageName, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="radio"
                                               name="logo_existing"
                                               value="<?= htmlspecialchars($imageName, ENT_QUOTES, 'UTF-8') ?>"
                                               <?= $currentLogoName === $imageName ? 'checked' : '' ?>>
                                        <img src="../media.php?file=<?= urlencode($imageName) ?>"
                                             alt="<?= htmlspecialchars($imageName, ENT_QUOTES, 'UTF-8') ?>"
                                             loading="lazy">
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="admin-settings-block">
                        <h3>Иконка сайта (favicon)</h3>
                        <p class="admin-settings-hint">Появится на вкладке браузера. PNG автоматически конвертируется в .ico.</p>

                        <?php if ($site->favicon() !== ''): ?>
                            <div class="admin-settings-favicon-preview">
                                <div class="admin-settings-favicon-thumb">
                                    <img src="../media.php?file=<?= urlencode(basename($site->favicon())) ?>" alt="Favicon">
                                </div>
                                <div class="admin-settings-favicon-info">
                                    <?php if ($site->faviconIco() !== ''): ?>
                                        <span class="admin-badge admin-badge-success">ICO сгенерирован</span>
                                    <?php endif; ?>
                                    <span class="admin-settings-favicon-ext"><?= strtoupper(pathinfo($site->favicon(), PATHINFO_EXTENSION)) ?></span>
                                </div>
                            </div>
                            <label class="admin-settings-check">
                                <input type="checkbox" name="remove_favicon" value="1"> Удалить иконку
                            </label>
                        <?php endif; ?>

                        <input type="file" name="favicon" accept="image/png,image/jpeg,image/svg+xml,image/webp,image/x-icon" class="admin-settings-file">
                    </div>
                </div>

            </div>

            <div class="admin-settings-actions">
                <button type="submit" class="admin-btn">Сохранить настройки</button>
            </div>
        </form>
    </div>
</div>

<script src="../assets/admin-ui.js"></script>
<script src="../assets/admin-settings.js"></script>

</body>
</html>