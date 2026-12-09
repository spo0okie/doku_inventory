/** Подставляет данные ARMS в фигуры интерактивного просмотрщика DokuWiki. */
(function () {
    const requests = new Map();

    /** Повторные ссылки на объект используют один запрос в пределах открытой статьи. */
    function loadItem(reference) {
        if (!requests.has(reference)) {
            // Даже готовый ответ применяем после завершения текущей перерисовки mxGraph.
            const request = Promise.resolve(jQuery.getJSON(DOKU_BASE + 'lib/exe/ajax.php', {
                call: 'inventory', action: 'diagram-item', data: reference
            }));
            requests.set(reference, request);
            request.catch(function () { requests.delete(reference); });
        }
        return requests.get(reference);
    }

    /** Обрабатывает состояния видимых фигур, в том числе после смены листа и масштаба. */
    function bindGraph(graph) {
        const cards = new WeakMap();

        /** Загружает карточку при первом показе фигуры и привязывает подсказку к её SVG. */
        function bindState(state) {
            const cell = state.cell;
            if (!cell.vertex) return;
            if (cards.has(cell)) {
                const link = cards.get(cell);
                if (!link || !(link.qtip_ajxhrf || link.qtip_ttip || link.qtip_b64ttip)) return;
                // У фигуры и подписи в mxGraph разные DOM-элементы.
                [state.shape, state.text].forEach(function (part) {
                    if (!part || !part.node || part.node.classList.contains('tooltipstered')) return;
                    const element = jQuery(part.node);
                    Object.keys(link).forEach(function (key) {
                        if (key.indexOf('qtip_') === 0) element.attr(key, link[key]);
                    });
                    attach_qTip(element);
                });
                return;
            }

            let label = graph.convertValueToString(cell);
            if (typeof label !== 'string' || label.indexOf('{{inventory:') < 0) return;
            const html = state.style.html == 1;
            if (html) {
                const template = document.createElement('template');
                template.innerHTML = label;
                label = template.content.textContent;
            }
            const match = /^\{\{inventory:([^{}|\r\n]+)(?:\|([^{}\r\n]*))?\}\}$/.exec(label.trim());
            if (!match) return;
            cards.set(cell, null);
            loadItem(match[1]).then(function (item) {
                // Пока шёл запрос, пользователь мог переключиться на другой лист.
                if (!graph.model.contains(cell)) return;
                const link = item[1];
                const name = (link && match[2]) || item[0];
                cards.set(cell, link);
                // Меняется только модель просмотрщика. Редактор открывает исходный файл.
                graph.model.beginUpdate();
                try {
                    graph.setAttributeForCell(cell, 'label', html ? mxUtils.htmlEntities(name) : name);
                    graph.setLinkForCell(cell, link ? link.href : null);
                } finally {
                    graph.model.endUpdate();
                }
            }, function () { cards.delete(cell); });
        }

        // draw.io может пересоздать SVG при перерисовке, сохранив сам объект cell.
        const redraw = graph.cellRenderer.redraw;
        graph.cellRenderer.redraw = function (state) {
            redraw.apply(this, arguments);
            bindState(state);
        };
        graph.view.states.visit(function (id, state) { bindState(state); });
    }

    /** Подключает фигуры при создании обычного и полноэкранного просмотрщика draw.io. */
    function install() {
        const addClickHandler = GraphViewer.prototype.addClickHandler;
        if (typeof addClickHandler !== 'function') return;
        GraphViewer.prototype.addClickHandler = function (graph) {
            if (this.graph.container.classList.contains('drawio-interactive')) bindGraph(graph);
            return addClickHandler.apply(this, arguments);
        };
    }

    // В DokuWiki библиотека GraphViewer загружается по требованию после проверки доступа к схеме.
    if (window.GraphViewer) {
        install();
    } else {
        const previous = window.onDrawioViewerLoad;
        window.onDrawioViewerLoad = function () {
            install();
            if (previous) return previous.apply(this, arguments);
            GraphViewer.processElements();
        };
    }
})();
