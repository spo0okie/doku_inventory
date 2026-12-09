;
/* DOKUWIKI:include switch.js */
;
/* DOKUWIKI:include tooltipster.main.min.js */
;
/* DOKUWIKI:include tooltipster.bundle.min.js */
;
/* DOKUWIKI:include fontawesome.min.js */
;
/* DOKUWIKI:include qtip_ajax.js */
;
/* DOKUWIKI:include update_ajax.js */
;
// Ссылки inventory в узлах и подписях связей Mermaid.
/* DOKUWIKI:include mermaid.js */
;
/* DOKUWIKI:include drawio.js */
;
/** Переключает стили после полной загрузки CSS с сервера вики. */
jQuery(function () {
    var fallback = document.getElementById('inventory-tooltip-fallback');
    if (!fallback || !window.CSSScopeRule) return;
    var live = document.createElement('link');
    live.rel = 'stylesheet';
    live.href = fallback.getAttribute('data-stylesheet');
    live.onload = function () {
        // Пересчёт нужен, если пользователь уже успел открыть подсказку.
        fallback.disabled = true;
        jQuery('.tooltipstered').each(function () {
            var instance = jQuery(this).tooltipster('instance');
            if (instance.status().open) instance.reposition();
        });
    };
    fallback.parentNode.insertBefore(live, fallback.nextSibling);
});

console.log("doku_inventory v3.1"); //tooltipster c LOCAL PATCH из ARMS (см. sync_assets.sh)
