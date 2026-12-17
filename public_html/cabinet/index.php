<?require($_SERVER["DOCUMENT_ROOT"]."/bitrix/header.php");
$APPLICATION->SetTitle("Личный кабинет");
global $USER;
$isAdminCabinetUser = false;
if (is_object($USER) && $USER->IsAuthorized()) {
	$isAdminCabinetUser = in_array(1, array_map("intval", CUser::GetUserGroup($USER->GetID())), true);
}
$mobileTicketLink = $isAdminCabinetUser ? "/cabinet/form/admin.php" : "/cabinet/form/";
?>
<?if (is_object($USER) && $USER->IsAuthorized()):?>
	<div class="cabinet-mobile-ticket-cta-wrap">
		<a class="btn btn-default cabinet-mobile-ticket-cta" href="<?=$mobileTicketLink;?>">Написать обращение в аппарат адвоката</a>
	</div>
	<style>
		.cabinet-mobile-ticket-cta-wrap{display:none}
		@media (max-width: 991px){
			.cabinet-mobile-ticket-cta-wrap{display:flex;justify-content:center;margin:12px 0 18px}
			.cabinet-mobile-ticket-cta{max-width:100%;text-align:center;white-space:normal;line-height:1.35}
		}
	</style>
<?endif;?>
<?$APPLICATION->IncludeComponent("aspro:auth.allcorp3", "main", array(
	"SEF_MODE" => "Y",
	"SEF_FOLDER" => "/cabinet/",
	"SEF_URL_TEMPLATES" => array(
		"auth" => "",
		"registration" => "registration/",
		"forgot" => "forgot-password/",
		"change" => "change-password/",
		"confirm" => "confirm-password/",
		"confirm_registration" => "confirm-registration/",
	),
	"PERSONAL" => "/personal/"
	),
	false
);?>
<?require($_SERVER["DOCUMENT_ROOT"]."/bitrix/footer.php");?>