# План M24 — эффекты заклинаний и магические инструменты

**Статус:** ~В РАБОТЕ~, 2026-12-06. Решения по форме приняты: единый список
`effects[]`, инструмент — предмет, выбор по `inventoryId`, автовыбор только как
удобство. PHP/VUE/МОК написаны; ревизия 116 опубликована (854 правила, каталог
24), ревизия 117 подняла цену рогов до 2 ОС; полный прогон зелёный. Осталась
ручная проверка автора.

**Реализация:** ~PHP~, ~VUE~, ~МОК~, контент ревизий 116–117 (от 115).

**Опираться на:** ~PHP~ (`Rule/Dto/Spec/Ability/SpellUpgrade`,
`Rule/Dto/Spec/Ability/SpellCastEffect` (новый),
`Rule/Dto/Spec/Ability/SpellUpgradeScope` (новый),
`Rule/Dto/Spec/Ability/SpellUpgradeSteps` (новый),
`Rule/Spec/AbilityCombat::spellUpgrade`,
`Rule/Spec/SpellCastEffects` (новый общий парсер),
`Rule/Dto/Spec/Item/ItemSpec`, `Rule/Dto/Spec/Item/Op/SpellEffectOp` (новый),
`Rule/Dto/Spec/Item/Op/ItemModifierOp`, `Rule/Spec/ItemSpecs`,
`Rule/Spec/ItemModifiers`, `Rule/Spec/ItemModifierOperations`,
`Rule/Spec/ItemModifierOperationWhen`, `Rule/Spec/ItemModifierOperationItems`,
`Character/Service/Sheet/CharacterEffectiveItems`,
`Character/Service/Sheet/Spec/CharacterItemRecorded`,
`Game/Dto/GameSpellCastAppliedUpgrade`, `Game/Dto/GameSpellCastUpgradeResolution`,
`Game/Dto/GameSpellCastInstrument` (новый), `Game/Service/GameSpellCastBody`,
`Game/Service/GameRunActionSpellBody`, `Game/Service/GameRunActionSpellDeclare`,
`Game/Service/GameSpellTouchBody`, `Game/Service/GameSpellTouchFacts`,
`Game/Service/GameSpellCastFacts`, `Game/Service/GameSpellCastUpgrades`,
`Game/Service/GameSpellCastInstrumentResolver` (новый),
`Game/Service/GameSpellCastCheck`, `Game/Service/GameSpellCastDamage`,
`Game/Service/GameSpellCastView`, `Game/Service/GameSpellCastChat`,
`Game/Service/GameSpellCharge`, `Game/Service/GameActiveSpellCreate`,
`Game/Service/GameActiveEffectCreate`),
~VUE~ (`SpellCastDialog`, `SpellCastUpgradeList`, `SpellCastUpgradeService`,
`SpellCastInstrumentService` (новый), `SpellUpgradeNormalizer` (новый),
`SpellCastOptionsService`, `ElectrochargeService`, `AbilityEditor`,
`AbilitySpecService`, `RuleValidationService`, `ItemModifierOpsEditor`,
`ItemModifierService`, `GrantedItemService`, `ItemCard`, `AbilityCard`,
`ItemStorageService`, `CharacterOverviewService`, `RuleViewLabelService`,
`ITEM_MODIFIER_OP_TYPE_OPTIONS`, `GamePhpSpellCastRequest`,
`GamePhpSpellCastPayload`, `GamePhpSpellCastResult`,
DTO `SpellUpgrade` / `SpellCastEffect` / `SpellUpgradeScope` /
`SpellUpgradeSteps` / `ItemSpec` / `ItemModifierOp`),
~МОК~ (`mockSpellImport`, `mockRuleImport`, `mockModsImport`, `mockItemImport`,
`mockKeywords`).

**Родитель:** [`spell-real-roadmap.md`](spell-real-roadmap.md), шаг M24.
**Связанные:** [`spell-real-plan-02-spell-upgrades.md`](spell-real-plan-02-spell-upgrades.md),
[`groghaar-plan-07-horns-breath.md`](groghaar-plan-07-horns-breath.md),
[`groghaar-concept.md`](groghaar-concept.md) §7,
[`spell-inventory-01.md`](spell-inventory-01.md),
[`game-plan-46-spell-cast.md`](game-plan-46-spell-cast.md).

## 1. Контекст и дефект

Сейчас `spell_upgrade` — плоский объект: `action_point_delta`,
`check_advantage`, `resistance_penetration_per_step`, `range`,
`resource_spend`, `chain`, `charge_cap`, `state_permanence`, плюс
`any_path` / `any_spell` / `keyword_codes` как применимость. Форма рабочая, но
она смешивает две разные вещи:

1. **Выбираемое улучшение каста** — игрок отмечает его в диалоге, у него есть
   шаги `x`, и пробитие «стоит» `+1` Требуемой мощи за шаг.
2. **Инструмент/пассивный источник** — бонус не выбирается как улучшение, не
   имеет шагов и не обязан повышать Требуемую мощь.

Из-за этого рога Грогхаар были записаны как `spell_upgrade` с
`resistance_penetration_per_step: 2`: получился клон «Пронзающего волшебства»
(2 ОР, любой волшебник) за 1 ОС, с шагами и скрытой платой мощью. Оригинал же
описывал **магический инструмент**: пара рогов даёт 4 пробития (2 за рог), не
усложняет каст и не добавляет ОД; использовать рога и посох одновременно
нельзя.

Этап M24 вводит конструктор: типизированный список эффектов и отдельный
источник «инструмент», выбираемый на каст.

## 2. Границы

Входит:

- `SpellCastEffect[]` — единая каноническая форма эффектов для улучшений каста и
  инструментов;
- пакет `spell_upgrade` (`activation`, `effects`, `scope`, `steps`) и адаптер
  старой плоской формы для старых ревизий;
- предмет-инструмент: keyword `spell-instrument`, поле `spell_effects` в
  `ItemSpec`, операция `spell_effect` у `item_modifier`;
- выбор инструмента на каст по `inventoryId`, серверная проверка и применение
  только его эффектов;
- интерфейс выбора инструмента, автовыбор и предпросмотр;
- перевод рогов Грогхаар на item modifier + `spell_effect`;
- перевод оставшихся 10 карточек с плоским `spell_upgrade` на пакеты;
- миграция 116 (от 115), моки, тесты, документация.

Не входит:

- новые школы, заклинания и типы урона;
- износ, поломка и расход инструментов (рога не расходуются; посохи — позже);
- несколько инструментов в одном касте;
- новая модель рук и компонентов сверх существующего `occupy_hands`;
- перебалансировка `piercing-magic` (остаётся 2 ОР);
- слияние `dragon-horns` с расовой чертой рогов: драконьи рога остаются
  отдельной карточкой 1 ОС с требованием Магии ≥ 4;
- инструменты как отдельный `RuleType`: инструмент — предмет с keyword.

## 3. Решения

1. **Полная унификация.** Все 10 оставшихся карточек с `spell_upgrade`
   переводятся на `{ activation, effects[], scope?, steps? }` в ревизии 116.
   Плоская форма остаётся только адаптером чтения для старых ревизий; новый
   контент и редактор пишут пакет.
2. **Инструмент — предмет.** Рога — предмет `horns`, а не свойство способности.
   Способность покупает и открывает модификатор (`item_modification`), предмет
   несёт эффект. Посох в будущем — такой же предмет с `spell-instrument` и
   своими `spell_effects`; отдельного кода под предмет не будет.
3. **Один инструмент на каст.** В запросе ровно один `instrumentInventoryId`.
   Сервер применяет только эффекты этого предмета. Рога и посох не
   складываются: выбор инструмента — это и есть выбор бонуса.
4. **Экземпляр, а не код.** Инструмент выбирается по `inventoryId` строки
   инвентаря (как `usedPower.source.inventoryId`), а не по коду правила: два
   одинаковых посоха с разными модификаторами должны различаться.
5. **Инструмент по умолчанию не повышает Требуемую мощь и не добавляет ОД.**
   Его эффекты фиксированы. Плата мощью/ОД возможна только если её явно
   задаёт сам эффект; в контенте 116 таких инструментов нет.
6. **Автовыбор — только удобство.** Клиент по умолчанию выбирает последний
   использованный инструмент этого кастера; если его нет — первый
   экипированный/врождённый инструмент с эффектами; иначе «Без инструмента».
   Выбор можно снять. Сервер автовыбор не делает: принимает явный id или
   отсутствие.
7. **Рога: 4 пробития / 2 преимущества.** Пара рогов — один предмет. Вариант
   «Магическая мощь» даёт `resistance_penetration: 4`; вариант «Магическое
   превосходство» — `check_advantage: 2` с источником `groghaar-horns`. Без
   шагов, без `x`, без Требуемой мощи, без ОД.
8. **Драконьи рога отдельно.** `dragon-horns` (1 ОС, Магия ≥ 4, пробитие и
   прочность оружия) не входит в инструмент и не сливается с расовой чертой.
9. **Инструмент — не улучшение.** В `GameSpellCastUpgradeResolution` он живёт
   отдельным полем, а не в `applied`: иначе код предмета попадёт в
   `applied_upgrade_codes`, чат и ответ каста как улучшение. Общие итоги
   (пробитие, преимущества, мощь) считаются и по улучшениям, и по
   инструменту, но список `applied` остаётся только списком выбранных
   `cast`-пакетов.

## 4. Схема

### 4.1. `SpellCastEffect`

Имя `SpellEffect` уже занято эффектом доставки заклинания
(`Rule/Dto/Spec/Ability/SpellEffect` — `sense`/`state`/`defense`). Новый
примитив называется `SpellCastEffect`, чтобы не столкнуть два разных
контракта в одном FQN; на фронте так же уже есть `SpellEffectDto`.

```ts
type SpellCastEffect =
  | { type: 'action_points'; value: number }
  | { type: 'resistance_penetration'; value: number;
      per_step?: boolean; source?: string }
  | { type: 'check_advantage'; value: number; source?: string }
  | { type: 'range'; power_per_step: number; control_base: number }
  | { type: 'resource_spend'; resource_kind: 'item_mana';
      power_per_spend: number; control_per_spend: number }
  | { type: 'chain'; min: DimensionalNumberValue;
      retarget: 'from_last_hit'; same_target: 'via_other';
      damage_size_per_hop: number }
  | { type: 'charge_cap'; base: number; steps: ChargeCapStep[];
      experience_keyword_code: string }
  | { type: 'state_permanence' };
```

PHP-представление — один `final class SpellCastEffect` с дискриминатором
`type` и типизированными полями (не новый интерфейс): `getType()`,
`getValue()`, `isPerStep()`, `getSource()`, `getPowerPerStep()`,
`getControlBase()`, `getResourceKind()`, `getPowerPerSpend()`,
`getControlPerSpend()`, `getChain()`, `getChargeCap()`. Парсер
`SpellCastEffects` проверяет, что для выбранного `type` заданы только его
поля; неизвестный тип и лишние поля — `RuleSpecShapeException`. У парсера два
режима: `upgrade` (все типы) и `instrument` (только `action_points`,
`check_advantage`, `resistance_penetration` без `per_step`,
`state_permanence`); режим задаёт `AbilityCombat`/`ItemSpecs`/`ItemModifiers`
и не даёт предмету получить неисполняемый эффект.

Общие ограничения значений:

- `action_points.value` — целое (может быть отрицательным, как старая
  `action_point_delta`);
- `resistance_penetration.value` — целое `> 0`; `per_step` — только `bool`;
- `check_advantage.value` — целое; `source` — непустая строка или отсутствует;
- `range.power_per_step` — целое `>= 1`, `range.control_base` — целое `>= 0`;
- `resource_spend.resource_kind` — только `item_mana`,
  `power_per_spend >= 1`, `control_per_spend <= 0`;
- `chain` и `charge_cap` разбираются существующими `SpellChain` /
  `SpellChargeCap` и сохраняют их проверки;
- `state_permanence` не имеет числовых полей.

В одном пакете допускается несколько `action_points`,
`resistance_penetration` и `check_advantage`; они складываются по правилам
§5.2. Эффекты `range`, `resource_spend`, `chain`, `charge_cap` и
`state_permanence` в одном пакете не повторяются — второй такой эффект даёт
`RuleSpecShapeException`, иначе сводка `GameSpellCastAppliedUpgrade` стала бы
неоднозначной.

Пошаговость задаётся явно, а не угадывается по наличию `steps`:

- `resistance_penetration.per_step: true` — величина умножается на выбранное
  число шагов; без флага (или `false`) — фиксированная величина. Пример:
  `piercing-magic` — `value: 2, per_step: true`; рога — `value: 4` без флага.
- `range` и `resource_spend` всегда пошаговые: число шагов для них — это
  `selectedValue` из запроса (дальность `N` или число займов). Пакет с ними
  обязан получить `value`; `0` допустим только если эффект не выбран.
- `action_points`, `check_advantage`, `chain`, `charge_cap`,
  `state_permanence` — фиксированные. `steps` на них не влияет.
- Если в пакете нет ни одного пошагового эффекта, `upgrades[].value` должен
  отсутствовать или быть `0`; иначе `GAME_INVALID`.
- Если в пакете есть пошаговый эффект, `upgrades[].value` по умолчанию `1`.

Соответствие старым полям:

| Старое поле | Новый эффект |
| --- | --- |
| `action_point_delta` | `action_points` |
| `check_advantage` + `check_advantage_source` | `check_advantage` + `source` |
| `resistance_penetration_per_step` | `resistance_penetration` + `per_step: true`; цена шага — в `steps.required_power_per_step` |
| `range` | `range` (пошаговый по определению) |
| `resource_spend` | `resource_spend` (пошаговый по определению) |
| `chain` | `chain` |
| `charge_cap` | `charge_cap` |
| `state_permanence` | `state_permanence` |

`value` у пошагового эффекта — величина за один шаг (у `range` это предел
дальности за шаг, у `resource_spend` — мощь/контроль за шаг пробития). Число
шагов `x` — общее для пакета, а не для эффекта; оно приходит в
`upgrades[].value` и в пакете не хранится. Для фиксированного эффекта
`value` — итоговая величина, шаги на неё не влияют.

### 4.2. Пакет `spell_upgrade`

```ts
interface SpellUpgrade {
  activation: 'cast' | 'passive';
  effects: SpellCastEffect[];
  scope?: SpellUpgradeScope;
  steps?: SpellUpgradeSteps;
}

interface SpellUpgradeScope {
  spell?: 'any' | 'parent' | 'code';
  code?: string;
  path?: 'any' | 'own';
  keywords?: string[];
}

interface SpellUpgradeSteps {
  max?: number | null;
  required_power_per_step?: number;
}
```

PHP: `SpellUpgrade` получает `getActivation()`, `getEffects()`,
`getScope()`, `getSteps()`; `SpellUpgradeScope` и `SpellUpgradeSteps` —
отдельные DTO с значениями по умолчанию. Старые плоские геттеры
(`getActionPointDelta()`, `getRange()`, `getChargeCap()` и т.п.) не
сохраняются: все потребители читают `getEffects()`, а плоскую форму строит
только адаптер при разборе старой ревизии.

- `activation: 'cast'` — выбирается в диалоге. `'passive'` — не выбирается в
  касте; его читает собственный потребитель правила (в первом срезе —
  `GameSpellCharge` / `ElectrochargeService` для `charge_cap`). Пассивные
  пакеты не подмешиваются в кастовую сборку автоматически.
- `charge_cap` допустим только при `activation: 'passive'`; `cast`-пакет с
  `charge_cap` — ошибка формы. В первом срезе `passive`-пакет содержит ровно
  один `charge_cap` и не содержит других эффектов: иначе часть пакета молча
  игнорировалась бы потребителем заряда.
- `scope` необязателен. Если его нет: `spell` = `parent`, когда
  `parent_ability_code` непустой, иначе `any`; `path` = `own`;
  `keywords` = `[]`. Это повторяет умолчания старой плоской формы.
- `scope.spell`: `any` — без родителя; `parent` — родитель из
  `parent_ability_code`; `code` — конкретное заклинание из `scope.code`.
  `spell: any` отключает **только** проверку родителя; путь проверяется
  отдельно.
- `scope.path`: `any` — путь не проверяется; `own` — домен экземпляра
  должен быть своим или включённым путём каста
  (`CharacterStudyPaths::reaches`, а не строгое равенство). `spell: any` +
  `path: own` — любое заклинание, но только на своём/включённом пути;
  `spell: any` + `path: any` — без ограничений.
- `scope.keywords` — обязательные признаки заклинания (все сразу).
- `scope.spell: 'parent'` требует непустой `parent_ability_code`;
  `scope.spell: 'code'` требует непустой `scope.code` и запрещает
  `scope.code` при других значениях `spell`. Нарушение — ошибка формы.
- Пакет и старая плоская форма различаются наличием `effects`: если ключ
  `effects` есть — читается только пакет, старые поля (`action_point_delta`,
  `range`, `any_spell` и т.п.) в нём запрещены; если `effects` нет — работает
  адаптер старой формы. Смешивать обе формы в одном объекте нельзя.
- `steps.required_power_per_step` — целое `>= 0`: сколько Требуемой мощи
  добавляет один шаг пакета. По умолчанию `0`; адаптер старого
  `resistance_penetration_per_step` ставит `1`. `range` добавляет мощь через
  собственный `power_per_step`, `resource_spend` — через `power_per_spend`.
  `resistance_penetration.per_step: true` требует блок `steps` (хотя бы с
  `required_power_per_step: 0`); без него — ошибка формы. Так автор не
  получит бесплатное пошаговое пробитие по опечатке.
- `steps.max` — необязательный целый предел `> 0`; в контенте 116 не
  используется.
- `domain_ref` остаётся метаданными редактора (какой вид домена выбирать) и в
  runtime не читается, как и раньше.

### 4.3. Инструмент предмета

- Keyword `spell-instrument` («Магический инструмент») на самом предмете
  (не через `keyword`-операцию модификатора).
- `ItemSpec.spell_effects: SpellCastEffect[]` — эффекты предмета; база и
  модификаторы складываются.
- `item_modifier` получает операцию `spell_effect` с новой веткой
  `SpellEffectOp`, которая хранит один `SpellCastEffect`:

```json
{
  "type": "spell_effect",
  "effect": { "type": "resistance_penetration", "value": 4 }
}
```

- `spell_effect` — отдельная ветка `ItemModifierOp`, а не числовая операция:
  `ItemModifierOperationWhen::targets()` возвращает `[]`;
  `ItemModifierOperations::apply()` проверяет `when` тем же
  `ItemModifierOperationWhen::matches()`, собирает эффекты отдельно и не
  short-circuit'ит, если числовых вкладов нет;
  `ItemModifierOperationItems::write()` дописывает эффекты к базовым, а
  `slots()` сохраняет их. На фронте то же делает
  `ItemModifierService.applyStack()`/`applyOp()`; `spell_effect` не должен
  размножаться по нескольким scope.
- Эффективный предмет считает `CharacterEffectiveItems`; он уже применяет
  `item_modification`, поэтому рога получают эффект от купленной черты.
- Инструмент без `spell_effects` допустим (проводник без бонуса), но в
  селекторе показываются только инструменты с эффектами.

## 5. Runtime

### 5.1. Запрос

- `GamePhpSpellCastRequest`, `GamePhpSpellCastPayload` (касательный каст),
  `CastGameSpellInput` и контекст `game.runAction` получают новое поле
  `instrumentInventoryId?: number`; в `CastGameSpellInput` оно добавляется в
  конец конструктора, чтобы не сдвигать существующие позиционные вызовы.
- `GameSpellCastBody`, `GameRunActionSpellBody` и `GameSpellTouchBody`
  нормализуют его как положительный `int` или `null`; каждый из трёх
  whitelist'ов ключей должен явно разрешить новое поле.
  `GameRunActionSpellDeclare` передаёт его в позиционный конструктор
  `CastGameSpellInput`, `GameSpellTouchFacts` кладёт его в тело касательного
  каста рядом с `upgrades`.
- Новый `GameSpellCastInstrumentResolver` получает срез, сырой документ
  `caster['choices']`, `CharacterChoices`, лист кастера и
  `instrumentInventoryId`. Он находит строку инвентаря по `id`, берёт
  `ruleCode` и `modifiers`, разворачивает способности `CharacterChoices` в
  плоский список `{ruleCode, level}` и считает эффективный spec через
  `CharacterEffectiveItems::forItem($slice, raceCode, abilities, itemCode,
  modifiers)`. Проверки:
  - строка принадлежит кастеру (ищем только в `caster['choices']['inventory']`);
  - предмет экипирован (`row.equipped === true`) или врождён
    (`ItemSpec::isInnate()`);
  - keyword `spell-instrument` есть у живой карточки предмета; keyword,
    добавленный модификатором, инструментом не делает;
  - предмет не является расходуемым компонентом (сейчас таких нет).
- Резолвер возвращает `GameSpellCastInstrument` (inventoryId, код, имя,
  `SpellCastEffect[]`) или `null`. Пустой `spell_effects` допустим: это
  инструмент-проводник без бонуса; сервер принимает его, но селектор его не
  показывает.
- `GameSpellCastFacts` вызывает резолвер до `GameSpellCastUpgrades::resolve`
  и передаёт `GameSpellCastInstrument` в разрешение. Ошибка — `GAME_INVALID`
  до списания ОД, броска и записи листа.
- Эффекты инструмента клиент не присылает; сервер читает только `id` строки
  и эффективный предмет.

### 5.2. Сборка эффектов

`GameSpellCastUpgrades` собирает два источника:

1. выбранные `cast`-пакеты из `upgrades`;
2. эффекты выбранного инструмента.

`passive`-пакеты в кастовую сборку не попадают: их читает собственный
потребитель правила (`GameSpellCharge` / `ElectrochargeService` для
`charge_cap`). Если `passive`-код пришёл в `upgrades`, это `GAME_INVALID`:
пассивный источник нельзя выбрать как улучшение.

Для каждого `cast`-пакета проверяется scope (заклинание, путь, признаки);
это касается и записи в предмете (`recordedCodes`), поэтому
`assertRecorded` получает `pathCode` и проверяет `scope.path` так же, как
`assertApplicable`. Эффекты инструмента в первом срезе scope не имеют и
применяются к любому касту. Затем эффекты складываются.

`selectedValue` — это `upgrades[].value` выбранного пакета. Если в пакете есть
пошаговый эффект, по умолчанию `1`; если пошаговых эффектов нет — `0`
(и пришедшее ненулевое значение отвергается). `steps.max`, если задан,
ограничивает `selectedValue` сверху; превышение — `GAME_INVALID`.

```text
actionPoints          = Σ action_points.value

requiredPowerDelta    = Σ selectedValue × (steps.required_power_per_step ?? 0)
                      + Σ selectedValue × range.power_per_step

requiredControlDelta  = Σ range.control_base

resistancePenetration = Σ resistance_penetration.value (fixed)
                      + Σ selectedValue × resistance_penetration.value (per_step)

advantages            = Σ check_advantage по source (одинаковый source — max)
checkAdvantage        = Σ max(check_advantage) по source

rangeLimit            = max(selectedValue) по range-эффектам пакетов
usedPowerDelta        = Σ selectedValue × resource_spend.power_per_spend
availableControlDelta = Σ selectedValue × resource_spend.control_per_spend

chain / chargeCap     = не более одного каждого; chargeCap только passive
statePermanence       = any true
```

`GameSpellCastAppliedUpgrade` остаётся сводкой одного пакета: `actionPoints`,
`checkAdvantage`, `requiredPowerDelta` и `resistancePenetration` считаются по
формулам выше; `getAdvantages()` в разрешении — авторитетный список
преимуществ. `range`, `resource_spend`, `chain`, `charge_cap` и
`state_permanence` в одном пакете не повторяются (см. §4.1), поэтому сводка
однозначна.

`piercing-magic`: `resistance_penetration { value: 2, per_step: true }`,
`steps.required_power_per_step: 1` → за `x` шагов `2x` пробития и `+x`
Требуемой мощи. `gaze-curse`: `range { power_per_step: 1, control_base: 2 }`
→ `+x` Требуемой мощи, `+2` Требуемого контроля и предел `x` ипари.
`magic-skin`: `resource_spend` → сдвиг используемой мощи и доступного
контроля, Требуемая мощь не растёт.

Эффекты инструмента по умолчанию фиксированные: `selectedValue` к ним не
применяется, `requiredPowerDelta`/`requiredControlDelta` они не добавляют. В
первом срезе в `spell_effects` инструмента допустимы `action_points`,
`check_advantage`, `resistance_penetration` (без `per_step`) и
`state_permanence`. `range`, `resource_spend`, `per_step`, `chain` и
`charge_cap` — ошибка `RuleSpecShapeException`: для цепи нужен код правила
источника, а заряд — свойство заклинания, а не предмета. Расширять этот
набор — отдельная задача. Если у `check_advantage` инструмента нет `source`,
источником считается код предмета; у улучшения — код правила.

`charge_cap` не применяется к самому касту: его читает `GameSpellCharge`
(потолок зарядов заклинания); в кастовой сборке он игнорируется.

Инструмент хранится в `GameSpellCastUpgradeResolution` отдельным полем
(`GameSpellCastInstrument|null`, в конструкторе по умолчанию `null`, чтобы не
ломать прямые сборки в тестах), а не в `applied`.
Итоги (`getResistancePenetration()`, `getAdvantages()`,
`getRequiredPowerDelta()`, `getActionPointDelta()`, `hasStatePermanence()` и
т.д.) включают и улучшения, и инструмент; `getApplied()`,
`getResourceSpends()`, `isRange()`, `getRangeLimit()` и
`GameActiveSpellCreate::upgradeCodes()` — только улучшения.
`isEmpty()` возвращает `true` только когда нет ни улучшений, ни инструмента;
`GameSpellCastChat` печатает инструмент отдельной строкой и не теряет его
из-за раннего выхода по пустому `applied`.

### 5.3. Совместимость

- Старый плоский `spell_upgrade` читается адаптером в пакет:
  - `activation: 'passive'`, если единственный содержательный эффект —
    `charge_cap` (нулевые `action_point_delta` и пустые поля не считаются),
    иначе `'cast'`;
  - поля → эффекты по таблице §4.1;
  - `resistance_penetration_per_step` → `resistance_penetration` с
    `per_step: true` и `steps.required_power_per_step: 1`;
  - `scope.spell`: `any`, если `any_spell: true`; `parent`, если
    `parent_ability_code` непустой; иначе `any`;
  - `scope.path`: `any`, если `any_spell: true` **или** `any_path: true`;
    иначе `own`;
  - `keyword_codes` → `scope.keywords`;
  - `steps` создаётся только для `resistance_penetration_per_step`; `range` и
    `resource_spend` сохраняют пошаговость внутри эффекта.
- Проверка адаптера на старых карточках:
  - `careful-magic` (нет parent, нет `any_*`) → `spell: any`, `path: own`;
  - `chain-lightning` (parent `lightning-strike`) → `spell: parent`,
    `path: own`;
  - `magic-skin` (`any_spell: true`) → `spell: any`, `path: any`;
  - `piercing-magic` (`any_path: true`) → `spell: any`, `path: any`.
- Новые ревизии хранят пакет; старые ревизии продолжают читаться PHP-адаптером.
- Все PHP-потребители читают эффекты пакета. `GameSpellCharge` больше не
  вызывает `SpellUpgrade::getChargeCap()`, а ищет `charge_cap` в
  `effects[]`; старых плоских геттеров у DTO нет.
- Фронт получает и старые ревизии (игра/просмотр могут быть привязаны к
  ревизии ≤ 115), поэтому плоскую форму там приводит один
  `SpellUpgradeNormalizer` по тем же правилам, что PHP-адаптер. Его
  используют `SpellCastUpgradeService`, `ElectrochargeService`,
  `ItemStorageService`, `RuleValidationService`, `AbilityCard`,
  `AbilityEditor` и `SpellCastDialog` при открытии старой карточки. Новый
  контент и сохранение всегда пишут пакет.
- Если в `upgrades` пришёл `passive`-код, отказ: пассивный источник
  выбирать нельзя. Код предмета в `upgrades` отвергается уже потому, что это
  не `ability`.

## 6. Клиент

- В диалоге каста — секция «Инструмент»: radio-список доступных инструментов
  плюс «Без инструмента». Показываются название и эффекты:
  «Рога Грогхаар — +4 пробития», «… — +2 преимущества», «Посох — …».
- Новый `SpellCastInstrumentService` строит список и считает эффект
  инструмента. Эффективный предмет собирается тем же путём, что в обзоре:
  собственные `modifierRuleCodes` строки **плюс**
  `GrantedItemService.modifierCodes({abilities, raceRuleCode}, itemCode,
  rules)`; затем `ItemModifierService.applyStack(spec, modifiers,
  itemModifierService.keywordCodes(itemRule, keywords))`. Без
  `GrantedItemService` рога не получат модификатор купленной черты и не
  попадут в селектор.
- Доступность: строка инвентаря экипирована или врождённая, у живой карточки
  предмета есть `spell-instrument` (не добавленный модификатором), в
  эффективном `spell_effects` есть хотя бы один эффект.
- Автовыбор: последний использованный инструмент этого кастера (небольшой
  store по id персонажа); иначе первый подходящий; иначе «Без инструмента».
  Если сохранённый id больше не доступен — выбор сбрасывается. Выбор
  снимается в любой момент; успешный обычный и касательный каст обновляют
  сохранённый id.
- `selectedInstrument` хранится в диалоге отдельно от
  `selectedUpgradeOptions`; в список улучшений и в `upgrades` запроса он не
  попадает. Предпросмотр складывает эффекты улучшений и инструмента
  (пробитие, преимущества, ОД, `state_permanence`); дальность и заём у
  инструмента в первом срезе отсутствуют.
- В `GamePhpSpellCastRequest` и `GamePhpSpellCastPayload` уходит только
  `instrumentInventoryId`; `SpellCastUpgradeService.requestOf()` инструмент не
  сериализует. `GamePhpSpellCastResult` получает `cast.instrument`:
  `{inventoryId, code, name}` или `null`, чтобы UI не принимал его за
  улучшение.
- `SpellCastUpgradeService` показывает только `cast`-пакеты: `activation:
  'passive'` отфильтровывается. `listApplicable`/`listRecorded` читают
  `scope`/`effects`, а не старые `any_*`/`keyword_codes`/поля эффектов.
  Фронтовый `SpellUpgradeNormalizer` приводит старую плоскую форму к пакету
  до всех проверок. `passive`-эффекты (заряды) читает свой потребитель
  (`GameSpellCharge` / `ElectrochargeService`).
- `ElectrochargeService` и `ItemStorageService` читают `charge_cap`/`chain`
  из нормализованных `effects[]`, а не из `spell_upgrade.charge_cap` и не из
  старого `chain`. Иначе старые ревизии и новые пакеты разойдутся.
- `RuleValidationService` валидирует пакет: `activation`, непустой `effects`,
  `scope`, `steps`, допустимые значения и комбинации эффектов; старую плоскую
  форму принимает через нормализатор. Старое условие «нет родителя — нужен
  `multiple` или `any_spell`» заменяется на «нет родителя допустимо при
  `scope.spell: 'any'`»; `scope.spell: 'parent'` без родителя — ошибка. Он же
  проверяет `ItemSpec.spell_effects` и операцию `spell_effect` по режиму
  `instrument`. `AbilitySpecService` создаёт пакет по умолчанию
  (`activation: 'cast'`, `effects: [{type: 'action_points', value: 1}]`),
  патчит его и конвертирует старую форму при сохранении.
- `RuleViewLabelService` и `ITEM_MODIFIER_OP_TYPE_OPTIONS` получают ветку
  `spell_effect`, `ItemModifierOpsEditor` — создание/редактирование эффекта;
  иначе редактор не сможет добавить операцию, а карточка — подписать её.
- TS DTO `SpellUpgrade` получает `activation`, `effects`, `scope`, `steps`;
  `SpellCastEffect` / `SpellUpgradeScope` / `SpellUpgradeSteps` типизируют
  пакет; `ItemSpec` — `spell_effects`; `ItemModifierOp` — ветку
  `spell_effect`.
- Карточка предмета показывает «Магический инструмент» и эффекты; редактор
  предмета — список `spell_effect`; карточка и редактор способности читают
  `activation`, `scope` и список эффектов, а не старые поля.
- Чат/результат: отдельная строка «Инструмент: Рога Грогхаар — 4 пробития»,
  без попадания в список «применяет улучшения».

## 7. Контент и миграция 116

Ревизия 115 уже опубликована миграцией движения (`stepHeight`), поэтому M24
не может занять её номер. Новая миграция — `tools/rule-migrate-116.php` от
115; `tools/rule-migrate-115.php` не переписывать.

### 7.1. Рога Грогхаар

- `horns`: добавить keyword `spell-instrument` («Магический инструмент»)
  через `IKeywords::getByCode()`/`add()` и дописать его id в
  `keyword_ids` карточки; описание дополняется «магический инструмент».
  В dry-run keyword только ищется; если его нет, для проверки spec берётся
  синтетический id, а `add()` вызывается лишь при `--commit`. Иначе dry-run
  меняет каталог признаков.
- Новые правила `item_modifier` — `groghaar-horns-power-upgrade` и
  `groghaar-horns-advantage-upgrade`. Коды с суффиксом `-upgrade` обязательны:
  коды `groghaar-horns-power` / `groghaar-horns-advantage` уже заняты
  чертами-способностями, и правило не может иметь два типа с одним кодом.
  Полная форма, а не только операция:
  ```json
  {
    "type_code": "racial",
    "applies": { "keyword_all": ["horns"], "keyword_any": [], "keyword_none": [] },
    "price": {},
    "effects": [{ "text": "Магический инструмент: +4 пробития." }],
    "operations": [{
      "type": "spell_effect",
      "effect": { "type": "resistance_penetration", "value": 4 }
    }]
  }
  ```
  `groghaar-horns-advantage-upgrade` — то же, но
  `"effect": { "type": "check_advantage", "value": 2, "source": "groghaar-horns" }`.
  `type_code` обязателен для `ItemModifiers::read()`; `price`, `effects`,
  `operations` — обычные поля `item_modifier`.
- Черты `groghaar-horns-power` / `groghaar-horns-advantage` (2 ОС, группа
  `groghaar-horns`, требование `natural-horns`):
  - убрать `spell_upgrade`;
  - добавить грант **в блок уровня**, как требует `AbilityGrants::blocks()`:
    ```json
    "grants": [{
      "level": 1,
      "grants": [{
        "type": "item_modification",
        "item_code": "horns",
        "modifier_code": "groghaar-horns-power-upgrade"
      }]
    }]
    ```
    (для advantage — `groghaar-horns-advantage-upgrade`);
  - описания: «Нерасходуемый материальный компонент и магический инструмент.
    Если сотворять через рога, заклинание игнорирует 4 Сопротивления магии
    цели.» / «…проверка сотворения получает 2 преимущества.»
- Группа и наследование тремя расами не меняются.

### 7.2. Перевод 10 карточек

| Карточка | activation | effects | scope |
| --- | --- | --- | --- |
| `careful-magic` | cast | `action_points 1`, `check_advantage 1` | spell any, path own |
| `chain-lightning` | cast | `action_points 1`, `chain` | spell parent `lightning-strike`, path own |
| `charge-accumulation` | passive | `charge_cap` | spell parent `lightning-generator`, path any (см. ниже) |
| `experienced-nolomant` | cast | `check_advantage 1` (source `mastery`) | spell any, path own, keywords `nolomancy` |
| `gaze-curse` | cast | `range { power_per_step 1, control_base 2 }` | spell any, path own, keywords `nolomancy` |
| `magic-skin` | cast | `resource_spend { item_mana, 2, -1 }` | spell any, path any |
| `nerve-control` | cast | `check_advantage 2` (source `mastery`) | spell any, path own, keywords `nolomancy`, `nervous-system` |
| `nerve-decay` | cast | `state_permanence` | spell any, path own, keywords `nolomancy`, `nervous-system`, `blocking` |
| `nerve-transformation` | cast | `state_permanence` | spell any, path own, keywords `nolomancy`, `nervous-system`, `blocking` |
| `piercing-magic` | cast | `resistance_penetration { value: 2, per_step: true }`; `steps.required_power_per_step: 1` | spell any, path any |

`domain_ref` сохраняется. `multiple` сохраняется. Пустые `false`-поля
(`state_permanence: false`) в эффекты не попадают.

`charge-accumulation` получает `path: any` намеренно: `GameSpellCharge` ищет
потолок по `parent_ability_code` и не знает путь каста, поэтому заряд не
должен зависеть от пути. Остальные пакеты сохраняют `path: own`, как в старой
форме.

### 7.3. Каталог и счёт

- Два новых `item_modifier` размещаются в `items-other` после существующих
  модификаторов (следующие sort order).
- Ревизия 116 от 115: **854 правила** (852 + 2 модификатора). Keyword
  `spell-instrument` — отдельная запись каталога признаков, в счёт правил не
  входит.
- Порядок обязателен: сначала PHP-парсеры (`SpellCastEffect`, пакет,
  `SpellUpgradeScope`/`Steps`, `ItemSpec`, `spell_effect`) и фронтовый
  DTO/нормализатор/валидатор, затем миграция 116. Иначе
  `RuleRevisionSpecGuard` увидит новые поля как битые, а редактор — как
  невалидные карточки.
- Каталог: section version 24 из-за двух размещений (после 23).
- Публикация выполнена 2026-12-05 после подтверждения автора: ревизия 116,
  854 правила, каталог 24, keyword `spell-instrument` (id 233), у `horns`
  `spell_effects`, два модификатора `-upgrade`; `migration 115` не затронута.
  Старые ревизии 115 и ниже читаются адаптером.
- Документация: `game-plan-46-spell-cast.md` получает `instrumentInventoryId`
  и `cast.instrument`; `spell-real-plan-02-spell-upgrades.md` ссылается на 116;
  `groghaar-*` уже поправлены на 116.

## 8. Тесты

Rule/PHP:

- `AbilityCombat` / `SpellUpgrade` / `SpellCastEffects`: разбор пакета,
  адаптер старой формы, отказ при пустых `effects`, неверном scope, неверных
  значениях, `per_step` без `steps`, `range`/`resource_spend` без шагов и
  смешении старой и новой формы в одном объекте.
- `SpellCastEffects`: закрытый список типов; лишние/недостающие поля;
  повтор `range`/`resource_spend`/`chain`/`charge_cap`/`state_permanence`;
  запрещённые для инструмента эффекты.
- `ItemSpecs` / `ItemModifiers` / `ItemModifierOperations`: `spell_effect`
  добавляет эффект; эффективный предмет содержит эффекты базы и
  модификаторов; операция без числовых вкладов не теряется из-за
  short-circuit `apply()`.
- `ItemModifierOperationItems`: `write()` и `slots()` сохраняют
  `spell_effects`.
- `CharacterEffectiveItems`: рога с купленной чертой получают 4/2; без черты —
  пусто.

Game/PHP:

- `GameSpellCastUpgradesTest`: пакет `+1 ОД +1 преимущество`; пошаговое
  пробитие с `required_power_per_step: 1`; `gaze-curse` даёт `+x` мощи и `+2`
  контроля; `magic-skin` не двигает Требуемую мощь; фиксированное пробитие
  инструмента 4 без роста Требуемой мощи; преимущество 2.
- `GameSpellCastInstrumentResolverTest`: строка ищется по `id`; врождённый
  предмет проходит без `equipped`; keyword `spell-instrument` читается с
  живой карточки, а не с модификатора; `item_modification` купленной черты
  даёт 4/2; пустой `spell_effects` допустим; чужой id/не экипирован/не
  инструмент — `GAME_INVALID`.
- `GameSpellCastBodyTest`: `instrumentInventoryId` — положительный int,
  отсутствие допустимо; мусор — `INVALID_PARAMS`.
- `GameRunActionSpellBodyTest`: то же поле в контексте `game.runAction`.
- `GameSpellTouchBodyTest` / `GameSpellTouchFactsTest`: поле проходит
  whitelist касательного блока и попадает в `prepare` как
  `instrumentInventoryId`.
- `GameSpellCastViewTest` / `GameActiveSpellRecordTest`: инструмент не попадает
  в `applied`, `upgrades` и `applied_upgrade_codes`, но виден в
  `cast.instrument`; `isEmpty()` не врёт при касте только с инструментом.
- `GameSpellCastChatTest`: отдельная строка инструмента печатается и не
  теряется из-за пустого `applied`.
- `GameActiveEffectCreateTest`: `state_permanence` инструмента делает эффект
  постоянным, хотя `applied` пуст.
- `GameStrikeMysqlTest`: каст с рогами игнорирует 4 сопротивления; без
  инструмента — нет; посох-мок исключает рога.
- `GameSpellChargeTest`: `charge_cap` читается из `effects[]` passive-пакета;
  `ElectrochargeService` — тот же контракт.

Front:

- `spellCastUpgrade.test.ts`: `cast`-пакеты, `+1 ОД +1 преимущество`,
  пошаговое пробитие, `gaze-curse`, `magic-skin`; инструмент в
  `selectedUpgradeOptions` не попадает.
- `SpellUpgradeNormalizer`: старые `careful-magic`, `chain-lightning`,
  `magic-skin`, `piercing-magic` дают те же scope, что PHP-адаптер; пакет
  проходит без изменений.
- `SpellCastInstrumentService` / `SpellCastDialog`: список инструментов,
  автовыбор последнего/первого, сброс недоступного id, снятие выбора,
  `instrumentInventoryId` в обычном и касательном касте; рога получают
  эффект через `GrantedItemService`, а не только из `modifierRuleCodes` строки.
- `RuleValidationService`: 10 мигрированных карточек валидны в пакетной форме;
  старые плоские карточки через нормализатор не дают ошибок.
- `AbilitySpecService`: создание/патч пакета, конвертация старого flat при
  сохранении.
- `ItemStorageService`: `chain-lightning` и `charge-accumulation` больше не
  предлагаются для записи в кристалл; старые ревизии — через нормализатор.
- `itemModifierService` / `ItemCard`: `spell_effect` применяется и
  отображается; эффект не дублируется при двух scope; `ItemSpec` /
  `ItemModifierOp` типизированы.
- `RuleViewLabelService` / `ITEM_MODIFIER_OP_TYPE_OPTIONS` /
  `ItemModifierOpsEditor`: `spell_effect` подписан, создаётся и
  редактируется.
- `characterOverview`: предмет-инструмент и его эффекты.

Миграция:

- dry-run 116 без ошибок; живой слайс: 854 правила, у рогов 4/2, у
  `piercing-magic` `per_step: true` и явный `required_power_per_step: 1`,
  `charge-accumulation` читается `GameSpellCharge`, старые ревизии 115 и ниже
  читаются адаптером, каталог 24, ревизия 115 не переписана.

Ручная проверка:

1. Грогхаар с рогами: в касте виден инструмент «Рога»; выбор даёт 4 пробития
   или 2 преимущества; без выбора — нет.
2. Снять выбор — бонус исчезает, каст не усложняется.
3. Посох-мок: выбор посоха убирает бонус рогов; выбор рогов убирает бонус
   посоха.
4. `careful-magic`: одна карточка даёт и `+1 ОД`, и `+1 преимущество`.
5. `piercing-magic`: по-прежнему `+1` Требуемой мощи за шаг.
6. Касательный каст с рогами: бонус сохраняется, инструмент не появляется в
   списке улучшений и в активном заклинании.

## 9. Открытые вопросы

- Нужен ли инструменту отдельный признак «проводник магии» сверх
  `spell-instrument`, или это разные оси (предел мощности vs бонус каста)?
  Сейчас считаем разными: `magic_conductor` не трогаем.
- Нужен ли `max` у `steps` в первом срезе? Поле закладывается, но контент 116
  его не использует.
- Должны ли эффекты инструмента фильтроваться по признакам заклинания
  (например, посох огня)? Схема допускает `scope` у пакета; у инструмента
  первый срез — без scope.
- Нужна ли инструменту цепь (`chain`)? В первом срезе запрещена: для
  `GameSpellCast`/`GameSpellChainPending` нужен код правила-источника, а у
  инструмента его нет. Это отдельная задача вместе с источником цепи.
- Что делать с `dragon-horns`, если автор позже захочет вернуть полный
  оригинал за 1 ОС? Решение отложено; текущая карточка остаётся отдельной.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-12-04 | План заведён. Решения: единый `effects[]`; инструмент — предмет с `spell-instrument` и `spell_effects`; выбор по `inventoryId`; один инструмент на каст; автовыбор последнего/первого как удобство; рога — 4 пробития / 2 преимущества; драконьи рога остаются отдельно. |
| 2026-12-04 | Перепроверка перед билдом. Зафиксированы: явный `per_step`; `selectedValue` вместо несуществующего `steps.value`; полная формула мощи/контроля/займа; инструмент отдельным полем разрешения, не в `applied`; гранты черт — блок `level → grants`; `charge-accumulation` — `path: any`; полный item-pipeline `spell_effect`; обязательные фронтовые `RuleValidationService`, `AbilitySpecService`, `ItemStorageService`, `ItemModifierService`; касательный каст через `GamePhpSpellCastPayload`. |
| 2026-12-04 | Вторая перепроверка. Исправлены блокеры: ревизия 116 (115 уже занята миграцией движения); новый примитив называется `SpellCastEffect`, потому что `SpellEffect` уже занят эффектом доставки; пассивные пакеты больше не подмешиваются в каст; ограничен набор эффектов инструмента; добавлены фронтовый `SpellUpgradeNormalizer` для старых ревизий и `GrantedItemService` для рогов; явно закрыты touch-парсеры, `isEmpty()`/чат, `state_permanence` инструмента, уникальность нескалярных эффектов и `RuleViewLabelService`/опции редактора. Модификаторы рогов переименованы в `groghaar-horns-power-upgrade` / `groghaar-horns-advantage-upgrade`, чтобы не столкнуться с кодами черт. |
| 2026-12-04 | Реализация. PHP: `SpellCastEffect`, пакет и адаптер, `spell_effects`/`spell_effect`, резолвер инструмента, `cast.instrument`, отдельное поле разрешения. VUE: `SpellUpgradeNormalizer`, `SpellCastInstrumentService`, инструмент в диалоге, `effects[]` в редакторе/валидаторе/карточках. МОК: рога, keyword, 4 карточки. Миграция `tools/rule-migrate-116.php` — dry-run зелёный: 854 правила, каталог 24. |
| 2026-12-05 | **Ревизия 116 опубликована** (`--commit` от 115): 854 правила, каталог 24, keyword `spell-instrument` id 233, у `horns` `spell_effects`, два модификатора `-upgrade`; 115 не переписана. Полный прогон `bash tools/test-full.sh` зелёный: phpstan 0, backend 2576 тестов / 35574 assertion (1 skip), frontend 502 файла / 3786 тестов. Осталась ручная проверка автора перед закрытием G8. |
| 2026-12-06 | Ручная проверка: сохранение рогов падало на `has_ability natural-horns`, хотя рога у аргхата автоматические. Причина — `CharacterAbilityActivity` при повторной проверке через `RequirementValues::withLevels()` терял автоматические расовые коды; исправлено, добавлен тест. Сообщение `CHARACTER_REQUIREMENT` теперь называет карточку. **Ревизия 117 опубликована:** `groghaar-horns-power` и `groghaar-horns-advantage` стоят 2 ОС, 854 правила, каталог 24. |
