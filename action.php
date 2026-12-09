<?php
/**
 * DokuWiki Plugin inventory (Action Component)
 * Обработчик AJAX запросов
 *
 * @license GPL 2 http://www.gnu.org/licenses/gpl-2.0.html
 * @author  Alexander Reviakin <reviakin@gmail.com>
 */

use dokuwiki\Remote\Api;

if (!defined('DOKU_INC')) die();

//include __DIR__.'/inventory.php'; //included in syntax.php
include __DIR__.'/syntax.php';

class action_plugin_inventory extends DokuWiki_Action_Plugin
{

    const PLUGIN_NAME = 'inventory';

    public function register(Doku_Event_Handler $controller)
    {
        $controller->register_hook('AJAX_CALL_UNKNOWN', 'BEFORE', $this, 'hook');
        $controller->register_hook('TPL_METAHEADER_OUTPUT', 'BEFORE', $this, 'addTooltipStyles');
        $controller->register_hook('PARSER_HANDLER_DONE', 'AFTER', $this, 'handleMermaid');
        $controller->register_hook('COMMON_WIKIPAGE_SAVE', 'AFTER', $this, 'sendInvalidate');
        $controller->register_hook('COMMON_WIKIPAGE_DELETE', 'AFTER', $this, 'sendInvalidate');
    }

    /** Подключает резервную таблицу сразу и передаёт JS адрес стилей этой инвентаризации. */
    public function addTooltipStyles(Doku_Event $event)
    {
        $source = (string) $this->getConf('inventory_url');
        $event->data['link'][] = [
            'rel' => 'stylesheet',
            'id' => 'inventory-tooltip-fallback',
            'href' => DOKU_BASE . 'lib/plugins/inventory/tooltip-fallback.css?v=' . filemtime(__DIR__ . '/tooltip-fallback.css'),
            // Смена подключения должна обойти браузерный кэш предыдущей ARMS.
            'data-stylesheet' => DOKU_BASE . 'lib/exe/ajax.php?call=inventory&action=tooltip-css&v=' . sha1($source),
        ];
    }

    /** Передаёт inventory тело диаграммы до того, как Mermaid разберёт {{…}} как медиафайл. */
    public function handleMermaid(Doku_Event $event)
    {
        foreach ($event->data->calls as &$call) {
            if ($call[0] !== 'plugin' || $call[1][0] !== 'mermaid' || $call[1][2] !== DOKU_LEXER_UNMATCHED) {
                continue;
            }
            $source = $call[1][1][1];
            // Зафиксированный SVG принадлежит Mermaid и должен сохраниться дословно.
            if (strpos($source, '{{inventory:') !== false && strpos(ltrim($source), '%%<svg') !== 0) {
                $call[1][0] = 'inventory';
            }
        }
    }

    /**
     * handle ajax requests
     * @param $event Doku_Event
     */
    public function hook(&$event)
    {

        if ($event->data !== self::getPluginName()) {
            return;
        }

        //no other ajax call handlers needed
        $event->stopPropagation();
        $event->preventDefault();

        //global $conf;
        //$response_code = 200;

        global $INPUT;
        $action = $INPUT->str('action');

        $info='temporary';

        switch ($action) {
            case 'tooltip-css':
                // Пока ARMS отвечает, остальные AJAX-запросы страницы могут использовать сессию.
                session_write_close();
                $css = plugin_load('syntax', 'inventory')->inventoryClient()->fetchTooltipCss();
                header('Content-Type: text/css; charset=UTF-8');
                header('X-Content-Type-Options: nosniff');
                if ($css === null) {
                    // При ошибке загрузки браузер продолжает использовать резервный файл.
                    header('Cache-Control: private, max-age=60');
                    http_response_code(503);
                    return;
                }
                header('Cache-Control: private, max-age=300');
                $etag = '"' . hash('sha256', $css) . '"';
                header('ETag: ' . $etag);
                if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
                    http_response_code(304);
                    return;
                }
                echo $css;
                return;

            // Просмотрщик draw.io получает только имя, адрес карточки и параметры подсказки.
            case 'diagram-item':
                require_once __DIR__.'/diagram.php';
                $syntax = plugin_load('syntax', 'inventory');
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store');
                echo json_encode(inventoryDiagramItem($INPUT->str('data'), $syntax->inventoryClient()));
                return;

            //Асинхронный парсинг синтаксических вставок
            //чтобы при рендере страницы быстрее отдавать результат из кэша, а обновлять данные в фоне
            case 'parse':
                $data = $INPUT->str('data');
                if ($data == '') {
                    http_response_code(400);
                    echo 'No data requested';
                    return;
                }
				$parsed=syntax_plugin_inventory::parseData($data);
				if (is_string($parsed)) {
                    http_response_code(200);
                    echo $parsed;
					return;
				}
				$inventory=new inventoryInterface(
					$this->getConf('inventory_url'),
					$this->getConf('inventory_user'),
					$this->getConf('inventory_password'),
					$this->getConf('inventory_cache')
				);

				echo $inventory->fetchInventory($parsed[0],$parsed[1],false);
				return;

            //подгрузка данных инвентори для тултипа
            case 'ttip':
                $data = urldecode($INPUT->str('data'));
                if ($data == '') {
                    http_response_code(400);
                    echo 'No data requested';
                    return;
                }
                $inventory=new inventoryInterface(
                    $this->getConf('inventory_url'),
                    $this->getConf('inventory_user'),
                    $this->getConf('inventory_password'),
                    $this->getConf('inventory_cache')
                );

                echo $inventory->fetchTtip($data);
                return;

            //загрузка секции страницы
            case 'page':
                $page = $INPUT->str('page');

                if (!page_exists($page)) {
                    http_response_code(404);
                    echo "Page not found";
                    return;
                }
                $section = $INPUT->str('section');
                $instructions = p_get_instructions("{{page>$page#$section}}");
                $html = p_render('xhtml', $instructions, $info);

                header('Content-Type: text/html');
                echo $html;
                return;

            //загрузка секции страницы
            case 'render':
                $code = file_get_contents('php://input');

                if (empty($code)) {
                    http_response_code(400);
                    echo "Error: No code provided";
                    return;
                }

                $instructions = p_get_instructions($code);
                $html = p_render('xhtml', $instructions, $info);

                header('Content-Type: text/html');
                echo $html;
                return;

            default:
                http_response_code(404);
                echo 'Unknown action: '.$action;
        }
    }

    /**
     * В случае редактирования страницы отправляет в инвентори API запрос на инвалидацию кэша
     * этой страницы и всех рендеров которые ее включают
     * @param Doku_Event $event
     * @param $param
     * @return void
     */
    public function sendInvalidate(Doku_Event $event, $param) {
        $page = $event->data['id']; // Имя изменённой страницы (например, "somepage")

        $inventory=new inventoryInterface(
            $this->getConf('inventory_url'),
            $this->getConf('inventory_user'),
            $this->getConf('inventory_password'),
            $this->getConf('inventory_cache')
        );

        $inventory->curlGet($inventory->api.'/wiki/invalidate-page?pageName='.$page);

    }
}
