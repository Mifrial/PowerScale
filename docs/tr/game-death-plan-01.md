# Смерть и смертельные увечья — план реализации

**Статус:** ~В РАБОТЕ~, 2026-12-17 — ревизия 135 (чувства у смерти и потери
сознания) опубликована; осталась ручная проверка сценария смерти.
**Реализация:** ~PHP~, ~VUE~, ~МОК~.
**Опираться на:** ~PHP~ (`Game/Service/GameStrikeConsequenceRules.php`,
`Game/Service/GameStrikeConsequenceEffects.php`,
`Game/Service/GameTurnTicks.php`,
`Game/Service/GameTurnTickStates.php`,
`Game/Service/GameStrikeSheetWrites.php`,
`Character/Service/CharacterActualStateRows.php`,
`Character/Service/Sheet/StateEffectiveFields.php`,
`Rule/Dto/Spec/StateSpec.php`, `Rule/Dto/Spec/MaimThresholds.php`,
`Rule/Spec/RootSpecs.php`, `Rule/Spec/MaimThresholdsSpec.php`,
[`php-coding-standards.md`](php-coding-standards.md)).
~НЕ ОСНОВА~: работающий `lethal_sixes` как единственное правило смерти,
мок-таблицы и реализация фронта как контракт.

**Концепт:** [`game-death-concept.md`](game-death-concept.md).
Формулы, шансы и отклонённые варианты — там; здесь только посадка в код.

**Ревизия после проверки:** 2026-12-13 — учтены блокеры ревью; ключевые
решения — в §0.1.

Связанные документы:

- [`game-system.md`](game-system.md) — конец хода, удары, состояния;
- [`rule-system.md`](rule-system.md) — `StateSpec`, проверки, `check_*`;
- [`rule-content-plan-04-knowledge.md`](rule-content-plan-04-knowledge.md) —
  канон увечья и кровопотери;
- [`rule-content-plan-06-wounds.md`](rule-content-plan-06-wounds.md) — раны,
  кровотечение, свёртывание;
- [`state-model-plan-01-universal-states.md`](state-model-plan-01-universal-states.md) —
  sidecar строки состояния;
- [`game-plan-32.md`](game-plan-32.md) — конец хода и проверка увечья.

## 0. Границы

Входит:

- новая формула силы увечья `Y = min(F, C)`;
- летальность по величине провала `F >= 8`;
- проверка `check-death` и состояние-маркер `dead`;
- немедленная проверка смерти при летальном увечье;
- проверка смерти в конце хода, пока на листе есть летальная рана;
- `sheet.dead`, гейты действий и отображение;
- списки персонажей и НПС с фильтром `lifeStatus`;
- ревизия 131 с карточками `check-death` и `dead`;
- паритет моков и фронтового расчёта увечья.

Не входит (отдельные слои):

- лут с трупов, инвентарь мёртвого, выбор получателя лута;
- автоматический пропуск хода мёртвого и снятие active spells/effects;
- отдельная ветка медицины (перевязка/хирургия, снижение `Y`, снятие срока);
- переливание крови и окно после обескровливания;
- баланс длительности лечения при больших `Y`;
- `lethalFloor`, критическое попадание как отдельный флаг.

### 0.1. Решения после проверки

- `sheet.dead` пишется **только при `true`** и снимается, когда смерти нет.
  Иначе `dead: false` у всех живых листов ломает `GameCharacterDiff`,
  снапшоты `approved_character_version` и pack compatibility.
- Тики **не бросают смерть**. `GameTurnTickStates` только считает `Y` и
  `lethal` через `maimOutcome`; DOT-увечье пишется с `immediateDeath = false`;
  единственная проверка за ход — в `GameTurnTicks::endOfTurn()`. Иначе
  кровопотеря в конце хода даёт два броска подряд.
- `GameLethalWounds::endOfTurn()` возвращает отдельный флаг `dead`; refill
  пропускается и при смерти в этом ходу, и если персонаж был мёртв до него.
- Все поиски карточек в `GameLethalWounds` — опциональные. Хук конца хода
  работает для всех ревизий, поэтому `single('maim')`/`single('death')` не
  должны бросать исключение на мире без этих карточек.
- Гейт мёртвого в `GameCardAvailability` стоит **до** ранних return’ов
  `processStep` и `recorded`; шаги процессов дополнительно проверяются в
  `GameActionPerformSteps`.
- Фронтовый `InjuryRollService` считает `rating` через общий размерный
  `checkSuccessRating` с трудностью `{C|-1}`, а не вычитанием в размере `0`.
- `GameCharacterRecord`, `GameCharacterReview::decorate` и фронтовые парсеры
  получают `dead` вместе с остальными путями `detail()`.
- Редактор состояний сохраняет `death`, `death_check_code` и
  `lethal_failure`; без этого любая правка карточки через UI стирает новые
  поля.
- Death-тесты используют отдельный мир/ревизию; старые ожидания
  `strength = -rating` обновляются.
- Летальные строки ищутся по **сырым** `sheet.states`, а не по
  `stateFields`: при `aggregation: max` проекция сливает строки `maim` и
  оставляет sidecar только первой, поэтому `Y` и `lethal` могут разойтись.
- Сцена берёт `dead` из `version.states` по `DEAD_STATE_CODE` (как
  `unconscious`), а не из нового поля `CharacterVersion`: `versionOf` и
  мок-материализация иначе теряют признак.
- Фронтовый `rating` повторяет особое сворачивание нулевых успехов:
  `0` успехов в размере `0` против трудности `{C|-1}` — это `1 − C`, а не
  `−C`.
- При смерти конец хода не восстанавливает ни ОД, ни токены концентрации:
  `GameTurnEndSheet` добавляет `refillCheckTokenResources` мимо
  `GameTurnTicks`.

## 1. Что уже есть

- Увечье: `GameStrikeConsequenceEffects::maimEffect()`.
  `C = max(delta_истощения, intdiv(сила_раны, 2)) + getInjuryExtra(hooks, success)`,
  бросок `check-injury` с `check_difficulty_size`, `rating = успехи - C`,
  `strength = -rating` при провале.
- Флаги: `GameStrikeConsequenceRules::maimFlags($roll, $thresholds)`.
  `lethal` сейчас по шестёркам, `permanent`/`disfiguring` — по граням.
- Sidecar: `maimSidecar($strength, $flags)`, срок лечения по силе.
- Тики: `GameTurnTickStates::stateCheck()` пишет `maim` из `state_check`
  (`write: failure`, значение = `-rating`) и sidecar без флагов.
- Конец хода: `GameTurnTicks::build()` — state-тики, прирост, убыль, DOT,
  остаток повреждений, refill. `GameTurnEndSheet::apply()` пишет операции.
- Лист: `CharacterActualStateRows` пишет строки `states`; `StateEffectiveFields`
  строит `stateFields`; `CharacterSheetLive::compute()` дописывает `sheet.active`.
- Списки НПС: `GameNpcList` уже читает `GameNpcRecord` с `version` и фильтрует
  допуск в `takeAdmitted()` до пагинации; `GameNpcFolderCounts` идёт по тем же
  строкам.
- Ревизия 130 опубликована, `blood-loss.value_max = 100`.
- `GameCharacterDiff` сравнивает `sheet` целиком; новое поле в листе у живых
  персонажей меняет `reviewState` и pack compatibility.
- `StateEditor.vue` перечисляет поля `StateSpec` вручную; без правки он
  выбрасывает незнакомые ключи при сохранении.
- `GameEndOfTurnMysqlTest` собирает собственный мир с ресурсом `ap` и
  карточкой `maim` без `death_check_code`; death-тесты требуют отдельной
  карточки `dead`/`check-death` и отдельного мира.

## 2. Порядок работ

1. Модель правил: `death`, `death_check_code`, `lethal_failure`.
2. Расчёт увечья: `Y`, `lethal` по `F`, sidecar; тот же расчёт в тиках.
3. `GameLethalWounds`: немедленная проверка удара и проверка конца хода.
4. `sheet.dead` и гейты действий, включая шаги процессов.
5. Ревизия 131 и переключение игры.
6. Списки, фильтры (включая счётчики папок), парсеры и отображение.
7. Моки, фронтовый паритет и редактор состояний.
8. Самопроверка, тестовые миры, документация, ручная проверка.

Пункты 1–4 не запускают смерть на старых ревизиях: она включается только
карточкой `maim.death_check_code`, которой до 131 нет. Поведение меняют две
вещи: сила увечья теперь `Y = min(F, C)` и тиковые раны тоже получают флаг
`lethal` (по старому `lethal_sixes`, если `lethal_failure` не задан). Без кода
проверки смерти этот флаг ни на что не влияет, кроме отображения.

Тики не бросают смерть сами: `GameTurnTickStates` только помечает рану
летальной. Один бросок за ход делает `GameTurnTicks::endOfTurn()` после DOT и
остатка повреждений. Это закрывает и удвоение бросков при кровопотере, и
refill после смерти.

## 3. Модель правил

### 3.1. `StateSpec`

`www/mifrial/modules/Roleplay/Rule/Dto/Spec/StateSpec.php`:

- новые параметры конструктора в конце, чтобы не ломать позиционные вызовы:
  - `private readonly bool $death = false`;
  - `private readonly ?string $deathCheckCode = null`.
- геттеры:
  - `isDeath(): bool`;
  - `getDeathCheckCode(): ?string`.
- PHPDoc: `$death` — маркер «мёртв»; `$deathCheckCode` — проверка смерти
  строки увечья, `null` — проверок нет (ревизии до 131).

`www/mifrial/modules/Roleplay/Rule/Spec/RootSpecs.php`, `state()`:

```php
SpecShape::bool($document, 'death'),
SpecShape::optionalString($document, 'death_check_code'),
```

Добавить в конец позиционного списка: после `StateTicks::byCode($document)`.
Порядок аргументов конструктора и вызова должен совпадать.

### 3.2. `MaimThresholds`

`www/mifrial/modules/Roleplay/Rule/Dto/Spec/MaimThresholds.php`:

- константа `public const LETHAL_FAILURE = 'lethal_failure';`
- новый параметр `?int $lethalFailure = null` в конце конструктора;
- `getLethalFailure(): ?int`;
- `defaults()` — `lethalFailure = null` (старое поведение);
- `with()` — переносит `lethalFailure` без изменений; сдвиги по
  `lethal_failure` не применяются: `names()` остаётся списком граней, чтобы
  гранты `InjuryThresholdAdjustGrant` не получили новую ось;
- `toArray()` — добавляет `lethal_failure`, только если он не `null`, чтобы
  старые ожидания `MaimThresholds::defaults()->toArray()` не менялись.

`www/mifrial/modules/Roleplay/Rule/Spec/MaimThresholdsSpec.php`:

```php
SpecShape::optionalInt($row, MaimThresholds::LETHAL_FAILURE)
```

со значением по умолчанию `null`. Если ключ задан, значение должно быть
`>= 1`: `0`/отрицательное превращает любое увечье в смертельное и это
контентная ошибка.

`www/mifrial/modules/Roleplay/Character/Service/Sheet/Spec/CharacterMaimThresholds.php`
не меняется: он применяет гранты через `MaimThresholds::with()`, а `with()`
после правки переносит `lethalFailure` без изменений.

### 3.3. Ссылки спеки

`www/mifrial/modules/Roleplay/RuleSpace/Service/StateSpecReferences.php`:

- в сбор `$checks` для состояния добавить `getDeathCheckCode()` рядом с
  `increase_check_code` и `check_code`; иначе `check-death` не проверится на
  разрешимость пула;
- явно проверять, что `death_check_code` существует в составе и имеет тип
  `check`. `serverPoolMessages()` пропускает отсутствующий код
  (`if (!isset($specs[$checkCode])) continue;`), поэтому одной проверки пула
  мало;
- `death_check_code` допустим только у состояния с `maim: true`; иначе
  контентная ошибка (иначе поле можно повесить на любое состояние и оно
  никогда не сработает);
- если хотя бы у одного состояния задан `death_check_code`, в составе должно
  быть ровно одно состояние с `death: true`. Иначе `GameLethalWounds` не сможет
  записать смерть;
- состояние с `death: true` не должно перечислять себя в
  `suppressed_state_codes` и не должно подавляться другими состояниями:
  смерть не лечится подавлением.

### 3.4. Тесты модели

- `modules/Roleplay/Rule/tests/StateSpecTest.php`:
  разбор `death: true`, `death_check_code`, отсутствие полей;
  `maim_thresholds.lethal_failure`, `toArray()` без `null`.
- новый `modules/Roleplay/Rule/tests/MaimThresholdsTest.php`:
  `defaults()->getLethalFailure() === null`; `with()` сохраняет порог;
  `toArray()` содержит ключ только при значении.
- `StateSpecReferences` — тест на отсутствующий `death_check_code` и на
  `death_check_code` без `death`-состояния.

## 4. Расчёт увечья

### 4.1. `GameStrikeConsequenceRules`

`www/mifrial/modules/Roleplay/Game/Service/GameStrikeConsequenceRules.php`:

- новый чистый метод:

```php
public function maimStrength(int $failure, int $difficulty): int
{
    return min(max(0, $failure), max(0, $difficulty));
}
```

- `maimFlags()` получает величину провала:

```php
public function maimFlags(array $roll, MaimThresholds $thresholds, int $failure = 0): array
```

`lethal`:

```php
$lethalFailure = $thresholds->getLethalFailure();
'lethal' => $lethalFailure !== null
    ? $failure >= $lethalFailure
    : $sixes >= $thresholds->getLethalSixes(),
```

`permanent`/`disfiguring` — без изменений.

- новый метод сборки исхода (чтобы им пользовались и удар, и тики):

```php
/**
 * @return array{
 *     strength: int,
 *     flags: array{permanent: bool, lethal: bool, disfiguring: bool},
 *     sidecar: array<string, mixed>
 * }
 */
public function maimOutcome(
    CharacterRuleSlice $slice,
    array $sheet,
    string $maimCode,
    array $roll,
    int $difficulty,
): array
```

Внутри:

1. `$rating = is_int($roll['rating'] ?? null) ? $roll['rating'] : 0;`
2. `$failure = $rating < 0 ? -$rating : 0;`
3. `$strength = $this->maimStrength($failure, $difficulty);`
4. `$thresholds = (new CharacterMaimThresholds())->resolve($slice, $sheet, $this->states->spec($slice, $maimCode)->getMaimThresholds());`
5. `$flags = $strength > 0 ? $this->maimFlags($roll, $thresholds, $failure) : все false;`
6. `$sidecar = $this->maimSidecar($strength, $flags);`

`$difficulty` и `$rating` должны быть в одном масштабе: боевое увечье
считается с `check_difficulty_size: -1`, тик крови — в размере `0`.
`maimOutcome()` не пересчитывает размеры, он доверяет вызывающему. Это
зафиксировать в PHPDoc: для крови `C = 64`, `Y` будет 56–64, а не «≈56» из
концепта.

Конструктор получает `CharacterMaimThresholds`; в
`GameStrikeRuleWiring::consequenceRules()` и `effects()` передать
`new CharacterMaimThresholds()`.

### 4.2. `GameStrikeConsequenceEffects::maimEffect`

Алгоритм:

1. Если цель уже мертва (`$sheet['dead'] === true` или
   `states->has($slice, $sheet, 'death')`) — вернуть пустые операции и `null`,
   без броска увечья, Воли и смерти.
2. `$difficulty` — существующая формула `C`.
3. `$maim = $this->will->maim(...)` — бросок `check-injury`.
4. `$outcome = $this->calc->maimOutcome($slice, $sheet, $code, $maim, $difficulty)`.
5. `$strength = $outcome['strength']`; `$flags = $outcome['flags']`.
6. `$maim['injury']`:
   - `strength` — `Y`;
   - `rating` — сырой рейтинг;
   - `difficulty` — `C`;
   - `lethal`, `permanent`, `disfiguring`, `temporary`.
7. `putState maim` с `value = Y`, `maim = $outcome['sidecar']`, только при
   `Y > 0`.
8. Если `$flags['lethal']` и `$immediateDeath` и у карточки `maim` есть
   `death_check_code`:
   - `$maimSpec = $this->states->spec($slice, $code)`;
   - `$death = $this->lethalWounds->immediate($slice, $sheet, $maimSpec, $strength);`
   - `$maim['death'] = ['roll' => $death['roll'], 'died' => $death['died']];`
     только если `$death['roll'] !== null`; пустой результат не создаёт
     вложение «Проверка на смерть»;
   - операции смерти добавить после `putState maim`.
9. Вернуть операции, `maim`.

`maimEffect` получает `GameLethalWounds` в конструктор и новый флаг
`bool $immediateDeath = true`. Если `Y = 0`, смерть не проверяется: увечья нет
(это же закрывает `C = 0`).

Флаг нужен, потому что `GameTurnTickStates::damage()` (DOT) зовёт тот же
`GameStrikeConsequences::effects()`. Для DOT `immediateDeath = false`: рана
пишется, но смерть бросает только `GameTurnTicks::endOfTurn()`. Иначе один
конец хода даёт два броска — немедленный из DOT и проверку конца хода.
`GameStrikeConsequences::effects()` и `GameStrikeConsequenceEffects::build()`
получают этот флаг последним параметром со значением по умолчанию `true`;
`GameTurnTickStates::damage()` передаёт `false`.

Проверка мёртвой цели — страховка; основной гейт — `GameStrikeSingleRound`.
Дополнительно `GameStrikeConsequenceWill::will()`/`forDelta()` и
`GameStrikeConsequenceEffects::knockoutEffect()` не бросают для `dead`.

### 4.3. `GameStrikeConsequenceWill`

`maim()` остаётся броском `check-injury`:

- `checkCode` из `maim.check_code`, fallback `check-injury`;
- сложность `{C|check_difficulty_size}`;
- преимущества от `injury_efficiency`.

Не менять. Гейт мёртвого — в `maimEffect`/`GameStrikeSingleRound`, а не здесь.
В `will()` и `forDelta()` добавить ранний пустой результат, если на листе есть
`death`; иначе мёртвая цель всё равно бросает Волю до `maimEffect`.

### 4.4. Чат удара

`GameStrikeChat::getMaimPayload()` и `maimText()`:

- текст силы берётся из `injury.strength` (`Y`), а не из `-rating`;
- сигнатура `maimText($target, $strength, $permanent, $lethal)`: `permanent`
  остаётся, иначе потеряется текст постоянного увечья;
- добавляется признак летальности: «смертельное увечье с силой N»;
- в `details.injury` уже есть `strength`, `rating`, `difficulty`, `lethal`;
- `details.death` — `{roll, died}` из `maim.death`, если проверка была.

Серверный `details.death` должен доехать до фронта: `InjuryDetailsPayload.ts`
получает `death?: {roll, died}` (или типизированный эквивалент), а
`InjuryDetailsAttachment.vue` показывает строку «Проверка на смерть» и исход.
Без этого проверка в чате не отобразится.

`GameStrikeMaimPayloadTest::testMaimTextSign` обновить под `strength` (с
сохранением `permanent`), остальные кейсы — под `Y`; добавить кейс с
`details.death`.

### 4.5. Тики `state_check`

`GameTurnTickStates::stateCheck()`:

- `$value = checkValue(...)` остаётся сырым `F`;
- для цели `maim` вместо `maimSidecar($value)`:
  - `$outcome = $this->rules->maimOutcome($slice, $working->sheet(), $targetCode, $rolled, $difficulty);`
  - `$operation['value'] = $outcome['strength']`;
  - `$operation['maim'] = $outcome['sidecar']`;
  - если `$outcome['strength'] === 0` — операцию не писать (бросок в `rolls`
    остаётся);
  - если цель уже мертва — новую рану не писать, бросок оставить в `rolls`.
    Признак брать по `$working->fields()` и приватному `spec()` самого
    `GameTurnTickStates`: искать код, чья `StateSpec::isDeath()` истинна.
    Отдельная зависимость от `GameLethalWounds` не нужна.
- Смерть в тиках **не бросается**. Тик только помечает рану `lethal`;
  единственный бросок за ход делает `GameTurnTicks::endOfTurn()` после DOT и
  остатка повреждений.
- `GameTurnTickStates::damage()` (DOT) вызывает `consequences->effects(...)`
  с `immediateDeath = false`: иначе `maimEffect` бросит смерть из DOT, а затем
  `endOfTurn()` — второй раз.
- Для не-`maim` целей поведение не меняется.
- `GameTurnTickStates` **не** получает `GameLethalWounds`.

Это путь кровопотери: при 100 крови `C = 64` (проверка в размере `0`),
`F` большой, `Y` capped, `lethal` включается. Проверку смерти сделает
`endOfTurn()` в том же ходу, уже после тиков.

### 4.6. Тесты расчёта

- новый `modules/Roleplay/Game/tests/GameMaimOutcomeTest.php`:
  - `testStrengthCappedByDifficulty` — `C=8`, `F=20`, `Y=8`;
  - `testStrengthBelowDifficulty` — `C=12`, `F=3`, `Y=3`;
  - `testLethalByFailure` — `C=1`, `F=8`, `Y=1`, `lethal=true`;
  - `testLethalNotByStrength` — `C=20`, `F=7`, `Y=7`, `lethal=false`;
  - `testLethalFallbackToSixes` — без `lethal_failure`, три шестёрки;
  - `testNoInjuryAtZeroStrength` — `C=0`, провал, `Y=0`.
- `maimStrength()` и `maimFlags($failure)` тестируются напрямую (чистые
  методы); `maimOutcome()` требует реального `CharacterRuleSlice` и
  `GameStrikeConsequenceStates`, поэтому его кейсы — интеграционные или через
  существующие фикстуры, а не «без конструктора».
- `GameStrikeMaimThresholdsTest`:
  - `testLethalByFailureThreshold`;
  - `testLethalFallbackWithoutFailureField`;
  - существующие кейсы граней не менять.
- `GameStrikeMysqlTest` и `GameWideStrikeMysqlTest`: заменить ожидания
  `strength = -rating` на `min(-rating, difficulty)` (или точный `Y` кейса).
  Сейчас они зашиты в `GameStrikeMysqlTest.php:9864` и
  `GameWideStrikeMysqlTest.php:651`.

## 5. `GameLethalWounds`

Новый сервис
`www/mifrial/modules/Roleplay/Game/Service/GameLethalWounds.php`.

Зависимости:

- `GameCheckRoll $checks`;
- `GameStrikeConsequenceStates $states`.

### 5.1. `immediate()`

```php
/**
 * @return array{roll: array<string, mixed>|null, died: bool, operations: list<array<string, mixed>>}
 */
public function immediate(
    CharacterRuleSlice $slice,
    array $sheet,
    StateSpec $maimSpec,
    int $strength,
): array
```

- `$code = $maimSpec->getDeathCheckCode();`
- `null`/`''` — пустой результат (этот ранний выход не трогает `$states`, поэтому
  `testImmediateWithoutDeathCheckCode` работает без конструктора);
- если `$this->isDead($slice, $sheet)` — пустой результат;
- код состояния смерти — опционально: `$deathCode = $this->states->optionalSingle($slice, 'death')`;
  `null` — пустой результат (контентная проверка должна была это поймать);
- бросок:

```php
$roll = $this->checks->throwWithDifficulty(
    $slice->getSpaceId(),
    $slice->getRevision(),
    $code,
    $sheet,
    ['base' => $strength, 'size' => -1],
);
$roll['label'] = $slice->findLive($code)?->getName() ?? 'Проверка на смерть';
```

- `$died = ($roll['success'] ?? false) !== true;`
- операция при смерти: `['kind' => 'putState', 'stateRuleCode' => $deathCode]`;
- вернуть бросок, флаг и операции.

`difficulty_input` у `check-death` может быть `none`: `throwWithDifficulty()`
передаёт трудность как `forced`, и `GameCheckRoll::difficulty()` её не
перетирает. Это не ошибка, чинить на `ask` не нужно.

### 5.2. `endOfTurn()`

```php
/**
 * @return array{
 *     roll: array<string, mixed>|null,
 *     died: bool,
 *     dead: bool,
 *     strength: int|null,
 *     operations: list<array<string, mixed>>
 * }
 */
public function endOfTurn(CharacterRuleSlice $slice, array $sheet): array
```

- если `$this->isDead($slice, $sheet)` — вернуть
  `['roll' => null, 'died' => false, 'dead' => true, 'strength' => null, 'operations' => []]`;
- `$wound = $this->lethalWound($slice, $sheet);`
- `null` — вернуть пустой результат с `dead => false`;
- карточка увечья — по коду найденной строки:
  `$maimSpec = $slice->findLive($wound['code'])?->getSpec();` — не `single('maim')`,
  иначе миры без карточки упадут;
- `$maimSpec instanceof StateSpec && $maimSpec->isMaim()` иначе — пустой результат;
- `$code = $maimSpec->getDeathCheckCode();` — `null`/`''` — пустой результат;
- `$deathCode = $this->states->optionalSingle($slice, 'death');` — `null` — пустой результат;
- бросок против `{strength|-1}`, `size = -1`;
- провал — `putState` состояния смерти;
- вернуть `died`, `dead => $died`, бросок, силу и операции.

### 5.3. `isDead()`, `lethalWound()` и `lethalStrength()`

Публичные чистые методы для тестов:

```php
public function isDead(CharacterRuleSlice $slice, array $sheet): bool

/** @return array{code: string, strength: int}|null */
public function lethalWound(CharacterRuleSlice $slice, array $sheet): ?array

public function lethalStrength(CharacterRuleSlice $slice, array $sheet): ?int
```

- `isDead()` — `$this->states->has($slice, $sheet, 'death')`;
- `lethalWound()` читает **сырые** `$sheet['states']`, а не
  `StateEffectiveFields::effectiveRows()`: при `aggregation: max` проекция
  сливает все строки `maim` в одну и сохраняет `maim` только первой строки.
  Сырые строки — единственный источник sidecar для каждой раны;
- если `sheet.stateFields` есть, строки кода, помеченного `suppressed`,
  пропускаются: подавленная рана не проверяется;
- только строки, чей `stateRuleCode` — `maim` с `isMaim()`;
- только `($row['maim']['lethal'] ?? false) === true`;
- `lethalWound()` берёт строку с максимальным `(int)$row['value']` и возвращает
  её `stateRuleCode` и силу; нет строк — `null`;
- `lethalStrength()` — тонкая обёртка над `lethalWound()` для тестов.

Оба `lethalWound()`/`lethalStrength()` не читают `$this->checks`; они не
зависят от `$this->states` (только от `$slice` и сырых строк) и проверяются
через `newInstanceWithoutConstructor()`. `isDead()` использует `$this->states`,
поэтому для него нужен реальный сервис.

### 5.4. Тесты

- новый `GameLethalWoundsTest`:
  - `testIsDeadFromState`;
  - `testIsDeadWithoutState`;
  - `testLethalStrengthTakesMax`;
  - `testLethalWoundKeepsCode`;
  - `testLethalStrengthIgnoresNonLethal`;
  - `testLethalStrengthWithoutRows`;
  - `testImmediateWithoutDeathCheckCode`;
  - `testEndOfTurnSkipsWhenDead` — возвращает `dead => true` и не бросает.
- `endOfTurn()` использует `$this->states`, поэтому для него нужен настоящий
  `GameStrikeConsequenceStates` или MySQL-кейс; `newInstanceWithoutConstructor()`
  здесь не подходит.
- `GameEndOfTurnMysqlTest` (MySQL, отдельный мир с `check-death`/`dead`):
  - строка `maim` с `value = 64` и `maim.lethal = true` → в `rolls` есть
    «Проверка на смерть», в операциях `dead`, ОД не refill;
  - после снятия `lethal` через `patchState` проверки нет;
  - без летальных строк проверки нет;
  - тик крови на 100 и летальный DOT дают ровно один бросок смерти за ход
    (DOT не бросает немедленную).

### 5.5. Конец хода

`GameTurnTicks::build()` в начале, до `buildState`:

```php
if ($this->lethalWounds->isDead($slice, $sheet)) {
    return ['operations' => [], 'rolls' => [], 'damage' => [], 'dead' => true];
}
```

После DOT и остатка повреждений:

```php
$lethal = $this->lethalWounds->endOfTurn($slice, $working->sheet());
if ($lethal['roll'] !== null) {
    $rolls[] = [
        'roll' => $lethal['roll'],
        'text' => 'Проверка на смерть',
        'verdict' => $lethal['died'] ? 'смерть' : 'выживает',
    ];
}
foreach ($lethal['operations'] as $operation) {
    $working->append([$operation]);
    $operations[] = $operation;
}

if (!$lethal['dead']) {
    foreach ($this->refillPhase($slice, $working->sheet()) as $operation) {
        $operations[] = $operation;
    }
}
```

`GameTurnTicks::build()` возвращает `dead` вместе с `operations`/`rolls`/
`damage`. `GameTurnEndSheet::apply()` читает этот флаг и не добавляет
`refillCheckTokenResources`, если персонаж мёртв: иначе смерть в конце хода
восстанавливает токены концентрации в обход `GameTurnTicks`. Тот же `dead`/
`died` возвращается наружу: `GameTurnEnd` один раз пишет в чат «X погибает от
смертельного увечья» через `GameTurnAnnounce` (только при смерти в этом ходу,
не для уже мёртвого).

Порядок: после DOT и остатка повреждений, до refill. Refill не добавляется,
если персонаж умер в этом ходу **или был мёртв до него** (`dead`, а не только
`died`). Если персонаж уже мёртв на входе, `build()` в самом начале возвращает
пустые операции, броски и урон — без `buildState`, DOT и Воли: конец хода
возможен, но новых эффектов нет.

`GameTurnTicks` получает `GameLethalWounds`; в
`GameStrikeHttpFactory::ticks()` передать из `GameStrikeRuleWiring` (публичный
`lethalWounds()`), а не собирать второй экземпляр. Тот же `lethalWounds()`
передаётся в `GameStrikeConsequenceEffects` из `GameStrikeRuleWiring::effects()`.


## 6. `sheet.dead` и гейты

### 6.1. Расчёт

`www/mifrial/modules/Roleplay/Character/Service/Sheet/CharacterSheetLive.php`:

- после `$sheet['active']`:

```php
if ($this->isDead($slice, $sheet)) {
    $sheet['dead'] = true;
} else {
    unset($sheet['dead']);
}
```

- приватный `isDead()`: `StateEffectiveFields::effectiveRows($sheet)`, для
  каждого кода `$slice->findLive($code)?->getSpec()` и `StateSpec::isDeath()`.
  Ошибки формы строк пробрасывать как `CharacterInvalidException`, как в
  остальных читателях листа.
- `dead` пишется **только когда он `true`**, и снимается при отсутствии
  состояния смерти. Иначе `dead: false` у всех живых листов меняет
  `GameCharacterDiff`, снапшоты `approved_character_version`, pack compatibility
  и точные ожидания тестов.
- `dead` — вычисляемое поле и попадает в сохранённый `sheet`, поэтому его
  видят NPC-строки и списки без повторного чтения спеки.

`GameStrikeConsequenceStates::matches()` — добавить `'death' =>
$spec->isDeath()`, чтобы `has($slice, $sheet, 'death')` работал. Там же
добавить `optionalSingle(string $flag): ?string`: ноль или больше одного
совпадения — `null`, без исключения. `single()` остаётся строгим.

### 6.2. Гейты

- `GameCardAvailability::assertAvailable()`: проверять `dead` **до** ранних
  return’ов `processStep` и `recorded`. Для этого `$document ??= $this->document(...)`
  и проверка должны стоять выше `if ($processStep)`, а не после него. Для NPC
  лист уже считается через `characterSheets->compute()`; для персонажа берётся
  сохранённый лист:
  `if (($sheet['dead'] ?? false) === true) { throw new GameInvalidException('Game action actor is dead'); }`.
  Если чтение листа для каждого шага процесса признано слишком дорогим,
  оставить ранний return, но тогда гейт обязан быть в `GameActionPerformSteps`
  (см. ниже).
- `GameActionPerformSteps`: при `processStep = true` `assertAvailable()` лист
  не читает. После `$document = $this->document->of(...)` добавить тот же
  гейт (или передавать документ в `assertAvailable`), иначе мёртвый выполняет
  шаги процессов.
- `GameStrikeHitCheck`: добавить `isDead(CharacterRuleSlice, array): bool`
  (`$this->scale->has($slice, $sheet, 'death')`). `isUnconscious()` не
  переименовывать: в `GameStrikeSingleRound::assertConscious()` сначала
  проверять `isDead` с отдельным сообщением, затем `isUnconscious` со старым
  сообщением. Иначе нельзя отличить «мёртв» от «без сознания».
- `GameStrikeSingleRound`: к проверке «защитник без сознания» добавить
  «защитник мёртв» **до** неё. Реакция `ignore` остаётся допустимой: мёртвого
  можно ударить, но он не защищается.
- `GameStrikeConsequenceWill::will()`/`forDelta()`: для `dead` — пустой
  результат, без броска Воли. `will()` при раннем выходе возвращает
  `roll: null`, `outcome: null`, поэтому PHPDoc и `GameStrikeConsequenceChat`
  должны допускать `null` (сейчас `will()` обещает `roll: array`).
- `GameStrikeConsequenceEffects::maimEffect()`: если цель `dead` — ранний
  пустой результат, без броска увечья и смерти (страховка; основной гейт —
  `SingleRound`). `knockoutEffect()` для `dead` тоже не бросает.
- `GameTurnTicks::build()`: если `dead` уже есть на входе — пустые операции,
  бросок и урон; конец хода не падает.
- `GameTurnEnd`: мёртвый завершает уже начатый ход; новых действий не
  получает через `GameCardAvailability`. Авто-пропуск — вне scope.

### 6.3. Тесты

- `CharacterActualStateTest`: `dead` как флаг, `sheet.dead = true` после
  `putState`; после `removeState` ключа `dead` **нет** (а не `false`).
  Живой лист не содержит `dead`.
- `GameCharacterDiffTest`: живой лист до и после вычисления остаётся
  канонически равным; смерть даёт diff.
- `GameCardAvailability`: мёртвый актор → `GameInvalidException`;
  отдельный кейс для `recorded` и `processStep`.
- `GameStrikeSingleRound`: удар по мёртвому → отказ; `ignore` по мёртвому
  проходит без защиты.
- `GameStrikeConsequenceWill`: `will()` и `forDelta()` для мёртвого не бросают
  и возвращают `roll => null`.
- `GameTurnTicks`: мёртвый на входе → нет тиков/DOT/refill; смерть в этом ходу
  не добавляет `refillCheckTokenResources`.

## 7. Ревизия 131

### 7.1. Миграция

Новый `www/mifrial/tools/rule-migrate-131.php` по образцу
`rule-migrate-130.php`:

- `--space`, `--from=130`, `--show=code`, `--commit`;
- `keep` для всех карточек, кроме трёх;
- `put` для `check-death`, `dead`, изменённого `maim`;
- `maim` не собирать с нуля: взять `$record->getSpecDocument()`, добавить
  `death_check_code` и `maim_thresholds.lethal_failure`, сохранить остальные
  ключи (`check_code`, `check_difficulty_size`, `effects`, `lethal_sixes`);
- `RuleRevisionSpecGuard::assertEntries()`, затем `commit`.

### 7.2. Карточка `check-death`

```json
{
  "type": "check",
  "name": "Проверка на смерть",
  "description": "Четыре кубика против силы смертельного увечья. Провал — смерть.",
  "roll_pool": { "dice_count": 4, "die_faces": 6, "size": 0 },
  "allowed_modes": "solo",
  "dialog_launch": false,
  "difficulty_input": { "kind": "none" },
  "attached_rule_codes": ["rule-6-and-1", "advantages"]
}
```

`parent_check_code` не нужен: `check-injury` — самостоятельный корень с теми
же `attached_rule_codes`. Родитель `check-simple` только добавляет лишнюю
цепочку и UI-семантику.

Размер сложности `-1` передаёт вызывающий: `{base: Y, size: -1}`.

### 7.3. Карточка `dead`

```json
{
  "value_type": "flag",
  "aggregation": "max",
  "death": true,
  "icon_code": "mdi-skull",
  "effects": [
    {
      "type": "resource_limit_set",
      "resource_code": "action-points",
      "value": 0
    }
  ]
}
```

Название — «Мёртв». Описание: «Персонаж мёртв. Действия недоступны; раны
остаются для истории и лута».

### 7.4. Патч `maim`

В spec карточки `maim`:

```json
{
  "death_check_code": "check-death",
  "maim_thresholds": {
    "lethal_sixes": 3,
    "lethal_failure": 8,
    "permanent_sixes": 2,
    "permanent_fives": 1,
    "disfiguring_sixes": 2,
    "disfiguring_fours": 1
  }
}
```

`lethal_sixes` **сохраняется**: при наличии `lethal_failure` он не читается,
но нужен старым ревизиям и откату. Миграция должна merge-ить пороги, а не
заменять объект целиком.

Описание карточки дополнить: «Провал на 8 и больше делает увечье смертельным;
проверка `check-death` решает смерть».

### 7.5. Публикация и проверка

1. `php tools/rule-migrate-131.php --from=130` — dry-run.
2. `php tools/rule-migrate-131.php --from=130 --commit`.
3. `--show=maim`, `--show=check-death`, `--show=dead` на новой ревизии.
4. Переключить живую игру на 131 (редактирование игры/`GamePatch` или
   прямой `UPDATE game SET rules_revision = 131`).
5. Прогнать один конец хода и убедиться, что старые строки увечья без
   `lethal` не запускают проверку.
6. Отдельно прогнать мир без `maim`/`dead`: конец хода не должен падать.

### 7.6. Тестовые миры

- Death-тесты не добавляют `death_check_code` в общий мир
  `GameEndOfTurnMysqlTest`: иначе существующий
  `testBloodCapGivesFinalInjuryAtCapDifficulty` (кровь 100) начнёт убивать
  героя и сломает ожидания.
- Для death-кейсов — отдельная ревизия/мир с `check-death`, `dead` и
  `maim.death_check_code`. Ресурс в тестовом мире — `ap`, поэтому `dead`
  должен ссылаться на `ap`, а не на production-код `action-points`.
- Летальная строка должна иметь `maim.lethal = true`; одного `value = 64`
  недостаточно.

## 8. Списки и отображение

### 8.1. НПС

- `GameNpcListItem` (`Service/GameNpcListItem.php`): новый
  `bool $dead = false` и `'dead' => $this->dead` в `toJson()`.
- `GameNpcList::itemsOf()`: `dead` из
  `($record->getVersion()['sheet']['dead'] ?? false) === true`.
- `GameNpcList::takeAdmitted()`: фильтр `lifeStatus` (`all|alive|dead`) до
  пагинации, рядом с допуском. Курсор и `nextCursor` не меняются.
- `GetGameNpcListInput`: `lifeStatus` (строка, по умолчанию `all`); валидацию
  на три значения делать в `GameNpcList::list()` рядом с `folderCodes`, а не
  в DTO.
- `GameNpcFolderCounts::countForGame()` и `add()`: тот же фильтр и те же
  счётчики. Обязательно добавить `lifeStatus` в `GetGameNpcFoldersInput`,
  `GameNpcFolderHttp::getFolders()` и фронтовый `GameNpcFolderCountFilter`.
  Валидацию `all|alive|dead` делать в `GameNpcList::list()` **и** в
  `GameNpcFolderHttp::getFolders()`; иначе счётчики папок разойдутся с
  отфильтрованным списком.
- `GameNpcView::detail()`: `dead` в JSON из `version.sheet.dead` (лист уже
  освежается `GameNpcSheetRefresh`). Скрытые секции `dead` не вырезают —
  `GameNpcVisibility::HIDDEN` его не трогает.
- Ожидания JSON списка/карточки NPC в тестах обновить на новый ключ `dead`.

Фильтр по `version.sheet.dead` дешёвый: `GameNpcList` уже читает `version`
для каждой строки, а `sheet.dead` посчитан и сохранён Character. Инвариант:
любая запись смерти идёт через `Character::fromDocument`/`CharacterSheetLive`,
поэтому сохранённый `dead` свежий. Если смерть поставили прямым SQL или
патчем без пересчёта, список отстанет до следующего пересчёта — это
зафиксировать в документации.

### 8.2. Персонажи

- `GameCharacterRecord`: поле `?bool $dead`, `withDead(bool)`,
  `getDead(): bool`.
- `fromNormalized()` передаёт `null` (значение считается декоратором);
  `withReviewState()` и `withAdmission()` создают `new self(...)`; в обоих
  нужно сохранить/передать `dead`, иначе поле теряется.
- `GameCharacterHttp::withReview()`: вместе с `reviewState` проставить
  `$record->withDead(($actual->getSheet()['dead'] ?? false) === true)`.
  `withDead()` применять последним, после `withAdmission()`.
- `GameCharacterReview::decorate()` (через него идут `submit`, `approve`,
  `leave`, `setBonus` и др.): тот же `withDead()` с `$actual`; иначе эти
  ответы вернут пустой `dead`.
- `GameCharacterViewAssembler::detail()`: `'dead' => $record->getDead()`.
  Либо `assertReviewed()` требует `dead !== null`, либо `getDead()` возвращает
  `?? false`; выбрать одно. Надёжнее — `?? false` и не требовать «посчитан»,
  чтобы не ломать редкие пути `detail()`.
- `game.getCharacterList` и фронтовый `membershipOfPhp()` отдают `dead` в
  каждой строке. Ожидания JSON в тестах ассемблера обновить.
- `GameCharacterDiff` не менять: `dead` появляется только у мёртвых, то есть
  как обычное изменение листа; живые листы остаются прежними.

### 8.3. Сцена

- `GameScenePieceStatus` (`Game/Dto/Scene/GameScenePieceStatus.ts`):
  `dead: boolean`.
- `Rule/Constant/State/STATE_CODES`: `DEAD_STATE_CODE = 'dead'`.
- `useGameSessionShell.ts`: `dead` из `version.states` по `DEAD_STATE_CODE`
  (как `UNCONSCIOUS_STATE_CODE`), а не из `version.dead` — такого поля нет ни
  в `CharacterVersion`, ни в ответе `game.getBattleSheets`;
  `if (points === null && !unconscious && !dead && electrocharge === 0) continue;`
  чтобы мёртвый без ОД не терялся.
- Подпись под фигурой считается в `useGameScenePlay.ts::actorCaptions`, а не
  в `GameSceneWorkspace`. Добавить ветку `dead` **раньше** `unconscious` и
  ОД: «Мёртв», серый тон, ОД 0. `SceneActorCaption` умеет только
  `text`/`alert`; для серого тона добавить признак (например `tone`) и
  поддержку в рендерере.
- Цвет/иконка токена — в сценовом рендерере (`SceneMannequin`/токен). У
  пользователя там незакоммиченные правки: не перезаписывать файл целиком,
  добавить минимальную ветку `dead` после согласования текущего состояния.

### 8.4. UI

- `CharactersTab.vue`: чип «Мёртв», приглушение строки, фильтр
  `lifeStatus` (панель фильтра сейчас клиентская — добавить поле).
- `NpcsTab.vue` + `FilterBar`: тот же фильтр; `countFilter()`,
  `visibleFolderCodes` и `dropHiddenActiveFolder` должны учитывать
  `lifeStatus`, иначе счётчики/папки считаются без него.
- `NpcSelectSlider.vue`: тот же фильтр и те же `countFilter()`/
  `visibleFolderCodes`/`dropHiddenActiveFolder`; иначе выбор НПС в диалогах
  расходится с вкладкой.
- `NpcCard.vue`, `SheetCard.vue`: бейдж у имени и строка состояния.
- `InjuryDetailsPayload.ts` + `InjuryDetailsAttachment.vue`: `details.death`
  и строка «Проверка на смерть»/исход.
- Мёртвого нельзя выбрать получателем лута/действия (минимальный гейт; лут —
  позже).

## 9. Моки и фронтовый паритет

- `draft-front_1.2ds/src/modules/Roleplay/Game/Service/InjuryRollService.ts`:
  - `rating` считать через `CheckSuccessRatingService.checkSuccessRating()`:
    успехи `{base: totalSuccesses, size: 0}`, трудность `{base: C, size: -1}`;
    вычитание `totalSuccesses - difficulty` в размере `0` не даёт паритета с
    бэкендом;
  - повторить особое сворачивание нулевых успехов бэкенда: при
    `totalSuccesses === 0` и размере успехов выше трудности передавать
    `{base: 1, size: -1}` (или эквивалентно прибавлять 1 к `rating`), иначе
    `0` успехов даёт `−C` вместо `1 − C`;
  - `check.difficulty` в результате тоже `{base: C, size: -1}`, чтобы UI и
    payload совпадали с бэкендом;
  - `const failure = passed ? 0 : -rating;`
  - `const strength = Math.min(failure, difficulty);`
  - `flagsOf(rolled.adjustedRolls, thresholds, failure)`;
  - `lethal = thresholds.lethal_failure != null ? failure >= thresholds.lethal_failure : sixes >= thresholds.lethal_sixes`;
  - `maimSidecar(strength, flags = {}, rng = Math.random)` — sidecar несёт
    `permanent`/`lethal`/`disfiguring`, не только срок; обновить вызовы
    `EndOfTurnDotsService` и тесты.
- `StateTickMathService`/`EndOfTurnDotsService`: тиковый `state_check` в моке
  тоже должен писать `Y = min(F, C)` и `maim.lethal`, а не сырой `F`:
  callback `maimSidecar` получает `strength` и флаги (или готовый outcome),
  иначе конец хода в моке не убьёт.
- `Rule/Service/RuleValidationService.ts`: добавить `death_check_code` в
  `serverChecks` и в `collect` ссылок состояния; проверить, что
  `death_check_code` указывает на `check`, а `death`-состояние одно.
- `Rule/Dto/State/MaimThresholds.ts`: `lethal_failure?: number`;
  `MAIM_THRESHOLD_KEYS` не расширять (это только грани); `MaimThresholdKey`
  оставить объединением пяти граней, а не `keyof MaimThresholds`, иначе
  `MAIM_THRESHOLD_DEFAULTS`/`MAIM_THRESHOLD_LABELS` перестанут собираться.
  Подпись/редактор — отдельно.
- `Rule/Dto/State/StateSpec.ts`: `death?: boolean`,
  `death_check_code?: string | null`.
- `Rule/Component/Editors/StateEditor.vue`: `stateFromSpec()` и `specToEmit()`
  сейчас перечисляют поля вручную. Добавить `death` и `death_check_code`,
  иначе сохранение карточки через UI стирает новые поля. `lethal_failure`
  проходит через `existing.maim_thresholds`, но его нужно показать в блоке
  порогов (не добавляя в `MAIM_THRESHOLD_KEYS`, если это ломает гранты).
- `Rule/Component/Cards/StateCard.vue`/`CheckCard.vue`: отображение новых
  полей, если карточка их показывает.
- `Rule/Mock/mockChecks.ts`: карточка `check-death` рядом с `check-injury`,
  константа `CHECK_DEATH_CODE`.
- `Rule/Mock/mockRules.ts`: состояние `dead` (`death: true`,
  `resource_limit_set`), `maim` с `death_check_code` и `lethal_failure: 8`.
- `Game/Dto/GameCharacterMembership.ts`, `GameNpcListItem.ts`,
  `Game/Dto/Scene/GameScenePieceStatus.ts`: `dead`.
- `Scene/Dto/SceneActorCaption.ts`: признак серого тона (например `tone`);
  `useGameScenePlay.ts::actorCaptions` — ветка `dead` с приоритетом.
- `GameNpcListQuery.ts`: `lifeStatus?: 'all' | 'alive' | 'dead'`.
- `GameNpcFolderCountFilter.ts`: тот же `lifeStatus`.
- `GameApi.ts`/`IGameApi.ts`: передать `lifeStatus` в `game.getNpcList` и
  `game.getNpcFolders`.
- `GameApi.npcListItemOf()` и `membershipOfPhp()`: читать `dead` из ответа;
  иначе серверное поле теряется.
- `GameNpcTagFilterService`: `toListQuery()` и `hasTextOrTags()`/счётчики
  должны учитывать `lifeStatus`.
- `InjuryDetailsPayload.ts` + `InjuryDetailsAttachment.vue`: `death` и его
  отображение.
- `InjuryRollService` тесты: `Y` capped, `lethal` по `F`, fallback по
  шестёркам, размерная трудность `-1`; `maimSidecar` от `Y`.
- Тесты списков: фильтр `lifeStatus`, счётчики папок, парсеры `dead`.

## 10. Документация

- `docs/tr/game-system.md`: раздел смерти — `Y`, `lethal`, `check-death`,
  `dead`, конец хода, гейты, списки, фильтр `lifeStatus`, сцена, чат.
- `docs/tr/rule-system.md`: `StateSpec.death`/`death_check_code`,
  `maim_thresholds.lethal_failure`, отличие `check-death` от `check-injury`.
- `docs/tr/game-death-concept.md`: добавить ссылку на этот план, статус
  оставить `~ПЛАН~` до реализации.
- `docs/tr/rule-content-plan-04-knowledge.md`: только ссылка на план смерти,
  канон увечья не переписывать.
- `composer docs-map`, `composer docs-check`.
- `composer maps`, `composer maps-check` — если добавлены новые сервисы и
  маршруты в карточках модулей.

## 11. Риски и решения

| Риск | Решение |
|---|---|
| `dead: false` у всех живых ломает diff/снапшоты | Писать `dead` только при `true`, снимать `unset`, когда смерти нет. Живой лист не меняется. |
| `lethal` теряется в `stateFields` | `maim` с `aggregation: max` сливает строки, sidecar остаётся только у первой. `GameLethalWounds` читает сырые `states`. |
| Сцена не видит смерть | `CharacterVersion.dead` не существует; брать `DEAD_STATE_CODE` из `version.states`, как `unconscious`. |
| Кровопотеря даёт два броска смерти за ход | Тики не бросают смерть; единственный бросок — `GameTurnTicks::endOfTurn()` после DOT. |
| DOT-увечье бросает смерть дважды | `GameTurnTickStates::damage()` передаёт `immediateDeath = false`; `maimEffect` пишет рану без немедленной проверки. |
| Refill после смерти в тиках | `endOfTurn()` возвращает `dead`, а не только `died`; refill пропускается и для уже мёртвого. Токены концентрации в `GameTurnEndSheet` тоже не восстанавливаются при `dead`. |
| `single('maim')`/`single('death')` падает на старом мире | Хук работает для всех ревизий: искать карточку по коду летальной строки, состояние смерти — опционально, без исключения. |
| Гейт мёртвого обходят шаги процессов | Проверять `dead` до ранних return’ов `processStep`/`recorded`; дублировать в `GameActionPerformSteps` после `document->of()`. |
| Фронт не совпадает по `Y`/`lethal` | Считать `rating` через `checkSuccessRating` с трудностью `{C|-1}` и повторить особое сворачивание нулевых успехов (`0` → `1−C`), иначе расхождение на нуле. |
| `GameCharacterRecord` теряет `dead` | Обновить `withReviewState`, `withAdmission`, `GameCharacterReview::decorate`; `withDead()` — последним. |
| Счётчики папок НПС расходятся с фильтром | Добавить `lifeStatus` в `GetGameNpcFoldersInput`, `GameNpcFolderHttp`, `GameNpcFolderCountFilter`, `GameApi.getNpcFolders`, `toListQuery`/`countFilter`. |
| Редактор состояний стирает новые поля | `StateEditor.vue` должен сохранять `death`, `death_check_code` и `lethal_failure`. |
| Сохранённый `dead` отстаёт | Инвариант: смерть пишется через пересчёт Character. Прямой SQL/патч без пересчёта виден только после следующего пересчёта. |
| Старые тесты ждут `strength = -rating` | Обновить `GameStrikeMysqlTest.php:9864`, `GameWideStrikeMysqlTest.php:651`; death-кейсы — в отдельном мире. |
| `GameEndOfTurnMysqlTest` кровь 100 начнёт убивать | Не добавлять `death_check_code` в общий мир; отдельная ревизия с `dead` на `ap`. |
| `F` тиков в размере `0`, боевой `F` — в `-1` | Зафиксировать в документации; для крови это неважно (100% смерть), для будущих тиков — отдельное решение. |
| Мёртвый бросает Волю/нокаут | Ранние пустые результаты в `GameStrikeConsequenceWill::will()`/`forDelta()` и `knockoutEffect()`. |
| Долгое лечение при `Y=10` | Не решается здесь; фиксируется как ветка медицины. |

## 12. Приёмка

- `Y` всегда `min(F, C)`; `lethal` только по `F >= 8` при `lethal_failure`.
- Старая ревизия без `death_check_code` не бросает смерть и не ставит `dead`;
  конец хода на мире без `maim`/`dead` не падает.
- Летальное увечье удара сразу бросает `check-death`; провал пишет `dead` в
  том же списке операций, что и `maim`.
- Конец хода: одна проверка по максимальному `Y` среди летальных ран; тики
  смерть не бросают; при смерти или уже мёртвом refill нет; после снятия
  `lethal` проверок нет. Летальные раны ищутся по сырым `states`, поэтому
  несколько строк `maim` не теряют флаг из-за `max`-проекции.
- `sheet.dead` есть у персонажа и NPC, но только у мёртвых; живой лист
  канонически равен прежнему. `dead` отдаётся в списках, карточке и сцене
  (сцена — по коду `dead` в `version.states`); фильтр `lifeStatus` работает до
  пагинации и в счётчиках папок.
- Мёртвый не объявляет действия (включая шаги процессов и `recorded`), не
  защищается, не получает новые раны и не бросает Волю.
- Ревизия 131 опубликована; `maim`, `check-death`, `dead` читаются
  `--show`; живая игра переключена; редактор не теряет новые поля.
- `composer stan`, `composer test:unit`, затронутые MySQL-тесты,
  `npx vitest run` по изменённым фронтовым файлам — зелёные.
- `composer docs-check` и `composer maps-check` — без ошибок.

## 13. Чек-лист

- [x] `StateSpec`: `death`, `death_check_code`.
- [x] `RootSpecs`: разбор полей.
- [x] `MaimThresholds`: `lethal_failure`, `with`, `toArray`.
- [x] `MaimThresholdsSpec`: разбор порога.
- [x] `StateSpecReferences`: существование `death_check_code`, `death_check_code`
      только у `maim`, ровно одно `death`-состояние.
- [x] `GameStrikeConsequenceRules`: `maimStrength`, `maimFlags($failure)`,
      `maimOutcome`.
- [x] `GameStrikeConsequenceEffects`: `Y`, sidecar, гейт мёртвого,
      немедленная смерть, флаг `immediateDeath` для DOT.
- [x] `GameStrikeConsequences::effects()` и
      `GameTurnTickStates::damage()`: передать `immediateDeath = false`.
- [x] `GameStrikeConsequenceWill`: мёртвый не бросает Волю; `will()` допускает
      `roll => null`.
- [x] `GameTurnTickStates`: только `maimOutcome`, без броска смерти.
- [x] `GameStrikeConsequenceStates`: `matches('death')`, `optionalSingle`.
- [x] `GameLethalWounds`: `immediate`, `endOfTurn` с `dead`, `isDead`,
      `lethalWound`, `lethalStrength`, опциональные поиски; `lethalWound`
      читает сырые `states`.
- [x] `GameTurnTicks`: один бросок за ход, `dead` в результате, пропуск refill
      по `dead`, пустой проход для уже мёртвого.
- [x] `GameTurnEndSheet`: не добавлять `refillCheckTokenResources` при `dead`.
- [x] `GameTurnEnd`/`GameTurnAnnounce`: сообщение о смерти при `died` в этом
      ходу.
- [x] `CharacterSheetLive`: `dead` только при `true`.
- [x] `GameCardAvailability` (до early return), `GameActionPerformSteps`,
      `GameStrikeHitCheck::isDead`, `GameStrikeSingleRound`: гейты.
- [x] `rule-migrate-131.php` (merge `maim_thresholds`, без `parent_check_code`)
      и публикация.
- [x] `GameNpcList`, `GameNpcFolderCounts`, `GameNpcFolderHttp`,
      `GameNpcListItem`, `GameNpcView`, `GetGameNpcListInput`,
      `GetGameNpcFoldersInput`.
- [x] `GameCharacterRecord` (все `new self`), `GameCharacterReview::decorate`,
      `GameCharacterHttp`, `GameCharacterViewAssembler`.
- [x] Фронтовые DTO, парсеры `GameApi`, вкладки, фильтр, счётчики, сцена,
      `SceneActorCaption`, `InjuryDetailsAttachment`.
- [x] `StateEditor.vue`: сохранение `death`/`death_check_code`.
- [x] `RuleValidationService`: `death_check_code` в `serverChecks`/`collect`,
      `death`-состояние.
- [x] Моки `InjuryRollService` (нулевые успехи, `Y`, `lethal`, sidecar),
      `mockChecks`, `mockRules`, `StateTickMathService`/`EndOfTurnDotsService`.
- [x] Тесты PHP и фронта; death-мир MySQL покрывает конец хода с одной проверкой;
      немедленная смерть в чате — `GameStrikeDeathChatTest`.
- [x] Немедленная проверка смерти в чате: отдельный бросок и строка итога;
      конец хода озвучивает `Проверка на смерть: смерть/выживает.`
- [x] Мёртвый может завершить свой ход карточкой Ожидания.
- [x] Документация и карты.

## 14. Состояние реализации

- Ревизия 131 опубликована в мире 13: `maim` получил `death_check_code` и
  `lethal_failure = 8`, добавлены `check-death` и `dead`; живая игра на 131.
- `composer stan`, `composer test:unit`, `GameEndOfTurnMysqlTest` (включая
  death-мир), `GameStrikeMysqlTest`, `GameWideStrikeMysqlTest`,
  `npx vue-tsc --noEmit` и точечные `npx vitest run` — зелёные.
- Немедленная проверка смерти выводится в чате броском и текстом
  `X погибает от смертельного увечья.` / `X выживает, несмотря на смертельное
  увечье.`; конец хода — броском в `rolls` и текстом проверки, затем
  сообщением о смерти.
- `GameEndOfTurnMysqlTest` содержит отдельный death-мир: одна проверка за ход,
  `dead`, без повторного броска у уже мёртвого. Гейт `GameCardAvailability`
  пропускает `wait`, чтобы мёртвый мог завершить ход.
- `CombatChatFoldService` включает проверку на смерть и исход в сводку
  свёртки удара/заклинания/хода и поднимает их до родительских свёрток;
  смерть получает тон `danger` (красный, иконка черепа), выживание —
  `highlighted`.
- `StateSpec.senses_disabled` выключает все чувства: `dead` и `unconscious`
  получили флаг в ревизии 135 (`rule-migrate-135.php`). Мёртвый и без сознания
  больше не раскрывают туман сцены и не дают Внимательность от чувств.
- В шкале инициативы у мёртвого вместо ОД, истощения и увечий показывается
  черепок (`CombatCardModelService.combatDead`).
