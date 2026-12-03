# G6 — Великая селекция (аргхат)

**Статус:** ~СДЕЛАНО~ — ревизия 109 опубликована 2026-12-03 после 108 (852 правила); PHP/TS/моки и проверки зелёные; ручная проверка в редакторе — за автором.
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — grant-примитив, резолвер цены редактора, карточка `great-selection`, тестовая привязка к аргхату.
**Опираться на:** ~PHP~ (`AbilityGrants`, `PurchaseExtensionGrant`, `StateSpecReferences`), ~VUE~ (`CharacterEditorService.buildBudgets`, `forEachActiveGrant`, `GrantEditor`, `RuleValidationService`), ~МОК~ (`mockRuleImport.ts`, `mockRaceImport.ts`, `mockRules.ts`), ~НЕ ОСНОВА~ (старый профиль `[AI] Дракониды/AI.html`).

## 1. Цель и границы

Дать аргхату «Великую селекцию»: скидка 50% на покупку положительных карточек групп `hearing`, `vision`, `appearance`. В шаг входят:

- новый grant `purchase_discount` с DTO, парсером, валидацией, подписью и редактором;
- резолвер цены в редакторе персонажа, который учитывает скидку до прогрессивной доплаты;
- карточка `great-selection` и тестовая автоматическая ссылка у аргхата;
- миграция `rule-migrate-109.php` (от 108), подготовленная, но не опубликованная до выхода 108.

Вне шага: окончательная привязка всех бесплатных черт к расам и пересчёт цен (G7), рога/дыхание (G5), магия крови, социальные проверки привлекательности.

## 2. Аудит цены

### 2.1. `purchase_surcharge`

- Payload и обработчик: `Roleplay/Mechanic/Dto/PurchaseSurchargePayload.php`, `Roleplay/Mechanic/Service/Handler/PurchaseSurchargeHandler.php`.
- Строки механик из среза собирает `Roleplay/Character/Service/Sheet/CharacterMechanicBindings.php`; поддержку поставки проверяет `CharacterMechanicSupport.php`.
- Шаг выполняет `Roleplay/Character/Service/CharacterOsSteps.php` на событии `character.osSteps`; результат — `CharacterMechanicContext::getOsSurchargeTotal()` и `getSurchargeItems()`.
- `CharacterSheets::validate()` кладёт сумму в `CharacterValidation`, оттуда — в лист `sheet.osSurchargeTotal`.
- Доплата считается по числу совпавших способностей, а не по их цене: `max(0, count(matched) - free_count) × surcharge`.

### 2.2. Расчёт цены во фронте

- `CharacterEditorService::buildBudgets()` — единственное место, где считается покупная цена способностей и бюджет ОС/ОР.
- Для каждой способности берётся цена зоны (`totalCostAtLevel`), вычитаются gifted-уровни, бесплатные ступени `skill_study` и стоимость изучения пути (`magicPathStudyCost`). Получается `paid`.
- Затем `paid` разбивается на `costShares` (дополнительные бюджеты), остаток уходит в базовую зону; `spentByAbility` и `budgets.os.spent` собираются из этих сумм.
- После цикла запускается `character.osSteps`; `mechanicDelta` прибавляется к `budgets.os.spent`. Поэтому **скидка должна применяться к `paid` до разбиения на `costShares` и до `mechanicDelta`**.
- `CharacterBuildService` меняет состав сборки (уровни, зоны, предметы, расу), но не считает покупную цену. Резолвер скидки в него не встраивается.

### 2.3. PHP

- PHP не считает базовую покупную цену способностей: при сохранении он валидирует состав и хранит только `osSurchargeTotal` (см. `CharacterSheets`, `CharacterValidation`, `CharacterSheetLive`).
- `CharacterAbilityCost` используется для производных уровней, опыта признака и изучения путей, а не для бюджета покупки. Скидку туда не применяем: иначе она исказит внутреннюю прогрессию.
- Поэтому PHP-паритет для G6 — это **форма гранта** (DTO, парсер, ссылки), а не второй резолвер цены. Это соответствует ТР §7: фронт считает активно, бэк валидирует при сохранении.

## 3. Решения

### 3.1. Форма гранта

```ts
{
  type: 'purchase_discount';
  group_codes: string[];   // коды групп: ability-правила с spec.type = 'group'
  positive_only: boolean;  // скидка только для цены > 0
  fraction: number;        // доля (0, 1]; 0.5 = 50%
  permanent?: boolean;     // по умолчанию true
}
```

- `group_codes` ссылаются на `group_code` способности (правило-группа `type: 'group'`), а не на признак.
- Пустые коды и повторы запрещены.
- `fraction` — от 0 (исключая) до 1 включительно; 0 недопустим. `positive_only` обязателен.
- Грант живёт на карточке-черте; он не является механикой и не входит в `purchase_surcharge`.

### 3.2. Порядок скидки и доплаты

**Подтверждено автором:** скидка применяется к положительной базовой цене карточки **до** `common-traits-surcharge`. Доплата +2 ОС за 3-ю и последующие общие черты считается отдельно и не скидывается.

Пример: три общие карточки по 4 ОС, все попадают под 50% → 4 + 4 + 4 = 12, скидка 6 → 6 ОС, доплата +2 → итог 8 ОС.

### 3.3. Повторные скидки

Несколько подходящих грантов не складываются: берётся максимальная `fraction` и применяется один раз. Это защищает от двойной скидки при автоматической расовой ссылке и ручной карточке.

### 3.4. Округление

`discount = Math.trunc(base × fraction)`; для положительных цен это округление вниз. Пример: 3 ОС при 50% → скидка 1, цена 2. Отрицательные цены при `positive_only: true` не скидываются.

### 3.5. Привязка к расе

Тестовая привязка — автоматическая ссылка у `groghaar-arghat` в моках. Окончательная сборка бесплатных черт по трём расам и проверка цен — G7. Миграция 109 добавляет карточку, но не переписывает ссылки расы.

## 4. Изменения по слоям

### 4.1. PHP

- `Roleplay/Rule/Dto/Spec/Ability/PurchaseDiscountGrant.php` — новый DTO.
- `Roleplay/Rule/Spec/AbilityGrants.php` — ветка `purchase_discount`, разбор и проверка формы.
- `Roleplay/RuleSpace/Service/StateSpecReferences.php` — ссылки `group_codes` на существующие группы.
- Манифест полей спеки (`config/ability-spec-manifest.json`) не меняется: `grants` уже общий ключ, новый тип живёт внутри него. `composer manifest-check` должен остаться зелёным.
- Тесты: `PurchaseDiscountSpecTest.php`, кейс в `StateLineageReferencesTest.php`.

### 4.2. VUE

- `Role/Dto/Ability/Grant.ts` — вариант `purchase_discount`.
- `Role/Constant/Ability/GRANT_TYPES.ts` — подпись типа.
- `Role/Service/Spec/AbilitySpecService.ts` — `createEmptyGrant`.
- `Role/Service/RuleValidationService.ts` — `walkGrant` и `validatePurchaseDiscountGrants`.
- `Role/Service/RuleViewLabelService.ts` — подпись гранта.
- `Role/Component/Editors/GrantEditor.vue` — группы, `positive_only`, доля/проценты.
- `Character/Service/PurchaseDiscountService.ts` + instance — резолвер цены.
- `Character/Service/CharacterEditorService.ts` — сбор активных скидок через `forEachActiveGrant` и применение в `buildBudgets`.
- `Character/Dto/Editor/EditorBudgets.ts` — при необходимости расширить детализацию (если UI показывает скидку); базовая задача — корректный `os.spent`.
- Тесты: резолвер, `characterEditor`, `ruleValidation`, `ruleViewLabel`.

### 4.3. МОК

- `Rule/Mock/mockGreatSelectionImport.ts` — карточка `great-selection` с `purchase_discount`.
- `Rule/Mock/mockRules.ts` — регистрация импорта.
- `Rule/Mock/mockRaceImport.ts` — автоматическая ссылка `great-selection` у `groghaar-arghat` (тестовая, до G7).

### 4.4. Миграция

- `tools/rule-migrate-109.php`, `--from=108`, `--space=13` по умолчанию.
- Добавляет карточку `great-selection` в раздел `abilities-innate-individual`, порядок вне занятых диапазонов (3225).
- Привязку к аргхату не делает — это G7.
- **Не публиковать и не делать dry-run от 108, пока 108 не опубликована.** Публикация последовательная: 108 (G5) → dry-run 109 → commit 109.

## 5. Тесты

- Резолвер: 50% на положительную карточку; отрицательная карточка не скидывается при `positive_only`; чужая группа не скидывается; два гранта не дают двойную скидку; несколько групп.
- Редактор: `budgets.os.spent` учитывает скидку; скидка применяется до `common-traits-surcharge`; автоматическая расовая ссылка работает.
- Валидация: пустые/повторяющиеся группы, не-группа, `fraction` вне (0, 1], не-boolean `positive_only`.
- PHP: разбор валидного и битых грантов; ссылки групп при публикации.
- Подпись гранта в карточке правила.

## 6. Гейт шага

- затронутые vitest-файлы зелёные;
- `vue-tsc`, eslint, prettier по затронутым файлам зелёные;
- `composer stan`, `composer test:unit` зелёные;
- миграция 109 синтаксически чистая (`php -l`), dry-run — после публикации 108;
- ручная проверка в редакторе: карточка `great-selection` видна, скидка меняет цену групп, доплата не скидывается;
- полный прогон `tools/test-full.sh` — только после ручной проверки и по явной просьбе.

## 7. Открытые вопросы

1. **Порядок скидки и доплаты.** Закрыто: скидка до доплаты (подтверждено автором).
2. **Повторные скидки.** Закрыто: максимум доли, без сложения.
3. **Реальная привязка к аргхату.** Отложено на G7; в G6 — тестовая автоматическая ссылка в моках.
4. **Публикация 109.** Ждёт публикации 108 (G5). Номер 109 зарезервирован.

## 8. Журнал

| Дата | Изменение |
| --- | --- |
| 2026-12-03 | План G6 написан: аудит `purchase_surcharge` и `buildBudgets`, форма `purchase_discount`, резолвер, моки, миграция 109. Автор подтвердил порядок «скидка до доплаты». |
| 2026-12-03 | G6 реализован: DTO/парсер/ссылки `purchase_discount`; TS-грант, валидация, подпись, редактор; резолвер скидки в `buildBudgets` (до `costShares` и `mechanicDelta`); карточка `great-selection` и автоссылка аргхата в моках; миграция 109 подготовлена. PHP unit 1724, `composer stan`; фронт Rule+Character 143 файла / 1273 теста, `vue-tsc`/eslint/prettier — чисто. Миграция 109 не публиковалась и не запускалась: ждёт 108. |
| 2026-12-03 | **Ревизия 109 опубликована** (852 правила): карточка `great-selection` в `abilities-innate-individual` 3225. Привязка к аргхату остаётся в моках — перенос в пространство правил на G7. Повторная самопроверка: `composer stan`, unit 1724/5131 (1 skip), фронт 322 файла / 2445 тестов, `vue-tsc`/eslint/prettier — чисто. |
