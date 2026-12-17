<?php
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/header.php");
$APPLICATION->SetTitle("Админ-панель тикетов");
$APPLICATION->SetAdditionalCSS("/cabinet/form/ticket-system.css");

global $USER;
if (!$USER->IsAuthorized()) {
    ShowError("Необходимо авторизоваться.");
    require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/footer.php");
    return;
}

require_once __DIR__ . "/ticket_system.php";
CabinetTicketSystem::ensureInfrastructure();

if (!CabinetTicketSystem::isAdmin()) {
    ShowError("Доступ только для администраторов.");
    require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/footer.php");
    return;
}

$page = max(1, (int)($_GET["PAGEN"] ?? 1));
$filter = [
    "status" => (string)($_GET["status"] ?? ""),
    "priority" => (string)($_GET["priority"] ?? ""),
    "category_id" => (int)($_GET["category_id"] ?? 0),
    "search" => trim((string)($_GET["q"] ?? "")),
];

$list = CabinetTicketSystem::getTicketsList($filter, $page, 20);
$categories = CabinetTicketSystem::getCategories();
$priorities = CabinetTicketSystem::getPriorities();
$statuses = CabinetTicketSystem::getStatuses();
?>

<div class="cabinet-ticket-ui cabinet-ticket-page">
<h2 class="cabinet-ticket-admin__title">Все обращения</h2>
<p class="cabinet-ticket-nav"><a href="/cabinet/form/" class="cabinet-ticket-back">← К списку в личном кабинете</a></p>

<form method="get" class="cabinet-ticket-filter">
    <div class="cabinet-ticket-filter__row">
        <input type="text" class="form-control" name="q" value="<?=htmlspecialcharsbx($filter["search"]);?>" placeholder="Поиск по ID, теме и тексту">
        <select class="form-control" name="status">
            <option value="">Все статусы</option>
            <?php foreach ($statuses as $code => $title): ?>
                <option value="<?=htmlspecialcharsbx($code);?>" <?=$filter["status"] === $code ? "selected" : "";?>><?=htmlspecialcharsbx($title);?></option>
            <?php endforeach; ?>
        </select>
        <select class="form-control" name="priority">
            <option value="">Все приоритеты</option>
            <?php foreach ($priorities as $code => $priority): ?>
                <option value="<?=htmlspecialcharsbx($code);?>" <?=$filter["priority"] === $code ? "selected" : "";?>><?=htmlspecialcharsbx($priority["name"]);?></option>
            <?php endforeach; ?>
        </select>
        <select class="form-control" name="category_id">
            <option value="">Все категории</option>
            <?php foreach ($categories as $id => $name): ?>
                <option value="<?=$id;?>" <?=(int)$filter["category_id"] === (int)$id ? "selected" : "";?>><?=htmlspecialcharsbx($name);?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-default" type="submit">Применить</button>
    </div>
</form>

<div class="cabinet-ticket-list">
    <?php if (empty($list["items"])): ?>
        <div class="alert alert-info">Обращений не найдено.</div>
    <?php else: ?>
        <?php foreach ($list["items"] as $item): ?>
            <a class="cabinet-ticket-item" href="/cabinet/form/ticket.php?ID=<?=$item["id"];?>">
                <div class="cabinet-ticket-item__left">
                    <div class="cabinet-ticket-item__subject">#<?=$item["id"];?> - <?=htmlspecialcharsbx($item["name"]);?></div>
                    <div class="cabinet-ticket-item__meta">
                        <span><?=htmlspecialcharsbx($item["category_name"]);?></span>
                        <span><?=htmlspecialcharsbx($item["date_create"]);?></span>
                        <span>Автор ID: <?=htmlspecialcharsbx((string)$item["author_id"]);?></span>
                    </div>
                </div>
                <div class="cabinet-ticket-item__right">
                    <span class="cabinet-ticket-badge"><?=$item["status"];?></span>
                    <span class="cabinet-ticket-priority" style="background-color: <?=$item["priority_color"];?>;"><?=htmlspecialcharsbx($item["priority"]);?></span>
                </div>
            </a>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

</div>

<?php require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/footer.php"); ?>
