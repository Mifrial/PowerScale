# T5a — Наросты

**Статус:** ~СДЕЛАНО~, 2026-11-28 — ревизия 98 опубликована, ручная проверка пользователя пройдена; T5a закрыт.
**Реализация:** ~PHP~ (миграция 98, тесты эффективных предметов), ~VUE~ (моки и подписи), ~МОК~ (карточки в каталоге).
**Опираться на:** ~PHP~ (`ItemModifierSpec`, `ItemModifierOperation`/`MinStrengthOp`/`ActionStrengthOp`/`BlockOp`, `ItemModifierOperations`, `ItemModifierOperationItems`, `ItemModifierItemProfiles`, `ItemModificationGrant`, `CharacterEffectiveItems`, `CharacterCombatItemLayers`, `rule-migrate-96.php` как шаблон публикации карточки), ~МОК~ (`mockModsImport`/`mockItemImport` как образцы `item_modifier`, `mockRules`/`mockRaceImport`, `ItemModifierService`, `GrantedItemService`), ~НЕ ОСНОВА~ (текущая реализация фронта как эталон поведения).

Канон: [`teron-concept.md`](teron-concept.md) §6, [`teron-concept-04-bark-and-armor.md`](teron-concept-04-bark-and-armor.md), [`teron-roadmap.md`](teron-roadmap.md) T5. Предыдущий шаг: [`teron-plan-05-bark-and-armor.md`](teron-plan-05-bark-and-armor.md) — T4 закрыт ревизией 97.

## 1. Цель и границы

Дать Терону улучшение «Наросты»: руки-части тела (`ruka`) становятся тяжелее и опаснее — требование к Силе +2, урон природной атаки +1, защита блока +5. Карточка покупается за 1 ОС, требует «Деревянный доспех» и раскрывается под ним в шаге «Раса».

В шаг не входят: Восстанавливаемость, еда/питьё/воздух, сон и долгий отдых (T5b–T5d); новые операции над предметами; пересмотр профилей `ruka`/`noga`; изменение шкалы характеристик; публикация ревизии без dry-run и подтверждения; полный гейт без явной просьбы.

## 2. Решения

- **Q113. Наросты — это `item_modifier`, а не новый `body_part_modify`.** T4e сделала части тела обычными предметами (`ruka`/`noga`) с weapon- и block-профилями, а T4b уже дал грант `item_modification` и операции `min_strength`, `action_strength`, `block`. Новый примитив дублировал бы их. Карточка Наростов выдаёт `item_modification(ruka, body-nodules-hands)`, модификатор меняет профили руки. Строка `ruka` с количеством 2 или 4 получает модификатор один раз на предмет — все руки одинаковы. Запись `body_part_modify` в концепте считается устаревшей и заменяется этим решением.
- **Q114. «Минимальная сила +2» — это требование, а не бонус.** Наросты тяжёлые: `weapon.min_strength` руки растёт с 3 до 5. Это плата за +1 урона и +5 к защите блока. Формула урона руки (`strength − 2`) не меняется, кроме явной прибавки +1 через `action_strength`.
- **Q115. Карточка способности `body-nodules`.** «Наросты», `type: trait`, `zones.os.levels_cost: [1]`, `automatic: false`. Требование — `has_ability wood-armor` (уровень 1); `parent_ability_code: wood-armor`, чтобы улучшение раскрывалось под доспехом в шаге «Раса», как `great-coverage` и `magic-armor`. Грант уровня 1: `item_modification` с `item_code: ruka`, `modifier_code: body-nodules-hands`, `permanent: true`.
- **Q116. Модификатор `body-nodules-hands`.** `type_code: racial`, `applies.keyword_all: ['weapon', 'hand-unarmed']`, `keyword_any`/`keyword_none` пустые, `price` пустая (грант цену игнорирует, в шопе модификатора нет). `effects[0].text` — игровая подпись. Операции с `when.keyword_all: ['weapon', 'hand-unarmed']` и `source_code: perfection` (тот же источник, что у коры):
  1. `min_strength`, `delta: 2`;
  2. `action_strength`, `field: damage`, `delta: 1`, `profiles: ['strike']`, `damage_type_codes: []`;
  3. `block`, `add: 5`.
  Источник `perfection` один на все три операции, поэтому повторный грант того же модификатора не складывается: `min_strength` и `block` схлопываются по источнику, `action_strength` — по источнику, полю и профилям.
- **Q117. Контент ревизии 98.** Добавляются две карточки — способность `body-nodules` и модификатор `body-nodules-hands` — и их размещения: способность в `abilities-innate-individual` (sort 909), модификатор в `items-other` (sort 903). В спеку `teron` добавляется ссылка `{ "ability_code": "body-nodules", "automatic": false }`. Другие расы карточку не получают. Новых примитивов и миграций данных персонажей нет: эффективный предмет пересчитывается при чтении.

## 3. Форма

```json
// body-nodules — способность
{
  "type": "trait",
  "zones": { "os": { "kind": "array", "levels_cost": [1] } },
  "grants": [{
    "level": 1,
    "grants": [{
      "type": "item_modification",
      "item_code": "ruka",
      "modifier_code": "body-nodules-hands",
      "permanent": true
    }]
  }],
  "parameters": [],
  "requirements": [{
    "level": 1,
    "requirements": [{ "type": "has_ability", "ability_code": "wood-armor", "min_level": 1 }]
  }],
  "parent_ability_code": "wood-armor"
}

// body-nodules-hands — модификатор предмета
{
  "price": { "add_gm": null, "factor": null, "by_keyword": null, "min_final_gm": null, "add_gm_per_100g": null },
  "applies": { "keyword_all": ["weapon", "hand-unarmed"], "keyword_any": [], "keyword_none": [] },
  "effects": [{ "text": "Наросты на руках: минимальная сила +2, урон природной атаки +1, блокирование +5." }],
  "type_code": "racial",
  "operations": [
    {
      "type": "min_strength",
      "when": { "keyword_all": ["weapon", "hand-unarmed"], "keyword_any": [], "keyword_none": [] },
      "delta": 2,
      "source_code": "perfection"
    },
    {
      "type": "action_strength",
      "when": { "keyword_all": ["weapon", "hand-unarmed"], "keyword_any": [], "keyword_none": [] },
      "field": "damage",
      "delta": 1,
      "profiles": ["strike"],
      "damage_type_codes": [],
      "source_code": "perfection"
    },
    {
      "type": "block",
      "when": { "keyword_all": ["weapon", "hand-unarmed"], "keyword_any": [], "keyword_none": [] },
      "add": 5,
      "source_code": "perfection"
    }
  ]
}
```

Ожидаемые числа для `ruka` (база: `min_strength` 3, урон `strength − 2` дробящий, блок 1, прочность `5|2`):

| Поле | Без Наростов | С Наростами |
| --- | --- | --- |
| Минимальная Сила | 3 | 5 |
| Урон удара | `strength − 2` | `strength − 1` |
| Защита блока | 1 | 6 |
| Прочность | `5|2` | `5|2` |

## 4. Аудит кодовой базы

- `ruka` — врождённый предмет с признаками `weapon`, `hand-unarmed`, `one-handed`, `item-section-natural`; `weapon.min_strength = 3`, профиль `strike` с уроном `strength − 2` (дробящий), `block_profile.defense = 1`, `efficiency = 5`, `weapon.durability = 5|2`.
- `noga` — такой же предмет с `foot-unarmed`; Наросты его не трогают.
- Грант `item_modification` уже в контракте и применяется на чтении/сохранении/бою: `CharacterEffectiveItems::modifierCodes` собирает коды из активных способностей и автоматических расовых ссылок, `forItem` прогоняет `ItemModifierOperations::apply`.
- `CharacterCombatItemLayers::equippedItem` берёт эффективный предмет, поэтому удар и блок в бою увидят изменённые профили без отдельной ветки.
- PHP-операции уже есть: `min_strength` пишет `weapon.min_strength`/`shield.min_strength`, `action_strength` дописывает `ActionCharacteristicModifier` в формулу урона нужного профиля, `block` масштабирует `block_profile.defense` слагаемым.
- TS-паритет есть: `ItemModifierService.applyMinStrength`, `applyActionStrength`, `applyBlock`; `ItemModifierOp` описывает все три ветки. Правок логики не требуется.
- Подписи операций в редакторе уже разобраны `RuleViewLabelService` (`min_strength`, `action_strength`, `block`).
- Миграция 97 показала шаблон публикации: собрать срез, добавить карточки через `RuleCommitEntry::put`, проверить `RuleRevisionSpecGuard`, при `--commit` вызвать `commit` с каталогом.

## 5. Карта файлов

- `www/mifrial/tools/rule-migrate-98.php` — новая миграция: две карточки, размещения, ссылка у `teron`; dry-run по умолчанию.
- `www/mifrial/modules/Roleplay/Character/tests/CharacterEffectiveItemsTest.php` — новый тест: Наросты меняют `ruka` (5 / 6 / урон +1), не меняют `noga`; повтор модификатора с одним источником не складывается.
- `draft-front_1.2ds/src/modules/Roleplay/Rule/Service/ItemModifierService.ts` — исправление паритета: пустые `profiles`/`damage_type_codes` у `action_strength` означают «все», как в PHP; сейчас пустой массив в JS трактуется как непустой и операция пропускается.
- `draft-front_1.2ds/src/modules/Roleplay/Rule/__tests__/Service/itemModifierService.test.ts` — кейс Наростов: рука 5/6/урон +1, нога не меняется.
- Моки каталога не трогаются: карточек T4b–T4d (`bark-skin`, `wood-armor`, `magic-armor`) в моках нет, добавлять только Наросты было бы разнородно. TS-тест строит спеку инлайном, как `bodyPlanService.test.ts`.
- `docs/tr/teron-concept.md` §6 и §8, `docs/tr/teron-concept-04-bark-and-armor.md` §2–3 — заменить `body_part_modify` на переиспользование `item_modifier`.
- `docs/tr/teron-roadmap.md` — статус T5a и журнал.

## 6. Тесты

1. Миграция 98 в dry-run: добавлены `body-nodules` и `body-nodules-hands`, у `teron` появилась ссылка, ошибок нет; повторный запуск от 98 не плодит карточки.
2. `CharacterEffectiveItems`: у Терона с `body-nodules` рука получает `min_strength` 5, защиту блока 6, урон `strength − 1`; без карточки — 3 / 1 / `strength − 2`.
3. Модификатор не задевает `noga` и предметы без `hand-unarmed`.
4. Повторный грант того же модификатора в PHP-примитиве не даёт +4/+10/+2 — источник `perfection` схлопывает; в реальном пути коды модификаторов уникальны (`array_unique`/`Set`).
5. Бой: удар рукой наносит на 1 больше, блок рукой даёт защиту 6.
6. TS: `ItemModifierService` на спеке Наростов даёт те же числа (5 / 6 / урон +1), на ноге — базовые; пустые `profiles`/`damage_type_codes` больше не отменяют операцию.
7. `composer stan`, `composer test:unit`, `vue-tsc`, тесты Character/Rule — зелёные; `docs-check` — чисто.

## 7. Порядок

1. Миграция 98 и dry-run.
2. PHP-тест эффективного предмета и боя.
3. Моки и TS-тест.
4. Концепт и дорожная карта.
5. Публикация ревизии 98 после подтверждения, ручная проверка.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-11-28 | T5 разрезан на T5a–T5d. Начат T5a: аудит показал, что `ruka` уже предмет с weapon/block-профилями, а операции `min_strength`/`action_strength`/`block` и грант `item_modification` готовы с T4b. Q113: новый `body_part_modify` не вводится. Q114: минимальная сила — требование +2. Q115–Q117: карточки `body-nodules`/`body-nodules-hands`, миграция 98, ссылка у `teron`. |
| 2026-11-28 | Реализация T5a: миграция 98 (dry-run чистый), PHP-тест эффективного предмета, TS-тест модификатора. Найден и исправлен паритетный баг TS: пустые `profiles`/`damage_type_codes` у `action_strength` трактовались как «ничего не подходит», из-за чего урон не менялся. `composer stan`, `composer test:unit` (1572, 1 skip), `vue-tsc`, Rule+Character vitest (1067) — зелёные. Ревизия 98 опубликована; на срезе 98 у Терона рука даёт min_strength 5, блок 6 и модификатор урона +1 от `perfection`. |
| 2026-11-28 | Проверка пользователя нашла две дыры: боевой `GameStrikeEquipment` собирал предмет из сырой спеки и модификаторов строки, игнорируя гранты способностей, а карточка инвентаря считала `effectiveSpec` только по выбранным вручную модификаторам. Исправлено: бой идёт через `CharacterEffectiveItems`, инвентарь учитывает `grantedModifierRuleIds`. На сохранённом листе Эльфотеста рука теперь 5 / блок 6 / урон `strength − 1`; тесты Game и Character зелёные. |
