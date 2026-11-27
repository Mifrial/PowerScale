# План: `freeform`-срез battleground

**Статус:** ~ПЛАН~, 2026-11-27 — решения Фазы 0 закрыты; код не начат.
**Реализация:** ~НИГДЕ~ — только план.
**Опираться на:** ~PHP~ (`Core/SmartTable`, `GameRepository`, `GameNpcRepository` с CAS, `GamePermissionKeys`, `GameBattleAccess`, `GameCommandTable`/`GameCommandRepository`, `GameDelivery`/`GameDeliverySync`, `SceneDetailService`/`SceneViewAssembler`), ~МОК~ (`MockGameState`, `mockSceneApi`, `MockGameRealtimePortImplementation`), ~НЕ ОСНОВА~ (текущий preview-режим Scene как runtime-контракт; 8-байтовая occupancy-клетка до проверки).

Канон: [`battleground-system.md`](battleground-system.md), [`battlegroundLockedDecisions.md`](../specs/battlegroundLockedDecisions.md), [`scene-system.md`](scene-system.md) §«Контракт копирования в Game». Решения Фазы 0 — в первых двух документах.

## 1. Цель и границы

Первый вертикальный срез `freeform`:

1. Ведущий копирует `SceneLocation` в игру и получает независимый `GameScene`.
2. Игра помнит сцену и токены, переживает reload.
3. Игроки и ведущий видят battlemap и двигают доступные токены.
4. Права, версия и фильтрация скрытого — на сервере.
5. Изменения приходят другим клиентам по SSE.

`GameScene` — **сущность внутри `Roleplay/Game`**, не отдельный модуль. Права,
версия, SSE и ход общие с игрой. `Roleplay/Scene` — authoring-слой и read-only
источник копирования; зависимость только `Game → Scene`.

**Не входит в срез:**

- occupancy-блоб, navmesh, LOS, туман, `mapVis`;
- маршрут и ОД, проверка препятствий и footprint;
- `assisted`-политика и переход `freeform → assisted`;
- cover, факелы, стекло, `InstanceLayer` леса;
- редактирование геометрии `GameScene` после копирования;
- шаринг локаций и публичная видимость.

## 2. Инварианты

- `GameScene` — независимый snapshot; правка `SceneLocation` после копирования
  игру не меняет.
- Перемещение в `freeform` мгновенное: один drag — одна команда на drop.
- Позиция токена — `{boardId, x, y, supportId?, altitude}`; в `freeform`
  `supportId` и `altitude` не проверяются, но поля есть сразу.
- Структурные мутации несут версию сцены; перемещение токена — версию токена.
- Скрытые токены не уходят игроку; фильтрация на сервере, не в клиенте.
- Копирование и `seedTokens` не строят occupancy/navmesh.
- `Scene` не импортирует `Game`.

## 3. Модель данных PHP

Новые таблицы — в `www/mifrial/modules/Roleplay/Game/Table/`. Ссылки на
`Scene`-таблицы **не** объявляются: `source_*` — обычные `IntField`, чтобы не
тянуть DDL `scene_*` в схему Game. Внутри Game ссылки — `ReferenceField`.

### 3.1 `game_scene`

`GameSceneTable`:

| Поле | Тип | Заметки |
|---|---|---|
| `id` | `IdField` | |
| `game_id` | `ReferenceField` → `GameTable` | обязательное |
| `source_location_id` | `IntField` | id `SceneLocation`, без FK |
| `source_version` | `IntField` | версия локации на момент копии |
| `name` | `StringField(255)` | |
| `description` | `TextField` | |
| `resolution` | `IntField` | default `64`, `1…1024` |
| `schema_version` | `IntField` | default `1`, `1…1000` |
| `lighting` | `StringField(16)` | `day\|dusk\|night`, default `day` |
| `weather` | `StringField(16)` | `none\|rain`, default `none` |
| `battleground_policy` | `StringField(16)` | default `freeform`; в срезе только он |
| `is_current` | `BoolField` | default `false`; ровно одна на игру |
| `is_enabled` | `BoolField` | default `true` |
| `version` | `IntField` | default `1`; версия сцены |
| `created_at`/`updated_at` | `DateTimeField` | `DateTimeNow::instance()` |

### 3.2 `game_scene_board`

`GameSceneBoardTable`:

| Поле | Тип | Заметки |
|---|---|---|
| `id` | `IdField` | |
| `scene_id` | `ReferenceField` → `GameSceneTable` | |
| `source_board_id` | `IntField` | id `SceneBoard` |
| `name` | `StringField(255)` | |
| `sort_order` | `IntField` | default `0` |
| `base_file_id` | `IntField` | nullable |
| `base_file_width`/`base_file_height` | `IntField` | default `0` |
| `bound_width`/`bound_height` | `IntField` | default `0` |
| `occupancy_cell` | `IntField` | при копировании `resolution / 4` |
| `z_quantum` | `IntField` | при копировании равен `occupancy_cell` |
| `grid_step` | `IntField` | default `0` |
| `created_at` | `DateTimeField` | |

### 3.3 `game_scene_element`

`GameSceneElementTable`:

| Поле | Тип | Заметки |
|---|---|---|
| `id` | `IdField` | |
| `board_id` | `ReferenceField` → `GameSceneBoardTable` | |
| `source_element_id` | `IntField` | id `SceneElement` |
| `kind` | `StringField(32)` | `support\|obstacle\|opening\|terrain\|decor\|marker` |
| `shape` | `JsonField` | обязательное |
| `props` | `JsonField` | default `[]` |
| `sort_order` | `IntField` | default `0` |
| `target_board_id` | `IntField` | nullable, id уже нового поля |
| `asset_file_id` | `IntField` | nullable |
| `created_at` | `DateTimeField` | |

### 3.4 `game_scene_enclosure`

`GameSceneEnclosureTable`:

| Поле | Тип | Заметки |
|---|---|---|
| `id` | `IdField` | |
| `scene_id` | `ReferenceField` → `GameSceneTable` | |
| `parent_board_id` | `IntField` | id нового поля |
| `child_board_id` | `IntField` | id нового поля |
| `footprint` | `JsonField` | обязательное |
| `elevation` | `IntField` | default `0` |
| `label` | `StringField(255)` | default `''` |
| `sort_order` | `IntField` | default `0` |
| `created_at` | `DateTimeField` | |

### 3.5 `game_token`

`GameTokenTable`:

| Поле | Тип | Заметки |
|---|---|---|
| `id` | `IdField` | |
| `scene_id` | `ReferenceField` → `GameSceneTable` | |
| `board_id` | `IntField` | id нового поля |
| `actor_kind` | `StringField(16)` | `character\|npc\|decor` |
| `actor_id` | `IntField` | nullable; id `game_character`/`game_npc` |
| `label` | `StringField(255)` | default `''` |
| `x`/`y` | `IntField` | единицы сцены, `0…bound` |
| `facing` | `IntField` | `0…359`, default `0` |
| `radius` | `IntField` | default `32`, `1…` |
| `height` | `IntField` | nullable |
| `tint` | `IntField` | nullable |
| `support_id` | `IntField` | nullable; в `freeform` не проверяется |
| `altitude` | `IntField` | default `0` |
| `is_hidden` | `BoolField` | default `false` |
| `version` | `IntField` | default `1`; версия токена для CAS |
| `created_at`/`updated_at` | `DateTimeField` | |

## 4. Схема и setup

- `Schema/GameSceneSchema.php` — `getTableClasses()` возвращает пять таблиц в
  порядке зависимостей: `game_scene`, `game_scene_board`,
  `game_scene_element`, `game_scene_enclosure`, `game_token`.
- `Setup/AlignGameSceneColumnsStep.php` — по образцу
  `AlignGameBattleColumnsStep`: `open(...)->schema()->forceUpdateTable()`,
  ошибки DDL → `KernelException('SETUP_FAILED', ...)`.
- `Setup/GameModuleSetup.php` — добавить `GameSceneSchema::getTableClasses()` в
  `getTableClasses()` и `new AlignGameSceneColumnsStep(...)` в `getDataSteps()`.
- Отдельного SQL-файла нет: DDL через SmartTable, как у остальных таблиц Game.

## 5. Порты и чтение Scene

Копирование читает `SceneDetail` через новый порт Scene-модуля.

### 5.1 Scene-модуль

- `Interface/Service/ISceneSnapshots.php`:
  - `loadForCopy(RequestActor $actor, int $locationId): SceneDetail;`
- `Service/SceneSnapshots.php` — обёртка над `SceneDetailService::load`; так
  доступ к локации проверяется её же правилами (`scene.view`, владелец,
  `scene.view_all`).
- `ScenePortFactory` — метод `createSnapshots(IServiceLocator)`.
- `Scene/module.config.php` — зарегистрировать `ISceneSnapshots` в `'ports'`.

Ограничение среза: копировать может тот, кому локация видна по правилам Scene
(владелец или администратор). Шаринг локаций — вне среза.

### 5.2 Переиспользование JSON

`SceneViewAssembler` уже отдаёт нужные формы. Чтобы не дублировать резолв
файлов:

- вынести приватный `fileRecords(SceneDetail)` в публичный
  `filesForRecords(array $boards, array $elements): array`;
- `GameSceneViewAssembler` собирает `SceneBoardRecord`,
  `SceneElementRecord`, `SceneEnclosureRecord` из строк Game и вызывает
  публичные `assembleBoard()/assembleElement()/assembleEnclosure()`.

Так JSON полей, элементов и вложений совпадает с authoring-слоем, а фронт
переиспользует те же DTO.

## 6. Копирование

`Service/GameSceneCopy.php`:

1. `GameBattleAccess::visible()` + `assertOpen()` + `assertWriter()`.
2. `ISceneSnapshots::loadForCopy($actor, $locationId)`.
3. В одной транзакции `ISmartTableGateway::transaction()`:
   - вставить `game_scene` с `source_location_id`/`source_version`,
     `is_current = true`, `version = 1`;
   - снять `is_current` у прежней сцены игры;
   - вставить поля, запомнив `oldId → newId`;
   - вставить элементы, заменив `targetBoardId` по карте;
   - вставить enclosure, заменив `parentBoardId`/`childBoardId`;
   - ссылки на файлы (`baseFileId`, `assetFileId`) сохранить как есть.
4. Не строить occupancy/navmesh и не вызывать Scene-сервисы поверх снимка.

Идемпотентность — через `GameCommandTable` (`source = 'scene'`,
`idempotency_key`): повтор возвращает сохранённый `result`, второй сцены не
создаёт.

## 7. Токены, права, версии

### 7.1 `seedTokens`

`Service/GameSceneSeed.php` — отдельное действие ведущего после копирования:

- берёт `game_character` со статусом `active` и все `game_npc` игры;
- ищет маркеры `player_start`/`npc_spawn` в `props.role` элементов сцены;
- создаёт `game_token` с `actor_kind`/`actor_id` на первом свободном маркере
  своего типа; без маркера — на первом поле у нижнего края с детерминированным
  шагом, чтобы токены не совпали;
- идемпотентен: актор, у которого уже есть токен в сцене, пропускается;
- возвращает `placed` и `unplaced` (кого не удалось поставить), без молчаливой
  телепортации поверх препятствий.

`addToken` остаётся ручным путём для декора и точечной расстановки.

### 7.2 Права

`Service/GameSceneAccess.php`:

- `visible()`/`assertWriter()` делегируют `GameBattleAccess`;
- `assertCanMove(GameRecord $game, GameTokenRecord $token, int $actorUserId, bool $editAll)`:
  - ведущий (owner, `gm`, `edit_all`) — любой токен;
  - игрок — только `actor_kind = 'character'`, где `game_character.status =
    'active'` и `character_owner_id = $actorUserId`;
  - иначе `ActionException('AUTH_DENIED', ...)`.
- `get` фильтрует `is_hidden` для не-ведущего; `canMove` считается на сервере
  для каждого токена.

### 7.3 Версии

- `game_scene.version` растёт на `copy`, `setCurrent`, `addToken`,
  `removeToken`.
- `game_token.version` растёт на `moveToken`, `setTokenVisibility`;
  `expectedTokenVersion` проверяется через
  `IConditionalOpenedRecords::updateConditional(new ConditionalCas('version',
  $expected))`.
- Stale — типизированное исключение (`GameSceneConflictException`) с
  `currentVersion` и актуальным токеном; HTTP отдаёт конфликт, клиент
  перечитывает и повторяет с явным UI.
- `moveToken` не меняет `game_scene.version`.

## 8. HTTP, маршруты, DTO

### 8.1 Порт

`Interface/Service/IGameScenes.php`:

- `get(RequestActor $actor, int $gameId, ?int $sceneId): array`
- `copy(RequestActor $actor, int $gameId, int $locationId, string $idempotencyKey): array`
- `seedTokens(RequestActor $actor, int $gameId, int $sceneId): array`
- `addToken(RequestActor $actor, AddGameTokenData $data): array`
- `moveToken(RequestActor $actor, MoveGameTokenData $data): array`
- `setTokenVisibility(RequestActor $actor, SetGameTokenVisibilityData $data): array`
- `removeToken(RequestActor $actor, RemoveGameTokenData $data): array`
- `setCurrent(RequestActor $actor, int $gameId, int $sceneId, int $expectedVersion): array`

`GameScenePortFactory` собирает порт и `GameSceneHttp` по образцу
`GameBattlePortFactory`; зависимости — gateway, `IGames`, `GameBattleAccess`,
`ISceneSnapshots`, `SceneViewAssembler` (`IFiles`), репозитории,
`GameCommandRepository`, `GameDeliverySignal`.

### 8.2 Действия и маршруты

Тонкие `Action/*` + `Dto/Action/*Input` по образцу `StartGameBattleAction` /
`StartGameBattleInput`. Маршруты в `Game/module.config.php`, `csrf: true`:

| Маршрут | Смысл |
|---|---|
| `game.sceneGet` | текущая или указанная сцена |
| `game.sceneCopy` | копия локации в игру |
| `game.sceneSeedTokens` | расстановка PC/NPC по маркерам |
| `game.sceneAddToken` | добавить токен (ведущий) |
| `game.sceneMoveToken` | переместить токен |
| `game.sceneSetTokenVisibility` | скрыть/показать (ведущий) |
| `game.sceneRemoveToken` | убрать токен (ведущий) |
| `game.sceneSetCurrent` | сделать сцену текущей |

### 8.3 Форма ответа

`GameSceneViewAssembler` отдаёт camelCase:

```json
{
  "id": 7,
  "gameId": 12,
  "sourceLocationId": 3,
  "sourceVersion": 5,
  "name": "Таверна",
  "description": "",
  "resolution": 64,
  "schemaVersion": 1,
  "lighting": "day",
  "weather": "none",
  "policy": "freeform",
  "isCurrent": true,
  "version": 1,
  "canEdit": true,
  "boards": [],
  "elements": [],
  "enclosures": [],
  "tokens": []
}
```

Токен: `id`, `boardId`, `actorKind`, `actorId`, `label`, `x`, `y`, `facing`,
`radius`, `height`, `tint`, `isHidden`, `version`, `canMove`.

Ответы мутаций:

- `copy` → полный снимок;
- `moveToken`/`addToken`/`setTokenVisibility` → `{token, sceneVersion}`;
- `removeToken` → `{sceneId, sceneVersion, removedTokenId}`;
- `setCurrent` → `{sceneId, sceneVersion}`.

## 9. SSE

Используется готовый канал `/api/game/sync`, отдельного entrypoint не нужно.

- `GameSceneMutator` после commit пишет `GameCommandTable` (`source = 'scene'`,
  `result` содержит `sceneId`, `sceneVersion`, `tokenId?`) и вызывает
  `GameDeliverySignal::recorded($gameId, 'scene', $commandId, $keys)`.
- `GameDeliveryKeys::fromScene(array $result)`:
  `[['type' => 'scene', 'id' => $sceneId, 'sceneVersion' => $sceneVersion]]`.
- `GameDelivery::deliveryOf()` — ветка `'scene'`; `battleIdOf()` источник
  `'scene'` игнорирует.
- Кадр получает `source: 'scene'` и `keys`; отдельные поля `sceneId` не
  обязательны — клиент читает `event.keys`.
- Токены в `keys` **не** передаются: игрок перечитывает снимок, а сервер уже
  отфильтровал скрытые. Инкрементальные token-дельты — позже.
- `GameDelivery::visibleKeys()` для `scene` не пропускает скрытые токены,
  потому что их там нет.

## 10. Frontend

### 10.1 DTO, API, mock

`src/modules/Roleplay/Game/Dto/`:

- `GameScene`, `GameSceneBoard`, `GameSceneElement`, `GameSceneEnclosure`,
  `GameToken`, `GameSceneDetail`;
- входы: `CopyGameSceneData`, `AddGameTokenData`, `MoveGameTokenData`,
  `SetGameTokenVisibilityData`, `RemoveGameTokenData`.

`Interface/IGameSceneApi.ts` + `Service/GameSceneApi.ts` (по образцу
`SceneApi`: `engine.runAction`, `requireData`) + `Mock/mockGameSceneApi.ts`.
Регистрация — `Game/init.ts` (`registerGameSceneApi`/`getGameSceneApi`) и
`main.ts` в обеих ветках (mock и real).

### 10.2 Стор

`Store/gameScenes.ts` (отдельно от `games.ts`):

- `currentScene`, `loading`, `error`;
- `fetchCurrent(gameId)`, `fetchScene(gameId, sceneId)`;
- `copy`, `seedTokens`, `addToken`, `moveToken`, `setVisibility`, `removeToken`,
  `setCurrent`;
- `applyTokenPatch(token)` — точечно обновляет токен после команды;
- `clear()`.

### 10.3 Экран

- `routes.ts`: `games/:id/battlemap`, name `GameBattlemap`, title «Карта боя»,
  crumb `gameCrumb(to, 'Карта боя')`.
- `Page/GameBattlemapPage.vue`:
  - `store.fetchGame(id)` для прав и состава, затем `sceneStore.fetchCurrent`;
  - пусто → ведущему диалог «Скопировать локацию» (`getSceneApi().findPage`);
  - `SceneRenderModel` из сцены, `mode: 'play'`, `selection: []`;
  - `SceneCanvas` с `actors`, `interactive`, `preview=false`,
    `scene-style` из `lighting`/`weather`;
  - панель токенов/досок, кнопка «Расставить токены» для ведущего;
  - ссылка/кнопка на battlemap из `GameDetailPage.vue`.
- Маппер `Service/GameSceneActorMapper.ts`: `GameToken → SceneActor`, тинт по
  `actorKind`, `label`, `hidden` только у ведущего (сервер уже отфильтровал).

### 10.4 Перетаскивание

`SceneCanvas` сейчас не умеет тащить акторов. Минимальное расширение Scene:

- новый prop `draggableActorIds?: number[]` (default `[]`);
- новые emits `actorDragStart(id)`, `actorDrag(id, boardId, point)`,
  `actorDragEnd(id, boardId, point)`;
- при `model.mode === 'play'` выбор элементов не запускается: работают pan,
  zoom и actor drag;
- в `onPointerDown` при `tool === 'select'` сначала hit-test по
  `props.actors` (круг радиуса токена в единицах сцены, фильтр по `boardId`);
  при попадании — жест `actor`, capture, без выделения элементов;
- на `pointerup` — один `actorDragEnd`; страница отправляет **одну**
  `sceneMoveToken` на drop;
- во время drag страница подменяет позицию актора в `actors`, чтобы токен шёл
  за курсором; после ответа сервера — `applyTokenPatch`.

Если расширение `SceneCanvas` окажется инвазивным, допустимый fallback —
клик по токену + клик по точке (та же команда на drop), но контракт команды не
меняется.

### 10.5 Realtime

- На `GameBattlemapPage` подписка через `getGameRealtimePort().subscribe`.
- `event.source === 'scene'` → `sceneStore.fetchCurrent(gameId)`.
- Курсор и очередь — как в `GameChatTab`: `cursor > lastCursor`,
  `GameRealtimeEventQueue`, `onMissed` → полный re-fetch.
- Своя команда не ждёт SSE: ответ применяется сразу, событие с тем же курсором
  просто перечитает снимок.

## 11. Тесты

### PHP

- `tests/GameSceneCopyTest.php` — пересоздание id, `targetBoardId`, файлы,
  `sourceLocationId/sourceVersion`, отсутствие occupancy.
- `tests/GameSceneSeedTest.php` — маркеры, идемпотентность, `unplaced`.
- `tests/GameSceneAccessTest.php` — ведущий/игрок/чужой, скрытые токены.
- `tests/GameSceneTokenMoveTest.php` — CAS, stale, границы, `sceneVersion` не
  растёт.
- `tests/GameDeliverySceneTest.php` — кадр `source='scene'`, keys, нет скрытых
  токенов.
- `tests/GameSceneMysqlTest.php` — копия → чтение → reload, `is_current`.
- `tests/GameSceneHttpMysqlTest.php` — права на маршрутах, конфликт версии.
- Точечно: `composer test:unit -- --filter GameScene`, затем MySQL-набор.

### Frontend

- `__tests__/Service/gameSceneActorMapper.test.ts` — токен → `SceneActor`.
- `__tests__/Store/gameScenes.test.ts` — fetch/copy/move/applyTokenPatch.
- `__tests__/Service/gameSceneApi.test.ts` — payload и ошибки.
- `__tests__/Service/sceneActorDrag.test.ts` — hit-test и границы (если
  выносим helper из `SceneCanvas`).
- Точечно: `npx vitest run <файл>`, затем затронутые Scene/Game наборы.

## 12. Порядок работ

1. `GameSceneSchema`, пять таблиц, `AlignGameSceneColumnsStep`,
   `GameModuleSetup`.
2. DTO записей, репозитории, CAS-методы.
3. `ISceneSnapshots` + `SceneSnapshots` + регистрация порта; рефактор
   `SceneViewAssembler::filesForRecords`.
4. `GameSceneCopy`, `GameSceneSeed`, `GameSceneAccess`.
5. `IGameScenes`, `GameScenePortFactory`, `GameSceneHttp`, actions, routes.
6. `GameSceneViewAssembler`, `GameSceneMutator`, `GameDeliveryKeys::fromScene`,
   ветка `scene` в `GameDelivery`.
7. PHP-тесты (unit + MySQL).
8. Frontend DTO/API/mock/store, регистрация.
9. `SceneCanvas` actor-drag, `GameSceneActorMapper`, `GameBattlemapPage`,
   маршрут, ссылка из `GameDetailPage`.
10. Realtime на странице, reload.
11. Документация: `battleground-system.md` → `~В РАБОТЕ~`; снять `GameScene`
    из `DEFERRED` в `scene-system.md`; `composer docs-map` и `composer maps`.

## 13. Критерии приёмки

- Ведущий копирует локацию; появляется `GameScene` с `sourceLocationId` и
  `sourceVersion`, поля/элементы/enclosure с новыми id.
- После reload позиции токенов сохраняются.
- Ведущий двигает любой токен, игрок — только своего персонажа; чужой токен
  сервер отклоняет.
- Скрытый токен не приходит игроку ни в снимке, ни в SSE.
- Stale `expectedTokenVersion` → конфликт, не молчаливый перенос.
- Второй клиент видит перемещение по SSE без полного reload.
- `moveToken` не меняет `game_scene.version`; структурные действия меняют.
- occupancy/navmesh не строятся и не вызываются.
- `composer stan`, затронутые PHP-тесты, `npx vitest run` по затронутым файлам,
  `docs-check` и `maps-check` зелёные; полный `bash tools/test-full.sh` — только
  после ручной проверки и отдельной просьбы.

## 14. Открытые вопросы

- Точные имена маршрутов/таблиц до реализации (в плане — рабочие).
- Нужен ли `scene.copy` как отдельное право вместо `scene.view`, если ведущий
  не владелец локации.
- Авто-`seedTokens` после `copy` в UI или отдельная кнопка (в плане — отдельная,
  UI может вызывать автоматически).
- Инкрементальные token-дельты в SSE вместо перечитывания снимка.
- Поведение `is_enabled` и список сцен в UI — за пределами первого среза.
