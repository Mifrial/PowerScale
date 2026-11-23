# T1 — Общие примитивы для способностей Терона

**Статус:** ~ПЛАН~ — план открыт 2026-11-22 после закрытия T0. Q36 принят; Q37 уточнён (без потолка 3); Q38 отвергнут и пересматривается.
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — DTO/парсеры/валидация и редактор; новая карточка публикуется ревизией в space 13.
**Опираться на:** ~PHP~ (DTO и парсеры грантов/эффектов — контракт), ~МОК~ (форма карточек и редакторов), ~НЕ ОСНОВА~ (тестовые расы `arilet`/`liten`/`truul`).

Канон: [`teron-concept.md`](teron-concept.md) §8, [§3](teron-concept.md) и [§7](teron-concept.md), [`teron-roadmap.md`](teron-roadmap.md) T1. Предыдущий шаг: [`teron-plan-01-tree-and-fea.md`](teron-plan-01-tree-and-fea.md) — закрыт.

## 1. Цель и границы

Сделать три общих примитива и одну карточку, чтобы T2–T4 можно было собирать из спеки без частных веток:

1. `damage_type_codes` + `damage_type_groups` на `characteristic_modify` — грант и state-эффект; scope по конкретным типам урона и по группам типов.
2. `check_codes` на `StateEffect.characteristic_modify` (в гранте поле уже есть).
3. `periodic_damage_modify` — один примитив с `size_delta`, применимый и как грант, и как `per_unit`-эффект состояния.
4. Карточка «Стойкость к яду» с scope на **все** яды через группу.

**В шаг не входит:** применение scope в Game-рантайме (урон, состояние, проверки), T2 «Транс», T3 «Древесная плоть», T4 «Кожа и доспех». T1 готовит форму, парсер, валидацию, подписи и редактор; эффект в бою появляется в шагах, которые вводят саму черту.

## 2. Решения пользователя (Q30–Q35)

- **Q30.** Всё делается в PHP+real; мок-проверка одна задачу не закрывает.
- **Q31.** T1 не трогает Game-рантайм: только форма/парсер/редактор. Проброс `damage_type_codes`/`damage_type_groups` в расчёт урона и состояний — в T3 (огонь) и в карточке яда.
- **Q32.** Примитив периодического урона называется `periodic_damage_modify`, один на грант и state-эффект.
- **Q33.** Яд может иметь произвольное число типов. Стойкость к яду даёт повышенную Стойкость **ко всем** ядам; перечислять `poison-1/2/3` в карточке нельзя — нужна groups-адресация.
- **Q34.** T1 остаётся одним шагом, без дробления на T1a/T1b.
- **Q35.** T0 закрыт сейчас; статусы переведены в `~СДЕЛАНО~`/`DONE`.

## 3. Решения и открытые вопросы (Q36–Q38)

> Разделы 1.3, 4, 5 и 7 в части `periodic_damage_modify` отражают **отвергнутую** форму Q38 и будут переписаны после пересмотра модели.

**Q36. Группы типов урона.** Предлагается добавить `groups?: string[]` в `DamageTypeSpec` (PHP и TS) и `damage_type_groups?: string[]` в scope гранта/эффекта:

- `damage_type_codes` — явные коды (`fire`, `poison-2`);
- `damage_type_groups` — классы (`poison`), объявленные в spec самих карточек типов урона;
- пусто/отсутствует — scope нет, модификатор постоянный;
- в ревизии space 13 группы получают `poison-1`, `poison-2`, `poison-3`, `spirit-1`; новые яды будут просто помечаться `groups: ['poison']` без правки кода и без правки карточки стойкости.

Альтернативы: булево `is_poison` (одноцелевое, не расширяется на другие классы) или явный список кодов (противоречит Q33). Рекомендуется `groups`.

**Q37. Карточка «Стойкость к яду» → убрать потолок 3.** Пользователь указал: «зачем x ограничивать — появится раса со Стойкостью к ядам 6 и переделывать потом». Принято: цена 1 ОС/уровень, `source_code: 'innate'`, грант на `endurance` с `damage_type_groups: ['poison']`; искусственный потолок 3 снимается. Точная форма максимума (из спеки карточки, без расового капа) уточняется.

**Q38. `periodic_damage_modify` по типу урона — ОТВЕРГНУТО.** Пользователь указал: тип урона — не та ось. Файерболт и состояние «Горение» имеют один тип урона `fire`, но транс не должен гасить Горение. Транс увеличивает **период для любых ядов** и уменьшает **урон от кровотечения на размер**. Нужна новая модель, адресующая состояние/периодический эффект, а не damage type. Пересмотр — в работе.

**Дополнительно (не question):** в [`teron-concept-03-woody-flesh.md`](teron-concept-03-woody-flesh.md) написано `characteristic_code = stability`, но в реальном каталоге «Стойкость» — `endurance`, а `willpower` — «Воля». При реализации карточек T3/T2 брать реальные коды; концепт поправить точечной правкой.

## 4. Форма без привязки к кодам

```jsonc
// грант на ability (characteristic_modify)
{
  "type": "characteristic_modify",
  "characteristic_code": "endurance",
  "amount": { "type": "fixed", "value": 3 },
  "source_code": "innate",
  "damage_type_groups": ["poison"],
  "permanent": true
}

// state-эффект (characteristic_modify)
{
  "type": "characteristic_modify",
  "characteristic_code": "willpower",
  "amount": 3,
  "per_unit": true,
  "check_codes": ["pain", "emotion", "desire"]
}

// новый примитив — грант
{
  "type": "periodic_damage_modify",
  "size_delta": -1,
  "damage_type_codes": [],
  "damage_type_groups": ["poison"],
  "permanent": true
}

// новый примитив — state-эффект
{
  "type": "periodic_damage_modify",
  "size_delta": -1,
  "per_unit": true,
  "damage_type_groups": ["poison"]
}
```

Запрещены `if (code === 'fea')`, `if (code === 'poison-1')` и любые частные ветки. Механика читает только форму. Канон: [`rule-system.md`](rule-system.md), раздел «Спека — конструктор».

## 5. Карта файлов

### PHP (`www/mifrial/`)

| Файл | Изменение |
| --- | --- |
| `modules/Roleplay/Rule/Dto/Spec/DamageTypeSpec.php` | необязательные `groups: array` + геттер |
| `modules/Roleplay/Rule/Spec/RootSpecs.php` | парсинг `groups` (`SpecShape::stringList`) |
| `modules/Roleplay/Rule/Dto/Spec/Ability/CharacteristicModifyGrant.php` | `damageTypeCodes`, `damageTypeGroups` (необязательные, trailing) + геттеры |
| `modules/Roleplay/Rule/Spec/AbilityGrants.php` | `stringList` для двух полей; новый `periodic_damage_modify` |
| `modules/Roleplay/Rule/Dto/Spec/Ability/PeriodicDamageModifyGrant.php` | **новый** DTO гранта |
| `modules/Roleplay/Rule/Dto/Spec/State/CharacteristicModifyEffect.php` | `checkCodes`, `damageTypeCodes`, `damageTypeGroups` + геттеры |
| `modules/Roleplay/Rule/Dto/Spec/State/PeriodicDamageModifyEffect.php` | **новый** DTO эффекта |
| `modules/Roleplay/Rule/Spec/StateEffects.php` | парсинг новых полей и нового эффекта |
| `modules/Roleplay/RuleSpace/tests/RuleRevisionSpecGuardTest.php` | примеры новых форм в тестовых спеках |

### Frontend (`draft-front_1.2ds/`)

| Файл | Изменение |
| --- | --- |
| `src/modules/Roleplay/Rule/Dto/Damage/DamageTypeSpec.ts` | `groups?: string[]` |
| `src/modules/Roleplay/Rule/Service/DamageTypeSpecService.ts` | дефолт и `fromRuleSpec` |
| `src/modules/Roleplay/Rule/Component/Editors/DamageTypeEditor.vue` | поле «Группы типов урона» |
| `src/modules/Roleplay/Rule/Dto/Ability/Grant.ts` | поля scope + новый grant type |
| `src/modules/Roleplay/Rule/Dto/State/StateEffect.ts` | поля scope + новый effect type |
| `src/modules/Roleplay/Rule/Service/RuleValidationService.ts` | ссылки на damage_type по кодам и группам, валидация `size_delta` |
| `src/modules/Roleplay/Rule/Service/RuleViewLabelService.ts` | подписи гранта |
| `src/modules/Roleplay/Rule/Service/FormatStateEffectsService.ts` | подпись эффекта |
| `src/modules/Roleplay/Rule/Component/Editors/GrantEditor.vue` | мультиселект групп/кодов, `size_delta` |
| `src/modules/Roleplay/Rule/Component/Editors/StateEditor.vue` | то же для state-эффекта |
| `src/modules/Roleplay/Rule/Mock/mockRules.ts` / `mockRuleImport.ts` | `groups` на ядах, карточка «Стойкость к яду» |
| `src/modules/Roleplay/Rule/Constant/GRANT_TYPES.ts` | подпись нового гранта |

Манифест `config/ability-spec-manifest.json` **не трогается**: поля лежат внутри гранта/эффекта/спеки damage_type, а не на верхнем уровне ability spec; `composer manifest-check` остаётся в силе.

## 6. Порядок работ

1. Подтвердить Q36–Q38; при необходимости скорректировать план.
2. PHP DTO + парсеры (обратная совместимость: все новые аргументы trailing и необязательные, `stringList` для отсутствующего ключа даёт `[]`).
3. TS DTO + дефолты + валидация + подписи + редакторы.
4. Моки и точечные тесты; прогнать `composer stan`, `composer test:unit`, `composer cs-check`, `npx vitest run <затронутые файлы>`, `npx vue-tsc --noEmit`.
5. Подготовить `tools/rule-migrate-80.php`: группы на ядах + новая карточка; dry-run, показать отчёт; публикация `--commit` — только после явного подтверждения пользователя.
6. Обновить карты/индексы (`composer maps`) и журналы плана/роадмапа.

## 7. Критерии готовности

- Старые ревизии (76–79) читаются без ошибок: новые поля необязательны.
- `damage_type_codes` и `damage_type_groups` парсятся в PHP и TS, попадают в подписи и валидацию; editor даёт их задать.
- `periodic_damage_modify` доступен как грант и как state-эффект, с одним и тем же полем `size_delta`.
- Карточка «Стойкость к яду» покрывает все яды через группу и доступна Фэадору; новая ревизия space 13 опубликована после подтверждения.
- Полный гейт `tools/test-full.sh` — только по явной просьбе пользователя.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-11-22 | План открыт после закрытия T0; зафиксированы решения Q30–Q35 и открытые вопросы Q36–Q38. |
| 2026-11-22 | Q36 принят: `groups` на DamageTypeSpec + `damage_type_groups`. Q37: убрать потолок x=3 у стойкости к яду. Q38 отвергнут: примитив периодического урона нельзя адресовать типом урона — нужна модель по состоянию. |
