/**
 * Живой предпросмотр: связывает вкладку редактора и вкладку предпросмотра.
 *
 * Подключается на обеих сторонах:
 *   - редактор вызывает EmizhPreviewLive.publish({key, title, html});
 *   - страница предпросмотра сама подписывается и подменяет содержимое.
 *
 * Основной транспорт — BroadcastChannel, запасной — localStorage + событие
 * storage (для старых браузеров).
 */
(function () {
    "use strict";

    var CHANNEL_NAME = "emizh-preview";
    var STORAGE_PREFIX = "emizh-preview:";
    var MAX_STORAGE_HTML = 400000; // не пишем в localStorage слишком большой HTML

    var channel = null;
    if (typeof BroadcastChannel === "function") {
        try {
            channel = new BroadcastChannel(CHANNEL_NAME);
        } catch (err) {
            channel = null;
        }
    }

    /**
     * Дополнение часов/минут до двух знаков.
     */
    function pad(value) {
        return value < 10 ? "0" + value : String(value);
    }

    /**
     * Метка времени для строки статуса.
     */
    function nowLabel() {
        var d = new Date();
        return pad(d.getHours()) + ":" + pad(d.getMinutes()) + ":" + pad(d.getSeconds());
    }

    var EmizhPreviewLive = {
        /**
         * Есть ли хоть один способ передать данные между вкладками.
         */
        isSupported: function () {
            return channel !== null || typeof localStorage !== "undefined";
        },

        /**
         * Рассылает готовый HTML всем открытым вкладкам предпросмотра.
         */
        publish: function (payload) {
            if (!payload || !payload.key) {
                return false;
            }

            var sent = false;

            if (channel) {
                try {
                    channel.postMessage(payload);
                    sent = true;
                } catch (err) {
                    sent = false;
                }
            }

            if (channel === null && typeof localStorage !== "undefined") {
                var html = typeof payload.html === "string" ? payload.html : "";
                if (html.length <= MAX_STORAGE_HTML) {
                    try {
                        localStorage.setItem(STORAGE_PREFIX + payload.key, JSON.stringify({
                            key: payload.key,
                            title: payload.title,
                            html: html,
                            type: payload.type || "draft",
                            stamp: Date.now()
                        }));
                        sent = true;
                    } catch (err) {
                        sent = false;
                    }
                }
            }

            return sent;
        }
    };

    /**
     * Подписка вкладки предпросмотра на изменения.
     */
    function initReceiver() {
        var contentEl = document.getElementById("preview-content");
        if (!contentEl || typeof document.body === "undefined") {
            return;
        }

        var key = document.body.getAttribute("data-preview-key") || "";
        var titleEl = document.getElementById("preview-title");
        var statusEl = document.getElementById("preview-status");
        var banner = document.querySelector(".preview-banner");
        var badge = banner ? banner.querySelector(".preview-banner-badge") : null;
        var note = banner ? banner.querySelector(".preview-banner-note") : null;

        var badgeText = badge ? badge.textContent : "";
        var noteText = note ? note.textContent : "";

        /**
         * Короткая подсветка, чтобы было видно, что блок обновился.
         */
        function flash() {
            contentEl.classList.remove("preview-live-flash");
            // Пере запускание анимации через принудительный reflow
            void contentEl.offsetWidth;
            contentEl.classList.add("preview-live-flash");
        }

        /**
         * Применяет пришедший пакет к странице.
         */
        function apply(payload) {
            if (!payload || payload.key !== key) {
                return;
            }

            if (payload.type === "saved") {
                if (banner) {
                    banner.classList.add("is-saved");
                }
                if (badge) {
                    badge.textContent = "Сохранено";
                }
                if (note) {
                    note.textContent = "Текст страницы сохранён на сайте.";
                }
                if (statusEl) {
                    statusEl.textContent = "Сохранено в " + nowLabel();
                }
                return;
            }

            var title = typeof payload.title === "string" ? payload.title : "";
            if (titleEl) {
                titleEl.textContent = title !== "" ? title : "Без названия";
            }
            document.title = title !== "" ? title : "Предпросмотр";

            if (typeof payload.html === "string") {
                contentEl.innerHTML = payload.html;
                flash();
            }

            if (banner && banner.classList.contains("is-saved")) {
                banner.classList.remove("is-saved");
                if (badge) {
                    badge.textContent = badgeText;
                }
                if (note) {
                    note.textContent = noteText;
                }
            }

            if (statusEl) {
                statusEl.textContent = "Обновлено в " + nowLabel();
            }
        }

        if (channel) {
            channel.onmessage = function (event) {
                apply(event.data);
            };
        } else if (typeof window !== "undefined" && typeof localStorage !== "undefined") {
            window.addEventListener("storage", function (event) {
                var prefix = STORAGE_PREFIX + key;
                if (!event.key || event.key.indexOf(prefix) !== 0 || !event.newValue) {
                    return;
                }
                try {
                    apply(JSON.parse(event.newValue));
                } catch (err) {
                    /* повреждённое сообщение игнорируем */
                }
            });
        }

        if (statusEl && !EmizhPreviewLive.isSupported()) {
            statusEl.textContent = "Автообновление недоступно в этом браузере";
        }
    }

    if (typeof document !== "undefined") {
        if (document.readyState === "loading") {
            document.addEventListener("DOMContentLoaded", initReceiver);
        } else {
            initReceiver();
        }
    }

    window.EmizhPreviewLive = EmizhPreviewLive;
})();
