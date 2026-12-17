<?
if(!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();
IncludeTemplateLangFile(__FILE__);
global $APPLICATION, $arRegion, $arSite, $arTheme;

$arSite = CSite::GetByID(SITE_ID)->Fetch();
$bIncludedModule = \Bitrix\Main\Loader::includeModule('aspro.allcorp3');
?><!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml" xml:lang="<?=LANGUAGE_ID?>" lang="<?=LANGUAGE_ID?>" class="<?=($_SESSION['SESS_INCLUDE_AREAS'] ? 'bx_editmode ' : '')?><?=strpos( $_SERVER['HTTP_USER_AGENT'], 'MSIE 7.0' ) ? 'ie ie7' : ''?> <?=strpos( $_SERVER['HTTP_USER_AGENT'], 'MSIE 8.0' ) ? 'ie ie8' : ''?> <?=strpos( $_SERVER['HTTP_USER_AGENT'], 'MSIE 7.0' ) ? 'ie ie9' : ''?>">
	<head>
		<title><?$APPLICATION->ShowTitle()?></title>
		<?$APPLICATION->ShowMeta("viewport");?>
		<?$APPLICATION->ShowMeta("HandheldFriendly");?>
<?if($APPLICATION->GetCurPage() == "/"):?> <link rel="canonical" href="https://#REGIONALITY_DOMAIN#/" />    <?endif;?>
		<?$APPLICATION->ShowMeta("apple-mobile-web-app-capable", "yes");?>
		<?$APPLICATION->ShowMeta("apple-mobile-web-app-status-bar-style");?>
		<?$APPLICATION->ShowMeta("SKYPE_TOOLBAR");?>
		<?$APPLICATION->ShowHead();?>
		<?$APPLICATION->AddHeadString('<script>BX.message('.CUtil::PhpToJSObject($MESS, false).')</script>', true);?>
		<?if($bIncludedModule)
			CAllcorp3::Start(SITE_ID);?>


<?php
$currentDirectory = $APPLICATION->GetCurDir();

if ($currentDirectory === '/company/'):
?>
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": "LegalService",
      "@id": "https://vash-advokat-moskva.ru/#organization",
      "name": "Ваш адвокат",
      "url": "https://vash-advokat-moskva.ru/",
      "description": "Юридические услуги и помощь адвоката в Москве.",
      "telephone": "+7-495-801-62-31",
      "email": "info@vash-advokat-moskva.ru",
      "address": {
        "@type": "PostalAddress",
        "postalCode": "127473",
        "addressCountry": "RU",
        "addressRegion": "Москва",
        "addressLocality": "Москва",
        "streetAddress": "3-й Самотёчный переулок, дом 14, строение 4, офис 7"
      },
      "areaServed": {
        "@type": "City",
        "name": "Москва"
      },
      "openingHoursSpecification": {
        "@type": "OpeningHoursSpecification",
        "dayOfWeek": [
          "https://schema.org/Monday",
          "https://schema.org/Tuesday",
          "https://schema.org/Wednesday",
          "https://schema.org/Thursday",
          "https://schema.org/Friday",
          "https://schema.org/Saturday",
          "https://schema.org/Sunday"
        ],
        "opens": "09:00",
        "closes": "22:00"
      },
      "contactPoint": {
        "@type": "ContactPoint",
        "telephone": "+7-495-801-62-31",
        "email": "info@vash-advokat-moskva.ru",
        "contactType": "customer service",
        "areaServed": "RU",
        "availableLanguage": "ru"
      }
    },
    {
      "@type": "WebSite",
      "@id": "https://vash-advokat-moskva.ru/#website",
      "url": "https://vash-advokat-moskva.ru/",
      "name": "Ваш адвокат",
      "inLanguage": "ru-RU",
      "publisher": {
        "@id": "https://vash-advokat-moskva.ru/#organization"
      }
    },
    {
      "@type": "AboutPage",
      "@id": "https://vash-advokat-moskva.ru/company/index.php#webpage",
      "url": "https://vash-advokat-moskva.ru/company/index.php",
      "name": "О компании — Ваш адвокат",
      "description": "Информация о юридической компании «Ваш адвокат» в Москве.",
      "inLanguage": "ru-RU",
      "isPartOf": {
        "@id": "https://vash-advokat-moskva.ru/#website"
      },
      "about": {
        "@id": "https://vash-advokat-moskva.ru/#organization"
      },
      "mainEntity": {
        "@id": "https://vash-advokat-moskva.ru/#organization"
      },
      "breadcrumb": {
        "@id": "https://vash-advokat-moskva.ru/company/index.php#breadcrumb"
      }
    },
    {
      "@type": "BreadcrumbList",
      "@id": "https://vash-advokat-moskva.ru/company/index.php#breadcrumb",
      "itemListElement": [
        {
          "@type": "ListItem",
          "position": 1,
          "name": "Главная",
          "item": "https://vash-advokat-moskva.ru/"
        },
        {
          "@type": "ListItem",
          "position": 2,
          "name": "О компании",
          "item": "https://vash-advokat-moskva.ru/company/index.php"
        }
      ]
    }
  ]
}
</script>
<?php endif; ?>

</head>


	</head>
	<body class="<?=($bIndexBot ? "wbot" : "")?> site_<?=SITE_ID?> <?=($bIncludedModule ? CAllcorp3::getConditionClass() : '')?>" id="main" data-site="<?=SITE_DIR?>">
		<div class="bx_areas"><?if($bIncludedModule){CAllcorp3::ShowPageType('header_counter');}?></div>

		<?if(!$bIncludedModule):?>
			<?$APPLICATION->SetTitle(GetMessage("ERROR_INCLUDE_MODULE_ALLCORP3_TITLE"));?>
			<?$APPLICATION->IncludeFile(SITE_DIR."include/error_include_module.php");?></body></html>
			<?die();?>
		<?endif;?>

		<?include_once(str_replace('//', '/', $_SERVER['DOCUMENT_ROOT'].'/'.SITE_DIR.'include/header/body_top.php'));?>

		<?$arTheme = $APPLICATION->IncludeComponent("aspro:theme.allcorp3", "", array(), false, ['HIDE_ICONS' => 'Y']);?>
		<?include_once('defines.php');?>
		<?CAllcorp3::SetJSOptions();?>

		<div class="body <?=($isIndex ? 'index' : '')?> hover_<?=$arTheme["HOVER_TYPE_IMG"]["VALUE"];?>">
			<div class="body_media"></div>

			<?CAllcorp3::get_banners_position('TOP_HEADER');?>
			<?CAllcorp3::ShowPageType('eyed_component');?>
			<div class="visible-lg visible-md title-v<?=$arTheme["PAGE_TITLE"]["VALUE"];?><?=($isIndex ? ' index' : '')?>" data-ajax-block="HEADER" data-ajax-callback="headerInit">
				<?CAllcorp3::ShowPageType('mega_menu');?>
				<?CAllcorp3::ShowPageType('header');?>
			</div>

			<?CAllcorp3::get_banners_position('TOP_UNDERHEADER');?>

			<?if($arTheme["TOP_MENU_FIXED"]["VALUE"] == 'Y'):?>
				<div id="headerfixed">
					<?CAllcorp3::ShowPageType('header_fixed');?>
				</div>
			<?endif;?>

			<div id="mobileheader" class="visible-xs visible-sm">
				<?CAllcorp3::ShowPageType('header_mobile');?>
				<div id="mobilemenu" class="mobile-scroll scrollbar">
					<?CAllcorp3::ShowPageType('header_mobile_menu');?>
				</div>
			</div>
			<div id="mobilefilter" class="scrollbar-filter"></div>

			<div role="main" class="main banner-auto">
				<?if(!$isIndex && !$is404 && !$isForm):?>
					<?$APPLICATION->ShowViewContent('section_bnr_content');?>
					<?if($APPLICATION->GetProperty("HIDETITLE")!=='Y'):?>
						<!--title_content-->
						<? CAllcorp3::ShowPageType('page_title');?>
						<!--end-title_content-->
					<?endif;?>
					<?$APPLICATION->ShowViewContent('top_section_filter_content');?>
					<?$APPLICATION->ShowViewContent('top_detail_content');?>
				<?endif; // if !$isIndex && !$is404 && !$isForm?>

				<div class="container <?=($isCabinet ? 'cabinte-page' : '');?><?=($isBlog ? ' blog-page' : '');?> <?=CAllcorp3::ShowPageProps("ERROR_404");?>">
					<?if(!$isIndex):?>
						<div class="row">
							<div class="maxwidth-theme wide-<?CAllcorp3::ShowPageProps("FULLWIDTH");?>">
							<?if($is404):?>
								<div class="col-md-12 col-sm-12 col-xs-12 content-md">
							<?else:?>
								<div class="col-md-12 col-sm-12 col-xs-12 content-md">
									<div class="right_block narrow_<?=CAllcorp3::ShowPageProps("MENU");?> <?=$APPLICATION->ShowViewContent('right_block_class')?>">
									<?CAllcorp3::get_banners_position('CONTENT_TOP');?>

									<?ob_start();?>
										<?$APPLICATION->IncludeComponent("bitrix:main.include", ".default",
											array(
												"COMPONENT_TEMPLATE" => ".default",
												"PATH" => SITE_DIR."include/left_block/menu.left_menu.php",
												"AREA_FILE_SHOW" => "file",
												"AREA_FILE_SUFFIX" => "",
												"AREA_FILE_RECURSIVE" => "Y",
												"EDIT_TEMPLATE" => "include_area.php"
											),
											false
										);?>
									<?$sMenuContent = ob_get_contents();
									ob_end_clean();?>
							<?endif;?>
					<?endif;?>
					<?CAllcorp3::checkRestartBuffer();?>