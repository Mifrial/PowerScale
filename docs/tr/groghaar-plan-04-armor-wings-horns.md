# G2 — Драконий доспех, крылья и рога

**Статус:** ~СДЕЛАНО~ — моки, примитивы, контекст характеристик и редактор сделаны 2026-12-02; ревизия 104 опубликована, карточки проверены в слайсе. Ручная проверка в редакторе — за пользователем.
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — карточки `ability`, врождённый предмет, модификаторы `item_modifier`, новые узлы формул, PHP-миграция.
**Опираться на:** ~PHP~ (`item_modification`, `item`-грант, `DefenseSlotOp`, `action_strength`, `durability`, `Formulas`, `FormulaEvaluations`, `CharacterCombatItemLayers`), ~МОК~ (Терон: `wood-armor` + `wood-armor-item` в `rule-migrate-91.php`; `bark-skin` + `bark-skin-perfection`), ~НЕ ОСНОВА~ ([AI.md](<../rule/race/draconic/groghaar/[AI] Дракониды/AI.md>) — сырьё).

## 1. Цель и границы

Три покупные черты высшего тела драконида:

- «Драконий доспех» — врождённый доспех, выдаваемый чертой (как «Деревянный доспех» Терона), с защитой от характеристик;
- «Драконьи крылья» — улучшение природного оружия `wing`;
- «Драконьи рога» — улучшение `horns`, растущее от размера Магии.

Для этого нужны два новых примитива: `delta_formula` в операциях `action_strength`/`durability` и `max`/`min` в `DimensionalFormula`. Оба работают только если в контекст формул предмета проброшены характеристики персонажа — это третий, инфраструктурный кусок шага.

**Не входит:**

- рога Грогхаар как `spell_upgrade` и огненное дыхание — G5;
- привязка черт к расам — G7;
- полёт, безопасное падение и «+2 к полёту» — текст (как в G1b);
- цена/баланс — оценка до балансировщика.

## 2. Решения

- **Q1. «Драконий доспех» — это выдача доспеха, а не слой поверх надетого.** Черта `dragon-armor` выдаёт врождённый предмет `dragon-armor-item` (Терон: `wood-armor` → `wood-armor-item`). Концепт поправлен. Слой защиты живёт в модификаторе этого предмета, потому что у статического `DefenseSlot.defense` нет формул.
- **Q2. Предусловие — «Гибкая чешуя».** `dragon-armor` требует `flexible-scales` (`has_ability`). Так сохраняется старая связка «Тело дракона → Драконья чешуя».
- **Q3. Источник слоя — `armor`.** Слой драконьего доспеха не складывается с надетым доспехом как отдельный источник: в пределах источника берётся сильнейший бонус. Гибкая чешуя (`scales-source`) складывается отдельно.
- **Q4. Защита — `max(Магия, Стойкость)`.** Новый размерный узел `max` (и симметричный `min`). Значения сравниваются как `base × 2^size` — той же мерой, что и `DimensionalNumber.compare`. Отсутствие характеристики в контексте даёт 0, а не падение.
- **Q5. `delta_formula` — прибавка к `delta`, а не замена.** Эффективная дельта операции = `(delta ?? 0) + evaluateScalar(delta_formula)`. Формула вычисляется до схлопывания операций; при пустом контексте `characteristic_size` даёт 0, и остаётся статическая часть.
- **Q6. Рога — `size(Магия) + 1`.** Пробитие и прочность получают `delta: 1` и `delta_formula: {strength…}` в виде `characteristic_size('magic-power')`. Размер Магии 0 даёт +1, размер 1 — +2.
- **Q7. Требование только у рогов:** `magic-power ≥ {4|0}` (значение 4). Крылья требования не имеют: их гейтит наличие предмета `wing`.
- **Q8. Крылья — `damage +2`, `durability +3`.** Обе операции статические, формулы не нужны. «+2 к полёту» — текст.
- **Q9. `durability` — пункты шкалы характеристики**, как у всех существующих модификаторов (`CharacteristicNumber.modify`); это не «+3 к числу». В описаниях карточек пишем «прочность +N пунктов».
- **Q10. Контекст характеристик для предметов.** В TS — живой контекст листа/снимка редактора; в PHP — `CharacterSheetFormulaContext` из `sheet`. Пробрасываем в резолвер эффективного предмета в путях, где числа реально видны: редактор, обзор листа, бросок/урон, слои боя, лист и снаряжение боя.

## 3. Карточки

| Код | Тип | Имя | Цена | Механика |
| --- | --- | --- | --- | --- |
| `dragon-armor` | ability | Драконий доспех | 1 ОС | требует `flexible-scales`; гранты: предмет `dragon-armor-item` + `item_modification` → `dragon-armor-defense` |
| `dragon-armor-item` | item | Драконий доспех | — | врождённый доспех (`armor-item`, `item-section-natural`), без цены/веса; слоты пустые, слой добавляет модификатор |
| `dragon-armor-defense` | item_modifier | Драконий доспех | — | `applies: armor-item`; `defense_slot`: `max(Магия, Стойкость)`, надёжность 6, источник `armor` |
| `dragon-wings` | ability | Драконьи крылья | 1 ОС | `item_modification` → `dragon-wings-upgrade` на `wing` |
| `dragon-wings-upgrade` | item_modifier | Драконьи крылья | — | `action_strength { damage, +2, strike }`; `durability +3` |
| `dragon-horns` | ability | Драконьи рога | 1 ОС | требование `magic-power ≥ {4|0}`; `item_modification` → `dragon-horns-upgrade` на `horns` |
| `dragon-horns-upgrade` | item_modifier | Драконьи рога | — | `action_strength { penetration, 1 + size(Магия) }`; `durability { 1 + size(Магия) }` |

Итоги на стартовых значениях:

- рога: пробитие `Сила↓ + 1` при Магии `{3|0}`; при `{3|1}` — `+2`;
- доспех: защита 3 при Магии 3 и Стойкости 3 (швач), 5 у аргхата (Стойкость `{5|0}`);
- крылья: урон `[Сила]` (было `[Сила−2]`), прочность `{5|2}` → сдвиг на 3 пункта.

## 4. Примитивы

### 4.1 `delta_formula`

```ts
{ type: 'action_strength'; field: 'damage' | 'penetration' | 'strength'; delta?: number; delta_formula?: ScalarFormula; … }
{ type: 'durability'; delta?: number; delta_formula?: ScalarFormula; add_size?: number }
```

- TS: `ItemModifierApplyOptions.evaluateScalar?: (formula: ScalarFormula) => number`; эффективная дельта считается в `operationDelta`/`collapseOperations`, до группировки.
- PHP: `ActionStrengthOp`/`DurabilityOp` получают `?ScalarFormula`; `ItemModifierOperations::apply` уже принимает `FormulaContext` — донести его в `entries()`/collapse; вычислять `FormulaEvaluations::evaluateScalar`.
- Нет вычислителя/контекста — формула даёт 0 (деградация к статической дельте), без исключения.

### 4.2 `max` / `min` в `DimensionalFormula`

```ts
{ type: 'max'; items: DimensionalFormula[] }
{ type: 'min'; items: DimensionalFormula[] }
```

- список непустой; значения сравниваются `base × 2^size`; возвращается выбранный узел как есть;
- PHP: `MaxNode`/`MinNode` + ветки `Formulas::dimensionalNode` + `FormulaEvaluations::walkDimensional`;
- TS: union + `FormulaEvaluationService.evaluateDimensional` + `FormulaValidationService` + подпись;
- редактор: `FormulaInput` умеет список вложенных формул для `max`/`min` (и `add`, тем же механизмом).

### 4.3 Контекст характеристик

- TS: `CharacterOverviewService` — живой `context` из `prepared()` в `buildDefense`/`effectiveSpecOf`; `CharacterEditorService` — `CharacterSnapshot.characteristicValues`; `SheetCard`, `ItemCheckAdvantagesService`, `HitRollService` — где есть готовый контекст.
- PHP: `CharacterCombatItemLayers::armor` получает `FormulaContext` (строит `CharacterCombatLayers` из `sheet`); `CharacterSheetItems`, `CharacterEquippedLive`, `GameStrikeEquipment` — тот же принцип.
- Цикла нет: контекст берётся из уже посчитанного снимка, модификаторы предметов характеристики персонажа не меняют.

## 5. Редактор

- `ItemModifierOpsEditor`: ветка `defense_slot` (`value`, `durability`, `source_code`, `protects_internal`) и поле «Δ формула» у `action_strength`/`durability`.
- `FormulaInput`: режимы `max`/`min`/`add` со списком вложенных формул.
- Подписи `RuleViewLabelService` для новых типов и для `delta_formula`.

## 6. Моки и миграция

- Черты `dragon-armor` (1213), `dragon-wings` (1214), `dragon-horns` (1215).
- Предмет `dragon-armor-item` (533).
- Модификаторы `dragon-armor-defense` (863), `dragon-wings-upgrade` (864), `dragon-horns-upgrade` (865).
- Миграция `tools/rule-migrate-104.php` (`--from=103`): карточки в `abilities-innate-individual` 3213–3215, предмет в `items-equipment-armor` 903, модификаторы в `items-other` 37303–37305.
- Моки: `mockRuleImport.ts`, `mockItemImport.ts`, `mockModsImport.ts`; обновить счётчики в тестах.

## 7. Критерии готовности

- `dragon-horns` при Магии `{3|0}` даёт пробитие `Сила↓ + 1`, при `{3|1}` — `+2`; на карточке предмета видно.
- `dragon-armor` в редакторе: врождённый доспех, защита `max(Магия, Стойкость)`, надёжность 6; черта недоступна без `flexible-scales`.
- `dragon-wings`: урон `[Сила]`, прочность сдвинута на 3 пункта.
- Миграция 104 — dry-run чистый, публикация после подтверждения (в этой сессии — по слову автора).
- vitest Rule+Character, `vue-tsc`, lint, `composer stan`, `composer test:unit`, `composer maps`/`docs-check` — зелёные.

## 8. Открытые вопросы

Нет. Семантика «пунктов прочности» зафиксирована в Q9; если автор захочет числовые +3, это правка одной дельты.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-12-02 | План написан. Автор поправил: драконий доспех — выдача врождённого доспеха (Терон), не слой на надетом. Согласовано: полный `max(Магия, Стойкость)`; требование `magic-power ≥ {4|0}` только у рогов; доспех требует «Гибкую чешую». |
| 2026-12-02 | PHP-примитивы готовы: `MaxDimensionalNode`/`MinDimensionalNode`, `delta_formula` у `action_strength`/`durability` (сумма со статической дельтой, вычисление до схлопывания). `Rule` 317 тестов, `composer test:unit` 1652, `composer stan` — OK. Миграция `rule-migrate-104.php` (`--from=103`) — dry-run чистый: 7 карточек, ошибок нет. |
| 2026-12-02 | TS-примитивы готовы: `max`/`min` в `DimensionalFormula` (вычисление, валидация, подписи), `delta_formula` у операций (`evaluateScalar`, сумма до схлопывания). Vitest Rule+Character 136 файлов / 1212 тестов, `vue-tsc`/eslint/prettier — чисто. |
| 2026-12-02 | PHP: характеристики проброшены в слои боя, выбор оружия/щита, строки листа и владение семьями. Циклы (характеристики ← предметы) намеренно не тронуты. Тесты: Character 330, Game-strike 37, `composer test:unit` 1654, `composer stan` — OK. |
| 2026-12-02 | TS: характеристики в защите и атаках обзора, в расчёте потолков экипировки редактора; в путях без характеристик числа деградируют, а не падают. Редактор модификаторов: ветка `defense_slot`, «Δ формула», списки `max`/`min` в `FormulaInput`, подписи. Моки: черты 1213–1215, предмет 533, модификаторы 863–865. Ревизия 104 опубликована: 844 правила, 7 карточек на местах, `isSpecBroken` — нет. Vitest Rule+Character 137 файлов / 1220 тестов; `vue-tsc`, eslint, prettier — чисто; `composer stan`, `composer test:unit` (1654) — OK. G2 закрыт. |
