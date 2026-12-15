# План: дистанция удара по сцене

**Статус:** ~СДЕЛАНО~, 2026-12-06 — клиент и сервер считают дистанцию по сцене;
unit-тесты и MySQL-тесты зелёные, ручная проверка окна удара — за пользователем.
2026-12-13 — добавлены контактная зона, магнит и подписи дистанции.
**Реализация:** ~VUE~, ~PHP~
**Опираться на:** ~PHP~, ~VUE~

Роудмап — [`battleground-roadmap.md`](battleground-roadmap.md), шаг B2.
Канон сцены и боя — [`battleground-system.md`](battleground-system.md).
Обязательное продолжение для разных полей —
[`game-battleground-plan-06-strike-distance-across-boards.md`](game-battleground-plan-06-strike-distance-across-boards.md).

## Что вошло

- `GameSceneStrikeDistanceService` + DTO в `Game/Dto/Strike/` и enum причин:
  край-край, 3D, округление, `SceneUnits.toIpari`.
- `GamePhpBattleContext.sceneId` реактивен; `getGame` читает `battle.sceneId`,
  `startGameBattle` передаёт `command.sceneId`.
- `ISpatialResolver.resolveStrikeDistance`; `spatialResolver` в
  `GameCombatPanelModel`, методы читают стор сцены лениво.
- `HitLaunchDialog`: read-only дистанция, чип «по сцене», «×» по
  `canWriteStrike`, ручной ввод для ведущего, `distanceOverride` в строке
  удара (single/multi/wide), проверка минимума wide, русские причины.
- Сервер: `GameStrikeSceneConditions` (`prepare`/`resolve`/`apply`),
  `GameStrikeSceneGeometry`, `GameStrikeSceneContext`; `distanceOverride`
  разбирается `GameRunActionStrikeBody`; `apply` вызывается в
  `GameRunActionStrikeDeclare`; `GameStrikeConditions::withDistance`.
- Тесты: `GameStrikeSceneDistanceTest.php` (чистая геометрия) и сценарии
  `testStrikeSceneDistance*` в `GameBattleSceneMysqlTest.php`.

## Цель первого среза

Для боя со `scene_id` дистанция удара берётся из позиций фигур:

- клиент показывает вычисленное значение и не даёт ввести другое без явного
  решения ведущего;
- сервер пересчитывает дистанцию и не доверяет клиентской;
- проверка по профилю оружия, `reach`, `falloff` и «Выпаду» остаётся прежней;
- широкая атака проверяет все цели и отказывает целиком;
- без сцены дистанция вводится вручную и проверяется по профилю;
- если сцена привязана, но метрику получить нельзя (фигура не размещена,
  разные поля до B3), сервер отказывает, а не принимает ручную дистанцию;
  исключение — явный override ведущего.

## Принятые решения

- `distance = max(0, |центры| − radius_A − radius_B)`.
- 3D: `hypot(dx, dy, dz)`, где `dz` — разница отметок поверхностей под
  фигурами.
- Округление до целых единиц сцены, затем `SceneUnits.toIpari`.
- Контактная зона: округлённая дистанция меньше ¼ ипари считается нулём. Ноль —
  нижняя граница (фигуры не пересекаются), а целые координаты и сетка не дают
  встать ровно на окружность контакта.
- Притягивание точки перетаскивания: если край в пределах ¼ ипари от контакта,
  точка уходит на ближайшую целую валидную точку с нулевой дистанцией.
- Подписи дистанции у маркера движения показывают до трёх ближайших фигур.
- Высота тела в первом срезе не учитывается: берём отметку поверхности под
  ногами.
- Любой бой со `scene_id` — и `freeform`, и `assisted`.
- При доступной сцене поле дистанции read-only с подписью «по сцене».
- Ведущий (owner/GM/`edit_all`) может снять чип «по сцене» и ввести дистанцию
  вручную. Признак — в строке удара (`distanceOverride`), сервер проверяет
  право через `GameStrikeAccess::isWriter`.
- Сервер — источник истины для любого боя со `scene_id`. Если сцена есть, а
  метрика недоступна, обычный игрок получает отказ; ручной fallback
  запрещён, чтобы он не стал «принятой логикой».
- Широкая атака: все цели или отказ целиком.
- Код и идентификаторы — английские. Сообщения игроку — русские.

## Метрика

Геометрия:

```text
A = (x_a, y_a, z_a), B = (x_b, y_b, z_b)
center = hypot(x_b - x_a, y_b - y_a, z_b - z_a)
edge = max(0, center - radius_a - radius_b)
contact = SceneUnits.fromIpari({1|-2}, resolution)
units = round(edge)
units = units < contact ? 0 : units
ipari = SceneUnits.toIpari(units, resolution)
```

Почему край-край:

- у профилей ближнего боя `distance.min = 0`, `max = 0` или `0.5` ипари;
- два средних человека с `radius = 32` при `resolution = 64` стоят центрами
  на 1 ипари; при «центр-центр» оружие с `max = 0` не достанет соседа;
- при «край-край» вплотную получается 0, и текущий контент работает.

`radius` — радиус footprint в единицах сцены. Вычитается один раз, не на
каждом сегменте пути.

## Контракты клиента

### `GameSceneStrikeDistanceService`

Новый чистый сервис, например
`draft-front_1.2ds/src/modules/Roleplay/Game/Service/GameSceneStrikeDistanceService.ts`:

```ts
resolve(input: SceneStrikeDistanceInput): SceneStrikeDistanceResolution;
```

`SceneStrikeDistanceInput`, `SceneStrikeDistance` и
`SceneStrikeDistanceResolution` — отдельные файлы в `Game/Dto/Strike/`, не в
`Service/`: правила фронта запрещают именованные типы в сервисных файлах.
`SceneStrikeDistance` хранит `units` (целые единицы сцены после округления) и
`ipari` (готовое `{base|size}`, не `number`: `SceneUnits.toIpari` возвращает
пару).

`SceneStrikeDistanceReason` — `Enum/SceneStrikeDistanceReason.ts`:
`'no_scene' | 'scene_mismatch' | 'piece_not_found' | 'piece_not_placed' | 'different_boards' | 'no_surface'`.
B3 расширяет union `'no_root'`, `'no_portal_path'` и `'wall_blocked'`.
UI по нему различает «ручной режим» и «отказ».

Правила:

- обе фигуры находятся по `actorKind:actorId`, а не по имени/подписи;
- обе фигуры найдены, `isPlaced`, `boardId !== null`;
- `boardId` разные → `distance: null`, `reason: 'different_boards'` до B3;
- элементы только этого поля: `elements.filter(e => e.boardId === boardId)`;
- `elevationAt` из `GameSceneSurfaceService` — по точке фигуры, её
  `surfaceLevel` и разрешению; z — отметка поверхности, не `height` тела;
- если отметка не найдена → `distance: null`, `reason: 'no_surface'`;
- сервис не считает профильные `min`/`max`, falloff и «Выпад» — это уже есть
  в `HitLaunchDialog.vue` и `WeaponAttackRangeService.ts`.

Важно: `SceneUnits.toIpari()` в `Roleplay/Scene/Service/SceneUnits.ts`
возвращает `{ base, size }`, а не число. В UI `HitLaunchDialog` дистанция
хранится как `number` в ипари, поэтому на границе нужен
`exactDistance(ipari)` (уже есть в диалоге), а не прямое присваивание.

### `ISpatialResolver`

Расширить узким методом, не добавляя LOS/cover/flank:

```ts
export interface ISpatialResolver {
  validateAttackTargets?: (
    initiator: CombatEntityKey,
    targets: CombatEntityKey[],
  ) => { valid: boolean; message?: string };
  /** Становится необязательным: резолвер дистанции не умеет движение. */
  resolveMovement?: (request: NonNullable<ActionOperationRequest['movement']>) => {
    horizontal?: { traversedDistance: DimensionalNumberValue };
    vertical?: { traversedDistance: DimensionalNumberValue };
    status: 'completed' | 'collision';
  };
  resolveStrikeDistance?: (
    initiator: CombatEntityKey,
    target: CombatEntityKey,
  ) => SceneStrikeDistanceResolution | null;
}
```

`resolveMovement` сейчас вызывается через `this.spatialResolver?.resolveMovement`
в `ActionOperationResolutionService`, поэтому его можно сделать
необязательным без правок потребителей. Иначе резолвер боя должен был бы
реализовать фиктивное движение, чтобы удовлетворить тип.

### `GameCombatPanelModel`

- добавить `spatialResolver?: ISpatialResolver | null` (необязательное: тестовые
  фикстуры модели не обязаны его заполнять);
- `useGameCombatPanel` передаёт объект, методы которого **лениво** читают
  `useGameScenesStore`: `Object.values(store.pieces)`,
  `store.geometry?.elements ?? []`, `store.geometry?.resolution ?? 64`.
  Снимок store в замыкании делать нельзя — иначе дистанция застынет на
  моменте открытия панели.
- проверка `gamePhpBattleContext.sceneId === store.sceneId`:
  - бой без сцены (`sceneId === null`) → resolver `null`, ручной ввод;
  - сцена привязана, но store пуст или загружена другая сцена →
    `distance: null`, `reason: 'scene_mismatch'`; ручного ввода нет.
- `gamePhpBattleContext.sceneId` должен быть реактивным (`ref` + getter/setter,
  как `battleVersion`), иначе computed дистанции не пересчитается после
  `game.get`/смены боя.

### `GamePhpBattleContext`

- добавить `sceneId` на `ref`, публичный getter/setter, сброс в `clear()`;
- `rememberPhpBattle()` читает `battle.sceneId` (поле уже есть в ответе
  `GameViewAssembler::battleOf`) и передаёт его в `rememberBattle`;
- `rememberBattle(..., sceneId?)` не затирает `sceneId`, если аргумент не
  передан: этот метод вызывается из десятков ответов без сцены.
  `startGameBattle` передаёт `command.sceneId ?? null`, чтобы новый бой не
  унаследовал сцену предыдущего.

### Право на ручной ввод

Клиент показывает «×» по `model.canWriteStrike`, а не по `canEdit`:
`GameAccessService::canWriteStrike` уже повторяет серверный
`GameStrikeAccess::isWriter` (owner, роль `gm`, `game.edit_all`).
`canEdit` включает ещё и per-game `game.edit`, которого сервер для override
не признаёт.

### Признак override в строке удара

`distanceOverride` — **не** часть канонических условий. Это признак запроса,
поэтому он живёт в строке удара, рядом с `conditions`:

```ts
// строка strike в запросе
distanceOverride?: boolean;
```

Так флаг проходит через `GameRunActionStrikeBody::row()` для одиночного,
multi- и широкого удара одним путём, не попадает в сохранённые
`conditions` и не требует расширять `GameStrikeConditions::normalize()`.
Если оставить его в `conditions`, он окажется в БД и в ответе
`strikes[].conditions`, а `GameStrikeConditions` начнёт принимать лишний ключ.


## Контракты сервера

### `GameStrikeSceneConditions`

Новый сервис, например
`www/mifrial/modules/Roleplay/Game/Service/GameStrikeSceneConditions.php`.

Чистая часть — отдельный `GameStrikeSceneGeometry`:
`length3d(a, b)`, `edge(center, radiusA, radiusB)`, `units(edge)`,
`distanceValue(units, resolution)`. Тогда unit-тест геометрии не поднимает
БД, а `GameStrikeSceneConditions` отвечает только за данные сцены.

```php
/** Один раз за объявление: бой, сцена, поля и фигуры. */
public function prepare(int $gameId, int $battleId): GameStrikeSceneContext;

/**
 * @return array{distance: array<string, mixed>|null, reason: string|null}
 */
public function resolve(
    GameStrikeSceneContext $context,
    array $attacker,
    array $defender,
): array;
```

`GameStrikeSceneContext` — новый DTO в `Game/Dto`; он хранит бой, сцену, поля,
вложения и фигуры, уже прочитанные из репозиториев. `prepare()` нужен, чтобы
широкая атака не делала N+1 запросов на каждую цель. Если боя или сцены нет,
контекст всё равно возвращается с `reason: 'no_scene'`, а `resolve()` сразу
отдаёт этот `reason`.

`reason` нужен, чтобы не смешивать «сцены нет», «фигура не размещена» и
«разные поля». В B2 вызывающий слой по нему либо применяет сцену, либо
отказывает; ручной ввод остаётся только при `no_scene`. Строки причин —
`no_scene`, `scene_mismatch`, `piece_not_found`, `piece_not_placed`,
`different_boards`, `no_surface`, `no_root` (B3), `no_portal_path` (B3),
`wall_blocked` (B3.6).

Шаги:

1. `GameBattleRepository::find($battleId)`; нет боя или `sceneId === null` →
   `['distance' => null, 'reason' => 'no_scene']`.
2. `GameSceneRepository::getById($sceneId)`; проверить `getGameId() === $gameId`.
   Несовпадение игры, `GameNotFoundException` или битая строка — поймать и
   вернуть `reason: 'scene_mismatch'`, а не 500.
3. `GamePieceRepository::findByScene($sceneId)`; найти обе фигуры по
   `getActorKind() + getActorId()`. Подходит и `character`, и `npc`.
4. Обе `isPlaced()`, `getBoardId() !== null`.
5. `boardId` разные → `distance: null`, `reason: 'different_boards'`
   (B3 закроет).
6. `GameSceneElementRepository::findByBoardIds([$boardId])`.
7. `(new SceneGeometry(new SceneContour()))` + `GameSceneSurfaceResolver`:
   `elevationAt($elements, $x, $y, $piece->getSurfaceLevel(), $scene->getResolution())`
   для обеих точек.
8. `center = hypot(dx, dy, dz)`; `edge = max(0, center - radiusA - radiusB)`.
9. `units = (int) round(edge)`.
10. `(new SceneUnits())->toIpari($units, $resolution)` → `DimensionalNumber`.
11. Вернуть `DistanceValue` через `$value->getBase()` / `$value->getSize()`:

```php
[
    'type' => 'ipari',
    'value' => [
        'type' => 'literal',
        'value' => ['base' => $base, 'size' => $size],
    ],
];
```

`fixed` здесь не подходит: он целый в ипари, а `3/64` ипари так не
записать. `literal` с парой `base/size` — уже поддерживаемая форма
(`Formulas::dimensionalNode`).

### `GameStrikeConditions`

`distanceOverride` в `GameStrikeConditions` **не** добавляется. Канонические
условия остаются `distance`/`cover`/`flank`/`turn`; флаг — поле строки удара
(см. клиентский контракт). Добавить только helper:

```php
public function withDistance(array $conditions, array $distance): array;
```

### Право на override

Ведущий — owner игры, роль `gm` или право `game.edit_all`
(`GameStrikeAccess::isWriter`). Игрок не может обойти серверную метрику.

Точка проверки — `GameRunActionStrikeDeclare`: у него уже есть `IGames` и
`GameRunActionCall` (`actorUserId`, `editAll`). Добавить зависимость
`GameStrikeAccess` (фабрика создаёт её из gateway-репозиториев) и один раз
вычислить `$canOverride = $access->isWriter($game, $call->actorUserId, $call->editAll)`.

Правило сервера однозначное:

- бой без `sceneId` → клиентская дистанция, проверка по профилю;
- бой со `sceneId`, `resolve()` вернул дистанцию:
  - `distanceOverride === true` и `$canOverride` → оставить клиентскую
    дистанцию;
  - иначе → применить сцену;
- бой со `sceneId`, `resolve()` вернул `distance: null`:
  - `distanceOverride === true` и `$canOverride` → оставить клиентскую
    дистанцию (осознанное решение ведущего);
  - иначе → отказ `GameInvalidException` с причиной из `reason`
    (`different_boards`, `piece_not_placed`, `no_surface`,
    `scene_mismatch`). Ручной fallback для игрока запрещён.

`distanceOverride` меняет только дистанцию. Проверку линии (B3.6) он не
отменяет: ведущий не должен получать выстрел сквозь глухую стену.

Сообщения сервера остаются английскими; клиент маппит их в русские. Для
`different_boards` — «Дистанция между полями пока не считается»; для
`piece_not_placed` — «Фигура не размещена на сцене»; для `no_surface` —
«Не удалось определить высоту поверхности».

Mock-режим серверной проверки не имеет. Если в mock появится сцена, там
работает только клиентский расчёт; `distanceOverride` — часть PHP-запроса и
в mock не эмулируется. Это нужно явно писать в тестах, чтобы не считать mock
доказательством серверной защиты.


## Интеграция на сервере

`GameRunActionStrikeDeclare::declare()` — единая точка, где уже есть
`GameRunActionCall` (`gameId`, `battleId`, `actorUserId`, `editAll`) и
разобранные строки `strikes` с `target` и `conditions`.

Порядок:

```php
$parsed = $this->scene->apply($parsed, $call);
$context = $parsed['context'];
$strikes = $context['strikes'];
```

`apply()` проходит по всем строкам:

- для single/multi/wide одинаково;
- один раз за объявление вызывает `prepare()` и переиспользует полученный
  `GameStrikeSceneContext` для всех целей (иначе wide даёт N+1 запросов);
- вызывает `resolve($context, $attacker, $target)` для пары `attacker/target`;
- если `reason === 'no_scene'` — оставляет клиентскую дистанцию;
- если `distance` есть — заменяет `conditions.distance`;
- если `distanceOverride === true` и `$canOverride` — не заменяет;
- если `distance === null` и сцена привязана, а override нет — бросает
  `GameInvalidException` с причиной из `reason`, удар не открывается.

Разбор строки уже один на все сценарии — `GameRunActionStrikeBody::row()`.
Туда добавляется:

- `distanceOverride` в `rowKeys()`;
- проверка `is_bool` (или отсутствия);
- перенос в результат `row()` рядом с `conditions`.

Клиентский payload тоже один на все сценарии: `phpStrikeRow()` в
`HitLaunchDialog.vue` пробрасывает `distanceOverride`, а не только
`conditions`.

После этого:

- `GameStrikeDistance` проверяет дистанцию по профилю, `reach`, falloff и
  «Выпаду» без изменений;
- `GameRunActionStrikeResult::build()` получает уже исправленные строки и
  возвращает исправленные `conditions`;
- широкая атака отказывает целиком, если хотя бы одна цель вне диапазона —
  это уже делает `GameStrikeOpenTargets::assert()` до открытия удара;
- `GameStrikeHttpFactory::createRunActionHttp()` создаёт
  `GameStrikeSceneConditions` из gateway-репозиториев
  (`GameBattleRepository`, `GameSceneRepository`, `GamePieceRepository`,
  `GameSceneElementRepository`) и `SceneGeometry(new SceneContour())` +
  `GameSceneSurfaceResolver`; `GameStrikeAccess` собирается там же из
  `GameMemberRepository`, `GameCharacterRepository`, `GameBattleRepository` и
  `GameCardAccess` (как в `GameStrikeShared`). Оба сервиса передаются в
  `GameRunActionStrikeDeclare`.

## Клиентский UI

`GameCombatDialogs.vue` передаёт
`:spatial-resolver="props.model.spatialResolver ?? null"` в `HitLaunchDialog`;
prop уже существует, менять его тип не нужно.

### Обычный удар

`resolution = props.spatialResolver?.resolveStrikeDistance(initiator, target) ?? null`.

- если `resolution?.distance` есть:
  - `distanceIpari = exactDistance(resolution.distance.ipari)`;
  - поле `DimensionalNumberInput` disabled/read-only (оно уже умеет
    `disabled`);
  - рядом чип «по сцене»;
  - у ведущего в чипе есть «×» (по `model.canWriteStrike`);
- если ведущий нажал «×»:
  - для текущего удара/цели включается ручной ввод;
  - в строку удара уходит `distanceOverride: true` (не в `conditions`);
  - после закрытия окна/смены цели/нового удара чип и сценическая метрика
    возвращаются;
- если `resolution === null`:
  - бой без сцены (нет резолвера) — ручной ввод как сейчас;
- если `resolution.distance === null`:
  - сцена есть, но метрика недоступна; ручной ввод запрещён, поле
    disabled, показывается причина (`different_boards` /
    `piece_not_placed` / `no_surface`);
  - у ведущего остаётся «×»: он может осознанно включить ручной ввод и
    отправить `distanceOverride: true` даже при недоступной метрике;
  - обычный игрок получает отказ до отправки, без технической ошибки сервера.

Серверные условия (`applyPhpConditions`) имеют приоритет над локальным
расчётом. После объявления удара нужно применить `conditions` из ответа,
чтобы интерфейс показывал именно серверную дистанцию.

### Широкая атака

- для каждой цели считается своя дистанция;
- поле read-only, если метрика доступна;
- у ведущего «×» на каждую цель;
- минимум и максимум: сейчас `assertWideConditions` проверяет только
  максимум — добавить проверку `draft.distanceIpari + epsilon >= min`;
- при любой цели вне диапазона — отказ целиком с именем цели;
- `distanceOverride` уходит per-target в строке цели. В `HitLaunchDialog`
  `WideTargetConditionsDraft` получает `distanceOverride`; в
  `Utils/wideStrikeRows.ts` цель расширяется до
  `GamePhpParticipant & { conditions?: ...; distanceOverride?: boolean }`,
  и поле переносится рядом с `conditions`, а не внутрь них. В самой
  `wideStrikeRows()` `distanceOverride` нужно вынуть из `target` вместе с
  `conditions`: иначе он попадёт в объект цели, а серверный разбор запрещает
  лишние ключи в `target`.

### Ошибки

Серверные сообщения остаются английскими кодами/текстами. На клиенте нужен
русский маппинг, например:

- `Game strike distance is out of range` → «Дистанция не входит в пределы
  оружия»;
- для wide — «Дистанция до «Имя» больше/меньше предела оружия»;
- `different_boards` → «Дистанция между полями пока не считается» (B2);
- `piece_not_placed` → «Фигура не размещена на сцене»;
- `no_surface` → «Не удалось определить высоту поверхности»;
- `no_root` → «Не удалось связать поля сцены» (B3);
- `no_portal_path` → «Между полями нет перехода» (B3);
- `wall_blocked` → «Линию удара перекрывает стена, плита или закрытый проём»
  (B3.6).

Клиентская проверка должна отдавать причину до отправки, чтобы игрок не видел
технический отказ сервера в обычном случае.

## Файлы

Клиент:

- `draft-front_1.2ds/src/modules/Roleplay/Game/Service/GameSceneStrikeDistanceService.ts` — новый.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistanceInput.ts` — новый.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistance.ts` — новый.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistanceResolution.ts` — новый.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Enum/SceneStrikeDistanceReason.ts` — новый.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Composables/useGameCombatPanel.ts`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelModel.ts`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Component/Detail/Combat/GameCombatDialogs.vue`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Component/HitLaunchDialog.vue`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Utils/wideStrikeRows.ts` — проброс
  `distanceOverride` в строке цели.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Interface/ISpatialResolver.ts`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Service/GamePhpBattleContext.ts`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Service/GameApi.ts` — читать
  `battle.sceneId`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Constant/Strike/GAME_STRIKE_ERROR_MESSAGES.ts`
  — новый словарь русских сообщений (не `Service/`: это константа, а не
  поведение).

Сервер:

- `www/mifrial/modules/Roleplay/Game/Dto/GameStrikeSceneContext.php` — новый,
  подготовленный контекст боя/сцены.
- `www/mifrial/modules/Roleplay/Game/Service/GameStrikeSceneConditions.php` — новый.
- `www/mifrial/modules/Roleplay/Game/Service/GameStrikeSceneGeometry.php` —
  новый, чистая математика для unit-теста.
- `www/mifrial/modules/Roleplay/Game/Service/GameRunActionStrikeBody.php` —
  допустить и разобрать `distanceOverride` в строке удара.
- `www/mifrial/modules/Roleplay/Game/Service/GameRunActionStrikeDeclare.php`.
- `www/mifrial/modules/Roleplay/Game/Service/GameStrikeConditions.php` — helper
  `withDistance`, без нового ключа.
- `www/mifrial/modules/Roleplay/Game/Service/GameStrikeHttpFactory.php` — сборка
  `GameStrikeSceneConditions` и `GameStrikeAccess`.

## Этапы

### B2.1. Клиентский расчёт

- сервис расстояния;
- тесты на края, радиусы, высоты, округление, разные поля;
- `sceneId` боя в контексте клиента.

Проверка: `npx vitest run .../gameSceneStrikeDistance.test.ts`.

### B2.2. Прокидывание и UI

- `spatialResolver` в `useGameCombatPanel` / модели;
- `HitLaunchDialog`: read-only, чип, «×» ведущего, `distanceOverride`;
- wide per-target и проверка минимума;
- маппинг ошибок.

Проверка: тесты чистых хелперов `HitLaunchDialog`; ручная проверка окна удара.

### B2.3. Серверный расчёт

- `GameStrikeSceneConditions`;
- `distanceOverride` в строке удара (`GameRunActionStrikeBody`) и проверка
  права через `GameStrikeAccess::isWriter`;
- вызов в `GameRunActionStrikeDeclare`;
- возврат исправленных условий в ответе.

Проверка: unit-тест геометрии; MySQL-тест объявления удара.

### B2.4. Границы и совместимость

- бой без сцены;
- фигура не размещена → отказ;
- разные поля → отказ до B3;
- старые бои без `sceneId` → ручной ввод;
- mock.

Проверка: сценарии в MySQL-тесте и ручной прогон.

## Тесты

Клиент:

- вплотную: `0`;
- центры на 1 ипари, радиусы 0.5+0.5 → `0`;
- разные радиусы;
- одинаковый и разный `surfaceLevel`;
- разные `boardId` → `distance: null`, `reason: 'different_boards'`;
- не размещена → `distance: null`, `reason: 'piece_not_placed'`;
- округление на `resolution` 32/64/128;
- wide: одна цель вне диапазона → отказ.

Сервер:

- `GameStrikeSceneDistanceTest.php` — чистая геометрия;
- `GameStrikeSceneMysqlTest.php` (имя рабочее):
  - бой со сценой, обе фигуры размещены;
  - клиентская дистанция заведомо неверна → в ответе и сохранённых условиях
    серверная;
  - вне профиля → `GAME_INVALID`, удар не открыт;
  - широкая: одна цель вне диапазона → отказ целиком;
  - без сцены → клиентская остаётся;
  - не размещена → отказ, не ручной fallback;
  - разные поля → отказ `different_boards` до B3;
  - `distanceOverride` ведущего сохраняет ручную дистанцию, в том числе при
    недоступной метрике;
  - `distanceOverride` игрока при недоступной метрике → отказ;
  - `distanceOverride` игрока при доступной метрике → применяется сцена
    (игрок не обходит серверную метрику).

Команды:

- `npx vitest run <файлы>`
- `composer test:unit`
- `composer stan`
- `composer test:db -- --filter GameStrikeScene`

Полный `bash tools/test-full.sh` — только после ручной проверки пользователя.

## Ручная проверка

1. A и B вплотную: дистанция 0, поле read-only.
2. B дальше досягаемости: понятная ошибка, удар не уходит.
3. «Выпад» увеличивает максимум, удар проходит, если новая дистанция в
   пределах.
4. B на настиле: дистанция учитывает высоту.
5. Широкая атака: одна цель вне диапазона — отказ целиком с именем.
6. Бой без сцены: ручной ввод.
7. Бой со сценой, фигура не размещена: понятный отказ, без ручного ввода.
8. Ведущий снимает чип «по сцене» и вводит вручную; игрок такой возможности
   не имеет.
9. Подмена клиентской дистанции: сервер применяет свою или отказывает.
10. Бой на разных полях до B3: отказ «дистанция между полями пока не
    считается», не ручной ввод.

## Уточнение: контакт и магнит (2026-12-13)

Контактная зона и притягивание добавлены после ручной проверки: оружие с
дистанцией `0` не доставало, даже когда фигуры визуально стояли вплотную.
Причина — `edge` в одну единицу сцены (`1/64` ипари) и целые координаты с
сеткой: ровно на окружность контакта не встать.

- Контактная зона (`¼` ипари) живёт в `GameSceneStrikeMetricService` на клиенте
  и в `GameStrikeSceneGeometry::strikeUnits` на сервере. Это одна и та же
  метрика для удара и заклинаний.
- `GameSceneContactSnapService` притягивает точку перетаскивания к контакту,
  если край в пределах зоны. Точка остаётся целой и проверяется той же сценой,
  что и постановка; сетку магнит перекрывает, иначе диагональный контакт
  недостижим.
- Магнит подключён к перетаскиванию в редакторе и игре, к постановке кликом и
  к точке движения в `assisted`.
- `GameSceneDistanceHintService` + слой `distanceHints` в `SceneCanvas` дают
  подписи «0 / 0.5 / 1» у до трёх ближайших фигур.
- Чип дистанции в окне удара подписывается «по сцене · вплотную», когда
  сработала контактная зона.

Проверка:

- `npx vitest run` для метрики, магнита и подписей;
- `php vendor/bin/phpunit --filter GameStrikeSceneDistanceTest`;
- ручная проверка: две фигуры рядом по диагонали, точка движения
  притягивается, окно удара показывает `0`; удар с `distance.max = 0` проходит.

Файлы уточнения:

- клиент: `Game/Constant/Strike/GAME_STRIKE_CONTACT_BAND.ts`,
  `Game/Service/GameSceneStrikeMetricService.ts`,
  `Game/Service/GameSceneContactSnapService.ts`,
  `Game/Service/GameSceneDistanceHintService.ts`,
  `Game/Service/GameSceneStrikeDistanceService.ts`,
  `Game/Composables/useGameScenePlay.ts`,
  `Game/Page/GameSceneEditorPage.vue`, `Game/Store/gameScenes.ts`,
  `Game/Component/HitLaunchDialog.vue`,
  `Scene/Dto/SceneDistanceHint.ts`,
  `Scene/Constant/Scene/SCENE_DISTANCE_HINT.ts`,
  `Scene/Service/PixiSceneRenderer.ts`,
  `Scene/Component/Scene/SceneCanvas.vue`,
  `Scene/Component/Scene/SceneEditorSurface.vue`;
- сервер: `GameStrikeSceneGeometry.php` (`strikeUnits`),
  `GameStrikeSceneConditions.php`;
- тесты: `gameSceneStrikeMetric.test.ts`, `gameSceneContactSnapService.test.ts`,
  `gameSceneDistanceHintService.test.ts`, `gameSceneStrikeDistance.test.ts`,
  `GameStrikeSceneDistanceTest.php`.

## Не входит в B2

- LOS, стены, закрытые двери/окна, укрытие, фланг.
- Разные `boardId`, вложенные этажи и переходы между корнями — это
  обязательный B3.
- Учёт `height` тела как вертикального размера.
- Траектории стрельбы и препятствия на линии.
- Дистанция заклинаний.
- Автоматический выбор «Выпада» или кнопка «Подойти» в окне удара.

B2 сам по себе не считать player-ready: на одном поле прямой отрезок тоже
может пройти сквозь стену или плиту этажа. Минимальная проверка линии —
B3.6, и она нужна как для B2, так и для B3.

## Риски

- Если сервер применит сцену, а клиент покажет ручное значение, игрок увидит
  расхождение. Поэтому ответ объявления должен возвращать исправленные
  `conditions`, а UI — применять их.
- `distanceOverride` без серверной проверки права станет дырой. Флаг должен
  работать только для ведущего.
- Ручного fallback при привязанной сцене нет: иначе он станет «принятой
  логикой» и его забудут убрать. До B3 разные поля получают отказ; после B3 —
  прямой 3D. Ручной ввод остаётся только без сцены и как явный override
  ведущего.
- `SceneUnits.toIpari` возвращает пару `{base|size}`, а `distanceIpari` в
  диалоге — число. Прямое присваивание `ipari` даст `[object Object]` в
  расчёте; нужен `exactDistance`.
- `distanceOverride` в `conditions` попал бы в сохранённый удар и в ответ.
  Поэтому флаг — поле строки; если реализовать его в `conditions`, нужно
  чистить его перед записью, что сложнее и легче забыть.
- Mock не проверяет серверную часть. Зелёный mock-тест не доказывает, что
  игрок не обойдёт дистанцию; для этого нужен PHP/MySQL-тест.
