# G1a — Профили природного оружия

**Статус:** ~СДЕЛАНО~, 2026-12-02 — моки, редактор и показ «Силы удара» сделаны; миграция `rule-migrate-102.php` опубликована ревизией 102. Ручная проверка в редакторе — за пользователем.
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — предметы `item`, семьи `weapon_family`, ключевые слова; показ `action_characteristics` в редакторе и карточке; PHP-миграция.
**Опираться на:** ~PHP~ (`ItemSpec`, `WeaponBlock`, `WeaponProfile`, `BlockProfile`, `weapon_family`, `action_characteristics`), ~МОК~ (`mockItemImport.ts` — образцы `ruka`, `noga`, `kinzhal`), ~НЕ ОСНОВА~ ([AI.md](<../rule/battle/innateWeapon/[AI] Естественное оружие/AI.md>) — сырьё, не канон; для крыла источника нет).

## 1. Цель и границы

Сделать пять врождённых предметов природного оружия — `claws`, `maw`, `horns`, `tail`, `wing` — с профилями, блокированием, семьями владения и пользой уклонения. Попутно закрыть дырку: `action_characteristics` сейчас работает в расчёте, но не показывается ни в редакторе, ни в карточке правила.

**Предметы бесплатны.** У всех `cost_gm: null`, `innate: true`; ОС стоят только черты, которые их выдают (G1b). Когти и крылья выдаются по два — на руку и на крыло.

Черты-улучшения (`dragon-maw`, `sharp-claws`, `piercing-horns`, `dragon-wings`, `dragon-horns`) и `dragon-armor` в этот шаг **не входят** (G1b, G2, G7).

Копыто (`hoof`) и ветвистые рога (`branching-horns`) не делаем: они не нужны Грогхаару.

## 2. Источник

Старые правила: [AI.md](<../rule/battle/innateWeapon/[AI] Естественное оружие/AI.md>) — шесть карточек и навыки к ним. Навыки владения уже частично лежат в моках (`mockWeaponSkillsImport.ts`, из обрезанного `weapon-skills.md`); стили в ревизию не выгружаются.

Крыло в старом профиле описано только лором: «Крылья из-за спины… Крепкость и Сила крыльев увеличиваются на Магию при наличии черты „Тело дракона“». Боевого профиля нет — §3.7 черновой.

Шпаргалка `dodge_benefit` — [rule-content-plan-12-dodge-benefit.md](rule-content-plan-12-dodge-benefit.md), §1.2: таблица «формула урона → польза уклонения», откалиброванная на `{4|1}`. Профили с `action_characteristics` от неё не отклоняются.

## 3. Что делаем

### 3.1 Сводка значений

| | Когти `claws` | Пасть `maw` | Рога `horns` | Хвост `tail` | Крыло `wing` |
| --- | --- | --- | --- | --- | --- |
| Часть тела | 1 рука | голова, рот | голова | хвост | 1 крыло |
| Мин. Сила | `{3|0}` | `{5|-1}` | `{3|0}` | `{4|0}` | `{4|0}` |
| Прочность | `{5|2}` | `{5|2}` | `{5|2}` | `{5|2}` | `{5|2}` |
| Урон | `{1|0}` режущий | `[Сила−1]` колющий | `Сила↓` колющий | `[Сила−1]` дробящий | `[Сила−2]` дробящий |
| Пробитие | `Сила↓` | `[Сила−5]` | `Сила↓` | `0` | `0` |
| Точность | 4 | 3 | 2 | 4 | 4 |
| Дистанция | 0 | 0 | 0 | ½ ипари | ½ ипари |
| Блок | 2 | — | — | 2 | 2 |
| Эфф. блока | 3 | — | — | 4 | 3 |
| Сила удара | Сила | **`{3|1}`** | Сила | Сила | Сила |
| `dodge_benefit` | **−6** | **−1** | **−4** | **−1** | **−3** |
| Семья | `fam-kogti-ruki` | `fam-past` | `fam-roga` | `fam-hvost` | `fam-krylo` |
| Лестница владения | 1, 2, 4 | 1, 2, 3 | 1, 2, 3 | 1, 2, 4 | 1, 2, 4 |

`dodge_benefit` по шпаргалке §1.2: фикс `[1]` → −6; `[Сила−3]` → −4; `[Сила−2]` → −3; `[Сила−1]` → −1. `Сила↓` = `[Сила−3]`.

### 3.2 Арифметика характеристик (для проверки значений)

`modify(delta)` при шкале 3–5 переносит через размер шагом 3 пункта. Поэтому от Силы удара `{3|1}` = 6:

| Формула | Результат `modify` | `toNumber()` | Док |
| --- | --- | --- | --- |
| `[Сила−1]` | `{5|0}` | 5 | «5 колющий» ✓ |
| `[Сила−5]` | `{4|-1}` | 2 (`4 × 2⁻¹`) | «2» ✓ |
| `Сила↓` = `[Сила−3]` | `{4|0}` | 4 | — |

### 3.3 Когти `claws`

```ts
{
  code: 'claws', type: 'item', name: 'Когти',
  spec: {
    block_profile: { efficiency: { base: 3, size: 0 }, defense: { base: 2, size: 0 }, resistances: [] },
    category: 'equipment', cost_gm: null, weight: null, innate: true,
    special_rule_codes: [],
    proficiency_family_code: 'fam-kogti-ruki',
    weapon: {
      min_strength: { base: 3, size: 0 },
      durability: { base: 5, size: 2 },
      weapon_profiles: [{
        type: 'strike',
        distance: { min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
                    max: { type: 'ipari', value: { type: 'dimensional', base: 0, size: 0 } } },
        damage: { formula: { type: 'dimensional', base: 1, size: 0 }, damage_type_code: 'cutting' },
        penetration: { type: 'actionCharacteristic', action: 'strike', characteristic: 'strength',
                       modifier: [{ delta: -3, source_code: null, source_label: null }] },
        accuracy: { base: 4, size: 0 },
        dodge_benefit: -6,
      }],
    },
  },
  keywordIds: [221, 84, 185, 93],
}
```

Когти — **предмет на руку**: черта выдаёт два. Семья `fam-kogti-ruki` (`[1, 2, 4]`) уже есть и общая с `ruka` и `tekko-kagi`. `occupy_hands` не задаём: рука с когтями может держать оружие (с помехой — текстом), как у `ruka`/`noga`.

### 3.4 Пасть `maw`

```ts
{
  code: 'maw', type: 'item', name: 'Пасть',
  spec: {
    category: 'equipment', cost_gm: null, weight: null, innate: true,
    special_rule_codes: [],
    proficiency_family_code: 'fam-past',
    weapon: {
      min_strength: { base: 5, size: -1 },
      durability: { base: 5, size: 2 },
      weapon_profiles: [{
        type: 'strike',
        distance: { min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
                    max: { type: 'ipari', value: { type: 'dimensional', base: 0, size: 0 } } },
        action_characteristics: [
          { characteristic: 'strength', value: { type: 'dimensional', base: 3, size: 1 } },
        ],
        damage: { formula: { type: 'actionCharacteristic', action: 'strike', characteristic: 'strength',
                             modifier: [{ delta: -1, source_code: null, source_label: null }] },
                  damage_type_code: 'piercing' },
        penetration: { type: 'actionCharacteristic', action: 'strike', characteristic: 'strength',
                       modifier: [{ delta: -5, source_code: null, source_label: null }] },
        accuracy: { base: 3, size: 0 },
        dodge_benefit: -1,
      }],
    },
  },
  keywordIds: [221, 84, <maw>],
}
```

`action_characteristics` с `{3|1}` — это и есть «Сила удара: 3↑»; правило «не получает модификаторы» становится следствием. Руку не занимает. Блокирования нет — `block_profile` не задаём.

### 3.5 Рога `horns`

```ts
{
  code: 'horns', type: 'item', name: 'Рога',
  spec: {
    category: 'equipment', cost_gm: null, weight: null, innate: true,
    special_rule_codes: [],
    proficiency_family_code: 'fam-roga',
    weapon: {
      min_strength: { base: 3, size: 0 },
      durability: { base: 5, size: 2 },
      weapon_profiles: [{
        type: 'strike',
        distance: { min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
                    max: { type: 'ipari', value: { type: 'dimensional', base: 0, size: 0 } } },
        damage: { formula: { type: 'actionCharacteristic', action: 'strike', characteristic: 'strength',
                             modifier: [{ delta: -3, source_code: null, source_label: null }] },
                  damage_type_code: 'piercing' },
        penetration: { type: 'actionCharacteristic', action: 'strike', characteristic: 'strength',
                       modifier: [{ delta: -3, source_code: null, source_label: null }] },
        accuracy: { base: 2, size: 0 },
        dodge_benefit: -4,
      }],
    },
  },
  keywordIds: [221, 84, 195],
}
```

Базовые «прямые рога», один предмет на пару. «Драконьи рога» — улучшение на `horns` (G2). Руку не занимает.

### 3.6 Хвост `tail`

```ts
{
  code: 'tail', type: 'item', name: 'Тяжёлый хвост',
  spec: {
    block_profile: { efficiency: { base: 4, size: 0 }, defense: { base: 2, size: 0 }, resistances: [] },
    category: 'equipment', cost_gm: null, weight: null, innate: true,
    special_rule_codes: [],
    proficiency_family_code: 'fam-hvost',
    weapon: {
      min_strength: { base: 4, size: 0 },
      durability: { base: 5, size: 2 },
      weapon_profiles: [{
        type: 'strike',
        distance: { min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
                    max: { type: 'ipari', value: { type: 'dimensional', base: 1, size: -1 } } },
        damage: { formula: { type: 'actionCharacteristic', action: 'strike', characteristic: 'strength',
                             modifier: [{ delta: -1, source_code: null, source_label: null }] },
                  damage_type_code: 'blunt' },
        penetration: { type: 'fixed', value: 0 },
        accuracy: { base: 4, size: 0 },
        dodge_benefit: -1,
      }],
    },
  },
  keywordIds: [221, 84, <tail>],
}
```

`½ ипари` = `{type:'dimensional', base:1, size:-1}` — так же записан боевой посох.

### 3.7 Крыло `wing`

Источника нет — придумано по аналогии с рукой и хвостом; согласовано 2026-12-01.

```ts
{
  code: 'wing', type: 'item', name: 'Крыло',
  spec: {
    block_profile: { efficiency: { base: 3, size: 0 }, defense: { base: 2, size: 0 }, resistances: [] },
    category: 'equipment', cost_gm: null, weight: null, innate: true,
    special_rule_codes: [],
    proficiency_family_code: 'fam-krylo',
    weapon: {
      min_strength: { base: 4, size: 0 },
      durability: { base: 5, size: 2 },
      weapon_profiles: [{
        type: 'strike',
        distance: { min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
                    max: { type: 'ipari', value: { type: 'dimensional', base: 1, size: -1 } } },
        damage: { formula: { type: 'actionCharacteristic', action: 'strike', characteristic: 'strength',
                             modifier: [{ delta: -2, source_code: null, source_label: null }] },
                  damage_type_code: 'blunt' },
        penetration: { type: 'fixed', value: 0 },
        accuracy: { base: 4, size: 0 },
        dodge_benefit: -3,
      }],
    },
  },
  keywordIds: [221, 84, <wing>],
}
```

Обоснование: крыло — большая, широкая часть тела, бьёт как рука, но медленнее и дальше; руку не занимает, крыльев два (по предмету на крыло). `[Сила−2]` оставляет место для «Драконьих крыльев»: `action_strength {damage, +2}` даст `[Сила]`, ровно как у хвоста.

### 3.8 Новые справочники

| Код | Тип | Имя | Значения |
| --- | --- | --- | --- |
| `fam-past` | `weapon_family` | Пасть | `costs: [1, 2, 3]` |
| `fam-roga` | `weapon_family` | Рога | `costs: [1, 2, 3]` |
| `fam-hvost` | `weapon_family` | Хвост | `costs: [1, 2, 4]` |
| `fam-krylo` | `weapon_family` | Крыло | `costs: [1, 2, 4]` |
| `maw` | keyword | Пасть | признак оружия |
| `tail` | keyword | Хвост | признак оружия |
| `wing` | keyword | Крыло | признак оружия |

`claws` (185), `horns` (195), `weapon` (84), `item-section-natural` (221) уже есть. Ключ `one-handed` (93) — только у когтей; `maw`, `horns`, `tail`, `wing` рук не занимают.

## 4. Что остаётся текстом

Пишется в `description` абзацем «**Не реализовано в механике:** …», краткая причина — в `contentNote` правила.

| Свойство | Где | Почему текстом |
| --- | --- | --- |
| Когти: помеха на попадание оружием, удерживаемым в руке с когтями; доплата ОД за груз | `claws` | Нет scope «оружие в этой руке». |
| Когти: «нельзя пользоваться сломанными» — увечье 4+d6 дней | `claws` | Сломанный предмет пока не запрещает использование. |
| Пасть: для преодоления защиты урон считается **дробящим** при колющем базовом | `maw` | У профиля один `damage_type_code`. |
| Пасть: +2 к точности, пока цель в захвате | `maw` | Нет условной точности от состояния цели. |
| Пасть: укус-захват, проверка Силы против `[Сила удара пасти]`, урон при попытке вырваться | `maw` | Нет состояния «вцепился». |
| Пасть: выпадение/поломка → увечье 1 месяц / 2д3 недель | `maw` | Тот же сломанный предмет. |
| Рога: двойное попадание при 3РУ и рост от разницы размеров | `horns` | Нет хука «повреждения дважды по РУ». |
| Рога: опасное блокирование (РУ атаки вдвое при провале) | `horns` | Нет хука провала блокирования. |
| Рога: поломка → увечье 2d6 недель, двойное попадание отключается | `horns` | То же. |
| Хвост: обратная арка (фланг ↔ не фланг) | `tail` | Нет направленных атак. |
| Хвост: нет помех для «Удара по ногам» | `tail` | Нет такой атаки в механике. |
| Хвост: `[2 + Защита от тела]` в блокировании и рост прочности от Защиты от тела | `tail` | `block_profile.defense` — константа. В карточке база 2. |
| Хвост: поломка → увечье 2d6 недель | `tail` | То же. |
| Крылья: полёт, безопасное падение, «Крепкость и Сила крыльев растут на Магию» | `wing` | Полёта в механике нет; рост от Магии — черта «Тело дракона», не база. |

Стили (3 шт.) и навыки когтей/рогов — существующие `ability`-правила из `mockWeaponSkillsImport.ts`; этот шаг их не трогает.

**2026-12-06:** помеха когтей вынесена в G9 — [`groghaar-plan-11-claws-penalty.md`](groghaar-plan-11-claws-penalty.md). Остальные свойства из таблицы остаются текстом.

## 5. Показ `action_characteristics`

Сейчас поле живёт в DTO, читается расчётом (`WeaponAttackRangeService`, `FormulaValidationService`, PHP `FormulaContext`), но нигде не отображается. Закрываем:

| Файл | Изменение |
| --- | --- |
| `Rule/Component/WeaponProfileEditor.vue` | Блок «Сила удара»: список пар «характеристика → значение». Пустой список — «берётся характеристика персонажа». Переиспользовать `FormulaInput` или `DimensionalNumberInput`. |
| `Rule/Service/RuleViewLabelService.ts` → `weaponProfileFields` | Поле «Сила удара: Сила `{3|1}`» для каждой записи. |
| `Character/Dto/WeaponProfileView.ts` | Новое поле `actionCharacteristicsLabel: string[]` (или `string \| null`). |
| `Character/Service/ItemWeaponProfilesService.ts` | Заполнить его из `profile.action_characteristics`. |
| `Character/Component` (панель предмета) | Вывести строку рядом с точностью/дистанцией. |

PHP-ярлыков профилей оружия нет — серверная часть не меняется.

## 6. Изменения по слоям

### 6.1 МОК

- `mockItemImport.ts`: пять предметов по 3.3–3.7, четыре `weapon_family`.
- `mockKeywords.ts`: `maw`, `tail`, `wing`.
- Каталог: раздел `item-section-natural` (221) уже есть — все пять предметов туда.

### 6.2 PHP и миграция

- Новых полей DTO не нужно: `action_characteristics`, `block_profile`, `weapon_family` уже читаются.
- `tools/rule-migrate-NN.php` (номер — по голове пространства, следующий за G0):
  - пять `item` + четыре `weapon_family` + три keyword;
  - dry-run обязателен, публикация — по подтверждению.

### 6.3 VUE

- Правки из §5.
- Новых компонентов не нужно: профиль, блокирование и предмет уже редактируются.

## 7. Тесты

- Моки: пять предметов валидны (`RuleValidationService`), профили читаются, `fam-*` резолвятся, `dodge_benefit` задан у всех пяти (иначе `DodgeSoakService` ругнётся fallback-ом).
- Расчёт: когти дают урон `{1|0}` и `dodge_benefit −6`; пасть — урон 5 и пробитие 2 при Силе удара `{3|1}`; хвост и крыло — дистанция `½`; рога — `Сила↓`.
- Показ: `weaponProfileFields` отдаёт «Сила удара» для пасти; `ItemWeaponProfilesService` отдаёт непустой `actionCharacteristicsLabel`; редактор сохраняет список.
- PHP: миграция dry-run без ошибок; `composer stan`, `composer test:unit`.
- Vue: `npx vitest run` затронутых файлов, `vue-tsc`, lint.
- Документация: `composer maps`, `composer docs-check`.

## 8. Гейт шага

- карточки видны в редакторе, профили, блокирование и «Сила удара» отображаются;
- PHP dry-run миграции чистый;
- затронутые vitest, `vue-tsc`, lint зелёные;
- `composer stan` + `composer test:unit` зелёные;
- `composer maps`/`docs-check` зелёные;
- полный прогон — только после ручной проверки и по явной просьбе.

## 9. Открытые вопросы

Нет.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-12-01 | План написан: четыре предмета, три семьи, два keyword; сложные свойства — текстом. |
| 2026-12-01 | Решения: `dodge_benefit` по шпаргалке §1.2; когти — предмет на руку; `maw`/`horns`/`tail` рук не занимают. Разбор арифметики: `2 [Сила−5]` и `5 [Сила−1]` сходятся при Силе удара `{3|1}`. Добавлен §5 — показ `action_characteristics`. |
| 2026-12-01 | Добавлено крыло `wing`: предмет на крыло, семья `fam-krylo`; точность 4. Предметы бесплатны, ОС — только у черт. |
| 2026-12-01 | Профиль крыла согласован. Все пять профилей закрыты, открытых вопросов нет. |
| 2026-12-02 | Реализовано в моках: пять предметов (id 523–527), четыре семьи (528–531), признаки `maw`/`tail`/`wing` (244–246); когти и рога получили отдельные признаки оружия. В редакторе профиля появился блок «Сила удара»; «Сила удара» выводится в карточке профиля и в панели предмета. Тест «не меньше четырёх признаков» ослаблен для врождённого оружия до трёх: пасть, рога, хвост и крыло рук не занимают. Миграция `rule-migrate-102.php` (`--from=101`) — dry-run чистый; публикация не выполнялась. Vitest Rule+Character: 135 файлов / 1192 теста. |
| 2026-12-02 | Опубликована ревизия 102: пять предметов, четыре семьи; признаки в реальной базе — `claws` 228, `horns` 229, `maw` 230, `tail` 231, `wing` 232. Проверено: `innate`, `cost_gm: null`, `action_characteristics` пасти и блокирование на месте. |
