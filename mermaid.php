<?php

require_once __DIR__.'/diagram.php';

/** Готовит подписи и ссылки узлов до расчёта размеров flowchart в Mermaid. */
function inventoryMermaidSource($source, Doku_Renderer $renderer, syntax_plugin_inventory $plugin)
{
    if (!preg_match('/^\h*(?:graph|flowchart)\b/m', $source)) {
        return $source;
    }
    $nodes = [];
    $links = [];
    $items = [];
    $inventory = null;
    // Меняем только целую подпись в кавычках, сохраняя исходные скобки фигуры и связи.
    $source = preg_replace_callback(
        '/^\h*%%[^\r\n]*(*SKIP)(*F)|([\pL\pN_.]+(?:-[\pL\pN_.]+)*)([\[({>]+)"\{\{inventory:([^{}\r\n]+)\}\}"([\])}]+)/mu',
        function ($match) use (&$nodes, &$links, &$items, &$inventory, $plugin, $renderer) {
            // У объекта с другой подписью та же карточка. Запрашиваем её один раз на схему.
            $reference = explode('|', $match[3], 2);
            $key = $reference[0];
            if (!isset($items[$key])) {
                if ($inventory === null) {
                    // Инструкции страницы можно кэшировать, HTML с именами из ARMS нужен свежий.
                    $renderer->nocache();
                    $inventory = $plugin->inventoryClient();
                }
                $items[$key] = inventoryDiagramItem($key, $inventory);
            }
            list($label, $link) = $items[$key];
            if ($link) {
                if (isset($reference[1]) && $reference[1] !== '') {
                    $label = $reference[1];
                }
                // Mermaid сохраняет классы узла и при HTML-, и при SVG-подписях.
                $class = 'inventoryRef'.md5(json_encode($link));
                $nodes[$match[1]] = $class;
                $links[$class] = $link;
            }
            // Служебные символы имени передаём как текстовые сущности Mermaid.
            $label = preg_replace_callback('/[^\pL\pN ]/u', function ($char) {
                return '#'.mb_ord($char[0], 'UTF-8').';';
            }, $label);
            return $match[1].$match[2].'"'.$label.'"'.$match[4];
        },
        $source
    );
    // Отдельные инструкции class сохраняют оформление узлов с собственным :::классом.
    foreach ($nodes as $id => $class) {
        $source .= "\nclass ".$id.' '.$class."\n";
    }
    if ($links) {
        // Адреса и HTML подсказок хранятся отдельно от редактируемого языка диаграмм.
        $renderer->doc .= '<template class="inventory-mermaid-links" data-links="'.
            htmlspecialchars(json_encode($links), ENT_QUOTES, 'UTF-8').'"></template>';
    }
    return $source;
}
