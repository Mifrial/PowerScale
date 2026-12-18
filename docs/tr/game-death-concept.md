# Смерть и смертельные увечья — концепт

**Статус:** ~ПЛАН~, 2026-12-13 — концепт согласован; план реализации пишется
следующим документом.

**Реализация:** ~PHP~, ~VUE~, ~МОК~.

**Опираться на:** ~PHP~ (`Game/Service/GameStrikeConsequenceRules.php`,
`Game/Service/GameStrikeConsequenceEffects.php`,
`Game/Service/GameTurnTicks.php`, `GameTurnTickStates.php`,
`Character/Service/CharacterActualStateRows.php`,
`Rule/Dto/Spec/StateSpec.php`, `Rule/Dto/Spec/MaimThresholds.php`,
`Rule/Spec/RootSpecs.php`, `Rule/Spec/MaimThresholdsSpec.php`,
[`php-coding-standards.md`](php-coding-standards.md)).
~НЕ ОСНОВА~: текущий `lethal_sixes` как правило смерти, старые таблицы
смертности, мок-таблицы и реализация фронта как контракт.

Связанные документы:

- [`game-system.md`](game-system.md) — конец хода, удары, состояния;
- [`rule-system.md`](rule-system.md) — `StateSpec`, проверки, `check_*`;
- [`rule-content-plan-06-wounds.md`](rule-content-plan-06-wounds.md) — раны,
  кровопотеря, свёртывание;
- [`state-model-plan-01-universal-states.md`](state-model-plan-01-universal-states.md) —
  универсальные состояния, sidecar, `stateFields`;
- [`game-plan-32.md`](game-plan-32.md) — проверка на увечье в конце хода.

**План реализации:** [`game-death-plan-01.md`](game-death-plan-01.md).

## 0. Решения

- **Смерть — не отдельный процесс с блокировкой, а маркер `dead`.** Увечье
  само по себе уже даёт `−Y` к ОД и `Y` помех. Отдельное `dying` с запретом
  действий не нужно: оно дублирует недееспособность и отнимает «последний ход».
- **Смертельность — свойство строки увечья, а не отдельного состояния.**
  В sidecar `maim` есть `lethal: true`; сама строка `maim` хранит силу `Y`.
- **`C` — сложность проверки на увечье.** Она же — **лимит силы увечья**:
  `Y = min(F, C)`, где `F` — величина провала проверки. Слабая атака не может
  родить многолетнюю рану, даже при катастрофическом броске.
- **Летальность — по величине провала `F >= 8`, а не по силе `Y` и не по
  шестёркам.** Шестёрки уже уменьшают успехи, то есть увеличивают `F`; отдельное
  условие по шестёркам — двойной счёт.
- **Проверка на смерть — 4к6 с правилом «6 и 1»** против `{Y|-1}`. Провал —
  смерть. Без `death_cap`: при `Y >= 17` проверка и так даёт 100%.
- **Проверка идёт сразу при получении летального увечья и затем в конце
  каждого хода**, пока на листе есть летальная рана. Одна проверка за ход по
  максимальному `Y` среди летальных ран; рана, созданная тиком в конце хода,
  проверяется этим же броском, без отдельного немедленного.
- **`dead` — флаговое состояние** (`death: true`) с лимитом ОД 0. Оно нужно
  для списков, фильтров, сцены, лута и явных гейтов действий.
- **Медицина работает со строкой увечья**: снимает `lethal` или саму рану.
  Пока `lethal` стоит, проверки продолжаются.

## 1. Термины

| Термин | Смысл |
|---|---|
| `C` | База сложности проверки на увечье, `{C|-1}`. Опасность атаки. |
| `F` | Величина провала проверки: `F = -rating`, если `rating < 0`. |
| `Y` | Сила полученного увечья: `Y = min(F, C)`. Это `value` строки `maim`. |
| `lethal` | Флаг sidecar `maim`: `F >= 8`. |
| `dead` | Флаг состояния «мёртв». Не является синонимом `lethal`. |

Проверка на увечье уже существует:

```text
C = max(delta_истощения, intdiv(сила_раны, 2)) + getInjuryExtra(hooks, success)
check-injury: 4к6, размер -1, правило «6 и 1»
rating = успехи - C
```

Если проверка провалена, `rating < 0`, `F = -rating`. Если проверка прошла,
увечья нет.

## 2. Новая формула увечья

```text
C     = сложность проверки на увечье
F     = -rating, если rating < 0
Y     = min(F, C)
lethal = F >= 8
```

Дальше `Y` — это сила строки `maim`:

- `−Y` к лимиту ОД;
- `Y` помех на попадание и проверки Силы/Ловкости и производных;
- срок лечения по существующей таблице `maimSidecar` (но от `Y`, не от `F`).

`F` остаётся только для:

- решения «летально/нет»;
- отображения сырого рейтинга проверки в чате.

Примеры:

| C | F | Y | lethal |
|---:|---:|---:|---|
| 1 | 3 | 1 | нет |
| 1 | 8 | 1 | да |
| 8 | 1 | 1 | нет |
| 8 | 8 | 8 | да |
| 16 | 20 | 16 | да |
| 64 | 56 | 56 | да |

Почему `Y = min(F, C)`:

- `C` — это опасность атаки. Слабая атака не должна давать рану сильнее
  собственной опасности.
- `F` — это реальный провал. Он даёт разброс: одно и то же `C` может дать
  разные `Y`.
- Катастрофический провал на слабой атаке даёт маленькую, но летальную рану.
  Это и есть «попали в сердце, но не повезло на кубах».

## 3. Летальность

```text
lethal = F >= 8
```

Порог включительный. При `C = 1` четыре шестёрки дают ровно `F = 8`; если
поставить строго `> 8`, слабая атака вообще не сможет дать летальное увечье.
Поэтому `>= 8`.

Вероятность летального исхода зависит от `C`:

| C | Шанс, что проверка даст `F >= 8` |
|---:|---:|
| 1 | 0,08% |
| 2–3 | 0,69% |
| 4–7 | 3,16% |
| 8 | 9,65% |
| 9 | 21,99% |
| 10 | 39,89% |
| 12 | 60,11% |
| 16 | 90,35% |
| 20 | 99,31% |
| 24+ | 100% |

Это шанс именно летального увечья за одну проверку, а не шанс смерти: смерть
решает отдельная проверка.

## 4. Проверка на смерть

Новая проверка `check-death`:

- 4к6;
- правило «6 и 1»;
- преимущества/помехи (например, от медицины);
- сложность `{Y|-1}`, размер `-1`;
- без `difficulty_input`; сложность всегда передаёт вызывающий;
- `dialog_launch: false`.

Формула:

```text
check-death: 4к6 против {Y|-1}
провал -> dead
```

Вероятность смерти за проверку:

| Y | Смерть за проверку |
|---:|---:|
| 1 | 9,65% |
| 2 | 22,0% |
| 3–4 | 39,9% |
| 5–6 | 60,1% |
| 7–8 | 78,0% |
| 9–10 | 90,4% |
| 11–12 | 96,8% |
| 13–14 | 99,3% |
| 15–16 | 99,9% |
| 17+ | 100% |

Кумулятивно:

- `Y=1`: 50% только к седьмой проверке; можно протянуть недели;
- `Y=2`: 50% за три проверки;
- `Y=4`: 64% за две;
- `Y=8`: 95% за две;
- `Y=12`: практически сразу;
- `Y=20`: смерть на месте.

Именно это даёт нужный разброс: маленькое летальное увечье убивает медленно и
оставляет время медицине, большое — быстро и почти безнадёжно.

## 5. Когда проверять

### 5.1. Сразу при получении

При летальном увечье:

1. Уже посчитаны `C`, `F`, `Y`.
2. Сразу бросается `check-death` против `{Y|-1}`.
3. Провал — в операции добавляется `putState dead`.
4. Успех — ничего не добавляется; строка `maim` остаётся с `lethal: true`.

Строка `maim` пишется в любом случае. Смерть — отдельная операция после неё.

Исключение — рана от периодического урона (`damage_over_time`): она попадает
в тот же конец хода, и немедленный бросок дал бы второй бросок за ход. Для
DOT `maimEffect` пишет рану без `check-death`; проверку делает `endOfTurn()`
(см. 5.2 и 9.2).

### 5.2. В конце хода

Пока на листе есть хотя бы одна строка `maim` с `maim.lethal === true`, в конце
хода носителя раны:

1. Из **сырых** строк `sheet.states` выбирается максимальное `value` (`Y`)
   среди строк `maim`, у которых `maim.lethal === true`. Проекция
   `stateFields` не подходит: при `aggregation: max` она сливает строки и
   оставляет sidecar только первой.
2. Один раз бросается `check-death` против `{maxY|-1}`.
3. Провал — `putState dead`.
4. Успех — ничего; проверка повторится в следующем ходу.

Одна проверка за ход, а не по одной на каждую рану: иначе стол заваливается
кубами, а результат всё равно определяется худшей раной.

Рана, созданная **тиком в этом же конце хода** (кровопотеря), проверяется
именно этим броском. Отдельного немедленного броска в тике нет, иначе один ход
даёт два броска подряд. «Сразу при получении» относится к удару/касту; для
тика конец хода и есть момент получения.

Порядок в конце хода:

- после state-тиков, проверок прироста, DOT и снятия остатка повреждений;
- до/после refill пула хода — не принципиально, но лучше до refill, чтобы
  смерть не давала восстановить ОД;
- в `GameTurnTicks::build`, после `buildDots` и `remainderOperations`, через
  отдельный сервис `GameLethalWounds`.

## 6. Реальные ситуации

| Ситуация | C | F | Y | Летально? | Смерть |
|---|---:|---:|---:|---|---|
| Слабая атака, обычный провал | 1 | 3 | 1 | нет | — |
| Слабая атака, 4 шестёрки | 1 | 8 | 1 | да | 9,65% за проверку, медленно |
| Опасная атака, почти успех | 8 | 1 | 1 | нет | — |
| Опасная атака, провал на 4 | 8 | 4 | 4 | нет | — |
| Опасная атака, провал на 8 | 8 | 8 | 8 | да | 78% за проверку |
| Очень опасная, провал на 20 | 16 | 20 | 16 | да | 99,9% |
| Смертельная катастрофа | 20 | 20 | 20 | да | 100% |
| Обескровливание | 64 | 56 | 56 | да | 100% |

Отдельно:

- **«Пронзили сердце»** — это `C=1`, `F=8`, `Y=1`: летально, но смерть
  медленная. Персонаж с `−1` ОД может успеть нанести последний удар и умереть
  через дни/недели.
- **«Размазали в кашу»** — `Y=20`: проверка против 20 даёт 100%, смерть сразу.
  `death_cap` не нужен.
- **Обескровливание** — `Y≈56`: смерть сразу. Переливание должно случиться
  **до** того, как кровь дойдёт до 100 и финальное увечье станет летальным.
  Отдельного окна после смертельного увечья в этой модели нет.

## 7. Рассмотренные и отклонённые варианты

- **`lethal = sixes >= 3 || strength >= 8`.** Отклонено: шестёрки уже входят
  в `F`/`Y`, это двойной счёт; при этом `D` по шестёркам разворачивает
  зависимость — сильная рана без шестёрок получает низкий шанс смерти, а слабая
  с шестёрками высокий.
- **`Y = C` всегда.** Отклонено: все увечья при одном `C` одинаковы; почти
  успех на опасной атаке даёт многолетнюю рану; «сердце» не выражается.
- **`death_cap`.** Отклонено: при `Y >= 17` проверка и так 100%; кап только
  создаёт иллюзию окна. Обескровливание — отдельный вопрос transfusion.
- **Отдельное состояние `dying` с блоком действий.** Отклонено: увечье уже
  даёт `−Y` ОД и помехи; отдельный блок дублирует недееспособность и отнимает
  последний ход.
- **`lethalFloor` от критического попадания.** Не вводим в этой итерации.
  Низкосильная летальная рана получается через низкий `C` и катастрофический
  `F`; если позже понадобится «прицельный удар в сердце» с высоким шансом
  смерти, это будет отдельный контент-слой, а не свойство проверки увечья.
- **Проверка на смерть против `max(C, Y)`.** Не нужна: `Y` уже capped by `C`,
  а летальность определяется `F`. Дополнительная ось усложняет ручной счёт.

## 8. Данные

### 8.1. Строка `maim`

`value` строки = `Y`. Sidecar `maim`:

```json
{
  "permanent": false,
  "lethal": true,
  "disfiguring": false,
  "healTotal": 2,
  "healUnit": "days"
}
```

Новых ключей sidecar не нужно: `lethal` уже разрешён в
`CharacterActualStateRows::assertMaimKey()`. `Y` уже хранится как `value`.

`permanent`/`disfiguring` по-прежнему считаются по граням (шестёрки, пятёрки,
четвёрки). `lethal` теперь считается по `F`, а не по шестёркам.

### 8.2. Карточка `check-death`

```json
{
  "type": "check",
  "name": "Проверка на смерть",
  "roll_pool": { "dice_count": 4, "size": 0 },
  "allowed_modes": "solo",
  "dialog_launch": false,
  "difficulty_input": { "kind": "none" },
  "attached_rule_codes": ["rule-6-and-1", "advantages"],
  "parent_check_code": "check-simple"
}
```

Размер сложности `-1` передаётся вызывающим: `{base: Y, size: -1}`.

### 8.3. Карточка `dead`

```json
{
  "value_type": "flag",
  "aggregation": "max",
  "death": true,
  "senses_disabled": true,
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

`dead` — маркер. Он не подавляет раны: они остаются для истории, лута и лечения.
После смерти действия блокируются явными гейтами, а не только ОД 0.
`StateSpec.senses_disabled: true` выключает все чувства листа: `CharacterLiveSenses`
переводит каждую строку `senses` в статус `absent`, поэтому туман войны и
Внимательность мёртвого не используют зрение, слух или иные чувства. В ревизии
135 тот же флаг стоит у `unconscious`; для новых состояний флаг задаётся спекой,
без привязки к кодам `dead`/`unconscious` в коде.

### 8.4. Поля `maim`

В `StateSpec` карточки `maim`:

```json
{
  "maim": true,
  "check_code": "check-injury",
  "death_check_code": "check-death",
  "check_difficulty_size": -1,
  "maim_thresholds": {
    "lethal_failure": 8,
    "permanent_sixes": 2,
    "permanent_fives": 1,
    "disfiguring_sixes": 2,
    "disfiguring_fours": 1
  }
}
```

- `death_check_code` — новый необязательный код проверки смерти. Нет поля —
  старое поведение без смерти (ревизии до 131).
- `lethal_failure` — новый необязательный порог `F`. Нет поля — fallback на
  старый `lethal_sixes` (для старых ревизий).
- `check_difficulty_size: -1` остаётся для проверки увечья.

### 8.5. Ревизия 131

- добавить `check-death`;
- добавить `dead`;
- в `maim` добавить `death_check_code: "check-death"` и
  `maim_thresholds.lethal_failure: 8`;
- старые ревизии не переписывать: без `death_check_code` смертельный флаг
  остаётся прежним, смерть не наступает.

## 9. Рантайм

### 9.1. Проверка увечья

`GameStrikeConsequenceEffects::maimEffect()`:

1. Считает `C` существующей формулой.
2. Бросает `check-injury`, получает `rating`.
3. `F = rating < 0 ? -rating : 0`.
4. `Y = min(F, C)`.
5. `flags = maimFlags(roll, thresholds, F)`:
   - `lethal = thresholds.lethal_failure !== null
      ? F >= lethal_failure
      : sixes >= lethal_sixes`;
   - `permanent`/`disfiguring` — по граням, как сейчас.
6. `maimSidecar(Y, flags)` — срок лечения от `Y`.
7. `putState maim` с `value = Y` и sidecar.
8. Если `lethal`, немедленная `check-death` против `{Y|-1}` — для увечья
   удара/каста. Код проверки берётся из `maim.death_check_code`; нет поля —
   проверки смерти нет (старые ревизии):
   - провал — добавить `putState dead`;
   - успех — ничего.
   Для раны, созданной тиком, немедленного броска нет: её проверит
   `endOfTurn()` в том же ходу (см. 5.2 и 9.2).
9. В `maim.injury` писать `strength: Y`, `lethal`, `rating: rating` (сырой),
   `difficulty: C`, а также отчёт о проверке смерти для чата.

### 9.2. Конец хода

Новый сервис `GameLethalWounds` (имя рабочее):

```text
endOfTurn(slice, workingSheet): { roll: ?array, died: bool, dead: bool, strength: ?int, operations: [] }
```

- Находит **сырые** строки `states` `maim` с `maim.lethal === true` (проекция
  `stateFields` сливает `max` и теряет sidecar).
- Берёт максимальный `value` (`Y`) и код его карточки; карточку ищет по коду,
  а не через строгий `single('maim')`.
- Если летальных нет — пустой результат.
- Если `dead` уже есть — `dead: true`, без броска.
- Код проверки берётся из карточки найденной раны; нет `death_check_code` —
  пустой результат (старые ревизии).
- Бросает `check-death` против `{Y|-1}`.
- Провал — операция `putState dead`, `died: true`.
- Возвращает бросок для чата, флаг `dead` и операции для рабочей копии.

Refill пула хода не добавляется, если `dead: true` — и когда смерть наступила
в этом ходу, и когда персонаж был мёртв до него.

Хук: `GameTurnTicks::build()` после DOT и снятия остатка повреждений, до refill.
`GameTurnEndSheet::apply()` уже пишет накопленные операции; смерть войдёт в тот
же список.

### 9.3. Чат

- Немедленная проверка: в свёртке удара/увечья показать бросок
  «Проверка на смерть» и исход; итог выводится отдельной строкой
  («X погибает от смертельного увечья.» / «X выживает, несмотря на смертельное
  увечье.»).
- Конец хода: бросок в общий список `rolls`; при смерти — сообщение
  «X погибает от смертельного увечья».
- Сводка свёртки (`CombatChatFoldService`) включает проверку на смерть и её
  результат («Проверка на смерть: X погибает!» / «… выживает.») и
  поднимается до родительских хода, раунда и боя. Смерть помечает свёртку
  тоном `danger` (красный текст/рамка, иконка черепа), выживание —
  `highlighted`.
- `GameStrikeChat`/`GameTurnAnnounce` не должны зашивать код `dead`; текст
  берётся из имени состояния/проверки.

### 9.4. Гейты `dead`

- `GameCardAvailability::assertAvailable()` — если `sheet.dead`, отказ
  `GameInvalidException` (действия, процессы, каст, удары).
- `GameStrikeHitCheck`/`GameStrikeSingleRound` — мёртвый не защищается;
  отдельные проверки `isDead()` и `isUnconscious()` с разными сообщениями,
  чтобы «мёртв» не смешивалось с «без сознания».
- `GameStrikeConsequenceWill` — мёртвый не бросает Волю и не получает нокаут.
- `GameTurnEnd` — мёртвый может завершить уже начатый ход, но новых действий
  не получает; порядок хода и авто-пропуск — отдельным слоем.
- `dead` не удаляет active spells/effects; снятие — отдельный слой.

## 10. Медицина

Медицина работает со строкой `maim`, а не с отдельным `dying`:

- `patchState` sidecar `maim.lethal = false` — рана остаётся, смерть больше
  не проверяется;
- `removeState` строки `maim` — рана вылечена;
- `check_advantage` на `check-death` — временно повысить шанс выжить;
- позже — снижение `Y`/срока лечения, отдельная ветка медицины.

Пока `maim.lethal === true`, проверки в конце хода продолжаются. Это даёт
естественное «успеть спасти».

## 11. Отображение и фильтры

Это обвязка вокруг `dead`, не отдельная механика смерти.

- `sheet.dead` — вычисляемый boolean: есть ли effective-строка состояния с
  `StateSpec.death === true`. Считается Character при пересчёте листа, как
  `sheet.active`.
- `GameCharacterMembership.dead` — из actual-листа; `game.getCharacterList`.
- `GameNpcListItem.dead` — из `npc.version.sheet.dead`; `GameNpcView`.
- `GameNpcList` и `GameNpcFolderCounts` — фильтр `lifeStatus: all | alive | dead`
  до пагинации; счётчики папок с тем же фильтром.
- UI:
  - вкладка «Персонажи»: чип «Мёртв», приглушённая строка, фильтр;
  - вкладка «НПС»: тот же чип и фильтр в существующем `FilterBar`;
  - карточка персонажа/НПС: состояние «Мёртв» и бейдж у имени;
  - сцена/бой: серый токен с черепом, ОД 0, подпись «Мёртв»
    (`GameScenePieceStatus.dead`);
  - лут: позже `dead` станет признаком «с этого можно лутать»; в первой
    итерации хотя бы не выбирать мёртвого получателем.

## 12. Открытые вопросы

- Точный текст и тред сообщений о смерти; нужен ли отдельный `GameStrikeChat`
  метод или достаточно `rolls` + сообщения о состоянии.
- Порядок хода: пропускать ли мёртвого автоматически; снимать ли active
  spells/effects при смерти.
- Лут с трупов и инвентарь мёртвого: отдельный слой.
- Обескровливание: без `death_cap` смерть на 100 гарантирована; переливание
  должно быть до. Если нужно окно после — отдельный blood-loss/transfusion
  контур.
- Долгое лечение при `Y=10`: кап по `C` ограничивает, но не убирает годы
  лечения; это ветка медицины/баланса увечий.
- Нужен ли `dead` для НПС отдельным статусом в списках или достаточно
  состояния листа; фильтр `lifeStatus` — предлагаемый контракт.
- Нужно ли снимать `lethal` при постоянном увечье или оставлять его навсегда
  до лечения.

## 13. Карта файлов

### PHP

- `www/mifrial/modules/Roleplay/Game/Service/GameStrikeConsequenceRules.php` —
  `maimSidecar()`, `maimFlags()`: `Y`, `lethal` по `F`, `lethal_failure`.
- `www/mifrial/modules/Roleplay/Game/Service/GameStrikeConsequenceEffects.php` —
  `maimEffect()`: `C`, `F`, `Y`, немедленная проверка смерти.
- `www/mifrial/modules/Roleplay/Game/Service/GameLethalWounds.php` — новый
  сервис: `immediate()`/`endOfTurn()`.
- `www/mifrial/modules/Roleplay/Game/Service/GameTurnTicks.php` — хук после DOT
  и остатка повреждений.
- `www/mifrial/modules/Roleplay/Game/Service/GameTurnEndSheet.php` /
  `GameTurnEnd.php` — прокинуть отчёт о смерти и версию листа.
- `www/mifrial/modules/Roleplay/Game/Service/GameStrikeConsequenceWill.php` —
  `GameCheckRoll` для немедленной проверки; гейт мёртвого.
- `www/mifrial/modules/Roleplay/Game/Service/GameStrikeConsequenceStates.php` —
  поиск `maim`/`dead` по флагам спеки.
- `www/mifrial/modules/Roleplay/Game/Service/GameStrikeChat.php` —
  отображение проверки смерти.
- `www/mifrial/modules/Roleplay/Game/Service/GameCardAvailability.php`,
  `GameStrikeHitCheck.php`, `GameStrikeSingleRound.php` — гейты `dead`.
- `www/mifrial/modules/Roleplay/Character/Service/CharacterActualStateRows.php` —
  `maim` sidecar: `lethal` уже разрешён; `Y` — `value`.
- `www/mifrial/modules/Roleplay/Character/Service/Sheet/CharacterSheetLive.php` —
  `sheet.dead` (если выбран этот контракт).
- `www/mifrial/modules/Roleplay/Rule/Dto/Spec/StateSpec.php` — флаги
  `death`, `dying`? (только `death`), `death_check_code`.
- `www/mifrial/modules/Roleplay/Rule/Dto/Spec/MaimThresholds.php` —
  `lethal_failure` (nullable) и fallback на `lethal_sixes`.
- `www/mifrial/modules/Roleplay/Rule/Spec/RootSpecs.php` —
  разбор `death`, `death_check_code`, `lethal_failure`.
- `www/mifrial/modules/Roleplay/Rule/Spec/MaimThresholdsSpec.php` —
  `lethal_failure`.
- `www/mifrial/modules/Roleplay/RuleSpace/Service/StateSpecReferences.php` —
  проверка `death_check_code`, `lethal_failure`, флага `death`.

### VUE

- `draft-front_1.2ds/src/modules/Roleplay/Rule/Mock/mockRules.ts` — карточки
  `check-death`, `dead`, `maim` с `lethal_failure`.
- `draft-front_1.2ds/src/modules/Roleplay/Rule/Mock/mockChecks.ts` — проверка
  смерти.
- `draft-front_1.2ds/src/modules/Roleplay/Rule/Service/RuleValidationService.ts` —
  новые поля.
- `draft-front_1.2ds/src/modules/Roleplay/Rule/Component/Editors/StateEditor.vue`,
  `CheckCard.vue`, `StateCard.vue` — отображение/редактор.
- `draft-front_1.2ds/src/modules/Roleplay/Rule/Constant/State/STATE_CODES.ts` —
  `DEAD_STATE_CODE`; сцена берёт смерть из `version.states`, а не из
  `CharacterVersion`.
- `draft-front_1.2ds/src/modules/Roleplay/Game/Dto/GameCharacterMembership.ts`,
  `GameNpcListItem.ts`, `Scene/GameScenePieceStatus.ts` — `dead`.
- `CharactersTab.vue`, `NpcsTab.vue`, `NpcCard.vue`, `SheetCard.vue` — чипы,
  фильтры, приглушение.
- `GameNpcTagFilterService.ts` / `GameNpcListQuery` — `lifeStatus`.

### МОК

- `draft-front_1.2ds/src/modules/Roleplay/Game/Service/InjuryRollService.ts` —
  `Y = min(F, C)`, `lethal` по `F`, нулевые успехи как `1 − C`.
- `StateTickMathService`/`EndOfTurnDotsService` — тиковый `state_check` пишет
  `Y` и `maim.lethal`, а не сырой `F`.
- Мок-листы и `mockRules` — состояние `dead`, проверка `check-death`.
- `GameNpcListItem`/`GameCharacterMembership` моки — `dead`.

## 14. Тесты для будущего плана

- `GameStrikeMaimThresholdsTest` — `lethal` по `F`, fallback на `lethal_sixes`.
- `GameStrikeMaimPayloadTest` — `Y` в payload/sidecar, `lethal` в injury.
- `GameStrikeMysqlTest` — `C`/`F`/`Y`; `Y` capped by `C`; смертельная рана
  пишет `dead`; несмертельная — нет.
- `GameEndOfTurnMysqlTest` — проверка в конце хода, max `Y`, одна проверка,
  смерть; медицина снимает `lethal` и проверки прекращаются.
- `CharacterActualStateTest` — `maim` sidecar `lethal`; `dead` как флаг.
- `Rule`/`Character` — разбор `death_check_code`, `lethal_failure`, флага
  `death`.
- Frontend: `injuryRollService.test.ts` — `Y`, `lethal`; `ruleCatalog` /
  `ruleValidation` — новые карточки; списки/фильтры — `dead`.
- `composer stan`, `composer test:unit`, затронутые mysql-тесты; frontend
  `npx vitest run <файлы>`.

## 15. Итог

Смерть — это:

```text
C — опасность атаки
F — величина провала
Y = min(F, C) — сила раны
lethal = F >= 8
check-death: 4к6 против {Y|-1}
провал -> dead
```

Сразу при получении летального увечья и в конце каждого хода, пока рана
летальна. Без `dying`, без `death_cap`, без шестёрок в смертности. `dead` —
маркер для списков, фильтров, сцены и лута; недееспособность даёт сама рана.
