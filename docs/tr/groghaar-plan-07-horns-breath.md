# G5 — Рога Грогхаар и Огненное дыхание

**Статус:** ~СДЕЛАНО~ — ревизия 108 опубликована 2026-12-03 (851 правило); PHP/TS/моки и проверки зелёные; ручная проверка в интерфейсе — за автором. В ревизии 114 `fire-breath` стал прямой покупкой за 1 ОС; в ревизии 118 — простейшее заклинание в Пасти; ревизия 125 опубликована и разделила его на черту «Огненное дыхание» и отдельное заклинание «Пламенный выдох» (см. Q8).
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — площадь `SpellSpec`, список целей каста, серверный лимит группы, черта `fire-breath`, заклинание `flame-exhalation` и две черты рогов.
**Опираться на:** ~PHP~ (`SpellSpecs`, `GameSpellCastFacts`, `GameSpellCastDamage`, `GameSpellCastWrite`, `GameSpellCastView`, `GameSpellCastChat`, `CharacterSaveAssembly`), ~МОК~ (`mockRuleImport.ts`, `mockRaceImport.ts`), ~НЕ ОСНОВА~ (старый профиль драконидов — только сырьё).

## 1. Цель и границы

Закрыть G5 нарезки:

- минимальная площадь заклинания без авто-геометрии: кастер вручную выбирает несколько целей в конусе, урон и эффекты применяются к каждой;
- черта `fire-breath`, записывающая в Пасть заклинание `flame-exhalation`: 3 ОД, мгновенно, вербальный компонент, требуемая мощь `X`, конус размером `X`, урон `X` типа `fire`;
- ссылка `fire-breath` у вида Грогхаар (с 113–114 — покупная, `automatic: false`);
- две взаимоисключающие черты рогов через `spell_upgrade`;
- серверная проверка `selectLimit` группы при сборке персонажа.

**Не входит:**

- авто-геометрия конуса в `freeform`: проверка позиций, углов и попадания
  по сетке включается только в `assisted`-сцене через
  [`spell-real-plan-25-scene-distance.md`](spell-real-plan-25-scene-distance.md);
- изменение бонусов G2: `+3` прочности крыльев = `+1` размер, рога `+1 + размер(Магия)`;
- подсистема компонентов заклинаний: «нерасходуемый материальный компонент» остаётся текстом карточки;
- баланс и точные цены — до модуля балансировщика.

## 2. Решения

- **Q1. Площадь — форма `area` + `cone`, размер от мощи.** `SpellSpec.targeting` получает значение `area`; `SpellSpec.area = { shape: 'cone', size: { from: 'power' } }`. Источник размера переиспользует `SpellEffectSource`, чтобы позже поддержать `control`/`parameter` без нового примитива. Сейчас редактор пишет `power`, сервер принимает остальные источники как форму.
- **Q2. Цели выбираются вручную.** Тело каста получает `targets: [{ type, id, expectedVersion }]`; одиночное `target` и список `targets` взаимоисключающи. Пустой список, дубль, кастер в списке и отсутствие версии отклоняются.
- **Q3. Урон и эффекты — по каждой цели.** Урон считается отдельно (`GameSpellCastDamage::applyTo`), операции листа пишутся отдельно с CAS по версии каждой цели; длительные эффекты создаются на каждую цель. Ответ отдаёт `targets` с версиями листов.
- **Q4. Одиночный каст не меняется.** `target`/`damageTarget` остаются для `entity`/`self`/касания; площадь идёт отдельной веткой и не включает цепь (цепи нужна одна цель).
- **Q5. Серверный лимит группы.** `CharacterAbilityGroupGate` читает `group_code` у выбранных способностей и `selectLimit` группового правила. При превышении возвращает `CHARACTER_ABILITY_GROUP` на лишние `abilities.N`. Это дополняет TS-редактор, а не заменяет его.
- **Q6. Бонусы G2 не трогаем.** Рога-черты G5 — только `spell_upgrade`; модификатор `dragon-horns-upgrade` остаётся как есть.
- **Q7. Две черты рогов — члены группы `groghaar-horns`.** Требование — природные рога (`natural-horns`). `any_spell: true`, цена 2 ОС. Первая: `resistance_penetration_per_step: 2`; вторая: `check_advantage: 1`, `check_advantage_source: 'groghaar-horns'`.
- **Q8. `fire-breath` даётся виду `groghaar`.** Автоматическая ссылка наследуется тремя расами (швач, дархат, аргхат). Отдельный `if (code === ...)` не нужен.

> **Ревизии 113–114 (2026-12-03):** решение отменено по просьбе автора. `fire-breath` — покупная карточка за **1 ОС**; ссылка на виде `groghaar` осталась, но с `automatic: false`. Карточка покупается напрямую, без пути магии (`multiple: false`, `domain_ref: null`). Наследование тремя расами сохранено.
>
> **Ревизия 118 (2026-12-06):** `fire-breath` собран как простейшее заклинание по модели «Магического доспеха» Терона. Карточка даёт путь `simple-magic`, записывается грантом `item_recorded_spell` в **Пасть** (`maw`) и требует способность «Пасть» (`natural-maw`). Каст идёт через источник (ядро/кристалл) без Контроля. Ссылка на виде `groghaar` остаётся покупной; наследование тремя расами сохранено.
>
> **Ревизия 125 (2026-12-09):** разделены сущности. `fire-breath` — **черта** («Огненное дыхание», 1 ОС), которая даёт путь `simple-magic` и записывает в Пасть отдельное заклинание `flame-exhalation` («Пламенный выдох»). Само заклинание — `type: spell`, `control {3|-1}`; отсутствие Контроля — свойство пути `simple-magic`, а не карточки. Урон `fire` без ступеней опыта: пустые `power_modify_steps` и пустой `experience_keyword_code` допустимы.

> **M24 (план, 2026-12-04), уточнение к Q6–Q7:** рога — магический инструмент
> (предмет `horns`), а не `spell_upgrade` с шагами: черты дают
> `item_modification` с `spell_effect` — 4 пробития / 2 преимущества, без
> Требуемой мощи и ОД. Бонусы G2 (`dragon-horns-upgrade`) не меняются. См.
> [`spell-real-plan-24-effects-and-instruments.md`](spell-real-plan-24-effects-and-instruments.md);
> ревизия 116 заменит текущую реализацию (115 занята миграцией движения).

## 3. Контракты

### 3.1 Спека заклинания

```ts
type SpellTargeting = 'none' | 'self' | 'entity' | 'area';

interface SpellArea {
  shape: 'cone';
  size: SpellEffectSource; // сейчас { from: 'power' }
}

interface SpellSpec {
  // ...
  targeting?: SpellTargeting;
  area?: SpellArea;
}
```

- `targeting: 'area'` требует `area`; `area` без `area`-таргетинга отклоняется.
- `shape` пока только `cone`; неизвестная форма — ошибка формы.
- PHP-зеркало: `SpellArea`, `SpellSpec::getArea()`, `SpellSpecs::area()`.

### 3.2 Тело каста

```ts
interface GamePhpSpellCastRequest {
  target?: GamePhpParticipant; // одиночная цель
  targets?: (GamePhpParticipant & { expectedVersion: number })[]; // площадь
}
```

- `target` и `targets` вместе запрещены.
- `targets` непустой список; каждая цель — `character`/`npc`, `id ≥ 1`, `expectedVersion ≥ 0`, без дублей.
- Ответ `GamePhpSpellCastResult` получает `targets[]` и `activeEffects[]`; `target` для площади `null`.

### 3.3 Серверный путь

- `GameRunActionSpellBody` и `GameSpellCastBody` нормализуют `targets`.
- `GameSpellCastFacts::prepare` собирает участников целей площади, проверяет запрет кастера и диапазон, кладёт их в `GameSpellCastPrepared::$targets`.
- `GameSpellCastDamage::applyTo` считает урон для конкретной цели; `GameSpellCastWrite::write` пишет операции каждой цели и возвращает `targetVersions`.
- `GameSpellCastView` отдаёт `targets` с версиями; `GameSpellCastChat` пишет повреждения и последствия по каждой цели.
- `GameSpellCast::work` включает цели площади в проверку состава боя.

### 3.4 Лимит группы

- `CharacterAbilityGroupGate::problems(CharacterRuleSlice, CharacterChoices)`.
- Код отказа: `CHARACTER_ABILITY_GROUP`, стадия `requirement`, путь `abilities.N` для каждой лишней способности.
- `selectLimit ≤ 0` — без ограничения; `selectLimit 1` — одна способность группы.

## 4. Карточки

| Код | Тип | Имя | Цена | Механика |
| --- | --- | --- | --- | --- |
| `groghaar-horns` | ability/group | Рога Грогхаар | — | `type: group`, `selectLimit: 1` |
| `groghaar-horns-power` | ability/trait | Рога Грогхаар: магическая мощь | 2 ОС | требует `natural-horns`; `group_code: groghaar-horns`; M24: `item_modification` → `spell_effect` 4 пробития (вместо `spell_upgrade`) |
| `groghaar-horns-advantage` | ability/trait | Рога Грогхаар: магическое превосходство | 2 ОС | требует `natural-horns`; `group_code: groghaar-horns`; M24: `item_modification` → `spell_effect` 2 преимущества (вместо `spell_upgrade`) |
| `fire-breath` | ability/trait | Огненное дыхание | 1 ОС | Даёт `magic_path(simple-magic)` и записывает `item_recorded_spell(maw, flame-exhalation)`; требование `natural-maw` |
| `flame-exhalation` | ability/spell | Пламенный выдох | — | 3 ОД, мгновенно, вербальный компонент; мощь `X`; `control {3|-1}`; `targeting: area`, `area: cone / power`; урон `X` типа `fire` без ступеней опыта; не покупается, живёт записью в Пасти |

Ссылка вида `groghaar` → `fire-breath` покупная: `automatic: false` (ревизии 113–114).

## 5. Миграция 108

- Файл: `www/mifrial/tools/rule-migrate-108.php` (`--from=107`).
- Добавляет четыре карточки G5, правит вид `groghaar`, добавляет каталог-размещения 3217–3220 в `abilities-innate-individual`.
- Dry-run на пространстве 13 проходит: `changed: groghaar`, `added: groghaar-horns, groghaar-horns-power, groghaar-horns-advantage, fire-breath`, ошибок нет.
- Публикация (`--commit`) — только после подтверждения автора.

### Миграция 125

- Файл: `www/mifrial/tools/rule-migrate-125.php` (`--from=124`).
- `fire-breath` превращает в trait и перенаправляет `item_recorded_spell` на `flame-exhalation`; добавляет заклинание `flame-exhalation` с `control {3|-1}` и каталог-размещением в `abilities-acquired-magic-spells-other`; выставляет минимальный контроль у `magic-reinforcement`.
- Публикация (`--commit`) — только после подтверждения автора.
- Ревизия 125 опубликована 2026-12-09.

## 6. Тесты и проверки

- PHP: `SpellSpecsTest` (area/cone, отсутствие формы, чужая форма), `GameSpellCastBodyTest` (нормализация `targets`, отсутствие версии, конфликт с `target`), `CharacterAbilityGroupGateTest` (лимит 1, лимит 2, без лимита, без группы), `CharacterSaveTest::testGroupLimitRejectsSecondMember` (сборка отклоняет вторую черту), `GameStrikeMysqlTest::testAreaSpellCastWritesEveryTarget` (две цели получают урон и версии).
- TS: `ruleValidation.test.ts` (area принят, area без формы отклонён), `spellTargetAvailabilityService.test.ts` (area открывает меню по фигуре).
- Прогоны: `composer stan` — OK; `composer test:unit` — 1711 тестов, 5107 проверок, 1 skip; `GameStrikeMysqlTest` — 219 тестов / 10 483 проверки; frontend Rule+Character+Game — 320 файлов / 2430 тестов; `vue-tsc`, eslint, prettier — чисто.
- Попутно: `GameActionApply` больше не передаёт `null` в `GameConcomitantActions::isConcomitant` у шагов процесса без `actionRuleCode` — это чинило два падавших теста `GameStrikeMysqlTest`.

## 7. Ручная проверка

1. Открыть черту `fire-breath` в редакторе правил: дар «Записывает заклинание в предмет» → Пасть (`maw`) + `flame-exhalation`. Открыть заклинание `flame-exhalation`: цель «Площадь (конус)», подпись о размере от мощи; урон `fire`, 3 ОД, вербальный компонент, `control {3|-1}`.
2. В редакторе персонажа Грогхаар проверить, что `fire-breath` — покупная черта за 1 ОС, требует «Пасть» и после покупки появляется путь «Простейшее волшебство»; две черты рогов видны в группе «Рога Грогхаар» и выбираются только по одной.
3. Попробовать сохранить обе черты рогов одновременно (например, прямым запросом) — сервер должен вернуть `CHARACTER_ABILITY_GROUP`.
4. В бою открыть «Заклинание»: цели в конусе видны сразу (без «доп. полей»), выбираются автокомплитом; «Сотворить» активна без ручного выбора пути. Отметить две цели: обе получают повреждения, в чате две строки, версии обоих листов обновлены.
5. Убедиться, что рога дают `+1 + размер(Магия)` к пробитию/прочности, а крылья — `+2` урона и `+3` пункта прочности (бонусы G2 не изменились).

## 8. Открытые вопросы

- Контроль заклинания — не меньше `{3|-1}`. Отсутствие Контроля задаёт путь `simple-magic`, а не карточка. Авто-попадание — 1 РУ остаётся.
- `experience_keyword_code` у `flame-exhalation` пуст: отдельной школы опыта нет, урон не растёт. Если появится «пиромансия», заклинание нужно переключить.
- Площадь и дальность улучшения взаимоисключающи: геометрии нет, поэтому `area` + `range` отклоняется сервером.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-12-03 | План написан. Решено: `area/cone` без геометрии, ручной список целей, серверный `selectLimit`, карточки `fire-breath` и двух рогов, миграция 108 от 107. |
| 2026-12-03 | PHP/TS/моки готовы. `composer stan`, `composer test:unit` (1711/5107), `GameStrikeMysqlTest` (219/10483), frontend Rule+Character+Game (320/2430), `vue-tsc`, eslint, prettier — зелёные. Попутно обнулён `null` в проверке сопутствующего действия. Миграция 108 — dry-run чистый; публикация ждёт подтверждения. |
| 2026-12-03 | **Ревизия 108 опубликована** (851 правило): `groghaar-horns`, `groghaar-horns-power`, `groghaar-horns-advantage`, `fire-breath` в `abilities-innate-individual` 3217–3220; вид `groghaar` получил автоматическую ссылку `fire-breath`. `fire-breath` в слайсе: `targeting: area`, `area: { shape: cone, size: { from: power } }`, 3 ОД, вербальный компонент. Повторная самопроверка: `composer stan`, unit 1724/5131 (1 skip), фронт 322 файла / 2445 тестов, `vue-tsc`/eslint/prettier — чисто. |
| 2026-12-03 | **Ревизии 113–114:** по просьбе автора `fire-breath` больше не выдаётся автоматически. Ссылка вида `groghaar` стала покупной (`automatic: false`), карточка получила цену 1 ОС и покупается напрямую, без пути магии (`multiple: false`, `domain_ref: null`); наследование тремя расами сохранено. |
| 2026-12-06 | **Ревизия 117:** цена обеих черт рогов поднята с 1 до 2 ОС. Заодно исправлен отказ сохранения `has_ability natural-horns`: автоматические расовые коды терялись при повторной проверке требований в `CharacterAbilityActivity`; сообщение об отказе теперь называет карточку. |
| 2026-12-06 | **Ревизия 118:** `fire-breath` — простейшее заклинание: `control 0`, гранты `magic_path(simple-magic)` и `item_recorded_spell(maw, fire-breath)`, требование `natural-maw`. Диалог каста: цели вынесены из «доп. полей», площадь выбирается автокомплитом, запись под путём записей берётся из носителя, без записи каст заблокирован. Попутно исправлен площадной каст через `game.runAction`: цели с `expectedVersion` больше не теряются, `side` получает только `type/id`. Строка «поражает N повреждений» получила `[i]` с уроном, типом урона, сопротивлением и РУ каста. |
| 2026-12-07 | M25: в `assisted`-сцене конус `fire-breath` считается по фигурам (90°, длина из мощи), клиент автоматически выбирает цели, сервер сверяет набор; ведущий может снять цель. В `freeform` остаётся ручной выбор. |
| 2026-12-16 | Наведение конуса в `assisted`-сцене: форма остаётся открытой с кнопкой «Направить», ось «Пламенного выдоха» смещается в пределах ±45° от взгляда, цели обновляются вживую и показываются списком с подсветкой на карте, виден силуэт конуса; одиночный клик фиксирует направление, двойной клик или кнопка панели творят; сервер проверяет `areaDirection` и пересчитывает набор. |
| 2026-12-16 | Пламя «Пламенного выдоха» на сцене: лист `fire-breath` — веер из 9 узких струй PixelFX `fire/fire-breath` (±44°, α 0.45) с мягкой маской по сектору 90° и радиусу `reach`; эффект каста привязан к `anchor: area`, сервер передаёт размер конуса в ипари и ось (`areaDirection` или взгляд кастера), сцена ставит один заказ от вершины и растягивает лист по длине конуса. Ревизия 133 — миграция `tools/rule-migrate-133.php`. |
| 2026-12-09 | **Ревизия 125:** `fire-breath` разделён на черту «Огненное дыхание» и заклинание `flame-exhalation` («Пламенный выдох»). Черта пишет заклинание в Пасть и даёт `simple-magic`; у заклинания `control {3|-1}`, пустые ступени опыта. `magic-reinforcement` получил `control {3|-1}`. Валидатор и редактор приведены к канону: один шаг процесса с self-edge, `emergency` без эффектов, `action_effects` у trait/feature, пустые ступени урона, `action_cost` у sustained. |
