# План шага 1 — каркас `Cards`, модель, схема и права

**Статус:** ~ПЛАН~ — план, 2026-12-15.

**Реализация:** ~PHP~, ~VUE~, ~МОК~.

**Опираться на:** ~МОК~ — до реализации PHP-модулей основания нет; тексты DKI и фикстуры не являются контрактом бэкенда. После реализации шага 1 контракт фиксируется кодом и PHP-тестами, и планы шагов 2+ ставят основание `~PHP~`. Канон нарезки — [`cards-roadmap.md`](cards-roadmap.md); стандарты — [`php-coding-standards.md`](php-coding-standards.md), [`../../draft-front_1.2ds/frontend-rules.md`](../../draft-front_1.2ds/frontend-rules.md); данные — [`smarttable.md`](smarttable.md) (`DEC-078`), установка — [`kernel-plan-01-setup.md`](kernel-plan-01-setup.md); границы — [`architecture.md`](architecture.md).

Цель шага: создать фундамент группы `Cards` на двух стеках: пять модулей `Card`, `CardSet`, `CardDeck`, `CardTable`, `CardRules`; заморозить контракты/DTO/Enum/Constant до экранов; описать 15 таблиц SmartTable по модулям-владельцам; реализовать универсальный валидируемый `RuleSetManifest` с **множественными типами карты** (`types[]`), seed DKI data-шагом и минимальную вторую систему правил для фикстур; зарегистрировать права, меню, маршруты, локаторы и моки. Ни ядро, ни таблицы, ни сервисы не знают DKI: `dki` — значение `ruleset`, `commander` — значение `mode`; DKI-терминов в коде и схеме нет.

## 1. Границы шага

Входит: каркас обоих стеков, все контракты и перечисления, схема БД всех 15 таблиц, `Schema/` и `Setup/*ModuleSetup.php`, манифест (схема, валидатор, объединение типов, репозиторий, порт, публичное чтение, seed DKI), категория прав Cards и ключи, секция меню `cards`, пустые маршрутные группы (`Cards/routes.ts`), фикстуры и моки на двух системах правил, тесты контрактов/схемы/прав/регистрации.

Не входит: экраны и страницы, CRUD наборов/карт/дек/столов, игровые команды, зоны в рантайме, `TableSetup`-материализация, SSE/outbox-доставка, Chat-журнал, редакторы манифеста и правил, seed `card_guide_section`, парсер Markdown, импорт колод, движок правил DKI и проверка лимитов 2/1/Маны/Лидерства. Эти вещи появляются в шагах 2–9.

### 1.1 Принятое решение по правам

Пользователь выбрал **вариант A**: расширить `Core/User` необязательным `PermissionAction.permissionKey`, сохранить одну категорию «Карточные столы» (`key: 'cards'`) и получить пять плоских ключей. Это принятое решение, не открытая развилка; альтернатива с пятью категориями не реализуется.

## 2. Каркас модулей

### 2.1 Бэкенд: пути, неймспейсы, регистрация

Корень — `www/mifrial/modules/Cards/`. Пять lazy-модулей с неймспейсами `Mifrial\Cards\<Module>`:

| Модуль | Каталог | Контейнер / локатор | `group` / `name` |
|---|---|---|---|
| `Card` | `modules/Cards/Card` | `Container\CardContainer` / `Interface\Container\ICardContainer` | `Cards` / `Card` |
| `CardSet` | `modules/Cards/CardSet` | `Container\CardSetContainer` / `Interface\Container\ICardSetContainer` | `Cards` / `CardSet` |
| `CardDeck` | `modules/Cards/CardDeck` | `Container\CardDeckContainer` / `Interface\Container\ICardDeckContainer` | `Cards` / `CardDeck` |
| `CardTable` | `modules/Cards/CardTable` | `Container\CardTableContainer` / `Interface\Container\ICardTableContainer` | `Cards` / `CardTable` |
| `CardRules` | `modules/Cards/CardRules` | `Container\CardRulesContainer` / `Interface\Container\ICardRulesContainer` | `Cards` / `CardRules` |

Обязательные регистрации:

1. `www/mifrial/composer.json`: пять PSR-4 записей `Mifrial\Cards\<Module>\` → `modules/Cards/<Module>/`; в `exclude-from-classmap` — `/modules/Cards/<Module>/tests/` для всех пяти; в `autoload-dev.psr-4` — `Mifrial\Cards\<Module>\Tests\` → `modules/Cards/<Module>/tests/` для всех пяти.
2. `www/mifrial/config/modules.php`: пять lazy-слотов `ICardContainer` → `['group' => 'Cards', 'name' => 'Card']`, `ICardSetContainer` → `CardSet`, `ICardDeckContainer` → `CardDeck`, `ICardTableContainer` → `CardTable`, `ICardRulesContainer` → `CardRules`.
3. `www/mifrial/phpunit.xml.dist`: тестсьют `cards` рекурсивно на `modules/Cards` (`<directory>modules/Cards</directory>`; **без** маски `*` — PHPUnit её в `<directory>` не раскрывает) либо пять явных `<directory>modules/Cards/<Module>/tests</directory>`. `phpunit-db.xml.dist` подхватывает `*MysqlTest.php` автоматически.
4. Каждый `module.config.php` возвращает `container`, `locator`, `setup`, `ports`, `routes`, `events`. Контейнеры — пустые наследники `ModuleContainer` (как `KeywordContainer`); сосед получает порты только через `locator->get(IXContainer::class)->get(IX::class)`.
5. `module.config.php` шага 1:
   - `Card`: `setup` — closure локатора, собирающая `CardModuleSetup` с `IRuleSetManifests`; `ports`: `IRuleSetManifests`, `CardHttpService`, `GetRulesetsAction`; `routes`: `card.getRulesets` → `GetRulesetsAction`, `csrf => true` (публичное чтение без `IUserAccess`; CSRF-кука берётся штатным клиентом); `events => []`.
   - `CardSet`, `CardDeck`, `CardTable`, `CardRules`: `setup` — class-string своего `*ModuleSetup` (конструктор без аргументов), `ports => []`, `routes => []`, `events => []`. Пустых сервисов-заглушек и action-заглушек не создавать.

### 2.2 Фронтенд: пути и регистрация

Корень — `draft-front_1.2ds/src/modules/Cards/`. Пять модулей `Card`, `CardSet`, `CardDeck`, `CardTable`, `CardRules`.

1. `Cards/Card/init.ts` — владелец секции меню и категории прав Cards:
   - регистрирует `CARDS_MENU_SECTION` через `registerMenuSection` из `Core/UI/init`;
   - регистрирует `CARDS_PERMISSION_CATEGORY` через `registerPermissionCategory` из `Core/User/init`;
   - отдаёт `registerCardRulesetsApi(api: ICardRulesetsApi)` / `getCardRulesetsApi(): ICardRulesetsApi` через `serviceLocator` с ключом `'Cards.Card.Service.CardRulesetsApi'`;
   - экспортирует `registerCardModule()`.
2. `Cards/CardSet/init.ts`, `Cards/CardDeck/init.ts`, `Cards/CardTable/init.ts`, `Cards/CardRules/init.ts` — каждая экспортирует `register*Module(): void` (каркас-точка расширения; в шаге 1 ничего не регистрирует, тело с комментарием о шаге добавления, без пустых сервисов и пунктов меню). Имена: `registerCardSetModule`, `registerCardDeckModule`, `registerCardTableModule`, `registerCardRulesModule`.
3. `Cards/Card/Constant/Navigation/CARDS_MENU_SECTION_ID.ts` — `CARDS_MENU_SECTION_ID = 'cards'`. `Cards/Card/Constant/Navigation/CARDS_MENU_SECTION.ts` — `CARDS_MENU_SECTION: MenuSection`: `kind: 'menuSection'`, `id: CARDS_MENU_SECTION_ID`, `title: 'Карточные столы'`, `icon: 'mdi-cards'`, `order: 50`. Владелец константы и секции — `Card`; остальные модули Cards в будущих шагах импортируют только `Constant/Navigation/CARDS_MENU_SECTION_ID`; `Card` не импортирует другие модули Cards — цикла нет.
4. Пунктов меню в шаге 1 нет: секция пустая и отсекается `pruneEmptySections` в `getMenuTree()`. Пункты `cardTables`, `cardDecks`, `cardSets`, `cardRules` добавляются в шагах 2/3/4/8 вместе с маршрутом и страницей; админ-пункты манифеста/правил — вклад через `registerMenuContribution` с `apply(actor)` и `accessService.hasAnyPermission`, секция `ADMINISTRATION_MENU_SECTION_ID` импортируется из `Core/User`, повторно не создаётся. В шаге 1 `registerAdminSection` и админ-вкладки не добавляются.
5. `draft-front_1.2ds/src/modules/Cards/routes.ts` — единственный файл группы в корне `Cards/` (плюс модули): экспортирует `cardsRoutes: RouteRecordRaw[] = []` и `cardsAdminChildren: RouteRecordRaw[] = []`. Файлов `routes.ts` внутри пяти модулей в шаге 1 нет, пока нет страниц.
6. `draft-front_1.2ds/src/router/moduleRoutes.ts`: импортировать `cardsRoutes` и `cardsAdminChildren` из `@/modules/Cards/routes`; `cardsRoutes` добавить в `moduleChildren` (после `roleplayRoutes`, до `adminRoutes`), `cardsAdminChildren` — в `children` `adminRoutes` (рядом с `roleplayAdminChildren`). Пустые массивы не создают маршрутов и не меняют guard'ы.
7. `draft-front_1.2ds/src/main.ts`:
   - импорты API/init пяти модулей;
   - в `registerApiLayer()`: в mock-режиме динамический импорт `mockCardRulesetsApi` и `registerCardRulesetsApi(mockCardRulesetsApi)`; в real-режиме импорт `CardRulesetsApi`, создание с `engine` и `registerCardRulesetsApi(...)`;
   - в `bootstrap()` до `assertMenuTree()`: `registerCardModule()`, `registerCardSetModule()`, `registerCardDeckModule()`, `registerCardTableModule()`, `registerCardRulesModule()`.
8. `docs/tr/architecture.md` (правится в реализации шага):
   - в дерево фронтенда добавить группу `Cards` с пятью модулями;
   - в «Разрешённые рёбра» добавить строки Cards: `Card → Engine, UI, User (публично)` (позже `Core/File`, `Messages/Inline`); `CardSet → Card (публично Dto/Enum/Constant/Interface/init), Engine, UI, User, Core/File, Messages/Inline`; `CardDeck → Card, CardSet, Engine, UI, User`; `CardTable → Card, CardSet, CardDeck, Engine, UI, User, Core/File, Messages/Chat (плагин: init/registerChatType/registerAttachmentProcessor/ChatThread)`; `CardRules → Card, Engine, UI, User, Messages/Inline`. Зафиксировать правило владения `CARDS_MENU_SECTION_ID` модулем `Cards/Card` и запрет импорта внутренностей `Roleplay/*`. Ребро `Card` наружу к другим Cards не добавлять;
   - в разделе «Сервер» добавить пять модулей Cards `Mifrial\Cards\*` и их таблицы-владения; PHP-зависимости: `Card → SmartTable, Kernel` (плюс `User` при появлении админ-экрана), `CardSet → Card, SmartTable, Kernel, User, File`, `CardDeck → Card, CardSet, SmartTable, Kernel, User`, `CardTable → Card, CardSet, CardDeck, SmartTable, Kernel, User, File, Chat (шаг 7)`, `CardRules → Card, SmartTable, Kernel, User`. Кросс-модульные и self-FK в Cards объявляются через `ReferenceField::forTable(...)` по физическому имени таблицы (прецедент Game), чтобы не импортировать `Table/` соседа; внутри Cards логические рёбра идут только вверх по этой цепочке. Импорт `Roleplay/*` запрещён;
   - `docs/tr/ui-system.md` в шаге 1 не меняется: секция `cards` пустая и в дерево не попадает; описание IA/разделов добавится вместе со страницами.

### 2.3 Права: принятое расширение `Core/User` и ключи

Ключи фиксированы: `cardSet.create`, `cardDeck.create`, `cardTable.create`, `cardRuleset.manage`, `cardRules.manage`.

**Решение A (принято):**
- `draft-front_1.2ds/src/modules/Core/User/Interface/PermissionAction.ts`: добавить необязательное `permissionKey?: string` — полный ключ права, если он не равен `${category.key}.${action.key}`. Существующие категории без `permissionKey` работают по-прежнему.
- `draft-front_1.2ds/src/modules/Core/User/Service/PermissionKeyService.ts` (новый статeless-класс): `getPermissionKey(category, action): string` возвращает `action.permissionKey ?? `${category.key}.${action.key}``; `buildColumns(categories): PermissionAction[]` строит колонки матрицы — уникальные действия реестра по `action.key` в порядке первого появления (объект действия, не только ключ/подпись); `findAction(category, actionKey): PermissionAction | null` находит действие строки в категории. Его используют `getPermissionKeys()` в `Core/User/init.ts` и `PermissionMatrix.vue`. Формула `${category.key}.${action.key}` остаётся только внутри этого сервиса.
- `draft-front_1.2ds/src/modules/Core/User/Component/PermissionMatrix.vue`: переделать матрицу на объект действия/`permissionKey`. Колонки берутся через `PermissionKeyService.buildColumns(getPermissionCategories())`; для каждой строки-категории действие берётся через `findAction(category, column.key)`. Функции `hasPermission(category, action)`, `isChecked(category, action)`, `toggle(category, action, value)` принимают объект действия (найденное действие строки) и считают/переключают ключ через `PermissionKeyService.getPermissionKey(category, action)`, а не через строковую склейку `category.key + '.' + action.key`. Чекбокс получает значение через `isChecked(category, rowAction)`; при `toggle` в `modelValue` попадает `permissionKey` (плоский или вычисленный).
- У пяти действий Cards должны быть **уникальные ключи** действий (не совпадающие с ключами других категорий), плюс `permissionKey`:
  - `{ key: 'cardSetCreate', permissionKey: 'cardSet.create', label: 'Создание наборов карт' }`
  - `{ key: 'cardDeckCreate', permissionKey: 'cardDeck.create', label: 'Создание колод' }`
  - `{ key: 'cardTableCreate', permissionKey: 'cardTable.create', label: 'Создание столов' }`
  - `{ key: 'cardRulesetManage', permissionKey: 'cardRuleset.manage', label: 'Управление системами правил' }`
  - `{ key: 'cardRulesManage', permissionKey: 'cardRules.manage', label: 'Управление правилами игр' }`
- Категория Cards (`Cards/Card/Constant/Permission/CARDS_PERMISSION_CATEGORY.ts`): `key: 'cards'`, `label: 'Карточные столы'`, массив действий выше. `getPermissionKeys()` после регистрации даёт ровно пять плоских ключей.
- Бэкенд: `Cards/Card/Constant/CardPermissionKeys.php` — константы `SET_CREATE`, `DECK_CREATE`, `TABLE_CREATE`, `RULESET_MANAGE`, `RULES_MANAGE` с теми же значениями; остальные модули Cards импортируют этот Constant, не дублируют строки.

В шаге 1 реализуются: категория, константы, `PermissionKeyService`/матрица/тесты, публичное чтение `card.getRulesets` (без ключа), тесты соответствия ключей. Проверки на бэке по шагам: `cardSet.create` + владение `card_set.owner_id` (шаг 2); `cardDeck.create` + владение `card_deck.owner_id` (шаг 3); `cardTable.create` на создание, доступ к списку/shell/SSE по host/seat/reserved-членству и статусу (шаги 4, 6); `cardRuleset.manage` на запись манифеста (шаг 2); `cardRules.manage` на запись `card_guide_section` (шаг 8). Чтение наборов/дек/манифеста/правил публичное (включая гостя). Бэкенд использует `IUserAccess::requireActor()`/`requireKey(key)`; владение проверяется отдельно по `owner_id`/`host_id`/занятому или зарезервированному стулу; `bypass` действует через `hasKey` там, где ключ требуется, и не заменяет проверку владения приватной зоны/руки (шаги 4–5). Зоны и властность — по `ownerOnly`/`visibility` манифеста и `controllerSeatId` (шаг 4).

## 3. Контракты до экранов

### 3.1 Общая лексика (одинаковые значения фронт/бэк/JSON)

Все коды — camelCase в JSON-контрактах, snake_case только в колонках БД. Перечисления — плоские string-literal union на фронте (`Enum/`) и backed string enum на бэке (`Enum/`).

| Перечисление | Значения | Владелец |
|---|---|---|
| `CardForm` | `image`, `typed` | `Card` |
| `CardFieldType` | `text`, `number`, `tags`, `bool`, `image`, `html` | `Card` |
| `CardLayoutBlock` | `header`, `art`, `stats`, `tags`, `body`, `footer` | `Card` |
| `ZoneScope` | `seat`, `table` | `Card` |
| `ZoneKind` | `deck`, `hand`, `graveyard`, `exile`, `battlefield`, `stack`, `storage` | `Card` |
| `ZoneVisibility` | `public`, `private` | `Card` |
| `StartingSource` | `none`, `seatDeck`, `drawFromDeck`, `manual` | `Card` |
| `TableStatus` | `preparing`, `running`, `finished` (подготовка/идёт/завершён) | `CardTable` |
| `CounterTargetType` | `card`, `seat`, `zone`, `table` | `CardTable` |

Бэкенд-перечисления: `Cards/Card/Enum/<Name>.php`, `Cards/CardTable/Enum/<Name>.php`. Фронт: `Cards/<Module>/Enum/<Name>.ts`. На фронте также `Constant/Manifest/*` с массивами допустимых значений/лимитами (`CARD_FIELD_TYPES`, `CARD_LAYOUT_BLOCKS`, `ZONE_SCOPES`, `ZONE_KINDS`, `ZONE_VISIBILITIES`, `STARTING_SOURCES`, `MANIFEST_CODE_PATTERN`, `MANIFEST_LIMITS`; по одному экспорту на файл).

### 3.2 DTO и где они живут

JSON-форма — общий контракт (camelCase). Фронтовые DTO лежат в модуле-владельце и импортируются соседями только из `Dto/`, `Enum/`, `Constant/`, `Interface/`. Бэкенд в шаге 1 создаёт DTO/Record и сервисы только там, где есть реализация (манифест, типы, публичное чтение); для остальных сущностей контракт фиксируют таблицы SmartTable (раздел 4) и фронтовые DTO + моки; PHP Record-классы появятся вместе с репозиториями в шагах 2–5 (без мёртвых классов).

| Контракт | Фронт (`draft-front_1.2ds/src/modules/Cards/...`) | Бэкенд (шаг 1) |
|---|---|---|
| `CardTypeRef` (вместо `CardKindRef`) | `Card/Dto/CardTypeRef.ts`: `{ ruleset: string; type: string }` — ссылка на объявление типа в манифесте | `Card/Dto/CardTypeRef.php` (value DTO, подтверждается тестом контракта) |
| `TableKind` | `Card/Dto/TableKind.ts`: `{ ruleset: string; mode: string }` | `Card/Dto/TableKind.php` |
| `RuleSetManifest` | `Card/Dto/RuleSetManifest.ts` + `ManifestMode.ts`, `ManifestZone.ts`, `ManifestStarting.ts`, `ManifestType.ts`, `ManifestField.ts`, `ManifestLayoutBlock.ts`, `ManifestTokenType.ts` | `Card/Dto/RuleSetManifest.php` и те же вложенные DTO; `Card/Dto/RuleSetRecord.php` (`id`, `code`, `active`, `manifest`); `Card/Dto/TypeSchema.php` (объединённые поля/блоки выбранных типов) |
| `JsonValue` | `Card/Dto/JsonValue.ts` (строка/число/логическое/null/массив/объект); `Cards/CardSet/Dto/OverrideValue.ts` — тот же JSON, но **без null** | в PHP — JSON-значения (array/scalar); проверка в сервисах/валидаторах |
| `CardSet`, `CardDefinition` | `CardSet/Dto/CardSet.ts`: `{ id, ownerId, ruleset, name, active, createdAt, updatedAt }`; `CardDefinition.ts`: `{ id, setId, ruleset, form: CardForm, types: string[], name, fields: Record<string, JsonValue>, imageId: number \| null, active, createdAt, updatedAt }` | колонки `card_set`, `card_definition`; запись/сервис — шаг 2. `types` — упорядоченный список кодов типов, `form` — `image`/`typed`; `fields` — JSON-объект-карта |
| `CardDeck`, `CardDeckEntry` | `CardDeck/Dto/CardDeck.ts`: `{ id, ownerId, ruleset, mode, name, active, createdAt, updatedAt }`; `CardDeckEntry.ts`: `{ deckId, definitionId, count }` | колонки `card_deck`, `card_deck_entry`; сервис — шаг 3 |
| `TableSetup` | `CardTable/Dto/TableSetup.ts`, `TableSetupSeat.ts`, `TableSetupZoneChoice.ts`: `TableSetup { seats: TableSetupSeat[]; tableZones: TableSetupZoneChoice[] }`, `TableSetupSeat { seatId; deckId: number \| null; zones: TableSetupZoneChoice[] }`, `TableSetupZoneChoice { zoneCode: string; definitionIds: number[] }` | колонки `card_table_setup` + `card_table_seat.deck_id`; сервис — шаг 4. Ручной стартовый выбор допустим для любой зоны манифеста с `starting.source = manual` (в т.ч. вне зоны героя) |
| `CardInstance` | `CardTable/Dto/CardInstance.ts`: `{ id, zoneId, definitionId: number \| null, sourceInstanceId: number \| null, ownerSeatId: number \| null, controllerSeatId: number \| null, faceUp: boolean, rotated: boolean, isToken: boolean, position: number }` | колонки `card_instance`; сервис/assembler — шаги 4–5. Фишка/копия — тот же экземпляр с `isToken=true`, отдельного типа карты `token` нет |
| `Counter` | `CardTable/Dto/Counter.ts`: `{ type: string; count: number }` (цель — отдельно, вложением/ключом цели в проекции; тип — непрозрачная строка) | `card_counter` (`table_id`, `target_type`, `target_id`, `type`, `count`); сервис — шаг 5 |
| `Override` | `CardTable/Dto/Override.ts`: `{ field: string; value: OverrideValue; until: string }`; `OverrideValue` — JSON без `null` (строка/число/логическое/массив/объект) | `card_override`; `value` — required `JsonField` (SQL NOT NULL): **null запрещён**; снятие оверрайда = удаление строки; проверка сервисом шага 5 и тестом схемы |
| `TableVersion` | `CardTable/Dto/TableVersion.ts`: `{ tableId: number; version: number }` | `card_table.version` (CAS-поле); DTO `CardTable/Dto/TableVersion.php` (value DTO) |

Дополнительно фронт: `Card/Dto/RuleSetRecord.ts` (`{ id, code, active, manifest }`) и `Card/Interface/ICardRulesetsApi.ts` (`getRulesets(signal?: AbortSignal): Promise<RuleSetRecord[]>`). `CardRules/Dto/CardGuideSection.ts` (`{ id, ruleset, position, title, html }`) — контракт шага 8, может быть создан сразу; PHP-схема `card_guide_section` — в шаге 1.

**Семантика multi-types карты.** У `CardDefinition` есть `form`:
- `form = 'image'`: `types` должен быть `[]`, `fields` — `{}`, `image_id` обязателен (карта только с изображением). Типы манифеста не требуются.
- `form = 'typed'`: `types` — непустой список без дублей, каждый код существует в `types` манифеста `(ruleset)`; эффективные поля и блоки вёрстки вычисляет `TypeSchemaMerger` из объявленных типов: поля объединяются по коду без дублей (повторное объявление в другом типе допустимо только при одинаковых `type` и `title`; `required` итоговое = OR), блоки объединяются по виду блока в порядке первого появления вида среди выбранных типов, поля внутри блока — в порядке первого появления, повтор поля показывается один раз; блоки без полей отбрасываются (кроме структурных `header`/`art`). Сохранённые значения `fields` для неописанных/скрытых полей не удаляются при правке манифеста; рендер показывает только поля/блоки из текущего объединённого `TypeSchema`. Проверка значений полей по типам и `required` — шаг 2.
- Признак/Признаки (`живое`, `гуманоид`, `нежить`, `фея`, `некроконструкт`, `instant` и т. п.) — обычное поле типа `tags`, а не отдельный тип/флаг. Отдельных типов `construction` и `token` в модели нет.

### 3.3 Схема `RuleSetManifest` и правила валидации

Манифест — строгий JSON-объект (без произвольного HTML/CSS в разметке). Коллекции — массивы объектов с явными кодами. Корневые ключи ровно: `code`, `title`, `modes`, `types`, `tokenTypes`; лишние/недостающие ключи — ошибка.

- `code` — строка по `^[a-z][a-z0-9_-]{0,63}$`; совпадает с `card_ruleset.code` при сохранении/чтении.
- `title` — непустая строка ≤255.
- `modes` — непустой список; `mode.code` уникален, по тому же шаблону; `title` непустой; `active` — необязательный bool (по умолчанию true; мягкое выключение режима без удаления кода); `zones` непустой список.
- Зона: `{ code, title, scope, kind, visibility, ownerOnly, active?, starting? }`. `code` уникален в режиме (шаблон кода), `title` непустой; `scope` ∈ `seat|table`; `kind` ∈ перечисления `ZoneKind`; `visibility` ∈ `public|private`; `ownerOnly` — bool; `active` — bool по умолчанию true. Ограничения: `visibility=private` и `ownerOnly=true` допустимы только при `scope=seat`; у табличной зоны `ownerOnly=false`. `starting` по умолчанию `{ source: 'none' }`:
  - `none` — поля `count/min/max/shuffle` запрещены;
  - `seatDeck` — только `kind=deck` и `scope=seat`; обязательный bool `shuffle`; `count/min/max` запрещены;
  - `drawFromDeck` — только `scope=seat`, целый `count` 1..100; в этом же режиме должна быть объявлена личная зона `kind=deck`; `shuffle/min/max` запрещены;
  - `manual` — целые `min` ≥ 0, `max` ≥ `min`, `max` ≤ 100; `count/shuffle` запрещены; допустим для любой зоны (seat и table) — зона сама задаёт область материализации. Никакого специального кода зоны/типа для стартовых карт нет: герой определяет их через выбор определений в `TableSetup` для любой зоны с `source=manual`, включая зоны вне зоны героя.
- `types` — непустой список; `type.code` уникален (шаблон кода), `title` непустой; `active` — необязательный bool по умолчанию true; `fields` — непустой список `{ code, title, type, required? }` (код уникален в типе, шаблон кода; `title` непустой; `type` ∈ `text|number|tags|bool|image|html`; `required` bool по умолчанию false); `layout` — упорядоченный список блоков `{ block, fields: string[] }`; `block` ∈ `header|art|stats|tags|body|footer`, каждый вид блока внутри типа встречается не более одного раза; `fields` — коды полей этого типа без повторов; `header`/`art` могут иметь пустой `fields` (заголовок/обложка структурны), остальные блоки непустые; каждое объявленное поле типа входит ровно в один блок своего типа. Допустимые типы полей по блокам: `art` — только `image`; `stats` — `number|text|bool` (текстовые формулы вроде `4Х`, `3 + Ур.` и числа); `tags` — `tags|bool`; `body` — `text|html`; `header`/`footer` — любые, кроме `image`.
- Глобальная совместимость объявлений полей между типами одного манифеста: если один и тот же `field.code` объявлен в нескольких типах, `type` и `title` должны совпадать (иначе `CARD_MANIFEST_INVALID`); `required` может различаться (при объединении берётся OR). Это делает объединение любых выбранных типов детерминированным; конкретная пара типов проверяется ещё и `TypeSchemaMerger`.
- `tokenTypes` — список `{ code, title }`; `code` — непрозрачная непустая строка ≤64 (допускает `+1/+1`), уникален; `title` непустой. Список может быть пустым. `tokenTypes` — типы жетонов/счётчиков, не типы карт.
- Лимиты схемы (в `RuleSetManifestSchema`): `modes` ≤ 32, `zones` ≤ 64 на режим, `types` ≤ 64, `fields` ≤ 64 на тип, `blocks` ≤ 16, `tokenTypes` ≤ 256; строки обрезаются trim и пустые запрещены. Любые неизвестные ключи на любом уровне — `CARD_MANIFEST_INVALID`.

Валидатор не содержит ветвлений по `dki`/`commander` или конкретным `type`/зоне; все правила читают только `RuleSetManifestSchema`. Валидатор возвращает DTO `RuleSetManifest` с каноническим `toArray()`; ошибка — `RuleSetManifestInvalidException` (код `CARD_MANIFEST_INVALID`). Объединение выбранных типов — отдельный статeless-сервис `TypeSchemaMerger` (только поля/блоки, без DKI-логики).

### 3.4 Seed DKI (только данные манифеста)

Источник — внешние тексты `DKI_Rules_v1.5`, `DKI_Fairy_v1.5_WIP`, `dki-instant/necro.md` (не контракт кода; используются только как содержание). Seed лежит в `Cards/Card/Constant/DkiManifest.php` (данные, не логика), валидируется тем же валидатором. В шаге 1 сеются только системы/режимы/типы/поля/слоты/зоны/стартовое наполнение/типы жетонов. Карты, наборы, деки, столы, разделы правил и конкретные 30 карт **не входят** в seed шага 1 (создаются в шагах 2–3; seed DKI текста правил — data-шаг шага 8).

DKI (`code: dki`, `title: DKI 1.5`), режим `commander` («Командир»).

**Зоны режима `commander`** (специальных зон под конструкции и таланты-на-старте нет; старт — 1 герой и 0 талантов; дополнительные стартовые карты героя, включая Стены/Артефакты/компаньонов, выбираются в `TableSetup` для зоны `battlefield` — вне зоны героя):

| code | title | scope | kind | visibility | ownerOnly | starting |
|---|---|---|---|---|---|---|
| `hand` | Рука | seat | hand | private | true | `{source: drawFromDeck, count: 4}` |
| `deck` | Колода | seat | deck | private | true | `{source: seatDeck, shuffle: true}` |
| `graveyard` | Кладбище | seat | graveyard | public | true | `{source: none}` |
| `exile` | Изгнание | seat | exile | public | true | `{source: none}` |
| `hero` | Герой | seat | storage | public | true | `{source: manual, min: 1, max: 1}` |
| `talents` | Таланты | seat | storage | public | true | `{source: none}` (на старте 0; таланты добавляются по ходу игры) |
| `battlefield` | Поле боя (стол игрока) | seat | battlefield | public | true | `{source: manual, min: 0, max: 6}` (стартовые карты героя вне зоны героя: стены Некроманта, будущие артефакт/компаньон; лимит меняется данными манифеста) |
| `stack` | Стек | table | stack | public | false | `{source: none}` |

**Типы карт DKI** — ровно семь: `hero` (Герой), `creature` (Существо), `wall` (Стена), `enchantment` (Чары), `spell` (Волшебство), `talent` (Талант), `artifact` (Артефакт). Отдельных типов `construction` и `token` нет; карта с несколькими типами (`[Артефакт | Существо]`, `[Чары | Стена]`) набирает `types[]`; поля/блоки объединяются без дублей. В seed для общих полей (`mana_cost`, `tags`, `unique`, `description`, а также `xp` у `hero`/`talent` — `html`/«Опыт») `type` и `title` одинаковы во всех объявляющих их типах, чтобы объединение и глобальная проверка совместимости были валидными. `!` — `required: true`; в скобках после поля указан его `title`.

| type | fields | layout |
|---|---|---|
| `hero` (Герой) | `hp:number!` (Здоровье), `attack_base:number!` (Атака), `mana_max:number!` (Мана), `leadership_max:number!` (Лидерство), `abilities:html!` (Умения), `xp:html!` (Опыт) | `header[]`, `art[]`, `stats[hp, attack_base, mana_max, leadership_max]`, `body[abilities, xp]` |
| `creature` (Существо) | `mana_cost:text` (Мана), `leadership_cost:text` (Лидерство), `attack:text!` (Атака), `health:text!` (Здоровье), `tags:tags` (Признаки), `unique:bool` (Уникальное), `description:html!` (Текст) | `header[]`, `art[]`, `stats[mana_cost, leadership_cost, attack, health]`, `tags[tags, unique]`, `body[description]` |
| `wall` (Стена) | `mana_cost:text` (Мана), `wall:number!` (Стена X), `attack:text` (Атака), `health:text` (Здоровье), `tags:tags` (Признаки), `unique:bool` (Уникальное), `description:html!` (Текст) | `header[]`, `art[]`, `stats[mana_cost, wall, attack, health]`, `tags[tags, unique]`, `body[description]` |
| `enchantment` (Чары) | `mana_cost:text` (Мана), `tags:tags` (Признаки), `unique:bool` (Уникальное), `description:html!` (Текст) | `header[]`, `art[]`, `stats[mana_cost]`, `tags[tags, unique]`, `body[description]` |
| `spell` (Волшебство) | `mana_cost:text` (Мана), `tags:tags` (Признаки), `unique:bool` (Уникальное), `description:html!` (Текст) | `header[]`, `art[]`, `stats[mana_cost]`, `tags[tags, unique]`, `body[description]` |
| `talent` (Талант) | `tier:number!` (Тир), `bonus:text!` (Бонус), `effect:html!` (Эффект), `xp:html!` (Опыт) | `header[]`, `art[]`, `stats[tier]`, `body[bonus, effect, xp]` |
| `artifact` (Артефакт) | `mana_cost:text` (Мана), `tags:tags` (Признаки), `unique:bool` (Уникальное), `description:html!` (Текст) | `header[]`, `art[]`, `stats[mana_cost]`, `tags[tags, unique]`, `body[description]` |

Смысл полевых решений по DKI-источникам:
- `wall` (Стена) — числовое поле `wall:number` хранит конкретное значение X свойства «Стена X» (например, 2); `attack`/`health` — `text`, чтобы хранить формулы вроде `0/[3 + Ур.]` и `X/X` без потери; если в тексте карты значение X — переменная, оно остаётся в `description`.
- `mana_cost`/`leadership_cost` — `text`, а не `number`, чтобы выражать переменные стоимости `4Х`, `2Х`; числовые стоимости — строки `"3"`, `"1"`. `attack`/`health` — `text` по той же причине. `hero` — базовые числовые характеристики (`hp`, `attack_base`, `mana_max`, `leadership_max` числа), `abilities`/`xp` — `html`. `talent.tier` — `number`.
- Признаки (`живое`, `гуманоид`, `нежить`, `фея`, `некроконструкт`, `instant` и т. п.) — `tags:tags` с `title` ровно «Признаки» во всех типах (включая `spell`); `instant` — значение признака, а не отдельное поле/подпись, поэтому `title`/пояснение поля `tags` у `spell` не отличается от `enchantment`/`artifact`. «Уникальное» — `bool unique`, не отдельный тип. У Некроманта стартовые Стены имеют признак `некроконструкт` в `tags`, никаких зон/типов конструкций нет.
- Карта-картинка (`form=image`) типом не является: `types=[]`, `fields={}`; в DKI seed типы все `typed`-ориентированные.

**`tokenTypes` DKI** (типы жетонов/счётчиков, не типы карт): `hp` («Здоровье»), `mana` («Мана»), `leadership` («Лидерство»), `attack` («Атака»), `xp` («Опыт»), `level` («Уровень»), `reaction` («Жетон реакции»), `bond` («Жетон Уз»), `flesh` («Плоть»), `bone` («Кость»), `+1/+1` («Жетон +1/+1»), `shield` («Щит»). `Counter.type` — непрозрачная строка; специальных полей под реакцию/усиление нет.

**Seed-шаг:** `SeedDkiManifestStep` (id `Cards/Card:seed.dki-manifest`, `ISetupStep::run(): void`) делает строго:
1) `$manifest = $this->manifests->validateManifest(DkiManifest::data());` — только валидация, возвращает DTO, при ошибке бросает `CARD_MANIFEST_INVALID` (шаг оборачивает в `SetupException('SETUP_INVALID', ...)`);
2) `$this->manifests->ensureManifest($manifest);` — `ensureManifest` принимает уже провалидированный DTO и возвращает `bool` (вставлена ли строка); `run(): void` возвращаемое значение игнорирует, никаких `bool`-контрактов у валидации/шага нет.
`ensureManifest` проверяет наличие строки по `code`; если строка есть (активная, выключенная или изменённая админом) — не пишет и возвращает `false`; если нет — вставляет `active=true` и возвращает `true`. Идемпотентность двойная: реестр `setup_step` Kernel + проверка существования по `code` внутри шага (важно при повторном прогоне после сброса реестра).

### 3.5 Минимальная вторая система правил для фикстур и моков

Не сеется установкой; живёт в PHP-фикстуре `Cards/Card/tests/Fixture/DuelManifest.php` и фронтовом моке `Cards/Card/Mock/rulesetManifests.ts`. `code: duel`, `title: Дуэль (фикстура)`, режим `arena`:
- Зоны: `hand` (seat/hand/private/ownerOnly true, `drawFromDeck` 3), `deck` (seat/deck/private/true, `seatDeck` shuffle true), `discard` (seat/graveyard/public/true, none), `board` (table/battlefield/public/false, none), `reserve` (table/storage/public/false, none). Нет `hero`/`talents`/`battlefield`-seat, другие коды зон и стартовых лимитов.
- Типы (обе `typed`, другой набор полей/блоков, включая все шесть типов полей): `fighter` — `might:number!` (Сила), `stance:text` (Стойка), `keywords:tags` (Признаки), `elite:bool` (Элита), `portrait:image` (Портрет), `rules:html!` (Текст); layout `header[stance]`, `art[portrait]`, `stats[might, elite]`, `tags[keywords]`, `body[rules]`. `scout` — `agility:number!` (Ловкость), `trait:text` (Черта), `keywords:tags` (Признаки), `rules:html!` (Текст); layout `header[trait]`, `art[]`, `stats[agility]`, `tags[keywords]`, `body[rules]`. Общие `keywords` (`tags`/«Признаки») и `rules` (`html`/«Текст») объявлены с одинаковыми `type` и `title` в обоих типах — проверка объединения `fighter + scout` без дублей и без конфликта валидатора.
- Карта-картинка в фикстурах duel: `CardDefinition` с `form: 'image'`, `types: []`, `fields: {}`, `imageId` задан — тип для неё не нужен.
- `tokenTypes`: `shield` («Щит»), `poison` («Яд») — другой набор.

Вторая система используется тестами валидатора, объединения типов, схемы, фронтовых моков/фикстур и обязана добавляться без кода/DDL/ветвлений (проверка универсальности шага 9).

### 3.6 Правки `cards-roadmap.md`, которые должен внести руководитель

Сам роудмап в этом плане не меняется. После принятия multi-types нужно поправить формулировки:
1. Решение 1: «Система правил + Тип карты. Шаблон карты идентифицируется парой `(ruleset, kind)`» → карта имеет `types[]` (несколько типов), объявление типа — `(ruleset, type)`; `CardKindRef { ruleset, kind }` → `CardTypeRef { ruleset, type }`; `kinds` манифеста → `types`; добавить, что `types[]` объединяют поля/блоки типов без дублей, Признаки — поле `tags`, `image`/`typed` остаются формой карты.
2. Решение 10: «типы карт и их поля» уточнить как «объявления типов `types` (поля и блоки), карта ссылается списком `types[]`»; в перечне таблиц `card_definition` заменить `kind` на `types` json + `form`; в шаге 1 `CardDefinition` и `CardKindRef` — на multi-types-контракты.
3. Решение 13: «Отдельных сущностей «герой» и «талант» в ядре нет: это те же карты с нужным kind» → «это те же карты с нужным типом/набором типов»; фразу «стартовые карты (герой, таланты, конструкции подбираются вручную...)» заменить на «герой определяет стартовые карты; ручной выбор `TableSetup` по зонам с `starting.source=manual`, в т.ч. вне зоны героя; специальных зон/типов под конструкции и `token`-тип отсутствуют, фишка — `isToken` у экземпляра».
4. Шаг 1 (таблица и раздел): `(ruleset, kind)`, `CardKindRef`, `CardDefinition` (`image`/`typed`, `types[]`), `card_definition` (`set_id`, `types` json, `form`, ...) — синхронизировать с разделом 3.2/4.1; упомянуть `TypeSchemaMerger`/`resolveTypes`.
5. Шаг 2: «шаблоны по `(ruleset, kind)`» → «шаблоны по выбранным типам `(ruleset, types[])`»; «тип задаёт поля, слоты...» → «объявленные типы дают поля и блоки, объединяемые без дублей; Признаки — `tags`».
6. Шаг 4: убрать «конструкции» из перечня стартовых карт/зон; описать ручной `TableSetup` по зонам с `starting.source=manual`, определяемый героем, включая карты вне зоны героя; исключить предположение об обязательной зоне героя/конструкций.
7. Шаг 5/«Не входит»/«Параллелить нельзя»: явно указать, что `token` — не тип карты манифеста, а `isToken` экземпляра; типы жетонов (`tokenTypes`) — счётчики, не типы карт; проверка `kinds`/DKI-ветвлений заменяется проверкой `types[]` и объединения полей.

## 4. Схема БД SmartTable по модулям-владельцам

Все 15 таблиц создаются в шаге 1 через `Table/` + `Schema/` + `Setup/` своих модулей. Владельцы: `Card` — `card_ruleset`; `CardSet` — `card_set`, `card_definition`; `CardDeck` — `card_deck`, `card_deck_entry`; `CardTable` — `card_table`, `card_table_seat`, `card_table_setup`, `card_zone`, `card_instance`, `card_counter`, `card_override`, `card_link`, `card_table_delivery`; `CardRules` — `card_guide_section`.

Ограничения SmartTable (`smarttable.md`): только `indexed`/`unique` на одной колонке; составной unique — `defineUniqueKeys()` (поля string/int/bigint/bool/datetime/reference, не json/html/text/id); составных неуникальных индексов, decimal/float, fulltext в v1 нет. `ReferenceField`: required допускает только `restrict`/`cascade`; `none` без FK запрещён для required; `setNull` только для необязательной ссылки; `cascade` нельзя совмещать с `multiple` (в таблицах Cards `multiple` нет). Кросс-модульные и self-FK объявляются через `ReferenceField::forTable('<physical_table>', ...)`: это не создаёт PHP-импорт `Table/` соседа и обходит рекурсию self-reference; Kernel setup строит граф FK по физическим именам. `UserReferenceField`/`FileReferenceField` — из `Core/User/Field` и `Core/File/Field`.

Типовые соглашения: JSON-колонки — `JsonField`; даты — `DateTimeField` с `default => DateTimeNow::instance()`; `reference` в ряду — `int`; `onDelete` указан в таблицах только если отличается от `restrict`; nullable-ссылки имеют `required=false`.

**JSON-объект-карта `card_definition.fields`.** Поле объявляется как `new JsonField('fields', FieldSettings::fromOptions(['required' => true]), new CardFieldsHydrator(), true)` (гидратор + `preserveObjectMaps: true`; без `default => []`). `CardSet/Field/CardFieldsHydrator implements IFieldHydrator`:
- `extract` принимает только карту полей (ассоциативный массив; пустой массив трактуется как пустая карта) и возвращает `JsonObject`/объект, поэтому `json_encode` в БД всегда даёт JSON-объект: для пустой карты — `{}`, никогда не `[]`;
- `hydrate` получает от `JsonField` с `preserveObjectMaps` `JsonObject` для объекта (в т.ч. `{}`) и возвращает PHP-массив полей через `JsonObject::unwrapValue`; не-объект (список/скаляр) отвергается.
Roundtrip: запись пустой карты → в БД `{}` → чтение даёт `[]` (пустую PHP-карту) → повторная запись снова `{}`; непустая карта `{"hp":18}` сохраняет ключи и значения. Это покрывается MySQL-тестом чтения сырой JSON-колонки и повторной записи.

### 4.1 Таблицы

**`card_ruleset` — `Card\Table\CardRulesetTable`**

| Поле | SmartTable | Настройки / FK |
|---|---|---|
| `id` | `IdField` | PK |
| `code` | `StringField` 64 | required, unique |
| `manifest` | `JsonField` | required (канонический JSON манифеста; `code` внутри = `code` строки) |
| `active` | `BoolField` | required, default true, indexed |
| `created_at`, `updated_at` | `DateTimeField` | required, default now |

**`card_set` — `CardSet\Table\CardSetTable`**

| Поле | SmartTable | Настройки / FK |
|---|---|---|
| `id` | `IdField` | PK |
| `owner_id` | `UserReferenceField` | required, indexed, restrict |
| `ruleset` | `StringField` 64 | required, indexed (код системы правил; логическая ссылка, не FK) |
| `name` | `StringField` 255 | required |
| `active` | `BoolField` | required, default true, indexed |
| `created_at`, `updated_at` | `DateTimeField` | required, default now |

**`card_definition` — `CardSet\Table\CardDefinitionTable`** (multi-types)

| Поле | SmartTable | Настройки / FK |
|---|---|---|
| `id` | `IdField` | PK |
| `set_id` | `ReferenceField` → `CardSetTable` | required, indexed, `cascade` |
| `form` | `StringField` 16 | required, default `typed` (`CardForm`: `image`/`typed`), indexed |
| `types` | `JsonField` | required, default `[]` (упорядоченный JSON-список кодов типов из `types` манифеста; для `image` — `[]`; вместо прежнего `kind`) |
| `name` | `StringField` 255 | required |
| `fields` | `JsonField` с `CardFieldsHydrator`, `preserveObjectMaps: true` | required; JSON-объект-карта `код поля → значение`, без `default => []`; пустая карта в БД — `{}` |
| `image_id` | `FileReferenceField` | необязательное, indexed, `setNull` (обложка/карта-картинка) |
| `active` | `BoolField` | required, default true, indexed |
| `created_at`, `updated_at` | `DateTimeField` | required, default now |

`types` — список; отдельного `kind` нет. Инварианты `form`/`types`/`fields` и объединение типов — сервис шага 2 (`TypeSchemaMerger` из `Card`).

**`card_deck` — `CardDeck\Table\CardDeckTable`**

| Поле | SmartTable | Настройки / FK |
|---|---|---|
| `id` | `IdField` | PK |
| `owner_id` | `UserReferenceField` | required, indexed, restrict |
| `ruleset` | `StringField` 64 | required, indexed |
| `mode` | `StringField` 64 | required, indexed |
| `name` | `StringField` 255 | required |
| `active` | `BoolField` | required, default true, indexed |
| `created_at`, `updated_at` | `DateTimeField` | required, default now |

**`card_deck_entry` — `CardDeck\Table\CardDeckEntryTable`**

| Поле | SmartTable | Настройки / FK |
|---|---|---|
| `id` | `IdField` | PK |
| `deck_id` | `ReferenceField` → `CardDeckTable` | required, indexed, `cascade` |
| `definition_id` | `ReferenceField::forTable('card_definition', ...)` | required, indexed, restrict |
| `count` | `IntField` | required, min 1, max null |

Уникальность: `(deck_id, definition_id)` — дубль определения в деке невозможен.

**`card_table` — `CardTable\Table\CardTableTable`**

| Поле | SmartTable | Настройки / FK |
|---|---|---|
| `id` | `IdField` | PK |
| `host_id` | `UserReferenceField` | required, indexed, restrict |
| `ruleset` | `StringField` 64 | required, indexed |
| `mode` | `StringField` 64 | required, indexed |
| `name` | `StringField` 255 | required |
| `status` | `StringField` 32 | required, default `preparing` (`TableStatus::PREPARING`), indexed |
| `chat_id` | `IntField` | необязательное (1..null), indexed; без FK на `chat` (шаг 7; прецедент `game.game_chat_id`) |
| `version` | `IntField` | required, default 1, min 1; CAS-поле (`ConditionalCas('version', ...)`, SmartTable сам увеличивает на 1, в `values` не передаётся) |
| `turn_seat_id` | `IntField` | необязательное (1..null), indexed; без FK на `card_table_seat` (иначе цикл FK `card_table ↔ card_table_seat`; принадлежность столу проверяет сервис шага 5) |
| `round` | `IntField` | required, default 0, min 0 |
| `phase` | `StringField` 64 | required, default `''` |
| `created_at`, `updated_at` | `DateTimeField` | required, default now |

**`card_table_seat` — `CardTable\Table\CardTableSeatTable`**

| Поле | SmartTable | Настройки / FK |
|---|---|---|
| `id` | `IdField` | PK |
| `table_id` | `ReferenceField` → `CardTableTable` | required, indexed, `cascade` |
| `user_id` | `UserReferenceField` | необязательное, indexed, `setNull` (занятый пользователь) |
| `reserved_user_id` | `UserReferenceField` | необязательное, indexed, `setNull` (резерв) |
| `position` | `IntField` | required, min 1, max 6 (позиции 1..N, N = 2..6 проверяет сервис) |
| `deck_id` | `ReferenceField::forTable('card_deck', ...)` | необязательное, indexed, `setNull` |

Уникальности: `(table_id, position)`; `(table_id, user_id)`; `(table_id, reserved_user_id)`. MySQL допускает несколько NULL в unique, поэтому свободные стулья и стулья без резерва не конфликтуют. Инвариант «один пользователь — не более одного стула или резерва в столе (включая пересечение `user_id` и `reserved_user_id`)» проверяется сервисом шага 4: БД двумя unique его не выражает. При занятии зарезервированного стула `user_id = reserved_user_id`, `reserved_user_id` сохраняется до старта/смены резерва хостом; при выходе из подготовки `user_id` очищается.

**`card_table_setup` — `CardTable\Table\CardTableSetupTable`**

| Поле | SmartTable | Настройки / FK |
|---|---|---|
| `id` | `IdField` | PK |
| `table_id` | `ReferenceField` → `CardTableTable` | required, indexed, `cascade` |
| `seat_id` | `ReferenceField` → `CardTableSeatTable` | необязательное, indexed, `cascade` (NULL — стартовый выбор табличной зоны) |
| `scope_key` | `StringField` 32 | required, indexed; `'table'` или `'seat:<seatId>'` (нужен для unique при nullable `seat_id` в MySQL) |
| `zone_code` | `StringField` 64 | required (код зоны из манифеста режима, в т.ч. `hero`/`battlefield` или любая зона с `starting.source=manual`) |
| `definition_id` | `ReferenceField::forTable('card_definition', ...)` | required, indexed, restrict |
| `position` | `IntField` | required, default 0, min 0, max 1000000 |

Уникальность: `(table_id, scope_key, zone_code, position)`. Выбранная дека стула хранится в `card_table_seat.deck_id`; стартовые ручные выборы по любым зонам с `manual` — строками этой таблицы. Специальных колонок/зон под «героя», «конструкции» или «компаньона» нет; ограничения `min`/`max` берутся из манифеста зоны.

**`card_zone` — `CardTable\Table\CardZoneTable`**

| Поле | SmartTable | Настройки / FK |
|---|---|---|
| `id` | `IdField` | PK |
| `table_id` | `ReferenceField` → `CardTableTable` | required, indexed, `cascade` |
| `seat_id` | `ReferenceField` → `CardTableSeatTable` | необязательное, indexed, `cascade` (NULL — общая зона стола) |
| `scope_key` | `StringField` 32 | required, indexed; `'table'` или `'seat:<seatId>'` |
| `code` | `StringField` 64 | required (код зоны из манифеста) |
| `position` | `IntField` | required, default 0, min 0, max 1000000 |

Уникальность: `(table_id, scope_key, code)` — одна зона данного кода на стул/стол. Видимость и `ownerOnly` не дублируются: читаются из манифеста режима при материализации/проекции (шаг 4).

**`card_instance` — `CardTable\Table\CardInstanceTable`**

| Поле | SmartTable | Настройки / FK |
|---|---|---|
| `id` | `IdField` | PK |
| `zone_id` | `ReferenceField` → `CardZoneTable` | required, indexed, `cascade` |
| `definition_id` | `ReferenceField::forTable('card_definition', ...)` | необязательное, indexed, restrict (NULL у фишки-копии без определения) |
| `source_instance_id` | `ReferenceField::forTable('card_instance', ...)` | необязательное, indexed, `setNull` (исходный экземпляр для фишки/копии) |
| `owner_seat_id` | `ReferenceField` → `CardTableSeatTable` | необязательное, indexed, `setNull` (стул-владелец; NULL у общих карт) |
| `controller_seat_id` | `ReferenceField` → `CardTableSeatTable` | необязательное, indexed, `setNull` (текущий контроллер; NULL у общих карт без контроллера) |
| `face_up` | `BoolField` | required, default true |
| `rotated` | `BoolField` | required, default false |
| `is_token` | `BoolField` | required, default false, indexed (фишка/копия; не тип карты) |
| `position` | `IntField` | required, default 0, min 0, max 1000000 (порядок в зоне; сортировка `position ASC, id ASC`; unique не ставится, чтобы не ломать переупорядочивание) |

`definition_id`/`source_instance_id` nullable по контракту фишки; инвариант «у фишки есть определение или источник» и запрет циклов связей — на сервисах шагов 4–5.

**`card_counter` — `CardTable\Table\CardCounterTable`**

| Поле | SmartTable | Настройки / FK |
|---|---|---|
| `id` | `IdField` | PK |
| `table_id` | `ReferenceField` → `CardTableTable` | required, indexed, `cascade` (область и каскадное удаление) |
| `target_type` | `StringField` 16 | required, indexed; `card|seat|zone|table` |
| `target_id` | `IntField` | required, indexed, min 1 (полиморфная цель, FK нет) |
| `type` | `StringField` 64 | required (тип счётчика/жетона — непрозрачная строка) |
| `count` | `IntField` | required, default 0, min 0 |

Уникальность: `(table_id, target_type, target_id, type)` — один счётчик данного типа на цель; изменение количества — update строки.

**`card_override` — `CardTable\Table\CardOverrideTable`**

| Поле | SmartTable | Настройки / FK |
|---|---|---|
| `id` | `IdField` | PK |
| `instance_id` | `ReferenceField` → `CardInstanceTable` | required, indexed, `cascade` |
| `field` | `StringField` 64 | required (код поля/атрибута) |
| `value` | `JsonField` | required (SQL NOT NULL; **null запрещён**; JSON-совместимое значение без null: строка/число/логическое/массив/объект; снятие — удаление строки) |
| `until` | `StringField` 255 | required (подпись срока: `turn`, `round`, `permanent` или произвольный текст; не пустая проверяется сервисом) |

Уникальность: `(instance_id, field)` — один активный оверрайд на поле экземпляра (перезапись — update; при необходимости стека оверрайдов пересмотреть в шаге 5). Фронтовый `OverrideValue` намеренно не включает `null`, чтобы DTO и NOT NULL-колонка совпадали; тест схемы проверяет, что запись `null` в `value` отвергается SmartTable (`FIELD_REQUIRED`).

**`card_link` — `CardTable\Table\CardLinkTable`**

| Поле | SmartTable | Настройки / FK |
|---|---|---|
| `id` | `IdField` | PK |
| `table_id` | `ReferenceField` → `CardTableTable` | required, indexed, `cascade` |
| `parent_instance_id` | `ReferenceField` → `CardInstanceTable` | required, indexed, `cascade` |
| `child_instance_id` | `ReferenceField` → `CardInstanceTable` | required, indexed, `cascade` |
| `kind` | `StringField` 32 | required, indexed (вид связи: прикрепление/вложение; словарь уточняется в шаге 5) |
| `position` | `IntField` | required, default 0, min 0, max 1000000 |

Уникальность: `(table_id, parent_instance_id, child_instance_id, kind)`. Отсутствие циклов и принадлежность одному столу проверяет сервис шага 5. `kind` здесь — вид связи, не тип карты.

**`card_guide_section` — `CardRules\Table\CardGuideSectionTable`**

| Поле | SmartTable | Настройки / FK |
|---|---|---|
| `id` | `IdField` | PK |
| `ruleset` | `StringField` 64 | required, indexed (код системы правил) |
| `position` | `IntField` | required, default 0, min 0, max 1000000 |
| `title` | `StringField` 255 | required |
| `html` | `HtmlField` | required (сырой HTML раздела; санитизация при рендере, шаг 8) |
| `created_at`, `updated_at` | `DateTimeField` | required, default now |

**`card_table_delivery` — `CardTable\Table\CardTableDeliveryTable`**

| Поле | SmartTable | Настройки / FK |
|---|---|---|
| `id` | `IdField` | PK — курсор outbox |
| `table_id` | `ReferenceField` → `CardTableTable` | required, indexed, `cascade` |
| `version` | `IntField` | required, min 1 (версия `card_table.version` после мутации) |
| `keys` | `JsonField` | required (список ключей изменений; приватных данных не содержит) |
| `created_at` | `DateTimeField` | required, default now |

Строки не удаляются, пока стол существует; отдельного unique нет (курсор — `id`; выборка `table_id = ? AND id > ? ORDER BY id`).

### 4.2 Schema и Setup

Для каждого модуля — один класс `Schema\<Module>Schema` со статическим `getTableClasses()` и `Setup\<Module>ModuleSetup implements IModuleSetup`:

| Модуль | `Schema::getTableClasses()` (порядок зависимостей для тестов) | Data-шаги |
|---|---|---|
| `Card` | `[CardRulesetTable]` | `[SeedDkiManifestStep]` |
| `CardSet` | `[CardSetTable, CardDefinitionTable]` | `[]` |
| `CardDeck` | `[CardDeckTable, CardDeckEntryTable]` | `[]` |
| `CardTable` | `[CardTableTable, CardTableSeatTable, CardTableSetupTable, CardZoneTable, CardInstanceTable, CardCounterTable, CardOverrideTable, CardLinkTable, CardTableDeliveryTable]` | `[]` |
| `CardRules` | `[CardGuideSectionTable]` | `[]` |

`getTableClasses()` не обращается к БД. `CardModuleSetup` получает `IRuleSetManifests` (для `SeedDkiManifestStep`); остальные `*ModuleSetup` — без конструктора. Установка/сверка — штатный CLI `cd www/mifrial && php bin/setup.php` (`ModuleSetupFactory::run`: граф FK по физическим именам, `createTable`/`updateTable`; повторный запуск безопасен). После реализации новых модулей — `composer maps`/`composer maps-check` (обновит `module-map`/`module-map.json`) и `composer docs-map`/`composer docs-check`.

DDL-порядок графа для справки: `card_ruleset` не имеет FK; `card_set` → `user`; `card_definition` → `card_set`/`file`; `card_deck` → `user`; `card_deck_entry` → `card_deck`/`card_definition`; `card_table` → `user`; `card_table_seat` → `card_table`/`user`/`card_deck`; `card_table_setup` → `card_table`/`card_table_seat`/`card_definition`; `card_zone` → `card_table`/`card_table_seat`; `card_instance` → `card_zone`/`card_definition`/self/`card_table_seat`; `card_counter` → `card_table`; `card_override` → `card_instance`; `card_link` → `card_table`/`card_instance`; `card_guide_section` без FK; `card_table_delivery` → `card_table`. Циклов нет.

## 5. Сервисы, порты и заглушки шага 1

### 5.1 Бэкенд

Реализуется в шаге 1:

- `Card/Repository/CardRulesetRepository`: строки `card_ruleset`; `findByCode`, `findAll`, `add`; маппинг SmartTable-исключений в `CardInvalidException`/`CardNotFoundException`.
- `Card/Service/RuleSetManifestValidator`: разбор и проверка JSON по `Constant/RuleSetManifestSchema`, сборка DTO `RuleSetManifest`; без знания конкретных ruleset/type/зоны; проверяет в т.ч. глобальную совместимость одинаковых кодов полей между типами.
- `Card/Service/TypeSchemaMerger`: статeless-объединение выбранных типов манифеста в DTO `TypeSchema` (поля без дублей, блоки по виду блока в порядке первого появления, `required` = OR); ошибки — `CardInvalidException` (`CARD_INVALID`) на неизвестный/неактивный/дублирующийся тип или несовместимые поля.
- `Card/Service/RuleSetManifests implements IRuleSetManifests` — публичный порт для шагов 2–4 и seed:
  - `getByCode(string $code): RuleSetRecord` (любой `active`; нет — `CARD_NOT_FOUND`; битый/несовпадающий `code` — `CARD_MANIFEST_INVALID`);
  - `getList(bool $includeInactive = false): array<int, RuleSetRecord>` (по id asc);
  - `validateManifest(array $data): RuleSetManifest` — только валидация, возвращает DTO, при ошибке бросает `CARD_MANIFEST_INVALID`; никакого `bool`;
  - `resolveTypes(string $ruleset, array $types): TypeSchema` — читает манифест и объединяет типы через `TypeSchemaMerger` (для шага 2);
  - `ensureManifest(RuleSetManifest $manifest): bool` — принимает **уже провалидированный** DTO; `true`, если строка вставлена (`active=true`), `false`, если `code` уже есть (в т.ч. изменённая/выключенная — не трогает); bool возвращается только здесь.
- `Card/Service/CardHttpService` + `RuleSetViewAssembler`: `getRulesets()` возвращает JSON `[{ id, code, active, manifest }]` только активных правил (camelCase, `manifest` — канонический массив); публичное чтение, без актора. Битый stored manifest — `CARD_MANIFEST_INVALID` через ActionException-конверт.
- `Card/Action/GetRulesetsAction`: `IActionHandler`, маршрут `card.getRulesets`.
- `Card/Service/CardPortFactory`: `create(IServiceLocator): IRuleSetManifests` (через `ISmartTableContainer` → `ISmartTableGateway::open(CardRulesetTable::class)->records()`), `createHttp(IServiceLocator): CardHttpService`; action-порт через контейнер `Card`.
- `Card/Setup/SeedDkiManifestStep` (см. 3.4): `run(): void`, внутри `$manifest = validateManifest(...)` (DTO), затем `ensureManifest($manifest)` (bool игнорируется); ошибки валидации → `SetupException('SETUP_INVALID', ...)`.
- `CardSet/Field/CardFieldsHydrator` (см. раздел 4) и его использование в `CardDefinitionTable`.
- Исключения: `CardException extends ActionException`; `CardInvalidException` (`CARD_INVALID`), `CardNotFoundException` (`CARD_NOT_FOUND`), `RuleSetManifestInvalidException` (`CARD_MANIFEST_INVALID`; наследует `CardException`).
- Константы/Enum/DTO из разделов 3.2–3.4.

Не реализуется в шаге 1: HTTP-действия и сервисы `cardSet.*`, `card.*`, `cardDeck.*`, `cardTable.*`, `cardRuleset.*`, `cardRule.*`, игровые команды, SSE, Chat-тип, `IUserAccess`-проверки (кроме констант прав). У модулей `CardSet`/`CardDeck`/`CardTable`/`CardRules` в `module.config.php` портов и маршрутов нет; порты (`ICardSets`, `ICardDecks`, `ICardTables`, `ICardGuides` и их HTTP-сценарии) появятся вместе со своими планами с конкретными методами, без пустых интерфейсов «на будущее». Шаг 2 начинает с `IRuleSetManifests::getByCode`/`resolveTypes`, `CardDefinition`/`CardSet` таблиц и DTO, не меняя фундамент.

### 5.2 Фронтенд: API, мок-API и фикстуры

- `Cards/Card/Interface/ICardRulesetsApi.ts` — `getRulesets(signal?): Promise<RuleSetRecord[]>`.
- `Cards/Card/Service/CardRulesetsApi.ts` — транспорт:
  - `const res = await engine.runAction<RuleSetRecord[]>('card.getRulesets', undefined, signal);`
  - успех: `res.success === true && Array.isArray(res.data)` → вернуть `res.data`;
  - отказ: при `!res.success || res.data === null` (или `res.data` не массив) бросить `ActionFailure(res.error?.code ?? 'INTERNAL', res.error?.message ?? 'Не удалось загрузить системы правил', res.error?.details)`; `ActionFailure` — из `Core/Engine/Service/ActionFailure`, код/сообщение/детали сохраняются для UI; не возвращать тихий пустой список.
- `Cards/Card/Mock/rulesetManifests.ts` — типизированные фикстуры двух манифестов (`dki`, `duel`, multi-types, обновлённые ниже); `mockCardRulesetsApi.ts` — реализация `ICardRulesetsApi`, возвращает `structuredClone` фикстур (мутации потребителя не портят эталон).
- `Cards/CardSet/Mock/cardSetFixtures.ts` — по набору и несколько определений на каждую систему: DKI `typed`-карты (`types: ['hero']`, `types: ['creature']`, multi-types `types: ['enchantment', 'wall']` и `types: ['artifact', 'creature']` с объединёнными полями, включая `wall` и `tags`), `duel` (`fighter`, `scout`, multi-type `['fighter', 'scout']`) и карта-картинка `form: 'image'`, `types: []`, `fields: {}`, `imageId` задан.
- `Cards/CardDeck/Mock/cardDeckFixtures.ts` — деки `dki/commander` и `duel/arena` с записями `CardDeckEntry` (включая count > 1 и `count = 1`).
- `Cards/CardTable/Mock/cardTableFixtures.ts` — примеры `TableSetup` (DKI: герой в `hero`, 2 стартовые стены в личной зоне `battlefield`; duel: `hero`-зоны нет, ручные выборы в других зонах/без них), `CardInstance` (общая зона с nullable owner/controller, рубашка, повёрнутая карта, `isToken` с `sourceInstanceId` без типа `token`), `Counter` (типы из двух систем), `Override` (значение без null), `TableVersion` на обеих системах.
- `Cards/CardRules/Mock/cardGuideFixtures.ts` — по одному разделу `CardGuideSection` для `dki` и `duel`.
- PHP-фикстуры: `Cards/Card/tests/Fixture/DuelManifest.php` (манифест второй системы, multi-types), `Cards/Card/tests/Fixture/CardsMysqlTables.php` (установка/снос всех таблиц Cards через `Cards/*Schema::getTableClasses()`, с `TestDatabaseGuard`/`MysqlSchemaFixture`; учитывает FK на `user`/`file`), `Cards/Card/tests/Fixture/CardsFixtureData.php` (минимальные строки домена на двух системах: наборы, определения multi-types и image, деки, стол/стулья/зоны/экземпляры/счётчик/оверрайд/связь/раздел правил/доставка для проверки схемы и FK). Фикстуры не являются продакшен-сервисами и не попадают в `Service/`.

## 6. Тесты и гейты

### 6.1 Бэкенд (PHPUnit/PHPStan/PHPCS)

Тестовые классы (неймспейс `Mifrial\Cards\<Module>\Tests`; тестсьют `cards` рекурсивно по `modules/Cards` — без маски `*`):

1. **`Card/tests/RuleSetManifestValidatorTest.php`** (без MySQL): валидны DKI (7 типов, включая `wall`, 8 зон, 12 типов жетонов) и `DuelManifest`; для каждого нарушения схемы — `CARD_MANIFEST_INVALID`: лишний/недостающий ключ, битый код, дубль кода режима/типа/поля/зоны/жетона, неизвестный тип поля/блок/зона/scope/visibility/source, неверные типы значений/границы `min>max`, поле не в layout / в двух блоках / неизвестное в layout, несовместимый тип поля с блоком (`stats` теперь допускает `number|text|bool`), `image` в не-art, `private`/`ownerOnly` у табличной зоны, `drawFromDeck` без deck-зоны, `seatDeck` не на deck-зоне, дубль `field.code` между типами с разными `type`/`title` (и допустимость одинаковых с разным `required`), пустой `types`/`fields`. Отдельный кейс «произвольный новый ruleset с другими кодами проходит» (универсальность, без DKI-ветвлений).
2. **`Card/tests/TypeSchemaMergerTest.php`** (без MySQL): объединение `artifact + creature` и `enchantment + wall` DKI даёт поля без дублей (`mana_cost`, `tags`, `unique`, `description` один раз; добавляются поля `creature`/`wall` и т.п.), `required` = OR, блоки по виду в порядке первого появления с накоплением уникальных полей; `fighter + scout` duel; неизвестный/неактивный/дублирующийся в списке тип и несовместимые объявления — `CARD_INVALID`; пустой список типов отвергается для typed.
3. **`Card/tests/RuleSetManifestsMysqlTest.php`** (MySQL): установка `card_ruleset`; `validateManifest(DkiManifest::data())` возвращает DTO и не выполняет запись; `ensureManifest` для DKI создаёт строку и возвращает `true`; повторный вызов возвращает `false` и не дублирует; ручная правка строки (изменить `manifest`/`title`, `active=false`) + повторный запуск `SeedDkiManifestStep` (`run(): void`) не перезаписывает; `getByCode`/`getList` (active/inactive); дубль `code` — `CARD_INVALID`; невалидный `manifest` при загрузке — `CARD_MANIFEST_INVALID`; `ensureManifest` для `duel` проходит и читается; `resolveTypes` возвращает объединённую схему. `CardSchemaAndSetupTest` (состав setup/шагов) и `CardsSetupBootTest` (id шага `Cards/Card:seed.dki-manifest` через `bootSetup()`/`ModuleSetupCollector`) проверяют шаг seed и раздельность контрактов (`validateManifest` → DTO, `ensureManifest` → bool, `ISetupStep::run` → void).
4. **`Card/tests/CardSchemaAndSetupTest.php`** (без MySQL): точные списки `getTableClasses()` всех пяти `Schema` и `*ModuleSetup` (совпадают с таблицами раздела 4.2), отсутствие data-шагов у CardSet/CardDeck/CardTable/CardRules, `CardSchema`/`CardModuleSetup` содержат `CardRulesetTable`/`SeedDkiManifestStep`.
5. **`Card/tests/CardsSchemaMysqlTest.php`** (MySQL, `CardsMysqlTables`/`CardsFixtureData`): создаются все 15 таблиц (с предварительными `user`/`file` через штатные схемы); повторный `updateTable` идемпотентен; проверяются ключевые ограничения: уникальности `card_ruleset.code`, `card_deck_entry(deck_id, definition_id)`, `card_table_seat(table_id, position/user_id/reserved_user_id)`, `card_zone(table_id, scope_key, code)`, `card_table_setup(...)`, `card_counter(...)`, `card_override(instance_id, field)`, `card_link(...)`; `setNull`/`cascade` поведения ссылок; вставка минимальных строк на `dki` и `duel`, включая multi-types `types` и `form=image`; снос таблиц в обратном порядке без ошибок FK.
6. **`Card/tests/CardDefinitionJsonMysqlTest.php`** (MySQL): roundtrip `card_definition.fields` — запись пустой карты `fields=[]` даёт в сырой JSON-колонке `{}` (не `[]`), чтение возвращает пустую карту, повторная запись снова `{}`; непустая карта `{"hp":18}` сохраняет ключи/значения и сырой JSON-объект; не-объект (непустой список/скаляр) отвергается; `types` JSON-список roundtrip; `form=image` с `types=[]`. Также проверка `card_override.value`: запись `null` в required `JsonField` отвергается SmartTable (`FIELD_REQUIRED`), валидное значение без null проходит.
7. **`Card/tests/CardHttpMysqlTest.php`** (MySQL, по образцу `KeywordHttpMysqlTest`): `dispatch('card.getRulesets', null)` **без актора** и без ключей — `success=true`, возвращаются только активные правила (неактивная строка исключена), JSON camelCase (`id`, `code`, `active`, `manifest`, вложенные `tokenTypes`, `ownerOnly` и т.п., без snake_case); при испорченном/невалидном stored `manifest` — `success=false`, `error.code='CARD_MANIFEST_INVALID'`; лишний/неизвестный параметр/битый JSON тела не ломает контракт (ошибка порядка `INVALID_PARAMS`/`CARD_*` по Kernel); проверка конверта без trace в проде (как в остальных HTTP-тестах).
8. **`Card/tests/CardsSetupBootTest.php`** (без MySQL): `ApplicationFactory::bootSetup(dirname(__DIR__, 4))` + `ModuleSetupCollector::collect()` резолвит closure setup `Cards/Card` в `CardModuleSetup` и class-string setup остальных четырёх модулей; у `CardModuleSetup` есть шаг `Cards/Card:seed.dki-manifest`, четыре остальных — без data-шагов; `getTableClasses()` не обращается к БД. `CardPortBootTest` дополнительно: `ApplicationFactory::boot()` поднимает все пять lazy-контейнеров, `ICardContainer->get(IRuleSetManifests::class)` реализует порт; в `ModuleManager::getRoutes()` есть `card.getRulesets` и нет посторонних Cards-маршрутов; `CardPermissionKeys` содержит ровно пять ожидаемых ключей.
9. **`CardSet`/`CardDeck`/`CardTable`/`CardRules`**: отдельных сервисных тестов в шаге 1 нет; их схемы покрыты `CardsSchemaMysqlTest`; при добавлении DTO-классов (`CardTypeRef`, `TableKind`, `TableVersion`) — простой unit на геттеры/значения в `Card/tests`.

Команды из `www/mifrial` (перед MySQL-тестами поднять тестовый контейнер `tools/test-mysql/up.sh`, не запускать два PHPUnit одновременно):
- `composer cs-fix`, `composer cs-check`, `composer quality` (или `composer stan` + `composer test:unit` — обязательная итерационная самопроверка);
- `composer test:module cards` (сьют `cards`, MySQL-тесты сами skip без БД);
- `vendor/bin/phpunit --no-coverage -c phpunit-db.xml.dist --filter Cards` (MySQL-полоса Cards на `127.0.0.1:3307`);
- `php bin/setup.php` на тестовой/локальной БД как ручная проверка идемпотентного seed (повторный запуск не меняет данные).

### 6.2 Фронтенд (Vitest/ESLint/Prettier)

1. `Cards/Card/__tests__/Service/cardsModule.test.ts` (без монтирования Vue; `resetMenuRegistry()`/`resetPermissionRegistries()`): `registerCardModule()` регистрирует категорию `cards` с пятью действиями, у которых **уникальные `key`** и правильные `permissionKey` (`getPermissionKeys()` ровно `['cardSet.create', 'cardDeck.create', 'cardTable.create', 'cardRuleset.manage', 'cardRules.manage']`); секция `cards` не попадает в `getMenuTree()` пока нет пунктов; константы секции (`id='cards'`, заголовок, иконка, order 50) и владение из `Card`; после регистрации всех пяти `register*Module()` нет пунктов меню в никуда и нет исключений `assertMenuTree`.
2. `Core/User/__tests__/Service/permissionRegistry.test.ts` (расширение) + `Core/User/__tests__/Service/permissionKeyService.test.ts` (новый): старый формат `category.action` сохранён; действие с `permissionKey` даёт плоский ключ; `PermissionKeyService.getPermissionKey` возвращает override/fallback; `buildColumns` собирает уникальные колонки-действия по `action.key` в порядке первого появления (включая пять действий Cards с уникальными ключами и не склеивает колонки по подписи), `findAction` возвращает действие строки; тест матрицы/колонок на уровне сервиса: для действий Cards `getPermissionKey` не зависит от `category.key`, `isChecked`/`toggle`-семантика ключа (`modelValue.includes(permissionKey)`) даёт плоский ключ, для старых категорий — прежний; дубль категории не дублирует; старые ожидания `getPermissionKeys` не ослабляются.
3. `Cards/Card/__tests__/Service/mockCardRulesets.test.ts`: `mockCardRulesetsApi.getRulesets()` возвращает две системы (`dki`, `duel`); DKI содержит 7 типов (включая `wall`, без `construction`/`token`), 8 зон (нет зоны `constructions`, есть `battlefield` с ручным стартом), 12 типов жетонов, все заявленные типы полей/слоты; `duel` отличается набором типов/полей/зон/жетонов и поддерживает image-карту в фикстурах; повторное чтение возвращает независимую копию (`structuredClone`). Проверка фикстур наборов/дек/столов на двух системах, включая multi-types (`artifact+creature`, `enchantment+wall`) и `form=image`.
4. `Cards/Card/__tests__/Service/cardRulesetsApi.test.ts`: `CardRulesetsApi.getRulesets()` извлекает `data` из `ActionResponse` только при `success && Array.isArray(data)`; при успехе возвращает массив; при `success:false` или `data:null`/не массиве бросает `ActionFailure` с сохранёнными `code/message/details`; `mockCardRulesetsApi` возвращает данные без вызова Engine.
5. `router/__tests__/moduleRoutes.test.ts` — существующий прогон (пустые `cardsRoutes`/`cardsAdminChildren` не ломают маршруты); при необходимости расширить проверкой, что `cardsRoutes`/`cardsAdminChildren` — массивы и подключены в `moduleRoutes` без дублей.
6. Точечные прогоны из `draft-front_1.2ds`: `npx vitest run src/modules/Cards/Card/__tests__/Service/cardsModule.test.ts src/modules/Cards/Card/__tests__/Service/mockCardRulesets.test.ts src/modules/Cards/Card/__tests__/Service/cardRulesetsApi.test.ts src/modules/Core/User/__tests__/Service/permissionRegistry.test.ts src/modules/Core/User/__tests__/Service/permissionKeyService.test.ts src/router/__tests__/moduleRoutes.test.ts`; итерационно `npm run format`, `npm run lint`. Dev-сервер не запускать; полный `npm run test`, `npx vue-tsc --noEmit`, `bash tools/test-full.sh` — после ручной проверки пользователем и с его подтверждения.

### 6.3 Документация

Из `www/mifrial`: после реализации `composer maps`, `composer docs-map`, затем `composer maps-check` и `composer docs-check`. В рамках планирования этого шага изменяется только `docs/tr/cards-plan-01-contracts.md` и пересобирается `doc-index` (`composer docs-map`/`composer docs-check`); статус шага в `cards-roadmap.md` и `cards-worklog.md`, а также правки формулировок из раздела 3.6 — только после решения руководителя/реализации (в этом плане не меняются).

## 7. Порядок работ и оценка

1. Права: `Core/User` (`PermissionAction.permissionKey`, `PermissionKeyService`, `PermissionMatrix.vue`, тесты) + константы/категория Cards (решение A уже принято, развилки нет).
2. Бэкенд-каркас: `composer.json`, `config/modules.php`, `module.config.php`, контейнеры/интерфейсы контейнеров пяти модулей; `phpunit.xml.dist` сьют `cards` рекурсивно по `modules/Cards`.
3. Контракты `Card`: Enum/Constant схемы манифеста/DTO манифеста/порт/валидатор/TypeSchemaMerger/репозиторий/сервис/seed DKI/HTTP `card.getRulesets`; `Table/CardRulesetTable`, `Schema`, `Setup`.
4. Схемы остальных модулей: таблицы (включая multi-types `card_definition` с `form`/`types` и `CardFieldsHydrator`), `Schema`, `Setup` (15 таблиц).
5. Бэкенд-тесты: валидатор, merger, seed/идемпотентность, JSON roundtrip/override null, схема/Setup MySQL, HTTP `card.getRulesets`, port boot/`bootSetup`/ключи прав; фикстуры DKI/duel и MySQL-фикстуры.
6. Фронтенд-каркас: секция `cards`, категория прав/матрица, DTO/Enum/Constant всех пяти модулей (multi-types), `ICardRulesetsApi` + real/mock API с обработкой `ActionResponse`, `Mock`-фикстуры двух систем, `init.ts`, `Cards/routes.ts`, `main.ts`, `router/moduleRoutes.ts`.
7. Фронт-тесты (меню/права/матрица/моки/API/маршруты), format/lint/vitest.
8. `architecture.md` (рёбра/модули/таблицы-владение), `composer maps`/`docs-map`/`docs-check`; затем независимое ревью, ручная проверка пользователем (CLI setup + ответ `card.getRulesets` в mock/real), полный гейт только по подтверждению.

Оценка: 2,5–3 рабочих дня (20–24 часа) одного разработчика: ~0,5 дня права/`Core/User`/матрица, ~0,5 дня каркас, ~0,5–0,75 дня манифест/валидатор/merger/seed, ~0,5 дня 15 таблиц/Setup/гидратор, ~0,5–0,75 дня тесты PHP/MySQL, ~0,5 дня фронт-каркас/моки/тесты и документация. Без экранов и ручного UI-тестирования.

## 8. Риски и открытые вопросы

Риски:
- **Multi-types и объединение полей/блоков.** Несколько типов могут объявлять одно поле; правило совместимости (`type`/`title` совпадают, `required` OR) и порядок слияния блоков должны быть едиными в валидаторе манифеста, `TypeSchemaMerger`, фикстурах и шаге 2. Глобальная проверка совместимости в валидаторе и unit-тест merger обязательны; иначе одно и то же поле получит разные типы/подписи в разных сочетаниях.
- **`card_definition.fields` как JSON-объект.** Обычный `JsonField` схлопывает `{}` в `[]` и теряет форму; поэтому обязательны `CardFieldsHydrator` + `preserveObjectMaps: true` и тест сырой JSON-колонки. Без него пустая карта полей записывается как `[]` и ломает контракт «поля — карта».
- **`Override.value` и NOT NULL.** `JsonValue` фронта включает `null`, а required `JsonField` его отвергает; принято: `OverrideValue` без null, снятие оверрайда = удаление строки, тест MySQL на отказ `null`. Не расширять колонку до nullable без отдельного решения.
- **Стартовое наполнение без DKI-зависимостей.** Механизм опирается только на `starting` зон и таблицу `card_table_setup`; нельзя вводить коды/типы «конструкция»/«компаньон»/«герой» в ядро. Лимит `manual` в зоне `battlefield` (0..6) — данные манифеста; при появлении героя с большим стартовым набором правится манифест, не код/DDL. `TableSetup` должен принимать выборы для любой зоны с `source=manual`, а не только для `hero`.
- **Цикл FK `card_table.turn_seat_id` и `chat_id`.** Решаются `IntField` без FK; связь валидирует сервис. Nullable unique решаются `scope_key` и отдельными unique по `user_id`/`reserved_user_id`; пересечение двух колонок проверяет сервис шага 4.
- **`PermissionMatrix.vue`.** После введения `permissionKey` нельзя оставлять строковую склейку `category.key.action.key` в компоненте и колонки, теряющие объект действия: иначе чекбоксы Cards будут показывать/писать неверный ключ. Требуется переделка на объект действия + `PermissionKeyService` и тест.
- **Содержание DKI.** Поля `wall`/`mana_cost`/`leadership_cost`/`attack`/`health` выбраны как `number`/`text` с учётом формул (`Стена 2`, `4Х`, `3 + Ур.`); при желании продукта хранить формулы структурно это правка даных манифеста/шага 2, не ядра. Полный контент 30 карт, конкретные таланты и стартовые раскладки не входят.
- **Совместимость тестовой БД.** Тестовый MySQL общий (`powerscale_test`), фикстуры Cards должны использовать `MysqlSchemaFixture`/`TestDatabaseGuard`, создавать `user`/`file` при необходимости и сносить таблицы в порядке, обратном FK; не запускать PHPUnit параллельно.

Открытые вопросы: нет — права (A), multi-types, стартовые зоны, `wall`-поля, `Override.value`, `fields` roundtrip и формат `ensureManifest` решены в плане. Остаётся только процедурная правка формулировок `cards-roadmap.md` руководителем (список в 3.6), не блокирующая реализацию.

## 9. Критерии готовности

- Все пять модулей зарегистрированы на бэке (`composer.json`, `config/modules.php`, `module.config.php`, контейнеры/локаторы) и фронте (`init.ts`, `main.ts`, `Cards/routes.ts`, `router/moduleRoutes.ts`); секция `cards` принадлежит `Cards/Card`, пустая в дерево не попадает; секция `administration` не дублируется; `architecture.md` фиксирует модули, рёбра и таблицы-владение.
- `Core/User` расширен `PermissionAction.permissionKey` (решение A), матрица переделана на объект действия/`PermissionKeyService`; категория Cards даёт ровно пять плоских ключей с уникальными `key` действий; бэкенд-константы совпадают.
- Контракты/DTO/Enum/Constant из раздела 3 существуют, JSON-лексика совпадает на фронте и бэке; `RuleSetManifest` валидируется по схеме без DKI-ветвлений; multi-types (`types[]`, объединение полей/блоков без дублей, `tags` для Признаков) работают через `TypeSchemaMerger`; `CardDefinition` хранит `form`, `types`, `fields` как JSON-объект с roundtrip `{}`; `Override.value` без null и проверен тестом.
- Все 15 таблиц SmartTable создаются через `Schema/*` и `Setup/*ModuleSetup`; повторный setup/CLI безопасен; `validateManifest`/`ensureManifest` разделены (`bool` только у `ensureManifest`, `ISetupStep::run(): void`); seed DKI идемпотентен и не перезаписывает правки админа; DKI-манифест содержит 7 типов (включая `wall`, без `construction`/`token`), стартовые зоны без конструкций (старт: 1 герой, 0 талантов; герой определяет стартовые карты через `TableSetup`/`manual`-зоны); минимальная вторая система `duel` проходит валидатор/merger и используется фикстурами/моками.
- Публичное чтение `card.getRulesets` работает без актора (только active, camelCase, ошибки конвертом), `CardRulesetsApi` корректно извлекает `.data` и бросает `ActionFailure`; `bootSetup()` собирает все пять Cards setup и шаг seed; ownership/админ-проверки явно распределены по шагам 2–8.
- PHP: unit/MySQL-тесты Cards, `composer cs-check`, `composer stan`, `composer test:unit`, сьют `cards` зелёные (MySQL-тесты — на тестовом контейнере); фронт: `npm run format`, `npm run lint`, точечные vitest зелёные; `composer maps-check`/`composer docs-check` без новых ошибок.
- Новые DKI-специфичные ветвления в коде/схеме отсутствуют; второй ruleset и новые типы добавляются данными.
- Ручная проверка пользователем (CLI setup/повтор, `card.getRulesets` в mock/real) пройдена; полный `tools/test-full.sh` запускается только по его подтверждению. Статус шага в роудмапе/worklog обновляется после гейтов.

## 10. Что не входит в шаг

- Экраны/страницы/компоненты, маршруты `/cards/*`, пункты меню `cardTables`/`cardDecks`/`cardSets`/`cardRules`, админ-вкладки манифеста и правил.
- CRUD наборов, карт, дек, столов; `TableSetup`-материализация; игровые команды, зоны/приватность в рантайме, CAS-сценарии, SSE/outbox-запись, Chat-тип/чат стола, rich-text/санитайзер, редакторы манифеста/правил, seed/страница `CardGuide`.
- Импорт колод/правил из Markdown, парсер, движок правил DKI, расчёт урона/стека/XP, проверка лимитов 2/1, Маны и Лидерства, случайный добор N.
- Версии/снимки definition и манифеста; отдельный журнал мимо Chat; общий SSE-хаб; `Roleplay/*` в новых модулях.
- Правки `cards-roadmap.md`, `cards-worklog.md` и `architecture.md` в рамках планирования (перечислены для реализации/руководителя, но в этом заходе не вносятся).
