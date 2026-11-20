# План Character 14 — одна точка сборки и пересчёта листа

**Статус:** ~ПЛАН~

**Реализация:** ~PHP~ (`Character` — основная правка в сборке листа; `Game` — удаление
`mergeRuntime()` из путей чтения и перевода). ~VUE~ и ~МОК~ в этот шаг не входят:
правки диалогов перевода и читаемых строк — отдельный заход в рамках плана 49.

**Опираться на:** ~PHP~ ([`character-system.md`](character-system.md) — «PHP-истина листа»
и NPC-документ; [`character-roadmap.md`](character-roadmap.md) — раздел «Кто что считает»;
[`game-plan-49-mass-npc-translate.md`](game-plan-49-mass-npc-translate.md) §13.4 — симптом,
не источник расчёта), [`php-coding-standards.md`](php-coding-standards.md).

Существующая реализация Vue (`CharacterMigrationService`, `characterBuildService`) и
мок-фикстуры NPC — `~НЕ ОСНОВА~`: они нужны для editor draft и демо, но не задают
серверный расчёт листа и не являются причиной расхождения.

**Родитель:** [`character-roadmap.md`](character-roadmap.md), шаг C14.
**Связанный симптом:** [`game-plan-49-mass-npc-translate.md`](game-plan-49-mass-npc-translate.md),
Вторец на ревизии 50 при игровой 74.

## Проблема

Алгоритм расчёта листа на бэке один — `CharacterSheetLive::compute()`. Разные
результаты возникают не из-за разных формул, а из-за того, что **каждый вызывающий
сам решает, в каком виде передать документ в compute и когда в него влить
runtime-ключи**. Таблица описывает текущее состояние — до правки C14.

| Точка | Вход compute | Относительно `states` | Результат |
| --- | --- | --- | --- |
| `CharacterSave::builtUpdate()` → `assembly->build()` | choices + свежий sheet из `buildSheet()`, затем `fromDocument()`; `previousSheet` передан | до переноса | строки состояний в снимке отсутствуют, штрафы не считаются |
| `CharacterSave::validate()` → `assembly->build()` | тот же путь, но `previousSheet` нет | ключей нет | то же: проверка не видит состояния |
| `CharacterMigration::build()` → `assembly->build()` | тот же путь, `previousSheet` передан | до переноса | то же |
| `CharacterSheetEngine::build()` / `remap()` → `assembly->build()` | тот же путь, `previousSheet` передан | до переноса | то же; это путь NPC |
| `GameNpcSheetRefresh::apply()` | `build(...)` + `mergeRuntime()` | ключи после compute | строки есть, числа нет |
| `GameNpcTranslate::remapForRevision()` / `build()` | remap/build + `mergeRuntime()` | второго compute нет | строки есть, числа нет |
| `GameNpcProjection::sheet()` | refresh + compute при оверлеях | после merge | числа зависят от активной сессии |
| `GameCharacterProjection::sheet()` | compute, затем compute из исходного sheet | два прохода | зависит от оверлеев |
| `CharacterActualMutations::applyToDocument()` / `nextSheet()` | `fromDocument` с сохранённым sheet | ключи уже внутри | числа есть |

Отсюда же дрейф Вторца: одинаковые `choices` и `states`, но сохранённый снимок
считан старым порядком (штрафы внутри), а пересобранный — текущим (штрафы
снаружи compute). Строгое сравнение бэка законно помечает такой лист как
`changed` и не пускает его в массовый перевод. Лечить это объяснением в UI —
лечить следствие.

Дополнительный дубль формулы: `GameNpcTranslationDiagnostics::points()` сам
считает `base + CharacteristicNumber::BASE_STEP * size`. В `CharacteristicNumber`
тот же шаг есть внутри `characteristicCompare()` / `characteristicDiffTo()`, но
публичного метода нет. Другой явный дубль — сравнение силы броска в
`GameStrikeDistance`. Вызовы `modify(±BASE_STEP × n)` в `GameSpellFalloff` и
`GameStrikeDistance` — изменение значения, а не перевод в очки; их не трогаем.

## Что уже канон и что не меняем

- `Character ↛ Game` (`character-roadmap.md`, «Кто что считает»). Character не
  импортирует Game и не знает про сессии, бои и оверлеи.
- `character-system.md`: PHP-истина листа — полный пересчёт `Character` Runtime
  при загрузке и мутации; Game использует фасад `ICharacterSheets::compute()` и
  передаёт **обычные массивы** `runtimeSenses` / `runtimeStates`.
- `character-system.md`: NPC использует `npc.version` как authoritative документ;
  runtime-ключ сохранённого снимка — `states` (заряды, отклонение) — переносится
  в пересобранный лист и пишется операциями листа, а не выборами.
- Строгое сравнение `choices` + `sheet` в переводе NPC, правила `kind !== 'ok'`
  и `skipped` не ослабляются.
- Валидатор «≥1 ОД», манифест полей спеки и публикация ревизий не трогаются.

## Цель

Один канонический порядок сборки финального листа:

```text
choices + сохранённый sheet (включая runtime-ключи)
  + переданные вызывающей стороной массивы runtimeSenses/runtimeStates
  → Character: compute → финальный sheet
```

и одна реализация этого порядка внутри Character. Game по-прежнему может
делать предварительный compute, чтобы вывести свои входные массивы (например,
`GameCharacterProjection` нужен лист для `runtimeSenses()`), но **финальный
документ не должен собираться патчем производных полей после compute**.
Речь об одном каноническом порядке финальной сборки, а не об одном вызове
`compute()` на запрос.

## Решение

### 1. Перенос runtime-ключей внутрь Character — основная правка

- В `Character/Service/Save/CharacterSaveAssembly.php`, методе `buildSheet()`,
  перенести runtime-ключи `$previousSheet` в свежесобранный `$sheet` **до возврата
  из метода**. `Character::fromDocument()` вызывается в `build()` сразу после
  `buildSheet()` — он и увидит состояния. Переносить только `states`, строки с
  `runtime === true` отбрасываются.
- Логику фильтрации вынести в общий helper Character (например,
  `Character/Service/Sheet/CharacterSheetRuntimeKeys.php`) — по одному экземпляру
  на весь проект, вместо текущего приватного `GameNpcSheetRefresh::storedStates()`.
- Правка охватывает все три вызова `assembly->build()`: `CharacterSave` (create
  и validate без `previousSheet`; update получает `record->getSheet()`),
  `CharacterMigration` и `CharacterSheetEngine` (NPC build/remap). Отдельной
  ветки для NPC нет — это и есть одна точка.
- `GameNpcSheetRefresh::mergeRuntime()` удаляется вместе с вызовами в
  `GameNpcSheetRefresh::apply()`, `GameNpcTranslate::remapForRevision()` и
  `GameNpcTranslate::build()`. Источник ключей в документе — только Character.
  Два юнит-теста `GameNpcSheetRefreshTest` с фейковым движком переписываются на
  проверку реального порядка, а не на подстановку `states` после сборки.

Ожидаемый эффект: `remap 50 → 50` сегодняшним движком возвращает снимок с теми
же числами, что и сохранённый; `GameNpcTranslate::preview()` для Вторца даёт
`kind: 'ok'` и `changes: []`, а `GameNpcMassTranslate` перестаёт возвращать для
него `CONTENT_CHANGED` и переводит строку.

### 2. Граница Character/Game остаётся прежней

- Game продолжает считать `runtimeSenses` / `runtimeStates` своими сервисами и
  передавать их через уже существующие параметры `ICharacterSheets::compute()`.
- В Character не добавляются зависимости от Game, сессий и боёв.
- `GameNpcProjection` и `GameCharacterProjection` сохраняют свою роль поставщиков
  игровых массивов; проверяется, что повторный compute с массивами не двоит
  состояния (механизм `CharacterRuntimeStates::merge()` существует с M23.0.1).

### 3. Одна формула очков характеристики

- В `Rule/Value/CharacteristicNumber.php` добавить один публичный метод перевода
  `(base, size)` в очки; использовать его в `GameNpcTranslationDiagnostics::points()`
  и в сравнении силы броска в `GameStrikeDistance` (два выражения `base + 3 × size`).
- Вызовы `modify(±BASE_STEP × n)` в `GameSpellFalloff` и `GameStrikeDistance`
  не переводятся: это изменение значения, а не перевод в очки.

### 4. Явно не делаем

- Не меняем формат `npc.version`, HTTP-контракт и поля `game.getNpcList`.
- Не пишем transient-строки `runtime === true` в сохранённый снимок.
- Не «чиним» данные уже переведённых NPC без отдельной задачи: пересобран будет
  только то, что пересчитывается заново.
- Не трогаем кнопки, подписи и легенды из части 1 плана 49.

## Порядок шагов

1. Unit-тест-фиксатор: на ревизии 50 набор состояний в сохранённом листе даёт
   одинаковый `sheet` через `CharacterSaveAssembly`, `CharacterSave`,
   `CharacterMigration`, `GameNpcSheetRefresh` и `CharacterActualMutations`.
2. Helper runtime-ключей в Character + правка `buildSheet()` (все три вызывающих).
3. Удаление `mergeRuntime()` и его вызовов; переписывание двух тестов
   `GameNpcSheetRefreshTest`.
4. Общий метод очков в `CharacteristicNumber`, диагностика и `GameStrikeDistance`.
5. Обновление канона: `character-system.md` (порядок merge → compute),
   `game-plan-49...` §13.4 и журнал (первопричина и результат), roadmap C14.
6. `composer maps`, `composer docs-check` для карт и индекса документации.

## Тесты и проверки

- PHPUnit unit: Character (сборка, `CharacterSave`, `CharacterMigration`, мутации,
  `CharacterSheetRuntimeKeys`), `GameNpcSheetRefreshTest`,
  `GameNpcTranslationDiagnosticsTest`, `GameStrikeDistance` (очки).
- Mysql: `composer test:db -- --filter 'GameNpcMassTranslate|GameNpcSheetRefresh|CharacterActualMutation|CharacterMysql'`
  — отдельно от полного прогона, как и раньше.
- Интеграционный сценарий на живом Вторце: `preview` пуст, одиночный перевод
  проходит, массовый батч увеличивает `translated` и убирает Вторца из `skipped`.
- `composer stan`, `composer test:unit`, `composer maps` / `maps-check`,
  `composer docs-check`, phpcs/php-cs-fixer на изменённых PHP-файлах.
- Полный `bash tools/test-full.sh` — только после ручной проверки и явного
  подтверждения пользователя.

## Риски

- Изменится то, что сохраняется как `sheet` для NPC с состояниями; счётчики
  массового перевода и список `skipped` сдвинутся. Это ожидаемо и должно быть
  проверено до закрытия шага.
- Уже переведённые NPC с потерянными числами не восстановятся сами — понадобится
  отдельный пересбор или ручная правка.
- `GameNpcProjection::withRuntimeSenses()` и `GameCharacterProjection::sheet()`
  выводят `runtimeSenses` из уже пересчитанного листа: `GameSpellEffect::control()`
  читает `sheet['characteristics']`. После правки там появятся штрафы состояний,
  поэтому значение `control` для чувств может измениться — ожидаемо, но требует
  проверки на боевом сценарии.
- `GameNpcDocument::withSheetCheck()` сравнивает весь лист каноническим JSON.
  После C14 серверный лист для NPC с состояниями изменится, поэтому клиент,
  присылающий старый снимок, законно получит `conflicts` — нужна синхронизация с
  фронтом (в одиночном переводе `translatedReport()` передаёт `null`, проверки нет).
- Обычный `character.update` и `character.migrate` тоже начнут сохранять
  состояния и пересчитывать их штрафы (`validate` ничего не пишет, но станет
  видеть те же числа). По канону runtime-ключи серверные, это ожидаемо, но
  сдвинет сохранённые снимки и требует отдельной проверки в Character-тестах.
- В `GameCharacterProjection` первый вызов `compute()` нужен для вывода игровых
  входных массивов; цель «один вызов на запрос» здесь не преследуется —
  требуется только один канонический порядок финальной сборки.

## Acceptance

- Все точки сборки листа, перечисленные в таблице, дают одинаковый финальный
  `sheet` для одинаковых `(choices, stored sheet, runtime arrays)`.
- Вторец на ревизии 50 считается неизменённым при переводе на 74.
- Строки состояний с `runtime === true` не попадают в сохранённый документ.
- `mergeRuntime()` и его вызовы в Game отсутствуют; runtime-ключи в документ
  кладёт только Character.
- Character не имеет зависимостей от Game; граница зафиксирована в каноне.
- Диагностика не содержит собственной формулы очков характеристики.

## Журнал

| Дата | Запись |
| --- | --- |
| 2026-11-20 | План записан. Первопричина расхождения Вторца уточнена: не смена ревизии и не разные формулы, а порядок «compute до переноса runtime-ключей» в сборке листа. Часть 1 (UI) одобрена пользователем отдельно; в этот план не входит. |
| 2026-11-20 | Вычитка дока на противоречия с кодом. Уточнено: `buildSheet()` не вызывает `fromDocument()` (вызов в `build()`); Объём правки — все три вызова `assembly->build()`, включая обычный `character.update`/`validate` и `character.migrate`; `mergeRuntime()` удаляется полностью вместе с двумя тестами (решение пользователя); сужена правка `BASE_STEP` — только перевод в очки, `modify()` не трогается; добавлены риски по `runtimeSenses`/`control` и `withSheetCheck`. |
