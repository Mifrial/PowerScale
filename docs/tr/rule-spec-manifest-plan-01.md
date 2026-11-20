# План 01 — общий манифест полей спеки и бэк-гард ревизий

**Статус:** ~СДЕЛАНО~, 2026-11-20 — PHP и фронт реализованы, локальная самопроверка зелёная.

**Реализация:** ~PHP~, ~VUE~, ~МОК~ (мок не менялся: контракт DTO спеки тот же).

**Опираться на:** ~PHP~ (канон разбора спеки и публикации ревизий).

## 1. Проблема

Диалог публикации проверяет **весь состав** черновика через
`RuleValidationService.validateCatalog()` (`PublishService.prepareFromDiff()`).
Скрипты `rule-migrate-*.php` публикуют через `$spaces->commit()` →
`RuleSpaceWorldWriter::publishWithCatalog()` → `RuleRevisionSpecGuard`, который
проверял только форму `RuleSpecs::read()` и ссылки. Неизвестные поля спеки
PHP-парсеры молча игнорировали, проверки «поле относится к типу» и «минимум
1 ОД» в бэке не было. Из-за этого скрипты публиковали ревизии, которые UI
потом отказывался переопубликовать (6 проблем в ревизии 13/72).

## 2. Решение

### 2.1. Единый источник полей

`www/mifrial/config/ability-spec-manifest.json` — единственный источник:
`shared` и `byType`. Генератор
`www/mifrial/tools/ability-spec-manifest/generate.php` (команды `composer manifest`
и `composer manifest-check`) создаёт:

- `draft-front_1.2ds/.../Constant/Ability/ABILITY_SHARED_SPEC_KEYS.ts`;
- `draft-front_1.2ds/.../Constant/Ability/ABILITY_SPEC_FIELDS.ts`;
- `www/mifrial/modules/Roleplay/Rule/Value/AbilitySpecManifest.php`.

Производный `ABILITY_TYPE_SPECIFIC_FIELDS` по-прежнему вычисляется из
`ABILITY_SPEC_FIELDS`, а не копируется. `manifest-check` — гейт от расхождения.

### 2.2. Легитимные поля, потерянные в манифесте

В общий манифест добавлены поля, которые механика Game читает, но фронт-DTO
и манифест не знали: `maneuver`, `token_spend`, `spell_source_power` (shared) и
`reaction`, `support` (только `action`). Для них заведены DTO
`DeceptionManeuver.ts` и `TokenSpendSpec.ts`; `reaction`/`support` типизированы
в `AbilitySpecDraft` существующими `ReactionSpec`/`SupportSpec`.

### 2.3. Бэк-гард

`RuleRevisionSpecGuard` дополнительно проверяет:

- неизвестные для типа поля спеки → `spec.unsupported_field.<ключ>`;
- действие/заклинание при наличии ходового ресурса (`auto_add`) без оплаты
  этим ресурсом ≥1 → `spec.action_points_cost`;
- шаг процесса без такой оплаты → `spec.step_action_points_cost`.

Проверки применяются и к `put`, и к `keep`, поэтому повторная публикация
старой ревизии тоже их ловит. Манифест инъектируется в конструктор (по
умолчанию сгенерированный экземпляр).

### 2.4. Контент

`www/mifrial/tools/rule-migrate-73.php` поднял цену `poymat-moment` с 0 до
3 ОД и выставил `contentStatus: needs_work` с пометкой о редизайне. Опубликована
ревизия **13/73**; она проходит новый гард (776 правил). Полный редизайн —
[план 18](rule-content-plan-18-poymat-moment-redesign.md).

## 3. Тесты и гейты

- `RuleRevisionSpecGuardTest`: 3 новых теста (неизвестное поле, 0 ОД, набор
  легитимных полей); всего 9 тестов.
- `ruleValidation.test.ts`: новые тесты на приём пятёрки полей и отказ
  действительно неизвестного поля; всего 95 тестов в файле.
- `composer manifest-check`, `composer stan`, `composer test:unit`,
  `npx vue-tsc --noEmit`, targeted vitest, Prettier и ESLint — зелёные.
- Прямая проверка гардом среза 13/73 — без проблем.

## 4. Журнал

| Дата | Событие |
| --- | --- |
| 2026-11-20 | Найден разрыв: UI validates catalog, backend guard validates только форму и ссылки; 6 проблем ревизии 72 не ловились скриптами. |
| 2026-11-20 | Реализован общий JSON-манифест и генератор TS/PHP, добавлены DTO и проверки бэк-гарда, миграция 73 опубликовала ревизию 13/73. План 18 зафиксирован отдельно. |
