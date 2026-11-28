# T4 — Кора и доспех

**Статус:** ~В РАБОТЕ~, 2026-11-28 — решения Q75–Q112 закрыты; T4a закрыт ревизией 90, T4b — ревизией 91, T4c1 — ревизией 92, T4c2 — ревизией 93 (уточнение — 94); T4d — ревизии 95 и 96, ручная проверка пройдена; T4e — шаблон тела, ревизия 97 опубликована, ждёт ручной проверки (§9).
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — шаг идёт в PHP+real, как T0–T3.
**Опираться на:** ~PHP~ (`ItemGrant`, `ItemSpec`/`ArmorBlock`/`DefenseSlot`/`ResistanceSlot`, `ItemModifierSpec`, `ItemModifierOperations`, `ItemModifierOperationItems`, `CharacterItemInstances`, `CharacterSaveAssembly`, `CharacterSheetItems`, `CharacterCombatItemLayers`, `CharacterEquippedLive`, `FormulaContext`/`FormulaEvaluations`, `GameItemManaRefill`, `GameSpellCastFacts`/`GameSpellMana`), ~МОК~ (`ArmorBlock`, `DefenseSlot`, `ResistanceSlot`, `CharacteristicLimit`, `humanoid-body` как образец авто-гранта предметов), ~НЕ ОСНОВА~ (текущая реализация фронта как эталон поведения).

Канон: [`teron-concept.md`](teron-concept.md) §6, [`teron-concept-04-bark-and-armor.md`](teron-concept-04-bark-and-armor.md), [`teron-roadmap.md`](teron-roadmap.md) T4. Предыдущие шаги: [`teron-plan-04-woody-flesh.md`](teron-plan-04-woody-flesh.md) — T3 закрыт.

## 1. Цель и границы

Дать Терону кожу и доспех из концепта §6:

1. **Кожа** — общий врождённый предмет `skin`, который автоматически есть у всех разумных видов; сам по себе пустой (0 защиты, 0 сопротивлений, 0 ёмкости). Это якорь для модификаторов кожи. Строка `skin` в инвентаре не показывается (`inventory_visible: false`), но остаётся в `choices` и в строках маны.
2. **Одеревенелая кожа** — покупаемая черта Терона за 2 ОС: слой защиты `{2|0}` от `perfection`, надёжность 10, сопротивления электричеству 5 и магии 1 от источника `skin-source`.
3. **Деревянный доспех** — покупаемая черта Терона за 1 ОС: врождённый предмет-доспех с защитой 10, сопротивлением электричеству 10, надёжностью 2 и лимитом «Ловкость ≤ Стойкость». Независим от кожи: слои кожи и доспеха складываются.
4. **Волшебная кожа** — улучшение за 2 ОС: снимает сопротивление магии кожи и даёт ёмкость маны 16 м.е.; защита от маны `{floor(мана/4)|0}` от того же `perfection`, поэтому при 16 м.е. итого 4 (при 8 — 2, при 12 — 3).
5. **Большое покрытие** — улучшение за 1 ОС: надёжность доспеха 2→4, лимит Ловкости ужесточается до `Стойкость − 2`.
6. **Магический доспех** — отдельный шаг T4d: поддерживаемое заклинание за 2 ОД, добавляющее к защите доспеха `[Сила поддержания]`.
7. **Заёмная мощь кожи** — отдельный подшаг T4c2: кожа хранит ману, но не является источником каста; при касте её выбирают улучшением `spell_upgrade.resource_spend` и тратят ману, чтобы увеличить используемую мощь и ухудшить контроль (Q94).
8. **Шаблон тела** — отдельный шаг T4e: кожа, руки и ноги выдаются шаблоном тела, а виды и расы переопределяют только отклонения (Q98).

**Новые примитивы:** грант `item_modification`; операция `defense_slot`; расширение существующих `resistance` и `armor_reliability` (Q93); поле и операция `mana_capacity`; поле `inventory_visible`; узлы формулы `item_mana` и `from_scalar`; `spell_upgrade.resource_spend` и `spell_upgrade.any_spell` (T4c2); правило `body_plan`, поля `body_plan_code`/`body_item_overrides` у вида и расы (T4e). Всё остальное — контент и переиспользование существующего.

**В шаг не входит:** Наросты (`body_part_modify` — итерация 2), Восстанавливаемость, еда/питьё/сон/долгий отдых (T5), перевод `DefenseSlot.defense` на формулу, изменение шкалы характеристик, публикация ревизии без dry-run и подтверждения, полный гейт без явной просьбы.

## 2. Решения

- **Q75. Базовая кожа — предмет `skin`, авто-выдача через автоматическую способность.** `skin`: `category: equipment`, `innate: true`, `cost_gm: null`, `weight: null`, `inventory_visible: false`, пустой блок `armor` (`defense_slots: []`, `resistance_slots: []`, `characteristic_limits: []`), без `storage` и `occupy_hands`. Признаки: `armor-item`, `item-section-natural`. Авто-способность `natural-skin` (`type: trait`, зона с ценой 0, `automatic: true`) даёт параметрless `ItemGrant(skin, quantity: 1)` и вешается на **все корневые виды**: `human`, `elves`, `dwarves`, `orcs`, `ptitselyud`. Все потомки (Аэдо, Фэадор, Терон, лесные эльфы и т.д.) наследуют её. Образец — `humanoid-body` с `ruka`/`noga`.
- **Q76. Паритет PHP/TS по параметрless-грантам — часть T4a.** Обе стороны сейчас пропускают `ItemGrant` без `parameters`/`payload`: PHP — `CharacterItemInstances::bindings`, TS — `GrantedItemService::bindings`. TS `RacialInnateGearService` материализует только автоматические расовые гранты, поэтому купленный `wood-armor-item` без правки `GrantedItemService` не появится. Привязки должны стать списком строк `{donorCode, itemCode, quantity, parameters, payload}`, а `preview` — сопоставлять пару «донор + предмет»: текущий ключ только по донору затирает второй грант (`humanoid-body`: `ruka`+`noga`) и удаляет первую строку. Исправить обе стороны и покрыть тестами.
- **Q77. Одеревенелая кожа — покупаемая карточка Терона, 2 ОС.** `bark-skin`: `zones.os = { kind: 'array', levels_cost: [2] }`, `automatic: false`, ссылка у `teron`. Даёт грант `item_modification(skin, bark-skin-perfection)`; модификатор `bark-skin-perfection` содержит `defense_slot` (`perfection`, `{2|0}`, durability 10) и два `resistance` (электричество 5, магия 1; `skin-source`, durability 10).
- **Q78. Деревянный доспех — покупаемая карточка Терона, 1 ОС.** Код **способности** — `wood-armor`, код **предмета** — `wood-armor-item` (коды правил глобально уникальны, совпадать не могут). Карточка даёт параметрless `ItemGrant(wood-armor-item)`. Спека предмета: `innate: true`, `armor-item` + `item-section-natural`, `defense_slots` — защита 10, durability 2, source `armor`; `resistance_slots` — электричество 10, durability 2, source `armor`; `characteristic_limits` — `dexterity` ≤ `endurance`. Снятие и потеря не моделируются; предмет врождённый и всегда учитывается.
- **Q79. Грант `item_modification`.** Новый тип в общем массиве `grants`: `{ type: 'item_modification', item_code, modifier_code }`, `level`/`permanent` как у остальных. Ссылается на обычное правило `item_modifier`; его `price` при гранте игнорируется, в шопе модификатор не появляется. Один грант — один модификатор, повторные гранты складываются. Примитив пригодится и для будущих врождённых рогов/клыков: `item_modifier` уже умеет `action_strength`, `min_strength`, `block`, `keyword`.
- **Q80. Операции слотов и сопротивлений.** Новая операция `defense_slot`: `{ source_code, value: DimensionalFormula, durability?, protects_internal? }`; `source_code` берётся из общего поля операции `ItemModifierOperation::getSourceCode()`, а не дублируется в ветке. Существующая `resistance` расширяется: `damage_type_code`, `mode: add|add_size|max|remove` (для Терона нужен `remove`), `value`, необязательные `size`, `durability`; адресация `remove` — по типу урона плюс `source_code` операции. `armor_reliability` (`set`/`add`) применяется к надёжности слотов брони. Семантика legacy-операций — Q93. Слоты не схлопываются при сборке предмета: `GameStrikeLayers` и обзор уже выбирают сильнейший слой одного `source`; преждевременное схлопывание потеряло бы ступени надёжности существующих доспехов.
- **Q81. Вычисляемое значение слоя — формула в операции, слот остаётся числовым.** `DefenseSlot.defense` не меняется: это персистентная `DimensionalNumber` во всех существующих доспехах, миграция не нужна. Формула живёт только в `defense_slot.value` и вычисляется при сборке эффективного предмета.
- **Q82. Новые узлы формулы.** Скалярный `item_mana` читает текущую ману **этого** предмета из `FormulaContext` (добавляется необязательное поле `itemMana`, лист в контекст не протекает); размерный `from_scalar` превращает скаляр в `{value|0}` (обратный `to_scalar`). Формула Волшебной кожи: `from_scalar(floor_div(item_mana, 4))`; константная формула Одеревенелой кожи — `literal {base: 2, size: 0}`.
- **Q83. При 16 маны защита 4, а не 6.** Слои `{2|0}` и `{floor(мана/4)|0}` имеют один source `perfection`; в бою и обзоре побеждает наибольшее, поэтому потолок — 4 при полной ёмкости. Концепт §6 и `teron-concept-04` поправлены.
- **Q84. Ёмкость маны — плоское целое `mana_capacity` у предмета.** `ItemSpec` получает необязательное поле (по умолчанию 0); `CharacterSheetItems` выпускает строку `sheet.items` для эффективного предмета с ёмкостью > 0, даже без `storage`-блока кристалла. Строка: `ruleCode`, `inventoryId`, `maxPower` = текущая `magic-power` (`{base,size}`, нет характеристики — `{0|0}`), `volume` = ёмкость, `occupied` = 0, `mana`, `manaMax` = ёмкость. `mana`/`manaMax` остаются целыми; `mana` при первой покупке — полная (текущее `manaOf`). Ёмкость задаётся операцией `mana_capacity` (`set: 16`) на модификаторе Волшебной кожи, а не полем базовой кожи.
- **Q85. Волшебная кожа требует Одеревенелую кожу.** `bark-skin` уже даёт сопротивление магии, которое снимается; без него карточка бессмысленна. Требование — обычное `requirements` карточки, не частная ветка. Родовой авто-`magic-resistance` Фэадора не снимается: снимается только слой `skin-source`.
- **Q86. Эффективный предмет собирает один резолвер.** Новый `CharacterEffectiveItems` (PHP) и его TS-двойник: базовый spec → модификаторы строки инвентаря → гранты `item_modification` выбранных (уровень ≥ 1) и автоматических расовых способностей. Его используют боевые слои, `sheet.items`, отображение и редактор. Числовые потребители без маны (цена в шопе) передают ману 0. Резолвер не схлопывает слоты (Q80) и сохраняет `storage`/`mana_capacity`/`inventory_visible` при пересборке `ItemSpec`.
- **Q87. Материализация врождённых предметов на сервере.** `preview` сейчас вызывается только в миграции, поэтому серверный лист не получает `skin`, если его нет в `choices`. Материализацию вызывать: в `CharacterItemInstances::normalize` (save/сборка NPC), в `Character::fromDocument`/`fromRecord` (чтение), в `CharacterSheetLive::compute` (прямой расчёт листа) и в `CharacterCombatLayers::project` (бой). `CharacterViewAssembler` должен отдавать `choices` из нормализованного `Character::getChoices()`, а не из сырой строки, иначе лист и choices разъедутся. Это идемпотентно и не требует разовой правки JSON существующих персонажей; на следующем сохранении строки закрепятся в `choices`.
- **Q88. Источник «Кожа» — отдельное правило `source` с кодом `skin-source`.** `source_code` — код живого правила, а не произвольная строка: обзор и подписи ищут его через `ruleByCode`. Код `skin` занят предметом (коды правил уникальны), поэтому источник — `skin-source` («Кожа»).
- **Q89. Коды характеристик и урона.** «Ловкость» — `dexterity`, «Стойкость» — `endurance`; в каноне игры нет «Телосложения», поэтому лимит записывается как `dexterity` ≤ `endurance`. Тип урона магии — `magic-damage`, электричество — `electricity`. Источник доспеха — существующий `armor`.
- **Q90. Новый контент публикуется с каталожными размещениями.** Миграции добавляют не только правила, но и `RuleSpaceCatalogPlacement` для предметов, способностей, источника, модификаторов и типа модификатора; иначе контент есть в ревизии, но не в каталоге и редакторе.
- **Q91. Тип модификатора.** Для расовых модификаторов добавляется `item_modifier_type` с кодом `racial` («Расовое»); цена модификатора пустая и при гранте игнорируется.
- **Q92. Коды и умолчания.** `skin`, `natural-skin`, `bark-skin`, `bark-skin-perfection`, `wood-armor`, `wood-armor-item`, `magic-skin`, `magic-skin-mana` (модификатор), `magic-skin-refill` (действие пополнения), `great-coverage`, `great-coverage-reliability`, `magic-armor` (черта), `magic-reinforcement` (записанное заклинание), `skin-source`. Волшебная кожа — 2 ОС, Большое покрытие — 1 ОС. Мана при покупке — полная. Пустая строка `skin` в инвентаре не показывается через `ItemSpec.inventory_visible: false` (по умолчанию `true`); сама строка остаётся в `choices` и `sheet.items`. Карточка `magic-skin` несёт `spell_upgrade.resource_spend` и даёт гранты `item_modification(skin, magic-skin-mana)`, `ability(magic-skin-refill)`; `great-coverage` требует `wood-armor` и даёт `item_modification(wood-armor-item, great-coverage-reliability)`. В дереве развития `magic-skin` привязан к `bark-skin`, `great-coverage` — к `wood-armor` (ревизия 94).
- **Q93. Legacy `resistance` и `armor_reliability` переносятся в PHP как есть, с расширениями для T4.** `resistance`: слот ищется по `damage_type_code` в `armor.resistance_slots` и `block_profile.resistances` (по `when`); нет слота — создаётся `{value:{0,0}, durability:null, source_code:null}`; `add` прибавляет к базе, `add_size` сдвигает размер, `max` поднимает до `{value,0}`. Для Терона добавляются необязательные `size`, `durability`, `source_code` (общее поле операции) и режим `remove` (адресация по типу урона + источнику); старые режимы не меняются. `armor_reliability`: `set`/`add` меняет `durability` **и defense-, и resistance-слотов** брони; живой контент — `breastplate-only` (set 1), `closed-helm` (add 1), `incomplete-kit` (set 2). `durability` по броне остаётся мёртвой и не трогается: надёжность брони — только `armor_reliability`.
- **Q94. Заёмная мощь через `spell_upgrade.resource_spend`.** Общее правило: при касте можно потратить ресурс доступного источника, чтобы увеличить используемую мощь и ухудшить контроль. Каждая трата стоит `usedPowerAtStart.toInteger()` единиц ресурса (`usedPowerAtStart` — новое поле подготовки, снимок выбранной мощи до заёмных трат; `toInteger()` = `base × 2^size`, в TS — `toNumber()`), даёт `+2` пункта используемой мощи и `−1` пункт контроля; число трат `x` произвольно, ограничено только запасом источника; итоговый расход = `usedPowerAtStart.toInteger() × x × turns`, где `turns = ceil(затраченные ОД / лимит ресурса хода)`. Меняется именно `usedPower`; `spellPower` (урон) не меняется. Обычная `manaSpend` и заёмные траты считаются от `usedPowerAtStart`; `usedPower` после займа используется только проверкой и эффектом, иначе заём удвоил бы обычную цену. Контроль ухудшается по доступному контролю (`availableControl`). `x` разрешён только при `turns ≥ 1` и при достаточном запасе источника. Пример: мощь `{5|0}`, контроль `{3|0}`, 1 ход, `x=1` → 5 маны, мощь `{4|1}`, контроль `{5|-1}`; 2 хода → 10 маны при том же сдвиге; 3 хода → 15. У кожи ёмкость 16, поэтому при мощи 5 пример проходит целиком до 3 ходов (15 маны); 4 хода (20 маны) — отказ источника, а не правила. Мощь и контроль — `CharacteristicNumber` (`base + 3×size`): `{5|0} → {4|1}` — это `+2` пункта, `{3|0} → {5|-1}` — `−1`; расход маны — `usedPowerAtStart.toInteger()` (`base × 2^size`, как в `GameSpellMana::cost`), для `{5|0}` это 5. Кожа не становится источником каста: `assertCastingSource` не меняется, источник мощности остаётся ядром/характеристикой. Форма: карточка `magic-skin` несёт `spell_upgrade.resource_spend` (`resource_kind: item_mana`, `power_per_spend: 2`, `control_per_spend: -1`) и `any_spell: true`, в строке улучшения — `sourceKey` кожи и `value = x`; списание — `spendItemMana`. Обычная трата остаётся `manaSpend`; заёмные — отдельный `borrowSpends` (`list<{sourceKey, cost, steps}>`). `spendOperations` объединяет обе группы, а при совпадении `sourceKey` складывает суммы в одну операцию.
- **Q95. Ёмкость 16 и делитель 4; строка `skin` скрыта параметром спеки.** Волшебная кожа даёт ёмкость 16 м.е. и слой `{floor(мана/4)|0}`: при 0 — база 2, при 8 — 2, при 12 — 3, при 16 — 4. Потолок защиты остаётся 4, но запас маны удваивается и пример Q94 проходит без исключений. Скрытие — новое необязательное поле `ItemSpec.inventory_visible` (по умолчанию `true`); `skin` объявляет `false`. Фильтруются только поверхности показа — `InventoryTab` (`ownedList`) и `SheetCard` (`displayVersion.inventory`); данные `choices`, гранты и строка `sheet.items` не меняются, поэтому модификаторы и мана работают, а мана Волшебной кожи видна в строках хранилищ. Уточнение Q104: изменённая кожа (модификатор или мана) показывается.
- **Q96. Универсальное улучшение каста `any_spell`.** `any_path` ослабляет только покрытие пути, но `SpellCastUpgradeService::matches` и `GameSpellCastUpgrades::assertApplicable` всё равно требуют родителя-заклинание или экземпляр с непустым доменом; карточка-черта с пустым доменом не попадёт в список. Кожа должна предлагаться на любом касте, поэтому `SpellUpgrade` получает `any_spell: true`: при нём обе проверки пропускают родителя и домен. Это общий примитив, а не частная ветка; `any_path` остаётся для улучшений конкретного пути. Форма карточки должна содержать обязательные поля парсера `any_path`, `action_point_delta`, `keyword_codes`, `state_permanence` (см. §3).
- **Q97. Чистая ёмкость — не магический источник.** Строка `sheet.items`, созданная только по `mana_capacity`, получает `isSource: false` и `maxPower {0|0}`: кожа хранит ману, но не даёт мощи и не участвует в касте. Обзор и краткая карточка показывают её отдельным блоком «Накопители маны»; боевая карточка — отдельным блоком с текущей маной. `SpellCastOptionsService::storageOf` такие строки не выбирает. Строки с блоком `storage` остаются `isSource: true`.
- **Q98. Шаблон тела вместо авто-черт (T4e).** Врождённые `skin`/`ruka`/`noga` перестают выдаваться авто-способностями видов и рас. Вводится правило-шаблон `body_plan` со списком `items: [{item_code, quantity}]`; базовый `humanoid` — `skin: 1`, `ruka: 2`, `noga: 2`. `SpeciesSpec` и `RaceSpec` получают необязательные `body_plan_code` и `body_item_overrides` того же вида. Если у корневого вида шаблон не указан — действует `humanoid`; `body_plan_code: null` отключает шаблон. Раса наследует шаблон вида; собственный `body_plan_code` заменяет его, `body_item_overrides` применяются после шаблона: `0` убирает предмет, число заменяет количество, новый код добавляет часть тела. Другие предметы автоматически не выдаются. Гранты шаблона идут отдельным источником `body-plan:<code>` и дедуплицируются по коду предмета с существующими грантами; предметы остаются `innate` и `inventory_visible: false`. `natural-skin` и `humanoid-body` удаляются из ссылок видов и рас; служебные карточки авто-черт не показываются в каталоге и спеке расы. Миграция 95 переводит существующие виды и расы на шаблон, удаляет авто-ссылки и пересобирает привязки без дублей. PHP/TS: разбор `body_plan`, наследование species→race, материализация в `CharacterItemInstances`/TS `RacialInnateGearService`, эффективные предметы и боевые слои; в редакторе — выбор шаблона и таблица отклонений вместо ручного перечисления.

- **Q99. Магический доспех — черта, записывающая заклинание в доспех (T4d).** Черта `magic-armor` («Магический доспех»): `type: trait`, `zones.os = { kind: 'array', levels_cost: [1] }`, `requirements` — `wood-armor`, `parent_ability_code: wood-armor` для дерева. Она не кастует сама, а открывает путь `simple-magic` грантом `magic_path(simple-magic)` и записывает заклинание `magic-reinforcement` («Магическое укрепление») в предмет `wood-armor-item` новым грантом `item_recorded_spell`. Заклинание живёт только как запись: `type: spell`, `duration: sustained`, `targeting: self`, эффект `defense` от `sustain_power`, `action_components` — 2 ОД, `duration.action_cost` — 0 (поддержание бесплатное, как у существующих sustained), `zones` пустые, `domain_ref: null`, `multiple: false`. Экземпляр пути для каста не нужен: путь записей обходит `assertInstance`; `study` не делает карточку покупаемой.
- **Q100. Грант `item_recorded_spell`.** Новый тип в общем массиве `grants`: `{ type: 'item_recorded_spell', item_code, spell_code }`; `level`/`permanent` как у остальных. Резолвер добавляет запись `{ ruleCode: spell_code, grantedBy: { ruleCode: donorCode } }` в `payload.recorded_spells` **всех** строк предмета `item_code`, независимо от донора предмета (доспех уже выдан `wood-armor`). Дубли по `ruleCode` не появляются; при снятии гранта запись с этим `grantedBy` удаляется на сохранении/`preview(prune)`. Ручные записи без `grantedBy` не трогаются. Объём не проверяется: доспех не хранилище. Паритет PHP/TS.
- **Q101. Запись без хранилища.** Предмет с `payload.recorded_spells` хранит заклинание, даже без `storage`. Мана не тратится — строки `sheet.items` у доспеха нет, `GameSpellMana::quote` возвращает null. Уточнение Q103: предмет — **носитель записи**, а не источник мощи; мощь и мана берутся из настоящего источника (ядра/хранилища), а ссылка на носитель идёт отдельным `recordSourceKey`.
- **Q102. Эффект `defense` и временный слой защиты.** Новый эффект заклинания `{ type: 'defense', source_code, value: { from: sustain_power } }` допустим только у `sustained`. `GameSpellEffect::runtimeDefenses` отдаёт строки `{ value: {base,size}, sourceCode }`; они кладутся в `sheet.runtimeDefense` и читаются `CharacterCombatLayers` как отдельный слой `defense`. Без адресата источник слоя — собственный, поэтому он **складывается** с защитой доспеха. Проекции персонажа/NPC и снимки удара добавляют строки из активных заклинаний кастера; обзор показывает строку «Магическое укрепление +N», чат при активации и продлении — ту же прибавку. Снятие/потеря поддержания убирает слой без пересборки листа. Уточнение Q106: у эффекта может быть адресат-предмет, и тогда это не отдельный слой, а прибавка к его слотам защиты.
- **Q103. Источник магии и носитель записи разделены.** `usedPower.source`/`sourceKey` — только источник мощи (ядро, кристалл, характеристика пути). Предмет с `payload.recorded_spells` без `storage` — **носитель записи**, а не источник: в списке источников он не показывается, его мощь не считается. Каст записи идёт через настоящий источник, а носитель передаётся отдельным необязательным `recordSourceKey` (`inventory:<id>`). `GameSpellSourcePower` для предмета больше не подставляет характеристику пути: у доспеха мощи нет, поэтому источником он быть не может. `GameSpellCastFacts::assertCastingSource` для пути записей ищет заклинание в носителе (`recordSourceKey`, иначе в самом источнике — совместимость с кристаллом), а ману по-прежнему списывает только с источника. Фронт: `SpellCastOptionsService.listSources` оставляет ядро и хранилища, `listRecordedSpells` отдаёт `recordSourceKey`; выбор записи сам переключает путь на `simple-magic`; в запрос каста уходит `recordSourceKey`. Кристалл без `recordSourceKey` работает по-старому.
- **Q104. Скрытая часть тела видна, если она изменена.** `ItemSpec.inventory_visible: false` скрывает только нетронутую часть тела. Если у строки есть ручные модификаторы, гранты `item_modification` (например, `bark-skin`/`magic-skin` у кожи) или строка `sheet.items` с маной, строка показывается в инвентаре и карточке. Это сохраняет Q95 для пустой кожи и Q98 для шаблона тела: базовые `skin`/`ruka`/`noga` остаются скрытыми, пока их не изменили.
- **Q105. Запись заклинания видна у любого носителя.** Блок `payload.recorded_spells` показывается не только у предмета с `storage`, но и у простого артефакта: в строке инвентаря появляется «Записано: <заклинание>» с улучшениями. У кристалла остаётся полный редактор записей; у доспеха запись выдана чертой и показывается только для чтения.
- **Q106. Адресат эффекта `defense` — слоты предмета.** У эффекта появляется необязательное поле `target_item_code`. С адресатом эффект не создаёт отдельный слой: значение прибавляется к каждому слоту защиты надетого предмета с этим кодом, а источник и надёжность слота сохраняются. Деревянный доспех 10 при надёжности 4 под «Магическим укреплением» становится 14 при той же надёжности 4; отдельной плитки с абсолютной надёжностью больше нет. `GameSpellEffect::runtimeDefenses` добавляет в строку `targetItemCode`; `CharacterCombatItemLayers` раскладывает прибавку по слоям, `CharacterCombatLayers` оставляет отдельными только строки без адресата; фронтовый обзор так же увеличивает слот и показывает в подсказке доспеха «в том числе +N от заклинания», а в чате остаётся прежняя строка прибавки. Если надетого предмета с таким кодом нет, эффект ничего не усиливает. Спека `magic-reinforcement` обновлена ревизией 96: `target_item_code: 'wood-armor-item'`.

## 3. Форма

```json
// Грант в карточке
{ "type": "item_modification", "item_code": "skin", "modifier_code": "bark-skin-perfection" }

// Операция модификатора: слой защиты от совершенства
{
  "type": "defense_slot",
  "source_code": "perfection",
  "durability": 10,
  "value": { "type": "literal", "value": { "base": 2, "size": 0 } }
}

// Волшебная кожа: слой от маны и снятие сопротивления магии
{
  "type": "defense_slot",
  "source_code": "perfection",
  "durability": 10,
  "value": { "type": "from_scalar", "value": {
      "type": "floor_div",
      "dividend": { "type": "item_mana" },
      "divisor": 4
  } }
}
{
  "type": "resistance",
  "damage_type_code": "magic-damage",
  "source_code": "skin-source",
  "mode": "remove"
}

// Эффект заклинания: прибавка к слотам защиты предмета
{
  "type": "defense",
  "source_code": "magic-reinforcement",
  "target_item_code": "wood-armor-item",
  "value": { "from": "sustain_power" }
}
```

Заёмная мощь (T4c2) — отдельная карточка-улучшение:

```json
{
  "spell_upgrade": {
    "resource_spend": {
      "resource_kind": "item_mana",
      "power_per_spend": 2,
      "control_per_spend": -1
    },
    "any_spell": true,
    "any_path": false,
    "action_point_delta": 0,
    "keyword_codes": [],
    "state_permanence": false
  }
}
```

Строка улучшения в теле каста: `{ "code": "magic-skin", "sourceKey": "inventory:12", "value": 1 }`, где `value` — число трат `x`; `sourceKey` — строка кожи. Расход = `usedPowerAtStart.toInteger() × x × turns`, где `turns = ceil(затраченные ОД / лимит ресурса хода)`; сдвиг: мощь `+2x` пунктов, контроль `−x` пунктов. Кожа не источник каста: источник мощности остаётся ядром/характеристикой, `assertCastingSource` не меняется.

Важно по форме:

- узлы формулы используют ключ `type`, а не `node`;
- `dimensional` в PHP ожидает вложенный `dimensional: {base,size}`, а TS — плоский `base/size`; поэтому константы пишем через `literal {value: {base,size}}`, который одинаково читают обе стороны;
- `add` для размерных формул парсится с ключом `expressions`, но `FormulaEvaluations::walkDimensional` его не вычисляет; в T4 не используем;
- `floor_div` принимает `dividend` и `divisor` как скалярные формулы; голое целое допустимо;
- `source_code` слота берётся из общего поля операции, `durability` и `mode` — из ветки `resistance`/`defense_slot`.
- `target_item_code` у эффекта `defense` необязателен: без него эффект даёт отдельный слой, с ним — прибавляет к слотам защиты надетого предмета.

Порядок сборки (обе стороны):

1. эффективный spec без формул: база + модификаторы строки + гранты `item_modification`;
2. `sheet.items`: `mana_capacity` → `manaMax`, `mana` из предыдущего листа, `maxPower {0|0}` и `isSource: false` у чистой ёмкости;
3. слои с формулами: `defense_slot`/`resistance` вычисляются с маной предмета; `remove` применяется после всех `add`/`set`;
4. бой и отображение читают уже числовые слоты и сами выбирают сильнейший слой одного `source`.

## 4. Аудит кодовой базы

| Место | Сейчас | Что делаем |
| --- | --- | --- |
| `CharacterItemInstances::bindings` | пропускает `ItemGrant` без `parameters`/`payload`; ключ — только донор, поэтому два гранта одного донора (`humanoid-body`: `ruka`+`noga`) перезаписывают друг друга; `quantity` игнорируется | ключ «донор + предмет», `quantity` из гранта, параметрless-грант даёт строку |
| `CharacterItemInstances::normalize` | параметрless-грант попадает в `CHARACTER_ITEM_POWER` | различать «гранта нет» и «грант без параметров» (`?array`), не давать problem |
| `preview` | вызывается только из `CharacterMigration`; на чтении/сохранении не материализует | Q87: `normalize`, `Character::fromDocument`, `CharacterCombatLayers::project` |
| TS `GrantedItemService::bindings` | та же проверка `!parameters && !payload`, ключ по донору | паритет с PHP |
| TS `RacialInnateGearService` | материализует только автоматические расовые гранты | оставляем; `wood-armor` идёт через `GrantedItemService` |
| `ResistanceOp` (PHP) | парсится, нигде не применяется | Q93: довести PHP до TS (`add`/`add_size`/`max`), добавить `remove`, необязательные `size`/`durability`; источник — поле операции |
| `ArmorReliabilityOp` (PHP) | парсится, нигде не применяется | Q93: `set`/`add` по defense- и resistance-слотам брони |
| `DurabilityOp` (броня) | и в PHP, и в TS мёртв для брони (работает только weapon/shield) | не трогаем; надёжность брони — только `armor_reliability` |
| `characteristic_limit` | `ItemModifierOperationItems::limitFormula` меняет только `DimensionalNode`/`FixedNode`; лимит `characteristic` не меняется | добавить `CharacteristicNode` → `modifier += delta`; то же в TS `applyCharacteristicLimit` |
| `ItemModifierOperations::apply` | ранний выход, если нет числовых вкладов/эффектов | учитывать слоты/надёжность; передавать `FormulaContext` (мана) |
| `ItemModifierOperationItems::write` | не передаёт `storage` в новый `ItemSpec`; новых полей нет | сохранять `storage`, `mana_capacity`, `inventory_visible` |
| `ItemModifierOperationWhen::targets` | для новых веток вернёт `armor.defense_slot` и т.п.; `resistance`/`armor_reliability` сейчас дают числовые цели, которые никто не читает | `defense_slot`, `resistance`, `armor_reliability`, `mana_capacity` возвращают `[]`; их обрабатывает только слотовый проход |
| `CharacterEquippedLive::equipped` | только `isEquipped()` | для врождённых — `equippedOrInnate`; `CharacterLiveDeltas`/`capped` тоже |
| `CharacterCombatItemLayers::equippedItem` | требует `equipped === true` | врождённый предмет учитывается всегда |
| `CharacterSheetItems` | строки только по `ItemStorage`; `maxPower`/`volume`/`occupied` обязательны | строки по `mana_capacity`: `isSource: false`, `maxPower {0|0}` |
| `GameItemManaRefill` | `isInnateStorage` смотрит базовый `getStorage()` | выбирать строки `sheet.items`, у которых базовый предмет `innate`; ёмкость может прийти из модификатора |
| `GameSpellCastFacts::assertCastingSource` | источник с `sheet.items` на не-записном пути запрещён | кожа не становится источником каста; заёмная мощь — отдельный вход T4c2 |
| `GameSpellCastPrepared::manaSpend` | одна строка траты маны | T4c2: обычная — `manaSpend`, заёмные — `borrowSpends`; `spendOperations` объединяет, при совпадении `sourceKey` суммы складываются |
| `GameSpellCastUpgrades::valueOf` / TS `SpellCastUpgradeService` | `value` разрешён только для пробития/дальности; TS-фильтр «нет эффекта» отбрасывает улучшение без `action_point_delta`/`check_advantage`/пробития/дальности/`state_permanence`/`chain` | T4c2: `resource_spend` разрешает `value = x` и входит в условие «есть эффект», иначе карточка не появится в списке; runtime — отдельное поле разрешения |
| `GameSpellCastUpgradeBody::row` | допускает только `code` и `value` | T4c2: допустить `sourceKey` для `resource_spend` |
| `AbilityCombat::spellUpgrade` / `SpellUpgrade` | обязательные `any_path`, `action_point_delta`, `keyword_codes`, `state_permanence`; нет `resource_spend`/`any_spell` | T4c2: новые необязательные поля; `any_spell` обходит проверку родителя/домена в PHP и TS |
| `SpellCastOptionsService.ts` | список источников — только `spec.storage`/`magic-core` | для T4c2 отдельный выбор источника заёмной мощи, не источника мощности |
| `ItemSpec`/`ItemSpecs` | нет `mana_capacity` и `inventory_visible`; `write` теряет `storage` | поля, парсер (`boolOr` для видимости, по умолчанию `true`), сохранение в `write`, TS `ItemSpecBase`; `inventory_visible` фильтрует показ в `InventoryTab`/`SheetCard` |
| Коды правил | `rule.code` глобально уникален | `wood-armor` — способность, `wood-armor-item` — предмет |
| `source_code` | код живого правила `source` | добавить `skin-source` («Кожа»); `magic-damage`, `electricity`, `armor`, `perfection` |
| Каталог | миграция 89 добавляла placement только для `woody-flesh` | добавлять placement для всех новых правил (Q90) |

## 5. Карта файлов

### PHP (`www/mifrial/`)

- `modules/Roleplay/Rule/Dto/Spec/Ability/ItemModificationGrant.php` — новый грант.
- `modules/Roleplay/Rule/Spec/AbilityGrants.php` — разбор `item_modification`.
- `modules/Roleplay/Rule/Spec/AbilityCombat.php`, `Rule/Dto/Spec/Ability/SpellUpgrade.php` — `resource_spend`, `any_spell`.
- `modules/Roleplay/Rule/Dto/Spec/Item/Op/DefenseSlotOp.php` — новая операция; `ResistanceOp.php`/`ArmorReliabilityOp.php` — расширение под Q93.
- `modules/Roleplay/Rule/Spec/ItemModifiers.php` — разбор `defense_slot`, новых полей `resistance`, `mana_capacity`.
- `modules/Roleplay/Rule/Spec/ItemModifierOperationWhen.php` — новые ветки не входят в числовые цели.
- `modules/Roleplay/Rule/Spec/ItemModifierOperationSlots.php` — слоты защиты/сопротивлений, `armor_reliability`, `mana_capacity`, двухфазный `remove` (новый проход).
- `modules/Roleplay/Rule/Spec/ItemModifierOperationItems.php` — запись слотов и `mana_capacity`, сохранение `storage`.
- `modules/Roleplay/Rule/Spec/ItemModifierOperations.php` — пропуск слотов, `FormulaContext`.
- `modules/Roleplay/Rule/Dto/Spec/Item/ItemSpec.php`, `Rule/Spec/ItemSpecs.php` — `mana_capacity`, `inventory_visible`.
- `modules/Roleplay/Rule/Dto/Spec/Formula/Scalar/ItemManaScalar.php`, `Formula/FromScalarNode.php` — новые узлы.
- `modules/Roleplay/Rule/Spec/Formulas.php`, `modules/Roleplay/Rule/Service/FormulaEvaluations.php` — разбор и вычисление.
- `modules/Roleplay/Rule/Dto/FormulaContext.php` — `itemMana`.
- `modules/Roleplay/Character/Service/Save/CharacterItemInstances.php` — параметрless-гранты, множественные гранты, `quantity`, материализация.
- `modules/Roleplay/Rule/Dto/Spec/Race/BodyPlanSpec.php`, `RaceSpec.php`, `SpeciesSpec.php`, `Rule/Spec/BodyPlans.php` — T4e: шаблон тела, `body_plan_code`, `body_item_overrides`.
- `modules/Roleplay/Character/Service/Sheet/Spec/CharacterBodyPlanGrants.php` — T4e: сборка грантов шаблона и переопределений с дедупликацией по коду предмета.
- `modules/Roleplay/Character/Service/Save/CharacterSaveAssembly.php`, `Character/Service/CharacterSheetEngine.php` — материализация в сборке.
- `modules/Roleplay/Character/Service/Runtime/Character.php` — материализация при чтении.
- `modules/Roleplay/Character/Service/Read/CharacterViewAssembler.php` — отдаёт нормализованные choices.
- `modules/Roleplay/Character/Service/Sheet/CharacterSheetLive.php` — нормализация choices перед расчётом.
- `modules/Roleplay/Character/Service/Sheet/CharacterEffectiveItems.php` — резолвер (новый).
- `modules/Roleplay/Character/Service/Sheet/CharacterEquippedLive.php`, `Character/Service/CharacterCombatItemLayers.php`, `Sheet/CharacterSheetItems.php` — через резолвер; врождённые всегда учитываются.
- `modules/Roleplay/Character/Service/CharacterCombatLayers.php` — материализация choices и мана строк.
- `modules/Roleplay/Character/Service/Sheet/CharacterLiveCharacteristics.php`, `Sheet/CharacterLiveDeltas.php` — `equippedOrInnate`, лимиты.
- `modules/Roleplay/Game/Service/GameItemManaRefill.php` — врождённое хранилище по строке `sheet.items`.
- `modules/Roleplay/Game/Service/GameSpellCastUpgrades.php`, `GameSpellCastUpgradeBody.php`, `GameSpellCastFacts.php`, `GameSpellMana.php`, `Game/Dto/GameSpellCastUpgradeResolution.php`, `GameSpellCastAppliedUpgrade.php`, `GameSpellCastPrepared.php`, `GameSpellCastView.php`, `GameSpellCastChat.php` — T4c2: заёмная мощь, источник `sourceKey`, `x`, сдвиг мощи/контроля и списание маны.
- `tools/rule-migrate-90.php` … `-95.php` — по шагу; в каждом — правила и каталожные размещения.

### Frontend (`draft-front_1.2ds/`)

- `Rule/Dto/Ability/Grant.ts`, `Rule/Dto/Item/ItemSpecBase.ts`, `ItemModifierOp.ts`, `ItemModifierOperation.ts` — новые формы.
- `Rule/Service/ItemModifierService.ts` — `defense_slot`, расширенная `resistance`, `armor_reliability` на resistance-слоты, `characteristic`-лимит, `mana_capacity`.
- `Rule/Service/Spec/AbilitySpecService.ts`, `Rule/Component/Editors/GrantEditor.vue` — новый грант.
- `Rule/Component/Editors/ItemEditor.vue`, `ItemModifierOpsEditor.vue` — `mana_capacity`, `inventory_visible`, `defense_slot`, поля `resistance`.
- `Rule/Service/FormulaValidationService.ts`, `Character/Service/FormulaEvaluationService.ts`, `Rule/Dto/Ability/DimensionalFormula.ts`/`ScalarFormula.ts` — `item_mana`, `from_scalar`.
- `Character/Service/GrantedItemService.ts` — параметрless-гранты, множественные гранты, `quantity`.
- `Character/Service/RacialInnateGearService.ts` — без изменений по автоматике, проверить паритет.
- `Rule/Dto/Race/BodyPlanSpec.ts`, `RaceSpec.ts`, `SpeciesSpec.ts`, `Rule/Service/RaceSpecService.ts`, `Character/Service/RacialInnateGearService.ts`, `Character/Service/GrantedItemService.ts` — T4e: шаблон тела, наследование species→race, переопределения, дедупликация грантов.
- `Character/Component/Editor/RaceTab.vue` — T4e: выбор шаблона и таблица отклонений вместо списка авто-черт.
- `Character/Service/Overview/CharacterOverviewService.ts`, `CharacterEditorService.ts` — эффективный предмет и слои.
- `Character/Component/Editor/InventoryTab.vue`, `Character/Component/SheetCard.vue` — показ строк инвентаря с учётом `inventory_visible`.
- `Rule/Service/RuleViewLabelService.ts` — подписи гранта и операций.
- `Game/Service/SpellCastOptionsService.ts`, `Game/Service/SpellCastUpgradeService.ts`, `Rule/Dto/Ability/SpellUpgrade.ts`, `Game/Dto/GamePhpSpellCastUpgrade.ts`, `Game/Dto/Spell/SpellCastUpgradeOption.ts` — T4c2: `any_spell`, `resource_spend`, `sourceKey`, выбор источника заёмной мощи и `x`.
- `Rule/Mock/mockModsImport.ts`, `mockItemImport.ts`, `mockRuleImport.ts`, `mockRaceImport.ts`, `mockRules.ts` — контент.

### Документы

- `docs/tr/teron-plan-05-bark-and-armor.md` — этот файл.
- `docs/tr/teron-roadmap.md` — статус T4 и журнал.
- `docs/tr/teron-concept-04-bark-and-armor.md` — источник слоёв, `item_mana`, отсутствие `resource_current`, Q93/Q94.

## 6. Порядок работ

- **T4a. Врождённые предметы. Закрыт.** `skin` + `natural-skin` на пяти корневых видах; поле `ItemSpec.inventory_visible` и фильтр показа; паритет параметрless-грантов PHP/TS; материализация на save/read/combat; тесты «предмет появляется один раз, бесплатен, не занимает руки, у всех корневых видов», «`humanoid-body` даёт обе строки с quantity 2», «`normalize` не ругается на параметрless-грант», «повторный preview не меняет id». Ревизия 90 опубликована; проверено на `teron`, `ahtar`, `yappi`.
- **T4b. Модификаторы предметов. Закрыт.** Грант `item_modification`, `defense_slot`, `resistance`/`armor_reliability` по Q93, источник `skin-source`, тип `racial`, карточки `bark-skin` 2 ОС, `wood-armor` 1 ОС, `great-coverage` 1 ОС; тесты слоёв, источников, лимита и надёжности. Ревизия 91 опубликована; проверено на Тероне: кожа даёт `{2|0}` от `perfection` и сопротивления 5/1 от `skin-source`, доспех — защиту 10 и надёжность 4 с `great-coverage`.
- **T4c1. Мана и формула. Закрыт.** `mana_capacity` (поле + операция, ёмкость 16), узлы `item_mana`/`from_scalar`, защита от текущей маны `{floor(мана/4)|0}`, карточка `magic-skin` 2 ОС с грантами `magic-skin-mana`/`magic-skin-refill`, строка `sheet.items`, действие пополнения на 1 минуту; тесты 0/8/12/16 маны, пополнения и снятия сопротивления. `magic-skin-refill` — `action` с эффектом `{ type: 'item_mana_refill', characteristic_code: 'magic-power' }`, цена 0 ОС в расовом каталоге; грант `ability(magic-skin-refill)` не выдаёт уровень сам, а разрешает выбор с указателем донора. Ревизия 92 опубликована; проверено на Тероне: строка `skin` 16/16, слои `{2|0}` + `{0|0}…{4|0}` от `perfection`, сопротивление магии кожи снято, родовое `arcane` осталось, пополнение даёт `magic-power`.

  Чек-лист реализации:

  1. PHP: `ItemSpec.mana_capacity` + `SpecShape::intOr`, `ManaCapacityOp`, разбор в `ItemModifiers`, `targets() → []`, `ItemModifierOperationSlots::manaCapacity`, сохранение в `ItemModifierOperationItems::write/slots`.
  2. PHP: `ItemManaScalar`, `FromScalarNode`, `FormulaContext.itemMana`/`withItemMana`, `Formulas` и `FormulaEvaluations`.
  3. PHP: `CharacterSheetItems` через `CharacterEffectiveItems` — строка по `mana_capacity` без `storage`: `isSource: false`, `maxPower {0|0}`; `CharacterCombatLayers` передаёт ману строк в слои; `GameItemManaRefill` отбирает врождённые строки без требования `storage`.
  4. TS: `ItemSpecBase.mana_capacity`, `ItemModifierOp.mana_capacity`, `item_mana`/`from_scalar`, оценка формул, `ItemModifierService` с вычислителем, `CharacterOverviewService` передаёт ману из `version.items`; подписи и редактор операции.
  5. Контент: `magic-skin-mana` (`mana_capacity 16`, `defense_slot` `from_scalar`, `remove` магии кожи), `magic-skin-refill` (`item_mana_refill`), `magic-skin` 2 ОС с требованием `bark-skin`; ссылка у Терона; каталожные размещения.
  6. Тесты: 0/8/12/16 маны → слой 0/2/3/4 и база `{2|0}` побеждает при 0; строка `sheet.items` 16/16 и сохранение текущей маны; пополнение врождённой строки; паритет PHP/TS.

- **T4c2. Заёмная мощь кожи. Закрыт.** Парсер `spell_upgrade.resource_spend` и `any_spell`, обход родителя/домена в `matches`/`assertApplicable`, заём в карточке `magic-skin`; `usedPowerAtStart`, сдвиг мощи `+2x` / контроля `−x`, расход `usedPowerAtStart.toInteger() × x × turns`, отдельные `borrowSpends` и объединение с `manaSpend` по `sourceKey`; списание `spendItemMana`; выбор источника и `x` в боевой карточке. Тесты: `any_spell` без родителя/домена, `sourceKey`, сдвиги, цена 5/20/45 для 1/2/3 ходов, отказ при нехватке. Ревизия 93 опубликована; проверено, что в `magic-skin` появились `any_spell` и `resource_spend`, разрешение даёт `+2/−1`, заём `x=1` списывает 5 маны кожи. Ревизия 94: `magic-skin` → `bark-skin`, `great-coverage` → `wood-armor` для дерева развития; окно заёма показывает сдвиг, цену за шаг и остаток, шапка каста — эффективные мощь/контроль; снимок NPC без `stateFields` пересчитывается перед проверкой попадания; в шаге «Раса» улучшения раскрываются под родителем так же, как в «Развитии», а чат пишет ману в строке улучшения. Ручная проверка пользователя — после перевода игры/мира на 94.
- **T4d. Магический доспех. Ревизии 95 и 96 опубликованы; после ручной проверки уточнены источник, показ и адресат эффекта (Q103–Q106).** Черта `magic-armor` 1 ОС требует `wood-armor`, открывает `simple-magic` и новым грантом `item_recorded_spell` пишет `magic-reinforcement` в `wood-armor-item`. Заклинание — `sustained`, `self`, 2 ОД, без маны, мощь от `magic-power`; эффект `defense` с `target_item_code` увеличивает слоты защиты доспеха на `[Силу поддержания]`, сохраняя источник и надёжность: 10 при надёжности 4 → 14 при той же надёжности. Доспех — носитель записи, источник магии — ядро; запись видна в строке доспеха, кожа с модификаторами больше не прячется. Детали — Q99–Q106.
- **T4e. Шаблон тела и переопределения. В работе.** Последний шаг T4: заменить авто-черты `natural-skin`/`humanoid-body` шаблоном `body_plan` по Q98. Базовый `humanoid` — `skin: 1`, `ruka: 2`, `noga: 2`; `SpeciesSpec`/`RaceSpec` получают `body_plan_code` и `body_item_overrides`; корневой вид без шаблона получает `humanoid`, `body_plan_code: null` отключает. Гранты — источник `body-plan:<code>`, `innate`, `inventory_visible: false`, дедупликация по коду предмета. PHP/TS: разбор и наследование species→race, материализация на save/read/combat, эффективные предметы, боевые слои и редактор расы. Миграция 97: добавить шаблон, убрать авто-ссылки и карточки, пересобрать привязки; существующие персонажи не должны получить дубли. Тесты: гуманоид по умолчанию, 4 руки, 0 ног, `null` — ничего, модификаторы кожи продолжают работать, служебных карточек в каталоге нет. Детали — §9, Q107–Q112.

После каждого шага: `composer stan` + `composer test:unit` + затронутые модули; на фронте — `npx vitest run <файл>`; dry-run миграции, публикация только по подтверждению, затем ручная проверка. Полный гейт — после ручной проверки и явной просьбы.

## 7. Критерии готовности

1. У персонажа любого из пяти корневых видов (и их потомков) в листе есть `skin` без покупок; повторная сборка не плодит строки; у существа без вида — нет. Строка `skin` не показывается в инвентаре, но присутствует в `choices`.
2. После покупки Одеревенелой кожи в защите есть слой `{2|0}` от `perfection`, сопротивления 5/1 от `skin-source`; без покупки — пусто.
3. Деревянный доспех даёт защиту 10 и сопротивление электричеству 10 с надёжностью 2, не занимает руки, лимит `dexterity ≤ endurance` работает; слои кожи и доспеха складываются.
4. Волшебная кожа снимает только сопротивление магии кожи; родовое `magic-resistance 1` Фэадора остаётся.
5. При мане 0 защита кожи 2, при 12 — 3, при 16 — 4; трата маны в бою меняет защиту без пересборки листа.
6. Пополнение за минуту добавляет `magic-power` м.е., но не выше 16.
7. Большое покрытие: надёжность 2→4, лимит Ловкости `endurance − 2`.
8. PHP и TS дают одинаковые слоты, ману и лимиты; миграции проходят `RuleRevisionSpecGuard`, dry-run чистый.
9. T4c2: при `{5|0}` мощи и `{3|0}` контроля, 1 ход, `x=1` списывается 5 маны, мощь становится `{4|1}`, контроль `{5|-1}`; на источнике с достаточным запасом 2 хода дают 10 маны и тот же сдвиг, 3 — 15. Кожа с ёмкостью 16 отказывает в трате, если 5 × x × turns > 16 (например, 4 хода = 20 маны); карточка `magic-skin` доступна на любом касте (`any_spell`), но кожа не становится источником каста.
10. T4e: у гуманоидного вида без переопределений есть `skin` 1, `ruka` 2, `noga` 2; раса с `body_item_overrides` получает 4 руки или 0 ног; у вида с `body_plan_code: null` — ничего; повторная сборка и старый персонаж не плодят дубли; карточек авто-черт в каталоге и спеке расы нет.
11. T4d: черта `magic-armor` требует `wood-armor`, записывает `magic-reinforcement` в `wood-armor-item` без дублей; доспех — носитель записи, источник магии — ядро; каст идёт как простейшее волшебство, стоит 2 ОД, не тратит ману и берёт мощь из `magic-power`; доспех не появляется в списке источников и не даёт мощи; запись видна в строке доспеха; эффект `defense` с `target_item_code` увеличивает слоты защиты доспеха на `[Силу поддержания]`, сохраняя источник и надёжность (10 при надёжности 4 → 14 при 4), виден в карточке и чате; снятие поддержания убирает прибавку, снятие черты — запись. Кожа с модификаторами или маной видна в инвентаре.
12. Наросты и Восстанавливаемость не реализованы и не упоминаются как сделанные.

## 8. Открытые вопросы

Закрыты 2026-11-27: Волшебная кожа — 2 ОС, Большое покрытие — 1 ОС; мана при покупке — полная; код предмета — `wood-armor-item`; пустая строка `skin` не показывается через `inventory_visible: false`; ёмкость кожи — 16 м.е. при делителе защиты 4 (Q95).

## 9. T4e — детальный план: шаблон тела

**Статус:** ~В РАБОТЕ~, 2026-11-28 — код PHP/TS готов, ревизия 97 опубликована; ждёт ручной проверки.
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — шаг идёт в PHP+real.
**Опираться на:** ~PHP~ (`CharacterItemInstances`, `CharacterRuleSlice`, `RuleSpecs`, `RaceSpecs`, `RuleRevisionSpecGuard`), ~МОК~ (`humanoid-body` как образец авто-гранта), ~НЕ ОСНОВА~ (текущая реализация фронта как эталон поведения).

### 9.1. Цель и границы

Убрать авто-черты `natural-skin`/`humanoid-body` и выдавать части тела шаблоном `body_plan`. Вид и раса переопределяют только отклонения: 4 руки, 0 ног, замена кожи. В шаг не входят Наросты, Восстанавливаемость, новые виды и расы, пересмотр шкалы характеристик, публикация ревизии без dry-run и подтверждения.

### 9.2. Решения

- **Q107. Новый тип правила `body_plan`.** Spec: `{ "items": [{ "item_code": "skin", "quantity": 1 }, …] }`. Код базового шаблона — `humanoid`, имя — «Гуманоид». Шаблон — обычная карточка каталога; в ревизии 97 размещается в новой секции «Шаблоны тела» (`races-body-plans`) под «Расами». Парсится `RaceSpecs::bodyPlan`, DTO — `BodyPlanSpec`/`BodyPlanItem`.
- **Q108. Тройное состояние `body_plan_code`.** Нет ключа — наследовать (у корня действует `humanoid`); `null` — шаблон отключён; строка — код шаблона. Поле разбирается через `SpecShape::defined()` отдельно от `optionalString`, иначе `null` и отсутствие ключа не различить. Оба spec — `SpeciesSpec` и `RaceSpec` — получают `body_plan_code` и `body_item_overrides: [{ item_code, quantity }]`.
- **Q109. Наследование и отклонения.** Цепочка от расы вверх по `parent_race_code`. Шаблон берётся у ближайшего узла, где ключ задан; если не задан нигде — `humanoid`. Отклонения собираются по цепочке от корня к расе; при совпадении `item_code` побеждает ближайшее звено. `quantity: 0` убирает предмет, положительное число заменяет количество, новый код добавляет часть тела. Неизвестный код предмета в шаблоне/отклонении — ошибка публикации, в рантайме строка пропускается.
- **Q110. Материализация и старые персонажи.** Гранты шаблона идут донором `body-plan:<code>` (`body-plan:humanoid`), `quantity` из шаблона, `parameters`/`payload` пустые. Дедупликация по коду предмета: если предмет уже выдаёт способность, грант способности побеждает, шаблон строку не добавляет. Строки с донором `body-plan:*`, а также устаревшие `natural-skin`/`humanoid-body` управляются всегда: при чтении (`prune: false`) они не остаются мусором, а принимаются шаблоном (донор переписывается на `body-plan:<code>`, модификаторы и мана строки сохраняются). Так старый персонаж после перехода на 97 не получает вторую кожу/руки.
- **Q111. Контент ревизии 97.** `natural-skin` и `humanoid-body` из состава ревизии удаляются вместе с каталожными размещениями; ссылки на них убираются из всех видов (`human`, `elves`, `dwarves`, `orcs`, `ptitselyud`) и наследуемых рас. `magic-crystal-capacity` у Яппи остаётся авто-способностью. Виды без `body_plan_code` получают `humanoid` по умолчанию, поэтому контент переопределений в 97 не требует. Существующие персонажи переходят на шаблон при чтении/сохранении без дублей.
- **Q112. Интерфейс.** Карточка `body_plan` показывает список частей тела со ссылками на предметы. В редакторе вида и расы — выбор шаблона (`наследовать`, `отключить`, конкретный шаблон) и таблица отклонений (предмет + количество, `0` = убрать). В шаге «Раса» персонажа вместо чипов авто-черт — компактная строка «Тело: кожа 1, руки 2, ноги 2» и отклонения. Валидатор фронта проверяет ссылки `body_plan_code` → `body_plan`, `item_code` → `item`, неотрицательное количество.

### 9.3. Форма

```json
// Карточка body_plan
{
  "items": [
    { "item_code": "skin", "quantity": 1 },
    { "item_code": "ruka", "quantity": 2 },
    { "item_code": "noga", "quantity": 2 }
  ]
}

// Отклонения расы: 4 руки, без ног, своя кожа
{
  "body_plan_code": null,
  "body_item_overrides": [
    { "item_code": "ruka", "quantity": 4 },
    { "item_code": "noga", "quantity": 0 }
  ]
}
```

### 9.4. Карта файлов

- `Rule/Dto/Spec/Race/BodyPlanSpec.php`, `BodyPlanItem.php`, `BodyItemOverride.php` — новые DTO.
- `Rule/Dto/Spec/Race/SpeciesSpec.php`, `RaceSpec.php` — `body_plan_code` (тройное состояние), `body_item_overrides`.
- `Rule/Spec/RaceSpecs.php` — `bodyPlan()`, разбор полей; `Rule/Spec/RuleSpecs.php` — тип `body_plan`; `SpecShape.php` — `defined()`.
- `Character/Service/Sheet/Spec/CharacterBodyPlan.php` — цепочка, шаблон по умолчанию, отклонения, готовые строки.
- `Character/Service/Save/CharacterItemInstances.php` — гранты `body-plan:*`, дедупликация, принятие устаревших доноров, пропуск в `normalize`.
- `RuleSpace` — миграция 97: карточка `humanoid`, секция и размещение, удаление двух карточек и их размещений.
- TS: `Rule/Dto/Race/BodyPlanSpec.ts`, `SpeciesSpec.ts`, `RaceSpec.ts`, `RuleType.ts`, `RULE_TYPES.ts`, `RULE_TYPE_LABELS.ts`, `RuleSpec.ts`, `RuleSpecView.vue`, `BodyPlanCard.vue`, `BodyPlanEditor.vue`, `RaceEditor.vue`, `SpeciesEditor.vue`, `RuleValidationService.ts`, `RaceSpecService.ts`, `RacialInnateGearService.ts`, `RaceTab.vue`.
- Моки: `mockRules.ts` — карточка `humanoid`; авто-черты у видов убраны; тесты `racialInnateGear.test.ts`, `grantedItemService.test.ts` переведены на шаблон.

### 9.5. Тесты

1. `humanoid` по умолчанию даёт `skin 1`, `ruka 2`, `noga 2`; повторный preview не меняет id и не плодит строки.
2. Раса с отклонениями получает 4 руки и 0 ног; отклонение вида перекрывается отклонением расы.
3. `body_plan_code: null` — частей тела нет; шаблон `humanoid` при этом не применяется.
4. Предмет, уже выданный способностью, не дублируется шаблоном.
5. Старая строка `grantedBy.ruleCode = natural-skin` принимается шаблоном: одна строка кожи, донор `body-plan:humanoid`, модификаторы и мана сохранены.
6. Смена шаблона убирает лишние части тела и при чтении, и при сохранении.
7. PHP/TS дают одинаковый набор частей; парсер различает отсутствие ключа и `null`.
8. Каталог ревизии 97: карточек `natural-skin`/`humanoid-body` нет, `humanoid` есть в «Шаблонах тела».

### 9.6. Порядок

1. PHP: DTO и разбор, `defined()`, тесты парсера.
2. PHP: `CharacterBodyPlan` и материализация, тесты `CharacterItemInstances`.
3. TS: DTO, сервис, материализация, тесты.
4. TS: карточка, редакторы, валидация, шапка «Расы».
5. Контент: миграция 97, dry-run, публикация после подтверждения.
6. Документы, `composer stan`, `composer test:unit`, `vue-tsc`, тесты Character.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-11-27 | План T4 написан. Q75–Q86: общий `skin` через авто-способность вида, паритет параметрless-грантов, `item_modification`, операции слотов, формула в операции, `item_mana`/`from_scalar`, `mana_capacity`, защита 4 при 8 маны, резолвер эффективного предмета. T4 разбит на T4a–T4d. |
| 2026-11-27 | Аудит кодовой базы: кожа — всем корневым видам; `wood-armor-item` вместо коллизии кодов; материализация на save/read/combat; `skin-source`; `magic-damage`; пустой `armor`-блок кожи; `literal` вместо `dimensional`; `characteristic_limit` для `characteristic`; сохранение `storage`/`mana_capacity`; каталожные размещения. |
| 2026-11-27 | Q93: `resistance`/`armor_reliability` переносятся в PHP как в TS; `armor_reliability` меняет defense- и resistance-слоты; `resistance` получает `size`/`durability`/`source_code`/`remove`. Q94: заёмная мощь через `spell_upgrade.resource_spend` — стоимость `usedPowerAtStart.toInteger() × x × turns`, мощь `+2x`, контроль `−x`. T4c2 выделен в отдельный шаг. |
| 2026-11-27 | Q95: Волшебная кожа — 2 ОС, ёмкость 16 м.е., защита `{floor(мана/4)|0}` (при 16 — 4); пустая строка `skin` скрыта полем `ItemSpec.inventory_visible`, но остаётся в `choices` и `sheet.items`. Пример Q94 проходит до 3 ходов; T4a/T4c1 обновлены. |
| 2026-11-27 | T4c1 закрыт: ревизия 92 — `mana_capacity`, `item_mana`/`from_scalar`, `magic-skin-mana`, `magic-skin-refill`, карточка `magic-skin`. PHP/TS: строка `sheet.items` по ёмкости, слои с маной, пополнение врождённых строк. Проверено на Тероне: 16/16, слои 2/2/3/4 при 0/8/12/16, магия кожи снята, `arcane` остался. |
| 2026-11-28 | Q97: чистая ёмкость не магический источник — `isSource: false`, `maxPower {0|0}`, отдельный блок «Накопители маны»; каст её не выбирает. |
| 2026-11-27 | Q96: `spell_upgrade.any_spell` — универсальное улучшение каста; `any_path` сам по себе не снимает требование родителя/домена. Форма `magic-skin` дополнена обязательными `keyword_codes`/`state_permanence`; TS-фильтр «нет эффекта» учитывает `resource_spend`. |
| 2026-11-27 | T4a закрыт: `skin`/`natural-skin` в ревизии 90; параметрless-гранты и несколько грантов одного донора в PHP/TS; материализация на save/read/combat; `inventory_visible` скрывает строку кожи. Ревизия 90 опубликована, проверено на `teron`, `ahtar`, `yappi`. |
| 2026-11-27 | T4b закрыт: ревизия 91 — грант `item_modification`, резолвер `CharacterEffectiveItems`, `defense_slot`, расширенные `resistance`/`armor_reliability`, лимит-характеристика, `skin-source`, тип `racial`, карточки `bark-skin`/`wood-armor`/`great-coverage`. В PHP и TS: слои, источники, надёжность и лимит. Проверено на Тероне. |
| 2026-11-28 | Q98: принят шаблон тела. T4e добавлен в конец T4: `body_plan` + `body_plan_code`/`body_item_overrides` у вида и расы, базовый `humanoid` (кожа 1, руки 2, ноги 2), `null` отключает; авто-черты `natural-skin`/`humanoid-body` уходят, миграция 95. |
| 2026-11-28 | T4c2 закрыт: ревизия 93 — `spell_upgrade.resource_spend`/`any_spell`, `usedPowerAtStart`, сдвиг мощи `+2x`/контроля `−x`, цена `мощь × x × ходы`, `borrowSpends` с объединением по `sourceKey`, `spendItemMana`, выбор источника и `x` в карточке каста. Проверено: `magic-skin` в 93, разрешение `+2/−1`, заём `x=1` — 5 маны. Следующий — T4d, затем T4e. |
| 2026-11-28 | Ревизия 94: `magic-skin` привязан к `bark-skin`, `great-coverage` — к `wood-armor`; в дереве развития улучшения больше не стоят отдельными карточками. В шаге «Раса» они тоже раскрываются под родителем, поиск показывает ветку. Карточка каста показывает сдвиг мощи/контроля, цену за шаг и остаток маны; чат пишет ману в строке улучшения. Старый NPC-лист без `stateFields` пересчитывается перед проверкой попадания. |
| 2026-11-28 | T4d подготовлен: Q99–Q102. Черта `magic-armor` записывает `magic-reinforcement` в `wood-armor-item` новым грантом `item_recorded_spell` и открывает `simple-magic`; каст — 2 ОД, без маны, мощь от `magic-power`; эффект `defense` даёт отдельный слой `+[Сила поддержания]`, видимый в карточке и чате. Миграция 95, dry-run чистый; ревизия 95 опубликована, ждёт ручной проверки. |
| 2026-11-28 | Q103–Q105 по ручной проверке 95: источник магии (`usedPower.source`) и носитель записи (`recordSourceKey`) разделены; доспех больше не источник и не даёт мощи, запись кастуется через ядро; в списке заклинаний запись видна и сама переключает путь на `simple-magic`; запись отображается в строке доспеха; кожа с модификаторами или маной показывается в инвентаре. Контент 95 не менялся. |
| 2026-11-28 | Ревизия 96: у эффекта `defense` появился `target_item_code`; «Магическое укрепление» больше не отдельный слой с абсолютной надёжностью, а прибавка к слотам защиты деревянного доспеха (10 при надёжности 4 → 14 при 4). `runtimeDefenses` отдаёт `targetItemCode`, `CharacterCombatItemLayers` раскладывает прибавку по слоям, обзор показывает её в подсказке доспеха. Сопротивления одного источника и типа урона в карточке больше не дублируются: остаётся сильнейшее, видны источник и надёжность. Миграция 96 опубликована. |
| 2026-11-28 | T4d проверен пользователем. Начат T4e: Q107–Q112, детальный план в §9. PHP: тип `body_plan`, тройное состояние `body_plan_code`, `CharacterBodyPlan`, материализация `body-plan:<code>` с принятием старых доноров. TS: `BodyPlanService`, карточка и редакторы, валидация ссылок, шапка «Расы». Миграция 97: карточка `humanoid`, секция «Шаблоны тела», удаление `natural-skin`/`humanoid-body` и их ссылок. **Ревизия 97 опубликована**; проверено на данных Эльфотеста: кожа/руки/ноги получили донора `body-plan:humanoid` без дублей. |
