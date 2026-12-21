<?php
define('NO_KEEP_STATISTIC', true); define('NOT_CHECK_PERMISSIONS', true); define('NO_AGENT_CHECK', true);
require $_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/prolog_before.php';
header('Content-Type: text/plain; charset=UTF-8');
use Bitrix\Main\Config\Option;
foreach (array('', 's1') as $s) {
	echo "THEME_VIEW_COLOR[$s] = ", var_export(Option::get('aspro.allcorp3','THEME_VIEW_COLOR','<none>',$s), true), "\n";
	echo "BASE_COLOR[$s] = ", var_export(Option::get('aspro.allcorp3','BASE_COLOR','<none>',$s), true), "\n";
}
echo "flags: ", Option::get('main','va_theme_fixed','-'), ' ', Option::get('main','va_theme_dark_restored','-'), ' ', Option::get('main','va_theme_dark_restored2','-'), "\n";
global $DB;
$r = $DB->Query("SELECT MODULE_ID, NAME, SITE_ID, VALUE FROM b_option WHERE MODULE_ID='aspro.allcorp3' AND (NAME LIKE '%THEME%' OR NAME LIKE '%COLOR%')");
while ($row = $r->Fetch()) { echo $row['NAME'], ' [', $row['SITE_ID'], '] = ', substr($row['VALUE'],0,80), "\n"; }
if (\Bitrix\Main\Loader::includeModule('aspro.allcorp3') && class_exists('CAllcorp3')) {
	$p = CAllcorp3::GetFrontParametrsValues('s1');
	echo "front THEME_VIEW_COLOR = ", var_export(isset($p['THEME_VIEW_COLOR']) ? $p['THEME_VIEW_COLOR'] : null, true), "\n";
}
