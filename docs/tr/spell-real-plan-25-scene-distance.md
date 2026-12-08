# План M25 — дистанция и площадь заклинаний по запущенной сцене

**Статус:** ~В РАБОТЕ~, 2026-12-07 — согласован первый срез; сервер, клиент и тесты в работе.
**Реализация:** ~PHP~, ~VUE~
**Опираться на:** ~PHP~ (`GameSpellCast`, `GameStrikeSceneConditions`,
`GameMovementSectors`, `GameSpellCastFacts`), ~VUE~ (`SpellCastDialog`,
`SpellBurstTargetPicker`, `SpellChainHopDialog`, `ISpatialResolver`,
`GameSceneStrikeDistanceService`).

**Родитель:** [`spell-real-roadmap.md`](spell-real-roadmap.md), шаг M25.
**Связанные:** [`game-plan-46-spell-cast.md`](game-plan-46-spell-cast.md),
[`spell-real-plan-22-nolomancy-skills.md`](spell-real-plan-22-nolomancy-skills.md),
[`groghaar-plan-07-horns-breath.md`](groghaar-plan-07-horns-breath.md),
[`game-battleground-plan-05-strike-distance.md`](game-battleground-plan-05-strike-distance.md).

## 1. Цель и границы

Закрыть долг «до battleground дистанция заклинаний вводится вручную»: в
проверяемой (`assisted`) сцене сервер сам считает дистанцию и площадь по
фигурам, а клиент показывает готовые значения и не даёт подсунуть числа.

Входит:

- одиночная цель: `distance` и `distanceIpari` берутся по сцене; это включает
  предел улучшения дальности («Проклятие взглядом») и falloff урона
  (`lightning-strike` и другие заклинания с падением по дистанции);
- взрыв магического отклонения: дистанции целей `burstTargets` считаются от
  кастера;
- прыжок цепи: дистанция от последней поражённой цели до следующей;
- конус `fire-breath` и других `targeting: area`: 90° (`front`), длина из
  `area.size`, автоматический набор целей и проверка набора сервером;
- ручной путь сохраняется без сцены и в `freeform`.

Не входит:

- `freeform`-сцена: заклинания остаются с ручной дистанцией;
- скрытые фигуры в конусе: в первом срезе исключены;
- радиус фигуры расширяет конус: считается центр фигуры;
- пересчёт позиций после объявления каста: дистанция и набор целей
  фиксируются на объявлении;
- мок-путь `SpellArcaneBurstDialog` и `SpellCastExecutionService` — ~НЕ ОСНОВА~.

## 2. Принятые решения

1. **Только `assisted`.** Политика читается из `game_scene.battleground_policy`.
   В `freeform` и без сцены поведение прежнее: клиент вводит дистанцию, сервер
   проверяет её по правилам.
2. **Сервер — источник истины.** Игрок не может отправить свою дистанцию в
   `assisted`: сервер заменяет её сценной. Если метрика недоступна (фигура не
   размещена, нет поверхности, стена, нет прохода) — отказ до трат ОД.
3. **Ручной fallback запрещён.** Исключение — ведущий для набора целей конуса:
   он может снять цель, но не добавить. Для дистанции одиночной цели override
   в первом срезе не вводится.
4. **Линия — как у удара.** Переиспользуется `GameStrikeSceneConditions`:
   край-край, 3D, общий корень полей или пара проёмов, проверка стены/плиты/
   закрытой двери. Причина `wall_blocked` — отказ.
5. **Конус 90°.** Полуугол 45°, направление `atan2(dy, dx)`, как
   `GameMovementSectors::FRONT`. Длина — `area.size` в ипари, переведённая в
   единицы сцены. Учитывается только своё поле; высота и радиус фигуры не
   расширяют конус.
6. **`area.size`** читается из `power`, `control` или `parameter`. Для
   `fire-breath` это мощь `x` (параметр). Неизвестный источник в `assisted` —
   отказ, а не тихий ручной режим.
7. **Набор конуса.** Клиент автоматически выбирает всех видимых участников
   боя в конусе. Сервер пересчитывает набор по составу боя и фигурам:
   игрок — точное совпадение, ведущий — подмножество. Скрытые фигуры не входят
   ни в клиентский, ни в серверный набор.
8. **Позиции фиксируются на объявлении.** Пауза на насыщение или отклонение не
   пересчитывает дистанцию и конус; `resolve` использует сохранённое тело.

## 3. Сервер

### 3.1. `GameSpellSceneDistance`

Общая точка для одиночной цели, взрыва и цепи.

- `apply(GameRecord, GameBattleRecord, array $body): array` — если сцена
  `assisted` и есть `target`, заменяет `distance`/`distanceIpari` сценной
  метрикой. Без сцены/`freeform` возвращает тело без изменений.
- `applyBurst(GameRecord, GameBattleRecord, GameSpellCastPrepared, array $body): array`
  — пересчитывает `distanceIpari` у `burstTargets`, кастер остаётся 0.
- `applyChain(GameRecord, GameBattleRecord, array $chain, array $target): array`
  — считает дистанцию от `chain.lastKey` до цели прыжка.
- Внутри — `GameStrikeSceneConditions::prepare`/`resolve`; форма результата
  разбирается `GameSpellCastDistance::document()`.
- Причина отказа: `Game spell distance is unavailable: <reason>`.

### 3.2. `GameSpellSceneArea`

- `assertTargets(GameRecord, GameBattleRecord, GameSpellCastPrepared, bool $canOverride): void`
  — для `targeting: area` в `assisted` пересчитывает ожидаемый набор и сверяет
  с `prepared->targets`.
- `getTargets(...)` — публичный расчёт набора для тестов: участники боя,
  размещённые, не скрытые, на поле кастера, в конусе и с чистой линией.
- Игрок: наборы совпадают. Ведущий: фактический набор — подмножество
  ожидаемого; добавление цели вне конуса — отказ.
- Ошибки: `Game spell area targets do not match the scene`,
  `Game spell area targets are outside the cone`,
  `Game spell area is unavailable: <reason>`.

### 3.3. `GameSpellAreaGeometry`

Чистая геометрия: `inCone(x, y, facing, targetX, targetY, lengthUnits)`.
Использует `GameMovementSectors::classify(...) === FRONT`; длина — `hypot`.

### 3.4. `GameSpellAreaSize`

`resolve(GameSpellCastPrepared): ?DimensionalNumber`:
`power` — `spellPower`, `control` — `requiredControl`, `parameter` — значение
из `prepared->parameters`. `sustain_power` и неизвестный источник — `null`.

### 3.5. Встраивание

- `GameSpellCast::work()` — до `facts->prepare` вызвать `apply` для одиночной
  цели; после `facts->prepare` — `assertTargets` для конуса. На `resumePaid`
  (`prepaid`) не пересчитывать.
- `GameSpellCast::applyBurst()` — `applyBurst` до `burstTargetsOf`.
- `GameSpellCast::chainWork()` — `applyChain` до `chainDamage->hop`.
- `GameStrikeHttpFactory::spellCast()` — собрать новые сервисы на общем
  `GameStrikeSceneConditions`.

## 4. Клиент

### 4.1. `ISpatialResolver`

- `resolveSpellDistance(initiator, target)` — `SceneStrikeDistanceResolution |
  null`; `null` — сцена не управляет дистанцией (нет сцены/`freeform`).
- `resolveSpellAreaTargets(initiator, size)` — `SceneSpellAreaResolution |
  null`; `keys` — ожидаемый набор, `reason` — почему сцена не дала набор.

Реализация в `useGameCombatPanel` читает `gamePhpBattleContext.sceneId` и
`useGameScenesStore` лениво; проверяет `battlegroundPolicy === 'assisted'`.

### 4.2. Новые сервисы и DTO

- `GameSceneAreaTargetService` — набор конуса по фигурам, с проверкой линии
  через `GameSceneStrikeDistanceService`.
- `SceneConeService` — `inCone` по тем же 45°/`atan2(dy, dx)`.
- `SceneSpellAreaInput`, `SceneSpellAreaResolution` — отдельные DTO.

### 4.3. `SpellCastDialog`

- Для одиночной цели — read-only дистанция и чип «по сцене»; ручной
  `DimensionalNumberInput` скрыт. Предел дальности и falloff считаются по
  сценной дистанции.
- Причина отказа сцены показывается русским текстом; «Сотворить» блокируется.
- Для конуса — автоматически заполняет `areaTargetKeys`, прячет ручной выбор;
  снятие цели доступно только при `canEdit`. В `freeform`/без сцены остаётся
  прежний ручной выбор с подписью «геометрия не проверяется».
- Для `lightning-strike` и других одиночных заклинаний показывается подпись
  «Дистанция по сцене: X ипари», чтобы falloff был виден.

### 4.4. Взрыв и цепь

- `SpellBurstTargetPicker` получает `distanceOf` от кастера: вместо числового
  поля показывает готовую дистанцию/причину. `SpellSaturationDialog` и
  `SpellCastDialog` передают функцию.
- `SpellChainHopDialog` получает `distanceOf` от `lastKey`: дистанция прыжка
  read-only. `SpellCastDialog` передаёт резолвер.

## 5. Тесты

- PHP unit: `GameSpellAreaGeometryTest` — границы 45°, длина, нулевая
  дистанция.
- PHP MySQL: замена клиентской дистанции, отказ при неразмещённой фигуре,
  стене и отсутствии поверхности; `freeform` не тронут; набор конуса
  (впереди/сзади/вне длины/за стеной/скрытый/другое поле); игрок — точное
  совпадение, ведущий — подмножество; взрыв и цепь.
- Vue: `sceneCone.test.ts`, `gameSceneAreaTarget.test.ts`,
  `spellCastSceneDistance.test.ts`.
- Прогоны: `composer stan`, `composer test:unit`, целевые MySQL,
  `npx vitest run` по Game, `prettier`/`eslint`/`vue-tsc`.

## 6. Ручная проверка

1. `assisted`-сцена, персонаж и НПС размещены.
2. `lightning-strike` на разной дистанции — falloff по сцене.
3. «Проклятие взглядом»: цель в пределах N проходит, дальше — отказ; ручная
   дистанция игнорируется.
4. `fire-breath`: цели в конусе выбираются сами; цель за спиной, вне длины,
   за стеной и на другом поле не попадает; ведущий может снять цель.
5. Взрыв отклонения: дистанции и урон по целям из сцены.
6. Цепная молния: дистанция прыжка из сцены, стена рвёт линию.
7. `freeform` и бой без сцены — прежний ручной ввод.
8. Редактор карты/сцены и сцена ↔ карта не затронуты.

## 7. Журнал

| Дата | Изменение |
| --- | --- |
| 2026-12-07 | План заведён: одиночная цель, взрыв, цепь и конус 90° в `assisted`; сервер — источник истины; ведущий может снять цель конуса. |
| 2026-12-07 | Сервер: `GameSpellSceneDistance`, `GameSpellSceneArea`, `GameSpellAreaGeometry`, `GameSpellAreaSize`; встраивание в `GameSpellCast::work`/`applyBurst`/`chainWork`. Клиент: `resolveSpellDistance`, `resolveSpellAreaTargets`, `isSpellSceneActive`, авто-набор конуса, read-only дистанции взрыва и цепи. Unit/MySQL/Vue-тесты и `composer stan`/`test:unit`/Game зелёные. |
| 2026-12-08 | Ручная проверка выявила дефекты: цель сбрасывается при смене заклинания, дистанция/falloff не показаны, falloff не применяется из-за `floor` точной сценной дистанции. Продолжение — [`spell-real-plan-26-scene-falloff-ui.md`](spell-real-plan-26-scene-falloff-ui.md). |
