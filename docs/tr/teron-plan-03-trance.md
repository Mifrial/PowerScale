# T2 — Эльфийский транс

**Статус:** ~СДЕЛАНО~, 2026-11-26 — ревизия 86 опубликована (space 13, head 86). Решения Q54–Q61 реализованы в PHP, TS и моках; миграция 86 добавила состояние, процесс, служебные карточки, три дочерние проверки и признаки `pain`/`emotion`/`desire`/`fear`.
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — процесс, состояние, scope по признакам проверки, `aggregation: set`, служебные карточки шагов, cleanup `close_state_codes`, три дочерние проверки воли и миграция 86.
**Опираться на:** ~PHP~ (`ProcessSpec`/`ProcessStep`, `GameProcessPrepare`/`GameProcessComplete`/`GameProcesses`, `GameActionPerformSteps`, `GameCardAvailability`, `GameActionStates`, `GameStrikeSheets`/`GameStrikeSheetWrites`, `StateSpec`/`StateEffectiveFields`/`CharacterActualStateRows`, `CharacterCheckScopes`, `CharacterStateDeltas`, `CharacterRaceAbilityCodes`), ~МОК~ (`mockRules` — форма process/state/action/check), ~НЕ ОСНОВА~ (текущая реализация Терона и TS-сервисы как эталон поведения).

Канон: [`teron-concept.md`](teron-concept.md) §4, [`teron-concept-02-trance.md`](teron-concept-02-trance.md), [`teron-roadmap.md`](teron-roadmap.md) T2. Предыдущие шаги: [`teron-plan-02-generic-primitives.md`](teron-plan-02-generic-primitives.md) — T1 закрыт; [`state-model-plan-01-universal-states.md`](state-model-plan-01-universal-states.md) — модель состояний; [`state-model-plan-02-integration-gaps.md`](state-model-plan-02-integration-gaps.md) — пробелы закрыты.

## 1. Цель и границы

Собрать Транс из уже существующих примитивов и добавить:

1. **`aggregation: 'set'` в `StateSpec`.** Последнее применение заменяет значение; нужна абсолютная стадия 1/2/3 при переходах в обе стороны. Не частная ветка: работает для любого `number`-состояния.
2. **`check_keywords` на `StateEffect.characteristic_modify`.** Scope по **признакам проверки** (keywords), а не по трём фиксированным кодам. Матчер читает `CharacterResolvedRule::getKeywordCodes()`; `check_codes` остаётся для точных кодов.
3. **Гейт карточек процесса.** Автоматическая расовая способность (`elven-trance`) должна считаться уровнем 1 для `GameCardAvailability`; служебные карточки шагов исполняются только внутри процесса и не являются самостоятельными действиями.
4. **Контент Транса:** состояние `trance`, процесс `elven-trance`, четыре служебные карточки-действия шагов, ключевики `pain`/`emotion`/`desire`/`fear`, три дочерние проверки воли (`check-fear`, `check-pain`, `check-desire`).

Эффекты состояния `trance` (стадии 1/2/3 через `per_unit`):

- `characteristic_modify` на `strength`, `perception`, `intellect`: `−3` за стадию;
- `characteristic_modify` на `willpower`: `+3` за стадию, `check_keywords: ['pain', 'emotion', 'desire']`;
- `check_advantage` на `check-blood-clotting`: `+1` за стадию (Q58);
- `state_modify` → `poisoning`, `target: period`, `operation: multiply`, `value: 2` — период тиков яда ×2 за стадию;
- `state_modify` → `blood-loss`, `target: damage`, `operation: divide`, `value: 2` — прирост крови от тиков ран ÷2 за стадию.

**В шаг не входит:** Древесная плоть (T3), кожа и доспех (T4), еда/сон/долгий отдых (T5), `checkScopes` для грантов (отдельный подшаг плана 02), отдельные карточки боли/эмоций/желания сверх трёх дочерних проверок Q57, публикация ревизии без подтверждения, полный гейт без явной просьбы.

## 2. Решения пользователя

- **Q54. `aggregation: 'set'`.** `putState` для `number` с `set` заменяет значение в единственной строке; `total` = последнее значение; `per_unit` берёт это значение. `set` допустим только для `value_type: number`; `state_add`/`state_raise` по-прежнему требуют `sum`/`max` и `set` не принимают. Применение `0` к `set`-состоянию **снимает строку** — это делает выход из Транса чистым и не оставляет «Транс 0». Старые ревизии без `set` читаются как раньше.
- **Q55. Процесс начинается со стадии `partial`; отдельного шага выхода нет.** Открытый процесс блокирует другие процессы актора (`findOpenForActor`), поэтому `none` не может быть стартовым шагом. Старт — `partial` (вход в транс за 1 ход). Шаги `partial`/`deep`/`full` идут в этом порядке, `transition: chain / both / max_shift 1`; переход через стадию (partial → full) запрещён. Выход — обычное завершение процесса с `partial`, без шага и без траты ОД (Q63).
- **Q56. Состояние накладывают карточки действий шага.** У `ProcessStep` нет собственных `action_effects`; шаг с `execution: { type: 'action', action_code: 'trance-partial' }` исполняет карточку действия, а её `action_effects` уже пишут `apply_state`. Новый примитив «эффекты шага» не вводится. `completion_effects` для записи листа не используются: `GamePendingActionCosts::appendEffects` принимает только хвостовые модификаторы проверок, но не `apply_state`/снятие состояния.
- **Q57. Воля — scope по признакам проверки, но не на `check-willpower`.** `check-willpower` остаётся без признаков. Вместо этого добавляются три дочерние проверки с `parent_check_code: check-willpower`, `characteristic_code: willpower`, `willpower: true`: `check-fear` (признаки `emotion`, `fear`), `check-pain` (`pain`), `check-desire` (`desire`). Матчер `check_keywords` читает **собственные** признаки проверки; наследования признаков по `parent_check_code` нет. Ключевики `pain`/`emotion`/`desire`/`fear` добавляются в каталог; `check_codes` и `check_keywords` объединяются по OR.
- **Q58. Прочее.** Карточка `elven-trance` — **бесплатная расовая**: `zones: {}` (не покупается), ссылка у `feador` с `automatic: true`. Закупорка ран — `check_advantage` с `amount: 1`, `per_unit: true`: +1/+2/+3 за стадии.
- **Q59. Вход — шагом процесса, выход — обычным завершением.** У состояния `trance` **нет** `action_codes` и кнопки пробуждения. Вход — только шаг процесса `partial`; выход — обычное завершение открытого процесса с шага `partial`, без отдельного шага. Служебные карточки шагов — `zones: {}` и без `requirements`: они не самостоятельные действия, а исполнение шага процесса. Прямой вызов шаговой карточки отклоняется.
- **Q60. Прерывание процесса.** С `partial` процесс завершается обычным способом (`interruption.mode: normal`): игрок нажимает «Прекратить» в диалоге действия или «Оборвать» в карточке процесса. Это не шаг, ОД не тратятся. С `deep`/`full` обычное завершение недоступно (`emergency` без `effects`): сначала нужно вернуться на `partial`, затем выйти. `GameProcessComplete::abort` сверяет режим шага с запросом, поэтому `emergency` без эффектов отклоняется.
- **Q61. Общий cleanup при закрытии процесса.** `GameBattleMutator::end` (`cancelOpenForBattle`), `GameCharacterMemberships` (`cancelOpenForCharacter`) и `GameProcesses::cancel` закрывают строку процесса без записи листа. Если это случится в Трансе, `trance` останется в листе — игрок не сможет выйти. Решение: в T2 добавляется общий механизм `close_state_codes` у процесса. При любом закрытии (`resolved`, `cancelled`, `abort`, закрытие атакой) сервер снимает перечисленные состояния с листа актора. Для `elven-trance` — `close_state_codes: ["trance"]`. Отдельной карточки пробуждения нет: в ревизии 87 `trance-wake` деактивируется. Cleanup идемпотентен.
- **Q62. Цена шага — «1 ход», а не 1 ОД.** Один шаг — одно действие на ход, поэтому его цена выражается `TurnAmount` (`{type: 'turn', count: 1}`) и равна полному лимиту ОД актора. Это тот же примитив, что у заклинаний («Создание — 1 ход»). `StepCost` и `ProcessSessionService` читают `turn`, сервер разворачивает его в ОД по лимиту листа актора; в карточке правила отображается «1 ход», в диалоге запуска — «1 ход (N ОД)». Цена карточки шага остаётся заменяемой ценой шага.
- **Q63. Выход — не шаг.** «Без транса»/«Пробуждение» не являются шагами процесса и не показываются в лестнице. Выход — обычное завершение процесса с `partial`, которое уже есть в движке (`abort` с `mode: normal`). Состояние снимается общим `close_state_codes`. Карточка процесса показывает только три стадии; отдельного блока «Выход» нет.
- **Q64. Описание Транса — содержание, а не заглушка.** Описание `elven-trance` объясняет, что даёт каждая стадия и как устроены переходы/выход; описания шагов несут конкретные значения стадии (−3/−6/−9 и т.д.), а не «Стадия 1/2/3». Текстовые эффекты (сон, еда/вода/воздух) помечаются как флейвор/решение Мастера, чтобы не выдавать их за реализованную механику.
- **Q65. Передача хода не прерывает процесс.** Процесс живёт между ходами сколько угодно. Автоматическое «Ожидание» при передаче хода — удобство, чтобы не кликать по одному: оно тратит остаток ОД и не считается «другим действием» для процесса. При 0 ОД «Ожидание» не исполняется вовсе: ни карточки, ни сообщения «действие за 0 ОД». Ручное «Ожидание» из списка действий остаётся обычным действием и может прервать несопутствующий процесс.
- **Q66. Сопутствующий процесс.** `ProcessSpec.concomitant: true` — процесс не прерывается другими действиями и может идти фоном. Не-сопутствующий процесс прерывает любое другое действие игрока (normal/emergency по текущему шагу), а не передача хода. Для `elven-trance` — `concomitant: true`; это задел под будущие «действия в трансе», где ОД тратятся только на переходы.
- **Q67. Чат шага процесса.** Любой шаг процесса пишется с контекстом процесса: «X в рамках процесса [[P]] выполняет действие [[A]] за N ОД.» Для описательного шага — «выполняет шаг «Имя»». Для шага-удара — та же форма в треде удара. Старый формат «совершает действие» остаётся для обычных действий и читается старым чатом.
- **Q68. Транс не входится в стадию, после которой лимит ОД станет 0.** Штраф Транса идёт через Силу/Восприятие, а от них зависит лимит ОД. У Эльфотеста база 5: `partial` — 3 ОД, `deep` — 1 ОД, `full` — 0 ОД. С `full` нельзя ни вернуться на `deep`, ни выйти обычным завершением: шаг назад стоит 1 ОД, а `emergency` без эффектов запрещён. Поэтому общее правило «действие не может добровольно обнулить собственный лимит ОД» отклоняет `full`, если проекция листа даёт 0. Для Эльфотеста максимум — `deep`; `full` требует лимита примерно ≥ 7. Цена «1 ход» при этом никогда не равна 0: `max(1, count × limit)`, иначе запрет нулевого шага создал бы ложный бесплатный выход. Общий канон — [game-plan-43-processes.md](game-plan-43-processes.md), раздел «Нулевой лимит ОД и самоблокировка».

## 3. Форма

```jsonc
// Состояние trance
{
  "type": "state",
  "value_type": "number",
  "aggregation": "set",
  "value_min": 0,
  "value_max": 3,
  "icon_code": "mdi-leaf",
  "effects": [
    { "type": "characteristic_modify", "characteristic_code": "strength",
      "amount": -3, "per_unit": true },
    { "type": "characteristic_modify", "characteristic_code": "perception",
      "amount": -3, "per_unit": true },
    { "type": "characteristic_modify", "characteristic_code": "intellect",
      "amount": -3, "per_unit": true },
    { "type": "characteristic_modify", "characteristic_code": "willpower",
      "amount": 3, "per_unit": true,
      "check_keywords": ["pain", "emotion", "desire"] },
    { "type": "check_advantage", "amount": 1, "per_unit": true,
      "check_codes": ["check-blood-clotting"] },
    { "type": "state_modify", "target_state_code": "poisoning",
      "target": "period", "operation": "multiply",
      "value": { "type": "fixed", "value": 2 }, "per_unit": true },
    { "type": "state_modify", "target_state_code": "blood-loss",
      "target": "damage", "operation": "divide",
      "value": { "type": "fixed", "value": 2 }, "per_unit": true }
  ]
}
```

```jsonc
// Тело spec процесса elven-trance; правило верхнего уровня — type: ability, spec.type: process
{
  "type": "process",
  "zones": {},
  "requirements": [],
  "grants": [],
  "parent_ability_code": null,
  "process": {
    "start_step_code": "partial",
    "close_state_codes": ["trance"],
    "transition": { "mode": "chain", "max_shift": 1, "direction": "both" },
    "steps": [
      { "code": "partial", "name": "Частичное отрешение",
        "description": "Стадия 1: … Из этой стадии можно выйти из транса.",
        "costs": [{ "resource_code": "action-points", "amount": { "type": "turn", "count": 1 } }],
        "interruption": { "mode": "normal" },
        "execution": { "type": "action", "action_code": "trance-partial" } },
      { "code": "deep", "name": "Глубокое отрешение", "description": "Стадия 2: …",
        "costs": [{ "resource_code": "action-points", "amount": { "type": "turn", "count": 1 } }],
        "interruption": { "mode": "emergency" },
        "execution": { "type": "action", "action_code": "trance-deep" } },
      { "code": "full", "name": "Полное отрешение", "description": "Стадия 3: …",
        "costs": [{ "resource_code": "action-points", "amount": { "type": "turn", "count": 1 } }],
        "interruption": { "mode": "emergency" },
        "execution": { "type": "action", "action_code": "trance-full" } }
    ]
  }
}
```

`close_state_codes` — состояния, которые процесс снимает при любом закрытии (`resolved`, `cancelled`, `abort`, закрытие атакой). Для Транса это `trance`. Штатный выход — нормальное завершение процесса с `partial`; отдельного шага и карточки пробуждения нет.

```jsonc
// Служебная карточка шага (три штуки: partial/deep/full)
{
  "type": "action",
  "zones": {},
  "requirements": [],
  "grants": [],
  "action_components": [{ "type": "resource", "resource_code": "action-points", "amount": { "type": "turn", "count": 1 } }],
  "action_effects": [{ "type": "apply_state", "state_code": "trance", "amount": 1 }],
  "parent_ability_code": null
}
```

`amount` в карточках: `trance-partial` — `1`, `trance-deep` — `2`, `trance-full` — `3`. `aggregation: set` делает значение абсолютным, поэтому шаг работает при входе с любой стороны. `zones: {}` и пустые `requirements` делают карточки невидимыми в каталоге действий; их исполняет только процесс.

```jsonc
// Дочерняя проверка воли (три штуки: fear/pain/desire)
{
  "type": "check",
  "parent_check_code": "check-willpower",
  "characteristic_code": "willpower",
  "willpower": true,
  "allowed_modes": "both",
  "dialog_launch": true,
  "difficulty_input": { "kind": "ask" }
}
```

`keywordIds` дочерних проверок: `check-fear` — `willpower`, `emotion`, `fear`; `check-pain` — `willpower`, `pain`; `check-desire` — `willpower`, `desire`. `check-willpower` не получает `pain`/`emotion`/`desire`.

## 4. Семантика

### 4.1. `aggregation: 'set'`

- `putState` для `set` обновляет **одну** строку состояния, а не добавляет новую; лишние старые строки того же кода удаляются, остаётся одна. `patchState` с ненулевым значением для `set` тоже оставляет одну строку: обновляет первую и удаляет остальные. `mergedValue` возвращает новое значение.
- `total` для `set` — значение единственной строки; `per_unit` берёт это значение.
- Значение `0` для `set` снимает строку (общее правило `set`, не частное для Транса): состояния с `set` не хранят ноль. Это защищает от «период ×0» и «кровь ÷0» при выходе из транса. Ручной `patchState` со значением `0` для `set`-состояния тоже снимает строку.
- `set` разрешён только для `value_type: number`; `flag`/`dimensional` — ошибка публикации. `set` не может быть целью `state_add`/`state_raise` и источником `state_raise`/`state_check`: эти тики требуют `sum`/`max`. `state_check` пишет в цель готовое значение, поэтому `set`-цель для него допустима; источник — нет.
- Старые документы без `aggregation` читаются как раньше (`sum`); проверка публикации не требует ключа у уже существующих состояний, иначе перепубликация старых миров ломается. Непустое значение вне `sum/max/independent/set` отклоняется.
- `state_modify` с `per_unit` и нулевым источником дополнительно считается no-op (защита от старых/ручных нулевых строк).

### 4.2. `check_keywords`

- Поле — необязательный список кодов ключевиков (`stringList`, trailing). Пусто/нет ключа — scope по признакам отсутствует.
- Проверка входит, если `check_codes` **содержит** код проверки **или** `check_keywords` пересекается с `getKeywordCodes()` проверки. `check_codes` и `check_keywords` — OR; пустой список сторону не открывает. `check_keywords` + damage-scope (`damage_type_codes`/`damage_type_groups`) на одном `characteristic_modify` запрещены — как и `check_codes` + damage-scope.
- Для `characteristic_modify` пустые `check_codes` и `check_keywords` означают плоский эффект (он уже в листе); непустой любой из них — scope, и `CharacterStateDeltas` такой эффект в плоские дельты не кладёт. Если `check_codes` пуст, а `check_keywords` непуст, эффект матчится только по признакам.
- Дельта ложится на `characteristic_code` эффекта (`willpower`) и его производные через существующий `CharacteristicValueResolver`/`CharacterCheckScopes`; вторая механика характеристик не появляется.
- Ключевики `pain`/`emotion`/`desire`/`fear` — обычные признаки правил; проверка получает их в `keywordIds`. Существование кодов `check_keywords` проверяет миграция: ищет по `IKeywords::getList()` (не `getByCode`, который бросает `KeywordNotFoundException`), dry-run перечисляет отсутствующие; фронтенд — по загруженному каталогу. `StateSpecReferences` проверяет только форму и несовместимость с damage-scope, без второго канала каталога.
- Наследования признаков по `parent_check_code` нет: проверка должна нести признак сама. Поэтому `check-fear`/`check-pain`/`check-desire` помечаются явно, а `check-willpower` остаётся без признаков.
- Три дочерние проверки используют волю (`characteristic_code: willpower`, `willpower: true`) и являются обычными карточками проверок. Бонус Транса получают только они, не родительская `check-willpower`.

### 4.3. Процесс и шаги

- `elven-trance` не покупается (`zones: {}`), выдаётся `feador` автоматически. Процесс открывается на входе в транс; выход — обычное завершение процесса с `partial`, состояние `trance` снимается через `close_state_codes`.
- Старт `partial` выполняет `trance-partial` и ставит `trance = 1`; `deep`/`full` — 2/3. Отдельного шага `none` и карточки пробуждения нет; `trance-wake` деактивируется в ревизии 87.
- `chain / both / max_shift 1` — шаг только на соседнюю стадию; partial → full невозможно. С `partial` процесс завершается обычным способом; с `deep`/`full` сначала нужно вернуться на `partial`.
- Шаг стоит 1 ход (`TurnAmount`), то есть полный лимит ОД актора; цена карточки действия заменяется ценой шага (`GameProcessRules::replaceCosts`), поэтому карточки-действия не создают вторую цену. В диалоге запуска стоимость показывается как «1 ход (N ОД)».
- Профиль атаки в диалоге запуска показывается только у шагов-ударов (`execution.type: 'strike'`). У шагов-действий (`execution.type: 'action'`, как в Трансе) и описательных шагов поля профиля нет: атака не требуется.
- Карточки шагов — `zones: {}` и без `requirements`. Они не являются самостоятельными действиями: прямой вызов отклоняется, а исполнение шага процесса идёт через отдельный флаг `processStep`, который пропускает проверку владения/уровня, но сохраняет проверку живой карточки, рук и цены.
- У состояния `trance` нет `action_codes`: попап состояния не предлагает пробуждение. Вход — шагом процесса, выход — нормальным завершением с `partial`. С `deep`/`full` обычное завершение запрещено (`emergency` без `effects`), `abort` сверяет режим.
- `close_state_codes` — страховка на все закрытия процесса. `GameProcessCleanup` снимает перечисленные состояния с листа при `resolved`, `cancelled`, `abort` и закрытии атакой. Штатный выход с `partial` идёт через `abort` и снимает `trance` тем же cleanup; повторное снятие идемпотентно. Закрытие чужой атакой к Трансу не применяется: у карточек Транса нет `closes_parent_process`, но cleanup покрывает и этот путь, если он когда-нибудь появится.
- Cleanup — отдельная запись листа после основной записи шага/удара. Он возвращает новую версию листа. В действии `GameActionApply` обновляет `sheetVersion`; в ударе `sheetVersion` — это лист **цели**, а cleanup пишет лист **атакующего**, поэтому `GameStrikeSingleWrite` отдаёт отдельное поле `attackerSheetVersion`. Иначе клиент получит stale-версию и следующее действие упрётся в конфликт. При конфликте cleanup повторяет чтение версии.
- Cleanup идёт в той же транзакции, что и закрытие процесса/запись шага: ошибка cleanup откатывает закрытие, а не оставляет полу-состояние «процесс закрыт, состояние висит». Если листа актора уже нет (персонаж/NPC удалён), cleanup пропускается: снимать нечего.
- Автоматическая расовая способность `elven-trance` не попадает в `abilityLevels` листа (там только купленные уровни). Поэтому PHP `GameCardAvailability` при проверке уровня/требований добавляет коды `CharacterRaceAbilityCodes::getAutomaticCodes()` как уровень 1, а TS `CharacterEditorService.withAutomaticAbilities` добавляет автоматические расовые карточки типов `action`/`process`/`spell` в `version.abilities`, чтобы процесс был в списке действий. Пассивные автоматические расовые способности (`fea` и т.п.) это не меняет.

### 4.4. Эффекты по стадиям

| Эффект | 1 | 2 | 3 |
| --- | --- | --- | --- |
| Сила/Восприятие/Интеллект | −3 | −6 | −9 |
| Воля (проверки с признаками) | +3 | +6 | +9 |
| Свёртывание крови | +1 | +2 | +3 |
| Период отравления | ×2 | ×4 | ×6 |
| Прирост крови от ран | ÷2 | ÷4 | ÷6 |

## 5. Карта файлов

### PHP (`www/mifrial/`)

| Файл | Изменение |
| --- | --- |
| `modules/Roleplay/Rule/Dto/Spec/State/CharacteristicModifyEffect.php` | `checkKeywords` + геттер (trailing) |
| `modules/Roleplay/Rule/Spec/StateEffects.php` | парсинг `check_keywords` через `SpecShape::stringList` |
| `modules/Roleplay/RuleSpace/Service/StateSpecReferences.php` | допустимые `aggregation` (`sum/max/independent/set`), `set` только `number`; `set` не как цель `state_add`/`state_raise` и не как источник `state_raise`/`state_check`; `check_keywords` + damage-scope несовместимы; каждый код `close_state_codes` — живой `state`. Каталог ключевиков здесь **не** читается |
| `modules/Roleplay/Character/Service/CharacterActualStateRows.php` | `set` — одна строка, замена значения, лишние строки удаляются; `set 0` (и `patchState` 0) — снятие строки |
| `modules/Roleplay/Character/Service/Sheet/StateEffectiveFields.php` | `merge`/`total` для `set`; `state_modify` с `per_unit` и нулевым источником — no-op |
| `modules/Roleplay/Character/Service/Sheet/CharacterStateDeltas.php` | `isScoped` учитывает `check_keywords`: эффект не попадает в плоские дельты |
| `modules/Roleplay/Character/Service/Sheet/Spec/CharacterCheckScopes.php` | матчер `check_codes`/`check_keywords` для `characteristic_modify`; OR; чтение `getKeywordCodes()` самой проверки |
| `modules/Roleplay/Game/Service/GameCardAvailability.php` | флаг `processStep`: пропуск владения/уровня/требований для шага процесса; автоматические расовые коды (`getAutomaticCodes`) считаются уровнем 1 |
| `modules/Roleplay/Game/Service/GameProcessPrepare.php` | передаёт `processStep: true` для карточки шага; процесс по-прежнему проходит обычный гейт |
| `modules/Roleplay/Game/Service/GameActionPerformSteps.php` | передаёт `processStep: $step !== null`; прямой вызов шаговой карточки не проходит |
| `modules/Roleplay/Rule/Dto/Spec/Ability/ProcessSpec.php` | `closeStateCodes` + геттер (trailing) |
| `modules/Roleplay/Rule/Spec/ProcessSpecs.php` | парсинг `process.close_state_codes` через `SpecShape::stringList` |
| `modules/Roleplay/Game/Service/GameProcessComplete.php` | `abort` сверяет `interruption.mode` шага с запрошенным режимом; `emergency` без effects отклоняется; cleanup `close_state_codes` при `resolved`/`cancelled`/`abort`/закрытии атакой |
| `modules/Roleplay/Game/Service/GameProcessCleanup.php` | **новый**: снимает строки состояний из `close_state_codes` с листа персонажа/NPC, идемпотентно, с повторным чтением версии при конфликте; возвращает новую версию листа |
| `modules/Roleplay/Game/Service/GameActionApply.php` | после действия обновляет `sheetVersion` версией cleanup, если процесс закрылся |
| `modules/Roleplay/Game/Service/GameTurnProcessAbort.php` | возвращает версию листа после cleanup, если он был |
| `modules/Roleplay/Game/Service/GameStrikeSingleWrite.php` / `GameStrikeSingleTrail.php` | после удара отдаёт `attackerSheetVersion` от cleanup, не смешивая с `sheetVersion` цели |
| `modules/Roleplay/Game/Service/GameProcesses.php` | `resolve`/`cancel`/`cancelOpenForCharacter`/`cancelOpenForBattle`/`cancelOpenForSession` вызывают cleanup до смены статуса; `cancelOpenFor*` находят открытые строки и резолвят игру |
| `modules/Roleplay/Game/Service/GameProcessFlow.php` | проводит `GameProcessCleanup` в `GameProcessComplete` |
| `modules/Roleplay/Game/Service/GameBattleMutator.php` | `end` гасит процессы через `IGameProcesses`, а не напрямую через репозиторий |
| `modules/Roleplay/Game/Service/GameCharacterMemberships.php` | выход персонажа гасит процесс через `IGameProcesses` |
| `modules/Roleplay/Game/Service/GameBattleCleanup.php` | удаление сессии гасит процессы через `IGameProcesses` |
| `modules/Roleplay/Game/Repository/GameProcessRepository.php` | выборки открытых строк по персонажу/сессии для cleanup |
| `modules/Roleplay/Game/Repository/GameSessionRepository.php` | `findGameId` для cleanup процессов сессии без боя |
| `modules/Roleplay/Character/Service/Sheet/Spec/CharacterRaceAbilityCodes.php` | не меняется: используется `getAutomaticCodes()` |
| `modules/Roleplay/Character/Service/Sheet/Spec/CharacterDamageScopes.php` | не трогается (damage-scope T1) |
| `modules/Roleplay/RuleSpace/Service/RuleRevisionSpecGuard.php` | не трогается: новых ссылок на каталог в PHP-валидаторе нет |
| `tools/rule-migrate-86.php` | **новый**: ключевики `pain/emotion/desire/fear`, состояние `trance`, процесс `elven-trance` с `close_state_codes: ['trance']`, четыре карточки шагов, три дочерние проверки, ссылка `feador`, размещения `trance`/`elven-trance` |

### Frontend (`draft-front_1.2ds/`)

| Файл | Изменение |
| --- | --- |
| `src/modules/Roleplay/Rule/Dto/Ability/ProcessSpec.ts` | `close_state_codes?: string[]` |
| `src/modules/Roleplay/Rule/Component/Editors/ProcessEditor.vue` | мультиселект `close_state_codes` (коды состояний) |
| `src/modules/Roleplay/Rule/Dto/State/StateSpec.ts` | `StateAggregation` + `'set'` |
| `src/modules/Roleplay/Rule/Dto/State/StateEffect.ts` | `check_keywords?: string[]` у `characteristic_modify` |
| `src/modules/Roleplay/Rule/Component/Editors/StateEditor.vue` | опция агрегации «Заменяется последним»; мультиселект признаков у `characteristic_modify` (проп `keywordCodeOptions`) |
| `src/modules/Roleplay/Rule/Page/RuleEditPage.vue` | передаёт `keywordCodeOptions` (код признака, не id) в `StateEditor` |
| `src/modules/Roleplay/Rule/Component/Cards/StateCard.vue`, `Character/Component/Detail/States/StateTile.vue` | подпись `set` |
| `src/modules/Roleplay/Rule/Service/FormatStateEffectsService.ts` | подпись `check_keywords` |
| `src/modules/Roleplay/Character/Service/StateEffectiveFieldsService.ts` | `merge`/`total` для `set`; нулевой `per_unit` — no-op |
| `src/modules/Roleplay/Character/Service/StateRuntimeEffectsService.ts` | матчер `check_keywords`; scope-эффект не в плоских дельтах; параметр `keywords: Keyword[]`; `CheckLaunchDialog` передаёт `keywords.value` |
| `src/modules/Roleplay/Character/Service/CharacterEditorService.ts` | `withAutomaticAbilities` добавляет автоматические расовые карточки `action`/`process`/`spell` в `version.abilities` |
| `src/modules/Roleplay/Character/Service/Overview/CharacterOverviewService.ts` | `combineStateValue` для `set` — последнее значение |
| `src/modules/Roleplay/Game/Service/CombatCardModelService.ts` | подпись значения `set` |
| `src/modules/Roleplay/Game/Service/StateTickMathService.ts` | `set` не источник `state_add`/`state_raise`/`state_check` и не цель `state_add`/`state_raise`; цель `state_check` допустима |
| `src/modules/Roleplay/Character/Service/AbilityCheckAdvantagesService.ts` | grant-часть не меняется, если `check_keywords` не добавляется грантам |
| `src/modules/Roleplay/Rule/Service/RuleValidationService.ts` | `set` только для `number`; ссылки `check_keywords` на живые признаки; `check_keywords` + damage-scope несовместимы; `close_state_codes` ссылаются на живые состояния |
| `src/modules/Roleplay/Rule/Mock/mockRules.ts`, `mockRuleImport.ts` | состояние `trance`, процесс `elven-trance`, карточки шагов, три дочерние проверки, ключевики |
| `src/modules/Roleplay/Keyword/*` | ключевики `pain`/`emotion`/`desire`/`fear` в мок-каталоге |

### Каталог и миграция

- Ключевики — глобальный каталог `IKeywords`: `pain` («Боль»), `emotion` («Эмоции»), `desire` («Желание»), `fear` («Ужас»), существующий `willpower` («Воля»). Миграция ищет по `getList()`, при `--commit` создаёт отсутствующие, в dry-run печатает `keywords_pending`; `--commit` создаёт ключевики до сборки `keywordIds` новых проверок.
- Размещения: `trance` → `scenes-states`; `elven-trance` → `abilities-innate-individual`; `check-fear`/`check-pain`/`check-desire` и служебные карточки шагов **без размещения** (проверки в каталоге не размещаются, шаговые карточки не самостоятельные). Существующие размещения сохраняются.
- Ревизия 86 на 2026-11-26 свободна (head 85). Перед `--commit` повторно проверить head; если 86 занята соседней сессией, номер сдвигается и план/журнал обновляются.
- `--show`: `trance`, `elven-trance`, `check-fear`, `check-pain`, `check-desire`; dry-run должен показать `keywords_pending` только для отсутствующих ключевиков и не менять БД.

## 6. Порядок работ

1. **PHP `aggregation: set`.** DTO/валидация, `CharacterActualStateRows`, `StateEffectiveFields`, тесты (`putState` заменяет, лишние строки удаляет, `0` снимает, `patchState` 0 снимает, `patchState > 0` оставляет одну строку, `total`, `per_unit`; `set` отклоняется как цель `state_add`/`state_raise` и как источник `state_raise`/`state_check`, но допустим как цель `state_check`).
2. **PHP `check_keywords`.** DTO/парсер/валидация, `CharacterCheckScopes`, `CharacterStateDeltas`, тесты (совпадение по признаку, несовпадение, OR с `check_codes`, плоская дельта не загрязняется, `check_keywords` + damage-scope отклоняется).
3. **PHP гейты процесса.** `GameCardAvailability` (`processStep`, автоматические расовые коды), `GameProcessPrepare`, `GameActionPerformSteps`, `GameProcessComplete` (`abort` по режиму шага), тесты (процесс стартует у feador, прямой вызов шаговой карточки отклоняется, прерывание Транса отклоняется).
4. **PHP cleanup процесса (Q61).** `close_state_codes` в `ProcessSpec`/`ProcessSpecs`; `GameProcessCleanup`; вызовы при `resolved`/`cancelled`/`abort`/закрытии атакой; все `cancelOpenFor*`, `GameProcesses::cancel`, конец боя, выход персонажа и удаление сессии идут через cleanup. Тесты: отмена боем/сессией/админом снимает `trance`, процесс без `close_state_codes` лист не трогает, повторный cleanup идемпотентен, ответ действия несёт новую `sheetVersion`, ответ удара — `attackerSheetVersion`.
5. **TS-паритет.** Типы, редактор, подписи, `StateEffectiveFieldsService`, `StateRuntimeEffectsService`, `CharacterEditorService`, `CharacterOverviewService`, `CombatCardModelService`, `StateTickMathService`, валидация, точечные vitest.
6. **Контент и моки.** Состояние `trance`, процесс, четыре карточки шагов, ключевики `pain/emotion/desire/fear`, три дочерние проверки, ссылка `feador`, размещения; мок-каталог и тесты.
7. **Миграция 86.** Dry-run, `--show` (`trance`, `elven-trance`, `check-fear`/`check-pain`/`check-desire`); `--commit` — только после явного подтверждения пользователя. Выполнено 2026-11-26: head 85 → 86.
8. **Ревизия 87 (Q62–Q64).** Цена шагов — `turn` 1; отдельного шага выхода нет, `partial` завершается обычным `abort`, `trance-wake` деактивируется; описания процесса/шагов/состояния переписаны. `StepCost`/`ProcessSpecs`/`GameProcessRules`/`GameProcessView`/`GameProcessStrike`/`GameProcessPrepare`/`GameActionPerformSteps`/`GameStrikeSpendCosts` разворачивают `turn` по лимиту листа; TS-паритет `ProcessStep`, `ProcessSessionService`, `RuleViewLabelService`, редактор шага. Выполнено 2026-11-26: head 86 → 87.
9. **Карты и журналы.** `composer maps`, `composer docs-check`, `composer maps-check`, журналы плана/роадмапа.

## 7. Критерии готовности

- `aggregation: set` работает в PHP и TS: одна строка, замена значения, `total` = последнее, `per_unit` масштабирует; `0` снимает строку; `set` только для `number`; он отклоняется как цель `state_add`/`state_raise` и как источник `state_raise`/`state_check` (цель `state_check` допустима).
- `check_keywords` парсится, валидируется и подписывается; проверка с признаком получает дельту, без признака — нет; `check_codes` и `check_keywords` объединяются по OR; плоская характеристика листа не содержит scope-дельту; `check_keywords` + damage-scope отклоняется.
- Процесс `elven-trance` стартует на `partial`, шаги стоят 1 ход (полный лимит ОД), переходы только на соседнюю стадию. Отдельного шага выхода нет: с `partial` процесс завершается обычным способом и снимает `trance`. В карточке процесса ровно три стадии.
- Карточки шагов не являются самостоятельными действиями: прямой вызов отклоняется, исполнение внутри процесса проходит; цена шага не удваивается.
- С `partial` процесс завершается через `abort` с `mode: normal`; с `deep`/`full` обычное завершение запрещено, нужно вернуться на `partial`. Любое закрытие процесса (`resolved`, `cancelled`, `abort`, закрытие атакой) снимает `trance` через `close_state_codes`; отмена боем, выходом персонажа, удалением сессии и админский `cancel` не оставляют висящую стадию. Cleanup идемпотентен.
- Шаг, после которого лимит ОД актора станет 0, отклоняется до списания и до открытия долга. Для Эльфотеста `full` недоступен, `deep` остаётся доступным; из `deep` есть шаг назад и выход. Цена «1 ход» — не меньше 1 ОД.
- Стадии дают −3/−6/−9 к Силе/Восприятию/Интеллекту, +3/+6/+9 к Воле на `check-fear`/`check-pain`/`check-desire`, +1/+2/+3 к свёртыванию, ×2/×4/×6 к периоду яда, ÷2/÷4/÷6 к приросту крови. `check-willpower` бонуса не получает.
- Автоматическая расовая `elven-trance` позволяет feador запустить процесс без покупки; у других рас процесса нет.
- Старые ревизии (76–86) читаются без ошибок; миграция 87 проходит dry-run и проверку состава; ревизия 87 опубликована.
- Полный гейт `tools/test-full.sh` — только по явной просьбе пользователя.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-11-25 | План открыт после T1 и закрытия G1/G2a/G2b/G3. Q54: абсолютная стадия через `aggregation: 'set'`. Q55: старт `partial`, выход `none`, причина — открытый процесс блокирует другие. Q56: состояние накладывают карточки действий шага; `completion_effects` для листа не годятся. Q57: Воля — scope по признакам проверки (`check_keywords`), а не три карточки. Q58: Транс бесплатный расовый, свёртывание +1 за стадию. Миграция — 86. |
| 2026-11-26 | Проверка готовности к билду. Q59: у `trance` нет `action_codes`; вход/выход только шагами процесса, шаговые карточки — `zones: {}` и не самостоятельные действия; добавлен флаг `processStep` в гейт. Q60: процесс Транса не прерывается через `abort`, `abort` сверяет `interruption.mode`. Q57 уточнён: `check-willpower` не метится; добавлены три дочерние проверки `check-fear`/`check-pain`/`check-desire` с собственными признаками. Добавлены `set`-инварианты (`patchState 0`, удаление дублей), `check_keywords` + damage-scope, автоматические расовые коды в гейте карточек, TS-паритет `set` в обзоре/тиках/карточке, размещения в каталоге. Повторная проверка: исправлена OR-формулировка `check_codes`/`check_keywords`, уточнены ограничения `set` для тиков, убрана старая фраза про ненужные карточки, добавлены имена ключевиков и поиск через `getList`. Q61 закрыт: общий cleanup `close_state_codes` при любом закрытии процесса, включая отмену боем/сессией/админом. |
| 2026-11-26 | Реализация: PHP `set` и `check_keywords`, гейты `processStep`/автоматических расовых кодов, `GameProcessCleanup` на всех путях закрытия, TS-паритет редактора/проекции/тиков/валидации, моки, dry-run миграции 86. `composer stan`, `test:unit`, затронутые MySQL-тесты и 2091 vitest зелёные. Публикация ревизии 86 — по отдельному подтверждению. |
| 2026-11-26 | Ревизия 86 опубликована (space 13, head 85 → 86). Добавлены `trance`, `elven-trance`, `trance-wake`/`trance-partial`/`trance-deep`/`trance-full`, `check-fear`/`check-pain`/`check-desire`; `feador` получил `elven-trance` как автоматическую; созданы признаки `pain` (218), `emotion` (219), `desire` (220), `fear` (221). Проверено чтением ревизии 86. |
| 2026-11-26 | Исправлена фронтовая недоступность `elven-trance`: `CharacterOverviewService` теперь добавляет расовые автоматические `action`/`process`/`spell` без `automatic`-зоны уровнем 1. Процесс снова виден в «Действии» и во вкладке способностей боевой карточки; серверный гейт не менялся. Добавлены тесты overview и каталога действий. |
| 2026-11-26 | Обратная связь по карточке: шаги стоят 1 ход (Q62), отдельного шага «Пробуждение» нет — выход с `partial` обычным завершением процесса (Q63), описания процесса/шагов/состояния переписаны (Q64). PHP `StepCost`/`GameProcessRules` получили `TurnAmount` с разворотом по лимиту листа; TS-паритет и редактор шага. `trance-wake` деактивирован. Ревизия 87 опубликована (space 13, head 86 → 87). |
| 2026-11-26 | Диалог действия: «Профиль атаки» показывается только у шагов-ударов (`execution: strike`), у шагов-действий (Транс) поле убрано; стоимость шага в диалоге — «1 ход (N ОД)». |
| 2026-11-26 | Q65/Q66/Q67: передача хода не прерывает процесс; при 0 ОД автоОжидание не исполняется; `ProcessSpec.concomitant` (ревизия 88) делает Транс сопутствующим; чат шага пишет «в рамках процесса … выполняет действие …». PHP `GameTurnWait`/`GameTurnEnd`/`GameActionChat`/`GameActionOutcome`/`GameStrikeOpenAnnouncement`, TS `ProcessSpec`/`ProcessEditor`/`ActionLaunchDialog`/`InitiativeTrack`/`CombatChatFoldService`, мок. Ревизия 88 опубликована; игра 1 переключена на 88 после ручной остановки сессии. |
| 2026-11-26 | Бейдж «Инициатива» показывал 1 ОД вместо 3: `CombatCardModelService.combatActionPoints` считал лимит через `effectiveCharacteristicValues`, который повторно применял штраф Транса, уже записанный в характеристики листа. Переключено на `CharacterOverviewService.sheetSummary` с защитой `stateDeltaAlreadyStored`; боевая карточка и инициатива считают одинаково. Тест `combatCardModelService`. |
| 2026-11-26 | Долг шага процесса перестал быть тупиком: `getCommittedActionSessions` отдаёт слоты `kind: action`, поэтому окно «Продолжить/Сорвать» на следующем ходу оплачивает шаг; при 0 ОД оно предлагает «Позже» и сохраняет слот. В окне действия появились «Доплатить/Сорвать» и предупреждение, бейдж инициативы пишет «Долг ОД сохранится». Повторное объявление при открытом долге ловится на клиенте понятным текстом, а не `Game action debt is open`. |
| 2026-11-27 | Q68: нулевой лимит ОД и самоблокировка Транса. `TurnAmount` разворачивается в `max(1, count × limit)`; долг не открывается при лимите 0; перед объявлением сервер проецирует лист после `apply_state` и отклоняет действие, если лимит станет 0. Для Эльфотеста `full` (0 ОД) недоступен, `deep` (1 ОД) остаётся; шаг назад и выход не ломаются. PHP `GameProcessRules`/`GameActionDebt`/`GameActionPerformSteps`/`GameActionPerform`/`GameActionDebtStep`, TS `ProcessSessionService`/`combatActions`, окна действия/атаки/заклинания, тесты `GameActionDebtTest`, `GameProcessRulesTest`, `GameProcessMysqlTest`, vitest. |
