# Архитектура PowerScale

**Статус:** текущий канон, 2026-08-30.

## Как читать

Источники имеют такой приоритет:

1. код и тесты;
2. локальные правила стека:
   - PHP: [`php-coding-standards.md`](php-coding-standards.md), ссылка на него также есть в корневом `AGENTS.md`;
   - Vue/TypeScript: `draft-front_1.2ds/frontend-rules.md`;
3. решения из [`decisions.md`](decisions.md);
4. исторический ТР и спеки.

`OPEN` — неподтверждённый серверный контракт. `DEFERRED` — сознательно отложенное решение. Этот документ не план реализации.

Правила разработки бэкенда и фронтенда не смешиваются в одном файле.
Файл правил соответствующего стека должен быть доступен без загрузки всего
ТР и использоваться как единый источник для повседневной разработки.
PHP дополнительно фиксирует KISS, SOLID, DRY и разделение слоёв в
[`php-coding-standards.md`](php-coding-standards.md).

## Контракт фундамента сервера

Публичный корень сайта — `www/`. `www/index.html` является entrypoint
клиентского приложения, если фронтенд собирается как SPA. `mifrial/init.php`
является чистым bootstrap приложения и не обрабатывает HTTP-запросы.
API-запросы входят через `mifrial/API/action.php`; отдельный SSE-транспорт
имеет собственный entrypoint рядом с ним (`API/chat-sync.php`,
`API/game-sync.php`). Не-JSON границы тоже отдельные: `API/file-upload.php`
(`multipart/form-data`, ответ — обычный JSON-конверт) и `API/file-get.php`
(байты, голые статусы). Внутренние файлы `mifrial` закрыты от прямого доступа
Apache, кроме разрешённых API entrypoint’ов.

Модули сервера двухуровневые: `Namespace/ModuleName`. PHP-неймспейс Kernel —
`Mifrial\Core\Kernel`. `ModuleManager`: `includeModule` возвращает `false`, если модуля нет; `requireModule` бросает `ModuleManagerException`. Сразу грузится только `Core/*` через `requireModule`. Записи `config/modules.php` → `lazy`: слот локатора; `boot()` дополнительно читает их `module.config.php` (маршруты в `getRoutes()`), контейнер — при первом `get` или первом action модуля. `module.config.php` объявляет `container`, `locator`, `ports`, `routes` и `events`. Дубль кода action или кривой `handler` — исключение при загрузке модуля.

Исключения `ModuleManager` наследуют общего родителя с `getModuleKey()` (`group/name`). Интерфейс PHP зеркалит путь класса: `Service/Application.php` → `Interface/Service/IApplication.php`, `Container/KernelContainer.php` → `Interface/Container/IKernelContainer.php`. Контейнер модуля — не сервис: он лежит в `Container/`, а не в `Service/`. Префикс `I` у интерфейса допустим; однобуквенные и сокращённые имена параметров (`$l`, `$c`) запрещены.

На фронте — общий локатор `set`/`get`/`reset` из `Core/Engine`; каждый модуль отдаёт `registerXApi(impl)` и `getXApi(): IXApi` (`DEC-064`).

### PHP: локатор, контейнер модуля, фабрика (`DEC-070`)

Цепочка: **локатор → контейнер модуля → фабрика → сервис.**

- **Kernel / Application** — composition root: `ApplicationFactory::boot` создаёт локатор и `ModuleManager` через `new`. Entrypoint (`API/action.php`) получает `Application` и вызывает `handle`. Модули `Application` не получают.
- **ModuleManager** — загрузка модулей с диска. Не держит локатор и не регистрирует сервисы. `getContainer($group, $name)` зовут только `boot`/диспетчер; сосед пишет `$serviceLocator->get(IXxxContainer::class)`.
- **Локатор** — каталог контейнеров. Для ещё не собранного модуля в каталоге лежит слот (фабрика), не экземпляр. Первый `get` собирает контейнер и запоминает его. Слоты вешает `boot` из `config/modules.php` (`lazy`) и из `locator` уже загруженных `Core/*`.
- **Контейнер модуля Kernel (`IKernelContainer`)** — порты модуля Kernel (ping). Не диспетчер и не менеджер модулей.
- **Фабрика** — единственное место `new` и `get` чужого контейнера из локатора. Сервис в рантайме не зовёт локатор.
- **Подмена:** `override` до первого `get` порта, затем freeze контейнера и локатора (`set` снаружи запрещён; во время разрешения ленивого слота допустимы алиасы `locator` из конфига модуля).
- **OPEN:** публикация `IDispatcher` / `IModuleManager` для чужих модулей — когда появится потребитель.

Мешок строк на каждый репозиторий и `ServiceLocator::get('Core.Kernel.Ping')` — не канон. Прикладной код не вызывает `getModuleContainer('Core', 'User')`.

### Quality markers для PHP (`DEC-071`)

Форматтер автоматически исправляет только безопасные формальные изменения. Отдельный quality-анализатор обязан сигнализировать об архитектурных и complexity-проблемах ошибкой; эти ошибки не маскируются глобальными исключениями.

Начальные маркеры:

- больше трёх `return`;
- больше 30 строк в методе;
- Cognitive Complexity больше 8;
- Cyclomatic Complexity больше 8;
- вложенность больше трёх уровней;
- больше трёх логических связей в одном условии.

Маркер является поводом пересмотреть функцию, а не автоматическим запретом на конкретную конструкцию. Агент сначала пытается исправить очевидную проблему: декомпозировать метод, вынести фабрику или валидатор, упростить условие. Если после анализа функция обоснованно должна остаться сложной, агент сообщает причину и запрашивает разрешение на локальное точечное исключение. Глобальные отключения правил запрещены.

### PHP-правила (`DEC-072`)

Единый нормативный документ для PHP находится в
[`php-coding-standards.md`](php-coding-standards.md). Корневой `AGENTS.md`
ссылается на тот же документ, чтобы правила были доступны агенту и
разработчику при работе с бэкендом. Здесь не дублируются детали PHPDoc
типов и методов, порядка методов и class quality markers.

Прочитанная строка модуля — Record с геттерами смысла (`getId`, `isBypass`), не ассоциативный мешок. New/Patch — карта присутствующих ключей для insert/update SmartTable. JSON HTTP — отдельный маппинг (`DEC-079`).

На фронте JSDoc обязателен у объявления `class`; у функций вне `.vue` —
по возможности, не гейт (`DEC-077`). PHPDoc методов и типов — отдельное
правило бэкенда.

Конвейер запроса:

```text
запрос → маршрутизация action → CSRF (если не csrf:false) → request_bind (актор сессии, если модуль заявил) → биндинг handle → данные или ActionException → ActionResponse
```

`runAction` на фронте передаёт JSON-объект. Диспетчер сопоставляет ключи объекта либо с именами параметров `handle` (скаляры, `array`, backed enum), либо с именами параметров конструктора единственного `IActionInput`. Имя параметра `handle(UpdateUserInput $input)` не является ключом JSON: тело остаётся плоским `{id, name, …}`. Типы скаляров — `int`, `float`, `string`, `bool`, `array`, backed enum. Лишние ключи, отсутствие обязательного поля и несовпадение типа дают `INVALID_PARAMS`. `null` допустим только у `?T`. Поля `OptionalValue` отличают отсутствие ключа (`absent`) от JSON `null` (у `OptionalString` — `present(null)`; у `OptionalBool`/`OptionalArray` — `INVALID_PARAMS`). Сервисы и Kernel `DateTime` в `handle` не передаются — только через конструктор обработчика. Общий `handle(mixed $payload)` не является контрактом.

`handle` возвращает данные успеха (`array` / скаляр / `null`). Диспетчер оборачивает их в `ActionResponse::ok`. Доменная ошибка — `ActionException` с машиночитаемым кодом; диспетчер собирает `fail`. Стек такого отказа всегда пишется в `ILogger`; в JSON он попадает только при `debug`. Класс Action не знает про `ActionResponse`. Непойманный throwable на HTTP-границе — `INTERNAL` (при `debug` в `local.php` — класс, message и trace в JSON) и запись в `ILogger` (таблица `log` модуля Logger, `error_log` при сбое). Trace в обоих каналах — стек верхнего throwable и цепочка `previous`. CSRF: кука `csrf-token` и заголовок `X-CSRF-Token`. HTTP: 200 успех, 400 доменные/`INVALID_*`/`UNKNOWN_ACTION`, 403 CSRF, 500 INTERNAL; не 401.

Cookie ответа: порт `IRequestContext` (extra Kernel, как `IRuntimeConfig`). `Application::handle` сбрасывает контекст и копирует входящие cookie; модули кладут исходящие в очередь, не вызывая `setcookie`. `ResponseEmitter` шлёт `Set-Cookie` до JSON. `dispatch()` без HTTP входящие cookie не подставляет. Актор сессии — тот же контекст; модуль с ключом `request_bind` кладёт снимок до dispatch ([`user-plan-03-http.md`](user-plan-03-http.md)). Kernel не импортирует Auth.

`main.ts` регистрирует mock или боевые API и инициализирует CSRF. `HttpClient` берёт CSRF-токен через callback и шлёт его на запросы, меняющие состояние. `runAction` кодирует имя действия и возвращает типизированный конверт ответа или ошибки. Живой поток (чат, потом сцена) — не action: `Engine.openSse` GET `${baseUrl}/chat/sync` (cookie, без CSRF, без `ActionResponse`); контракт кадра — [`chat-plan-03.md`](chat-plan-03.md) §9; код Vue — [`chat-plan-04.md`](chat-plan-04.md).

## Контракт SmartTable (`DEC-078`)

Полный канон: [`smarttable.md`](smarttable.md). Нарезка: [`smarttable-roadmap.md`](smarttable-roadmap.md).

SmartTable — единственная серверная абстракция доступа к данным. Репозиторий не вызывает SQL, Eloquent и Query/Schema Illuminate. Внутри `Core/SmartTable` — `illuminate/database` (Connection, Query Builder, Schema), без фреймворка Laravel. `multiple` и `linkset` хранятся доп. таблицей значений; hop в getList — только `reference` ([`smarttable-plan-20-linkset.md`](smarttable-plan-20-linkset.md)). Тегированный кэш `getList` — требование v1. Runtime-создание таблиц/полей с нашими типами — требование v1. Админский UI — после Auth. Версионность строк — не оболочка SmartTable; модуль [`versioning-roadmap.md`](versioning-roadmap.md) (`DEC-080`).

Фабрика прикладного модуля открывает таблицу через контейнер SmartTable: PHP-класс — `ISmartTableGateway::open` (class-string), таблица из словаря — `ITableCatalog::openByName`. Не строковый ключ локатора. `open` отдаёт сумку `IOpenedTable`: `schema()` — DDL (`createTable` / `updateTable` / `forceUpdateTable` / `deleteTable`), `records()` — строки (`add` / `getList` / `getUnique` / `aggregate` / …). Репозиторий получает `records()`, класс схемы — `schema()`; сосед прикладного модуля не зовёт `open`. Гидраторы — конфиг модуля SmartTable. Установка/обновление набора модулей (граф DDL, CLI) — Kernel, не SmartTable ([`kernel-plan-01-setup.md`](kernel-plan-01-setup.md)). Журнал аудита — не этот контур.

Журнал сервера — таблица SmartTable; файл/`error_log` — запасной путь. Basic принят: прикладные модули ходят только через порты SmartTable.

## EventManager (sync MVP реализован, async DEFERRED)

`Core/Event` — отдельный backend Core-модуль для process-local runtime delivery:

- публичный порт `IEventManager` предоставляет `on`/`off`/`fire`;
- listeners выполняются синхронно, с priority/FIFO и token subscription;
- payload проходит через read-only `IEventPayload`;
- `EventResult` агрегирует errors, warnings и output payloads;
- event identity использует полный формат
  `ModuleGroup\ModuleName.Subject::LifecycleOperation`;
- модуль не знает SmartTable, Mail, Agent, Logger, HTTP или SSE;
- persistent async queue, `afterCommit`, outbox и DB-driven registrations —
  `DEFERRED`, не часть sync MVP.

Канонический implementation plan:
[`../specs/event-manager-backend-plan.md`](../specs/event-manager-backend-plan.md).

Остальные контракты из наследия §2 / волны 1, для которых нет реализации,
остаются отдельными требованиями:

- детальная иерархия доменных ошибок поверх `ActionException` (базовый контракт — DEC-075);
- SmartTable fluent `query()` для сложных случаев (не v1).

## Границы модулей

Frontend построен как оболочка (shell) и прикладные модули:

```text
Core
├── Engine
├── UI
├── Auth
├── User
└── Logger
Library
└── Asset
Messages
├── Chat
└── Notifications
Roleplay
├── Home
├── Keyword
├── Mechanic
├── Rule
├── RuleSpace
├── Character
├── Bestiary
└── Game
Cards
├── Card
├── CardSet
├── CardDeck
├── CardTable
└── CardRules
```

PHP (не фронтовое дерево), лениво: **`Library/Asset`** — библиотека ассетов редакторов, отдельная группа `Library`, не Core. Владеет коллекциями и общей/личной частью поверх `Core/File`; превью строит через `Core/Image` при создании и data-шаге. Назначения объявляют потребители (`Roleplay/Scene` — `decor` и `terrain`). Vue-папка — `Library/Asset` (диалог, поле выбора, API). Планы — [`asset-library-plan-01.md`](asset-library-plan-01.md), [`asset-library-plan-02-previews.md`](asset-library-plan-02-previews.md). **`Roleplay/Bestiary`** — хранилище существ (шаблонов бойцов) с личной, общей и игровой частями; строит лист через Character, Game читает существо через публичный порт ([`bestiary-concept.md`](bestiary-concept.md)). Паки существ группируют шаблоны по разделам и имеют вариации под пространство/ревизию ([`bestiary-plan-06.md`](bestiary-plan-06.md)); игра подключает вариации ([`bestiary-plan-07.md`](bestiary-plan-07.md)). **`Versioning/Space`** — репозиторий одной сущности с пространствами и ревизиями. Нарезка — [`versioning-roadmap.md`](versioning-roadmap.md). Vue-модуля Versioning нет, пока нет второго UI-потребителя. **`Roleplay/Keyword`**, **`Roleplay/Mechanic`**, **`Roleplay/Rule`**, **`Roleplay/RuleSpace`**, **`Roleplay/Lore`** — отдельные lazy-слоты; нарезка — [`rule-roadmap.md`](rule-roadmap.md). PHP RuleSpace → `IRules` + sidecar ST, не SQL кластера и не `openCluster`. Продуктовый UI — `Roleplay/RuleSpace`. Vue Keyword — папка `Roleplay/Keyword` ([`keyword-plan-03.md`](keyword-plan-03.md)). Vue Mechanic — папка `Roleplay/Mechanic` ([`mechanic-plan-03.md`](mechanic-plan-03.md)).

### Поверхность

Чужой модуль может импортировать `init.ts` (фасады `get*` / `register*` и узкий композабл-фасад), `Dto/` / `Interface/` / `Enum/`, `Constant/` / `Value/`, `Mock`, `routes` (`DEC-082`). Динамический `import()` чужого `Component/**/*.vue` разрешён; статический импорт `Component/` — нет.

Чужой модуль не импортирует: `Service/`, `Store/`, `Page/`, `Composables/`, `Utils/`. Из `init` нельзя реэкспортировать `useXxxStore()`.

Исключения: `Core/Engine` и `Core/UI` открыты целиком; Engine не импортирует UI. Auth и User — как прикладные модули. Между модулями можно импортировать только mock-фикстуры. `src/shell/`, `src/router/`, `main.ts` — корень сборки; прикладные модули не импортируют shell.

Типы не сваливать в баррель `init`. Файлов `index.ts` с реэкспортом всего модуля нет.

Pinia только внутри своего модуля, не в ServiceLocator. В конструктор сервиса передаётся порт; стор читает адаптер того же модуля. Страницы и свой стор модуля могут вызывать `getXxxApi()` из публичного `init` разрешённого ребра. Классы в `Service/` не обращаются к локатору и не вызывают `getXxxApi` (`DEC-064`, `DEC-065`). Регистрация `register*` в `init` остаётся. Внедрение через конструктор не требуется у Engine и UI. Home не имеет доменных классов в `Service/` — constructor DI там не применяется.

Auth зависит от User: после входа и выхода Auth вызывает фасад User. User не импортирует Auth. Выход из сессии — в shell. «Кто я» в прикладных модулях — текущий пользователь из User.

Хост плагинов (Chat, реестры User) не импортирует доноров; донор вызывает `register*` хоста.

### Разрешённые рёбра

«Публично» = `init` / `Dto` / `Interface` / `Enum` / `Mock` / `routes` / `Constant` / `Value`; не `Store`; `Component` — только динамический `.vue`.

- Engine — никого вне себя
- UI → Engine
- Auth → Engine, UI, User (публично)
- User → Engine, UI (не Auth; хост плагинов прав, профиля, админки и секций `/users/:id/edit`)
- Logger → Engine, UI, User (плагин админки). PHP: SmartTable + `IUserAccess` ([`logger-plan-04-view.md`](logger-plan-04-view.md)). Не Auth. UI ↛ Logger.
- Chat → Engine, UI, User (публично). Не Roleplay, не Notifications, не Auth
- Notifications → Engine, UI, User (публично). Не Chat, не Roleplay, не Auth
- Home → Engine, UI, User, Notifications (публично). Не Auth
- Общий id секции меню принадлежит модулю-владельцу секции и импортируется из его `Constant/Navigation`. `Roleplay/Home` — владелец id и объекта секции меню `roleplay`; `RuleSpace`, `Lore`, `Character`, `Game`, `Bestiary`, `Map`, `Scene` → `Roleplay/Home` (публично только `Constant/Navigation/ROLEPLAY_MENU_SECTION_ID`, не `init`/`Service`/`Component`), `Home` эти модули не импортирует
- Keyword → Engine, UI, User (плагин админки). PHP: SmartTable + `IUserAccess` ([`keyword-plan-02.md`](keyword-plan-02.md)). Vue: папка `Roleplay/Keyword` ([`keyword-plan-03.md`](keyword-plan-03.md)). Не Rule/RuleSpace/Character/Game. Не Versioning
- Mechanic → Engine, UI, User (плагин админки, как Keyword). PHP: SmartTable + `IUserAccess` ([`mechanic-plan-02.md`](mechanic-plan-02.md)). Не Rule/Keyword/RuleSpace/Character/Game. Не Versioning. PHP-хендлеры Engine — OPEN. Vue: папка `Roleplay/Mechanic` ([`mechanic-plan-03.md`](mechanic-plan-03.md)).
- Rule → Engine, UI, User (плагин), Chat (плагин), Keyword, Mechanic (публично). Не RuleSpace/Character/Game. Не Notifications. Не Versioning. `spaceId` и ревизия — проп, роут или ключ inject; RuleSpace только `provide`
- RuleSpace → Engine, UI, User, Rule, Keyword, Mechanic (публично). Не Character/Game. Не Notifications. PHP-оператор → `IRules` + sidecar; не SQL карт `rule*` кластера; PHP RuleSpace ↛ Keyword; PHP RuleSpace ↛ Mechanic; Vue ↛ Versioning
- Character → Engine, UI, User, Rule, RuleSpace, Keyword, Mechanic, Chat (плагин), Notes (плагин), Notifications (публично, отправка), Standee (публично, фасад каталога моделек). Не Game, не Bestiary. Не Versioning
- Bestiary → Engine, UI, User, Character (публично), RuleSpace (публично, только выбор и проверка пространства/ревизии вариации пака). PHP: SmartTable, Kernel, User, Character, `IRuleSpaces` (только интерфейс, не таблицы и сервисы RuleSpace). Не Game. Унаследованные пересечения B2/B3/B5 — `IGameContainer` в `BestiaryPortFactory` ради собственного порта `IBestiaryGameScope` и `getGameApi()` в двух Vue-компонентах бестиария — технический долг, не расширять
- Game → Engine, UI, User, Rule, RuleSpace, Character, Keyword, Mechanic, Chat (плагин), Notes (плагин), Notifications (публично, отправка), Bestiary (публично). Не Versioning
- Lore → Engine, UI, User (публично), Keyword (публично), Rule и RuleSpace (публично, только выбор правил для ссылок), Messages/Inline (публично: чип статьи и источник ссылок). PHP: SmartTable + `IUserAccess`/`IUserAccounts`/`IKeywords`; Rule/RuleSpace не импортирует. Не Character/Game/Chat/Notes
- Messages/Inline → Engine, UI. Доменных модулей не знает: рендереры и источники токенов регистрируют потребители. Chat реэкспортирует его публичный API
- Messages/Notes → Engine, UI, User, Inline. Хосты регистрируют себя через `registerNoteHost`; модуль не знает доменных модулей и не проверяет доступ к сущности
- Library/Asset → Engine, UI, User, Core/File (публично). PHP: SmartTable, User, File, Kernel. Не Roleplay: коллекции объявляют потребители. Vue: диалог, поле выбора и HTTP-транспорт ([`asset-library-plan-01.md`](asset-library-plan-01.md))
- Roleplay/Scene → Library/Asset (публично, порт коллекций `IAssetCollections`; поле ассета — динамический `Component/*.vue`). Каталог моделек сцена не импортирует: только порт `ISceneStandeeCatalog`, адаптер регистрирует `main.ts`
- Standee → Engine, Scene (публично: `Dto`/`Enum`/`Interface`). PHP-модуль — `Roleplay/Standee` ([`character-plan-15-modelki-baza-standee.md`](character-plan-15-modelki-baza-standee.md)). Vue-модуль отдаёт каталог через `init.ts`: `Character` видит только фасад, `Scene` — только порт
- Card → Engine, UI, User (публично), Core/File (публичные порты), Messages/Inline (публичный `init`). Владелец `CARDS_MENU_SECTION_ID`, секции `cards`, админ-вкладки `cardRulesets` и публичного порта `ICardHtmlSanitizer` (через `ICardContainer`); других модулей Cards не импортирует
- CardSet → Card (публично: Dto/Enum/Constant/Interface/init, в т.ч. `ICardHtmlSanitizer`), Engine, UI, User (публично), Core/File (публичные порты), Messages/Inline (публичный `init`)
- CardDeck → Card, CardSet, Engine, UI, User
- CardTable → Card, CardSet, CardDeck, Engine, UI, User, Core/File, Messages/Chat (плагин: `init`/`registerChatType`/`registerAttachmentProcessor`/`ChatThread`)
- CardRules → Card (публично: `IRuleSetManifests`, `ICardHtmlSanitizer`), Engine, UI, User, Messages/Inline; публичный пункт `cardRules` в `cards`, админ-вклад `cardRulesAdmin`/маршрут `/admin/card-guide` (право `cardRules.manage`), страница `/cards/rules` (гость)
- Карточные модули импортируют id секции `cards` только из `Cards/Card/Constant/Navigation/CARDS_MENU_SECTION_ID` (секцию создаёт `Cards/Card`); импорт внутренностей `Roleplay/*` запрещён; `CardSet`/`CardRules` не импортируют `Card/Service/*` — только публичные порты из `Card/Interface/Service` через `ICardContainer`

### Долг кода (CODE_GAP, не реализация)

Это нарушение канона в текущем дереве, не норма.

Поверхность модулей и locator закрыты этапами 6b–8. Линтер `powerscale/no-foreign-module-internals` держит чужие внутренности. Текущих CODE_GAP дерева Vue нет: Keyword и Mechanic — отдельные папки ([`keyword-plan-03.md`](keyword-plan-03.md), [`mechanic-plan-03.md`](mechanic-plan-03.md)).

## Слои фронтенда

- `.vue` — UI и состояние отображения;
- доменная логика — в `Service/` и `Value/`;
- транспортные API регистрируются через ServiceLocator;
- сторы хранят состояние и не заменяют доменные сервисы;
- DTO и string-literal enum — в типовых слоях;
- хосты вроде Chat и профиля принимают непрозрачные контракты плагинов и не импортируют доноров.

Сервисы и моки — один контракт. Глубокое клонирование — `structuredClone`, если среда это позволяет.

## Анатомия модуля фронтенда

В каждом модуле: `Interface/` — контракты сервисов; `Dto/` — данные и дискриминированные объединения; `Enum/` — плоские string-literal union; `Service/` — доменные классы; `Constant/` — справочники; `Component/` — Vue; `Mock/`, `Utils/`, `Store/`, `Page/`, `__tests__/`. В корне модуля из файлов — только публичные `init.ts` и `routes.ts`.

`Core/Engine` владеет `HttpClient`, `CsrfApi`, `Engine`, `ActionResponse`, `useAbortable` и размерными значениями. `Core/UI` — SmartGrid, FilterBar, реестр левого меню (`init.ts`: `registerMenuSection` / `registerMenuItem` / вклады актора) и общие композаблы. `Core/User` — профиль, группы, права и ключи админ-консоли (`isAdmin`); пункты sidebar кладут модули в Core/UI. Смена актора (`currentUserSessionService`) запускает вклады меню. `Messages/Chat` — общая инфраструктура чата и плагинов; модули Roleplay регистрируют доменные плагины через публичные API. Home имеет `init.ts` (`registerHomeModule`).

Импорты исходников — только через алиас `@/`. Композаблы — в корневой `Composables/` модуля; общий UI — в `Core/UI`; `Core/Engine` не импортирует `Core/UI`. В компонентах нет доменных расчётов. Порядок блоков SFC: `script setup` → `template` → `style scoped`.

## Сервер

Границы сервера такие:

- **Подтверждено фронтом:** формы DTO, интерфейсы API, mock-адаптеры и конверт запроса/ошибки, которые есть в текущем фронте.
- **Требование к серверу:** доменные инварианты серверных операций: авторизация, фильтрация видимости, оптимистичные версии, транзакции, идемпотентность, журнал.
- **Реализация сервера `OPEN`:** физическая схема, endpoints, репозитории, хранение, транзакции, авторизация/reconnect/retention SSE и боевое логирование.

Наличие DTO и API на фронте не доказывает реализацию на сервере. Физическая схема таблиц экономических операций и точные endpoint — задача проектирования сервера; доменные инварианты экономики — в [`game-system.md`](game-system.md), сцены — в [`battleground-system.md`](battleground-system.md). PHP battleground не начинать до серверного Core.

PHP-инфраструктура (не фронтовое дерево): **`Core/Event`** — process-local
синхронная доставка runtime events; async queue — DEFERRED. **`Core/Agent`** —
расписание тиков, CLI `bin/agent.php`, обработчики в памяти (не PHP в БД).
**`Core/Mail`** — каталог событий, шаблоны, очередь jobs; агент `mail.flush`.
**`Core/Logger`** — таблица `log`, адаптер `ILogger` (class-string в site
config — [`logger-plan-03.md`](logger-plan-03.md); ключ `logger` в
module.config плана 1 — хвост); просмотр HTTP+Vue —
[`logger-plan-04-view.md`](logger-plan-04-view.md). **`Core/File`** — таблица
`file`, байты на диске, `IFiles` для соседей (чтение, архив, производные
байты), upload и отдача байтов entrypoint'ами
[`file-plan-01.md`](file-plan-01.md). **`Core/Image`** — порт
`IImageTransform` поверх Intervention Image v4 (Imagick) без таблиц и HTTP:
производные картинки для потребителей, [`image-plan-01.md`](image-plan-01.md).
**`Core/Cache`** —
`ICacheStore` (file/redis, TTL ≤ 30 суток); не теги списков ST.
**`Core/Theme`** — таблицы `user_theme`, `user_theme_preference`,
`user_theme_page`; личные темы актора, тема по умолчанию и назначения
страниц, HTTP-действия `theme.*`; доступ только к своему аккаунту
([`theme-plan-05-backend.md`](theme-plan-05-backend.md)).
**`Messages/Chat`** (ленивый) — хост сообщений, HTTP actions + SSE
`/api/chat/sync`; не Roleplay. **`Messages/Inline`** (ленивый) — общие
инлайн-примитивы и TipTap-редактор без домена. **`Messages/Notes`** — личные
заметки автора о сущности-хосте, HTTP actions `note.*`, слайдер и `/notes`;
inline-ссылки на персонажа/НПС открывают деталку в слайдере по контексту
заметки, сам Notes доменных модулей не знает
([`notes-plan-05-entity-links.md`](notes-plan-05-entity-links.md)).
**`Versioning/Space`** (ленивый) — кластер
identity/экземпляр/space/revision + состав; не Core, не Rule.
**`Roleplay/Keyword`**, **`Roleplay/Mechanic`**, **`Roleplay/Rule`**,
**`Roleplay/RuleSpace`** — ленивые; Keyword → SmartTable + User
(`IUserAccess`); Rule → Versioning + Keyword + Mechanic; RuleSpace → Rule +
SmartTable + User (`IUserAccess`). Рёбра: Core/Event → нет зависимостей; Agent →
SmartTable + `ILogger` (Kernel); Mail → SmartTable + Agent (`IAgents`) +
`ILogger` (Kernel); Logger → SmartTable + User (`IUserAccess`); File → SmartTable + User
(`UserReferenceField`, `IUserAccess`); Image никого (только Kernel);
User → File (`IFiles`) и Image (`IImageTransform`) для аватара;
Asset → File (`IFiles`, `IFileDerivedStore`), Image (`IImageTransform`),
SmartTable + User; Cache никого;
SmartTable → Cache; Auth → User и (Auth 3) Mail (`IMail`); Chat → SmartTable
и User (публично); Notes → SmartTable + User (`IUserAccess`); Theme →
SmartTable + User (`IUserAccess`); Versioning/Space → SmartTable + Cache; Keyword →
SmartTable; Mechanic → SmartTable + User (`IUserAccess`); Rule → SmartTable +
Versioning + Keyword + Mechanic; RuleSpace → SmartTable + Rule + User. Kernel
не шлёт почту и не импортирует Logger. Vue Engine агентов не настраивает.
Нарезка почты — [`mail-roadmap.md`](mail-roadmap.md). Планы логера —
[`logger-plan-01.md`](logger-plan-01.md), [`logger-plan-02.md`](logger-plan-02.md),
[`logger-plan-03.md`](logger-plan-03.md), [`logger-plan-04-view.md`](logger-plan-04-view.md).
Нарезка чата — [`chat-roadmap.md`](chat-roadmap.md). Нарезка Versioning —
[`versioning-roadmap.md`](versioning-roadmap.md). План кэша —
[`cache-plan-01.md`](cache-plan-01.md). План сброса через очередь —
[`auth-plan-03-mail-reset.md`](auth-plan-03-mail-reset.md).

**`Cards/Card`**, **`Cards/CardSet`**, **`Cards/CardDeck`**,
**`Cards/CardTable`**, **`Cards/CardRules`** (ленивые, `Mifrial\Cards\*`) —
карточные столы и правила игр. Владение таблицами: `Card` — `card_ruleset`;
`CardSet` — `card_set`, `card_definition`; `CardDeck` — `card_deck`,
`card_deck_entry`; `CardTable` — `card_table`, `card_table_seat`,
`card_table_setup`, `card_zone`, `card_instance`, `card_counter`,
`card_override`, `card_link`, `card_table_delivery`; `CardRules` —
`card_guide_section`. PHP-зависимости: `Card` → SmartTable, Kernel (плюс User
при появлении админ-экрана); `CardSet` → Card, SmartTable, Kernel, User, File;
`CardDeck` → Card, CardSet, SmartTable, Kernel, User; `CardTable` → Card,
CardSet, CardDeck, SmartTable, Kernel, User, File, Chat (шаг 7); `CardRules` →
Card, SmartTable, Kernel, User. `Cards/CardRules` отдаёт публичные порты
`ICardGuides`/`ICardGuideAdmin` и HTTP-действия `cardGuide.*` (публичный
`cardGuide.list` без актора; админские `cardGuide.adminList/get/create/update/setActive/reorder`
через `IUserAccess::requireKey('cardRules.manage')`, без hard-delete); HTML
полей карт и правил санитизируется общим `ICardHtmlSanitizer` при записи и
очищается при чтении старых строк. Кросс-модульные и self-FK в Cards объявляются
через `ReferenceField::forTable(...)` по физическому имени таблицы (прецедент
Game), чтобы не импортировать `Table/` соседа; внутри Cards логические рёбра
идут только вверх по этой цепочке. Импорт `Roleplay/*` запрещён. Нарезка —
[`cards-roadmap.md`](cards-roadmap.md). Публичные порты `Core/File` для карточек: `IFileAttachments` (привязка активного файла актора) и `IFilePublicBytes` (байты по id без актора); существующий `IFiles` не расширяется. Карточный публичный entrypoint — `API/cards-image.php` (rewrite `/api/cards/image/{fileId}`, гость получает только файлы активных публичных карт); маршруты наборов/карт — `Cards/CardSet`, правила манифеста — `Cards/Card`. `Cards/CardSet` отдаёт `Cards/CardDeck` узкий батчевый публичный порт `ICardDefinitionViews` (проекции определений с картинками, включая выключенные); новых рёбер зависимостей нет.

Battleground живёт в `Roleplay/Game` (библиотека шаблонов — UI того же модуля). Новых DAG-рёбер в Chat нет. SSE сцены — отдельный entrypoint, не кадры `/api/chat/sync`. Нарезка чата — [`chat-roadmap.md`](chat-roadmap.md).

## Связанные документы

- [`rule-system.md`](rule-system.md)
- [`character-system.md`](character-system.md)
- [`game-system.md`](game-system.md)
- [`battleground-system.md`](battleground-system.md)
- [`chat-system.md`](chat-system.md)
- [`auth-system.md`](auth-system.md)
- [`data-model.md`](data-model.md)
- [`ui-system.md`](ui-system.md)
- [`decisions.md`](decisions.md)
- [`history.md`](history.md)
- [`versioning-roadmap.md`](versioning-roadmap.md)
- [`rule-roadmap.md`](rule-roadmap.md)
- [`cache-plan-01.md`](cache-plan-01.md)
