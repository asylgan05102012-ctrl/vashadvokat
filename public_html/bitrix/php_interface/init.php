<?php
// Подключение SEO-модуля сайта (метатеги, микроразметка, редиректы, скорость).
// Ошибка в модуле не должна ломать сайт, поэтому подключаем в try/catch.
if (is_file(__DIR__ . '/seo/theme-fix.php')) {
	try {
		require_once __DIR__ . '/seo/theme-fix.php';
	} catch (\Throwable $e) {
	}
}
if (is_file(__DIR__ . '/seo/seo.php')) {
	try {
		require_once __DIR__ . '/seo/seo.php';
	} catch (\Throwable $e) {
	}
}
