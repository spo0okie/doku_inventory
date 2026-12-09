<?php

/** Берёт имя, адрес карточки и атрибуты подсказки из той же ссылки ARMS, что и в статье. */
function inventoryDiagramItem($reference, inventoryInterface $inventory)
{
    $parsed = syntax_plugin_inventory::parseData($reference);
    if (is_string($parsed)) {
        return [$parsed, null];
    }
    $tokens = $parsed[0];
    if ($tokens[1] === '' || (isset($tokens[2]) && $tokens[2] !== 'item')) {
        return ['Нужна ссылка на один объект', null];
    }
    if (!class_exists('DOMDocument')) {
        return ['Для ссылок inventory в диаграммах требуется PHP DOM', null];
    }
    $html = $inventory->fetchInventory($tokens, null, false);
    $doc = new DOMDocument();
    $doc->loadHTML('<meta charset="UTF-8"><body>'.$html.'</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($doc);
    $name = $xpath->query('//a[@href]//*[contains(concat(" ", normalize-space(@class), " "), " item-name ")]')->item(0);
    $anchor = $name ? $xpath->query('ancestor::a[1]', $name)->item(0) : $xpath->query('//a[@href]')->item(0);
    if (!$anchor) {
        $error = trim($doc->getElementsByTagName('body')->item(0)->textContent);
        return [$error !== '' ? $error : $reference, null];
    }
    $label = trim(($name ?? $anchor)->textContent);
    $url = $anchor->getAttribute('href');
    if (!preg_match('~^https?://~i', $url)) {
        return [$label, null];
    }
    $link = ['href' => $url];
    foreach (['qtip_ajxhrf', 'qtip_ttip', 'qtip_b64ttip', 'qtip_side', 'qtip_theme'] as $attr) {
        if ($anchor->hasAttribute($attr)) {
            $link[$attr] = $anchor->getAttribute($attr);
        }
    }
    return [$label, $link];
}
