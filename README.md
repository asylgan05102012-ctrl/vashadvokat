# vash-advokat-moskva.ru

Файлы сайта лежат в папке `public_html/`. Хостинг: Timeweb (`vh474.timeweb.ru`).

## Как это работает

- **Выгрузка на хостинг**: любые изменения в `public_html/`, отправленные в ветку `main`, автоматически загружаются на сервер. Загружаются только изменённые файлы. Запустить вручную: вкладка **Actions** → «Выгрузка на хостинг» → **Run workflow**.
- **Загрузка с хостинга**: забирает текущие файлы с сервера в `public_html/` и делает коммит. Запускается только вручную: **Actions** → «Загрузка с хостинга» → **Run workflow**.

Файлы с паролями (`wp-config.php`, `.env`, `config.php`, `.htpasswd`) не скачиваются в репозиторий и не перезаписываются на сервере.

## Настройка (один раз)

В репозитории: **Settings → Secrets and variables → Actions → New repository secret**:

| Имя | Значение |
|---|---|
| `SSH_PASSWORD` | пароль аккаунта Timeweb (SSH/FTP) |

Если папка сайта на сервере называется не `vash-advokat-moskva.ru/public_html`, поменяйте `REMOTE_DIR` в обоих файлах в `.github/workflows/`.
