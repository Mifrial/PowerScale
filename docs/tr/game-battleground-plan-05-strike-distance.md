# План: дистанция удара по сцене

**Статус:** ~ПЛАН~, 2026-12-06
**Реализация:** ~VUE~, ~PHP~
**Опираться на:** ~PHP~, ~VUE~

Роудмап — [`battleground-roadmap.md`](battleground-roadmap.md), шаг B2.
Канон сцены и боя — [`battleground-system.md`](battleground-system.md).
Обязательное продолжение для разных полей —
[`game-battleground-plan-06-strike-distance-across-boards.md`](game-battleground-plan-06-strike-distance-across-boards.md).

## Цель первого среза

Для боя со `scene_id` дистанция удара берётся из позиций фигур:

- клиент показывает вычисленное значение и не даёт ввести другое без явного
  решения ведущего;
- сервер пересчитывает дистанцию и не доверяет клиентской;
- проверка по профилю оружия, `reach`, `falloff` и «Выпаду» остаётся прежней;
- широкая атака проверяет все цели и отказывает целиком;
- без сцены, без размещённых фигур и на разных полях первого среза остаётся
  совместимый ручной ввод.

## Принятые решения

- `distance = max(0, |центры| − radius_A − radius_B)`.
- 3D: `hypot(dx, dy, dz)`, где `dz` — разница отметок поверхностей под
  фигурами.
- Округление до целых единиц сцены, затем `SceneUnits.toIpari`.
- Высота тела в первом срезе не учитывается: берём отметку поверхности под
  ногами.
- Любой бой со `scene_id` — и `freeform`, и `assisted`.
- При доступной сцене поле дистанции read-only с подписью «по сцене».
- Ведущий (owner/GM) может снять чип «по сцене» и ввести дистанцию вручную.
  Для этого в условиях удара есть явный признак; сервер проверяет право.
- Широкая атака: все цели или отказ целиком.
- Код и идентификаторы — английские. Сообщения игроку — русские.

## Метрика

Геометрия:

```text
A = (x_a, y_a, z_a), B = (x_b, y_b, z_b)
center = hypot(x_b - x_a, y_b - y_a, z_b - z_a)
edge = max(0, center - radius_a - radius_b)
units = round(edge)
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
interface SceneStrikeDistanceInput {
  pieces: readonly GamePiece[];
  elements: readonly SceneElement[];
  resolution: number;
  initiatorKey: CombatEntityKey;
  targetKey: CombatEntityKey;
}

interface SceneStrikeDistance {
  units: number;
  ipari: number;
}

resolve(input: SceneStrikeDistanceInput): SceneStrikeDistance | null;
```

Правила:

- обе фигуры найдены, `isPlaced`, `boardId !== null`;
- `boardId` разные → `null` до B3;
- элементы только этого поля: `elements.filter(e => e.boardId === boardId)`;
- `elevationAt` из `GameSceneSurfaceService`;
- если отметка не найдена → `null`;
- сервис не считает профильные `min`/`max`, falloff и «Выпад» — это уже есть
  в `HitLaunchDialog.vue` и `WeaponAttackRangeService.ts`.

### `ISpatialResolver`

Расширить узким методом, не добавляя LOS/cover/flank:

```ts
resolveStrikeDistance?: (
  initiator: CombatEntityKey,
  target: CombatEntityKey,
) => { units: number; ipari: number } | null;
```

### `GameCombatPanelModel`

- добавить `spatialResolver: ISpatialResolver | null`;
- `useGameCombatPanel` собирает resolver из `useGameScenesStore`:
  - `Object.values(store.pieces)`;
  - `store.geometry?.elements ?? []`;
  - `store.geometry?.resolution ?? 64`;
  - проверка `gamePhpBattleContext.sceneId === store.sceneId` (если `sceneId`
    уже сохраняется на клиенте).
- если store пуст, resolver возвращает `null` — ручной ввод.

### `GamePhpBattleContext`

- добавить `sceneId`;
- `rememberPhpBattle()` читает `battle.sceneId`;
- `rememberBattle(..., sceneId?)` не затирает `sceneId`, если аргумент не
  передан;
- `sceneId` лучше держать в `ref`, чтобы resolver был реактивным.

### `GamePhpStrikeConditions`

Добавить необязательное:

```ts
distanceOverride?: boolean;
```

Смысл: ведущий осознанно снял чип «по сцене» для этого удара/цели.

## Контракты сервера

### `GameStrikeSceneConditions`

Новый сервис, например
`www/mifrial/modules/Roleplay/Game/Service/GameStrikeSceneConditions.php`.

```php
public function distance(
    int $gameId,
    int $battleId,
    array $attacker,
    array $defender,
): ?array; // DistanceValue или null
```

Шаги:

1. `GameBattleRepository::find($battleId)`; нет боя или `sceneId === null` →
   `null`.
2. `GameSceneRepository::getById($sceneId)`; проверить `gameId`.
3. `GamePieceRepository::findByScene($sceneId)`; найти обе фигуры по
   `actorKind + actorId`.
4. Обе `isPlaced`, `boardId !== null`.
5. `boardId` разные → `null` в первом срезе (B3 закроет).
6. `GameSceneElementRepository::findByBoardIds([$boardId])`.
7. `GameSceneSurfaceResolver::elevationAt(...)` для обеих точек.
8. `edge = max(0, center - radiusA - radiusB)`.
9. `units = (int) round(edge)`.
10. `SceneUnits::toIpari($units, $resolution)`.
11. Вернуть `DistanceValue`:

```php
[
    'type' => 'ipari',
    'value' => [
        'type' => 'literal',
        'value' => ['base' => $base, 'size' => $size],
    ],
];
```

### `GameStrikeConditions`

- добавить `distanceOverride` в допустимые ключи;
- в `defaults()` — `false`;
- в `normalize()` — булева проверка;
- добавить `withDistance(array $conditions, array $distance): array`.

`distanceOverride` не должен влиять на форму `distance`/`cover`/`flank`/`turn`.

### Право на override

Ведущий — это owner игры, роль `gm` или существующее право `edit_all`
(как в `GameStrikeAccess::isWriter`). Игрок не может обойти серверную
метрику.

Сервер:

- если `distanceOverride === true` и актор — ведущий: оставить клиентскую
  дистанцию, дальше проверить её по профилю;
- если `distanceOverride === true`, но актор не ведущий: флаг игнорировать,
  применить сцену (или отклонить — выбрать при реализации; безопаснее
  игнорировать и пересчитать);
- если `distanceOverride !== true`: применить сцену, когда она доступна.

## Интеграция на сервере

`GameRunActionStrikeDeclare::declare()` — единая точка, где уже есть
`GameRunActionCall` (`gameId`, `battleId`, `actorUserId`, `editAll`) и
разобранные строки `strikes` с `target` и `conditions`.

Порядок:

```php
$parsed = $this->scene->apply($parsed, $call);
$strikes = $parsed['context']['strikes'];
```

`apply()` проходит по всем строкам:

- для single/multi/wide одинаково;
- получает дистанцию для `target`;
- если дистанция есть — заменяет `conditions.distance`;
- если `distanceOverride` и актор — ведущий — не заменяет;
- если `null` — оставляет клиентское значение.

После этого:

- `GameStrikeDistance` проверяет дистанцию по профилю, `reach`, falloff и
  «Выпаду» без изменений;
- `GameRunActionStrikeResult::build()` получает уже исправленные строки и
  возвращает исправленные `conditions`;
- широкая атака отказывает целиком, если хотя бы одна цель вне диапазона.

`GameStrikeHttpFactory::createRunActionHttp()` создаёт сервис из gateway и
передаёт в `GameRunActionStrikeDeclare`.

## Клиентский UI

### Обычный удар

- если `sceneDistance !== null`:
  - `distanceIpari = sceneDistance.ipari`;
  - поле `DimensionalNumberInput` disabled/read-only;
  - рядом чип «по сцене»;
  - у ведущего в чипе есть «×»;
- если ведущий нажал «×»:
  - для текущего удара/цели включается ручной ввод;
  - отправляется `distanceOverride: true`;
  - после закрытия окна/смены цели/нового удара чип и сценическая метрика
    возвращаются;
- если `sceneDistance === null`:
  - ручной ввод как сейчас;
  - подпись «Дистанция вручную: сцена недоступна» или без подписи.

Серверные условия (`applyPhpConditions`) имеют приоритет над локальным
расчётом. После объявления удара нужно применить `conditions` из ответа,
чтобы интерфейс показывал именно серверную дистанцию.

### Широкая атака

- для каждой цели считается своя дистанция;
- поле read-only, если метрика доступна;
- у ведущего «×» на каждую цель;
- `assertWideConditions` проверяет и минимум, и максимум;
- при любой цели вне диапазона — отказ целиком с именем цели;
- `distanceOverride` уходит per-target.

### Ошибки

Серверные сообщения остаются английскими кодами/текстами. На клиенте нужен
русский маппинг, например:

- `Game strike distance is out of range` → «Дистанция не входит в пределы
  оружия»;
- для wide — «Дистанция до «Имя» больше/меньше предела оружия».

Клиентская проверка должна отдавать причину до отправки, чтобы игрок не видел
технический отказ сервера в обычном случае.

## Файлы

Клиент:

- `draft-front_1.2ds/src/modules/Roleplay/Game/Service/GameSceneStrikeDistanceService.ts` — новый.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Composables/useGameCombatPanel.ts`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelModel.ts`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Component/Detail/Combat/GameCombatDialogs.vue`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Component/HitLaunchDialog.vue`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Interface/ISpatialResolver.ts`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Dto/GamePhpStrikeConditions.ts`
  (если DTO лежит отдельно).
- `draft-front_1.2ds/src/modules/Roleplay/Game/Service/GamePhpBattleContext.ts`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Service/GameApi.ts` — читать
  `battle.sceneId`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Service/GameStrikeErrorMessages.ts` — новый.

Сервер:

- `www/mifrial/modules/Roleplay/Game/Service/GameStrikeSceneConditions.php` — новый.
- `www/mifrial/modules/Roleplay/Game/Service/GameStrikeConditions.php`.
- `www/mifrial/modules/Roleplay/Game/Service/GameRunActionStrikeDeclare.php`.
- `www/mifrial/modules/Roleplay/Game/Service/GameStrikeHttpFactory.php`.
- при необходимости — `Interface/Service/IGameStrikeSceneConditions.php` и
  контейнер.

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
- `distanceOverride` в условиях;
- вызов в `GameRunActionStrikeDeclare`;
- возврат исправленных условий в ответе.

Проверка: unit-тест геометрии; MySQL-тест объявления удара.

### B2.4. Границы и совместимость

- бой без сцены;
- фигура не размещена;
- разные поля → ручной fallback до B3;
- старые бои без `sceneId`;
- mock.

Проверка: сценарии в MySQL-тесте и ручной прогон.

## Тесты

Клиент:

- вплотную: `0`;
- центры на 1 ипари, радиусы 0.5+0.5 → `0`;
- разные радиусы;
- одинаковый и разный `surfaceLevel`;
- разные `boardId` → `null`;
- не размещена → `null`;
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
  - не размещена → fallback;
  - разные поля → fallback;
  - `distanceOverride` ведущего сохраняет ручную дистанцию;
  - `distanceOverride` игрока игнорируется.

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
7. Бой со сценой, фигура не размещена: ручной fallback.
8. Ведущий снимает чип «по сцене» и вводит вручную; игрок такой возможности
   не имеет.
9. Подмена клиентской дистанции: сервер применяет свою или отказывает.

## Не входит в B2

- LOS, стены, закрытые двери/окна, укрытие, фланг.
- Разные `boardId`, порталы, этажи через площадки — это обязательный B3.
- Учёт `height` тела как вертикального размера.
- Траектории стрельбы и препятствия на линии.
- Дистанция заклинаний.
- Автоматический выбор «Выпада» или подсказка «подойди ближе».

## Риски

- Если сервер применит сцену, а клиент покажет ручное значение, игрок увидит
  расхождение. Поэтому ответ объявления должен возвращать исправленные
  `conditions`, а UI — применять их.
- `distanceOverride` без серверной проверки права станет дырой. Флаг должен
  работать только для ведущего.
- Если в первом срезе на разных полях оставить ручной ввод, это нужно явно
  писать в документации, чтобы не выглядело забытым. Обязательный B3 это
  закрывает.
