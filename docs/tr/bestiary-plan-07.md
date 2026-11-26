# План 07 — Подключение паков бестиария к игре

> B9 ([`bestiary-plan-09.md`](bestiary-plan-09.md)) переопределяет часть этого плана: пак подключается
> к игре независимо от `(spaceId, revision)` вариации; строгое совпадение остаётся только внутри
> вариации (`BestiaryPackMembers::add()`). Разделы 1–3 ниже описывают прежнюю логику блокировки как
> историю B7 и не являются каноном для attach/spawn.

**Статус:** ~СДЕЛАНО~
**Реализация:** ~PHP~, ~VUE~, ~МОК~.
**Опираться на:** ~PHP~ (`game_npc.creature_id`/`batch_id` — обычные nullable `IntField` без FK;
`GameBestiarySpawner::spawnBatch()` (7 зависимостей конструктора — потолок, 8-ю зависимость добавлять
нельзя) и `GameBestiarySpawnHttp` (4 зависимости, `assertEditor()` через `GamePermissionKeys`);
`GameBestiaryScope::isGameEditor()/isGameOpen()/gameRules()` — `GameAccess` в коде нет;
`GameWorldGate::requireCode(int $spaceId, int $rulesRevision): string` — мир/ревизия и активность;
`GameReplayTransaction` и `game_command` — идемпотентность и тело команды; `GameModuleSetup` /
`GameNpcTagSchema` / `GameMysqlFixture::installGameSchemas()` — образец отдельной карты схемы без
расширения `GameSchema` (у него 6-слотовый конструктор — потолок,
[`game-plan-06.md`](game-plan-06.md)); `IBestiaryPacks` из B6 — чтение вариации),
~НЕ ОСНОВА~ (frontend `NpcsTab.vue` / `InitiativeDialog.vue` — текущий UX вызова пикера, не контракт).

См.: [`bestiary-plan-03.md`](bestiary-plan-03.md) (спавн),
[`bestiary-plan-06.md`](bestiary-plan-06.md) (паки и вариации),
[`architecture.md`](architecture.md) (ребро `Game → Bestiary` уже разрешено).

## 1. Цель и границы

Позволить игре подключить **один или несколько паков бестиария** (точнее — их вариаций) и показывать
в пикере B5 только существа из подключённых паков. Несовпадение ревизии вариации и игры запрещено:
вместо тихого remap предлагается создать вариацию под ревизию игры (`bestiary.createPackVariation`
из B6). Вне шага: изменение `game_npc`, `game_battle_participant`, расчёта урона, чата, заметок и
любого боевого кода — нет. Экземпляр существа остаётся обычным `npc:<id>`. Нельзя добавлять новые
зависимости в `GameSchema` и `GameBestiarySpawner` — оба на потолке.

## 2. Связь «игра — вариация пака»

- Новая карта `GameBestiaryPackTable`: `game_bestiary_pack(id, game_id, variation_id)`. `game_id` —
  `ReferenceField` → `game` с `cascade` (как `game_npc.game_id`); `variation_id` — **обычный `IntField`,
  без FK** на `bestiary_pack_variation` (тот же приём, что `game_npc.creature_id` в B3: не импортируем
  таблицы Bestiary, не создаём цикл). Уникальный ключ `(game_id, variation_id)`, индекс `game_id`.
- Карта регистрируется **новым `GameBestiaryPackSchema`** (статический `getTableClasses()` +
  `install()`, по образцу `GameNpcTagSchema`), подключается в `GameModuleSetup::getTableClasses()`
  и в `GameMysqlFixture::installGameSchemas()`. `GameSchema` **не трогается**: его конструктор из 6
  слотов — потолок проекта. Это не новая зависимость модуля: ребро `Game → Bestiary` уже разрешено,
  FK нет.
- Сервис `GameBestiaryPacks` (Game, ≤ 6 зависимостей): `attach()`, `detach()`, `listForGame()`,
  `assertSpawnAllowed()`. Отдельного `assertAttached()` нет: проверка вхождения в игру входит в
  `assertSpawnAllowed()`, а `detach()` работает по уникальному ключу и идемпотентен.
  - Запись — только ведущий игры (`GameBestiaryScope::isGameEditor()`) и игра не `completed`
    (`GameBestiaryScope::isGameOpen()`); чтение доступно и после завершения. `GameAccess` в коде
    отсутствует. `GameBestiarySpawnHttp::assertEditor()` здесь **не переиспользуется**: он приватный,
    пускает держателей глобального `game.edit_all` и бросает `GameNotFoundException`. Подключение
    паков — операция области Bestiary, поэтому оно намеренно консистентно с доступом к игровым
    существам через `IBestiaryGameScope` (owner/gm) и строже спавна. Новые actions повторяют ту же
    проверку на HTTP-слое, передавая `RequestActor`.
  - `attach()` сначала спрашивает `IBestiaryPacks::getVariationForActor($variationId, $userId)` —
    это **право чтения**: `personal` только владельцу, `shared` — всем (`attach` — запись в игру, а
    не в пак; «пишут только администраторы» относится к **содержимому** пака, а не к подключению).
    Кнопка «Создать вариацию» в B7 §3 использует **другой** флаг record — `canWrite` (`personal` —
    владелец, `shared` — `bypass`); для `attach()` он не требуется. Деактивированная вариация
    (`active = false`) не подключается. Затем сверяет `(spaceId, revision)` вариации с
    `(space_id, rules_revision)` игры и код мира через `GameWorldGate::requireCode()` (клиентский
    `spaceCode` не доверяется).
  - Повторный `attach()` **уже подключённой** вариации — идемпотентный no-op: поиск строки идёт
    **до** проверок `active`, поэтому деактивация не ломает повторный вызов. Для ещё не подключённой
    вариации `attach()` отклоняет `active = false` как вариации, так и пака (`record.active` /
    `record.packActive`). После `detach()` деактивированную вариацию подключить нельзя — сначала
    активация в B6.
  - `detach()` не удаляет уже заспавненных NPC: они независимые снимки B3.
  - `assertSpawnAllowed()` проверяет, что вариация ещё подключена к игре, не деактивирована,
    **не деактивирован её пак** (`record.packActive`, по решению пользователя), совпадает по
    ревизии с игрой и что существо входит в неё (`isCreatureInVariation()`). История и уже
    заспавненные NPC при деактивации остаются доступны; закрываются только новые спавны.
- Деактивированная вариация остаётся подключённой и читаемой: `listForGame()` помечает её как
  неактивную, но не ломает историю боя. «Читаемая» означает, что строки и уже заспавненные NPC
  доступны; **новые** спавны из неё запрещены (`assertSpawnAllowed`), и пикер её не показывает —
  `variationIds` собираются только из активных вариаций активных паков.

## 3. Несовпадение ревизии

`attach()` с вариацией другой ревизии бросает отдельный `BestiaryRevisionMismatchException` с кодом
`BESTIARY_REVISION_MISMATCH` и переопределённым `getErrorDetails()` — данные
`{ variationSpaceId, variationRevision, gameSpaceId, gameRevision }` (базовый `MifrialException`
принимает только код/сообщение/previous; образец — `GameBattleConflictException`). Без detail-полей
клиент не сможет подставить правильный `revision` в диалог. Все `BESTIARY_*` коды мапятся в HTTP 400
по умолчанию (`HttpStatusMapper`), отдельной записи не требуется. Клиент показывает сообщение
«Вариация под другую ревизию» и кнопку «Создать вариацию под ревизию игры» — только если
`BestiaryPackAttachmentView.canWrite === true` (право записи в пак: `personal` — владелец,
`shared` — `bypass`, см. B6 §5); право `attach()` — чтение — для этой кнопки недостаточно.
Иначе кнопка скрыта и предлагается выбрать другой пак: диалог B6 импортируется **динамически**
(`defineAsyncComponent(() => import('@/modules/Roleplay/Bestiary/Component/BestiaryPackVariationDialog.vue'))`);
Game не импортирует `Component/` Bestiary статически. Контракт диалога (props `packId`,
`sourceVariationId`, `spaceId`, `revision`; emit созданного `variationId` или `conflicts`) зафиксирован
в B6 §7. После создания вариации подключение повторяется той же операцией `attach()`.

## 4. HTTP и DTO

| Маршрут | Вход | Суть |
| --- | --- | --- |
| `game.attachBestiaryPack` | `gameId`, `variationId` | Проверка прав/доступа/ревизии, идемпотентное добавление. |
| `game.detachBestiaryPack` | `gameId`, `variationId` | Отключение; NPC не удаляются. |
| `game.getBestiaryPacks` | `gameId` | Список подключённых вариаций с метками пак/пространство/ревизия/активность. |

Новые DTO: `AttachBestiaryPackInput`, `DetachBestiaryPackInput`, `GetBestiaryPacksInput`,
`BestiaryPackAttachmentView` (`variationId`, `packId`, `packName`, `spaceId`, `spaceCode`,
`revision`, `active`, `packActive`, `canWrite` — последние три нужны пикеру и кнопке создания
вариации). `game.getBestiaryPacks` — чтение для ведущего игры (`GameBestiaryScope::isGameEditor()`),
по образцу `BestiaryAccess::assertGameReadable()`; игрок-неведущий список не видит (в UI он и не
открывается). Actions — в `Game/Action/`, маршруты с `csrf => true`. Порт
`IBestiaryPacks` берётся в `GamePortFactory::bestiaryPacks()` через `IBestiaryContainer`
(точная проводка — B6 §5); его регистрирует `Game/module.config.php`. Новым кодом
Bestiary становится только `BESTIARY_REVISION_MISMATCH` (B6 §5); в боевом контуре новых кодов нет.

## 5. Пикер и спавн

- B6 добавляет отдельный маршрут `bestiary.findPackCreatures` с `variationIds`: фильтр —
  **объединение** (`creature_id IN (SELECT … WHERE variation_id IN (...))`), а не пересечение, плюс
  обычные фильтры области/имени/тегов. Старый `bestiary.findPage` из B5 не меняется (у его
  Http-сервиса 6 зависимостей, у `BestiaryListQuery` 7 полей). Без подключённых паков пикер не
  вызывает новый маршрут и показывает пустое состояние с подсказкой подключить пак.
- Пикер **не** расширяет `IBestiaryPickerApi`: используется новый узкий фасад `IBestiaryPackPickerApi`
  с методом `findForVariations(query)` и отдельный DTO `BestiaryPackCreatureQuery` (B6 §7);
  `BestiaryQuery`/`pickerQuery` из B5 не меняются. `BestiaryPicker.vue` получает prop
  `variationIds: number[]`; в этом режиме селектор области скрыт, `gameId` не отправляется, а пустой
  `variationIds` показывает «Подключите пак бестиария» и не делает запрос. Обязательный `scope` в
  `BestiaryPackCreatureQuery` вычисляется из выбранных вариаций (все вариации одного пака имеют
  одинаковый `scope`), а не выбирается пользователем; сервер B6 это перепроверяет. Каждый элемент результата
  несёт `variationId`; список ключуется парой `creatureId:variationId`, а выбор хранится в `selectedId`
  **и** `selectedVariationId` — иначе одно существо из двух вариаций неразличимо. `pickerSpawnData()`
  передаёт `variationId` в `SpawnBestiaryData`.
- `SpawnBestiaryData` и `SpawnBestiaryInput` (B3) получают необязательный `variationId` — в PHP как
  `OptionalInt $variationId` (обязательный последний параметр DTO, как `OptionalInt $sessionId`).
  `GameApi.spawnBestiary()` собирает payload **вручную, по полям** (`payload` из 5 ключей + условие
  для `sessionId`), поэтому без явной строки `if (data.variationId !== undefined)
  payload.variationId = data.variationId;` поле молча потеряется; то же для `mockGameNpcs.spawnBestiary`.
  `GameBestiarySpawnHttp` (4 → 5 зависимостей) читает `OptionalInt` и вызывает
  `GameBestiaryPacks::assertSpawnAllowed()` до спавна — **только если `variationId` задан**; при
  `null` сохраняется путь B3 (черновик, старый клиент). Проверка работает и на повторе, потому что
  вызывается на HTTP-входе. `GameBestiarySpawner::spawnBatch()` получает
  **9-й необязательный параметр** `?int $variationId = null`. Ключ добавляется в `body()`
  **только при `$variationId !== null`**: `GameReplayTransaction::find()` сравнивает тела команд
  по `json_encode` всех ключей, и безусловный `variationId => null` сделал бы старую команду B3
  несовместимой с новым кодом. Для разных вариаций с одним idempotency key тела всё равно разные —
  конфликт по телу сохраняется. **Новой зависимости в конструктор спавнера не добавляется** (7 уже
  потолок). Повтор команды из `game_command` не перепроверяет доступ: `GameReplayTransaction`
  коротко замыкается на сохранённом результате, поэтому проверка живёт только в
  `GameBestiarySpawnHttp::spawn()` до вызова спавнера. История боя воспроизводится даже после
  `detach`/деактивации пака; это осознанное решение, его нужно
  покрыть тестом. Вызов без `variationId` сохраняет поведение B3 (игровые черновики и старые команды).
- `game.spawnBestiary`, `game_command`-идемпотентность, `creatureId`/`batchId` в `game_npc`,
  сворачивание пачки «Волки ×3» — **без изменений**.

## 6. Vue

- Game API: `IGameApi.ts`, `GameApi.ts`, `mockGameApi.ts` получают `attachBestiaryPack`,
  `detachBestiaryPack`, `getBestiaryPacks`; DTO — плоской кучей в `Game/Dto/` (папки `Dto/Game/` в
  модуле нет). Ошибка `BESTIARY_REVISION_MISMATCH` приходит как **`GameApiError.code`**: `runAction`
  возвращает `ActionError`, `GameApiError.fromActionError()` сохраняет `code` и `details`.
  `ActionFailure` в цепочке GameApi не используется — проверка `instanceof ActionFailure` сработала
  бы ложно. Для маршрутов B6 та же ошибка приходит как `BestiaryApiError.code`.
- Диалог «Подключить пак бестиария» живёт в Game: выбор пака и вариации через уже существующие
  `bestiary.findPackPage` + `bestiary.getPack`, кнопки подключения и создания вариации. Селектор
  пространства/ревизии доступен через `useSpaceCatalog`/`useSpaceRevision` из `RuleSpace/init.ts`
  (как в `GameForm.vue`).
- `NpcsTab.vue` и `InitiativeDialog.vue` получают список подключённых вариаций через
  `getGameApi().getBestiaryPacks(gameId)` (в `InitiativeDialog` `gameId` уже есть) и передают
  `variationIds` в динамически импортируемый пикер; элементы результата передают `variationId` в
  `spawnBestiary`. Загрузка: в `NpcsTab` — в существующем `watch(() => props.gameId, ...)`, в
  `InitiativeDialog` — в `watch(() => props.open, ...)`. Пикер монтируется через `v-if` при открытии
  и сам делает `onMounted load()`, поэтому он дополнительно следит за
  `watch(() => props.variationIds, load)` — иначе первый запрос уйдёт с пустым списком, пока packs
  ещё грузятся.
- Обработка несовпадения ревизии: сейчас `BestiaryPicker.spawn()` превращает любую ошибку в строку.
  Пикер добавляет emit `spawnError` с `{ code, message }`; хост ловит `code ===
  'BESTIARY_REVISION_MISMATCH'`, показывает сообщение и открывает динамически импортированный
  `BestiaryPackVariationDialog.vue` (B6 §7). Диалог подключения обрабатывает тот же код от
  `game.attachBestiaryPack`.
- Статический импорт `Bestiary/Component/*.vue` в Game запрещён; новые DTO/Interface/Constant — по
  публичной поверхности. Bestiary по-прежнему не знает про `game_session`/`game_battle`; новые
  статические импорты Game из Bestiary не добавляются (унаследованный долг B3/B5 не расширяется).
- Мок: `mockGameApi` с подключёнными вариациями, сценарий `BESTIARY_REVISION_MISMATCH`, создание
  вариации и деактивация.

## 7. Тесты

- PHP unit: `attach/detach`, идемпотентность, ведущий/не-ведущий, `personal`-пак владельца,
  `shared`-пак подключает не-администратор, `completed`-игра (запись запрещена, чтение есть),
  деактивированная вариация, несовпадение ревизии с detail-полями, вариация из чужого пака,
  деактивированный пак (`attach` и новые спавны запрещены, история доступна, повторный `attach`
  no-op), `assertSpawnAllowed` при спавне, `variationId = null` пропускает проверку, совпадение тела
  старой команды B3 (без `variationId`) при повторе новым кодом.
- MySQL: установка новой карты через `GameBestiaryPackSchema` и фикстуру, уникальность
  `(game_id, variation_id)`, каскад по `game_id`, отсутствие FK на вариацию, спавн с `variationId`
  и без него (включая тело команды и повтор), проверка что `detach` не трогает `game_npc`;
  `GameBestiaryPackTable::class` добавляется в список `GameMysqlTables::drop()` — иначе таблица
  остаётся между тестами.
- Vitest: диалог подключения, передача `variationIds` в пикер, пустое состояние, комбинация ключа
  `creatureId:variationId`, гонка загрузки packs, проброс `spawnError` и сценарий
  `BESTIARY_REVISION_MISMATCH` через `GameApiError.code`, мок; отдельный тест, что `variationId`
  доходит до тела `game.spawnBestiary` (иначе payload собирается вручную и поле теряется).
  `vue-tsc --noEmit`, `lint`, `format`.
- `composer maps` / `maps-check` / `docs-check`.

## 8. Критерии готовности B7

- К игре можно подключить один или несколько паков; пикер показывает существ только из них
  (объединение вариаций) и передаёт `variationId` в спавн.
- Вариация другой ревизии не подключается — предлагается создать вариацию под ревизию игры.
- Отключение и деактивация пака не ломают уже заспавненных NPC; бой, инициатива, чат и заметки
  работают как в B3.
- `GameSchema` и `GameBestiarySpawner` не получили новых зависимостей; новых пересечений
  `Bestiary ↔ Game` нет; двухветвенный боевой контур без изменений.
