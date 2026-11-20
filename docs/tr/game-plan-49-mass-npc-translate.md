# План 49 — массовый перевод НПС на ревизию игры

**Статус:** ~В РАБОТЕ~, 2026-11-20 — PHP, HTTP, API/мок, Vue и диагностика пропусков реализованы; локальная самопроверка зелёная, ручная проверка UI и полный гейт впереди

**Реализация:** ~PHP~, ~VUE~, ~МОК~.

**Опираться на:** ~PHP~ (`GameNpcs`, `GameNpcDocument`, `GameNpcRepository::getListAfter()`,
`GameNpcHttp`, `GamePortFactory`, `GameSessionRepository::findSessionId()`,
`GameEconomyConflictException`, `ClassQualitySniff`, [`game-plan-06.md`](game-plan-06.md),
[`php-coding-standards.md`](php-coding-standards.md)),
~VUE~ (`NpcMigrationDialog.vue`, `NpcsTab.vue`, `GameApi`, `needsNpcMigration`,
[`frontend-rules.md`](../../draft-front_1.2ds/frontend-rules.md)),
~МОК~ (мок NPC как контракт ответов, не источник правил перевода).

**Родитель:** [`game-roadmap.md`](game-roadmap.md) G6, продолжение плана 06.

Цель: у ведущего появляется кнопка «Перевести всех» и попап, который батчами
переводит НПС игры на текущую ревизию. Автоматически переезжают только те НПС,
**пересборка которых на новой ревизии ничего не изменила**. У кого изменения
есть (стали недоступны способности, изменились характеристики, не выполняются
требования) — остаются на старой ревизии и разбираются поодиночным
`NpcMigrationDialog` (кроме НПС с `spaceCode`, отличным от игрового, — там
поодиночный перевод по канону плана 06 тоже недоступен, см. §7). «Изменения есть
или нет» решает **бэкенд**, не фронт.

## 1. Сверка с текущим кодом

- `game.update` (`GameHttp::update()`) меняет `rules_revision` и **не трогает НПС** —
  это канон плана 06 (строки 11, 27, 102, 169). Новый заход его не меняет.
- Поодиночный перевод: `game.translateNpc` → `GameNpcHttp::translate()` →
  `GameNpcs::translate()`. Серверный ремап по `code` лежит в
  `GameNpcs::remapReport()` → `ICharacterSheetEngines::remap()` →
  `CharacterRevisionRemap::remap()`; запись — `GameNpcRepository::save()` с CAS
  `ConditionalCas('actual_version', …)`. `kind !== 'ok'` ничего не пишет.
- **CAS на NPC бросает `GameEconomyConflictException`** (не `GameConflictException`!).
  Это отдельный final-класс `GameException` с `getCurrentVersion()` и
  `getCurrentSheet()`; именно его надо ловить при пересборке батча.
- `GameNpcDocument::sameDocument()` уже делает каноническое сравнение JSON с
  сортировкой ключей; точный прецедент «пересобрал и сравнил» есть в
  `GameNpcs::backfillFresh()` (`$this->documents->sameDocument($document, $version)`).
- Признака «без изменений» на бэке нет: `CharacterRevisionRemap::remap()` возвращает
  `changed`, но `CharacterSheetEngine::remap()` его выбрасывает и отдаёт только
  `kind, problems, revision, choices, sheet, name`. Фронтовый
  `isEmptyMembershipDiff()` — 531 строка с резолвом правил; портировать его не нужно.
- `GameNpcRepository::getListAfter($gameId, $cursor, $limit)` — готовая keyset-пагинация
  `id > cursor`, `ORDER BY id ASC`, limit 1..10000. Ответ `GameNpcRecord` содержит
  `version`, `visibility`, `actualVersion`, `name`. **Метода подсчёта строк нет**:
  для `total` добавляется `countByGame()` с `ListQuery(..., countTotal: true, select: ['id'])`
  и чтением `ListResult::total()` (прецедент — `TableList::optionalTotal()`).
- Активная сессия проверяется через `GameSessionRepository::findSessionId($gameId): ?int`
  (тот же вызов использует `GameSessions::start()`).
- **Потолок зависимостей:** стандарт запрещает *более* 6 зависимостей конструктора
  (`php-coding-standards.md:143`); у `GameNpcs` и `GameNpcHttp` ровно по 6 — добавлять
  нельзя. Значит, HTTP-фасад для action делается отдельным классом. Для него достаточно
  4 зависимостей: `roleOf()` в `GameNpcHttp` берёт роль через `IGames::getMember()`,
  отдельный репозиторий участников не нужен.
- **Потолок размера класса:** `GameNpcs.php` уже занимает строки 25–511 (487 строк)
  при лимите phpcs 500 (`ClassQualitySniff::MaximumClassLines`). Translate-часть —
  `translate()` (30), `remapReport()` (23), `translatedReport()` (21), `runBuild()`
  (27) и `assertVersion()` (6) — это ~107 строк. её вынос оставляет ~400 строк.
  `ICharacterSheetEngines` в `GameNpcs` используется **только** в `runBuild()` и
  `remapReport()`, поэтому он заменяется в конструкторе на новый `GameNpcTranslate`:
  зависимостей по-прежнему 6. `GameNpcHttp` не меняется — в `GameNpcs` остаётся
  тонкий `translate()`-делегат.
- На фронте `NpcMigrationDialog.vue` уже умеет поодиночный перевод и вызывается
  из `NpcsTab.vue:490`. Кнопки вкладки НПС перенесены в глобальный топбар через
  `<Teleport to="#editor-actions" defer>` (решение плана 48, follow-up).
- `needsNpcMigration()` считает лист устаревшим и по ревизии, **и по `spaceCode`**;
  пустой лист (`version === null`) не переводят. Мок хранит `version` плоским объектом
  (без `sheet`), поэтому мок не может буквально повторить сравнение `choices`+`sheet` —
  см. §6.

## 2. Границы

Входит:

- action `game.translateNpcs` — один батч `limit` НПС, курсор в запросе/ответе;
- кнопка «Перевести всех» в топбаре вкладки НПС (только ведущий);
- попап с прогрессом и тремя счётчиками: переведено / не нуждались / были изменения;
- проверка «изменений нет» на бэке: каноническое сравнение `choices` + `sheet`
  пересобранной версии с сохранённой, плюс `kind`/`problems`;
- защита от гонки CAS и от смены состояния игры между батчами.

Не входит:

- фоновый агент, отложенные задачи, таблица прогресса — **запрещено** (между тиками
  можно стартовать сессию);
- автоматический перевод внутри `game.update` — ревизия по-прежнему только число;
- правка `game.translateNpc` и поодиночного `NpcMigrationDialog`;
- перевод НПС с изменениями (они остаются на ручной миграции);
- отмена/откат уже переведённых НПС и «перевести обратно»;
- новые поля в `npc.version`, новые таблицы и схемы;
- виртуализация списка НПС и изменение `game.getNpcList`;
- изменение `name`/`visibility` как отдельная цель захода (сохраняем значения по канону
  одиночного перевода);
- починка поодиночного `game.translateNpc` для НПС с другим `spaceCode` (при
  равной ревизии он по плану 06 отвечает `GAME_INVALID`) — отдельный пробел,
  в заходе учитывается как `changed`, но не исправляется.

## 3. Решения

| Решение | Обоснование |
| --- | --- |
| Батчи крутит фронт, шаг = 50 НПС | Нет фонового агента ⇒ нет окна между тиками, в которое можно стартовать сессию; 50 — достаточно мелкий шаг, чтобы один HTTP-запрос не упирался в таймаут |
| `limit` — параметр запроса, по умолчанию 50, жёстко 1..50 | В тестах ставим 1 (тестовых НПС меньше 50), в проде — 50; позже цифра поднимается по факту скорости. Ограничение 1..50 проверяется в HTTP-фасаде; фронт держит те же 50 в `Constant/Npc/NPC_MASS_TRANSLATE_BATCH_SIZE.ts` |
| Курсор `cursorNpcId` в запросе и `nextCursorNpcId` в ответе | Не нужна таблица прогресса; повтор после сбоя продолжается с последнего id. Ключи разные намеренно: входной курсор и новая позиция не смешиваются |
| «Изменений нет» = совпали `choices` + `sheet` после ремапа | Ловит и недоступные способности, и изменившиеся характеристики, и требования через `problems`; не дублирует 500 строк `membershipDiff.ts` |
| `kind !== 'ok'` или непустые `problems` — тоже «изменения» | Это как раз «стали недоступны / не выполняются требования» из формулировки задачи |
| Пустой лист и уже актуальный лист — «не нуждались» | Пустой лист по плану 06 не переводят; актуальный лист совпадает с `needsNpcMigration() === false` |
| Любой `spaceCode` строки, отличный от `spaceCode` игры → `changed` без ремапа | Случай редкий, но реальный. При равной ревизии ремап с источником = цели прошёл бы успешно; при разных ревизиях он ищет обе в пространстве игры. В обоих случаях НПС молча сменил бы мир. Ручная миграция для такого НПС по плану 06 недоступна (старый пробел, в заходе не чинится) |
| Записывать полный пересобранный `npc.version`, а не только номер ревизии | Иначе в `choices` останутся мёртвые коды правил и `GameNpcSheetRefresh` разойдётся на чтении |
| Новый HTTP-фасад, а не метод `GameNpcHttp` | В `GameNpcHttp` 6 зависимостей (потолок стандарта); нужны ещё `GameSessionRepository` и guard |
| Вся translate-логика — в `GameNpcTranslate`, батч — в `GameNpcMassTranslate` | `GameNpcs` уже 487 из 500 строк; вынос снимает потолок, а `remapForRevision()` становится естественным публичным методом своего сервиса, а не «дырой» в `GameNpcs` |
| `GameNpcs` сохраняет тонкий `translate()`-делегат | `GameNpcHttp` и `game.translateNpc` не меняются: маршрут, вход и поведение те же |
| Guard на **каждом** батче: игра не `completed`, активной сессии нет | Пользовательский страх: сессию могут стартовать во время цикла |
| CAS-конфликт не роняет цикл | Другой ведущий мог перевести тот же NPC; перечитать и посчитать результат |
| `total` считается отдельным `COUNT` на батч; фронт фиксирует первое значение | Попап показывает «обработано из всех»; неизменный знаменатель не дёргается при росте числа НПС |

## 4. Бэкенд

### 4.1. Action и HTTP

- `Dto/Action/TranslateGameNpcsInput.php`: `public readonly int $gameId`,
  `public readonly int $cursorNpcId = 0`, `public readonly int $limit = 50`.
  Как и у `TranslateGameNpcInput`, конструктор **не валидирует** — валидация в фасаде.
- `Action/TranslateGameNpcsAction.php` implements `IActionHandler`, один `handle()` —
  тонкий delegate в `GameNpcMassTranslateHttp::translateNpcs()` (по образцу
  `TranslateGameNpcAction`).
- `Service/GameNpcMassTranslateHttp.php` — **новый фасад**, 4 зависимости:
  `IUserAccess`, `IGames`, `GameNpcMassTranslate`, `GameSessionRepository`.
  - `assertEditor()`/`roleOf()` копируются из `GameNpcHttp` (владелец, `gm`,
    `game.edit_all`; иначе `GAME_NOT_FOUND`; роль — через `$this->games->getMember()`);
  - валидация: `$limit < 1 || $limit > 50` или `$cursorNpcId < 0` →
    `ActionException('INVALID_PARAMS', …)` (по образцу `GameNpcList::assertLimit()`);
  - `$this->sessionRepository->findSessionId($gameId) !== null` → `GAME_INVALID`
    («нельзя переводить НПС во время сессии»);
  - проверка **editor + session на каждом вызове**, то есть на каждом батче;
  - проверку `completed` делает сам батч через `GameNpcs::openGame()` — здесь не дублируем;
  - делегирует в `$this->massTranslate->translateBatch($gameId, $cursor, $limit)`.
- **Контракт JSON (фиксирует обе стороны):**
  - запрос: `{ gameId: int, cursorNpcId: int, limit: int }`;
  - ответ: `{ processed: int, translated: int, unchanged: int, changed: int,
    total: int, nextCursorNpcId: int, done: bool }`.
- `Repository/GameNpcRepository.php`: добавить `countByGame(int $gameId): int` по
  образцу `UserGroupMemberRepository::countInGroups()` — `$this->npcRecords->getList(
  ListQuery::fromOptions(['filter' => ['game_id' => $gameId], 'select' => ['id'],
  'limit' => 1, 'countTotal' => true]))`, результат `(int) $result->total()`.
- `module.config.php`: добавить `use` для `TranslateGameNpcsAction`, фабрику в `dependencies`
  рядом с `TranslateGameNpcAction` (`new TranslateGameNpcsAction(
  (new GamePortFactory())->createNpcMassTranslateHttp($serviceLocator))`) и маршрут
  `'game.translateNpcs'` с `'csrf' => true` рядом с `'game.translateNpc'`.
- `GamePortFactory`: новый метод `createNpcMassTranslateHttp(IServiceLocator): GameNpcMassTranslateHttp`
  рядом с `createNpcHttp()`; переиспользует `$this->create()`, `$this->userAccess()`,
  `new GameNpcRepository($gateway)`, `new GameNpcs(...)`, `new GameNpcTranslate(...)`,
  `new GameNpcMassTranslate(...)` и `new GameSessionRepository($gateway)`. Сборка
  `GameNpcs` повторяется — вынести приватный хелпер `npcs()` внутри фабрики, чтобы
  все точки сборки nontrivial-объектов использовали один и тот же `GameNpcTranslate`
  (фабрика — точка сборки, не доменный сервис).

### 4.2. Сервисы `GameNpcTranslate` и `GameNpcMassTranslate`

**`Service/GameNpcTranslate.php`** — новый доменный сервис, 3 зависимости:
`ICharacterSheetEngines`, `GameNpcDocument`, `GameNpcRepository`. В него цельно
переезжают из `GameNpcs`: `translate()`, `remapReport()`, `translatedReport()`,
`runBuild()`. `assertVersion()` тоже переезжает, но становится **публичным**:
`change()` и `backfillFresh()` остаются в `GameNpcs` и продолжают проверять CAS
через `$this->translator->assertVersion()` — дублировать правило не нужно.
Публичный API:

```
translate(GameNpcRecord $record, GameRecord $game, int $expectedActualVersion,
          ?array $choices, ?string $name, ?array $sheet): array
remapForRevision(GameNpcRecord $record, GameRecord $game, int $sourceRevision): array
build(array $choices, GameRecord $game, ?array $sheet,
      ?int $revision, ?array $previousSheet): array
assertVersion(GameNpcRecord $record, int $expectedActualVersion): void
```

`remapForRevision()` публичен потому, что это осмысленная операция своего сервиса,
а не «дыра» в `GameNpcs`. `GameNpcs` сохраняет тонкий `translate()`-делегат (вызов
нового сервиса), поэтому `GameNpcHttp`, `TranslateGameNpcAction` и маршрут
`game.translateNpc` остаются как есть. `seedChoices()` и `changedReport()` остаются
в `GameNpcs` (это создание и правка на той же ревизии, не перевод). Все бывшие
вызовы `runBuild()` — в `add()`, `change()`, `changedReport()` и `rebuildFresh()`
(через `backfillFresh()`) — заменяются на `$this->translator->build()`.

**`Service/GameNpcMassTranslate.php`** — новый сервис батча, 4 зависимости:
`GameNpcs` (guard `completed` через `openGame()`), `GameNpcTranslate`,
`GameNpcRepository`, `GameNpcDocument`.

```
translateBatch(int $gameId, int $cursor, int $limit): GameNpcMassTranslateResult
translateIfUnchanged(GameNpcRecord $record, GameRecord $game): string
```

- `$game = $this->npcs->openGame($gameId)` — guard `completed` **внутри батча**;
- `$records = $this->npcRepository->getListAfter($gameId, $cursor, $limit)`;
- для каждого `$record` — `translateIfUnchanged($record, $game)`;
- счётчики результата: `processed` = число прочитанных строк, остальные — по исходу;
- `total = $this->npcRepository->countByGame($gameId)`;
- `nextCursorNpcId = id последней строки` (или входящий `$cursor`, если строк нет);
- `done = count($records) < $limit`. Ровно `limit` строк означает «может быть ещё» —
  после полного батча придётся один пустой запрос; это допустимо. Пустой батч
  возвращает `done = true` и тот же курсор.

Per-NPC evaluator публичный **намеренно**: это test seam для CAS — в тесте можно
передать устаревшую `GameNpcRecord` и получить конфликт детерминированно:

```
translateIfUnchanged(GameNpcRecord $record, GameRecord $game): string
```

Возвращает `translated` / `unchanged` / `changed`:

1. Не читать документные методы до проверки формы: если `$version['choices']` или
   `$version['sheet']` не является непустым ассоциативным массивом, нет int
   `$version['rulesRevision']` → `unchanged` (защита от битой строки). Далее:
   **`spaceCode` строки отличается от `spaceCode` игры (или ключ отсутствует) →
   сразу `changed` без ремапа при любой ревизии**: `remapForRevision()` ищет обе
   ревизии в пространстве игры, иначе НПС мог бы молча сменить мир. Далее, если
   ревизия равна ревизии игры → `unchanged`; это ровно `!needsNpcMigration()`
   плюс защита от битой строки. `?? null` обязателен: старые строки могут не
   иметь ключа `spaceCode`, прямое обращение дало бы warning.
2. `$this->translator->remapForRevision($record, $game, $sourceRevision)`, где
   `$sourceRevision` — тот int `$version['rulesRevision']`, что прочитан в п. 1
   (тот же движок, что `game.translateNpc`). `GameInvalidException`, `kind !== 'ok'`
   или непустые `problems` → `changed`, записи нет.
3. `$next = $this->documents->version($game, $report)` — ровно как в `translate()`;
   третий аргумент с ревизией игры подразумевается по умолчанию.
4. Проекция `$projection(v) = ['choices' => v['choices'], 'sheet' => v['sheet']]`.
   Сравнить `$this->documents->sameDocument($projection($record->getVersion()),
   $projection($next))`. `rulesRevision`/`spaceId`/`spaceCode` **исключены**: иначе
   сравнение всегда различалось бы. Не совпало → `changed`.
5. Совпало → `$this->npcRepository->save($record, $report['name'], $next,
   $record->getVisibility())` (CAS внутри `save()`), success → `translated`.
   Имя берётся из отчёта сборки — **ровно как в одиночном `translate()`**; отдельного
   переименования заход не делает.
6. `GameEconomyConflictException` → `$fresh = $this->npcRepository->getById($record->getId())`;
   если `$fresh->getVersion()['rulesRevision'] === $game->getRulesRevision()` и
   `($fresh->getVersion()['spaceCode'] ?? null) === $game->getSpaceCode()` →
   `translated` (конкурент уже перевёл), иначе → `changed`.
   `GameNotFoundException` (строку удалили) тоже даёт `changed` и не роняет батч.
   Непредвиденные ошибки (битое поле при `save()`, пропавшая в движке ревизия)
   всплывают и останавливают цикл — тихого провала быть не должно.

Методы `translateIfUnchanged()` и `translateBatch()` держатся в пределах маркеров
`php-coding-standards.md` (≤30 строк на метод, ≤3 логических связей в условии,
Cognitive Complexity ≤8): проверка формы, классификация `kind`/`problems`,
проекция и разбор CAS выносятся в короткие приватные хелперы. Это требование к
дизайну, а не обход phpcs: точечных `phpcs:disable` в заходе нет.

Новый `Dto/GameNpcMassTranslateResult.php`: приватные readonly-поля `translated`,
`unchanged`, `changed`, `total`, `nextCursorNpcId`, `done`; конструктор принимает
эти шесть значений (лимит phpcs — 6 зависимостей конструктора, `phpcs:disable`
не нужен), `getProcessed()` возвращает сумму трёх счётчиков, геттеры и
`toJson(): array` отдают ключи из §4.1, включая `processed`.
**Инкрементных методов нет**: readonly-свойства в PHP нельзя переприсваивать,
поэтому счётчики копятся в локальных переменных `translateBatch()` и один раз
передаются в конструктор результата (как в `GameNpcResourceBackfillResult`).

**Важно:** теги NPC (планы 47/48) в `npc.version` не живут; перевод их не трогает.
`name`/`visibility` сохраняются те же, что и при поодиночном переводе.

## 5. Фронтенд

- `Dto/NpcMassTranslateBatch.ts`: `{ processed, translated, unchanged, changed,
  total, nextCursorNpcId, done }` — один DTO и для одного батча, и для накопленного
  прогресса попапа. Парсить ответ через явное приведение полей, как остальные DTO в `GameApi`.
- `Constant/Npc/NPC_MASS_TRANSLATE_BATCH_SIZE.ts` — `50` (статический справочник по
  `frontend-rules.md` §2), при необходимости правится в одном месте вместе с лимитом бэка.
- `GameApi.translateNpcs(gameId: number, cursorNpcId: number, limit: number,
  signal?: AbortSignal): Promise<NpcMassTranslateBatch>` →
  `engine.runAction('game.translateNpcs', { gameId, cursorNpcId, limit }, signal)`;
  ошибки через `GameApiError.fromActionError`. Добавить в `Interface/IGameApi.ts`.
- `Service/GameNpcMassTranslateService.ts` — класс-сервис (доменная логика цикла
  вне компонента, stateless), синглтон в `Service/Instance/gameNpcMassTranslateService.ts`
  (один экспорт на файл, по `frontend-rules.md` §2):
  - `runAll(gameId, onProgress, signal?)`: пока `!batch.done`, зовёт API с
    `cursorNpcId`, аккумулирует счётчики, `total` берёт из **первого** батча,
    отдаёт прогресс в колбэк;
  - `AbortSignal` пробрасывается в `runAction`; `AbortController` живёт в диалоге;
  - ошибка останавливает цикл и всплывает (F17, без тихого провала).
- `Component/Detail/NpcMassMigrationDialog.vue`:
  - `v-model:open`, `gameId`, `spaceCode`, `rulesRevision`; при открытии — `runAll()`,
    при закрытии — `abort()`;
  - состояния F17: загрузка / прогресс / ошибка с повтором / готово;
  - прогресс-бар `processed / total`, три счётчика с подписями «Переведено»,
    «Не нуждались», «Были изменения — не переведены»;
  - кнопка «Закрыть» активна после завершения; при ошибке — сообщение и повтор;
  - `emits('finished')` — `NpcsTab` обновляет список и открытую карточку;
  - при повторном открытии после прерывания цикл стартует заново с курсора 0
    (уже переведённые НПС попадут в «не нуждались»).
- `NpcsTab.vue`: кнопка «Перевести всех» в существующий `<Teleport to="#editor-actions" defer>`
  внутри `<template v-if="active">`, с
  `v-if="canManage && rulesRevision !== null && spaceCode !== null"` (условия
  `needsNpcMigration()`). По клику открывает новый диалог. Поодиночный
  `NpcMigrationDialog` остаётся.

## 6. Мок

- `Mock/mockGameNpcs.ts`: экспортировать `translateNpcs(gameId, cursorNpcId, limit)`,
  режущий `gameNpcs` по `id > cursorNpcId` до `limit`. У мока плоский `version`,
  поэтому правило упрощается по contract-only принципу:
  - `version === null` или `!needsNpcMigration(npc, game)` → `unchanged`;
  - «изменения» помечаются демо-признаком на НПС с устаревшей ревизией (например,
    способность `night-vision` на ревизии 6 при целевой 12) → `changed`;
  - остальные → `translated`: в мок-строке обновляются `rulesRevision`/`spaceCode`
    и `actualVersion += 1`.
  - `done = count(страница) < limit`, `nextCursorNpcId = id последней строки`,
    `total = gameNpcs.filter(gameId).length`.
- `Mock/mockGameApi.ts`: подключить как `translateNpcs: mockNpcs.translateNpcs`
  рядом с `translateNpc: mockNpcs.updateNpc`.
- **Важно для тестов:** в текущих фикстурах `gameNpcs` все НПС, кроме id 2, имеют
  `version === null`, а id 2 помечен демо-признаком `changed`. Поэтому ветка
  `translated` в моке сама не сработает. Фикстуры `gameNpcs` **не трогаем**: тест
  мока заводит временную строку с непустым `version` на ревизии ниже игровой и тем
  же `spaceCode` (без демо-признака) и возвращает фикстуры после теста. В демо
  счётчик «Переведено» останется нулевым — это ожидаемо.
- Тесты мока проверяют сдвиг курсора, `done` на короткой странице и три счётчика,
  включая ветку `translated` на временной строке.

## 7. Канон и совместимость

- `game.update` по-прежнему только меняет номер ревизии; план 06 не переписывается,
  в него добавляется только ссылка на новый ручной action.
- `game.translateNpc` не меняется: Action, HTTP-фасад и маршрут остаются на месте,
  `GameNpcs::translate()` становится делегатом в `GameNpcTranslate` с тем же телом
  логики и тем же контрактом (CAS по `expectedNpcActualVersion` — `GameConflictException`,
  запись NPC — `GameEconomyConflictException`). Массовый action — отдельный вход без
  `expectedNpcActualVersion` (CAS берётся из прочитанной строки).
- Версия `actual_version` у переведённых НПС увеличивается на 1, ровно как при
  поодиночном переводе; у непереведённых — прежняя.
- Счётчик «не нуждались» включает НПС уже на ревизии игры (при совпадающем
  `spaceCode`) и НПС с пустым/битым листом.
- «Были изменения» — это `kind: conflicts`, непустые `problems`, расхождение
  `choices`/`sheet`, `GameInvalidException` от ремапа и любой `spaceCode`,
  отличный от `spaceCode` игры (при любой ревизии). Такие НПС остаются на старой
  ревизии; массовая кнопка их не трогает. Для равной ревизии поодиночный
  `game.translateNpc` и так отвечает `GAME_INVALID` (канон плана 06, строка 62) —
  старый пробел в заходе не чинится, такой НПС считается `changed`, а не
  переводится молча.
- Проверка активной сессии — на каждом батче; если сессию открыли посреди цикла,
  следующий же запрос вернёт ошибку и попап остановится.
- Ошибки нового action — те же коды, что у `game.translateNpc`: `AUTH_REQUIRED`
  (нет актора), `GAME_NOT_FOUND` (нет игры или нет `game.edit`/`gm`/`edit_all`),
  `GAME_INVALID` (completed или открытая сессия), `INVALID_PARAMS` (`limit` вне
  1..50 или отрицательный курсор). CAS отдельной строки внутри батча гасится и
  наружу `GAME_CONFLICT` не уходит.
- Никаких новых таблиц, колонок, SSE-событий и правок FilterBar/тегов.

## 8. Тесты

PHP (файл `modules/Roleplay/Game/tests/GameNpcMassTranslateMysqlTest.php`,
suite **`db`** из `phpunit-db.xml.dist`, запуск `composer test:db`):

- игра rev1 → rev2; три НПС: чистый, с «изменениями» (недоступная способность /
  расхождение sheet), уже на rev2;
- «изменения» в Mysql-фикстуре делаются детерминированно: взять лист созданного
  НПС, добавить в `choices` код правила, которого нет в rev2, и записать его
  через `replaceVersion()` (сам поднимет `actual_version`); просто добавить
  `needs_work`-правило в ревизию недостаточно — `GameNpcMysqlTest::testTranslateAndSessionGate`
  показывает, что такой НПС переводится без изменений;
- батчи `limit=1`: курсор сдвигается, `done` только на **пустом** батче после
  последней полной страницы (3 строки по 1 — это 4 запроса, четвертый пустой;
  правило «ровно `limit` ⇒ может быть ещё» из §4.2); счётчики `1/1/1`, итог —
  только чистый НПС получил rev2 и `actualVersion + 1`;
- отдельный кейс «чистый НПС перевёлся»: защита от ложного `changed` из-за
  runtime-полей `sheet` (если проявится — уточнить проекцию по факту);
- отдельный кейс «другой `spaceCode`» → `changed` без вызова ремапа и без записи;
  проверить обе ветки — равная ревизия и ревизия ниже игровой. Проверка
  поведенческая: `GameNpcTranslate` final, подставной экземпляр невозможен, поэтому
  asserting по отсутствию записи (`actual_version` и ревизия не изменились);
- повторный прогон идемпотентен: счётчики те же и записей нет (изменённый НПС
  остаётся на старой ревизии и снова попадёт в `changed`, а не в `unchanged`);
- `completed` и открытая сессия → отказ до чтения строк;
- CAS-конфликт: прочитать строку, внешне перезаписать её `version` через
  `replaceVersion()` с листом целевой ревизии (этот вызов сам поднимает
  `actual_version` на 1), затем вызвать `translateIfUnchanged()` с устаревшей
  записью — конфликт превращается в `translated` (конкурент доехал до целевой
  ревизии) или `changed` (лист другой), батч не падает;
- права: посторонний/`player` → `GAME_NOT_FOUND`, `gm` и `edit_all` проходят;
- валидация: `limit=0`, `limit=51`, отрицательный курсор → `INVALID_PARAMS`.

Фронт:

- vitest: цикл `GameNpcMassTranslateService` с подставным API (несколько итераций,
  остановка по `done`, аккумуляция счётчиков, фиксация первого `total`, прерывание
  через `AbortSignal`, всплытие ошибки);
- `GameApi.translateNpcs` (парсинг DTO, вызов action, ошибка), мок-батчи;
- точные проверки: `npx vitest run <затронутые файлы>`; итерация —
  `npm run format` → `npm run lint`.

Гейты: `composer stan`, `composer test:unit`, `composer test:db`, `composer maps` /
`maps-check` / `docs-check`, `npx vue-tsc --noEmit`. Полный `bash tools/test-full.sh`
— только после ручной проверки пользователем и его подтверждения.

## 9. Todo

- [x] **php** — `countByGame()`; `GameNpcTranslate` (вынос translate/remap/build,
      тонкий делегат в `GameNpcs`, замена `ICharacterSheetEngines` в конструкторе);
      `GameNpcMassTranslate` с `translateBatch()`/`translateIfUnchanged()`;
      `GameNpcMassTranslateResult`.
- [x] **http** — input/action/фасад с guard и валидацией, маршрут, фабрика.
- [x] **api** — DTO, `GameApi.translateNpcs`, `IGameApi`, мок.
- [x] **vue** — класс-сервис цикла, попап с прогрессом, кнопка в топбаре,
      порядочная кнопка «Перевести» и чип «Требует перехода» в строке списка,
      явный старт цикла кнопкой «Начать», список пропущенных с причинами.
- [x] **diagnostics** — коды причин, сериализуемое `skipped` в батче, серверный
      предпросмотр `game.previewNpcTranslation` и блок отличий в одиночном диалоге
      (см. §13).
- [x] **tests/docs (код)** — Mysql-тест (suite `db`, 7 тестов: батчи/курсор, обе
      ветки «другой `spaceCode`» → `changed`, предпросмотр без записи,
      CAS-конфликт, сессия/валидация, completed, права), unit-тест диагностики,
      vitest (3 файла: цикл, API, мок), карты документации.
- [ ] **tests/docs (проверка)** — ручная проверка UI пользователем и полный гейт
      `bash tools/test-full.sh` по его подтверждению.

## 10. Acceptance

1. У ведущего на вкладке НПС есть кнопка «Перевести всех»; у остальных её нет.
2. Попап показывает прогресс и три итоговых счётчика в терминах задачи:
   «переведено», «не нуждались», «были изменения и потому не переведены».
3. Переводятся **только** НПС, у которых пересборка на новой ревизии не изменила
   `choices` и `sheet` и не дала `problems`. Изменения считает бэкенд.
4. У переведённых НПС `version.rulesRevision` равен ревизии игры, `actualVersion`
   увеличен на 1; остальные НПС не изменены.
5. Цикл идёт батчами по 50 (в тестах по 1), не требует фонового агента и не
   добавляет таблиц; открытая сессия или `completed` останавливают цикл.
6. `game.update`, `game.translateNpc`, теги и `game.getNpcList` работают как раньше; в элементах `game.getNpcList` добавлены только readout-поля `rulesRevision` и `spaceCode` для признака «требует перехода» (поведение и фильтры не меняются).
7. Попап не начинает перевод при открытии: цикл стартует кнопкой «Начать».
8. В попапе перечислены не переведённые НПС с причиной; в одиночном диалоге показывается серверный пересчёт листа, даже если фронтовый отчёт по `choices` пуст.

## 11. Документы захода

- [`game-plan-06.md`](game-plan-06.md) — канон перевода; новый план — отдельный
  ручной вход, не меняющий `game.update`.
- [`game-roadmap.md`](game-roadmap.md) G6 — отметить массовый перевод в заметке.
- [`doc-index.md`](doc-index.md) / [`module-map/index.md`](module-map/index.md)
  — перегенерировать `composer maps`.

## 12. Журнал

| Дата | Запись |
| --- | --- |
| 2026-11-20 | План записан. Пользователь отверг фоновый агент: между тиками можно стартовать сессию. Выбрано: HTTP-батч через UI по 50 НПС (в тестах по 1, позже цифра правится по скорости), кнопка «Перевести всех» → попап с прогрессом и тремя счётчиками. Изменения считает бэкенд; признак «без изменений» — каноническое сравнение `choices`+`sheet` пересобранной версии с сохранённой. |
| 2026-11-20 | Вычитка по коду. Уточнено: `GameNpcs` и `GameNpcHttp` уже имеют по 6 конструкторных зависимостей — новый HTTP-фасад обязателен; готовые точки опоры — `GameNpcRepository::getListAfter()`, `GameNpcDocument::sameDocument()` и прецедент в `backfillFresh()`, `GameSessionRepository::findSessionId()`; `game.update` не трогается, канон плана 06 сохраняется. |
| 2026-11-20 | Вычитка на противоречия. Исправлено: CAS — `GameEconomyConflictException`, а не `GameConflictException`; добавлен `countByGame()` для `total`; валидация `limit`/курсора перенесена в HTTP-фасад; убран двойной `openGame()`; разные ключи контракта — `cursorNpcId`/`nextCursorNpcId`; описаны пустой батч и ровно `limit`; «не нуждались» теперь проверяет `choices` и `sheet` до документных методов; CAS-тест обеспечен публичным `translateIfUnchanged()`; мок переведён на упрощённое правило (плоский `version`); Mysql-тест отнесён к suite `db`; в условии кнопки добавлен `spaceCode`. |
| 2026-11-20 | Вычитка на готовность. Обнаружено: `GameNpcs.php` — 487 строк из 500 по phpcs, батч (~100 строк) туда не помещается. По предложению пользователя вся translate-логика выносится в `GameNpcTranslate`, батч — в `GameNpcMassTranslate`. `ICharacterSheetEngines` заменяется в конструкторе `GameNpcs` на новый сервис — 6 зависимостей сохраняются; `game.translateNpc` не меняется благодаря тонкому делегату. |
| 2026-11-20 | Вычитка на внутренние противоречия. Исправлено: «та же ревизия, другой `spaceCode`» теперь даёт `changed` явно, без ремапа (иначе мог стать `translated` и сменить мир НПС); `assertVersion()` остаётся доступен `change()`/`backfillFresh()` через публичный метод `GameNpcTranslate`; перечислены все бывшие вызовы `runBuild()` (`changedReport()`, `rebuildFresh()`); результат-счётчик строится конструктором, а не инкрементными методами по readonly-полям; добавлены обработка удалённой строки, маркеры качества phpcs и уточнение CAS-теста через `replaceVersion()`. |
| 2026-11-20 | Итоговая сверка с кодом и стандартами. Подтверждено: `countInGroups()` / `ListQuery::fromOptions()` — рабочий прецедент для `countByGame()`; `save()` → `conflictAfterCas()` бросает именно `GameEconomyConflictException`; `CharacterSheetEngine::remap()` действительно выбрасывает `changed`; `game.update` не меняет мир; suite `db`/`composer test:db` и маркеры phpcs (30 строк, Cognitive 8, 6 зависимостей, 500 строк класса) на месте. Исправлено: `spaceCode` читается через `?? null` (старые строки без ключа), `done` в тесте наступает на пустом батче после полной страницы, перечислены коды ошибок нового action, описан детерминированный Mysql-фикстурный «changed» и отмечено, что текущие мок-фикстуры не дают ни одного `translated`. |
| 2026-11-20 | По ответам пользователя: развилка `spaceCode` расширена — любой `spaceCode`, отличный от игрового (в том числе при разных ревизиях), даёт `changed` без ремапа, потому что `remapForRevision()` ищет обе ревизии в пространстве игры; в Mysql-тесте проверяются обе ветки. Мок-фикстуры `gameNpcs` не трогаем: ветку `translated` проверяем только временной строкой в vitest, в демо счётчик «Переведено» остаётся нулевым. |
| 2026-11-20 | Начата реализация. Статус → `~В РАБОТЕ~`. PHP готово: `countByGame()`, `GameNpcTranslate` (тонкий делегат в `GameNpcs`, 360 строк вместо 511), `GameNpcMassTranslate`, `GameNpcMassTranslateResult`, input/action/фасад, маршрут, фабрика. `composer stan` зелёный. Уточнение плана: конструктор результата принимает 6 значений вместо 7 — `processed` вычисляется как сумма исходов, чтобы не вводить `phpcs:disable` на лимит конструкторных зависимостей. |
| 2026-11-20 | Код и тесты готовы. Mysql-тест (suite `db`) — 6 тестов, 234 assertion, включая CAS-конфликт через `replaceVersion()` и обе ветки чужого `spaceCode`; проверка «без ремапа» поведенческая (`GameNpcTranslate` final, подставной экземпляр невозможен). vitest — 3 файла, 6 тестов. Уточнение плана §8: повторный прогон идемпотентен по записям, но изменённый НПС снова попадает в `changed`. `composer stan`, `composer test:unit`, `composer test:db`, `composer maps`/`maps-check`/`docs-check`, `vue-tsc`, prettier и eslint зелёные. Осталось: ручная проверка UI и полный гейт по подтверждению. |
| 2026-11-20 | Ручная проверка пользователя: «Перевести всех» перевело всех кроме НПС «Вторец»; в одиночном диалоге отчёт был пустым. Разбор живой БД: лист Вторца на ревизии 50 при игровой 74, `choices` и `states` совпадают, расходятся только производные значения `sheet` (6 строк от `unconscious`/`maim`/`shock`). Решено правило строгого сравнения не менять, а показать причины. Добавлены: порядочный перевод строки, явный старт «Начать», `skipped` с причинами, серверный предпросмотр. |
| 2026-11-20 | Диагностика полного `composer test:db`: 148 ошибок в `GameStrikeMysqlTest` / `GameWideStrikeMysqlTest` от `RuleRevisionSpecGuard` («spec.action_points_cost») — упрощённые боевые фикстуры объявляют `dodge`/`swing` с нулевой ценой, хотя реальный каталог ревизии 73 гард проходит. Попытка выдать этим карточкам 1 ОД ломает боевые сценарии (проверки трат и отсутствие ресурса в листах), поэтому откатана. Отдельный вопрос: сделать ли исключение для `combat_action` в гарде или привести фикстуры к каталогу. Точечные `test:db` по NPC и `test:unit` зелёные. |
| 2026-11-20 | По жалобе на сырой вывод (`sheet.characteristics[2].delta: -9 → 0`) добавлено читаемое объяснение: `GameNpcTranslationDiagnostics::explain()` группирует по характеристикам/ресурсам/состояниям, имена правил приходят через `ICharacterRuleSlices` в `GameNpcTranslate::explainChanges()`. Выяснено, что расхождение вызвано сменой кода расчёта листа, а не ревизий: спеки `unconscious`/`maim`/`shock`/`action-points` на 50 и 74 идентичны. Unit-тест диагностики (6 тестов), `stan`, `test:unit` (1248), точечный `test:db` (18), `vue-tsc`, vitest (916), prettier/eslint и phpcs/php-cs-fixer зелёные. |
| 2026-11-20 | Часть 1 UI: `MigrationReport` получил необязательные `okLabel` / `hideEmptyMessage` (перевод персонажей не затронут), «Сравнить до/после» в фазе `report` показывает серверные строки, легенда заменена формулой внутри строк диагностики, шапки обоих диалогов NPC получили отступ. Обновлены §13.4 и новый §13.5; точечные тесты диагностики переписаны под новые строки. |
| 2026-11-20 | Часть 2 UI: серверный предпросмотр отдаёт документы `before`/`after`; сравнение переиспользует `membershipDiff()` + `MembershipDiffView.vue` (характеристики и ресурсы, клик по обеим колонкам), кнопка «Сравнить до/после» показывает полный список вместо дублирования отчёта. Добавлен §13.6; vitest 28 тестов, `GameNpcMassTranslateMysqlTest` — 8/8, `composer stan` зелёный. |
| 2026-11-20 | Фикстуры боевых тестов приведены к гарду без ослабления валидатора. В `GameMysqlFixture` добавлен `withTurnResourceCosts()`: если в составе есть ресурс с `auto_add`, он добавляет оплату 1 ОД только тем `action`/`spell`, у которых её нет; миры без ходового ресурса не меняются. Вызов вставлен в `worldWithWeapon()` обоих тестовых классов. Процесс `rest` получил цену шага 1 ОД (его тест переименован и проверяет списание вместо «цена 0 не пишет лист»); защитники в трёх сценариях получили ОД в листе. Оба класса зелёные: 254 теста / 12376 assertion; `cs-check`, `stan`, `test:unit` зелёные. Полный гейт перезапущен. |

## 13. Доработка после ручной проверки (2026-11-20)

### 13.1. Что показала проверка

- Поодиночный перевод был доступен только из карточки НПС, поэтому пользователь
  нажал «Перевести всех». В попапе цикл стартовал сразу при открытии.
- НПС «Вторец» (id 2, игра 1) остался на ревизии 50 при игровой 74. Серверный
  remap дал `kind = ok`, `problems = 0`, `choices` идентичны; отличается только
  производный `sheet`: бонусы ресурсов и характеристики от состояний
  `unconscious`/`maim`/`shock`. По существующему правилу `sameContent()` это
  `changed`, и НПС намеренно оставлен для ручного перевода.
- Фронтовый `MigrationReport` сравнивает только введённые данные (`choices`),
  поэтому показал «ничего не изменилось» и предложил перевод без пояснения.

### 13.2. Решения

1. Правило «переезжают только неизменённые» **не меняется**: расхождение
   производного листа по-прежнему считается изменением.
2. В списке НПС у ведущего появляются чип «Требует перехода» и кнопка
   «Перевести» (как у персонажей). Для этого `game.getNpcList` дополнительно
   отдаёт `rulesRevision` и `spaceCode` сохранённого листа — только readout,
   фильтры и пагинация не тронуты.
3. Попап больше не стартует сам: цикл запускает кнопка «Начать».
4. Батч отдаёт восьмое поле `skipped`: `{npcId, name, reason, details}` для
   каждой не переведённой строки. Коды причин (generic, без кодов карточек):
   `foreign_space`, `invalid_sheet`, `report_problems`, `content_changed`,
   `conflict`. `details` — до 5 строк компактного diff вида
   `sheet.resources[0].bonuses[0].delta: -5 → 1`.
5. Новый read-only action `game.previewNpcTranslation({npcId})` возвращает
   `kind`, `problems`, `changes` из того же `GameNpcTranslate::remapForRevision()`,
   без записи и без инкремента `actualVersion`. `game.translateNpc` не меняется.
6. Одиночный `NpcMigrationDialog` показывает блок «Серверный пересчёт листа»
   рядом с фронтовым отчётом; подпись «Изменений листа нет» заменена на
   «Введённые данные НПС не меняются…».

### 13.3. Новые файлы и проверки

- PHP: `GameNpcTranslationDiagnostics`, `GameNpcTranslateOutcome`,
  `PreviewGameNpcTranslationInput`/`Action`, `GameApi`-аналог на фронте,
  `game.previewNpcTranslation` в `module.config.php`.
- Хелпер diff не знает ни кодов правил, ни карточек — только путь и значения.
- `composer stan`, `test:unit`, `test:db -- --filter GameNpcMassTranslate`,
  `vue-tsc`, точечный vitest — зелёные. Полный гейт — после ручной проверки.

### 13.4. Читаемое объяснение вместо сырых путей (2026-11-20)

Пользователь указал, что `sheet.characteristics[2].delta: -9 → 0` непонятен:
неясно, что такое дельта, какая характеристика и почему она изменилась.
Проверка по коду и БД показала:

- `delta` — сумма записей `sheet.characteristics[i].modifiers` в очках шкалы
  (`CharacteristicNumber`: база 3–5, шаг размера 3); `value` — итог, равный
  `base + 3 × size`;
- `characteristics[2]` — Ловкость; индекс в массиве нестабилен, поэтому имя
  берётся из `characteristicCode` через срез правил;
- спеки `unconscious`, `maim`, `shock`, `action-points` на ревизиях 50 и 74
  идентичны, и пересбор `50 → 50` сегодняшним движком даёт тот же результат,
  что и `50 → 74`: причина расхождения — смена кода расчёта листа осенью 2026,
  а не смена ревизии. На момент проверки состояния в пересборе не участвовали:
  runtime-ключи вливались после compute (`GameNpcSheetRefresh::mergeRuntime`),
  поэтому производные числа считались без штрафов. Первопричина и канонический
  порядок зафиксированы в
  [`character-plan-14-single-sheet-compute.md`](character-plan-14-single-sheet-compute.md).

Решение: `GameNpcTranslationDiagnostics::explain()` группирует отличия по
символам листа и печатает одну строку на характеристику/ресурс/состояние.
Имена правил приходят из `ICharacterRuleSlices::get(spaceId, revision)` через
`GameNpcTranslate::explainChanges()`; хардкода кодов правил нет. Для Вторца:

```
Ловкость: поправка (сумма модификаторов): -9 → 0 оч.; итог: -6 → 3 оч. (база + 3×размер); поправки: «Шок» -9 убрана
Очки Действий: поправки к лимиту: «Потеря сознания» -5 убрана, «Увечье» -1 убрана, «Восприятие» +1 добавлена
```

Неизвестные секции падают обратно на сырой путь, лимит — 5 строк плюс
«и ещё N изменений». Подпись «Сохранённый лист → после перевода» осталась;
вместо отдельной легенды формула встроена прямо в строки диагностики.

### 13.5. Понятный UI при серверных изменениях (2026-11-20)

Пользователь указал на три противоречия на экране: чип «Без изменений» вместе
с текстом «Чистый перенос: ничего не изменилось» при непустом серверном
предпросмотре, отдельную легенду, не привязанную к числам, и пустое «Сравнить
до/после» в фазе отчёта.

- `MigrationReport` получил необязательные `okLabel` и `hideEmptyMessage`.
  Они задаются только в одиночном диалоге NPC: при `serverPreview.changes` или
  `problems` чип переименуется в «Введённые данные без изменений», а пустая
  фраза подавляется. Перевод персонажей не затронут — пропсы не заданы.
- «Сравнить до/после» в фазе `report` показывает строки серверного
  предпросмотра «Сохранённый лист → после перевода»; в фазе `editor` осталось
  сравнение черновика через `characterMigrationService.compareCurrent()`.
- Легенда удалена, формула перенесена в строки
  `GameNpcTranslationDiagnostics::explain()`.
- В `NpcMigrationDialog` и `NpcMassMigrationDialog` шапка получила отступ
  `10px 12px`: `.slide-header` в `SlidePanel` padding не задаёт.

### 13.6. Структурированное сравнение сохранённого листа (2026-11-20)

Ручная проверка показала, что «Сравнить до/после» в фазе `report` показывало
те же строки, что и основной отчёт: `compareResult === result`, поэтому ветка
`result.diffs` была недостижима. Пользователь ожидал ту же характеристику
(«Ловкость») нормально отражённой в обоих местах, с кликом по модификаторам.

- `GameNpcTranslate::preview()` теперь отдаёт `before` и `after` — проекции
  `{choices, sheet}` сохранённого и пересобранного документа. Строки `changes`
  сохранены: они покрывают состояния и нестандартные секции.
- `NpcTranslationPreview` и разбор в `GameApi` получили эти поля; мок отдаёт
  пару документов, чтобы форма работала и без сервера.
- Вместо нового компонента переиспользована связка `membershipDiff()` +
  `MembershipDiffView.vue`: она уже умеет характеристики и ресурсы с попапами
  модификаторов/бонусов. Утилита получила опции `includeUnchanged` и `sections`,
  а также `beforeDetail`, чтобы обе колонки («до» и «после») раскрывались по
  клику; `isEmptyMembershipDiff()` не считает `unchanged` за изменение.
- Основной отчёт показывает только изменившиеся характеристики и ресурсы;
  сырые строки спрятаны в `<details>` «Прочие отличия». Диалог «Сравнить
  до/после» показывает полный список с подписями колонок, убрана недостижимая
  ветка `compareResult` в фазе `report`.
- Имена правил берутся из обеих ревизий — иначе удалённые правила в попапах
  показывались бы как «Удалённое правило (id: …)».
- Лимит ресурса считается из самого сохранённого документа (`base + бонусы`),
  а не через «живой» авто-ресурс целевой ревизии: последний давал заведомо
  неверное число для снимка другой ревизии. Формат строки — «0 из 6».
  Если отрендеренные «до» и «после» совпадают, строка больше не заменяется
  сырым JSON объекта — это относилось только к характеристикам и ресурсам;
  для состояний прежнее поведение сохранено.

В модерации (`ModerateTab`, `CharacterSubmissionSlider`) новые опции по
умолчанию выключены; видимое изменение — подпись ресурса «6 из 12» вместо
«6 / 12».
