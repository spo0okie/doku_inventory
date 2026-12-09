/** Привязывает ссылки из ARMS к готовым узлам SVG после асинхронной отрисовки Mermaid. */
jQuery(function () {
    const links = new Map();
    const diagramEdges = new Map();
    let edges;
    // PHP выдаёт template непосредственно перед схемой. Один и тот же ID ребра
    // на соседней схеме может относиться к другому объекту ARMS.
    document.querySelectorAll('template.inventory-mermaid-links, .mermaid').forEach(function (element) {
        if (element.localName === 'template') {
            Object.entries(JSON.parse(element.dataset.links)).forEach(function (entry) {
                links.set(entry[0], entry[1]);
            });
            edges = new Map(Object.entries(JSON.parse(element.dataset.edges || '{}')));
        } else if (edges) {
            diagramEdges.set(element, edges);
            edges = null;
        }
    });
    if (!links.size) return;

    /** Оборачивает узел или подпись связи в SVG-ссылку с подсказкой статьи. */
    function linkElement(element, data) {
        let anchor = element.parentNode;
        if (anchor.localName !== 'a') {
            anchor = document.createElementNS(element.namespaceURI, 'a');
            element.parentNode.insertBefore(anchor, element);
            anchor.appendChild(element);
        }
        Object.entries(data).forEach(function (entry) {
            anchor.setAttribute(entry[0], entry[1]);
        });
        if (anchor.matches('[qtip_ajxhrf], [qtip_ttip], [qtip_b64ttip]')) {
            attach_qTip(jQuery(anchor));
        }
    }

    /** Сопоставляет подписи с рёбрами внутри одной схемы по ID Mermaid. */
    function linkDiagram(svg, edges) {
        svg.querySelectorAll('g.node').forEach(function (element) {
            const key = Array.from(element.classList).find(function (name) { return links.has(name); });
            if (key) linkElement(element, links.get(key));
        });
        if (!edges || !edges.size) return;
        svg.querySelectorAll('g.edgeLabel g.label[data-id]').forEach(function (label) {
            const data = links.get(edges.get(label.dataset.id));
            if (data) linkElement(label, data);
        });
    }

    document.querySelectorAll('.mermaid').forEach(function (diagram) {
        // Mermaid заменяет исходный текст на SVG целиком. Учитываем и уже готовую схему.
        function attach() {
            // Промежуточный SVG в служебном div нужен только для измерений и будет удалён.
            const svg = diagram.querySelector(':scope > svg');
            if (!svg) return false;
            linkDiagram(svg, diagramEdges.get(diagram));
            return true;
        }
        if (attach()) return;
        const observer = new MutationObserver(function () {
            if (attach()) observer.disconnect();
        });
        observer.observe(diagram, { childList: true });
    });
});
