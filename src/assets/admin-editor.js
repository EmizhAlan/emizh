/**
 * Логика редактора страниц (предпросмотр и загрузка изображений).
 * Файл должен находиться в src/assets/admin-editor.js
 */
(function () {
    "use strict";

    // === 1. Инициализация элементов ===
    const textarea = document.getElementById("editor-content");
    const preview = document.getElementById("editor-preview");
    const form = document.getElementById("editor-form");

    // Если это не страница редактора (например, дашборд), выходим
    if (!textarea || !preview) {
        return;
    }

    // Получаем CSRF-токен из формы (он нужен и для предпросмотра, и для загрузки)
    let csrfToken = "";
    if (form) {
        const csrfInput = form.querySelector('input[name="_csrf"]');
        if (csrfInput) {
            csrfToken = csrfInput.value;
        }
    }

    // === 2. Логика предпросмотра markdown ===
    let timeoutId = null;
    let currentAbort = null;

    function updatePreview() {
        // Отменяем предыдущий запрос, если он ещё не завершился
        if (currentAbort) {
            currentAbort.abort();
        }

        const controller = new AbortController();
        currentAbort = controller;

        const body = new URLSearchParams();
        body.append("content", textarea.value);
        if (csrfToken) {
            body.append("_csrf", csrfToken);
        }

        fetch("preview.php", {
            method: "POST",
            body: body,
            headers: {
                "Content-Type": "application/x-www-form-urlencoded",
            },
            signal: controller.signal,
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error("HTTP " + response.status);
                }
                return response.text();
            })
            .then(function (html) {
                preview.innerHTML = html;
                lastPreviewHtml = html;
                publishPreview();
                scheduleDraftSave();
            })
            .catch(function (error) {
                if (error.name === "AbortError") {
                    return; // Игнорируем отменённые запросы
                }
                preview.innerHTML = '<p style="color:#999">Не удалось обновить предпросмотр</p>';
                console.error("Preview error:", error);
            })
            .finally(function () {
                if (currentAbort === controller) {
                    currentAbort = null;
                }
            });
    }

    function schedulePreviewUpdate() {
        if (timeoutId !== null) {
            clearTimeout(timeoutId);
        }
        // Ждём 300 мс после последнего нажатия клавиши
        timeoutId = setTimeout(function () {
            timeoutId = null;
            updatePreview();
        }, 300);
    }

    // Подписываемся на ввод текста
    textarea.addEventListener("input", schedulePreviewUpdate);

    // Первичный рендер при загрузке страницы
    if (textarea.value.trim() !== "") {
        updatePreview();
    }


    // === 2.4. Счётчик слов и символов ===
    const counter = document.getElementById("editor-counter");
    let counterTimer = null;

    function countWords(text) {
        const matches = text.match(/\S+/gu);
        return matches ? matches.length : 0;
    }

    function updateCounter() {
        if (!counter) {
            return;
        }

        const value = textarea.value;
        const words = countWords(value);
        const chars = Array.from(value).length;
        const charsNoSpaces = Array.from(value.replace(/\s/g, "")).length;

        counter.textContent = "Слов: " + words
            + " · Символов: " + chars
            + " · Без пробелов: " + charsNoSpaces;
    }

    function scheduleCounterUpdate() {
        if (counterTimer !== null) {
            clearTimeout(counterTimer);
        }
        counterTimer = setTimeout(function () {
            counterTimer = null;
            updateCounter();
        }, 150);
    }

    if (counter) {
        textarea.addEventListener("input", scheduleCounterUpdate);
        updateCounter();
    }



    // === 2.5. Живая синхронизация с вкладкой предпросмотра ===
    // Ключ черновика задаётся на форме: слаг страницы или "new".
    const previewKey = form ? (form.getAttribute("data-preview-key") || "") : "";
    const titleInput = document.getElementById("input-title");
    let lastPreviewHtml = "";
    let draftTimer = null;
    let draftAbort = null;

    /**
     * Отправляет готовый HTML во все открытые вкладки предпросмотра.
     */
    function publishPreview() {
        if (!previewKey || typeof window.EmizhPreviewLive === "undefined") {
            return;
        }
        window.EmizhPreviewLive.publish({
            key: previewKey,
            title: titleInput ? titleInput.value.trim() : "",
            html: lastPreviewHtml,
        });
    }

    /**
     * Сохраняет черновик в сессию, чтобы новая вкладка сразу показала
     * актуальный текст (а не сохранённую версию страницы).
     */
    function saveDraft() {
        if (!previewKey) {
            return Promise.resolve();
        }

        if (draftAbort) {
            draftAbort.abort();
        }
        const controller = new AbortController();
        draftAbort = controller;

        const body = new URLSearchParams();
        body.append("key", previewKey);
        body.append("title", titleInput ? titleInput.value : "");
        body.append("content", textarea.value);
        if (csrfToken) {
            body.append("_csrf", csrfToken);
        }

        return fetch("draft_save.php", {
            method: "POST",
            body: body,
            headers: {
                "Content-Type": "application/x-www-form-urlencoded",
            },
            signal: controller.signal,
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error("HTTP " + response.status);
                }
                return response.json();
            })
            .catch(function (error) {
                if (error.name !== "AbortError") {
                    console.error("Draft save error:", error);
                }
            })
            .finally(function () {
                if (draftAbort === controller) {
                    draftAbort = null;
                }
            });
    }

    function scheduleDraftSave() {
        if (!previewKey) {
            return;
        }
        if (draftTimer !== null) {
            clearTimeout(draftTimer);
        }
        draftTimer = setTimeout(function () {
            draftTimer = null;
            saveDraft();
        }, 600);
    }

    // Заголовок тоже должен обновляться в предпросмотре
    if (titleInput) {
        titleInput.addEventListener("input", function () {
            publishPreview();
            scheduleDraftSave();
        });
    }

    // Кнопка «Новая вкладка»: сначала досохраняем черновик, потом переходим
    const openPreviewButtons = document.querySelectorAll("[data-preview-open]");
    openPreviewButtons.forEach(function (button) {
        button.addEventListener("click", function (event) {
            if (!previewKey) {
                return;
            }
            event.preventDefault();

            const url = "preview_page.php?key=" + encodeURIComponent(previewKey);
            const tab = window.open("", "_blank");

            function go() {
                if (tab && !tab.closed) {
                    tab.location.href = url;
                } else {
                    window.open(url, "_blank");
                }
            }

            saveDraft().then(go, go);
        });
    });

    // После сохранения страницы сообщаем вкладке предпросмотра об успехе
    if (form && previewKey && typeof window.EmizhPreviewLive !== "undefined") {
        form.addEventListener("submit", function () {
            window.EmizhPreviewLive.publish({ key: previewKey, type: "saved" });
        });
    }


    // === 2.6. Горячая клавиша Ctrl+S / Cmd+S ===
    let submitting = false;

    if (form) {
        form.addEventListener("submit", function () {
            submitting = true;
        });

        document.addEventListener("keydown", function (event) {
            const isSaveShortcut = (event.ctrlKey || event.metaKey)
                && !event.altKey
                && !event.shiftKey
                && (event.key === "s" || event.key === "S" || event.code === "KeyS");

            if (!isSaveShortcut) {
                return;
            }

            // Иначе браузер откроет своё окно «Сохранить страницу»
            event.preventDefault();

            if (submitting) {
                return;
            }

            // Показываем встроенные подсказки браузера о пустых полях
            if (typeof form.reportValidity === "function" && !form.reportValidity()) {
                return;
            }

            if (typeof form.requestSubmit === "function") {
                form.requestSubmit();
            } else {
                form.submit();
            }
        });
    }


    // === 2.7. Автосохранение черновика в localStorage ===
    const DRAFT_PREFIX = "emizh-editor-draft:";
    const DRAFT_INTERVAL = 30000; // раз в 30 секунд
    const draftStatus = document.getElementById("editor-draft-status");

    function draftStorageAvailable() {
        try {
            const probe = "__emizh_probe__";
            window.localStorage.setItem(probe, probe);
            window.localStorage.removeItem(probe);
            return true;
        } catch (err) {
            return false;
        }
    }

    const draftsEnabled = !!previewKey && draftStorageAvailable();
    let lastDraftSnapshot = "";

    function currentDraftSnapshot() {
        return JSON.stringify({
            title: titleInput ? titleInput.value : "",
            content: textarea.value,
        });
    }

    function pad2(value) {
        return value < 10 ? "0" + value : String(value);
    }

    function formatDraftTime(timestamp) {
        const date = new Date(timestamp);
        return pad2(date.getHours()) + ":" + pad2(date.getMinutes());
    }

    function setDraftStatus(text) {
        if (draftStatus) {
            draftStatus.textContent = text;
        }
    }

    function readDraft() {
        if (!draftsEnabled) {
            return null;
        }
        try {
            const raw = window.localStorage.getItem(DRAFT_PREFIX + previewKey);
            if (!raw) {
                return null;
            }
            const parsed = JSON.parse(raw);
            return parsed && typeof parsed === "object" ? parsed : null;
        } catch (err) {
            return null;
        }
    }

    function removeDraft() {
        if (!draftsEnabled) {
            return;
        }
        try {
            window.localStorage.removeItem(DRAFT_PREFIX + previewKey);
        } catch (err) {
            /* хранилище недоступно — молча пропускаем */
        }
        lastDraftSnapshot = "";
    }

    function saveDraftToStorage() {
        if (!draftsEnabled) {
            return false;
        }

        const snapshot = currentDraftSnapshot();
        if (snapshot === lastDraftSnapshot) {
            return false;
        }

        try {
            window.localStorage.setItem(DRAFT_PREFIX + previewKey, JSON.stringify({
                title: titleInput ? titleInput.value : "",
                content: textarea.value,
                savedAt: Date.now(),
            }));
            lastDraftSnapshot = snapshot;
            setDraftStatus("Черновик сохранён в " + formatDraftTime(Date.now()));
            return true;
        } catch (err) {
            return false;
        }
    }

    function showDraftBanner(draft) {
        if (!form) {
            return;
        }

        const banner = document.createElement("div");
        banner.className = "admin-draft-banner";
        banner.setAttribute("role", "status");

        const text = document.createElement("div");
        text.className = "admin-draft-banner-text";
        text.textContent = "Найден несохранённый черновик от " + formatDraftTime(draft.savedAt) + ".";

        const actions = document.createElement("div");
        actions.className = "admin-draft-banner-actions";

        const restoreBtn = document.createElement("button");
        restoreBtn.type = "button";
        restoreBtn.className = "admin-btn admin-btn-small";
        restoreBtn.textContent = "Восстановить";

        const discardBtn = document.createElement("button");
        discardBtn.type = "button";
        discardBtn.className = "admin-btn admin-btn-small admin-btn-secondary";
        discardBtn.textContent = "Удалить";

        actions.appendChild(restoreBtn);
        actions.appendChild(discardBtn);
        banner.appendChild(text);
        banner.appendChild(actions);

        restoreBtn.addEventListener("click", function () {
            if (titleInput && typeof draft.title === "string") {
                titleInput.value = draft.title;
                titleInput.dispatchEvent(new Event("input"));
            }
            if (typeof draft.content === "string") {
                textarea.value = draft.content;
                textarea.dispatchEvent(new Event("input"));
            }
            banner.remove();
            lastDraftSnapshot = "";
            setDraftStatus("Черновик восстановлен");
        });

        discardBtn.addEventListener("click", function () {
            removeDraft();
            banner.remove();
            setDraftStatus("");
        });

        form.insertBefore(banner, form.firstChild);
    }

    function initLocalDraft() {
        if (!draftsEnabled) {
            return;
        }

        const initialSnapshot = currentDraftSnapshot();
        const draft = readDraft();

        if (draft) {
            const draftSnapshot = JSON.stringify({
                title: typeof draft.title === "string" ? draft.title : "",
                content: typeof draft.content === "string" ? draft.content : "",
            });

            if (draftSnapshot === initialSnapshot) {
                // Черновик совпадает с тем, что уже открыто, — восстанавливать нечего
                removeDraft();
            } else {
                showDraftBanner(draft);
            }
        }

        lastDraftSnapshot = initialSnapshot;

        window.setInterval(saveDraftToStorage, DRAFT_INTERVAL);

        // Досохраняем при уходе со страницы или сворачивании вкладки
        window.addEventListener("pagehide", saveDraftToStorage);
        document.addEventListener("visibilitychange", function () {
            if (document.visibilityState === "hidden") {
                saveDraftToStorage();
            }
        });
    }

    initLocalDraft();


    // === 3. Логика загрузки изображений ===
    const uploadInput = document.getElementById("image-upload");
    const uploadStatus = document.getElementById("upload-status");

    if (uploadInput) {
        uploadInput.addEventListener("change", function () {
            const file = this.files[0];
            if (!file) return;

            const formData = new FormData();
            formData.append("image", file);
            
            // Передаём CSRF-токен для защиты
            if (csrfToken) {
                formData.append("_csrf", csrfToken);
            } else {
                console.warn("CSRF-токен не найден! Загрузка может быть отклонена.");
            }

            if (uploadStatus) {
                uploadStatus.textContent = "Загрузка...";
                uploadStatus.style.color = "#666";
            }

            fetch("upload.php", {
                method: "POST",
                body: formData
            })
            .then(async function (res) {
                const text = await res.text();
                try {
                    return JSON.parse(text);
                } catch (e) {
                    console.error("Ответ сервера (не JSON):", text);
                    throw new Error("Сервер вернул некорректный ответ. Проверьте консоль.");
                }
            })
            .then(function (data) {
                if (data.error) {
                    alert("Ошибка: " + data.error);
                    if (uploadStatus) uploadStatus.textContent = "";
                    return;
                }

                // Вставляем markdown-код в позицию курсора
                const markdown = `![${file.name}](${data.url})`;
                const start = textarea.selectionStart;
                const end = textarea.selectionEnd;
                const text = textarea.value;

                textarea.value = text.substring(0, start) + markdown + text.substring(end);
                
                // Ставим курсор после вставленного текста
                textarea.selectionStart = textarea.selectionEnd = start + markdown.length;
                textarea.focus();

                // Триггерим событие input, чтобы предпросмотр обновился
                textarea.dispatchEvent(new Event("input"));

                if (uploadStatus) {
                    uploadStatus.textContent = "Вставлено!";
                    uploadStatus.style.color = "#16a34a"; // зелёный
                    setTimeout(function () {
                        uploadStatus.textContent = "";
                    }, 2500);
                }
            })
            .catch(function (err) {
                console.error("Upload error:", err);
                alert("Ошибка загрузки: " + err.message);
                if (uploadStatus) {
                    uploadStatus.textContent = "Ошибка";
                    uploadStatus.style.color = "#dc2626"; // красный
                }
            })
            .finally(function () {
                uploadInput.value = ""; // Сбрасываем input, чтобы можно было загрузить тот же файл ещё раз
            });
        });
    }
})();