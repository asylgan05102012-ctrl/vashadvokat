<?php
/**
 * Автоматическая карта сайта. Отдаётся по адресу /sitemap.xml (правило в .htaccess).
 * Берёт активные разделы и элементы инфоблоков + статические страницы.
 * Демо-страницы шаблона и служебные разделы исключаются по правилам из
 * bitrix/php_interface/seo/config.php.
 */

define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('STOP_STATISTICS', true);
define('BX_SECURITY_SHOW_MESSAGE', false);
define('NO_AGENT_CHECK', true);
define('PUBLIC_AJAX_MODE', true);

$docRoot = __DIR__;
$bitrixOk = false;
try {
	if (is_file($docRoot . '/bitrix/modules/main/include/prolog_before.php')) {
		require $docRoot . '/bitrix/modules/main/include/prolog_before.php';
		$bitrixOk = true;
	}
} catch (\Throwable $e) {
	$bitrixOk = false;
}

$cfg = include $docRoot . '/bitrix/php_interface/seo/config.php';
$site = rtrim($cfg['site']['url'], '/');

$skip = array_merge($cfg['gone'], $cfg['noindex'], array_keys($cfg['redirects']));
$isAllowed = function ($path) use ($skip) {
	foreach ($skip as $prefix) {
		if ($prefix !== '' && strpos($path, $prefix) === 0) {
			return false;
		}
	}
	return true;
};

$fromIblocks = 0;
$urls = array(); // path => array(lastmod, priority, changefreq)
$add = function ($path, $lastmod = null, $priority = '0.6', $freq = 'monthly') use (&$urls, $isAllowed) {
	$path = preg_replace('~index\.php$~', '', (string)$path);
	$path = preg_replace('~\?.*$~', '', $path);
	if ($path === '' || $path[0] !== '/' || !$isAllowed($path)) {
		return;
	}
	if (!isset($urls[$path]) || ($lastmod && (!$urls[$path][0] || $lastmod > $urls[$path][0]))) {
		$urls[$path] = array($lastmod, $priority, $freq);
	}
};

$fileTime = function ($rel) use ($docRoot) {
	$f = $docRoot . rtrim($rel, '/') . (substr($rel, -1) === '/' ? '/index.php' : '');
	return is_file($f) ? filemtime($f) : null;
};

// Статические страницы и разделы
$static = array(
	'/' => array('1.0', 'weekly'),
	'/services/' => array('0.9', 'weekly'),
	'/company/' => array('0.8', 'monthly'),
	'/company/staff/' => array('0.6', 'monthly'),
	'/company/licenses/' => array('0.5', 'yearly'),
	'/company/reviews/' => array('0.7', 'weekly'),
	'/company/docs/' => array('0.4', 'yearly'),
	'/contacts/' => array('0.8', 'monthly'),
	'/news/' => array('0.7', 'weekly'),
	'/articles/' => array('0.6', 'monthly'),
	'/info/' => array('0.6', 'monthly'),
	'/info/faq/' => array('0.6', 'monthly'),
);
foreach ($static as $path => $meta) {
	$add($path, $fileTime($path), $meta[0], $meta[1]);
}
foreach ($cfg['pages'] as $path => $unused) {
	$add($path, $fileTime($path), strpos($path, '/services/') === 0 ? '0.9' : '0.6', 'monthly');
}

// Инфоблоки: услуги, статьи, СМИ, сотрудники, контакты, лицензии, обзоры
if ($bitrixOk && class_exists('CModule') && CModule::IncludeModule('iblock')) {
	$iblocks = array(
		45 => array('0.9', 'monthly', true),  // услуги (разделы + элементы)
		41 => array('0.7', 'monthly', false), // статьи
		40 => array('0.5', 'monthly', false), // СМИ о нас
		43 => array('0.5', 'yearly', false),  // сотрудники
		33 => array('0.6', 'monthly', false), // контакты / регионы
		31 => array('0.4', 'yearly', false),  // лицензии
		49 => array('0.6', 'monthly', false), // обзоры
	);
	foreach ($iblocks as $id => $meta) {
		try {
			if ($meta[2]) {
				$rs = CIBlockSection::GetList(array('LEFT_MARGIN' => 'ASC'), array('IBLOCK_ID' => $id, 'ACTIVE' => 'Y', 'GLOBAL_ACTIVE' => 'Y'), false,
					array('ID', 'IBLOCK_ID', 'CODE', 'SECTION_PAGE_URL', 'TIMESTAMP_X'));
				while ($row = $rs->GetNext()) {
					$add($row['SECTION_PAGE_URL'], MakeTimeStamp($row['TIMESTAMP_X']), '0.9', 'monthly');
					$fromIblocks++;
				}
			}
			$rs = CIBlockElement::GetList(array('SORT' => 'ASC'), array('IBLOCK_ID' => $id, 'ACTIVE' => 'Y', 'ACTIVE_DATE' => 'Y'), false, false,
				array('ID', 'IBLOCK_ID', 'CODE', 'IBLOCK_SECTION_ID', 'DETAIL_PAGE_URL', 'TIMESTAMP_X'));
			while ($row = $rs->GetNext()) {
				if (!empty($row['DETAIL_PAGE_URL']) && strpos($row['DETAIL_PAGE_URL'], '#') === false) {
					$add($row['DETAIL_PAGE_URL'], MakeTimeStamp($row['TIMESTAMP_X']), $meta[0], $meta[1]);
					$fromIblocks++;
				}
			}
		} catch (\Throwable $e) {
		}
	}
}

// Запасной вариант: если Битрикс недоступен, берём адреса из старой карты услуг.
if ($fromIblocks < 10 && is_file($docRoot . '/sitemap-iblock-45.xml')) {
	if (preg_match_all('~<loc>https?://[^/]+(/[^<]*)</loc>~', file_get_contents($docRoot . '/sitemap-iblock-45.xml'), $m)) {
		foreach ($m[1] as $p) {
			$add($p, null, '0.9', 'monthly');
		}
	}
}

while (ob_get_level() > 0) {
	@ob_end_clean();
}
header('Content-Type: application/xml; charset=UTF-8');
header('X-Robots-Tag: noindex');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $path => $meta) {
	$loc = $site . implode('/', array_map('rawurlencode', explode('/', $path)));
	echo "\t<url>\n\t\t<loc>" . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
	if ($meta[0]) {
		echo "\t\t<lastmod>" . date('c', $meta[0]) . "</lastmod>\n";
	}
	echo "\t\t<changefreq>" . $meta[2] . "</changefreq>\n\t\t<priority>" . $meta[1] . "</priority>\n\t</url>\n";
}
echo '</urlset>';
exit;
