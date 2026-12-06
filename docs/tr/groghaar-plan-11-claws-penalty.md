# G9 — Когти и оружие в руке

**Статус:** ~ЧАСТИЧНО~, 2026-12-06 — ревизия 119 опубликована; ждёт ручной проверки и полного прогона.
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — помеха на попадание оружием, удерживаемым в руке с когтями, и её снятие «Скрывающимися когтями»; расширение `current_action_check_modifier`; PHP-миграция.
**Опираться на:** ~PHP~ (`ActionEffects`, `CurrentActionCheckModifierEffect`, `GameStrikeModifiers`, `GameStrikeCheckAdvantage`, `GameStrikeResolutionRolls`, `GameStrikeResolutionContext`, `GameStrikeEquipment`, `CharacterHands`, `AdvantageSourceLabels`), ~МОК~ (`mockRuleImport.ts`, `mockDevelopmentImport.ts`), ~НЕ ОСНОВА~ ([AI.md](<../rule/race/draconic/groghaar/[AI] Дракониды/AI.md>) — только формулировка помехи).

## 1. Цель и границы

Дать `natural-claws` механику помехи и превратить `hidden-claws` из текстовой карточки в реальное снятие этой помехи. Помеха должна работать на сервере и в превью фронта; карточки, цены и выдача предметов не меняются.

**Входит:**

- новое необязательное поле `min_occupy_hands` у `current_action_check_modifier`;
- эффекты `check-hit −1` у `natural-claws` и `+1` того же источника у `hidden-claws`;
- обновление описаний и `contentNote` обеих карточек;
- метка источника `claws` в PHP и Vue;
- PHP/TS-паритет, тесты, миграция 119.

**Не входит:**

- слот «левая/правая рука» и точная привязка оружия к конкретной руке;
- поломка когтей, «нельзя пользоваться сломанными» и прочие сложные свойства природного оружия;
- штраф за оружие в руке **без** когтей;
- изменение цены, зон или выдачи предметов;
- публикация ревизии без dry-run и подтверждения; полный прогон без явной просьбы.

## 2. Исходное состояние

- `natural-claws` уже выдаёт два предмета `claws`; в описании написано про помеху, но механики нет.
- `hidden-claws` — текстовая карточка с требованием `has_ability natural-claws`; `contentNote` фиксирует, что механики нет.
- В `groghaar-plan-02-weapon-profiles.md` свойство оставлено текстом: «Нет scope „оружие в этой руке“».
- В `CharacterHands` руки — общий пул из двух; левая и правая не различаются. Когти есть на обеих руках, поэтому «оружие в руке с когтями» = любой удар предметом, занимающим хотя бы одну руку.

## 3. Решения

- **Q1. Помеха −1.** Стандартная `check_advantage`-помеха; источники складываются по правилу «сильнейший плюс и сильнейший минус одного источника».
- **Q2. Условие — занятые руки, не слот.** `min_occupy_hands: 1` отсекает природное оружие (`maw`, `horns`, `tail`, `wing`, `claws` — `occupyHands 0`) и оставляет оружие, щит и двуручное оружие.
- **Q3. Один источник `claws`.** `natural-claws` даёт −1, `hidden-claws` +1; вместе схлопываются в 0. В разборе броска видно две записи, а не скрытая отмена.
- **Q4. Скрывающиеся когти не запрещают когти.** Карточка снимает штраф оружию, но атака когтями остаётся доступной; она и так не штрафуется по `min_occupy_hands`.
- **Q5. Щит и двуручное оружие считаются.** Они занимают руки; атака ими — это оружие в руке с когтями.
- **Q6. Сервер — источник истины, фронт — превью.** Фронт фильтрует те же записи по `occupyHands`, чтобы диалог удара показывал те же помехи.
- **Q7. Миграция 119.** От 118; ревизия публикуется после dry-run и подтверждения.
- **Q8. Когти занимают руку.** Когтей ровно по одному на руку (`quantity: 2`), поэтому число ударов когтями равно `min(quantity, свободные руки)`, как у врождённой «Руки» (`ruka`). Рука, занятая кинжалом или двуручником, удар когтями не даёт. Отдельного слота «левая/правая» по-прежнему нет: считается только общий пул свободных рук.

## 4. Карточки

| Код | Имя | Изменение |
| --- | --- | --- |
| `natural-claws` | Когти | `action_effects: [{ type: 'current_action_check_modifier', check_codes: ['check-hit'], delta: -1, source_code: 'claws', min_occupy_hands: 1 }]` |
| `hidden-claws` | Скрывающиеся когти | `action_effects: [{ type: 'current_action_check_modifier', check_codes: ['check-hit'], delta: 1, source_code: 'claws', min_occupy_hands: 1 }]`; описание — «снимает помеху», `contentNote` обновить |

Форма эффекта:

```ts
{
  type: 'current_action_check_modifier';
  check_codes: string[];
  delta: number;
  source_code?: string;
  /** Эффект входит, только если удар занимает не меньше N рук. */
  min_occupy_hands?: number;
}
```

## 5. Примитив `min_occupy_hands`

- **PHP-разбор.** `CurrentActionCheckModifierEffect` получает `?int $minOccupyHands`; `ActionEffects::follow()` читает `SpecShape::optionalInt($row, 'min_occupy_hands')`. Значение — целое ≥ 0. Это точное повторение уже существующего `CurrentActionAttackCharacteristicModifierEffect::minOccupyHands`, поэтому примитив не новый.
- **PHP-бой.** `GameStrikeCheckAdvantage::of($effect, $checkCode, int $occupyHands = 0)` возвращает запись, только если `min_occupy_hands` пуст или `occupyHands >= min`.
- **Сбор помех.** `GameStrikeModifiers::passiveCheckAdvantages()` получает необязательный `array $attackContext`; `GameStrikeResolutionRolls::hitAdvantages()` берёт готовый контекст через уже существующий `GameStrikeResolutionContext::attackFilterContext($game, $row)` — он возвращает `damageTypeCode` и `occupyHands`. Отдельный расчёт через `participantChoices()+equipment->occupyHands()` не нужен.
- **Второй вызов.** `GameStrikeChecks::checkAdvantages()` тоже вызывает `GameStrikeCheckAdvantage::of()`, но без контекста удара. Для G9 это нормально: эффект стоит на пассивных чертах; если позже `min_occupy_hands` появится на карточке действия, этот путь его отсечёт и это надо будет расширять отдельно.
- **PHP: автоматические черты.** `passiveCheckAdvantages()` требует `abilityLevels[code] >= 1`, но `abilityLevels` не содержит автоматических расовых кодов: у NPC 9 «Даконь» (аргхат) в листе есть `natural-claws`/`hidden-claws` в `racialAbilityCodes`, но не в `abilityLevels`. Без правки штраф не сработает у аргхата и швача. Решение: `GameStrikeResolutionContext::abilityLevels()` добавляет автоматические коды расы (`CharacterRaceAbilityCodes::getAutomaticCodes`) уровнем 1; это локально для боя и не меняет сохранённый лист. Альтернатива — писать автоматические коды в `abilityLevels` при сборке листа, но это шире и затрагивает другие расчёты.
- **TS-тип.** `ActionEffect` получает `min_occupy_hands?: number` у `current_action_check_modifier`; `ActionEffectLabelService` при поле добавляет пояснение «только для оружия в руке».
- **TS-сбор.** Здесь главный пробел: `HitLaunchDialog` сейчас собирает проверочные модификаторы только из карточки действия, её дочерних навыков и `stateRuntimeEffectsService`, а пассивные trait-эффекты (`natural-claws`, `hidden-claws`) не читает. Нужен новый метод `ActionEffectService.passiveCheckModifiersForActor(actor, rules, checkCode, attackContext)`, который проходит по owned-способностям **и автоматическим расовым ссылкам** (`raceSpecService.nearestAbilities(version.raceRuleCode, …, true)`), берёт `current_action_check_modifier`, фильтрует по `min_occupy_hands` через `characterHandsService.occupyHandsForAttack(...)` и возвращает записи с источниками. `HitLaunchDialog.attackerHitAdvantageSummary` добавляет их к общему списку.
- **Неттинг.** `hidden-claws +1` должен складываться в 0 с `natural-claws −1` внутри общего списка; существующий `aggregateSourceDeltasService` уже суммирует по источнику. Нельзя полагаться только на `currentActionCheckModifiersForActor()`: он включает лишь уменьшения уже существующей помехи и не покажет пассивную `−1`. Если нужен строгий паритет с этим правилом, `+1` можно включать только при наличии `−1` того же источника; требование `hidden-claws → natural-claws` уже гарантирует пару.
- **Подпись источника.** `claws` → «Когти» в `AdvantageSourceLabels` и `ADVANTAGE_SOURCE_LABELS`.
- **Валидация.** `min_occupy_hands` — необязательное целое ≥ 0; отрицательное значение отклоняется.
- **Текст предмета.** В `mockItemImport.ts` описание `claws` и карточке `hidden-claws` сейчас написано «не реализовано»; после G9 остаётся только непокрытая часть про доплату ОД за груз. Миграция 119 обновляет и описание предмета `claws`, и `contentNote` карточек.

## 6. Файлы

| Слой | Файл | Изменение |
| --- | --- | --- |
| PHP | `Rule/Dto/Spec/Ability/Effect/CurrentActionCheckModifierEffect.php` | поле `minOccupyHands` |
| PHP | `Rule/Spec/ActionEffects.php` | разбор `min_occupy_hands` |
| PHP | `Game/Service/GameStrikeCheckAdvantage.php` | фильтр по `occupyHands` |
| PHP | `Game/Service/GameStrikeModifiers.php` | контекст удара в `passiveCheckAdvantages()` |
| PHP | `Game/Service/GameStrikeResolutionRolls.php` | расчёт `occupyHands` и передача в модификаторы |
| PHP | `Game/Service/GameStrikeResolutionContext.php` | автоматические коды расы в `abilityLevels()` |
| PHP | `Mechanic/Constant/AdvantageSourceLabels.php` | подпись `claws` |
| TS | `Rule/Dto/Ability/ActionEffect.ts` | `min_occupy_hands` |
| TS | `Game/Service/ActionEffectService.ts` | пассивные проверочные модификаторы + фильтр `occupyHands` |
| TS | `Game/Component/HitLaunchDialog.vue` | пассивные модификаторы в сводке попадания |
| TS | `Rule/Service/ActionEffectLabelService.ts` | пояснение к эффекту |
| TS | `Rule/Constant/ADVANTAGE_SOURCE.ts` | подпись `claws` |
| МОК | `Rule/Mock/mockRuleImport.ts` | `action_effects` у `natural-claws`/`hidden-claws`; `TraitSpec` |
| МОК | `Rule/Mock/mockItemImport.ts` | описание предмета `claws` |
| PHP | `tools/rule-migrate-119.php` | миграция от 118 |

## 7. Тесты

- **PHP unit.** Разбор `min_occupy_hands`; `GameStrikeCheckAdvantage::of` не отдаёт запись при `occupyHands < min` и отдаёт при равенстве.
- **PHP MySQL.** Персонаж с `natural-claws` и мечом: бросок попадания мечом получает `−1` с источником `claws`; атака когтями — без помехи; атака пастью — без помехи; с `hidden-claws` сумма по источнику `0`. Отдельно проверить автоматические когти: швач (только `natural-claws` автоматически) получает штраф, аргхат (автоматические `natural-claws` + `hidden-claws`) — ноль.
- **TS.** `ActionEffectService.passiveCheckModifiersForActor()` даёт `−1` с источником `claws` при `occupyHands = 1`, не даёт при `0`, а вместе с `hidden-claws` даёт две записи и сумму `0`; подпись эффекта содержит пояснение.
- **МОК.** `TraitSpec` принимает `action_effects`; обе карточки валидны; `hidden-claws` по-прежнему требует `natural-claws`.
- **Документация.** `composer maps`, `composer docs-check`.

## 8. Гейт шага

- эффекты видны в карточках правил и в разборе броска;
- PHP dry-run миграции 119 чистый;
- затронутые vitest, `vue-tsc`, lint зелёные;
- `composer stan` + `composer test:unit` зелёные;
- `composer maps`/`docs-check` зелёные;
- полный прогон — только после ручной проверки и по явной просьбе.

## 9. Открытые вопросы

- Точная подпись источника и эффекта в интерфейсе: «Когти» или «Оружие в руке с когтями».
- Нужна ли отдельная строка в чате о помехе; по умолчанию помеха видна только в разборе броска.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-12-06 | План написан. Автор подтвердил помеху −1. Решено не вводить слот руки: когти на обеих руках, условие `min_occupy_hands: 1` отсекает природное оружие. Снятие — `+1` того же источника от `hidden-claws`. |
| 2026-12-06 | Перепроверка: `min_occupy_hands` уже есть у `current_action_attack_characteristic_modifier`, серверный контекст даёт `attackFilterContext()`. Главный пробел — фронт: `HitLaunchDialog` не читает пассивные trait-эффекты, нужен новый метод `passiveCheckModifiersForActor()`. Также нужны `action_effects` в `TraitSpec` мока и обновление описания предмета `claws`. |
| 2026-12-06 | Реализовано: PHP-разбор и фильтр по `occupyHands`, автоматические расовые коды в `abilityLevels()`, подпись `claws`; фронтовый `passiveCheckModifiersForActor()` с автоматическими ссылками, `HitLaunchDialog`, подписи и моки. Миграция `rule-migrate-119.php` обновляет `natural-claws`, `hidden-claws` и предмет `claws`; dry-run с 118 чистый. Тесты: PHP unit 1773/5279/1 skip, Game+Rule vitest 257 файлов / 1904 теста, `vue-tsc`, eslint, prettier — зелёные. |
| 2026-12-06 | **Ревизия 119 опубликована:** `natural-claws` — помеха −1 на попадание при `occupyHands ≥ 1`, `hidden-claws` — +1 того же источника `claws`, предмет `claws` обновлён. G9 ждёт ручной проверки и полного прогона. |
| 2026-12-06 | Ручная проверка: когти больше не бьют занятой рукой. Число экземпляров удара считается как `min(quantity, свободные руки)` для врождённых оружий рук (`ruka`, `claws`) в `CharacterHandsService.attackInstanceCount`; добавлен список `INNATE_HAND_WEAPON_CODES` и тесты. Заодно в `GameChatTab.vue` плашки боя и инициатива собраны в одну боковую колонку: раньше каждая плашка была отдельным flex-ребёнком и растягивала чат. Ревизия не менялась — правки только во фронте. G9 остаётся `~ЧАСТИЧНО~` до повторной ручной проверки. |
