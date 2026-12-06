# G1b — Тело: черты-выдачи и модификаторы

**Статус:** ~СДЕЛАНО~ — моки, расширение `action_strength` и миграция `rule-migrate-103.php` готовы 2026-12-02; ревизия 103 опубликована, карточки проверены в слайсе.
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — карточки `ability`, предмет `scales`, источник `scales-source`, модификаторы `item_modifier`, расширение `action_strength` полем `strength`; PHP-миграция.
**Опираться на:** ~PHP~ (`item_modification`, `ItemModifierOperations`, `ActionStrengthOp`, `resistance`, `defense_slot`, `characteristic_modify`, параметр `x`), ~МОК~ (`mockRuleImport.ts` — `traitRule`/`magic-resistance`/`innateTrait`, `mockModsImport.ts` — `modifier`/`bark-skin-perfection`, `mockItemImport.ts` — `scales`-подобные `skin`, `mockRules.ts` — `source`), ~НЕ ОСНОВА~ ([AI.md](<../rule/draconic/groghaar/[AI] Дракониды/AI.md>) — сырьё, не канон).

## 1. Цель и границы

Дать драконидам покупные черты тела: пять черт-выдач врождённого оружия, простые расовые черты (`fire-resistance`, `dragon-visage`, `hidden-claws`, `perfect-attention`) и улучшения природного оружия (`dragon-maw`, `sharp-claws`, `piercing-horns`), плюс предмет `scales` для «Гибкой чешуи».

**Не входит:**

- привязка бесплатных черт к расам — это G7 (сборка пакета);
- `dragon-armor`, `dragon-wings`, `dragon-horns` — G2;
- штраф «оружие в руке с когтями» и его снятие — **отложены в G9**; `hidden-claws` остаётся текстовой карточкой;
- `StateModifyTarget.duration` и ускорение заживления увечий пасти — **не реализуем**: карточка пишет эффект текстом и заметкой;
- публикация ревизии без dry-run и подтверждения; полный прогон без явной просьбы.

## 2. Источник

[AI.md](<../rule/draconic/groghaar/[AI] Дракониды/AI.md>): «Тело Грогхаар» (бесплатный набор) и «Тело дракона» (1 ОС) распались на отдельные карточки. Старые стили оружия и мега-черты в ревизию не грузятся.

## 3. Решения

- **Q1. Коды разведены с предметами.** Предметы: `maw`, `horns`, `claws`, `tail`, `wing`. Черты-выдачи: `natural-maw`, `natural-horns`, `natural-claws`, `natural-tail`, `natural-wings`. Улучшения: `dragon-maw`, `sharp-claws`, `piercing-horns`, `flexible-scales`.
- **Q2. Все черты покупаемые, 1 ОС.** Выдача предметов стоит 1 ОС; когти и крылья выдают по два предмета. Точная цена — оценка до балансировщика; бесплатные расовые ссылки появятся в G7.
- **Q3. «Драконья пасть» — это +2 к Силе удара пасти, а не +2 к урону.** Пасть имеет фиксированную `action_characteristics = [strength {3|1}]`; +2 пункта шкалы даёт `{5|1}`. Урон и пробитие пересчитываются из неё: было 5/2, стало 8/3. Реализуем новым значением `field: 'strength'` у операции `action_strength` с необязательным `characteristic_code`.
- **Q4. Заживление пасти — текстом.** «Увечья пасти проходят в 5 раз быстрее» остаётся в описании и `contentNote` как известная недоделка. В движке срок увечья — `healTotal`/`healUnit` записи `maim`, а травмы пасти по старым правилам текстовые; `duration` в `StateModifyTarget` не вводим.
- **Q5. «Совершенная Внимательность X» — 1 ОС за +1.** `zones.os = parameter x, per_unit 1`; `x` от 1 до 6; `characteristic_modify` на `attention` с `amount = parameter x`.
- **Q6. «Скрывающиеся когти» — текст.** Штраф когтей пока не реализован, поэтому карточка 1 ОС не даёт операций: в описании и `contentNote` — что помеха и её снятие появятся парой в G9. **2026-12-06:** план G9 заведён — [`groghaar-plan-11-claws-penalty.md`](groghaar-plan-11-claws-penalty.md).
- **Q7. Огонь — источник `innate`.** `resistance { fire, 5, source_code: 'innate', permanent: true }`. Отдельный источник `body` не вводим: в ревизии его нет, а G0 уже использует `innate` для расового сопротивления. Концепт поправлен.
- **Q8. Чешуя — предмет без модификатора.** `scales` несёт собственный слой `defense_slots` (`{1|0}`, надёжность 10, источник `scales-source`), а не отдельный `item_modifier`. Так «Гибкая чешуя» — обычный грант предмета, а слой виден и складывается с доспехом.
- **Q9. `scales-source` — правило источника.** Код `scales` занят предметом, поэтому источник — `scales-source` («Чешуя»), как `skin-source` у Терона. `source_code` в живых правилах должен указывать на правило.
- **Q10. Порядок операций `action_strength`.** Для `field: 'strength'` операция ищет в профилях `action_characteristics` с нужной характеристикой и делает `CharacteristicNumber.modifyWith(delta)`. Прочие поля (`damage`, `penetration`) работают как раньше.

## 4. Карточки

| Код | Имя | Цена | Механика |
| --- | --- | --- | --- |
| `natural-maw` | Пасть | 1 ОС | `item` × `maw` |
| `natural-horns` | Рога | 1 ОС | `item` × `horns` |
| `natural-claws` | Когти | 1 ОС | `item` × `claws` (2) |
| `natural-tail` | Тяжёлый хвост | 1 ОС | `item` × `tail` |
| `natural-wings` | Крылья | 1 ОС | `item` × `wing` (2) |
| `fire-resistance` | Сопротивление огню 5 | 1 ОС | `resistance { fire, 5, innate }` |
| `dragon-visage` | Драконий лик | 1 ОС | текст: +1 привлекательности для драконидов, механизации нет |
| `hidden-claws` | Скрывающиеся когти | 1 ОС | текст + заметка; механика в G9 |
| `dragon-maw` | Драконья пасть | 1 ОС | `item_modification(maw, dragon-maw-strength)`; заживление текстом |
| `sharp-claws` | Острые когти | 1 ОС | `item_modification(claws, sharp-claws-penetration)` |
| `piercing-horns` | Пронзающие рога | 1 ОС | `item_modification(horns, piercing-horns-penetration)` |
| `flexible-scales` | Гибкая чешуя | 1 ОС | `item` × `scales` |
| `perfect-attention` | Совершенная Внимательность X | 1 ОС за +1 | `characteristic_modify(attention, +x)`, `x = 1..6` |

Форма одной карточки-выдачи:

```ts
traitRule(
  'natural-claws',
  'Когти',
  'Когти вместо ногтей — по одному оружию на руку. Рука с когтями даёт помеху оружию, удерживаемому в ней.',
  {
    type: 'trait',
    zones: { os: { kind: 'array', levels_cost: [1] } },
    grants: [{ type: 'item', item_code: 'claws', quantity: 2 }],
  },
  false,
  true,
);
```

Форма `perfect-attention`:

```ts
{
  type: 'trait',
  zones: { os: { kind: 'parameter', parameter_code: 'x', per_unit: 1 } },
  parameters: [{ code: 'x', label: 'X', kind: 'scalar', resolution: 'purchase', default: 1, min: 1, max: 6 }],
  grants: [
    {
      type: 'characteristic_modify',
      characteristic_code: 'attention',
      amount: { type: 'parameter', parameter_code: 'x', per_unit: 1 },
      source_code: 'innate',
      permanent: true,
    },
  ],
}
```

## 5. Предмет `scales` и источник `scales-source`

```ts
{
  id: 532,
  code: 'scales',
  type: 'item',
  name: 'Чешуя',
  spec: {
    category: 'equipment',
    cost_gm: null,
    weight: null,
    innate: true,
    inventory_visible: false,
    special_rule_codes: [],
    armor: {
      defense_slots: [{ defense: { base: 1, size: 0 }, durability: 10, source_code: 'scales-source' }],
      resistance_slots: [],
      characteristic_limits: [],
    },
  },
  keywordIds: [86, 221],
}
```

`scales-source` — правило `type: 'source'`, имя «Чешуя», пустая спека; в моках id 41, в ревизии — по коду через `IKeywords`/репозиторий.

## 6. Модификаторы

Все — `type_code: 'racial'`, `price` пустая, `applies` по признаку предмета:

| Код | applies | operations |
| --- | --- | --- |
| `dragon-maw-strength` | `keyword_all: ['maw']` | `{ type: 'action_strength', field: 'strength', characteristic_code: 'strength', delta: 2, profiles: ['strike'] }` |
| `sharp-claws-penetration` | `keyword_all: ['claws']` | `{ type: 'action_strength', field: 'penetration', delta: 1, profiles: ['strike'], source_code: 'material' }` |
| `piercing-horns-penetration` | `keyword_all: ['horns']` | `{ type: 'action_strength', field: 'penetration', delta: 1, profiles: ['strike'], source_code: 'material' }` |

Грант в карточке: `{ type: 'item_modification', item_code: 'maw', modifier_code: 'dragon-maw-strength' }` и т.д.

## 7. Расширение `action_strength`

### 7.1 Форма

```ts
{
  type: 'action_strength';
  field: 'damage' | 'penetration' | 'strength';
  /** Нужен только для field: 'strength'; по умолчанию strength. */
  characteristic_code?: string;
  delta: number;
  profiles?: ('strike' | 'throw' | 'shoot')[];
  damage_type_codes?: string[];
}
```

### 7.2 Поведение

- `field: 'damage'` / `'penetration'` — прежнее: `delta` уходит в `modifier` формулы `actionCharacteristic`.
- `field: 'strength'` — для каждого подходящего профиля ищется запись `action_characteristics` с `characteristic === characteristic_code`; её `value` пересчитывается через `CharacteristicNumber.modifyWith(delta)` (шкала 3–5). Если записи нет или формула не размерная — операция ничего не делает.
- Расчёт урона/пробития/дистанции сам подхватывает новую Силу удара: отдельные формулы не правятся.

### 7.3 Файлы

| Слой | Файл | Изменение |
| --- | --- | --- |
| TS | `Rule/Dto/Item/ItemModifierOp.ts` | поле `strength` и `characteristic_code` |
| TS | `Rule/Service/ItemModifierService.ts` | ветка `applyActionStrength`: `strength` через `CharacteristicNumber.modifyWith` |
| TS | `Rule/Component/Editors/ItemModifierOpsEditor.vue` | третий вариант поля «Сила удара» + выбор характеристики |
| TS | `Rule/Service/RuleViewLabelService.ts` | подпись «Сила действия (сила удара)» |
| PHP | `Rule/Dto/Spec/Item/Op/ActionStrengthOp.php` | поле `strength`, `characteristicCode` |
| PHP | `Rule/Spec/ItemModifiers.php` | разбор поля и характеристики |
| PHP | `Rule/Spec/ItemModifierOperationItems.php` | запись в `action_characteristics` профиля |
| PHP | `Rule/Spec/ItemModifierOperationActions.php` | `strength` не идёт в боевые строки урона |

## 8. Текст и очередь

- `dragon-visage`: +1 привлекательности для драконидов, вплоть до 2; социального механизма нет — только описание.
- `hidden-claws`: когти втягиваются, помеха оружию в руке с когтями не действует. **Механики нет:** штраф и его снятие делаются парой в G9; `contentNote` фиксирует это.
- `dragon-maw`: заживление увечий пасти ×5 быстрее — текст + `contentNote`; `duration` не вводим.

## 9. Изменения по слоям

### 9.1 МОК

- `mockRuleImport.ts`: 13 карточек; `traitRule` получает необязательный `id`, новым карточкам выданы id 1200–1212 (145–199 заняты личностями и развитием, 200–1199 — развитием).
- `mockModsImport.ts`: три расовых модификатора (индексы 60–62, id 860–862).
- `mockItemImport.ts`: `scales` (id 532).
- `mockRules.ts`: `scales-source` (id 41).
- `mockKeywords.ts`: новых признаков нет; `maw`/`horns`/`claws` уже есть.

### 9.2 PHP и миграция

- `Rule/Dto/Spec/Item/Op/ActionStrengthOp.php`, `ItemModifiers`, `ItemModifierOperationItems`, `ItemModifierOperationActions` — расширение `action_strength`.
- `tools/rule-migrate-NN.php` (номер — по голове пространства, следующий за G1a):
  - предмет `scales`, источник `scales-source`, три модификатора, 13 карточек;
  - dry-run обязателен, публикация — по подтверждению.

### 9.3 VUE

- Правки §7.3; новых компонентов не нужно.
- Карточка `hidden-claws` и `dragon-visage` — обычное описание без действий.

## 10. Тесты

- Моки: 13 карточек валидны, `RuleValidationService` не находит битых ссылок; `scales-source` и `scales` резолвятся; модификаторы цепляются к `maw`/`claws`/`horns`.
- `dragon-maw`: пасть с модификатором имеет `action_characteristics` `{5|1}`; урон 8, пробитие 3; без модификатора — 5/2.
- `sharp-claws`/`piercing-horns`: пробитие +1 с источником `material`.
- `flexible-scales`: врождённый `scales` даёт слой защиты 1 с надёжностью 10 и источником `scales-source`; с доспехом складывается.
- `perfect-attention`: x=3 даёт +3 к вниманию, цена 3 ОС; x вне 1..6 отклоняется.
- PHP: миграция dry-run без ошибок; `composer stan`, `composer test:unit`.
- Vue: `npx vitest run` затронутых файлов, `vue-tsc`, lint.
- Документация: `composer maps`, `composer docs-check`.

## 11. Гейт шага

- карточки видны в редакторе, модификаторы применяются к предметам;
- PHP dry-run миграции чистый;
- затронутые vitest, `vue-tsc`, lint зелёные;
- `composer stan` + `composer test:unit` зелёные;
- `composer maps`/`docs-check` зелёные;
- полный прогон — только после ручной проверки и по явной просьбе.

## 12. Открытые вопросы

Нет. Цены — оценка до балансировщика (как в G0).

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-12-02 | План написан. Согласовано: «Драконья пасть» даёт +2 к Силе удара (поле `strength`), заживление — текстом; «Совершенная Внимательность» — 1 ОС за +1; «Скрывающиеся когти» — текст, штраф и снятие отложены в G9. |
| 2026-12-02 | Реализовано в моках: 13 карточек (id 1200–1212), `scales` (532), `scales-source` (41), три расовых модификатора (860–862); `racial` добавлен в типы модификаторов моков. `action_strength` получил поле `strength` в TS/PHP, редакторе и подписи. Миграция `rule-migrate-103.php` (`--from=102`) — dry-run чистый; публикация не выполнялась. Vitest Rule+Character: 135 файлов / 1200 тестов; PHP 1645 тестов. |
| 2026-12-02 | Ревизия 103 опубликована. В слайсе проверено: 16 новых правил и `scales-source` на местах (каталог `abilities-innate-individual` 3200–3212, `items-equipment-armor` 902, `basic-sources` 54000, `items-other` 37300–37302), у `scales` слой 1/10 с источником `scales-source`, `inventory_visible: false`. G1b закрыт. |
