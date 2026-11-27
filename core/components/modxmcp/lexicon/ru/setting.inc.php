<?php
$_lang['setting_modxmcp.enabled'] = 'Включить MODX MCP';
$_lang['setting_modxmcp.enabled_desc'] = 'Глобально включает или отключает API-компонент MODX MCP. Если настройка выключена, все запросы к API будут отклоняться.';


$_lang['setting_modxmcp.service_user_id'] = 'ID сервисного пользователя';
$_lang['setting_modxmcp.service_user_id_desc'] = 'ID пользователя MODX, от имени которого MCP выполняет процессоры и административные действия. Учётная запись должна существовать, быть активной и иметь права MODX для этих операций. Учётной записи без sudo можно выдать эти права через политики доступа.';
$_lang['setting_modxmcp.disabled_groups'] = 'Отключённые группы MCP';
$_lang['setting_modxmcp.disabled_groups_desc'] = 'Список групп возможностей через запятую. Эти группы отключены для всех токенов сайта. Список доступных групп есть на главной странице modxMCP.';
$_lang['setting_modxmcp.max_read_bytes'] = 'Лимит чтения в байтах';
$_lang['setting_modxmcp.max_read_bytes_desc'] = 'Ограничивает объём чтения журналов и задаёт максимальный размер отдельного файла при поиске и построчном редактировании.';

$_lang['setting_modxmcp.debug'] = 'Режим отладки MCP';
$_lang['setting_modxmcp.debug_desc'] = 'Если включено, API будет возвращать подробности внутренних ошибок в ответе. В продакшене рекомендуется держать выключенным.';

$_lang['setting_modxmcp.max_payload_bytes'] = 'Максимальный размер payload';
$_lang['setting_modxmcp.max_payload_bytes_desc'] = 'Максимально допустимый размер JSON-запроса к API в байтах. Защищает компонент от слишком больших или ошибочных запросов.';

$_lang['setting_modxmcp.allow_root_filesystem_read'] = 'Разрешить чтение корневого Filesystem';
$_lang['setting_modxmcp.allow_root_filesystem_read_desc'] = 'Если включено, MCP сможет просматривать и читать файлы через корневой media source Filesystem. Лучше держать выключенной, если нужно только безопасное изучение кода компонентов.';

$_lang['setting_modxmcp.static_roots'] = 'Каталоги статических элементов';
$_lang['setting_modxmcp.static_roots_desc'] = 'Каталоги через запятую, где могут лежать файлы статических элементов ({base_path}, {core_path}, {assets_path} или пути от корня сайта; по умолчанию — весь сайт и core). Закрыты всегда, что бы здесь ни было: core/config, core/cache, core/packages, core/modxmcp-data, файлы с паролями и символические ссылки; собственный код MODX (core/model, manager, connectors…) можно читать, но не записывать.';

$_lang['setting_modxmcp.core_path'] = 'Путь к ядру';
$_lang['setting_modxmcp.core_path_desc'] = 'Путь в файловой системе к директории ядра компонента modxMCP. По умолчанию {core_path}components/modxmcp/.';

$_lang['area_modxmcp:main'] = 'modxMCP: Основное';
$_lang['area_modxmcp:limits'] = 'modxMCP: Лимиты';
$_lang['area_modxmcp:security'] = 'modxMCP: Безопасность';
$_lang['area_modxmcp:paths'] = 'modxMCP: Пути';

$_lang['setting_modxmcp.auto_static'] = 'Авто-статика элементов';
$_lang['setting_modxmcp.auto_static_desc'] = 'Если включено, создание/обновление через MCP переводит элементы из БД в файлы с уникальными именами внутри настроенного core_path/elements/ (штатное статическое хранение MODX, source=0). Уже статические элементы сохраняют свой путь и Media Source.';


$_lang['setting_modxmcp.allow_run_processor'] = 'Разрешить run_processor';
$_lang['setting_modxmcp.allow_run_processor_desc'] = 'Если включено, действие run_processor может выполнить ЛЮБОЙ процессор MODX напрямую. Мощный универсальный механизм — по умолчанию выключен. Предпочитайте специализированные действия, если они есть.';

$_lang['setting_modxmcp.allow_query_db'] = 'Разрешить query_db';
$_lang['setting_modxmcp.allow_query_db_desc'] = 'Если включено, токены с областью admin могут выполнять запросы SELECT к базе данных сайта в режиме только чтения инструментом modx_query_db. Таблицы с хешами паролей, хешами токенов и сессиями закрыты. По умолчанию выключено.';

$_lang['setting_modxmcp.allow_run'] = 'Разрешить run';
$_lang['setting_modxmcp.allow_run_desc'] = 'Если включено, токены с областью develop могут выполнять сниппеты, рендерить чанки и разбирать теги MODX инструментом modx_run. Код действительно выполняется: его изменения на сайте не попадают в журнал и не отменяются. По умолчанию выключено.';

$_lang['setting_modxmcp.max_response_bytes'] = 'Максимальный размер ответа';
$_lang['setting_modxmcp.max_response_bytes_desc'] = 'Лимит JSON-ответа в байтах (по умолчанию 4194304, минимум 1024). Превышение возвращает ошибку; действие к этому моменту могло выполниться. Проверьте статус запроса перед повтором.';

$_lang['setting_modxmcp.request_retention_seconds'] = 'Хранение результатов запросов';
$_lang['setting_modxmcp.request_retention_seconds_desc'] = 'Сколько секунд хранить ответы для повторов с тем же ID (по умолчанию 86400, минимум 60). После истечения срока ID остаётся занятым, чтобы повтор не выполнил действие снова. Журнал хранится в core/modxmcp-data/requests вне кеша и пакета компонента.';

$_lang['setting_modxmcp.trusted_proxies'] = 'Доверенные прокси';
$_lang['setting_modxmcp.trusted_proxies_desc'] = 'IP-адреса или диапазоны CIDR доверенных прокси через запятую (IPv4/IPv6). Только от этих адресов REMOTE_ADDR принимается одиночный X-Forwarded-Proto: https при включённом require_https. Пустой список — не доверять заголовку. Прокси должен заменять заголовок клиента, а REMOTE_ADDR должен содержать адрес самого прокси.';

$_lang['setting_modxmcp.require_https'] = 'Требовать HTTPS';
$_lang['setting_modxmcp.require_https_desc'] = 'Отклонять POST-запросы без HTTPS. Проверяется серверный признак HTTPS либо заголовок X-Forwarded-Proto от доверенного прокси. Для завершения TLS на прокси предварительно настройте trusted_proxies. По умолчанию выключено.';

$_lang['setting_modxmcp.allowed_ips'] = 'Разрешённые IP-адреса';
$_lang['setting_modxmcp.allowed_ips_desc'] = 'IP-адреса или диапазоны CIDR через запятую (IPv4/IPv6), проверяемые по REMOTE_ADDR. Пустой список разрешает все адреса. X-Forwarded-For не используется для авторизации, неверные правила игнорируются.';

$_lang['setting_modxmcp.allowed_origins'] = 'Разрешённые Origin';
$_lang['setting_modxmcp.allowed_origins_desc'] = 'Origin через запятую (например https://inspector.example.com), которые браузерный MCP-клиент может прислать в заголовке Origin, помимо адреса самого сайта. Запросы без Origin (консольные клиенты) не затрагиваются; любой другой Origin отклоняется с кодом 403. Пусто разрешает только сам сайт.';

$_lang['setting_modxmcp.lint_php'] = 'Проверять PHP перед сохранением';
$_lang['setting_modxmcp.lint_php_desc'] = 'Код сниппетов и плагинов проверяется на синтаксические ошибки до записи; так же проверяется Fenom в чанках и шаблонах, если установлен pdoTools. Код с ошибкой не сохраняется.';
$_lang['setting_modxmcp.history_track_manager'] = 'Записывать правки в админке в историю';
$_lang['setting_modxmcp.history_track_manager_desc'] = 'Изменения, которые люди вносят в админке MODX (сохранение и удаление ресурсов, элементов, пользователей и так далее), попадают в историю modxMCP с указанием автора и могут быть отменены. Нужен плагин modxMCP, который устанавливает пакет.';
$_lang['setting_modxmcp.history_max_blob_bytes'] = 'Максимальный размер снимка в журнале';
$_lang['setting_modxmcp.history_max_blob_bytes_desc'] = 'Изменение объекта, снимок которого больше этого размера (в байтах), выполняется, но не может быть отменено.';
$_lang['setting_modxmcp.history_retention_days'] = 'Срок хранения журнала в днях';
$_lang['setting_modxmcp.history_retention_days_desc'] = 'Удалять наборы изменений старше указанного числа дней при очистке во время записи, не чаще раза в час. По умолчанию 30. Значение 0 отключает ограничение по возрасту.';
$_lang['setting_modxmcp.history_max_bytes'] = 'Максимальный размер хранилища журнала';
$_lang['setting_modxmcp.history_max_bytes_desc'] = 'Лимит размера снимков в байтах (по умолчанию 209715200, 200 МБ). Очистка удаляет самые старые наборы, сохраняя последний; снимки без ссылок моложе часа защищены от удаления. Значение 0 отключает ограничение размера.';
