# План 50 — папки NPC в игре и выбор НПС в инициативе

**Статус:** ~СДЕЛАНО~, 2026-11-27 — реализация, ручная проверка и полный гейт пройдены.
**Реализация:** ~PHP~, ~VUE~, ~МОК~.
**Опираться на:** ~PHP~ (`game_npc`, `GameNpcRepository`, `GameNpcList`, `GameNpcHttp`, `GameNpcView`,
`GameProjectionAccess::npcAdmitted`, `GamePortFactory`, `game.getNpcList`,
[`bestiary-plan-06.md`](bestiary-plan-06.md), [`bestiary-plan-08.md`](bestiary-plan-08.md),
[`game-plan-06.md`](game-plan-06.md), [`game-plan-47-npc-tags.md`](game-plan-47-npc-tags.md),
[`game-plan-48-npc-tag-colors.md`](game-plan-48-npc-tag-colors.md),
[`game-plan-12.md`](game-plan-12.md), [`game-plan-21.md`](game-plan-21.md),
[`php-coding-standards.md`](php-coding-standards.md)),
~VUE~ (`FilterBar`, `Core/UI/Component/Tree/TreeEditor`, `BestiaryPackFileManager.vue`,
`BestiaryCreatureSelectSlider.vue`, `NpcsTab.vue`, `InitiativeDialog.vue`,
[`frontend-rules.md`](../../draft-front_1.2ds/frontend-rules.md)),
~НЕ ОСНОВА~ (мок `mockGameNpcs.ts` и текущий UX `NpcsTab.vue`/`InitiativeDialog.vue`:
показывают желаемое поведение списка, но не являются контрактом бэкенда).

**Родитель:** [`game-roadmap.md`](game-roadmap.md) G6.
**Референс:** [`bestiary-plan-08.md`](bestiary-plan-08.md) («папки и файлы»),
[`bestiary-plan-10.md`](bestiary-plan-10.md) (слайдер выбора из подключённых наборов).

Цель: НПС игры перестают быть плоским списком. Вкладка НПС получает дерево папок с НПС-«файлами»,
поиск через уже существующий `FilterBar` и перемещение НПС между папками. При старте инициативы
НПС выбираются слайдером с тем же деревом и отдельной панелью выбранных; автокомплит остаётся
только для персонажей (их обычно немного, а НПС за год игры могут насчитывать тысячи).

## 1. Сверка с текущим кодом

- `game_npc` (`Table/GameNpcTable.php`): 8 колонок — `id`, `game_id`, `name`, `version` (JSON),
  `actual_version` (CAS), `visibility` (JSON), `creature_id` (nullable), `batch_id` (nullable).
  Папок нет. `GameNpcRecord` — плоская строка с 8 параметрами конструктора и обоснованным
  `phpcs:disable`. Отдельной сущности Character для NPC нет: НПС игры — обычная строка с листом.
- `GameNpcList.php` (297 строк, 6 конструкторных зависимостей — потолок стандарта):
  `candidateIds()` пересекает наборы по тегам AND и объединяет подстроку по имени/тегам OR,
  `collectPage()` читает `GameNpcRepository::getListAfter()` keyset-шагами и применяет
  `GameProjectionAccess::npcAdmitted()` **до** попадания в страницу. `GameNpcListInput` — 6
  параметров, `GameNpcListItem` — 8 (с `phpcs:disable`).
- `game.getNpcList` уже отдаёт `tags` с цветами, `batchId`, `creatureId`, `rulesRevision`,
  `spaceCode`; `facets.tags` — подсказки. Подсчёта `total` нет, пагинация — «Загрузить ещё».
- `GameNpcVisibility` хранит `visibility.sections` с четырьмя фиксированными кодами
  (`characteristics`, `abilities`, `inventory`, `resources`) — это **секции листа**, а не папки
  списка. Термин «папка» в коде не используется.
- Бестиарий даёт готовый референс: `bestiary_pack_section` — денормализованный adjacency list
  (`parent_code` — обычная строка без FK), `bestiary_pack_creature.section_code` — строка без FK;
  `BestiarySectionTreeValidator` ограничивает дерево 500 узлами и глубиной 5;
  `BestiaryPackSectionRepository::replaceTree()` удаляет старые узлы, пишет новые и обнуляет
  `section_code` у исчезнувших, а транзакцию открывает вызывающий `BestiaryPackSections`;
  `bestiary.movePackCreature` переносит вхождение, `sort_order` считает сервер. На фронте —
  `BestiaryPackFileManager.vue` (папки/файлы, breadcrumbs, drag-and-drop **прямого содержимого**),
  `BestiarySectionTreeService.ts`, `BestiaryPackFileTreeService.ts`, `packPickerTree.ts`,
  редактор дерева `BestiarySectionEditor.vue` на `Core/UI/Component/Tree/TreeEditor.vue`.
  У бестиария корень — `null`; CAS в `bestiary.movePackCreature` **нет** — перенос проверяет права,
  активность, наличие вхождения и код раздела, но не версию.
- `NpcsTab.vue` (691 строка): список через `rows = buildNpcRows(npcs, expandedBatches)` —
  свёртка пачек спавна по `batchId` (`Utils/npcBatchRows.ts`); `<FilterBar>` с полем `tags`
  (`filterFields` — `computed` из `facets.tags`; `q` живёт в `useFilterBuffer`, не в `filterFields`),
  модель мапится в `GameNpcListQuery` через `GameNpcTagFilterService.toListQuery()`; кнопки вкладки
  телепортируются в `#editor-actions`. Папок нет — единственные группирующие размерности: пачка
  и теги.
- `InitiativeDialog.vue` (943 строки): `v-autocomplete multiple` с разделителем
  `value: '__initiative-npc-divider__'`; `candidateSelectItems` — сначала `character`, затем НПС;
  в PHP-режиме `phpRosterCandidates()` догружает НПС через `getNpcList`, в real-режиме
  `getParticipantCandidates` — заглушка. `addEntry()`/build entries, `hydrateSelectedEntries()`
  и `hydratePhpSheets()` уже умеют пакетно подтягивать полные листы выбранных сущностей.
  Есть кнопка «Создать существо» — тот же `BestiaryPicker`, что и на вкладке НПС.
- «Добавить НПС в бой» отдельного действия нет: `game.setBattleRoster` заменяет полный состав и
  сверяет **версию боя** (`expectedVersion`), а не версии NPC; `game.rollInitiative` стартует
  бросок, `game.startBattle` принимает `participants` массивом. Значит, новый батч-action для
  выбранных НПС не требуется — slider должен лишь наполнить `entries`. CAS переноса NPC не ломает
  уже собранный состав боя.
- `GameNpcRepository` уже нарушает предел «30 строк в методе» в трёх местах: `add()` — 35,
  `getListAfter()` — 38, `save()` — 31. Добавление условия по папкам в `getListAfter()` без
  рефакторинга увеличит долг: при реализации нужно вынести построение `FilterCondition` в приватный
  помощник и уложить метод обратно в 30 строк, без новых `phpcs:disable`. Публичных методов у
  репозитория 9 при пределе 10, поэтому новый `setFolder()` — последний, а `clearFolderCodes()`
  уходит в репозиторий папок.
- Планов про папки NPC в `docs/tr` нет; ближайшее упоминание «NpcSection» в `docs/specs/`
  относится к секциям видимости листа и по канону не используется.

## 2. Границы

Входит:

- дерево папок уровня игры (`game_npc_folder`) и поле `folder_code` в `game_npc`;
- действия чтения/сохранения дерева и перемещения НПС, расширение `game.getNpcList` фильтром
  по папкам, `folderCode` в элементах списка и в карточке NPC;
- вкладка НПС: проводник «папки/файлы», редактирование структуры дерева, поле папки в
  `FilterBar`, создание НПС в текущей папке;
- диалог инициативы: слайдер выбора НПС по папкам с панелью выбранных; автокомплит — только
  для персонажей; кнопка «Создать существо» из бестиария остаётся;
- мок и тесты для всех трёх слоёв.

Не входит:

- двусмысленное переиспользование тегов как папок: теги остаются ортогональным критерием поиска
  (многие-ко-многим, без порядка), папка — один узел дерева с одной принадлежностью NPC;
- ручной reorder НПС внутри папки и перетаскивание самих папок мышью — структуру правит
  отдельный редактор дерева (как в `bestiary-plan-08.md`);
- перенос НПС между играми, копирование папок, общие/глобальные папки;
- изменение `npc.version`, CAS-счётчика при редактировании **структуры** папок (CAS меняется только
  при переносе конкретного NPC);
- виртуализацию списка на 10к узлов как отдельный заход (пагинация по курсору уже есть);
- новые коды ошибок, новые права, изменение `game.getRoster`, `game.findNpc`, `game.spawnBestiary`,
  `game.startBattle`, `game.setBattleRoster`, `game.rollInitiative`;
- правки ядра `FilterBar`, `FilterPopup`, `useFilterBuffer`, `FilterChipService`.

## 3. Решения

| Решение | Обоснование |
| --- | --- |
| Отдельная карта `game_npc_folder`, не теги | Теги — независимый критерий поиска (AND по коду, цвета уровня игры); папке нужны вложенность, порядок и ровно одна принадлежность NPC |
| Код `folder`/`folderCode`, в UI «Папка» | `visibility.sections` в `game_npc` уже означают секции листа; новое имя не должно с ними пересекаться. Для пользователя это те же «разделы», что в бестиарии |
| Дерево по `parent_code` (строка без FK), глубина ≤5, ≤500 узлов | Полная аналогия с `bestiary_pack_section` и `BestiarySectionTreeValidator`; проверенный предел для UX |
| Одна папка на NPC; корень — `folder_code = ''`, а не `null` | Пустая строка как корень позволяет фильтровать одним `FilterCondition('folder_code', '=', $codes)` без отдельной ветки `IS NULL`; в проекте есть прецеденты `StringField` с `default => ''`, но комбинация с `indexed => true` новая (технически допустима: `FieldSettings` хранит флаги независимо) |
| Проводник показывает прямое содержимое папки; фильтр папки в `FilterBar` ищет рекурсивно | Пользовательское решение: «как в бестиарии». Корень `''` — «Без папки», плюс отдельная крошка/опция «Все NPC» без фильтра; поиск по папке раскрывает её до потомков на клиенте |
| Удаление папки обнуляет `folder_code` затронутых NPC в той же транзакции | Иначе NPC «висит» в несуществующей папке; ровно паттерн `replaceTree` бестиария |
| Перенос NPC — отдельный action с CAS по `expectedNpcActualVersion` | Перемещение — мутация строки NPC, должна участвовать в том же механизме guarding, что и другие правки. CAS берётся из `GameNpcRepository::save()`/`replaceVersion()`, а **не** из `bestiary.movePackCreature` (там CAS нет) |
| Фильтр по папке — `folderCodes[]` с OR внутри набора; клиент раскрывает выбранную папку до потомков | Сервер не знает о структуре дерева в `game.getNpcList`; дерево и `descendantCodes()` уже лежат на клиенте. Итог: `folderCodes ∩ tags AND ∩ query OR` |
| Запись папок — тот же guard, что у NPC: `requireActor()` + `EDIT_ALL` или «ведущий» игры | Не дублируем приватный `assertEditor()`/`roleOf()` из `GameNpcHttp`: новый HTTP-сценарий использует публичные `GameProjectionAccess::open()`/`leading()` и ключ `game.edit_all` |
| `withCounts` — отдельный флаг, счётчики считаются после `npcAdmitted` | Иначе скрытые NPC раскрывают своё существование через числа в дереве |
| В инициативе автокомплит остаётся для персонажей, НПС идут через slider | Пользовательское решение: персонажей немного, НПС — тысячи; два разных ввода под разные объёмы |
| Дерево папок правится на вкладке НПС | Пользовательское решение; папки принадлежат НПС игры, а не настройкам бестиария |

## 4. Хранение

### 4.1. Карта `game_npc_folder`

`Table/GameNpcFolderTable.php` (по образцу `BestiaryPackSectionTable.php`):

| Поле | Тип | Смысл |
| --- | --- | --- |
| `id` | `IdField` | Суррогат. |
| `game_id` | `ReferenceField` → `GameTable`, `required`, `indexed`, `cascade` | Скоуп игры. |
| `code` | `StringField(64)`, `required` | Нормализованный код; уникален в игре через unique key, отдельный индекс не нужен (как у `bestiary_pack_section`). |
| `name` | `StringField(255)`, `required` | Подпись папки. |
| `description` | `TextField`, `required`, `default => ''` | Описание для подсказок/превью; как у бестиария. |
| `parent_code` | `StringField(64)`, `required`, `default => ''`, `indexed` | Родитель; `''` — корень. **Не FK**. Индекс нужен для выборки детей. |
| `sort_order` | `IntField`, `required`, `default => 0` | Порядок среди соседей. |
| `icon` | `StringField(64)`, `required`, `default => ''` | Иконка папки; как у бестиария. |

`defineUniqueKeys(): [['game_id', 'code']]`. Межмодульных FK нет; `parent_code` — обычная
строка, как в бестиарии (DAG не меняется). Отличия от `BestiaryPackSectionTable`: корень `''`
вместо `null` (см. §3) и отсутствие `updated_at` (папкам не нужен — YAGNI). Комбинация
`default => ''` + `indexed => true` у `parent_code` — новый для проекта паттерн, но допустимый.

### 4.2. Колонка NPC

`GameNpcTable`: `new StringField('folder_code', FieldSettings::fromOptions([
'required' => true, 'default' => '', 'indexed' => true]), 64)`. С Exist-базами — data-step
`AlignGameNpcColumnsStep` по образцу `AlignGameBattleColumnsStep` (`forceUpdateTable()`),
зарегистрированный в `GameModuleSetup::getDataSteps()`; `GameSchema` (уже на потолке 6
зависимостей) не расширяется.

`GameNpcRecord`: новое поле `folderCode` (9-й параметр конструктора, уже есть обоснованный
`phpcs:disable`), геттер `getFolderCode()`, чтение в `fromNormalized()` через
`GameRowFields::string()`; дефолт `''` для старых строк обеспечивают карта и data-step.

`GameNpcRepository`:
- `add(..., ?string $folderCode = '')` — 7-й аргумент с дефолтом; все текущие вызовы
  (`GameNpcs::add()`, `GameBestiarySpawner::spawnInstances()`) остаются рабочими;
- `setFolder(int $npcId, string $folderCode, int $expectedActualVersion): GameNpcRecord` —
  `updateConditional` с `ConditionalCas('actual_version', …)`, пишет только `folder_code`;
  конфликт через `conflictAfterCas()` (те же `GAME_NOT_FOUND`/`GameEconomyConflictException`).
  Это **10-й и последний** публичный метод класса (сейчас 9, предел — 10), поэтому второй новый
  метод туда добавлять нельзя;
- `getListAfter(..., ?string $nameLike = null, ?array $folderCodes = null)` — 6-й аргумент,
  добавляет `FilterCondition('folder_code', '=', $folderCodes)` при непустом массиве. 5-й аргумент
  `nameLike` уже существует, но `GameNpcList` его не использует (поиск по имени идёт через
  `candidateIds()`), так что размещение папок в 6-м аргументе не конфликтует;
- `clearFolderCodes(int $gameId, array $codes): void` живёт **не здесь**, а в
  `GameNpcFolderRepository`: обнуляет `folder_code` в `''` для кодов удалённых папок в той же
  транзакции, что и `replaceTree()`; иначе `GameNpcRepository` превысил бы предел в 10 публичных
  методов;
- рефакторинг `getListAfter()`: сейчас метод занимает 38 строк при пределе 30 (`composer quality`
  уже показывает это как долг). Построение условий выносится в приватный помощник, возвращающий
  `list<FilterCondition>`, чтобы добавление папочного условия не увеличило долг;
- `folderCodes` из HTTP приходят как `array<mixed>`: сервер нормализует их в непустой
  `list<string>` (`array_values(array_unique(...))`, строка ≤64, пустая строка допустима как корень)
  отдельным приватным методом `GameNpcList`, а не новой зависимостью.

### 4.3. Схема и setup

`Schema/GameNpcFolderSchema.php` — только `getTableClasses()` и `install()`, как
`GameNpcTagSchema`/`GameBestiaryPackSchema`; регистрация в `GameModuleSetup::getTableClasses()`
и в `tests/GameMysqlTables.php` **до** `GameTable::class` (таблицы-дети сносятся раньше родителя).
Отдельно: mysql-фикстура ставит схемы явными вызовами `install()` и **не** запускает
`getDataSteps()` — `GameNpcFolderSchema` нужно добавить и в
`tests/GameMysqlFixture::installGameSchemas()` рядом с `GameNpcTagSchema`, иначе таблицы не будет
в тестовой БД. `AlignGameNpcColumnsStep` в проде добавляет колонку в существующую таблицу, но в
фикстуре старая схема создаётся сразу с `folder_code`, поэтому data-step там не нужен.

## 5. Бэкенд

### 5.1. Actions и HTTP

Все маршруты — `{ 'handler' => …, 'csrf' => true }` в `module.config.php` (ключа `factory` в
маршрутах проекта нет); обработчики — тонкие `IActionHandler`. Сборку HTTP-сценария даёт новый
`Service/GameNpcFolderPortFactory.php` по образцу `GameBattlePortFactory`, а замыкания в секции
`ports` конфига создают action-ы через него — так `GamePortFactory` (уже 867 строк, 16 публичных
методов) не растёт. `getNpcFolders` читает через `GameProjectionAccess::open()`; для записи новый
сценарий не дублирует приватный `assertEditor()`/`roleOf()` из `GameNpcHttp`, а использует
`requireActor()` + `hasKey(EDIT_ALL)` + `GameProjectionAccess::open()`/`leading()` (владелец или gm).

| Action | Вход | Ответ |
| --- | --- | --- |
| `game.getNpcFolders` | `{ gameId, withCounts?: bool }` | `{ folders: [{ code, name, description, parentCode, sortOrder, icon, count? }] }` |
| `game.saveNpcFolders` | `{ gameId, folders: [{ code, name, description, parentCode, sortOrder, icon }] }` | `[]` через `ActionResponse::ok()` |
| `game.moveNpcToFolder` | `{ gameId, npcId, folderCode, expectedNpcActualVersion }` | `{ npcId, folderCode, actualVersion }` |

- `game.getNpcFolders`: чтение через `GameProjectionAccess::open($gameId, $actorUserId,
$actor->hasKey(GamePermissionKeys::VIEW_ALL))`; `withCounts` включает подсчёт; для не-ведущего
  счётчики считаются только по допустимым `npcAdmitted($game, $record, $actorUserId)`.
- `game.saveNpcFolders`: только ведущий (guard выше); валидатор дерева; одна транзакция
  `gateway->transaction()` вокруг `replaceTree()`; коды, исчезнувшие из дерева, обнуляются у NPC.
  Дерево приходит полным списком (не дельта), как `bestiary.savePackTree`.
- `game.moveNpcToFolder`: только ведущий; код проверяется через `codesForGame()` (`''` = корень);
  `folderCode === current` — no-op без записи; конфликт CAS → `GAME_CONFLICT` по образцу
  `GameNpcRepository::conflictAfterCas()`.
- Ошибки: прежние `AUTH_REQUIRED`, `AUTH_DENIED`, `GAME_NOT_FOUND`, `GAME_INVALID`,
  `GAME_CONFLICT`, `INVALID_PARAMS`. Новых кодов нет: невалидное дерево/код → `INVALID_PARAMS`.

### 5.2. Доменные сервисы

- `Dto/Action/{GetGameNpcFoldersInput, SaveGameNpcFoldersInput, MoveGameNpcToFolderInput}.php`,
  `Dto/GameNpcFolderRecord.php`, `Dto/GameNpcFolderValues.php` (принимает camelCase и snake_case,
  как `BestiarySectionValues`).
- `Service/GameNpcFolderNormalizer.php` — trim, схлопывание пробелов, нижний регистр, ≤64 символа;
  пустой код → `INVALID_PARAMS`; корень — отдельное значение `''`, не нормализуемый код.
- `Service/GameNpcFolderTreeValidator.php` — копия правил `BestiarySectionTreeValidator`:
  `array_is_list`, ≤500 узлов, ≤5 уровней, дубли кодов, неизвестный родитель, циклы;
  ошибки — `ActionException('INVALID_PARAMS', …)`. Импортировать сервис Bestiary нельзя
  (по правилам архитектуры: прикладные модули не импортируют чужие `Service/`), поэтому логика
  повторяется в Game с теми же константами.
- `Repository/GameNpcFolderRepository.php` — `getListByGame()`, `codesForGame()`,
  `replaceTree(int $gameId, array $values)`, `assertCodes(int $gameId, array $codes)`,
  `clearFolderCodes(int $gameId, array $codes)` (пишет уже `game_npc` через тот же gateway,
  в транзакции вызывающего, как `BestiaryPackCreatureRepository::clearSectionCodes()`).
- `Service/GameNpcFolders.php` — доменное чтение/запись дерева: зависимости —
  `GameNpcFolderRepository`, `GameNpcFolderTreeValidator`, `GameNpcFolderNormalizer`,
  `ISmartTableGateway` (4). Метод `save()` валидирует вход, открывает транзакцию, вызывает
  `replaceTree()` и `clearFolderCodes()`. `Repository::replaceTree()` транзакцию не открывает —
  как у бестиария.
- `Service/GameNpcFolderHttp.php` — HTTP-сценарий трёх action-ов. Зависимости (5):
  `IUserAccess`, `GameProjectionAccess`, `GameNpcFolders`, `GameNpcFolderCounts`,
  `GameNpcRepository`; предел в шесть соблюдён с запасом. `GameNpcFolderCounts` и `GameNpcFolders`
  собираются в `GameNpcFolderPortFactory` из gateway.
- `Service/GameNpcFolderCounts.php`: зависимости — `GameNpcRepository` и `GameProjectionAccess`;
  один проход по строкам игры `getListAfter($gameId, $cursor, 500)` с `npcAdmitted($game, $record,
$actorUserId)` для каждой строки, аккумуляция `code → count` **прямых** вхождений; `cursor` — id
последней просмотренной строки, включая скрытые; рекурсивную подпись папки считает клиентский
`NpcFolderTreeService` (как `matchingCount()` у бестиария). Ограничение — полный обход игры за
вызов, поэтому `withCounts` включается только вкладкой/слайдером, обычные потребители
`getNpcList` его не запрашивают.

### 5.3. Расширение `game.getNpcList`

- `GetGameNpcListInput`: 7-й необязательный параметр `array $folderCodes = []` с кратким
  `phpcs:disable` и комментарием «плоский вход, не зависимости DI» (прецедент — `UpdateGameNpcInput`).
- `GameNpcList::candidateIds()` не меняется: нормализованные `folderCodes` уходят отдельным
  параметром в `collectPage()` → `getListAfter()`. Так `GameNpcList` остаётся на 6 зависимостях, а
  `game.getNpcList` продолжает применять видимость до среза и не теряет курсор. Проверка
  списка кодов — приватный метод рядом с `assertLimit()`/`parseCursor()`, без новой зависимости.
- `GameNpcListItem` получает 9-й параметр `string $folderCode` и ключ `folderCode` в `toJson()`.
- `GameNpcHttp::create()` передаёт `folderCode` из `CreateGameNpcInput` (5-й параметр, дефолт `''`)
  в `GameNpcs::add()` (7-й аргумент репозитория); **`GameNpcHttp::update()`** папку не меняет — для
  этого есть `game.moveNpcToFolder`. Код новой папки проверяется на существование до записи.
- `GameNpcView::detail()` добавляет `'folderCode' => $record->getFolderCode()` — новой зависимости
  не требуется, строка уже несёт поле; `GameNpcTranslate` и перевод тегов/папок не трогают.

### 5.4. Канон и совместимость

- `npc.version`, `actual_version` и `visibility` при редактировании структуры папок не меняются;
  при переносе NPC CAS увеличивается ровно на 1, как у других мутаций строки.
- `game.getRoster`, `game.findNpc`, `game.getNpc`, `game.spawnBestiary`, теги и массовый перевод
  (`game-plan-49`) работают как раньше: новые поля необязательны и имеют дефолт `''`.
- У мока `folderCode` — тот же контракт, но мок не источник правил нормализации/валидации.
- DAG и порты не расширяются: Bestiary и Game не получают новых рёбер; `IBestiaryPacks`,
  `IBestiaryGameScope`, `game_command`/replay не трогаются.

## 6. Фронтенд

### 6.1. DTO, API и мок

- Новые DTO (один файл — один экспорт): `Dto/GameNpcFolder.ts`
  (`code, name, description, parentCode, sortOrder, icon`), `Dto/GameNpcFolderListResult.ts`
  (`folders: GameNpcFolder[]`), `Dto/MoveGameNpcToFolderData.ts`.
- `GameNpcListQuery`: `folderCodes?: string[]`; `GameNpcListItem`: `folderCode: string`;
  `GameNpc`: `folderCode?: string`; `CreateNpcData`: `folderCode?: string` (inline-создание в
  текущей папке). `GameNpcListResult` не меняется.
- `IGameApi`/`GameApi`: `getNpcFolders(gameId, withCounts?, signal?)`,
  `saveNpcFolders(gameId, folders, signal?)`, `moveNpcToFolder(gameId, data, signal?)`;
  `getNpcList()` шлёт `folderCodes` и парсит `folderCode` в `npcListItemOf()`; `npcOfPhp()` читает
  `folderCode` из `game.getNpc`; `createNpc()` добавляет `folderCode` в payload. Реальный
  `getParticipantCandidates()` в `GameApi` — заглушка, в моке он работает через
  `MockGameParticipantCandidateSource`; оба источника продолжают отдавать кандидатов по-старому.
- `Mock/mockGameNpcs.ts`: в фикстурах `folderCode: ''` и несколько демо-папок с НПС;
  `fetchNpcList()` фильтрует по `folderCodes`, `*ByGame` хранят дерево; добавить
  `saveNpcFolders`/`moveNpcToFolder` с теми же правилами (no-op, каскад `''` при удалении папки).
  `Mock/mockGameApi.ts` подключает методы. Мок остаётся contract-only, не источником правил PHP.

### 6.2. Вкладка НПС

- `Service/NpcFolderTreeService.ts` (синглтон в `Service/Instance/npcFolderTreeService.ts`):
  построение дерева из плоского `folders`, `path(code)`, `descendantCodes(code)`,
  `childCodes(parentCode)`, подписи счётчиков (прямой `count` и рекурсивный `countLabel`, как
  `matchingCount()`/`totalCount()` у бестиария), опции селекта с путями, клиентская проверка
  дерева перед сохранением. Логика — в классе, не в `.vue` (frontend-rules §2).
- `Component/Detail/NpcFolderExplorer.vue`: адаптер общего `Core/UI/Component/FileExplorer/FileExplorer.vue`.
  Папки и НПС-файлы отображаются в одном conduct, как разделы и существа в бестиарии: breadcrumbs,
  «Вверх», «Новая папка», карандаш у папки, drag папок (`before`/`child`/`after`) и НПС (смена папки
  и порядок). Разметку строк НПС не дублируем: `NpcsTab.vue` передаёт `files` и наполняет слоты
  `file-extra`/`file-actions` тегами и кнопками. Эмитит `folder-change`, `move`, `reorder`,
  `openFile`, `requestMoveFile`, `save-folders`.
  **Навигация — прямое содержимое папки, как в `BestiaryPackFileManager.vue`**: в папке видны её
  НПС и вложенные папки, но не НПС вложенных папок.
- `Component/Detail/NpcFolderDialog.vue`: создание/редактирование папки «как раздел бестиария» —
  код, название, описание, иконка, родитель; доступно из кнопки «Новая папка» и карандаша строки.
  Код после создания не меняется; исключение потомков из списка родителей. Старый
  `NpcFolderTreeDialog.vue` (только название) удалён: он давал расхождение с conduct и не позволял
  задать код/описание/иконку/родителя. Состояние `activeFolderCode` сбрасывается, если папка исчезла.
- `NpcsTab.vue`: `activeFolderCode: string | null` (`''` — «Без папки», `null` — «Все NPC»),
  `npcFolders`, счётчики; дерево и счётчики грузятся через `getNpcFolders(gameId, withCounts: true)`
  при активации вкладки и после правки дерева/переноса. `filterFields` — `computed`: поле `tags`
  (как сейчас) плюс поле `folder` типа `select` с опциями «Все папки» (без значения), «Без папки»
  (`''`) и папками с путями из `path()`; `q` по-прежнему приходит из `useFilterBuffer`, новый
  кастомный тип не регистрируется. `GameNpcTagFilterService.toListQuery()` мапит `model.folder`
  в `folderCodes`. Итог для `getNpcList`:
  1. выбран `folder` в фильтре → `folderCodes = [value, ...descendantCodes(value)]`
     (для `''` — только `['']`); проводник переходит в режим «Все NPC»;
  2. иначе выбран `activeFolderCode` → `folderCodes = [activeFolderCode]` (прямое содержимое);
  3. `activeFolderCode === null` и пустой `folder` → `folderCodes` не шлётся.
  Клик по папке в проводнике сбрасывает `filters.folder`; выбор папки в фильтре сбрасывает
  `activeFolderCode` в `null`. Inline-создание НПС передаёт `folderCode: activeFolderCode ?? ''`.
  `<Teleport>`-топбар и стили `.npc-add-split` не меняются; realtime `npc.changed` продолжает
  обновлять строку по id.

### 6.3. Диалог инициативы

- `v-autocomplete` остаётся, но работает **только с персонажами**: из `candidateSelectItems`
  убирается разделитель и NPC-ветка; `phpRosterCandidates()`/`loadCandidates()` больше не догружают
  НПС; `defaultSelectedIds()` и `addEntry()` сохраняются. `GameParticipantCandidate` не расширяется.
- Новая кнопка «Выбрать НПС» рядом с «Создать существо» открывает
  `Component/Detail/NpcSelectSlider.vue` — динамический импорт своего модуля. Переиспользуется
  **композиция** `BestiaryCreatureSelectSlider.vue`: `SlidePanel` с `z-index="4000"`, `FilterBar`
  и дерево слева, превью/подтверждение справа. Панель «Выбранные НПС» со снятием выбора проектируется
  заново: у референса справа превью **одного** существа, «Количество» живёт в `BestiaryPicker.vue`,
  а не в слайдере; здесь каждый NPC уже экземпляр, поэтому счётчик не нужен. Слева — `FilterBar`
  (`q` + поле папки с рекурсивным `descendantCodes()`) и постраничный список `getNpcList`.
- Подтверждение отдаёт `GameParticipantCandidate[]` (id как `npc:<id>`); диалог регистрирует их
  в `candidateSummaries` и вызывает существующий `addEntry()` для каждого. Дальше
  `hydrateSelectedEntries()`/`hydratePhpSheets()` пакетно подтягивают листы — по одному HTTP-запросу
  на NPC нет. `roll()` и вызовы `game.startBattle`/`game.rollInitiative` не меняются.

## 7. Тесты

PHP unit:

- `GameNpcFolderNormalizerTest` — регистр, пробелы, лимит 64, пустой код.
- `GameNpcFolderTreeValidatorTest` — 500/5, дубли, неизвестный родитель, цикл, корневой `''`.
- `GameNpcFolderCountsTest` — прямые счётчики по допустимым NPC; скрытые строки не дают счётчик
  и не съедают курсор.

PHP mysql (suite `game`, отдельный контейнер `127.0.0.1:3307`) — `GameNpcFolderMysqlTest`:

- `saveNpcFolders` пишет дерево, уникальность `(game_id, code)`, изоляция игр;
- удаление папки обнуляет `folder_code` её NPC в той же транзакции, NPC не удаляются;
- `moveNpcToFolder` меняет только `folder_code`, поднимает `actual_version` на 1; no-op и
  CAS-конфликт с устаревшей версией;
- `game.getNpcList` с `folderCodes` — фильтр по точной папке и по набору кодов (OR), пересечение с
  `tags[]` и `query`, видимость до курсора, курсор не пропускает скрытые строки; пустой массив
  `folderCodes` означает «без фильтра по папке», `['']` — только NPC без папки;
- `game.createNpc` с `folderCode` и `game.getNpc` с новым полем; старые вызовы без ключа
  получают `''`;
- права: посторонний/`player` → `GAME_NOT_FOUND`, `gm`/`edit_all` проходят; `INVALID_PARAMS`
  для битых деревьев/кодов.

Фронт (vitest, без mount-тестов по F8):

- `npcFolderTreeService.test.ts` — дерево, путь, потомки, прямой и рекурсивный счёт, опции селекта
  с путями, маппинг корня `''` ↔ `null` для `TreeEditor`;
- `gameApiNpcFolders.test.ts` — вызовы action-ов, парсинг `folderCode`, payload `folderCodes`
  и `folderCode` в `createNpc`;
- `gameNpcTagFilterService.test.ts` — маппинг `folder` → `folderCodes` вместе с `q`/`tags`, включая
  «Все папки» (нет ключа), «Без папки» (`['']`) и раскрытие потомков; старые ожидания обновить;
- `mockGameNpcFolders.test.ts` — удаление папки, перенос, no-op;
- `initiativeNpcCandidates.test.ts` — NPC-choose добавляет entries через `addEntry`, автокомплит
  отдаёт только персонажей.

Самопроверка: `composer stan`, `composer test:unit`, `composer test:module game`,
`npx vitest run <файлы>`, `npm run format:check`/`lint:check`, `npx vue-tsc --noEmit`.
Перед сдачей проверить `composer quality` и `composer cs-check` на затронутых файлах: в репозитории
уже есть долг по длине методов, новый код его не увеличивает. Полный `bash tools/test-full.sh` —
только после ручной проверки пользователем и его подтверждения. Два PHPUnit с общей БД
`powerscale_test` одновременно не запускать.

## 8. Todo

- [x] **table** — `GameNpcFolderTable`, `GameNpcFolderSchema`, `folder_code` в `GameNpcTable`,
      `AlignGameNpcColumnsStep`, регистрация в `GameModuleSetup`, `GameMysqlTables` и
      `GameMysqlFixture::installGameSchemas()`.
- [x] **php** — DTO, нормализация, валидатор, репозиторий, счётчики, HTTP-сценарий и фабрика;
      action-ы `getNpcFolders`/`saveNpcFolders`/`moveNpcToFolder`, маршруты.
- [x] **php-list** — расширение `game.getNpcList` (`folderCodes`, `folderCode` в элементах),
      `createNpc`, `getNpc`; рефакторинг `getListAfter()` до ≤30 строк; старые контракты совместимы.
- [x] **vue-tab** — DTO/API/мок (включая `CreateNpcData` и `GameApi.createNpc()`),
      `NpcFolderTreeService`, `NpcFolderExplorer`, `NpcFolderTreeDialog`, интеграция в `NpcsTab`
      и FilterBar с прямой навигацией и рекурсивным поиском.
- [x] **vue-initiative** — `NpcSelectSlider`, автокомплит только для персонажей, наполнение
      `entries` через `addEntry`.
- [x] **tests/docs** — PHP unit/mysql, vitest, roadmap, `composer maps`/`maps-check`/`docs-check`;
      ручная проверка и полный гейт — после подтверждения пользователя.

## 9. Acceptance

1. На вкладке НПС папки показаны деревом; НПС внутри папки — как файлы; проводник показывает
   прямое содержимое папки, корень `''` — «Без папки», крошка «Все NPC» снимает фильтр; переход
   по папкам и «Загрузить ещё» работают с курсорной пагинацией.
2. Структура папок (создание, переименование, вложенность, удаление) правится на вкладке НПС;
   удаление папки не удаляет НПС — они переходят в «Без папки».
3. НПС можно перенести в папку перетаскиванием или кнопкой; перенос меняет только `folder_code`
   и поднимает CAS на 1; конфликт возвращает `GAME_CONFLICT`.
4. `FilterBar` ищет НПС по подстроке, тегам и папке (включая потомков); «Все папки» не шлёт
   `folderCodes`, «Без папки» шлёт `['']`; счётчики папок не раскрывают скрытых NPC.
5. В диалоге инициативы автокомплит выбирает только персонажей; НПС выбираются слайдером с
   деревом папок, панелью выбранных и пакетной гидрацией листов.
6. Кнопка «Создать существо» из бестиария, `game.startBattle`/`game.setBattleRoster`/
   `game.rollInitiative` и все старые NPC-actions работают как раньше.
7. Теги остаются независимым измерением поиска: один NPC может иметь много тегов и ровно одну
   папку; цвета тегов и массовый перевод не затронуты.
8. Новых прав, кодов ошибок и рёбер между модулями нет; карты документации перегенерированы.

## 10. Документы захода

- [`game-roadmap.md`](game-roadmap.md) G6 — отметить закрытие папок и выбора НПС в инициативе.
- [`game-plan-47-npc-tags.md`](game-plan-47-npc-tags.md),
  [`game-plan-48-npc-tag-colors.md`](game-plan-48-npc-tag-colors.md) — теги остаются ортогональными.
- [`bestiary-plan-08.md`](bestiary-plan-08.md), [`bestiary-plan-10.md`](bestiary-plan-10.md) —
  референс UX, не контракт Game.
- [`doc-index.md`](doc-index.md) / [`module-map/index.md`](module-map/index.md) — перегенерировать
  `composer maps`; сверить `composer maps-check` и `composer docs-check`.

## 11. Журнал

| Дата | Запись |
| --- | --- |
| 2026-11-26 | План записан. Пользователь подтвердил: папки — дерево; одна папка на NPC; автокомплит в инициативе оставляем для персонажей, НПС выбираем слайдером; структуру папок правим на вкладке НПС. Существенно, что теги — отдельный не связанный с папками критерий поиска, а не альтернатива дереву. |
| 2026-11-26 | Вычитка по коду. Подтверждено: `game_npc` не имеет папок; `GameNpcList` держит 6 зависимостей и применяет видимость до курсора; `game.getNpcList` уже отдаёт пачки спавна и теги; бестиарий даёт adjacency list с валидатором 500/5, `replaceTree` и `movePackCreature`; отдельного action «добавить NPC в бой» нет — состав меняет `game.setBattleRoster`, бросок стартует `game.rollInitiative`. Уточнено: корень папки — `''`, чтобы фильтр по папкам оставался одним `IN`-условием; `GameNpcList` не получает новую зависимость — фильтр уходит в `GameNpcRepository::getListAfter()`. |
| 2026-11-26 | Проверка готовности к билду. Пользователь выбрал семантику «как в бестиарии»: проводник показывает прямое содержимое папки, корень `''` — «Без папки», отдельная крошка «Все NPC» снимает фильтр; поиск по папке в `FilterBar` рекурсивный. Исправлено по коду: референс бестиария (у `savePackTree` транзакцию открывает вызывающий, `movePackCreature` не имеет CAS, редактор дерева — `BestiarySectionEditor`, а не `BestiaryPackFileManager`, у слайдера нет панели выбранных и «Количества»); уточнено имя метода `GameNpcHttp::update()`; пропущена регистрация схемы в `GameMysqlFixture`; корень `''` надо мапить в `null` для `TreeNodeSource`; добавлены `CreateNpcData`/`GameApi.createNpc()`; `getListAfter()` уже 38 строк при пределе 30 — рефакторинг обязателен; права записи переписаны на публичные `GameProjectionAccess::open()`/`leading()` без дублирования приватного guard-а `GameNpcHttp`; фабрики action-ов регистрируются в секции `ports`, ключа `factory` в маршрутах нет. Дополнительно: `GameNpcRepository` имеет 9 публичных методов при пределе 10 — `setFolder()` становится десятым, `clearFolderCodes()` перенесён в `GameNpcFolderRepository`; декомпозиция `GameNpcFolders` (валидация + транзакция) и `GameNpcFolderHttp` (5 зависимостей) зафиксирована, чтобы не упереться в потолок DI. |
| 2026-11-27 | Реализация. Проверка кода папки при создании NPC вынесена в тонкий `GameNpcCreateHttp` (2 зависимости): `GameNpcHttp` уже имеет 6 зависимостей, седьмая добавила бы долг quality. Вместо мапинга `folderCode` в `getNpcList` добавлен нормализатор на месте: `GameNpcList` остался на 6 зависимостях, `getListAfter()` и `collectPage()` уложены в 30 строк выносом приватных помощников. `GameNpcRecord::fromNormalized()` читает `folder_code` через `GameRowFields::text()` — старые строки и in-memory фикстуры без колонки получают `''`. Тесты: PHP unit (нормализатор, валидатор), mysql (дерево, CAS, фильтр, права), vitest (дерево, FilterBar, API, мок). `composer stan`, `composer test:unit`, suite папок в MySQL, `npx vue-tsc`/`lint`/точечные vitest зелёные; полный гейт и ручная проверка — после подтверждения пользователя. |
| 2026-11-27 | Доработка по замечанию пользователя:conduct папок НПС не выглядел как разделы бестиария. Вынесен общий `Core/UI/Component/FileExplorer/FileExplorer.vue` с DTO, `FileExplorerDropService` и `useFileDragGhost` (компактный `setDragImage`, чтобы не тянуть панель вместе с фильтром). `BestiaryPackFileManager` стал адаптером без изменения поведения (порядок файлов и папок в бестиарии не включаем), `NpcFolderExplorer` — адаптер с редактированием папки в диалоге «как раздел» (код/название/описание/иконка/родитель) и drag папок по правилу `before`/`child`/`after`. Для порядка файлов добавлены `game_npc.sort_order`, action `game.reorderNpc`, `GameNpcOrderHttp` и `GameNpcOrderRepository` (пишет позиции без CAS листа; `GameNpcRepository` остался на 10 публичных методах и ≤500 строк). Список сортирует `(sortOrder, id)` на клиенте, курсор по id не тронут. Проверки: vue-tsc/lint, 31 vitest, stan, unit, mysql-набор папок, phpcs/quality зелёные. |
| 2026-11-27 | Ручная проверка выявила два расхождения: НПС были выведены отдельным плоским списком под conduct (`files=[]`), а кнопка «Папки» открывала старый `NpcFolderTreeDialog` с полем только «Название». Conduct приведён к бестиарию полностью: `NpcFolderExplorer` получает `files` из `NpcsTab.vue`, все строки НПС (включая свёрнутые пачки) живут внутри `FileExplorer`, теги/кнопки — через слоты; drag НПС перешёл на `reorder-file` conduct-а. Старый диалог и кнопка «Папки» удалены — создание/редактирование только через `NpcFolderDialog` с кодом/названием/описанием/иконкой/родителем. `vue-tsc`, `lint:check`, 159 файлов / 1027 vitest зелёные. Причина невидимых папок найдена точнее: адаптер мапил `parentCode === ''` в `null`, а корневая крошка `FileExplorer` сравнивает с `rootDropCode === ''` — корневые папки отфильтровывались. Маппинг перенесён в `NpcFolderTreeService::toExplorerFolders()` (сохраняет `''` и строит подпись через `countLabel`), добавлен регрессионный тест. |
| 2026-11-27 | Второй проход ручной проверки (5 замечаний). В `FileExplorer`: слот `file-icon` (у NPC — старый кружочек `mdi-account-question`, у пачек — `mdi-account-group`), ручка `mdi-drag-vertical` у папок, явный разделитель `before`/`after` поверх/под строкой вместо подсветки всей строки, `ratio()` считается по высоте строки (вверх/низ => до/после, середина папки => внутрь), prop `createAtStart` ставит «Новая папка» рядом с крошками. `NpcsTab.vue` по умолчанию открывает корень `''` («Без папки»), а не «Все NPC». Бестиарий сохраняет прежний вид и поведение (у новых prop/slot есть значения по умолчанию). `lint`, `vue-tsc`, 160 файлов / 1033 vitest зелёные. |
| 2026-11-27 | Третий проход ручной проверки. «Новая папка» возвращена к правому краю: вместо prop `createAtStart` введён `toolbarInset` — у NPC панель Tools имеет отступ от краёв карточки. Перестановка НПС теперь применяет `positions` из ответа `game.reorderNpc` сразу к локальному списку (без перезапроса, который мог оставить старый порядок до обновления страницы). `lint`, `vue-tsc`, 160 файлов / 1033 vitest зелёные. |
| 2026-11-27 | Четвёртый проход: в корне перетаскивание не меняло порядок, в папке работало. Причина — свёрнутая пачка давала conduct-у псевдофайл `batch:<id>` без id NPC; бросок на такую строку не порождал `reorder-file`. В conduct-е пачки больше не сворачиваются: каждая строка — реальный NPC, `explorerFiles = sortedNpcs.map(toExplorerFile)`. Сравнение папок при перестановке нормализует `undefined` к `''`. `lint`, `vue-tsc`, 160 файлов / 1033 vitest зелёные. |
| 2026-11-27 | Существа из бестиария автоматически попадают в папку «Статисты» (код `statisty`, выбран пользователем фиксированный код с автосозданием; работает и из вкладки НПС, и из инициативы). `GameNpcFolders::ensureExtrasFolder()` создаёт корневую папку при первом спавне через `GameNpcFolderRepository::addIfAbsent()`; `GameBestiarySpawnHttp` резолвит код до спавна, `GameBestiarySpawner` пишет его в `GameNpcRepository::add()` и в каноническое тело команды (для replay). Контракт `game.spawnBestiary` не менялся; мок повторяет поведение, `NpcsTab` после спавна перезагружает дерево папок. Тесты: mysql (создание папки, счётчик, отсутствие дубликата), unit спавнера (folderCode в строках и теле), vitest мока. `composer stan`, `composer test:unit` (1492), mysql-набор (9 тестов), `lint`, `vue-tsc`, точечный vitest зелёные; полный гейт — после ручной проверки. |
| 2026-11-27 | Закрытие. Коммит `f4564735` (93 файла фичи, посторонние изменения не включены). Полный `bash tools/test-full.sh` зелёный: phpstan, backend 2236 тестов / 31671 assertion (1 skipped), frontend 434 файла / 3257 тестов. План переведён в `~СДЕЛАНО~`, карты документации перегенерированы. |
