# vash-advokat-moskva.ru

Файлы сайта лежат в папке `public_html/`. Хостинг: Timeweb (`vh474.timeweb.ru`).

## Как это работает

- **Выгрузка на хостинг**: любые изменения в `public_html/`, отправленные в ветку `main`, автоматически загружаются на сервер. Загружаются только изменённые файлы. Запустить вручную: вкладка **Actions** → «Выгрузка на хостинг» → **Run workflow**.
- **Загрузка с хостинга**: забирает текущие файлы с сервера в `public_html/` и делает коммит. Запускается только вручную: **Actions** → «Загрузка с хостинга» → **Run workflow**.

Сайт работает на 1С-Битрикс. В репозитории хранится только то, что правят руками: файлы страниц, `local/`, `bitrix/templates/` и `bitrix/php_interface/`. Ядро `bitrix/` и папка `upload/` остаются только на сервере, их обновляет сам Битрикс.

Файлы с паролями (`dbconn.php`, `.settings.php`, `.htpasswd`, `.env`) не скачиваются в репозиторий и не перезаписываются на сервере.

## Настройка (один раз)

В репозитории: **Settings → Secrets and variables → Actions → New repository secret**:

| Имя | Значение |
|---|---|
| `SSH_PASSWORD` | пароль аккаунта Timeweb (SSH/FTP) |

Если папка сайта на сервере называется не `vash-advokat-moskva.ru/public_html`, поменяйте `REMOTE_DIR` в обоих файлах в `.github/workflows/`.

## SEO

Все SEO-настройки собраны в `public_html/bitrix/php_interface/seo/config.php`:
данные организации для микроразметки, метатеги ключевых страниц, редиректы, демо-страницы (410) и закрытые от индексации разделы.

- `bitrix/php_interface/seo/seo.php` — модуль: title/description с гео, canonical, Open Graph, JSON-LD (LegalService, Attorney, Service, Article, FAQPage, BreadcrumbList), lazy-загрузка картинок.
- `seo-sitemap.php` — автоматическая карта сайта, доступна по `/sitemap.xml`.
- `robots.txt`, `llms.txt` — правила для поисковиков и ИИ-ассистентов.
