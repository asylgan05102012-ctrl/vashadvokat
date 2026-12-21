<?php
/**
 * Разовое исправление: возвращает светлую цветовую схему шаблона Aspro
 * (в базе стояла «Тёмная», раньше её скрывал старый кэш).
 * Срабатывает один раз и ставит отметку va_theme_fixed, после чего ничего не делает —
 * схему можно снова менять в настройках Аспро в админке.
 */
if (!defined('B_PROLOG_INCLUDED')) {
	return;
}
try {
	if (!class_exists('\Bitrix\Main\Config\Option')) {
		return;
	}
	$Option = '\Bitrix\Main\Config\Option';
	if ($Option::get('main', 'va_theme_fixed', 'N') === 'Y') {
		return;
	}
	$changed = false;
	foreach (array('', 's1') as $siteId) {
		$val = $Option::get('aspro.allcorp3', 'THEME_VIEW_COLOR', '', $siteId);
		if ($val === 'DARK') {
			$Option::set('aspro.allcorp3', 'THEME_VIEW_COLOR', 'LIGHT', $siteId);
			$changed = true;
		}
	}
	$Option::set('main', 'va_theme_fixed', 'Y');

	if ($changed) {
		// Сбрасываем кэш, чтобы светлая схема сразу появилась на всех страницах.
		if (class_exists('\Bitrix\Main\Application')) {
			$app = \Bitrix\Main\Application::getInstance();
			$app->getManagedCache()->cleanAll();
			if (method_exists($app, 'getTaggedCache')) {
				$app->getTaggedCache()->clearByTag('aspro_allcorp3');
			}
		}
		if (class_exists('\Bitrix\Main\Composite\Page')) {
			\Bitrix\Main\Composite\Page::getInstance()->deleteAll();
		}
	}
} catch (\Throwable $e) {
}
