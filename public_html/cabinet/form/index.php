<?php
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/header.php");
$APPLICATION->SetTitle("Обращения в аппарат адвоката");
$APPLICATION->SetAdditionalCSS("/cabinet/form/ticket-system.css");

global $USER;
if (!$USER->IsAuthorized()) {
    ShowError("Необходимо авторизоваться.");
    require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/footer.php");
    return;
}

require_once __DIR__ . "/ticket_system.php";
CabinetTicketSystem::ensureInfrastructure();

$errors = [];
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && check_bitrix_sessid()) {
    $action = (string)($_POST["action"] ?? "");

    try {
        if ($action === "create_ticket") {
            $subject = trim((string)($_POST["subject"] ?? ""));
            $message = trim((string)($_POST["message"] ?? ""));
            $categoryId = (int)($_POST["category_id"] ?? 0);
            $priority = (string)($_POST["priority"] ?? "");
            $consent = (string)($_POST["pdn_consent"] ?? "N");

            if ($subject === "" || mb_strlen($subject) < 3) {
                $errors[] = "Укажите тему обращения (минимум 3 символа).";
            }
            if ($message === "" || mb_strlen($message) < 5) {
                $errors[] = "Укажите текст обращения (минимум 5 символов).";
            }
            if ($consent !== "Y") {
                $errors[] = "Необходимо согласие на обработку персональных данных.";
            }

            if (empty($errors)) {
                $ticketId = CabinetTicketSystem::createTicket([
                    "subject" => $subject,
                    "message" => $message,
                    "category_id" => $categoryId,
                    "priority" => $priority,
                    "files" => $_FILES["files"] ?? [],
                ], (int)$USER->GetID());
                CabinetTicketSystem::sendNewTicketMail($ticketId);
                LocalRedirect("/cabinet/form/ticket.php?ID=" . $ticketId);
            }
        }
    } catch (\Throwable $e) {
        $errors[] = $e->getMessage();
    }
}

$page = max(1, (int)($_GET["PAGEN"] ?? 1));
$filter = [
    "status" => (string)($_GET["status"] ?? ""),
    "priority" => (string)($_GET["priority"] ?? ""),
    "category_id" => (int)($_GET["category_id"] ?? 0),
    "search" => trim((string)($_GET["q"] ?? "")),
];
$list = CabinetTicketSystem::getTicketsList($filter, $page, 10);
$categories = CabinetTicketSystem::getCategories();
$priorities = CabinetTicketSystem::getPriorities();
$statuses = CabinetTicketSystem::getStatuses();
?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger"><?=implode("<br>", array_map("htmlspecialcharsbx", $errors));?></div>
<?php endif; ?>
<?php if ($success !== ""): ?>
    <div class="alert alert-success"><?=htmlspecialcharsbx($success);?></div>
<?php endif; ?>

<div class="cabinet-ticket-ui cabinet-ticket-page">
    <div class="cabinet-ticket-page__top">
        <h2 class="cabinet-ticket-page__title">Мои обращения</h2>
        <?php if (CabinetTicketSystem::isAdmin()): ?>
            <a href="/cabinet/form/admin.php" class="btn btn-default">Админ-панель тикетов</a>
        <?php endif; ?>
    </div>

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
            <div class="alert alert-info">Обращений пока нет.</div>
        <?php else: ?>
            <?php foreach ($list["items"] as $item): ?>
                <a class="cabinet-ticket-item" href="/cabinet/form/ticket.php?ID=<?=$item["id"];?>">
                    <div class="cabinet-ticket-item__left">
                        <div class="cabinet-ticket-item__subject">#<?=$item["id"];?> - <?=htmlspecialcharsbx($item["name"]);?></div>
                        <div class="cabinet-ticket-item__meta">
                            <span><?=htmlspecialcharsbx($item["category_name"]);?></span>
                            <span><?=htmlspecialcharsbx($item["date_create"]);?></span>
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

    <?php if (($list["pages"] ?? 1) > 1): ?>
        <div class="cabinet-ticket-pager">
            <?php for ($i = 1; $i <= (int)$list["pages"]; $i++): ?>
                <a class="cabinet-ticket-pager__item <?=$i === (int)$list["page"] ? "active" : "";?>" href="?<?=http_build_query(array_merge($_GET, ["PAGEN" => $i]));?>"><?=$i;?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>

    <div class="cabinet-ticket-create">
        <h3>Создать обращение</h3>
        <form method="post" enctype="multipart/form-data">
            <?=bitrix_sessid_post();?>
            <input type="hidden" name="action" value="create_ticket">
            <div class="cabinet-ticket-create__row">
                <input type="text" class="form-control" name="subject" maxlength="255" placeholder="Тема" required>
                <select class="form-control" name="category_id" required>
                    <option value="">Выберите категорию</option>
                    <?php foreach ($categories as $id => $name): ?>
                        <option value="<?=$id;?>"><?=htmlspecialcharsbx($name);?></option>
                    <?php endforeach; ?>
                </select>
                <select class="form-control" name="priority" required>
                    <option value="">Выберите приоритет</option>
                    <?php foreach ($priorities as $code => $priority): ?>
                        <option value="<?=htmlspecialcharsbx($code);?>"><?=htmlspecialcharsbx($priority["name"]);?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <textarea class="form-control" name="message" rows="6" placeholder="Текст обращения" required></textarea>
            <div class="cabinet-ticket-create__files">
                <label>Вложения (до 30 файлов, до 50 МБ каждый)</label>
                <input type="file" name="files[]" multiple>
            </div>
            <label class="cabinet-ticket-consent">
                <input type="checkbox" name="pdn_consent" value="Y" required>
                Согласен(а) на обработку персональных данных по
                <a href="https://vash-advokat-moskva.ru/include/licenses_detail.php" target="_blank" rel="noopener noreferrer">ссылке</a>.
            </label>
            <button type="submit" class="btn btn-default">Создать обращение</button>
        </form>
    </div>
</div>

<?php require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/footer.php"); ?>