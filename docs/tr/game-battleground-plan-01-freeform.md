# План: `freeform`-срез battleground

**Статус:** ~В РАБОТЕ~, 2026-11-30 — шаги 1–10 сделаны; режим «Действия» и уровни поверхностей требуют ручной проверки.
**Реализация:** ~PHP~ — общий редактор, политика kind’ов, схема сцены, копия/запись/представление, `deploy_zone`, фигуры/ростер/фазы, коллизии и зоны, связь с боем, SSE-дескриптор, точечная загрузка и HTTP-маршруты `game.scene*`; ~VUE~ и ~МОК~ — DTO/API/mock/store, страницы сцены и редактора, drag фигур.
**Опираться на:** ~PHP~ (`Core/SmartTable`, `GameRepository`, `GameNpcRepository` с CAS, `GamePermissionKeys`, `GameAccess`, `GameBattleMutator`/`GameBattleParticipantTable`, `GameCommandTable`/`GameCommandRepository`, `GameDelivery`/`GameDeliverySync`, `SceneDetailService`, `SceneSaveValidator`, `SceneElementValidator`, `SceneViewAssembler`), ~МОК~ (`MockGameState`, `mockSceneApi`, `MockGameRealtimePortImplementation`), ~НЕ ОСНОВА~ (текущий preview-режим Scene как runtime-контракт; 8-байтовая occupancy-клетка до проверки; текущий `SceneObjectTemplate` как достаточная модель составного объекта).

Канон: [`battleground-system.md`](battleground-system.md), [`battlegroundLockedDecisions.md`](../specs/battlegroundLockedDecisions.md), [`scene-system.md`](scene-system.md) §«Контракт копирования в Game».

## 1. Цель и границы

Первый вертикальный срез `freeform` — **редактируемая игровая сцена**:

1. Ведущий копирует `SceneLocation` в игру и получает `GameScene` в статусе `draft`.
2. `GameScene` редактируется как локация: геометрия, поля, элементы, вложения.
3. Дополнительно ведущий ставит фигуры NPC/объектов и рисует зоны развёртывания.
4. Ведущий выбирает состав сцены (как состав инициативы) и запускает подготовку.
5. Игроки расставляют своих персонажей в зонах; ведущий доводит NPC.
6. После подготовки стартует сцена или бой; позиции, права, версия и SSE — на сервере.
7. Во время сцены ведущий может добавить NPC/персонажа/объект; это идёт через общий слой фигур.

`GameScene` — **сущность внутри `Roleplay/Game`**, не отдельный модуль. `Roleplay/Scene` — authoring-слой и источник копирования; зависимость только `Game → Scene`.

**Не входит в первый срез:**

- occupancy-блоб, navmesh, LOS, туман, `mapVis`;
- маршрут и ОД, проверка дистанции/фланга;
- составные части телеги (настил/перила/обзор) — второй шаг;
- авторский редактор шаблонов объектов — позже;
- split scenes (разные персонажи на разных сценах) — позже;
- `assisted`-политика и переход `freeform → assisted`;
- шаринг локаций и публичная видимость.

## 2. Модель сцены

### 2.1 Статусы

| Статус | Что происходит |
|---|---|
| `draft` | ведущий редактирует геометрию, ставит NPC/объекты, рисует зоны |
| `preparing` | ведущий выбрал состав; игроки расставляют своих в зонах; NPC уже стоят из черновика |
| `active` | расстановка закончена; идёт freeform-сцена или бой |
| `finished` | сцена завершена, только чтение |

Переходы: `draft → preparing → active → finished`. Возврат `preparing → draft` разрешён ведущему; `active → preparing` в первом срезе нет — расстановка не переоткрывается.

### 2.2 Три версии

- `geometry_version` — геометрия и зоны; растёт на `sceneSave`.
- `state_version` — статус, состав сцены; растёт на `setPhase`, `setRoster`, `addPiece`/`removePiece`.
- `piece.version` — позиция, видимость, состояние фигуры; растёт на `movePiece`, `setPieceVisibility`, `setPieceState`.

`setCurrent` **не** меняет ни одну версию сцены: это указатель игры на текущую сцену, а не изменение её содержимого.

### 2.3 Одна текущая сцена

У игры несколько сцен, ровно одна `is_current`. Split scenes не поддерживаем в первом срезе; `game_piece.scene_id` уже позволяет позже добавить `game_scene_participant` без миграции фигур.

## 3. Границы Scene ↔ Game

- `Scene` **не импортирует** `Game`; `Game` импортирует `Scene` — канон `Game → Scene`.
- Общие контракты живут в `Scene`:
  - `SceneEditorDocument` — `load`, `saveGeometry`, `capabilities`, `tools`, `kindPolicy`;
  - `SceneEditorSurface` — canvas, toolbar, board tabs, settings slots;
  - `SceneElementKindPolicy` — допустимые kind’ы, shape’ы и нормализация props;
  - `SceneDocumentStore` — абстракция записи снимка (локация или игра).
- `Game` реализует:
  - `GameEditorDocument` (через `GameSceneApi`);
  - `GameElementKindPolicy` (добавляет `deploy_zone`);
  - `GameDocumentStore` (таблицы `game_scene_*`);
  - `GameSceneViewAssembler`, `GameSceneHttp`, `GameScenePortFactory`.
- `SceneElementValidator` получает политику в конструкторе; `ScenePortFactory` передаёт локационную, `GameScenePortFactory` — игровую. Так `Scene` не знает `deploy_zone`.
- `SceneSaveWriter` обобщается до `SceneDocumentWriter` над `SceneDocumentStore`; локационное поведение не меняется, игровое — второй адаптер.

## 4. Общий редактор

Сейчас `SceneEditorPage.vue` — 2099 строк с прямыми вызовами `getSceneApi()`. Выносим оболочку.

### 4.1 Слои

| Слой | Ответственность |
|---|---|
| `SceneEditorDocument` | загрузка/сохранение геометрии, версия, capabilities, tools, kind policy |
| `useSceneEditor` | черновик, инструмент, выделение, клавиатура, conflict/save flow |
| `SceneEditorSurface` | `SceneCanvas`, `SceneToolbar`, `SceneBoardTabs`, `SceneElementSettings`, conflict dialog |
| `LocationEditorDocument` | `getSceneApi()` / `scene.save`; инструменты локации |
| `GameEditorDocument` | `GameSceneApi` / `game.sceneSave`; инструменты игры; фигуры отдельно |

`SceneEditorSurface` не знает про `GameScene` и `game_piece`. Игровые панели приходят слотами:
`GameSceneSettings` (статус/политика), `GameSceneRosterPanel`, `GamePieceSettings`,
`DeployZoneSettings`.

### 4.2 Инструменты

- Базовые — `SCENE_TOOLS` без изменений.
- Игровые — `GAME_SCENE_TOOLS`: `deploy-zone` (прямоугольник),
  `deploy-zone-polygon` (полигон) и `piece-npc` (постановка НПС кликом).
- `SceneToolDefinition` получает `target: 'element' | 'piece'` (по умолчанию
  `element`) и `hidden` для инструментов, которые выбираются из своей панели.
- `SceneTool` расширяется игровыми id; `SceneCanvas` обрабатывает только
  геометрию, `piece-npc` ставит фигуру через документ сцены.

### 4.3 Сохранение

- Геометрия и зоны — полный снимок `game.sceneSave` с `expectedGeometryVersion`.
- Фигуры — отдельные команды (`setRoster`, `addPiece`, `movePiece`, …).
- Ход игрока **не** тащит геометрию и не конфликтует по `geometryVersion`.
- Undo/redo — только геометрия; действия фигур — отдельная история позже.

### 4.4 Порядок рефакторинга

1. Вынести `useSceneEditor` из страницы, поведение не менять.
2. Вынести `SceneEditorSurface`, Location-адаптер; тесты локаций зелёные.
3. Ввести `SceneEditorDocument` и `SceneElementKindPolicy`.
4. Добавить `GameEditorDocument`, `game.sceneSave`, game-инструменты и панели.
5. Добавить фигуры, зоны, фазы.

### 4.5 Шаг 1: технический план рефакторинга оболочки

**Статус:** ~СДЕЛАНО~, 2026-11-28; реализация ~VUE~; контроллер разложен на
задачи (см. 4.5.4).

Границы: только оболочка редактора. Поведение локаций не меняется, `Game` не
импортируется, новых маршрутов, таблиц и DTO нет. `SceneElementKindPolicy`,
`SceneDocumentStore`, зоны, фигуры и фазы — шаги 2–5.

**Не трогать:** `useSceneDraft.ts` (1140 строк), `SceneCanvas.vue`, сервисы
геометрии. Вынос черновика вместе с оболочкой делает рефакторинг
неуправляемым; `useSceneEditor` оборачивает готовый `useSceneDraft`.

#### 4.5.1 Контракт и композабл

| Файл | Ответственность |
|---|---|
| `Interface/SceneEditorDocument.ts` | `load()`, `saveGeometry(id, expectedVersion, snapshot)`, `archive()`, `tools`. Без `capabilities` до появления Game. |
| `Service/LocationEditorDocument.ts` | Единственное место с `getSceneApi()`; побочный эффект `sceneStore.setCurrentSceneName`. |
| `Dto/SceneEditorController.ts` | Тип результата `useSceneEditor` (один экспорт на файл). |
| `Composables/useSceneEditor.ts` | Состояние, инструмент, выделение, обработчики canvas, клавиатура, жизненный цикл, conflict/save flow. |

Страница заменяет прямые вызовы API на `new LocationEditorDocument(sceneId)`,
`<template>` остаётся прежним. Точка возврата №1.

#### 4.5.2 Surface

- `Component/Scene/SceneEditorSurface.vue`: `SceneCanvas`, `SceneToolbar`,
  board tabs, element settings, overlay/preview, `SceneConflictDialog`,
  Teleport статуса и undo/redo/save.
- Страница остаётся тонкой и отдаёт локационное через слоты: `extra-actions`
  (удалить локацию), `location-panels`, `dialogs` (архив, шаблоны объектов).
- `Surface` принимает один реактивный `editor`, а не десятки пропсов.
  Проверить autoref unwrapping `editor.*` в шаблоне; при необходимости —
  явно `toRefs`.
- Порядок `watch`/`onMounted`/`onBeforeUnload` и localStorage-ключи
  сохраняются один в один.

Точка возврата №2: страница без геометрической логики, локации работают как
раньше.

#### 4.5.3 Проверка шага 1

`npm run format` → `npm run lint` →
`npx vitest run src/modules/Roleplay/Scene/__tests__` → `npx vue-tsc --noEmit`.

Mount-тесты по правилам фронтенда не пишем; новых unit-тестов шаг 1 не
требует — критичная логика уже покрыта. Полный гейт (`npm run test`,
`bash tools/test-full.sh`) — после ручной проверки и по отдельной просьбе.

#### 4.5.4 Декомпозиция контроллера

`useSceneEditor` — оркестратор (≈600 строк); прикладные задачи вынесены:

| Файл | Задача |
|---|---|
| `useSceneDocumentSession` | загрузка, сохранение, конфликт, архив |
| `useSceneObjectPalette` | библиотека объектов декора |
| `useSceneViewPreferences` | анимации и крыши в localStorage |
| `useSceneRoomFloor` | комнаты, строения, пол |
| `useSceneDrawing` | рисование и жесты холста |
| `useSceneElementCommands` | карточка элемента и настройки полей |

`useSceneDraft` (1140) и `useScenePreviewActors` (1142) — отдельный долг, в шаг 1
не входят.

### 4.6 Шаг 2: политика kind’ов и запись документа

**Статус:** ~СДЕЛАНО~, 2026-11-28; реализация ~PHP~.

- `ISceneElementKindPolicy`: `getKinds()`, `getShapes()`, `normalize()`.
- `LocationElementKindPolicy` и `Service/ElementKind/*` — отдельный
  нормализатор на kind; `SceneElementValidator` больше не знает kind’ы и
  props и сократился с 1267 до 346 строк.
- `SceneElementShapeValues` — общие правила точек, смещений и ручек Безье;
  не дублируются между валидатором фигур и нормализатором декора.
- `ISceneDocumentStore` + `LocationDocumentStore`; `SceneDocumentWriter` —
  общий писатель снимка. `GameDocumentStore` подключится вторым адаптером.
- Локационное поведение не менялось: маршруты, снимок и таблицы те же.

## 5. Данные PHP

Новые таблицы — `www/mifrial/modules/Roleplay/Game/Table/`. Внутри Game —
`ReferenceField`; ссылки на `Scene`-таблицы — обычные `IntField`.

### 5.1 `game_scene`

`GameSceneTable`:

| Поле | Тип | Заметки |
|---|---|---|
| `id` | `IdField` | |
| `game_id` | `ReferenceField` → `GameTable` | |
| `source_location_id` | `IntField` | без FK |
| `source_version` | `IntField` | |
| `name` | `StringField(255)` | |
| `folder_code` | `StringField(64)` | default `''`; папка сцены |
| `description` | `TextField` | |
| `resolution` | `IntField` | default `64`, `1…1024` |
| `schema_version` | `IntField` | default `1` |
| `lighting` | `StringField(16)` | `day\|dusk\|night` |
| `weather` | `StringField(16)` | `none\|rain` |
| `battleground_policy` | `StringField(16)` | `freeform` в срезе |
| `status` | `StringField(16)` | `draft\|preparing\|active\|finished` |
| `geometry_version` | `IntField` | default `1` |
| `state_version` | `IntField` | default `1` |
| `is_current` | `BoolField` | default `false` |
| `is_enabled` | `BoolField` | default `true` |
| `allow_blocked_placement` | `BoolField` | default `false` |
| `show_grid` | `BoolField` | default `false`; новые freeform-сцены — `true` |
| `snap_to_grid` | `BoolField` | default `false`; новые freeform-сцены — `true` |
| `created_at`/`updated_at` | `DateTimeField` | |

Папки сцен — отдельная таблица `game_scene_folder` (`game_id`, `code`,
`parent_code`, `sort_order`, `icon`): та же механика дерева, что у
`game_npc_folder`; удаление папки обнуляет `folder_code` её сцен.

### 5.2 `game_scene_board`, `game_scene_element`, `game_scene_enclosure`

Повторяют `scene_board`/`scene_element`/`scene_enclosure`:

- `game_scene_board`: `scene_id`, `source_board_id`, `name`, `sort_order`,
  `base_file_id`, `base_file_width/height`, `bound_width/height`,
  `occupancy_cell`, `z_quantum`, `grid_step`, `created_at`.
- `game_scene_element`: `board_id`, `source_element_id`, `kind`, `shape`, `props`,
  `sort_order`, `target_board_id`, `asset_file_id`, `created_at`.
- `game_scene_enclosure`: `scene_id`, `parent_board_id`, `child_board_id`,
  `footprint`, `elevation`, `label`, `sort_order`, `created_at`.

### 5.3 `game_piece`

Единая таблица фигур; заменяет ранний `game_token`.

| Поле | Тип | Заметки |
|---|---|---|
| `id` | `IdField` | |
| `scene_id` | `ReferenceField` → `GameSceneTable` | |
| `piece_kind` | `StringField(16)` | `character\|npc\|object\|decor` |
| `actor_kind` | `StringField(16)` | `character\|npc`, nullable |
| `actor_id` | `IntField` | nullable; `game_character.id`/`game_npc.id` |
| `object_template_id` | `IntField` | nullable; asset/template |
| `object_template_version` | `IntField` | nullable |
| `object_props` | `JsonField` | nullable; snapshot/override |
| `label` | `StringField(255)` | default `''` |
| `board_id` | `IntField` | nullable, пока не размещён |
| `x`/`y` | `IntField` | nullable, пока не размещён |
| `surface_level` | `IntField` | default `0`; `0` — пол, выше — настилы и крыша |
| `facing` | `IntField` | default `0`, `0…359` |
| `radius` | `IntField` | default `32` |
| `height` | `IntField` | nullable |
| `tint` | `IntField` | nullable |
| `is_placed` | `BoolField` | default `false` |
| `is_hidden` | `BoolField` | default `false` |
| `control_mode` | `StringField(16)` | `master\|users\|anyone`, для object/decor |
| `control_user_ids` | `JsonField` | список userIds |
| `piece_state` | `JsonField` | HP/груз/открыто — позже |
| `version` | `IntField` | default `1`, CAS |
| `created_at`/`updated_at` | `DateTimeField` | |

Уникальность `(scene_id, actor_kind, actor_id)` для `character`/`npc` проверяется
сервисом; объекты могут повторяться.

### 5.4 Статус шага 3

**Статус:** ~СДЕЛАНО~, 2026-11-28; реализация ~PHP~.

- Таблицы `game_scene`, `game_scene_board`, `game_scene_element`,
  `game_scene_enclosure`, `game_piece` и `GameSceneSchema`.
- `AlignGameSceneColumnsStep` приводит все таблицы сцены к картам заголовка;
  подключён в `GameModuleSetup::getDataSteps()`.
- `game_battle.scene_id` — nullable reference на `game_scene` с `setNull`.
- Таблицы подключены к `GameModuleSetup`, MySQL-фикстуре и списку сноса.
- Контракты записи и HTTP — шаги 4–5.

### 5.5 Статус шага 4

**Статус:** ~СДЕЛАНО~, 2026-11-28; реализация ~PHP~.

- `GameSceneCopy` копирует локацию в независимую сцену `draft`: сохраняет
  `source_location_id`/`source_version`, переносит поля, элементы и вложения,
  пересобирает ссылки `target_board_id` и `parent/child_board_id`.
- `GameSceneWriter` пишет нормализованный снимок геометрии, удаляет пропавшие
  строки и поднимает `geometry_version` с CAS.
- `GameSceneViewAssembler` отдаёт camelCase; поля, элементы и вложения идут
  через `SceneViewAssembler::filesForRecords`/`assembleBoard/Element/Enclosure`.
- В `Scene` добавлены порты `ISceneDetails`/`ISceneViews` и общие интерфейсы
  записей `ISceneBoardRecord`/`ISceneElementRecord`/`ISceneEnclosureRecord`;
  `GameBattleAccess` переименован в `GameAccess`.
- `GameScenePortFactory` собирает сервисы; HTTP и SSE — шаги 6–9.
- `GameSceneCopyMysqlTest` проверяет копию, независимость от исходной локации,
  запись геометрии и конфликт устаревшей версии.

### 5.6 Статус шага 5

**Статус:** ~СДЕЛАНО~, 2026-11-28; реализация ~PHP~.

- `GameElementKindPolicy` оборачивает политику локации и добавляет
  `deploy_zone` с геометрией `polygon`/`rect`; базовые kind’ы идут через неё.
- `DeployZoneElementProps` наследует `AbstractElementProps`: подпись и цвет
  `#RRGGBB` проверяются общими помощниками, без второго набора правил.
- `ScenePortFactory::createElementKindPolicy()` и
  `createSaveValidator($locator, $policy)` отдают политику и валидатор снимка
  наружу; локация передаёт свою политику, игра — `GameElementKindPolicy`.
- `ISceneDocumentStore::write()` принимает ожидаемую версию.
  `GameDocumentStore` требует существующую сцену и версию геометрии и пишет
  снимок через `GameSceneWriter` с CAS.
- `GameScenePortFactory::createElementKindPolicy()`, `createSaveValidator()` и
  `createDocumentStore()` собирают игровую цепочку.
- Редактор зон на фронтенде — шаг 10; серверная модель и проверка готовы.
- `GameElementKindPolicyTest` проверяет типы, геометрию, свойства и делегирование
  базовых kind’ов; `GameSceneCopyMysqlTest` — запись зоны через хранилище, CAS,
  запрет `deploy_zone` в локационной политике и обязательность сцены/версии.

### 5.7 Статус шага 6

**Статус:** ~СДЕЛАНО~, 2026-11-28; реализация ~PHP~.

- `GamePieceRecord` и `GamePieceRepository` читают и пишут `game_piece`;
  `updateVersioned()` делает CAS по `piece.version` и поднимает её на один.
- `GameSceneRepository::advanceState()` атомарно поднимает `state_version`;
  при несовпадении бросает `GameSceneConflictException` с текущими версиями.
- `GameSceneState::setPhase()` ведёт цепочку `draft → preparing → active →
  finished`; возврат из `preparing` в `draft` разрешён, `finished` терминальна.
- `GameSceneRoster::setRoster()` принимает пары `{kind, id}` как ростер боя:
  для `character` ищет активную строку `game_character` и пишет её id в
  `actor_id`, для `npc` — `game_npc` этой игры. Новые фигуры не размещены,
  повторный выбор сохраняет позицию, ушедшие из состава удаляются.
- `GameScenePieces` добавляет, двигает, скрывает и удаляет фигуры.
  `addPiece`/`removePiece` двигают `state_version`, `movePiece`/
  `setVisibility` — только `piece.version`. Поля и координаты проверяются.
- `GameScenePieceAccess`: ведущий видит и двигает любую фигуру; игрок —
  свою строку `game_character` в `preparing`/`active`; объектами управляют по
  `control_mode`/`control_user_ids`. Скрытую фигуру получают ведущий и
  владелец, `visiblePieces()` фильтрует остальных.
- `finished` — только чтение: фигуры и геометрия (`GameSceneWriter`) не пишут.
- `GameScenePortFactory::createState()`, `createRoster()` и `createPieces()`
  собирают игровую цепочку.
- `GameScenePieceMysqlTest` проверяет состав, сохранение позиции, отказ дублей
  и неактивных персонажей, права игрока и ведущего, режимы объектов,
  скрытые фигуры, цепочку фаз, CAS состояния/фигуры и read-only `finished`.

## 6. Kind policy и `deploy_zone`

**Статус:** ~СДЕЛАНО~, 2026-11-28 — политика и `deploy_zone` реализованы.

- `SceneElementKindPolicy`:
  - `kinds(): array<string>`;
  - `shapes(string $kind): array<string>`;
  - `normalize(string $kind, array $shape, array $props, string $path): array`.
- `LocationElementKindPolicy` — шесть текущих kind’ов (`support`, `obstacle`,
  `opening`, `terrain`, `decor`, `marker`) и текущие shape/props.
- `GameElementKindPolicy` — те же плюс `deploy_zone`.
- `SceneElementValidator` получает политику; `self::KINDS`/`self::SHAPES`/
  `normalizeProps` уходят в политику.
- `deploy_zone`: shape `polygon` (и, при желании, `rect`); props `label`,
  `color`, `sortOrder`. Не участвует в surface/nav/vis; используется только
  для проверки развёртывания и отрисовки в `preparing`.
- `object` — **базовый** Scene-kind (составной объект), а не игровой: телегу
  можно ставить и в локации. Игровая политика его не добавляет, Game только
  интерпретирует как движимую фигуру.

## 7. Шаблон объекта и телега — поэтапно

### 7.1 Модель

`SceneObjectTemplate` v2 (asset meta `sceneObject`, версия 2):

```json
{
  "version": 2,
  "kind": "object",
  "resolution": 64,
  "footprint": { "shape": "polygon", "points": [[...]] },
  "silhouette": { "shape": "polygon", "bottom": 0, "top": 64 },
  "parts": [
    { "kind": "support", "shape": {...}, "props": { "kind": "deck", "elevation": 16 } },
    { "kind": "obstacle", "shape": {...}, "props": { "blocksMovement": true, "height": 32 } },
    { "kind": "decor", "shape": {...}, "props": { "assetPublicId": "..." } }
  ],
  "control": { "mode": "master", "userIds": [] }
}
```

- Статическая постановка в `SceneLocation` — `SceneElement` `kind='object'`,
  `props.templateId`/`templateVersion`/`template` (снимок) + transform.
- Движимая фигура в `GameScene` — `game_piece` `piece_kind='object'`,
  `object_template_id`/`object_template_version`, transform.
- `SceneObjectExpander` разворачивает шаблон в плоские `SceneElement[]` с
  мировыми координатами для surface/nav/vis/коллизий.
- `game_piece.object_props` хранит override (например, открытая телега).

### 7.2 Этапы

1. **Первый freeform-срез:** `piece_kind='object'`, `object_template_id`,
   transform, drag, версия, SSE. Шаблон вырожденный — одна часть
   (footprint/silhouette). Телега двигается, но настил/перила ещё не развёрнуты.
2. **Второй шаг:** `parts[]`, `SceneObjectExpander`, настил/перила/обзор,
   коллизии по частям. Телега становится «настоящей».
3. **Позже:** авторский редактор шаблонов («выделить части → сохранить как
   объект»), груз/HP/пассажиры, навес.

Так модель фигур и позиций не меняется между этапами.

### 7.3 Управление

`control_mode`:

- `master` — только ведущий (по умолчанию);
- `users` — `control_user_ids`;
- `anyone` — любой участник игры.

Персонажи/NPC управляются владельцем/ролью, а не `control_mode`.

## 8. Ростер и развёртывание

**Статус:** ~СДЕЛАНО~, 2026-11-28 — ростер, фигуры, права и проверка зон (§10).

- `sceneSetRoster` (ведущий) принимает `[{kind: 'character'|'npc', id}]` —
  как `setRoster` боя.
- Для `character` создаётся фигура `is_placed=false`; для `npc` ведущий ставит
  сразу в `draft`/`preparing`.
- `preparing`: игрок двигает свои фигуры только внутри `deploy_zone`; ведущий —
  любые, в том числе вне зоны.
- `active`: игрок двигает своего персонажа свободно (с проверкой препятствий);
  ведущий — любых.
- Неразмещённые фигуры не блокируют `preparing → active`; остаются в панели.
- Несколько персонажей у игрока — несколько фигур.
- UI выбора состава — по образцу `InitiativeDialog.vue`/`CombatEntitySelect.vue`.

## 9. Права и версии

**Статус:** ~СДЕЛАНО~, 2026-11-28 — права фигур и CAS трёх версий; HTTP — позже.

- Ведущий: owner, `gm`, `game.edit_all`.
- Игрок: двигает фигуру своего `character` (`game_character.status='active'`,
  `character_owner_id = actorUserId`).
- Объект: по `control_mode`/`control_user_ids`.
- Скрытая фигура: ведущий и владелец; остальные не получают её ни в снимке,
  ни в SSE.
- CAS:
  - геометрия — `expectedGeometryVersion`;
  - статус/состав — `expectedStateVersion`;
  - фигура — `expectedPieceVersion`.
- Stale — конфликт с актуальной версией и данными; re-read и повтор с явным UI.
- `movePiece` не меняет `geometry_version` и `state_version`.

## 10. Коллизии и зоны

**Статус:** ~СДЕЛАНО~, 2026-11-28; реализация ~PHP~.

- `SceneContour` разворачивает полигон с ручками Безье в полилинию;
  `SceneGeometry` проверяет вписывание круга в `rect`/`polygon` и пересечение
  с `rect`, `circle`, `wall`, `polygon`. Математика живёт в Scene, потому что
  это геометрия сцены, а не игровая политика.
- `GameScenePlacement` проверяет финальную точку при `movePiece`: круг целиком
  в поле, препятствия, другие размещённые фигуры и зона развёртывания.
  `GameScenePieces` больше не держит собственные проверки поля.
- Препятствия: `obstacle` с `blocksMovement != false`; закрытый проём
  `door`/`window`/`gate`; лестница и телепорт ход не блокируют. `allow_blocked_placement`
  снимает только проверку препятствий — границы поля и фигуры остаются.
- Зона: в `preparing` игрок ставит фигуру только при полном попадании круга в
  хотя бы одну `deploy_zone` этого поля. Если зон нет, расстановка закрыта:
  ведущий сначала рисует зону. Ведущий зону игнорирует, `active` двигает
  свободно.
- Другие фигуры блокируют точку по радиусам, включая скрытые: скрытость — не
  призрачность. Неразмещённые фигуры не блокируют.
- `footprint` пока равен `game_piece.radius`; части составного объекта и
  точная форма — второй шаг шаблона объекта (§7).
- `SceneGeometryTest` проверяет вписывание, касание и кривые Безье;
  `GameScenePieceMysqlTest` — зону, препятствия, `allow_blocked_placement`,
  чужие/скрытые фигуры и границы поля.

- Сервер проверяет финальную точку фигуры:
  - статические препятствия (`obstacle`, закрытые `opening`, стены);
  - footprint объектов (`piece_kind='object'`);
  - границы поля.
- `allow_blocked_placement`: `false` по умолчанию; `true` разрешает ставить
  в стены/препятствия — «совсем свободная» сцена.
- `deploy_zone`: полное попадание круга фигуры в хотя бы одну зону; центр
  внутри полигона и расстояние до каждой стороны ≥ радиуса; поле фигуры
  совпадает с полем зоны.
- Маршрут, ОД, LOS и фланг в `freeform` не проверяются.
- Клиент во время drag показывает невалидную точку; сервер всё равно проверяет.

## 11. Бой ↔ сцена

**Статус:** ~СДЕЛАНО~, 2026-11-28; реализация ~PHP~.

- `game_battle.scene_id` читается и пишется; `game.startBattle` принимает
  необязательный `sceneId`, ответ и снимок игры его возвращают.
- `GameBattleScene::link()` проверяет игру и фазу: `draft` не привязывается,
  `finished` закрыт; `preparing` переходит в `active`. `GameSceneState::activate()`
  держит переход в одном месте.
- `GameSceneParticipantSync` внутри транзакции боевой команды добавляет
  неразмещённые фигуры новым участникам и снимает фигуры ушедших. Позиции
  оставшихся и объекты/декор не меняются; состав без изменений не двигает
  `state_version`.
- Участник боя хранит `Character` id, фигура — `game_character.id`;
  разбор пары общий с ручным составом сцены (`GameSceneRosterEntry`).
- Повтор старта по ключу идемпотентен: второй комплект фигур не создаётся.
- `GameBattleSceneMysqlTest` проверяет привязку и активацию, отказ `draft`,
  добавление/снятие участников с сохранением позиций и объектов, повтор ключа.

Сцена и бой независимы, связь опциональна.

- `game_battle.scene_id` — nullable; добавляется в таблицу и существующий
  `AlignGameBattleColumnsStep`.
- `draft → preparing → active`; бросок инициативы стартует бой и переводит
  сцену в `active`.
- Бой на сцене требует `preparing`/`active`: позиции уже есть. `draft` не
  привязывается.
- Сцена без боя: ведущий переводит `preparing → active` вручную.
- Бой без сцены: как сейчас.
- Freeform-сцена как наглядная карта в бою: допустима, связь опциональна.
- Источник истины:
  - **сцена** — позиции (`game_piece`);
  - **бой** — боевое состояние (`game_battle`, участники, инициатива).
- При связи один сервис атомарно обновляет и бой, и сцену при добавлении/
  удалении участника. Ручной «пересинхронизировать» — только аварийное
  действие, не основной путь.
- `assisted` позже делает связь обязательной и добавляет ОД/LOS.

## 12. HTTP и API

**Статус:** ~СДЕЛАНО~, 2026-11-28; реализация ~PHP~.

### 12.1 Чтение

- `game.sceneList` — сцены игры без геометрии; нужен, чтобы найти текущую.
- `game.sceneGetGeometry` — поля, элементы, вложения, зоны; `geometryVersion`.
- `game.sceneGetState` — статус, `stateVersion`, `isCurrent`.
- `game.sceneGetPieces` — фигуры; по `ids` или все.
- `game.sceneGetRoster` — состав сцены (character/npc).

### 12.2 Запись

| Маршрут | Смысл |
|---|---|
| `game.sceneCopy` | копия локации в игру (`draft`) |
| `game.sceneSave` | геометрия и зоны |
| `game.sceneSetPhase` | `draft/preparing/active/finished` |
| `game.sceneSetCurrent` | текущая сцена, без смены версий |
| `game.sceneSetRoster` | состав сцены |
| `game.sceneAddPiece` | NPC/объект/декор |
| `game.sceneMovePiece` | позиция фигуры |
| `game.sceneSetPieceVisibility` | скрыть/показать |
| `game.sceneSetPieceState` | HP/груз/открыто — позже |
| `game.sceneRemovePiece` | убрать фигуру |

Тонкие `Action/*` + `Dto/Action/*Input` по образцу `StartGameBattleAction`.
`GameScenePortFactory` собирает порт и `GameSceneHttp`. `sceneSetCurrent`
допускает только `preparing`/`active` и не меняет версии; `sceneSave` принимает
снимок в поле `scene`, как `scene.save`.

### 12.3 Форма

`GameSceneViewAssembler` отдаёт camelCase; поля/элементы/вложения — через
`SceneViewAssembler::filesForRecords` + `assembleBoard/Element/Enclosure`.
Фигура: `id`, `pieceKind`, `actorKind`, `actorId`, `rosterId` (только в составе) ,
`objectTemplateId`, `label`,
`boardId`, `x`, `y`, `facing`, `radius`, `height`, `tint`, `isPlaced`,
`isHidden`, `controlMode`, `version`, `canMove`.

Ответы мутаций — минимальные: `{piece, stateVersion}` / `{geometryVersion}` /
`{stateVersion}`.

## 13. SSE

**Статус:** ~СДЕЛАНО~, 2026-11-28; реализация ~PHP~.

Готовый канал `/api/game/sync`, без отдельного entrypoint.

- `GameSceneMutator` пишет `GameCommandTable` (`source='scene'`) и вызывает
  `GameDeliverySignal::recorded($gameId, 'scene', $commandId, $keys)`.
  Служебный ключ генерируется, если клиентский не задан; `session_id` берётся
  из текущей сессии игры, чтобы команда снималась вместе с ней.
- `GameDeliveryKeys::fromScene` кладёт дескриптор изменений:

```json
{
  "sceneId": 7,
  "geometryVersion": 4,
  "stateVersion": 9,
  "phase": "preparing",
  "changed": {
    "pieces": [101, 102],
    "removed": [99],
    "geometry": false,
    "phase": false,
    "roster": false,
    "current": false
  }
}
```

- `GameDelivery::deliveryOf()` — ветка `'scene'`; `battleIdOf()` игнорирует.
- Скрытые фигуры: `pieces`/`removed` фильтруются per-recipient (ведущий +
  владелец). Чужой игрок не узнаёт id. Для `removed` outbox хранит снимок
  видимости: строки в `game_piece` уже нет. Фильтр — `GameSceneDeliveryView`;
  он же выкидывает событие, где не осталось ни одной видимой фигуры и нет
  флагов геометрии/фазы/состава.
- Точечная загрузка: `GameScenePieceReader` отдаёт видимые фигуры по `ids`
  или все; `canMove` считается на сервере по фазе и правам.
- Клиент: `pieces` → `game.sceneGetPieces({ids})`; `removed` → убрать;
  `geometry`/`geometryVersion` → `game.sceneGetGeometry`; `phase` → обновить;
  `roster` → `game.sceneGetRoster`; `current` → `game.sceneGetState`.
- Полный re-read — только при reconnect/missed, не на каждый чих.
- `GameDeliverySceneTest` проверяет дескриптор, фильтрацию скрытых (включая
  снятые), отбрасывание события «только чужая скрытая фигура» и точечное
  чтение по id с `canMove`.

## 14. Frontend

### 14.1 DTO, API, mock

`Game/Dto/`: `GameScene`, `GameSceneBoard`, `GameSceneElement`,
`GameSceneEnclosure`, `GamePiece`, `GameSceneGeometry`, `GameSceneState`,
`GameSceneRoster`; входы команд.

`Interface/IGameSceneApi.ts`, `Service/GameSceneApi.ts`,
`Mock/mockGameSceneApi.ts`; регистрация в `Game/init.ts` и `main.ts`.

### 14.2 Стор

`Store/gameScenes.ts`:

- `geometry`, `state`, `pieces`, `roster`;
- `fetchGeometry`, `fetchState`, `fetchPieces`, `fetchRoster`;
- `copy`, `saveGeometry`, `setPhase`, `setCurrent`, `setRoster`,
  `addPiece`, `movePiece`, `setVisibility`, `removePiece`;
- `applyPiecePatch`, `applyRemoved`, `clear`.

### 14.3 Экран

Вкладки карточки игры имеют собственный путь: `games/:id/<tab>`; вкладка
«Сцены» (`scenes`) доступна только ведущему. Верхняя кнопка сцен убрана,
наверху остаются «Настройки».

- `games/:id/scenes` — вкладка `GameScenesTab.vue`: список сцен как список
  локаций (фильтр по фазе, поиск, таблица, «Из локации», «Сделать текущей»).
  Кнопки «Обновить» и «Из локации» живут в топбаре. Статус — готовность:
  «Черновик» / «Готово к игре»; фаза — «Вне игры» / «Расстановка» / «Идёт» /
  «Завершена».
- `games/:id/scenes/:sceneId` — `GameSceneDetailPage.vue`: просмотр как
  карточка локации (вкладки полей, холст, участники/объекты/фазы, drag).
  Статус — чипом в топбаре после хлебных крошек, сведения и версии — в
  раскрывающихся панелях. В `draft` состав только читается, в
  `preparing`/`active` ведущий добавляет и убирает участников.
  Переходы фаз — временный тестовый сценарий в панели «Сцена»; в оболочке
  игры они переедут в координацию чата и карты.
- `games/:id/scenes/:sceneId/edit` — `GameSceneEditorPage.vue` на общем
  `SceneEditorSurface`: режимы «Карта» (геометрия и зоны) и «Расстановка»
  (токены, предрасстановка, объекты). Переключатель режимов — в центре
  глобального топбара; в расстановке строка инструментов скрыта, геометрия
  не редактируется и её объекты не выбираются. Открывается в `draft`,
  `preparing` и `active`; `finished` только читается.
- Старый `games/:id/battlemap` редиректит на список сцен.
- `SceneRenderModel.mode = 'play'` для страницы сцены, `'edit'` для редактора.
- Маркеры `player_start`/`npc_spawn` — авторские метки локации; на странице
  игровой сцены не рисуются, там только фигуры `game_piece`.
- `SceneActor` расширяется: `pieceKind`, `assetId`, `pieceVersion`, `control`;
  первый срез — цветная фигура + подпись.
- Участники (`GameSceneParticipantsPanel`), объекты, зоны, фазы.
- Зона расстановки видна в `draft` и `preparing`; в `active`/`finished` не
  рисуется.
- Неразмещённая фигура ставится кликом по полю: «Поставить» включает режим
  постановки.

### 14.4 Drag и редактор

- `SceneCanvas`: `draggablePieceIds`, `pieceDragStart/Drag/End`; hit-test по
  кругу/полигону, фильтр по `boardId`; в `mode='play'` выбор элементов не
  запускается.
- Один drop — одна `sceneMovePiece`; во время drag — локальный preview.
- В редакторе те же события двигают фигуры через `GameSceneApi`, а не через
  `sceneSave`.
- Токен под курсором и выбранный токен подсвечиваются кольцом footprint:
  жёлтое со свечением при наведении, синее при выделении, красное при
  недопустимой точке (`SceneActorService`). Подсветка и подпись токена живут
  в верхнем контейнере и не перекрываются сеткой.
- Процедурный силуэт остаётся временной заглушкой; первое улучшение — подпись
  над головой (`SceneActor.label`), размер сохраняется при зуме. Нормальное
  отображение фигур — отдельная задача.
- Перемещение между этажами: `SceneCanvas` несёт `boardId` в событиях
  `pieceDrag/DragEnd`; перетаскивание в колодец срезанной плиты переносит
  фигуру на поле, видимое сквозь вырез. Драг — запасной путь.
- Основной путь — панель «Действия» над «Сценой»: режимы «Выделение» и
  «Движение» (второй доступен только при выделенной фигуре). ЛКМ по токену
  выделяет его; ПКМ по ещё не выделенному токену выделяет и включает движение
  **без маркера**. При выделенной фигуре ЛКМ и ПКМ по карте работают одинаково:
  ставят маркер-кольцо (`SceneActor.target`), повторный клик по той же точке
  отправляет `sceneMovePiece`. Вкладка зоны меняется без сброса выделения.
- Пока фигура ждёт клика по полю, под курсором виден призрак точки постановки
  (`pointHover` из `SceneCanvas`): та же сетка и магнит контакта, недопустимая
  точка — красным кольцом. Над токеном, кольцом взгляда и вне поля призрака
  нет: клик там откроет меню, потянет взгляд или начнёт перетаскивание.
- В freeform маршрут информационный: после постановки точки `GameSceneRouteService`
  считает путь от выбранной фигуры через authoring-навигацию `Scene` и показывает
  его линией (`SceneCanvas.route`) с подписью расстояния в ипари —
  `SceneUnits.toIpari(route.spatialDistance, resolution)` в десятичном виде
  (`2.5 ипари`), а не внутренний `{5|-1}`. В длину входит вертикаль: наклон
  лестницы и перепад подъёма; внутренняя стоимость `cost` A* игроку не показывается.
  Маршрута нет — перенос всё равно разрешён: это не assisted-навигация и не ОД боя.
- Фигуры чужого этажа закрываются плитой: `PixiSceneRenderer.isActorOccluded`
  показывает их только через колодец/разрез; такую фигуру можно выбрать ЛКМ
  или ПКМ — hit-test работает в координатах поля под курсором (`previewTarget`).
  Показанная проходимая крыша закрывает напольные фигуры любого поля, в том
  числе в колодце лестницы; скрытая — наоборот, скрывает стоящих на ней.
  Ошибки постановки и перемещения выводятся `v-snackbar`, а не
  встроенным `v-alert`, чтобы не двигать разметку.
- Вертикаль: `game_piece.surface_level` (`0` — пол, дальше настилы и
  проходимая крыша по отметке). `GameSceneSurfaceResolver` на сервере и
  `GameSceneSurfaceService` на клиенте считают уровни одинаково. Препятствие
  блокирует только свой вертикальный интервал: мебель мешает на полу, но не
  мешает фигуре на крыше. Тумблер «Крыша» у этажа показывает проходимую крышу;
  пока крыша скрыта, верхний уровень недоступен. `movePiece` принимает
  `surfaceLevel`; CAS и зона расстановки работают по целевому полю.
- Открыто: проходимость «под/над предметом». Столешницу по-прежнему следует
  задавать опорой `support` с `props.kind = 'tabletop'`, а не препятствием.

### 14.6 Зоны и НПС

**Статус:** ~СДЕЛАНО~, 2026-11-28 — UI зоны и постановка НПС.

- Зона расстановки рисуется в редакторе инструментами
  `deploy-zone`/`deploy-zone-polygon`; props `label`, `color`.
- `SceneShapePainter` рисует `deploy_zone` заливкой по `color`; цвет и
  подпись редактируются в панели зон.
- НПС и персонажи добавляются панелью участников: `setRoster` создаёт
  неразмещённую фигуру, постановка — `movePiece` в точку клика.
- Предрасстановка НПС идёт в редакторе черновика; к расстановке фигуры уже
  стоят на карте.
- Сетка сцены управляется двумя флагами `game_scene`: `show_grid` и
  `snap_to_grid`. Новые сцены получают оба включёнными; переключаются
  `game.sceneSetGridOptions` с CAS по `state_version`. Одноразовый шаг
  `EnableGridForFreeformScenesStep` включает флаги в старых freeform-сценах.
- При `show_grid` сетка рисуется в контейнере над всеми этажами, но под
  фигурами; токены лежат в ещё одном верхнем контейнете. Так линии не
  перекрываются водой, островами и соседними этажами. Зоны расстановки
  рисуются в отдельном контейнере без тонировки освещения — цвет палитры
  совпадает с экраном. У обычных локаций без флага сетка по-прежнему под
  террейном.
- `snap_to_grid` округляет точку постановки и перетаскивания по шагу
  `gridStep` активного поля (`GameSceneGridSnapService`). Клиентская проверка
  `GameScenePlacementValidator` подсвечивает кольцо красным, если точка
  недопустима (границы, препятствия, другие фигуры, зона для игрока);
  сервер остаётся авторитетом.
- В `preparing`/`active` ведущий добавляет и убирает участников; игрок
  ставит своего персонажа. Сервер проверяет границы, препятствия, другие
  фигуры и зону.
- Перед `draft → preparing` показывается диалог выбора участников и
  предупреждения, если нет зоны или есть неразмещённые НПС; переход не
  блокируется.
- `finished` — перезапуск в `preparing`: позиции фигур не откатываются,
  отдельного снимка стартовой расстановки нет. При переходе в `finished`
  связанный бой закрывается (`IGameBattles::endByScene`).

### 14.7 Единая панель участников

**Статус:** ~В РАБОТЕ~, 2026-11-29 — редактор сцены и панель участников.

- Участник сцены — фигура `game_piece` без позиции; отдельного состава с
  чекбоксами нет. Позже те же участники становятся участниками боя.
- Выбор — как в инициативе: слайдер НПС с папками, поиском и тегами плюс
  автокомплит персонажей. Общий компонент — `GameSceneParticipantPicker`.
- `GameSceneRoster` разрешает менять состав в `draft`, `preparing` и
  `active`; позиции оставшихся фигур сохраняются.
- В редакторе участники добавляются и предрасставляются; на странице сцены
  в `draft` состав только читается.
- Отказы сервера переводятся в русские подсказки
  (`GameSceneErrorMessages`): границы карты, препятствие, занятая точка,
  отсутствие зоны, выход из зоны.
- Бой, запущенный из оболочки, привязывается к текущей сцене
  (`sceneId` в `game.startBattle`): сервер сам переводит сцену в `active` и
  создаёт фигуры участников. Дальше смена состава боя
  (`game.setBattleRoster`) атомарно меняет и фигуры сцены, сохраняя позиции
  оставшихся.
- Единый блок участников в оболочке (`GameSceneParticipantsPanel` из рейла)
  добавляет и снимает участника одним действием: при открытом бое — через
  состав боя, иначе — через состав сцены. Добавленный приходит
  неразмещённым; ведущий ставит его на поле кнопкой «Поставить».
- Открыто: мебель — это `obstacle` с `blocksMovement` по умолчанию `true`,
  поэтому токен не может встать на стол. Требуется отдельная проходимость
  «под/над предметом» на основе высоты и настилов; менять правило вслепую
  нельзя (`GameScenePlacement::blocksMovement`, `ObstacleElementProps`).

### 14.5 Realtime

- Подписка через `getGameRealtimePort().subscribe`.
- `event.source === 'scene'` → разобрать `changed` и загрузить только нужное.
- Курсор/очередь — как в `GameChatTab`; `onMissed` → полный re-fetch.
- Своя команда применяется сразу, SSE-эхо идемпотентно.
- Поток один на игру: `GameRealtimeApi` раздаёт кадр каждому подписчику
  ровно один раз. Бой и карта в оболочке слушают его одновременно, не
  вытесняя друг друга.

### 14.8 Полноэкранная игровая оболочка

**Статус:** ~В РАБОТЕ~, 2026-12-01 — роудмап шагов 1–5 и 8 закрыт кодом, идёт ручная проверка.

**Роудмап оболочки:**

1. ~СДЕЛАНО~ — каркас: отдельный маршрут, рейл, панели с ресайзом,
   один SSE-поток на игру.
2. ~СДЕЛАНО~ — панели без шапок, плашка сцены, остановка сессии под
   «Выйти», режим «Выделение / Движение» в рейле, «Карта» → «Сцена».
3. ~СДЕЛАНО~ — «Управление сценами»: поиск, фильтр по фазе, предпросмотр,
   сетка и привязка, допустимые переходы фаз, запуск с предупреждением.
4. ~СДЕЛАНО~ — запуск через диалог состава, акцентная кнопка «Начать игру»,
   предзаполненный бросок инициативы, диалог старта на обеих страницах.
5. ~СДЕЛАНО~ — единый блок участников, привязка боя к сцене при старте,
   синхронизация состава, ручная постановка добавленного на поле.
6. ~В РАБОТЕ~ — ручная проверка шагов 1–5 и точечные правки интерфейса по
   замечаниям; полный прогон — после проверки.
7. ~ОТЛОЖЕН~ — создание сцены из локации в управлении, папки и теги
   локаций: вне текущего роудмапа.
8. ~СДЕЛАНО~ — папки сцен по образцу НПС: дерево, drag&drop, диалог папки,
   перенос сцены, поиск и фильтр по фазе внутри выбранной папки.
9. ~СДЕЛАНО~ — порядок панелей задаётся перестановкой иконок в рейле; сцена
   стоит в середине и растягивается; этажи и крыша переехали на карту в один
   блок с масштабом; полоса прокрутки справа от карты убрана.
10. ~СДЕЛАНО~ — этажи слева поверх карты, полупрозрачные кнопки с проявлением
    под курсором, «На весь экран» вместо «Вписать» у карты и отдельная команда
    оверлея целиком; крыша следует за ходящим и скрывается, когда ход уходит
    с неё.

- Отдельный корневой маршрут `/games/:id/play` вне `AppShell`: без топбара,
  бокового меню и мессенджера. Вход — кнопка «Играть» в топбаре карточки
  игры, видна участнику при `sessionRunning`; выход возвращает в карточку.
- Слева узкий рейл команд: выход, режим оверлея на весь экран, остановка
  сессии, игровые действия (проверка, атака, заклинание, действие), команды
  сцены (режим действий, «Управление сценами», «Участники», «К текущей
  сцене») и переключатели панелей. «Сцены», участники и остановка сессии —
  только ведущему.
- Панели «Инициатива / Сцена / Чат» идут в этом порядке по умолчанию и не
  имеют шапок. Иконки панелей в рейле перетаскиваются и задают порядок панелей
  слева направо; порядок хранится в `localStorage` вместе с ширинами.
  Скрываются панели только переключателем в рейле и остаются смонтированными.
  Сцена — главный кусок: она стоит в середине и растягивается на остаток
  ширины, остальные панели держат пиксельную ширину. Если сцена скрыта,
  растягивается последняя видимая.
- В оболочке у сцены нет правой колонки с панелями «Действия / Сцена /
  Участники»: режим «Выделение / Движение» переключается иконкой рейла
  (меню по наведению), название и фаза сцены — плавающая плашка поверх
  поля. В плашке сначала статус, затем название локации; во время игры
  вместо них — «Ходит» и имя ходящего. Этажи переключаются кнопками слева
  поверх карты, управление картой (крыша, масштаб, «На весь экран») — справа
  на той же высоте; крыша в рейл не вынесена. Кнопки над полем и плашка
  полупрозрачны; у кнопок под курсором прозрачность снимается без подсветки
  фона, чтобы не было мерцания. Кнопка «?» с легендой поверхностей в
  оболочке скрыта, в редакторе остаётся. «На весь экран» на карте
  разворачивает сам просмотр, команда рейла — оверлей целиком. Редактор и
  страница сцены сохраняют прежний вид.
- Полноэкранная оболочка не прокручивается: у корня документа снимается
  вертикальная полоса прокрутки, иначе она видна справа от карты.
- По умолчанию открыты чат и сцена, инициатива скрыта; при скрытой сцене
  чат занимает её место. Сцена показывает текущую сцену игры.
- Смена хода показывает фигуру ходящего: её этаж, центрирование без смены
  масштаба и крышу — только если фигура стоит на ней; при переходе к тому,
  кто ниже, крыша снова скрывается.
- «Управление сценами» у ведущего: поиск, фильтр по фазе, предпросмотр без
  смены текущей, сетка и привязка, смена фазы по допустимым переходам,
  запуск. Запуск новой сцены при идущей текущей спрашивает подтверждение.
- Папки сцен повторяют папки НПС: `game_scene_folder` и `folder_code` у
  сцены, маршруты `game.getSceneFolders`, `game.saveSceneFolders`,
  `game.moveSceneToFolder`. В управлении — общий проводник с деревом,
  drag&drop, диалогом создания/правки и переносом; удаление папки возвращает
  её сцены в корень. Поиск и фаза фильтруют сцены внутри выбранной папки.
- Запуск сцены: диалог состава с предупреждениями, затем расстановка и
  назначение текущей. Если бой уже идёт, состав задан инициативой, а диалог
  ограничивается расстановкой.
- На расстановке у ведущего — акцентная кнопка «Начать игру». Без боя она
  открывает бросок инициативы с предзаполненным составом сцены и переводит
  сцену в игру после сохранения; при идущем бое открывает то же окно проверки
  только для участников сцены, которых ещё нет в шкале. Прежние участники
  сохраняют места и не бросают повторно, новые бросают выбранным способом и
  встают в конец; сервер синхронизирует фигуры сцены. Кнопка «Добавить» в
  шкале использует это же окно. Бой из оболочки стартует с `sceneId`: сервер
  привязывает сцену сам.
- Команда рейла «Участники» у ведущего открывает единый блок: добавление,
  снятие и постановка на поле. При открытом бое состав идёт через бой и
  сразу появляется на сцене неразмещённым.
- Предпросмотр показывает чужую сцену временно: плашка «просмотр» и команда
  «К текущей сцене». Текущую сцену предпросмотр не меняет.
- Ход перешёл к участнику — камера сцены показывает его: переключается на
  этаж фигуры, открывает крышу, если фигура стоит на настиле, а если фигура
  вне кадра — центрируется по ней. Масштаб при этом не меняется.
- `GameSceneWorkspace` и `GameChatPanel`/`GameCombatPanel` встраиваются без
  собственных `Teleport` в топбар и без логики в SFC.

## 15. Тесты

### PHP

- `GameSceneCopyTest` — id, файлы, `sourceLocationId/sourceVersion`, `draft`.
- `GameSceneGeometryTest` — сохранение геометрии, `geometryVersion`, конфликт.
- `GameElementKindPolicyTest` — базовые kind’ы и `deploy_zone` через Game-политику.
- `GameScenePhaseTest` — переходы, права, `stateVersion`.
- `GameSceneRosterTest` — выбор состава, `is_placed`, несколько персонажей.
- `GameScenePieceTest` — CAS, права, объект `control_mode`.
- `GameSceneDeployTest` — полное попадание в зону, `allow_blocked_placement`.
- `GameSceneBattleLinkTest` — атомарное добавление/удаление, источник истины.
- `GameDeliverySceneTest` — дескриптор, фильтрация скрытых.
- `GameSceneMysqlTest` / `GameSceneHttpMysqlTest` — reload, права, конфликты.
- `GameSceneFolderMysqlTest` — дерево, перенос, сброс при удалении папки, права.
- `GameSceneFolderTreeValidatorTest` / `GameSceneFolderNormalizerTest` — валидация дерева.

### Frontend

- `sceneEditorDocument.test.ts` — Location/Game адаптеры.
- `gameSceneMapper.test.ts` — фигура → `SceneActor`.
- `gameScenesStore.test.ts` — fetch/copy/move/applyChanged.
- `gameSceneApi.test.ts` — payload/ошибки.
- `scenePieceDrag.test.ts` — hit-test/границы.
- Точечно: `npx vitest run <файл>`.

## 16. Порядок работ

1. Рефакторинг Scene-редактора: `useSceneEditor`, `SceneEditorSurface`,
   `SceneEditorDocument`; локации работают как раньше.
2. `SceneElementKindPolicy`, `SceneDocumentStore`; `SceneDocumentWriter`.
3. Game-схема: `game_scene*`, `game_piece`; `AlignGameSceneColumnsStep`;
   `game_battle.scene_id`.
4. `GameSceneCopy`, `GameSceneWriter`, `GameSceneViewAssembler`.
5. `deploy_zone` в Game-политике; редактор зон.
6. `game_piece`: ростер, фазы, права, CAS.
7. Коллизии и проверка зон.
8. Связь с боем: `scene_id`, атомарный сервис, запрет `draft`. — ~СДЕЛАНО~
9. SSE-дескрипторы и точечная загрузка. — ~СДЕЛАНО~
10. Frontend: API/mock/store, editor, battlemap, drag, realtime.
11. Тесты, `composer stan`, `composer test:unit`, `npx vitest run`,
    `docs-check`, `maps-check`.
12. Документация: `battleground-system.md` → `~В РАБОТЕ~`, снять `GameScene`
    из `DEFERRED`, `composer maps`.

## 17. Критерии приёмки

- Копия локации создаёт `GameScene` в `draft` с независимой геометрией.
- Геометрия и зоны редактируются в игре; reload сохраняет.
- `deploy_zone` не влияет на nav/vis; виден в `draft` и `preparing`.
- Ведущий выбирает состав; игроки ставят своих в зоны; ведущий может любого.
- Неразмещённые не блокируют старт.
- В `active` игрок двигает своего, ведущий — любого; объект — по `control`.
- Скрытая фигура не приходит чужому игроку ни в снимке, ни в SSE.
- Stale версия → конфликт, не молчаливый перенос.
- Бой привязывается только к `preparing/active`; `draft` отклоняется.
- Добавление участника в связанном бою атомарно обновляет и бой, и сцену.
- SSE присылает дескриптор, клиент грузит только изменённое.
- occupancy/navmesh/LOS не строятся.
- `composer stan`, затронутые PHP-тесты, `npx vitest run`, `docs-check`,
  `maps-check` зелёные; полный `bash tools/test-full.sh` — только после ручной
  проверки и отдельной просьбы.

## 18. Позже

- Составные части телеги: настил/перила/обзор, `SceneObjectExpander`,
  коллизии по частям.
- Авторский редактор шаблонов объектов.
- Груз/HP/пассажиры, навес, открывание.
- Split scenes: `game_scene_participant`/`scene_id` у участника.
- `assisted`: маршрут/ОД — первый срез в
  [`game-battleground-plan-02-assisted-movement.md`](game-battleground-plan-02-assisted-movement.md);
  LOS/туман, spatial context боя и переходы между уровнями — следующие срезы.
- Инкрементальные SSE-дельты вместо дескриптора.
- Шаринг локаций и шаблонов объектов.

## 19. Открытые вопросы

- Точные имена маршрутов/таблиц до реализации.
- Прятать ли `deploy_zone` в `active` полностью или оставлять бледным.
- Нужен ли `scene.copy` как отдельное право при шаринге локаций.
- Формат `object_props` override для телеги.
- Когда именно `sceneActivate` вызывается при старте боя: отдельным действием
  или внутри `startBattle`.
