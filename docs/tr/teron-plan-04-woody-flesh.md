# T3 — Древесная плоть

**Статус:** ~В РАБОТЕ~, 2026-11-27 — ревизия 89 опубликована (space 13, head 89). Карточка и подпись готовы; ручная проверка в редакторе и полный гейт за пользователем.
**Реализация:** ~PHP~ (миграция ревизии 89), ~VUE~ (карточка мока, подпись гранта), ~МОК~ (карточка и расовая ссылка).
**Опираться на:** ~PHP~ (`CharacteristicModifyGrant` с `damage_type_codes`, `StateModifyGrant`, `CharacterStateModifierGrants`, `StateFieldModifiers`, `StateSpecReferences::modifyMessages`, `rule-migrate-83.php` как шаблон публикации карточки), ~МОК~ (`mockRuleImport.ts` — форма `trait` с `zones: array` и `state_modify`-грантом, `mockRaceImport.ts` — ссылка на способность без `automatic`), ~НЕ ОСНОВА~ (текущая реализация фронта как эталон поведения).

Канон: [`teron-concept.md`](teron-concept.md) §5, [`teron-concept-03-woody-flesh.md`](teron-concept-03-woody-flesh.md), [`teron-roadmap.md`](teron-roadmap.md) T3. Предыдущие шаги: [`teron-plan-02-generic-primitives.md`](teron-plan-02-generic-primitives.md) — T1 закрыт; [`teron-plan-03-trance.md`](teron-plan-03-trance.md) — T2 закрыт; [`state-model-plan-02-integration-gaps.md`](state-model-plan-02-integration-gaps.md) — G1 закрыт.

## 1. Цель и границы

Дать Фэадору и Терону покупаемую черту «Древесная плоть» (Таодим) из трёх готовых грантов:

1. `characteristic_modify` на `endurance` `+1`, `source_code: perfection`;
2. `characteristic_modify` на `endurance` `−3` со `damage_type_codes: [fire]`, `source_code: innate`;
3. `state_modify` → `blood-loss`, `target: damage`, `operation: divide`, `value: 2`, `permanent`.

**Новых примитивов нет.** T1 дал scope `damage_type_codes` на гранте и рантайм Стойкости по типу урона; G1 дал адресацию `state_add`-выхода через `target: damage`. `blood-loss`, `endurance`, `fire` и `feador`/`teron` уже есть в ревизии 88.

**В шаг не входит:** кожа и доспех (T4), еда/питьё (T5), Восстанавливаемость, Наросты, новые источники (`body`), пересмотр шкалы характеристик, публикация ревизии без dry-run и подтверждения, полный гейт без явной просьбы.

## 2. Решения

- **Q69. Карточка покупаемая, 2 ОС, ссылка у `feador`.** `zones.os = { kind: 'array', levels_cost: [2] }`; в `feador.abilities` — `{ ability_code: 'woody-flesh', automatic: false }`. Терон наследует по дереву `teron → feador → aedo → elves`. Не автоматическая: плоть — выбор, а не обязательная расовая черта.
- **Q70. Источники разные.** `+1` — `perfection` («От совершенства»), как в концепте; `−3` против огня — `innate` («Врождённый»): это врождённый изъян, а не совершенство. Новый source-код `body` не вводится. У `state_modify` `source_code` не задаётся, как у эффекта Транса: валидатор требует живое правило-источник, а метка `from-woody-flesh` из концепта таким правилом не является.
- **Q71. Подпись гранта `state_modify` — человеческая.** `RuleViewLabelService` печатает «Кровопотеря: прирост ÷2» вместо `Состояние «…» (damage, divide): 2`. Форматтер общий: улучшение видят все карточки с `state_modify`-грантом.
- **Q72. Округление — floor.** `StateFieldModifiers::apply` копит деление рационально и округляет вниз один раз: кровопотеря 1 → 0, 3 → 1. Это и есть «почти не кровоточит»; отдельного минимума не вводится.
- **Q73. Стек с Трансом — перемножение.** Транс даёт `÷2` за стадию состоянием, плоть — `÷2` грантом; оба деления складываются в знаменатель, итог `÷4` на `partial`. Частных исключений нет.
- **Q74. Шкала характеристик не трогается.** `divide` работает с парой база/размер без приведения к скаляру; делитель всегда положителен (`base ∈ [3..5]`, `2^size > 0`), поэтому нижний предел и защита от нуля не нужны. Расхождение `modify`/`characteristicCompare` (шаг 3) с `toNumber`/`divide` (степень двойки) — отдельная находка, T3 на неё не опирается.

## 3. Форма

```jsonc
{
  "type": "trait",
  "zones": { "os": { "kind": "array", "levels_cost": [2] } },
  "grants": [{
    "level": 1,
    "grants": [
      {
        "type": "characteristic_modify",
        "characteristic_code": "endurance",
        "amount": { "type": "fixed", "value": 1 },
        "source_code": "perfection",
        "permanent": true
      },
      {
        "type": "characteristic_modify",
        "characteristic_code": "endurance",
        "amount": { "type": "fixed", "value": -3 },
        "source_code": "innate",
        "damage_type_codes": ["fire"],
        "permanent": true
      },
      {
        "type": "state_modify",
        "target_state_code": "blood-loss",
        "target": "damage",
        "operation": "divide",
        "value": { "type": "fixed", "value": 2 },
        "permanent": true
      }
    ]
  }],
  "parameters": [],
  "requirements": [],
  "parent_ability_code": null
}
```

Ссылка у `feador`:

```jsonc
{ "ability_code": "woody-flesh", "automatic": false }
```

## 4. Карта файлов

### PHP (`www/mifrial/`)

| Файл | Изменение |
| --- | --- |
| `tools/rule-migrate-89.php` | **новый**: карточка `woody-flesh`, ссылка в `feador`, размещение в `abilities-innate-individual` (после `poison-resistance`) |
| `modules/Roleplay/Game/tests/GameTurnTickStatesTest.php` | грант `state_modify` (не эффект состояния) делит прирост `blood-loss` |
| `modules/Roleplay/RuleSpace/tests/RuleRevisionSpecGuardTest.php` | грант на `blood-loss` уже покрыт G1; прогоняется без изменений |

### Frontend (`draft-front_1.2ds/`)

| Файл | Изменение |
| --- | --- |
| `src/modules/Roleplay/Rule/Mock/mockRuleImport.ts` | карточка `woody-flesh` (`traitRule`, `osCost(2)`, гранты) |
| `src/modules/Roleplay/Rule/Mock/mockRaceImport.ts` | ссылка `woody-flesh` у `feador` без `automatic` |
| `src/modules/Roleplay/Rule/Service/RuleViewLabelService.ts` | человеческая подпись гранта `state_modify` |
| `src/modules/Roleplay/Rule/__tests__/Service/ruleViewLabel.test.ts` | подпись «Кровопотеря: прирост ÷2» |
| `src/modules/Roleplay/Rule/__tests__/Mock/mockWoodyFlesh.test.ts` | **новый**: карточка за 2 ОС, три гранта, ссылка у `feador`, грант делит `blood-loss` в проекции |

### Документы

| Файл | Изменение |
| --- | --- |
| `docs/tr/teron-plan-04-woody-flesh.md` | этот план |
| `docs/tr/teron-roadmap.md` | строка T3, журнал |
| `docs/tr/teron-concept-03-woody-flesh.md` | статус реализации |

## 5. Порядок работ

1. Мок-карточка и расовая ссылка, тесты каталога и подписи — чтобы форма была видна в редакторе.
2. PHP-тесты гранта на `blood-loss` и валидатора публикации.
3. `tools/rule-migrate-89.php`, dry-run на `--from=88`; публикация — только после подтверждения.
4. `composer stan`, `composer test:unit`, PHP Game, `npx vitest run` по затронутым файлам, ESLint, `vue-tsc`.
5. `composer maps`, `composer docs-check`.

## 6. Критерии готовности

1. В редакторе у Фэадора и Терона видна «Древесная плоть» за 2 ОС; после покупки Стойкость растёт на 1.
2. В попапе Стойкости виден условный вклад `−3` с областью «Огонь»; на плоское значение листа он не влияет.
3. Огненный удар по персонажу с плотью делит урон по Стойкости с учётом `−3`; не-огненный — без штрафа.
4. Кровопотеря от тика раны делится на 2; с активным Трансом `partial` — на 4.
5. Публикация ревизии 89 проходит `RuleRevisionSpecGuard`; dry-run чистый.
6. Тесты шага зелёные; полный гейт не запускается без явной просьбы.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-11-27 | T3 открыт. Примитивы T1/G1 признаны достаточными, новых нет. Q69–Q73 закрыты: 2 ОС у `feador`, `perfection`/`innate`, человеческая подпись, floor, стек с Трансом. Q74: шкала характеристик не трогается, деление работает с парой база/размер; защита от нуля не нужна. |
| 2026-11-27 | Реализация: карточка и расовая ссылка в моках, миграция 89 (dry-run чистый), человеческая подпись гранта, тесты PHP-тика и TS-проекции. У `state_modify` `source_code` не задаётся — TS-валидатор требует живое правило-источник, а метка `from-woody-flesh` им не является. |
| 2026-11-27 | Ревизия 89 опубликована (`--space=13 --from=88 --commit`). В 89: `woody-flesh` с тремя грантами и ссылка `feador` (`automatic: false`). Проверено чтением ревизии. Осталось: ручная проверка в редакторе и полный прогон по просьбе. |
| 2026-11-27 | Ручная проверка на NPC «Эльфотест» выявила расхождение: PHP-сборка листа применяла гранты всех расовых способностей, включая `automatic: false`, поэтому превью перевода показывало «+1 Стойкости от совершенства» и «−3 против огня» без покупки. Фронт (деталка и редактор) считает только `automatic: true`, поэтому после перевода модификаторов не показывал. Исправлено: `CharacterAbilityGrantReader` берёт только автоматические расовые ссылки. Регрессионный тест — `CharacterLiveComputeTest::testNonAutomaticRacialAbilityDoesNotGrantUntilBought`. |
