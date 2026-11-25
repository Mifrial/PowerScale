# План 02 — закрытие пробелов интеграции состояний

**Статус:** ~В РАБОТЕ~, 2026-11-25 — G1, G3, G2a, G2b и TS/Vue-паритет закрыты; T1 закрыт (ревизии 83–85, полный прогон зелёный). Остался необязательный `checkScopes` для грантов; T2/T3 его не требуют.

**Реализация:** ~PHP~, ~VUE~

**Опираться на:** ~PHP~ (валидатор, `StateEffectiveFields`, `GameCheckRoll`, `GameTurnTickStates` — контракт); ~НЕ ОСНОВА~ (моки Терона и текущие TS-сервисы проверок как эталон поведения).

**Готовность к билду:** да, при выполнении гейтов §5. Открытых архитектурных вопросов нет; единственная внешняя зависимость — поля `check_codes`/`damage_type_codes` из T1 для G2b и запрета combined scope.

**Вход:** исследование трёх пробелов после ревизии 81 (коммит `75c42da1`). Пробелы мешают T2 (Транс) и T3 (Древесная плоть), но не являются контентными: обойти их карточками нельзя.

Связанные документы:

- [`state-model-plan-01-universal-states.md`](state-model-plan-01-universal-states.md) — модель состояний, `stateFields`, `state_modify`;
- [`teron-plan-02-generic-primitives.md`](teron-plan-02-generic-primitives.md) — T1, Q52;
- [`teron-concept-02-trance.md`](teron-concept-02-trance.md), [`teron-concept-03-woody-flesh.md`](teron-concept-03-woody-flesh.md).

## 0. Решения

- **G1. `state_modify target: damage` адресует владельца выхода тика.** У `damage_over_time` это состояние самого DOT; у `state_add` — `target_state_code` тика, а не состояние, где тик объявлен. Для раны прирост крови адресуется `blood-loss`, а не `wound`.
- **G1. `damage`-выходами считаются только модифицируемые.** Выход есть у DOT с `damage.kind: fixed` или `parameter` типа `int` и у `state_add.amount`. `damage.kind: value` и dimensional-параметр выходом для `target: damage` не являются: там меняется `value` или `characteristic_modify` со scope.
- **G1. У цели `target: damage` ровно один выход.** Если у состояния есть и DOT (любого `damage.kind`), и `state_add`-цель — публикация `target: damage` отклоняется: цепочка `damageModifiers` не различает выход DOT и `state_add`, поэтому один модификатор применился бы дважды (DOT-фаза и `state_add`).
- **G1. `period`/`decay` — только DOT.** Они не участвуют в `state_add`-выходе и остаются допустимыми, даже если то же состояние является целью `state_add`, пока у него есть ровно один DOT. Ограничение «DOT + `state_add`» касается только `target: damage`.
- **G1. Несколько DOT у одной цели.** Если `period`/`damage`/`decay` адресованы состоянию с более чем одним DOT, это ошибка публикации: выход неоднозначен. Общее правило «у состояния не больше одного DOT» в этот план не входит: это отдельная находка, не блокирующая T2/T3.
- **G1. Damage-цепочка должна быть доступна до появления строки цели.** `StateEffectiveFields` уже добавляет коды целей `state_modify` в `$codes` через `withTargets`, поэтому `StateFieldPlan::damageChain($code)` существует и без строки цели. Меняется только чтение в тике: сначала `damageModifiers` текущей проекции, затем план.
- **G1. Гранты и эффекты состояния валидируются одинаково строго.** Один `modifyMessages` для обеих форм; инертный грант не публикуется молча.
- **G2. Один матчер scoped-проверок для PHP и TS.** `check_advantage` и `characteristic_modify` читают `check_codes`, `characteristic_codes`, `includes_hit` по одним правилам; отдельные ветки под карточки Терона (Транс, проверка свёртывания, Воля) запрещены.
- **G2. Семантика матчера `check_advantage`:** `check_codes` и `characteristic_codes` пусты — эффект применяется ко всем проверкам, включая попадание (`includes_hit` при этом не обязателен); `includes_hit` нужен только чтобы эффект с непустыми кодами дополнительно попадал в попадание; `check_codes` и `characteristic_codes` объединяются по OR; `characteristic_codes` матчится по коду или его производным (`formula` min/max). Это исправляет текущий PHP-баг: `advantageMatches` при пустых scope возвращает `false`, поэтому безскоупный `check_advantage` в PHP не работает. В текущем контенте безскоупных по кодам `check_advantage` нет: проверены активные ревизии (`rule_version`, 15 версий с эффектом) и моки — у всех есть `check_codes`, `characteristic_codes` или только `includes_hit` (`unstable`); правило остаётся контрактом примитива, а не опорой на существующие карточки.
- **G2. `characteristic_modify` с `check_codes` влияет только на проверку с характеристикой.** Для `roll_pool` без характеристики он инертен по определению; для таких проверок предусмотрен `check_advantage`.
- **G2. Scoped `characteristic_modify` разворачивается по формуле характеристики.** Дельта адресует `characteristic_code`; если проверка использует производную характеристику, дельта применяется к операндам `formula` min/max и производная пересчитывается тем же резолвером, что и плоский путь (`CharacterLiveCharacteristics` в PHP, `derivedCharacteristics` в TS). Второй вычислитель не появляется; плоская характеристика листа не меняется.
- **G2. `check_codes` и `damage_type_codes` на одном `characteristic_modify` не комбинируются.** Публикация отклоняется: нет контекста, где одновременно известны проверка и тип урона; иначе модификатор либо инертен, либо учитывается дважды в check- и damage-путях.
- **G2. Гранты с `check_codes`.** `GameCheckRoll` не получает `choices`, поэтому формульный `amount` гранта там не вычислить. Гранты закрываются общей проекцией `checkScopes` в Character live-слое. State-эффекты считаются динамически по рабочему `stateFields`.
- **G2. Агрегация не смешивает два правила.** Для преимуществ/помех сохраняется лучший плюс и худший минус на источник (как TS `aggregateSourceDeltas`); для характеристик — лучший плюс плюс худший минус на источник (`SourceDeltas::collapse`, не сумма всех вкладов). `max_abs` применяется к эффекту до агрегации.
- **G2. Одна величина `per_unit`.** Флаг — 1, number — значение, dimensional — `toInteger()` в PHP и `toNumber()` в TS (это одна и та же `floor(base × 2^size)`). Один helper используется в `GameCheckRoll`, `CharacterStateDeltas`, `CharacterCheckScopes` и `state_add`; `GameTurnTickStates::unit` уже соответствует правилу.
- **G3. `GameCheckRoll` — строгий читатель `stateFields`.** `states` не читаются как fallback. Ключ `stateFields` отсутствует (или не массив) при непустых `states` — `GameInvalidException`; ключ есть (даже пустой массив) — он авторитетен; нет ни `states`, ни `stateFields` — пустой набор.
- **G3. Эффективная величина и проекция:** `suppressed`-строки не дают преимуществ, `derived`-строки дают, `per_unit` берёт эффективное значение строки.
- **G3. Строгость не ломает NPC.** Серверные проверки NPC сейчас получают сохранённый лист без `stateFields` (`GameChecks::sheet`, `GameBattleOrder::sheet`). Эти входы обязаны обновлять лист через live-пересчёт (`GameNpcSheetRefresh` или эквивалент) до `GameCheckRoll`. Ослаблять чтение нельзя.
- **Никаких фоллбэков на сырые `states` у читателей эффективных эффектов.** Это касается `GameCheckRoll`, `CharacterStateDeltas`, `CharacterCheckScopes` и `CharacterSheetLive::stateRows`. Остальные читатели сырых строк (хранение, граф, операции листа) вне этого плана.
- **T1 — зависимость, а не параллельная необязательность.** T1 добавляет `check_codes` в `StateEffect.characteristic_modify`. G2b (scoped-характеристика) не начинается, пока поле не в дереве; T2 требует G2b для Воли.

## 1. Пробелы и подтверждение

| ID | Пробел | Подтверждение | Следствие |
| --- | --- | --- | --- |
| G1 | `state_modify target: damage` требует DOT у любой цели, включая цель `state_add` | `StateSpecReferences.php:624–636`; вызов только для `StateModifyEffect` — `:169–186` | эффект Транса/Древесной плоти не публикуется |
| G1 | гранты `state_modify` не проверяют damage-выход | `StateSpecReferences.php:747–763` | инертный грант публикуется молча |
| G1 | damage-цепочка первого тика теряется при отсутствии строки цели | `StateEffectiveFields.php:253–274`, `:1105–1130`; `GameTurnTickStates.php:390–414` | первый `state_add` в новую цель не делится/не умножается |
| G1 | `dotOf` не различает «DOT нет» и «DOT несколько» | `StateSpecReferences.php:996–1020` | неверный текст ошибки; неоднозначный выход не назван |
| G2 | `CheckAdvantageEffect::getCheckCodes()` не читается | `GameCheckRoll.php:1050–1065` | `check_advantage + check_codes` не работает |
| G2 | код проверки не доходит до расчёта преимуществ | `GameCheckRoll.php:758–856`, `:339–361`, `:538–541` | даже с матчером нечего сравнивать |
| G2 | безскоупный `check_advantage` в PHP не применяется | `GameCheckRoll.php:1058–1065` | эффект «все проверки» молча игнорируется |
| G2 | `check_advantage`-грант не применяется в серверных проверках | `CheckAdvantageGrant` есть только в DTO/парсере; в `GameCheckRoll` грантов нет | тиковые проверки не видят грантовых преимуществ |
| G2 | `characteristic_modify` с `check_codes` у гранта нигде не прибавляется | `CharacterLiveDeltas.php:96–100`, `:138–142` | «+3 Воли против боли» не работает |
| G2 | TS `CheckAdvantageQuery` не может нести одновременно код проверки и характеристику | `CheckAdvantageQuery.ts:1–2`; `CheckLaunchDialog.vue:541–543` | OR `check_codes`/`characteristic_codes` в TS не выражается |
| G2 | `ItemCheckAdvantagesService` при `kind: 'check'` игнорирует `characteristic_codes` | `ItemCheckAdvantagesService.ts:49–58` | после смены query предметные эффекты потеряют именованные проверки |
| G3 | `GameCheckRoll` читает `sheet['states']` | `GameCheckRoll.php:953` | производные и подавленные строки не учитываются; `attractiveness` не даёт преимуществ |
| G3 | `CharacterSheetLive::stateRows` падает обратно на `states` | `CharacterSheetLive.php:188–199` | третий читатель обходит строгую проекцию |
| G3 | `CharacterStateDeltas` падает обратно на `states`; dimensional `per_unit` берёт `base` | `CharacterStateDeltas.php:27–31`, `:109–120` | расхождение с `stateFields` и с TS `stateMagnitude` |
| G3 | серверные проверки NPC получают сохранённый лист без `stateFields` | `GameChecks.php:2267–2292`; `GameBattleOrder.php:353–364` | строгое чтение сломает проверки и инициативу NPC |

Номера строк — срез ревизии 81; перед правкой сверять по символам, а не только по номерам.

Дополнительно в `GameCheckRoll`:

- не читается `scale: sign` (`CheckAdvantageEffect.php:76`), из-за чего отрицательная `attractiveness` даст неверный знак;
- источник преимущества — код состояния, а не `source_code` эффекта, как в TS; нет подписи `appearance`;
- нет агрегации по источнику через `SourceDeltas`/`aggregateSourceDeltas`.

Эти пункты входят в G3, потому что после перехода на `stateFields` они сразу станут видны на `attractiveness`.

Вне плана: PHP не применяет предметные `CheckAdvantageOp` (`check_advantage` предметов) — парсер есть, читателя в проверках нет. Это отдельная находка; здесь `ItemCheckAdvantagesService` правится только под новый query, PHP-путь предметных преимуществ не добавляется. `checkScopes` включает предметные `CharacteristicModifyGrant`, но не `CheckAdvantageOp`.

## 2. Целевое поведение

### 2.1. G1 — damage-выходы

```text
damage_over_time с damage.kind: fixed        -> владелец состояния DOT
damage_over_time с parameter: int            -> владелец состояния DOT
damage_over_time с damage.kind: value        -> target: damage запрещён (менять value)
damage_over_time с parameter: dimensional    -> target: damage запрещён (менять value/characteristic)
state_add.amount (fixed или формула)         -> target_state_code тика
```

- Для раны `state_add` объявлен в `wound`, но выход принадлежит `blood-loss`; модификатор адресуется `blood-loss`.
- Одна цепочка на код цели применяется ко всем `state_add` в эту цель.
- `period` и `decay` не имеют отношения к `state_add`: это поля DOT и только DOT.
- Если у цели одновременно есть DOT (любого kind) и `state_add`, `target: damage` отклоняется. Состояние без `damage`-модификатора при этом не становится невалидным: ограничение срабатывает на публикации модификатора.
- `damage.kind: value` и dimensional-параметр запрещены как damage-выход: для них есть `value`/`characteristic_modify`.
- Публикация гранта и эффекта состояния проверяется одинаково строго.

### 2.2. G2 — scoped-проверки

Матчер `check_advantage`:

```text
check_codes и characteristic_codes пусты -> все проверки, включая попадание
hit == true                              -> кодов нет или includes_hit
check_codes содержит код                 -> проверка подходит
characteristic_codes                     -> характеристика проверки совпадает или зависит от корня
check_codes и characteristic_codes       -> достаточно любого совпадения
```

Матчер `characteristic_modify`:

```text
check_codes пуст           -> обычная плоская дельта (не scoped)
check_codes содержит код   -> scoped-дельта для этой проверки
нет характеристики в проверке -> scoped-дельта не применяется
```

Scoped-дельта `characteristic_modify` адресует `characteristic_code` эффекта. Если проверка использует производную характеристику, дельта раскладывается по операндам `formula` и производная пересчитывается тем же резолвером, что и плоская дельта (`CharacterCharacteristicFormula::targetCodes` и `CharacterLiveCharacteristics` в PHP, `derivedCharacteristics` в TS). Scoped-дельта не меняет плоскую характеристику листа.

Характеристики-агрегаты (`aggregate`, например `spirituality`) scoped-дельтой не пересчитываются: их значение уже содержит плоские дельты, а T2/T3 агрегаты не используют. Это ограничение фиксируется в документе.

`check_codes` и `damage_type_codes` одновременно на одном `characteristic_modify` запрещены публикацией: check-путь и damage-путь не имеют общего контекста.

Порядок и агрегация:

- state-эффекты читаются из `stateFields`; `suppressed` строки пропускаются, `derived` участвуют, `per_unit` — эффективная величина;
- гранты читаются из `checkScopes` (см. 2.4); state- и grant-вклады матчатся одним правилом;
- преимущества/помехи схлопываются по источнику с сохранением лучшего плюса и худшего минуса; характеристики — лучший плюс плюс худший минус на источник;
- `GameCheckRoll` применяет scoped-дельту к характеристике **после** базового значения листа и **до** расчёта кубов; производные пересчитываются, плоская характеристика листа не меняется;
- `source_code` эффекта — идентичность источника; подпись как в TS: `appearance` → «внешность», иначе `Состояние (<имя правила>)`; `scale: sign` имеет приоритет над `per_unit`; `max_abs` применяется к эффекту до агрегации.

#### 2.2.1. TS-запрос

Чтобы OR был выразим, `CheckAdvantageQuery` должен нести оба кода:

```ts
export type CheckAdvantageQuery =
  | { kind: 'hit' }
  | { kind: 'check'; code: string; characteristicCode?: string }
  | { kind: 'characteristic'; code: string; checkCode?: string };
```

- `CheckLaunchDialog` для именованной проверки с характеристикой передаёт `{kind: 'check', code, characteristicCode}`.
- `CheckAdvantage`-матчер и `characteristic_modify`-матчер используют необязательный второй код.
- `ItemCheckAdvantagesService` использует `characteristicCode`, если он есть; `check_codes` у предметных эффектов нет, `characteristic_codes` матчатся тем же правилом «код или производная», что и state-эффекты.
- `EditorCheckBonusesService` передаёт только код проверки; scoped-характеристика в редакторе остаётся условной и в плоские дельты не попадает.
- Scoped `characteristic_modify` в TS применяется через `CharacteristicNumber`/`derivedCharacteristics`, а не прямым `DimensionalNumber.modify`: иначе перенос размера и min/max разойдутся с PHP.

### 2.3. G3 — `stateFields` в проверках

- `GameCheckRoll::stateAdvantages` берёт строки через строгий `StateEffectiveFields::effectiveRows($sheet)` (не `listRows($sheet['stateFields'])` напрямую).
- `suppressed: true` — эффектов нет.
- `derived: true` — эффекты есть (attractiveness).
- `per_unit`: number — значение, dimensional — `toInteger`/`toNumber`, flag — 1.
- `scale: sign`, `source_code`, `max_abs`, агрегация по источнику — как в TS.
- Ключ `stateFields` отсутствует при непустых `states` — ошибка; ключ есть (даже пустой) — используется как есть; нет обоих — пустой набор.
- `CharacterStateDeltas` и `CharacterSheetLive::stateRows` перестают падать обратно на `states`: это та же незавершённая миграция.
- NPC-входы `GameChecks::sheet` и `GameBattleOrder::sheet` получают live-лист с `stateFields` до броска.

### 2.4. Гранты с `check_codes` и `checkScopes`

Общая форма:

```json
"checkScopes": {
  "check-blood-clotting": {
    "advantages": [
      { "source_code": "appearance", "source_label": "внешность", "delta": 2 }
    ],
    "characteristics": {
      "willpower": [
        { "source_code": "trance", "source_label": "Транс", "delta": 3 }
      ]
    }
  }
}
```

- `checkScopes` считает Character live-слой, где есть `choices`, уровни, базы и параметры грантов. Строится один раз после трёх `livePasses`, по финальным уровням и базам.
- В `checkScopes` попадают **только гранты**: `check_advantage` с непустым `check_codes` и `characteristic_modify` с непустым `check_codes`. Источники те же, что у плоского пути: способности и надетые предметы; предметный scoped-грант не теряется.
- Грант `characteristic_modify` с одновременно непустыми `check_codes` и `damage_type_codes` отклоняется публикацией (G2); `checkScopes` содержит только check-ось, damage-ось остаётся T1-пути Стойкости.
- State-эффекты считаются динамически по рабочему `stateFields`, иначе тиковый `parameter_check` увидит устаревшее значение.
- `checkScopes` — вычисляемый ключ, как `stateFields`: не персистится, вырезается на границе записи (`StateEffectiveFields::withoutProjection`), игнорируется diff/integrity/`sameDocument`/`backfillStatus`.
- `GameCheckRoll` объединяет state-дельты и `checkScopes[checkCode]` одним правилом агрегации. Для `hit` `checkScopes` не читается: попадание берёт state-эффекты по матчеру `check_advantage` (unscoped или `includes_hit`).
- `checkScopes` — отдельный подшаг. Если он отложен, T2 не пишет контент на grant `check_codes`; state-часть G2 всё равно обязательна.

## 3. Работы

### 3.1. PHP — G1

**Валидатор `StateSpecReferences`:**

1. Построить карту damage-выходов по `array<string, StateSpec> $states`: модифицируемый DOT цели и множество целей `StateAddTick`.
2. В `modifyMessages` развести `period`/`decay` и `damage`:
   - `period`/`decay` — ровно один DOT; несколько DOT — отдельное сообщение;
   - `damage` — DOT с `fixed`/int-параметром **или** цель `state_add`;
   - DOT (любого kind) вместе с `state_add`-целью — ошибка: `damageModifiers` не различает выходы;
   - `value`/dimensional — ошибка как выход `damage`;
   - нет выхода — ошибка с новым текстом.
3. Передавать `$states` в `abilityMessages` и вызывать тот же `modifyMessages` для new-form грантов; сохранить проверки старой формы и `permanent`.
4. Разделить сообщения «DOT нет» и «DOT несколько»; не вводить глобальное правило «один DOT на состояние» в этом заходе.
5. Валидировать ссылки `check_codes`/`characteristic_codes` у `check_advantage` и `check_codes` у `characteristic_modify` (после T1) в `StateSpecReferences::messages`, где уже есть `$types`: неизвестный код или неверный тип — отказ публикации. `scale` — только `sign` или отсутствие; `max_abs >= 0`; одновременные непустые `check_codes` и `damage_type_codes` у `characteristic_modify` — отказ. Проверку `check_codes` у `characteristic_modify` не дублировать, если её уже добавил T1. `RuleRevisionSpecGuard` остаётся вызывающим, отдельная логика туда не дублируется.

**Рантайм:**

6. `StateWorkingCopy::damageChain(string $code): array` — сначала `damageModifiers` строк текущей проекции, затем `StateFieldPlan::damageChain($code)`.
7. `GameTurnTickStates::stateAdd` использует `$working->damageChain($target)` вместо локального чтения только из строк.
8. `StateEffectiveFields::applyDamageChains` оставить для читателей; логику «строка появилась после записи» не ломать. `StateEffectiveFields::compile` не меняется: `withTargets` уже добавляет коды целей `state_modify`, даже если строк ещё нет.
9. Тесты: первый `state_add` в отсутствующую цель с damage-цепочкой; существующая строка цели; грант с `target: damage` на `state_add`-цель; отказ при DOT + `state_add` и при `kind: value`/dimensional.

**Документы:**

10. `state-model-plan-01-universal-states.md` §3.4:
    - пример `wound`/`divide 3` заменить на `blood-loss`/`divide 2`;
    - в «Смысл целей» заменить «режет damage раны» на «режет прирост крови: цель — `blood-loss`, потому что это цель `state_add`»;
    - в проверках публикации и деталях записать раздельно `period`/`decay` и `damage`, включая правило «DOT любого kind + `state_add`-цель — ошибка для `target: damage`»;
    - в §3.3 `state_add` добавить, что цепочка ищется по коду цели и доступна из плана до появления строки.
11. T1 и концепты Терона не менять: там уже `blood-loss` и `divide 2`.

### 3.2. PHP — G2a: `check_advantage`

1. `thrown`/`rolledSide` вычисляют эффективный код характеристики (`override->characteristicCode ?? $chain['characteristic']`) один раз и передают его и в `poolOf`/`pool`, и в `rollPool`/`advantagesOf`: scoped-матчер видит тот же код, который реально пошёл в пул.
2. `jointContext`/`sideContexts`/`contextOf`/`rolledSideOf`/`rolledSide` носят `ruleCode` и эффективный код характеристики; совместные проверки не остаются без scope.
3. `poolOf`/`pool` получают `CharacterRuleSlice`, `?string $checkCode`, `?string $characteristicCode`; `pool` строит `FormulaContext` один раз и при наличии scoped-дельт берёт значение через `CharacterCheckScopes::characteristicValue` до чтения base/size. `FormulaContext` получает геттер характеристик (`getCharacteristics()`), чтобы резолвер мог пересчитать производные. Для `roll_pool` без характеристики scoped-дельта не применяется.
4. `advantagesOf`/`stateAdvantages` получают `?string $checkCode` и `?string $characteristicCode`; `stateAdvantages` — тонкий адаптер над `CharacterCheckScopes::advantages`, сам ничего не матчит.
5. `hitAdvantages` передаёт `hit=true` без кода проверки: безскоупный эффект попадает в hit, scoped — только при `includes_hit`; grant `checkScopes` для hit не читается.
6. `GameCheckRoll` создаёт `CharacterCheckScopes` внутри (сервис без зависимостей), сигнатуры фабрик и тестов не меняются.
7. `GameCheckRoll` превращает записи `CharacterCheckScopes` в `RollAdvantage`; реестр `AdvantageSourceLabels` для state-пути не нужен — подпись считает Character-сервис по TS-правилу.

**Новый сервис `Character/Service/Sheet/Spec/CharacterCheckScopes.php`:**

8. `advantages(CharacterRuleSlice $slice, array $sheet, ?string $checkCode, ?string $characteristicCode, bool $hit): array<int, array{source_code: ?string, source_label: ?string, delta: int}>` — state-эффекты `check_advantage`; `GameCheckRoll` сам превращает записи в `RollAdvantage`, чтобы Character не зависел от Mechanic-DTO.
9. `characteristicDeltas(...)`: `array<string, array<int, array{source: string, delta: int}>>` — state-эффекты `characteristic_modify` с непустым `check_codes`, развёрнутые по `CharacterCharacteristicFormula::targetCodes` (G2b).
10. `characteristicValue(FormulaContext $context, CharacterRuleSlice $slice, string $checkCode, string $characteristicCode): DimensionalNumber` — применяет дельты п.9 к операндам и пересчитывает производные min/max тем же резолвером, что и `CharacterLiveCharacteristics`; без дельт возвращает значение из контекста.
11. Небольшой рефакторинг: `applied`/`derived`/`pick`/`pickGroup` (formula min/max и группы) из `CharacterLiveCharacteristics` вынести в `CharacteristicValueResolver` (Character/Sheet/Spec) без смены поведения; `CharacterLiveCharacteristics` и `CharacterCheckScopes` используют его. `aggregated` остаётся в `CharacterLiveCharacteristics` и в scoped check-пути не участвует. Второго вычислителя нет.
12. `StateEffectiveFields::effectiveRows(array $sheet)` (или `CharacterCheckScopes::rows`) — единый строгий читатель `stateFields`: отсутствие ключа при непустых `states` — `CharacterInvalidException`, пустой массив авторитетен; используется `GameCheckRoll`, `CharacterStateDeltas`, `CharacterSheetLive::stateRows`.
13. Матчер живёт только здесь; второго матчера в PHP не появляется.

### 3.3. PHP — G2b: scoped `characteristic_modify` (после T1)

1. Дождаться поля `check_codes` в `CharacteristicModifyEffect` (T1) и валидации ссылок. T1 уже добавляет пропуск scoped `characteristic_modify` в `CharacterStateDeltas::applyEffect`/`CharacterLiveDeltas`; этот план не дублирует пропуск, а добавляет резолвер проверки.
2. Публикация отклоняет `characteristic_modify` с одновременно непустыми `check_codes` и `damage_type_codes` (в PHP и TS).
3. `CharacterCheckScopes::characteristicDeltas` + `characteristicValue`; `GameCheckRoll::pool` использует `characteristicValue`, когда для проверки есть scoped-дельты. `DimensionalNumber::modify` идёт с базовым диапазоном характеристики (3..5): перенос размера обязателен. Плоская характеристика листа не меняется.
4. TS: `StateRuntimeEffectsService` не кладёт scoped `characteristic_modify` в плоские дельты; `checkCharacteristicModifiersFromStates(version, rules, checkCode, characteristicCode)` возвращает дельты по операндам; `CheckLaunchDialog` применяет state- и grant-scoped дельты через `CharacteristicNumber`/`derivedCharacteristics`, а не `DimensionalNumber.modify` без диапазона. Существующий `abilityCheckAdvantagesService.checkCharacteristicModifiersFromAbilities` даёт grant-часть; он должен использовать то же развёртывание по формуле и тот же резолвер.
5. Если T1 ещё не в дереве: G2a и G3 можно сдать, но T2 (Воля Транса) остаётся заблокированным.

### 3.4. PHP — G3: строгая проекция

1. `GameCheckRoll` не читает `states`; при отсутствии `stateFields` и непустых `states` — `GameInvalidException`.
2. `CharacterStateDeltas::compute` — та же строгость (`CharacterInvalidException`); ключ есть, даже пустой, авторитетен.
3. `CharacterSheetLive::stateRows` теряет fallback на `states` (та же строгость, `CharacterInvalidException`).
4. Единый helper величины: `flag` = 1, number = значение, dimensional = `toInteger`. `GameTurnTickStates::unit` уже соответствует правилу; перевести его на helper без смены поведения. `CharacterStateDeltas`, `GameCheckRoll`, `CharacterCheckScopes` — тот же helper (`StateFieldMagnitude` либо статический метод `StateEffectiveFields`; название фиксируется в реализации).
5. `GameChecks::sheet` и `GameBattleOrder::sheet` для NPC обновляют лист через `GameNpcSheetRefresh::apply` до `GameCheckRoll`; если свежий лист без `stateFields` не собрался — `GameInvalidException`, без отката на сохранённый лист. Проверить остальные входы `GameCheckRoll` (`GameSpellCastCheck`, `GameStrikeConsequenceWill`, `GameStrikeManeuverRoll`, `GameStrikeRolls`): каждый передаёт projected/live лист.
6. `StateEffectiveFields::withoutProjection` вырезает `stateFields` и `checkScopes`; этого достаточно для repository, diff, `backfillStatus`, `sameDocument` (все они уже идут через этот метод).
7. `GameStateScale::effectiveCodes` и прочие читатели сырых строк не трогаются: они относятся к хранению/графу, а не к эффективным эффектам.
8. Строгий читатель строк один (`StateEffectiveFields::effectiveRows` из 3.2), а не три копии; `GameCheckRoll` оборачивает `CharacterInvalidException` в `GameInvalidException`.

### 3.5. TS/Vue — паритет

1. `CheckAdvantageQuery` — новая форма с обоими кодами (2.2.1).
2. `StateRuntimeEffectsService`:
   - общий матчер для `check_advantage` и `characteristic_modify`;
   - безскоупный эффект — все проверки, включая hit; `check_codes`/`characteristic_codes` — OR; для scoped — `hit` только при `includes_hit`;
   - `characteristic_codes` — код или производная (`characteristicDependsOn`);
   - не класть scoped `characteristic_modify` в плоские `characteristicDeltas`;
   - `checkCharacteristicModifiersFromStates(version, rules, checkCode, characteristicCode)` — дельты по операндам;
   - `checkAdvantageModifiers` на `stateFields` с `suppressed`, эффективной величиной, `scale: sign`, `max_abs` и подписью `appearance`/`Состояние (...)`.
3. `CheckLaunchDialog.vue`: для проверки с характеристикой передавать оба кода; складывать grant- и state-scoped дельты; применять их через `CharacteristicNumber`/`derivedCharacteristics` (перенос размера и min/max), а не `DimensionalNumber.modify` без диапазона; для пересчёта производной передавать карту характеристик (`map`), а не только `view.value`; для `roll_pool` без характеристики — только `check_advantage`.
4. `ItemCheckAdvantagesService`: при наличии `characteristicCode` матчить `characteristic_codes` тем же правилом «код или производная»; `check_codes` у предметов нет; unscoped-hit сохраняется.
5. `EndOfTurnDotsService`/`StateTickMathService`:
   - тиковый `parameter_check` получает преимущества состояния и грантов через `checkAdvantageModifiers`/`checkAdvantageModifiersFromAbilities`; state-часть читает `stateFields` рабочей копии (`working.fields`), а не сохранённый `version.stateFields`, иначе преимущество раны/кровотечения будет устаревшим;
   - `CheckRollService::poolSpec` принимает `AdvantageModifier[]` (совместимо с текущим числом) — без этого передать список некуда;
   - `StateTickMathService::stateAdd` — fallback на `working.plan.damageChains.get(target)`, как в PHP.
6. `AbilityCheckAdvantagesService`/`CharacterEditorService`: общий матчер и агрегация; `checkAdvantageModifiersFromAbilities` матчит `check_codes` и при `kind:'characteristic'` с `checkCode`; без `checkCode` — пусто. `checkCharacteristicModifiersFromAbilities` использует то же развёртывание по формуле и тот же резолвер; scoped-гранты остаются «условными», не попадают в плоские дельты.
7. `StateEffect.ts`/`StateEffects.php`: поля `check_codes` у `characteristic_modify` добавляет T1; этот план их только читает.
8. Валидация публикации: `check_codes` ссылаются на живые проверки; неизвестный код — отказ; `check_codes` + `damage_type_codes` — отказ. Для `characteristic_modify` и `check_advantage`, эффектов и грантов.
9. Аудит вызовов `checkAdvantageModifiers`/`checkAdvantageFromStates` без query: `InjuryCheckService`, `ExhaustionCheckService`, `ActionModifierService`, `UnstableApplyService`. Где есть код проверки/характеристика — передать самый точный query; где нет — scoped-эффекты осознанно не применяются.

### 3.6. PHP — `checkScopes` для грантов (отдельный шаг, вне гейтов T2/T3)

1. `CharacterSheetLive::compute`: после `livePasses` собрать `checkScopes` по финальным уровням и базам; источники — те же `CharacterAbilityGrantReader` и `CharacterEquippedLive`, что у плоского пути.
2. `checkScopes[checkCode].advantages` — `CheckAdvantageGrant` с непустым `check_codes`; `checkScopes[checkCode].characteristics[operandCode]` — `CharacteristicModifyGrant` с непустым `check_codes`; дельта по формуле гранта, развёрнутая по `CharacterCharacteristicFormula::targetCodes`. `GameCheckRoll` применяет её тем же резолвером, что state-дельты, и пересчитывает производную характеристики проверки.
3. `CheckAdvantageGrant` с пустым `check_codes` отклоняется публикацией: grant-преимущество адресное, иначе оно попадает в неопределённый hit-путь. Гранты с `check_codes` + `damage_type_codes` отклоняются публикацией (G2); `checkScopes` содержит только check-ось.
4. `StateEffectiveFields::withoutProjection` вырезает `checkScopes`; repository/diff/`sameDocument`/`backfillStatus` не видят ключ.
5. `GameCheckRoll` объединяет state-дельты и `checkScopes[checkCode]` одним правилом; для `hit` `checkScopes` не читается.
6. Тесты: grant `check_advantage`/`characteristic_modify` с `check_codes`; грант без `check_codes`; `checkScopes` не персистится; PHP/TS совпадение.

### 3.7. Документы

- `state-model-plan-01-universal-states.md` — правки G1; при реализации G2/G3 добавить подраздел «Scoped check effects» с таблицей матчера, правилом «нет характеристики — только `check_advantage`» и правилом величины `per_unit`.
- `rule-system.md` — в разделе State/check зафиксировать `check_codes` для `check_advantage` и `characteristic_modify`, поведение `roll_pool`, `stateFields` у проверок и `checkScopes` только для грантов.
- `teron-plan-02-generic-primitives.md` — обновить Q52, §4 и §7 после закрытия: убрать «PHP-проверки не читают», добавить запрет `check_codes` + `damage_type_codes` на одном `characteristic_modify`, оставить ссылку на этот план.
- `teron-concept-02-trance.md` — снять пометку об открытом пробеле после реализации.
- `state-model-plan-02-integration-gaps.md` — журнал по шагам.

## 4. Карта файлов

### PHP

| Файл | Изменение |
| --- | --- |
| `modules/Roleplay/RuleSpace/Service/StateSpecReferences.php` | damage-выходы; проверка грантов; `check_codes`/`characteristic_codes`; тексты ошибок |
| `modules/Roleplay/Character/Service/Sheet/StateWorkingCopy.php` | `damageChain` с fallback на план |
| `modules/Roleplay/Game/Service/GameTurnTickStates.php` | чтение цепочки через рабочую копию; `unit` → общий helper без смены поведения |
| `modules/Roleplay/Game/Service/GameCheckRoll.php` | `stateFields`; тонкий адаптер `CharacterCheckScopes`; scoped-характеристика; `checkScopes`; протаскивание `ruleCode` и эффективной характеристики |
| `modules/Roleplay/Character/Service/Sheet/Spec/CharacterCheckScopes.php` | state-резолвер scoped-эффектов; `characteristicDeltas` и `characteristicValue` с пересчётом `formula` min/max |
| `modules/Roleplay/Character/Service/Sheet/CharacterLiveCharacteristics.php` | не менялся: scoped-резолвер живёт в `CharacterCheckScopes` |
| `modules/Roleplay/Character/Service/Sheet/CharacterStateDeltas.php` | пропуск scoped уже даёт T1; строгий `stateFields`; величина `per_unit` |
| `modules/Roleplay/Character/Service/Sheet/CharacterLiveDeltas.php` | уже пропускает check-scoped гранты; правки нет, используется как источник `checkScopes` |
| `modules/Roleplay/Character/Service/Sheet/CharacterSheetLive.php` | `checkScopes` после `livePasses`; строгий `stateRows` |
| `modules/Roleplay/Character/Service/Sheet/StateEffectiveFields.php` | `withoutProjection` вырезает `checkScopes`; `effectiveRows`; общий helper величины |
| `modules/Roleplay/Rule/Dto/FormulaContext.php` | не менялся: scoped-значение читается из строк `sheet.characteristics` |
| `modules/Roleplay/Rule/Service/SourceDeltas.php` | helper «лучший плюс / худший минус двумя записями» для преимуществ (если не вынесен в `CharacterCheckScopes`) |
| `modules/Roleplay/Game/Service/GameChecks.php` | live-лист NPC перед проверкой; ошибка без `stateFields` |
| `modules/Roleplay/Game/Service/GameBattleOrder.php` | live-лист NPC перед проверкой/инициативой |
| `modules/Roleplay/Game/Service/GameNpcSheetRefresh.php` | `apply`; не откатываться на сохранённый лист при провале сборки |
| `modules/Roleplay/Game/Service/GameCheckPortFactory.php`, `GameBattlePortFactory.php` | DI `GameNpcSheetRefresh` для NPC-проверок и инициативы |
| `modules/Roleplay/RuleSpace/Service/RuleRevisionSpecGuard.php` | без новой логики: вызывает `StateSpecReferences`; правка только если валидация маршрутизируется здесь |

### Frontend

| Файл | Изменение |
| --- | --- |
| `src/modules/Roleplay/Character/Dto/CheckAdvantageQuery.ts` | оба кода в query |
| `src/modules/Roleplay/Character/Service/StateRuntimeEffectsService.ts` | общий матчер; unscoped включает hit; scoped-характеристика по операндам; `stateFields`; `scale`/`source`; `appearance`/`Состояние (...)` |
| `src/modules/Roleplay/Character/Service/AbilityCheckAdvantagesService.ts` | общий матчер; `checkCharacteristicModifiersFromAbilities` — развёртывание по формуле и общий резолвер |
| `src/modules/Roleplay/Character/Service/ItemCheckAdvantagesService.ts` | `characteristicCode` в query; `characteristic_codes` по коду или производной |
| `src/modules/Roleplay/Game/Component/CheckLaunchDialog.vue` | state- и grant-scoped дельты вместе; оба кода; `CharacteristicNumber`/`derivedCharacteristics` |
| `src/modules/Roleplay/Game/Service/CheckRollService.ts` | `poolSpec` принимает `AdvantageModifier[]` |
| `src/modules/Roleplay/Game/Service/EndOfTurnDotsService.ts` | преимущества состояния/грантов для тиковых проверок; query тиковой проверки |
| `src/modules/Roleplay/Game/Service/StateTickMathService.ts` | fallback damage-цепочки |
| `src/modules/Roleplay/Game/Service/InjuryCheckService.ts` | передать query проверки увечья, если есть код; иначе scoped не применяется |
| `src/modules/Roleplay/Game/Service/ExhaustionCheckService.ts` | передать `{kind:'check', code}` проверки истощения |
| `src/modules/Roleplay/Rule/Dto/State/StateEffect.ts` | `check_codes` у `characteristic_modify` (T1) |
| `src/modules/Roleplay/Rule/Service/RuleValidationService.ts` | ссылки `check_codes`; `check_codes` + `damage_type_codes` — отказ |
| `src/modules/Roleplay/Character/Service/EditorCheckBonusesService.ts` | при необходимости — та же форма query; scoped остаётся условным |

## 5. Порядок и гейты

1. **G1: валидатор + первый тик + тесты.** Независим от G2/G3; сразу снимает блок публикации Т2/Т3.
2. **G3 + G2a в PHP.** Один заход по `GameCheckRoll`: `stateFields`, матчер `check_advantage`, `scale`/`source`, строгие читатели, NPC live-лист.
3. **TS/Vue-паритет G1/G2a/G3.** Тот же матчер и те же числа; тиковый `parameter_check`.
4. **G2b: scoped `characteristic_modify`.** Начинается после T1-поля; включает развёртывание по производным и запрет `check_codes` + `damage_type_codes`; нужен для Воли Транса.
5. **`checkScopes` для грантов (§3.6).** Отдельный подшаг; до него grant `check_codes` не используется в контенте.
6. **Документы и карты (§3.7).** Правки §3.4, секция scoped-проверок, обновление T1/Q52; `composer maps`, `composer maps-check`.

Гейты:

- **T1** можно продолжать параллельно; он добавляет форму `check_codes` и damage-scope Стойкости.
- **T2 (Транс)** стартует после G1 + G3 + G2a + G2b + T1 и TS-паритета.
- **T3 (Древесная плоть)** стартует после G1 + T1 damage-scope; G3 для T3 не обязателен, но рекомендуется, если T3 трогает проверки.

## 6. Критерии готовности

- `state_modify target: damage` на цель `state_add` публикуется; на источник без выхода — отклоняется; `period`/`decay` без DOT — отклоняются; горение (`kind: value`) и яд (`dimensional`) по-прежнему отклоняются.
- DOT и `state_add` у одной цели — отказ для `target: damage`; `period`/`decay` при наличии DOT и `state_add` — разрешены.
- Грант и эффект состояния валидируются одинаково; инертный грант больше не публикуется молча; `CheckAdvantageGrant` без `check_codes` — отказ; `check_codes`/`characteristic_codes` ссылаются только на живые правила нужного типа.
- Первый `state_add` в новую цель сразу применяет damage-цепочку; тест с отсутствующей строкой цели зелёный.
- `GameCheckRoll` не читает `states`; `attractiveness` даёт преимущества, suppressed-состояние — нет; отсутствие `stateFields` при непустых `states` — ошибка; пустой `stateFields` авторитетен.
- Безскоупный `check_advantage` работает на всех проверках, включая попадание; `check_advantage + check_codes` работает на `check-blood-clotting` и других `roll_pool`-проверках; `characteristic_modify + check_codes` меняет характеристику только совпадающей проверки и пересчитывает её производные.
- `check_codes` и `damage_type_codes` одновременно на одном `characteristic_modify` — отказ публикации.
- State- и grant-scoped вклады дают одинаковый результат в PHP и TS; `scale: sign`, `source_code`, `appearance`/`Состояние (...)`, `max_abs`, `per_unit` совпадают.
- Dimensional `per_unit` даёт `toInteger`/`toNumber`, а не `base`; плоская характеристика листа не содержит check-scoped модификаторов.
- NPC-проверки и инициатива работают на live-листе; сохранённый лист без `stateFields` не доходит до `GameCheckRoll`; провал live-сборки NPC — ошибка, а не тихий откат.
- `checkScopes` (если реализован) не персистится и не делает версию «изменившейся»; для hit не читается.
- Точечные тесты: `composer stan`, `composer test:unit`, затронутые модули; на фронте — `npx vitest run` затронутых файлов. Полный `tools/test-full.sh` — только по явной просьбе.
- Новые/обновлённые тесты: `RuleRevisionSpecGuardTest` (damage-выходы, `check_codes`, combined scope), `GameTurnTickStatesTest` (первый тик), `StateWorkingCopyTest`, `GameCheckRollTest` (unscoped/OR/hit/suppressed/derived/scale/strict/scoped characteristic), `CharacterLiveComputeTest` (scoped characteristic и производные), TS-тесты `StateRuntimeEffectsService`, `CheckLaunchDialog`, `ItemCheckAdvantagesService`, `EndOfTurnDotsService`, `CheckRollService`, `InjuryCheckService`/`ExhaustionCheckService`.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-11-25 | План открыт по результатам исследования трёх пробелов после ревизии 81: G1 — адресация `damage` и первый тик; G2 — scoped `check_codes`; G3 — `stateFields` в `GameCheckRoll`. Зафиксированы решения по семантике и порядку. |
| 2026-11-25 | Проверка готовности к билду: уточнены damage-выходы (только модифицируемые; `period`/`decay` не конфликтуют), безскоупный `check_advantage`, TS query с двумя кодами, агрегация преимуществ/характеристик, единая величина `per_unit`, строгость `stateFields` (отсутствие ключа vs пустой), NPC live-лист, зависимость G2b от T1. Добавлены пробелы: `CharacterSheetLive::stateRows`, `CharacterStateDeltas::units`, `CheckAdvantageGrant` в серверных проверках, `ItemCheckAdvantagesService`. |
| 2026-11-25 | Подтверждено: `checkScopes` остаётся отдельным шагом (T2/T3 его не требуют); глобальное правило «один DOT на состояние» отложено как отдельная находка. |
| 2026-11-25 | Вторая проверка готовности: безскоупный `check_advantage` — все проверки, включая hit (в текущем контенте безскоупных нет); `check_codes` + `damage_type_codes` запрещены; scoped `characteristic_modify` разворачивается по производным через общий `CharacteristicValueResolver`; подпись как в TS; аудит всех входов `GameCheckRoll` и вызовов `checkAdvantageModifiers`; `checkScopes` вынесен в §3.6 с задачами. |
| 2026-11-25 | Уточнён матчер: пустые `check_codes`/`characteristic_codes` — эффект без ограничения по проверкам и попадает в hit без `includes_hit`; `includes_hit` расширяет только эффект с кодами. `unstable` (только `includes_hit`) поэтому действует на все проверки. |
| 2026-11-25 | G1 реализован: `StateSpecReferences` развёл `period`/`decay` (ровно один DOT) и `damage` (fixed/int DOT или цель `state_add`, отказ при DOT + `state_add` и нескольких DOT); новые/старые формы грантов проверяются одним `modifyMessages`; добавлены ссылки `check_advantage` (`check_codes`/`characteristic_codes`, `scale`, `max_abs`). `StateWorkingCopy::damageChain` читает строку, затем `StateFieldPlan`; `GameTurnTickStates::stateAdd` использует её. Тесты: первый тик в отсутствующую цель, существующая цель, восемь случаев валидатора (damage/grant, DOT+state_add, value, dimensional, два DOT у period, ссылки check_advantage эффекта и гранта). `composer stan`, `composer test:unit`, точечные наборы зелёные. |
| 2026-11-25 | Находка вне G1: активная способность `wondrous-voice` ссылается на проверку `voice-music`, которой нет ни в составе ревизии, ни в `rule`; после строгой проверки `check_codes` её перепубликация будет отклонена до исправления контента. |
| 2026-11-25 | G3 + G2a (PHP) реализованы: `StateEffectiveFields::effectiveRows` — единый строгий читатель (`states` без `stateFields` — ошибка, пустой ключ авторитетен), `StateEffectiveFields::magnitude` — общая величина (`flag` 1, number значение, dimensional `toInteger`); на неё переведены `CharacterStateDeltas`, `CharacterSheetLive::stateRows`, `GameTurnTickStates::unit`. `CharacterCheckScopes` — единственный PHP-матчер `check_advantage` (unscoped → все проверки и hit, `includes_hit` только для кодовых, OR `check_codes`/`characteristic_codes`, производные min/max, `scale: sign`, `max_abs`, подпись `внешность`/`Состояние (...)`). `GameCheckRoll` читает `stateFields` через `CharacterCheckScopes`, носит `ruleCode` и эффективную характеристику через одиночные и совместные контексты, `CharacterInvalidException` оборачивает в `GameInvalidException`. NPC-проверки и инициатива получают `GameNpcSheetRefresh::applyOrFail` (провал сборки или отсутствие `stateFields` — ошибка, без отката). `withoutProjection` вырезает `checkScopes`. Тесты: `CharacterCheckScopesTest` (10), `GameCheckRollTest` (+2), `GameNpcSheetRefreshTest` (+2). `composer stan`, `composer test:unit` (1438), phpcs зелёные. |
| 2026-11-25 | TS/Vue-паритет G1/G3/G2a реализован: `CheckAdvantageQuery` несёт оба кода; `StateRuntimeEffectsService::matchesCheckScope` — общий матчер (unscoped → все проверки и hit, `includes_hit` только для кодовых, OR, производные min/max) для state-, предметных и грантовых проверок; `checkAdvantageModifiers` принимает рабочую проекцию `fields` и читает `stateFields` (подавленные строки пропускаются, производные участвуют); `ItemCheckAdvantagesService` матчит `characteristic_codes` по коду или производной; `AbilityCheckAdvantagesService` извлекает код проверки из обеих форм query; `CheckLaunchDialog` передаёт оба кода и применяет grant-дельты через `CharacteristicNumber`/`derivedCharacteristics`; `CheckRollService::poolSpec` принимает `AdvantageModifier[]`; тиковые проверки получают преимущества состояния и грантов из рабочей проекции (`resolveCheck` получает `fields`); `StateTickMathService::stateAdd` падает на `plan.damageChains`; запросы увечья, истощения, действия и неустойчивости уточнены. Тест предмета обновлён: помеха на `attention` теперь видна и на производном `perception` (общее правило матчера). Тесты: `stateRuntimeEffects` (+5), `endOfTurnDotsService` (+1 тиковая проверка), точечные наборы 50 зелёных; `npm run format`, `npm run lint`, `npx vue-tsc --noEmit` чистые. |
| 2026-11-25 | Открыто после TS-паритета: G2b после T1 (`check_codes` у `characteristic_modify` в PHP и TS), `checkScopes` для грантов, `CharacteristicValueResolver` для scoped-характеристики. |
| 2026-11-25 | `voice-music` исправлен ревизией 82: добавлена проверка «Проверка на Музицирование голосом» (`check`, наследник `check-music`, характеристика `music`, запуск из диалога), поэтому ссылка `wondrous-voice` разрешается; мок-каталог и константа обновлены, тест проверяет родителя. Публикация ревизии 82 прошла проверку состава. |
| 2026-11-25 | T1 опубликован ревизией 83: `groups` на типах урона, `damage_type_codes`/`damage_type_groups` и `check_codes` на `characteristic_modify`, damage-scope Стойкости работает в PHP; карточка «Стойкость к яду» у `feador`. G2b разблокирован: `check_codes` у state-эффекта уже парсится, но PHP-проверки его пока не читают. |
| 2026-11-25 | Ревизия 84 и ручная проверка T1: «Стойкость к яду» стала 2 ОС / +3, предел `x = 1`; у ядов появился `target_state_code: poisoning`; PHP-режим боевой карточки накладывает отравление через manual sheet `addState` с параметрами; scoped-вклад виден в попапе Стойкости блоком «Опционально». |
| 2026-11-25 | Ревизия 85 и добивка тиков: «Стойкость к яду» получила `source_code: perfection`; у `poisoning` появился параметр `delay` (ходы). DOT-тик идёт до снятия `damage_remainder`, поэтому урон отравления входит в текущий ход; каждый тик пишется в чат вложением `dot-tick` с истощением, проверкой Воли и увечьем. В интерфейсе применения яда правятся интервал, выведение и задержка; PHP-режим сохраняет их через `addState`/`patchState`. |
| 2026-11-25 | Добивка T1 по ручной проверке: `DecayEditor` больше не держит локальную копию и не уходит в рекурсивные обновления; сила и выведение в боевой карточке — компактные размерные поля, интервал и задержка — ограниченные числовые поля с подписью «ходов», блок называется «Активность». Выведение стало абсолютным размерным вычитанием: `{4|1} − {1|0} = {7|0}`, яд снимается при силе `<= 0`; PHP и TS-мок считают одинаково. |
| 2026-11-25 | T1 закрыт: полный прогон `tools/test-full.sh` зелёный. G2b разблокирован окончательно и становится текущим шагом плана. |
| 2026-11-25 | G2b и TS-паритет закрыты. PHP: `CharacterCheckScopes::characteristicDeltas/characteristicValue` — scoped-дельта только для своей проверки, разворот по `targetCodes`, `CharacteristicNumber::modify` (перенос размера), пересчёт `formula` min/max; `GameCheckRoll` передаёт `ruleCode`/`slice` в пул и берёт scoped-значение до расчёта кубов. Публикация отклоняет `check_codes` вместе с damage-скоупом (PHP `StateSpecReferences`, TS `validateScopedCharacteristicModify`). TS: `CharacteristicScopeModifier`, `DerivedCharacteristicService::targetCodes/dependsOn`, `StateRuntimeEffectsService::checkCharacteristicModifiersFromStates/scopedCharacteristicValue`, grant-часть в `AbilityCheckAdvantagesService` с тем же разворотом, `CheckLaunchDialog` применяет state- и grant-дельты к операндам. Агрегаты scoped-дельтой не пересчитываются. Ревизия не нужна: контент и схема не менялись. Тесты: `CharacterCheckScopesTest` (+3), `GameCheckRollTest` (+1), `RuleRevisionSpecGuardTest` (+2), TS `stateRuntimeEffects` (+2), `abilityCheckEfficiency` (+1), `ruleValidation` (+1). |
