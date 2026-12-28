# Каталог канцтоваров

Версия с БД и авторизацией: https://rapid-jaguar-0798.a.tuna.free

GitHub Pages содержит страницу перехода в каталог: https://ilnwqvc.github.io/stationery-catalog/
Репозиторий: https://github.com/ilnwqvc/stationery-catalog
Для запуска сервера на компьютере открыть server/START-INTERNET.cmd и оставить окно открытым

Старая статическая версия сохранена в public/demo.html

В старой демоверсии данные сохраняются в localStorage браузера

В рабочей PHP-версии данные хранятся в SQLite на сервере и доступны после входа с любого компьютера

## Публикация

GitHub Actions публикует папку `public` из ветки `master` через workflow Publish Pages

После каждого push в ветку `master` workflow Deploy home PHP server обновляет PHP-сайт через локальный GitHub Runner
Проверки до обновления: синтаксис PHP, 16 unit-проверок и 24 интеграционные проверки на временной базе
После обновления проверяется HTTP-ответ страницы входа
Основной remote origin указывает на GitHub, старый репозиторий сохранен в remote gitverse

## Версия с БД и входом

Находится в папке [server](server/README.md): PHP + SQLite, регистрация и личные каталоги
Для запуска на своем компьютере открыть server/START.cmd
Для доступа из интернета подготовлена инструкция по Tuna в server/README.md
GitHub Pages выполняет только статический код, PHP-сайт запускается отдельно
