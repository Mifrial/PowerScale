# План 01 — универсальная модель состояний (StateSpec как конструктор)

**Статус:** ~В РАБОТЕ~

**Реализация:** ~PHP~, ~VUE~

**Опираться на:** ~PHP~

**Вход:** задача «универсальная модель состояний». Состояние само описывает
тиковые эффекты, параметры и пороги; другие правила типизированно меняют
адресуемые поля состояния; ни PHP, ни TS не содержат `if (code === 'blood-loss')`
и подобных веток.

**Границы:** модель состояний, тиковый конвейер, формульный контекст,
`state_modify`, перенос крови и яда в спеку, PHP+TS рантайм, тесты,
документация. Не входит: карточки Терона/Транса/Древесной плоти, другие расы,
публикация ревизий без подтверждения, миграции БД, полный гейт без просьбы.

## 0. Решения

- **Фоллбэков нет.** Не держим две механики (старую и новую). Контент и код
  переписываются на новую форму. Старые ревизии карточек читаются парсером
  (отсутствующие/неизвестные поля не роняют чтение), но рантайм новых тиков на
  них не рассчитывает.
- **Сохранённые игры/персонажи не мигрируем** — до первого релиза.
- Тики живут в `StateSpec` (`ticks`), а не в отдельной карточке-механизме.
- Параметры экземпляра — вложенный `parameters`. **Поля уровня строки остаются
  полями строки**: `id`, `stateRuleCode`, `value`, `runtime`, `runtimeId`,
  `sourceRuleCode`, `boundSourceKey`, `boundSustainId`, `maim`. Счётчик периода
  DOT — зарезервированный параметр `period_left` (не плоский `dotTurnsLeft`).
  Срок жизни — зарезервированный параметр `duration`.
- **Эффективная проекция — отдельный кэш.** `StateEffectiveFields` считает
  эффективные строки, totals и tick-поля в `sheet.stateFields`. Реальные строки
  `sheet.states` не переписываются: Character сохраняет вычисленный sheet, и
  иначе модификатор применился бы повторно при следующей загрузке. `stateFields`
  не персистится: вырезается единым `StateEffectiveFields::withoutProjection`
  на границе записи в `CharacterRepository` (`add`/`replacePayload`/
  `replaceSaved`/`replaceMigrated`) и `GameNpcRepository` (`add`/`save`/
  `replaceVersion`): из `$sheet` у replace-методов и из
  `values['sheet']`/`version['sheet']` у add/save.
  `StateEffectiveFields`/`previewDocument`/`validate` могут
  возвращать его читателям; diff, integrity и `findMismatch` его игнорируют
  (как и `parameters.heldBy`), а читатели effective-значений без ключа
  бросают, а не читают сырые `states`.
  Game читает `stateFields` из вычисленного листа; тиковый движок пересчитывает
  рабочую проекцию по мере изменений.
- **Размерное значение:** канон хранения — PHP `value: {base,size}`. TS
  `CharacterStateValue.dimensionalValue` — HTTP-проекция этого же поля
  (`CharacterHttpViewService`), не второй формат; конвертация покрывается
  тестом.
- Формулы — расширение существующего `FormulaContext`, без второго вычислителя.
  Формула `state_modify` читает цель через `target_field` (`value`/
  `parameters.<code>`), источник — через `state_field` без `state_code`.
- `state_modify` — один примитив для эффекта состояния и гранта.
- Порядок — топологический по зависимостям состояний, внутри — порядок тиков.
  В зависимости входят не только `target_state_code`, но и явные ссылки формул
  на **чужой** код (`state_field` с чужим `state_code`, `state_total`,
  `state_present`).
  Независимые компоненты упорядочиваются детерминированно (код состояния),
  чтобы порядок строк листа не влиял.
- Композиция модификаторов — умножение/деление → сложение/вычитание → `set` →
  clamp → floor. `per_unit`-множитель входит в первую ступень.
- **Объём:** всё сразу — кровь/раны/истощение/увечье, горение/яд, отклонение,
  свёртывание, Воля/упадок через `increase_check_code.outcomes`.
- **`state_modify.value`:** для `independent` — по строке, для `sum`/`max` — по
  агрегату; фиксируется тестом. Эффект состояния даёт модификатор по каждой
  строке источника; грант — одно правило на активный грант (для
  `independent`-цели — на каждую строку).
- **`per_unit`:** у тика `state_add` — effective-значение строки источника
  (тик идёт по графу и видит рабочую проекцию); у пассивного `state_modify` —
  **сырое** значение строки, как и формулы модификатора. Иначе модификатор
  зависел бы от собственного результата.
- **Границы значения:** `StateSpec.value_min`/`value_max`. Это единственный
  источник границ для `state_modify target: value`; константы в коде не
  используются. Для привлекательности диапазон −3…+3 уходит в карточку.
  Каждая граница необязательна; если заданы обе — `min <= max`. Character
  клампит и одиночную запись, и результат слияния `sum`/`max`.
- **Производные `value`:** `StateEffectiveFields` строит неперсистируемую
  проекцию строки из активных `state_modify` (эффекты + гранты), если реальной
  строки нет. Гранты остаются пассивными; специальной ветки attractiveness нет.
  Писатели (`putState`/`patchState`/тики) пишут только реальные строки;
  читатели видят эффективные.
- **`state_set` убран из v1.** Абсолютную запись нельзя выразить текущими
  операциями Character: `putState` для `sum` прибавляет, для `max` берёт
  максимум. Остаются `state_add`, `state_raise`, `state_value_step`,
  `parameter_check`, `state_check`, `damage_over_time`.
- **Рантаймы:** один контракт сразу в PHP и TS; PHP-рантайм первым, TS-конвейер
  следом в этом же заходе.
- **Флаги:** тиковые (`blood_loss`, `burning`, `poisoning`, `magic_deviation`,
  `decline_*`) удаляются; не-тиковые (`damage_remainder`, `damage_exhaustion`,
  `maim`, `lying`, `unstable`) остаются текущей моделью.
- **Цели `state_modify`:** `period`, `value`, `damage`, `decay`.
  `duration` — параметр строки, задаётся при создании и уменьшается
  `state_value_step`; пассивным `state_modify` не меняется (продление — позже
  отдельным примитивом).
  `set` — операция модификатора, а не отдельный тик.
  `target: damage` меняет только скалярный выход (`state_add.amount`,
  `damage.kind: fixed` или `parameter` типа `int`). Для формулы
  `state_add.amount` `StateEffectiveFields` хранит упорядоченную цепочку
  damage-модификаторов, а тик применяет её к вычисленной базе (формула остаётся
  живой). Dimensional-урон (сила яда, горение) целью `damage` не меняется; для
  сопротивления яду — `characteristic_modify` со scope `damage_type_codes` из T1.
- **Яд:** спека `poisoning` + `parameters` + `ticks.damage_over_time` в PHP и TS.
  Строку создаёт явное применение; `ApplyStateEffect` получает необязательные
  `parameters` и `source_rule_code` (код `poison`), движок копирует дефолты
  `PoisonSpec` в отсутствующие параметры. Новый боевой продюсер яда
  (оружие/предметы/способности) в этот заход не входит.
- **Создание состояния:** `apply_state` с `parameters`/`source_rule_code` —
  декларативный путь; движок резолвит `PoisonSpec` и кладёт готовые
  `parameters` в `putState`. API/редактор передают `parameters` явно.
- **Формулы:** полный набор узлов (`state_field`, `target_field`,
  `state_total`, `state_present`, `add`, `subtract`, `multiply`, `floor_div`,
  `min`, `max`, `clamp`, `if`).
- **Проверка увечья:** обычная карточка `check`; фиксированный пул объявляется
  в `CheckSpec.roll_pool` (`dice_count: 4`), не в коде. Преимущество от
  `IInjuryEfficiency`-хуков остаётся отдельной дельтой, не числом кубов.
  `check-blood-clotting` получает `roll_pool.dice_count: 1`.
- **`state_check.write`:** `rating` — сырой рейтинг, пишется только при
  `rating > 0`; `success` — 1 при успехе; `failure` — `-rating` при `rating < 0`
  (сила провала для увечья). Нулевой/противоположный результат — операции нет.
  Для цели `flag` допустим только `success`.
- **Упадок и `willOutcome`:** `CheckOutcome` получает `role`
  (`weakness | disabled | unconscious`). Роль объявлена в исходе, а не выведена
  из позиции; ранг упадка тоже берётся из роли (`weakness=1`, `disabled=2`,
  `unconscious=3`), а не из места в массиве. `decline_*` не нужны.
  `willOutcome` остаётся семантическим (`weakness/disabled/unconscious/clear`),
  поэтому UI и чат не переписываются. Резолвер группы упадка —
  `Rule/Service/StateDeclineGroup`, общий для Character и Game.
- **`state_raise`:** только `sum`/`max`. `independent` истощение не
  поддерживается; ревизия 80 переводит истощение на `sum`. `damage_remainder`
  и `GameTurnTicks`-фазы остатка/пула остаются вне спек-тиков.
- **`parameter_check`:** сложность `0`, если не задана; успех — только
  `success && rating > 0`.
- **`state_check`:** проверка выполняется только при `source_total >= at_least`;
  иначе тика нет. Сложность — `StateCheckDifficulty` (`exponential`, `base`),
  не произвольная формула. Запись в цель с флагом `maim` идёт с `maim`-sidecar
  (та же таблица, что у удара), иначе запись увечья неполная.
- **UI:** полный структурный редактор `parameters`, `ticks` и `state_modify`
  (поля, формулы, роли исходов), а не только просмотр/JSON.
- **Граф тиков:** один общий сервис в `Rule`-слое (PHP/TS), используется и
  публикацией, и рантаймом; второй топосорт не заводится.

## 1. Почему текущая форма не годится

1. **Адрес не тот.** Fireball и Горение имеют тип `fire`; «Транс» должен
   продлевать отравления, но не гасить Горение. Менять надо состояние
   (`poisoning`), а не тип урона. Адресуемого поля «период» у состояния нет.
2. **Кровь и рана — код, не данные.** Формула закрытости, шаг 10, порог 40,
   степень двойки и порядок фаз зашиты в `GameTurnTickWound/Blood/Ticks`.
3. **Яд — отдельный lifecycle.** TS хранит яд в `state.poison`, PHP не хранит и
   не тикает его вовсе; в PHP нет и продюсера яда, а `PoisonSpec` не разбирает
   `default_periodicity`/`decay`. Это противоречит канону: отравление — такое
   же состояние, как рана. В этом заходе яд получает спеку, параметры и тик;
   строку создаёт явное применение, боевой продюсер — отдельная задача.
4. **Рантаймы расходятся по форме строки.** PHP — плоские `bandage/clotting/...`;
   TS — вложенные `wound`/`poison`.
5. **Пассивные эффекты и тики смешаны** в одном `effects`, порядок не задан,
   DOT выбирается «последним в списке».

Потребитель формы — [`teron-concept-02-trance.md`](teron-concept-02-trance.md)
(снижение урона кровотечения и увеличение интервала отравлений «на размеры»).
Карточки Терона в этом заходе не пишем: сначала примитив, потом контент.

Связь с T1: в [`teron-plan-02-generic-primitives.md`](teron-plan-02-generic-primitives.md)
Q38 отверг `periodic_damage_modify` по типу урона. Этот план — замена:
`periodic_damage_modify` не реализуется, его грант/эффект выражаются
`state_modify` с `target: period|damage`. `damage_type_codes`/
`damage_type_groups` из T1 остаются scope для `characteristic_modify` и не
конфликтуют с моделью состояний. [`teron-concept-03-woody-flesh.md`](teron-concept-03-woody-flesh.md)
переводит «урон кровотечения» на `state_modify damage` раны.

## 2. Инвентаризация (подтверждено кодом)

### PHP

| Место | Зашито | Строки |
| --- | --- | --- |
| `GameTurnTicks.php` | порядок фаз `wound → blood → dot → deviation → resource` | 49–60 |
| `GameTurnTicks.php` | затухание отклонения, снятие остатка | 175–201, 308–325 |
| `GameTurnTickWound.php` | `closure = min(сила, bandage+clotting)`, `heldBy → min 1`, `tick = сила − closure` | 48–65 |
| `GameTurnTickBlood.php` | `floor(blood/10)`, дельта истощения, воля, `total ≥ 40`, `2^floor((total−40)/10)` | 44–119 |
| `GameTurnTickBlood.php` | поиск крови/истощения по флагам | 157–178 |
| `GameTurnTickDot.php` | последний `damage_over_time`, `step === 'turn'`, decay в коде | 119–202 |
| `GameTurnSheetStates.php` | «рана» = есть ключ `bandage`/`clotting`; остаток по флагу | 47–53, 123–131 |
| `GameTurnTickDot.php` | `dotTurnsLeft`, `runtime`, последний эффект | 60–171 |
| `GameTurnTickBlood.php` | `putDamageSplit` для `independent` истощения, `willForDelta`, синтетические броски «Кровь»/«Увечье крови» | 44–145 |
| `GameTurnEndSheet.php` | тики и запись без `stateFields`; `choices` не передаются | 49–68 |
| `GameStateCheck.php`/`GameStateIncreaseRule.php` | прирост по `increase_check_code`/`check_code`; роль исхода не объявлена | 45–130 |
| `GameStateIncreaseChecks.php` | отчёт `{before, after, check_code}`; исходы по рангам | 57–219 |
| `GameStrikeWideOutcome.php`/`GameStrikeSingleOutcome.php`/`GameSpellCastChat.php` | сравнение `willOutcome` с `'unconscious'` | 99–115, 301, 642 |
| `GameSpellEffect.php`/`SpellStateEffect` | runtime-строка состояния без `parameters` | 80–120 |
| `GameActionStates.php`/`ApplyStateEffect` | `putState` без `parameters`/`source_rule_code` | 81–94 |
| `CheckOutcome.php`/`CheckSpecs.php` | исход без роли упадка | 10–72, 80–110 |
| `CharacterAbilityGrantReader.php`/`CharacterDonorGrant.php` | грант без уровня выбора, parameters и instance key | 30–60, 12–59 |
| `CharacterSaveAssembly.php`/`CharacterActualMutations.php` | сохраняют вычисленный sheet целиком (риск `stateFields`) | 107, 1304–1371 |
| `CharacterRepository.php`/`GameNpcRepository.php` | принимают sheet/version как есть (риск `stateFields`) | 112–200, 60–80, 290–320 |
| `GameChecks.php`/`GameEconomySheets.php` | свой `writeNpc`/`patchedDocument` пишет sheet целиком | 2360–2385, 250–270 |
| `GameCheckRoll.php` | `rollPayload` берёт первый `roll` среза, не карточку проверки | 1155–1165 |
| `CharacterActualStateRows.php` | белый список плоских полей, suppression/decline/агрегация; `putDamageSplit` | 44–55, 87, 228–250 |
| `GameStateScale.php`/`GameStateDecline.php` | шкала упадка по `decline_*`, `kind()` по рангам | 35–68, 162–169 |
| `GameSpellDeviation.php` | состояние отклонения ищется по `isMagicDeviation()` | 320–334 |
| `GameStrikeConsequenceEffects.php` | рана создаётся плоскими `bandage/clotting/...` | 208–225 |
| `GameWoundPatch.php`/`GameCharacterRelease.php`/`GameActionHands.php` | чтение/патч `bandage/clotting/heldBy/internal` | 52–131, 127–142, 127–135 |
| `GameStrikeHitCheck.php` | «без сознания» по `isDeclineUnconscious()` | 90–115 |
| `GameStrikeConsequenceWill.php` | `willForDelta` + `legacyOutcomeCode` по `decline_*` | 56–315 |
| `GameCheckRoll.php` | `per_unit` от сырого `row['value']` | 960–1000 |
| `CharacterRuntimeStates.php` | слияние/упадок по `decline_*`, `parameters` не сливаются | 190–270 |
| `GameManualSheetOperations.php` | `putState`/`patchState` знают только `value`/`maim` | 197–235 |
| `GameNpcTranslationDiagnostics.php` | белый список полей строки без `parameters` | 250–258 |
| `CharacterStateDeltas.php` | единицы состояния, только `characteristic_modify` | 51–118 |
| `FormulaContext.php` | нет полей состояния | 28–84 |
| `FormulaEvaluations.php` | закрытый набор узлов без state-узлов и арифметики | 43–58, 216–231 |
| `PoisonSpec.php` | нет `default_periodicity`/`default_decay` | 19–25 |


### TypeScript

| Место | Зашито | Строки |
| --- | --- | --- |
| `StateSpec.ts` | флаги `blood_loss`, `burning`, `poisoning`, `magic_deviation` | 41–70 |
| `StateEffect.ts` | нет `state_modify` и тиковых эффектов | 10–68 |
| `DotTickMathService.ts` | отдельные `burningDot`/`poisoningDot`, выбор по коду | 64–127 |
| `EndOfTurnDotsService.ts` | `wound` — специальный код | 72–79 |
| `BloodLossService.ts` | флаги, `bloodLossMath`, порядок фаз | 29–149 |
| `Utils/bloodLossMath.ts` | `floor(blood/10)`, `2^(reserved−4)` | 1–33 |
| `StateRuntimeEffectsService.ts` | только 3 вида эффектов | 260–289 |
| `AttackDamageService.ts` | правила крови/истощения/увечья/горения/яда по флагам | 85–173 |
| `WoundInstanceService.ts` | рана по `stateRuleCode === 'wound'`, вложенный `wound` | 20–25 |
| `CharacterStateValue.ts` | `wound`, `poison`, `dotTurnsLeft` как поля строки | 1–36 |
| `CharacterEditorService.ts` | особая ветка attractiveness: сумма грантов + clamp | 2250–2266 |
| `CombatCardModelService.ts` | кровь/яд ищутся по флагам, poison sidecar | 135–405 |
| `CharacterOverviewService.ts` | отдельный рендер `buildPoisonState`/`poisonDotLabel` | 985–1030 |
| `CharacterVersionIntegrityService.ts` | ссылки `poison.poisonRuleCode` | 19–78 |
| `SpellDeviationService.ts` | состояние отклонения по `magicDeviationRule` | 58–110 |
| `ExhaustionCheckService.ts`/`Utils/exhaustionCheckMessage.ts` | `willOutcome`/исход по строкам `weakness/disabled/unconscious` | 42–46, 143–154, 7–20 |
| `CheckSpec.ts`/`CheckOutcomesEditor.vue` | исход без роли упадка | 5–9, весь файл |
| `CharacterWoundHolder.ts` | отдельный тип держателя раны | 1–40 |
| `AttackCalcAttachment.vue`/`HitLaunchDialog.vue`/`SpellCastDialog.vue` | чтение `wound`/`poison` в боевых диалогах | — |
| `ActionModifierService.ts`/`Utils/attackDamageMessage.ts`/`Utils/membershipDiff.ts` | чтение `wound`/`poison` | — |
| `CharacterWound.ts`/`CharacterPoisonValue.ts` | отдельные sidecar-типы | 1–40 |


### Расхождения

- Форма строки: PHP — плоско, TS — вложенно.
- Яд: TS тикает, PHP — нет.
- Реальный `GameApi` для combat-state мутаций бросает `throwPhpUnsupported`;
  авторитетный путь — PHP, TS пока мок. «Одинаково считать» = одинаковые DTO,
  проверки и результаты, а не живая запись по HTTP.

## 3. Целевая форма

### 3.1 StateSpec

```ts
interface StateSpec {
  // ... существующие поля

  /** Диапазон числа состояния (клампится при записи). */
  value_min?: number;
  value_max?: number;

  /** Схема параметров экземпляра. */
  parameters?: StateParameter[];

  /** Упорядоченный список тиков; state-эффекты — в этом порядке. */
  ticks?: StateTickEffect[];
}
```

`effects` остаётся пассивной проекцией листа (характеристики, лимиты, чувства,
помехи, `state_modify`). Тики — только в `ticks`. `damage_over_time` в `effects`
больше не тикает: старые ревизии читаются парсером, но **публикация новой
ревизии с `damage_over_time` в `effects` отклоняется**. Перенос — в `ticks` или
удаление из карточки. Второго пути нет. `damage_over_time` — отдельная
DOT-фаза после state-эффектов и increase-проверок (раздел 3.3); порядок
остальных тиков внутри кода состояния — порядок массива.

#### 3.1.1 `CheckSpec.roll_pool`

Фиксированный пул проверки без характеристики — поле карточки, не механика и
не код:

```json
"roll_pool": { "dice_count": 4 }
```

- `dice_count >= 1`; `die_faces >= 2`, если задан; `size >= 0`.
- `roll_pool` допустим только при пустой цепочке характеристик проверки;
  иначе публикация отклоняет. Поле необязательно: если его нет, свободный пул
  берёт текущий глобальный `payload.dice_count` (так работают `check-simple`
  и проверки, которым характеристику задаёт вызов); `check-injury` и
  `check-blood-clotting` задают `roll_pool` явно. Это не второй тиковый путь,
  а тот же дефолт свободного пула.
- Серверные проверки (`parameter_check`, `state_check`, `maim`,
  `increase_check_code`, `GameStateCheck`) не имеют вызывающего, который задал
  бы характеристику или пул: их карточка обязана разрешать пул сама —
  непустая цепочка характеристик или `roll_pool`. `difficulty_input: none` +
  пустая цепочка + без `roll_pool` — ошибка публикации. Иначе забытый
  `roll_pool` тихо возьмёт глобальный пул и даст неверные кубы
  (`check-injury` вместо 4 — сколько-то ещё). `check-simple` и проверки с
  характеристикой из вызова под это правило не попадают.
- `GameCheckRoll::pool`/`poolOf` получают `?CheckRollPool` (из `CheckSpec`)
  и для проверки без характеристики читают
  `roll_pool.dice_count ?? payload.dice_count`,
  `roll_pool.die_faces ?? payload.die_faces`, `roll_pool.size ?? 0`.
  `GameCheckThrowOverride.diceCount` (другие потоки) остаётся сильнее
  `roll_pool`; `GameCheckRoll::dieFaces()` для mastery/хита не меняется —
  `roll_pool` к нему не относится.
- `check-injury` — `dice_count: 4`; `check-blood-clotting` — `dice_count: 1`.
  Механика `roll` на этих карточках не нужна. `GameStrikeConsequenceWill::maim`
  больше не передаёт `diceCount`; `GameCheckThrowOverride` остаётся только
  ради динамического преимущества `IInjuryEfficiency`-хуков (`advantage`,
  без числа кубов), иначе преимущество потерять негде.
- TS: `CheckSpec.roll_pool`, `CheckCard.vue`; `CheckRollService` читает поле.
  `InjuryRollService` берёт `roll_pool.dice_count` карточки `check-injury`;
  `procedure.poolDice` больше не источник числа кубов. Если карточки
  `check-injury` нет, `InjuryRollService` бросает ошибку, а не откатывается на
  `injuryV1.poolDice`; `resolveInjuryProcedure`/`injuryV1` остаются только для
  чтения старых правил и не являются рантайм-дефолтом новой ревизии.

### 3.2 Параметры

```json
"parameters": [
  { "code": "bandage",  "type": "int",    "default": 0,     "min": 0 },
  { "code": "clotting", "type": "int",    "default": 0,     "min": 0 },
  { "code": "internal", "type": "bool",   "default": false },
  { "code": "aided",    "type": "bool",   "default": false },
  { "code": "heldBy",   "type": "holder", "default": null },
  { "code": "duration", "type": "duration", "default": null }
]
```

Закрытые типы: `int | bool | string | holder | damage_type | periodicity |
decay | dimensional | duration`. `value` — зарезервированное поле строки, не
параметр. `duration` — зарезервированный код параметра типа `duration`
(`null` — бессрочно, число — тиков осталось). `period_left` — зарезервированный
внутренний параметр `int` для счётчика периода DOT (`null` — взять период).

- Код уникален; `default` соответствует типу (кроме nullable
  `duration`/`period_left`/`holder`); `min/max` только для чисел;
  `required: true` несовместим с `default` (публикация отклоняет).
- `required: true` — поле обязательно при создании строки; без значения —
  отказ Character. Нет `required` — берётся `default`.
- `holder`: `null | string | { kind, id }`.
- `damage_type`: код живого правила (проверка публикации).
- `periodicity`/`decay`: существующие формы.
- `duration`: `null | int >= 1` при создании; код `duration` обязан иметь тип
  `duration`. Ноль и меньше получается только шагом `state_value_step` и
  сразу снимает строку.
- `period_left` не требуется в схеме; допустим только у состояния с
  `damage_over_time`. Character принимает его только для такого состояния;
  ручные операции (`GameManualSheetOperations`/API) с `period_left`
  отклоняются до Character. Тиковый движок пишет его штатным
  `patchState(parameters)`. Строковое значение `periodicity` у DOT-состояния
  обязано иметь `step: turn`, а `decay` — `fixed`/`dimensional`; иначе
  Character отклоняет запись.
- `value_min`/`value_max` (у `StateSpec`) — границы числа; допустимы только
  при `value_type: number`, каждая необязательна, если обе заданы —
  `min <= max`. Character клампит и
  одиночную запись, и результат слияния `sum`/`max`; для `independent` —
  каждую строку.
- При создании строки из `apply_state` порядок параметров:
  `operation.parameters` → дефолты `source_rule_code` (`PoisonSpec`) →
  дефолты схемы состояния. Явное значение всегда важнее шаблона. Маппинг
  `PoisonSpec`: `damage_type_code` → `damage_type_code`, `default_strength` →
  `strength`, `default_periodicity` → `periodicity`, `default_decay` → `decay`;
  копируются только коды, объявленные в схеме цели, остальные поля
  `PoisonSpec` не создают параметров.
- Неизвестный код, чужой тип, выход за границы — отказ Character.
- `parameters` в `putState`/`patchState` — частичное слияние по ключам; чужие
  ключи сохраняются. Для `flag`/`sum`/`max` существующая строка сохраняет
  `parameters`, если входящая операция их не несёт, и сливает поверх, если
  несёт; для `sum`/`max` слияние строк тоже сливает `parameters`. `CharacterRuntimeStates` **не сливает**
  runtime-строки со stored: он добавляет их в `sheet.states` с `runtime: true`
  (дедуп по `runtimeId`) и не меняет stored-строки. Агрегацию `sum`/`max`,
  параметры, suppression и ранг упадка считает `StateEffectiveFields` по всем
  строкам; поэтому `patchState`/`removeState` по id никогда не задевает
  runtime, а `stateFields` видит и stored, и runtime. `CharacterActualStateRows`
  при записи проверяет effective-ранг/подавление, но пишет только stored.
  `period_left` допустим только у состояния с `damage_over_time`; Character
  принимает его только для такого состояния (тиковый движок пишет штатным
  `patchState`), а ручные операции/API с ним отклоняются до Character.

Строка — единственная форма:

```json
{ "id": 7, "stateRuleCode": "wound", "value": 4,
  "runtime": false, "boundSourceKey": null,
  "parameters": { "bandage": 0, "clotting": 0, "internal": false,
                  "aided": false, "heldBy": null } }
```

Поля строки: `id`, `stateRuleCode`, `value`, `runtime`, `runtimeId`,
`sourceRuleCode`, `boundSourceKey`, `boundSustainId`, `maim`, `parameters`.
Плоские `bandage/clotting/...`, `dotTurnsLeft` и вложенные `wound/poison`
удаляются из DTO и строк; `period_left` живёт в `parameters`. TS-сервисы
читают/пишут `parameters`.

Ручные операции (`GameManualSheetOperations`/API) передают `parameters`
целиком или частично; `putState`/`patchState` копируют их в операцию, а
`patchState` сливает по ключам. `period_left` в ручной операции — отказ до
Character: это внутренний счётчик движка. `duration` при создании — только
`null` или `>= 1`.

#### 3.2.1 Эффективная проекция и сохранение

`StateEffectiveFields` считает `sheet.stateFields` — отдельный ключ
вычисленного листа:

```json
"stateFields": {
  "wound": { "rows": [
    { "id": 7, "value": 4,
      "parameters": { "bandage": 0, "clotting": 0 } }
  ] },
  "blood-loss": { "total": 8, "rows": [ { "value": 8 } ] },
  "attractiveness": { "total": 2, "rows": [ { "value": 2, "derived": true } ] },
  "poisoning": { "rows": [
    { "id": 9, "period": 2, "damage": { "base": 3, "size": 0 }, "decay": { "kind": "fixed", "value": 1 },
      "parameters": { "period_left": 1, "delay": 0, "strength": { "base": 3, "size": 0 } } }
  ] }
}
```

- `total` есть только у `sum`/`max` с `value_type: number`; у `independent`
  и dimensional — только `rows` (dimensional-агрегат не адресуется
  `state_total`).
- Строка `stateFields` несёт идентичность строки (`stateRuleCode`, `id`,
  `runtime`, `runtimeId`, `sourceRuleCode`, `boundSourceKey`, `boundSustainId`,
  `maim`, `derived`),
  эффективные `value` (number; для dimensional — `{base,size}`), tick-поля
  `period`, `damage`, `decay`, **raw** `duration` (параметр строки, не
  эффективное поле), raw `parameters`, а для `damage` от `state_add.amount`
  (формула или `fixed`) — `damageModifiers` (упорядоченная цепочка операций,
  которую тик применяет к вычисленной базе; пустая цепочка — база без
  модификаторов). `damage` у DOT — это база (fixed/параметр/effective value),
  цепочка — в `damageModifiers`.
- Строки `sum`/`max` — одна на код (как Character при записи); `independent` —
  по каждой. Флаг при `sum`/`max` — одна строка, при `independent` — по
  каждой (отравления); `per_unit` для строки флага равен 1. Если в старых
  данных у `sum`/`max` несколько строк, `StateEffectiveFields` сливает их
  значением и `parameters` по тем же правилам, что `CharacterActualStateRows`
  (входящее поверх существующего), а не берёт последнюю строку.
- `StateEffectiveFields` применяет к effective-строкам `suppressed_state_codes`
  и ранг упадка: suppressed-строка не даёт эффектов/тотала, из упадка остаётся
  только старший ранг. Runtime-строки участвуют в этом так же, как stored, но
  не попадают в запись; stored-строка не переписывается. Подавление и упадок —
  **проекция**, а не неявное удаление строк: `CharacterActualStateRows` только
  отказывает в записи подавленного состояния и ранга не выше текущего
  эффективного (сам ран/подавление считает по переданной проекции) и никогда
  не удаляет соседние строки. Явное снятие шкалы делает
  `GameStateDecline::operations` (`removeState` по id) и `state_value_step`/
  decay; поэтому список операций тика полон и не зависит от побочных эффектов
  `append`.

- Реальные строки в `sheet.states` не переписываются. `stateFields` — только
  чтение: `per_unit`, обзор, проверки, лимиты, формулы. Иначе `per_unit`
  применился бы к каждой суммируемой строке старого `states`.
- Синтетическая строка (`derived: true`, без `id`) строится только для
  `sum`/`max`, у которых есть `state_modify value`, но нет реальной строки.
  Для `independent` без строки проекции нет: модификатору нечего менять.
  `state_modify`-эффекты самой производной строки не применяются (иначе
  появилась бы цепочка derived→derived); её пассивные эффекты
  (`check_advantage`, `characteristic_modify`, …) применяются.
- `stateFields` не персистится. Единый `StateEffectiveFields::withoutProjection`
  вызывают `CharacterRepository::add`/`replacePayload`/`replaceSaved`/
  `replaceMigrated` и `GameNpcRepository::add`/`save`/`replaceVersion`; для
  `add`/`save` ключ вырезается из `values['sheet']`/`version['sheet']`, а не
  только из верхнего уровня `version`. Поэтому
  `applyToDocument`, `previewDocument`, `nextSheet`, `sheetAfter`, `validate`,
  `GameStrikeSheetWrites::writeNpc`, `GameChecks::writeNpc`,
  `GameEconomySheets::patchedDocument`, `GameNpcSheetRefresh` могут его
  возвращать/нести дальше: на запись он не попадёт. `CharacterSheetDocument::
  findMismatch`, `GameCharacterDiff`, `CharacterDiffService`,
  `CharacterVersionIntegrityService`, `backfillStatus` сравнивают листы без
  `stateFields`; `GameCharacterDiff`/`CharacterDiffService` также игнорируют
  `parameters.heldBy` (операционный держатель не повод для модерации, как
  раньше `wound.heldBy`). Спецветка `wound` в diff удаляется. Тот же игнор
  обязателен для `GameNpcDocument::sameDocument`/`withSheetCheck`
  (`GameNpcs::backfillFresh`, `GameNpcMassTranslate`), `backfillStatus` и
  `GameNpcTranslationDiagnostics`: иначе вычисленный `stateFields` навсегда
  делает версию «изменившейся» и пишет NPC на каждом чтении/бэкфилле.
  `CharacterHttpViewService` его не сохраняет и не сравнивает,
  но отдаёт читателю: `stateFields` входит в секцию `states` у
  `CharacterSectionMask`, а TS-проекция переносит его в
  `CharacterVersion.stateFields`.
- Читатели эффективных значений (`GameCheckRoll`,
  `GameStrikeConsequenceStates`, `GameStateIncreaseChecks`, `GameTurnSheetStates`,
  `CharacterStateDeltas`, `CharacterLiveSenses`, `CharacterResourceLimits`,
  TS `StateRuntimeEffectsService`/обзор) требуют `stateFields`; если его нет —
  `GameInvalidException`/`CharacterInvalidException` (TS — `Error`), а не
  тихое чтение сырых `states`. Серверные входы (Character, Game-снимок,
  NPC-refresh, ответ save) считают `stateFields` через
  `Character::fromDocument`/`StateEffectiveFields` до чтения: `CharacterSave::
  savedView` строит лист через `Character::fromRecord`, а не отдаёт сырой
  `getSheet()`. Исключение — маскированный HTTP-ответ без секции `states`:
  там нет ни `states`, ни `stateFields`, и TS-обзор/эффекты видят пустой набор
  (это видимость, а не fallback). Если `states` непуст, а `stateFields` нет —
  ошибка. Отдельного «режима без проекции» нет: `GameCheckSpecs`
  получает необязательный `ICharacterSheets` только ради тестов и больше не
  имеет ветки «сырой лист» — зависимость обязательна; `GameChecks::sheet` и
  `GameBattleOrder::sheet` для NPC идут через строгий `GameNpcSheetRefresh`, а
  не через `version['sheet']`; `GameActionPerformDocument` перед
  `previewDocument` считает `stateFields` документа.
- `GameTurnSnapshot` для NPC и `GameStrikeSheets::project` при отсутствии
  runtime-строк тоже отдают пересчитанный лист со `stateFields`, а не сырой
  `version.sheet`; иначе тики/проверки на NPC теряют модификаторы.
  `GameNpcSheetRefresh` не глотает ошибку сборки: `apply` всегда строгий
  (бросает `GameInvalidException`, без «режима для тиков» и без возврата
  сырого `version.sheet`). `GameStrikeSheets::getNpcSheet` больше не имеет
  раннего `return $sheet` при отсутствии `spaceId`/`rulesRevision`/`choices`.
- Порядок вычисления: в каждом из трёх проходов `livePasses` сначала
  `StateEffectiveFields` считает `stateFields` по сырым строкам и
  характеристикам предыдущего прохода; на первом проходе контекст строится из
  `CharacterLiveBases` (базы/выборы без state-дельт), поэтому
  характеристико-зависимая формула модификатора не падает на пустом контексте.
  Затем `CharacterLiveCharacteristics` считает характеристики уже с
  effective-строками, затем ресурсы. `CharacterStateDeltas`/`stateResourceLimits`/`activeSenses`
  читают `stateFields`. `livePasses` делает ровно три прохода и сравнивает
  `stateFields`/характеристики/уровни последних двух; расхождение —
  `CharacterInvalidException` («state fields did not converge»), а не тихое
  использование третьего прохода. Тест на стабильность обязателен; контент с
  характеристико-зависимым грантовым `value` должен сходиться за два прохода.
- В тиках `stateFields` — рабочая копия: после любого изменения `value` или
  `parameters`, которое читает следующий эффект (`parameter_check`,
  `state_value_step`, `state_add`, `state_raise`, `state_check`, damage), totals,
  tick-поля и строка обновляются, чтобы следующие формулы видели новое
  значение.
  Формулы пассивных модификаторов при этом **не пересчитываются**: перед
  тиками `StateEffectiveFields` фиксирует `modifierPlan` (сырые значения/
  totals источников и порядок цепочек), рабочая копия применяет его к
  изменившимся базам. Новая строка получает цепочки плана для своего кода/
  строки и clamp по `value_min/max`; если для неё цепочки нет — базу без
  модификаторов. Пассивные
  эффекты новой строки (лимиты/помехи/характеристики) вступают в силу при
  следующем пересчёте листа, а не внутри текущего тика; тики читают только
  `stateFields` и не пересчитывают пассивные эффекты.
  `CharacterActualMutations::stateReport` для проверок прироста берёт
  эффективные totals (before — через `StateEffectiveFields`, after — из
  рабочего `stateFields` для тиков и из `previewDocument` для действий), а не
  сырые строки.
  `GameStrikeConsequenceStates::stored`/`GameStrikeConsequenceWill`/
  `GameStrikeConsequenceEffects::exhaustionTotal` тоже читают effective
  totals.
- Гранты дают один модификатор на активный грант; эффект состояния — один
  модификатор на строку источника (для `sum`/`max` строка одна, для
  `independent` — по каждой). Грант `value` считается в контексте экземпляра
  способности: уровень выбора, характеристики и `parameters` этого экземпляра.
  `StateEffectiveFields` принимает `slice`, `sheet`, `choices`, `abilityLevels`;
  `FormulaContext` строится из sheet + уровней. Сервис подключается и в
  `GameStrikeHttpFactory` для тикового пересчёта.


### 3.3 Тиковые эффекты

```json
{ "type": "state_add", "target_state_code": "blood-loss",
  "amount": { "type": "fixed", "value": 1 }, "per_unit": false }
{ "type": "state_raise", "target_state_code": "exhaustion",
  "every": 10, "offset": 0 }
{ "type": "state_value_step", "field": "value",
  "amount": { "type": "fixed", "value": -1 }, "remove_at_zero": true }
{ "type": "parameter_check", "check_code": "check-blood-clotting",
  "parameter": "clotting", "on_success": "add_rating", "clamp_max": "value" }
{ "type": "state_check", "check_code": "check-injury",
  "target_state_code": "maim", "at_least": 40, "step": 10,
  "difficulty": { "kind": "exponential", "base": 2 },
  "write": "failure", "when": "increased" }
{ "type": "damage_over_time", "damage": { "kind": "value" },
  "damage_type_code": "fire",
  "periodicity": { "kind": "literal", "value": 1, "step": "turn" },
  "decay": { "kind": "fixed", "value": 1 } }
{ "type": "damage_over_time", "damage": { "kind": "parameter", "parameter": "strength" },
  "damage_type_code": "poison-1" }
```

- `state_add` — прибавить к цели. Цель — только `value_type: number` с
  `aggregation: sum` (для `sum` `putState(value: amount)` прибавляет);
  `max`/`independent`/`flag` в цели — ошибка публикации; цель не может
  совпадать с кодом источника (иначе ребро графа — цикл). Источник может быть
  любым (`sum`/`max` — одна effective-строка, `independent` — по каждой):
  `per_unit` умножает `amount` на effective-значение этой строки из рабочего
  `stateFields` (dimensional — `toInteger` в PHP / `toNumber` в TS; flag — 1).
  `amount <= 0` — операции нет. `target: damage`-цепочка
  применяется к вычисленному `amount` после формулы и `per_unit`; итог
  `<= 0` — операции нет. Цепочка ищется по коду цели во всей ревизии и
  доступна из плана (`StateFieldPlan::damageChain`) до появления строки цели:
  первый `state_add` в новую цель уже делится/умножается.
- `state_raise` — производный вклад источника в цель:
  `floor((source_total − offset) / every)`. Проекция добавляет цели строку
  `derived: true` с `sourceRuleCode` источника; `total` цели = её собственные
  строки + вклады. Поэтому вклад виден отдельно («2 своих, 1 от кровопотери»)
  и исчезает вместе с уменьшением источника; в `sheet.states` он не пишется.
  Тик только сообщает прирост для `increase_check_code`. Источник и цель —
  только `value_type: number` с `sum`/`max`; `every > 0`, `offset >= 0`,
  при `source_total < offset` вклад 0. `independent` не поддерживается ни у
  источника, ни у цели: ревизия 80 переводит истощение на `sum`.
  `source_total` — effective-значение; цель не должна иметь
  `state_modify value` ни от эффекта, ни от гранта (иначе абсолютная запись
  неоднозначна) — проверка публикации по всей ревизии.
- `state_value_step` — шаг `value` (только `value_type: number`) или
  `parameters.duration` (`field: "duration"` — алиас зарезервированного
  параметра; `field` — закрытый список `value | duration`). `amount` — скалярная
  формула; она видит effective-проекцию, но
  шаг применяется к **сырому** `value`/параметру строки (иначе пассивный
  модификатор применился бы дважды). Выполняется по каждой effective-строке;
  пишется абсолютным `patchState(id, ...)`, не `putState` (иначе `sum`
  прибавил бы шаг к себе). `duration: null` — бессрочно, шага нет. Для
  `field: "duration"` сырой результат `<= 0` всегда снимает строку
  (срок истёк), `remove_at_zero` на duration не влияет. Для `field: "value"`
  `remove_at_zero` (по умолчанию `false`) снимает строку при **сыром**
  результате `<= 0` (до clamp), иначе значение клампится по `value_min/max`.
  После шага `stateTotals`/`stateFields` рабочей копии обновляются; для
  `runtime`-строки изменение живёт только в рабочей копии.
- `parameter_check` — проверка карточки `check_code`; выполняется по каждой
  effective-строке; параметр — `int`; `difficulty` — необязательная скалярная
  формула, по умолчанию `fixed 0` (не `CheckDifficulty` карточки). По успеху
  `on_success: add_rating` добавляет рейтинг только при
  `success && rating > 0` (не 1); `clamp_max: "value"` клампит к effective-силе
  строки (`toInteger`/`toNumber` для dimensional), число — к числу. Нет
  успеха/рейтинг `<= 0` — параметр не меняется.
  Бросок возвращается в `rolls` с `text` = имя карточки проверки.
- `state_check` — проверка при пороге; источник — только `value_type: number` с
  `sum`/`max`; цель — `flag` или `number` (dimensional-цель отклоняется: запись
  рейтинга не является `{base,size}`). Выполняется только при
  `source_total >= at_least`; сложность `StateCheckDifficulty` (`exponential`,
  `base`): `base^floor((source_total − at_least)/step)`; `at_least >= 0`,
  `step > 0`, `base >= 1`; `difficulty` и `write` обязательны. `when`:
  `increased` (по умолчанию) — только если `source_total` больше снимка
  `stateTotals` этого кода, снятого один раз в начале `buildState` (до любого
  тикового эффекта, runtime-строки уже включены). Снимок не обновляется между
  проверками: две проверки одного источника в одном ходу видят один и тот же
  прирост. `always` — каждый тик. `write`: `rating` — сырой рейтинг, пишется только при
  `rating > 0`; `success` — 1 при успехе; `failure` — `-rating` при
  `rating < 0`. Нулевой результат — операции нет. Для `number`-цели это
  `putState(value)`: `sum` прибавляет, `max` берёт максимум, `independent`
  создаёт строку; абсолютной записи нет (её заменяет `state_raise`/грант).
  Если цель — `flag`, допустим только `success` и строка без `value`. Цель с
  флагом `maim` требует `write: failure`; записанное значение (`-rating`) —
  сила увечья, и ровно для неё строится `maim`-sidecar из общей таблицы
  `GameStrikeConsequenceRules::maimSidecar` (в TS — `InjuryRollService`);
  запись без sidecar — ошибка, при `rating >= 0` — ни строки, ни sidecar.
  Проверка карточки даёт пул через `CheckSpec.roll_pool`; `diceCount` в коде не
  передаётся; преимущество `IInjuryEfficiency`-хуков идёт отдельной дельтой
  через `GameCheckThrowOverride.advantage`. Цель не должна иметь
  `state_modify value` (как у `state_raise`) и `increase_check_code` (иначе на
  один тик придутся две проверки); `at_least`/`step` считаются по
  effective-источнику.
- `damage_over_time` — урон в HP через тот же боевой конвейер деления и урона
  (`GameStrikeConsequences`/`GameStrikeSplits`), а не прямая запись HP:
  endurance, hooks и accumulated damage сохраняются, броска попадания и defense
  нет (как в текущем DOT). Выполняется по
  каждой effective-строке. `damage`: `{ kind: value }` — effective-значение
  строки (рабочая проекция, не сырое; не для `flag`), `{ kind: fixed, amount:
  n }` — число,
  `{ kind: parameter, parameter: code }` — параметр строки (например,
  `strength` яда; `int` или `dimensional`). `stateFields` хранит **базу**
  `damage` (число из `fixed`, значение параметра или effective `value`) и
  цепочку `damageModifiers`; тик применяет цепочку к базе. База
  `damage.kind: value` пересчитывается рабочей копией при изменении `value`
  строки. `damage` берётся из тика
  (`kind`), а `damage_type_code`, `periodicity`, `decay` — из одного
  источника: если в схеме состояния объявлен параметр с этим кодом, тик не
  вправе объявлять одноимённое поле (публикация отклоняет); значение берётся
  из строки (явный `null` — «значения нет», без проваливания в поле тика) или
  из дефолта схемы. Если параметра нет — поле тика и есть дефолт карточки.
  Встроенные дефолты только когда нет ни параметра, ни поля: период `1`/`turn`,
  decay `0`; `damage_type_code` обязателен и должен резолвиться (иначе
  публикация отклоняет). `periodicity.step` для тика — только `turn`; другой
  шаг — ошибка публикации. Период хранится в `parameters.period_left`: при
  первом тике `period` уменьшается на 1, урон идёт при `period_left <= 0`,
  после чего счётчик сбрасывается в `period`. Для `period = 1` урон каждый тик,
  счётчик не пишется. Урон `<= 0` урона не наносит, но decay/period всё равно
  обновляются. `decay` уменьшает **сырое** `value` (только
  `value_type: number`/`dimensional`; `flag` с `damage.kind: value` — ошибка
  публикации) при `damage.kind: value` или **сырой** параметр при
  `damage.kind: parameter`. `decay` — размерное число: `fixed n` — то же
  самое, что `{n|0}`, и вычитается из сырого значения абсолютно. Для
  dimensional значения/параметра вычитание идёт по правилам
  `DimensionalNumber`: `{4|1} − {1|0} = {7|0}`, затем `{6|0}` и т.д.;
  строка снимается, когда результат стал `<= 0`. Урон тика считается до
  выведения, поэтому тик, обнуливший силу, ещё наносит урон.
  Effective-проекция пересчитывается после decay. Для
  `damage.kind: fixed` decay не применяется. `damage_over_time` на
  runtime-строке с периодом `> 1` — ошибка игры: расписание живёт в active
  effect. Позиция `damage_over_time` в `ticks` не задаёт фазу: DOT всегда
  выполняется после state-эффектов и increase-проверок, в порядке кода
  состояния, внутри кода — по `id` строки (runtime — `runtimeId`/порядок
  массива). Состояние, которому нужен DOT **до** собственного
  `state_value_step`/`state_add`, в v1 не выражается; для горения/яда это не
  требуется. Остаток повреждений (`damage_remainder`) снимается **после** DOT:
  иначе урон тика остаётся на листе как накопленные повреждения следующего хода.
  В чат пишется не только наложение, но и каждый тик: повреждение, истощение,
  проверка Воли и проверка увечья — тем же тредом, что и ход (`kind: dot`).

- **Задержка DOT — параметр `delay` (целые ходы, дефолт `0`).** Параметр
  объявляется в схеме состояния (`type: int`), поэтому применяющая сторона
  может задать его на строке (мастер/предмет/способность). Пока `delay > 0`,
  тик уменьшает его на 1 и не наносит урон и не применяет decay. На ходе, где
  `delay` стал `0`, первый тик срабатывает сразу, а `period_left` после него
  начинается заново. Так выражаются отложенные яды: «через ход» — `delay: 1`,
  «через час» — `delay: 600`, «через сутки» — `delay: 14400`.

`state_check` не дублирует `increase_check_code`: проверка прироста (Воля)
остаётся отдельной связкой целевого состояния и вызывается после тиков через
`GameStateIncreaseChecks`/`increase_check_code.outcomes`. Тиковый движок
передаёт в отчёт только приросты от `state_add`/`state_raise`; операции урона
и `state_value_step` в него не входят: иначе Воля за урон и за истощение
сработает дважды, а self-step не является внешним применением. Для прироста с
проверкой карточка использует `state_add`. `GameTurnEndSheet`
строит рабочую копию state-операций, прогоняет `GameStateIncreaseChecks` по
ней, добавляет DOT/несспековые операции и только потом пишет накопленный
список в базовый лист. Отчёт фиксируется до `damage_over_time`, как и текущий
порядок «кровь → DOT».

#### Модель выполнения

| Эффект | Область | Пишет |
| --- | --- | --- |
| `parameter_check` | каждая effective-строка | `parameters` этой строки |
| `state_value_step` | каждая effective-строка | `value`/`parameters.duration` строки |
| `damage_over_time` | каждая effective-строка | HP и операции урона |
| `state_add` | каждая effective-строка источника | `putState(value)` в цель `sum` |
| `state_raise` | состояние (агрегат) | `putState(value: delta)` для `sum`, `putState(value: target)` для `max` |
| `state_check` | состояние (агрегат) | `putState` в цель (flag/number) |

Тики работают по копии листа в памяти: результат предыдущего эффекта виден
следующему (свёртывание → закрытость → кровь → истощение). Все операции
(включая последствия `damage_over_time`, `removeState`, явные `removeState`
шкалы упадка от `GameStateDecline`) применяются к рабочей копии, чтобы
следующие тики и формулы видели новые значения. Наружу отдаются операции для
Character, а не прямые записи.
`stateFields`/`stateTotals` рабочей копии обновляются после любого изменения
`value` или читаемых `parameters` (применением `modifierPlan`, без пересчёта
формул модификаторов). Если self-эффект снял строку (`remove_at_zero`, decay),
последующие эффекты этой строки пропускаются; другие строки/состояния
продолжаются. Производные (`derived: true`) строки не тикаются.
`state_add`/`state_raise`/`state_check` всегда пишут **stored**-строку: если
строки нет — создают её, если есть runtime-строка — она не патчится, а
эффективное значение считается по stored + runtime в `stateFields`. Поэтому
цель-«только runtime» не пропускается: иначе чужой временный эффект молча
отменял бы кровь/истощение/увечье. `runtime`-строки читаются и
дают внешние
эффекты, но self-записи (`parameter_check`, `state_value_step`, `period_left`,
decay) по ним не персистятся: сроком управляет `game_active_effect`.

Результат `buildState` — `{stateOperations, rolls, increaseCodes,
increaseReport, working}` (`increaseReport` — effective before/after по
`increaseCodes`, `working` = `{sheet, stateFields, modifierPlan}`); `buildDots` —
`dotOperations`/`rolls`; `buildPhases` — `phaseOperations`.
`rolls` собирает `parameter_check`/`state_check` (текст — имя карточки
проверки). `state_add` в один и тот же код за ход даёт одну строку чата с
именем целевого состояния и суммой (`rolls[]` с `base` = сумма, `text` = имя
цели); отдельного хардкода `'Кровь'`/`'Свёртывание'`/`'Увечье крови'` нет.



### 3.4 `state_modify`

Эффект состояния (`effects`) и грант способности — одна форма. Это пассивный
модификатор, не тик.

```json
{ "type": "state_modify",
  "target_state_code": "poisoning",
  "target": "period",
  "operation": "multiply",
  "value": { "type": "fixed", "value": 2 },
  "per_unit": false }
```

```json
{ "type": "state_modify",
  "target_state_code": "blood-loss",
  "target": "damage",
  "operation": "divide",
  "value": { "type": "fixed", "value": 2 },
  "source_code": "from-wooden-flesh",
  "permanent": true }
```

```json
{ "type": "state_modify",
  "target_state_code": "attractiveness",
  "target": "value",
  "operation": "add",
  "value": { "type": "ability_level", "ability_code": "appearance" },
  "source_code": "from-appearance",
  "permanent": true }
```

- `target` (закрытый): `period | value | damage | decay`.
- `operation` (закрытый): `multiply | divide | add | subtract | set`.
- `value` — `ScalarFormula`; отсутствует только для `decay` с `operation: set`.
- `decay` — `StateDecay`; обязателен только для `target: decay` с
  `operation: set` (заменяет узел decay целиком) и у других целей/операций
  запрещён. Для числовых операций над `decay` база — decay тика (нет поля —
  `fixed 0`), а модификатор задаёт только `value`.
- `per_unit` — у эффекта состояния множитель — **сырое** значение этой строки
  источника (flag = 1, number = value, dimensional = `toInteger` в PHP /
  `toNumber` в TS); у гранта —
  уровень выбранного экземпляра способности (не уровень блока). Для `sum`/`max`
  сырое значение — агрегат, для `independent` — строка. Effective-значение
  здесь не берётся: модификатор не должен зависеть от собственного результата.
  Это правило **только** для `state_modify` (и формул его `value`): остальные
  пассивные эффекты (`check_advantage`, `characteristic_modify`,
  `resource_limit_modify`, `sense_status`) берут effective-значение из
  `stateFields`, поэтому производная строка (attractiveness) даёт им величину.
  У тика `state_add` правило тоже effective (рабочая проекция). Цикл
  «характеристика → формула модификатора → value → per_unit → характеристика»
  не выражается обходом вперёд: он ловится сходимостью `livePasses`.
- `source_code` — метка источника (например, `from-appearance`), не код
  правила; у гранта обязательна, у эффекта необязательна.
- `value` у гранта считается в контексте экземпляра способности: уровень
  выбора, характеристики и `parameters` этого экземпляра. Грант из блока
  ниже купленного уровня действует, только если он `permanent`; иначе —
  только блок ровно купленного уровня. Это совпадает с TS
  `forEachActiveGrant` (`permanent !== false` по умолчанию). PHP
  `CharacterAbilityGrantReader`/`CharacterDonorGrant` расширяются уровнем
  выбора, `parameters` и instance key, иначе грант с формулой на параметры
  неоднозначен. Reader берёт экземпляр из `CharacterChoices::getAbilities()`
  по `ruleCode`/`domain`; несколько экземпляров дают несколько грантов.
  Производные способности (`aggregate`/`derived_level`) входят с пустыми
  `parameters` и вычисленным уровнем; `StateEffectiveFields` получает их через
  тот же reader, а не отдельный обход.
- `permanent` — только у гранта. Нет поля — `true` для всех грантов (единое
  правило PHP/TS, без разных дефолтов по типу гранта). `permanent: false` —
  грант действует только на уровне своего блока. У эффекта `permanent` —
  ошибка публикации.

Смысл целей:

- `period` — эффективный период `damage_over_time` (не `state_add`).
  `state_add` выполняется каждый тик. База — `periodicity.value` тика или
  параметра строки/схемы `periodicity`; нет нигде — 1. `step` — только `turn`.
- `damage` — эффективный скалярный выход тика: `amount` у `state_add` или урон
  `damage_over_time` с `damage.kind: fixed` либо `parameter` типа `int`.
  Цепочка модификаторов хранится в `stateFields` (`damageModifiers`) и
  применяется к вычисленной базе в тике; для `state_add.amount` это позволяет
  менять формулу, не замораживая её значение.
  Для `damage.kind: value` цель `damage` запрещена: там урон — это значение
  состояния, менять надо `value`. Dimensional-урон (`value`-состояние,
  `strength` яда) целью `damage` не меняется; для сопротивления яду —
  `characteristic_modify` со scope `damage_type_codes`. Древесная плоть режет
  прирост крови: цель — `blood-loss`, потому что это цель `state_add`; рана
  только объявляет тик.
- `value` — эффективная числовая величина состояния для чтения/показа и
  `per_unit`-эффектов; не персистится. Для `independent` — по строке, для
  `sum`/`max` — по агрегату. Только `value_type: number`. База — сырое
  значение; clamp — по границам карточки.
- `decay` — шаг затухания `damage_over_time`. Новая публикация допускает
  только `fixed`/`dimensional`; это размерное число, и `fixed n` равно `{n|0}`.
  Вычитание абсолютное, по правилам `DimensionalNumber`; строка снимается,
  когда результат `<= 0`. `characteristic`/`check` — старый формат: парсер их
  читает, но рантайм не вычисляет и публикация новой ревизии отклоняет.
  Нет `decay` у тика — база `fixed 0`.
- `duration` — параметр строки, **не** цель `state_modify`. Задаётся при
  создании (`apply_state.parameters`/редактор/API), `state_value_step` с
  `field: "duration"` уменьшает raw-значение; `null` — бессрочно; ноль снимает
  строку. Пассивный модификатор длительности не применяется: продление
  существующей строки — отдельный примитив следующего захода (зелья используют
  стартовое значение).

Для `state_add.amount` (формула или `fixed`) `StateEffectiveFields` не
вычисляет готовый `damage`: он собирает `damageModifiers` (упорядоченную
цепочку `multiply/divide → add/subtract → set → clamp → floor`). Тик вычисляет
базу (`amount`-формула/число × `per_unit`), затем применяет цепочку. Это
сохраняет живые формулы и не замораживает значение до тиков.

Проверки публикации:

- `target_state_code` — живое состояние.
- `target: value` — `value_type: number`; `value_min`/`value_max` — каждая
  необязательна, если обе заданы `min <= max` (иначе отказ). `value_min/max`
  у не-числа — ошибка.
- `target: period|decay` — у цели ровно один `damage_over_time`: нет DOT и
  несколько DOT — разные ошибки. `state_add` к этим целям отношения не имеет.
- `target: damage` — ровно один damage-выход: DOT с `damage.kind: fixed` или
  `parameter` типа `int`, либо цель `state_add`. DOT любого kind вместе с
  `state_add`-целью — отказ: `damageModifiers` не различает выходы, и
  модификатор применился бы дважды. Несколько DOT у цели — отказ.
  `damage.kind: value` и dimensional-параметр — отказ: там меняется `value`
  или `characteristic_modify`. Для формулы `state_add.amount` цепочка
  допустима.
- Грант `state_modify` проходит те же проверки цели и выхода, что и эффект;
  инертный грант не публикуется молча.
- `operation: divide` — делитель не может быть литеральным нулём; ноль в
  рантайме — `RuleInvalidException`.
- `operation: set` — не больше одного `set` на пару «цель + поле» во всей
  ревизии; применяется после сложения и умножения.

Композиция и источники:

1. База: параметр строки → дефолт схемы → дефолт эффекта/поля.
2. Умножение/деление (`multiply`/`divide`), включая `per_unit`-множитель.
3. Сложение/вычитание (`add`/`subtract`).
4. `set`, если он есть.
5. Clamp: `period >= 1`, `damage >= 0`, `decay >= 0`,
   `value` по `value_min`/`value_max` (каждая граница — если задана).
6. Floor в конце.

Деление накапливается рационально; floor применяется один раз в конце, иначе
`10 / 3 * 3` дало бы 9. `set` после сложения/умножения, поэтому он
перекрывает накопленное.

Порядок источников детерминирован: сначала эффекты состояний
(код источника → id строки, для runtime — `runtimeId`/порядок массива →
индекс эффекта), затем гранты
(код способности → instance key → уровень блока → индекс гранта). Это
фиксирует порядок `subtract` относительно `add`; `multiply`/`divide`
коммутативны, `set` один на пару. Формула модификатора читает **базовые** (сырые) значения
источника через `state_field` без `state_code` и цели через `target_field`;
рекурсии «цель → модификатор → цель» нет. `stateTotals` для модификаторов —
снимок до тиков. `target_field` для `independent` читает конкретную строку
цели, для `sum`/`max` — **сырой** агрегат; если реальной строки нет (derived),
`target_field value` даёт 0, `parameters.*` — «нет значения», а не
вычисленную проекцию (иначе модификатор читал бы собственный результат). Если цель `independent`, формула модификатора
вычисляется **на каждую строку цели** (с этой строкой как `targetState`), а
не один раз: иначе `target_field` неоднозначен. Для `sum`/`max` — один раз на
агрегат. Грант даёт одно правило модификатора; для `independent`-цели оно
применяется к каждой строке, для `sum`/`max` — один раз.

Производные `value`: если у `sum`/`max`-состояния есть модификаторы `value`,
но нет реальной строки (привлекательность), `StateEffectiveFields` строит
неперсистируемую проекцию с базой 0 и тем же clamp. Для `independent` без
реальной строки проекции нет. Проекция живёт в `sheet.stateFields` (раздел
3.2.1), а не в `sheet.states`; `states` не переписываются. Она видна обзору,
`check_advantage per_unit`, `characteristic_modify per_unit`, лимитам ресурсов
и формулам, но не тикается и не пишется. Грант исчез — проекция исчезла.
Читатели состояний (`StateRuntimeEffectsService`, `GameCheckRoll`,
`CharacterStateDeltas`, `CharacterSheetLive`, `GameStrikeConsequenceStates`,
`GameStateIncreaseChecks`, обзор) читают `sheet.stateFields`, а не сырой
`sheet.states`; иначе производная строка не даст эффектов. Game получает
`stateFields` из вычисленного листа и не протаскивает `choices` в каждую
проверку; `choices` нужны только `Character` и тиковому движку при
пересчёте рабочей проекции.

Производные `value` не участвуют как вход других модификаторов: формулы
модификаторов читают сырые значения источника/цели. Иначе две производные
строки могли бы ссылаться друг на друга; цепочек derived→derived нет.

`state_modify` в `effects` не применяется как обычный эффект. В PHP его не
трогают `CharacterStateDeltas`, `CharacterSheetLive::stateResourceLimits`,
`CharacterLiveSenses` и `GameCheckRoll`; в TS его пропускает
`StateRuntimeEffectsService`. Читают его только
`StateEffectiveFields`/`StateFieldModifiers`. Иначе значение применилось бы
дважды.

Эффект состояния даёт один модификатор на строку источника (`sum`/`max` —
одна строка, `independent` — по каждой); грант — одно правило на активный
грант. Для `independent`-цели модификатор применяется к каждой её строке
(формула пересчитывается с этой строкой как `targetState`), для `sum`/`max` —
к агрегату один раз; иначе поле «период» на нескольких отравлениях изменилось
бы только у одного. `modifierPlan` хранит снимок источника/цели и цепочку;
`target_field` в формуле тоже берётся из этого снимка (до тиков), а не из
меняющейся рабочей копии. Если
строка-источник снята self-эффектом, её модификаторы больше не применяются.

Существующий грант `state_modify` (`state_code`, `amount`) заменяется этой
формой; жёсткая ветка attractiveness в `CharacterEditorService` удаляется.
`StateModifyGrant` получает `target_state_code`, `target`, `operation`,
`value`, `per_unit`, `source_code`, `permanent`; `state_code`/`amount` —
ошибка новой публикации. Старая форма читается как `target: value`,
`operation: add`, `value: amount`, `per_unit: false`; `permanent` старой формы
по умолчанию `true` (единое правило), новой — тоже `true`. Смешивать ключи
нельзя.
Чтобы эффект и грант не разошлись, общие поля (`target_state_code`, `target`,
`operation`, `value`, `per_unit`, `source_code`) живут в одном value-object
`StateModify`; `StateModifyEffect`/`StateModifyGrant` — только обёртки
(`StateEffect`/`AbilityGrant`) с `permanent` у гранта.



### 3.5 Формульный контекст

Расширяем `FormulaContext` (не второй вычислитель):

```text
+ stateRows: map<code, list<row>>
+ stateTotals: map<code, int>
+ stateRow: { code, value, dimensionalValue, parameters } | null
+ targetState: { code, value, dimensionalValue, parameters } | null
+ findStateField(field, stateCode?)
+ findTargetField(field)
+ findStateValue(code)
+ findStateTotal(code)
+ isStatePresent(code)
```

`stateRows`/`stateTotals` наполняет `StateEffectiveFields` и кладёт в
`sheet.stateFields`; `CharacterSheetLive` передаёт его в контекст.
`ICharacterFormulaContexts::build` собирает `stateRows`/`stateTotals` из
`sheet.stateFields`; Game читает их оттуда же, а тиковый движок держит рабочую
карту и обновляет её после любого изменения `value`/`parameters`
(`state_add`, `state_raise`, `state_check`, `state_value_step`, damage).
Тиковые формулы (`state_add.amount`, `parameter_check.difficulty`) видят
рабочую effective-проекцию; формулы пассивного `state_modify` — сырой снимок
до тиков. Для этого `StateEffectiveFields` сам собирает **сырой** снимок
(агрегированные строки/тоталы из `sheet.states` + runtime) и передаёт его
`StateFieldModifiers`; `sheet.stateFields` на этом шаге ещё не существует.
Публичный `ICharacterFormulaContexts::build` требует `sheet.stateFields` и
бросает, если ключа нет; отдельного «режима без проекции» нет. В пассивном
`state_modify` `state_field`/`state_total`/`state_present`/
`target_field` читают **сырые** строки/тоталы/наличие (без уже применённых
модификаторов), поэтому
модификаторы не зависят друг от друга и порядок источников не влияет; циклы
«модификатор A читает effective B, B читает effective A» невозможны по
построению. `stateRow` — текущая строка источника (в тике/эффекте),
`targetState` — цель `state_modify` (для `independent` — конкретная строка,
для `sum`/`max` — агрегат). Все конструкторы `FormulaContext`
(`CharacterLiveDeltas`, `CharacterLiveBases`, `CharacterLiveSenses`,
`CharacterResourceLimits`, `CharacterFormulaContexts`, `StateFieldModifiers`)
передают новые поля; `mergeCharacteristics`, `withCharacteristic`,
`withActionCharacteristic`, `withActionCharacteristics`,
`withActionCharacteristicModifier` и их TS-аналоги их копируют. Пропуск
любого копирования — тест-падение, а не тихая потеря состояния.

Размерное значение: PHP-строка хранит `value: {base,size}`; в контексте это
`value` (int) или `dimensionalValue` (`{base,size}`) — одна проекция, не два
источника. TS `CharacterStateValue.dimensionalValue` — та же проекция на
HTTP-границе.

Новые закрытые скалярные узлы (точные формы):

```json
{ "type": "state_field", "state_code": "wound", "field": "value" }
{ "type": "state_field", "field": "parameters.clotting" }
{ "type": "target_field", "field": "value" }
{ "type": "target_field", "field": "parameters.strength" }
{ "type": "state_total", "state_code": "blood-loss" }
{ "type": "state_present", "state_code": "poisoning" }
{ "type": "add", "items": [ { }, { } ] }
{ "type": "subtract", "items": [ { }, { } ] }
{ "type": "multiply", "items": [ { }, { } ] }
{ "type": "floor_div", "dividend": { }, "divisor": { } }
{ "type": "min", "items": [ { }, { } ] }
{ "type": "max", "items": [ { }, { } ] }
{ "type": "clamp", "value": { }, "min": { }, "max": { } }
{ "type": "if",
  "condition": { "type": "is_set", "field": "parameters.heldBy" },
  "then": { }, "else": { } }
```

- `state_field.field`: `value` или `parameters.<code>`. Скалярно допустимы
  `flag` (наличие = 1), `number` и `dimensional` (`toInteger` в PHP /
  `toNumber` в TS); `bool` читается через
  `is_true`, `holder`/`string` — через `is_set`/`if`; иначе
  `RuleInvalidException`. `state_code` не задан — текущая строка источника;
  вне строкового контекста (грант, обычная формула) это
  `RuleInvalidException`. `state_field` по чужому коду — ребро зависимости
  `чужой код → владелец`; по своему коду — чтение рабочей проекции без ребра.
  Читает effective-проекцию: у `sum`/`max` одна
  строка, у `independent` строк несколько — это `RuleInvalidException`
  (для агрегата есть `state_total`).
- `target_field.field`: `value` или `parameters.<code>`; читает цель
  `state_modify` (для `independent` — конкретную строку, для `sum`/`max` —
  агрегат; `value` у `flag` — 1). Вне контекста `state_modify`
  (тик, обычная формула, грант без цели) — `RuleInvalidException`. В
  `StateTickGraph` рёбер не даёт: модификаторы считаются до тиков.
- `state_total` — только для `value_type: number` с `sum`/`max`; нет строк —
  0. Свой код читает текущую рабочую проекцию и ребра не даёт; чужой —
  зависимость `чужой код → владелец`.
- `state_present` — условие: в effective-проекции есть **stored/runtime**
  строка кода; `derived: true` присутствием не считается. Это читатель флага;
  `state_total` флаг не адресует. `state_code` обязателен, даёт ребро
  `чужой код → владелец`; допустим только как условие `if`, не как число.
- `add`/`multiply`/`min`/`max` — непустой `items`; `subtract` — левая свёртка
  по `items` (минимум два).
- `floor_div` — целое частное вниз; делитель 0 — `RuleInvalidException`.
- `clamp` — `min`/`max` необязательны; если оба заданы, `min <= max`.
- `if` — условие: `is_set` (параметр задан и не `null`), `is_true` (bool
  истинен), `gte` (`left >= right`, поля `left`/`right` — скалярные формулы),
  `state_present` (есть stored/runtime-строка кода). Ветки — скалярные формулы.
  `field` условия `is_set`/`is_true` — `parameters.<code>`: в контексте
  строки (тик/эффект) это `stateRow.parameters`, в контексте способности
  (грант/формула способности) — параметры экземпляра; в контексте без строки
  и без способности узел — `RuleInvalidException`. `and`/`or` не вводятся:
  вложенные `if` выражают то же без нового вычислителя.

Рёбра для `StateTickGraph` дают только формулы внутри `ticks` и тиковые
`target_state_code`. Формулы пассивного `state_modify` (и грантов) в порядок
тиков не входят: модификаторы считаются до тиков.


Неизвестный узел — `RuleInvalidException`; никакого `eval`. Оба рантайма
разбирают один набор. `Formulas::scalarNode` (PHP) и
`FormulaValidationService`/`FormulaEvaluationService` (TS) получают одни и те
же формы.

Рана через спеку:

```text
closure     = min(value, bandage + clotting)
closureHeld = if(is_set(heldBy), max(closure, 1), closure)
tick        = max(0, value - closureHeld)
```

### 3.6 Порядок и композиция

Каждый тиковый эффект даёт ребро «источник → цель». Дополнительно рёбра дают
явные ссылки формул на **чужой** код (`state_field` с чужим `state_code`,
`state_total`, `state_present`): зависимый код выполняется после источника.
Ссылка на **свой** код (`state_field`/`state_total` без чужого кода) — чтение
текущей рабочей проекции, ребра не даёт (иначе получился бы ложный self-цикл).
Узлы графа — все коды с тиками плюс все коды, на которые ссылаются
`target_state_code`/`state_field`/`state_total`/`state_present`; ссылка на
код, которого нет в ревизии, — ошибка публикации. Один общий сервис графа живёт в `Rule`-слое
(не в Game), чтобы публикация и рантайм не строили два разных порядка:
`StateTickGraph` (PHP) / `StateTickGraphService` (TS). Сервис не зависит от
`CharacterRuleSlice` (это DTO Character-слоя): вход — `map<code, StateSpec>`
или `map<code, list<StateTickEffect>>`; срез/документ ревизии адаптирует
вызывающий. Движок выполняет
состояния в топологическом порядке; внутри состояния — тики в порядке массива,
каждый тик — по строкам в порядке `id` (для runtime — `runtimeId`, затем
порядок массива), а не по позиции строки в `sheet`. Независимые компоненты
сортируются по коду состояния, чтобы порядок строк листа не влиял. Цикл —
ошибка публикации.

Рёбра дают `wound → blood-loss` (из `state_add`), `blood-loss → exhaustion`
(из `state_raise`) и `blood-loss → maim` (из `state_check`); отдельного ребра
`exhaustion → maim` нет. `damage_over_time` пишет HP, в state-граф не входит и
выполняется после state-части в детерминированном порядке кода состояния;
`state_value_step`/`parameter_check` — самодействия.

Правила композиции `state_modify` — раздел 3.4. Модификаторы считаются по
снимку **до** тиков; внутри тика меняются только рабочая копия `stateFields`/
`stateTotals` и строки, к которым уже применены self-эффекты. `period_left`
при смене периода: если остаток больше нового периода — остаток
приравнивается к новому периоду, урон идёт по обычному отсчёту; если период
стал 1 — урон в этот же тик.

`GameTurnTicks` остаётся тонким диспетчером, но фазы вызываются по очереди, а
не считаются одним `build`: `buildState` (спек-тики состояний + `rolls` +
`increaseCodes` + `increaseReport` + рабочий объект
`{sheet, stateFields, modifierPlan}`), затем
`buildDots` (DOT по рабочей копии **после** increase-исходов), затем
`buildPhases` — снятие `damage_remainder` (`accumulated-damage`) и
`refillTurnResource`/лимиты пула хода. `deviationPhase` удаляется (отклонение —
`state_value_step` в карточке), концентрация остаётся в `GameTurnEndSheet`.
`GameTurnTickStates` строит рабочую копию из проекции (runtime-строки уже
включены), применяет каждую state-операцию через
`CharacterActualStateRows::append` и записывает только те операции, которые
адресуют базовую строку (есть `id` или создаётся новая базовая строка);
self-записи runtime-строк в список на запись не попадают. `stateFields`
рабочей копии пересобирается фиксированным `modifierPlan` после каждого
изменения, без пересчёта формул модификаторов. `GameStateIncreaseChecks`
прогоняется по рабочей копии **последовательно по коду**: каждая проверка
видит исходы предыдущей, её outcome-операции применяются тем же `append` и
дописываются в список на запись. `previewDocument` в тиковом пути не
участвует — иначе операции применились бы дважды, а runtime-строка могла бы
слиться с базовой. `previewDocument` остаётся путём действий
(`GameActionPerformSteps`), где рабочей копии нет. После increase-исходов
`buildDots`/`buildPhases` работают по той же рабочей копии и дописывают свои
операции; в базу уходит весь накопленный список. Заранее посчитанный DOT не
годится: он должен видеть строки и эффекты, добавленные increase-проверками
(упадок/бессознательность). Эти фазы не выражаются `ticks` и не входят в
граф.

`GameTurnEndSheet` разрешает срез по снимку участника (`spaceId` игры и
`rulesRevision` листа: у персонажа — его ревизия, у NPC —
`version.rulesRevision`), а не по ревизии игры: тики, концентрация, DOT,
`GameStateIncreaseChecks` и `GameStateCheck` читают карточки той ревизии, на
которой живёт лист. `GameActionPerformSteps` держит **два** среза: срез
**карточки действия/цены** — ревизия игры (по ней ищется `actionRuleCode`,
wait-карточка и стоимость), и срез **листа** — `document['rulesRevision']`
(по нему `GameActionStates::operations`, `previewDocument`,
`GameStateIncreaseChecks` и state-эффекты). У персонажа они совпадают, у NPC
могут отличаться; смешивать нельзя.
Тиковые проверки (`parameter_check`, `state_check`) передают в `GameCheckRoll`
`slice->getSpaceId()` и `slice->getRevision()`, а не ревизию игры.
`GameTurnSnapshot::of` отдаёт `rulesRevision` участника; для NPC он берёт
`GameNpcSheetRefresh` (пересчёт + `stateFields`), а не сырой `version.sheet`.
`GameStrikeSheets::project`/`getDefenderSheet`/`getTargetSheet`/`getNpcSheet`
также используют revision участника и пересчитывают `stateFields` даже без
runtime-строк. Строки наложенных эффектов (`GameActiveEffectStates::rows`)
читаются на ревизии **игры** (эффект сотворён под ней), а слияние и пересчёт
листа — на ревизии участника.

`GameTurnEndSheet` для отчёта берёт **рабочую копию** (проекция с runtime-
строками), а операции пишет в базовый `$snapshot['sheet']`: runtime-строки
дают контекст текущего упадка, но не персистятся. `GameStateIncreaseChecks`
получает `rulesRevision` листа и `choices`; `GameTurnEndSheet` передаёт
проверки по одной в порядке кода и после каждой применяет outcome-операции к
рабочей копии. `GameActionPerformSteps` делает то же через
`previewDocument` на накопленном списке операций: рабочей копии у действий
нет. Сам `GameStateIncreaseChecks::plan` остаётся без побочных эффектов и
получает актуальный лист. Отчёт `{before, after, check_code}` — по
effective-totals (`stateFields`), а не по сырым строкам.


#### 3.6.1 Scoped-эффекты проверок

`check_advantage` и check-scoped `characteristic_modify` читают эффективные
строки `stateFields` (`suppressed` пропускается, `derived` участвует), а не
сырые `states`. Отсутствие `stateFields` при непустых `states` — ошибка:
лист не должен молча отдавать устаревшие эффекты.

Матчер `check_advantage`:

| Условие | Результат |
| --- | --- |
| `check_codes` и `characteristic_codes` пусты | все проверки, включая попадание |
| `hit` | кодов нет или `includes_hit` |
| `check_codes` содержит код проверки | подходит |
| `characteristic_codes` содержит код или корень `formula` min/max | подходит |
| есть и `check_codes`, и `characteristic_codes` | достаточно любого совпадения |

`includes_hit` расширяет только эффект с кодами; `unstable` без кодов
действует на все проверки. Величина эффекта: `flag` — 1, `number` —
значение строки, `dimensional` — `toInteger` PHP / `toNumber` TS;
`scale: sign` берёт знак величины, иначе `per_unit` умножает на неё;
`max_abs` режет итог до агрегации. Подпись: `source_code: appearance` —
«внешность», иначе `Состояние (<имя правила>)`; `source_code` по умолчанию —
код состояния. Лучший плюс и худший минус одного источника складываются,
как в механике броска.

Для `roll_pool` без характеристики scoped-часть по характеристике не
применяется; `check_codes` работает. Плоская характеристика листа от
check-scoped дельт не меняется: дельта живёт только внутри проверки, а
производная `formula` пересчитывается тем же резолвером, что и плоская.

NPC-проверки и инициатива получают свежий лист через
`GameNpcSheetRefresh::applyOrFail`; провал сборки — ошибка, отката на
сохранённый снимок нет.

### 3.7 Валидация публикации

`RuleStateReferences`/`RuleRevisionSpecGuard` (PHP) и `RuleValidationService`
(TS) проверяют один и тот же набор. PHP-валидация работает по документам
состава, уже прошедшим `RuleSpecs::read` (второго парсера нет); граф тиков —
общий `StateTickGraph`.

- `parameters`: уникальный код, закрытый тип, `default` по типу и внутри
  `min/max`, `min/max` только у чисел, `required` не вместе с `default`,
  `damage_type` — живое правило, `periodicity` — литерал со `step: turn`,
  `decay` — только `fixed`/`dimensional` (старые `characteristic`/`check`
  парсятся, но новая публикация и запись строки их отклоняют);
  `period_left` не в схеме и допускается только у состояния с
  `damage_over_time`; код `duration` — только тип `duration`, значение
  `null` или `>= 1` (ноль получается только шагом и сразу снимает строку).
- `increase_check_code`: живая проверка, состояние — `value_type: number` с
  `aggregation: sum`, `difficulty_input.kind: from_state` и её `state_code`
  совпадает с кодом состояния; иначе публикация отклоняет.
- `check_difficulty_size`: необязательный размер сложности проверки,
  которую вызывает `check_code`; база приходит от процедуры (увечье), размер
  берётся из карточки состояния. Нет поля — `0`. Позволяет менять баланс
  проверки увечья без правки кода.
- `CheckSpec.roll_pool`: `dice_count >= 1`; `die_faces >= 2`, если задан;
  `size >= 0`; только при пустой цепочке характеристик проверки; если
  `die_faces` не задан, в ревизии должен быть `roll`-payload (иначе публикация
  отклоняет). Если проверку зовёт сервер (`parameter_check`, `state_check`,
  `maim`, `increase_check_code`, `GameStateCheck`), её пул обязан быть
  разрешим из карточки: непустая цепочка характеристик или `roll_pool`;
  иначе публикация отклоняет, а не оставляет тихий глобальный дефолт.
- граф и роли: `StateTickGraph` и `StateDeclineGroup` получают уже разобранные
  `StateSpec`/`CheckSpec` из того же прохода `RuleSpecs::read`, а не второй
  парсер; `RuleStateReferences` проверяет ссылки по документам состава.
  Исходы группы упадка обязаны иметь `role`, роль без `state_rule_code` —
  ошибка, один код с разными ролями в разных проверках — ошибка; non-decline
  outcome `increase_check_code` — только `flag` без `required`-параметра без
  `default`.
- `ticks`: `target_state_code` — живое состояние; `check_code` — живая
  проверка; `damage_type_code` — живой тип урона; `parameter` существует в
  схеме источника; `state_add` — цель `sum` (не `max`/`independent`/`flag`);
  `state_raise`/`state_check` — источник `sum`/`max`, `state_raise` не для
  `independent`, `every > 0`, `offset >= 0`; `state_value_step` — number или
  `duration` (для `duration` в схеме есть такой параметр); `damage_over_time`
  — `damage.kind` и тип урона разрешимы, `damage.kind: value` — не для `flag`,
  `damage.kind: parameter` — параметр типа `int`/`dimensional`,
  `damage.kind: fixed` не объявляет `decay` (он не применяется),
  `periodicity.step` — `turn`, а `damage_type_code`/`periodicity`/`decay`
  объявлены либо параметром схемы, либо полем тика, но не обоими сразу;
  `decay.kind: dimensional` — только для dimensional `value`/параметра
  (`damage.kind: parameter`), иначе отказ;
  `state_add`/`state_raise`/`state_check` не создают цель с `required`
  параметром без `default` (операция не может его передать); ни один из них не
  целится в собственный код (ребро графа было бы циклом); `state_check.difficulty` —
  `StateCheckDifficulty` (`exponential`, `base >= 1`), `at_least >= 0`,
  `step > 0`, `write` обязателен, `write`/`when` из закрытых списков;
  `parameter_check.difficulty` — скалярная формула, `parameter` существует и
  типа `int`, `on_success` только `add_rating`, `clamp_max` — `"value"` или
  неотрицательное число; цель
  `state_raise`/`state_check` не имеет `state_modify value`; цель `state_add`
  не имеет `state_modify value` с `operation: set` (иначе абсолютная запись
  перекрывает приращение); цель `state_check`
  не имеет `increase_check_code`; цель `state_add`/`state_raise` с
  `increase_check_code` — только `sum` (проверка прироста читает сумму); цель
  `state_check` с флагом `maim` требует `write: failure`.
- формулы: `state_field`/`state_total`/`state_present` ссылаются на живые
  состояния; `state_total` — number; `state_present` — только условие и только
  по чужому коду (свой код — отказ: ребро было бы циклом);
  `state_field` без `state_code` — только в контексте строки;
  `state_field`/`target_field` с `parameters.<code>` — код объявлен в схеме
  соответствующего состояния и его тип скалярно читаем (`int`/`dimensional`;
  `flag` — только `value`); `bool` — лишь через `is_true`, `string`/`holder`/
  `periodicity`/`decay`/`damage_type` — только через `is_set`;
  `target_field` — только в контексте `state_modify`; узлы закрыты;
  `floor_div` с литеральным нулём отклоняется; рёбра графа — только из `ticks`.
- `state_modify`: `target_state_code` живой; `target` совместим с
  `value_type` и тиками цели: `value` — только `value_type: number` (не
  `flag`/`dimensional`; для dimensional-строки `value` не адресуется),
  `period`/`decay` — только если у цели есть `damage_over_time`,
  `target: period` — `periodicity.step: turn` (и у поля тика, и у дефолта
  параметра `periodicity`); `target: decay` — только при
  `damage.kind: value`/`parameter`, не `fixed`; `target: damage` — ровно один
  скалярный выход (`state_add.amount` или `damage_over_time`; формула
  `state_add.amount` допустима; dimensional-выход — ошибка); `target: decay` —
  только числовая форма decay (`fixed`/`dimensional`), в том числе для `set`
  (полный узел `fixed`/`dimensional`); `characteristic`/`check` — отказ новой
  публикации; `value`
  отсутствует только при `target: decay`/`operation: set`, иначе обязателен;
  `value_min <= value_max` при обеих границах; один `set` на пару
  «цель + поле»; `per_unit` несовместим с `operation: set`; `source_code` —
  непустая метка источника (не код правила): у гранта обязательна, у эффекта
  необязательна; `permanent` только у гранта; `state_code`/`amount` старой
  формы — отказ (кроме чтения).
- `CheckOutcome.role`: только `weakness | disabled | unconscious`; у проверки,
  объявленной как `increase_check_code` состояния с `damage_exhaustion`,
  роли обязательны и уникальны; ранг упадка — из роли, не из позиции.
  Outcome не-decline группы, на который пишет `increase_check_code`, должен
  быть `flag` без `required`-параметра без `default` (иначе `putState` без
  value/параметров невыразим).
- `apply_state`/`SpellStateEffect`: `source_rule_code` (у `apply_state`), если
  задан, — живой `poison`; `parameters` проходят схему цели; отсутствующие
  копируются из `PoisonSpec`.
- `SpellDeviationSpec.state_rule_code` (deviation): живое состояние с
  `value_type: number` и тиком `state_value_step` по `value` (иначе
  отклонение не затухает); флаг `magic_deviation` не читается.
- `stateFields` не входит в документ публикации: это вычисляемый ключ листа.
- `characteristic_modify`: `check_codes` и damage-скоуп (`damage_type_codes`/
  `damage_type_groups`) одновременно — отказ: check- и damage-пути не имеют
  общего контекста. Scoped-дельта адресует `characteristic_code` эффекта и
  операнды его формулы; производная min/max пересчитывается, агрегаты — нет.
- циклы: рёбра `target_state_code` и явных ссылок формул внутри `ticks`;
  цикл — отказ.
- новая публикация: `damage_over_time` в `effects`, тиковые флаги
  (`blood_loss`, `burning`, `poisoning`, `magic_deviation`, `decline_*`),
  плоские поля строки и `state_code`/`amount` у гранта — отказ.
- старые ревизии: неизвестные/отсутствующие поля не роняют чтение; старый
  грант `state_modify` (`state_code`/`amount`) читается как `target: value`,
  `operation: add`, `value: amount`, `permanent: true` по умолчанию, но новая
  публикация его отклоняет; старые флаги читаются, но новый рантайм их не
  использует; исходы без `role` читаются, но decline-рантайм требует `role`
  (ревизия 80).


### 3.8 Упадок и `willOutcome`

`CheckOutcome` получает необязательную `role`:

```json
{ "rating": -1, "state_rule_code": "weakness", "role": "weakness" }
{ "rating": -2, "state_rule_code": "disabled", "role": "disabled" }
{ "max_rating": -3, "state_rule_code": "unconscious", "role": "unconscious" }
```

- Роль объявлена в исходе, а не выведена из позиции или флага. `decline_*`
  удаляются. Ранг упадка — из роли: `weakness=1`, `disabled=2`,
  `unconscious=3`; место исхода в массиве на ранг не влияет; `current`
  (`currentByOutcome`) тоже сопоставляет код с рангом роли, а не с позицией.
- Группа упадка — исходы проверки `increase_check_code` состояния с
  `damage_exhaustion` (маркер остаётся). Общий резолвер
  `Rule/Service/StateDeclineGroup` читает `role`/`state_rule_code` из
  `CheckSpec` и не зависит от `CharacterRuleSlice`. Его API:
  `roles(CheckSpec): map<code, role>`, `codes(CheckSpec): list<code>`,
  `rankInCheck(CheckSpec, code): ?int`, `top(CheckSpec): ?{code, role, rank}`,
  `index(array<int, CheckSpec>): map<code, int>` — обратный индекс по живым
  проверкам: код исхода может встречаться в нескольких проверках с одной ролью
  (ранг один); код с разными ролями — ошибка публикации, и
  `rankOfState(array<int, CheckSpec>, code): ?int`. `GameStateScale::rankOf($slice,
  $code)` собирает живые `CheckSpec` и делегирует `rankOfState`; Character
  делает то же через `Character/Service/Sheet/CharacterDeclineRanks`, чтобы
  Rule-слой не зависел от Character DTO. Поиск группы по коду состояния делает
  вызывающий (Character/Game). `GameStateScale`, `GameStateDecline`,
  `StateEffectiveFields`, `CharacterActualStateRows` используют резолвер, а
  не `StateSpec`-флаги. `GameStateScale::rank(StateSpec)` (и делегирующий
  `GameStateDecline::rank`) удаляется: ранг нельзя узнать из одной спеки без
  `CheckSpec`. `StateEffectiveFields`/`CharacterActualStateRows` с `$slice`
  идут через `CharacterDeclineRanks`/`GameStateScale::rankOf`. `GameStateScale::codes` больше не добирает коды
  обходом `decline_*`-состояний: коды берутся только из `outcomes`;
  `currentByRank` и ветка `current()` без `outcomes` удаляются — проверка без
  исходов не двигает шкалу и `current()` возвращает `null`.
  `GameStrikeHitCheck::isUnconscious`/`GameStrikeConsequenceStates::has` читают
  effective `stateFields`, а не сырые `states`, чтобы suppressed/младший
  упадок не считался; `GameStateScale::stateCodes`/`currentByOutcome` — оттуда
  же.
  `rankInCheck`/`currentByOutcome`/`GameStateDecline::kind` считают ранг и вид
  по `role`, а не по позиции в массиве. `GameStateIncreaseChecks::contextOf`
  сравнивает текущий ранг с верхним рангом группы (`StateDeclineGroup::top`),
  а не с `count($codes)`: при ролях число исходов не равно максимальному рангу.
  `GameStateDecline::operations` получает только коды с ролью
  (`StateDeclineGroup::codes`), а не все исходы проверки: не-decline исход не
  должен сниматься со шкалы. `GameStateDecline::codes` поэтому отдаёт
  role-коды, а `GameStateScale::codes` (для `current`) — все коды исходов. `GameStateDecline::removable` без
  списка кодов (нокаут) снимает строку, если `GameStateScale::rankOf($slice,
  $code)` не `null`; `GameStrikeConsequenceEffects::knockoutEffect` берёт код
  бессознательности из `StateDeclineGroup::top`, а не `single('unconscious')`.
- При записи входящий ранг упадка не понижает текущий эффективный: если на
  листе уже `unconscious`, `putState` слабости/бессилия не добавляется, а ранг
  не выше текущего игнорируется. Снятие младших строк при росте делает
  `GameStateDecline::operations` явными `removeState`; `append` соседние строки
  не трогает. Effective-проекция (`StateEffectiveFields`) всегда оставляет
  только старший ранг.
- `GameStateDecline::kind()` возвращает роль исхода
  (`weakness/disabled/unconscious/clear`); `willNext` отдаёт
  `{code, rank, role}`, `willOutcome` в PHP/TS остаётся прежним.
  `GameStrikeConsequenceEffects`, `GameStrikeSingleOutcome`,
  `GameStrikeWideOutcome`, `GameSpellCastChat` сравнивают роль/верхний исход,
  а не код состояния.
- «Бессознательность» = исход с `role: unconscious` (верхний в группе).
  `GameStrikeHitCheck::isUnconscious`, `knockoutEffect`, `has('unconscious')`
  переводятся на резолвер группы; `single('maim')` остаётся (флаг `maim`
  не удаляется).
- `GameStrikeConsequenceWill::legacyOutcomeCode`/`legacyMatches` удаляются;
  `willNext` работает только по `outcomes` и роли.
- `GameStateIncreaseRule`/`GameStrikeConsequenceWill::willCheckCode` читают
  только `increase_check_code`; fallback на `check_code` удаляется (у
  истощения один источник проверки).
- TS `ExhaustionCheckService`/`exhaustionCheckMessage` читают `role` из
  `CheckSpec`, а не маппят ранг; `bloodLossMath`/тесты переписываются.
- Проверка публикации: исходы группы упадка обязаны иметь роль; роль без
  `state_rule_code` — ошибка; дубли ролей — ошибка; non-decline outcome
  `increase_check_code` — только `flag`.


## 4. Что удаляется и переписывается


| Удаляется | Замена |
| --- | --- |
| `blood_loss` | `ticks` карточки крови (`state_raise`, `state_check`) |
| `burning`, `poisoning` | `ticks.damage_over_time` + `parameters` |
| `magic_deviation` | `ticks.state_value_step`; валидация отклонения — по `SpellDeviationSpec.state_rule_code`, не по флагу |
| `IBloodClotting`, `BloodClottingHandler`, payload `blood_clotting` | `ticks.parameter_check` + `check_code` карточки |
| `decline_weakness/disabled/unconscious` | `increase_check_code.outcomes` + `CheckOutcome.role` |
| `willOutcome`-сравнения с `'unconscious'` в `GameStrikeConsequenceEffects`/`GameStrikeSingleOutcome`/`GameStrikeWideOutcome`/`GameSpellCastChat` | роль исхода/верхний исход группы упадка |
| `bloodLossMath.ts`, `DotTickMathService`-ветки, `WoundInstanceService`-константы | конвейер + `parameters` |
| `GameTurnTickWound/Blood/Dot` | `GameTurnTickStates` + спек-формулы; фазы остатка/пула остаются |
| `GameTurnTicks::deviationPhase` | `ticks.state_value_step` карточки отклонения |
| `GameStrikeConsequences::willForDelta`/`maimRoll` | мёртвые после удаления `GameTurnTickBlood`; тик идёт через `GameTurnTickStates` |
| плоские поля строки (`bandage/clotting/internal/aided/heldBy`, `dotTurnsLeft`) и `state.poison`/`state.wound` | `parameters` (`period_left` — внутренний параметр) |
| `AttackDamageService.burningRule/poisoningRule/bloodLossRule/magicDeviationRule` | поиск по тикам/спеке, где он ещё нужен UI |
| `dotTurnsLeft` в `CharacterStateValue.ts` | `parameters.period_left` |
| fallback `decline_*` в `rule-system.md` и `GameStateScale`/`GameStateDecline` | только `outcomes`/`role`; без ревизий-фоллбэков |
| `ApplyStateEffect` без `parameters`/`source_rule_code`; `SpellStateEffect` без параметров | `apply_state` с параметрами и кодом яда; дефолты `PoisonSpec` |
| сохранение вычисленного `sheet` с `stateFields` | единый `withoutProjection` в `CharacterRepository`/`GameNpcRepository`; сравнение/diff ключ игнорируют |
| `state_check.write: rating` «только > 0» | `rating`/`success`/`failure`; для увечья — `failure` |

Как код находит состояние без флагов:

| Было | Стало |
| --- | --- |
| `blood_loss` | код не нужен: кровь пишет `wound.ticks.state_add`, чат берёт имя цели |
| `burning` | код не нужен: DOT — любой `ticks.damage_over_time`; UI показывает строки |
| `poisoning` | код не нужен: строку создаёт `apply_state` с `source_rule_code`; параметры на строке |
| `magic_deviation` | `SpellDeviationSpec.state_rule_code` |
| `decline_*` | `CheckOutcome.role` + `StateDeclineGroup` |

`GameTurnTicks`/`AttackDamageService`/`StateRuntimeEffectsService` не должны
искать состояние по удалённому флагу: они либо обрабатывают все строки, либо
берут код из спеки (`SpellDeviationSpec`), либо не нуждаются в коде (DOT,
кровь).

Остаются как текущая модель **не**-тиковых признаков (не фоллбэк):
`damage_remainder`, `damage_exhaustion`, `maim`, `lying`, `unstable`. Они
описывают хранение/позу/проверки, а не тик. Если при реализации выяснится, что
они тоже выражаются `parameters`/`roles`, — убираем отдельным шагом.

Отдельно: `decline_*` — не просто флаги карточек. Их читают
`GameStateScale`, `GameStateDecline`, `StateEffectiveFields`,
`CharacterActualStateRows`, `GameStrikeHitCheck`, `GameStrikeConsequenceWill`,
`GameStrikeConsequenceStates`. Вместо флагов вводится общий резолвер группы
упадка `Rule/Service/StateDeclineGroup` по `increase_check_code` состояния с
`damage_exhaustion` (`damage_exhaustion` остаётся маркером) и
`CheckOutcome.role`. Ранг берётся из роли (`weakness=1`, `disabled=2`,
`unconscious=3`), а не из позиции исхода. `GameStateDecline::kind()` отдаёт
роль исхода (`weakness/disabled/unconscious/clear`), `willOutcome` остаётся
прежним; код состояния берётся из `state_rule_code`. «Бессознательность» =
исход с `role: unconscious`. `GameStrikeConsequenceEffects::knockoutEffect` и
`GameStrikeConsequenceStates::has('unconscious')` используют резолвер, а не
`single('unconscious')`. `StateEffectiveFields`/`CharacterActualStateRows`
при проекции/записи снимают только ранги **не выше** входящего (старший
сохраняется), а не через `isDecline*`.
`GameStrikeConsequenceWill::legacyOutcomeCode`/`legacyMatches` удаляются;
`willNext` работает только по `outcomes`.

`stateFields` — вычисляемый ключ листа. `StateEffectiveFields::withoutProjection`
вызывают `CharacterRepository::add`/`replacePayload`/`replaceSaved`/
`replaceMigrated` и `GameNpcRepository::add`/`save`/`replaceVersion` (для
`add`/`save` — из `values['sheet']`/`version['sheet']`); этого достаточно,
чтобы ключ не попал в БД ни из `Character::fromDocument`, ни из
`applyToDocument`, ни из NPC-патчей/перевода. `CharacterSheetDocument::findMismatch`,
`GameCharacterDiff`, `CharacterDiffService`, `CharacterVersionIntegrityService`
и `backfillStatus` сравнивают без него; `CharacterHttpViewService` не
сохраняет. `applyToDocument`/`previewDocument`/`validate` ключ оставляют
читателям. Иначе производная строка/значение попадёт в документ и применится
повторно.

`apply_state` получает `parameters` и `source_rule_code` (код `poison`);
`GameActionStates`/`GameSpellEffect`/`SpellStateEffect` передают готовые
`parameters` в `putState`, а `source_rule_code` резолвит дефолты `PoisonSpec`.
Редактор/API передают `parameters` явно; `source_rule_code` — только у
`apply_state`.

`GameTurnTicks` после спек-тиков сохраняет несспековые фазы: снятие
`damage_remainder` (например, `accumulated-damage`) и
`refillTurnResource`/лимиты пула хода. Концентрация — в `GameTurnEndSheet`.


`magic_deviation` также читает `GameSpellDeviation`/`SpellDeviationService`.
Валидация состояния отклонения переходит на `SpellDeviationSpec`
(`state_rule_code` + `value_type: number`), флаг удаляется.

`damage_over_time` в `effects` остаётся **только для чтения старых ревизий**:
парсер его понимает, рантайм не тикает, публикация новой ревизии отклоняет.


## 5. Карта файлов

Пути PHP — от `www/mifrial/modules/Roleplay/`, TS — от
`draft-front_1.2ds/src/modules/Roleplay/`.

### PHP — новые

- `Rule/Dto/Spec/State/StateParameter.php`,
  `Rule/Dto/Spec/State/StatePeriodicity.php`,
  `Rule/Dto/Spec/State/StateCheckDifficulty.php`,
  `Rule/Dto/Spec/CheckRollPool.php`.
- `Rule/Dto/Spec/State/StateTickEffect.php` + варианты (`StateAddTick`,
  `StateRaiseTick`, `StateValueStepTick`, `ParameterCheckTick`,
  `StateCheckTick`); `damage_over_time` переиспользует
  `DamageOverTimeEffect` (добавляется `parameter`).
- `Rule/Dto/Spec/State/StateModifyEffect.php`, `StateModify.php` (общий
  value-object эффекта и гранта).
- `Rule/Dto/Spec/Formula/Scalar/StateFieldScalar.php`,
  `TargetFieldScalar.php`, `StateTotalScalar.php`, `AddScalar.php`,
  `SubtractScalar.php`, `MultiplyScalar.php`, `FloorDivScalar.php`,
  `MinScalar.php`, `MaxScalar.php`, `ClampScalar.php`, `IfScalar.php`,
  `IsSetCondition.php`, `IsTrueCondition.php`, `GteCondition.php`,
  `StatePresentCondition.php`.
- `Rule/Spec/StateParameters.php`, `Rule/Spec/StateTicks.php`,
  `Rule/Value/DeclineRole.php`, `Rule/Value/StateDamageKind.php`.
- `Rule/Service/StateTickGraph.php` — общий граф/топосорт для публикации и
  рантайма (не в Game).
- `Rule/Service/StateDeclineGroup.php` — общий резолвер ролей упадка для
  Character и Game (без `CharacterRuleSlice`).
- `Character/Service/Sheet/CharacterDeclineRanks.php` — адаптер среза к
  `StateDeclineGroup::rankOfState` для Character-слоя.
- `Character/Service/Sheet/StateEffectiveFields.php`,
  `Character/Service/Sheet/StateFieldModifiers.php`.
- `Game/Service/GameTurnTickStates.php`, `GameTurnTickDamage.php`,
  `GameTurnTickChecks.php`, `GameTurnStateWorkingCopy.php` (рабочая копия
  строк/операций, фиксированный `modifierPlan` и пересчёт баз `stateFields` в
  памяти; применяет операции через `CharacterActualStateRows::append`, а не
  дублирует правила записи).

Порт `ICharacterStateFields` не заводим: `StateEffectiveFields` — чистый
сервис от `CharacterRuleSlice`, `sheet`, `choices` и `abilityLevels`;
результат кладётся в `sheet.stateFields`, который читают Game и обзор.
`GameStrikeHttpFactory` подключает его к тиковому движку.

### PHP — изменяемые

- `Rule/Dto/Spec/StateSpec.php` (`value_min/max`, `parameters`, `ticks`; без
  тиковых флагов), `Rule/Spec/RootSpecs.php`, `Rule/Spec/StateEffects.php`
  (`state_modify`), `Rule/Spec/Formulas.php` (новые узлы, `target_field`),
  `Rule/Dto/Spec/CheckSpec.php`/`Rule/Spec/CheckSpecs.php` (`roll_pool`),
  `Rule/Dto/Spec/State/DamageOverTimeEffect.php` (`parameter`,
  `StateTickEffect`).
- `Rule/Dto/FormulaContext.php`, `Rule/Service/FormulaEvaluations.php`,
  `Character/Service/CharacterSheetFormulaContext.php`,
  `Character/Service/CharacterFormulaContexts.php`,
  `Character/Service/Sheet/CharacterLiveDeltas.php`,
  `Character/Service/Sheet/CharacterLiveBases.php`,
  `Character/Service/Sheet/CharacterLiveSenses.php`,
  `Character/Service/Resource/CharacterResourceLimits.php`
  (передача `stateRows`/`stateTotals`).
- `Rule/Dto/Spec/CheckOutcome.php` (`role`).
  `Character/Service/CharacterActualStateRows.php` (`parameters`,
  сравнение с effective-рангом/подавлением, clamp, валидация, merge без
  неявных удалений; runtime по id не патчится), `CharacterActualMutations.php`
  (`stateReport` по effective-totals; `stateFields` не вырезается),
  `Character/Service/Save/CharacterSaveAssembly.php` (без вырезания
  `stateFields`; `states` из `previousSheet` без `runtime`-строк переносятся в
  собранный лист, чтобы `stateFields` считался по ним, а не по пустому листу),
  `Character/Service/CharacterSave.php` (`savedView` отдаёт
  пересчитанный лист со `stateFields`),
  `Character/Service/Save/CharacterSheetDocument.php`
  (`findMismatch` без `stateFields`),
  `Character/Service/Read/CharacterSectionMask.php` (`stateFields` в секции
  `states`),
  `Character/Repository/CharacterRepository.php`
  (`add`/`replacePayload`/`replaceSaved`/`replaceMigrated`),
  `Game/Repository/GameNpcRepository.php` (`add`/`save`/`replaceVersion`,
  вырезание из `version['sheet']`),
  `Character/Service/Sheet/CharacterStateDeltas.php` (effective rows),
  `Character/Service/Sheet/CharacterSheetLive.php` (проход `stateFields`,
  resource limits/senses по effective-строкам),
  `CharacterLiveSenses` (effective rows),
  `Character/Service/Sheet/CharacterRuntimeStates.php` (append runtime-строк с
  `runtime: true`, без слияния значений; effective-агрегация/упадок — в
  `StateEffectiveFields`).
- `Character/Service/Sheet/Spec/CharacterAbilityGrantReader.php`,
  `Character/Dto/CharacterDonorGrant.php`,
  `Character/Service/Sheet/Spec/CharacterDonorGrants.php`,
  `Character/Service/Sheet/Spec/CharacterGrantParameters.php`,
  `Character/Service/Resource/CharacterResourceGrantReader.php`,
  `Character/Service/CharacterCombatGrantLayers.php`,
  `Game/Service/GameWoundGrants.php`, `Game/Service/GameCheckEfficiency.php`
  (уровень выбора, `parameters`, instance key, `permanent`). Reader обходит
  экземпляры `CharacterChoices::getAbilities()` (не только `abilityLevels`),
  сам применяет `permanent`-правило (грант блока ниже купленного уровня — только
  если `permanent`, иначе блок ровно купленного уровня) и
  `CharacterGrantParameters::forGrant` берёт параметры из
  `CharacterDonorGrant`, а не первого экземпляра с тем же кодом; производные
  способности добавляются с пустыми `parameters` и вычисленным уровнем,
  автоматические расовые — уровнем 1 (не `getAll`).
  `CharacterDonorGrants::activeForLevel($rule, $donorCode, $level)` — единая
  точка правила `permanent`/уровня блока; её используют и
  `CharacterAbilityGrantReader`, и `CharacterResourceGrantReader` (последний
  больше не фильтрует только `isPermanent`, иначе теряет непостоянный грант
  текущего блока и берёт непостоянный грант нижнего).
  `GameCheckEfficiency::applies` больше не дублирует правило — только
  `activeForLevel`. Контекст формулы **любого** гранта (bases/deltas/senses/
  state_modify) собирается с уровнем и `parameters` этого экземпляра через
  `CharacterDonorGrant`/`FormulaContext::withAbilityLevel`; глобальная карта
  `abilityLevels` остаётся для обычных формул и `ability_level` вне гранта.
  Потребители, которым нужен состав, а не применение (`CharacterShopBalance`
  для цены, `CharacterGrantCoverage` для покрытия), остаются на
  `getForLevel`/`getAll` осознанно; правило `permanent` к ним не применяется.
  `GameWoundGrants`/`CharacterCombatGrantLayers` — применение, поэтому тоже
  `activeForLevel` (расовые — уровень 1); `CharacterItemInstances` читает
  гранты предмета, где `permanent` не участвует.
- `Game/Service/GameTurnTicks.php` (тонкий диспетчер, без `deviationPhase`),
  `GameTurnEnd.php` (не передаёт срез игры в `GameTurnEndSheet`; тики
  разрешают срез по снимку участника),
  `GameTurnSnapshot.php` (пересчитанный лист с `stateFields` и
  `rulesRevision`), `GameStrikeSheets.php` (`project` пересчитывает
  `stateFields` и без runtime-строк), `GameTurnSheetStates.php` (effective
  totals/remainder/pool; `isWound`/shape-детект удаляются — рана тикается
  спекой, а не кодом), `GameTurnEndSheet.php`
  (рабочая копия → `GameStateIncreaseChecks` → DOT/неспековые → запись),
  `GameStrikeSheetWrites.php`, `GameChecks.php`,
  `GameEconomySheets.php` (NPC-запись через repository, без локального
  вырезания), `GameStrikeHttpFactory.php` (собрать `checkRoll`, `consequences`,
  `splits`, `formulaContexts`, `increaseChecks`, `StateEffectiveFields`),
  `GameBattlePortFactory.php`/`GameCheckPortFactory.php`/`GamePortFactory.php`
  (прокинуть `GameNpcSheetRefresh`/`ICharacterSheets` в `GameBattleOrder`/
  `GameChecks`/`GameCheckSpecs`).
- `Game/Service/GameStrikeConsequenceEffects.php` (раны/`parameters`/maim),
  `GameStrikeConsequenceRules.php` (`maimSidecar` общий для удара и
  `state_check`), `GameStrikeConsequenceStates.php`,
  `GameStrikeConsequenceWill.php` (`diceCount` не передаётся; override только
  для `advantage` хуков),
  `GameStrikeWideOutcome.php`, `GameStrikeSingleOutcome.php`,
  `GameSpellCastChat.php`, `GameStrikeHitCheck.php`, `GameStateScale.php`,
  `GameStateDecline.php`, `GameStateCheck.php`, `GameStateIncreaseRule.php`,
  `GameStateIncreaseChecks.php`.
- `Game/Service/GameStrikeConsequences.php`,
  `Game/Service/GameStrikeResolutionDamage.php`,
  `Game/Service/GameStrikeSplits.php` (срез листа цели и
  `rulesRevision` в снимке; срез игры — только hooks/тип урона),
  `Game/Service/GameSpellCastFacts.php`,
  `Game/Dto/GameSpellCastPrepared.php`,
  `Game/Service/GameCardAvailability.php`,
  `Game/Service/GameSpellChainDamage.php`,
  `Game/Service/GameSpellDeviationBurst.php`,
  `Game/Service/GameSpellCastDamage.php`,
  `Game/Service/GameActiveEffectStates.php`, `GameNpcProjection.php`,
  `GameCharacterProjection.php`,
  `Character/Service/Read/CharacterViewAssembler.php`
  (пересчёт листа срезом владельца; `stateFields` в ответе/маске).
- `Game/Service/GameCheckRoll.php` (`roll_pool`; `stateAdvantages` читает
  effective `stateFields`, `per_unit` — effective value/toInteger, а не сырой
  `row['value']`),
  `GameWoundPatch.php`, `GameCharacterRelease.php`, `GameActionHands.php`,
  `GameCharacterDiff.php`, `GameNpcSheetRefresh.php`,
  `GameCheckSpecs.php` (обязательный `ICharacterSheets`), `GameChecks.php`,
  `GameBattleOrder.php` (NPC-лист через strict refresh),
  `GameActionPerformDocument.php` (считает `stateFields` документа),
  `GameNpcDocument.php`/`GameNpcs.php` (`sameDocument`/`withSheetCheck` без
  `stateFields`),
  `GameManualSheetOperations.php`, `GameManualSheetActions.php`,
  `GameManualSheetChatText.php`,
  `GameNpcTranslationDiagnostics.php`. Писатели/по id
  (`GameActionStates`, `GameStrikeParticipants`, `GameTurnSheetStates`,
  `GameWoundRows`, `GameSpellDeviation`, `GameSpellCharge`) читают сырые
  строки; читатели значения/эффектов — `stateFields`.
- `Game/Service/GameSpellEffect.php`, `Game/Service/GameActionStates.php`,
  `Rule/Dto/Spec/Ability/Effect/ApplyStateEffect.php`,
  `Rule/Dto/Spec/Ability/SpellStateEffect.php`,
  `Rule/Spec/ActionEffects.php`, `Rule/Spec/SpellSpecs.php` (`parameters`,
  `source_rule_code`).
- `Rule/Dto/Spec/Ability/StateModifyGrant.php`,
  `Rule/Spec/AbilityGrants.php`.
- `RuleSpace/Service/RuleStateReferences.php`,
  `RuleSpace/Service/RuleRevisionSpecGuard.php` (тики, параметры, формулы,
  `role`, запрет старых флагов/полей).
- `Rule/Dto/Spec/PoisonSpec.php`, `Rule/Spec/RootSpecs.php` (poison:
  `default_periodicity`, `default_decay`).
- Удаляются `Game/Service/GameTurnTickWound.php`,
  `GameTurnTickBlood.php`, `GameTurnTickDot.php`;
  `Mechanic/Interface/IBloodClotting.php`,
  `Mechanic/Service/Handler/BloodClottingHandler.php`,
  `Mechanic/Service/MechanicPortFactory.php` (регистрация `blood_clotting`).

### TS — новые/изменяемые

- `Rule/Dto/State/StateParameter.ts`, `StateTickEffect.ts`,
  `StateCheckDifficulty.ts`, `StateModify.ts` (общий value-object эффекта и
  гранта); `StateSpec.ts`
  (`value_min/max`, `parameters`, `ticks`), `StateEffect.ts`,
  `Ability/Grant.ts` (`state_modify` новая форма).
- `Rule/Dto/Check/CheckSpec.ts` (`CheckOutcome.role`, `roll_pool`),
  `Rule/Component/Editors/CheckEditor.vue` (`roll_pool`),
  `Rule/Component/Editors/CheckOutcomesEditor.vue` (роль),
  `Rule/Component/Cards/CheckCard.vue`.
- `Rule/Dto/Ability/ScalarFormula.ts` (`state_field`, `target_field`,
  `state_total`, арифметика, `if`), `Character/Dto/FormulaContext.ts`,
  `Character/Service/FormulaEvaluationService.ts`,
  `Rule/Service/FormulaValidationService.ts`,
  `Rule/Component/FormulaInput.vue` (узлы `state_field`/`target_field`),
  `Game/Service/CheckRollService.ts`, `Game/Service/InjuryRollService.ts`
  (`roll_pool`).
- `Rule/Service/StateTickGraphService.ts` (общий граф, не в Game),
  `Rule/Service/StateDeclineGroupService.ts` (общий резолвер упадка).
- `Character/Service/StateEffectiveFieldsService.ts`,
  `Character/Service/StateFieldModifierService.ts`;
  `Character/Service/WoundFieldService.ts` заменяет константы
  `WoundInstanceService`.
- `Game/Service/StateTickMathService.ts` (`StateCheckDifficulty`, sidecar
  `state_check`).
- `Game/Service/EndOfTurnDotsService.ts`, `BloodLossService.ts` (удалить),
  `DotTickMathService.ts` (удалить/адаптировать),
  `StateRuntimeEffectsService.ts` (пустой `states` — пустой набор; непустой
  `states` без `stateFields` — `Error`), `SpellDeviationService.ts`,
  `AttackDamageService.ts`, `ActionModifierService.ts`.
- `Character/Dto/CharacterStateValue.ts` (`parameters`, `sourceRuleCode`, без
  `wound`/`poison`/`dotTurnsLeft`; `dimensionalValue` — проекция PHP `value`);
  `Character/Dto/StateFieldsValue.ts` (точная форма `sheet.stateFields`:
  идентичность строки, `value`/`dimensionalValue`, tick-поля,
  `damageModifiers`, raw `parameters`; `derived`); `Character/Dto/CharacterVersion.ts`
  (`stateFields?`, вычисляемый, не персистится; у маскированного без
  `states` отсутствует); `CharacterWound.ts`,
  `CharacterPoisonValue.ts` удаляются; `CharacterWoundHolder.ts` → тип держателя
  для `parameters.heldBy`.
- `Character/Service/Overview/CharacterOverviewService.ts`,
  `CharacterHttpViewService.ts` (включая `materializeKeepingRuntime`: при
  ошибке сборки не возвращать версию без `stateFields` — либо пересчитать, либо
  бросить; тихого `return version` нет; `states` и `stateFields` берутся из
  одного источника, а не смешиваются с материализацией),
  `Character/Component/SheetCard.vue`/`Character/Component/Detail/OverviewTab.vue`
  (чипы/плитки состояний из `stateFields`, включая derived),
  `CharacterVersionIntegrityService.ts`,
  `CharacterDiffService.ts`, `CharacterEditorService.ts` (удаление
  attractiveness-ветки, `StateEffectiveFieldsService`),
  `Game/Service/GameBattleSheetVersionService.ts` (не глотает ошибку
  материализации: без `stateFields` версия невалидна;
  `withCombatRuntime` берёт `states` и `stateFields` из одного и того же
  PHP-листа, а не смешивает эффективную проекцию материализации с runtime
  `states`).
- `Game/Service/CombatCardModelService.ts`, `Game/Dto/CombatStateRow.ts`
  (маркер `poison` заменяется на «строка имеет DOT с параметром
  `damage_type`/`sourceRuleCode`»),
  `Game/Component/Detail/CombatCardPanel.vue`,
  `Game/Component/Detail/CombatStateTile.vue`,
  `Game/Component/AttackCalcAttachment.vue`,
  `Game/Component/CheckLaunchDialog.vue` (`combatExhaustion`),
  `Game/Component/ActionLaunchDialog.vue`,
  `Game/Component/InitiativeTrack.vue`,
  `Game/Component/HitLaunchDialog.vue`,
  `Game/Component/SpellCastDialog.vue`,
  `Game/Service/WoundInstanceService.ts`, `WoundActionService.ts`,
  `WoundActionLaunchService.ts`, `ActionLaunchCatalogService.ts`,
  `Game/Component/WoundActionLaunchFields.vue`,
  `GameBattleSheetVersionService.ts`, `Game/Utils/attackDamageMessage.ts`,
  `Game/Utils/membershipDiff.ts`.
- `Game/Service/ExhaustionCheckService.ts`,
  `Game/Utils/exhaustionCheckMessage.ts`, `Game/Utils/bloodLossMath.ts` —
  `role` вместо флагов/рангов.
- `RuleValidationService.ts`, `FormatStateEffectsService.ts`,
  `RuleViewLabelService.ts`, `Rule/Service/Spec/AbilitySpecService.ts`,
  `Rule/Component/Editors/StateEditor.vue`,
  `Rule/Component/Editors/StateParametersEditor.vue` (новый),
  `Rule/Component/Editors/StateTicksEditor.vue` (новый),
  `Rule/Component/Editors/StateTickEffectEditor.vue` (новый),
  `Rule/Component/Editors/StateModifyEditor.vue` (новый),
  `Rule/Component/Editors/GrantEditor.vue`,
  `Rule/Component/Cards/StateCard.vue`.
- `Rule/Mock/mockRules.ts`, `Rule/Mock/mockRuleImport.ts`,
  `Character/Mock/mockCharacters.ts`, `Game/Mock/mockGameCombatOverlays.ts`.

### Документация

- `docs/tr/state-model-plan-01-universal-states.md` — этот план.
- `docs/tr/rule-system.md` — состояния, тики, параметры, `state_modify`,
  `CheckOutcome.role`; убрать fallback `decline_*` (строка 200).
- `docs/tr/game-system.md` — порядок тиков задаёт спека.
- `docs/tr/game-combat-readiness.md`, `docs/tr/game-roadmap.md` — снять
  упоминания frontend blood-clotting/`WOUND_STATE_CODE` как остаточного
  хардкода.
- `docs/tr/rule-content-plan-06-wounds.md` — пометка о переносе формы и
  удалении `wound`-sidecar.
- `docs/tr/spell-real-plan-03-check-efficiency.md`,
  `docs/tr/spell-real-plan-05-magic-deviation.md`,
  `docs/tr/spell-real-roadmap.md` — `magic_deviation` заменён тиком/
  валидацией по `SpellDeviationSpec`.
- `docs/tr/character-plan-10.md` — исторический снимок; пометить
  `~НЕ ОСНОВА~` в части флагов состояний.
- `docs/tr/teron-concept-02-trance.md` — `blood_clotting`/`parameter_check`
  и `state_modify` в терминах новой формы (карточки не пишем).
- `docs/tr/teron-concept-03-woody-flesh.md` — «урон кровотечения» через
  `state_modify damage`, не через `periodic_damage_modify`.
- `docs/tr/teron-plan-02-generic-primitives.md` — Q38 закрыт этим планом;
  `periodic_damage_modify` не реализуется, остаются scope-поля
  `damage_type_codes`/`damage_type_groups`.
- `docs/tr/TR.md` — строка плана.
- `composer docs-map`, `composer maps`.


## 6. Контент (ревизия 80)

Отдельный инструмент `tools/rule-migrate-80.php`, **без запуска/публикации без
подтверждения**. Переписывает карточки на новую форму, старые поля удаляет:

0. Проверки: создать `check-blood-clotting` (parent `check-simple`, без
   характеристики, `difficulty_input: none`, `roll_pool.dice_count: 1`), если
   её нет; `check-injury` получает `difficulty_input: none` и
   `roll_pool.dice_count: 4` (вместо `diceCount` в `GameCheckThrowOverride`),
   без `outcomes` для увечья. `rule-blood-clotting` перестаёт быть гейтом тика:
   свёртывание живёт в `wound.ticks`; механика `blood_clotting` и её handler
   удаляются.
1. `wound`: `parameters` (bandage/clotting/internal/aided/heldBy), `ticks`:
   `parameter_check` свёртывания (`check_code: check-blood-clotting`) и
   `state_add` в кровь с формулой закрытости; `damage_over_time` убрать;
   механику `blood_clotting` из карточки/каталога убрать.
2. `blood-loss`: `ticks`: `state_raise` в истощение (`every: 10`),
   `state_check` в увечье (`check_code: check-injury`, `at_least: 40`,
   `step: 10`, `difficulty: exponential/2`, `write: failure`,
   `when: increased`); `blood_loss` убрать. Истощение и кровь — `sum`:
   `state_raise` не поддерживает `independent`.
3. `exhaustion`: `value_type: number`, `aggregation: sum`,
   `increase_check_code: check-exhaustion`; `decline_*` убрать, `check_code`
   удалить (один источник проверки). `check-exhaustion` получает `outcomes` с `role`
   (`weakness/disabled/unconscious`). Коды/роли исходов становятся
   единственной шкалой упадка. `weakness`/`disabled`/`unconscious` теряют
   `decline_*` (остаются `flag`).
4. `maim`: `check_code` обязателен (код `check-injury`), `injuryCheckCode`-фолбэк
   на жёсткий `'check-injury'` удаляется; `maim`-sidecar оставить; `parameters`
   не заводить, пока нет полей. Поле `maim` — маркер sidecar, не тик.
5. `burning`: `damage_over_time` из `effects` → `ticks`; `burning` убрать.
6. `poisoning`: `value_type: flag`/`independent` (как в карточке),
   `parameters`: `damage_type_code`, `strength` (dimensional), `periodicity`,
   `decay`; `ticks.damage_over_time` с `damage.kind: parameter` и
   `parameter: strength`; `poisoning` убрать. Строку создаёт
   `apply_state`/API/редактор с `source_rule_code` (код `poison`) и
   `parameters`; дефолты `PoisonSpec` копируются при создании.
7. `magic-deviation`: `ticks.state_value_step` (−1, `remove_at_zero`); флаг
   убрать; `GameSpellDeviation` валидирует по `SpellDeviationSpec`, а не по
   флагу.
8. Гранты `state_modify` (attractiveness и др.) — в новую форму:
   `target_state_code`, `target`, `operation`, `value`, `per_unit`,
   `source_code`, `permanent`. Для attractiveness гранты дают
   `target: value`, `operation: add`; границы `value_min: -3`,
   `value_max: 3` ставятся в спеку состояния `attractiveness`, не в грант;
   `permanent` не задан (по умолчанию `true`) или `false` — по смыслу карточки.
9. `check-exhaustion`: исходы группы упадка получают `role`;
   `bloodLossMath`/TS-исходы переводятся на роль, а не на строку
   `weakness/disabled/unconscious`. `check-injury` роли не получает.
10. Из всех карточек удалить `blood_loss`, `burning`, `poisoning`,
    `magic_deviation`, `decline_*`, плоские `bandage/clotting/internal/aided/
    heldBy`; `dotTurnsLeft` в данных не пишется; `state_code`/`amount` у
    грантов `state_modify` не остаются. У грантов без `permanent` в ревизии 80
    выставить `true`/`false` явно по смыслу карточки, а не полагаться на
    дефолт парсера.
11. Dry-run по умолчанию; `--commit`/публикация — только по подтверждению.


Моки (`mockRules.ts`, `mockRuleImport.ts`, `mockCharacters.ts`,
`mockGameCombatOverlays.ts`) приводятся к той же форме: на них живут тесты и
dev-сценарии. `state_set` в контенте не используется. Тестовые
`maim-check`/`check-injury` приводятся к знаку: увечье — отрицательный
`rating` (или исход с `role`), `write: failure`; иначе тест на крови даст 0.

### 6.1 Примеры карточек

`wound` (фрагмент):

```json
"parameters": [
  { "code": "bandage",  "type": "int",    "default": 0, "min": 0 },
  { "code": "clotting", "type": "int",    "default": 0, "min": 0 },
  { "code": "internal", "type": "bool",   "default": false },
  { "code": "aided",    "type": "bool",   "default": false },
  { "code": "heldBy",   "type": "holder", "default": null }
],
"ticks": [
  { "type": "parameter_check", "check_code": "check-blood-clotting",
    "parameter": "clotting", "on_success": "add_rating", "clamp_max": "value" },
  { "type": "state_add", "target_state_code": "blood-loss",
    "amount": {
      "type": "max", "items": [
        { "type": "fixed", "value": 0 },
        { "type": "subtract", "items": [
          { "type": "state_field", "field": "value" },
          { "type": "min", "items": [
            { "type": "state_field", "field": "value" },
            { "type": "if",
              "condition": { "type": "is_set", "field": "parameters.heldBy" },
              "then": { "type": "max", "items": [
                { "type": "fixed", "value": 1 },
                { "type": "add", "items": [
                  { "type": "state_field", "field": "parameters.bandage" },
                  { "type": "state_field", "field": "parameters.clotting" }
                ] }
              ] },
              "else": { "type": "add", "items": [
                { "type": "state_field", "field": "parameters.bandage" },
                { "type": "state_field", "field": "parameters.clotting" }
              ] }
            }
          ] }
        ] }
      ]
    } }
]
```

`blood-loss` (фрагмент):

```json
"ticks": [
  { "type": "state_raise", "target_state_code": "exhaustion",
    "every": 10, "offset": 0 },
  { "type": "state_check", "check_code": "check-injury",
    "target_state_code": "maim", "at_least": 40, "step": 10,
    "difficulty": { "kind": "exponential", "base": 2 },
    "write": "failure", "when": "increased" }
]
```

`poisoning` (фрагмент):

```json
"parameters": [
  { "code": "damage_type_code", "type": "damage_type", "default": "poison-1" },
  { "code": "strength", "type": "dimensional", "default": { "base": 1, "size": 0 } },
  { "code": "periodicity", "type": "periodicity",
    "default": { "kind": "literal", "value": 1, "step": "turn" } },
  { "code": "decay", "type": "decay", "default": null }
],
"ticks": [
  { "type": "damage_over_time",
    "damage": { "kind": "parameter", "parameter": "strength" } }
]
```

Строка создаётся `apply_state` с `source_rule_code: "poison-scorpion"` и
`parameters`; отсутствующие параметры копируются из `PoisonSpec`.
`periodicity`/`decay`/`damage_type_code` — параметры схемы, поэтому тик их не
дублирует: строка и дефолт схемы — единственный источник. Поле тика нужно
только у состояния без такого параметра (например, `burning`). Явный `null`
у `periodicity`/`decay` — «значения нет» (встроенный дефолт), без проваливания
в поле тика: у `poisoning` параметр `decay` есть, поэтому тик не дублирует
`decay` — он приходит из `PoisonSpec.default_decay` или из строки.
`period_left` пишет движок, в контенте его нет.

`exhaustion` (фрагмент):

```json
"increase_check_code": "check-exhaustion",
"damage_exhaustion": true,
"value_type": "number",
"aggregation": "sum"
```

`check-exhaustion` (фрагмент):

```json
"difficulty_input": { "kind": "from_state", "state_code": "exhaustion" },
"outcomes": [
  { "rating": -1, "state_rule_code": "weakness", "role": "weakness" },
  { "rating": -2, "state_rule_code": "disabled", "role": "disabled" },
  { "max_rating": -3, "state_rule_code": "unconscious", "role": "unconscious" }
]
```

`check-injury` (фрагмент):

```json
"difficulty_input": { "kind": "none" },
"allowed_modes": "solo",
"roll_pool": { "dice_count": 4 }
```

`check-blood-clotting` (фрагмент):

```json
"parent_check_code": "check-simple",
"difficulty_input": { "kind": "none" },
"allowed_modes": "solo",
"roll_pool": { "dice_count": 1 }
```

`maim` (фрагмент):

```json
"check_code": "check-injury",
"value_type": "number",
"aggregation": "independent",
"maim": true
```


## 7. Шаги


**0. Контракт.** DTO, `StateParameters`, `StateTicks`, `StatePeriodicity`,
`StateCheckDifficulty`, `CheckRollPool`, `StateModifyEffect`, поля `StateSpec`
(`value_min/max`, `parameters`, `ticks`), `CheckSpec.roll_pool`,
`CheckOutcome.role`, `ApplyStateEffect.parameters/source_rule_code`;
`AbilityGrants::one` — `permanent` необязателен и по умолчанию `true` для всех
грантов (единое правило с TS); TS-типы и
`RuleValidationService` (закрытые списки, ссылки, циклы, запрет
`damage_over_time` в `effects`, старых флагов и `state_code/amount` гранта).
Граф тиков — `Rule/Service/StateTickGraph` (PHP) и
`Rule/Service/StateTickGraphService` (TS), один для публикации и рантайма.
Тесты: новая форма, отказы, чтение старых карточек без падения. Старые флаги
на этом шаге ещё парсятся, но новый код их не читает; удаление — шаг 3, чтобы
дерево не ломалось до появления нового конвейера.

**1. Формульный контекст.** `FormulaContext` + узлы в PHP и TS,
`stateFields`/`stateTotals`, точные формы узлов (`state_field`, `target_field`,
`state_total`). Тесты: `state_field`, `target_field`, `state_total`,
арифметика, `if`, отсутствие значения, делитель 0, копирование контекста; паритет.

**2. Character и `state_modify`.** `parameters` в Character (defaults,
`required`, clamp, частичное слияние, `period_left` только движку);
`CharacterActualStateRows::accept`/`acceptPatch` принимают `parameters` как
map (без белого списка плоских полей); схему проверяют `appendOne`/`patchOne`
по коду строки (+ row-level `value`/`maim`); `state_raise` — вычисление
delta/target и `putState`, отдельного kind нет; `append` получает текущую
effective-проекцию для проверки подавления/ранга и **не** удаляет соседние
строки неявно;
`StateEffectiveFields`/`StateFieldModifiers`/`Rule/Service/StateDeclineGroup`;
кэш `sheet.stateFields` (value, tick-поля, `damageModifiers`); грант в новой
форме (уровень выбора, `parameters`, instance key, `permanent`); удаление
attractiveness-ветки; derived-value проекция. Вырезание `stateFields` —
единый `withoutProjection` в `CharacterRepository`/`GameNpcRepository`;
`findMismatch`/diff/integrity/`sameDocument` его игнорируют,
`applyToDocument`/`previewDocument`/`validate` оставляют. Цели `period`,
`value`, `damage`, `decay`; `duration` — параметр создания; `value` — по
строке/агрегату; `set` — один на пару «цель + поле»; композиция
«умножение → сложение → set»; `per_unit` raw у `state_modify`, effective у
остальных пассивных эффектов. `CharacterSaveAssembly::buildSheet` переносит
stored-`states` из `previousSheet` (без `runtime`-строк) в собранный лист —
иначе `stateFields` считается по пустому листу, а `GameNpcSheetRefresh`/
`GameNpcProjection` расходятся. Тесты: дефолты, границы, композиция, `per_unit`,
clamp, порядок, `duration` через `state_value_step`, damage-цепочка,
производная строка, отсутствие записи derived, стабильность трёх проходов,
`stateFields` не попадает в сохранённый лист через
`add`/`replacePayload`/`replaceSaved`/`replaceMigrated`/`save`/
`replaceVersion`.

**3. PHP-конвейер.** `GameTurnTickStates` + `StateTickGraph`; работа по копии
листа в памяти, все тиковые эффекты (`state_add`, `state_raise`,
`state_value_step`, `parameter_check`, `state_check`, `damage_over_time`);
`GameTurnTicks` тонкий (без `deviationPhase`): `buildState` → increase-проверки
→ `buildDots`/`buildPhases`; `GameTurnEndSheet` передаёт
`choices` и прогоняет `GameStateIncreaseChecks` между state-частью и DOT;
старые `GameTurnTickWound/Blood/Dot` удаляются. Включение шага — только
после dry-run и публикации ревизии 80 (см. 8.1); на ревизии 79 новый рантайм
не запускается. Свёртывание —
`parameter_check`, отклонение — `state_value_step`, Воля/упадок —
`increase_check_code.outcomes` + `role` через `GameStateIncreaseChecks`;
тиковый отчёт включает только `state_add`/`state_raise`, урон сохраняет свой
путь Воли. `GameTurnEndSheet` строит рабочую копию из проекции (runtime-строки
для контекста), применяет state-операции через `CharacterActualStateRows::append`,
добавляет исходы проверок последовательно по коду (после каждой пересобирает
`working.stateFields` фиксированным `modifierPlan`), затем DOT/несспековые
операции и пишет в базовый лист только накопленные persistable-операции.
`previewDocument` в тиковом пути не используется.
`GameActionPerformSteps::planOperations` передаёт в `GameStateIncreaseChecks`
`preview['sheet']` (с `stateFields`), а не сырой лист, и также идёт по коду
последовательно. `GameManualSheetActions` делает то же и берёт срез по
`$before['rulesRevision']`, а не по ревизии игры.
`state_check` в цель `maim` добавляет sidecar из
`GameStrikeConsequenceRules::maimSidecar` (сила = записанный `-rating`);
`GameCheckRoll` берёт `roll_pool`; `GameStrikeConsequenceWill::maim` не
передаёт `diceCount`, но оставляет `GameCheckThrowOverride.advantage` для
`IInjuryEfficiency`-хуков.
`damage_over_time` идёт через `GameStrikeConsequences`/`GameStrikeSplits`
(endurance/hooks/accumulated damage, без броска попадания и defense), а не
прямой HP; damage-цепочка применяется к
вычисленной базе, а `GameStrikeConsequences`/DOT получают `spaceId`/
`rulesRevision` листа, не игры.
`GameTurnSnapshot`/`getDefenderSheet`/`getTargetSheet`/`getNpcSheet`/`project`
дают пересчитанный лист со `stateFields` и `rulesRevision` участника
(персонаж — его ревизия, NPC — `version.spaceId`/`version.rulesRevision`);
для NPC без runtime-строк используется `GameNpcSheetRefresh`, а не сырой
`version.sheet`. `GameTurnEndSheet` разрешает срез по снимку и передаёт его в
тики/концентрацию/DOT; `GameStateIncreaseChecks` получает эту ревизию, а не
ревизию игры.
`GameStateCheck::roll` передаёт в `GameCheckRoll` `slice->getSpaceId()` и
`slice->getRevision()`, а не ревизию игры: NPC и персонаж могут жить на другой
ревизии, и проверка Воли обязана читать их карточки.
`GameStrikeConsequenceWill::maim`/`will` получают срез листа цели:
`GameStrikeSheets::snapshot`/`getCharacterSnapshot`/`getNpcSnapshot` отдают
`rulesRevision`, `GameStrikeConsequences::effects`/
`GameStrikeConsequenceEffects::build` принимают `CharacterRuleSlice
$targetSlice` (срез игры остаётся только для hooks и типа урона). `optionalCheck`
— проверка карточки действия, поэтому остаётся на ревизии игры; если её зовут
на лист участника, передаётся срез листа.
`GameSpellCastFacts::participant`/`target`, `GameCardAvailability`,
`GameSpellChainDamage`, `GameSpellDeviationBurst` и
`GameActiveEffectStates::apply` пересчитывают лист срезом его владельца, а не
игры: иначе `stateFields` кастера/цели считается по чужой ревизии. Карточка
заклинания/действия при этом остаётся на ревизии игры.
`GameActionPerformSteps::prepare` передаёт в `GameActionStates::operations`
срез листа (`document['rulesRevision']`), а карточку/цену ищет по ревизии игры;
`GameManualSheetActions` берёт `$before['rulesRevision']`. `GameTurnTicks`
держит `StateWorkingCopy`: после каждого `append`/`patchState`/`removeState`
эффективные строки обновляются фиксированным `modifierPlan` до следующего
эффекта (totals, `period_left`/`damage`/`decay`), без пересчёта формул
модификаторов.
Упадок/«бессознательность» — из `role` через `StateDeclineGroup`, без
`decline_*`; `GameSpellDeviation` — по `SpellDeviationSpec`.
`apply_state`/`GameSpellEffect`/`GameActionStates` передают `parameters` и
`source_rule_code`. Плоские `bandage/clotting/heldBy/internal/aided` в
`GameWoundPatch`, `GameCharacterRelease`, `GameActionHands`,
`GameStrikeConsequenceEffects`, `GameCharacterDiff`,
`GameManualSheetOperations` заменяются `parameters`. Писатели читают сырые
строки, читатели значения/эффектов — `stateFields`. Тесты: кровь/истощение/
увечье, порядок, отсутствие двойного списания, runtime строки, фазы
остатка/пула, increase-проверка после тиков и последовательный ранк, NPC
`stateFields`, sidecar увечья.

**4. TS-конвейер.** `StateTickMathService` + `StateTickGraphService`; яд и
горение через параметры; `BloodLossService`/`EndOfTurnDotsService`/
`DotTickMathService` через конвейер; `CharacterStateValue` без
`wound`/`poison`/`dotTurnsLeft`, с `parameters`/`sourceRuleCode`;
`StateEffectiveFieldsService` (value, tick-поля, damage-цепочка, `stateFields`);
`target_field` в `FormulaEvaluationService`; `roll_pool` в `CheckRollService`/
`InjuryRollService` (`check-injury.roll_pool.dice_count`, не
`procedure.poolDice`); `state_check` sidecar через `InjuryRollService`; обзор,
integrity (ссылки на яд — `sourceRuleCode` строки, а не `state.poison`), diff;
`ExhaustionCheckService`/`exhaustionCheckMessage` — по
`role`/рангу из роли. Тесты: period 2, decay, duration, снятие,
damage-цепочка, `target_field`, `roll_pool`, sidecar, отсутствие двойного
тика, паритет с PHP.

**5. UI.** Полный структурный редактор: `StateParametersEditor`,
`StateTicksEditor`, `StateTickEffectEditor`, `StateModifyEditor`,
`CheckOutcomesEditor` (роль), `StateEditor`/`GrantEditor`/`StateCard` без
старых флагов; поля/формулы/валидация. Тесты компонентов и редакторов.

**6. Контент и моки.** `rule-migrate-80.php` + моки; dry-run без `--commit`.

**7. Документация и карты.** `rule-system.md`, `game-system.md`,
`rule-content-plan-06-wounds.md`, `spell-real-plan-03/05`, `spell-real-roadmap`,
`character-plan-10.md` (историческая пометка), `TR.md`,
`composer docs-map`, `composer maps`.

## 8. Тесты


**PHP**

- Разбор: `StateEffectsTest`/`StateTicksTest`/`StateParametersTest` — новая
  форма, `required`, типы, отказы, старая карточка читается без падения;
  `damage_over_time` в `effects` не публикуется; старые флаги/`state_code`/
  `amount` гранта отклоняются; параметр `periodicity`/`decay`/
  `damage_type_code` не дублируется полем тика; `duration` только `null`/
  `>= 1`; цель `state_add`/`state_raise`/`state_check` без `required`-параметра
  без `default`; self-target любого из трёх отклоняется.
- `CheckOutcomeTest`/`CheckSpecsTest` — `role`, обязательность ролей для
  группы упадка, дубли/роль без кода.
- `FormulaEvaluationTest` — state-узлы, `target_field`, арифметика, `if`,
  `state_total`, делитель 0, чужой/отсутствующий `state_field`, `state_field`
  вне строки, `target_field` вне `state_modify`, `state_field` флага = 1,
  копирование контекста.
- `CheckSpecsTest` — `roll_pool` (границы, только без характеристики);
  `state_check` difficulty; `maim` требует `write: failure`.
- `CharacterActualStateTest` — `parameters` в `putState`/`patchState`,
  defaults/required, частичное слияние, сравнение с effective-рангом,
  `state_raise` через `putState` для `sum`/`max`, отказ
  для `independent`, подавление, композиция `state_modify` (умножение →
  сложение → `set`), один `set`, `period_left` только движку, clamp merged
  `sum`/`max`, `state_value_step` — абсолютный `patchState` (не прибавление).
- `CharacterRuntimeStatesTest` — runtime-строка добавляется отдельно, stored не
  меняется, effective total учитывает обе; `patchState` по stored id не несёт
  runtime; suppressed/decline считаются в `StateEffectiveFields`.
- `CharacterActualStateTest` (дополнительно) — `append` получает effective
  проекцию: подавленная/понижающая запись игнорируется, соседние строки не
  удаляются; `state_add`/`state_raise`/`state_check` создают stored-строку при
  наличии только runtime; `CharacterSave::savedView` отдаёт `stateFields`.
- `GameNpcDocumentTest`/`GameNpcsTest` — `sameDocument`/`withSheetCheck` и
  `backfillFresh` не считают `stateFields` изменением (нет вечной перезаписи
  NPC); `GameNpcSheetRefresh` при ошибке сборки бросает, а не отдаёт сырой лист.
- `GameCheckSpecsTest`/`GameBattleOrderTest`/`GameChecksTest` — NPC-лист идёт
  через strict refresh и содержит `stateFields`; инициатива/соло-чек на NPC не
  читают сырой `version.sheet`.
- `StateEffectiveFieldsTest` — derived value без строки, `value_min/max`,
  derived не пишется и не тикается, `per_unit` тика видит effective value,
  `per_unit` модификатора — raw, damage-цепочка для формулы и `fixed`,
  `target_field` (включая independent-цель по строке), стабильность трёх
  проходов и ошибка при нерасхождении; слияние нескольких raw-строк
  `sum`/`max` вместе с `parameters`; отсутствие `stateFields` у читателя —
  ошибка, а не чтение сырых `states`; `stateFields` не попадает в сохранённый
  sheet
  (`CharacterRepository::add`/`replace*`, `GameNpcRepository::add`/`save`/
  `replaceVersion`), но есть в `previewDocument`/`validate`; `findMismatch`
  его игнорирует.
- `CharacterGrantReaderTest` — уровень выбора/`parameters`/instance key,
  `permanent` default `true` для всех грантов, `false` только явно; непостоянный
  грант нижнего блока не применяется, непостоянный грант текущего — применяется;
  `CharacterResourceGrantReader` использует то же `activeForLevel`; паритет с TS.
- `GameEndOfTurnMysqlTest` — кровь/истощение/увечье в новой форме; нет
  двойного списания; рана не тикает DOT; `state_raise` не добавляет повторно;
  `period_left` переживает ход и отсчитывается/сбрасывается; runtime-строка не
  патчится; `state_add` обновляет totals; `state_check.write: failure` не
  создаёт maim при нуле/успехе и создаёт sidecar при провале; increase-проверка
  запускается после тиков; две increase-проверки видят обновлённый ранг;
  кровь/свёртывание/увечье идут через `check-blood-clotting`/`check-injury`
  с `roll_pool`; фазы остатка/пула сохранены; строка `state_add` — имя цели, без
  хардкода «Кровь»; NPC-лист приходит со `stateFields`; тиковый путь не зовёт
  `previewDocument`, runtime-строка не сливается с базовой, а ошибка сборки NPC
  не подменяется сырым `version.sheet`; `GameStrikeSheets`/`GameTurnSnapshot`
  берут ревизию участника и считают `stateFields` без runtime-строк.
- `StateTickGraphTest` — топосорт по целям и формулам, детерминированный
  порядок независимых компонентов, цикл → ошибка, порядок строк не влияет.
- `RuleStateReferencesTest`/`RuleRevisionSpecGuardTest` — битые ссылки
  `target_state_code`, `check_code`, `damage_type`, параметров, формул; циклы;
  дубли `set`; запрет dimensional `target: damage`; публикация отклонена.
- `GameStateIncreaseRuleTest` — Воля/упадок только через
  `increase_check_code.outcomes` + `role`, без `decline_*`; ранг из роли, а не
  из позиции; «бессознательность» — `role: unconscious`; тиковый отчёт не
  включает урон; non-decline outcome — только `flag`; `increase_check_code`
  только у number `sum` с `difficulty_input.from_state`; `rankOfState` находит
  роль по коду исхода, а не по `increase_check_code` самого кода.
- `GameCheckRollTest` — `roll_pool` для проверки без характеристики,
  глобальный дефолт `die_faces`, `per_unit` от `stateFields`, а не сырой строки.
- `GameStateIncreaseChecksTest` — исходы `role`, верхний исход, снятие
  младших строк, две проверки последовательно на рабочей копии, повторный
  вызов не дублирует.
- `GameSpellDeviationTest` — состояние отклонения без флага, валидация по
  `SpellDeviationSpec`.
- `GameWoundPatchTest`/`GameStrikeConsequenceEffectsTest` — рана и её
  `parameters`, нет плоских `bandage/clotting/heldBy`; maim `write: failure`;
  `knockoutEffect` берёт код из `StateDeclineGroup::top`.
- `GameCharacterDiffTest` — `stateFields` и `parameters.heldBy` не считаются
  изменением; спецветка `wound` удалена.
- `GameApplyStateTest` — `apply_state` с `parameters`/`source_rule_code`,
  копирование дефолтов `PoisonSpec`, отказ чужого параметра.
- Старые PHP-тесты и фикстуры переводятся на новую форму вместе с кодом, а не
  остаются на плоских полях: `GameEndOfTurnMysqlTest`,
  `GameDeliveryWoundMysqlTest`, `GameDeliveryMysqlTest`,
  `GameWideStrikeMysqlTest`, `GameStrikeMysqlTest`,
  `GamePhysicalProfileMysqlTest`, `GameSpellDeviationTest`,
  `GameCharacterDiffTest`, `GameNpcSheetRefreshTest`,
  `CharacterActualStateTest`, `CharacterRuntimeStatesTest`,
  `CharacterFormulaContextTest`/`CharacterFormulaContextMysqlTest`,
  `GameManualSheetMysqlTest`, `GameCheckRollTest`. Общий помощник тестов
  строит `stateFields` через `Character::fromDocument`/`StateEffectiveFields`,
  а не вручную; иначе строгие читатели падают на первом же вызове.

**TS**

- `ruleValidation.test.ts` — ссылки, типы, закрытые списки, циклы, запрет
  `damage_over_time` в `effects`, старых флагов, дубли `set`, `role`.
- `stateTickMathService.test.ts` — те же кейсы, что PHP, включая выполнение по
  копии листа, runtime-строки, `write: failure`, `at_least`, `target_field`,
  sidecar `maim`.
- `dotTickMathService.test.ts`/`endOfTurnDotsService.test.ts` — горение и яд,
  `damage.kind: parameter` (int/dimensional), period 2, decay base,
  отсутствие двойного тика.
- `checkRollService.test.ts`/`injuryRollService.test.ts` — `roll_pool`
  (dice_count, глобальный дефолт граней), 4 куба увечья, 1 куб свёртывания.
- `bloodLossMath.test.ts` — удалить/переписать под конвейер и `role`.
- `stateEffectiveFields.test.ts` — derived value, `value_min/max`, отсутствие
  записи, `per_unit`, `target_field`, dimensional projection, стабильность,
  ошибка при нерасхождении, `CharacterVersion.stateFields` и перенос из HTTP.
- `stateDeclineGroup.test.ts` — группа упадка из `outcomes`/`role`, верхний
  исход, `rankOfState` по коду исхода; `ExhaustionCheckService`/
  `exhaustionCheckMessage`.
- `attractiveness.test.ts`/`characterEditor.test.ts` — грант в новой форме,
  derived value читается из `stateFields`, а не `states`; нет особой ветки и
  нет строки attractiveness в `states`; `CharacterVersion.stateFields`
  заполнен.
- `characterVersionIntegrity.test.ts`/`characterDiffService.test.ts` —
  `parameters` не ломают diff/integrity; `stateFields` и
  `parameters.heldBy` игнорируются diff/integrity; `wound`/`poison`/
  `dotTurnsLeft` отсутствуют; `sourceRuleCode` — ссылка на яд.
- UI-тесты: `StateParametersEditor`, `StateTicksEditor`,
  `StateTickEffectEditor`, `StateModifyEditor`, `CheckOutcomesEditor`.
- `attackDamageService.test.ts`/`combatCardModelService.test.ts`/
  `woundInstance.test.ts`/`gameBattleSheetVersionService.test.ts`/
  `mockGameCombatOverlays.test.ts` — удаление флагов, `wound`/`poison`,
  `parameters`, новые помощники.


**Совместимость**

- Ревизии 76–79 читаются парсером; рантайм на них не рассчитывает.
- Новые карточки не содержат старых флагов и плоских полей (тест-страж по
  составу).

### 8.1 PHP-режим: разрез, порядок и что ломается

Ревизия 80 и новый рантайм — один разрез. Шаги 0–2 можно ставить на дерево:
старые карточки ещё читаются, новые поля просто не используются. Включать шаг
3 на ревизии 79 нельзя: старые `blood_loss`/`burning`/`poisoning`/
`magic_deviation`/`decline_*`, `damage_over_time` в `effects`, `check_code` у
истощения и плоские поля строк перестают читаться. Обратное тоже неверно:
опубликованная ревизия 80 без нового рантайма молча теряет кровь, горение, яд
и отклонение. Поэтому:

1. `tools/rule-migrate-80.php` прогоняется dry-run; проверяется, что в
   ревизии 80 нет старых флагов/полей/`damage_over_time` в `effects`,
   `check-injury`/`check-blood-clotting` имеют `roll_pool`, `exhaustion` —
   `increase_check_code` и `number/sum`, `check-exhaustion` — `outcomes` с
   `role`, `maim.check_code` — `check-injury`.
2. Публикация ревизии 80 и включение нового PHP-рантайма — один заход.
   Сохранённые игры/листы до релиза пересоздаются; `GameNpcMassTranslate`/
   пересоздание NPC — часть того же захода, иначе NPC на старой ревизии
   доживают до тиков.
3. Dry-run миграции и тест-страж состава — часть гейта; публикация и миграция
   БД — только по отдельному подтверждению.

Без этих правок PHP-режим ломается так:

| Место | Поломка | Что доделать |
| --- | --- | --- |
| `GameStrikeConsequenceEffects::build`/`GameStrikeConsequences::effects` | `$slice` — ревизия игры; `will`/`maim`/`knockout`/`exhaustionTotal`/`woundStrength`/`endurance` читают не ту ревизию у NPC; вызывающие (`GameSpellCastDamage`/`GameSpellChainDamage`/`GameSpellDeviationBurst`/`GameStrikeResolutionDamage`) не передают срез цели | `GameStrikeSheets::snapshot`/`getCharacterSnapshot`/`getNpcSnapshot` отдают `rulesRevision`; `effects`/`build` получают срез листа цели; срез игры остаётся только для hooks/типа урона |
| `GameStateCheck::roll` | передаёт `game->getRulesRevision()`; increase-проверка NPC читает чужую карточку | `$slice->getSpaceId()`/`$slice->getRevision()` |
| `GameStrikeHitCheck::isUnconscious`/`GameStrikeSingleRound` | проверка «без сознания» получает ревизию игры, а лист/`stateFields` — участника | передавать ревизию листа из `GameStrikeSheets::snapshot` |
| `GameTurnEndSheet`/`GameTurnSnapshot` | `performed['slice']` и сырой `version.sheet` — ревизия игры | снимок участника + `rulesRevision`; тики/концентрация/DOT — на нём |
| `GameStrikeSheets::project`/`withRuntimeStates` | без runtime-строк возвращает сырой лист; срез — игра | всегда пересчитать `stateFields` срезом участника; ранний `return $sheet` убрать |
| `GameSpellCastFacts::participant/target`, `GameCardAvailability`, `GameSpellChainDamage`, `GameSpellDeviationBurst` | `CharacterSheets::compute` зовётся со срезом игры; `stateFields` кастера/цели считается по чужой ревизии | compute по ревизии владельца листа; карточка заклинания/действия — ревизия игры |
| `GameActionPerformSteps::prepare` | `GameActionStates::operations($slice игры, …)`; `apply_state` ищет target/poison в ревизии игры | две среза: карточка/цена — игра, лист/эффекты/defaults — участник |
| `GameManualSheetActions::plan` | в `reactions->plan` уходит сырой `before['sheet']`, срез — ревизия игры | `preview['sheet']` (со `stateFields`) и `$before['rulesRevision']` |
| `GameStrikeConsequenceWill::willForDelta`/`maimRoll` | после удаления `GameTurnTickBlood` не используются | удалить вместе с вызовами |
| `GameSpellEffect::stateRow`/`GameActionStates::putState` | runtime/`apply_state` обходят `CharacterActualStateRows`; без defaults и `PoisonSpec` строка неполная | общий `StateRowFactory`/`StateParameterDefaults` для `apply_state`, spell и manual |
| `GameCheckRoll::poolOf` | без `roll_pool` серверная проверка тихо берёт глобальный пул (`check-injury` — не 4 куба) | `CheckSpec.roll_pool`; публикация отклоняет серверную проверку без своего пула |
| `GameCharacterDiff` | снимает только `wound.heldBy`; `heldBy` теперь `parameters.heldBy` — diff всегда «изменён» | рекурсивно игнорировать `parameters.heldBy` (и `stateFields`) |
| `CharacterSheetDocument::findMismatch` | сравнивает `$sheet === $expectedSheet`; `stateFields` даёт ложный mismatch | нормализация без `stateFields` |
| `CharacterSectionMask`/`CharacterViewAssembler` | секция `states` не копирует `stateFields`; маскированный ответ даёт `states` без проекции, TS бросает | добавить `stateFields` в секцию `states`; тест маски |
| `CharacterSaveAssembly`/`GameNpcSheetRefresh` | собранный лист не несёт `states`; `mergeRuntime` возвращает строки, но `stateFields` остаётся пустым/от другого листа | `buildSheet` копирует stored-`states` из `previousSheet` (без `runtime`), затем `Character::fromDocument` считает `stateFields`; `mergeRuntime` — только runtime-ключи |
| `GameNpcDocument::sameDocument`/`withSheetCheck`, `GameNpcs::backfillFresh`, `GameNpcMassTranslate`, `GameNpcTranslationDiagnostics`, `backfillStatus` | `stateFields` (и операционный `parameters.heldBy`) делает версию «изменившейся», NPC переписывается на каждом чтении/бэкфилле | нормализация/ignore `stateFields` и `parameters.heldBy` |
| `GameCheckSpecs`/`GameChecks`/`GameBattleOrder`/`GameNpcSheetRefresh` | nullable/сырой NPC-лист | обязательный `ICharacterSheets`, strict refresh; фейки тестов обновить |
| `CharacterFormulaContexts::buildStored` | при `null` slices/sheets передаёт сырой лист; `build` теперь требует `stateFields` | в тестах/DI передавать зависимости; fallback удалить |
| `GameWoundPatch`/`GameCharacterRelease`/`GameActionHands` | плоские `bandage/clotting/internal/aided/heldBy` | `parameters`; жёсткие +2/кап 4 перевязки остаются вне scope (отдельное решение) |
| `CharacterActualStateRows::append` | старые вызовы/тесты передают сырой лист; в тике после операции `stateFields` устаревает | projection на входе; `StateWorkingCopy`/`reapply` с фиксированным `modifierPlan` после каждой операции |

Рабочая копия тика: после каждого `append`/`patchState`/`removeState` она
обязана обновить эффективные строки до следующего эффекта. Это отдельный
`StateWorkingCopy` (или `StateEffectiveFields::reapply`): он применяет
зафиксированный `modifierPlan` к изменившимся базам, обновляет totals,
`period_left`/`damage`/`decay`, но **не** пересчитывает формулы модификаторов.
Без этого второй тик читает устаревший `stateFields`, и `state_add`,
`when: increased`, `parameter_check` дают неверный результат.

Смоук PHP-режима после разреза:

- удар с рассечением: рана с `parameters`, кровь растёт, свёртывание и
  закрытость считаются, увечье пишет sidecar; зажим/перевязка/отпускание
  идут через `parameters`, соседние строки не теряются;
- конец хода: кровь → истощение через `state_raise`, Воля/упадок по
  `role`, DOT яда/горения с `period_left`/decay, отклонение `−1`, остаток
  урона и пул хода на месте;
- `apply_state` яда с `source_rule_code` копирует дефолты `PoisonSpec`;
- ручная правка `addState`/`patchState` с `parameters` не даёт 500 и не
  теряет параметры; `period_left` снаружи отклоняется;
- NPC на ревизии 80: инициатива, проверка и `battleSheets` содержат
  `stateFields`; чтение NPC не переписывает версию;
- сохранение персонажа/update не пишет `stateFields` в БД, diff не видит
  `parameters.heldBy`; старый лист/ревизия не «делает вид», что тикает, —
  dry-run миграции обязателен.

TS-читатели PHP-листа (`SheetCard.vue`, `OverviewTab.vue`,
`CheckLaunchDialog.vue`/`combatExhaustion`, `ActionLaunchDialog.vue`,
`HitLaunchDialog.vue`, `InitiativeTrack.vue`, `SpellCastDialog.vue`,
`CombatCardPanel.vue`/`CombatStateTile.vue`, `WoundActionLaunchFields.vue`)
берут значения/эффекты из `stateFields`, а `states` — только для
идентичности, id и правки. Иначе PHP-режим покажет сырые строки без
эффективной агрегации и подавления; это тот же разрез, а не отдельный
фоллбэк.

## 9. Критерии

1. Старые ревизии читаются без ошибок парсера; старые сохранённые игры не
   поддерживаются (до релиза).
2. Кровь и яд описаны спекой; в PHP/TS нет `if (code === 'blood-loss')`,
   `code === burningRule()`, `code === WOUND_STATE_CODE` в тиках.
3. Период яда и урон крови выражаются одной формой `state_modify`.
4. Одинаковая семантика, имена, дефолты в PHP и TS; размерное значение —
   PHP `value: {base,size}`, TS `dimensionalValue` — его HTTP-проекция;
   паритетные тесты.
5. Порядок тиков детерминирован и задан спекой; тест на независимость от
   порядка строк; рёбра формул (`state_field`/`state_total`/`state_present`)
   входят в граф; независимые компоненты сортируются по коду; self-target
   `state_add`/`state_raise`/`state_check` отклоняется.
6. Нет двойного списания; тики видят результат предыдущего эффекта в памяти;
   `stateFields`/`stateTotals` обновляются после любого изменения `value` или
   читаемых `parameters`; `when: increased` сравнивает с одним снимком начала
   `buildState`, а не с totals перед первым тиком источника.
7. Новые поля проходят валидацию публикации; циклы, битые ссылки, дубли `set`,
   `damage_over_time` в `effects`, старые флаги и `state_code/amount` гранта не
   публикуются; `roll_pool` — только без характеристики; параметр
   `periodicity`/`decay`/`damage_type_code` не дублируется полем тика; цель
   `state_add`/`state_raise`/`state_check` без `required`-параметра без
   `default`; `increase_check_code` — только number `sum`; `duration` при
   создании `null`/`>= 1`.
8. `effects` и `ticks` не смешиваются; `damage_over_time` в `effects` не тикает.
9. Поля экземпляра — только `parameters` (плюс перечисленные row-level поля);
   плоских `bandage/clotting/heldBy/dotTurnsLeft` и `wound`/`poison` нет.
10. `state_modify value` не персистится; `stateFields` не попадает в
    сохранённый лист ни через один repository; derived-строка не тикается и не
    пишется; `state_add per_unit` видит effective value, `state_modify per_unit`
    — raw, остальные пассивные `per_unit` — effective; цепочка
    `damageModifiers` применяется к вычисленной базе тика; `target_field` читает
    цель модификатора (raw, derived — база 0); читатели effective-значений
    требуют `stateFields` и не откатываются на сырые `states`; runtime-строки
    не сливаются со stored и не патчатся по id; diff/`sameDocument` игнорируют
    `stateFields` и `parameters.heldBy`.
11. Композиция модификаторов — умножение/деление → сложение/вычитание → `set`
    → clamp → floor; деление без раннего floor.
12. Упадок и «бессознательность» читаются из `outcomes` + `role`,
    `decline_*` нет; ранг — из роли, не из позиции; `willOutcome` остаётся
    `weakness/disabled/unconscious/clear`; сравнения идут по роли/верхнему
    исходу, не по коду состояния; `rankOfState` находит роль по коду исхода, а
    не по `increase_check_code` самого кода.
13. `damage_over_time` идёт через боевое деление/урон (endurance/hooks/
    accumulated damage, без defense и броска попадания), а не прямой записью
    HP; тиковый отчёт по Воле не включает урон.
14. `state_set` в коде и контенте отсутствует; `state_raise` не используется
    для `independent`; истощение в ревизии 80 — `sum`.
15. `apply_state` с `parameters`/`source_rule_code` создаёт строку яда;
    дефолты `PoisonSpec` копируются.
16. Несспековые фазы `GameTurnTicks` (остаток `damage_remainder`, пул хода) и
    концентрация сохранены; `deviationPhase` удалён; increase-проверки
    запускаются после state-тиков, последовательно на рабочей копии; тиковый
    путь не использует `previewDocument`; NPC-сборка без `stateFields` не
    подменяется сырым `version.sheet`; тики/проверки читают ревизию участника.
17. UI редактирует `parameters`, `ticks`, `state_modify`, `roll_pool` и `role`
    структурно, без старых флагов.
18. `target: damage` не применяется к dimensional-урону; сопротивление яду —
    через `characteristic_modify` scope T1.
19. `check-blood-clotting`/`check-injury` — обычные карточки; 4-кубовый пул
    увечья — в `CheckSpec.roll_pool`, не в коде.
20. `state_check.write` не пишет нулевой/противоположный результат; `failure`
    даёт силу провала только при `rating < 0`; цель `maim` получает sidecar.
21. `state_value_step` пишется абсолютным `patchState`; `sum` не прибавляет шаг
    к себе.
22. `state_modify` формулы читают цель только через `target_field`; вне
    `state_modify` узел — ошибка публикации/рантайма.
23. `CharacterStateValue` несёт `parameters`/`sourceRuleCode`; `CharacterVersion`
    несёт `stateFields`; `dimensionalValue` не второй формат, а проекция PHP
    `value`.
24. PHP-режим включается только вместе с ревизией 80: dry-run миграции чист,
    в составе нет старых флагов/полей, `roll_pool`/`increase_check_code`/`role`
    на месте; старые игры/листы пересозданы, NPC переведены.
25. Серверная проверка (`parameter_check`, `state_check`, `maim`,
    `increase_check_code`) не может остаться без своего пула; отсутствие
    `roll_pool` при пустой цепочке — отказ публикации, а не глобальный дефолт.
26. Лист участника считается срезом его владельца, а не ревизии игры:
    `stateFields`/`will`/`maim`/DOT/increase-проверки и `battleSheets` NPC
    сходятся; срез игры остаётся только для карточки действия/заклинания,
    цены и hooks типа урона.


## 10. Гейт


```bash
cd www/mifrial
composer cs-fix && composer stan && composer test:unit
composer test:module game && composer test:module character
composer dup
```

```bash
cd draft-front_1.2ds
npm run format && npm run lint
npx vitest run <затронутые файлы>
npx vue-tsc --noEmit
```

```bash
cd www/mifrial
composer docs-check && composer maps-check
```

Полный `bash tools/test-full.sh` — только после ручной проверки пользователя и
явной просьбы. Публикация ревизии и миграция БД — отдельное подтверждение.

## 11. Решения и технические детали

Вопросы закрыты:

1. **Объём** — всё сразу: кровь/раны/истощение/увечье, горение/яд, отклонение,
   свёртывание, Воля/упадок.
2. **Эффективная проекция** — `sheet.stateFields` (вариант A): Character
   считает, читатели берут кэш; на границе записи/сравнения вырезается,
   `applyToDocument`/`previewDocument`/`validate` его сохраняют. `sheet.states`
   не переписываются. Вырезание — единый `withoutProjection` в repository.
3. **`state_modify.value`** — по строке для `independent`, по агрегату для
   `sum`/`max`; эффект состояния — по строке источника, грант — одно правило
   (для `independent`-цели — на каждую строку).
   `per_unit` модификатора — raw, тика `state_add` — effective; остальные
   пассивные эффекты — effective из `stateFields`.
4. **Рантаймы** — один контракт, PHP первым, TS следом в этом же заходе.
5. **Флаги** — тиковые удаляются, не-тиковые (`damage_remainder`,
   `damage_exhaustion`, `maim`, `lying`, `unstable`) остаются текущей моделью.
6. **Цели** — `period`, `value`, `damage`, `decay`; `duration` — параметр
   создания строки, не цель. `state_set` убран. `target: damage` — только
   скалярный выход; для формулы `state_add.amount` — цепочка `damageModifiers`
   в тике; dimensional-урон не меняется.
7. **Формулы** — полный набор узлов, включая `target_field` для цели
   `state_modify` и `state_present` для флагов.
8. **Проверка увечья** — обычная карточка `check`; пул 4 куба —
   `CheckSpec.roll_pool.dice_count`; преимущество `IInjuryEfficiency`-хуков —
   отдельная дельта. `check-blood-clotting` — `roll_pool.dice_count: 1`.
9. **Границы value** — `StateSpec.value_min`/`value_max`, без констант в коде;
   каждая граница необязательна.
10. **Яд** — спека и тик; `apply_state` с `parameters`/`source_rule_code`,
    дефолты `PoisonSpec` копируются. Новый боевой продюсер не входит.
11. **Производные value** — `StateEffectiveFields` строит неперсистируемую
    проекцию в `stateFields`; гранты не пишут строку. Привлекательность как
    состояние — спорно, но форма универсальна.
12. **Упадок** — `CheckOutcome.role`; ранг из роли; `willOutcome` остаётся
    семантическим; резолвер `Rule/Service/StateDeclineGroup`.
13. **`state_check.write`** — `rating` только `> 0`, `success`, `failure` только
    `rating < 0`; нулевой результат — no-op; для увечья `failure` + sidecar.
14. **UI** — полный структурный редактор параметров/тиков/`state_modify`/
    ролей/`roll_pool`.
15. **Граф тиков** — один общий сервис в `Rule`-слое.
16. **Гранты** — `permanent` по умолчанию `true` для всех грантов (единое
    правило PHP/TS, без разных дефолтов); `false` — только блок купленного
    уровня; контекст — экземпляр способности; старая форма `state_modify`
    читается с тем же `true`, но новая публикация её отклоняет.
17. **`state_raise`** — только `sum`/`max`; `independent` истощение не
    поддерживается, ревизия 80 переводит на `sum`.
18. **Несспековые фазы** — остаток `damage_remainder` и пул хода остаются в
    `GameTurnTicks`; концентрация — в `GameTurnEndSheet`; increase-проверки
    запускаются между state-тиками и DOT, последовательно по коду.
19. **Композиция** — умножение/деление → сложение/вычитание → `set` → clamp →
    floor; деление без раннего floor.
20. **Пул проверки** — `CheckSpec.roll_pool` (dice_count, опциональные
    die_faces/size); не механика и не источник числа кубов в override;
    `GameCheckThrowOverride` остаётся только для динамического преимущества.
21. **Доступ к цели** — только `target_field`; `state_field` без кода —
    источник.
22. **Размерное значение** — PHP `value: {base,size}` канон, TS
    `dimensionalValue` — HTTP-проекция.
23. **Граница `stateFields`** — repository, а не каждый вызывающий; сравнение,
    diff, `sameDocument`/`withSheetCheck` и backfill его игнорируют.
24. **`duration`** — параметр создания строки, не цель `state_modify`;
    `state_value_step` уменьшает raw. Продление существующей строки — отдельный
    примитив, зелья используют стартовое значение.
25. **`state_present`** — условие присутствия stored/runtime-строки (derived не
    считается); единственный читатель флага для формул, `state_total` флаг не
    адресует. Даёт ребро графа, только по чужому коду.
26. **`when: increased`** — сравнение с одним снимком `stateTotals` начала
    `buildState`, а не с totals перед первым тиком источника.
27. **Тиковый путь** — `GameTurnEndSheet` применяет state-операции к рабочей
    копии через `CharacterActualStateRows::append`; `previewDocument` в тиках не
    участвует. `previewDocument` остаётся путём действий. `append` не делает
    неявных удалений подавленных/младших строк: это проекция
    `StateEffectiveFields`, а явные снятия приходят операциями
    (`GameStateDecline`, `state_value_step`, decay).
28. **Читатели `stateFields`** — без ключа бросают, а не читают сырые `states`
    (кроме маскированного ответа без `states` — там пустой набор);
    `GameNpcSheetRefresh` всегда строгий, `GameCheckSpecs`/`GameChecks`/
    `GameBattleOrder` не имеют пути «сырой лист NPC».
29. **`CharacterVersion.stateFields`** — вычисляемый ключ версии/HTTP-проекции;
    у полного/владельческого ответа обязателен, у маскированного без `states`
    отсутствует (TS-обзор видит пустой набор); `states` непуст без
    `stateFields` — ошибка; TS-сервисы читают его, diff/integrity игнорируют.
30. **Два среза действия** — карточка/цена по ревизии игры, лист/эффекты/
    increase-проверки по ревизии участника; у персонажа совпадают, у NPC могут
    отличаться.
31. **`raiseState`** — не отдельная операция: `state_raise` считается в тике и
    пишется `putState` (delta для `sum`, target для `max`); нового kind в
    Character/TS нет.
32. **Разрез PHP-режима** — ревизия 80 и новый рантайм включаются одним
    заходом; старые игры/листы пересоздаются, NPC переводятся. Это не
    фоллбэк: dry-run миграции и тест-страж состава входят в гейт.
33. **Пул серверной проверки** — `parameter_check`/`state_check`/`maim`/
    `increase_check_code` обязаны иметь свой пул (характеристика или
    `roll_pool`); иначе публикация отклоняет.
34. **Срез листа** — `will`/`maim`/DOT/increase-проверки/`stateFields` читают
    ревизию владельца листа; `optionalCheck`, карточка действия/заклинания,
    цена и hooks типа урона — ревизию игры. `optionalCheck` на чужой лист
    получает срез листа явно.

Детали, которые фиксируются тестом при реализации (не вопросы к пользователю):

- `decay` `characteristic`/`check` — старый формат: парсится, но новая
  публикация его отклоняет; новые карточки и `state_modify set` используют
  только `fixed`/`dimensional`.
- `duration` — параметр типа `duration`; `null` — бессрочно; задаётся при
  создании как `>= 1`, ноль получается только шагом и снимает строку.
  Пассивный `state_modify` его не меняет.
- `state_check.write`: `rating` только при `rating > 0`; `success` — 1; `failure`
  — `-rating` только при `rating < 0`; нулевой результат — no-op. Для `flag` —
  только `success`.
- `state_check` при `source_total < at_least` не выполняется; `when` по
  умолчанию `increased`.
- `parameter_check` difficulty — скалярная формула, по умолчанию `fixed 0`;
  `add_rating` только при `success && rating > 0`; `clamp_max` — `"value"` или
  число.
- `state_raise` для `independent` — ошибка публикации.
- `state_add` только в `sum`; `state_raise`/`state_check` только из `sum`/`max`;
  цель `state_add`/`state_raise`/`state_check` не имеет `required`-параметра без
  `default`; self-target любого из трёх — ошибка публикации.
- `state_present` — условие, не число; только по чужому коду; derived-строка
  присутствием не считается; даёт ребро
  графа. `state_field value` флага = 1.
- `when: increased` сравнивает с одним снимком `stateTotals` начала
  `buildState`; снимок не двигается между проверками.
- `rankOfState` — обратный поиск роли по `state_rule_code` среди outcomes
  живых проверок (`array<int, CheckSpec>`); `rankOf` состояния по его
  собственному `increase_check_code` не применяется. Rule-слой не знает
  `CharacterRuleSlice`; адаптеры — `GameStateScale::rankOf` и
  `CharacterDeclineRanks`.
- `GameTurnEndSheet` не вызывает `previewDocument`: state-операции и исходы
  increase-проверок применяются к рабочей копии через
  `CharacterActualStateRows::append`; в базу пишется накопленный
  persistable-список. `previewDocument` — только путь действий.
- `target: damage` не применяется к `damage.kind: value` и dimensional-урону;
  для value-состояния есть `target: value`, для яда — сопротивление T1; для
  формулы `state_add.amount` — damage-цепочка в тике.
- `target: period|damage|decay` требует ровно один тик с этим полем;
  `periodicity.step` — только `turn` (и у поля тика, и у дефолта параметра);
  `target: decay` — только при `damage.kind: value`/`parameter`.
- `set` допустим один на пару «цель + поле» во всей ревизии.
- `state_modify` от гранта живёт по общему `permanent`-правилу; `per_unit` у
  гранта — уровень выбора, у эффекта — raw-значение строки. PHP-парсер
  трактует отсутствующий `permanent` как `true` для всех грантов (как TS);
  отдельного дефолта `false` нет.
- `period_left` — внутренний параметр; при смене периода остаток не больше
  нового; ручная запись отклоняется.
- `damage_over_time` использует боевой конвейер; `runtime`-строки не патчатся;
  период 1 — урон каждый тик, `period_left` не пишется.
- `state_modify` считается по снимку до тиков; рекурсии цель↔модификатор нет;
  derived-строка не даёт `state_modify`-эффектов.
- `stateFields`/`stateTotals` обновляются после любого изменения значения или
  читаемых параметров; `stateFields` живёт до repository-границы. Читатели без
  `stateFields` бросают; `GameNpcSheetRefresh` не возвращает сырой
  `version.sheet`; diff/`sameDocument` игнорируют `stateFields` и
  `parameters.heldBy`; `CharacterVersion.stateFields` — вычисляемый ключ
  версии/HTTP-проекции.
- `CharacterActualStateRows::append` получает effective-проекцию текущего листа
  и по ней только отказывает в подавленной/понижающей записи; соседние строки
  не удаляет. `applyToDocument` и `GameActionPerformDocument` кладут
  `stateFields` в лист до `append`, тиковая рабочая копия уже его имеет; без
  проекции `append` бросает, а не читает сырые строки. Снятие шкалы упадка —
  явные `removeState` от `GameStateDecline::operations`; suppression — проекция
  `StateEffectiveFields`.
- Тиковый отчёт по Воле включает только `state_add`/`state_raise`, не урон;
  `GameTurnEndSheet` прогоняет increase-проверки до DOT, последовательно по
  коду и на рабочей копии.
- `state_add` даёт одну строку чата на целевой код (имя цели + сумма), без
  хардкода «Кровь»; `parameter_check`/`state_check` дают броски с именем
  карточки.
- `CheckOutcome.role` обязателен для исходов группы упадка; роль без кода,
  дубли ролей и non-decline outcome не-`flag` — ошибка; ранг из роли.
- `GameStrikeConsequenceWill::maim` не передаёт `diceCount: 4`; преимущество
  `IInjuryEfficiency`-хуков остаётся отдельной `advantage`-дельтой. Пул даёт
  `CheckSpec.roll_pool` карточки `check-injury`; `check-blood-clotting` —
  `roll_pool.dice_count: 1`.
- `target_field` вне `state_modify` — `RuleInvalidException`; в
  `StateTickGraph` рёбер не даёт.
- `state_check` в цель `maim` без sidecar — ошибка; sidecar строит общий
  `maimSidecar`, а не тик-код.
- `stateFields` вырезается только repository; локальные вызовы
  `applyToDocument`/`previewDocument`/`writeNpc` ничего не вырезают.


## 12. Журнал

| Дата | Изменение |
| --- | --- |
| 2026-11-22 | Первый план: инвентаризация, целевая форма, шаги, вопросы. |
| 2026-11-22 | Решение: фоллбэков нет, контент и код переписываются; старые игры не мигрируем. |
| 2026-11-22 | Решения: всё сразу; value по строке/агрегату; PHP первым; тиковые флаги убрать; +decay/duration; полный набор узлов; обычная проверка увечья. |
| 2026-11-22 | Ревью: row-schema и `parameters`; `state_set` убран; `value_min/max`; derived value; яд через явное создание; `check_code`; `damage.kind: parameter`; боевой конвейер для DOT; упадок из outcomes; расширена карта файлов и тесты. |
| 2026-11-23 | Ревью готовности: `sheet.stateFields` вместо переписывания `states` (защита от повторного модификатора при сохранении); `CheckOutcome.role` вместо позиции/флагов; `state_check.write: failure`; `apply_state` с `parameters/source_rule_code`; полный UI-редактор; общий `StateTickGraph`; `state_raise` только `sum/max`; несспековые фазы `GameTurnTicks`; `stateFields` вырезается в save/integrity/diff; уточнены `parameter_check` (difficulty 0, success && rating>0), `at_least`, dimensional `target: damage` и грантовый `permanent`/экземпляр способности. |
| 2026-11-23 | Ревью кода: композиция изменена на «умножение/деление → сложение/вычитание → set» (Q6 пересмотрен); `per_unit` модификатора — raw, тика — effective; `state_check.write` не пишет ноль; `damageModifiers`-цепочка для формульного `amount`; `stateFields` хранит tick-поля; вырезание `stateFields` перенесено на границу записи (`writeNpc`), а не в `applyToDocument`; increase-проверки явно в `GameTurnEndSheet`; ранг упадка из `role`; `StateDeclineGroup` в `Rule`; `check-blood-clotting`/`check-injury` в контенте; NPC `stateFields`; `required`/`default`, `periodicity.step: turn`, формульный `damage.kind`. |
| 2026-11-23 | Второе ревью кода: `CheckSpec.roll_pool` вместо `roll`-механики (текущий `GameCheckRoll` берёт первый payload среза); `target_field` для формул `state_modify`; `StateCheckDifficulty`; `maim`-sidecar у `state_check`; `state_value_step` — абсолютный `patchState`; `stateFields` — единый `withoutProjection` в `CharacterRepository`/`GameNpcRepository`, `findMismatch`/diff игнорируют; добавлены пропущенные писатели `GameChecks`/`GameEconomySheets`; increase-проверки последовательно на рабочей копии; исправлена цепочка рёбер `wound → blood-loss`, `blood-loss → exhaustion/maim`; TS `dimensionalValue` — проекция PHP `value`. |
| 2026-11-23 | `duration` убран из целей `state_modify`: это параметр создания строки (зелья), уменьшается `state_value_step`; продление существующей строки — отдельный примитив. |
| 2026-11-23 | Третье ревью кода: `GameNpcRepository::save` и вложенный `version['sheet']` добавлены в границу `stateFields`; `roll_pool` описан через `?CheckRollPool` (глобальные `dice_count`/`die_faces`, `size` = 0), `InjuryRollService` не читает `procedure.poolDice`; `state_value_step`/decay применяются к raw, `duration: null` — no-op; `period_left` принимает Character только у DOT, ручные операции отклоняются до него; `maim`-sidecar строится по `-rating`; `state_modify` на `independent`-цель считается по каждой строке; `GameStateScale::rank`/`GameStateDecline::rank` удаляются, ранг только из `role`/`increase_check_code`; листы/тики/проверки используют ревизию участника, NPC — `GameNpcSheetRefresh`; increase-проверки гоняются по одной через `previewDocument`; `source_code` — метка, не код правила; исправлен fence в примерах. |
| 2026-11-23 | Четвёртое ревью кода: `roll_pool` оставлен необязательным (иначе `check-simple`/проверки с характеристикой из вызова ломаются), `dice_count` — карточка или текущий глобальный дефолт; `GameStrikeConsequenceWill::maim` сохраняет `GameCheckThrowOverride.advantage` для `IInjuryEfficiency`; цель `state_raise` — number `sum`/`max`; `state_check` — цель `flag`/`number` (не dimensional), `write` через `putState`; `state_modify value` — только number, `period`/`decay` — только с DOT, `decay`-арифметика — только числовая; `StateSpec.value_min/max` — только number; `total` — только number sum/max; `duration <= 0` снимает строку; `state_total`/`total` не адресуют dimensional; `GameStateScale::codes`/`currentByRank` удаляются; `previewDocument` для increase-проверок — исходная проекция + накопленные операции, `working.stateFields` — фиксированный `modifierPlan`; `StateModify` — общий value-object; `permanent` — единый дефолт `true` для всех грантов (без отдельного `false` у старой формы); `GameCheckRoll::stateAdvantages` — effective value; `CharacterActualStateRows::accept/acceptPatch` — schema-driven; `GameStrikeConsequenceWill::maim`/`optionalCheck` — ревизия участника; integrity читает `sourceRuleCode`. |
| 2026-11-23 | Пятое ревью кода: `when: increased` — один снимок `stateTotals` начала `buildState`; параметр `periodicity`/`decay`/`damage_type_code` не дублируется полем тика; `rankOfState` — обратный поиск по `CheckSpec[]`, Rule-слой без `CharacterRuleSlice`, Character-адаптер `CharacterDeclineRanks`; `GameNpcSheetRefresh` strict; тиковый путь без `previewDocument` (рабочая копия + `CharacterActualStateRows::append`); читатели без `stateFields` бросают; diff игнорирует `stateFields`/`parameters.heldBy`; `CharacterVersion.stateFields` и HTTP-проекция; `state_present` для флагов; `state_field` флага = 1; self-target `state_add`/`state_raise`/`state_check` и цель с `required`-параметром без `default` отклоняются; `duration` при создании `>= 1`; `increase_check_code` только number `sum`; `decay` `characteristic`/`check` — старый формат; `permanent` применяется единым `activeForLevel` во всех читателях грантов; формулы DTO пополнены. |

| 2026-11-23 | Шестое ревью кода: `per_unit` raw только у `state_modify`, остальные пассивные эффекты — effective; `stateFields`-строка несёт идентичность/source; bootstrap контекста модификаторов — сырой снимок, публичный `build` без fallback; `target_field` derived — база 0, не проекция; `state_add`/`state_raise`/`state_check` всегда пишут stored (runtime не отменяет кровь/истощение); `raiseState` убран — только `putState`; подавление/упадок — проекция, `append` не удаляет соседние строки; явные removal — `GameStateDecline`; DOT без defense (Endurance/hooks), база `damage` + `damageModifiers`; `GameNpcDocument::sameDocument`/`GameNpcs`/`GameNpcTranslationDiagnostics`/`backfillStatus` игнорируют `stateFields`; `GameCheckSpecs` без nullable-листа, `GameChecks`/`GameBattleOrder` NPC через strict refresh, `getNpcSheet` без сырого return; два среза действия (карточка/цена — игра, лист — участник); валидация `parameters.*` в формулах, `periodicity.step`, `target: decay`; `MechanicPortFactory`; TS `CombatStateRow`/`materializeKeepingRuntime`. |
| 2026-11-23 | Аудит разреза PHP-режима: ревизия 80 и новый рантайм включаются одним заходом (иначе кровь/горение/яд/отклонение молча теряются или `maim`/ДОТ/Воля не находят спек); dry-run миграции — в гейт; `GameStrikeSheets::snapshot`/`GameTurnSnapshot` отдают `rulesRevision`, `GameStrikeConsequenceEffects::build`/`GameStrikeConsequences::effects` получают срез листа цели; `GameStateCheck::roll` — срез, не игра; `GameSpellCastFacts`/`GameCardAvailability`/`GameSpellChainDamage`/`GameSpellDeviationBurst`/`GameActiveEffectStates` пересчитывают лист срезом владельца; `GameActionPerformSteps`/`GameManualSheetActions` — два среза и `preview['sheet']`; серверные проверки обязаны иметь свой пул (`roll_pool`/характеристика), иначе публикация отклоняет; `StateWorkingCopy` обновляет `stateFields` после каждой операции; `GameCharacterDiff`/`findMismatch` игнорируют `parameters.heldBy`/`stateFields`; `CharacterSectionMask` отдаёт `stateFields` в секции `states`; dead `willForDelta`/`maimRoll`; старые PHP-тесты/фикстуры переводятся на `stateFields`; перевязка +2/кап 4 остаётся вне scope. |
| 2026-11-23 | Шаг 0 (контракт) начат и закрыт по PHP/TS-типам: `StateSpec.value_min/max/parameters/ticks`, `StateParameter` и закрытые типы, `StateTickEffect` (`state_add`/`state_raise`/`state_value_step`/`parameter_check`/`state_check`/`damage_over_time`), `StateModify` + `StateModifyEffect`/`StateModifyGrant`, `CheckSpec.roll_pool`, `CheckOutcome.role`, `ApplyStateEffect`/`SpellStateEffect.parameters/source_rule_code`, `PoisonSpec.default_periodicity/default_decay`, `permanent` по умолчанию `true`; старые флаги и `damage_over_time` в `effects` ещё читаются парсером, но публикация их отклоняет. `RuleStateReferences` + `StateSpecReferences` проверяют параметры, тики, цели `state_modify`, пул серверных проверок, один `set` на пару, цикл; `StateTickGraph`/`StateTickGraphService` — общий топосорт. Тесты: `StateSpecTest`, `StateTickGraphTest`, `stateTickGraphService.test.ts`, отказы публикации в `RuleRevisionSpecGuardTest`. `composer stan`, `cs-check`, `test:unit`, `tsc`, Vitest Rule и ESLint — зелёные. Дальше — шаг 1 (формульный контекст), затем `StateEffectiveFields`/`stateFields`. |
| 2026-11-23 | Шаг 1 (формульный контекст) закрыт в PHP и TS: `FormulaContext` получил `stateRows`/`stateTotals`/`stateRow`/`targetState`, `StateRow`, `findStateField`/`findTargetField`/`findStateValue`/`findStateTotal`/`isStatePresent`; копирующие методы сохраняют новые поля. Новые узлы `state_field`, `target_field`, `state_total`, `add`/`subtract`/`multiply`/`floor_div`/`min`/`max`/`clamp`/`if` и условия `is_set`/`is_true`/`gte`/`state_present` разбираются `Formulas` и считаются `FormulaEvaluations`; `state_present` — только условие `if`. `ScalarStateReferences` и `StateTickGraph`/`StateTickGraphService` дают рёбра «чужой код раньше читателя», свой код ребра не даёт. TS: `ScalarFormula`/`ScalarCondition`, `FormulaContext`/`StateRowView`, `FormulaEvaluationService`, `FormulaValidationService`, `RuleValidationService` и `formulaLabel` понимают новые узлы; потребители не сломаны. Тесты: `StateFormulaTest` (PHP), `stateFormula.test.ts` (TS), рёбра формул в `StateTickGraphTest`/`stateTickGraphService.test.ts`. `composer stan`, `cs-check`, `test:unit` (1376), `tsc`, Vitest Rule+Character (128 файлов/1118 тестов), ESLint — зелёные. Дальше — шаг 2 (`StateEffectiveFields`/`stateFields`, `parameters`, `state_modify`). |
| 2026-11-23 | Шаг 2 (Character и `state_modify`) в PHP: `StateEffectiveFields` считает `sheet.stateFields` (слияние `sum`/`max` с параметрами, clamp `value_min/max`, `independent` по строкам, подавление и упадок как проекция, derived-строка для value без реальной строки, tick-поля `period`/`damage`/`damageModifiers`/`decay`, raw `duration`); `StateFieldModifiers` — композиция «умножение/деление → сложение/вычитание → set → clamp → floor» с рациональным делением; `StateDeclineGroup` — ранги из `CheckOutcome.role`. `CharacterActualStateRows` принимает `parameters` map, разворачивает схему (типы, `required`, дефолты, `min/max`, `duration` при создании, `period_left` только DOT), сливает частично и клампит одиночную запись/слияние `sum`/`max`. `Sheet` стал кэшем `stateFields` в трёх проходах `CharacterSheetLive` (первый — от баз `CharacterLiveBases`); `CharacterSheetFormulaContext` отдаёт строки/итоги в `FormulaContext`; `CharacterSaveAssembly` переносит stored-`states` из `previousSheet`; `withoutProjection` вырезает проекцию в `CharacterRepository`/`GameNpcRepository`, `findMismatch`/`backfillStatus` её игнорируют. Гранты: `AbilityGrant::isPermanent`, `CharacterDonorGrants::activeForLevel` (нижний блок только при `permanent`), используется читателями грантов и resistance. Тесты: `StateEffectiveFieldsTest`, `StateDeclineGroupTest`, `CharacterStateParametersTest`, `CharacterLiveComputeTest::testStateFieldsAreComputedOnLiveSheet`, `CharacterFormulaContextTest::testStateFieldsAreExposed`. `composer stan`, `test:unit` (1397), `cs-check` — зелёные. Дальше — TS-типы проекции и PHP-конвейер тиков (шаг 3). |
| 2026-11-23 | Шаг 2, продолжение: `CharacterSave::savedView` отдаёт пересчитанный лист (`Character::fromRecord`) с `stateFields`; `GameNpcDocument::sameDocument`/`withSheetCheck` сравнивают версию без проекции, чтобы вычисленный кэш не делал NPC вечно изменённым. `composer stan`, `test:unit` (1399), `phpcs` по затронутым файлам — зелёные. |
| 2026-11-23 | Шаг 2, проекция для читателей: `StateEffectiveFields::listRows` отдаёт эффективные строки пассивным эффектам; `CharacterStateDeltas` и лимиты ресурсов читают `stateFields` (подавленные строки пропускаются), поэтому `per_unit` остальных эффектов идёт по effective-значению, а `state_modify` — по raw. `CharacterActualStateRows::appendOne` больше не удаляет подавленные/младшие decline-строки: подавление и упадок — проекция, явные снятия остаются за `GameStateDecline`/`state_value_step`. `testSuppressorKeepsSuppressedRow`. `stan`, `test:unit` (1399), `phpcs` — зелёные. |
| 2026-11-23 | Шаг 3, PHP-конвейер тиков: `GameTurnTickStates` выполняет `state_add`, `state_raise`, `state_value_step`, `parameter_check`, `state_check` по `StateTickGraph`, затем `damage_over_time`; `StateWorkingCopy` после каждой операции пересобирает `stateFields` по зафиксированному `StateFieldPlan` (формулы `state_modify` не пересчитываются). `StateEffectiveFields::capture`/`reapply`, `StateFieldPlan`, `StateWorkingCopy`, `GameTurnTickStatesTest`, `StateWorkingCopyTest`. `parameter_check` получил `difficulty` (по умолчанию 0), `GameCheckRoll::poolOf` читает `CheckSpec.roll_pool`; `GameStateScale` ранжирует исходы по `CheckOutcome.role`, `GameStateIncreaseChecks` сравнивает текущий ранг с верхним рангом группы, `GameStateCheck::rollOnSlice`/`planOnSlice` читают ревизию листа. `GameTurnTicks` вызывает новый конвейер, increase-проверки и DOT; `GameTurnEndSheet` разрешает срез по снимку участника, `GameTurnSnapshot` отдаёт `rulesRevision`/`spaceId`, NPC пересчитывается через `GameNpcSheetRefresh`, `GameStrikeSheets::project` принимает ревизию владельца. `GameActionPerformSteps`/`GameManualSheetActions` передают `preview['sheet']` и ревизию листа. Старый тиковый путь сохранён только как ветка для ревизий без тиков (ревизия 79): его удаление и перевод MySQL-фикстур — следующий подшаг вместе с публикацией ревизии 80. `composer stan`, `test:unit` (1404), `cs-check` — зелёные; полный гейт и MySQL-фикстуры не запускались. |
| 2026-11-24 | Шаги 5–7: UI-редактор (`StateParametersEditor`, `StateTicksEditor`, `StateTickEffectEditor`, `StateModifyEditor`, `CheckOutcomesEditor` с ролью, `CheckEditor.roll_pool`, `StateCard` без старых флагов, `GrantEditor` в новой форме `state_modify`); `RuleValidationService` отклоняет старые флаги, `damage_over_time` в `effects`, битые параметры/тики, второй `set`, `roll_pool` с характеристикой, разные роли одного кода и серверную проверку без пула; `FormulaValidationService` проверяет формулы тиков и `state_modify`; моки переведены на `ticks`/`parameters`/`roles`/`roll_pool` (`mockRules`, `mockChecks`, `mockSpellImport`, `mockCharacters`); `rule-system.md`/`game-system.md` обновлены. Dry-run `rule-migrate-80.php` — 18 `put`, без ошибок. |
| 2026-11-24 | Шаг 4 (TS-конвейер) закрыт: `StateEffectiveFieldsService` + `StateFieldModifiersService` (слияние `sum`/`max`, параметры, подавление/упадок из ролей, derived value, `state_modify` целей `value/period/damage/decay`, фиксированный план и `reapply`); `StateTickMathService` выполняет `state_add`/`state_raise`/`state_value_step`/`parameter_check`/`state_check`, затем DOT, по рабочей копии; `EndOfTurnDotsService.applyEndOfTurnTicks` — единственный конец хода (`BloodLossService` — тонкая обёртка, `DotTickMathService` — только арифметика); `CharacterStateValue` без `wound`/`poison`/`dotTurnsLeft`, с `parameters`/`sourceRuleCode`; `StateParametersService` — яд из параметров; `CheckRollService.poolSpec`/`rollPoolOf`, `InjuryRollService.maimSidecar`; `StateSpecQueryService` заменяет поиск по старым флагам; обзор/integrity/diff/HTTP/combat-панель читают `parameters` и `stateFields`; `ExhaustionCheckService` — роль исхода без `decline_*`. Тесты: `stateTickMathService`, `dotTickMathService`, `endOfTurnDotsService`, `woundInstance`, `exhaustionCheckService`, `combatCardModel`, `characterDiff`, `membershipDiff`, overview/integrity/http. `vue-tsc`, ESLint, `vitest run` (3151) — зелёные. |
| 2026-11-24 | Шаг 3, срез владельца в спелл-пайплайне: `GameSpellCastFacts::participant`/`target` считают лист срезом его строки и несут `owner` в `GameSpellCastPrepared`; `GameSpellTouchFacts` берёт срез снимка; `GameCardAvailability::document` пересчитывает лист актора его ревизией, карточка остаётся на ревизии игры; `GameSpellChainDamage`/`GameSpellDeviationBurst`/`GameSpellCastDamage` передают срез владельца в `splitInjury`/`enduranceOf`/`effects`. «Без сознания» и верхний исход упадка читаются `GameStateScale::effectiveCodes`/`hasRole`/`topCode` из `StateDeclineGroup`, `GameStrikeHitCheck::isUnconscious` принимает срез листа, `GameStrikeConsequenceStates::single('unconscious')` берёт верхний исход. `willCheckCode`/`GameStateIncreaseRule::linkedCheck` читают только `increase_check_code`. `composer stan`, `test:unit` (1404), `phpunit -c phpunit-db.xml.dist` (725) — зелёные. |
| 2026-11-24 | Шаг 3, PHP-остаток: `state_modify decay` с `operation: set` (узел decay целиком, clamp ≥ 0); `CharacterRuntimeStates` только добавляет runtime-строки (без слияния/подавления), агрегация — в `StateEffectiveFields`; `state_modify damage` для `damage.kind: value` читает effective `value`; строка чата прироста — «имя: +N»; несспековая фаза остатка удаляет только строки базового листа и идёт до DOT; `GameStrikeConsequenceEffects` создаёт рану через `parameters` (только объявленные карточкой коды), `maim` больше не передаёт число кубов (пул — `roll_pool`), `GameSpellDeviation` recognises deviation по `number` + `state_value_step`, а не по флагу; срез владельца в `GameStrikeResolutionDamage` (`snapshot` отдаёт `rulesRevision`/`spaceId`). Миграция: `tools/rule-migrate-80.php` (states/checks/гранты `state_code/amount`), dry-run на ревизии 79 чист (`RuleRevisionSpecGuard`), `--show` для просмотра результата. Фикстуры MySQL переведены на `ticks`/`parameters`/`roles`/`roll_pool`: `phpunit -c phpunit-db.xml.dist` — 720 тестов зелёные; `composer stan`/`test:unit`/`cs-check` — зелёные. Осталось до включения ревизии 80: удаление `GameTurnTickWound/Blood/Dot` и переходной ветки `GameTurnTicks`, публикация ревизии 80 и миграция БД (по подтверждению), срез владельца в спелл-пайплайне, TS-движок тиков и UI-редактор. |
| 2026-11-24 | Ревизия 80 опубликована (`rule-migrate-80.php --commit`, пространство 13): 18 `put`, 758 `keep`; composition проходит `RuleRevisionSpecGuard`. Удалён старый тиковый путь: `GameTurnTickWound`/`GameTurnTickBlood`/`GameTurnTickDot`, переходная ветка и `hasTicks` в `GameTurnTicks`, `GameTurnSheetStates::isWound`, фазы `woundPhase`/`dotPhase`/`deviationPhase`/`resourcePhase`; заводские зависимости `GameStrikeHttpFactory` сокращены. Мёртвые после удаления `GameStrikeConsequences::willForDelta`/`maimRoll`, `GameStrikeConsequenceWill::legacyOutcomeCode`/`legacyCode`/`legacyMatches` (исход только по `outcomes`/`role`) и `Mechanic/Interface/IBloodClotting`/`Handler/BloodClottingHandler` (регистрация убрана). Ранги упадка больше не читаются из флагов: удалены `GameStateScale::rank`/`currentByRank`, `GameStateDecline::rank`; `codes`/`current`/`rankOf`/`rankInCheck`/`topRank`/`hasRole` работают через `StateDeclineGroup` по `role`, `GameStateDecline::codes` отдаёт только роли, `current` — только при непустых `outcomes`, `currentByOutcome` читает effective-коды; `knockoutEffect` не падает на `single('unconscious')`. Карточка `rule-blood-clotting` остаётся описательной: её payload `blood_clotting` и строка каталога механик сохранены ради читаемости ревизии 80, PHP-хендлер не регистрируется. `composer stan`, `cs-check`, `test:unit` (1404) — зелёные; прогон MySQL — отдельной полосой. |
| 2026-11-24 | Багфиксы ручной игры: вклады лимита ресурса схлопываются по источнику (`SourceDeltas`: сильнейший бонус + сильнейший штраф, без источника — отдельные), поэтому два увечья дают один `−4`, а не `−5`; `state_raise` больше не пишет цель, а даёт ей производную строку `sourceRuleCode` в `stateFields` — вклад крови виден отдельно и снимается уменьшением крови; для проверки увечья добавлен `StateSpec.check_difficulty_size`, значение задаётся карточкой (`maim: -1`), а не кодом. |
