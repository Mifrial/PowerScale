# T1 — Общие примитивы для способностей Терона

**Статус:** ~СДЕЛАНО~, 2026-11-25 — код, моки и тесты T1 готовы, ревизии 83–85 опубликованы; ручная проверка и полный прогон `tools/test-full.sh` пройдены.
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — DTO/парсеры/валидация/редакторы, рантайм scope-Стойкости, карточка и миграция ревизии space 13.
**Опираться на:** ~PHP~ (DTO и парсеры грантов/эффектов, расчёт урона — контракт), ~МОК~ (форма карточек и редакторов), ~НЕ ОСНОВА~ (тестовые расы `arilet`/`liten`/`truul`).

Канон: [`teron-concept.md`](teron-concept.md) §8, [§3](teron-concept.md) и [§7](teron-concept.md), [`teron-roadmap.md`](teron-roadmap.md) T1. Предыдущие шаги: [`teron-plan-01-tree-and-fea.md`](teron-plan-01-tree-and-fea.md) — закрыт; [`state-model-plan-01-universal-states.md`](state-model-plan-01-universal-states.md) — модель состояний реализована, ревизия 81.

## 1. Цель и границы

Сделать примитивы, из которых T2–T4 собираются без частных веток:

1. `groups?: string[]` на `DamageTypeSpec` — классы типов урона, объявленные в самих карточках типов (`poison` для ядов).
2. `damage_type_codes` + `damage_type_groups` на `characteristic_modify` — грант и state-эффект. Scope по конкретным кодам и по группам типов урона.
3. `check_codes` на `StateEffect.characteristic_modify` — уже есть у гранта, добавляется в эффект.
4. **Рантайм damage-scope для Стойкости (Q49).** Модификатор `characteristic_modify` с непустым damage-scope не попадает в плоскую характеристику листа, а прибавляется к Стойкости в момент деления урона, когда тип урона известен.
5. Карточка «Стойкость к яду» — 2 ОС за уровень, +3 к Стойкости за уровень, `source_code: 'perfection'`, доступна Фэадору с пределом `x = 1`, scope `damage_type_groups: ['poison']`.

**Периодические способности в T1 не входят.** `periodic_damage_modify` отвергнут (Q38); вместо него используется уже реализованный в модели состояний `state_modify` — см. §3.4 плана состояний. T1 не создаёт новый примитив для периода/кровотечения.

**В шаг не входит:** карточки Транса, Древесной плоти, Кожи и доспеха, применение `check_codes` в PHP-проверках (открытый пробел Q52), публикация ревизии без подтверждения пользователя, полный гейт без явной просьбы.

## 2. Решения пользователя

### Q30–Q35 (приняты после T0)

- **Q30.** Всё делается в PHP+real; мок-проверка одна задачу не закрывает.
- **Q31.** T1 не трогает Game-рантайм: только форма/парсер/редактор. **Пересмотрено Q49** — рантайм добавляется, но только для damage-scope Стойкости; T2/T3 по-прежнему не трогаются.
- **Q32.** `periodic_damage_modify` — **отменён** (Q38), в реализации не участвует.
- **Q33.** Яд может иметь произвольное число типов. Стойкость к яду действует на **все** яды; перечислять `poison-1/2/3` в карточке нельзя — нужна groups-адресация.
- **Q34.** T1 остаётся одним шагом, без дробления на T1a/T1b.
- **Q35.** T0 закрыт, статусы переведены в `~СДЕЛАНО~`/`DONE`.

### Q36–Q38

- **Q36. Группы типов урона.** `groups?: string[]` в `DamageTypeSpec` (PHP и TS) и `damage_type_groups?: string[]` в scope гранта/эффекта. `damage_type_codes` — явные коды, `damage_type_groups` — классы из карточек типов урона. Пусто/отсутствует — scope нет, модификатор постоянный. В ревизии space 13 группы получают четыре ядовых типа: `poison-1`, `poison-2`, `poison-3`, духовный яд 1 типа.
- **Q37. «Стойкость к яду»: цена и предел (уточнено ревизией 84).** Цена 2 ОС/уровень, эффект +3 к Стойкости за уровень, `source_code: 'perfection'`, грант на `endurance` со scope `damage_type_groups: ['poison']`, не автоматическая, доступна Фэадору с пределом `x = 1` (один уровень за 2 ОС даёт +3). Искусственный потолок 3 из спеки карточки снят; доступность и предел покупки задаются ссылкой расы/вида (`RaceAbilityRef`). Расовый потолок 3 из Q27 действует только на покупки за ОС в «Основе», как и для остальных расовых способностей.
- **Q38. `periodic_damage_modify` по типу урона — ОТВЕРГНУТО.** Тип урона — не та ось: файерболт и «Горение» имеют один `fire`, но Транс не должен гасить Горение. Адресовать надо состояние. Проблема закрыта рефакторингом состояний: `state_modify` меняет `period`/`damage` конкретной карточки состояния.

### Q49–Q53 (приняты 2026-11-25, после рефакторинга состояний)

- **Q49.** T1 = форма **+ рантайм damage-scope Стойкости**. Иначе карточка «Стойкость к яду» покупается, но в бою ничего не даёт, и ручная проверка шага это сразу покажет.
- **Q50. Стойкость ≠ Сопротивление.** `resistance` вычитается из урона до расчёта; `characteristic_modify` на `endurance` увеличивает Стойкость, на которую делятся повреждения при высчитывании истощения. Это принципиально разные механики: оставляем `characteristic_modify` на `endurance`. Грант `resistance` и «Сопротивление холоду» не трогаются.
- **Q51. ×2 и ÷2, а не «размер».** У периода яда и прироста крови нет размерного значения — это плоские числа. Механизм: умножение периода тиков яда на 2 и деление на 2 прироста крови от тиков ран. Новый узел `power`, изменение семантики `per_unit` и «−1 размер» в контенте не нужны. Масштабирование по стадиям Транса — через уже описанный в модели `per_unit` (сырое значение строки состояния); точная форма операции фиксируется в плане T2.
- **Q52.** Пробелы модели состояний вынесены в соседнюю сессию на **исследование** (промт выдан в чате 2026-11-25). T1 их не чинит; план T2 пишется после ответа. При этом T1 добавляет `check_codes` на state-эффект, но PHP-проверки его пока не читают — это известный открытый пробел, а не ожидаемый эффект T1. В `state-model-plan-02` закрыты G1, G3 и G2a (PHP): проверки читают `stateFields`, scoped `check_advantage` работает. Открыты G2b (`check_codes` у `characteristic_modify` после T1), TS-паритет и `checkScopes` грантов.
- **Q53.** Кровотечение адресуется на состояние **`blood-loss`** (а не на `wound`): цепочка `damage` вешается на цель `state_add`. За единицу модификатора — деление на 2.

## 3. Форма

```jsonc
// DamageTypeSpec карточки яда
{ "groups": ["poison"] }

// Грант «Стойкость к яду»
{
  "type": "characteristic_modify",
  "characteristic_code": "endurance",
  "amount": { "type": "parameter", "per_unit": 3, "parameter_code": "x" },
  "source_code": "perfection",
  "damage_type_groups": ["poison"],
  "permanent": true
}

// State-эффект с проверочным scope (Воля в Трансе, T2)
{
  "type": "characteristic_modify",
  "characteristic_code": "willpower",
  "amount": 3,
  "per_unit": true,
  "check_codes": ["pain", "emotion", "desire"]
}
```

Scope-поля — необязательные trailing-поля; старые ревизии читаются без изменений. Пустые массивы равносильны отсутствию scope.

Для следующих шагов форма уже определена моделью состояний (в T1 **не реализуется**):

```jsonc
// Транс: период отравлений ×2 за единицу состояния
{ "type": "state_modify", "target_state_code": "poisoning", "target": "period",
  "operation": "multiply", "value": { "type": "fixed", "value": 2 }, "per_unit": true }

// Древесная плоть: прирост крови ÷2 (грант)
{ "type": "state_modify", "target_state_code": "blood-loss", "target": "damage",
  "operation": "divide", "value": { "type": "fixed", "value": 2 },
  "source_code": "from-woody-flesh", "permanent": true }
```

Запрещены `if (code === 'fea')`, `if (code === 'poison-1')` и любые частные ветки под карточку. Механика читает только форму `spec`. Канон: [`rule-system.md`](rule-system.md), раздел «Спека — конструктор».

## 4. Семантика scope

- `damage_type_codes` — явные коды типов урона; `damage_type_groups` — группы, объявленные в `DamageTypeSpec` самих типов. Совпадение по любому из списков включает модификатор.
- `check_codes` на state-эффекте — только перечисленные проверки; пусто — все.
- **Плоская характеристика листа не должна включать scope-модификаторы.** Иначе «−3 Стойкости против огня» станет «−3 ко всему», а «+3 Воли против боли» — общей +3. Правило действует и на гранты, и на state-эффекты, в PHP и TS:
  - PHP: `CharacterLiveDeltas::grantDeltas`/`equipmentDeltas` уже пропускают гранты с `check_codes`; добавить пропуск по damage-scope; `CharacterStateDeltas::applyEffect` — пропуск по обоим scope.
  - TS: `CharacterEditorService` уже показывает `check_codes`-гранты как «условно»; добавить damage-scope в ту же ветку; `StateRuntimeEffectsService` — не класть scope-эффекты в плоские дельты.
- **Рантайм Стойкости (Q49).** При расчёте деления урона на Стойкость к значению характеристики добавляются все активные scoped-модификаторы, у которых тип урона совпал по коду или группе; несовпавшие игнорируются. Источник — те же гранты и state-эффекты, что и для плоских дельт, с учётом `permanent`, уровня и `per_unit`. `resistance` в этом пути не участвует.
- Все чтения Стойкости для урона должны идти через один резолвер с типом урона: `GameStrikeParticipants::enduranceOf`, `GameStrikeSplits::endurance`, `GameStrikeConsequenceRules::endurance`, spell-пути `GameSpellCastDamage` / `GameSpellChainDamage` / `GameSpellDeviationBurst`. Вызовы без типа урона пересматриваются по месту; новый резолвер не должен создавать второй вычислитель характеристик.
- Валидация публикации: ссылки `damage_type_codes` на живые карточки типов, `damage_type_groups` — на группы, объявленные хотя бы у одного типа; `check_codes` — на живые проверки; несовместимых комбинаций полей нет.

## 5. Карта файлов

### PHP (`www/mifrial/`)

| Файл | Изменение |
| --- | --- |
| `modules/Roleplay/Rule/Dto/Spec/DamageTypeSpec.php` | `groups: array` + геттер (trailing) |
| `modules/Roleplay/Rule/Spec/RootSpecs.php` | парсинг `groups` через `SpecShape::stringList` |
| `modules/Roleplay/Rule/Dto/Spec/Ability/CharacteristicModifyGrant.php` | `damageTypeCodes`, `damageTypeGroups` (trailing) + геттеры |
| `modules/Roleplay/Rule/Spec/AbilityGrants.php` | `stringList` для двух полей |
| `modules/Roleplay/Rule/Dto/Spec/State/CharacteristicModifyEffect.php` | `checkCodes`, `damageTypeCodes`, `damageTypeGroups` + геттеры |
| `modules/Roleplay/Rule/Spec/StateEffects.php` | парсинг трёх новых полей |
| `modules/Roleplay/Character/Service/Sheet/CharacterLiveDeltas.php` | не класть scope-гранты в плоские дельты |
| `modules/Roleplay/Character/Service/Sheet/CharacterStateDeltas.php` | не класть scope-эффекты в плоские дельты |
| `modules/Roleplay/Character/Service/Sheet/Spec/*` (новый резолвер scoped-Стойкости) | сбор активных scoped-модификаторов по типу урона |
| `modules/Roleplay/Game/Service/GameStrikeParticipants.php`, `GameStrikeSplits.php`, `GameStrikeConsequenceRules.php`, spell-пути | передача типа урона и применение scoped-Стойкости |
| `modules/Roleplay/RuleSpace/Service/StateSpecReferences.php`, `RuleRevisionSpecGuard` | валидация новых ссылок и scope |
| `modules/Roleplay/Character/Service/Save/CharacterSaveKeys.php` | если scope-поля добавляются в сохраняемую форму гранта/эффекта — проверить whitelist |
| `tools/rule-migrate-83.php` | **новый**; 80–81 заняты моделью состояний, 82 — проверкой `voice-music` |

### Frontend (`draft-front_1.2ds/`)

| Файл | Изменение |
| --- | --- |
| `src/modules/Roleplay/Rule/Dto/Damage/DamageTypeSpec.ts` | `groups?: string[]` |
| `src/modules/Roleplay/Rule/Service/DamageTypeSpecService.ts` | дефолт и `fromRuleSpec` |
| `src/modules/Roleplay/Rule/Component/Editors/DamageTypeEditor.vue` | поле «Группы типов урона» |
| `src/modules/Roleplay/Rule/Dto/Ability/Grant.ts` | scope-поля на `characteristic_modify` |
| `src/modules/Roleplay/Rule/Dto/State/StateEffect.ts` | `check_codes` + scope-поля |
| `src/modules/Roleplay/Rule/Service/RuleValidationService.ts` | ссылки на типы/группы/проверки |
| `src/modules/Roleplay/Rule/Service/RuleViewLabelService.ts`, `FormatStateEffectsService.ts` | подписи гранта и эффекта |
| `src/modules/Roleplay/Rule/Component/Editors/GrantEditor.vue`, `StateEditor.vue` | мультиселект кодов/групп, `check_codes` |
| `src/modules/Roleplay/Rule/Constant/Ability/GRANT_TYPES.ts` | подпись обновлённого гранта (путь уточнён: `Constant/Ability/`, не `Constant/`) |
| `src/modules/Roleplay/Character/Service/CharacterEditorService.ts` | damage-scope в ветку «условно» рядом с `check_codes` |
| `src/modules/Roleplay/Character/Service/StateRuntimeEffectsService.ts` | scope-эффекты не идут в плоские дельты |
| `src/modules/Roleplay/Rule/Mock/mockRules.ts`, `mockRuleImport.ts` | `groups` и `target_state_code` у ядов, карточка «Стойкость к яду», ссылка у `feador` |

Манифест `config/ability-spec-manifest.json` **не трогается**: поля лежат внутри гранта/эффекта/спеки damage_type, а не на верхнем уровне ability spec; `composer manifest-check` остаётся в силе.

## 6. Порядок работ

1. PHP DTO + парсеры (обратная совместимость: все новые поля trailing, `stringList` для отсутствующего ключа даёт `[]`).
2. PHP: убрать scope-модификаторы из плоских дельт; добавить резолвер scoped-Стойкости и подключить его ко всем читателям Стойкости для урона.
3. TS: DTO + дефолты + валидация + подписи + редакторы + «условный» показ scope.
4. Моки, карточка, ссылка `feador`, точечные тесты; `composer stan`, `composer test:unit`, `composer cs-check`, затронутые vitest, `vue-tsc`, lint.
5. `tools/rule-migrate-83.php`: `groups` на четырёх ядах, карточка «Стойкость к яду», ссылка у `feador`.
6. `tools/rule-migrate-84.php`: цена и эффект «Стойкости к яду» (2 ОС / +3, предел `x = 1`), `target_state_code` у карточек ядов.
7. `tools/rule-migrate-85.php`: источник «Стойкости к яду» → `perfection`, параметр `delay` у `poisoning`. Публикация — только после подтверждения пользователя.
6. Обновить карты/индексы (`composer maps`), журналы плана и роадмапа.

## 7. Критерии готовности

- Старые ревизии (76–81) читаются без ошибок: новые поля необязательны.
- `damage_type_codes`/`damage_type_groups` парсятся и валидируются в PHP и TS, задаются в редакторе; `groups: ['poison']` у всех четырёх ядовых типов.
- `check_codes` на state-эффекте `characteristic_modify` парсится и подписывается; применение в PHP-проверках остаётся открытым пробелом Q52 и в T1 не обещается.
- Scope-модификаторы не влияют на плоскую характеристику листа ни в PHP, ни в TS.
- Стойкость при делении урона растёт/падает от scoped-модификаторов при совпадении кода или группы; при несовпадении — нет; `resistance` не затронут.
- Карточка «Стойкость к яду» доступна Фэадору с пределом `x = 1`, стоит 2 ОС за уровень и даёт +3 к Стойкости, источник `perfection`, покрывает все яды через группу; ревизии 84–85 опубликованы: источник переведён на совершенство, у отравления появился `delay`.
- Карточки ядов явно ссылаются на состояние отравления (`target_state_code: poisoning`); группа `poison` остаётся классом урона для scope сопротивления.
- `periodic_damage_modify` в коде и контенте отсутствует; периодика — через `state_modify` модели состояний.
- Полный гейт `tools/test-full.sh` — только по явной просьбе пользователя.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-11-22 | План открыт после закрытия T0; зафиксированы Q30–Q35 и вопросы Q36–Q38. |
| 2026-11-22 | Q36 принят: `groups` на DamageTypeSpec + `damage_type_groups`. Q37: убрать потолок x=3 у стойкости к яду. Q38 отвергнут: примитив периодического урона нельзя адресовать типом урона — нужна модель по состоянию. |
| 2026-11-25 | План переписан после рефакторинга состояний (ревизия 81, коммит `75c42da1`): `periodic_damage_modify` убран, периодика — через уже реализованный `state_modify`; миграция перенумерована 80→82; путь `GRANT_TYPES.ts` уточнён. |
| 2026-11-25 | Q49: T1 = форма + рантайм damage-scope Стойкости. Q50: endurance ≠ resistance — resistance вычитается до урона, endurance делит повреждения для истощения; оставляем `characteristic_modify`. Q51: период/кровь — плоские числа, операция ×2/÷2 без «размера» и без `power`; Q53: цель кровотечения — `blood-loss`. Q52: пробелы модели вынесены в соседнюю сессию на исследование. |
| 2026-11-25 | T1 реализован в коде: `groups` на `DamageTypeSpec`; `damage_type_codes`/`damage_type_groups` на гранте и state-эффекте; `check_codes` на state-эффекте; scope-модификаторы не попадают в плоские дельты, гранты/предметы лежат в `sheet.damageScopes`, state-часть читается из `stateFields`; `CharacterDamageScopes::delta` подключён к делению урона (удар, тики, заклинания); PHP-валидация ссылок и групп, TS DTO/валидация/подписи/редакторы; в моках группы `poison`, карточка «Стойкость к яду» и ссылка у `feador`. Тесты: PHP 7 новых, TS 148 в затронутых наборах. Ревизия 83 опубликована: группы `poison` у четырёх ядовых типов, `feador` получил ссылку, карточка `poison-resistance` размещена в `abilities-innate-individual`. Осталась ручная проверка и полный гейт по согласованию. |
| 2026-11-25 | Ревизия 84: «Стойкость к яду» — 2 ОС за уровень и +3 к Стойкости, предел Фэадора `x = 1`; карточки `poison-scorpion` и `poison-viper` получили `target_state_code: poisoning`. В боевой карточке PHP-режим теперь накладывает «Отравление» через `addState` с параметрами (сила, тип урона, периодичность, затухание); в попапе характеристики условные вклады показываются блоком «Опционально» (`CharacterScopeLabel`, `sheet.characteristics[].modifiers[].scope`). |
| 2026-11-25 | Ревизия 85: источник «Стойкости к яду» — `perfection`; в спеке `poisoning` появился параметр `delay` (ходы, дефолт 0) для отложенных ядов. В боевой карточке у яда редактируются интервал, выведение и задержка; PHP-режим сохраняет их через `addState`/`patchState`. Тик DOT идёт до снятия остатка повреждений, поэтому урон отравления больше не переносится в следующий ход; каждый тик пишется в чат (`dot-tick`) вместе с истощением, проверкой Воли и увечьем. |
| 2026-11-25 | Добивка T1 по ручной проверке: `DecayEditor` больше не держит локальную копию и не уходит в рекурсивные обновления; сила и выведение в боевой карточке — компактные размерные поля, интервал и задержка — ограниченные числовые поля с подписью «ходов», блок называется «Активность». Выведение стало абсолютным размерным вычитанием: `{4|1} − {1|0} = {7|0}`, яд снимается при силе `<= 0`; PHP и TS-мок считают одинаково. |
| 2026-11-25 | T1 закрыт: ручная проверка пройдена, полный прогон `tools/test-full.sh` зелёный (phpstan, 2174 бэкенд-теста, 3187 фронтенд-тестов). Починена тестовая сцена «Неуклюжести»: `characteristic_modify` и `check_advantage` ссылались на отсутствующие в составе мира характеристики. |
