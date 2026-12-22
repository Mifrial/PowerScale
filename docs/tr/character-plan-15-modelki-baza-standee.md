# План: модельки, базы и наборы кадров

**Статус:** ~В РАБОТЕ~
**Реализация:** ~PHP~ — фазы 1–5; ~VUE~ — фазы 1–5; ~МОК~ — фазы 1, 5.
**Опираться на:** ~PHP~ (`Roleplay/Rule`, `Roleplay/Character`, `Roleplay/Game`, `Roleplay/Scene`, `Library/Asset`), ~VUE~ (`Roleplay/Character`, `Roleplay/Scene`, `Roleplay/Game`), ~МОК~.
**Дата:** 2026-12-11

## 1. Цель

Сделать внешность персонажей и НПС управляемой данными, а не кодом:

- набор кадров добавляется через админку: пять обязательных PNG, до трёх зеркальных, превью, сохранение;
- геометрия набора (холст, якорь, `designHeight`, сдвиг, масштаб) хранится в БД, а не в константах;
- один плохой кадр заменяется без пересборки всего персонажа;
- высота модельки берётся из роста листа, а не из фиксированного `1.9` ипари;
- база модельки задаётся телом/расой, а не картинкой;
- старые листы и старые фигуры на сцене не ломаются.

План охватывает два связанных, но независимых среза:

1. **Тело и база** — правила, лист, проекция в `game_piece`, рендер.
2. **Наборы кадров** — новый модуль `Roleplay/Standee`, админка, каталог, сцена.

## 2. Термины

- **Моделька** — любая фигурка персонажа/НПС на карте. В коде для набора кадров остаётся `Standee`.
- **База** — занимаемая область под моделькой (круг, эллипс, капсула). Не путать с радиусом обзора, шагом и зоной контроля.
- **Силуэт** — запасная процедурная фигурка, когда набора нет или кадры не загрузились. В persisted-данных пока остаётся `variant: 'mannequin'`; в UI называем «Силуэт».
- **Набор кадров** — пять обязательных базовых видов: `front`, `front34`, `side`, `back34`, `back`; три зеркальных сектора (`45°`, `180°`, `225°`) получаются отражением базового кадра, если не загружены отдельные кадры `front34Mirror`, `sideMirror`, `back34Mirror`. Опциональные кадры нужны для асимметричной экипировки (щит, одноручное оружие, кантеле за спиной), чтобы при повороте не менялись руки.
- **Тело** — рост и база, задаваемые расой, видом и чертами. Отдельной категории объёма в модели нет.

## 3. Границы

### Входит в план

- база в `body_plan` и черта `small-base`;
- резолвер тела: рост + база;
- проекция роста и базы в `game_piece`;
- рендер высоты модельки, базы и подписи;
- новый модуль `Roleplay/Standee` и его регистрация в backend/frontend;
- админка наборов: список, редактор, загрузка, раскадровка, превью, геометрия;
- перевод `Character` и `Scene` с статических каталогов на API;
- обновление геометрии существующих фигур и NPC;
- импорт текущего `dragonborn`;
- тесты, миграции, документация.

### Не входит в первый срез

- произвольные полигоны базы;
- точные коллизии эллипса/капсулы во всех игровых проверках — отдельная фаза после базовой модели;
- хранение исходных PNG рядом с готовыми кадрами;
- загрузка одной картинкой-раскадровкой с нарезкой;
- история версий наборов и откат;
- делегирование админки не-bypass пользователям;
- переименование persisted-варианта `mannequin` в `silhouette` (миграция ради слова не нужна).

## 4. Текущее состояние

### Что уже есть

- `choices.height` — размерный рост персонажа.
- `GameSceneRosterEntry::height()` проецирует рост персонажа в `game_piece.height` в единицах сцены.
- `game_piece.height` и `game_piece.radius` уже отдаются во фронт.
- `CharacterAppearance` и `SceneActorAppearance` уже разделяют `mannequin` и `pack`.
- `SceneStandeeService` умеет выбирать кадр по сектору и зеркалить.
- `Library/Asset` умеет хранить картинки, коллекции, `meta`, превью и заменять файл.
- `body_plan` уже описывает части тела и наследуется по цепочке вид → раса.

### Где обрыв

- `SceneActorService` берёт фиксированную высоту `SCENE_ACTOR.heightIpari`, а не `actor.height`.
- `game_piece.radius` по умолчанию `32` единицы сцены; это неявный круг диаметром `1` ипари для всех.
- `GameScenePlacement` работает только с кругом.
- NPC получает `height = null`.
- `AppearanceTab` показывает превью фиксированной высотой `90 px`.
- `CHARACTER_APPEARANCE_PACKS` и `SCENE_STANDEE_PACKS` дублируют каталог.
- `body_plan` не содержит базы.
- Нет черты, уменьшающей базу.
- Нет админки и API каталога наборов.
- `sheet.height` уже есть, но отдельного `sheet.body` нет.
- `SceneStandeeService` кэширует текстуры по `code:view`; замена кадра не видна без сброса кэша.
- `GameSceneRoster::replace()` и `GameSceneParticipantSync` не обновляют существующие фигуры: новые `height`/`radius`/`base` до них не доезжают.
- Высота по умолчанию расходится: `1.9` в рендере, `1.2` в обзоре, `1.0` в размещении.

## 5. Решения

- **База принадлежит телу, а не внешности.** Набор кадров не хранит `bodySize`, `radius` или форму базы.
- **Стандартная база — в `body_plan humanoid`.** Круг/эллипс `{1|0} × {1|0}` ипари.
- **Уменьшение базы — черта `small-base`.** `base_size_delta: -1`; у Швача и Яппи — автоматическая ссылка.
- **Рост и база независимы.** Рост — вертикаль; база — горизонталь. Шаг перемещения — третья независимая величина.
- **В листе и правилах только размерные числа.** Не `0,5`, а `{1|-1}`; в сцене — целые единицы.
- **Рост остаётся в `sheet.height`.** `sheet.body` несёт только базу; `sheet.body.height` не вводим. `sheet.body` считается в `CharacterSheetLive` и сохраняется вместе с листом, как `sheet.height`; в JSON размерное число — `{base, size}`, запись `{1|0}` — только для документации.
- **Единый дефолт высоты — 1.2 ипари.** Фронт берёт `SCENE_NAVIGATION.bodyHeightIpari`; сервер — общий `SceneUnits::BODY_HEIGHT_IPARI`. `SCENE_ACTOR.heightIpari = 1.9` удаляется.
- **`game_piece.base` — JSON в единицах сцены.** В листе база в ипари; `radius` остаётся производным описывающим кругом для старого кода.
- **Габарит движения — производная базы в Character.** Каждая линейная ось базы на размер меньше (сдвиг `size - 1`), форма и ориентация те же; `CharacterBody::clearance`/`clearanceRadius` и `game_piece.clearanceRadius` не дают сцене придумывать свой радиус. База остаётся полной для контакта, ударов, размещения и чужих фигур; габарит — только для стен, мебели и террейна в движении.
- **`base_size_delta` считается по automatic + purchased.** Весь `sheet.racialAbilityCodes` — каталог предложений расы; он не означает, что черта куплена.
- **Набор кадров — отдельный backend-модуль.** `Library/Asset` остаётся хранилищем файлов, но набор — доменная сущность.
- **Код набора неизменяем.** Меняются title, кадры и геометрия; набор снимается с выбора или отключается, но не удаляется.
- **Замена кадра идёт через `standee.replaceFrame`.** Прямой `asset.replaceFile` не проверяет холст и якорь; кэш кадров ключуется по public id/ревизии.
- **Снятие с выбора и отключение — разные действия.** `is_listed = false` не ломает старые листы; `is_active = false` переводит их в силуэт.
- **Каталог наборов — данные.** Character и Scene читают `standee.list`, статические импорты удаляются после миграции.
- **Геометрия набора — часть набора.** Холст, якорь, `designHeight`, сдвиг и масштаб хранятся в `standee_pack`, а не в `SCENE_STANDEE_GEOMETRY`.
- **Нормализация — в браузере.** Сервер проверяет результат; режим «готовые кадры» позволяет загрузить вывод CLI-пайплайна без повторного контура.
- **Исходники не храним.** Хранятся только нормализованные кадры и `meta` о способе сборки.

## 6. Тело и база

### 6.1. `body_plan`

Расширить `BodyPlanSpec`:

```text
body_plan
  items: BodyPlanItem[]
  base: BodyBaseSpec|null
```

`BodyBaseSpec`:

```text
shape: 'ellipse' | 'capsule'
width: DimensionalNumber       // полная ширина, поперёк взгляда
depth: DimensionalNumber       // полная глубина, вдоль взгляда
length: DimensionalNumber|null // только capsule: полная длина tip-to-tip
orientation: 'fixed' | 'facing'
angle: int|null                // только fixed; 0 = ширина вдоль +X
```

Оси заданы в локальной системе базы: `width` — поперёк, `depth` — вдоль. При `orientation = facing` они поворачиваются вместе с взглядом; при `fixed` — по углу `angle` (0 — `width` вдоль +X). Отдельный `circle` не нужен: эллипс с равными осями и есть круг.

Для `capsule` `width` — диаметр поперечной оси, `depth` обязан совпадать с `width`, `length` — полная длина tip-to-tip, `length >= depth`. Для `ellipse` `length` = null. `angle` допустим только при `orientation = fixed`, по умолчанию 0.

Для `humanoid`:

```text
base:
  shape: ellipse
  width: {1|0}
  depth: {1|0}
  orientation: fixed
```

Валидация: `width`/`depth` > 0; `length` только для `capsule`; `angle` 0–359; неизвестные комбинации полей — ошибка формы. `BodyPlanSpec` принимает `base` последним необязательным аргументом, чтобы не ломать существующие вызовы `new BodyPlanSpec($items)`.

Если `body_plan` не задаёт базу, действует совместимый дефолт — гуманоидная база `{1|0} × {1|0}`. Это сохраняет старые листы и тесты.

Файлы:

- `www/mifrial/modules/Roleplay/Rule/Dto/Spec/Race/BodyPlanSpec.php`
- новый `www/mifrial/modules/Roleplay/Rule/Dto/Spec/Race/BodyBaseSpec.php`
- `www/mifrial/modules/Roleplay/Rule/Spec/RaceSpecs.php`
- `www/mifrial/modules/Roleplay/Rule/tests/BodyPlanSpecTest.php`
- `draft-front_1.2ds/src/modules/Roleplay/Rule/Dto/Race/BodyPlanSpec.ts` — `base`
- `draft-front_1.2ds/src/modules/Roleplay/Rule/Mock/mockRules.ts` — гуманоидная база
- `draft-front_1.2ds/src/modules/Roleplay/Rule/Component/Editors/BodyPlanEditor.vue` — редактирование `base`
- `draft-front_1.2ds/src/modules/Roleplay/Rule/Service/Spec/BodyPlanService.ts` — отдавать `base`
- `draft-front_1.2ds/src/modules/Roleplay/Rule/Service/RuleValidationService.ts` — валидация формы базы

### 6.2. Черта `small-base`

Добавить в спецификацию способности:

```text
base_size_delta: int|null
```

Семантика: сдвиг размера всех линейных размеров базы. `-1` уменьшает `{1|0}` до `{1|-1}`. Несколько черт складываются. Сдвиг не может сделать ось нулевой или отрицательной: такая черта — ошибка контента, а не молчаливый отрицательный размер.

Источник: автоматические способности расы (`CharacterRaceAbilityCodes::getAutomaticCodes()`) плюс купленные уровни (`sheet.abilityLevels` / `CharacterValidation::getAbilityLevels()`). Нельзя брать весь `sheet.racialAbilityCodes`: это каталог предложений расы, а не факт владения. `GameStrikeMovement` сейчас использует именно `racialAbilityCodes` — это существующее расхождение; для базы его не повторять, а `GameStrikeMovement::racialStepDelta` исправить на automatic + purchased и закрыть тестом.

Файлы:

- **источник:** `www/mifrial/config/ability-spec-manifest.json` — добавить `base_size_delta` в `shared`;
- сгенерировать: `composer manifest` → `www/mifrial/modules/Roleplay/Rule/Value/AbilitySpecManifest.php`, `draft-front_1.2ds/src/modules/Roleplay/Rule/Constant/Ability/ABILITY_SHARED_SPEC_KEYS.ts`;
- `www/mifrial/modules/Roleplay/Rule/Dto/Spec/Ability/AbilityBase.php`
- `www/mifrial/modules/Roleplay/Rule/Spec/AbilityBases.php`
- `draft-front_1.2ds/src/modules/Roleplay/Rule/Dto/Ability/AbilitySpecBase.ts`
- `draft-front_1.2ds/src/modules/Roleplay/Rule/Mock/mockRuleImport.ts`
- `draft-front_1.2ds/src/modules/Roleplay/Rule/Component/Editors/AbilityRestFieldsEditor.vue` — поле редактора, если черта правится в UI.

Контент:

- черта `small-base`, UI «Малая база», описание «Диаметр вашей базы на 1 размер меньше»;
- в PHP-спеке: `type: trait`, `zones: {os: {kind: 'array', levels_cost: [1]}}`, `base_size_delta: -1`;
- в мок-правилах: helper `osCost(1)` и `catalogSection: 'abilities-innate-individual'` на уровне `Rule`, а не внутри `spec`;
- автоматическая ссылка у `groghaar-shvach` и `yappi`;
- `small-step` остаётся отдельной чертой; у Яппи он уже automatic, у Швача его нет — `small-base` от этого не зависит;
- миграция контента — следующая ревизия правил, не прямое редактирование БД.

### 6.3. Резолвер тела

Новый сервис в Character:

```text
CharacterBody
  resolve(slice, raceCode, abilityCodes, heightChoice):
    height: DimensionalNumber
    base: BodyBase
```

Алгоритм:

1. Взять эффективный `body_plan` по цепочке вид → раса.
2. Прочитать базовую форму и размеры; при отсутствии — гуманоидный дефолт.
3. Собрать автоматические расовые черты и купленные уровни способностей.
4. Просуммировать `base_size_delta` только по этому набору.
5. Применить сдвиг ко всем линейным осям базы.
6. Вернуть рост и базу.

Рост резолвится существующим `CharacterHeight`; не дублировать его логику. `sheet.height` остаётся единственным источником роста. `sheet.body` = `{base: ...}` без `height`; `base` повторяет поля `BodyBaseSpec` (`shape`, `width`, `depth`, `length`, `orientation`, `angle`), но числа — в ипари. В JSON размерное число — `{base, size}`, запись `{1|0}` — только для документации. `sheet.body` считается в `CharacterSheetLive` и попадает в сохранённый лист так же, как `sheet.height`; это нужно NPC и сцене.

Файлы:

- новый `www/mifrial/modules/Roleplay/Character/Service/Sheet/Spec/CharacterBody.php`
- `www/mifrial/modules/Roleplay/Character/Service/Sheet/CharacterSheetLive.php` — оставить `sheet.height`; добавить `sheet.body` с `base`
- `www/mifrial/modules/Roleplay/Character/Service/Sheet/Spec/CharacterBodyPlan.php` — вернуть `base` вместе с `items`
- `www/mifrial/modules/Roleplay/Character/Service/Sheet/Spec/CharacterRaceAbilityCodes.php` — `getAutomaticCodes()` для набора automatic
- `www/mifrial/modules/Roleplay/Character/Service/Read/CharacterSectionMask.php` — не добавлять `body` в секционный снимок: как `height`, это вычисляемое поле полного листа. Если позже понадобится зрителям, вводится отдельная секция `body`
- `www/mifrial/modules/Roleplay/Character/Service/Save/CharacterSheetDocument.php` — отдельно не трогать: `body` приходит из `CharacterSheetLive` вместе с `height` и сохраняется в листе. В `CharacterSaveKeys::SHEET`/`expectedSheet` его не вносить, как и `height`; если когда-нибудь понадобится полная сверка `expectedSheet`, `height` и `body` добавляются вместе
- `www/mifrial/modules/Roleplay/Character/Service/Save/CharacterSaveKeys.php` — не добавлять `body` в `SHEET`, пока полная сверка не поддерживает `height`
- `draft-front_1.2ds/src/modules/Roleplay/Character/Service/BodyContextService.ts` — зеркало
- `draft-front_1.2ds/src/modules/Roleplay/Character/Service/MovementContextService.ts` — не менять; шаг и база раздельны
- мок-лист и мок-правила — синхронно

`CharacterBody` обязан использовать тот же набор способностей, что `MovementContextService`: купленные + automatic. Тест: раса предлагает `small-base` как покупную, но не покупает — база остаётся `{1|0}`.

Если `body_plan_code` задан явно как `null`, шаблон частей тела отключён, но база всё равно гуманоидная по умолчанию: отключение шаблона не должно делать фигуру безбазовой.

### 6.4. Проекция в игру

- `GameSceneRosterEntry::character()` — добавить `base`; `npc()` — резолвить рост и базу из `version.sheet`, а не `null`. Для персонажа `height` брать из `actual->getSheet()['height']`, `base` — из `sheet.body.base`, если поля есть; иначе — `CharacterHeight`/`CharacterBody` по choices, как сейчас.
- `GameSceneRosterEntry::fields()` — писать `height`, `base` и производный `radius`. Без `radius` в `fields()` фигура получит дефолт `32`, и `small-base` не подействует.
- `GameScenePieces::pieceFields()` — для `npc` писать те же `height`/`base`/`radius` из `version.sheet`; для `object`/`decor` оставить текущие поля и дефолтный радиус.
- `GamePieceTable` — добавить `base` (`JsonField`); `radius` оставить.
- `GamePieceRecord` — геттер базы (`array|null`).
- `GameSceneViewAssembler` — отдавать `base`.
- `GameSceneMapper` — прокинуть `base` в `SceneActor`.

`GameSceneRosterEntry::resolve()` знает сцену: он переводит базу в единицы сцены и считает `radius`; `fields()` только переносит готовые `height`/`base`/`radius` в строку. Купленные уровни для `CharacterBody` берутся из `actual->getSheet()['abilityLevels']`, automatic — из `CharacterRaceAbilityCodes`; валидатор заново не гоняется.

`game_piece.base` — nullable JSON в единицах сцены:

```text
{
  shape: 'ellipse' | 'capsule',
  width: int,       // полная ширина, единицы сцены
  depth: int,       // полная глубина, единицы сцены
  length: int|null, // только capsule, tip-to-tip
  orientation: 'fixed' | 'facing',
  angle: int|null
}
```

Линейные размеры получаются из ипари через `SceneUnits::fromIpari()`. `radius` остаётся производным:

```text
ellipse → radius = max(width, depth) / 2
capsule → radius = length / 2
```

Это совместимый описывающий круг для старого кода. Для гуманоида `{1|0}` он равен текущим `32` единицам при `resolution = 64`, поэтому старые средние персонажи не меняются.

`base` в листе — ипари; в `game_piece.base` — единицы сцены: `SceneUnits::fromIpari()` по каждой оси. `radius` считается по уже переведённым единицам. `SceneActor.base` повторяет форму `game_piece.base` в единицах сцены; без `base` рендер падает на `radius`.

Существующие `game_piece` сами не обновляются: `GameSceneRoster::replace()` (`GameSceneRoster.php:160–182`) и `GameSceneParticipantSync::add()` (`GameSceneParticipantSync.php:187–205`) только добавляют отсутствующие строки. Нужно обновлять `height`/`radius`/`base` у уже существующих фигур при `replace`/`sync` и добавить разовый backfill для сцен, которые не пересохранят. Сравнивать с текущими значениями и писать только при изменении; `updateVersioned` брать с текущей версией фигуры, не трогая `x`, `y`, `facing`, `surfaceLevel`. Иначе старые Швач и Яппи останутся с `radius = 32`, а NPC — с `height = null`.

Файлы:

- `www/mifrial/modules/Roleplay/Game/Service/GameSceneRosterEntry.php`
- `www/mifrial/modules/Roleplay/Game/Service/GameScenePieces.php`
- `www/mifrial/modules/Roleplay/Game/Service/GameSceneRoster.php` — обновление существующих фигур
- `www/mifrial/modules/Roleplay/Game/Service/GameSceneParticipantSync.php` — обновление геометрии
- `www/mifrial/tools/game-piece-geometry-backfill.php` — разовый пересчёт `height`/`radius`/`base` (dry-run/commit)
- `www/mifrial/modules/Roleplay/Game/Table/GamePieceTable.php`
- `www/mifrial/modules/Roleplay/Game/Dto/GamePieceRecord.php`
- `www/mifrial/modules/Roleplay/Game/Service/GameSceneViewAssembler.php`
- `draft-front_1.2ds/src/modules/Roleplay/Game/Dto/Scene/GamePiece.ts`
- `draft-front_1.2ds/src/modules/Roleplay/Game/Dto/Scene/GameSceneActor.ts`
- `draft-front_1.2ds/src/modules/Roleplay/Game/Service/GameSceneMapper.ts`
- `draft-front_1.2ds/src/modules/Roleplay/Scene/Dto/SceneActor.ts`

### 6.5. Рендер высоты и базы

- `SceneActorService.paint()`: `figureHeight = actor.height ?? sceneBodyHeight(resolution)`. `sceneBodyHeight` уже даёт `SCENE_NAVIGATION.bodyHeightIpari = 1.2`; `SCENE_ACTOR.heightIpari = 1.9` удалить.
- `SceneActorService.update()`: пересчитывать `figureHeight`, `radius`, `base` и перерисовывать тень/кольцо/стрелку/подпись, если они изменились. Сейчас `update()` переиспользует `painted.figureHeight`; без этого смена базы/роста у уже нарисованной фигуры не видна до полного пересоздания.
- `GameScenePlacement` fallback выровнять на те же 1.2 ипари через `SceneUnits::BODY_HEIGHT_IPARI`; `GameStrikeLineOfSight::BODY_HEIGHT_IPARI` заменить на эту же константу, чтобы не было двух серверных дефолтов.
- Масштаб набора: `figureHeight / designHeight * packScale`; `offset`/`scale` применять в единицах кадра, как в геометрии набора. Для вида — сначала кадровый override, иначе значение набора.
- Масштаб силуэта: от `figureHeight`, а не от фиксированной высоты.
- Подпись: `labelBottom = offsetY * scale - visualHeight - labelOffset`, где `visualHeight` — видимая высота с учётом `packScale`.
- `drawRing()`: рисовать эллипс/капсулу по `actor.base`; без базы — старый круг по `radius`.
- Стрелка: начинать от границы базы по направлению `facing`; для эллипса — по пересечению луча, для капсулы — по ориентированной границе.
- `SceneStandeeFrame`/`SceneStandeePack` должны нести геометрию (canvas/anchor/designHeight/offset/scale) и per-view override или отдавать её через `SceneStandeeService`; одного `texture` недостаточно.
- `figureKey` в `SceneActorService` включает код набора, вид, тон, отражение, высоту и public id/ревизию кадра: иначе замена кадра с тем же кодом не применится.
- `AppearanceTab` — превью в масштабе тела и базы. Зафиксировать preview resolution (например, 64), чтобы «72 единицы» были единицами сцены, а не пикселями панели; старое `90 px` — устаревшая подпись.
- Первый срез: `SceneCanvas.vue` hit-test, `GameScenePlacementValidator.ts` и Y-границы `PixiSceneRenderer` продолжают использовать `radius`; для эллипса/капсулы это условный описывающий круг до фазы 6.

Файлы:

- `draft-front_1.2ds/src/modules/Roleplay/Scene/Service/SceneActorService.ts`
- `draft-front_1.2ds/src/modules/Roleplay/Scene/Service/SceneStandeeService.ts`
- `draft-front_1.2ds/src/modules/Roleplay/Scene/Dto/SceneStandeePack.ts`
- `draft-front_1.2ds/src/modules/Roleplay/Scene/Dto/SceneActor.ts` — `base`
- `draft-front_1.2ds/src/modules/Roleplay/Scene/Dto/SceneBase.ts` — форма базы для рендера
- `draft-front_1.2ds/src/modules/Roleplay/Scene/Service/PixiSceneRenderer.ts`
- `draft-front_1.2ds/src/modules/Roleplay/Scene/Constant/Scene/SCENE_ACTOR.ts`
- `draft-front_1.2ds/src/modules/Roleplay/Scene/Service/SceneSight.ts` — использовать существующий `sceneBodyHeight`, не вводить третий дефолт
- `www/mifrial/modules/Roleplay/Scene/Service/SceneUnits.php` — общий `BODY_HEIGHT_IPARI`
- `www/mifrial/modules/Roleplay/Game/Service/GameScenePlacement.php` — fallback высоты
- `www/mifrial/modules/Roleplay/Game/Service/GameStrikeLineOfSight.php` — тот же дефолт
- `draft-front_1.2ds/src/modules/Roleplay/Character/Component/Editor/AppearanceTab.vue`

### 6.6. Коллизии и перемещение

Первый срез: использовать производный `radius`, чтобы Швач и Яппи уже проходили в меньшие проёмы. Это меняет поведение, но не требует переписывать геометрию.

Второй срез:

- `Roleplay/Scene/Service/SceneGeometry` (`SceneGeometry`) — пересечения эллипса/капсулы с прямоугольниками, кругами, стенами и проходами.
- `GameScenePlacement` — `outsideBoard`, `overlapsPiece`, `insideOpenPassage`, `insideDeployZone` по базе.
- `GameSceneMovementAction`, `GameMovementBounds` — проверка маршрута по базе.
- `GameSpellSceneArea`, `GameStrikeSceneConditions` — только если действительно нужен footprint цели; сначала зафиксировать, считается ли дистанция center-to-center или edge-to-edge.
- `GameScenePlacementValidator.ts` — та же форма базы для превью перемещения.
- Ориентация капсулы: `facing` или фиксированный угол.

Это отдельная фаза; данные базы к ней уже готовы.

## 7. Модуль `Roleplay/Standee`

### 7.0. Регистрация

Backend:

- `www/mifrial/composer.json` — PSR-4 `Mifrial\Roleplay\Standee\`, `autoload-dev` для тестов, `exclude-from-classmap`;
- `www/mifrial/config/modules.php` — запись в `lazy`;
- `module.config.php` — `container`, `locator`, `setup`, `ports`, `routes`, `events`;
- `Container/StandeeContainer.php`, `Interface/Container/IStandeeContainer.php`;
- `Service/StandeePermissionKeys.php` — `view`, `create`, `edit`, `disable`;
- `Schema/StandeeSchema.php`, `Setup/StandeeModuleSetup.php`, `Setup/SeedStandeeAssetCollectionsStep.php`;
- `php bin/setup.php` — создаёт таблицы и коллекцию ассетов.

Frontend:

- новый модуль `draft-front_1.2ds/src/modules/Roleplay/Standee/`;
- `main.ts` — регистрация API/модуля;
- `modules/Roleplay/routes.ts` — `adminChildren`;
- `init.ts` — `registerPermissionCategory`, `registerAdminSection`, `registerMenuContribution`/`registerMenuItem`, `accessService`;
- `Constant/Permission/STANDEE_PERMISSION_CATEGORY.ts`, `STANDEE_ADMIN_SECTION.ts`, `Constant/Navigation/STANDEES_MENU_ITEM.ts`;
- маршруты админки с `meta.requiresAny: ['standee.view']`.

Без этого класса не загрузятся, маршруты не появятся, а страницы админки будут недоступны.

### 7.1. Таблицы

`standee_pack`:

| Поле | Тип | Смысл |
|---|---|---|
| `id` | `IdField` | Набор. |
| `code` | `StringField(64)`, unique | Стабильный код; неизменяем. |
| `title` | `StringField(120)` | Название в UI. |
| `sort_order` | `IntField`, default `0` | Порядок. |
| `is_active` | `BoolField`, default `false` | Можно рисовать. |
| `is_listed` | `BoolField`, default `false` | Показывать в шаге «Отображение». |
| `canvas_width` | `IntField` | Ширина холста кадра. |
| `canvas_height` | `IntField` | Высота холста. |
| `anchor_x` | `IntField` | Якорь ступней по X. |
| `anchor_y` | `IntField` | Якорь ступней по Y. |
| `design_height` | `IntField` | Высота спрайта, соответствующая росту тела. |
| `offset_x` | `IntField`, default `0` | Сдвиг всего набора, px кадра. |
| `offset_y` | `IntField`, default `0` | Сдвиг всего набора, px кадра. |
| `scale` | `IntField`, default `100` | Масштаб, проценты. |
| `created_at` | `DateTimeField` | Создание. |
| `updated_at` | `DateTimeField` | Обновление. |
| `updated_by` | `UserReferenceField` | Автор правки. |

`standee_pack_frame`:

| Поле | Тип | Смысл |
|---|---|---|
| `id` | `IdField` | Кадр. |
| `pack_id` | `ReferenceField` → `standee_pack`, cascade | Набор. |
| `view` | `StringField(16)` | `front`, `front34`, `side`, `back34`, `back`, `front34Mirror`, `sideMirror`, `back34Mirror`. |
| `asset_id` | `IntField` | `asset_item.id` из `Library/Asset`; FK нет. |
| `offset_x` | `IntField|null` | Переопределение сдвига вида. |
| `offset_y` | `IntField|null` | Переопределение сдвига вида. |
| `scale` | `IntField|null` | Переопределение масштаба вида. |
| `meta` | `JsonField` | Способ сборки: `source`/`prepared`, `reference`, шея, ступни. |

Unique `(pack_id, view)` — через `defineUniqueKeys()` в определении таблицы.

`standee.setFrame`/`standee.replaceFrame` обновляют `standee_pack.updated_at`: по нему и public id кадров фронт инвалидирует кэш.

### 7.2. Файлы кадров

- Коллекция `Library/Asset`: `Roleplay/Standee` / `frames`; создаётся setup-шагом через `IAssetCollections::ensure`.
- Каждый кадр — shared-ассет с `meta: { view, packCode }`; источник истины — `standee_pack_frame`, meta ассета вторична.
- Для чтения использовать `IAssetLookup::findByIds`, расширив ответ `width`/`height` файла: без размеров сервер не отличит кадр 208×200 от произвольного.
- Для создания/замены — порт `AssetHttpService` (`create`/`replaceFile`), а не прямое чтение файлового хранилища. `asset.create` уже требует `scope: shared` и bypass.
- Для замены кадра — `standee.replaceFrame`: принять `filePublicId`, создать/заменить ассет через порт и проверить размеры кадра по геометрии набора. Прямой `asset.replaceFile` не проверяет холст.
- Архивный ассет (`asset.archive`) не должен молча ломать набор: `standee.list/get` пропускают или помечают набор с отсутствующим кадром, админка показывает broken; либо архив кадра запрещается.
- Серверная проверка видит только файл: формат, ширину/высоту, коллекцию и флаг архива. Обрезка альфы, контур и «фигура целиком» проверяются в браузере/CLI; сервер их не восстанавливает.
- В v1 управляют только bypass-админы; это ограничение `Library/Asset`, а не Standee. Делегирование — отдельная задача с серверной загрузкой.

### 7.3. API

Игрок:

- `standee.list` — активные наборы: `code`, `title`, `listed`, `geometry` (canvas/anchor/designHeight/offset/scale), `views` (`view → { publicId, offsetX?, offsetY?, scale? }`), `preview` (public id переднего кадра), `revision` (`updated_at` + все public id). Доступ — аутентифицированный актор, без специального ключа.

Админ:

- `standee.findPage` — список с фильтрами.
- `standee.get` — полный вид набора.
- `standee.create` — `code`, `title`.
- `standee.update` — `title`, `sortOrder`, `isActive`, `isListed`, геометрия.
- `standee.setFrame` — `packId`, `view`, `assetId`, nullable geometry.
- `standee.replaceFrame` — `packId`, `view`, `filePublicId`; создаёт/заменяет shared-ассет через `AssetHttpService` и проверяет размеры/геометрию.
- `standee.setListed` — снять/вернуть в выбор (`is_listed`), не трогая рендер.
- `standee.disable` — `is_active = false` и `is_listed = false`; старые листы падают в силуэт. Строку не удалять.

Права: `standee.view`, `standee.create`, `standee.edit`, `standee.disable` (`StandeePermissionKeys`).

Валидация:

- code: slug, неизменяем после создания;
- title: непустой;
- для `is_active = true` обязательны только пять базовых видов; зеркальные кадры опциональны и при наличии проходят ту же проверку ассета, но не делают набор неполным;
- asset существует, не архивен, shared, из коллекции `Roleplay/Standee:frames`; ширина/высота файла доступны через расширенный `IAssetLookup`;
- canvas/anchor/designHeight в допустимых пределах; `design_height > 0`, якорь внутри холста;
- для `prepared` — все загруженные кадры (обязательные и зеркальные) одного размера; обрезку альфы проверяет браузер/CLI, сервер видит только размеры файла;
- `scale` 25–400; `offset` −64…64;
- `is_listed` только при `is_active` и полном наборе.

### 7.4. Каталог и сцена

- Новый фронтовый store `standeeCatalog`: загружает `standee.list`, кэширует с `revision`, отдаёт `packs`; при смене ревизии сбрасывает кэш.
- `SceneStandeeService` больше не импортирует `SCENE_STANDEE_PACKS`; получает каталог и грузит текстуры по `fileApi.getViewUrl(publicId)`.
- Ключ кэша текстуры — `code:view:publicId` (или `code:view:revision`), а не только `code:view`; `load()` перезагружает кадр при смене public id. `figureKey` актора тоже включает public id/ревизию. Иначе `asset.replaceFile`/`standee.replaceFrame` не виден на карте.
- `SceneActorService` использует геометрию набора:
  - canvas/anchor — из набора;
  - `designHeight` — из набора;
  - `offset`/`scale` — сначала per-view override кадра, иначе значение набора;
  - при отсутствии каталога/кадра/ассета — силуэт.
- `SceneStandeeFrame`/`SceneStandeePack` несут геометрию и per-view override; `SceneActorService` не читает `SCENE_STANDEE_GEOMETRY`. Форма: pack — `code`, `geometry`, `views: Record<View, SceneStandeeFrame>`; frame — `publicId`, `texture`, `offsetX/offsetY/scale` (nullable).
- `CharacterAppearanceService` проверяет только форму значения; наличие кода проверяет каталог.
- `AppearanceTab` показывает загрузку/пустое состояние/ошибку; карточки берут title из API, а preview — `fileApi.getViewUrl(publicId)`.
- Старые листы с `packCode` работают, пока набор активен; снятый с выбора набор продолжает рисоваться; отключённый — силуэт.
- Архивный/пропавший ассет кадра не ломает карту: кадр отсутствует, набор помечается broken в админке.

### 7.5. Админка

Страницы:

- `/admin/standees` — список наборов;
- `/admin/standees/:id` — редактор.

Модуль админки регистрируется в `main.ts`, `modules/Roleplay/routes.ts` (`adminChildren`) и `init.ts` (`registerPermissionCategory`, `registerAdminSection`, `registerMenuContribution`). Доступ — `meta.requiresAny: ['standee.view']`; без записи в admin sections и меню страница не появится в меню и `isAdmin` её не пустит.

Редактор:

- code (только при создании) и title;
- статусы `is_active`, `is_listed`;
- пять обязательных слотов кадров и три опциональных зеркальных с раскадровкой;
- загрузка:
  - «Из исходников» — нормализация в браузере;
  - «Готовые кадры» — проверка и сохранение как есть;
- нормализованный PNG грузится через `fileApi` и `asset.create`/`standee.replaceFrame`; исходный файл не сохраняется;
- превью в масштабе карты: кольцо/эллипс базы, тень, подпись;
- колесо восьми направлений;
- ползунки `offsetX/offsetY/scale`;
- переключатель «свой сдвиг для вида»;
- кнопки «Опубликовать», «Снять с выбора», «Отключить».

Превью должно использовать общий сервис геометрии базы/кадра и, где возможно, тот же `SceneActorService` в тонкой Pixi-обёртке, а не отдельную CSS-аппроксимацию. Полный рендерер сцены для админки не обязателен; важнее, чтобы масштаб, якорь и база считались тем же кодом, что на карте. Зафиксировать preview resolution (например, 64), иначе «высота в единицах сцены» будет зависеть от размера панели.

Импорт текущего набора без ручной загрузки — `php www/mifrial/tools/standee-import.php --pack=dragonborn --owner=1 --commit`. Скрипт берёт готовые кадры из `draft-front_1.2ds/src/assets/standee/<pack>`, заводит файлы и ассеты, пишет геометрию и публикует набор.

Профили базы в превью:

- гуманоид `{1|0} × {1|0}`;
- малая база `{1|-1} × {1|-1}`;
- паук — эллипс;
- волк — капсула вдоль `facing`.

### 7.6. Нормализация кадров

Новый TS-сервис `StandeeFrameNormalizer`.

Режим `source`:

- trim по альфа-каналу;
- reference mode: `neck` | `bbox` | `manual`;
- масштаб: шея→ступни `144 px` для гуманоида; для `bbox`/`manual` — по выбранной опоре;
- якорь ступней;
- контур `1 px` в файле;
- общий холст для обязательных и выбранных зеркальных видов.

Режим `prepared`:

- не trim, не добавлять контур, не менять масштаб;
- проверить, что все загруженные кадры имеют один холст и якорь в допустимых пределах; обрезку альфы проверяет браузер/CLI, сервер видит только размеры файла;
- сохранить кадры как есть.

`designHeight` — измеренная высота видимой фигуры в общем холсте, а не жёсткие `180 px`. `180` — только дефолт для уже собранного `dragonborn`/человеческого референса; для нестандартных существ админка считает и сохраняет фактическую высоту.

Чистые функции (границы, ширины строк, шея, ступни, масштаб, prepared-валидация) тестируются на синтетических альфа-массивах; canvas-часть проверяется вручную в админке.

Серверная граница валидации — файл, его ширина/высота, коллекция и флаг архива. Проверка альфы, контура и «фигура не обрезана» остаётся в браузере/CLI; если понадобится серверная, это отдельная задача с GD/Imagick.

CLI-пайплайн `tools/standee/build_frames.py` остаётся для массовой сборки и подготовки готовых кадров. README дополняется режимом «готовые кадры».

## 8. Изменения Character/Scene

### Character

- убрать `CHARACTER_APPEARANCE_PACKS` как статический каталог;
- `CharacterAppearanceService` — форма значения и fallback, без проверки кода по массиву;
- `AppearanceTab` — загрузка каталога, превью по росту/базе, карточки наборов, состояния загрузки/ошибки;
- `EditorStageNav.vue` — название набора из каталога, не из `CHARACTER_APPEARANCE_PACKS`;
- `sheet.height` остаётся; `sheet.body` несёт только `base` и сохраняется в листе, как `sheet.height`;
- `CharacterSectionMask`/`CharacterSheetDocument` — `body`, как `height`, есть в полном/сохранённом листе, но не в секционном снимке; в `expectedSheet`/`CharacterSaveKeys` не добавляется, пока полная сверка не поддерживает `height`;
- мок-API — отдавать тестовый набор и геометрию;
- `CharacterVersion`/`CharacterBuild` не получают новых обязательных полей; `appearance` уже есть.

### Scene

- `SCENE_STANDEE_PACKS` удаляется после миграции;
- `SceneStandeeService` получает каталог и public id кадров; ключ кэша включает public id/ревизию;
- `SceneActorService` использует высоту тела, базу и геометрию набора;
- `PixiSceneRenderer` preload ждёт загрузки `standeeCatalog`, иначе активные наборы не попадут в `SceneStandeeService.load()`;
- `Game/__tests__/Constant/standeePacks.test.ts` — заменить проверку статических каталогов на проверку `standee.list`/DTO;
- `Scene/Mock/mockSceneFixtures.ts`, `Game/Mock/mockGameSceneApi.ts` — акторы с `height`/`base`, чтобы превью и тесты видели базу;
- тесты секторов, зеркала, выбора кадра, fallback, кэша и геометрии обновляются.

### Game

- `GameSceneRosterEntry` — рост и база для персонажей и НПС; NPC читает `version.sheet` (`height`, `body.base`); `fields()` пишет `base` и `radius`;
- `GameScenePieces` — `base` и производный `radius`; для NPC — из сохранённого sheet, для объектов/декора — без изменений;
- `GameSceneRoster`/`GameSceneParticipantSync` — обновлять геометрию существующих фигур;
- `GameSceneViewAssembler`/`GameSceneMapper` — `base` во фронт;
- `GameScenePlacement` — первый срез через производный радиус, затем точные формы; fallback высоты 1.2 ипари (`SceneUnits::BODY_HEIGHT_IPARI`);
- `GAME_PIECE_TINTS` остаётся fallback для фигур без `appearance` (старые строки, объекты, декор); у персонажа/НПС с внешностью цвет берётся из неё.

## 9. Документация

- новая карточка модуля `docs/tr/module-map/Roleplay/Standee.md` (генерируется `composer maps`);
- `docs/tr/character-system.md` — тело, рост, база, черты; `sheet.height` vs `sheet.body`;
- `docs/tr/scene-renderer.md` — высота модельки, база, геометрия набора, кэш кадров;
- `docs/tr/rule-system.md` — `base_size_delta` в манифесте спеки;
- `docs/tr/decisions.md` — решение о разделении тела, базы и внешности; решение о data-driven каталоге наборов; единый дефолт высоты;
- `tools/standee/README.md` — админка, режим «готовые кадры», CLI-пайплайн;
- `docs/tr/TR.md` — ссылка на новый модуль/план;
- `docs/tr/module-map/index.md`, `docs/tr/module-map.json` — перегенерировать;
- `tools/doc-index/generate.php` — добавить slug `standee => Roleplay/Standee`, если появятся документы `standee-*`.

## 10. Миграции и совместимость

### Правила

- миграция `www/mifrial/tools/rule-migrate-128.php` от ревизии 127 (`--space=13 --from=127`), сначала dry-run, затем publish;
- добавить `base` в `body_plan humanoid` (гуманоидная база `{1|0} × {1|0}`);
- добавить черту `small-base`: в PHP-спеке `type: trait`, `zones: {os: {kind: 'array', levels_cost: [1]}}`, `base_size_delta: -1`; в мок-правилах — helper `osCost(1)` и `catalogSection: 'abilities-innate-individual'` на уровне `Rule`, а не в `spec`;
- разместить `small-base` в каталоге `abilities-innate-individual` следующим свободным порядком; `catalogSection` — не поле спеки;
- добавить автоматические ссылки у `groghaar-shvach` и `yappi`; у Яппи уже есть `small-step`, у Швача его нет — `small-base` от этого не зависит и не дублирует шаг;
- перед публикацией — `composer manifest` и `manifest-check`: `RuleRevisionSpecGuard` не пропустит `base_size_delta` без манифеста;
- старые листы получают базу при чтении/сохранении, отдельных записей не требуется.

### Игра

- `game_piece.base` — nullable JSON; при отсутствии рендер строит круг из `radius`;
- `game_piece.radius` — производный;
- новые и обновлённые фигуры получают `height`/`radius`/`base` из листа;
- backfill `tools/game-piece-geometry-backfill.php` без `--commit` — dry-run, с `--commit` пишет только отличающиеся `height`/`radius`/`base`; нечитаемый лист пропускается;
- существующие фигуры обновляются при `setRoster`/`sync`; для сцен, которые не пересохранят, — тот же backfill, иначе сохранение состава само по себе их не меняет;
- старые фигуры с `height` рисуются в масштабе листа;
- фигуры без `height` используют единый дефолт 1.2 ипари (`SCENE_NAVIGATION.bodyHeightIpari`/`sceneBodyHeight` на фронте, `SceneUnits::BODY_HEIGHT_IPARI` на сервере), а не 1.9;
- NPC берут рост/базу из сохранённого `version.sheet` (`sheet.height`, `sheet.body.base`), при отсутствии — дефолт;
- `php bin/setup.php` создаёт колонку `base` и таблицы Standee.

### Наборы кадров

- текущий `dragonborn` импортируется через админку из `var/standee-src/dragonborn` или готовыми кадрами;
- старые `packCode` остаются валидными;
- после импорта статические импорты удаляются;
- на один переходный период можно оставить статический `dragonborn` как fallback;
- замена кадра обновляет `standee_pack.updated_at`, front сбрасывает `standeeCatalog` и текстуры по `revision`/public id.

## 11. Тесты и гейты

### PHP

- `BodyPlanSpecTest`: база читается, наследуется, отсутствие даёт гуманоидный дефолт; валидация shape/осей.
- `CharacterBodyTest` (новый): `{1|0}`; `small-base -1` → `{1|-1}`; несколько черт; не-гуманоидная база; черта предложена, но не куплена — база не меняется.
- `CharacterLiveComputeTest` (расширить): `sheet.height` и `sheet.body.base`; отсутствие дублирующего `sheet.body.height`.
- Полные снимки листа в `CharacterActualMutationMysqlTest` и game-тестах обновить: `sheet.body` появится рядом с `height`.
- `CharacterSectionMaskTest`: `body` ведёт себя как `height` — есть в полном листе, нет в секционном снимке.
- `GameScenePieceMysqlTest` (расширить): рост и база персонажа и НПС; NPC из `version.sheet`; `base` и производный `radius`; повторный `setRoster` обновляет существующую фигуру.
- `GameSceneHttpMysqlTest` (расширить): `base` в JSON фигуры; старый круг не сломан.
- `Standee` unit/MySQL/HTTP: CRUD, права, code immutable, пять обязательных и три опциональных зеркальных вида, asset validation, `setListed`/`disable`, `replaceFrame`, `standee.list`, архивный ассет, размеры кадра.
- Размещение с малой базой — в `GameScenePieceMysqlTest`: проходит меньший проём.
- `RuleValidationService`/`BodyPlanEditor` (front, если есть компонентные тесты): форма базы.

### Frontend

- `bodyContextService.test.ts`: база, дельта, независимость шага, purchased vs automatic.
- `standeeCatalog.test.ts`: загрузка, кэш, ревизия, активные/снятые/отключённые.
- `characterAppearanceService.test.ts`: fallback при неизвестном коде; тест не должен импортировать статический `CHARACTER_APPEARANCE_PACKS`.
- `sceneStandeeService.test.ts`: выбор кадра, зеркало, приоритет зеркального кадра и фолбэк на зеркало, отсутствие каталога, перезагрузка при смене public id.
- `SceneActorService.test.ts`: высота, fallback 1.2, база, сдвиг, подпись, геометрия набора.
- `standeeFrameNormalizer.test.ts`: чистые функции `source` и `prepared`.
- `AppearanceTab` — загрузка/ошибка/карточки (если есть компонентные тесты).

### Гейты

- `composer manifest` / `composer manifest-check`;
- `php bin/setup.php` (новая колонка и таблицы);
- `composer stan`;
- `composer test:unit`;
- точечные MySQL/HTTP-тесты;
- `npx vue-tsc --noEmit`;
- `npm run lint`;
- `npx vitest run` по затронутым модулям, затем полный фронт-прогон;
- `composer docs-check`, `composer maps-check`;
- полный `bash tools/test-full.sh` — после ручной проверки и подтверждения.

`tools/test-full.sh` не запускает `manifest-check`, `docs-check` и `maps-check`; их нужно прогнать отдельно.

## 12. Порядок работ

### Фаза 0. Фикстуры и термины

- зафиксировать `humanoid` базу `{1|0} × {1|0}`;
- зафиксировать `small-base -1`;
- подготовить профили базы для превью: гуманоид, малая, паук, волк;
- проверить `small-step`: у Яппи он уже automatic, у Швача его нет; `small-base` не требует `small-step` и не дублирует его.

### Фаза 1. Тело и база (PHP + TS)

- `config/ability-spec-manifest.json` + `composer manifest`; `BodyBaseSpec`, `BodyPlanSpec`, `base_size_delta`;
- `small-base` в мок-правилах и миграции 128;
- `CharacterBody` + `sheet.body.base`; `CharacterSectionMask`/`CharacterSheetDocument`;
- `GameSceneRosterEntry::fields()` с `base`/`radius`; `game_piece.base`; `GameScenePieces` для NPC; обновление существующих фигур и backfill;
- `BodyPlanEditor`/`BodyPlanService`/`RuleValidationService` на фронте;
- тесты.

### Фаза 2. Высота и база в рендере

- `SceneActor.height` использовать для масштаба; единый fallback 1.2;
- `SceneActorService.update()` пересчитывает высоту/радиус/базу;
- `SceneActor.base` и рисование эллипса/капсулы;
- `SceneStandeePack`/`SceneStandeeFrame` с геометрией и per-view override;
- подпись и стрелка от высоты/базы;
- `AppearanceTab` — превью по телу;
- тесты.

### Фаза 3. Backend `Roleplay/Standee`

- модуль, регистрация в `composer.json`/`config/modules.php`, `module.config.php`, `Schema`, `Setup`;
- таблицы, репозитории, сервисы, actions, routes; `StandeePermissionKeys`;
- расширить `IAssetLookup` полями `width`/`height`; создание/замена ассета через `AssetHttpService`;
- коллекция `Roleplay/Standee:frames` + seed-шаг;
- `standee.list` и админские действия;
- тесты.

### Фаза 4. Frontend-каталог и сцена

- store `standeeCatalog` с ревизией;
- `SceneStandeeService` на API, cache key по public id и `figureKey` по ревизии;
- `CharacterAppearanceService`/`AppearanceTab` на API, preview через `fileApi.getViewUrl(publicId)`;
- удаление статических каталогов после проверки;
- тесты.

### Фаза 5. Админка

- список и редактор;
- пять обязательных и три опциональных зеркальных слота, нормализация `source`/`prepared`;
- превью с базой, кольцом, тенью и подписью;
- ползунки и per-view override;
- публикация/снятие/отключение;
- импорт `dragonborn`.

### Фаза 6. Точные коллизии

- эллипс/капсула в `Roleplay/Scene/Service/SceneGeometry`;
- размещение, движение, проёмы, зоны;
- заклинания и удары только там, где действительно нужен footprint;
- тесты.

### Фаза 7. Полировка

- `AppearanceTab`: карточки, палитра, состояния, рейл;
- админка: подсказки, лимиты, пустые состояния;
- README и карта модулей.

## 13. Критерии приёмки

- Новый набор добавляется через админку: пять обязательных PNG (и до трёх зеркальных при асимметричной экипировке), превью, сохранение; код не меняется. Зеркальный сектор берёт отдельный кадр без отражения, иначе зеркалит базовый.
- Один кадр заменяется без пересборки персонажа; после обновления карта показывает новый кадр без ручного сброса кэша.
- `dragonborn` импортирован; старые листы с этим кодом работают.
- Средний гуманоид имеет базу `{1|0} × {1|0}` и высоту из листа (~72 единицы при resolution 64).
- Швач и Яппи имеют базу `{1|-1} × {1|-1}` через `small-base`, в том числе на уже существующих фигурах после обновления/backfill; при resolution 64 их `game_piece.radius` = 16, а не 32.
  - Миграция 128 не переписывает старые ревизии: игра и её NPC должны быть переведены на 128. В активной сессии смена ревизии запрещена, поэтому Швач на 127 остаётся с базой `{1|0}` — это ожидаемо, а не ошибка рендера.
- Рост модельки меняется от роста листа; подпись не отрывается.
- Сдвиг набора и вида работает; фигура не висит над базой.
- Неизвестный/снятый/отключённый набор не ломает карту: рисуется силуэт.
- Модуль `Roleplay/Standee` загружается после `bin/setup.php`; админка доступна по `standee.view`.
- `sheet.height` не дублируется в `sheet.body`; `body` есть в полном/сохранённом листе, но не в секционном снимке; NPC читает `sheet.body.base`.
- `game_piece.base` и производный `radius` меняются вместе с базой; старый круг без `base` всё ещё рисуется.
- Все тесты и гейты зелёные; полный прогон — после ручной проверки.

## 14. Открытые вопросы и риски

- **`bodySize`/объём.** В коде нет явной категории размера тела. В план не вводим фиктивное поле: база задаётся `body_plan` и чертами. Если категория появится, она будет отдельным полем листа и не будет выводиться из базы.
- **Точные коллизии.** Эллипс/капсула — отдельная фаза; до неё используется производный круг. Это осознанный компромисс, а не забытый хвост.
- **Нормализация в браузере.** Алгоритм живёт в TS; сервер проверяет файл, ширину/высоту и коллекцию, но не альфу и контур. Если понадобится серверная проверка, это отдельная задача с GD/Imagick.
- **Общие ассеты.** В v1 управляют только bypass-админы. Делегирование потребует серверной загрузки внутри Standee.
- **Размеры ассета.** `IAssetLookup` сейчас не отдаёт `width`/`height`; без расширения серверная проверка кадра сведётся к «файл существует». Поля уже есть в `AssetViewAssembler`, расширение обратно совместимо.
- **Код набора.** Похожие коды (`dragonborn` / `draconid`) — ошибка контента; проверка unique и неизменяемости обязательна.
- **Старые фигуры.** `game_piece.base` nullable; без обновления рендер использует круг из `radius`, старые Швач и Яппи остаются с `radius = 32`, NPC — с `height = null`. Нужен update при `setRoster`/`sync` и разовый `tools/game-piece-geometry-backfill.php`; одного «пересоздания сцены» недостаточно. `GameSceneRosterEntry::fields()` должен писать `radius`, иначе обновление `base` не уменьшит проходимость.
- **Кэш кадров.** `SceneStandeeService` не должен кэшировать только по `code:view`: замена файла с тем же кодом не будет видна. Ключ — public id/ревизия; `figureKey` актора тоже должен включать ревизию.
- **Обновление актора.** `SceneActorService.update()` сейчас переиспользует `painted.figureHeight`; без пересчёта высоты/радиуса/базы смена листа не видна до пересоздания узла.
- **Архив ассетов.** У `standee_pack_frame.asset_id` нет FK; `asset.archive` может молча сломать набор. Нужна проверка в `standee.list/get` или запрет архива для кадров.
- **Манифест.** `base_size_delta` без `config/ability-spec-manifest.json` не пройдёт `RuleRevisionSpecGuard`; `manifest-check` обязателен.
- **Единый дефолт высоты.** 1.9 в рендере, 1.2 в обзоре и 1.0 в размещении — это три разные модели. После среза должен остаться один дефолт 1.2 ипари: фронт `sceneBodyHeight`, сервер `SceneUnits::BODY_HEIGHT_IPARI`.
- **`sheet.body`.** Рост остаётся в `sheet.height`; `sheet.body` — только база и сохраняется в листе, как `height`. Иначе NPC не прочитает базу из `version.sheet`; из секционного снимка и `expectedSheet`/`CharacterSaveKeys` он исключён так же, как `height` (полная сверка `expectedSheet` сейчас и без `body` неполная).
- **`base_size_delta`.** Считать по automatic + purchased, не по всему каталогу расы; иначе любая раса, предлагающая черту, уменьшит базу всем. `GameStrikeMovement` сейчас использует `racialAbilityCodes` и требует того же исправления.
- **Каталог `small-base`.** `catalogSection` — placement каталога, не поле спеки; в PHP-миграции его задаёт снимок `RuleSpaceCatalog`, в моке — поле `Rule`. Смешивать нельзя.
- **`GAME_PIECE_TINTS`.** Полностью убирать цвета персонажа/НПС нельзя: старые фигуры без `appearance` рисуются по `tint`; остаётся fallback.
- **Паук/волк.** Их базы — отдельные `body_plan` (эллипс/капсула), а не частные ветки в рендере. Если появится произвольный полигон, это следующий тип формы.
- **SSE.** Смена набора не рассылается событием; игрок увидит после обновления сцены/каталога. Это допустимо для админского действия, но кэш фронта должен сбрасываться по ревизии.
