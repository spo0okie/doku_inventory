/** Привязывает ссылки из ARMS к готовым узлам SVG после асинхронной отрисовки Mermaid. */
jQuery(function () {
    const links = new Map();
    document.querySelectorAll('template.inventory-mermaid-links').forEach(function (template) {
        Object.entries(JSON.parse(template.dataset.links)).forEach(function (entry) {
            links.set(entry[0], entry[1]);
        });
    });
    if (!links.size) return;

    /** Оборачивает узел в обычную SVG-ссылку и подключает подсказку статьи. */
    function linkNodes(svg) {
        svg.querySelectorAll('g.node').forEach(function (node) {
            const key = Array.from(node.classList).find(function (name) { return links.has(name); });
            if (!key) return;
            const data = links.get(key);
            // Некоторые схемы уже имеют ссылку Mermaid на том же узле.
            let anchor = node.parentNode;
            if (anchor.localName !== 'a') {
                anchor = document.createElementNS(svg.namespaceURI, 'a');
                node.parentNode.insertBefore(anchor, node);
                anchor.appendChild(node);
            }
            Object.entries(data).forEach(function (entry) {
                anchor.setAttribute(entry[0], entry[1]);
            });
            if (anchor.matches('[qtip_ajxhrf], [qtip_ttip], [qtip_b64ttip]')) {
                attach_qTip(jQuery(anchor));
            }
        });
    }

    document.querySelectorAll('.mermaid').forEach(function (diagram) {
        // Mermaid заменяет исходный текст на SVG целиком. Учитываем и уже готовую схему.
        function attach() {
            // Промежуточный SVG в служебном div нужен только для измерений и будет удалён.
            const svg = diagram.querySelector(':scope > svg');
            if (!svg) return false;
            linkNodes(svg);
            return true;
        }
        if (attach()) return;
        const observer = new MutationObserver(function () {
            if (attach()) observer.disconnect();
        });
        observer.observe(diagram, { childList: true });
    });
});
