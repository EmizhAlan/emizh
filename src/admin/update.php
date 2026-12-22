<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Emizh\Classes\Auth;
use Emizh\Classes\Version;

Auth::requireLogin();

$username = Auth::currentUser();

?><!DOCTYPE html>
<html lang="ru" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Обновление — emizh</title>
    <link rel="stylesheet" href="../assets/app.css">
    <link rel="stylesheet" href="../assets/admin.css">
</head>
<body class="admin-body">

<div class="admin-container admin-container-wide">

    <?= adminNav('update') ?>

    <?= adminFlash() ?>

    <div class="admin-card">
        <h1 class="admin-title">Обновление системы</h1>
        <p class="admin-subtitle">
            Текущая версия: <strong>emizh <?= htmlspecialchars(Version::current(), ENT_QUOTES, 'UTF-8') ?></strong>
        </p>

        <div class="admin-alert admin-alert-error" style="margin-bottom: 24px;">
            <strong>Внимание:</strong> Перед обновлением обязательно сделайте резервную копию
            папки <code>data/</code> и файла <code>owner.json</code>.
            Вы отвечаете за сохранность своих данных.
        </div>

        <form method="post" action="update_save.php" enctype="multipart/form-data" class="admin-form admin-update-form"
              data-confirm="#admin-confirm-modal"
              data-confirm-title="Обновление системы"
              data-confirm-message="Загруженный архив перезапишет файлы системы. Перед обновлением обязательно сделайте резервную копию папки data/ и файла owner.json."
              data-confirm-warning="Это действие перезапишет все файлы системы. Убедитесь, что у вас есть резервная копия."
              data-confirm-submit="Обновить и перезаписать">
            <?= csrfField() ?>

            <label class="admin-label">
                <span>Архив с новой версией (.zip)</span>
                <input type="file" name="archive" accept=".zip" required>
            </label>

            <p class="admin-settings-hint" style="margin: 0;">
                Загружайте только официальные архивы <code>emizh-vX.Y.Z-dist.zip</code> из репозитория проекта.
            </p>

            <div class="admin-update-notes">
                <p class="admin-update-notes-title">Что произойдёт при обновлении</p>
                <ul>
                    <li>Файлы приложения будут заменены версией из архива.</li>
                    <li>Папка <code>data/</code> и файл <code>owner.json</code> не затрагиваются.</li>
                    <li>Перед распаковкой текущие файлы сохраняются во временной резервной копии.</li>
                </ul>
            </div>

            <div class="admin-form-actions">
                <a href="dashboard.php" class="admin-btn admin-btn-secondary">Отмена</a>
                <button type="submit" class="admin-btn admin-btn-danger">Обновить и перезаписать</button>
            </div>
        </form>
    </div>

    <div class="admin-footer">
        emizh <?= htmlspecialchars(Version::current(), ENT_QUOTES, 'UTF-8') ?>
    </div>

</div>

<!-- Модалка подтверждения обновления -->
<div class="admin-modal" id="admin-confirm-modal" hidden role="dialog" aria-modal="true" aria-labelledby="admin-confirm-title">
    <div class="admin-modal-backdrop" data-modal-close></div>
    <div class="admin-modal-dialog">
        <h2 class="admin-modal-title" id="admin-confirm-title">Обновление системы</h2>
        <div class="admin-modal-body">
            <p data-confirm-message></p>
            <div class="admin-alert admin-alert-error" data-confirm-warning hidden></div>
        </div>
        <form method="post" action="update_save.php" enctype="multipart/form-data" data-confirm-form>
            <?= csrfField() ?>
            <input type="hidden" name="archive" value="">
            <div class="admin-modal-actions">
                <button type="button" class="admin-btn admin-btn-secondary" data-modal-close>Отмена</button>
                <button type="button" class="admin-btn admin-btn-danger" data-confirm-submit-btn>Обновить и перезаписать</button>
            </div>
        </form>
    </div>
</div>

<script src="../assets/admin-ui.js"></script>

</body>
</html>