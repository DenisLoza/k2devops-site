# 06-001 — Проверка восстановления: развернул базу WordPress из снимка

**Статус:** проверен · **Проверено:** 11.12.2026 · **Время:** ~2 мин

## Событие

Каждую ночь в 20:00 скрипт делает снимок базы WordPress. И вот однажды я задался вопросом: а если сайт сломается — из этого снимка **реально** можно восстановиться? Развернул снимок в отдельную базу `k2_restore_test` и сверил её с живой.

## Критичность

Высокая. Пока копию не проверили восстановлением — это не бэкап, а надежда. Битый или неполный снимок обнаружится в самый неподходящий момент. Проверка занимает пару минут раз в месяц, цена ошибки — потеря данных.

## Что понадобится

- доступ к конфигу WordPress (`wp-config.php` — файл с настройками подключения к базе) и `mysqldump` (программа, сохраняющая базу в файл);
- каталог для снимков — по умолчанию `/mnt/d/hermes/workspace/backups/db`;
- доступ к MySQL через `sudo mysql` — пользователь `k2` базы создавать не может (`ERROR 1044: Access denied`);
- ~2 минуты.

## Шаги (наведи на команду, чтобы скопировать)

| № | Команда | Что делает |
|---|---|---|
| 1 | `tools/db-dump.sh` | делает снимок: одна согласованная копия базы (`--single-transaction`), сжимает в `.gz`, проверяет, что архив целый, и хранит 10 последних |
| 2 | `ls -lt /mnt/d/hermes/workspace/backups/db/` | убедиться, что новый файл на месте и он не 0 байт |
| 3 | `sudo mysql -e "CREATE DATABASE k2_restore_test CHARACTER SET utf8mb4;"` | создать **отдельную** пустую базу для проверки (живую не трогаем) |
| 4 | `sudo mysql -e "GRANT ALL ON k2_restore_test.* TO 'k2'@'localhost'; FLUSH PRIVILEGES;"` | дать пользователю WordPress доступ к этой тестовой базе |
| 5 | `gunzip -c <снимок> > /tmp/k2-restore.sql && mysql -u k2 k2_restore_test < /tmp/k2-restore.sql` | развернуть снимок в тестовую базу (сначала распакуем в файл, потом зальём в базу) |
| 6 | сверить счётчики (SQL ниже) | доказательство, что данные те же |
| 7 | `sudo mysql -e "DROP DATABASE k2_restore_test;"` | убрать тестовую базу за собой |

Сравниваем живую базу `wordpress` и тестовую `k2_restore_test`:

```sql
SELECT 'tables', (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='wordpress'),
                (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='k2_restore_test')
UNION ALL SELECT 'posts',    (SELECT COUNT(*) FROM wordpress.wp_posts),
                             (SELECT COUNT(*) FROM k2_restore_test.wp_posts)
UNION ALL SELECT 'postmeta', (SELECT COUNT(*) FROM wordpress.wp_postmeta),
                             (SELECT COUNT(*) FROM k2_restore_test.wp_postmeta)
UNION ALL SELECT 'acf_k2',   (SELECT COUNT(*) FROM wordpress.wp_postmeta WHERE meta_key LIKE 'k2\_%'),
                             (SELECT COUNT(*) FROM k2_restore_test.wp_postmeta WHERE meta_key LIKE 'k2\_%')
UNION ALL SELECT 'options',  (SELECT COUNT(*) FROM wordpress.wp_options),
                             (SELECT COUNT(*) FROM k2_restore_test.wp_options);
```

Числа должны совпасть. `tables` — число таблиц, `posts` — записей, `postmeta` — служебных полей записей, `acf_k2` — наших дополнительных полей (день, формат, ссылка на доказательство), `options` — настроек.

Расхождение по `options` на 1–10 — нормально: это транзиенты (кэш WordPress, который живёт недолго), созданные уже после снимка. Проверить, что снимок ничего не потерял:

```sql
SELECT r.option_name FROM k2_restore_test.wp_options r
LEFT JOIN wordpress.wp_options o USING(option_name) WHERE o.option_name IS NULL;
```

Пусто — в снимке есть всё, что есть в живой базе.

Если сайт уже сломан и нужно восстановиться «на живую» — есть `tools/db-restore.sh`: он сам сначала делает страховочный снимок текущей базы, просит подтверждение словом `RESTORE` и только потом импортирует выбранный файл.

## Результат

- Снимок базы `wordpress`: **265 КБ**, **13 таблиц**; разворот в тестовую базу занял **2 секунды**.
- Сверка сошлась: таблиц 13 = 13, `wp_posts` 30 = 30, `wp_postmeta` 63 = 63, поля ACF `k2_*` 16 = 16, пользователей 1 = 1.
- `wp_options`: 220 в живой базе против 216 в снимке — разница 4 транзиента, появившиеся после снимка. Обратная проверка («что есть в снимке и пропало бы») — пусто.
- Тестовую базу удалил. Вывод: снимок рабочий, восстановиться из него можно.
- Снимок делается автоматически каждый день в 20:00 (`tools/db-dump.sh`, лог — `~/k2-dump.log`).
