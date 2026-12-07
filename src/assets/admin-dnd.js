/**
 * Drag & Drop сортировка страниц в админке.
 *
 * Работает поверх обычной таблицы: перетаскивание строки за маркер ⠿
 * мгновенно переставляет строки в DOM и отправляет новый порядок
 * на reorder.php?ajax=1. При ошибке порядок откатывается.
 *
 * Кнопки ↑ / ↓ остаются рабочими — это fallback для тач-устройств
 * и браузеров без поддержки HTML5 Drag & Drop.
 */
(function () {
    "use strict";

    var table = document.getElementById("admin-pages-table");
    if (!table) {
        return;
    }

    var tbody = table.querySelector("tbody");
    if (!tbody) {
        return;
    }

    var csrfToken = table.getAttribute("data-csrf") || "";
    var draggedRow = null;
    var dropTarget = null;
    var dropAfter = false;
    var saving = false;
    var pendingSave = false;
    var lastSavedOrder = null;

    // ---------- Утилиты ----------

    function rows() {
        return Array.prototype.slice.call(tbody.querySelectorAll("tr[data-slug]"));
    }

    function currentOrder() {
        return rows().map(function (row) {
            return row.getAttribute("data-slug");
        });
    }

    function clearDropClasses() {
        rows().forEach(function (row) {
            row.classList.remove("admin-row-drop-above", "admin-row-drop-below");
        });
    }

    function clearDragState() {
        clearDropClasses();
        if (draggedRow) {
            draggedRow.classList.remove("admin-row-dragging");
        }
        draggedRow = null;
        dropTarget = null;
        dropAfter = false;
        tbody.classList.remove("admin-dnd-active");
    }

    /**
     * Обновить доступность кнопок ↑ / ↓ после перестановки.
     */
    function refreshOrderButtons() {
        var list = rows();

        list.forEach(function (row, index) {
            var up = row.querySelector('input[name="action"][value="up"]');
            var down = row.querySelector('input[name="action"][value="down"]');

            if (up) {
                var upBtn = up.parentNode.querySelector("button");
                if (upBtn) upBtn.disabled = index === 0;
            }
            if (down) {
                var downBtn = down.parentNode.querySelector("button");
                if (downBtn) downBtn.disabled = index === list.length - 1;
            }
        });
    }

    /**
     * Показать сообщение об ошибке над таблицей.
     */
    function showError(message) {
        var card = table.closest(".admin-card") || table.parentNode;
        var alert = document.createElement("div");
        alert.className = "admin-alert admin-alert-error";
        alert.setAttribute("role", "alert");

        var text = document.createElement("span");
        text.className = "admin-alert-text";
        text.textContent = message;

        var close = document.createElement("button");
        close.type = "button";
        close.className = "admin-alert-close";
        close.setAttribute("aria-label", "Закрыть");
        close.innerHTML = "&times;";
        close.addEventListener("click", function () {
            if (alert.parentNode) alert.parentNode.removeChild(alert);
        });

        alert.appendChild(text);
        alert.appendChild(close);
        card.insertBefore(alert, card.firstChild);

        // Не мешаем читать: убираем через 8 секунд
        setTimeout(function () {
            if (alert.parentNode) alert.parentNode.removeChild(alert);
        }, 8000);
    }

    /**
     * Восстановить порядок строк из массива слагов.
     */
    function applyOrder(order) {
        var map = {};
        rows().forEach(function (row) {
            map[row.getAttribute("data-slug")] = row;
        });

        order.forEach(function (slug) {
            if (map[slug]) {
                tbody.appendChild(map[slug]);
            }
        });

        refreshOrderButtons();
    }

    /**
     * Отправить новый порядок на сервер.
     *
     * При ошибке строки возвращаются к последнему подтверждённому порядку.
     * Если пользователь перетащил ещё раз, пока шёл запрос, — сохраняем повторно.
     */
    function saveOrder() {
        if (saving) {
            pendingSave = true;
            return;
        }

        var order = currentOrder();
        if (lastSavedOrder !== null && order.join("|") === lastSavedOrder.join("|")) {
            return;
        }

        saving = true;
        tbody.classList.add("admin-dnd-saving");

        var body = new FormData();
        body.append("action", "reorder");
        if (csrfToken) {
            body.append("_csrf", csrfToken);
        }
        order.forEach(function (slug) {
            body.append("order[]", slug);
        });

        fetch("reorder.php?ajax=1", {
            method: "POST",
            body: body,
            headers: {
                "X-Requested-With": "XMLHttpRequest"
            },
            credentials: "same-origin"
        })
            .then(function (response) {
                return response.json().catch(function () {
                    return { error: "Некорректный ответ сервера" };
                }).then(function (data) {
                    return { ok: response.ok, status: response.status, data: data };
                });
            })
            .then(function (result) {
                if (!result.ok || !result.data || result.data.error) {
                    var message = (result.data && result.data.error)
                        ? result.data.error
                        : "Не удалось сохранить порядок страниц";

                    if (result.status === 419) {
                        message = "CSRF-токен устарел. Обновите страницу и попробуйте снова.";
                    } else if (result.status === 401) {
                        message = "Сессия истекла. Войдите заново.";
                    }

                    if (lastSavedOrder !== null) {
                        applyOrder(lastSavedOrder);
                    }
                    showError(message);
                    return;
                }

                lastSavedOrder = result.data.order || order;
                refreshOrderButtons();
            })
            .catch(function () {
                if (lastSavedOrder !== null) {
                    applyOrder(lastSavedOrder);
                }
                showError("Не удалось сохранить порядок: проверьте подключение к сети.");
            })
            .finally(function () {
                saving = false;
                tbody.classList.remove("admin-dnd-saving");

                if (pendingSave) {
                    pendingSave = false;
                    saveOrder();
                }
            });
    }

    /**
     * Переместить строку на новую позицию и сохранить.
     */
    function moveRow(row, targetRow, after) {
        if (!row || !targetRow || row === targetRow) {
            return;
        }

        if (after) {
            tbody.insertBefore(row, targetRow.nextSibling);
        } else {
            tbody.insertBefore(row, targetRow);
        }

        refreshOrderButtons();
        saveOrder();
    }

    // ---------- HTML5 Drag & Drop ----------

    tbody.addEventListener("dragstart", function (e) {
        var handle = e.target.closest(".admin-drag-handle");
        if (!handle) {
            e.preventDefault();
            return;
        }

        draggedRow = handle.closest("tr[data-slug]");
        if (!draggedRow) {
            return;
        }

        draggedRow.classList.add("admin-row-dragging");
        tbody.classList.add("admin-dnd-active");

        if (e.dataTransfer) {
            e.dataTransfer.effectAllowed = "move";
            try {
                e.dataTransfer.setData("text/plain", draggedRow.getAttribute("data-slug") || "");
                e.dataTransfer.setDragImage(draggedRow, 20, 20);
            } catch (_) {
                /* некоторые браузеры не поддерживают setDragImage */
            }
        }
    });

    tbody.addEventListener("dragover", function (e) {
        if (!draggedRow) {
            return;
        }

        e.preventDefault();
        if (e.dataTransfer) {
            e.dataTransfer.dropEffect = "move";
        }

        var target = e.target.closest("tr[data-slug]");
        if (!target || target === draggedRow) {
            clearDropClasses();
            dropTarget = null;
            return;
        }

        var rect = target.getBoundingClientRect();
        var after = e.clientY > rect.top + rect.height / 2;

        if (target === dropTarget && after === dropAfter) {
            return;
        }

        clearDropClasses();
        dropTarget = target;
        dropAfter = after;
        target.classList.add(after ? "admin-row-drop-below" : "admin-row-drop-above");
    });

    tbody.addEventListener("drop", function (e) {
        if (!draggedRow) {
            return;
        }

        e.preventDefault();

        var row = draggedRow;
        var target = e.target.closest("tr[data-slug]");
        var after = dropAfter;

        clearDropClasses();

        if (target && target !== row) {
            moveRow(row, target, after);
        }

        clearDragState();
    });

    tbody.addEventListener("dragend", function () {
        clearDragState();
    });

    // Снимаем подсветку, когда курсор уходит за пределы таблицы
    tbody.addEventListener("dragleave", function (e) {
        if (!draggedRow) {
            return;
        }
        if (!e.relatedTarget || !tbody.contains(e.relatedTarget)) {
            clearDropClasses();
            dropTarget = null;
        }
    });

    // ---------- Клавиатурная альтернатива ----------

    tbody.addEventListener("keydown", function (e) {
        var handle = e.target.closest(".admin-drag-handle");
        if (!handle) {
            return;
        }

        var isUp = e.key === "ArrowUp";
        var isDown = e.key === "ArrowDown";
        if ((!isUp && !isDown) || !e.altKey) {
            return;
        }

        e.preventDefault();

        var row = handle.closest("tr[data-slug]");
        if (!row) {
            return;
        }

        var list = rows();
        var index = list.indexOf(row);
        if (index === -1) {
            return;
        }

        if (isUp && index > 0) {
            moveRow(row, list[index - 1], false);
        } else if (isDown && index < list.length - 1) {
            moveRow(row, list[index + 1], true);
        }

        handle.focus();
    });

    lastSavedOrder = currentOrder();
    refreshOrderButtons();
})();
