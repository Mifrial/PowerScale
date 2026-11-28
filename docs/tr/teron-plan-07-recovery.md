# T5b — Восстанавливаемость

**Статус:** ~ПЛАН~, 2026-11-28 — решения Q118–Q122 открыты, реализация не начата.
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — шаг идёт в PHP+real, как T0–T5a.
**Опираться на:** ~PHP~ (`StateSpec`, `RootSpecs::state`, `AbilityGrants`, `CharacterDonorGrants`, `CharacterRuleSlice`, `GameStrikeConsequenceRules`/`ConsequenceEffects`/`ConsequenceWill`, `GameStrikeChat`, `GameCheckRoll`), ~МОК~ (`injuryRollService`, `InjuryCheckService`, `StateSpec`, `Grant`, `AbilitySpecService`, `RuleValidationService`, `RuleViewLabelService`), ~НЕ ОСНОВА~ (текущая реализация фронта как эталон поведения; `docs/rule/battle/base/AI.md` — исходная книга правил, а не текущая спека движка).

Канон: [`teron-concept.md`](teron-concept.md) §7–§8, [`teron-roadmap.md`](teron-roadmap.md) T5. Предыдущий шаг: [`teron-plan-06-nodules.md`](teron-plan-06-nodules.md) — T5a закрыт ревизией 98.

Сверка текущего поведения: [`docs/specs/check-design.md`](../specs/check-design.md) §«Увечье v2» — там описаны работающие пороги (`≥3×6` смертельное, `≥2×6 + ≥1×5` постоянное, `≥2×6 + ≥1×4` обезображивающее). Книга `docs/rule/battle/base/AI.md` §«Увечья» описывает другую арифметику (`≥2×5` постоянное, ровно одна 4 — шрам); это расхождение фиксируется Q121–Q122, а не чинится в этом шаге.

## 1. Цель и границы

Дать Фэадору (и наследующему Терону) карточку «Восстанавливаемость»: постоянное увечье наступает при большем числе нужных граней. Для этого:

1. **Вынести пороги последствий увечья из кода в спеку** — `maim_thresholds` в карточке состояния `maim`. Сейчас они зашиты в `InjuryRollService::flagsOf()` (TS) и отсутствуют в PHP: реальный удар через `GameStrike...` всегда пишет временное увечье с `permanent: false`.
2. **Добавить грант `injury_threshold_adjust`** — общий примитив: сдвигает названный порог на целое. Карточка `recovery` даёт `permanent_fives +1`.
3. **Применять пороги в обоих рантаймах** — PHP (серверный удар, чат и sidecar состояния) и TS (ручная проверка на увечье и диалоги атаки/каста).

В шаг не входят: пересмотр самих чисел порогов относительно книги правил (Q121–Q122), взрыв шестёрок и выбрасывание 1–2 из книги, лечение увечий и таймеры заживления, еда/питьё/воздух (T5c), сон и долгий отдых (T5d), изменение шкалы характеристик, публикация ревизии без dry-run и подтверждения, полный гейт без явной просьбы.

## 2. Решения

- **Q118. Что означает «+1 к числу успехов» для Восстанавливаемости.** Движок считает постоянное увечье как `sixes ≥ 2 && fives ≥ 1`, а не как книжные «≥2 пятёрки». Рекомендуемый перевод — поднять именно порог пятёрок: `permanent_fives: 1 → 2`, при тех же двух шестёрках. Альтернативы: поднять `permanent_sixes` (2 → 3) или считать сумму «успешных» граней 5/6 и поднимать общий порог. **Открыт.**
- **Q119. Цена и размещение карточки.** Рекомендуется `recovery` за 1 ОС, `automatic: false`, ссылка у `feador` (Терон наследует по дереву рас, как `woody-flesh`); `parent_ability_code: null`. Альтернативы: 2 ОС, автоматическая расовая способность, ссылка у `teron` вместо `feador`. **Открыт.**
- **Q120. Где живут пороги.** Рекомендуется `maim_thresholds` необязательным объектом в спеке состояния `maim` (данные ревизии, читаются обоими рантаймами). Альтернатива — механика `injury@2` с payload (как `roll`/`strike`), но это версия кода, а не данные, и она не даёт карточкам менять пороги. **Открыт.**
- **Q121. Базовые числа: спека движка или книга.** Рекомендуется сохранить работающие числа (`lethal_sixes: 3`, `permanent_sixes: 2`, `permanent_fives: 1`, `disfiguring_sixes: 2`, `disfiguring_fours: 1`) и вынести их в спеку без изменения баланса; расхождение с книгой записать находкой. **Открыт.**
- **Q122. «Шрам» книги против `disfiguring` движка.** Книга: ровно одна 4 — шрам. Движок: `≥2×6 и ≥1×4` — обезображивающее. Рекомендуется не менять поведение в T5b, только вынести числа в данные. **Открыт.**
- **Q123. Грант читается из уровней листа.** PHP-путь урона (`GameStrikeConsequenceEffects`) не получает `choices`, но получает посчитанный лист, где `sheet.abilityLevels` — все активные способности, включая автоматические расовые (проверено на Эльфотесте). Поэтому резолвер порогов читает `abilityLevels` и `CharacterDonorGrants::activeForLevel`, без протягивания `choices` через пять сигнатур. TS читает `version.abilities` + автоматические расовые ссылки через `raceSpecService`. **Закрыт.**
- **Q124. Правило `permanent` в блоках грантов.** Сдвиг действует по тем же правилам, что остальные гранты: блок не выше купленного уровня; грант нижнего блока — только при `permanent: true` (по умолчанию). Отдельной ветки под карточку нет. **Закрыт.**
- **Q125. Один источник сдвигов.** Сдвиги складываются по названию порога (две карточки с `+1` дают `+2`); отрицательные значения допустимы валидатором, но в контенте T5b их нет. **Закрыт.**

## 3. Форма

### 3.1. Пороги в карточке `maim`

Необязательное поле; отсутствие — кодовые умолчания, совпадающие с текущим поведением:

```json
{
  "maim": true,
  "maim_thresholds": {
    "lethal_sixes": 3,
    "permanent_sixes": 2,
    "permanent_fives": 1,
    "disfiguring_sixes": 2,
    "disfiguring_fours": 1
  }
}
```

Правило вывода флагов (одинаково в PHP и TS):

```text
lethal      = sixes ≥ lethal_sixes
permanent   = sixes ≥ permanent_sixes && fives ≥ permanent_fives
disfiguring = sixes ≥ disfiguring_sixes && fours ≥ disfiguring_fours
```

`permanent` и `disfiguring` могут быть истинны одновременно (как сейчас в TS-тесте). `lethal` не отменяет остальные флаги. Срок лечения не бросается при `permanent: true`.

### 3.2. Грант способности

```json
{ "type": "injury_threshold_adjust", "threshold": "permanent_fives", "amount": 1 }
```

- `threshold` — одно из имён полей `maim_thresholds`; валидатор отклоняет неизвестное имя.
- `amount` — целое, может быть отрицательным; ноль допустим, но бессмысленен.
- `permanent` — как у остальных грантов, по умолчанию `true`.

### 3.3. Карточка «Восстанавливаемость»

```json
{
  "type": "trait",
  "zones": { "os": { "kind": "array", "levels_cost": [1] } },
  "grants": [{
    "level": 1,
    "grants": [{
      "type": "injury_threshold_adjust",
      "threshold": "permanent_fives",
      "amount": 1
    }]
  }],
  "parameters": [],
  "requirements": [],
  "parent_ability_code": null
}
```

Ссылка у `feador`: `{ "ability_code": "recovery", "automatic": false }`.

### 3.4. Результат

| Условие на гранях после drop | Без карточки | С «Восстанавливаемостью 1» |
| --- | --- | --- |
| `≥3×6` | смертельное | смертельное |
| `2×6 + 1×5` | постоянное | малое (временное) |
| `2×6 + 2×5` | постоянное | постоянное |
| `2×6 + 1×4` | обезображивающее | обезображивающее |

## 4. Аудит кодовой базы

- **TS-пороги зашиты:** `InjuryRollService::flagsOf()` (`draft-front_1.2ds/src/modules/Roleplay/Game/Service/InjuryRollService.ts:118`) считает `sixes/fives/fours` по `rolled.adjustedRolls`; при `permanent` срок лечения не бросается (`:204`).
- **TS-вход проверки:** `InjuryCheckService::applyInjuryCheck()` (`:51`) получает `args.targetVersion` (раса и купленные способности), но не считает сдвиги; результат уходит в `addCombatState` вместе с `maim.permanent/lethal/disfiguring`.
- **TS-тест фиксирует текущие числа:** `injuryRollService.test.ts:155` («≥2×6 и 5 — постоянное; ≥2×6 и 4 — обезображивающее»).
- **PHP-порогов нет:** `GameStrikeConsequenceEffects::maimEffect()` (`www/mifrial/modules/Roleplay/Game/Service/GameStrikeConsequenceEffects.php:454`) получает бросок и силу, но не смотрит на грани; `GameStrikeConsequenceRules::maimSidecar()` (`:151`) всегда возвращает `permanent: false` и бросает срок. `GameStrikeChat::maimText()` (`:278`) всегда пишет «временное», `getMaimPayload()` (`:126`) жёстко ставит `false` во все флаги.
- **PHP уже принимает постоянное увечье:** `CharacterActualStateRows::assertMaimKey()` (`www/mifrial/modules/Roleplay/Character/Service/CharacterActualStateRows.php:1128`) требует `healTotal/healUnit` только при `permanent: false`; ключи `lethal`/`disfiguring` уже разрешены.
- **Грани доступны:** `GameCheckRoll::throwWithDifficulty()` возвращает `adjustedRolls` (`www/mifrial/modules/Roleplay/Game/Service/GameCheckRoll.php:697`); `GameStrikeConsequenceWill::maim()` (`:122`) возвращает этот бросок как есть.
- **Лист даёт уровни:** у Эльфотеста `sheet.abilityLevels` содержит все активные способности (28 записей, включая автоматические `fea`, `magic-resistance`); `CharacterDonorGrants::activeForLevel()` (`www/mifrial/modules/Roleplay/Character/Service/Sheet/Spec/CharacterDonorGrants.php:55`) уже реализует правило `permanent`-блоков.
- **Парсер состояния:** `RootSpecs::state()` (`www/mifrial/modules/Roleplay/Rule/Spec/RootSpecs.php:155`) перечисляет поля явно; `StateSpec` — длинный конструктор (`StateSpec.php:44`). TS-зеркало — `StateSpec.ts:17`.
- **Парсер грантов:** `AbilityGrants::branch()` (`www/mifrial/modules/Roleplay/Rule/Spec/AbilityGrants.php:146`) — единственная точка нового типа; TS — `Grant.ts:15`, `AbilitySpecService.ts:262`, `RuleValidationService.ts:2016`, `RuleViewLabelService.ts:173`, форма — `GrantEditor.vue:667`.
- **Редактор состояния теряет поле:** `StateEditor.vue` (`stateFromSpec`/`specToEmit`, `:42`/`:148`) не переносит `check_difficulty_size`, хотя оно есть у карточки `maim` в ревизии 98. При добавлении `maim_thresholds` это поле тоже нужно провести через редактор, иначе сохранение карточки из UI обнулит пороги.
- **Публикация:** шаблон — `tools/rule-migrate-98.php` (`RuleCommitEntry::put`, `RuleSpaceCatalogPlacement`, `RuleRevisionSpecGuard`, dry-run по умолчанию).

## 5. Карта файлов

### PHP (`www/mifrial/`)

- `modules/Roleplay/Rule/Dto/Spec/MaimThresholds.php` — новый DTO: пять целых, `defaults()`, `with(array $deltas)`, `toArray()`.
- `modules/Roleplay/Rule/Dto/Spec/StateSpec.php` — поле `maimThresholds` и геттер.
- `modules/Roleplay/Rule/Spec/RootSpecs.php` — разбор необязательного `maim_thresholds`.
- `modules/Roleplay/Rule/Dto/Spec/Ability/InjuryThresholdAdjustGrant.php` — новый грант: `threshold`, `amount`, `permanent`.
- `modules/Roleplay/Rule/Spec/AbilityGrants.php` — ветка `injury_threshold_adjust`.
- `modules/Roleplay/Character/Service/Sheet/Spec/CharacterMaimThresholds.php` — базовые пороги из карточки `maim` + сдвиги из `sheet.abilityLevels`; возвращает `MaimThresholds`.
- `modules/Roleplay/Game/Service/GameStrikeConsequenceRules.php` — `maimFlags(array $roll, MaimThresholds $t): array`; `maimSidecar(int $strength, array $flags)` без срока при `permanent`.
- `modules/Roleplay/Game/Service/GameStrikeConsequenceEffects.php` — считает флаги, кладёт sidecar с флагами, дописывает `$maim['injury']` для чата.
- `modules/Roleplay/Game/Service/GameStrikeChat.php` — `maimText()` и `getMaimPayload()` берут флаги из `$roll['injury']`, иначе прежние `false`.
- `tools/rule-migrate-99.php` — новые правила, размещение `recovery` в `abilities-innate-individual`, `maim_thresholds` у карточки `maim`, ссылка у `feador`; dry-run по умолчанию.

### Frontend (`draft-front_1.2ds/`)

- `src/modules/Roleplay/Rule/Dto/State/StateSpec.ts` — `maim_thresholds`.
- `src/modules/Roleplay/Rule/Dto/Ability/Grant.ts` — новый тип гранта.
- `src/modules/Roleplay/Rule/Service/Spec/AbilitySpecService.ts` — умолчания формы.
- `src/modules/Roleplay/Rule/Service/RuleValidationService.ts` — проверка `threshold` и `amount`.
- `src/modules/Roleplay/Rule/Service/RuleViewLabelService.ts` — человеческая подпись гранта.
- `src/modules/Roleplay/Rule/Component/Editors/GrantEditor.vue` — поля «порог» и «сдвиг».
- `src/modules/Roleplay/Rule/Component/Editors/StateEditor.vue` — round-trip `maim_thresholds` (и заодно `check_difficulty_size`).
- `src/modules/Roleplay/Game/Dto/MaimThresholds.ts` — тип и умолчания.
- `src/modules/Roleplay/Game/Service/MaimThresholdService.ts` — базовые пороги из карточки `maim` + сдвиги из `version.abilities` и автоматических расовых ссылок.
- `src/modules/Roleplay/Game/Service/InjuryRollService.ts` — `flagsOf(faces, thresholds)`.
- `src/modules/Roleplay/Game/Service/InjuryCheckService.ts` — резолв порогов из `targetVersion` и передача в бросок.

### Документы

- `docs/tr/teron-concept.md` §7 и §8 — убрать «итерация 2», описать `maim_thresholds` и `injury_threshold_adjust`.
- `docs/tr/rule-system.md` §«State, poison, sense и age» — пороги увечья задаются данными карточки `maim`, не кодом.
- `docs/specs/check-design.md` §«Увечье v2» — пометить, что числа берутся из `maim_thresholds`, а `recovery` сдвигает `permanent_fives`.
- `docs/tr/teron-roadmap.md` — статус T5b и журнал.

## 6. Тесты

1. **PHP, `MaimThresholds`:** отсутствие поля даёт умолчания; явные числа читаются; неизвестное имя порога и не-целое значение отклоняются.
2. **PHP, `CharacterMaimThresholds`:** без `recovery` — базовые; с `recovery` уровня 1 — `permanent_fives = 2`; карточка без покупки не влияет; грант нижнего блока с `permanent: false` не действует на верхнем уровне.
3. **PHP, `maimFlags`:** `3×6` — смертельное; `2×6 + 1×5` — постоянное при базе и не постоянное при `+1`; `2×6 + 1×4` — обезображивающее; успех — все флаги `false`.
4. **PHP, sidecar:** постоянное увечье пишется без `healTotal/healUnit`, временное — со сроком; `CharacterActualStateRows` принимает обе формы.
5. **PHP, чат:** `getMaimPayload()` отдаёт флаги из броска; `maimText()` пишет «постоянное»; без `injury` в броске — прежняя форма и `false`.
6. **PHP, интеграция удара:** мок-бросок с `2×6 + 1×5` на Фэадоре без карточки даёт постоянное увечье и `permanent: true` в операции состояния; с карточкой — временное.
7. **TS, `MaimThresholdService`:** умолчания без карточки; `recovery` из `version.abilities`; автоматическая расовая ссылка; сдвиги складываются.
8. **TS, `InjuryRollService`:** обновить тест порогов; `2×6 + 1×5` при `permanent_fives = 2` — временное, `2×6 + 2×5` — постоянное; `permanent` не бросает срок лечения.
9. **TS, редактор:** спек гранта и состояния переживает round-trip (включая `check_difficulty_size`).
10. **Миграция 99:** dry-run добавляет `recovery` и `maim_thresholds`, у `feador` появляется ссылка; повторный запуск не плодит карточки.
11. **Гейт шага:** `composer stan`, `composer test:unit`, `vue-tsc`, lint, затронутые vitest, `docs-check` — зелёные; полный прогон — по отдельной просьбе.

## 7. Порядок

1. Q118–Q122 закрыть с пользователем.
2. PHP: DTO/парсеры `maim_thresholds` и `injury_threshold_adjust`, тесты.
3. PHP: `CharacterMaimThresholds`, флаги в последствиях удара, sidecar и чат, тесты.
4. TS: типы, парсеры, валидация, подпись, редактор.
5. TS: `MaimThresholdService`, `InjuryRollService`, `InjuryCheckService`, тесты.
6. Миграция 99 (карточка, ссылка, пороги, каталог), dry-run.
7. Концепт, `rule-system`, `check-design`, дорожная карта.
8. Публикация ревизии 99 после подтверждения и ручная проверка на Тероне/Фэадоре.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-11-28 | T5b начат после закрытия T5a. Аудит: пороги постоянного увечья зашиты в TS `InjuryRollService::flagsOf()`, в PHP реальный удар всегда пишет `permanent: false`; `CharacterActualStateRows` уже принимает постоянное увечье. Предложены `maim_thresholds` в карточке `maim` и грант `injury_threshold_adjust`; Q118–Q122 открыты. |
