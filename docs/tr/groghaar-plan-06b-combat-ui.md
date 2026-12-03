# G4b — Даргран Блют: интерфейс боя

**Статус:** ~СДЕЛАНО~ — PHP-проекция, исправление потолка `x`, выбор кодов в окне действия и блок попутчиков на боевом листе готовы 2026-12-03; ручная проверка в интерфейсе — за пользователем.
**Реализация:** ~PHP~ (проекция попутчиков в составе боя, исправление потолка `x`), ~VUE~ (DTO, контекст боя, выбор кодов при активации, блок попутчиков на боевом листе), ~МОК~ (моки боя и тесты).
**Опираться на:** ~PHP~ (`GameConcomitant`, `GameConcomitantActions`, `GameConcomitantProjection`, `GameProjections`, `GameProjectionPortFactory`, `GameResourceLimit`, `GameStrikeSheets`), ~VUE~ (`ActionLaunchDialog.vue`, `CombatCardPanel.vue`, `GameCombatPanel.vue`, `useGameCombatPanel.ts`, `GamePhpBattleContext`, `GameBattleSheets`, `formatStateEffectsService`, `raceSpecService`), ~МОК~ (`mockLineageImport.ts`), ~НЕ ОСНОВА~ ([AI.md](<../rule/race/draconic/groghaar/[AI] Дракониды/AI.md>) — сырьё, старые «Следы драконьей родословной»).

## 1. Цель и границы

Сделать Даргран Блют играбельным в интерфейсе: при объявлении выбрать эффекты родословной, в бою видеть, сколько ОД уже набрано и сколько нужно, и какие коды выбраны.

**Входит:**

- проекция живых попутчиков в `game.getBattleSheets` в готовом для UI виде (`actionCode`, `progress`, `required`, `kind`, `codes`);
- исправление потолка выбора кодов: `x` берётся из разрешённых параметров карточки (автоматическая ссылка вида, затем дефолт спеки), а не только из `default` спеки;
- TS DTO попутчика и поля `concomitant` в `GameBattleSheets` и итоге действия;
- контекст боя хранит попутчиков по ключам акторов и обновляет их из `getBattleSheets` и итога объявления;
- в окне действия:
  - выбор кодов каталога `effects_by_code` для каждого `apply_state.choices`, с потолком `x` и подписями из эффектов состояния;
  - запрет повторного объявления уже живого попутчика;
  - показ «набрано / требуется», пока попутчик жив;
- на боевом листе — секция «Сопутствующие действия»: имя карточки, счётчик, выбранные коды;
- моки и тесты.

**Не входит:**

- резолверы `lineage_access`/`lineage_modify`, расовые белые списки и реальный `x = 2` у аргхата — G7; интерфейс читает то, что уже разрешено моделью;
- изменение цены, цели и завершения — G4a;
- счётчик в строке инициативы: счётчик и список живут на боевом листе, как записано в дорожной карте;
- отдельный экран истории попутчиков; после завершения остаётся только наложенное состояние.

## 2. Решения

- **R1. Проекция, а не внутренняя форма.** UI не читает `action_progress` напрямую: `game.getBattleSheets` отдаёт карту по ключам акторов `kind:id` → `{riders: [{actionCode, progress, required, kind, codes}]}`. Внутренние поля попутчика (`target`, `parameters`, `state_parameters`, `round`) остаются серверными.
- **R2. `required` считает сервер.** Для `points` это сумма карточки, для `turn` — `count × живой лимит` ресурса. Лимит берётся из уже собранных листов боя, без повторного чтения снапшотов: проекция получает листы, собранные `GameProjections::battleSheets`, и считает лимит через `GameResourceLimit` по срезу владельца листа.
- **R3. `x` — из разрешённых параметров.** Потолок выбора кодов в рантайме и в UI = значение параметра-потолка из автоматической ссылки вида, иначе `default` спеки. Это исправляет G4a, где брался только `default` спеки и аргхат не смог бы выбрать два кода.
- **R4. Один DTO попутчика.** `ConcomitantRider` — общий для проекции боя и итога объявления. `codes` — выбранные коды каталога, `kind` — `points | turn | null` (неизвестная цель не ломает отображение).
- **R5. Выбор кодов — часть объявления.** Коды передаются в `context.stateParameters` команды `game.runAction` (`phase: declare`, `kind: action`). Пустой выбор сервер отвергает, поэтому кнопка «Выполнить» неактивна, пока не выбрано от 1 до `x` кодов.
- **R6. Подписи кодов — из эффектов состояния.** Отдельных названий у кодов каталога нет: пункт списка подписывается `formatStateEffectsService.stateEffectLabel` по эффектам кода. Это не заводит второй источник текста.
- **R7. Повторное объявление блокируется в UI, но истина — сервер.** Если у актора уже есть попутчик этой карточки, пункт действия помечается занятым и недоступен; серверный отказ остаётся последней линией.
- **R8. Обновление прогресса — из существующих перечитываний.** После объявления берём `concomitant.riders` из итога действия; после удара, каста и доплаты — из следующего `getBattleSheets`, который панель и так запрашивает при `overlay-changed`. Новых событий и поллинга нет.
- **R9. `game.detail` больше не отдаёт сырой `actionProgress`.** Сырая карта попутчиков была временной проекцией G4a; единственный потребитель — интерфейс боя, он читает готовую форму из `game.getBattleSheets`. Это убирает две разные формы одного состояния.

## 3. Контракты

### 3.1. `game.getBattleSheets`

К ответу добавляется поле:

```json
{
  "concomitant": {
    "character:12": {
      "riders": [
        {
          "actionCode": "dragon-blood",
          "progress": 2,
          "required": 2,
          "kind": "points",
          "codes": ["lineage-strength"]
        }
      ]
    }
  }
}
```

Правила:

- ключ — `kind:id` актора, как в `actionDebt` и `processSessions`;
- акторы без попутчиков отсутствуют;
- `required` для `turn` считается по лимиту из листа этого же ответа;
- если листа актора в ответе нет, `required` для `turn` равен 0 (попутчик всё равно показывается), для `points` — сумма карточки;
- порядок попутчиков — по коду действия: JSON-колонка MySQL сортирует ключи объекта, поэтому проекция сортирует явно и не обещает порядок объявления.

### 3.2. TS

- `ConcomitantRider` в `Game/Dto/ConcomitantRider.ts`;
- `GameBattleSheets.concomitant?: Record<string, { riders: ConcomitantRider[] }>`;
- `GamePhpRunActionResult.concomitant?: { declared: string | null; riders: ConcomitantRider[] } | null`;
- `GamePhpBattleContext`:
  - `concomitantByKey: Record<string, ConcomitantRider[]>`;
  - `rememberConcomitant(map)`, `rememberRiders(key, riders)`, `ridersOf(key)`;
  - `clear()` очищает карту.
- `GameCombatPanelModel.concomitantByKey: Record<string, ConcomitantRider[]>`;
- `useGameCombatPanel.applyBattleSheets` переносит `payload.concomitant` в контекст и модель.

### 3.3. Окно действия

- Новый сервис `ActionStateChoicesService`:
  - вход: правило действия, правила ревизии, `raceRuleCode`, уровень способности;
  - выход: `{ stateCode, stateName, parameterCode, maxChoices, options: [{code, label}] }[]`;
  - источник каталога — `state.effects_by_code`, потолок — `min(x, state.parameters[codes].max_choices)`, `x` — из автоматической ссылки вида, иначе `default`;
  - подпись пункта — эффекты кода одной строкой; пустой каталог даёт пустой список и предупреждение в окне.
- `ActionLaunchDialog`:
  - секция «Эффекты» для каждого `apply_state.choices` с чекбоксами и подсказкой «выберите до N»;
  - выбор ограничивается `maxChoices`; лишние чекбоксы блокируются;
  - кнопка «Выполнить» неактивна без выбора;
  - `stateParameters` уходят в `applyDeclaredAction` → `context.stateParameters`;
  - при живом попутчике карточка в списке недоступна, под ней — «набрано X из Y».

### 3.4. Боевой лист

- `CombatCardPanel` получает `concomitantRiders: ConcomitantRider[]`;
- между состояниями и процессами — секция «Сопутствующие действия»:
  - имя карточки по `actionCode` из правил ревизии (fallback — код);
  - счётчик `progress / required` (при `required = 0` — «набрано X»);
  - выбранные коды с подписями из каталога состояния;
  - пустая секция не рисуется.
- `GameCombatPanel` передаёт попутчиков выбранной карточки из модели.

## 4. Работы по слоям

### 4.1. PHP

1. `GameConcomitantProjection` — чистое чтение: карта попутчиков → `concomitant` по ключам, лимит из переданных листов.
2. `GameProjections::battleSheets` добавляет `concomitant` и передаёт индекс листов `kind:id` → строка.
3. `GameProjectionPortFactory` собирает проекцию из `GameStrikeRules` и `GameStrikeSheets`.
4. `GameViewAssembler::battleOf` убирает `actionProgress`.
5. `GameConcomitantActions::assertStateParameters` получает разрешённые параметры (`x`) и использует их как потолок; `declare` передаёт `purchaseParameters`.
6. Тесты: юнит на проекцию (points/turn, отсутствующий лист, пустая карта) и MySQL-сценарий с `x = 2` из автоматической ссылки (два кода принимаются, три — нет).

### 4.2. Vue

1. DTO и контекст боя (§3.2).
2. `ActionStateChoicesService` + тесты.
3. `ActionLaunchDialog`: секция выбора, `stateParameters`, блокировка повторного объявления, счётчик.
4. `CombatCardPanel`: секция попутчиков, подписи, тесты чистых помощников (если выносятся).
5. `GameCombatPanel` и `useGameCombatPanel`: протяжка модели.
6. Моки: `mockLineageImport` уже содержит карточку; добавить в мок боя попутчика для отображения и в мок итога — `concomitant.riders`.

### 4.3. Документация

- эта карточка, `groghaar-roadmap.md` (статус G4b и журнал);
- `groghaar-plan-06-lineage-runtime.md`: поправка о том, что `game.detail` больше не отдаёт сырой прогресс, а UI читает `game.getBattleSheets.concomitant`.

## 5. Тесты и гейт

- PHP: `composer stan`, `composer test:unit`, новый MySQL-тест проекции и `x = 2`;
- фронт: `npx vitest run` по затронутым модулям, `vue-tsc`, eslint, prettier;
- карты: `composer maps`, `composer maps-check`, `composer docs-check`;
- полный прогон `bash tools/test-full.sh` — только после ручной проверки и явной просьбы.

## 6. Ручная проверка

1. В бою открыть действие «Даргран Блют»: появляется список эффектов родословной, без выбора кнопка неактивна.
2. Выбрать «Сила» и объявить: в бою на листе появляется «Даргран Блют 0 / 2», карточка помечена занятой.
3. Потратить 2 ОД ударом или действием: счётчик становится «2 / 2», затем появляется состояние родословной с выбранным кодом и откат.
4. Пока откат активен, карточка недоступна с серверной причиной.
5. После конца боя попутчики исчезают вместе с боем.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-12-03 | План написан после закрытия G4a; серверная форма прогресса для UI, исправление потолка `x`, выбор кодов и блок попутчиков на боевом листе. |
| 2026-12-03 | Реализовано: `game.getBattleSheets.concomitant` с `required` по живому лимиту, сырой `actionProgress` убран из `game.detail`, потолок `x` из разрешённых параметров, TS DTO/контекст, выбор кодов при активации, секция попутчиков на боевом листе. PHP unit 1699; `GameConcomitantMysqlTest` 3/162 (два кода при `x = 2`, `points`/`turn`, частичный кредит, снятие); фронт Game 179 файлов / 1167 тестов, Rule+Character+Game 320/2423, `vue-tsc`, eslint, prettier — чисто. |
