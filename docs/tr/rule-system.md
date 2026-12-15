# Система правил и пространств

**Статус:** текущий канон, 2026-08-30. Подробности подтверждаются frontend DTO, сервисами, моками и тестами; backend-only утверждения помечены `OPEN`.

## Модель правила

Rule — контентная сущность, существующая в пространстве и представленная неизменяемыми версиями. Текущая форма правила разделяет общие поля (`code`, имя, описание, keywords и тип) и type-specific `spec`.

Текущий `RuleType` содержит:

```text
simple
race
species
characteristic
resource
points
ability
item
damage_type
source
state
poison
sense
age
language
weapon_family
item_modifier
item_modifier_type
check
magic_path
```

DTO-слой также содержит связанные модели для:

- race/species, наследования и возрастных диапазонов;
- characteristic и derived formulas;
- resource, points и ограничений;
- ability, групп, зон, requirements, grants и keyword refs;
- item, weapon/shield/armor profiles, modifiers, prices и resistance/defense slots;
- damage, state, poison, sense, age и language;
- check, difficulty, success rating, roll и mechanic payload;
- movement/action/process и их transition/cost/effect контекстов.

Наличие DTO или `RuleType` не означает готовность backend или контента. Для каждого типа отдельно фиксируются readiness доменной модели, frontend, backend и реального контента.

## Общие контракты

### Экземпляр может отсутствовать

Карточка правила в ревизии может быть, а может не быть. Код потребителя не привязывается к наличию конкретного экземпляра: строка вроде `check-initiative` в Game, Character и Mechanic не зашивается. Поведение выбирается по типу и полям `spec` уже загруженного среза. Нет подходящей карточки — обычный отказ этого среза, не запасной зашитый код.

### Спека — конструктор

Спека правила описывает конструктор, а не сценарий конкретной карточки. Привязка кода к коду правила и к логике конкретного правила запрещена: механика читает только форму `spec` — типы эффектов, их поля и значения.

Новое правило, собранное из существующих примитивов, не требует правки кода. Новый примитив — это новый тип эффекта с парсером, обработчиком, валидацией и подписью в редакторе; после его появления он доступен всем карточкам без исключений.

Если в реальном контенте встречается участок, который нельзя выразить примитивами без частной ветки, — это находка, а не повод для `if (code === ...)`. Разработчик решает: временно отложить правило или добавить/переделать примитив. Частная ветка под одну карточку не добавляется.

### Ссылки

Межправильные ссылки используют семантический `code` (`DEC-060`): в спеках `characteristic_code` и аналогичные `*_code`, в DTO листа и игры — `ruleCode`, `raceRuleCode`, `sourceRuleCode` и те же имена на игровых полях вне листа. URL каталога — `/space/{spaceCode}/{ctx}/rules/{ruleCode}` (`ctx` — `draft` или номер ревизии). `Rule.id` — `number | null`: ключ строки хранения; `null` — черновик или импорт, пока правило не опубликовано. Numeric `id` не принимается на публичных DTO/API и не используется как fallback-резолв. Файл ревизии идентифицирует правила только `code` (без `id`/`spaceId`).

### Keywords

`keyword` — канонический термин для признака правила. Справочник — модуль `Roleplay/Keyword` ([`keyword-plan-01.md`](keyword-plan-01.md), HTTP — [`keyword-plan-02.md`](keyword-plan-02.md)), отделён от type-specific ссылок и участвует в фильтрации каталога и редакторе. В UI пользователю показывается «признак»/«Признаки», не «тег» (`DEC-062`). URL `/admin/keywords` и ключи `keyword.*` в этом контуре не переименовываются; оболочка админки User — эскиз, не канон «признак = админка».

Механика — модуль `Roleplay/Mechanic` ([`mechanic-plan-01.md`](mechanic-plan-01.md)): строка справочника хендлера; правило ссылается `mechanic_id`. Хендлеры Engine — тот же модуль, когда закроют OPEN.

### Размерные и производные значения

Размерные числа и derived formulas являются отдельными доменными механизмами. Их вычисление, сравнение и применение модификаторов не следует заменять строковой арифметикой. Конкретные операции должны оставаться в доменном сервисе, а не в Vue-компоненте.

### Resources и points

Ресурс использует модель:

```text
auto_add
limit.base
limit.adjustments
```

`points` — самостоятельный тип правила. Коды зон способностей (`os`, `ol`, `or`) являются ссылками зон, а не заменой сущности points. `initial_value` — историческая модель.

### State, poison, sense и age

Состояние — универсальная модель: `StateSpec` задаёт хранение значения, схему параметров экземпляра и тики. Поведение карточки (яд, горение, кровопотеря, отклонение, упадок) задаётся тиками и параметрами, а не отдельными флагами спеки. Пороги последствий увечья — тоже данные карточки `maim`: `maim_thresholds` задаёт, сколько шестёрок, пятёрок и четвёрок нужно для смертельного, постоянного и обезображивающего исхода; код читает пороги и не содержит их чисел.

- `parameters` — схема строки: `code`, закрытый `type` (`int | bool | string | holder | damage_type | periodicity | decay | dimensional | duration`), `default`/`required`, `min/max` только для `int`. `value` — зарезервированное поле строки, `duration` — зарезервированный параметр типа `duration`.
- `ticks` — упорядоченный список `state_add`, `state_raise`, `state_value_step`, `parameter_check`, `state_check`, `damage_over_time`. `damage_over_time` в `effects` остаётся только у старых ревизий; новая публикация его отклоняет. Периодический урон всегда идёт отдельной фазой после state-эффектов.
- `state_raise` не пишет цель: он добавляет в `stateFields` производную строку цели (`derived`, `sourceRuleCode` источника) со значением `floor((source_total − offset) / every)`. Итог цели = её строки + вклады; уменьшение источника убирает вклад. Тик только сообщает прирост для `increase_check_code`.
- `check_difficulty_size` — необязательный размер сложности проверки `check_code` (например, `maim: -1`); база приходит от процедуры, размер задаёт карточка.
- `state_modify` — один value-object для пассивного эффекта состояния и гранта: `target_state_code`, `target` (`value | period | damage | decay`), `operation` (`multiply | divide | add | subtract | set`), `value` (кроме `decay + set`), `per_unit`, `source_code`, `decay`. Композиция: умножение/деление → сложение/вычитание → `set` → clamp → floor; деление копится рационально.
- `check_advantage` адресует проверки через `check_codes` и характеристики через `characteristic_codes`; оба списка объединяются по OR, пустые оба — все проверки, включая попадание, `includes_hit` расширяет только эффект с кодами. Проверки читают только эффективные строки `stateFields`; сырые `states` без проекции — ошибка. `characteristic_modify` с `check_codes` (после T1) меняет характеристику только совпадающей проверки и пересчитывает её `formula`-производные, не трогая плоскую характеристику листа; агрегаты scoped-дельтой не пересчитываются. `check_codes` и damage-скоуп (`damage_type_codes`/`damage_type_groups`) на одном эффекте не публикуются. Гранты с `check_codes` живут в вычисляемом `checkScopes`, а не в плоских дельтах и не в hit.
- Ранги упадка читаются из `CheckOutcome.role` (`weakness | disabled | unconscious`), а не из флагов `decline_*`. Флаги `blood_loss`, `burning`, `poisoning`, `magic_deviation` новой публикацией отклоняются.

Отравление персонажа является состоянием, так же как рана и истощение. `poison` — rule-контент, описывающий такой тип состояния, а не отдельная lifecycle-модель персонажа: сила, периодичность, затухание и тип урона лежат в `parameters` строки, а правило-шаблон — в `sourceRuleCode`.

`sense` и `age` не являются состояниями. Чувства — отдельная группа. Возраст/раса и связанные возрастные диапазоны относятся к контенту расы/возраста и не сводятся к state.

### Ability и mechanics

Ability поддерживает requirements, grants, references на characteristic/resource/source, группы, зоны, процессы, действия, стоимость, проверки и эффекты. `ActionEffect` и mechanic payload — рабочий частичный канон; незавершённые варианты не описываются как полностью реализованные.

Способности и предметы могут задавать модификаторы характеристик, бросков, действий, оружия и защиты. Порядок и backend-персистентность полного Rule Engine не подтверждены — `OPEN`.

## Пространство и ревизии

Персистентность часов (identity, экземпляры, space, revision, состав) — универсальный модуль `Versioning/Space` ([`versioning-roadmap.md`](versioning-roadmap.md), `DEC-080`). Продуктовый оператор — `Roleplay/RuleSpace`. Секции каталога и `code` пространства — не поля универсального Space. Rule не импортирует RuleSpace. PHP Rule → Versioning. RuleSpace ходит в часы только через `IRules`. Character и Game ревизию берут у RuleSpace.

Пространство изолирует набор правил. Наследование использует snapshot-copy: в момент наследования актуальные версии копируются в новое пространство, после чего пространства независимы (`DEC-002`). Копирование пространства является атомарной транзакцией-коммитом: либо создаётся целостная независимая копия, либо изменения не применяются. Отдельная очередь копирования и progress UI не являются текущим контрактом.

`SpaceRevision` — опубликованный набор правил. `revision` — числовой номер, уникальный внутри пространства. Frontend передаёт `(spaceId, revision)`. Backend разрешает пару; `publishedAt` иммутабелен. Срез на сервере — состав ревизии (указатели на экземпляры), не сканирование `created_at <= publishedAt` по всей ленте.

`RuleVersion` immutable. Коммит ревизии атомарен. Timestamp коммита не должен включать версии будущей ревизии.

### Draft и контекст

Draft — редакторское состояние до публикации. Контекст пространства и ревизии передаётся через URL/route или публичный context API; Rule не импортирует RuleSpace и не читает его store напрямую.

Draft stores отвечают за локальное редактирование и persistence. Ключи localStorage версионируются; при смене формата старые данные не мигрируются. Они не заменяют `SpaceRevision` и не делают публикацию автоматически.

### Публикация

Публикация создаёт новую ревизию и отображает diff относительно целевого пространства. Выборочная публикация сохраняется как требуемая возможность: пользователь должен иметь возможность опубликовать выбранное подмножество правил и удалений. Текущая отправка полного draft без набора выбора — незавершённый implementation gap, а не отмена требования.

Удаление правила — версия с неактивным состоянием, чтобы исторический срез оставался воспроизводимым.

Публикация проверяет не только форму спеки, но и ссылки состава: `increase_check_code` должен указывать на живую проверку, её сложность — на это же состояние, состояние с проверкой прироста обязано быть `number`/`sum`, а состояния исходов проверки — существовать. Битый состав не публикуется; уже опубликованная битая ревизия даёт ошибку в рантайме, а не тихий пропуск.

## Каталог

Каталог имеет собственные секции и порядок отображения (`AbilitySection`, `catalogSortOrder`). Секция каталога не тождественна `parent_ability_code` или `parent_race_code`; seed migration должна сохранять это различие.

## Редакционный и runtime-статусы

Общий редакционный `contentStatus` — расширяемый enum: `broken` | `needs_work` | `ready`. В моках новые правила по умолчанию `needs_work`. Метка и рамка показываются на каталоге и карточке. `contentNote` — комментарий разработки, не игровой текст.

`contentStatus` не влияет на runtime, validation, публикацию или доступность и не означает «движок умеет исполнить». Runtime-support моделируется отдельно; его форма и полный набор значений требуют согласования с фактическим контентом и имеют статус `OPEN`.

## Технические спецификации

### DimensionalNumber

Размерное число хранится как plain DTO `{ base, size }` и интерпретируется как `base × 2^size`. Для UI доступны `toNumber()` (с округлением вниз), `modify(delta, range?)`, `add/subtract(other)` и `toString()`.

Для характеристик используется диапазон базы 3–5. При переходе через границу базы значение нормализуется переносом размера:

```text
{4|0}.modify(+1) = {5|0}
{5|0}.modify(+1) = {3|+1}
{3|0}.modify(-1) = {5|-1}
```

Для ресурсов и веса без диапазона выполняется сдвиг базы. `add/subtract` выравнивают числа по меньшему размеру; отрицательный результат допустим на value-уровне и проверяется вызывающим сервисом.

### Race, characteristic и resource

`species` образует цепочку `вид → подвид`, а `race` является терминальной точкой. У species есть `parent_race_code` и наследуемые abilities; race дополнительно содержит стоимость ОС, стартовые characteristics и abilities.

Characteristic всегда dimensional с базой 3–5. Производная характеристика может иметь формулу `min()` или `max()` двух базовых характеристик, выбранных из текущего пространства.

Resource — отдельный тип, не подтип characteristic. Текущая модель ресурса использует `auto_add`, `limit.base` и `limit.adjustments`; ресурс определяет лимит, а текущее значение живёт на персонаже.

### Ability

Ability использует уровневые карты `requirements` и `grants`, где уровень 1 означает получение. Цена хранится в зонах, ключ которых — код `points`-правила:

```typescript
type AbilityCost =
  | { kind: 'array'; levels_cost: number[] }
  | { kind: 'progression'; max_level: number; base_cost: number; step: number }
  | { kind: 'automatic' };
```

Карта ability содержит `type`, `zones`, `requirements`, `grants`, `action_components`, optional `process`, optional `spell` и `parent_ability_code`. Редактор допускает широкий `AbilitySpecDraft`; перед сохранением `prune` удаляет поля, несовместимые с type.

Белый список полей по типу — общий для фронта и бэка: источник `www/mifrial/config/ability-spec-manifest.json`, генератор `composer manifest` / `manifest-check`, проверка в `RuleRevisionSpecGuard` при публикации любой ревизии (не только через UI). Действие и заклинание обязаны иметь оплату ходовым ресурсом не менее 1 ОД (`auto_add` у правила-ресурса); бесплатных действий нет. См. [план 01](rule-spec-manifest-plan-01.md).

Канонические requirement types frontend DTO: `has_ability`, `has_ability_keyword`, `has_keyword`, `characteristic_value`, `resource_limit`, `has_magic_path`, `magic_path_experience`, `and`, `or`, `min_weapon_mastery`, `min_weapon_mastery_value`, `current_speed`, `characteristic_parameter`, `resistance`, `sense_modify`, `state_modify`, `check_advantage` и `money`. Grants включают `characteristic`, `characteristic_modify`, `resource`, `resource_limit_change`, `ability`, `keyword`, `item`, `magic_path` и `magic_study` (`scope`, `max_cost`, optional `path_code` / `max_instances` / `paid_cost`). Исторические `has_ability_tag`/`has_tag` заменены keyword-вариантами (`DEC-017`) и не являются current contract.

`MagicPathSpec` содержит `check_code`, `study_cost` и `includes_path_codes` (одностороннее покрытие чужого пути: шаман включает псионика). `has_ability` в контексте домена пути засчитывает экземпляр на самом пути или на включённом. `spell_upgrade` на skill: `action_point_delta`, optional `check_advantage` (только если модификатор выбран при касте, не грант `check_advantage`), optional `chain`. Без `parent_ability_code` это модификатор любого каста пути (`domain_ref: 'magic-path'`).

`permanent` у grant указывается явно у каждого гранта: true — эффект действует на последующих уровнях; false — только на уровне получения. Полагаться на отсутствие поля нельзя: контент обязан задавать `permanent` однозначно. `source_code` у модификаторов ссылается на правило типа `source`.

`Formula` дополнительно поддерживает `parameter`, `parameter_floor_div`, `characteristic_size`, `characteristic_size_gap` и `actionCharacteristic`. Последний строит силу strike/throw/shoot из характеристики действия и массива action modifiers; он не является прямым уроном оружия.

Размерная формула операции `movement` принимает `stepHeight` — предельный перепад высоты, который карточка шага может перешагнуть. Значение задаётся формулой от роста: `{"type":"change_size","expression":{"type":"height"},"size_delta":-2}` — это `H/4`. Узел `height` берёт рост актора из `FormulaContext`; без роста формула — ошибка, а не ноль. Карточка без `stepHeight` считается по старой полосе `H/4`.

Операция `movement` также принимает целочисленный `clearanceShift` — сдвиг габарита движения в размерах поверх производного габарита тела. `-1` разрешает осторожному движению пройти проём на размер уже; без поля сдвиг `0`. Габарит не задаётся карточкой как отдельная ширина: его база и производный размер принадлежат телу персонажа.

### Item, damage и modifiers

Item имеет `category` (`money`, `equipment`, `other`), `cost_gm`, optional `weight`, `innate` и `special_rule_codes`. Equipment может иметь subtype `weapon`, `armor` и `shield`.

Weapon содержит minimum strength, block profile и `weapon_profiles` для `strike`, `throw`, `shoot`. Профиль включает distance, range, damage/formula, damage type, penetration и accuracy.

Armor содержит defense slots, resistance slots и characteristic limits. Shield содержит minimum strength и block profile. Слоты хранят `durability` или не хранят её, и optional `source_code`. Отсутствие `durability` — абсолютная применимость.

Damage type требует forms `genitive` и `dative`; редактор и publication не пропускают неполную spec. Resistance ссылается на damage type по `code`.

Source — versioned RuleType для происхождения модификаторов. Модификаторы одного source не суммируются: выбираются максимальный положительный и максимальный отрицательный вклад.

### Mechanics, state и check

Mechanic имеет code, name, description и version. `rule_versions.mechanic_id` связывает правило с обработчиком; зависимость механик и mapping `(code, version) → handler` остаются кодовой ответственностью.

State описывает хранение, объединение повторов, decay и эффекты. Poison является контентным описанием типа state. Check — именованное действие над RollEngine; коды attached roll rules не являются кодами механик.

`CheckSpec` содержит `parent_check_code`, optional `characteristic_code`, `allow_characteristic_override`, `default_efficiency`, `difficulty_input`, `allowed_modes` (`solo | joint | both`) и `attached_rule_codes`. Если `attached_rule_codes` задан явно, он не наследуется автоматически от родителя.

`CheckSpec.roll_pool` (`{dice_count, die_faces?, size?}`) — фиксированный пул проверки без характеристики. Поле допустимо только при пустой цепочке характеристик; серверная проверка (`parameter_check`, `state_check`, `increase_check_code`, `maim`) обязана разрешать пул сама — характеристикой или `roll_pool`. Без пула серверная проверка не публикуется, иначе она молча возьмёт глобальный пул. `check-injury` задаёт четыре куба, `check-blood-clotting` — один.

`CheckSpec.outcomes` — упорядоченный список исходов `{rating | max_rating, state_rule_code, role?}`. Первый совпавший по рейтингу исход применяется; `state_rule_code: null` означает «чисто». `role` задаёт ранг группы упадка, а не позиция исхода: один код не может иметь две разные роли. Коды состояний живут в данных проверки, а не в PHP/TS; fallback по флагам `decline_*` удалён.

Проверка прироста состояния — связка из двух спек, а не из кода рантайма. `StateSpec.increase_check_code` ссылается на карточку проверки; её `difficulty_input` обязан быть `from_state` с кодом этого состояния, а `outcomes` — задавать исход. При получении или увеличении состояния вызывающий применяет операции листа, а Character сообщает, что применилось и каким стало значение; `GameStateCheck` бросает проверку со сложностью `{base: значение_после, size: 0}` (целое состояние приводится к размерному как `x|0`) и выбирает исход. Применение исхода зависит от его роли: обычное состояние кладётся `putState`, исход с `role` двигает шкалу упадка через `GameStateDecline`/`StateDeclineGroup` (снять старые строки, поднять только вверх, при максимальном ранге не бросать). Подавление и отказ писать состояние остаются в Character: если прироста не было, проверки тоже нет. `check_code` (без `increase_`) остаётся проверкой, которую вызывает продюсер (увечье); истощение тоже на `increase_check_code`, его исходы несут `role`.

`ProcessSpec` содержит `steps`, `start_step_code`, `exit_step_codes`, `transition`, optional `failure`, `completion_effects`, `close_state_codes` и `concomitant`. `concomitant: true` — сопутствующий процесс: другие действия его не прерывают, процесс может идти фоном. Transition может быть chain/free/custom; завершение и failure должны быть различимы в runtime.

### Description и validation

Описание правила — HTML, проходящий sanitization. Structured `spec` хранится JSON-блоками (`text`, `cost_table`, `requirements`, `action_cost`, `level_scaling` и аналогичные подтверждённые блоки).

Формулы поддерживают преобразования `[formula]` (floor), `[formula|ceil]` и `[formula|min=N]`. Validation должна возвращать структурированные problems с code/path/stage, а не локализованный текст как идентификатор.

## Readiness matrix

Готовность RuleType оценивается независимо по четырём осям: domain DTO/service, frontend UI, backend contract и real content. Наличие типа в `RuleType.ts` не закрывает остальные оси. Для каждого типа отдельно фиксируются evidence и один из статусов `IMPLEMENTED`, `PARTIAL`, `MOCK_ONLY`, `BACKEND_OPEN`, `NOT_IMPLEMENTED` и `DEFERRED`; итоговый типовой статус не должен скрывать слабейшую ось.

Особый release gate: полный каталог источников/веток и **runtime** сотворения остаются `DEFERRED` до прохождения срезов (`DEC-023`, `DEC-031`—`DEC-033`, `DEC-039`, `DEC-046`, `DEC-056`). Срез `magic_path` + изучение в редакторе персонажа уже в frontend; детали — [`spell-roadmap.md`](spell-roadmap.md).

| RuleType | Domain DTO/service | Frontend UI | Backend | Content | Evidence/disposition |
| --- | --- | --- | --- | --- |
| `simple` | `IMPLEMENTED` | `IMPLEMENTED` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `OPEN` |
| `race` | `IMPLEMENTED` | `IMPLEMENTED` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `OPEN` |
| `species` | `IMPLEMENTED` | `IMPLEMENTED` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `OPEN` |
| `characteristic` | `IMPLEMENTED` | `IMPLEMENTED` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `OPEN` |
| `resource` | `IMPLEMENTED` | `IMPLEMENTED` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `OPEN` |
| `points` | `IMPLEMENTED` | `IMPLEMENTED` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `OPEN` |
| `ability` | `IMPLEMENTED` | `PARTIAL` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `OPEN` |
| `item` | `IMPLEMENTED` | `PARTIAL` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `OPEN` |
| `damage_type` | `IMPLEMENTED` | `PARTIAL` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `OPEN` |
| `source` | `IMPLEMENTED` | `PARTIAL` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `DEFERRED` |
| `state` | `IMPLEMENTED` | `PARTIAL` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `OPEN` |
| `poison` | `IMPLEMENTED` | `PARTIAL` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `DEFERRED` |
| `sense` | `IMPLEMENTED` | `PARTIAL` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `DEFERRED` |
| `age` | `IMPLEMENTED` | `PARTIAL` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `DEFERRED` |
| `language` | `IMPLEMENTED` | `PARTIAL` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `DEFERRED` |
| `weapon_family` | `IMPLEMENTED` | `PARTIAL` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `DEFERRED` |
| `item_modifier` | `IMPLEMENTED` | `PARTIAL` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `DEFERRED` |
| `item_modifier_type` | `IMPLEMENTED` | `PARTIAL` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts:1–20`; backend `OPEN`; content `DEFERRED` |
| `check` | `IMPLEMENTED` | `PARTIAL` | `OPEN` | `OPEN` | shape evidence: `RuleType.ts`; backend `OPEN`; content `OPEN` |
| `magic_path` | `IMPLEMENTED` | `PARTIAL` | `OPEN` | `MOCK_ONLY` | shape evidence: `MagicPathSpec.ts`; `study_cost`, `includes_path_codes`; backend `OPEN` |

Источник списка — `Rule/Enum/RuleType.ts`; domain evidence перечислена в DTO families выше. `IMPLEMENTED` в Domain DTO/service означает наличие и обработку frontend/domain-контракта, а не backend и не полноту реального контента.

## Применённые решения аудита

Этот документ отражает `DEC-002`, `DEC-004`, `DEC-005`, `DEC-006`, `DEC-007`, `DEC-010`, `DEC-015`, `DEC-017`, `DEC-018`, `DEC-022`, `DEC-028`, `DEC-039`, `DEC-042`, `DEC-053`, `DEC-054`, `DEC-055` и `DEC-056`. Полные формулировки и даты находятся в [`decisions.md`](decisions.md).

## Открытые вопросы

- физическая схема backend Rule/RuleVersion/RuleSet;
- точный контракт Rule Sets и их связь с каталогом;
- backend Rule Engine, порядок обработчиков и детерминизм;
- полная backend-реализация выборочной публикации;
- полная классификация магических источников, веток и навыков сверх текущего среза — `DEFERRED`;
- состав runtime-механик заклинаний (диалог каста, применение `spell_upgrade`) — `DEFERRED` / M6–M9.
