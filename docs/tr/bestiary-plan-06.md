# План 06 — Паки существ: разделы и вариации под ревизии

**Статус:** ~СДЕЛАНО~
**Реализация:** ~PHP~, ~VUE~, ~МОК~.
**Опираться на:** ~PHP~ (`LoreSectionTable`/`LoreTreeValidator` (`MAX_SECTIONS = 500`,
`MAX_DEPTH = 5`), `LoreSectionRepository::replaceTree(int $worldId, array $sections, DateTime $now)`
и транзакцию в `LoreWorlds::saveTree()` — но без удаления раздела со ссылками: `section_code` —
обычная строка, а не FK; `GameNpcTagSchema`/`GameModuleSetup` как образец отдельной карты схемы;
`BestiaryCopier::copyTo(int $creatureId, string $targetScope, RequestActor $actor, ?int $gameId,
?int $targetSpaceId, ?int $targetRevision, ?array $choices): CopyResult`; `CopyResult::isConflicted()`;
`IBestiaryCreatures::create()` пишет сразу (внутри своей транзакции), поэтому несколько копий
оборачиваются в общий `ISmartTableGateway::transaction()`; признак неудачи — `CopyResult::creature === null`,
а не только `isConflicted()`; `ICharacterSheetEngines::remap(..., ?int $sourceSpaceId = null)`
— 6-й аргумент уже есть, менять интерфейс не нужно; `BestiaryAccess` (личное — владелец, общее —
только `bypass`, игра — `IBestiaryGameScope`), `BestiaryPortFactory`, `module.config.php`;
`IRuleSpaces::get()/getRevision()` с обязательной проверкой `RuleSpaceRecord::isActive()` — сам `get()`
активность не проверяет), ~НЕ ОСНОВА~ (текущий UX `LoreSectionEditor.vue` и `BestiaryPicker.vue` — образцы, а не контракт). Редактор существа — публичный `CharacterSheetEditor` из `Character/init.ts` через обёртку `BestiaryCreatureSheetDialog.vue`: лист совпадает с листом NPC (`requireRace=false`, без лимитов создания); различия только в хранении шаблона и принадлежности к набору.

См.: [`bestiary-concept.md`](bestiary-concept.md), шаг B6;
[`bestiary-plan-04.md`](bestiary-plan-04.md) (перенос через `copyTo`);
[`bestiary-plan-05.md`](bestiary-plan-05.md) (пикер); [`architecture.md`](architecture.md) (рёбра);
[`php-coding-standards.md`](php-coding-standards.md) (потолок в 6 зависимостей конструктора).

## 1. Цель и границы

Дать бестиарию точку входа в левом меню: **паки существ** — переиспользуемые подборки шаблонов
бойцов, устроенные как список игр. Внутри пака — дерево разделов (как в лоре и в пространствах)
и существа из B1–B5. Один пак может иметь несколько **вариаций** под разные пространства/ревизии;
список паков при этом не дублируется («Разбойники», а не «Разбойники-1/2/3»).

Вне шага: подключение паков к игре и фильтр пикера — B7; изменение `game_npc`, спавна и боевого
контура — нет; третий `kind` участника боя не вводится. Существа остаются строками
`bestiary_creature`, паки — только надстройка-контейнер. Новых импортов `Bestiary → Game` (PHP и Vue)
не добавляется: унаследованные `IGameContainer` в `BestiaryPortFactory` и `getGameApi()` в двух
компонентах B3/B5 — технический долг, который здесь не расширяется. Ребро `Bestiary → RuleSpace`,
напротив, новое и разрешено [`architecture.md`](architecture.md): PHP импортирует только
`IRuleSpaces` через `IRuleSpaceContainer`, не таблицы и сервисы RuleSpace.

## 2. Модель и таблицы

| Таблица | Поля | Ключи |
| --- | --- | --- |
| `bestiary_pack` | `id`, `code` (StringField 64), `name` (255), `description` (TextField), `icon` (64), `scope` (StringField 16 — только `personal`/`shared`), `owner_id` (UserReferenceField, nullable, `setNull`), `active` (BoolField, default `true`), `sort_order` (IntField, default 0), `created_at`, `updated_at` | индексы `code`, `scope`, `owner_id`, `active`; уникальность кода проверяется в сервисе (см. ниже) |
| `bestiary_pack_section` | `id`, `pack_id` (ReferenceField → `bestiary_pack`, `cascade`), `code` (64), `name` (255), `description` (TextField), `parent_code` (StringField 64, nullable, **без FK**), `sort_order`, `icon`, `updated_at` | unique `(pack_id, code)`; индекс `parent_code` |
| `bestiary_pack_variation` | `id`, `pack_id` (ReferenceField → `bestiary_pack`, `cascade`), `space_id` (IntField, **не** ReferenceField), `space_code` (64, снимок кода мира), `revision` (IntField), `source_variation_id` (IntField, nullable, самоссылка без FK), `active` (BoolField, default `true`), `created_at` | unique `(pack_id, space_id, revision)`; индексы `source_variation_id`, `active` |
| `bestiary_pack_creature` | `id`, `variation_id` (ReferenceField → `bestiary_pack_variation`, `cascade`), `creature_id` (ReferenceField → `bestiary_creature`, `cascade`), `section_code` (StringField 64, nullable, **без FK**), `sort_order` | unique `(variation_id, creature_id)` |

- SmartTable: необязательность поля — отсутствие `'required' => true` (`nullable` как опции нет);
  `setNull` — 4-й аргумент конструктора `ReferenceField`/`UserReferenceField`; составные уникальные
  ключи — `defineUniqueKeys()`, одиночные — `'unique' => true` в `FieldSettings`. DDL ставится setup-ом
  из карт, индексы — `IndexSchema`.
- `code` пака **не** уникален на уровне БД: у `personal`-паков своё пространство имён (владелец), у
  `shared` — общее. Глобальный `UNIQUE(code)` не дал бы двум пользователям создать «Разбойников», а
  `UNIQUE(owner_id, code)` не работает для `shared` с nullable `owner_id`. По образцу
  `AssetCollectionRepository::findByModuleAndCode()` добавляется
  `BestiaryPackRepository::findByScopeAndCode($scope, $code, $ownerId)`; `BestiaryPacks::create()`
  проверяет `personal` по `(owner_id, code)`, `shared` — по коду среди `shared`-паков; конфликт —
  `BESTIARY_CONFLICT`. В БД — обычный индекс по `code`.
- `space_id` — часы правила (`rule_space.id`), не FK: Bestiary не импортирует таблицы RuleSpace.
  `space_code` — снимок кода, проставленный при создании вариации; при переименовании мира не
  синхронизируется, сравнение при подключении к игре идёт по свежему коду из `IRuleSpaces`.
  `spaceName` в JSON вариации — живое имя из `IRuleSpaces::get()`, колонки в БД нет; при недоступности
  мира подставляется `spaceCode`. Вхождения несут `creatureName` из библиотеки — только подпись для UI,
  ключ входа остаётся `creatureId`.
- `source_variation_id` — lineage вариации, по образцу `source_creature_id` существа: отдельной
  lineage-таблицы нет.
- Одно существо может входить в несколько вариаций **с одной парой** `(spaceId, revision)` — в
  разных паках; в пределах одного пака вариации уникальны по этой паре, поэтому одно существо не
  может входить в две вариации одного пака (см. §4). Membership — отдельная строка, колонок
  `pack_id`/`section_code` в `bestiary_creature` нет.
- `scope` у пака — `personal` (владелец) или `shared` (пишут только `bypass`). `game`-паков нет:
  игровые существа остаются черновиками конкретной игры вне паков.
- **Удаление = деактивация** (`active`, по образцу `notes.active`, `notes-roadmap.md`): паки и
  вариации скрываются из списков и пикера, но строки остаются; подключённые к игре вариации остаются
  читаемыми. Физического `DELETE` в B6/B7 нет. `bestiary.setPackActive` доступен владельцу
  `personal`-пака и `bypass` для `shared`. Деактивированный пак скрывается из `findPackPage`, но
  `bestiary.getPack(packId)` остаётся доступен владельцу/bypass — иначе его нельзя повторно активировать.
- `BestiarySchema::getTableClasses()` дополняется четырьмя картами после
  `bestiary_creature`/`bestiary_creature_tag`. Setup ставит DDL; отдельной миграции данных нет —
  существующие существа остаются «беспаковыми» и доступны через старые пути B3/B5.

## 3. Разделы

- Дерево по `parent_code` → `code` другого раздела того же пака; корень — `parent_code = null`.
  Паттерн повторяет `lore_section`. `section_code` вхождений — **обычная строка, не FK**, поэтому в
  отличие от Lore раздел со ссылками можно удалить: при удалении `section_code` всех вхождений
  **всех вариаций пака** обнуляется в той же транзакции. Существа при этом не удаляются.
- `BestiarySectionTreeValidator::validate(array $sections): array` — `MAX_SECTIONS = 500`,
  `MAX_DEPTH = 5`, уникальность `code`, неизвестный родитель, циклы. Ошибка — существующий
  `BESTIARY_INVALID` с разными сообщениями (как `LORE_INVALID` в `LoreTreeValidator`), новых кодов
  на каждое условие не вводится.
- `BestiaryPackSectionRepository::replaceTree(int $packId, array $sections, DateTime $now): void`
  вызывается внутри `ITransactionRunner::run()`/`gateway->transaction()`: удалить старое дерево,
  вставить новое, обнулить `section_code` для кодов, исчезнувших из дерева. `code` существующего
  раздела менять запрещено — это идентификатор, на который ссылаются вхождения; доступны только
  name/description/icon/sortOrder/parentCode. `section_code` в `setPackCreature` проверяется на
  принадлежность паку.

## 4. Вариации под ревизии

- Вариация = `(packId, spaceId, spaceCode, revision)`, уникальна в пределах пака. Дерево разделов
  принадлежит паку и **общее для всех вариаций**; различается только состав существ.
- `bestiary.createPackVariation(packId, sourceVariationId|null, spaceId, revision)`:
  1. `IRuleSpaces::get(spaceId)` + `RuleSpaceRecord::isActive()` и `IRuleSpaces::getRevision(spaceId,
     revision)`. `get()` сам активность не проверяет — проверка обязательна (как в `GameWorldGate`).
     `spaceCode` берётся из `RuleSpaceRecord::getCode()`, не из входа. Второй путь через
     `ICharacterRuleSlices::get()` здесь не используется: он нужен `copyTo()` внутри для сборки листа,
     а вариация проверяется один раз через `IRuleSpaces` — это и есть новое ребро `Bestiary → RuleSpace`.
  2. При `sourceVariationId`: для каждого существа исходной вариации вызывается
     `BestiaryCopier::copyTo($creatureId, $scope, $actor, null, $spaceId, $revision)`; у копии
     появляется новый `creatureId` и `source_creature_id` (lineage), затем создаётся вхождение с тем
     же `section_code`/`sort_order`; `source_variation_id` = исходная вариация. Простое переиспользование
     того же `creatureId` здесь **не** происходит. Теги при переносе не копируются — это существующее
     поведение B4 (`BestiaryCopier` не вызывает tag writer); в UI вариации теги показываются пустыми.
  3. `copyTo()` пишет каждую копию сразу и не транзакционен, поэтому **все** вызовы, создание вариации
     и вхождения оборачиваются в один `gateway->transaction()`. Признак неудачи —
     `CopyResult::creature === null` (проверять только `isConflicted()` мало: он смотрит на непустоту
     `conflicts`). Возвращаются `conflicts` + `choices`, записи нет (никаких частичных копий). Пустая
     вариация без `sourceVariationId` создаётся сразу.
- `scope` копий = `scope` пака. Для `personal` владелец копий — актор; для `shared` создание
  вариации доступно только `bypass` (иначе `copyTo('shared')` не пройдёт проверку прав). Пак с
  `active = false` новые вариации не создаёт (`BESTIARY_INVALID`); `setPackCreature` тоже отклоняет
  вхождение в неактивный пак/вариацию. Повторная активация — через тот же `setPackActive`.
- **Ревизия вхождений:** `setPackCreature` принимает существо только если
  `(version['spaceId'], version['rulesRevision'])` существа равно `(spaceId, revision)` вариации;
  иначе `BESTIARY_REVISION_MISMATCH` и предложение `copyTo` в вариацию нужной ревизии. Клиент не может
  наполнить вариацию существами другой ревизии в обход remap.
- **Правка существа из пака:** в контексте вариации `V` in-place, если `(spaceId, rulesRevision)`
  существа равно `(spaceId, revision)` вариации `V`. После введения проверки в `setPackCreature` это
  нормальный и единственный штатный путь; ветка «вхождение другой ревизии» возможна только для
  унаследованных/ручных данных — тогда in-place запрещён, открывается `BestiaryCopyDialog` и создаётся
  копия под ревизию `V`. CAS существа не меняется.
- Права вариации = права пака; проверки через новый `BestiaryPackAccess` (`BestiaryAccess` работает с
  `BestiaryCreatureRecord` и для паков не подходит). `scope` пака неизменяем: смена области/создание
  копии пака — отдельная операция, в B6 не входит.
- Несовпадение `(spaceId, revision)` вариации и игры при подключении запрещено (B7): подходящей
  вариации нет — создаётся новая через эту операцию.

## 5. PHP-слой

- Репозитории: `BestiaryPackRepository`, `BestiaryPackSectionRepository`,
  `BestiaryPackVariationRepository`, `BestiaryPackCreatureRepository`.
- Сервисы (дробим по ограничению ≤ 6 зависимостей конструктора и ≤ 10 публичных методов):
  `BestiaryPacks` (CRUD + доступ), `BestiaryPackAccess`, `BestiaryPackSections` (валидатор +
  `replaceTree`), `BestiaryPackVariationCreator` (создание вариации, `copyTo`, транзакция),
  `BestiaryPackVariations` (чтение/список/деактивация), `BestiaryPackMembers` (вхождения + проверка
  ревизии), `BestiaryPackViewAssembler` и три HTTP-сервиса — `BestiaryPackHttp` (паки/разделы),
  `BestiaryPackVariationHttp` (вариации/вхождения), `BestiaryPackPickerHttp` (выборка по вариациям).
  Третий сервис появился при реализации: 11 action'ов и новые репозитории не укладываются в потолок
  в 6 зависимостей одного Http-сервиса (`BestiaryHttpService` уже на потолке; `BestiaryCopyHttp` —
  прецедент отдельного Http-сервиса). Отдельно выделены `BestiarySectionTreeValidator` и
  `BestiaryVariationRules` (порт `IRuleSpaces`), чтобы не раздувать конструкторы сценариев.
- Проводка порта (по образцу `IBestiaryCreatures`): `BestiaryPortFactory::createPacks()` +
  `IBestiaryPacks::class => static fn (IServiceLocator $s) => ...` в `Bestiary/module.config.php`
  (обязательно ключ интерфейса — иначе Game не найдёт порт); Game получает его через
  `GamePortFactory::bestiaryPacks()` по образцу `bestiaryCreatures()`:
  `$serviceLocator->get(IBestiaryContainer::class)->get(IBestiaryPacks::class)` с проверкой типа и
  `KernelException('PORT_TYPE', 'Game requires IBestiaryPacks')`.
- Публичный порт `IBestiaryPacks` в `Interface/Service/` для B7:
  `getVariationForActor(int $variationId, int $userId): ?BestiaryPackVariationRecord` (в записи —
  `active`, `packId`, `packCode/name`, `spaceId`, `spaceCode`, `revision`),
  `creatureIdsForVariation(int $variationId): int[]`,
  `isCreatureInVariation(int $creatureId, int $variationId): bool`. Game импортирует только его.
  `getVariationForActor()` — **чтение**: `personal` только владельцу, `shared` — всем (как
  `BestiaryAccess::assertCanRead()`), при этом record несёт `packId`, `active` вариации,
  `packActive`, `spaceId`, `spaceCode`, `revision` и `canWrite`. Запись (`personal` — владелец,
  `shared` — `bypass`, как `assertCanWrite()`) — отдельный флаг `canWrite` в record: B7 использует
  его для кнопки «Создать вариацию», но не для `attach()` (подключение пишет в игру, а не в пак).
- DTO: `BestiaryPackRecord`, `BestiaryPackInput`, `BestiaryPackQuery`, `BestiaryPackView`,
  `BestiarySectionValues`, `BestiarySectionRecord`, `BestiaryPackVariationRecord`,
  `BestiaryPackCreatureRecord`, `PackVariationCreationResult`
  (`variation?` | `conflicts: BestiaryConflict[]` + `choices`). Значения (`code`, `name`, `scope`)
  валидируются на входе.
- Регистрация: `BestiarySchema` (4 карты), `module.config.php` (ports + routes, `csrf => true`),
  новая проводка в `BestiaryPortFactory` (в том числе `IRuleSpaces` через
  `IRuleSpaceContainer`), `BestiaryContainer` остаётся пустым, тесты — в `Bestiary/tests/`.
- Ошибки: переиспользуются `BESTIARY_INVALID`, `BESTIARY_CONFLICT`, `BESTIARY_DENIED`,
  `BESTIARY_NOT_FOUND`; единственный новый код — `BESTIARY_REVISION_MISMATCH` (B7). Actions
  бросают `ActionException`; `HttpStatusMapper` по умолчанию отдаёт 400 для всех кодов, кроме `CSRF`
  и `INTERNAL`, — отдельная запись для нового кода не нужна. Для detail-полей `{variationSpaceId, ...}`
  нужен отдельный exception с переопределённым `getErrorDetails()` (образец
  `GameBattleConflictException`): базовый `MifrialException` принимает только `(code, message, previous)`.

## 6. HTTP и DTO

| Маршрут | Вход | Суть |
| --- | --- | --- |
| `bestiary.createPack` | `code`, `name`, `description`, `icon`, `scope` | Создать пак; владелец — актор для `personal`. |
| `bestiary.updatePack` | `packId`, `name`, `description`, `icon`, `sortOrder` | `code` и `scope` не меняются. |
| `bestiary.setPackActive` | `packId`, `active` | Деактивация вместо удаления. |
| `bestiary.getPack` | `packId` | Пак + разделы + вариации + вхождения. |
| `bestiary.findPackPage` | `scope`, `query`, `cursor`, `limit` ≤ 100 | Список паков для меню/страницы; только `active = true`. |
| `bestiary.savePackTree` | `packId`, `sections[]` | Атомарная замена дерева + обнуление `section_code`. |
| `bestiary.createPackVariation` | `packId`, `sourceVariationId?`, `spaceId`, `revision` | Вариация с remap или пустая; `conflicts` без записи. |
| `bestiary.setPackActiveVariation` | `variationId`, `active` | Деактивация вариации. |
| `bestiary.setPackCreature` | `variationId`, `creatureId`, `sectionCode?`, `sortOrder` | Вхождение только совпадающей ревизии. |
| `bestiary.removePackCreature` | `variationId`, `creatureId` | Убрать вхождение; само существо не удаляется. |
| `bestiary.findPackCreatures` | `scope`, `variationIds[]`, `query`, `tags`, `cursor`, `limit` | Фильтр пикера по вариациям (объединение `IN`); отдельный маршрут, `bestiary.findPage` из B5 не трогается (у него уже 6 зависимостей в Http-сервисе и 7 полей в `BestiaryListQuery`). |
| `bestiary.findVariationCandidates` | `variationId`, `query?`, `tags?`, `limit?` | Кандидаты на вхождение: доступные актору существа пары `(spaceId, revision)` вариации, минус уже добавленные; `limit` ≤ 100. |

- `variationIds` фильтруется через `IBestiaryPacks::getVariationForActor()` — чужие личные вариации
  отбрасываются, а не дают утечку; пустой `variationIds` возвращает пустую страницу без запроса к БД.
  Возвращается `BestiaryPage`, где каждый элемент несёт `variationId` источника. `scope` во входе —
  не доверенный фильтр: сервер выводит его из вариаций (все вариации одного пака имеют один `scope`)
  и отвергает расхождение `BESTIARY_INVALID`. Деактивированные пак/вариация в выборку не попадают.

## 7. Vue

- `Bestiary/init.ts`: добавить `registerBestiaryModule()` (вызывает `registerMenuItem(BESTIARY_MENU_ITEM)`
  из `Core/UI/init`), **не** трогая существующую регистрацию API `registerBestiaryApi`; в `main.ts`
  импортировать `registerBestiaryModule` и `registerBestiaryPackApi`, оставить вызовы API в
  `registerApiLayer()` (добавить рядом регистрацию pack API) и вызвать `registerBestiaryModule()` в
  `bootstrap()` после `registerLoreModule()`, до `assertMenuTree()`.
- `Constant/Navigation/BESTIARY_MENU_ITEM.ts`: обязательное `kind: 'menuItem'`, `id: 'bestiary'`,
  `title: 'Бестиарий'`, `to: '/bestiary'`, `icon: 'mdi-paw'`, `order: 46`. Корневые позиции 45 (Lore),
  50 (Characters), 55 (Map), 56 (Scene), 60 (Games) уже заняты (Files — дочерний пункт раздела
  «Администрирование», на корневой порядок не влияет); сортировка по `order`, затем по id.
- `Bestiary/routes.ts`: `export const routes: RouteRecordRaw[]` с `/bestiary` и `/bestiary/:packId`,
  страницы через `() => import('@/...')`, `meta.title`/`meta.crumb` по образцу `Lore/routes.ts`, без
  route-perm (доступ к личным/общим пакам проверяется в PHP `BestiaryAccess`). Подключить
  `...bestiaryRoutes` только в `modules/Roleplay/routes.ts`; `router/moduleRoutes.ts` уже потребляет
  `roleplayRoutes` и правки не требует.
- Транспорт: `Interface/IBestiaryPackApi.ts`, `Interface/IBestiaryPackPickerApi.ts` (узкий фасад с
  единственным методом `findForVariations(query)`), `Service/BestiaryPackApi.ts`,
  `Mock/mockBestiaryPackApi.ts`, DTO в `Dto/Pack/`; один экспорт на файл, импорты через `@/`.
  Отдельные `registerBestiaryPackApi(api)` и `registerBestiaryPackPickerApi(api)` в `init.ts`
  вызываются рядом с `registerBestiaryApi` в `registerApiLayer()` (мок и реальный слой), фасады
  `getBestiaryPackApi()` / `getBestiaryPackPickerApi()` — там же. Так уже зарегистрированные
  `IBestiaryApi`/`IBestiaryPickerApi` не раздуваются и `BestiaryApi`/`mockBestiaryApi` не обязаны
  реализовывать pack-методы.
- `IBestiaryPickerApi` сейчас объявлен прямо в `init.ts:7-9` — нарушение правила «именованные типы
  только в `Dto/`/`Interface/`/`Enum/`». При B6 перенести его в `Interface/IBestiaryPickerApi.ts`,
  оставив в `init.ts` только фасады. Регистрация остаётся прежней (два ключа на один объект через
  `satisfies`), совместимость с B5 сохраняется.
- Запрос для нового режима — отдельный DTO `Dto/Pack/BestiaryPackCreatureQuery.ts`
  (`scope`, `variationIds`, `query`, `tags`, `cursor`, `limit`) и отдельный util
  `Utils/packPickerInput.ts`; `BestiaryQuery`/`pickerQuery` из B5 остаются неизменными.
- Мок: пак с двумя вариациями, конфликт remap, деактивация.
- `Page/BestiaryPacksPage.vue` — список/карточки паков с фильтром по области и поиском, кнопкой
  «Создать пак», пометкой деактивированных.
- `Page/BestiaryPackPage.vue` — только композиция трёх дочерних компонентов через `v-tabs` + `v-window`
  по образцу `GameDetailPage.vue`: вкладки «Наборы» (по умолчанию), «Разделы», «Вариации» (вместо
  «паков» в UI). Имя пака живёт в хлебных крошках (`Store/crumbs.ts`, как в `Lore/Store/crumbs.ts`),
  отдельного `<h1>` на странице нет:
  `Component/BestiarySectionEditor.vue` (дерево через общий
  `Core/UI/Component/Tree/TreeEditor.vue`, как в `LoreSectionEditor.vue` и `SectionTreeEditor.vue`;
  создание/правка через `Component/BestiarySectionDialog.vue`: код — кнопкой из названия через `slugify`,
  иконка — из `Constant/BESTIARY_SECTION_ICONS.ts`), `Component/BestiaryPackVariationPicker.vue`
  (диалог `Component/BestiaryVariationCreateDialog.vue`: пространство/ревизия/источник; композаблы —
  из публичного `RuleSpace/init.ts` — `useSpaceCatalog`, `useSpaceRevision`, а не из чужого
  `Composables/`), `Component/BestiaryPackCreaturesPanel.vue` (выбор вариации и проводник
  «папки-разделы / файлы-существа» из B8: `Component/BestiaryPackFileManager.vue`, перенос через
  `bestiary.movePackCreature`, см. [`bestiary-plan-08.md`](bestiary-plan-08.md)).
  Кнопки в топбаре через `Teleport to="#editor-actions"` по образцу
  `GameDetailPage.vue` зависят от вкладки: «Разделы» → «Добавить раздел», «Вариации» → «Добавить
  вариацию», «Наборы» → «Скопировать существо» и «Создать существо»; дублирующих кнопок в карточках
  нет. Копирование открывает
  `Component/BestiaryCreatureCopyDialog.vue` с вариацией, пикером `v-autocomplete` по
  `bestiary.findVariationCandidates` и разделом. Имя пространства показывается в списке вариаций и в
  обоих местах выбора вариации, `spaceCode`
  остаётся снимком. Логика дерева и валидация — в локальном
  `Service/BestiarySectionTreeService.ts` (инстанс в `Service/Instance/`), не в `.vue`; вынос в
  общий `Core/UI` сервис при необходимости — отдельной задачей.
- `Component/BestiaryPackVariationDialog.vue`: входные `packId`, `sourceVariationId?`, `spaceId`,
  `revision`; выход — созданный `variationId` либо `conflicts` + `choices` (исправление и повтор).
  Диалог пригодится B7 (импорт по динамическому `import()` из Game).
- `Component/BestiaryCreatureSheetDialog.vue` — слайдер `Core/UI/Component/SlidePanel.vue` поверх
  публичного `CharacterSheetEditor` из `Character/init.ts`: готовит черновик `bestiary:*` в сторе
  `characterDraft` — пустой лист на пару `(spaceId, revision)` вариации либо копию сохранённого
  (`characterHttpViewService.versionOf` → `characterBuildService.fromVersion`). Редактор получает
  `requireRace=false`, лимиты `null` из `Constant/BestiaryCreatureLimits.ts` (как у NPC) и локальный
  `actionsTarget` в шапке слайдера, чтобы кнопки «Сохранить/Черновик» не уезжали в топбар. На сохранение
  `CharacterBuild` переводится в плоский choices-документ через `characterHttpSaveService.documentOf`
  и уходит в `bestiary.create`/`bestiary.update`; имя при правке берётся из `choices['name']`, как у
  `game.updateNpc`, — нового поля в `bestiary.update` нет. Теги правятся вне редактора, в шапке
  слайдера: `v-combobox` с чипами по образцу `Game/Component/Detail/NpcCard.vue`; в API уходят метки,
  нормализация в code — задача транспорта. Старая JSON-форма
  `BestiaryCreatureEditor.vue` удалена: `sourceCreatureId`/`baseRaceCode` в UI больше не выставляются —
  раса приходит из редактора, происхождение остаётся внутренним фактом копирования. Созданный шаблон
  приклеивается к вариации через `setCreature` в `BestiaryPackPage.vue`; спавн живёт в игровом
  `BestiaryPicker.vue`.
- `architecture.md`: ребро `Bestiary → RuleSpace` уже добавлено, новых рёбер нет; уточнить в нём,
  что PHP импортирует только интерфейс `IRuleSpaces`, а не таблицы/сервисы RuleSpace.

## 8. Тесты

- PHP unit: валидатор дерева (глубина/циклы/дубли, `BESTIARY_INVALID`), `replaceTree` с 3-м
  аргументом, обнуление `section_code` во всех вариациях, уникальные ключи, CAS-независимость
  membership, права `personal`/`shared`, деактивация скрывает пак/вариацию из выборок и запрещает
  создание вариации/вхождений, `setPackCreature` отклоняет чужую ревизию, откат всей транзакции при конфликте второй копии
  (нет вариации, нет копий, нет вхождений), lineage `source_variation_id`/`source_creature_id`.
- MySQL: установка четырёх таблиц, каскады, уникальность `(variation_id, creature_id)` и
  `(pack_id, space_id, revision)`, деактивация не удаляет строки.
- Vitest: регистрация пункта меню (включая `kind` и `order: 46`) и роутов — `assertMenuTree()`
  проверяет только ссылки на секции и циклы, поэтому наличие `/bestiary` и `/bestiary/:packId`
  проверяется отдельным тестом; фильтры списка паков, дерево разделов, диалог вариации с конфликтами,
  преобразование `CharacterBuild` в choices-документ существа, мок.
  `vue-tsc --noEmit`, `lint`, `format`.
- `composer maps` / `maps-check` / `docs-check` после правки документации.

## 9. Критерии готовности B6

- Пак виден в левом меню (`order: 46`) и имеет страницу списка; внутри — разделы и существа.
- Один пак показывает несколько вариаций под разные `(spaceId, revision)` без дублирования в списке;
  деактивированные скрыты, но подключённые вариации остаются читаемыми.
- Новая вариация создаётся переносом через B4; конфликты откатывают всю транзакцию без частичных
  записей; в вариацию нельзя добавить существо другой ревизии.
- Существа не изменились: `game_npc`, спавн, бой и `Bestiary ↛ Game` остаются как в B1–B5 (новых
  пересечений зависимостей нет).
