<?php

require_once __DIR__.'/diagram.php';

/** Готовит подписи и ссылки узлов и связей до расчёта размеров flowchart в Mermaid. */
function inventoryMermaidSource($source, Doku_Renderer $renderer, syntax_plugin_inventory $plugin)
{
    if (!preg_match('/^\h*(?:graph|flowchart)\b/m', $source)) {
        return $source;
    }
    $classes = [];
    $edges = [];
    $links = [];
    $items = [];
    $inventory = null;

    // Узлы и связи получают одно имя и одну карточку для одинаковой ссылки.
    $resolve = function ($reference) use (&$links, &$items, &$inventory, $plugin, $renderer) {
        list($key, $alias) = array_pad(explode('|', $reference, 2), 2, null);
        if (!isset($items[$key])) {
            if ($inventory === null) {
                $renderer->nocache();
                $inventory = $plugin->inventoryClient();
            }
            $items[$key] = inventoryDiagramItem($key, $inventory);
        }
        list($label, $link) = $items[$key];
        $class = null;
        if ($link) {
            if ($alias !== null && $alias !== '') $label = $alias;
            $class = 'inventoryRef'.md5(json_encode($link));
            $links[$class] = $link;
        }
        // Кавычки, CIDR и знаки разметки остаются текстом для Mermaid.
        $label = preg_replace_callback('/[^\pL\pN ]/u', function ($char) {
            return '#'.mb_ord($char[0], 'UTF-8').';';
        }, $label);
        return [$label, $class];
    };

    $skipComment = '^\h*%%[^\r\n]*(*SKIP)(*F)|';
    $reference = '\{\{inventory:([^{}\r\n]+)\}\}';
    $source = preg_replace_callback(
        '/'.$skipComment.'([\pL\pN_.]+(?:-[\pL\pN_.]+)*)([\[({>]+)"'.$reference.'"([\])}]+)/mu',
        function ($match) use ($resolve, &$classes) {
            list($label, $class) = $resolve($match[3]);
            if ($class) $classes[$match[1]] = $class;
            return $match[1].$match[2].'"'.$label.'"'.$match[4];
        },
        $source
    );

    // У подписи связи свой элемент SVG. Явный ID ребра связывает его с нужной
    // карточкой даже при параллельных стрелках и одинаковых названиях сетей.
    $edgeNumber = 0;
    $arrow = '(?:<|(?<!\w)[ox])?(?:-{2,}|={2,}|-\.+-+)[>ox]?';
    $source = preg_replace_callback(
        '/'.$skipComment.'(?:([\w-]+)@)?('.$arrow.')\h*\|\h*("?)'.$reference.'\3\h*\|/mu',
        function ($match) use ($resolve, &$edges, &$edgeNumber, $source) {
            list($label, $class) = $resolve($match[4]);
            $id = $match[1];
            if ($class) {
                if ($id === '') {
                    do {
                        $id = 'inventoryEdge'.++$edgeNumber;
                    } while (strpos($source, $id) !== false);
                }
                $edges[$id] = $class;
            }
            return ($id === '' ? '' : ' '.$id.'@').$match[2].'|"'.$label.'"|';
        },
        $source
    );

    // Отдельные инструкции class сохраняют оформление с собственным :::классом.
    foreach ($classes as $id => $class) {
        $source .= "\nclass ".$id.' '.$class."\n";
    }
    if ($links) {
        // Адреса и HTML подсказок хранятся отдельно от редактируемого языка диаграмм.
        $renderer->doc .= '<template class="inventory-mermaid-links" data-edges="'.
            htmlspecialchars(json_encode($edges), ENT_QUOTES, 'UTF-8').'" data-links="'.
            htmlspecialchars(json_encode($links), ENT_QUOTES, 'UTF-8').'"></template>';
    }
    return $source;
}
