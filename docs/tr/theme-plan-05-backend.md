# План шага 5 — бэкенд `Core/Theme`

**Статус:** ~СДЕЛАНО~ — шаг 5 роудмапа [`theme-roadmap.md`](theme-roadmap.md), 2026-12-21.

**Реализация:** ~PHP~.

**Опираться на:** ~PHP~ — канон [`theme-system.md`](theme-system.md) (обязательно §7 модель темы и §9 контракт хранения), роудмап [`theme-roadmap.md`](theme-roadmap.md) (§0 решения, §2.4 хранение, §3 шаг 5, §5 гейты, §6 риски), [`php-coding-standards.md`](php-coding-standards.md), [`architecture.md`](architecture.md), [`TR.md`](TR.md), факты кода `Core/User`, `Core/SmartTable`, `Messages/Notes`, `Roleplay/Keyword`. ~НЕ ОСНОВА~ — `docs/specs/` без прямой ссылки; Vue-реализация `Core/UI/Theme` как источник бэкенд-контракта (она задаёт клиентское поведение, а не серверные таблицы и действия); черновой Vue-API тем, которого ещё нет (шаг 6).

Цель шага: реализовать серверную часть системы тем в новом модуле `Core/Theme` — три таблицы `user_theme`, `user_theme_preference`, `user_theme_page`, строгую валидацию seed-JSON, проверку владения ссылками `user-<id>`, лимит 20 тем, транзакционное удаление темы с очисткой ссылок, семь HTTP-действий `theme.*` с режимом «только свой аккаунт» и полный набор unit/HTTP/MySQL-тестов. Фронтенд в этот шаг не входит.

---

## 1. Границы шага

| Входит | Не входит |
|---|---|
| Модуль `Core/Theme`: `Table/`, `Schema/`, `Setup/`, `Value/`, `Dto/`, `Repository/`, `Service/`, `Container/`, `Interface/`, `Action/`, `module.config.php` | Vue/TS: API-клиент, моки, store, кэш по пользователю, UI профиля, редактор палитры, резолвер страниц (шаги 6–8) |
| Минимальное расширение `Core/SmartTable`: коллация колонки (`ColumnMeta`, `FieldSettings`, `StringField`, `ColumnSchema`) ради case-sensitive `page_key` | Смена коллации уже существующих колонок (ALTER/rebuild) |
| Три таблицы и их SmartTable-карты: `user_theme`, `user_theme_preference`, `user_theme_page` | Правки канона `theme-system.md`, роудмапа и `docs/tr/ui-system.md` |
| Seed-валидация, формат `theme_ref`/`page_key`, владение `user-<id>`, лимит 20, удаление со ссылками, last-write-wins | Публикация/обмен темами между пользователями, админские ключи и админский доступ к чужим темам |
| Семь действий `theme.*`, входные DTO, JSON-виды, коды ошибок | Новые права в `Core/User` и новые permission-ключи: доступ только «свой аккаунт» |
| Регистрация модуля: `composer.json`, `phpunit.xml.dist`, `architecture.md`, `tools/doc-index/generate.php`, `composer maps` | `draft-front_1.2ds/**` и `www/mifrial/modules/Cards/CardTable/**` — чужие изменения, только чтение |
| Unit-тесты и HTTP/MySQL-тесты | Полный прогон `bash tools/test-full.sh` без подтверждения пользователя |

Отдельно:

- Рабочее дерево содержит изменения параллельных сессий (в том числе `Cards/CardTable`) — план ничего в них не меняет.
- Тестовый MySQL на `127.0.0.1:3307` поднимает пользователь или окружение. Агент **не** запускает `www/mifrial/tools/test-mysql/up.sh`, не поднимает контейнер и не трогает dev-БД `powerscale`.
- `composer dump-autoload`, `composer maps`, `composer test:db` и `composer docs-map` в этом шаге (написание плана) не запускаются; они перечислены в §12 как гейт реализации.

---

## 2. Ключевые решения

1. **Отдельный Core-модуль, а не расширение `Core/User`.** `Core/Theme` получает собственные таблицы, порты, HTTP и тесты. `Core`-модули загружаются eager: `ApplicationFactory::boot()` вызывает `ModuleManager::loadCore()`, который сканирует `modules/Core/*/module.config.php`. Поэтому `config/modules.php` не меняется — там только ленивые слоты не-Core модулей.
2. **Три таблицы ровно по канону §9.1.** `mode` живёт только в seed-JSON, отдельной колонки нет. Флага `active` и мягкого удаления нет: тема удаляется физически.
3. **`theme_ref` — строка без FK.** Ссылка может указывать и на встроенную тему (реестр в коде), и на пользовательскую (`user-<id>`), поэтому FK на `user_theme` невозможен. Формат и владение проверяет сервис, а удаление темы чистит ссылки в одной транзакции.
4. **`user-<id>` — единственный формат пользовательской ссылки.** `<id>` парсится, тема загружается, владелец сравнивается с актором. Чужая или отсутствующая тема даёт `THEME_NOT_FOUND` (не раскрывать существование). Встроенные ключи — из константы пяти тем; неизвестный встроенный ключ при записи → `THEME_INVALID`, при чтении → «сброшено» (`null`/строка отброшена).
5. **Seed-валидация живёт в value-объекте `ThemeSeeds`.** `JsonField` используется без `IFieldHydrator`: ошибка seed принадлежит домену (`THEME_INVALID`), а не семейству `FIELD_*`, и валидация выполняется на границе DTO/сервиса. Это осознанный отказ от гидроратора, а не пропуск слоя.
6. **Hex нормализуется к верхнему регистру `#RRGGBB`.** Вход принимается в любом регистре (в том числе нижний из `<input type="color">`), хранится и отдаётся канонический вид из примера канона §9.3. Произвольные CSS-строки запрещены.
7. **Лимит 20 проверяется в транзакции перед вставкой.** Остаточная гонка двух параллельных create теоретически может дать 21 строку; это принято: данные косметические, канон требует last-write-wins и не требует разрешения сложных конфликтов. Уникальность названия защищена unique-индексом.
8. **Удаление темы — одна транзакция.** Сбросить `default_theme_ref` в `null`, удалить строки `user_theme_page` с этой ссылкой, удалить `user_theme`. Очистка ограничена `user_id` владельца, чтобы не коснуться чужого аккаунта даже при повреждённых данных.
9. **Preference и page пишутся upsert'ом без версий.** Нет `version`/`If-Match`: каждая операция безусловно перезаписывает, `updated_at` информационный. Это и есть last-write-wins канона §9.5.
10. **Набор ошибок модуля:** `THEME_INVALID`, `THEME_DUPLICATE`, `THEME_NOT_FOUND`, `THEME_LIMIT`, `THEME_CONFLICT`. Ошибки SmartTable мапятся в них в репозитории; `AUTH_REQUIRED` приходит из `IUserAccess`, `INVALID_PARAMS` — из binder'а Kernel.
11. **JSON-контракт фиксируется здесь.** Тема: `{id, ref, title, seeds, createdAt, updatedAt}`; состояние: `{themes, defaultThemeRef, pageThemes}`. `pageThemes` — JSON-объект `Record<pageKey, themeRef>` (через `JsonObject`, пустая карта кодируется как `{}`, не `[]`), потому что фронтовый `ThemeResolver` принимает `Record<string, string>`.
12. **Чтение санитизируется, но не пишется.** `getState` отбрасывает ссылки на неизвестные встроенные темы и на несуществующие/чужие пользовательские темы. Чтение ничего не исправляет в БД. Отдельная read-транзакция не нужна: санитайзер делает смешанное чтение безопасным.
13. **Проводка повторяет `Messages/Notes`/`Roleplay/Keyword`:** `ThemeContainer` без методов, публичный порт `IThemes`, `ThemeHttpService`, `ThemePortFactory` — единственное место чтения локатора, по фабрике на действие.
14. **Регистрация модуля полная, но без лишних точек.** `phpunit-db.xml.dist` не меняется: он уже отбирает `*MysqlTest.php` по всему `modules/`. Фронтенд-дерево `architecture.md` не меняется: в шаге 5 у `Core/Theme` нет Vue-модуля; модуль попадает в серверную прозу и список рёбер.

### Решения менеджера

- `pageThemes` в ответе `theme.getState` — карта `Record<pageKey, themeRef>`, не список.
- `theme.update` меняет и `title`, и `seeds`; переименование подчиняется unique в аккаунте.
- `title` темы ограничен 255 символами.
- Отдельный cap на число назначений по страницам не вводится.
- `page_key` сравнивается регистрозависимо (binary collation), см. §5.5.

---

## 3. Проверенные факты

### 3.1 Как устроен Core-модуль бэкенда

- `ApplicationFactory::boot()` (`modules/Core/Kernel/Service/ApplicationFactory.php`) собирает локатор и `ModuleManager`, затем `bindLoadedModules()` вызывает `loadCore()` для обычного boot и `loadAllFromDisk()` для `bootSetup()`.
- `ModuleManager::loadCore()` сканирует `modules/Core` и `requireModule` для каждого каталога с `module.config.php`. `module.config.php` объявляет `container`, `locator`, `setup`, `ports`, `routes`, `events`.
- `ModuleSetupCollector` читает ключ `setup` из конфига; `ModuleSetupRunner` открывает перечисленные карты через `ISmartTableGateway::open()->schema()` и выполняет `createTable()`/`updateTable()`.
- `RequestActor` (id, permission keys, bypass) лежит в `IRequestContext`; `IUserAccess::requireActor()` бросает `AUTH_REQUIRED`, если актора нет. `Core/Auth` объявляет `request_bind`; `Core/Theme` его не объявляет.
- `ActionParameterBinder` принимает ровно один `IActionInput` в `handle()` либо плоские скалярные параметры. Поддерживаются `int`, `float`, `string`, `bool`, `array`, backed enum и `OptionalValue`. Лишний ключ, отсутствие обязательного поля и неверный тип дают `INVALID_PARAMS`.
- `Application::dispatch()` выполняет действие без HTTP и CSRF; `csrf: true` живёт в карте маршрутов и проверяется на HTTP-entrypoint. Поэтому тест маршрутов проверяет метаданные, а dispatch-тесты CSRF не покрывают.

### 3.2 SmartTable и JSON

- `JsonField` (`modules/Core/SmartTable/Field/JsonField.php`) принимает `FieldSettings`, опциональный `IFieldHydrator` и `preserveObjectMaps`. Без гидроратора проверяется только JSON-совместимость и тип колонки `JSON`.
- `ReferenceField` (`.../Field/ReferenceField.php`) умеет `onDelete` `restrict|setNull|none|cascade`; `required`-ссылка допускает только `restrict`/`cascade`. `UserReferenceField` (`Core/User/Field/UserReferenceField.php`) — ссылка на `UserTable`, принимает `onDelete` третьим аргументом.
- Составной unique объявляется `defineUniqueKeys()`; одиночный unique — опцией `unique` поля. `UniqueKeyMap::normalizeTuple()` требует в кортеже минимум два поля, поэтому unique на одном `user_id` задаётся флагом поля.
- `IOpenedRecords` даёт `add`, `addMany`, `update`, `delete`, `getById`, `getList`, `getUnique`, `getFirst`, `aggregate`. Массового `updateWhere`/`deleteWhere` нет: чистка ссылок — выборка строк и удаление по одной в транзакции.
- `ISmartTableGateway::transaction(Closure $work)` отдаёт результат работы и откатывает при исключении.
- `ListQuery::MAX_LIMIT = 10000`; `AggregateQuery` ограничен 500 группами.
- `ColumnMeta` (`Dto/ColumnMeta.php`) знает только `sqlType` и `length`; `ColumnSchema::varcharColumn()` делает обычный `$blueprint->string($columnName, $length)`. Колоночной коллации в SmartTable сейчас нет — для case-sensitive `page_key` нужно минимальное расширение (§5.5).

### 3.3 Существующие аналоги

- `Core/User` — пример полного модуля: четыре карты, `UserSchema` со списком class-string, `UserModuleSetup`, `UserReferenceField` с `cascade`, `UserMysqlTables` для сноса FK-детей перед `DROP user`.
- `Messages/Notes` — пример компактного user-owned модуля: `NoteTable` с `UserReferenceField('author_id', …, 'cascade')`, `INotes`, `NoteHttpService`, `NoteViewAssembler`, `NotePortFactory`, 8 действий, `NotesMysqlTest` и `NotesHttpMysqlTest`. В `tearDown` заметка сносится, иначе FK на `user` мешает соседним наборам.
- `Roleplay/Keyword` — пример модуля с контейнером, фасадом, HTTP-сервисом и `KeywordPortBootTest`, который проверяет разрешение порта и наличие маршрута без MySQL.
- `Cards/CardSet` — пример `JsonField` с гидроратором (`CardDefinitionTable`, `CardFieldsHydrator`); в Theme гидроратор сознательно не повторяется (§6.5).

### 3.4 Тестовая инфраструктура

- `config/test.php`: БД `powerscale_test` на `127.0.0.1:3307` (порт можно переопределить `MIFRIAL_TEST_DB_PORT`).
- `tests/bootstrap.php`: после подключения к тестовой БД сносит все таблицы процесса и ставит маркер `TestDatabaseGuard`. Без маркера тестовые DROP/TRUNCATE падают.
- `MysqlSchemaFixture::prepareMysql()` + `MysqlSchemaRegistry` устанавливают схему группы один раз, `MysqlTableCleaner` очищает данные между тестами, `TestDatabaseGuard` не даёт уйти в dev-БД.
- `phpunit-db.xml.dist` отбирает `*MysqlTest.php` по всему `modules/`; `phpunit.xml.dist` содержит все suites, а `composer test:unit` фильтром исключает классы с `Mysql` в имени.
- Контейнер тестового MySQL поднимают через `www/mifrial/tools/test-mysql/up.sh`; в этой задаче его запускает пользователь/окружение, не агент.

---

## 4. Структура модуля и слои

```text
modules/Core/Theme/
├── Action/
│   ├── GetStateAction.php
│   ├── CreateThemeAction.php
│   ├── UpdateThemeAction.php
│   ├── DeleteThemeAction.php
│   ├── SetDefaultThemeAction.php
│   ├── SetPageThemeAction.php
│   └── ClearPageThemeAction.php
├── Constant/
│   ├── BuiltinThemeRefs.php
│   └── ThemeLimits.php
├── Container/ThemeContainer.php
├── Dto/
│   ├── Action/
│   │   ├── CreateThemeInput.php
│   │   ├── UpdateThemeInput.php
│   │   ├── DeleteThemeInput.php
│   │   ├── SetDefaultThemeInput.php
│   │   ├── SetPageThemeInput.php
│   │   └── ClearPageThemeInput.php
│   ├── NewTheme.php
│   ├── ThemePageRecord.php
│   ├── ThemePatch.php
│   ├── ThemeRecord.php
│   └── ThemeState.php
├── Enum/ThemeMode.php
├── Exception/
│   ├── ThemeException.php
│   ├── ThemeInvalidException.php
│   ├── ThemeDuplicateException.php
│   ├── ThemeNotFoundException.php
│   ├── ThemeLimitException.php
│   └── ThemeConflictException.php
├── Interface/
│   ├── Container/IThemeContainer.php
│   └── Service/IThemes.php
├── Repository/
│   ├── Support/ThemeWriteGuard.php
│   ├── ThemePageRepository.php
│   ├── ThemePreferenceRepository.php
│   └── ThemeRepository.php
├── Schema/ThemeSchema.php
├── Service/
│   ├── ThemeHttpService.php
│   ├── ThemePortFactory.php
│   ├── ThemeStateSanitizer.php
│   ├── Themes.php
│   └── ThemeViewAssembler.php
├── Setup/ThemeModuleSetup.php
├── Table/
│   ├── UserThemeTable.php
│   ├── UserThemePreferenceTable.php
│   └── UserThemePageTable.php
├── Value/
│   ├── ThemePageKey.php
│   ├── ThemeRef.php
│   ├── ThemeSeeds.php
│   └── ThemeTitle.php
├── module.config.php
└── tests/
    ├── Fixture/ThemeFixtures.php
    ├── ThemeDtoTest.php
    ├── ThemeHttpMysqlTest.php
    ├── ThemeModuleSetupTest.php
    ├── ThemeMysqlTest.php
    ├── ThemePageRepositoryTest.php
    ├── ThemePortBootTest.php
    ├── ThemeSeedsTest.php
    ├── ThemeStateSanitizerTest.php
    ├── ThemeTableTest.php
    ├── ThemeValuesTest.php
    └── ThemeViewAssemblerTest.php
```

Слои по [`php-coding-standards.md`](php-coding-standards.md):

| Каталог | Роль | Чего не делает |
|---|---|---|
| `Table/` | карты полей, unique-ключи | не знает Schema, SQL и HTTP |
| `Value/`, `Dto/`, `Enum/` | значения и DTO, `fromNormalized` | не знают Query Builder и репозиториев |
| `Repository/` | строки своих таблиц, маппинг ошибок строки | не порт соседа, не HTTP |
| `Schema/` | сверка своих карт с физикой | не порт соседа |
| `Setup/` | список карт для CLI setup | не data-шаги в этом заходе |
| `Service/` | сценарий модуля, HTTP-фасад, сборка | не имена колонок вместо домена; `Themes` не видит локатор |
| `Container/`, `Interface/` | порты контейнера и публичные контракты | контейнер не знает строку таблицы |
| `Action/` | `IActionHandler`, только вызов HTTP-сервиса | не знает `ActionResponse` |

Все PHP-файлы: `declare(strict_types=1);`, PHPDoc на русском у каждого типа и метода, `@param`/`@return`/`@throws`, порядок `__construct` → `public` → `protected` → `private`, только исключения `MifrialException`.

---

## 5. Схема БД

Все таблицы создаются SmartTable-картами. `id` — `IdField()` (INT AUTO_INCREMENT PK), моменты времени — `DateTimeField` (INT unix), `user_id` — `UserReferenceField(..., 'cascade')`.

### 5.1 `user_theme` (`UserThemeTable`)

| Колонка | Поле SmartTable | Настройки | Смысл |
|---|---|---|---|
| `id` | `IdField` | PK | id темы, он же `<id>` в `user-<id>` |
| `user_id` | `UserReferenceField` | required, `cascade` | владелец; удаление учётки удаляет темы |
| `title` | `StringField` | required, 255 | название темы, уникально в аккаунте |
| `seeds` | `JsonField` | required | `ThemeSeeds`: `schemaVersion`, `mode`, hex-цвета |
| `created_at` | `DateTimeField` | required, `DateTimeNow` | создание |
| `updated_at` | `DateTimeField` | required, `DateTimeNow` | последняя запись |

Составной unique: `(user_id, title)` → `user_theme_user_id_title_unq`.

### 5.2 `user_theme_preference` (`UserThemePreferenceTable`)

| Колонка | Поле SmartTable | Настройки | Смысл |
|---|---|---|---|
| `id` | `IdField` | PK | id строки |
| `user_id` | `UserReferenceField` | required, unique, `cascade` | одна строка на аккаунт |
| `default_theme_ref` | `StringField` | nullable, 64 | тема по умолчанию или `null` |
| `updated_at` | `DateTimeField` | required, `DateTimeNow` | последняя запись |

Одиночный unique: `user_id` через флаг `unique` (не `defineUniqueKeys`: кортеж из одного поля канон SmartTable не принимает). Индекс `user_theme_preference_user_id_unq`.

### 5.3 `user_theme_page` (`UserThemePageTable`)

| Колонка | Поле SmartTable | Настройки | Смысл |
|---|---|---|---|
| `id` | `IdField` | PK | id строки |
| `user_id` | `UserReferenceField` | required, `cascade` | владелец |
| `page_key` | `StringField` | required, 64 | `route.name` страницы |
| `theme_ref` | `StringField` | required, 64 | тема страницы |
| `updated_at` | `DateTimeField` | required, `DateTimeNow` | последняя запись |

Составной unique: `(user_id, page_key)` → `user_theme_page_user_id_page_key_unq`.

### 5.4 Инварианты и лимиты

- Внешние ключи: только `user_id → user.id` с `ON DELETE CASCADE` во всех трёх таблицах. На `theme_ref`/`default_theme_ref` FK нет (полиморфная ссылка).
- Unique `(user_id, title)` и `(user_id, page_key)` защищают дубли даже при гонке.
- Лимиты (`Constant/ThemeLimits.php`): `MAX_THEMES_PER_USER = 20`, `TITLE_MAX_LENGTH = 255`, `PAGE_KEY_MAX_LENGTH = 64`, `THEME_REF_MAX_LENGTH = 64`, `SEED_SCHEMA_VERSION = 1`, `THEME_LIST_LIMIT = 1000` (только чтение тем; максимум тем 20), `PAGE_READ_CHUNK = 10000` (размер страницы чтения `user_theme_page`, не cap), `UPSERT_ATTEMPTS = 3`.
- Лимит строк `user_theme_page` на аккаунт не вводится (решение менеджера): `findByUser`/`deleteByThemeRef` читают страницами (см. §7.6), поэтому фактического cap нет. Формат `page_key` ограничивает значения, но не их количество.
- `page_key` хранится с binary collation (`utf8mb4_bin`): `CardTable` и `cardtable` — разные значения в unique-индексе, `getUnique` и `deleteByPage` (см. §5.5). `title` остаётся в обычной коллации БД: «Foo»/«foo» считаются дублем названия. Все 87 текущих `route.name` проходят `^[A-Za-z][A-Za-z0-9]*$`, максимум 21 символ, поэтому 64 достаточно.

### 5.5 Case-sensitive `page_key`: минимальное расширение SmartTable

Колоночной коллации в SmartTable нет, а `WHERE page_key = ?` наследует коллацию колонки. Поэтому без расширения `setPageTheme('cardtable')` обновил бы строку `CardTable`, а `clearPageTheme('cardtable')` удалил бы её. Решение менеджера — case-sensitive `page_key`; реализуется binary-коллацией самой колонки.

Изменения `Core/SmartTable` (без новых модулей и без изменения `IOpenedSchema`):

| Файл | Изменение |
|---|---|
| `Dto/ColumnMeta.php` | третий необязательный параметр `?string $collation = null` (readonly); документация «коллация VARCHAR или null» |
| `Dto/FieldSettings.php` | опция `collation`, нормализация в `?string`, геттер `collation(): ?string` |
| `Field/StringField.php` | в конструкторе: если `collation` задан и не `^[a-z][a-z0-9_]*$` → `MapInvalidException`; `column()` отдаёт `new ColumnMeta('VARCHAR', $maxLength, $settings->collation())` |
| `Service/Schema/ColumnSchema.php` | в `varcharColumn()`: после `$blueprint->string(...)`, если `$columnMeta->collation !== null`, вызвать `$column->collation($columnMeta->collation)` |

Правила и границы:

- Коллация применяется при создании таблицы и добавлении отсутствующей колонки. Изменение коллации уже существующей колонки не входит: это потребовало бы ALTER/rebuild; у `user_theme_page` таблица новая.
- Коллация читается только для `VARCHAR`; на других типах опция игнорируется (и не документируется как поддерживаемая).
- `UserThemePageTable` объявляет `page_key` как `new StringField('page_key', FieldSettings::fromOptions(['required' => true, 'collation' => 'utf8mb4_bin']), 64)`.
- Публичность изменения SmartTable требует обновить его README/канон в том же шаге реализации.

Тесты расширения SmartTable:

- unit: `StringField` с коллацией → `ColumnMeta->collation`; невалидная коллация → `MAP_INVALID`; `ColumnSchema::defineColumn` на `Blueprint` ставит коллацию (рефлексия, как в `TableSchemaColumnTest`);
- MySQL: таблица с такой колонкой имеет `COLLATION_NAME = 'utf8mb4_bin'` в `information_schema.columns`; unique-индекс принимает `CardTable` и `cardtable` одновременно; `getUnique` по каждому значению возвращает свою строку; соседняя ci-колонка по-прежнему считает их дублем. Кейс живёт в новом `modules/Core/SmartTable/tests/ColumnCollationMysqlTest.php`, чтобы профильный фильтр `Collation` его действительно запускал.

---

## 6. SmartTable-определения и нормализаторы

### 6.1 Карты таблиц

```
UserThemeTable            → 'user_theme',             unique [['user_id', 'title']]
UserThemePreferenceTable  → 'user_theme_preference',   unique user_id (флаг поля)
UserThemePageTable        → 'user_theme_page',         unique [['user_id', 'page_key']]
```

- `user_theme.created_at`/`updated_at` и `updated_at` остальных таблиц имеют default `DateTimeNow::instance()`; сервис всё равно передаёт явный `DateTime::now()`, default — страховка.
- `seeds` не получает default: тема без seed невалидна.
- `default_theme_ref` не получает default: отсутствие строки и `null` в строке означают одно и то же — «темы по умолчанию нет».

### 6.2 Значения-нормализаторы

Это и есть «нормализаторы» шага из роудмапа: маленькие value-объекты с одной причиной меняться, а не отдельный сервис `*Normalizer`.

**`ThemeMode`** (`Enum/ThemeMode.php`): backed enum `light`/`dark`. Сравнение режима идёт через enum, в JSON пишется `->value`.

**`ThemeSeeds`** (`Value/ThemeSeeds.php`) — строгая форма объекта:

| Ключ | Обязателен | Правило |
|---|---|---|
| `schemaVersion` | да | int, ровно `ThemeLimits::SEED_SCHEMA_VERSION` (1) |
| `mode` | да | `light` или `dark` (`ThemeMode::tryFrom`) |
| `primary` | да | строка `#RRGGBB` |
| `surface` | да | строка `#RRGGBB` |
| `secondary` | нет | если ключ есть — строка `#RRGGBB`; `null` запрещён |
| `tint` | нет | если ключ есть — строка `#RRGGBB`; `null` запрещён |

Правила:

- вход — только ассоциативный PHP-массив (не `JsonObject`, не список: `array_is_list()` для непустого массива → `THEME_INVALID`; пустой массив доходит до проверки обязательных полей);
- белый список ключей: любой лишний ключ → `THEME_INVALID`;
- hex: `/^#[0-9a-fA-F]{6}$/`; нормализация к верхнему регистру; `#fff`, `#1234567`, `red`, не-строка запрещены;
- `toArray()` возвращает канонический порядок `schemaVersion, mode, primary, surface, secondary?, tint?`; отсутствующие опциональные ключи не пишутся;
- контраст/светлота здесь не проверяются: это работа компилятора фронтенда (§5 канона). Бэкенд проверяет только форму и безопасность (никаких произвольных CSS-строк).

**`ThemeRef`** (`Value/ThemeRef.php`) — ссылка на тему:

- встроенная: `^[a-z][a-z0-9-]*$`, длина ≤ 64; членство в `BuiltinThemeRefs::LIST` проверяют `Themes` и санитайзер, не само значение;
- префикс `user-` зарезервирован: всё, что начинается с `user-`, обязано быть `user-[1-9][0-9]*` и помещаться в int; `user-0`, `user-01`, `user-`, `user-1x` и переполнение int → `THEME_INVALID`;
- `system` зарезервирован и отвергается самим значением; `light`/`dark`/`guest`/`unknown-theme` проходят синтаксис встроенной ссылки, но отвергаются сервисом как неизвестные встроенные;
- `fromString()` бросает `THEME_INVALID`; `tryFromString()` возвращает `null` для чтения;
- геттеры: `toString()`, `isUser()`, `isBuiltIn()`, `getUserId(): ?int`.

**`ThemePageKey`** (`Value/ThemePageKey.php`): `^[A-Za-z][A-Za-z0-9]*$`, длина 1..64. Это формат `route.name`; `card-table`, `Card_Table`, `1Card`, пустая строка и >64 отвергаются. Как и у `ThemeRef`, есть `fromString()` (бросает) и `tryFromString()` (для чтения).

**`ThemeTitle`** (`Value/ThemeTitle.php`): строка, `trim`, `mb_strlen` 1..255.

**`BuiltinThemeRefs`** (`Constant/BuiltinThemeRefs.php`): `['fairy', 'shasui', 'ice-kingdom', 'gobus', 'orkhan']` плюс `contains(string): bool`. Список дублирует реестр фронтенда; канон §2.6/§7 владеет значением, тест пинит состав.

### 6.3 DTO строки

- `ThemeRecord::fromNormalized(array)`: полный набор `id, user_id, title, seeds, created_at, updated_at`; типы проверяются, `seeds` проходит `ThemeSeeds`; геттеры `getId`, `getUserId`, `getTitle`, `getSeeds`, `getRef() = 'user-<id>'`, `getCreatedAt`, `getUpdatedAt`. Публичного мешка ключей нет.
- `ThemePageRecord::fromNormalized(array)`: `id, user_id, page_key, theme_ref, updated_at`; `page_key` проходит `ThemePageKey`, `theme_ref` — `ThemeRef` (формат), `updated_at` — `DateTime`; геттеры `getId(): int`, `getUserId(): int`, `getPageKey(): string`, `getThemeRef(): string`, `getUpdatedAt(): DateTime`. Повреждённое значение в БД даёт `THEME_INVALID`, а не молчаливую строку.
- `ThemeState`: `array<int, ThemeRecord> $themes`, `?string $defaultThemeRef`, `array<int, ThemePageRecord> $pageThemes`.
- `NewTheme`: `ThemeTitle $title`, `ThemeSeeds $seeds`; `fromNormalized(mixed $values)` требует массив, проверяет `is_string(title)`/`is_array(seeds)` и наличие обоих ключей, иначе `THEME_INVALID` (не `TypeError`).
- `ThemePatch`: `?ThemeTitle $title`, `?ThemeSeeds $seeds`; `null` — «не менять»; `fromNormalized(mixed $values)` отвергает не-массив и мусорные типы через `THEME_INVALID`, есть `isEmpty()`. Пустой patch отвергается сервисом.
- `ThemeSeeds::fromNormalized(mixed $value)` также отвергает не-массив через `THEME_INVALID`, не `TypeError`.
- Запись в SmartTable получает только скаляры: `ThemeTitle::toString()` и `ThemeSeeds::toArray()`; value-объекты в `IOpenedRecords::add/update` не передаются.
- `ThemePreference` как отдельный Record не заводится: preference — одна nullable-строка, репозиторий отдаёт `?string`. Это KISS, а не пропуск смысла.

### 6.4 Входные DTO действий

| DTO | Поля |
|---|---|
| `CreateThemeInput` | `string $title`, `array $seeds` |
| `UpdateThemeInput` | `int $themeId`, `?string $title = null`, `?array $seeds = null` |
| `DeleteThemeInput` | `int $themeId` |
| `SetDefaultThemeInput` | `?string $themeRef` (ключ обязателен, значение может быть `null`) |
| `SetPageThemeInput` | `string $pageKey`, `string $themeRef` |
| `ClearPageThemeInput` | `string $pageKey` |

`theme.getState` не имеет входного DTO: `GetStateAction::handle(): array`.

### 6.5 Почему без `IFieldHydrator`

`JsonField` умеет гидроратор (`CardDefinitionTable` использует его для карты полей), но в Theme он не нужен:

- доменная ошибка seed должна быть `THEME_INVALID`, а исключение из `JsonField::hydrate()` пришло бы как полевая ошибка SmartTable и потребовало бы маппинга в репозитории;
- валидация уже стоит на двух границах: `NewTheme`/`ThemePatch` (HTTP-сценарий) и `ThemeRecord` (чтение строки);
- единственный писатель `seeds` — `ThemeRepository` этого же модуля, вызываемый только сервисом с проверенным значением.

Если позже понадобится защита JSON-колонки на уровне карты, гидроратор добавляется отдельной причиной меняться.

---

## 7. Сервисы и сценарии

### 7.1 Публичный фасад `IThemes`

```php
public function getState(RequestActor $actor): ThemeState;
public function add(RequestActor $actor, NewTheme $theme): ThemeRecord;
public function update(RequestActor $actor, int $themeId, ThemePatch $patch): ThemeRecord;
public function delete(RequestActor $actor, int $themeId): void;
public function setDefault(RequestActor $actor, ?string $themeRef): void;
public function setPageTheme(RequestActor $actor, string $pageKey, string $themeRef): void;
public function clearPageTheme(RequestActor $actor, string $pageKey): void;
```

`Themes` реализует интерфейс. Конструктор: `ISmartTableGateway $gateway`, `ThemeRepository`, `ThemePreferenceRepository`, `ThemePageRepository` (4 зависимости — ниже порога 6). Локатор в `Themes` не попадает.

### 7.2 Владение и ссылки

- `ThemeRepository::getOwned(int $themeId, int $userId): ThemeRecord` читает сырую строку по id; если строки нет или `(int) $row['user_id'] !== $userId` → `THEME_NOT_FOUND` ещё до `ThemeRecord::fromNormalized`. Чужой id не отличается от несуществующего.
- `Themes::resolveAssignableRef(RequestActor $actor, ?string $themeRef): ?string` (private):
  - `null` → `null` (снять тему по умолчанию);
  - `ThemeRef::fromString()` — формат;
  - `user-<id>` → `getOwned(id, actor.id)`; владелец другой/темы нет → `THEME_NOT_FOUND`;
  - встроенная → `BuiltinThemeRefs::contains()`; неизвестная → `THEME_INVALID`;
  - возвращает каноническую строку.
- Ни `hasBypass()`, ни permission-ключи не расширяют доступ: даже bypass работает только со своими строками («только свой аккаунт»). Это осознанное отличие от Notes, где bypass читает чужую заметку.
- Все выборки по preference/page фильтруются `user_id = actor.id`; `user_id` никогда не берётся из payload.

### 7.3 Лимит 20

```text
Themes::add:
  transaction:
    count = ThemeRepository::countByUser(actor.id)   // getList limit 1 countTotal
    if count >= 20 → THEME_LIMIT
    ThemeRepository::add(new, actor.id, now)
```

Удаление освобождает слот. Unique названия проверяется отдельно и даёт `THEME_DUPLICATE`.

### 7.4 Удаление темы со ссылками

```text
Themes::delete(actor, themeId):
  record = ThemeRepository::getOwned(themeId, actor.id)   // THEME_NOT_FOUND
  transaction:
    ThemePageRepository::deleteByThemeRef(actor.id, record.ref)
    ThemePreferenceRepository::clearRef(actor.id, record.ref)  // если default == ref → null
    ThemeRepository::delete(record.id)
```

Ссылки чистятся только у владельца. Если в БД осталась чужая ссылка на эту тему (повреждение), она останется, но `getState` её отбросит.

### 7.5 Last-write-wins

- Preference: `setDefault` делает upsert `user_theme_preference` по `user_id`; `null` при отсутствии строки — no-op.
- Page: `setPageTheme` делает upsert по `(user_id, page_key)`; повторная запись перезаписывает `theme_ref` и `updated_at`.
- Первый upsert (строки ещё нет) в редкой гонке двух запросов может получить unique-конфликт по `user_id`/`(user_id, page_key)`. Репозиторий делает до `UPSERT_ATTEMPTS` (3) попыток: перечитать строку и обновить её; только после этого — `THEME_CONFLICT`. Это сохраняет LWW вместо случайного `THEME_DUPLICATE`.
- `clearPageTheme` идемпотентен: нет строки — успех.
- Нет version-колонки, сравнения `updated_at` и ошибки конфликта. Каждая операция применяется целиком; порядок запросов определяет победителя.

### 7.6 Репозитории

| Репозиторий | Методы |
|---|---|
| `ThemeRepository` | `findByUser` (id ASC, `THEME_LIST_LIMIT`), `countByUser`, `getOwned`, `add`, `update`, `delete` |
| `ThemePreferenceRepository` | `findRef`, `save` (upsert), `clearRef` |
| `ThemePageRepository` | `findByUser` (page_key ASC, страницами), `set` (upsert), `deleteByPage`, `deleteByThemeRef` |

Общее:

- строки читаются через `getById`/`getList`/`getUnique`; фильтры и сортировки — только `ListQuery::fromOptions`;
- `findByUser` у `ThemePageRepository` читает `ListQuery` с `limit = PAGE_READ_CHUNK` и растёт `offset`, пока страница не станет короче лимита; `deleteByThemeRef` всегда читает offset 0 и удаляет, пока страница не пуста (иначе удаление сдвигает строки и часть пропускается). Фактического cap на page-назначения нет. Конструктор репозитория принимает `int $pageChunk = ThemeLimits::PAGE_READ_CHUNK`, чтобы unit-тест мог проверить пагинацию на маленьком размере;
- `ThemeWriteGuard::run(Closure)` мапит `UniqueConstraintException → THEME_DUPLICATE`, `RowNotFoundException → THEME_NOT_FOUND`, `ReferenceConstraintException`/`FieldRequiredException`/`FieldInvalidException`/`MapInvalidException → THEME_INVALID`;
- `deleteByThemeRef` удаляет строки пачками до пустого результата: массового delete в `IOpenedRecords` нет, а число page-строк не ограничено.

### 7.7 Чтение состояния и санитизация

```text
Themes::getState(actor):
  themes = ThemeRepository::findByUser(actor.id)          // ThemeRecord[]
  ownedRefs = { theme.ref: true }
  default = ThemeStateSanitizer::sanitizeDefaultRef(pref.findRef(actor.id), ownedRefs)
  pages = ThemeStateSanitizer::sanitizePageRecords(pageRepo.findByUser(actor.id), ownedRefs)
  return ThemeState(themes, default, pages)
```

`ThemeStateSanitizer`:

- `sanitizeDefaultRef(?string $ref, array $ownedRefs): ?string` — `ThemeRef::tryFromString` (битый формат отбрасывается); встроенная должна быть в `BuiltinThemeRefs`; пользовательская — в `$ownedRefs`; иначе `null`;
- `sanitizePageRecords(array $records, array $ownedRefs): array` — записи уже типизированы (`ThemePageKey`/`ThemeRef`); отбрасываются те, чей `theme_ref` не встроенный известный и не входит в `$ownedRefs`.

Запись на чтении не выполняется. Отдельная read-транзакция не нужна: если чтение темы и ссылок попало на разные моменты коммита, санитайзер всё равно не выдаст висячую ссылку.

---

## 8. HTTP API

### 8.1 Действия

Все маршруты объявляются в `module.config.php` с `csrf: true`. В каждом сценарии первым вызывается `IUserAccess::requireActor()`.

| Action | Вход | Сервис | Успешный `data` |
|---|---|---|---|
| `theme.getState` | — | `getState` | `{themes, defaultThemeRef, pageThemes}` |
| `theme.create` | `title`, `seeds` | `add` | тема |
| `theme.update` | `themeId`, `title?`, `seeds?` | `update` | тема |
| `theme.delete` | `themeId` | `delete` | `{deleted: true, themeRef: 'user-<id>'}` |
| `theme.setDefault` | `themeRef` (string или null) | `setDefault` | `{defaultThemeRef: <ref|null>}` |
| `theme.setPageTheme` | `pageKey`, `themeRef` | `setPageTheme` | `{pageKey, themeRef}` |
| `theme.clearPageTheme` | `pageKey` | `clearPageTheme` | `{pageKey, cleared: true}` |

Классы действий: `GetStateAction`, `CreateThemeAction`, `UpdateThemeAction`, `DeleteThemeAction`, `SetDefaultThemeAction`, `SetPageThemeAction`, `ClearPageThemeAction`; каждый реализует `IActionHandler` и только вызывает свой метод `ThemeHttpService`.

### 8.2 JSON темы

```json
{
  "id": 12,
  "ref": "user-12",
  "title": "Моя тема",
  "seeds": {
    "schemaVersion": 1,
    "mode": "light",
    "primary": "#BD1577",
    "surface": "#FDF2F8",
    "secondary": "#7B4BB7",
    "tint": "#F9DCEC"
  },
  "createdAt": 1766000000,
  "updatedAt": 1766000000
}
```

- `id` нужен для `update`/`delete`; `ref` — для назначений.
- `seeds` отдаётся в каноническом порядке и верхнем регистре hex.
- `createdAt`/`updatedAt` — unix int, как в Notes/Chat.

### 8.3 JSON состояния

```json
{
  "themes": [],
  "defaultThemeRef": null,
  "pageThemes": {}
}
```

С назначениями:

```json
{
  "themes": [],
  "defaultThemeRef": "fairy",
  "pageThemes": {
    "CardTable": "orkhan",
    "UserProfile": "user-12"
  }
}
```

- `themes` — только пользовательские темы актора (встроенные знает фронтенд), порядок `id ASC`.
- `pageThemes` — всегда JSON-объект. В PHP это `JsonObject`, поэтому пустая карта кодируется `{}`, а не `[]`. Порядок ключей — `page_key ASC`.
- `defaultThemeRef` может быть встроенной темой, `user-<id>` или `null`.

### 8.4 Ошибки

| Код | Когда | HTTP |
|---|---|---|
| `AUTH_REQUIRED` | нет актора сессии | 400 |
| `INVALID_PARAMS` | binder: пропущено обязательное поле, лишний top-level ключ, неверный тип | 400 |
| `THEME_INVALID` | неверный seed, title, pageKey, формат ref, неизвестная встроенная тема, пустой patch | 400 |
| `THEME_DUPLICATE` | нарушен unique `(user_id, title)` | 400 |
| `THEME_NOT_FOUND` | темы нет, она чужая, `user-<id>` не существует или принадлежит другому | 400 |
| `THEME_LIMIT` | 21-я тема аккаунта | 400 |
| `THEME_CONFLICT` | upsert preference/page не удался после `UPSERT_ATTEMPTS` попыток (гонка) | 400 |
| `CSRF` | неверный CSRF-токен на HTTP-entrypoint (`ActionResponse::fail('CSRF', …)`) | 403 |
| `INTERNAL` | непойманный throwable | 500 |

`ThemeException` наследует `ActionException`; наследники: `ThemeInvalidException`, `ThemeDuplicateException`, `ThemeNotFoundException`, `ThemeLimitException`, `ThemeConflictException`.

### 8.5 CSRF и права

- `csrf: true` у всех семи маршрутов; проверка выполняется HTTP-слоем, не `Application::dispatch` и не сервисом.
- Единственная проверка прав — `requireActor()`: данные принадлежат актору. Ключи вроде `theme.view`/`theme.edit` не вводятся; админский доступ к чужим темам не входит в первый этап (канон §9.2).
- `user_id` не принимается ни в одном payload; он всегда берётся из `RequestActor`.

---

## 9. Регистрация модуля

| Точка | Изменение | Проверка |
|---|---|---|
| `www/mifrial/composer.json` → `autoload.psr-4` | `"Mifrial\\Core\\Theme\\": "modules/Core/Theme/"` | `composer dump-autoload` |
| `www/mifrial/composer.json` → `autoload.exclude-from-classmap` | `/modules/Core/Theme/tests/` | `composer dump-autoload` |
| `www/mifrial/composer.json` → `autoload-dev.psr-4` | `"Mifrial\\Core\\Theme\\Tests\\": "modules/Core/Theme/tests/"` | `composer dump-autoload` |
| `www/mifrial/phpunit.xml.dist` | suite `theme` → `modules/Core/Theme/tests` | `php vendor/bin/phpunit --testsuite theme` |
| `www/mifrial/phpunit-db.xml.dist` | **без изменений**: `*MysqlTest.php` уже отбирается по `modules/` | `--filter 'Theme|Collation'` |
| `www/mifrial/config/modules.php` | **без изменений**: Core eager, `loadCore()` найдёт модуль сам | boot-тест |
| `docs/tr/architecture.md` | серверная проза: `Core/Theme` и его таблицы; список рёбер: `Theme → SmartTable + User (IUserAccess)`; фронтенд-дерево не меняется (Vue-модуля в шаге нет) | ручное ревью |
| `www/mifrial/tools/doc-index/generate.php` | `'theme' => 'Core/Theme'` в `MODULE_SLUGS` | `composer docs-check` |
| `composer maps` | обновляет `docs/tr/doc-index.md/json`, `docs/tr/module-map.json`, `module-map/index.md` и создаёт `module-map/Core/Theme.md` | `composer maps-check` |

Порядок: сначала код и тесты, затем `composer dump-autoload`, затем `composer maps` в безопасный момент (doc-index может быть занят параллельной сессией), затем `composer maps-check`.

---

## 10. Тесты

### 10.1 Unit (без MySQL)

| Файл | Кейсы |
|---|---|
| `ThemeSeedsTest` | полный seed нормализуется; минимальный без `secondary`/`tint`; нижний hex → верхний; лишний ключ; отсутствие каждого обязательного; `schemaVersion` 2/`"1"`/`null`; `mode` `system`/`Light`/`null`; битый hex (`#fff`, `red`, `#12345g`, int, null); не-массив, список, пустой массив; `secondary: null` отвергается; `toArray` не содержит отсутствующих опциональных ключей |
| `ThemeValuesTest` | `ThemeRef`: пять встроенных, `user-1`/`user-999`, отказ `user-0`, `user-01`, `user-`, `user-1x`, `user-999999999999999999999` (переполнение int), `system`, `Fairy`, >64; `light`/`dark`/`unknown-theme` синтаксически проходят как встроенные (их отказ проверяют `Themes` и `ThemeStateSanitizerTest`); `ThemePageKey`: `CardTable`/`UserProfile` ок, `card-table`/`Card_Table`/`1Card`/пусто/>64 нет; `ThemeTitle`: trim, пусто, >255, UTF-8; `ThemeMode` только light/dark |
| `ThemeDtoTest` | `NewTheme` требует title+seeds; `ThemePatch` пустой/только title/только seeds/оба; `null` = не менять; `fromNormalized('x')`/`fromNormalized(null)` у `NewTheme`/`ThemePatch`/`ThemeSeeds` → `THEME_INVALID`, не `TypeError`; `ThemeRecord` и `ThemePageRecord` собираются из полного набора и падают на неполном/битом; запись в SmartTable получает скаляры (`toString()`/`toArray()`) |
| `ThemeTableTest` | имена трёх таблиц; в `user_theme` нет колонки `mode`; `user_theme` unique `[['user_id','title']]`; preference `user_id` unique, `default_theme_ref` nullable; page unique `[['user_id','page_key']]`, `page_key` с коллацией `utf8mb4_bin`; `user_id` — reference на `user` с `cascade`; `seeds` — тип `json` |
| `ThemeStateSanitizerTest` | известная встроенная остаётся; неизвестная встроенная (`light`, `unknown-theme`) → null/отброшена; своя `user-<id>` остаётся; чужая/несуществующая → null/отброшена; битый формат `defaultThemeRef` не бросает, а отбрасывается |
| `ThemeViewAssemblerTest` | JSON темы: точные ключи, `ref`, unix-времена, seed в каноническом виде; state: `themes`, `defaultThemeRef`, `pageThemes` как `JsonObject`; пустая карта кодирует `{}`; порядок страниц |
| `ThemeModuleSetupTest` | `ThemeSchema::getTableClasses()` = три карты в порядке установки `user_theme`, `user_theme_preference`, `user_theme_page`; `ThemeModuleSetup` отдаёт тот же список и `[]` data-шагов |
| `ThemePortBootTest` | `ApplicationFactory::boot()` разрешает `IThemeContainer`, `IThemes` и `ThemeHttpService`; в маршрутах есть все семь `theme.*`; у каждого `csrf === true`; нет `theme.get`/`theme.list` |
| `ThemePageRepositoryTest` | `findByUser` с mock `IOpenedRecords` и `pageChunk = 2`: две страницы (2 + 1 строка), затем остановка; `deleteByThemeRef` удаляет строки пачками до пустой; три unique-конфликта upsert'а подряд → `THEME_CONFLICT` |

### 10.2 HTTP/MySQL (`*MysqlTest.php`, нужен контейнер)

`ThemeMysqlTest` (фасад + репозитории, `setUp`: boot → `prepareMysql($connection, 'theme', ['user', 'user_theme', 'user_theme_preference', 'user_theme_page'], install)`):

В обоих MySQL-классах `tearDown` сносит **таблицы**, а не строки: для `user_theme_page`, `user_theme_preference`, `user_theme` по очереди `schema()->exists()` → `schema()->deleteTable()`. Удаление только строк оставило бы FK на `user`, и `UserMysqlTables::drop` упал бы на `DROP user`.

1. create: запись, `ref = user-<id>`, seed round-trip, `createdAt = updatedAt`, state содержит тему.
2. Владение: Bob не видит тему Alice в `getState`, не может её update/delete → `THEME_NOT_FOUND`; state Bob пуст.
3. Уникальность: тот же title у другого пользователя ок; у того же → `THEME_DUPLICATE`.
4. Лимит: 20 тем ок, 21-я → `THEME_LIMIT`; после удаления одной создание снова ок.
5. `setDefault`: своя тема, встроенная, `null`; состояние отражает; неизвестная встроенная (`light`, `unknown-theme`) → `THEME_INVALID`; чужая `user-<id>` → `THEME_NOT_FOUND`.
6. `setPageTheme`/`clearPageTheme`: вставка, повторный вызов обновляет, очистка идемпотентна; невалидный `pageKey` → `THEME_INVALID`; чужой ref → `THEME_NOT_FOUND`; state-карта.
7. Case-sensitive страницы: `setPageTheme('CardTable')` и `setPageTheme('cardtable')` создают две строки; `clearPageTheme('cardtable')` не удаляет `CardTable`.
8. Удаление со ссылками: default и страница указывают на тему → после delete тема исчезла, default `null`, строки страниц удалены.
9. Каскад: удалить строку `user` через `IOpenedRecords` → все три таблицы пусты.
10. Невалидный seed через фасад → `THEME_INVALID`, строки нет.
11. Last-write-wins: default A → B, страница A → B; итог B.
12. Чтение санитизирует висячие ссылки: записать напрямую в preference `user-999`/`unknown-theme`, в page — `user-999`/`unknown-theme` (формат валиден) → state отдаёт только известное/своё; битый формат в page — отдельный кейс `THEME_INVALID`.
13. Seed round-trip: сравнение семантическое (MySQL JSON может переставить ключи), `toArray()` снова канонический.
14. Bypass не расширяет доступ: актор Alice с `hasBypass = true` не видит и не меняет тему Bob.
15. Rename/пустой patch/дубль: `title A → B` ок; пустой patch → `THEME_INVALID`; rename на занятый title → `THEME_DUPLICATE`.

`ThemeHttpMysqlTest` (`ApplicationFactory::boot` + `dispatch`, как `NotesHttpMysqlTest`; `tearDown` — те же три `deleteTable()`):

1. Без актора все семь действий → `AUTH_REQUIRED`. Payload'ы валидны по binder'у, иначе раньше сработает `INVALID_PARAMS`: `getState` — `null`; `create` — `{title, seeds}` с валидным seed; `update` — `{themeId: 1, title: 'T'}`; `delete` — `{themeId: 1}`; `setDefault` — `{themeRef: null}`; `setPageTheme` — `{pageKey: 'CardTable', themeRef: 'orkhan'}`; `clearPageTheme` — `{pageKey: 'CardTable'}`.
2. Полный цикл: create → getState → setDefault → setPageTheme → update → clearPageTheme → delete → getState; проверить формы ответов.
3. Cross-user: Bob не может update/delete тему Alice (`THEME_NOT_FOUND`), не может назначить её в default/page; state Bob не меняется.
4. Ошибки seed: лишний ключ, неверный mode, битый hex, отсутствие поля → `THEME_INVALID`; лишний top-level ключ → `INVALID_PARAMS`.
5. Ошибки типов: `seeds` строкой, `themeId` строкой, `themeRef` числом → `INVALID_PARAMS`.
6. `pageKey`: валидный, невалидный, отсутствующий.
7. `setDefault`: встроенная, `user-<id>`, `null`; `themeRef` отсутствует → `INVALID_PARAMS`; `light`/`unknown-theme` → `THEME_INVALID`.
8. Лимит через HTTP: 20 create, 21-й → `THEME_LIMIT`.
9. Дубль title через HTTP → `THEME_DUPLICATE`.
10. `getState` отдаёт только свои темы и санитизированную карту.
11. Rename/пустой patch/дубль: rename ок; пустой patch → `THEME_INVALID`; rename на занятый title → `THEME_DUPLICATE`.
12. Case-sensitive страницы через HTTP: `CardTable` и `cardtable` в state обе; `clearPageTheme('cardtable')` оставляет `CardTable`.
13. Bypass не расширяет доступ: `setActor($alice, true)` не даёт update/delete темы Bob и не показывает её в state.

### 10.3 Окружение MySQL

- Unit-тесты (§10.1) и `composer test:unit` работают без MySQL.
- `ThemeMysqlTest` и `ThemeHttpMysqlTest` требуют контейнер на `127.0.0.1:3307`. Его поднимает пользователь/окружение; агент `up.sh` не запускает.
- Если базы нет, существующий паттерн `MysqlSchemaFixture`/`NotesHttpMysqlTest` помечает тесты `markTestSkipped`. Пропуск **не** считается зелёным гейтом: нужно сообщить пользователю и дождаться поднятого контейнера.
- `tests/bootstrap.php` сносит все таблицы тестовой БД на старте процесса; dev-БД `powerscale` не затрагивается.
- Не запускать два PHPUnit одновременно: общая БД `powerscale_test`.

---

## 11. Чеклист реализации

- [ ] Создать `modules/Core/Theme` и неймспейс `Mifrial\Core\Theme`.
- [ ] SmartTable-расширение коллации (§5.5): `ColumnMeta`, `FieldSettings`, `StringField`, `ColumnSchema` + unit/MySQL-тесты; `page_key` с `utf8mb4_bin`.
- [ ] `Table/UserThemeTable.php`, `UserThemePreferenceTable.php`, `UserThemePageTable.php` с unique-ключами и `cascade`.
- [ ] `Schema/ThemeSchema.php` (три `IOpenedSchema`, список class-string, `install()`) и `Setup/ThemeModuleSetup.php` (карты + пустые data-шаги).
- [ ] `Value/ThemeSeeds.php`, `ThemeRef.php`, `ThemePageKey.php`, `ThemeTitle.php`, `Enum/ThemeMode.php`, `Constant/ThemeLimits.php`, `BuiltinThemeRefs.php`.
- [ ] `Dto/ThemeRecord.php`, `ThemePageRecord.php`, `ThemeState.php`, `NewTheme.php`, `ThemePatch.php` и шесть action-input DTO.
- [ ] `Exception/ThemeException.php` и пять наследников.
- [ ] `Repository/ThemeRepository.php`, `ThemePreferenceRepository.php`, `ThemePageRepository.php`, `Support/ThemeWriteGuard.php`.
- [ ] `Service/Themes.php`, `ThemeStateSanitizer.php`, `ThemeViewAssembler.php`, `ThemeHttpService.php`, `ThemePortFactory.php`.
- [ ] `Container/ThemeContainer.php`, `Interface/Container/IThemeContainer.php`, `Interface/Service/IThemes.php`.
- [ ] Семь `Action/*` и `module.config.php` с портами и маршрутами `csrf: true`.
- [ ] `composer.json` (PSR-4, classmap-exclude, autoload-dev) → `composer dump-autoload`.
- [ ] `phpunit.xml.dist` suite `theme`.
- [ ] `architecture.md`: серверная проза и ребро `Theme → SmartTable + User (IUserAccess)`; фронтенд-дерево без изменений.
- [ ] `tools/doc-index/generate.php`: `'theme' => 'Core/Theme'`.
- [ ] Unit-тесты §10.1, включая `ThemePageRepositoryTest`.
- [ ] `ThemeMysqlTest`, `ThemeHttpMysqlTest` §10.2 (включая case-sensitive страницы и bypass).
- [ ] `composer maps` в безопасный момент → `composer maps-check`.
- [ ] Записать в ledger менеджера отложенные изменения doc-index/канона, если они заняты параллельной сессией.

---

## 12. Проверки

Из `www/mifrial`:

```bash
composer dump-autoload
composer stan
composer test:unit
composer cs-check
composer maps && composer maps-check
```

MySQL-полоса (нужен контейнер `127.0.0.1:3307`, который поднимает пользователь/окружение):

```bash
php vendor/bin/phpunit --no-coverage -c phpunit-db.xml.dist --filter 'Theme|Collation'
# либо один модуль целиком (unit + MySQL в одном процессе):
php vendor/bin/phpunit --no-coverage --testsuite theme
```

- `composer test:unit` и `--testsuite theme` не запускать одновременно с другим PHPUnit.
- `composer test:db` без фильтра гоняет все MySQL-тесты репозитория; для шага достаточно профильного `--filter 'Theme|Collation'` (Theme + коллация SmartTable), полный прогон — по решению пользователя.
- Полный `bash tools/test-full.sh` самостоятельно не запускается; после ручной проверки пользователя — по его подтверждению.

---

## 13. Риски

1. **Дублирование списка встроенных тем и `schemaVersion`** между фронтендом и бэкендом. Митигация: канон §2.6/§7 владеет значениями; unit-тест пинит пять ключей и версию 1; при добавлении темы правятся оба стека.
2. **Гонка лимита 20.** Count и insert в одной транзакции не сериализуются без блокировки строки user; теоретически возможна 21-я тема. Принято: косметические данные, last-write-wins; unique title защищён.
3. **Расширение SmartTable ради binary collation.** `ColumnMeta`/`FieldSettings`/`StringField`/`ColumnSchema` меняются публично; уже существующие колонки не мигрируют автоматически (смена коллации требует ALTER/rebuild). Для новой `user_theme_page` это не проблема; расширение покрывается unit- и MySQL-тестами. `page_key` case-sensitive, `title` остаётся регистронезависимым.
4. **Порядок ключей MySQL JSON.** JSON-колонка может нормализовать порядок; тесты сравнивают семантически, а ассемблер всегда отдаёт канонический порядок.
5. **Пустая карта `pageThemes`.** Без `JsonObject` она станет `[]`; контракт требует `{}`. Тест на пустое состояние обязателен.
6. **Утечка FK в соседние тесты.** Таблицы Theme ссылаются на `user`; Theme-тесты обязаны сносить **таблицы** в `tearDown` (как Notes), иначе `UserMysqlTables::drop` упадёт на `DROP user`. При падении процесса `tests/bootstrap.php` всё равно пересоздаёт БД.
7. **`theme_ref` без FK.** Возможны висячие ссылки при ошибке в коде; их ловит санитайзер чтения и транзакционная чистка. Чужие ссылки не удаляются.
8. **doc-index занят параллельной сессией.** `composer maps` запускать только в безопасный момент; иначе `maps-check` красный не из-за Theme. Не «чинить» чужие документы.
9. **MySQL недоступен.** MySQL-тесты пропускаются, и прогон выглядит зелёным; фиксировать пропуски в отчёте и не считать гейт пройденным.
10. **Неограниченное число page-строк.** Cap не вводится по решению менеджера (§2); чтение и удаление идут страницами, поэтому объём не ломает выборку.
11. **Повреждённые значения в БД.** `ThemeRecord`/`ThemePageRecord` строгие: битый JSON в `user_theme.seeds`, невалидный `page_key` или `theme_ref` дадут `THEME_INVALID` на весь `getState`. Штатно это невозможно (пишет только валидирующий сервис), поэтому считается сигналом бага, а не сценарием отката.

---

## 14. Открытые вопросы

Нет.
