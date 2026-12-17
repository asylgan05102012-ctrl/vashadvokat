<?php
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/header.php");
$APPLICATION->SetTitle("Карточка обращения");
$APPLICATION->SetAdditionalCSS("/cabinet/form/ticket-system.css");

global $USER;
if (!$USER->IsAuthorized()) {
    ShowError("Необходимо авторизоваться.");
    require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/footer.php");
    return;
}

require_once __DIR__ . "/ticket_system.php";
CabinetTicketSystem::ensureInfrastructure();

$ticketId = (int)($_GET["ID"] ?? 0);
if ($ticketId <= 0 || !CabinetTicketSystem::canAccessTicket($ticketId, (int)$USER->GetID())) {
    ShowError("Обращение не найдено или доступ запрещен.");
    require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/footer.php");
    return;
}

$errors = [];
if ($_SERVER["REQUEST_METHOD"] === "POST" && check_bitrix_sessid()) {
    $action = (string)($_POST["action"] ?? "");

    try {
        if ($action === "add_message") {
            $message = trim((string)($_POST["message"] ?? ""));
            if ($message === "") {
                $errors[] = "Введите текст сообщения.";
            } else {
                $role = CabinetTicketSystem::isAdmin() ? "ADMIN" : "USER";
                CabinetTicketSystem::addMessage($ticketId, (int)$USER->GetID(), $message, $role, $_FILES["files"] ?? []);
                if ($role === "ADMIN") {
                    $ticket = CabinetTicketSystem::getTicket($ticketId, true);
                    if ($ticket) {
                        CabinetTicketSystem::sendAdminReplyMail($ticketId, (int)$ticket["author_id"]);
                    }
                }
                LocalRedirect("/cabinet/form/ticket.php?ID=" . $ticketId);
            }
        }

        if ($action === "change_status" && CabinetTicketSystem::isAdmin()) {
            $status = (string)($_POST["status"] ?? "");
            CabinetTicketSystem::changeStatus($ticketId, $status, (int)$USER->GetID(), true);
            LocalRedirect("/cabinet/form/ticket.php?ID=" . $ticketId);
        }

        if ($action === "close_by_user" && !CabinetTicketSystem::isAdmin()) {
            CabinetTicketSystem::changeStatus($ticketId, CabinetTicketSystem::STATUS_CLOSED, (int)$USER->GetID(), true);
            LocalRedirect("/cabinet/form/ticket.php?ID=" . $ticketId);
        }
    } catch (\Throwable $e) {
        $errors[] = $e->getMessage();
    }
}

$ticket = CabinetTicketSystem::getTicket($ticketId, true);
if (!$ticket) {
    ShowError("Обращение не найдено.");
    require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/footer.php");
    return;
}

$messages = CabinetTicketSystem::getMessages($ticketId);
$audit = CabinetTicketSystem::getAudit($ticketId);
$statuses = CabinetTicketSystem::getStatuses();
$canUserWrite = CabinetTicketSystem::isAdmin() || $ticket["status"] !== CabinetTicketSystem::STATUS_CLOSED;

$auditActionLabels = [
    "ticket_created" => "Создание обращения",
    "message_added" => "Новое сообщение",
    "status_changed" => "Смена статуса",
    "pdn_consent" => "Согласие на обработку ПДн",
];
?>

<div class="cabinet-ticket-ui cabinet-ticket-page">
<p class="cabinet-ticket-nav"><a class="cabinet-ticket-back" href="/cabinet/form/">← Вернуться к списку обращений</a></p>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger"><?=implode("<br>", array_map("htmlspecialcharsbx", $errors));?></div>
<?php endif; ?>

<div class="cabinet-ticket-card">
    <h2>#<?=$ticket["id"];?> - <?=htmlspecialcharsbx($ticket["name"]);?></h2>
    <div class="cabinet-ticket-card__meta">
        <span class="cabinet-ticket-badge"><?=$statuses[$ticket["status"]] ?? htmlspecialcharsbx($ticket["status"]);?></span>
        <span class="cabinet-ticket-priority" style="background-color: <?=$ticket["priority_color"];?>;"><?=htmlspecialcharsbx($ticket["priority"]);?></span>
        <span><?=htmlspecialcharsbx($ticket["category_name"]);?></span>
        <span><?=htmlspecialcharsbx($ticket["date_create"]);?></span>
    </div>

    <?php if (CabinetTicketSystem::isAdmin()): ?>
        <form method="post" class="cabinet-ticket-status-form">
            <?=bitrix_sessid_post();?>
            <input type="hidden" name="action" value="change_status">
            <select name="status" class="form-control">
                <?php foreach ($statuses as $code => $title): ?>
                    <option value="<?=htmlspecialcharsbx($code);?>" <?=$ticket["status"] === $code ? "selected" : "";?>><?=htmlspecialcharsbx($title);?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-default">Изменить статус</button>
        </form>
    <?php elseif ($ticket["status"] !== CabinetTicketSystem::STATUS_CLOSED): ?>
        <form method="post">
            <?=bitrix_sessid_post();?>
            <input type="hidden" name="action" value="close_by_user">
            <button type="submit" class="btn btn-default">Закрыть обращение</button>
        </form>
    <?php endif; ?>

    <h3>Переписка</h3>
    <div class="cabinet-ticket-messages">
        <?php foreach ($messages as $message): ?>
            <div class="cabinet-ticket-message <?=$message["author_role"] === "ADMIN" ? "is-admin" : "is-user";?>">
                <div class="cabinet-ticket-message__top">
                    <strong><?=$message["author_role"] === "ADMIN" ? "Администратор" : "Вы";?></strong>
                    <span><?=htmlspecialcharsbx($message["date_create"]);?></span>
                </div>
                <div class="cabinet-ticket-message__text"><?=nl2br(htmlspecialcharsbx($message["text"]));?></div>
                <?php if (!empty($message["files"])): ?>
                    <div class="cabinet-ticket-message__files">
                        <?php foreach ($message["files"] as $file): ?>
                            <a href="<?=htmlspecialcharsbx($file["src"]);?>" target="_blank" rel="noopener noreferrer"><?=htmlspecialcharsbx($file["name"]);?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($canUserWrite): ?>
        <div class="cabinet-ticket-reply">
        <form method="post" enctype="multipart/form-data">
            <?=bitrix_sessid_post();?>
            <input type="hidden" name="action" value="add_message">
            <textarea class="form-control" name="message" rows="5" placeholder="Введите сообщение..." required></textarea>
            <div class="cabinet-ticket-reply__files"><input type="file" name="files[]" multiple></div>
            <button type="submit" class="btn btn-default">Отправить</button>
        </form>
        </div>
    <?php else: ?>
        <div class="alert alert-warning">Обращение закрыто. Вы больше не можете писать в него.</div>
    <?php endif; ?>

    <?php if (CabinetTicketSystem::isAdmin()): ?>
        <h3>Журнал действий</h3>
        <div class="cabinet-ticket-audit">
            <?php if (empty($audit)): ?>
                <div class="alert alert-info">Событий пока нет.</div>
            <?php else: ?>
                <div class="cabinet-ticket-audit__head">
                    <span>Дата</span>
                    <span>Действие</span>
                    <span>Пользователь</span>
                    <span>IP</span>
                </div>
                <?php foreach ($audit as $row): ?>
                    <?php
                    $actionCode = (string)($row["action"] ?? "");
                    $actionTitle = $auditActionLabels[$actionCode] ?? $actionCode;
                    $detailParts = [];
                    if ((string)($row["old"] ?? "") !== "" || (string)($row["new"] ?? "") !== "") {
                        $detailParts[] = trim((string)($row["old"] ?? "") . " → " . (string)($row["new"] ?? ""));
                    }
                    $detail = implode(" ", $detailParts);
                    ?>
                    <div class="cabinet-ticket-audit__item">
                        <span class="cabinet-ticket-audit__date"><?=htmlspecialcharsbx($row["date"]);?></span>
                        <span class="cabinet-ticket-audit__action">
                            <?=htmlspecialcharsbx($actionTitle);?>
                            <?php if ($detail !== "" && $detail !== "→"): ?>
                                <span class="cabinet-ticket-audit__detail"><?=htmlspecialcharsbx($detail);?></span>
                            <?php endif; ?>
                        </span>
                        <span class="cabinet-ticket-audit__actor"><?=((int)$row["actor_id"] > 0) ? "ID " . (int)$row["actor_id"] : "—";?></span>
                        <span class="cabinet-ticket-audit__ip"><?=htmlspecialcharsbx($row["ip"] !== "" ? $row["ip"] : "—");?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

</div>
</div>

<?php require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/footer.php"); ?>
