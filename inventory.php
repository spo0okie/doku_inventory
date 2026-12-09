<?php
/**
 * DokuWiki Plugin inventory (Inventory API Lib)
 *
 * @license GPL 2 http://www.gnu.org/licenses/gpl-2.0.html
 * @author  Alexander Reviakin <reviakin@gmail.com>
 */


class inventoryInterface
{

	public $api;
	public $user;
	public $pass;
	public $cache;
	public $origin;
	public $prefix;
	private $response;
	private $page;
	private $lastUrl; //последний запрошенный URL - для текста ошибки в parsePage

	function __construct($api,$user,$pass,$cache)
	{
		$this->api=$api;
		$this->user=$user;
		$this->pass=$pass;
		$this->cache=$cache;
		//origin и префикс пути из inventory_url: у старого ARMS api вида https://host/web
		//(префикс /web), у нового - просто https://host (префикс пустой)
		$p=parse_url($api);
		$this->origin=(isset($p['scheme'])?$p['scheme'].'://':'').(isset($p['host'])?$p['host']:'').(isset($p['port'])?':'.$p['port']:'');
		$this->prefix=isset($p['path'])?rtrim($p['path'],'/'):'';
	}

    /** Запрашивает ресурс с учётными данными ARMS. Тайм-аут задаёт вызывающий код. */
    public function curlGet($url, $timeout = 0)
    {
        $ch=curl_init($url);
        curl_setopt($ch, CURLOPT_USERPWD, $this->user . ":" . $this->pass);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        $body=@curl_exec($ch);
        // При сетевой ошибке не оставляем HTTP-статус предыдущего объекта схемы.
        $this->response=curl_getinfo($ch);
        return $body;
    }
    /**
     * Загрузить страницу
     * Подменяет ссылки инвентори на саму себя внутри станицы на внешние.
     * Корневые ссылки переписываются на origin инвентори, поэтому работает
     * и со старым ARMS (пути с префиксом /web в inventory_url) и с новым (без префикса)
     * @param $url
     * @param $load_ttip
     * @return array|bool|string|string[]|null
     */
	private function fetchPage ($url,$load_ttip=true)
	{
		$this->lastUrl=$url;
		$page=$this->curlGet($url);
		$origin=$this->origin;
		$prefix=$this->prefix;
		// Check if any error occurred
		$this->page=$page;
		if ($page!==false && isset($this->response['http_code'])&&($this->response['http_code']==200)) {
			//(?!\/) - не трогаем протокол-относительные ссылки вида //host
			$page=preg_replace('/(href|src)="\/(?!\/)/','$1="'.$origin.'/',$page);
			if ($load_ttip) {
				//тултипы заворачиваем в собственный AJAX-прокси;
				//data оставляем относительным к inventory_url (у старого ARMS срезаем префикс /web),
				//т.к. fetchTtip добавляет его к api
				$page=preg_replace_callback('/qtip_ajxhrf="(\/(?!\/)[^"]*)"/',function($matches) use ($prefix) {
					$ttipUrl=$matches[1];
					if ($prefix!=='' && strpos($ttipUrl,$prefix)===0) {
						$ttipUrl=substr($ttipUrl,strlen($prefix));
					}
						return 'qtip_ajxhrf="'.DOKU_BASE.'lib/exe/ajax.php?call=inventory&action=ttip&data='.urlencode($ttipUrl).'"';
				},$page);
			} else {
				//без прокси тултипы грузим напрямую с хоста инвентори
				$page=preg_replace('/qtip_ajxhrf="\/(?!\/)/','qtip_ajxhrf="'.$origin.'/',$page);
			}
			return $page;
		}
		return null;
	}

    /** Загружает таблицу стилей только с фиксированного маршрута настроенной ARMS. */
    public function fetchTooltipCss()
    {
        $css = $this->curlGet(rtrim($this->api, '/') . '/wiki/tooltip-css', 5);
        // Старая установка или форма входа могут вернуть HTML даже со статусом 200.
        $type = explode(';', $this->response['content_type'] ?? '')[0];
        return is_string($css) && $css !== '' && $this->response['http_code'] === 200
            && strtolower(trim($type)) === 'text/css' ? $css : null;
    }

	public function fetchTtip($ttipUrl) {
	    return $this->fetchPage($this->api.$ttipUrl);
    }


	public function parsePage ($page,$name_replacement=null,$not_found_text=null)
	{
		if (is_null($page)) return is_null($not_found_text)?
			//в тултипе показываем URL который вернул ошибку
			'<span qtip_ttip="'.htmlspecialchars($this->lastUrl,ENT_QUOTES).'">ОШИБКА: объект не найден в инвентаризации: '.$this->response['http_code'].'</span>':
			$not_found_text; //.$this->response['response_code'].$this->page;
		if (!empty($name_replacement)) {
			$page=preg_replace('/<span class=[\'"]item-name[\'"]>(?:(?!<\/span>).)*<\/span>/',$name_replacement,$page,1);
		}
		return $page;
	}

	public function cacheFile($data)
	{
		//error_log($this->cache.'/'.str_replace('/','_',$data));
		return $this->cache.'/'.str_replace('/','_',$data);
	}

	public function cacheOrFetch($url,$data)
	{
		$cache=$this->cacheFile($data);
		error_log($cache);
		if (file_exists($cache)) return file_get_contents($cache);
		error_log("missing($cache)");
		return $this->fetchAndCache($url,$data);
	}

	public function fetchAndCache($url,$data)
	{
		$page=$this->fetchPage($url);
		if (!is_null($page)) {
			file_put_contents($this->cacheFile($data),$page);
		}
		return $page;
	}

	/**
	 * Получить и распарсить данные из URL
	 * @param $url - url
	 * @param $data - код wiki которому соответствует URL (comp:5)
	 * @param $name - имя домены
	 * @param $empty - текст для отсутствия страницы
	 * @param $cache - можно взять из кэша
	 * @return mixed|string|string[]|null
	 */
	public function fetchAndParse($url,$data,$name=null,$empty=null,$cache=true)
	{
		if (is_array($data)) $data=implode('.',$data);
		$page=$cache?$this->cacheOrFetch($url,$data):$this->fetchAndCache($url,$data);
		return $this->parsePage($page,$name,$empty);
	}

	/**
	 * Сюда передаем распарсенные данные из синтаксиса
	 * отвечаем уже отрендеренными HTML данными
	 * @param $data
	 * @param string|null $name замена имени в элементе
	 * @param bool $cache
	 * @return false|string|string[]
	 */
	public function fetchInventory($data,$name=null,$cache=true) {
		$controller=$data[0];
		$id=$data[1];
		$method=isset($data[2])?($data[2]):'item';
		$api=$this->api;
		switch ($controller) {
			case 'comp':
			case 'comps':
			case 'os':
				if (is_numeric($id)) {
					return $this->fetchAndParse($api.'/comps/item?id='.$id,$data,$name,null,$cache);
				} else {
					return $this->fetchAndParse($api.'/comps/item-by-name?name='.$id,$data,$name,null,$cache);
				}

			case 'ip':
			case 'ips':
				return $this->fetchAndParse($api.'/net-ips/item-by-name?name='.urlencode($id),$data,$name,$id,$cache);

			case 'net':
			case 'network':
				return $this->fetchAndParse($api.'/networks/item-by-name?name='.urlencode($id),$data,$name,$id,$cache);

			case 'org-phone':
			case 'org-phones':
				if (is_numeric($id)) {
					return $this->fetchAndParse($api.'/'.$controller.'/item?id='.$id,$data,$name,null,$cache);
				} return 'Поддерживается ссылка только через ID';

			case 'segment':
			case 'segments':
				switch ($method) {
					case 'list':
						return $this->fetchAndParse($api.'/segments/list',$data,null,null,$cache);
					default: return 'ОШИБКА: Неправильный синтаксис ссылки на сегменты '.$method;
				}

			case 'service':
			case 'services':
				switch ($method) {
                    case 'support':
                        return $this->fetchAndParse($api.'/services/card-support?id='.$id,$data,null,null,$cache);
                    case 'maintenance-req':
                    case 'maintenance-reqs':
                        return $this->fetchAndParse($api.'/services/card-maintenance-reqs?id='.$id,$data,null,null,$cache);
					case 'item':
						if (empty($id)) return '<a href="'.$api.'/services/">Укажите номер сервиса в инвентаризации</a>' ;
						return $this->fetchAndParse($api.'/services/'.$method.'?id='.$id,$data,$name,null,$cache);
					default: return 'ОШИБКА: Неизвестный элемент сервиса';
				}

			case 'user':
			case 'users':
				if (is_numeric($id)) {
					return $this->fetchAndParse($api.'/users/item?id='.$id,$data,$name,null,$cache);
				} elseif (strpos($id,' ')===false) {
					return $this->fetchAndParse($api.'/users/item-by-login?login='.$id,$data,$name,null,$cache);
				} else {
					return $this->fetchAndParse($api.'/users/item-by-name?name='.urlencode($id),$data,$name,null,$cache);
				}

			case 'tech_model':
			case 'tech_models':
				if (is_numeric($id)) {
					return $this->fetchAndParse($api.'/tech-models/item?id='.$id.'&long=1',$data,$name,null,$cache);
				} else {
					$tokens=explode('/',$id);
					if (count($tokens)!=2) return 'ОШИБКА: не удалось определить производителя/модель';
					return $this->fetchAndParse($api.'/tech-models/item-by-name?name='.urlencode($tokens[1]).'&manufacturer='.urlencode($tokens[0]).'&long=1',$data,$name,null,$cache);
				}

            case 'tech':
            case 'techs':
                // Только строка из цифр означает ID. Остальное ARMS ищет по инвентарному номеру, затем по hostname.
                if (ctype_digit((string)$id)) {
                    return $this->fetchAndParse($api.'/techs/item?id='.$id,$data,$name,null,$cache);
                } else {
                    return $this->fetchAndParse($api.'/techs/item-by-name?name='.urlencode($id),$data,$name,null,$cache);
                }

            case 'maintenance_reqs':
            case 'maintenance_req':
                if (empty($id)) {
                    return $this->fetchAndParse($api.'/maintenance-reqs/list',$data,$name,null,$cache);
                } else if (is_numeric($id)) {
                    return $this->fetchAndParse($api.'/maintenance-reqs/item?id='.$id,$data,$name,null,$cache);
                } else {
                    return $this->fetchAndParse($api.'/maintenance-reqs/item-by-name?name='.urlencode($id),$data,$name,null,$cache);
                }

            default:
				return 'ОШИБКА: неизвестный тип объекта';
		}
	}
}
