<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Localization\Loc;

class CabinetTicketSystem
{
    public const STATUS_ACCEPTED = "ACCEPTED";
    public const STATUS_REVIEW = "REVIEW";
    public const STATUS_ANSWERED = "ANSWERED";
    public const STATUS_CLOSED = "CLOSED";

    private const IBLOCK_TYPE = "support_tickets";
    private const IBLOCK_TICKETS = "cabinet_tickets";
    private const IBLOCK_MESSAGES = "cabinet_ticket_messages";
    private const IBLOCK_AUDIT = "cabinet_ticket_audit";
    private const IBLOCK_CATEGORIES = "cabinet_ticket_categories";
    private const OPTION_KEY_SETUP = "cabinet_ticket_setup_v1";

    private const FILE_EXTENSIONS = ["pdf", "doc", "docx", "zip", "xls", "xlsx", "rtf"];
    private const MAX_FILES = 30;
    private const MAX_FILE_SIZE = 52428800;

    public static function includeModules(): void
    {
        if (!\CModule::IncludeModule("iblock")) {
            throw new \RuntimeException("Модуль iblock не установлен.");
        }
    }

    public static function isAdmin(): bool
    {
        global $USER;

        if (!is_object($USER) || !$USER->IsAuthorized()) {
            return false;
        }

        $groups = array_map("intval", (array)\CUser::GetUserGroup($USER->GetID()));
        return in_array(1, $groups, true);
    }

    public static function getStatuses(): array
    {
        return [
            self::STATUS_ACCEPTED => "Принято в работу",
            self::STATUS_REVIEW => "Обращение на рассмотрении",
            self::STATUS_ANSWERED => "Отвечено на обращение",
            self::STATUS_CLOSED => "Обращение закрыто",
        ];
    }

    public static function getPriorities(): array
    {
        return [
            "LOW" => ["name" => "Низкий", "color" => "#6c757d"],
            "MEDIUM" => ["name" => "Средний", "color" => "#0d6efd"],
            "HIGH" => ["name" => "Высокий", "color" => "#fd7e14"],
            "URGENT" => ["name" => "Срочный", "color" => "#dc3545"],
        ];
    }

    public static function ensureInfrastructure(): void
    {
        self::includeModules();

        $lang = [];
        $resLang = \CLanguage::GetList($by = "sort", $order = "asc");
        while ($language = $resLang->Fetch()) {
            $lang[$language["LID"]] = [
                "NAME" => "Тикет-система",
                "SECTION_NAME" => "Разделы",
                "ELEMENT_NAME" => "Элементы",
            ];
        }

        if (!\CIBlockType::GetByID(self::IBLOCK_TYPE)->Fetch()) {
            $iblockType = new \CIBlockType();
            $iblockType->Add([
                "ID" => self::IBLOCK_TYPE,
                "SECTIONS" => "N",
                "IN_RSS" => "N",
                "SORT" => 500,
                "LANG" => $lang,
            ]);
        }

        $ticketsIblockId = self::ensureIblock(self::IBLOCK_TICKETS, "Тикеты");
        $messagesIblockId = self::ensureIblock(self::IBLOCK_MESSAGES, "Сообщения тикетов");
        $auditIblockId = self::ensureIblock(self::IBLOCK_AUDIT, "Аудит тикетов");
        $categoriesIblockId = self::ensureIblock(self::IBLOCK_CATEGORIES, "Категории тикетов");

        self::ensureProperty($ticketsIblockId, "AUTHOR_ID", "ID автора", "N");
        self::ensureProperty($ticketsIblockId, "STATUS", "Статус", "L", [
            ["VALUE" => "Принято в работу", "XML_ID" => self::STATUS_ACCEPTED, "SORT" => 100],
            ["VALUE" => "Обращение на рассмотрении", "XML_ID" => self::STATUS_REVIEW, "SORT" => 200],
            ["VALUE" => "Отвечено на обращение", "XML_ID" => self::STATUS_ANSWERED, "SORT" => 300],
            ["VALUE" => "Обращение закрыто", "XML_ID" => self::STATUS_CLOSED, "SORT" => 400],
        ]);
        self::ensureProperty($ticketsIblockId, "STATUS_CODE", "Код статуса", "S");
        self::ensureProperty($ticketsIblockId, "CATEGORY_ID", "ID категории", "N");
        self::ensureProperty($ticketsIblockId, "PRIORITY", "Приоритет", "L", [
            ["VALUE" => "Низкий", "XML_ID" => "LOW", "SORT" => 100],
            ["VALUE" => "Средний", "XML_ID" => "MEDIUM", "SORT" => 200],
            ["VALUE" => "Высокий", "XML_ID" => "HIGH", "SORT" => 300],
            ["VALUE" => "Срочный", "XML_ID" => "URGENT", "SORT" => 400],
        ]);
        self::ensureProperty($ticketsIblockId, "IS_CLOSED_BY_USER", "Закрыт пользователем", "L", [
            ["VALUE" => "Да", "XML_ID" => "Y", "SORT" => 100],
        ]);

        self::ensureProperty($messagesIblockId, "TICKET_ID", "ID тикета", "N");
        self::ensureProperty($messagesIblockId, "AUTHOR_ID", "ID автора", "N");
        self::ensureProperty($messagesIblockId, "AUTHOR_ROLE", "Роль автора", "L", [
            ["VALUE" => "Пользователь", "XML_ID" => "USER", "SORT" => 100],
            ["VALUE" => "Администратор", "XML_ID" => "ADMIN", "SORT" => 200],
        ]);
        self::ensureProperty($messagesIblockId, "FILES", "Файлы", "F", [], true);

        self::ensureProperty($auditIblockId, "TICKET_ID", "ID тикета", "N");
        self::ensureProperty($auditIblockId, "ACTOR_ID", "ID пользователя", "N");
        self::ensureProperty($auditIblockId, "ACTION_CODE", "Код действия", "S");
        self::ensureProperty($auditIblockId, "OLD_VALUE", "Старое значение", "S");
        self::ensureProperty($auditIblockId, "NEW_VALUE", "Новое значение", "S");
        self::ensureProperty($auditIblockId, "IP", "IP", "S");

        self::seedCategories($categoriesIblockId);

        \Bitrix\Main\Config\Option::set("main", self::OPTION_KEY_SETUP, "Y");
    }

    private static function ensureIblock(string $code, string $name): int
    {
        $iblock = \CIBlock::GetList([], ["TYPE" => self::IBLOCK_TYPE, "CODE" => $code])->Fetch();
        if ($iblock) {
            return (int)$iblock["ID"];
        }

        $ib = new \CIBlock();
        $id = $ib->Add([
            "ACTIVE" => "Y",
            "NAME" => $name,
            "CODE" => $code,
            "IBLOCK_TYPE_ID" => self::IBLOCK_TYPE,
            "SITE_ID" => [SITE_ID],
            "GROUP_ID" => [2 => "R"],
            "VERSION" => 2,
            "INDEX_ELEMENT" => "N",
            "INDEX_SECTION" => "N",
        ]);

        if (!$id) {
            throw new \RuntimeException("Ошибка создания инфоблока {$name}: " . $ib->LAST_ERROR);
        }

        return (int)$id;
    }

    private static function ensureProperty(int $iblockId, string $code, string $name, string $type, array $listValues = [], bool $multiple = false): void
    {
        $existing = \CIBlockProperty::GetList([], ["IBLOCK_ID" => $iblockId, "CODE" => $code])->Fetch();
        if ($existing) {
            return;
        }

        $property = new \CIBlockProperty();
        $fields = [
            "NAME" => $name,
            "ACTIVE" => "Y",
            "SORT" => 500,
            "CODE" => $code,
            "PROPERTY_TYPE" => $type,
            "IBLOCK_ID" => $iblockId,
            "MULTIPLE" => $multiple ? "Y" : "N",
        ];
        if ($type === "L" && !empty($listValues)) {
            $fields["VALUES"] = $listValues;
        }

        if (!$property->Add($fields)) {
            throw new \RuntimeException("Ошибка создания свойства {$code}: " . $property->LAST_ERROR);
        }
    }

    private static function seedCategories(int $iblockId): void
    {
        $hasItems = \CIBlockElement::GetList([], ["IBLOCK_ID" => $iblockId], false, ["nTopCount" => 1], ["ID"])->Fetch();
        if ($hasItems) {
            return;
        }

        foreach (["Суд", "Документы", "Консультация"] as $sort => $name) {
            $element = new \CIBlockElement();
            $element->Add([
                "IBLOCK_ID" => $iblockId,
                "ACTIVE" => "Y",
                "NAME" => $name,
                "SORT" => ($sort + 1) * 100,
            ]);
        }
    }

    public static function getIblockId(string $code): int
    {
        $row = \CIBlock::GetList([], ["TYPE" => self::IBLOCK_TYPE, "CODE" => $code])->Fetch();
        return $row ? (int)$row["ID"] : 0;
    }

    public static function getCategories(): array
    {
        $iblockId = self::getIblockId(self::IBLOCK_CATEGORIES);
        if ($iblockId <= 0) {
            return [];
        }

        $categories = [];
        $result = \CIBlockElement::GetList(["SORT" => "ASC", "NAME" => "ASC"], ["IBLOCK_ID" => $iblockId, "ACTIVE" => "Y"], false, false, ["ID", "NAME"]);
        while ($row = $result->Fetch()) {
            $categories[(int)$row["ID"]] = $row["NAME"];
        }

        return $categories;
    }

    public static function createTicket(array $fields, int $authorId): int
    {
        if ($authorId <= 0) {
            $authorId = self::getCurrentUserId();
        }
        if ($authorId <= 0) {
            throw new \RuntimeException("Не удалось определить пользователя.");
        }

        $ticketsIblockId = self::getIblockId(self::IBLOCK_TICKETS);
        if ($ticketsIblockId <= 0) {
            throw new \RuntimeException("Инфоблок тикетов не найден.");
        }

        $priorityList = self::getPriorities();
        if (!isset($priorityList[$fields["priority"]])) {
            throw new \InvalidArgumentException("Неверный приоритет");
        }

        $categories = self::getCategories();
        if (!isset($categories[(int)$fields["category_id"]])) {
            throw new \InvalidArgumentException("Выберите категорию");
        }

        $el = new \CIBlockElement();
        $ticketName = "Обращение: " . trim($fields["subject"]);
        $ticketId = $el->Add([
            "IBLOCK_ID" => $ticketsIblockId,
            "ACTIVE" => "Y",
            "NAME" => $ticketName,
            "CREATED_BY" => $authorId,
            "PREVIEW_TEXT" => "",
        ]);

        if (!$ticketId) {
            throw new \RuntimeException("Ошибка создания обращения: " . $el->LAST_ERROR);
        }

        $reviewEnumId = self::resolveStatusEnumId($ticketsIblockId, self::STATUS_REVIEW);
        \CIBlockElement::SetPropertyValuesEx((int)$ticketId, $ticketsIblockId, [
            "AUTHOR_ID" => $authorId,
            "STATUS" => $reviewEnumId > 0 ? $reviewEnumId : self::STATUS_REVIEW,
            "STATUS_CODE" => self::STATUS_REVIEW,
            "CATEGORY_ID" => (int)$fields["category_id"],
            "PRIORITY" => $fields["priority"],
        ]);

        self::addMessage($ticketId, $authorId, trim($fields["message"]), "USER", $fields["files"] ?? []);
        self::logAudit($ticketId, $authorId, "ticket_created", "", self::STATUS_REVIEW);
        self::logAudit($ticketId, $authorId, "pdn_consent", "", "Y");

        return (int)$ticketId;
    }

    public static function addMessage(int $ticketId, int $authorId, string $message, string $authorRole, array $uploadedFiles = []): int
    {
        if ($authorId <= 0) {
            $authorId = self::getCurrentUserId();
        }
        if ($authorId <= 0) {
            throw new \RuntimeException("Не удалось определить пользователя.");
        }

        $ticket = self::getTicket($ticketId, true);
        if (!$ticket) {
            throw new \RuntimeException("Тикет не найден.");
        }

        if ($ticket["status"] === self::STATUS_CLOSED && $authorRole === "USER") {
            throw new \RuntimeException("Нельзя писать в закрытое обращение.");
        }

        $messagesIblockId = self::getIblockId(self::IBLOCK_MESSAGES);
        if ($messagesIblockId <= 0) {
            throw new \RuntimeException("Инфоблок сообщений не найден.");
        }

        $savedFileIds = self::saveFiles($uploadedFiles);

        $el = new \CIBlockElement();
        $messageId = $el->Add([
            "IBLOCK_ID" => $messagesIblockId,
            "ACTIVE" => "Y",
            "NAME" => "Сообщение к тикету #" . $ticketId,
            "PREVIEW_TEXT" => $message,
            "PREVIEW_TEXT_TYPE" => "text",
            "CREATED_BY" => $authorId,
        ]);

        if (!$messageId) {
            throw new \RuntimeException("Ошибка добавления сообщения: " . $el->LAST_ERROR);
        }

        $authorRoleEnumId = self::getEnumIdByXml($messagesIblockId, "AUTHOR_ROLE", $authorRole);
        if ($authorRoleEnumId <= 0) {
            $authorRoleEnumId = self::getEnumIdByValue($messagesIblockId, "AUTHOR_ROLE", $authorRole === "ADMIN" ? "Администратор" : "Пользователь");
        }

        $propertyValues = [
            "TICKET_ID" => $ticketId,
            "AUTHOR_ID" => $authorId,
        ];
        if ($authorRoleEnumId > 0) {
            $propertyValues["AUTHOR_ROLE"] = $authorRoleEnumId;
        }
        if (!empty($savedFileIds)) {
            $filePropForIblock = [];
            foreach (array_values($savedFileIds) as $i => $fid) {
                $fid = (int)$fid;
                if ($fid <= 0) {
                    continue;
                }
                $fa = \CFile::MakeFileArray($fid);
                if (is_array($fa) && (!empty($fa["tmp_name"]) || !empty($fa["name"]))) {
                    $filePropForIblock["n" . $i] = $fa;
                }
            }
            if (!empty($filePropForIblock)) {
                $propertyValues["FILES"] = $filePropForIblock;
            } else {
                $propertyValues["FILES"] = array_values(array_map("intval", $savedFileIds));
            }
        }
        \CIBlockElement::SetPropertyValuesEx((int)$messageId, $messagesIblockId, $propertyValues);

        $newStatus = null;
        if ($authorRole === "ADMIN") {
            $newStatus = self::STATUS_ANSWERED;
        } elseif ($authorRole === "USER") {
            $newStatus = self::STATUS_REVIEW;
        }

        if ($newStatus !== null && $ticket["status"] !== self::STATUS_CLOSED) {
            self::changeStatus($ticketId, $newStatus, $authorId, true);
        }

        self::logAudit($ticketId, $authorId, "message_added", "", $authorRole);

        return (int)$messageId;
    }

    public static function changeStatus(int $ticketId, string $statusCode, int $actorId, bool $sendMail = true): void
    {
        if ($actorId <= 0) {
            $actorId = self::getCurrentUserId();
        }

        $statuses = self::getStatuses();
        if (!isset($statuses[$statusCode])) {
            throw new \InvalidArgumentException("Неизвестный статус.");
        }

        $ticket = self::getTicket($ticketId, true);
        if (!$ticket) {
            throw new \RuntimeException("Тикет не найден.");
        }

        if ($ticket["status"] === $statusCode) {
            return;
        }

        $ticketsIblockId = self::getIblockId(self::IBLOCK_TICKETS);
        $statusEnumId = self::resolveStatusEnumId($ticketsIblockId, $statusCode);
        $statusValue = (string)(self::getStatuses()[$statusCode] ?? $statusCode);

        // Основной источник правды для статуса
        \CIBlockElement::SetPropertyValuesEx($ticketId, $ticketsIblockId, [
            "STATUS_CODE" => $statusCode,
        ]);
        \CIBlockElement::SetPropertyValues($ticketId, $ticketsIblockId, $statusCode, "STATUS_CODE");

        // Дополнительная запись в list-свойство (для совместимости/визуала)
        \CIBlockElement::SetPropertyValuesEx($ticketId, $ticketsIblockId, [
            "STATUS" => $statusEnumId > 0 ? $statusEnumId : $statusValue,
        ]);

        // Резервный способ записи (в некоторых окружениях Bitrix отрабатывает стабильнее)
        if ($statusEnumId > 0) {
            \CIBlockElement::SetPropertyValues($ticketId, $ticketsIblockId, $statusEnumId, "STATUS");
        } else {
            \CIBlockElement::SetPropertyValues($ticketId, $ticketsIblockId, $statusValue, "STATUS");
        }

        // Проверяем, что статус действительно сохранился (читаем напрямую из свойства)
        $readStatusCode = self::readStatusCodeDirect($ticketsIblockId, $ticketId);
        if ((string)$readStatusCode !== (string)$statusCode) {
            $debugInfo = [
                "ticket_id" => $ticketId,
                "expected_status_code" => $statusCode,
                "expected_status_label" => $statusValue,
                "saved_status_enum_id" => $statusEnumId,
                "saved_status_code_property" => $statusCode,
                "read_status_raw" => $readStatusCode,
            ];

            throw new \RuntimeException(
                "Не удалось сохранить новый статус обращения. " .
                "Ожидался статус '{$statusCode}', но после записи прочитан '{$readStatusCode}'. " .
                "Тех.данные: " . json_encode($debugInfo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
        }

        self::logAudit($ticketId, $actorId, "status_changed", $ticket["status"], $statusCode);

        if ($sendMail) {
            self::sendStatusMail($ticketId, $ticket["author_id"], $statusCode);
        }
    }

    public static function getTicket(int $ticketId, bool $rawStatus = false): ?array
    {
        $ticketsIblockId = self::getIblockId(self::IBLOCK_TICKETS);
        if ($ticketsIblockId <= 0) {
            return null;
        }

        $res = \CIBlockElement::GetList([], ["IBLOCK_ID" => $ticketsIblockId, "ID" => $ticketId], false, false, ["ID", "NAME", "DATE_CREATE", "CREATED_BY"]);
        $item = $res->GetNextElement();
        if (!$item) {
            return null;
        }

        $fields = $item->GetFields();
        $props = $item->GetProperties();

        $statusCode = self::readStatusCodeDirect($ticketsIblockId, (int)$fields["ID"]);
        $priorityCode = (string)($props["PRIORITY"]["VALUE_XML_ID"] ?: "");
        $categoryId = (int)($props["CATEGORY_ID"]["VALUE"] ?? 0);
        $authorId = (int)($props["AUTHOR_ID"]["VALUE"] ?? 0);
        $createdBy = (int)($fields["CREATED_BY"] ?? 0);
        if ($authorId <= 0 && $createdBy > 0) {
            $authorId = $createdBy;
        }
        $statuses = self::getStatuses();
        $priorities = self::getPriorities();
        $categories = self::getCategories();

        return [
            "id" => (int)$fields["ID"],
            "name" => $fields["NAME"],
            "date_create" => $fields["DATE_CREATE"],
            "author_id" => $authorId,
            "status" => $rawStatus ? $statusCode : ($statuses[$statusCode] ?? $statusCode),
            "status_code" => $statusCode,
            "priority" => $priorities[$priorityCode]["name"] ?? $priorityCode,
            "priority_code" => $priorityCode,
            "priority_color" => $priorities[$priorityCode]["color"] ?? "#6c757d",
            "category_id" => $categoryId,
            "category_name" => $categories[$categoryId] ?? "",
        ];
    }

    public static function getTicketsList(array $filter = [], int $page = 1, int $pageSize = 10): array
    {
        global $USER;

        $ticketsIblockId = self::getIblockId(self::IBLOCK_TICKETS);
        $messagesIblockId = self::getIblockId(self::IBLOCK_MESSAGES);
        if ($ticketsIblockId <= 0) {
            return ["items" => [], "total" => 0, "pages" => 1];
        }

        $ibFilter = ["IBLOCK_ID" => $ticketsIblockId, "ACTIVE" => "Y"];
        if (!self::isAdmin()) {
            $userId = (int)$USER->GetID();
            $ibFilter[] = [
                "LOGIC" => "OR",
                ["PROPERTY_AUTHOR_ID" => $userId],
                ["CREATED_BY" => $userId],
            ];
        }
        if (!empty($filter["status"])) {
            $ibFilter["PROPERTY_STATUS_CODE"] = $filter["status"];
        }
        if (!empty($filter["priority"])) {
            $ibFilter["PROPERTY_PRIORITY"] = $filter["priority"];
        }
        if (!empty($filter["category_id"])) {
            $ibFilter["PROPERTY_CATEGORY_ID"] = (int)$filter["category_id"];
        }

        $search = trim((string)($filter["search"] ?? ""));

        // Сначала получаем весь набор ID по базовым фильтрам (доступ, статус, приоритет, категория)
        $allIds = [];
        $allRes = \CIBlockElement::GetList(["ID" => "DESC"], $ibFilter, false, false, ["ID"]);
        while ($row = $allRes->Fetch()) {
            $allIds[] = (int)$row["ID"];
        }

        // Надежный поиск: вручную проверяем ID, тему и текст сообщений
        if ($search !== "") {
            if (empty($allIds)) {
                return ["items" => [], "total" => 0, "pages" => 1];
            }

            $matchedIds = [];
            $searchId = (int)preg_replace("/\\D+/", "", $search);

            $ticketRows = \CIBlockElement::GetList(
                [],
                ["IBLOCK_ID" => $ticketsIblockId, "@ID" => $allIds],
                false,
                false,
                ["ID", "NAME"]
            );
            while ($row = $ticketRows->Fetch()) {
                $tid = (int)$row["ID"];
                $name = (string)$row["NAME"];

                if ($searchId > 0 && $tid === $searchId) {
                    $matchedIds[$tid] = true;
                    continue;
                }

                if (self::containsText($name, $search)) {
                    $matchedIds[$tid] = true;
                }
            }

            if ($messagesIblockId > 0) {
                $messageRows = \CIBlockElement::GetList(
                    [],
                    ["IBLOCK_ID" => $messagesIblockId, "ACTIVE" => "Y", "@PROPERTY_TICKET_ID" => $allIds],
                    false,
                    false,
                    ["ID", "PREVIEW_TEXT", "PROPERTY_TICKET_ID"]
                );
                while ($message = $messageRows->Fetch()) {
                    $ticketFromMsg = (int)$message["PROPERTY_TICKET_ID_VALUE"];
                    $text = (string)$message["PREVIEW_TEXT"];
                    if ($ticketFromMsg > 0 && self::containsText($text, $search)) {
                        $matchedIds[$ticketFromMsg] = true;
                    }
                }
            }

            $allIds = array_values(array_filter($allIds, static function ($id) use ($matchedIds) {
                return isset($matchedIds[(int)$id]);
            }));
        }

        $total = count($allIds);
        $pages = max(1, (int)ceil($total / $pageSize));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $pageSize;
        $sliceIds = array_slice($allIds, $offset, $pageSize);
        if (empty($sliceIds)) {
            return ["items" => [], "total" => $total, "pages" => $pages];
        }

        $items = [];
        $sliceFilter = $ibFilter;
        unset($sliceFilter["@ID"]);
        $sliceFilter["@ID"] = $sliceIds;
        $res = \CIBlockElement::GetList(["ID" => "DESC"], $sliceFilter, false, false, ["ID"]);
        while ($row = $res->Fetch()) {
            $ticket = self::getTicket((int)$row["ID"]);
            if ($ticket) {
                $items[] = $ticket;
            }
        }

        return ["items" => $items, "total" => $total, "pages" => $pages, "page" => $page];
    }

    private static function containsText(string $haystack, string $needle): bool
    {
        $haystack = (string)$haystack;
        $needle = trim((string)$needle);
        if ($needle === "") {
            return true;
        }

        if (function_exists("mb_stripos")) {
            return mb_stripos($haystack, $needle, 0, "UTF-8") !== false;
        }

        return stripos($haystack, $needle) !== false;
    }

    public static function getMessages(int $ticketId): array
    {
        $messagesIblockId = self::getIblockId(self::IBLOCK_MESSAGES);
        if ($messagesIblockId <= 0) {
            return [];
        }

        $adminEnumId = self::getEnumIdByXml($messagesIblockId, "AUTHOR_ROLE", "ADMIN");

        $messages = [];
        $select = [
            "ID",
            "PREVIEW_TEXT",
            "DATE_CREATE",
            "PROPERTY_FILES",
            "PROPERTY_AUTHOR_ID",
            "PROPERTY_AUTHOR_ROLE",
        ];
        $res = \CIBlockElement::GetList(
            ["DATE_CREATE" => "ASC", "ID" => "ASC"],
            ["IBLOCK_ID" => $messagesIblockId, "PROPERTY_TICKET_ID" => $ticketId, "ACTIVE" => "Y"],
            false,
            false,
            $select
        );
        while ($row = $res->Fetch()) {
            $files = [];
            $fileIds = $row["PROPERTY_FILES_VALUE"] ?? null;
            if (!is_array($fileIds) && (int)$fileIds > 0) {
                $fileIds = [(int)$fileIds];
            }
            if (!is_array($fileIds)) {
                $fileIds = [];
            }

            foreach ($fileIds as $fileId) {
                $fileId = (int)$fileId;
                if ($fileId <= 0) {
                    continue;
                }
                $file = \CFile::GetFileArray($fileId);
                if (!$file) {
                    continue;
                }
                $files[] = [
                    "id" => $fileId,
                    "name" => $file["ORIGINAL_NAME"] ?: $file["FILE_NAME"],
                    "size" => (int)$file["FILE_SIZE"],
                    "src" => $file["SRC"],
                ];
            }

            $roleEnumId = (int)($row["PROPERTY_AUTHOR_ROLE_ENUM_ID"] ?? 0);
            $authorRole = "USER";
            if ($adminEnumId > 0 && $roleEnumId === $adminEnumId) {
                $authorRole = "ADMIN";
            } elseif (stripos((string)($row["PROPERTY_AUTHOR_ROLE_VALUE"] ?? ""), "Админ") !== false) {
                $authorRole = "ADMIN";
            }

            $messages[] = [
                "id" => (int)$row["ID"],
                "text" => $row["PREVIEW_TEXT"],
                "date_create" => $row["DATE_CREATE"],
                "author_id" => (int)($row["PROPERTY_AUTHOR_ID_VALUE"] ?? 0),
                "author_role" => $authorRole,
                "files" => $files,
            ];
        }

        return $messages;
    }

    public static function getAudit(int $ticketId): array
    {
        $auditIblockId = self::getIblockId(self::IBLOCK_AUDIT);
        if ($auditIblockId <= 0) {
            return [];
        }

        $rows = [];
        $select = [
            "ID",
            "DATE_CREATE",
            "NAME",
            "PROPERTY_TICKET_ID",
            "PROPERTY_ACTOR_ID",
            "PROPERTY_ACTION_CODE",
            "PROPERTY_OLD_VALUE",
            "PROPERTY_NEW_VALUE",
            "PROPERTY_IP",
        ];
        $res = \CIBlockElement::GetList(
            ["DATE_CREATE" => "DESC", "ID" => "DESC"],
            ["IBLOCK_ID" => $auditIblockId, "PROPERTY_TICKET_ID" => $ticketId],
            false,
            false,
            $select
        );
        while ($row = $res->Fetch()) {
            $rows[] = [
                "date" => $row["DATE_CREATE"],
                "action" => (string)($row["PROPERTY_ACTION_CODE_VALUE"] ?? ""),
                "actor_id" => (int)($row["PROPERTY_ACTOR_ID_VALUE"] ?? 0),
                "old" => (string)($row["PROPERTY_OLD_VALUE_VALUE"] ?? ""),
                "new" => (string)($row["PROPERTY_NEW_VALUE_VALUE"] ?? ""),
                "ip" => (string)($row["PROPERTY_IP_VALUE"] ?? ""),
            ];
        }

        return $rows;
    }

    private static function getEnumIdByXml(int $iblockId, string $propertyCode, string $xmlId): int
    {
        if ($iblockId <= 0 || $propertyCode === "" || $xmlId === "") {
            return 0;
        }

        $property = \CIBlockProperty::GetList([], ["IBLOCK_ID" => $iblockId, "CODE" => $propertyCode])->Fetch();
        if (!$property || (int)$property["ID"] <= 0) {
            return 0;
        }

        $enum = \CIBlockPropertyEnum::GetList([], ["PROPERTY_ID" => (int)$property["ID"], "XML_ID" => $xmlId])->Fetch();
        return $enum ? (int)$enum["ID"] : 0;
    }

    private static function getEnumIdByValue(int $iblockId, string $propertyCode, string $value): int
    {
        if ($iblockId <= 0 || $propertyCode === "" || $value === "") {
            return 0;
        }

        $property = \CIBlockProperty::GetList([], ["IBLOCK_ID" => $iblockId, "CODE" => $propertyCode])->Fetch();
        if (!$property || (int)$property["ID"] <= 0) {
            return 0;
        }

        $enum = \CIBlockPropertyEnum::GetList([], ["PROPERTY_ID" => (int)$property["ID"], "VALUE" => $value])->Fetch();
        return $enum ? (int)$enum["ID"] : 0;
    }

    private static function resolveStatusEnumId(int $ticketsIblockId, string $statusCode): int
    {
        $enumId = self::getEnumIdByXml($ticketsIblockId, "STATUS", $statusCode);
        if ($enumId > 0) {
            return $enumId;
        }

        $statuses = self::getStatuses();
        $statusValue = (string)($statuses[$statusCode] ?? "");
        if ($statusValue !== "") {
            $enumId = self::getEnumIdByValue($ticketsIblockId, "STATUS", $statusValue);
        }

        return $enumId > 0 ? $enumId : 0;
    }

    private static function getStatusCodeByValue(string $statusValue): string
    {
        foreach (self::getStatuses() as $code => $value) {
            if ((string)$value === (string)$statusValue) {
                return (string)$code;
            }
        }
        return (string)$statusValue;
    }

    private static function readStatusCodeDirect(int $iblockId, int $elementId): string
    {
        if ($iblockId <= 0 || $elementId <= 0) {
            return "";
        }

        // 1) Приоритет: строковое поле STATUS_CODE
        $statusCode = self::getElementPropertyValue($iblockId, $elementId, "STATUS_CODE");
        if ($statusCode !== "") {
            return $statusCode;
        }

        // 2) Фоллбек: list-свойство STATUS через XML_ID
        $statusXml = self::getElementPropertyXmlId($iblockId, $elementId, "STATUS");
        if ($statusXml !== "") {
            return $statusXml;
        }

        // 3) Последний фоллбек: list-свойство STATUS через текст
        $statusValue = self::getElementPropertyValue($iblockId, $elementId, "STATUS");
        if ($statusValue !== "") {
            return self::getStatusCodeByValue($statusValue);
        }

        return "";
    }

    private static function getElementPropertyValue(int $iblockId, int $elementId, string $code): string
    {
        $res = \CIBlockElement::GetProperty(
            $iblockId,
            $elementId,
            ["sort" => "asc", "id" => "asc"],
            ["CODE" => $code]
        );
        if ($row = $res->Fetch()) {
            return trim((string)($row["VALUE"] ?? ""));
        }
        return "";
    }

    private static function getElementPropertyXmlId(int $iblockId, int $elementId, string $code): string
    {
        $res = \CIBlockElement::GetProperty(
            $iblockId,
            $elementId,
            ["sort" => "asc", "id" => "asc"],
            ["CODE" => $code]
        );
        if ($row = $res->Fetch()) {
            return trim((string)($row["VALUE_XML_ID"] ?? ""));
        }
        return "";
    }

    public static function canAccessTicket(int $ticketId, int $userId): bool
    {
        $ticket = self::getTicket($ticketId, true);
        if (!$ticket) {
            return false;
        }

        return self::isAdmin() || $ticket["author_id"] === $userId;
    }

    private static function saveFiles(array $uploadedFiles): array
    {
        if (empty($uploadedFiles["name"]) || !is_array($uploadedFiles["name"])) {
            return [];
        }

        $count = count($uploadedFiles["name"]);
        if ($count > self::MAX_FILES) {
            throw new \RuntimeException("Можно прикрепить не более " . self::MAX_FILES . " файлов.");
        }

        $savedIds = [];
        for ($i = 0; $i < $count; $i++) {
            if (($uploadedFiles["error"][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if (($uploadedFiles["error"][$i] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                throw new \RuntimeException("Ошибка загрузки файла.");
            }

            $size = (int)($uploadedFiles["size"][$i] ?? 0);
            if ($size > self::MAX_FILE_SIZE) {
                throw new \RuntimeException("Максимальный размер файла: 50 МБ.");
            }

            $name = (string)($uploadedFiles["name"][$i] ?? "");
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $tmpName = (string)($uploadedFiles["tmp_name"][$i] ?? "");
            $mimeType = (string)($uploadedFiles["type"][$i] ?? "");
            $isImage = false;

            if ($tmpName !== "" && is_file($tmpName)) {
                if (function_exists("mime_content_type")) {
                    $detectedMime = (string)mime_content_type($tmpName);
                    if ($detectedMime !== "") {
                        $mimeType = $detectedMime;
                    }
                }
                $imageInfo = @getimagesize($tmpName);
                if (is_array($imageInfo) && !empty($imageInfo["mime"])) {
                    $isImage = true;
                    $mimeType = (string)$imageInfo["mime"];
                }
            }

            if (!$isImage && strpos(strtolower($mimeType), "image/") === 0) {
                $isImage = true;
            }

            if (!$isImage && !in_array($ext, self::FILE_EXTENSIONS, true)) {
                throw new \RuntimeException("Недопустимый тип файла: " . htmlspecialcharsbx($name));
            }

            $fileArray = [
                "name" => $uploadedFiles["name"][$i],
                "type" => $uploadedFiles["type"][$i],
                "tmp_name" => $uploadedFiles["tmp_name"][$i],
                "error" => $uploadedFiles["error"][$i],
                "size" => $uploadedFiles["size"][$i],
            ];
            $savedId = \CFile::SaveFile($fileArray, "tickets");
            if ((int)$savedId <= 0) {
                throw new \RuntimeException("Не удалось сохранить файл.");
            }
            $savedIds[] = (int)$savedId;
        }

        return $savedIds;
    }

    private static function logAudit(int $ticketId, int $actorId, string $action, string $oldValue, string $newValue): void
    {
        $auditIblockId = self::getIblockId(self::IBLOCK_AUDIT);
        if ($auditIblockId <= 0) {
            return;
        }

        if ($actorId <= 0) {
            $actorId = self::getCurrentUserId();
        }
        $ip = self::getClientIp();
        $el = new \CIBlockElement();
        $auditId = (int)$el->Add([
            "IBLOCK_ID" => $auditIblockId,
            "ACTIVE" => "Y",
            "NAME" => "Действие: " . $action,
        ]);
        if ($auditId > 0) {
            \CIBlockElement::SetPropertyValuesEx($auditId, $auditIblockId, [
                "TICKET_ID" => $ticketId,
                "ACTOR_ID" => $actorId,
                "ACTION_CODE" => $action,
                "OLD_VALUE" => $oldValue,
                "NEW_VALUE" => $newValue,
                "IP" => $ip,
            ]);
        }
    }

    private static function getCurrentUserId(): int
    {
        global $USER;

        $id = 0;
        if (is_object($USER) && method_exists($USER, "GetID")) {
            $id = (int)$USER->GetID();
        }
        if ($id > 0) {
            return $id;
        }

        if (class_exists("\Bitrix\Main\Engine\CurrentUser")) {
            $id = (int)\Bitrix\Main\Engine\CurrentUser::get()->getId();
        }

        return $id > 0 ? $id : 0;
    }

    private static function getClientIp(): string
    {
        $keys = ["HTTP_CF_CONNECTING_IP", "HTTP_X_REAL_IP", "HTTP_X_FORWARDED_FOR", "REMOTE_ADDR"];
        foreach ($keys as $key) {
            $value = trim((string)($_SERVER[$key] ?? ""));
            if ($value === "") {
                continue;
            }
            if ($key === "HTTP_X_FORWARDED_FOR" && strpos($value, ",") !== false) {
                $parts = explode(",", $value);
                $value = trim((string)$parts[0]);
            }
            return $value;
        }
        return "";
    }

    private static function sendStatusMail(int $ticketId, int $authorId, string $statusCode): void
    {
        $statusTitle = self::getStatuses()[$statusCode] ?? $statusCode;
        $ticketUrl = "https://" . $_SERVER["HTTP_HOST"] . "/cabinet/form/ticket.php?ID=" . $ticketId;
        $author = \CUser::GetByID($authorId)->Fetch();

        if (!empty($author["EMAIL"])) {
            \CEvent::SendImmediate("CABINET_TICKET_STATUS", SITE_ID, [
                "EMAIL_TO" => $author["EMAIL"],
                "TICKET_ID" => $ticketId,
                "STATUS" => $statusTitle,
                "TICKET_URL" => $ticketUrl,
            ]);
        }

        $admins = \CUser::GetList($by = "ID", $order = "ASC", ["GROUPS_ID" => [1], "ACTIVE" => "Y"], ["FIELDS" => ["ID", "EMAIL"]]);
        while ($admin = $admins->Fetch()) {
            if (empty($admin["EMAIL"])) {
                continue;
            }
            \CEvent::SendImmediate("CABINET_TICKET_STATUS", SITE_ID, [
                "EMAIL_TO" => $admin["EMAIL"],
                "TICKET_ID" => $ticketId,
                "STATUS" => $statusTitle,
                "TICKET_URL" => $ticketUrl,
            ]);
        }
    }

    public static function sendNewTicketMail(int $ticketId): void
    {
        $ticketUrl = "https://" . $_SERVER["HTTP_HOST"] . "/cabinet/form/ticket.php?ID=" . $ticketId;
        $admins = \CUser::GetList($by = "ID", $order = "ASC", ["GROUPS_ID" => [1], "ACTIVE" => "Y"], ["FIELDS" => ["ID", "EMAIL"]]);
        while ($admin = $admins->Fetch()) {
            if (empty($admin["EMAIL"])) {
                continue;
            }
            \CEvent::SendImmediate("CABINET_TICKET_NEW", SITE_ID, [
                "EMAIL_TO" => $admin["EMAIL"],
                "TICKET_ID" => $ticketId,
                "TICKET_URL" => $ticketUrl,
            ]);
        }
    }

    public static function sendAdminReplyMail(int $ticketId, int $authorId): void
    {
        $ticketUrl = "https://" . $_SERVER["HTTP_HOST"] . "/cabinet/form/ticket.php?ID=" . $ticketId;
        $author = \CUser::GetByID($authorId)->Fetch();
        if (empty($author["EMAIL"])) {
            return;
        }
        \CEvent::SendImmediate("CABINET_TICKET_REPLY", SITE_ID, [
            "EMAIL_TO" => $author["EMAIL"],
            "TICKET_ID" => $ticketId,
            "TICKET_URL" => $ticketUrl,
        ]);
    }
}
