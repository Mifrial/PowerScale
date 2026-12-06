# G11 — Энергия родословной

**Статус:** ~ЧАСТИЧНО~, 2026-12-06 — ревизия 121 опубликована; ждёт ручной проверки и полного прогона.
**Реализация:** ~PHP~, ~VUE~, ~МОК~ — новый код каталога `lineage-energy`, тик снятия истощения и проверка Воли при снижении, доступ через `lineage_access`; PHP-миграция.
**Опираться на:** ~PHP~ (`StateSpec`, `StateTicks`, `GameTurnTickStates`, `GameTurnTicks`, `StateWorkingCopy`, `GameStrikeConsequenceWill::forDelta`, `GameStrikeConsequenceStates`, `CharacterActualStateRows`, `CharacterLineageGrants`, `AbilityGrants`, `GameConcomitantActions`, `StateSpecReferences`), ~VUE~ (`StateSpec`, `StateEditor`, `StateTicksEditor`, `StateTickEffectEditor`, `StateCard`, `activeStateEffects`, `ActionStateChoicesService`, `ConcomitantRiderViewService`, `CharacterLineageGrantService`), ~МОК~ (`mockLineageImport.ts`, `mockRuleImport.ts`, `mockRaceImport.ts`), ~НЕ ОСНОВА~ ([AI.md](<../rule/race/draconic/groghaar/[AI] Дракониды/AI.md>) — старая «Энергия родословной»).

## 1. Цель и границы

Сделать «Энергию родословной» ещё одним вариантом бафа Дарграна Блюта: при выборе этого кода в конце каждого хода персонаж теряет 1 истощение. Код обычный, не эксклюзивный: при `x = 1` можно взять только Энергию, при `x = 2` — Энергию и ещё один эффект.

**Входит:**

- код каталога `lineage-energy` без пассивных эффектов, только с тиком;
- `StateSpec.ticks_by_code` и тик `state_remove`;
- карточка «Энергия родословной» за 1 ОС (рабочее имя);
- доступ: базовый `lineage_access` с семью кодами на `dragon-blood`, карточка добавляет `lineage-energy` через `lineage_modify.codes`;
- снятие 1 истощения в конце хода актора (существующий конвейер тиков);
- PHP/TS-паритет, тесты, миграция 121.

**Не входит:**

- отдельный «старт хода» вместо тика конца хода;
- эксклюзивный режим, запрещающий брать другие коды вместе с Энергией;
- лечение, снятие других состояний или ресурсов;
- изменение цен и `x/n/t` кровных черт G10;
- публикация ревизии без dry-run и подтверждения; полный прогон без явной просьбы.

## 2. Исходное состояние

- В каталоге `lineage.effects_by_code` семь кодов; `lineage_access` нигде не выдан, поэтому доступен весь каталог.
- `lineage` имеет `ticks: []`; тики состояний считаются в конце хода актора в `GameTurnTicks`/`GameTurnTickStates`.
- `state_add` умеет только прибавлять; отрицательные значения игнорируются.
- В актуальной ревизии у `exhaustion` заполнен `increase_check_code` (`check-exhaustion`), `check_code` пуст; в TS-моке `mockRules.ts` наоборот — стоит `check_code`. Для PHP-тестов G11 это не блокер, но мок стоит синхронизировать, иначе превью и тесты фронта будут расходиться с сервером.
- Старый текст [AI.md](<../rule/race/draconic/groghaar/[AI] Дракониды/AI.md>): «При воззвании к родословной вместо других бонусов: вы теряете 1 жетон истощения в начале каждого хода».

## 3. Решения

- **Q1. Энергия — обычный код.** Не эксклюзивный режим. `x` — число выбранных эффектов; Энергия занимает одну позицию.
- **Q2. Карточка покупается.** 1 ОС, общая драконидская покупка на `draconids`; без карточки код недоступен.
- **Q3. Доступ через `lineage_access`.** На `dragon-blood` добавляется грант уровня 1 с семью базовыми кодами. Это делает `CharacterLineageAccess.codes` непустым и не ломает существующие семь кодов. Карточка Энергии добавляет `lineage-energy` через `lineage_modify.codes`.
- **Q4. Код только с тиком.** `lineage-energy` живёт в `ticks_by_code`, без записи в `effects_by_code`. Код считается существующим, если он есть в любом из двух каталогов. Сейчас `ticks_by_code` допускает только `state_remove`: остальные тики привязаны к состоянию целиком, а не к выбранному коду; разбор и валидация это фиксируют.
- **Q5. Новый тик `state_remove`.** Снимает значение с целевого состояния, не ниже 0; при отсутствии строки — ничего не делает. Для Энергии: `target_state_code: exhaustion`, `amount: fixed(1)`. Снятие пишется отрицательной `putState`-операцией на сумму не больше текущего итога; отрицательная строка не создаётся.
- **Q6. Время — конец хода актора.** Используется существующий конвейер тиков; для игрока это снятие перед следующим ходом. Отдельный старт хода не вводим. Тик срабатывает и в конце хода активации — автор подтвердил 2026-12-06.
- **Q7. Проверка Воли при снижении — нужна.** Автор подтвердил 2026-12-06. Используем существующий `GameStrikeConsequenceWill::forDelta()`: он уже различает рост и спад и двигает шкалу decline только вниз (`change(false, …)`), а при успехе снимает упадок. Бросок делается только если на персонаже есть строка упадка: без неё снижение истощения ничего не меняет и лишний бросок не нужен.
- **Q8. `ticks_by_code` читается по строке, не по состоянию.** Активные тики кода берутся из `parameters.codes` конкретной строки состояния-источника. У `lineage` одна строка (`flag`/`max`), но правило формы общее; для `aggregation: independent` это надо либо поддержать по строкам, либо запретить валидацией.
- **Q9. Код с одним тиком виден в выборе.** `ActionStateChoicesService` строит опции по объединению `effects_by_code` и `ticks_by_code`; для кода без эффектов подпись собирается из тиков (`state_remove` → «снимает 1 истощение в конце хода»). Редактор состояния получает отдельный редактор тиков по кодам.
- **Q10. Название рабочее.** «Энергия родословной» может быть переименована; чтобы не путать с «Обновлением крови» из G10, предлагаю «Прилив крови» или похожее.
- **Q11. Миграция 121.** От 120, если G10 уже опубликован; иначе — от фактической головы.

## 4. Схема

### 4.1 `ticks_by_code`

```ts
// StateSpec
ticks: StateTickEffect[];
ticks_by_code?: Record<string, StateTickEffect[]>;
```

Правила:

- ключи — непустые коды без повторов;
- значения — непустые списки тиков;
- код может быть в `effects_by_code`, в `ticks_by_code` или в обоих;
- код без эффектов и без тиков не существует;
- выбор кодов (`assertCodes`, UI) проверяет объединение каталогов;
- тики берутся по выбранному коду из `parameters.codes` каждой строки, а не один раз на состояние;
- `state_remove` в `ticks_by_code` не превращает код в «эффект»: активные `effects` остаются только из `effects_by_code`.

### 4.2 Тик `state_remove`

```ts
{
  type: 'state_remove';
  target_state_code: string;
  amount: ScalarFormula;
  per_unit?: boolean;
}
```

Поведение:

- вычислить `amount` в контексте строки состояния-источника;
- если `per_unit` — умножить на величину строки источника;
- снять сумму с целевого состояния, не ниже 0;
- если целевого состояния нет — ничего не делать;
- не создавать отрицательную строку;
- для числового состояния с `aggregation: sum` писать `putState` с отрицательным значением, равным `min(amount, текущий итог)`; альтернатива — `patchState` с абсолютным значением, если итог уже посчитан;
- снижение истощения проводит проверку Воли через `forDelta()`; операции decline добавляются после операции снятия.

### 4.3 Каталог `lineage`

```ts
{
  ticks_by_code: {
    'lineage-energy': [{
      type: 'state_remove',
      target_state_code: 'exhaustion',
      amount: { type: 'fixed', value: 1 },
      per_unit: false,
    }],
  },
}
```

### 4.4 Доступ

```ts
// dragon-blood, grants уровня 1
{
  type: 'lineage_access',
  codes: [
    'lineage-resistance',
    'lineage-defense',
    'lineage-dexterity',
    'lineage-perception',
    'lineage-strength',
    'lineage-endurance',
    'lineage-magic',
  ],
  permanent: true,
}
```

```ts
// карточка «Энергия родословной»
{ type: 'lineage_modify', codes: ['lineage-energy'], permanent: true }
```

## 5. Изменения по слоям

### 5.1 PHP

- `StateSpec` — поле `ticksByCode`, геттер; `RootSpecs::state()` читает `ticks_by_code`; конструктор получает поле в конец списка, чтобы не ломать существующие вызовы.
- `StateTicks` — `byCode()` и helper активных тиков по выбранным кодам; в каталоге допускается только `state_remove`.
- `StateRemoveTick` — DTO и разбор `StateTicks::one()`.
- `StateTickGraph` — учесть `ticks_by_code` и `state_remove`: сейчас рёбра строятся только по `ticks` и только для `state_add`/`state_raise`/`state_check`. Без этого порядок «снять истощение» может оказаться произвольным относительно других тиков; добавить цель `state_remove` и ссылки формул `amount`. То же в TS `StateTickGraphService`.
- `GameTurnTickStates::buildState()` — ветка `StateRemoveTick`; активные тики собираются по каждой строке из `parameters.codes`, а не один раз на код состояния. Возвращаемый отчёт получает отдельный список `decrease` (по образцу `increase`), чтобы `GameTurnTicks` знал, по каким состояниям бросать проверку.
- `GameTurnTicks::build()` — обрабатывает `decrease` через проверку Воли, добавляет броски и операции decline; конструктор получает зависимость проверки (или адаптер над `GameStrikeConsequenceWill`).
- `GameStrikeConsequenceWill::forDelta()` — переиспользовать для снижения: он уже считает `stored + delta`, выбирает исход, двигает decline вниз и снимает упадок при успехе. Нужно прокинуть его в конвейер тиков (`GameStrikeRuleWiring`/`GameStrikeHttpFactory`), а не создавать второй расчёт. Бросок делаем только при наличии строки упадка; иначе `forDelta` вернёт бросок, который ничего не меняет.
- **Текст броска.** `forDelta` не собирает текст «проходит проверку … против Истощения N»; либо переиспользовать форматтер `GameStateIncreaseChecks`, либо собрать строку в `GameTurnTicks` по `roll['label']`.
- `GameConcomitantActions::assertCodes()` — код разрешён, если есть в `effects_by_code` **или** `ticks_by_code`.
- `CharacterActualStateRows::assertCodes()` — вторая проверка каталога при записи `lineage`: сейчас смотрит только `effects_by_code` и отклонит `lineage-energy`. Объединить каталоги и здесь, иначе выбор Энергии не сохранится.
- `StateSpecReferences` — проверка `ticks_by_code`: ключи, непустые списки, целевые состояния `state_remove`, отсутствие кода без эффектов и тиков.
- `CharacterActualStateRows` — отрицательная `putState`-операция не должна уводить числовое состояние ниже 0; для истощения достаточно `min(amount, total)` в тике, но запись тоже стоит защитить.

### 5.2 VUE

- `StateSpec` — `ticks_by_code`.
- `StateEditor.vue` — новый `StateTicksByCodeEditor.vue` по образцу `StateEffectsByCodeEditor.vue` (ключ кода + вложенный `StateTicksEditor`), а не правка общего списка `ticks`.
- `StateTicksEditor`/`StateTickEffectEditor` — тип `state_remove`, поля `target_state_code`, `amount`, `per_unit`, подпись и создание по умолчанию.
- `StateCard.vue` — показ `ticks_by_code` рядом с `effects_by_code`; `tickLabel` получает ветку `state_remove` («Снимает N с…»). Логику подписи лучше вынести в общий форматтер, иначе её продублируют карточка, выбор кода и чат.
- `activeStateEffects`/`StateTicks` helper — активные тики по выбранным кодам строки.
- `ActionStateChoicesService` — опции из объединения `effects_by_code` и `ticks_by_code`; для кода без эффектов подпись из тиков, иначе код не виден в выборе.
- `ConcomitantRiderViewService` — подпись выбранного кода из тиков, если `effects_by_code` пуст.
- `CharacterLineageGrantService` — базовый доступ уже поддержан; проверить, что `lineage-energy` не доступен без карточки.
- `RuleValidationService` — `ticks_by_code`, `state_remove`, объединение каталогов, `target_state_code` существует.

### 5.3 Контент и миграция

- `rule-migrate-121.php`:
  - `lineage.ticks_by_code['lineage-energy']`;
  - `dragon-blood.grants` с `lineage_access` на семь кодов;
  - карточка `blood-energy` (код рабочий) за 1 ОС с `lineage_modify.codes`;
  - покупка на `draconids`.
- Моки повторяют срез.

## 6. Файлы

| Слой | Файл | Изменение |
| --- | --- | --- |
| PHP | `Rule/Dto/Spec/StateSpec.php` | `ticksByCode` |
| PHP | `Rule/Spec/RootSpecs.php` | разбор `ticks_by_code` |
| PHP | `Rule/Spec/StateTicks.php` | `byCode`, `state_remove` |
| PHP | `Rule/Dto/Spec/State/StateRemoveTick.php` | новый DTO |
| PHP | `Rule/Service/StateTickGraph.php` | `ticks_by_code`, цель `state_remove` |
| PHP | `Game/Service/GameTurnTickStates.php` | ветка `state_remove`, сбор тиков по строке, отчёт `decrease` |
| PHP | `Game/Service/GameTurnTicks.php` | проверка Воли по `decrease` |
| PHP | `Game/Service/GameStrikeConsequenceWill.php` | переиспользование `forDelta()` для снижения |
| PHP | `Game/Service/GameStrikeRuleWiring.php`, `GameStrikeHttpFactory.php` | передать проверку Воли в тики |
| PHP | `Game/Service/GameConcomitantActions.php` | объединение каталогов |
| PHP | `RuleSpace/Service/StateSpecReferences.php` | проверки |
| PHP | `tools/rule-migrate-121.php` | миграция |
| TS | `Rule/Dto/State/StateSpec.ts` | `ticks_by_code` |
| TS | `Rule/Dto/State/StateTickEffect.ts` | `state_remove` |
| TS | `Rule/Service/StateTickGraphService.ts` | `ticks_by_code`, цель `state_remove` |
| TS | `Rule/Component/Editors/State/StateTicksByCodeEditor.vue` | новый редактор |
| TS | `Rule/Component/Editors/StateEditor.vue` | подключение редактора |
| TS | `Rule/Component/Editors/State/StateTicksEditor.vue`, `StateTickEffectEditor.vue` | `state_remove` |
| TS | `Rule/Component/Cards/StateCard.vue` | показ тиков по кодам |
| TS | `Rule/Service/RuleValidationService.ts` | проверки |
| TS | `Character/Utils/State/activeStateTicks.ts` | активные тики |
| TS | `Game/Service/ActionStateChoicesService.ts` | коды и подписи из тиков |
| TS | `Game/Service/ConcomitantRiderViewService.ts` | подписи |
| МОК | `Rule/Mock/mockLineageImport.ts` | `ticks_by_code`, доступ |
| МОК | `Rule/Mock/mockRuleImport.ts` | карточка Энергии |

## 7. Тесты

- **PHP unit.** Разбор `ticks_by_code` и `state_remove`; активные тики берутся только для выбранных кодов; `state_remove` уменьшает истощение, не уходит ниже 0, не создаёт строку при отсутствии; `forDelta(-1)` при наличии упадка снимает/понижает его, без упадка броска нет; граф тиков видит `ticks_by_code` и цель `state_remove`.
- **PHP MySQL.** Активация `dragon-blood` с `lineage-energy` снимает 1 истощение в конце хода; без кода — не снимает; при истощении 0 — ничего не происходит; при упадке — проверка Воли идёт в чат и может снять упадок.
- **Доступ.** Без карточки Энергии код недоступен; с карточкой — доступен; семь базовых кодов доступны всем драконидам.
- **Фронт.** `RuleValidationService` ловит пустой `ticks_by_code`, неизвестный `target_state_code`, код без эффектов и тиков; `ActionStateChoicesService` показывает Энергию только при доступе и подписывает её по тику; `StateCard` показывает тик кода.
- **Документация.** `composer maps`, `composer docs-check`.

## 8. Гейт шага

- Энергия видна в выборе Дарграна Блюта только после покупки;
- при `x = 1` можно выбрать Энергию или другой эффект, при `x = 2` — Энергию и ещё один;
- истощение снимается на 1 в конце хода, не уходит в минус;
- PHP dry-run миграции 121 чистый;
- затронутые vitest, `vue-tsc`, lint зелёные;
- `composer stan` + `composer test:unit` зелёные;
- `composer maps`/`docs-check` зелёные;
- полный прогон — только после ручной проверки и по явной просьбе.

## 9. Открытые вопросы

- Финальное имя карточки и кода: «Энергия родословной» / «Прилив крови»; см. таблицу имён в G10.
- Показывать ли тик Энергии в разборе броска или только в карточке состояния; по умолчанию — только карточка и чат тика.

## Журнал

| Дата | Изменение |
| --- | --- |
| 2026-12-06 | План написан. Автор подтвердил: Энергия — обычный вариант бафа, не эксклюзив; при `x = 1` можно взять только её, при `x = 2` — вместе с другим эффектом. Доступ решено закрыть базовым `lineage_access` на `dragon-blood` и карточкой с `lineage_modify.codes`. Снятие истощения — тик в конце хода актора. |
| 2026-12-06 | Перепроверка: проверка Воли при снижении подтверждена автором; используем существующий `GameStrikeConsequenceWill::forDelta()` и прокидываем его в конвейер тиков. Уточнено, что `ticks_by_code` читается по строке из `parameters.codes`, а коды без эффектов должны попадать в выбор и подписи через тики. Добавлены `StateTicksByCodeEditor.vue`, ветка `state_remove` в редакторах и показ тиков в карточке — это расширяет объём G11 по сравнению с первой версией плана. |
| 2026-12-06 | Реализовано. PHP: `StateSpec.ticksByCode`, `StateTicks::byCode()` (только `state_remove`), `StateRemoveTick`, граф и валидация учитывают каталог; `GameTurnTickStates` снимает истощение по выбранному коду и отдаёт `decrease`; `GameTurnTicks` при спаде зовёт `GameStrikeConsequenceWill::forDelta()` и только при наличии строки упадка. Доступ: базовый `lineage_access` на `dragon-blood`, карточка `blood-energy` добавляет `lineage-energy`. TS: схема, граф, редактор `StateTicksByCodeEditor`, `state_remove` в редакторах, карточка, валидация, подписи в выборе и сопутствующих действиях. Миграция 121 от 120 — dry-run чистый. Тесты: PHP 1784, Character+Rule+Game vitest 335 файлов / 2595. |
| 2026-12-06 | **Ревизия 121 опубликована** (858 правил): `lineage.ticks_by_code['lineage-energy']`, базовый `lineage_access` на `dragon-blood`, карточка `blood-energy` в `abilities-innate-individual` (3229) и покупках `draconids`. G11 ждёт ручной проверки и полного прогона. |
