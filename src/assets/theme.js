/**
 * Переключатель темы оформления.
 *
 * Подключается в <head> до отрисовки страницы, поэтому сохраняет
 * выбранный посетителем режим до первой отрисовки и не даёт
 * «мигнуть» светлой теме при системной тёмной.
 *
 * Базовая тема задаётся настройками сайта (data-theme на <html>):
 *   - light / dark — явный выбор;
 *   - auto — светлая или тёмная по prefers-color-scheme браузера.
 *
 * Кнопка #theme-toggle переключает светлую и тёмную тему без
 * перезагрузки, запоминает выбор в localStorage и синхронизируется
 * между вкладками. Без JS тема auto по-прежнему работает через CSS.
 */
(function () {
    "use strict";

    var STORAGE_KEY = "emizh-theme";
    var root = document.documentElement;
    var baseTheme = normalizeTheme(root.getAttribute("data-theme"));
    var media = window.matchMedia ? window.matchMedia("(prefers-color-scheme: dark)") : null;
    var button = null;

    function normalizeTheme(value) {
        return value === "dark" || value === "light" || value === "auto" ? value : "auto";
    }

    function readStored() {
        try {
            var value = window.localStorage.getItem(STORAGE_KEY);
            return value === "light" || value === "dark" ? value : null;
        } catch (e) {
            return null;
        }
    }

    function writeStored(value) {
        try {
            if (value === "light" || value === "dark") {
                window.localStorage.setItem(STORAGE_KEY, value);
            } else {
                window.localStorage.removeItem(STORAGE_KEY);
            }
        } catch (e) {
            // localStorage недоступен (например, приватный режим) —
            // тема переключается, но не запоминается
        }
    }

    function applyTheme(theme) {
        root.setAttribute("data-theme", normalizeTheme(theme));
    }

    /**
     * Тема, которая реально отображается сейчас:
     * явное значение data-theme либо системная тема при auto.
     */
    function currentTheme() {
        var attr = root.getAttribute("data-theme");
        if (attr === "light" || attr === "dark") {
            return attr;
        }
        return media && media.matches ? "dark" : "light";
    }

    function updateButton() {
        if (!button) {
            return;
        }

        var label = currentTheme() === "dark"
            ? "Переключить на светлую тему"
            : "Переключить на тёмную тему";

        button.setAttribute("aria-label", label);
        button.setAttribute("title", label);
    }

    function toggle() {
        var next = currentTheme() === "dark" ? "light" : "dark";
        applyTheme(next);
        writeStored(next);
        updateButton();
    }

    // Сохранённый выбор применяем до первой отрисовки
    var stored = readStored();
    if (stored !== null) {
        applyTheme(stored);
    }

    function init() {
        button = document.getElementById("theme-toggle");

        if (button) {
            button.addEventListener("click", toggle);
            updateButton();
        }
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }

    // При смене системной темы в режиме auto обновляем подпись кнопки
    // (цвета переключает CSS через prefers-color-scheme)
    if (media) {
        var onSystemChange = function () {
            if (root.getAttribute("data-theme") === "auto") {
                updateButton();
            }
        };

        if (media.addEventListener) {
            media.addEventListener("change", onSystemChange);
        } else if (media.addListener) {
            media.addListener(onSystemChange);
        }
    }

    // Синхронизация выбора между вкладками
    window.addEventListener("storage", function (event) {
        if (event.key !== STORAGE_KEY) {
            return;
        }

        var value = event.newValue;
        if (value === "light" || value === "dark") {
            applyTheme(value);
        } else {
            applyTheme(baseTheme);
        }

        updateButton();
    });
})();