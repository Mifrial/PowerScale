# G3 — Даргран Блют: модель

**Статус:** ~СДЕЛАНО~ — модель, рантайм листа/боя, обзор, редактор, моки и миграция 105 сделаны 2026-12-02; ревизия 105 опубликована. 2026-12-07 защита родословной переведена на `defense_slot` кожи, ревизия 122.
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — новые поля `StateSpec`, тип параметра `code`, эффекты состояния `resistance`/`defense`/`defense_slot`, гранты `lineage_access`/`lineage_modify`, карточка `dragon-blood`, состояние `lineage`, PHP/TS-паритет, редактор.
**Опираться на:** ~PHP~ (`StateSpec`, `StateEffects`, `StateParameters`, `StateEffectiveFields`, `CharacterStateDeltas`, `CharacterCheckScopes`, `CharacterCombatLayers`, `CharacterCombatGrantLayers`, `AbilityGrants`), ~МОК~ (`mockRules.ts` — `trance`/`poisoning`/`wound` как образцы состояния с параметрами; `mockRuleImport.ts` — карточки способностей), ~НЕ ОСНОВА~ ([AI.md](<../rule/race/draconic/groghaar/[AI] Дракониды/AI.md>) — сырьё, старые «Следы драконьей родословной»).

## 1. Цель и границы

Модель общей драконидской способности «Даргран Блют» (`dragon-blood`):

- каталог эффектов живёт в состоянии `lineage` (`StateSpec.effects_by_code`);
- при активации выбираются коды эффектов; выбор хранится в параметре состояния типа `code` с `max_choices`;
- раса/черты дают доступ к кодам (`lineage_access`) и правят `x`/`n`/`t` (`lineage_modify`).

`x` — **число выбираемых эффектов**: у швача и дархата 1, у аргхата 2. `n` — длительность состояния в ходах, `t` — откат в ходах. Ступени задаются параметрами способности `dragon-blood`; «Чистая родословная» и «Энергия родословной» позже правят их грантами `lineage_modify`.

**Не входит:**

- сопутствующее действие, прогресс «набрано / требуется», кредит ОД, снятие незавершённых — G4a;
- счётчик и список активных попутчиков на боевом листе — G4b;
- привязка рас, финальные `x/n/t` и бесплатные черты — G7;
- огненное дыхание и рога-`spell_upgrade` — G5;
- «Энергия родословной» как особая карточка — G7 (здесь только форма гранта `lineage_modify` с `codes`).

## 2. Решения

- **Q1. `x` — число эффектов.** Состояние `lineage` объявляет `codes` с `max_choices: 2` (потолок всех ступеней); сколько именно выбрать, решает способность по своему параметру `x`. Состояние не знает код расы. **2026-12-06:** под G10 потолок поднят до 3 под «Полнокровие» (`groghaar-plan-12-lineage-blood-traits.md`).
- **Q2. Каталог — на состоянии, один на всех.** `effects_by_code: Record<string, StateEffect[]>` на `lineage`; коды `lineage-*` стабильны и не зависят от расы. Доступ ограничивается грантом `lineage_access`, а не отдельными состояниями.
- **Q3. Активные эффекты = `effects` + выбранные `effects_by_code`.** Механика не ветвится по карточке: helper читает схему параметров и берёт код-параметр. Больше одного код-параметра у состояния быть не может.
- **Q4. `resistance`, `defense` и `defense_slot` — эффекты состояния.** `resistance` повторяет грант сопротивления: тип урона, значение, источник, флаг внутреннего урона. `defense` даёт отдельный слой защиты с источником и необязательной надёжностью (`null` — слой не изнашивается, как `runtimeDefense`). **2026-12-07:** защита родословной больше не отдельный слой: `defense_slot` добавляет слот к броне предмета, как `defense_slot` модификатора предмета (Терон: «Одеревенелая кожа»). Слот адресуется `target_item_code`, сохраняет свою надёжность и источник.
- **Q5. Источник бафов.** Сопротивление получает `source_code: 'lineage'`; в пределах источника берётся сильнейший бонус, разные источники складываются. **2026-12-07:** слот кожи Дарграна получает источник `strengthening` («Усиление»), а не `lineage` — так он читается как усиление кожи, а не как отдельный слой родословной. Характеристики идут через обычный `characteristic_modify` (источник — код состояния).
- **Q6. `lineage_access` — объединение кодов.** Грант `{ type: 'lineage_access', codes: [...] }`; несколько грантов объединяются. Нет ни одного гранта — доступен весь каталог (совместимость и простота); если грант есть, выбирать можно только из него.
- **Q7. `lineage_modify` — переопределение плюс относительные правки.** `{ x?, n?, t?, x_add?, n_factor?, codes? }`: `x/n/t` заменяют параметры способности `dragon-blood`, `x_add` прибавляется к `x`, `n_factor` умножает `n`, `codes` добавляют доступные коды. **2026-12-06:** старая «Чистая родословная» разложена на три черты — см. [`groghaar-plan-12-lineage-blood-traits.md`](groghaar-plan-12-lineage-blood-traits.md); «Энергия родословной» — [`groghaar-plan-13-lineage-energy.md`](groghaar-plan-13-lineage-energy.md).
- **Q8. `n` и `t` — параметры способности, а не состояния.** У `dragon-blood` параметры `x` (по умолчанию 1, 1…2), `n` (2), `t` (6000 = 10 часов). Длительность состояния берётся из `n`, откат — из `t`; состояние `lineage` имеет запасной `duration: 2` для тестов и ручной выдачи. **2026-12-06:** `x.max` поднимается до 3 в G10.
- **Q9. Откат — отдельное состояние `lineage-cooldown`.** Флаг с параметром `duration` по умолчанию 6000. G4a проверяет его наличие перед активацией и ставит после; в G3 карточка только заводится.
- **Q10. `dragon-blood` — действие, не черта.** Активируемая способность типа `action` с `apply_state` на `lineage`; `concomitant` и прогресс появятся в G4a. Цена на этом шаге — фиксированные 2 ОД, чтобы карточка была валидной.
- **Q11. На виде `draconids` — автоматическая ссылка.** `dragon-blood` наследуется всеми расами; `x = 1`, `n = 2`, `t = 6000`. Аргхат переопределит `x = 2` в G7.

## 3. Карточки и состояние

### 3.1 Состояние `lineage`

| Поле | Значение |
| --- | --- |
| `value_type` | `flag` |
| `aggregation` | `max` (одна активная запись; `set` для флага запрещён валидацией) |
| `parameters` | `codes` — тип `code`, `max_choices: 3`, default `[]`; `duration` — тип `duration`, default 2 |
| `ticks` | `state_value_step` по `duration` на `-1`: срок идёт в конце хода владельца, на нуле строка снимается |
| `effects` | пусто |
| `effects_by_code` | семь записей ниже |

| Код | Эффект | Значение |
| --- | --- | --- |
| `lineage-resistance` | `resistance` | тип `magic-damage`, значение `{3\|0}`, источник `lineage` |
| `lineage-defense` | `defense_slot` | кожа `skin`, значение `{4\|0}`, надёжность `10`, источник `strengthening` («Усиление») |
| `lineage-dexterity` | `characteristic_modify` | `dexterity +3` |
| `lineage-perception` | `characteristic_modify` | `perception +3` |
| `lineage-strength` | `characteristic_modify` | `strength +3` |
| `lineage-endurance` | `characteristic_modify` | `endurance +3` |
| `lineage-magic` | `characteristic_modify` | `magic-power +3` |

`amount: 3` — один размер шкалы характеристик (`modify`), как у «Транса». `per_unit` не используется: состояние флаговое.

### 3.2 Состояние `lineage-cooldown`

| Поле | Значение |
| --- | --- |
| `value_type` | `flag` |
| `aggregation` | `max` |
| `parameters` | `duration` — тип `duration`, default 6000 |
| `ticks` | `state_value_step` по `duration` на `-1`: откат тикает в конце хода владельца и снимается на нуле |
| `effects` | пусто |

### 3.3 Способность `dragon-blood`

| Поле | Значение |
| --- | --- |
| `type` | `action` (в G4a получит `concomitant: true`) |
| `zones` | `{}` (расовая, бесплатная) |
| `parameters` | `x` — 1…2, default 1; `n` — default 2; `t` — default 6000 |
| `action_components` | ОД 2 |
| `action_effects` | `apply_state` → `lineage` |
| `requirements`/`grants` | пусто; доступ и правки — у расы в G7 |

## 4. Примитивы

### 4.1 `StateSpec.effects_by_code`

```ts
effects_by_code?: Record<string, StateEffect[]>;
```

- ключ — непустой код, значение — непустой список эффектов;
- парсер PHP `StateEffects::byCode()`; TS-валидация в `RuleValidationService.validateStateStructure`;
- карточка состояния показывает каталог группами: код → эффекты;
- эффекты каталога проходят те же проверки, что и `effects` (типы, `state_modify`, ссылки на типы урона).

### 4.2 Параметр состояния типа `code`

```ts
{ code: 'codes'; type: 'code'; max_choices: 2; default: [] }
```

- `StateParameterType` + `max_choices?: number`;
- значение — `string[]`: непустые строки без повторов, длина ≤ `max_choices`;
- не более одного `code`-параметра на состояние; `max_choices` только у `code`, целое ≥ 1;
- если у состояния есть `effects_by_code`, код-параметр обязателен; если есть код-параметр, `effects_by_code` обязателен;
- PHP — разбор в `StateParameters`, проверка значения в `CharacterActualStateRows::assertParameter` (коды должны существовать в каталоге);
- TS — тип, валидация схемы и значения, редактор.

### 4.3 Эффекты `resistance`, `defense` и `defense_slot`

```ts
| { type: 'resistance'; damage_type_code: string; value: DimensionalNumberValue; source_code: string; protects_internal?: boolean; per_unit?: boolean }
| { type: 'defense'; value: DimensionalNumberValue; durability?: number | null; source_code: string; protects_internal?: boolean; per_unit?: boolean }
| { type: 'defense_slot'; target_item_code: string; value: DimensionalNumberValue; durability?: number | null; source_code: string; protects_internal?: boolean; per_unit?: boolean }
```

- `resistance` использует ту же форму, что грант сопротивления; `defense` — отдельный слой защиты, `durability: null` — не изнашивается;
- `defense_slot` добавляет слот к броне предмета с кодом `target_item_code`, не заменяя его собственные слоты. Сохраняются надёжность и источник слота, поэтому Даргран даёт коже `+4` с надёжностью `10` от «Усиления», как постоянное усиление Терона;
- PHP: `ResistanceEffect`/`DefenseEffect`/`DefenseSlotEffect`, ветки `StateEffects`, проверка `damage_type_code` и `target_item_code`;
- TS: union `StateEffect`, подписи `FormatStateEffectsService`, редактор;
- бой: PHP `CharacterCombatLayers` добавляет слои сопротивления и отдельной защиты, а `defense_slot` передаёт в `CharacterCombatItemLayers` как дополнительный слот предмета;
- обзор: TS `CharacterOverviewService.buildDefense` добавляет сопротивление в `resistances` (схлопывание по источнику/типу), отдельную защиту — псевдо-доспехом, а `defense_slot` — строкой в плитке целевого предмета (вклад в `constantDefense` и ступени).

### 4.4 Активные эффекты

- PHP: `StateEffects::active(StateSpec $spec, array $parameters): array` — `effects` + выбранные `effects_by_code`;
- TS: `activeStateEffects(spec, parameters)` — та же логика;
- заменить чтение `spec.effects`/`getEffects()` у состояний на helper в: `StateRuntimeEffectsService` (характеристики, преимущества проверок), `StateEffectiveFieldsService` (ресурсы, чувства, `state_modify`), PHP `CharacterStateDeltas`, `CharacterCheckScopes`, `CharacterLiveSenses`, `CharacterSheetLive`, `StateEffectiveFields`;
- `FormatStateEffectsService`/`StateCard` показывают и базовые эффекты, и каталог.

### 4.5 Гранты `lineage_access` / `lineage_modify`

```ts
| { type: 'lineage_access'; codes: string[]; permanent?: boolean }
| { type: 'lineage_modify'; x?: number; n?: number; t?: number; codes?: string[]; permanent?: boolean }
```

- PHP: DTO `LineageAccessGrant`, `LineageModifyGrant`, ветки `AbilityGrants`; проверка кодов по каталогу состояния `lineage` — в `StateSpecReferences` (грант не знает состояние, поэтому проверка мягкая: непустые коды, без повторов);
- TS: union `Grant`, `GRANT_TYPES`, ветки `GrantEditor`, подписи `RuleViewLabelService`;
- резолвер эффективных `x/n/t` и доступа — G4a; в G3 только форма и валидация.

## 5. PHP/TS-паритет

| Слой | PHP | TS |
| --- | --- | --- |
| `StateSpec.effects_by_code` | `StateSpec`, `RootSpecs`, `StateEffects` | `StateSpec`, `RuleValidationService` |
| `code`-параметр | `StateParameter`, `StateParameters`, `CharacterActualStateRows` | `StateParameter`, `RuleValidationService`, `StateParametersEditor` |
| `resistance`/`defense` | DTO + `StateEffects` + слои боя | union + подписи + обзор + редактор |
| гранты | DTO + `AbilityGrants` + `StateSpecReferences` | union + `GRANT_TYPES` + `GrantEditor` + подписи |
| каталог | — (читается helper) | `StateCard`, `StateEditor` |

## 6. Редактор

- `StateParametersEditor`: тип «Код эффекта» и поле `max_choices`; для `code` значение по умолчанию — список кодов (строкой через запятую).
- `StateEditor`: панель «Эффекты по кодам» — список групп `код → эффекты`; добавление/удаление группы, внутри — тот же редактор эффектов, что и для базовых `effects`; кнопки `Сопротивление` и `Слой защиты` в общем списке эффектов.
- `GrantEditor`: ветки `lineage_access` (список кодов) и `lineage_modify` (`x`, `n`, `t`, `codes`).
- `FormatStateEffectsService`: подписи «Сопротивление <тип> N (источник)» и «Слой защиты N (надёжность / без износа)».
- `StateCard`: блок каталога с подписями эффектов.

## 7. Моки и миграция

- `mockRuleImport.ts`: способность `dragon-blood` (следующий свободный id после 1215).
- `mockRules.ts`: состояния `lineage` и `lineage-cooldown` (новые id).
- `mockRaceImport.ts`: `draconids` получает автоматическую ссылку `dragon-blood` с `x=1, n=2, t=6000`.
- Миграция `tools/rule-migrate-105.php` (`--from=104`): карточки `dragon-blood`, `lineage`, `lineage-cooldown`; правка спеки `draconids` (добавить ссылку). Публикация — ревизия 105.
- Обновить счётчики в тестах моков.

## 8. Критерии готовности

- `lineage` в редакторе: каталог из семи кодов, параметр `codes` с `max_choices: 2`; выбор двух кодов даёт два эффекта, выбор одного — один.
- Состояние с `codes: ['lineage-strength', 'lineage-dexterity']` даёт +3 к Силе и Ловкости; без `codes` — ничего.
- `lineage-resistance` виден в обзоре как сопротивление магии 3 от источника `lineage`; `lineage-defense` — как слот кожи `+4` с надёжностью `10` от «Усиления», внутри плитки «Кожа», без отдельной плитки «Даргран Блют».
- В бою (PHP) сопротивление и отдельная защита попадают в `CharacterCombatLayers` рядом с грантами и `runtimeDefense`, а `defense_slot` — в броню целевого предмета.
- `dragon-blood` в редакторе: действие с параметрами `x/n/t`, `apply_state` на `lineage`; `draconids` даёт его автоматически.
- Валидация: `code` без `effects_by_code`, два код-параметра, `max_choices < 1`, код вне каталога, пустой список эффектов — ошибки.
- Миграция 105 — dry-run чистый, затем публикация.
- vitest Rule+Character, `vue-tsc`, lint, `composer stan`, `composer test:unit`, `composer maps`/`docs-check` — зелёные.

## 9. Открытые вопросы

- **`lineage_modify` — переопределение или дельта.** **2026-12-06:** решено в G10: старые `x/n/t` остаются переопределением, для «Полнокровия» и «Сильной крови» добавляются `x_add` и `n_factor`; см. [`groghaar-plan-12-lineage-blood-traits.md`](groghaar-plan-12-lineage-blood-traits.md).
- **Доступ без гранта.** Принято «нет грантов — доступен весь каталог» (Q6); **2026-12-06:** G11 добавляет базовый `lineage_access` на `dragon-blood`, чтобы закрыть `lineage-energy` до покупки карточки; см. [`groghaar-plan-13-lineage-energy.md`](groghaar-plan-13-lineage-energy.md).
- **Цена `dragon-blood`.** В цене расы уже учтена (+2/+3); отдельной цены у карточки нет. Пересчёт — в G7.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-12-02 | План написан. Автор подтвердил: `x` — число выбираемых эффектов (1/2); `resistance`/`defense` реализуем как новые `StateEffect`; защита — слой с источником. `lineage_modify` — переопределение `x/n/t` плюс коды доступа. |
| 2026-12-02 | PHP-модель готова: `StateSpec.effects_by_code`, `StateEffects::active()`, параметр `code` с `max_choices`, эффекты `resistance`/`defense`, гранты `lineage_access`/`lineage_modify`, проверки в `StateSpecReferences` и `CharacterActualStateRows`. Rule 329, Character 341, `composer stan` — OK. |
| 2026-12-02 | PHP-рантайм: лист (`StateEffectiveFields`, `CharacterStateDeltas`, `CharacterCheckScopes`, `CharacterLiveSenses`, `CharacterSheetLive`) читает активные эффекты по кодам; новый `CharacterCombatStateLayers` даёт слои сопротивления/защиты в бою. Character 341, `composer stan`, phpcs — OK. Миграция 105 — dry-run чистый: `lineage`, `lineage-cooldown`, `dragon-blood`, правка `draconids`. |
| 2026-12-02 | TS-модель и редактор: `effects_by_code`, тип `code` с `max_choices`, `resistance`/`defense`, гранты, `activeStateEffects`. Новые `StateEffectsEditor`/`StateEffectsByCodeEditor`, панель каталога, подписи в `StateCard`, ветки `GrantEditor`. Vitest Rule+Character 140 файлов / 1244 теста, `vue-tsc`, eslint, prettier — чисто. |
| 2026-12-02 | Ревизия 105 опубликована: 847 правил, `lineage`/`lineage-cooldown` на `scenes-states` 53800/53900, `dragon-blood` на `abilities-innate-individual` 3216, у `draconids` автоматическая ссылка `dragon-blood` (x=1, n=2, t=6000). `isSpecBroken` — нет. `composer test:unit` 1683, `composer stan` — OK. |
| 2026-12-02 | TS-обзор и рантайм: `StateRuntimeEffectsService` и `StateEffectiveFieldsService` читают активные эффекты по кодам; `CharacterOverviewService` показывает сопротивление и слой защиты от состояний, `constantDefense`/ступени учитывают слой. Vitest Rule+Character 141 файл / 1247 тестов, `vue-tsc`, eslint, prettier — чисто. Моки `lineage`/`lineage-cooldown`/`dragon-blood` и тест каталога добавлены. G3 закрыт. |
| 2026-12-06 | G10 уточнил `lineage_modify`: `x_add` прибавляется, `n_factor` умножает, старые `x/n/t` остаются переопределением; потолок `max_choices` и `x.max` поднят до 3. Старая «Чистая родословная» разложена на три черты, «Энергия родословной» вынесена в G11. |
| 2026-12-06 | G10 реализован: относительные правки накапливаются в резолвере (`x_add` суммой, `n_factor` произведением) и применяются после переопределений. `ActionStateChoicesService.capOf` сначала берёт базу из ссылки расы, затем относительную правку — аргхат с «Полнокровием» получает 3. Ревизия 120 опубликована, ждёт ручной проверки. |
| 2026-12-06 | G11 добавил `ticks_by_code` (пока только `state_remove`) и базовый доступ: `dragon-blood` выдаёт семь кодов родословной, карточка `blood-energy` открывает `lineage-energy`. Ревизия 121 опубликована, ждёт ручной проверки. |
| 2026-12-07 | Ручная проверка: отдельный абсолютный слой «Даргран Блют» неудобен и не читается как усиление кожи. Добавлен `StateEffect.defense_slot` (`target_item_code`, значение, надёжность, источник) — по форме `defense_slot` модификатора предмета. `lineage-defense` стал слотом кожи `{4\|0}` с надёжностью `10` и источником `strengthening` («Усиление»). Слот входит в плитку «Кожа», ступени и `constantDefense`, отдельной плитки нет. Ревизия 122; редактор, PHP/TS-рантайм и моки обновлены. |
| 2026-12-07 | Ручная проверка: срок бафа не уменьшался при передаче хода. У `lineage` и `lineage-cooldown` не был объявлен `state_value_step` по `duration` — движок сам срок не тикает. Ревизия 124 добавляет оба тика; поведение шага уже покрыто тестом `GameTurnTickStatesTest::testDurationStepCountsDownAndRemovesExpiredRow`, моки обновлены. |
