/**
 * Живой предпросмотр оформления в настройках сайта.
 *
 * Обновляет карточку-превью при изменении акцентного цвета, темы,
 * шрифта, названия и автора. Синхронизирует color picker и поле hex.
 * Тема «auto» показывается через prefers-color-scheme из app.css.
 * Без JS форма работает как обычно: превью показывает сохранённые настройки.
 */
(function () {
    "use strict";

    var preview = document.getElementById("settings-preview");
    var picker = document.getElementById("accent-color-picker");
    var colorText = document.getElementById("accent-color-text");
    var themeSelect = document.getElementById("settings-theme");
    var fontSelect = document.getElementById("settings-font");
    var customCssInput = document.getElementById("settings-custom-css");
    var customCssPreview = document.getElementById("preview-custom-css");
    var titleInput = document.getElementById("settings-title");
    var authorInput = document.getElementById("settings-author");
    var previewTitle = document.getElementById("preview-title");
    var previewAuthor = document.getElementById("preview-author");
    var presetButtons = document.querySelectorAll(".settings-preset");

    if (!preview) {
        return;
    }

    var HEX_RE = /^#?[0-9a-fA-F]{6}$/;
    var DEFAULT_ACCENT = "#3b82f6";

    function normalizeHex(value) {
        var v = (value || "").trim();
        if (v !== "" && v.charAt(0) !== "#") {
            v = "#" + v;
        }
        return HEX_RE.test(v) ? v.toLowerCase() : null;
    }

    function rgbFromHex(hex) {
        var h = hex.replace("#", "");
        return [
            parseInt(h.slice(0, 2), 16),
            parseInt(h.slice(2, 4), 16),
            parseInt(h.slice(4, 6), 16)
        ];
    }

    function shade(hex, amount) {
        var rgb = rgbFromHex(hex);
        var target = amount < 0 ? 0 : 255;
        var weight = Math.min(1, Math.abs(amount));
        var out = [];
        for (var i = 0; i < 3; i++) {
            out.push(Math.round(rgb[i] + (target - rgb[i]) * weight));
        }
        var hexOut = "#";
        for (var j = 0; j < 3; j++) {
            hexOut += ("0" + out[j].toString(16)).slice(-2);
        }
        return hexOut;
    }

    function softColor(hex) {
        var rgb = rgbFromHex(hex);
        return "rgba(" + rgb[0] + ", " + rgb[1] + ", " + rgb[2] + ", 0.14)";
    }

    function onColor(hex) {
        var rgb = rgbFromHex(hex);
        var luminance = (0.299 * rgb[0] + 0.587 * rgb[1] + 0.114 * rgb[2]) / 255;
        return luminance > 0.6 ? "#111827" : "#ffffff";
    }

    function setActivePreset(hex) {
        var active = (hex || "").toLowerCase();
        presetButtons.forEach(function (btn) {
            var color = (btn.getAttribute("data-color") || "").toLowerCase();
            if (color === active) {
                btn.classList.add("is-active");
            } else {
                btn.classList.remove("is-active");
            }
        });
    }

    function currentFontStack() {
        if (fontSelect && fontSelect.selectedOptions.length) {
            var stack = fontSelect.selectedOptions[0].getAttribute("data-stack");
            if (stack) {
                return stack;
            }
        }
        return "system-ui, -apple-system, sans-serif";
    }

    /** Подключить стили Google Fonts для предпросмотра (один link, обновляется на месте). */
    function loadGoogleFont(url) {
        var link = document.getElementById("font-preview-google-font");

        if (!url) {
            if (link) {
                link.remove();
            }
            return;
        }

        if (!link) {
            link = document.createElement("link");
            link.id = "font-preview-google-font";
            link.rel = "stylesheet";
            document.head.appendChild(link);
        }

        if (link.href !== url) {
            link.href = url;
        }
    }

    /** Обновить блок «Предпросмотр шрифта» под выбранный пресет. */
    function updateFontPreview() {
        if (!fontSelect || !fontSelect.selectedOptions.length) {
            return;
        }

        var option = fontSelect.selectedOptions[0];
        var stack = option.getAttribute("data-stack") || "";
        var google = option.getAttribute("data-google") || "";

        loadGoogleFont(google);

        var sample = document.getElementById("font-preview");
        if (sample) {
            sample.style.fontFamily = stack;
        }

        var name = document.getElementById("font-preview-name");
        if (name) {
            name.textContent = option.textContent.trim();
        }
    }

    function updatePreview() {
        var hex = normalizeHex(colorText ? colorText.value : "") || DEFAULT_ACCENT;

        preview.style.setProperty("--accent", hex);
        preview.style.setProperty("--accent-hover", shade(hex, -0.18));
        preview.style.setProperty("--accent-soft", softColor(hex));
        preview.style.setProperty("--accent-contrast", onColor(hex));
        preview.style.setProperty("--font", currentFontStack());
        updateFontPreview();

        if (themeSelect) {
            preview.setAttribute("data-theme", themeSelect.value);
        }
        if (previewTitle && titleInput) {
            previewTitle.textContent = titleInput.value || "Мой сайт";
        }
        if (previewAuthor && authorInput) {
            previewAuthor.textContent = authorInput.value || "";
        }
    }

    // Синхронизация color picker и текстового поля hex
    if (picker && colorText) {
        picker.addEventListener("input", function () {
            colorText.value = picker.value;
            updatePreview();
            setActivePreset(picker.value);
        });

        colorText.addEventListener("input", function () {
            var hex = normalizeHex(colorText.value);
            if (hex) {
                picker.value = hex;
            }
            updatePreview();
            setActivePreset(hex);
        });
    }

    // Пресеты цветовых схем
    presetButtons.forEach(function (btn) {
        btn.addEventListener("click", function () {
            var hex = normalizeHex(btn.getAttribute("data-color")) || DEFAULT_ACCENT;
            if (colorText) {
                colorText.value = hex;
            }
            if (picker) {
                picker.value = hex;
            }
            updatePreview();
            setActivePreset(hex);
        });
    });

    if (themeSelect) {
        themeSelect.addEventListener("change", updatePreview);
    }
    if (fontSelect) {
        fontSelect.addEventListener("change", updatePreview);
    }
    if (titleInput) {
        titleInput.addEventListener("input", updatePreview);
    }
    if (authorInput) {
        authorInput.addEventListener("input", updatePreview);
    }

    // Живой предпросмотр пользовательских CSS-стилей
    if (customCssInput && customCssPreview) {
        var cssTimer = null;
        customCssInput.addEventListener("input", function () {
            if (cssTimer !== null) {
                clearTimeout(cssTimer);
            }
            cssTimer = setTimeout(function () {
                customCssPreview.textContent = customCssInput.value;
                cssTimer = null;
            }, 200);
        });
    }

    updatePreview();
    setActivePreset(normalizeHex(colorText ? colorText.value : ""));
})();