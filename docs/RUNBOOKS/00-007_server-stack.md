# 00-007 — Что установить на сервер: nginx, PHP, MySQL

**Статус:** черновик · **Проверка:** на живом сайте — при первом реальном переезде · **Время:** ~20 мин

## Зачем это нужно

WordPress — это программа на PHP, которая хранит всё в базе данных, а отвечает на запросы через веб-сервер. Значит, на сервере нужны три вещи: веб-сервер (nginx), PHP (с PHP-FPM) и база (MariaDB/MySQL). Только потом можно ставить сам WordPress.

## Шаги (наведи на команду, чтобы скопировать)

| № | Команда | Что делает |
|---|---|---|
| 1 | `sudo apt update && sudo apt upgrade -y` | обновить список пакетов и систему |
| 2 | `sudo apt install nginx php-fpm php-mysql mariadb-server -y` | ставит веб-сервер, PHP и базу |
| 3 | `sudo mysql_secure_installation` | базовые настройки базы: убрать тестовую базу и лишних пользователей |
| 4 | `sudo mysql -e "CREATE DATABASE k2_wp DEFAULT CHARACTER SET utf8mb4; CREATE USER 'k2'@'localhost' IDENTIFIED BY 'пароль'; GRANT ALL ON k2_wp.* TO 'k2'@'localhost'; FLUSH PRIVILEGES;"` | создать базу и пользователя для WordPress |
| 5 | `sudo systemctl status nginx php8.3-fpm mariadb` | проверить, что все три службы активны |

> Версия PHP в названии пакета (`php8.3-fpm`) может быть другой — подставь то, что установилось.

## Как проверить

```bash
curl -I http://localhost
sudo ss -ltnp | grep -E ':80|:443'
```
Ожидаем `200` и заголовок с nginx; `ss` должен показать nginx на порту 80.


Потом — заходим на IP сервера в браузере: должна открыться страница nginx «Welcome».

## Если сайт не открывается снаружи

Смотри 00-008: порт 80 закрыт файрволом ufw — самая частая причина.

## Откат

`sudo apt remove nginx php-fpm php-mysql mariadb-server` — убрать поставленное (данные при этом лучше сначала сохранить).
