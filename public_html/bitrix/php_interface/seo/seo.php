<?php
/**
 * SEO-модуль сайта vash-advokat-moskva.ru.
 *
 * 1. OnPageStart        — 301-редиректы дублей и 410 для демо-страниц шаблона.
 * 2. OnEpilog           — метатеги: title, description, robots (ручные + автоматические с гео).
 * 3. OnEndBufferContent — canonical, Open Graph, Twitter, JSON-LD микроразметка,
 *                         H1 на главной, lazy-загрузка картинок.
 *
 * Любая ошибка внутри модуля перехватывается и не ломает сайт.
 */

if (!defined('B_PROLOG_INCLUDED') && !defined('VA_SEO_TEST')) {
	return;
}

class VaSeo
{
	/** @var array */
	protected static $cfg = null;
	/** @var array данные текущей страницы, собранные в OnEpilog */
	protected static $page = array();

	public static function cfg()
	{
		if (self::$cfg === null) {
			$file = __DIR__ . '/config.php';
			$data = is_file($file) ? include $file : array();
			self::$cfg = is_array($data) ? $data : array();
		}
		return self::$cfg;
	}

	/* ---------------------------------------------------------------- utils */

	/** Текущий путь без query, с нормализацией index.php */
	public static function path()
	{
		$uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
		$path = parse_url($uri, PHP_URL_PATH);
		if (!is_string($path) || $path === '') {
			$path = '/';
		}
		$path = rawurldecode($path);
		$path = preg_replace('~/index\.php$~', '/', $path);
		$path = preg_replace('~/{2,}~', '/', $path);
		return $path;
	}

	public static function isFrontend()
	{
		if (defined('ADMIN_SECTION') && ADMIN_SECTION === true) {
			return false;
		}
		if (PHP_SAPI === 'cli' && !defined('VA_SEO_TEST')) {
			return false;
		}
		$path = self::path();
		if (strpos($path, '/bitrix/') === 0 || strpos($path, '/local/') === 0 || strpos($path, '/upload/') === 0) {
			return false;
		}
		$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
		if ($method !== 'GET' && $method !== 'HEAD') {
			return false;
		}
		// Фоновые запросы композита (bxrand) НЕ исключаем: именно они сохраняют страницу в кэш.
		if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || !empty($_REQUEST['bxajaxid']) || !empty($_REQUEST['ajax']) || !empty($_REQUEST['AJAX_CALL'])) {
			return false;
		}
		return true;
	}

	protected static function startsWithAny($path, $list)
	{
		foreach ((array)$list as $prefix) {
			if ($prefix !== '' && strpos($path, $prefix) === 0) {
				return $prefix;
			}
		}
		return false;
	}

	public static function isGone($path)
	{
		$cfg = self::cfg();
		return self::startsWithAny($path, isset($cfg['gone']) ? $cfg['gone'] : array()) !== false;
	}

	public static function isNoindex($path)
	{
		$cfg = self::cfg();
		if (self::startsWithAny($path, isset($cfg['noindex']) ? $cfg['noindex'] : array()) !== false) {
			return true;
		}
		// Служебные GET-параметры: фильтры, сортировки, печать, поиск.
		$q = isset($_SERVER['QUERY_STRING']) ? $_SERVER['QUERY_STRING'] : '';
		if ($q !== '' && preg_match('~(^|&)(sort|order|by|filter|set_filter|arrFilter|print|q|search|view_mode|display|logout|login|register|backurl|back_url|clear_cache)~i', $q)) {
			return true;
		}
		return false;
	}

	public static function e($s)
	{
		return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	protected static function len($s)
	{
		return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
	}

	protected static function cut($s, $max)
	{
		$s = trim(preg_replace('~\s+~u', ' ', strip_tags(html_entity_decode((string)$s, ENT_QUOTES, 'UTF-8'))));
		if (self::len($s) <= $max) {
			return $s;
		}
		$s = mb_substr($s, 0, $max - 1, 'UTF-8');
		$sp = mb_strrpos($s, ' ', 0, 'UTF-8');
		if ($sp !== false && $sp > $max * 0.6) {
			$s = mb_substr($s, 0, $sp, 'UTF-8');
		}
		return rtrim($s, " ,.;:—-") . '…';
	}

	public static function absUrl($url)
	{
		$cfg = self::cfg();
		$url = (string)$url;
		if ($url === '') {
			return '';
		}
		if (preg_match('~^https?://~i', $url)) {
			return $url;
		}
		if (strpos($url, '//') === 0) {
			return 'https:' . $url;
		}
		return rtrim($cfg['site']['url'], '/') . '/' . ltrim($url, '/');
	}

	/* --------------------------------------------------------- OnPageStart */

	public static function onPageStart()
	{
		try {
			if (!self::isFrontend()) {
				return;
			}
			$cfg = self::cfg();
			$path = self::path();

			// 301: дубли разделов
			if (!empty($cfg['redirects'])) {
				foreach ($cfg['redirects'] as $from => $to) {
					if (strpos($path, $from) === 0) {
						$target = $to . substr($path, strlen($from));
						self::redirect301($target);
					}
				}
			}

			// 301: /page/index.php -> /page/
			$rawPath = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
			if (is_string($rawPath) && preg_match('~/index\.php$~', $rawPath) && empty($_SERVER['QUERY_STRING'])) {
				self::redirect301(preg_replace('~index\.php$~', '', $rawPath));
			}

			// 410: демо-страницы шаблона
			if (self::isGone($path)) {
				self::gone();
			}

			// Скорость: все скрипты в конец страницы, чтобы не задерживать показ
			if (class_exists('\\Bitrix\\Main\\Page\\Asset')) {
				$asset = \Bitrix\Main\Page\Asset::getInstance();
				if (method_exists($asset, 'setJsToBody')) {
					$asset->setJsToBody(true);
				}
			}
		} catch (\Throwable $e) {
			// не мешаем работе сайта
		}
	}

	protected static function redirect301($target)
	{
		$q = isset($_SERVER['QUERY_STRING']) ? $_SERVER['QUERY_STRING'] : '';
		if ($q !== '') {
			$target .= '?' . $q;
		}
		while (ob_get_level() > 0) {
			@ob_end_clean();
		}
		header('HTTP/1.1 301 Moved Permanently', true, 301);
		header('Location: ' . self::absUrl($target));
		exit;
	}

	protected static function gone()
	{
		$cfg = self::cfg();
		while (ob_get_level() > 0) {
			@ob_end_clean();
		}
		header('HTTP/1.1 410 Gone', true, 410);
		header('Content-Type: text/html; charset=UTF-8');
		header('X-Robots-Tag: noindex');
		$name = self::e($cfg['site']['name']);
		$phone = self::e($cfg['org']['phone_text']);
		echo '<!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8"><meta name="robots" content="noindex">'
			. '<meta name="viewport" content="width=device-width, initial-scale=1">'
			. '<title>Страница удалена — ' . $name . '</title>'
			. '<style>body{font-family:Arial,sans-serif;max-width:640px;margin:60px auto;padding:0 20px;color:#222;line-height:1.5}a{color:#0b5ed7}</style>'
			. '</head><body><h1>Страница удалена</h1>'
			. '<p>Этой страницы больше нет на сайте адвокатского кабинета «' . $name . '».</p>'
			. '<p><a href="/">На главную</a> · <a href="/services/">Услуги адвоката</a> · <a href="/contacts/">Контакты</a></p>'
			. '<p>Телефон: <a href="tel:+74958016231">' . $phone . '</a></p>'
			. '</body></html>';
		exit;
	}

	/* ------------------------------------------------------------ OnEpilog */

	public static function onEpilog()
	{
		try {
			if (!self::isFrontend()) {
				return;
			}
			global $APPLICATION;
			if (!is_object($APPLICATION)) {
				return;
			}
			if (defined('ERROR_404') && ERROR_404 === 'Y') {
				$APPLICATION->SetPageProperty('robots', 'noindex, follow');
				self::$page = array('is404' => true);
				return;
			}

			$cfg = self::cfg();
			$path = self::path();
			$manual = isset($cfg['pages'][$path]) ? $cfg['pages'][$path] : array();

			$h1 = trim(strip_tags((string)$APPLICATION->GetTitle(false)));
			$title = trim((string)$APPLICATION->GetPageProperty('title'));
			if ($title === '') {
				$title = trim(strip_tags((string)$APPLICATION->GetTitle('title')));
			}
			$desc = trim((string)$APPLICATION->GetPageProperty('description'));

			// --- title
			if (!empty($manual['title'])) {
				$title = $manual['title'];
			} else {
				$title = self::autoTitle($title, $h1, $path);
			}

			// --- description
			if (!empty($manual['description'])) {
				$desc = $manual['description'];
			} else {
				$desc = self::autoDescription($desc, $h1, $title, $path);
			}

			$title = self::cut($title, 90);
			$desc = self::cut($desc, 200);

			$APPLICATION->SetPageProperty('title', $title);
			$APPLICATION->SetPageProperty('description', $desc);

			// --- robots
			$noindex = self::isNoindex($path);
			if ($noindex) {
				$APPLICATION->SetPageProperty('robots', 'noindex, follow');
			} else {
				$APPLICATION->SetPageProperty('robots', 'index, follow, max-image-preview:large, max-snippet:-1');
			}

			self::$page = array(
				'path'    => $path,
				'title'   => $title,
				'desc'    => $desc,
				'h1'      => $h1 !== '' ? $h1 : $title,
				'h1_home' => isset($manual['h1']) ? $manual['h1'] : '',
				'noindex' => $noindex,
			);
		} catch (\Throwable $e) {
		}
	}

	protected static function isDefaultText($s)
	{
		$s = trim($s);
		return $s === '' || preg_match('~^(корпоративный сайт|главная|услуги|новости|статьи|каталог|documents|licenses|reviews)$~ui', $s);
	}

	/** «Для работников» → «Трудовое право для работников» (добавляем тему родительского раздела) */
	protected static function withParentTopic($text, $path)
	{
		$cfg = self::cfg();
		if (!preg_match('~^(для|по|в)\s~ui', $text) || strpos($path, '/services/') !== 0) {
			return $text;
		}
		$parent = preg_replace('~[^/]+/$~', '', $path);
		if (empty($cfg['names'][$parent]) || $parent === '/services/') {
			return $text;
		}
		$first = mb_strtolower(mb_substr($text, 0, 1, 'UTF-8'), 'UTF-8');
		return $cfg['names'][$parent] . ' ' . $first . mb_substr($text, 1, null, 'UTF-8');
	}

	protected static function autoTitle($title, $h1, $path)
	{
		$cfg = self::cfg();
		$base = $title;
		if (self::isDefaultText($base) || self::len($base) < 15) {
			$base = $h1 !== '' ? $h1 : $base;
		}
		if ($base === '') {
			$base = $cfg['site']['name'];
		}
		$base = self::withParentTopic($base, $path);
		$hasGeo = preg_match('~москв|подмосков|московск~ui', $base);
		$isService = strpos($path, '/services/') === 0;
		$isArticle = strpos($path, '/news/') === 0 || strpos($path, '/articles/') === 0 || strpos($path, '/landings/') === 0;

		if (!$hasGeo && $isService) {
			$base .= ' — адвокат в Москве и МО';
		} elseif (!$hasGeo && !$isArticle && $path !== '/') {
			$base .= ' — адвокат в Москве';
		}
		if (mb_stripos($base, 'ваш адвокат', 0, 'UTF-8') === false && self::len($base) < 60) {
			$base .= $cfg['site']['title_suffix'];
		}
		return $base;
	}

	protected static function autoDescription($desc, $h1, $title, $path)
	{
		$cfg = self::cfg();
		$phone = $cfg['org']['phone_text'];
		if (self::isDefaultText($desc) || self::len($desc) < 50) {
			$subject = self::withParentTopic($h1 !== '' ? $h1 : $title, $path);
			if (strpos($path, '/services/') === 0) {
				$desc = $subject . ': консультация и помощь адвоката в Москве и Московской области. Адвокатский кабинет Журавлёва А. Д. Тел. ' . $phone . '.';
			} elseif (strpos($path, '/news/') === 0 || strpos($path, '/landings/') === 0) {
				$desc = $subject . ' — разбор от адвоката Журавлёва А. Д. Практика, разъяснения закона и советы. Консультация в Москве: ' . $phone . '.';
			} elseif (strpos($path, '/company/staff/') === 0) {
				$desc = $subject . ' — специалист адвокатского кабинета «Ваш адвокат» в Москве. Консультации и ведение дел: ' . $phone . '.';
			} else {
				$desc = $subject . ' — адвокатский кабинет «Ваш адвокат» в Москве. Юридическая помощь и консультации: ' . $phone . '.';
			}
			return $desc;
		}
		if (!preg_match('~москв|подмосков|московск~ui', $desc) && self::len($desc) < 150) {
			$desc = rtrim($desc, ' .') . '. Адвокат в Москве и МО.';
		}
		return $desc;
	}

	/* --------------------------------------------------- OnEndBufferContent */

	public static function onEndBufferContent(&$content)
	{
		try {
			if (!self::isFrontend() || !is_string($content) || stripos($content, '</head>') === false) {
				return;
			}
			if (empty(self::$page) || !empty(self::$page['is404'])) {
				return;
			}
			$cfg = self::cfg();
			$p = self::$page;
			$path = $p['path'];
			$canonical = self::absUrl($path);

			// --- head: canonical, OG, Twitter, JSON-LD
			$image = self::findImage($content);
			$content = preg_replace('~<link[^>]+rel=["\']canonical["\'][^>]*>\s*~i', '', $content);
			$content = preg_replace('~<meta[^>]+property=["\']og:(title|description|url|type|site_name|locale|image)["\'][^>]*>\s*~i', '', $content);

			$head = "\n" . '<link rel="canonical" href="' . self::e($canonical) . '">' . "\n";
			$head .= '<meta property="og:type" content="' . (self::isArticlePage($path) ? 'article' : 'website') . '">' . "\n";
			$head .= '<meta property="og:site_name" content="' . self::e($cfg['site']['name']) . '">' . "\n";
			$head .= '<meta property="og:locale" content="ru_RU">' . "\n";
			$head .= '<meta property="og:title" content="' . self::e($p['title']) . '">' . "\n";
			$head .= '<meta property="og:description" content="' . self::e($p['desc']) . '">' . "\n";
			$head .= '<meta property="og:url" content="' . self::e($canonical) . '">' . "\n";
			if ($image !== '') {
				$head .= '<meta property="og:image" content="' . self::e($image) . '">' . "\n";
			}
			$head .= '<meta name="twitter:card" content="summary_large_image">' . "\n";
			$head .= '<meta name="twitter:title" content="' . self::e($p['title']) . '">' . "\n";
			$head .= '<meta name="twitter:description" content="' . self::e($p['desc']) . '">' . "\n";
			$head .= '<link rel="preconnect" href="https://mc.yandex.ru" crossorigin>' . "\n";
			$head .= '<link rel="dns-prefetch" href="https://mc.yandex.ru">' . "\n";
			$head .= '<meta name="geo.region" content="RU-MOW">' . "\n";
			$head .= '<meta name="geo.placename" content="Москва">' . "\n";

			if (empty($p['noindex'])) {
				foreach (self::schemas($path, $p, $content, $image) as $schema) {
					$json = json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
					if ($json) {
						$head .= '<script type="application/ld+json">' . str_replace('</', '<\/', $json) . '</script>' . "\n";
					}
				}
			}
			$pos = stripos($content, '</head>');
			if ($pos !== false) {
				$content = substr_replace($content, $head, $pos, 0);
			}

			// --- H1 на главной, если шаблон его не выводит
			if ($path === '/' && !preg_match('~<h1[\s>]~i', $content) && !empty($p['h1_home'])) {
				$h1 = '<h1 style="position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);border:0">' . self::e($p['h1_home']) . '</h1>';
				if (preg_match('~<body[^>]*>~i', $content, $bm, PREG_OFFSET_CAPTURE)) {
					$content = substr_replace($content, $h1, $bm[0][1] + strlen($bm[0][0]), 0);
				}
			}

			// --- правки интерфейса (соцсети в шапке, cookie-плашка)
			$pos = strripos($content, '</body>');
			if ($pos !== false) {
				$content = substr_replace($content, self::frontFixes() . self::newYear(), $pos, 0);
			}

			// --- lazy-загрузка картинок (первые 3 — без lazy, чтобы не тормозить первый экран)
			$n = 0;
			$content = preg_replace_callback('~<img\b[^>]*>~i', function ($m) use (&$n) {
				$tag = $m[0];
				$n++;
				if (stripos($tag, ' decoding=') === false) {
					$tag = preg_replace('~^<img~i', '<img decoding="async"', $tag);
				}
				if ($n > 3 && stripos($tag, ' loading=') === false) {
					$tag = preg_replace('~^<img~i', '<img loading="lazy"', $tag);
				}
				return $tag;
			}, $content);
			// iframe (карты, видео) — тоже лениво
			$content = preg_replace('~<iframe\b(?![^>]*\bloading=)~i', '<iframe loading="lazy"', $content);
		} catch (\Throwable $e) {
		}
	}

	/**
	 * Небольшие правки интерфейса на JS:
	 *  - все соцсети в шапке в один ряд (Дзен больше не прячется в «...»);
	 *  - всплывающая плашка cookie показывается повторно не чаще раза в 30 дней.
	 */
	protected static function frontFixes()
	{
		return <<<'JS'
<script data-skip-moving="true">
(function () {
	var REPEAT = 2592000; // 30 дней, в секундах
	var queued = false;
	function fix() {
		queued = false;
		var socials = document.querySelectorAll('.social');
		for (var i = 0; i < socials.length; i++) {
			var s = socials[i], items = null, more = null, dots = null;
			for (var j = 0; j < s.children.length; j++) {
				var c = s.children[j];
				if (c.classList.contains('social__items')) items = c;
				else if (c.classList.contains('social__more')) more = c;
				else if (c.classList.contains('social__more-dots')) dots = c;
			}
			if (!items || !more || !more.children.length) continue;
			var sample = items.querySelector('a.social__link');
			while (more.firstElementChild) {
				var li = more.firstElementChild, a = li.querySelector('a.social__link');
				if (a && sample) a.className = sample.className;
				items.appendChild(li);
			}
			more.style.display = 'none';
			if (dots) dots.style.display = 'none';
		}
		var pops = document.querySelectorAll('[data-ls^="mw_"][data-ls_timeout]');
		for (var k = 0; k < pops.length; k++) {
			if (pops[k].getAttribute('data-ls_timeout') !== String(REPEAT)) {
				pops[k].setAttribute('data-ls_timeout', REPEAT);
				if (window.jQuery) window.jQuery(pops[k]).data('ls_timeout', REPEAT);
			}
		}
	}
	function queue() {
		if (!queued) { queued = true; (window.requestAnimationFrame || setTimeout)(fix); }
	}
	fix();
	document.addEventListener('DOMContentLoaded', fix);
	if (window.MutationObserver) {
		new MutationObserver(queue).observe(document.documentElement, { childList: true, subtree: true });
	}
})();
</script>
JS;
	}

	/** Новогоднее оформление: шапка Деда Мороза на логотипе и снег. С 1 декабря по 7 января (8 января выключается). */
	protected static function isNewYearSeason()
	{
		$m = (int)date('n');
		$d = (int)date('j');
		return $m === 12 || ($m === 1 && $d < 8);
	}

	protected static function newYear()
	{
		if (!self::isNewYearSeason()) {
			return '';
		}
		$js = <<<'JS'
<script data-skip-moving="true">
(function () {
	var now = new Date(), m = now.getMonth() + 1, d = now.getDate();
	if (!(m === 12 || (m === 1 && d < 8))) return;
	var HAT = 'data:image/svg+xml;base64,__HAT__';
	var st = document.createElement('style');
	st.textContent = '.va-hat{position:absolute;pointer-events:none;z-index:5;background:url("' + HAT + '") no-repeat center/contain;transform:rotate(12deg);transform-origin:47% 80%;will-change:transform}'
		+ '.logo a:hover .va-hat{animation:vaHat .9s ease-in-out}'
		+ '@keyframes vaHat{0%{transform:rotate(12deg)}25%{transform:translateY(-3px) rotate(2deg)}50%{transform:translateY(-1px) rotate(20deg)}75%{transform:rotate(8deg)}100%{transform:rotate(12deg)}}'
		+ '@media (prefers-reduced-motion:reduce){.logo a:hover .va-hat{animation:none}}'
		+ '#va-snow{position:fixed;left:0;top:0;width:100vw;height:100vh;pointer-events:none;z-index:2500}';
	(document.head || document.documentElement).appendChild(st);

	// Шапка Деда Мороза на логотипе
	var queued = false;
	function hats() {
		queued = false;
		var imgs = document.querySelectorAll('.logo a img');
		for (var i = 0; i < imgs.length; i++) {
			var img = imgs[i], a = img.closest('a');
			if (!a) continue;
			var h = null;
			for (var j = 0; j < a.children.length; j++) if (a.children[j].classList.contains('va-hat')) h = a.children[j];
			if (!h) {
				h = document.createElement('span');
				h.className = 'va-hat';
				h.setAttribute('aria-hidden', 'true');
				if (getComputedStyle(a).position === 'static') a.style.position = 'relative';
				a.appendChild(h);
				if (!img.complete) img.addEventListener('load', queue);
			}
			var w = img.offsetWidth, ht = img.offsetHeight;
			if (!w || !ht) { h.style.display = 'none'; continue; }
			// Вершина буквы «А» в логотипе: 71% ширины, 2% высоты картинки; шапку надеваем глубже (17%).
			// Центр белого отворота шапки (47% / 80% её размеров) ставим чуть ниже вершины.
			var apexX = w * 0.71, apexY = ht * 0.17;
			var hw = w * 0.27;
			var room = img.getBoundingClientRect().top + apexY - 1; // место над вершиной до края экрана
			if (room > 0 && hw * 56 / 64 * 0.8 > room) hw = Math.max(w * 0.18, room / 0.8 * 64 / 56);
			var hh = hw * 56 / 64;
			h.style.display = '';
			h.style.width = Math.round(hw) + 'px';
			h.style.height = Math.round(hh) + 'px';
			h.style.left = Math.round(img.offsetLeft + apexX - hw * 0.47) + 'px';
			h.style.top = Math.round(img.offsetTop + apexY - hh * 0.8) + 'px';
		}
	}
	function queue() { if (!queued) { queued = true; (window.requestAnimationFrame || setTimeout)(hats); } }
	hats();
	document.addEventListener('DOMContentLoaded', queue);
	window.addEventListener('load', queue);
	window.addEventListener('resize', queue);
	window.addEventListener('scroll', queue, { passive: true });
	if (window.MutationObserver) new MutationObserver(queue).observe(document.documentElement, { childList: true, subtree: true });

	// Снег
	function snow() {
		if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
		if (document.getElementById('va-snow')) return;
		var c = document.createElement('canvas');
		c.id = 'va-snow';
		c.setAttribute('aria-hidden', 'true');
		document.body.appendChild(c);
		var ctx = c.getContext('2d');
		if (!ctx) return;
		var W, H, dpr = Math.min(window.devicePixelRatio || 1, 2);
		function size() {
			W = window.innerWidth; H = window.innerHeight;
			c.width = W * dpr; c.height = H * dpr;
			ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
		}
		size();
		window.addEventListener('resize', size);
		var n = W < 768 ? 35 : 70, f = [];
		for (var i = 0; i < n; i++) {
			f.push({ x: Math.random() * W, y: Math.random() * H, r: 1 + Math.random() * 2.2,
				s: 0.35 + Math.random() * 0.9, w: Math.random() * 6.283, o: 0.35 + Math.random() * 0.5 });
		}
		var last = 0;
		function tick(t) {
			requestAnimationFrame(tick);
			if (document.hidden) { last = t; return; }
			var dt = last ? Math.min((t - last) / 16.7, 3) : 1;
			last = t;
			ctx.clearRect(0, 0, W, H);
			for (var i = 0; i < f.length; i++) {
				var p = f[i];
				p.y += p.s * dt;
				p.w += 0.012 * dt;
				p.x += Math.sin(p.w) * 0.4 * dt;
				if (p.y > H + 5) { p.y = -5; p.x = Math.random() * W; }
				if (p.x > W + 5) p.x = -5;
				if (p.x < -5) p.x = W + 5;
				ctx.beginPath();
				ctx.fillStyle = 'rgba(255,255,255,' + p.o + ')';
				ctx.arc(p.x, p.y, p.r, 0, 6.283);
				ctx.fill();
			}
		}
		requestAnimationFrame(tick);
	}
	function startSnow() { setTimeout(snow, 800); }
	if (document.readyState === 'complete') startSnow(); else window.addEventListener('load', startSnow);
})();
</script>
JS;
		return str_replace('__HAT__', 'PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCA2NCA1NiI+CjxkZWZzPjxsaW5lYXJHcmFkaWVudCBpZD0iciIgeDE9IjAiIHkxPSIwIiB4Mj0iMSIgeTI9IjEiPjxzdG9wIG9mZnNldD0iMCIgc3RvcC1jb2xvcj0iI2UwMjgzZiIvPjxzdG9wIG9mZnNldD0iMSIgc3RvcC1jb2xvcj0iI2EzMTAxZiIvPjwvbGluZWFyR3JhZGllbnQ+CjxyYWRpYWxHcmFkaWVudCBpZD0idyIgY3g9Ii40IiBjeT0iLjM1IiByPSIuNyI+PHN0b3Agb2Zmc2V0PSIwIiBzdG9wLWNvbG9yPSIjZmZmIi8+PHN0b3Agb2Zmc2V0PSIxIiBzdG9wLWNvbG9yPSIjZGZlNmVlIi8+PC9yYWRpYWxHcmFkaWVudD48L2RlZnM+CjxwYXRoIGQ9Ik05IDQyIEMgMTEgMjQsIDI0IDksIDQzIDYgQyA1MCA1LCA1NiA4LCA1NiAxNCBDIDU1IDIwLCA1MSAyNywgNTEgNDIgWiIgZmlsbD0idXJsKCNyKSIvPgo8cGF0aCBkPSJNNDMgNiBDIDUwIDUsIDU2IDgsIDU2IDE0IEMgNTQgMTIsIDUwIDExLCA0NiAxMiBaIiBmaWxsPSIjOGMwZDFhIiBvcGFjaXR5PSIuMzUiLz4KPHJlY3QgeD0iMyIgeT0iMzgiIHdpZHRoPSI1NCIgaGVpZ2h0PSIxNCIgcng9IjciIGZpbGw9InVybCgjdykiLz4KPGNpcmNsZSBjeD0iNTYiIGN5PSIxNCIgcj0iNi41IiBmaWxsPSJ1cmwoI3cpIi8+Cjwvc3ZnPgo=', $js);
	}

	protected static function isArticlePage($path)
	{
		return (bool)preg_match('~^/(news|articles|landings)/[^/]+/$~', $path);
	}

	protected static function findImage($content)
	{
		$cfg = self::cfg();
		if (preg_match('~<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)~i', $content, $m)) {
			return self::absUrl($m[1]);
		}
		if (preg_match('~<div[^>]+class="[^"]*(?:detail|content)[^"]*"[^>]*>.*?<img[^>]+(?:data-src|src)=["\']([^"\']+\.(?:jpe?g|png|webp))~is', $content, $m)) {
			return self::absUrl($m[1]);
		}
		return self::absUrl($cfg['site']['default_image']);
	}

	/* ------------------------------------------------------------- Schemas */

	protected static function orgId()
	{
		$cfg = self::cfg();
		return rtrim($cfg['site']['url'], '/') . '/#organization';
	}

	protected static function attorneyId()
	{
		$cfg = self::cfg();
		return rtrim($cfg['site']['url'], '/') . '/#attorney';
	}

	protected static function address($street, $city)
	{
		$cfg = self::cfg();
		$a = array(
			'@type' => 'PostalAddress',
			'streetAddress' => $street,
			'addressLocality' => $city,
			'addressRegion' => $cfg['org']['region'],
			'addressCountry' => $cfg['org']['country'],
		);
		if (!empty($cfg['org']['postal_code'])) {
			$a['postalCode'] = $cfg['org']['postal_code'];
		}
		return $a;
	}

	protected static function areaServed()
	{
		$cfg = self::cfg();
		$out = array();
		foreach ($cfg['org']['area_served'] as $name) {
			$out[] = array('@type' => mb_stripos($name, 'област', 0, 'UTF-8') !== false ? 'State' : 'City', 'name' => $name);
		}
		return $out;
	}

	protected static function organization()
	{
		$cfg = self::cfg();
		$o = $cfg['org'];
		$a = $cfg['attorney'];
		$site = rtrim($cfg['site']['url'], '/');

		$org = array(
			'@type' => array('LegalService', 'Attorney'),
			'@id' => self::orgId(),
			'name' => $o['name'],
			'alternateName' => $o['alternate'],
			'description' => $o['description'],
			'url' => $site . '/',
			'logo' => self::absUrl($o['logo']),
			'image' => self::absUrl($o['logo']),
			'telephone' => $o['phone'],
			'email' => $o['email'],
			'priceRange' => $o['price_range'],
			'address' => self::address($o['street'], $o['city']),
			'areaServed' => self::areaServed(),
			'openingHoursSpecification' => array(),
			'founder' => array('@id' => self::attorneyId()),
			'employee' => array('@id' => self::attorneyId()),
			'identifier' => array('@type' => 'PropertyValue', 'name' => 'Регистрационный номер в реестре адвокатских образований г. Москвы', 'value' => $o['reg_number']),
			'contactPoint' => array(
				'@type' => 'ContactPoint',
				'telephone' => $o['phone'],
				'contactType' => 'customer service',
				'areaServed' => 'RU',
				'availableLanguage' => array('Russian'),
			),
			'hasOfferCatalog' => array(
				'@type' => 'OfferCatalog',
				'name' => 'Услуги адвоката',
				'url' => $site . '/services/',
			),
		);
		foreach ($o['hours_spec'] as $h) {
			$org['openingHoursSpecification'][] = array(
				'@type' => 'OpeningHoursSpecification',
				'dayOfWeek' => $h['days'],
				'opens' => $h['opens'],
				'closes' => $h['closes'],
			);
		}
		if (!empty($o['lat']) && !empty($o['lng'])) {
			$org['geo'] = array('@type' => 'GeoCoordinates', 'latitude' => $o['lat'], 'longitude' => $o['lng']);
		}
		if (!empty($o['same_as'])) {
			$org['sameAs'] = array_values($o['same_as']);
		}
		if (!empty($o['branches'])) {
			$org['department'] = array();
			foreach ($o['branches'] as $i => $b) {
				$org['department'][] = array(
					'@type' => 'LegalService',
					'@id' => $site . '/#office-' . ($i + 2),
					'name' => $o['name'] . ' — дополнительный офис',
					'telephone' => $o['phone'],
					'address' => self::address($b['street'], $b['city']),
					'url' => $site . '/contacts/',
				);
			}
		}
		return $org;
	}

	protected static function attorney()
	{
		$cfg = self::cfg();
		$a = $cfg['attorney'];
		return array(
			'@type' => 'Person',
			'@id' => self::attorneyId(),
			'name' => $a['name'],
			'jobTitle' => $a['job'],
			'url' => self::absUrl($a['url']),
			'worksFor' => array('@id' => self::orgId()),
			'memberOf' => array('@type' => 'Organization', 'name' => $a['member_of']),
			'identifier' => array('@type' => 'PropertyValue', 'name' => 'Реестровый номер адвоката', 'value' => $a['reg_number']),
			'knowsLanguage' => 'ru',
			'address' => self::address($cfg['org']['street'], $cfg['org']['city']),
		);
	}

	protected static function breadcrumbs($path, $h1)
	{
		$cfg = self::cfg();
		$names = isset($cfg['names']) ? $cfg['names'] : array();
		$items = array(array('Главная', '/'));
		$parts = array_values(array_filter(explode('/', trim($path, '/')), 'strlen'));
		$acc = '/';
		$count = count($parts);
		foreach ($parts as $i => $part) {
			$acc .= $part . '/';
			$last = ($i === $count - 1);
			if ($last) {
				$items[] = array($h1, $acc);
			} elseif (isset($names[$acc])) {
				$items[] = array($names[$acc], $acc);
			}
		}
		if (count($items) < 2) {
			return null;
		}
		$list = array();
		foreach ($items as $i => $it) {
			$list[] = array('@type' => 'ListItem', 'position' => $i + 1, 'name' => $it[0], 'item' => self::absUrl($it[1]));
		}
		return array('@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list);
	}

	/** Данные элемента инфоблока по символьному коду (для дат статей, FAQ и т.п.) */
	protected static function iblockElement($iblockId, $code)
	{
		if (!class_exists('CModule') || !\CModule::IncludeModule('iblock') || !class_exists('CIBlockElement')) {
			return null;
		}
		$res = \CIBlockElement::GetList(array(), array('IBLOCK_ID' => (int)$iblockId, '=CODE' => $code, 'ACTIVE' => 'Y'), false, array('nTopCount' => 1),
			array('ID', 'NAME', 'DATE_ACTIVE_FROM', 'DATE_CREATE', 'TIMESTAMP_X', 'PREVIEW_TEXT', 'PREVIEW_PICTURE', 'DETAIL_PICTURE'));
		$row = $res ? $res->Fetch() : false;
		return $row ?: null;
	}

	protected static function isoDate($bxDate)
	{
		if (!$bxDate) {
			return null;
		}
		if (function_exists('MakeTimeStamp')) {
			$ts = MakeTimeStamp($bxDate);
		} else {
			$ts = strtotime($bxDate);
		}
		return $ts ? date('c', $ts) : null;
	}

	/** FAQ из инфоблока «Вопрос-ответ» (ID 29) */
	protected static function faqItems($limit = 30)
	{
		if (!class_exists('CModule') || !\CModule::IncludeModule('iblock') || !class_exists('CIBlockElement')) {
			return array();
		}
		$out = array();
		$res = \CIBlockElement::GetList(array('SORT' => 'ASC', 'ID' => 'ASC'), array('IBLOCK_ID' => 29, 'ACTIVE' => 'Y'), false, array('nTopCount' => $limit),
			array('ID', 'NAME', 'PREVIEW_TEXT', 'DETAIL_TEXT'));
		while ($res && ($row = $res->Fetch())) {
			$answer = trim(strip_tags(html_entity_decode($row['DETAIL_TEXT'] ?: $row['PREVIEW_TEXT'], ENT_QUOTES, 'UTF-8')));
			$question = trim(strip_tags($row['NAME']));
			if ($question !== '' && $answer !== '') {
				$out[] = array(
					'@type' => 'Question',
					'name' => $question,
					'acceptedAnswer' => array('@type' => 'Answer', 'text' => self::cut($answer, 1500)),
				);
			}
		}
		return $out;
	}

	public static function schemas($path, $p, $content, $image)
	{
		$cfg = self::cfg();
		$site = rtrim($cfg['site']['url'], '/');
		$url = self::absUrl($path);
		$out = array();

		// Организация, адвокат и сайт — на каждой странице (единый граф).
		$graph = array(self::organization(), self::attorney(), array(
			'@type' => 'WebSite',
			'@id' => $site . '/#website',
			'url' => $site . '/',
			'name' => $cfg['site']['name'],
			'inLanguage' => 'ru-RU',
			'publisher' => array('@id' => self::orgId()),
		));

		$webPage = array(
			'@type' => 'WebPage',
			'@id' => $url . '#webpage',
			'url' => $url,
			'name' => $p['title'],
			'description' => $p['desc'],
			'inLanguage' => 'ru-RU',
			'isPartOf' => array('@id' => $site . '/#website'),
			'about' => array('@id' => self::orgId()),
		);
		if ($image) {
			$webPage['primaryImageOfPage'] = array('@type' => 'ImageObject', 'url' => $image);
		}
		if ($path === '/contacts/' || strpos($path, '/contacts/') === 0) {
			$webPage['@type'] = 'ContactPage';
		} elseif ($path === '/company/') {
			$webPage['@type'] = 'AboutPage';
		}
		$graph[] = $webPage;

		// Услуга
		if (strpos($path, '/services/') === 0 && $path !== '/services/') {
			$graph[] = array(
				'@type' => 'Service',
				'@id' => $url . '#service',
				'name' => $p['h1'],
				'serviceType' => $p['h1'],
				'description' => $p['desc'],
				'url' => $url,
				'provider' => array('@id' => self::orgId()),
				'areaServed' => self::areaServed(),
				'availableChannel' => array(
					'@type' => 'ServiceChannel',
					'serviceUrl' => $url,
					'servicePhone' => array('@type' => 'ContactPoint', 'telephone' => $cfg['org']['phone']),
					'serviceLocation' => array('@id' => self::orgId()),
				),
			);
		}

		// Список услуг на странице /services/
		if ($path === '/services/') {
			$list = array();
			$i = 1;
			foreach ($cfg['names'] as $u => $name) {
				if (strpos($u, '/services/') === 0 && $u !== '/services/') {
					$list[] = array('@type' => 'ListItem', 'position' => $i++, 'name' => $name, 'url' => self::absUrl($u));
				}
			}
			$graph[] = array('@type' => 'ItemList', 'name' => 'Услуги адвоката', 'itemListElement' => $list);
		}

		// Статья
		if (preg_match('~^/(news|articles|landings)/([^/]+)/$~', $path, $m)) {
			$iblocks = array('news' => 41, 'articles' => 40, 'landings' => 49);
			$el = self::iblockElement($iblocks[$m[1]], $m[2]);
			$published = $el ? self::isoDate($el['DATE_ACTIVE_FROM'] ?: $el['DATE_CREATE']) : null;
			$modified = $el ? self::isoDate($el['TIMESTAMP_X']) : null;
			$article = array(
				'@type' => 'Article',
				'@id' => $url . '#article',
				'headline' => self::cut($p['h1'], 110),
				'description' => $p['desc'],
				'mainEntityOfPage' => array('@id' => $url . '#webpage'),
				'author' => array('@id' => self::attorneyId()),
				'publisher' => array('@id' => self::orgId()),
				'inLanguage' => 'ru-RU',
			);
			if ($image) {
				$article['image'] = $image;
			}
			if ($published) {
				$article['datePublished'] = $published;
				$article['dateModified'] = $modified ?: $published;
			}
			$graph[] = $article;
		}

		// Сотрудник
		if (preg_match('~^/company/staff/([^/]+)/$~', $path)) {
			$graph[] = array(
				'@type' => 'Person',
				'@id' => $url . '#person',
				'name' => $p['h1'],
				'url' => $url,
				'worksFor' => array('@id' => self::orgId()),
			);
		}

		$out[] = array('@context' => 'https://schema.org', '@graph' => $graph);

		// FAQ: главная и раздел вопросов
		if ($path === '/' || $path === '/info/' || $path === '/info/faq/') {
			$faq = self::faqItems();
			if (count($faq) >= 2) {
				$out[] = array('@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $faq);
			}
		}

		$bc = self::breadcrumbs($path, $p['h1']);
		if ($bc) {
			$out[] = $bc;
		}
		return $out;
	}
}

if (function_exists('AddEventHandler')) {
	AddEventHandler('main', 'OnPageStart', array('VaSeo', 'onPageStart'), 1);
	AddEventHandler('main', 'OnEpilog', array('VaSeo', 'onEpilog'), 1000);
	AddEventHandler('main', 'OnEndBufferContent', array('VaSeo', 'onEndBufferContent'), 1000);
}
