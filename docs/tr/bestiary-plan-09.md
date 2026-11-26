# План 09 — Совместимость вариаций и миграция существа при спавне

**Статус:** ~СДЕЛАНО~, 2026-11-26 (полный гейт — после ручной проверки пользователем)
**Реализация:** ~PHP~, ~VUE~, ~МОК~.
**Опираться на:** ~PHP~ (`GameBestiaryPacks::attach()/assertSpawnAllowed()` — единственные места, где сейчас блокируется чужой `(spaceId, revision)`; `GameBestiarySpawner::instanceVersion()` → `GameNpcTranslate::remapCreature()` — миграция шаблона при спавне уже происходит; `GameNpcTranslate::explainChanges()` и `GameNpcTranslationDiagnostics::explain()/problemMessages()` — готовые объяснения «было → стало»; `CharacterRuleSlice::getLiveRules()/findLive()/hasTombstone()` — живые правила и томбстоны; `ICharacterSheetEngines::remap()` с 6-м аргументом `$sourceSpaceId`; `GamePortFactory` уже умеет собирать `sheetEngines()`, `ruleSlices()`, `bestiaryPacks()`, `bestiaryCreatures()`; `GameNpcRepository::add()` и `SpawnBestiaryResult` — запись NPC и результат replay), ~МОК~ (`mockGameApi`/`mockGameBestiaryPacks`/`mockGameNpcs` и `Game/Component/Detail/NpcMigrationDialog.vue` как образец диалога отчёта; `RuleSpace/Service/RuleSpaceMergeService.ts` и `Rule/Service/RuleDiffService.ts::samePayload` — эталон сравнения правил по телу), ~НЕ ОСНОВА~ (текущие диалоги `BESTIARY_REVISION_MISMATCH` в Game — прежний UX блокировки, не контракт).

См.: [`bestiary-plan-03.md`](bestiary-plan-03.md) (спавн), [`bestiary-plan-04.md`](bestiary-plan-04.md) (remap шаблона),
[`bestiary-plan-06.md`](bestiary-plan-06.md) (паки и вариации), [`bestiary-plan-07.md`](bestiary-plan-07.md)
(подключение паков), [`game-space-fork-plan-01.md`](game-space-fork-plan-01.md) (своё пространство игры),
[`character-plan-08.md`](character-plan-08.md) (миграция персонажа, не применима к NPC).

## 1. Цель и границы

Убрать экономический взрыв «variation на каждую пару пространство/ревизия игры». Игра живёт в своём
форке (`G`, `inherited_from_space_id = M`, `merge_base_revision`), поэтому пара `(spaceId, revision)`
вариации из `M@r` никогда не совпадёт с `(G, n)`, хотя по содержанию срезы могут быть одинаковыми.
Автоматический `bestiary.createPackVariation` на каждую публикацию создаёт по копии каждого существа
(500 существ × 50 ревизий = 25 000 строк) — отвергнут.

Решение: **пак подключается к игре независимо от меток вариации**, а несовпадение превращается в
информацию:

1. при подключении — предупреждение о разных метках и кнопка полного отчёта (доступна **и до**
   подключения);
2. отчёт по кнопке: процент совпадения правил **по телу** плюс сколько существ реально изменится;
3. при спавне — уже существующий remap становится видимым: если что-то исчезает в целевой ревизии,
   создатель видит список до создания и явно подтверждает материализацию NPC без этих элементов.

Вне шага: автоматическое создание вариаций, миграция уже заспавненных NPC, изменение схемы `game_npc`
и существующих строк, `game_battle_participant`, расчёта урона, чата, заметок и слоёв, третий `kind`
бойца. Экземпляр существа остаётся обычным `npc:<id>`, шаблон — обычной строкой `bestiary_creature`.
`GameSchema` и конструктор `GameBestiarySpawner` не получают новых зависимостей.

## 2. Модель и решения

- **Вариация остаётся снимком** `(packId, spaceId, spaceCode, revision)`; дерево разделов — общее для
  вариаций пака. Инвариант `BestiaryPackMembers::add()` «существо вариации имеет те же метки» сохраняется:
  он защищает однородность снимка. Снимается только внешняя проверка при `attach()`/спавне.
- **Подключение:** при подключении к игре проверяются права ведущего, активность пака/вариации, право
  чтения вариации и активность/существование ревизии самой игры — но **не** равенство меток.
  `BESTIARY_REVISION_MISMATCH` остаётся в обиходе для внутривариационной проверки и для
  легаси-клиентов; на этом пути он больше не возникает.
- **Отчёт — только по действию и без записи.** Никаких новых колонок в `game_bestiary_pack`, никаких
  материализованных копий «для проверки». Отчёт устаревает вместе с ревизией игры, поэтому не кешируется.
- **Процент совпадения правил считается по `code` и телу правил**, а не по номерам ревизий. Тело —
  геттеры `CharacterResolvedRule`: `type`, `name`, `description`, `specDocument`, `keywordCodes`,
  `mechanics`, `contentStatus`; `code` — ключ, `id`/`spaceId`/даты недоступны в срезе и игнорируются.
  Поля `active` у `CharacterResolvedRule` **нет** (есть лишь у `RuleVersionRecord` внутри приватного
  поля), поэтому `active` не сравнивается: live-правило всегда активно, а томбстон (`active = false`
  в составе ревизии) `CharacterRuleSlices::get()` уже превращает в `tombstoneCodes` и считает отсутствием.
  Полей `contentNote`, `catalogSection`, `catalogSortOrder`, которые есть во фронтовом
  `RuleDiffService.samePayload()`, в срезе тоже нет — это известное ограничение отчёта, а не причина
  падать. Процент — вторичная справка; главный показатель — число существ с изменённым или
  конфликтным remap.
  Формула: `codes = union(liveCode(source), liveCode(target))`; `sameCount` — число `code`, живых в
  обоих срезах с равным телом; `matchPercent = codes === [] ? 100 : round(100 * sameCount / count(codes))`.
  `changedCodes` — живы в обоих, но тело различается; `addedCodes` — только в цели;
  `removedCodes` — только в источнике (включая томбстоны цели).
- **«Чего не будет»:** если в целевой ревизии нет правила/расы/способности/предмета, на который
  ссылается шаблон, `remap` убирает ссылку из `choices` (раса → пусто, ability удаляется, предмет
  теряет `ruleCode` и получает имя из исходного среза). В материализованном NPC этих элементов не будет;
  шаблон и уже заспавненные NPC не изменяются. Пользователь видит это списком и подтверждает спавн.
- **Не делается «тихий» спавн с потерями.** Порог подтверждения — не только `kind !== 'ok'`:
  `CharacterRevisionRemap` снимает способности, чистит `raceCode`, снимает `ruleCode` у предмета и
  удаляет предметы снятых даров **без** `problems`, то есть при `kind === 'ok'`. Поэтому подтверждение
  требуется, если `changes !== []` **или** `kind !== 'ok'`; `changes` считается до создания через
  `explainChanges()` на паре «до remap / после remap». Без `acknowledgeLoss` NPC не создаётся; с
  подтверждением в `npc.version` пишутся `choices`/`sheet`, которые реально вернул remap, а не исходный
  choices шаблона. Исключения (`невалидный choices`, отсутствующая ревизия) подтверждением не
  снимаются — там нечего материализовывать.

## 3. PHP — снятие блокировки подключения и спавна

- Приватный `GameBestiaryPacks::assertRevision()` переименовывается в
  `assertGameWorld(int $gameId)`: читает `IBestiaryGameScope::gameRules()`, при `null` бросает
  `GameNotFoundException`, вызывает `GameWorldGate::requireCode()` (мир активен, ревизия существует).
  Аргумент `BestiaryPackVariationRecord $variation` и сравнение `(spaceId, revision, spaceCode)` с
  игрой **удаляются**. Публичный контракт сервиса от этого не меняется.
- `attach()`: сохраняет текущий порядок — `assertWritable()` (ведущий + игра открыта), чтение вариации
  через `getVariationForActor()`, затем идемпотентный no-op `if (!has(...))` **до** проверок `active`;
  внутри — активность пака/вариации и `assertGameWorld`, затем запись. Вызов `assertRevision()` удаляется.
- `assertSpawnAllowed()`: оставляет «подключена», активность пака/вариации и
  `isCreatureInVariation()`; вызов `assertRevision()` удаляется. Отдельной проверки прав и
  `isGameOpen()` здесь нет по B7 — они уже сделаны на HTTP-слое (`GameBestiarySpawnHttp::assertEditor()`)
  и в `spawnBatch()` (completed game), не добавляем их заодно.
- `BestiaryRevisionMismatchException` и его `getErrorDetails()` остаются на месте: их по-прежнему
  бросает `BestiaryPackMembers::add()` при попытке положить в вариацию существо другой ревизии.

## 4. PHP — отчёт совместимости

Новое действие `game.checkBestiaryPackCompatibility` (read-only, `csrf => true`; обработчик
`CheckBestiaryPackCompatibilityAction`, фабрика `createCheckBestiaryPackCompatibilityHttp()` в
`GamePortFactory`, запись в `Game/module.config.php` по образцу `game.getBestiaryPacks`):

- **Вход:** `gameId`, `variationId`, необязательный `creatureIds: int[]` (сузить отчёт до выбранных
  существ в пикере). Не-int значения → `INVALID_PARAMS`; пустой массив трактуется как «без фильтра».
- **Права:** `GameBestiaryScope::isGameEditor()` — как у `game.getBestiaryPacks`; вариация должна быть
  доступна на чтение через `IBestiaryPacks::getVariationForActor($variationId, $userId)` (иначе
  `GameNotFoundException`). Подключение к игре **не требуется**, поэтому отчёт можно запросить до
  `attach()`. Срезы правил берутся внутренним портом `ICharacterRuleSlices::get()` без проверки прав
  актора — это уже существующий внутренний порт Character, новый доступ не открывается.
- **Сервисы:** новые сборщики в `GamePortFactory`; предел в 6 зависимостей не нарушается. Транслятор
  для отчёта собирается тем же приватным хелпером, что и для `GameBestiarySpawnHttp` (обязательно с
  4-м аргументом `ICharacterRuleSlices`), иначе подписи в отчёте превратятся в коды.
  - `GameBestiaryRuleCompatibility` (1 зависимость — `ICharacterRuleSlices`): `loadPair(...)` грузит оба
    среза, `compare(CharacterRuleSlice $source, CharacterRuleSlice $target): array` — `matchPercent`,
    `sourceCount`, `targetCount`, `commonCount`, `changedCodes`, `addedCodes`, `removedCodes`. Индекс
    по `code`, tombstones исключаются, тело — по геттерам из §2, процент — по формуле из §2.
  - `GameBestiaryPackCompatibility` (6 зависимостей: `IGames`, `GameBestiaryScope`, `IBestiaryPacks`,
    `IBestiaryCreatures`, `GameNpcTranslate`, `GameBestiaryRuleCompatibility`):
    `check(int $gameId, int $variationId, RequestActor $actor, array $creatureIds): BestiaryPackCompatibilityView`.
- **Сценарий:**
  1. игра через `IGames::get()`, вариация через порт паков; в отчёт кладутся обе пары меток
     (`gameSpaceId/gameSpaceCode/gameRevision` и `variationSpaceId/variationSpaceCode/variationRevision`)
     — по ним UI показывает предупреждение о разных метках;
  2. идентификаторы существ берутся из `IBestiaryPacks::creatureIdsForVariation($variationId)`;
     `creatureIds` — это просто пересечение с этим списком (чужой id вне вариации молча игнорируется);
     порядок детерминированный — по порядку `creatureIdsForVariation()`;
  3. если пары `(spaceId, revision)` вариации и игры равны — короткий путь по правилам:
     `matchPercent = 100`, `slices` и сравнение тел не вызываются (в одной ревизии тела равны по
     определению). Это **не** означает «все существа unchanged»: статус каждого существа определяется
     отдельно по его собственным меткам на шаге 5;
  4. иначе `ICharacterRuleSlices::get()` для обеих пар (несуществующая ревизия → `GameInvalidException`
     `GAME_INVALID` с пояснением), сравнение тел через `GameBestiaryRuleCompatibility`; из
     `changedCodes/addedCodes/removedCodes` собираются `ruleItems` с именами из исходного/целевого срезов;
  5. для каждого отобранного существа читаем DTO через
     `IBestiaryCreatures::getForActor($creatureId, $actor->getUserId(), $gameId)`; `choices`/`sheet`
     доступны **только** через `$creature->getVersion()` (отдельных геттеров у DTO нет). Если метки
     версии существа равны меткам игры — статус `unchanged`, remap не вызывается. Иначе dry-run —
     `$translator->remapCreature($choices, $game, $version['spaceId'], $version['rulesRevision'])`.
     Метки существа обычно равны меткам вариации; если нет — в item кладётся `warning`, а remap идёт
     по меткам существа (именно они попадут в `npc.version` при спавне).
     `before = {choices, sheet}` из версии существа, `after = {report.choices, report.sheet}`;
     `changes = $translator->explainChanges($before, $after, $game)` (публичный **не статический**
     метод; имена правил из целевой ревизии), `problems =
     GameNpcTranslationDiagnostics::problemMessages($report['problems'])`;
     статус: `unchanged` (`kind === 'ok'` и `changes === []`), `changed` (`kind === 'ok'`, есть
     изменения — это и есть материализованные потери), `conflicted` (`kind !== 'ok'`);
     `GameInvalidException` от конкретного существа, а также отказ `getForActor()` в чтении существа
     ловятся и превращаются в `conflicted` с сообщением в `problems`, а не обрывают весь отчёт
     (иначе один недоступный шаблон сделал бы отчёт бесполезным);
  6. итог: `total`, `unchanged`, `changed`, `conflicted`, `items[]` с `{creatureId, creatureName,
    status, changes, problems, warning?}`. Список items режется до 50 с флагом `truncated`; счётчики считаются
    по всем существам. `changed + conflicted` — главная метрика «сколько существ реально изменится».
- **Записи нет**: отчёт не трогает `bestiary_creature`, `game_bestiary_pack`, `npc` и `game_command`.

## 5. PHP — заметная миграция при спавне

- `SpawnBestiaryInput` получает последнее необязательное поле `OptionalBool $acknowledgeLoss`
  (импорт `Core/Kernel/Value/Optional/OptionalBool`). `GameBestiarySpawnHttp::spawn()` читает его через
  `isPresent()/getValue()` и передаёт в `GameBestiarySpawner::spawnBatch()` **новым** необязательным
  последним параметром `bool $acknowledgeLoss = false`; конструктор спавнера (7 зависимостей) не меняется.
- `GameBestiarySpawner::body()` добавляет ключ `acknowledgeLoss` **только при `true`** — по образцу
  `variationId`: старые тела команд B3/B7 обязаны оставаться совместимыми для replay. Флаг доступен
  `work()`/`spawnInstances()`/`instanceVersion()` через `$body['acknowledgeLoss'] ?? false`.
- **Один dry-run на пачку.** Чтение/валидацию `version.choices/spaceId/rulesRevision` выносим в
  приватный хелпер, общий для `spawnBatch()` и `instanceVersion()`, чтобы они не разъехались. В
  `spawnBatch()` после загрузки существа и до `body()`/`execute()` считается миграция: при совпадении
  меток — `applied = false`, `changes = []`, `problems = []`; иначе
  `$report = $this->translator->remapCreature($choices, $game, $spaceId, $revision)` (выбор `build()`
  против `remapCreature()` ровно тот же, что в `instanceVersion()`), `before/after` — пары
  `{choices, sheet}` (в `before` добавляется то же имя, что в choices отчёта, чтобы имя не попало в
  отличия), `changes = $this->translator->explainChanges($before, $after, $game)` (транслятор из
  `GamePortFactory` уже несёт `ICharacterRuleSlices`, подписи — именами целевой ревизии; в тестах без
  порта подписи останутся кодами — это допустимо), `problems =
  GameNpcTranslationDiagnostics::problemMessages($report['problems'])`. Это **дополнительный** remap
  сверх существующего per-instance `instanceVersion()` (≤ 50), намеренно не трогаем цикл записи.
- Результат спавна расширяется необязательным полем
  `migration: { applied, fromSpaceId, fromRevision, changes, problems }`, которое пишется в
  `game_command.result` через `SpawnBestiaryResult::toArray()` и возвращается replay.
  `SpawnBestiaryResult::fromNormalized()` обязан принимать старые результаты **без** `migration`
  (обратная совместимость B3/B7), а новый DTO `BestiaryMigrationView` используется и в PHP, и на фронте.
- **Порог refusal.** Если `changes !== []` **или** `kind !== 'ok'`, а `acknowledgeLoss === false`,
  бросается новый `GameBestiaryMigrationException extends GameException` с кодом
  `GAME_BESTIARY_MIGRATION_CONFLICT` и `getErrorDetails()` = `{creatureId, changes, problems,
  fromSpaceId, fromRevision}` (образец — `BestiaryRevisionMismatchException`). Бросаем **до**
  `execute()`, то есть до резервирования ключа: строк `npc` и `game_command` нет, откат транзакции не
  нужен. Отдельной регистрации кода нет: `HttpStatusMapper` даёт 400 по умолчанию, а
  `ActionExceptionReporter` пробрасывает `getErrorDetails()` в `error.details`.
- При `acknowledgeLoss === true` `instanceVersion()` не бросает на `kind !== 'ok'` и пишет версию
  из `$report` (choices/sheet после remap, с удалёнными ссылками), а не из исходных choices шаблона.
  Чисто технические исключения (битый `choices`, отсутствующая ревизия) не снимаются подтверждением.
- **Повтор с тем же idempotencyKey безопасен только после refusal выше**: неудачная попытка не
  создавала `game_command`, поэтому `GameReplayTransaction::find()` ничего не найдёт и запишет новое
  тело с флагом. Если же команда уже завершена, `find()` сверяет не только ключ, но и **тело**;
  повтор с добавленным `acknowledgeLoss` даст `GAME_CONFLICT` — в этом случае UI обязан сгенерировать
  **новый** ключ, а не переиспользовать старый.
- `npc.version` по-прежнему пишется с метками игры через `GameNpcDocument::version()`; CAS, теги,
  эффекты, заметки, инициатива и бой не трогаются.

## 6. HTTP и DTO

| Маршрут | Вход | Суть |
| --- | --- | --- |
| `game.checkBestiaryPackCompatibility` | `gameId`, `variationId`, `creatureIds?` | Отчёт без записи, доступен до подключения. |
| `game.attachBestiaryPack` | `gameId`, `variationId` | Разрешён при любых метках вариации. |
| `game.spawnBestiary` | `...`, `variationId?`, `acknowledgeLoss?` | remap + отчёт миграции; потеря — только с подтверждением. |

Новые DTO в `Game/Dto/`:

- `Action/CheckBestiaryPackCompatibilityInput`: `gameId`, `variationId`, `OptionalArray $creatureIds`.
- `BestiaryPackCompatibilityView`: метки игры и вариации (по `gameSpaceId/gameSpaceCode/gameRevision` и
  `variationSpaceId/variationSpaceCode/variationRevision`), `matchPercent`, `sourceCount`,
  `targetCount`, `commonCount`, `changedCodes`, `addedCodes`, `removedCodes`, `total`, `unchanged`,
  `changed`, `conflicted`, `ruleItems`, `items`, `truncated`. Метки нужны UI для предупреждения о
  разных метках; rule-справка — вторичная, счётчики существ — главная.
- `BestiaryPackCompatibilityRuleView`: `code`, `name`, `status` (`changed|added|removed`), `sourceName`,
  `targetName`.
- `BestiaryPackCompatibilityCreatureView`: `creatureId`, `creatureName`, `status`, `changes`, `problems`,
  `warning?` (метки существа расходятся с метками вариации; в бросаемом при спавне конфликте этот
  warning не нужен — там уже есть `fromSpaceId/fromRevision`).
- `BestiaryMigrationView`: `applied`, `fromSpaceId`, `fromRevision`, `changes`, `problems`.

Расширяются `SpawnBestiaryInput` (`OptionalBool $acknowledgeLoss`) и `SpawnBestiaryResult`
(необязательный `migration`, отсутствие поля в старых результатах допустимо). Новый
`GameBestiaryMigrationException extends GameException` с кодом `GAME_BESTIARY_MIGRATION_CONFLICT`:
отдельной регистрации кода нет (`HttpStatusMapper` → 400, `ActionExceptionReporter` → `error.details`);
старый `BESTIARY_REVISION_MISMATCH` остаётся для B6. Actions (`CheckBestiaryPackCompatibilityAction`)
регистрируются в `Game/module.config.php` с `csrf => true`, фабрики — в `GamePortFactory` (в том же
стиле, что `SpawnBestiaryBatchAction::class => static fn ...`); в `GamePortBootTest` сейчас проверяются
только 9 route keys, поэтому надо явно добавить проверки нового ключа и его handler-класса — считать,
что они уже есть, нельзя.

## 7. Vue

- **Транспорт (4 обязательных места, иначе поле потеряется):** `SpawnBestiaryData.ts` —
  `acknowledgeLoss?: boolean`; `GameApi.ts` — ручная сборка payload `:618-626`, добавить ключ только
  при `true`; `Bestiary/Utils/bestiaryPickerInput.ts::pickerSpawnData()` — новый необязательный
  аргумент с условной записью в результат (в `BestiaryPicker.vue` он вызывается с 5 аргументами);
  `Game/Mock/mockGameNpcs.ts::spawnBestiary()` — поддержать флаг. `IGameApi.ts`/`GameApi.ts`/
  `mockGameApi.ts` получают `checkBestiaryPackCompatibility(gameId, variationId, creatureIds?)`.
  Ошибка приходит как `GameApiError.code` + `GameApiError.details` (`fromActionError()` уже копирует
  оба), не `ActionFailure`.
- **Метки игры до подключения.** `GameBestiaryPackDialog.vue` сейчас знает только `gameId`/`open`;
  метки вариации берёт из `getPack()`, а метки игры — только из detail-полей ошибки attach (с
  хардкодом `3/1`). Добавляем props `spaceId: number | null`, `spaceCode: string | null`,
  `rulesRevision: number | null`: `NpcsTab.vue` уже имеет все три и просто передаёт их;
  `InitiativeDialog.vue` имеет только `spaceId` — добавляем `spaceCode`/`rulesRevision` в его props и
  **удаляем** hack `(props as unknown as { rulesRevision? }).rulesRevision ?? 1` в `onSpawnError`.
  Отсутствие меток игры = предупреждение не показываем, но отчёт по кнопке доступен.
- **Диалог подключения.** `GameBestiaryPackDialog.vue` при разных метках показывает предупреждение
  «Вариация другой ревизии — подключение возможно, существа будут переведены при спавне» и кнопку
  «Проверить совместимость» **для каждой вариации в списке, включая уже подключённую**; кнопка
  «Подключить» остаётся активной. Отдельного UI «списка подключённых паков» в проекте нет
  (`getBestiaryPacks()` используется только в `NpcsTab`/`InitiativeDialog`, detach-кнопки нет), поэтому
  точкой входа остаётся этот диалог, а не вымышленный список. Новый
  `Game/Component/GameBestiaryPackCompatibilityDialog.vue`: справка по правилам (процент,
  changed/added/removed, метки) + блок «Существа» (всего / изменится / конфликтов, строки «было →
  стало»), длинный список режется по `truncated`.
- **Убрать legacy-ветку.** Сейчас `BESTIARY_REVISION_MISMATCH` и автоматическое открытие
  `BestiaryPackVariationDialog` продублированы в трёх местах: `GameBestiaryPackDialog.vue:73-79,132-143`,
  `NpcsTab.vue:74-86,692-705`, `InitiativeDialog.vue:141-153,964-977`. После снятия проверки на
  attach/spawn эти ошибки там больше не возникают; ветки удаляются, а dynamic import остаётся только
  как **явное ручное** действие создания вариации на странице пака Bestiary (никакого автосоздания).
  Статический импорт `Bestiary/Component/*.vue` в Game по-прежнему запрещён; DTO/интерфейсы/константы
  — через публичные каталоги.
- **При спавне логика живёт в `BestiaryPicker.vue`, а не в двух вкладках.** У `NpcsTab` и
  `InitiativeDialog` нет общего composable, но picker — единственное место, где есть и данные спавна,
  и idempotency key, и уже проброшенный `spawnError` с `code`/`details`. Добавляем там обработку
  `GAME_BESTIARY_MIGRATION_CONFLICT`: диалог «В целевой ревизии нет … В созданном экземпляре этого не
  будет; шаблон и существующие NPC не изменятся», кнопка «Заспавнить без этих элементов» повторяет
  **тот же** `SpawnBestiaryData` с `acknowledgeLoss: true` и тем же `crypto.randomUUID()` (refusal
  происходил до резервирования, поэтому дубликата по ключу нет), «Отмена» ничего не шлёт. При успехе с
  непустым `migration.changes` picker показывает тост «Существо переведено на ревизию игры: …».
  Вкладки удаляют только legacy-обработчик mismatch; новый обработчик в них не дублируется.
- **Чистая логика без Vuetify (правило F8):** класс-сервис
  `Game/Service/BestiaryCompatibilityService.ts` (`labelsDiffer`, `hasLosses`) и его синглтон в
  `Service/Instance/`; подтверждение потерь живёт приватными методами `BestiaryPicker`. По правилу
  `frontend-rules.md:21` доменные решения оформляются классом, а не файлом функций; Bestiary не
  импортирует внутренности Game. Тесты — на сервис и транспорт, mount не нужны.
- `Game/Component/Detail/NpcMigrationDialog.vue` и `Character/Component/MigrationReport.vue` —
  образцы вида отчёта, но не импортируются: их вход — `MigrationResult` NPC/персонажа. Строки
  «было → стало» можно вынести в общий мелкий компонент по образцу `MigrationReport.vue:110-123` и
  `MembershipDiffView.vue:125-145`; готового универсального diff-компонента в `Core/UI` нет.

## 8. Мок

- `mockGameApi.checkBestiaryPackCompatibility()` — три сценария: совпадающие метки (100% / 0 изменений),
  отличающиеся метки с частичными изменениями, конфликт с потерями; задержка и состояния загрузки
  как у остальных действий; `creatureIds` сужает список.
- `Game/Mock/mockGameNpcs.ts::spawnBestiary()` (обратите внимание: файл во множественном числе) —
  отчёт миграции в ответе, сценарий `GAME_BESTIARY_MIGRATION_CONFLICT` с подтверждением. Его
  `spawnByIdempotencyKey` (`:29`) использует как ключ только `${gameId}:${idempotencyKey}` и **не сбрасывается**
  между тестами: тесты обязаны использовать уникальные ключи, а симуляцию конфликта ставить после
  lookup по ключу, чтобы не сломать replay. `mockGameBestiaryPacks.mockAttachRevisionMismatch()`
  сейчас никем не вызывается — удалить вместе с legacy-веткой, `resetMockGameBestiaryPacks()` оставить.

## 9. Тесты

**PHP (suite `game` + `bestiary`):**

- `GameBestiaryPacksTest`: подключение вариации другой ревизии разрешено; спавн из неё разрешён;
  inactive pack/variation по-прежнему блокируются; повторный attach — no-op; чужое существо не в
  вариации — отказ; `BestiaryPackMembers` всё ещё отвергает чужие метки.
- `GameBestiaryRuleCompatibilityTest`: сравнение по телу и `code` (включая `contentStatus`),
  игнорирование недоступных в срезе `id/spaceId/даты/active`, томбстон как отсутствие, 100% при
  одинаковом наборе, changed/added/removed, формула процента и её округление, пустые срезы (100%).
- `GameBestiaryPackCompatibilityTest`: короткий путь при равных метках (slices/remap не вызываются);
  отчёт до подключения; доступ только ведущему; вариация недоступна → `GAME_NOT_FOUND`; отсутствующая
  ревизия → `GAME_INVALID`; счётчики changed/conflicted; `creatureIds` пересекается с вариацией, чужой
  id игнорируется, пустой массив = без фильтра; `truncated`; выброс `GameInvalidException` на одном
  существе даёт `conflicted` и не обрывает отчёт; человек-readable подписи при порте срезов и
  fallback-коды без него; **отсутствие записей** в таблицах после вызова.
- `GameBestiarySpawnerTest`: при метках другой ревизии и `changes !== []` (потеря предмета/способности
  при `kind === 'ok'`) без `acknowledgeLoss` бросается `GAME_BESTIARY_MIGRATION_CONFLICT` с detail'ами;
  с подтверждением пишется урезанный choices; при `changes === []` и разных метках спавн проходит без
  диалога, но `migration.applied === true`; refusal происходит **до** `execute()` — reservation нет;
  старый результат без `migration` разбирается `fromNormalized()`.
- Mysql: регистрация маршрута и `csrf`; `game.checkBestiaryPackCompatibility` не пишет БД;
  `game.spawnBestiary` из чужой ревизии пишет `npc.version` с метками игры и урезанными `choices`;
  без `acknowledgeLoss` при потерях нет строки `npc` и нет команды; с подтверждением — есть; тело
  команды с флагом и без него различается; повтор **после refusal** с тем же ключом и флагом работает;
  повтор после уже завершённой команды с изменённым телом даёт `GAME_CONFLICT` (проверка тела в
  `GameReplayTransaction::find()`), поэтому UI использует новый ключ; старое тело B7 по-прежнему совпадает.
- `GamePortBootTest`: явная проверка нового route key и handler-класса (сейчас в тесте только 9 ключей);
  фабрики новых сервисов и actions собираются через контейнер.

**Vue (`npx vitest run <файл>`):** по правилу F8 (`frontend-rules.md:67-68`) mount-тесты с Vuetify не
пишем — проверяем транспорт, утилиты и DTO.

- `Game/__tests__/Service/gameApiSpawnBestiary.test.ts`: сейчас `:15-31` проверяет payload **точным**
  `toEqual` — обновить ожидание (флаг отсутствует по умолчанию) и добавить случай `acknowledgeLoss: true`;
  `:33-47` replay через mock;
- `Bestiary/__tests__/Utils/bestiaryPickerInput.test.ts`: `:16-29` тоже точный `toEqual` — добавить
  вызов с новым аргументом и убедиться, что при отсутствии флага результат не меняется;
- новый `Game/__tests__/Service/bestiaryCompatibilityService.test.ts`: `labelsDiffer` (равные/разные
  метки, отсутствующие метки), `hasLosses` (changes/problems/пусто);
- `Game/__tests__/Service/gameApiBestiaryCompatibility.test.ts`: новый метод API, `creatureIds`,
  проброс `GameApiError.code`/`details`, три сценария мока;
- новый `Game/__tests__/Mock/mockGameNpcsBestiary.test.ts`: отчёт миграции, конфликт,
  подтверждение и стабильность повтора по уникальным ключам;
- Диалоги не монтируем: вместо этого тестируем чистые решители выше, а визуальную проверку
  warning/кнопки/диалога потерь передаём пользователю. Старый сценарий
  `BESTIARY_REVISION_MISMATCH` в attach/спавн-тестах больше не ожидается.
- `vue-tsc --noEmit`, `eslint` (включая `no-foreign-module-internals`), `prettier --check`.
- Документы: `composer maps`, `composer maps-check`, `composer docs-check` из `www/mifrial`.

## 10. Критерии готовности B9

- Пак с вариацией любой ревизии подключается к игре; уже подключённые вариации продолжают работать.
- До подключения можно посмотреть отчёт: процент совпадения правил по телу и число существ, которые
  изменятся/получат конфликт при спавне.
- При спавне из другой ревизии NPC получает метки и собранный на них лист; список исчезнувших
  элементов показывается до создания, а запись без явного подтверждения не производится — в том
  числе когда `kind === 'ok'`, но `changes` непусты (снятые способности/предметы не всегда дают
  `problems`).
- Шаблон, уже заспавненные NPC, бой/инициатива/чат/заметки и тело старых команд не изменились.
- Полный гейт `bash tools/test-full.sh` — только после ручной проверки пользователем.

## 11. Что не входит

- Автоматическое создание вариаций под каждую ревизию игры (тот самый взрыв 25 000 копий).
- Миграция уже заспавненных NPC при смене ревизии игры — остаётся явным `game.translateNpc(s)`.
- Маркер `contract_revision` / сравнение по «совпадающей по добавлению» ревизии из
  `game-space-fork-plan-01.md:169`.
- Изменение `BestiaryPackMembers::add()` и правил однородности вариации.
- Ручной reorder внутри проводника и перенос разделов — B8/«Разделы».

## 12. Документация и карты

- Короткие вставки в `bestiary-concept.md` §10 и `docs/tr/module-map/Roleplay/Bestiary.md` /
  `Game.md` (карты пересобираются `composer maps`, руками не править).
- В `docs/tr/game-system.md` — факт, что пак подключается независимо от ревизии и миграция
  происходит при спавне.
- `bestiary-plan-07.md` остаётся ~СДЕЛАНО~ как история B7, но его §1–§3 и строка таблицы
  `game.attachBestiaryPack` прямо описывают прежнюю блокировку по ревизии; при реализации B9 добавить
  в начало этого документа первенство B9, чтобы канон не противоречил сам себе. Аналогично пометить
  `bestiary-concept.md` §7 как переопределённый в части «создать вариацию под ревизию игры».

## 13. Журнал решений

| Дата | Решение |
| --- | --- |
| 2026-11-25 | Variation остаётся снимком; строгое совпадение меток снимается только на границе «пак ↔ игра», не внутри вариации. |
| 2026-11-25 | Процент совпадения считается по телу правил (`code`), а не по `(spaceId, revision)`; главная метрика — число затронутых существ. |
| 2026-11-25 | Отчёт — отдельное read-only действие Game, доступное до подключения; в БД ничего не пишется. |
| 2026-11-25 | При спавне remap уже есть; добавляются отчёт потерь и явное подтверждение `acknowledgeLoss` вместо блокировки «создать вариацию под ревизию». |
| 2026-11-25 | Миграция затрагивает только новый экземпляр: шаблон и уже заспавненные NPC остаются снимками. |
| 2026-11-25 | Подтверждение спавна требуется при `changes !== [] || kind !== 'ok'`, а не только при `kind !== 'ok'`: `CharacterRevisionRemap` теряет способности/предметы без `problems`. |
| 2026-11-25 | Refusal бросается до `execute()`, поэтому повтор с тем же ключом безопасен; после завершённой команды ключ надо менять — `find()` сверяет ещё и тело. |
| 2026-11-25 | Percent считается по формуле `round(100 * sameCount / unionCount)`; поля `active`/`contentNote`/каталога в срезе недоступны, tombstones — отсутствие. |
| 2026-11-25 | Диалог подключения получает метки игры через props; `InitiativeDialog` получает недостающие `spaceCode`/`rulesRevision` вместо хардкода `?? 1`. |
| 2026-11-25 | Подтверждение потерь живёт в `BestiaryPicker` (единственное место с данными спавна и ключом), а не дублируется в `NpcsTab`/`InitiativeDialog`; из Game удаляются три legacy-ветки `BESTIARY_REVISION_MISMATCH`. |
| 2026-11-25 | Проверка UI — пользовательская; unit-тесты Vue покрывают только транспорт/утилиты/DTO (правило F8). |
