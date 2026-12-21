<?php
/**
 * Разовое исправление: возвращает тёмную (индиго) цветовую схему шаблона Aspro,
 * на которой сайт работал до 21.12.2026. Срабатывает один раз (отметка va_theme_dark_restored),
 * после чего схему можно менять в настройках Аспро в админке как обычно.
 */
if (!defined('B_PROLOG_INCLUDED')) {
	return;
}
try {
	if (!class_exists('\Bitrix\Main\Config\Option')) {
		return;
	}
	$Option = '\Bitrix\Main\Config\Option';
	if ($Option::get('main', 'va_theme_dark_restored', 'N') === 'Y') {
		return;
	}
	$changed = false;
	foreach (array('', 's1') as $siteId) {
		$val = $Option::get('aspro.allcorp3', 'THEME_VIEW_COLOR', '', $siteId);
		if ($val === 'LIGHT') {
			$Option::set('aspro.allcorp3', 'THEME_VIEW_COLOR', 'DARK', $siteId);
			$changed = true;
		}
	}
	$Option::set('main', 'va_theme_dark_restored', 'Y');

	if ($changed && class_exists('\Bitrix\Main\Composite\Page')) {
		\Bitrix\Main\Composite\Page::getInstance()->deleteAll();
	}
} catch (\Throwable $e) {
}
