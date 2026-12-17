<?
if(!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true ) die();

//options from Aspro\Allcorp3\Functions\CAsproAllcorp3::showBlockHtml
$arOptions = $arConfig['PARAMS'];

$paginationClassList = ['swiper-pagination hide-600'];
if ($arOptions['CLASSES']) {
  $paginationClassList[] = $arOptions['CLASSES'];
}

$paginationClass = TSolution\Utils::implodeClasses($paginationClassList);
?>
<div class="<?=$paginationClass;?>"></div>
