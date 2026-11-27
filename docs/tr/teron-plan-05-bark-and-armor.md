# T4 — Кора и доспех

**Статус:** ~ПЛАН~, 2026-11-27 — решения Q75–Q86 закрыты, реализация не начата.
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — по решению пользователя шаг идёт в PHP+real, как T0–T3.
**Опираться на:** ~PHP~ (`ItemGrant`, `ItemSpec`/`ArmorBlock`/`DefenseSlot`/`ResistanceSlot`, `ItemModifierSpec` и `ItemModifierOperation*`, `CharacterItemInstances`, `CharacterSheetItems`, `CharacterCombatItemLayers`, `GameItemManaRefill`, `GameSpellMana`, `FormulaContext`), ~МОК~ (`ArmorBlock`, `DefenseSlot`, `ResistanceSlot`, `CharacteristicLimit`, `humanoid-body` как образец авто-гранта предметов), ~НЕ ОСНОВА~ (текущая реализация фронта как эталон поведения).

Канон: [`teron-concept.md`](teron-concept.md) §6, [`teron-concept-04-bark-and-armor.md`](teron-concept-04-bark-and-armor.md), [`teron-roadmap.md`](teron-roadmap.md) T4. Предыдущие шаги: [`teron-plan-04-woody-flesh.md`](teron-plan-04-woody-flesh.md) — T3 закрыт.

## 1. Цель и границы

Дать Терону кожу и доспех из концепта §6:

1. **Кожа** — общий врождённый предмет `skin`, который автоматически есть у всех эльфов; сам по себе пустой (0 защиты, 0 сопротивлений, 0 ёмкости).
2. **Одеревенелая кожа** — покупаемая черта Терона за 2 ОС: слой защиты `{2|0}` от `perfection`, надёжность 10, сопротивления электричеству 5 и магии 1 от источника `кожа`.
3. **Деревянный доспех** — покупаемая черта Терона за 1 ОС: врождённый `wood-armor` с защитой 10, сопротивлением электричеству 10, надёжностью 2 и лимитом «Проворство ≤ Телосложение».
4. **Волшебная кожа** — улучшение за ОС: снимает сопротивление магии кожи и даёт ёмкость маны 8 м.е.; защита от маны `{floor(мана/2)|0}` от того же `perfection`, поэтому при 8 м.е. итого 4.
5. **Большое покрытие** — улучшение за 1 ОС: надёжность доспеха 2→4, лимит Проворства ужесточается до `Телосложение − 2`.
6. **Магический доспех** — отдельный шаг T4d: поддерживаемое заклинание за 2 ОД, добавляющее к защите доспеха `[Сила поддержания]`.

**Новые примитивы:** грант `item_modification`, операции `item_modifier` `defense_slot` и `resistance_slot`, ёмкость маны `mana_capacity`, узлы формулы `item_mana` и `from_scalar`. Всё остальное — контент и переиспользование существующего.

**В шаг не входит:** Наросты (`body_part_modify` — итерация 2), Восстанавливаемость, еда/питьё/сон/долгий отдых (T5), перевод `DefenseSlot.defense` на формулу, изменение шкалы характеристик, публикация ревизии без dry-run и подтверждения, полный гейт без явной просьбы.

## 2. Решения

- **Q75. Базовая кожа — предмет `skin`, авто-выдача через автоматическую способность.** `skin`: `category: equipment`, `innate: true`, `cost_gm: null`, `weight: null`, без `armor`-слотов и без `storage`. Авто-способность `natural-skin` (`type: trait`, зона с ценой 0, `automatic: true`) даёт параметрless `ItemGrant(skin)` и вешается на вид `elves` — её наследуют все эльфы (Аэдо, Фэадор, Терон). Образец — `humanoid-body` с `ruka`/`noga`.
- **Q76. Паритет PHP/TS по параметрless-грантам — часть T4a.** TS уже материализует такие предметы (`RacialInnateGearService`), PHP — нет: `CharacterItemInstances::bindings` пропускает `ItemGrant` без `parameters`/`payload`. Исправить и покрыть тестом. Без этого `skin` появится в редакторе, но не в серверной сборке листа — та же болезнь, что была у T3 с неавтоматическими грантами.
- **Q77. Одеревенелая кожа — покупаемая карточка Терона, 2 ОС.** `bark-skin`: `zones.os = { kind: 'array', levels_cost: [2] }`, `automatic: false`, ссылка у `teron`. Даёт гранты `item_modification(skin, bark-skin-perfection)`; модификатор `bark-skin-perfection` содержит `defense_slot` (perfection, `{2|0}`, durability 10) и два `resistance_slot` (электричество 5, магия 1; source `кожа`, durability 10).
- **Q78. Деревянный доспех — покупаемая карточка Терона, 1 ОС.** `wood-armor`: врождённый предмет, выдаётся `ItemGrant(wood-armor)`; спека предмета: `defense_slots` — защита 10, durability 2, source `доспех`; `resistance_slots` — электричество 10; `characteristic_limits` — Проворство ≤ Телосложение. Снятие и потеря не моделируются: предмет врождённый и всегда надет.
- **Q79. Грант `item_modification`.** Новый тип в общем массиве `grants`: `{ type: 'item_modification', item_code, modifier_code }`, `level`/`permanent` как у остальных. Ссылается на обычное правило `item_modifier`; его `price` при гранте игнорируется, в шопе модификатор не появляется. Один грант — один модификатор, повторные гранты складываются. Примитив пригодится и для будущих врождённых рогов/клыков: `item_modifier` уже умеет `action_strength`, `min_strength`, `block`, `keyword`.
- **Q80. Операции слотов.** Новые op `item_modifier`:
  - `defense_slot`: `{ source_code, value: DimensionalFormula, durability?, protects_internal? }`;
  - `resistance_slot`: `{ damage_type_code, source_code, mode: add|set|remove, value?, size?, durability? }`.
  `defense_slot` не участвует в числовом схлопывании (`factor`/`delta`/`size`), а собирается отдельным проходом. Вклады одного source сравниваются по значению и побеждает наибольший — это то же правило «внутри источника сильнейший бонус», что и у боевых слоёв. `resistance_slot` с `mode: remove` адресует слот по паре «тип урона + источник».
- **Q81. Вычисляемое значение слоя — формула в операции, слот остаётся числовым.** `DefenseSlot.defense` не меняется: это персистентная `DimensionalNumber` во всех существующих доспехах, миграция не нужна. Формула живёт только в `defense_slot.value` и вычисляется при сборке эффективного предмета.
- **Q82. Новые узлы формулы.** Скалярный `item_mana` читает текущую ману **этого** предмета из `FormulaContext` (добавляется необязательное поле `itemMana`, лист в контекст не протекает); размерный `from_scalar` превращает скаляр в `{value|0}` (обратный `to_scalar`). Формула Волшебной кожи: `from_scalar(floor_div(item_mana, 2))`; формулы Одеревенелой кожи: `dimensional {2|0}`.
- **Q83. При 8 маны защита 4, а не 6.** Слои `{2|0}` и `{floor(мана/2)|0}` имеют один source `perfection`; побеждает наибольшее. Концепт §6 и `teron-concept-04` уже поправлены.
- **Q84. Ёмкость маны — плоское целое `mana_capacity` у предмета.** `ItemSpec` получает необязательное поле; `CharacterSheetItems` выпускает строку `sheet.items` для врождённого предмета с ёмкостью > 0, даже без `storage`-блока кристалла. `mana`/`manaMax` остаются целыми; `GameItemManaRefill` и `GameSpellMana` переиспользуются, признак «врождённое хранилище» расширяется на `mana_capacity > 0`.
- **Q85. Волшебная кожа требует Одеревенелую кожу.** `bark-skin` уже даёт сопротивление магии, которое снимается; без него карточка бессмысленна. Требование — обычное `requirements` карточки, не частная ветка. Родовой авто-`magic-resistance` Фэадора не снимается: снимается только слой `кожа`.
- **Q86. Эффективный предмет собирает один резолвер.** Новый `CharacterEffectiveItems` (PHP) и его TS-двойник: базовый spec → модификаторы строки инвентаря → гранты `item_modification` активных и автоматических способностей → слоты с формулами. Его используют боевые слои, `sheet.items`, источники магии, отображение и редактор. Числовые потребители без маны (цена в шопе) передают ману 0.

## 3. Форма

```json
// Грант в карточке
{ "type": "item_modification", "item_code": "skin", "modifier_code": "bark-skin-perfection" }

// Операция модификатора: слой защиты от совершенства
{
  "type": "defense_slot",
  "source_code": "perfection",
  "durability": 10,
  "value": { "node": "dimensional", "number": { "base": 2, "size": 0 } }
}

// Волшебная кожа: слой от маны и снятие сопротивления магии
{
  "type": "defense_slot",
  "source_code": "perfection",
  "durability": 10,
  "value": { "node": "from_scalar", "value": {
      "node": "floor_div",
      "dividend": { "node": "item_mana" },
      "divisor": 2
  } }
}
{
  "type": "resistance_slot",
  "damage_type_code": "magic",
  "source_code": "кожа",
  "mode": "remove"
}
```

Порядок сборки (обе стороны):

1. эффективный spec без формул: база + модификаторы строки + гранты `item_modification`;
2. `sheet.items`: `mana_capacity` → `manaMax`, `mana` из предыдущего листа;
3. слои с формулами: `defense_slot`/`resistance_slot` вычисляются с маной предмета, вклады одного source схлопываются по максимуму;
4. бой и отображение читают уже числовые слоты.

## 4. Карта файлов

### PHP (`www/mifrial/`)

- `modules/Roleplay/Rule/Dto/Spec/Ability/ItemModificationGrant.php` — новый грант.
- `modules/Roleplay/Rule/Spec/AbilityGrants.php` — разбор `item_modification`.
- `modules/Roleplay/Rule/Dto/Spec/Item/Op/DefenseSlotOp.php`, `ResistanceSlotOp.php` — новые операции.
- `modules/Roleplay/Rule/Spec/ItemModifiers.php` — разбор операций; `ItemModifierOperationWhen.php` — цели новых операций.
- `modules/Roleplay/Rule/Spec/ItemModifierOperationSlots.php` — сборка и схлопывание слотов (новый проход рядом с числами).
- `modules/Roleplay/Rule/Dto/Spec/Item/ItemSpec.php`, `Rule/Spec/ItemSpecs.php` — `mana_capacity`.
- `modules/Roleplay/Rule/Dto/Spec/Formula/Scalar/ItemManaScalar.php`, `Formula/FromScalarNode.php` — новые узлы.
- `modules/Roleplay/Rule/Spec/Formulas.php`, `modules/Roleplay/Rule/Service/FormulaEvaluations.php` — разбор и вычисление.
- `modules/Roleplay/Rule/Dto/FormulaContext.php` — `itemMana`.
- `modules/Roleplay/Character/Service/Save/CharacterItemInstances.php` — параметрless `ItemGrant`, без дублей.
- `modules/Roleplay/Character/Service/Sheet/CharacterEffectiveItems.php` — резолвер (новый).
- `modules/Roleplay/Character/Service/CharacterEquippedLive.php`, `CharacterCombatItemLayers.php`, `Sheet/CharacterSheetItems.php`, `Sheet/CharacterSheetSourcePowers.php`, `Sheet/CharacterSpellSourceBonus.php` — через резолвер.
- `modules/Roleplay/Character/Service/CharacterCombatLayers.php` — передаёт ману строк в слои.
- `modules/Roleplay/Game/Service/GameItemManaRefill.php` — врождённое хранилище по `mana_capacity`.
- `tools/rule-migrate-90.php` … `-93.php` — по шагу (номера уточняются при публикации).

### Frontend (`draft-front_1.2ds/`)

- `Rule/Dto/Ability/Grant.ts`, `Rule/Dto/Item/ItemSpecBase.ts`, `ItemModifier*` — новые формы.
- `Rule/Service` — разбор операций и узлов формулы; `Rule/Dto/Formula` — `item_mana`, `from_scalar`.
- `Character/Service/Overview/CharacterOverviewService.ts`, `CharacterEditorService.ts`, `RacialInnateGearService.ts` — эффективный предмет и слои.
- `Rule/Service/RuleViewLabelService.ts` — подписи гранта и операций.
- `Rule/Component/Editors/ItemEditor.vue`, `AbilityEditor.vue` — поля `mana_capacity`, `item_modification`, `defense_slot`, `resistance_slot`.
- `Rule/Mock/mockRuleImport.ts`, `mockRaceImport.ts`, `mockItemImport.ts`, `mockRules.ts` — контент.

### Документы

- `docs/tr/teron-plan-05-bark-and-armor.md` — этот файл.
- `docs/tr/teron-roadmap.md` — статус T4 и журнал.
- `docs/tr/teron-concept-04-bark-and-armor.md` — статус реализации после закрытия.

## 5. Порядок работ

- **T4a. Врождённые предметы.** `skin` + `natural-skin` на `elves`; паритет параметрless-грантов PHP/TS; тест «предмет появляется один раз, бесплатен, не занимает руки». Ревизия 90.
- **T4b. Модификаторы предметов.** Грант `item_modification`, резолвер, операции `defense_slot`/`resistance_slot` (без формул — фиксированные значения), карточки `bark-skin` 2 ОС и `wood-armor` 1 ОС; тесты слоёв и источников. Ревизия 91.
- **T4c. Мана и формула.** `mana_capacity`, узлы `item_mana`/`from_scalar`, защита от текущей маны, `magic-skin` (2→? ОС, см. открытые вопросы) и `great-coverage` 1 ОС; пополнение и трата из кожи. Ревизия 92.
- **T4d. Магический доспех.** Поддерживаемое заклинание и эффект на защиту доспеха; детальный план пишется при старте. Ревизия 93.

После каждого шага: `composer stan` + `composer test:unit` + затронутые модули; на фронте — `npx vitest run <файл>`; dry-run миграции, публикация только по подтверждению, затем ручная проверка. Полный гейт — после ручной проверки и явной просьбы.

## 6. Критерии готовности

1. У эльфа в листе есть `skin` без покупок; у не-эльфа — нет; повторная сборка не плодит строки.
2. После покупки Одеревенелой кожи в защите есть слой `{2|0}` от `perfection`, сопротивления 5/1 от `кожа`; без покупки — пусто.
3. Деревянный доспех даёт защиту 10 и сопротивление электричеству 10, не занимает руки, лимит Проворства работает.
4. Волшебная кожа снимает только сопротивление магии кожи; родовое `magic-resistance 1` Фэадора остаётся.
5. При мане 0 защита кожи 2, при 8 — 4; трата маны в бою меняет защиту без пересборки листа.
6. Пополнение за минуту добавляет `Магия` м.е., но не выше 8.
7. Большое покрытие: durability 2→4, лимит Проворства `Телосложение − 2`.
8. PHP и TS дают одинаковые слоты, ману и лимиты; миграции проходят `RuleRevisionSpecGuard`, dry-run чистый.
9. Наросты и Восстанавливаемость не реализованы и не упоминаются как сделанные.

## 7. Открытые вопросы

- Цена Волшебной кожи и Большого покрытия: концепт даёт «улучшения по 1 ОС», но Волшебная кожа — не улучшение доспеха. Предлагаю 1 ОС, подтвердить.
- Мана при покупке: текущее поведение `manaOf` по умолчанию даёт полную ёмкость. Оставляем полную или начинаем с 0?
- Коды: `skin`, `wood-armor`, `bark-skin`, `magic-skin`, `great-coverage`, `magic-armor`, `natural-skin` — подтвердить перед миграцией.
- Нужно ли показывать строку `skin` в инвентаре, если у неё нет ни одного слоя и ёмкости (косметика редактора).

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-11-27 | План T4 написан. Q75–Q86: общий `skin` через авто-способность вида, паритет параметрless-грантов, `item_modification`, операции слотов, формула в операции, `item_mana`/`from_scalar`, `mana_capacity`, защита 4 при 8 маны, резолвер эффективного предмета. T4 разбит на T4a–T4d. |
