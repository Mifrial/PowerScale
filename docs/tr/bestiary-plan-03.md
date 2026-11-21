# План 03 — Спавн пачки из существа

**Статус:** ~ПЛАН~, 2026-11-19
**Реализация:** ~PHP~, ~VUE~, ~МОК~.
**Опираться на:** ~PHP~ (`GameNpcs::add()`/`save()`, `GameNpcRepository::add()`, `GameCommandRepository`
с `findByKey`/`reserve`/`complete`/`deleteBySession`, `GameReplayTransaction` как готовая граница
идемпотентности, `GameCommandTable` с уникальным ключом
`(game_id, source, idempotency_key)`), ~НЕ ОСНОВА~ (frontend `NpcsTab.vue`, `GameNpc.ts` — текущий
список NPC, не контракт сворачивания пачек).

См.: [`bestiary-concept.md`](bestiary-concept.md), шаг B3; [`bestiary-plan-01.md`](bestiary-plan-01.md),
[`bestiary-plan-02.md`](bestiary-plan-02.md).

## 1. Цель и границы

Создать N обычных `game_npc` из существа одной идемпотентной операцией, с `creatureId`/`batchId`
и сворачиванием пачки в списке. Бой, инициатива, чат, заметки и эффекты не меняются: экземпляр существа —
уже NPC (`npc:<id>`). Вне шага: `copyTo()` (B4), теги существ (B5).

## 2. Изменения в существующем коде

- `GameNpcTable`: две nullable-колонки `creature_id` (`IntField`, nullable) и `batch_id`
  (`IntField`, nullable). Не JSON `version`, чтобы поиск и сворачивание не парсили лист.
- `GameSchema::install()`/`updateTable()`: добавить колонки в карту `GameNpcTable`; миграция
  старых строк — `NULL`. Новых зависимостей в `GameSchema` нет (сейчас 6 `IOpenedSchema`).
- `GameCommandTable`: `session_id` становится nullable (`ReferenceField` без `required`).
  Уникальный ключ `(game_id, source, idempotency_key)` не меняется. `deleteBySession()` уже
  фильтрует `session_id = :id`, поэтому `NULL`-строки (game-level) при `stopSession` не удаляются.
- `GameCommandRepository::reserve()`: `int $sessionId` → `?int $sessionId` (строку пишет сам
  `reserve()` через gateway; `add()` в этом пути не участвует). `findByKey()` не меняется.
- `GameNpcRepository::add(int $gameId, string $name, array $version, array $visibility)`
  расширяется необязательными `?int $creatureId = null`, `?int $batchId = null` — иначе записать
  происхождение экземпляра нечем.

## 3. Спавн

Новый метод в `GameNpcs` (не переиспользовать `add()` напрямую — тот сеет пустые `choices`):

```php
spawnBatch(
    int $gameId,
    int $creatureId,
    int $count,
    array $names,          // явные имена или пустой массив → маска имён
    ?int $sessionId,       // null — операция уровня игры
    string $idempotencyKey,
    ?array $visibility,
): array                   // npcId-ы созданных строк
```

Идемпотентность — через `GameReplayTransaction::execute($lookup, $reserve, $complete, $work, $body)`:
она сама сверяет тело (`find()`), оборачивает reserve→work→complete в транзакцию gateway и
восстанавливает результат после гонки reservation (`recoverConflict()`). Ручной `findByKey` без
сверки тела не используется: тот же ключ с другим телом обязан дать конфликт.

Порядок:
1. Прочитать существо через публичный API Bestiary; проверить доступ на чтение (B2).
2. Собрать каноническое `$body` (`creatureId`, `count`, `names`, `visibility`, `sessionId`) без
   полей, меняющихся между попытками; `$key` — клиентский UUID, не выводится из `$body`.
3. `execute()` → `lookup` = `findByKey($gameId, 'spawn', $key)`; если команда найдена и тело
   совпало, вернуть сохранённый результат (`npcIds`, `creatureId`, `batchId`) без записи.
   Если команда зарезервирована, но `result` ещё пуст — вернуть конфликт, а не пустой список.
4. `work`: для каждого экземпляра существа собрать лист на **ревизии игры**. Если `spaceId` и
   `rulesRevision` существа совпадают с игровыми — `build()`; иначе `remap()` с исходным
   `spaceId`/`rulesRevision` из `version` существа (см. расширение в B4). Запись — через
   расширенный `GameNpcRepository::add()` с `version`, `creature_id`, `batch_id`, именем и
   `visibility`. Конфликт версии/ошибка откатывает всю пачку.
5. `batch_id` = `id` reservation, который вернул `reserve()`; единый для пачки, включает
   сворачивание в UI. `complete()` пишет в `result`: `npcIds`, `creatureId`, `batchId`.
6. Теги существа **не** наследуются экземпляром: они не входят в `version`, а теги экземпляра —
   обычные `game_npc_tag` (B5). `writeWithTags()` уже открывает транзакцию; вложенность в
   транзакцию `GameReplayTransaction` проверяется тестом (gateway умеет `isTransactionOpen()`).

Экземпляр существа — независимый снимок: правки существа не меняют уже заспавненных NPC; ручные правки,
CAS `actual_version`, теги, эффекты и заметки работают как у обычного NPC. `creature_id` —
происхождение, а не блокировка.

## 4. HTTP и DTO

- `Action/SpawnBestiaryBatchAction.php`, маршрут `game.spawnBestiary` (`csrf: true`).
- `Dto/Action/SpawnBestiaryInput`: `creatureId`, `count`, `names`, `idempotencyKey`, `visibility?`,
  `sessionId?`. Идемпотентный ключ — только клиентский UUID; вывод из `creatureId`+`count`+`names`
  запрещён (иначе повторный спавн той же пачки блокируется).
- `Dto/SpawnBestiaryResult`: `npcIds: int[]`, `creatureId: int`, `batchId: int` — всё пишется в
  `game_command.result`, чтобы replay вернул полный ответ.

## 5. Vue

- Кнопка «Заспавнить» в редакторе NPC/боя вызывает `game.spawnBestiary`; после ответа список
  NPC обновляется по `npcIds`.
- Список `NpcsTab.vue`: строки с одним `batchId` сворачиваются в «Волки-мутанты ×3» с раскрытием
  по клику. В бою каждая строка остаётся отдельной целью — сворачивание только в списке NPC.
- Mock: `mockGameApi` расширяется методом `spawnBestiary`.

## 6. Тесты

- `GameSpawnBestiaryMysqlTest`: спавн 3+1, повтор того же ключа и тела возвращает те же
  `npcIds`/`batchId`; тот же ключ с другим телом даёт конфликт; разные ключи создают новые
  пачки; `stopSession` не удаляет game-level ключ; колонки `creature_id`/`batch_id` проставлены;
  CAS экземпляра существа работает.
- Тест транзакции: ошибка сборки листа на 2-м экземпляре существа не оставляет 1-ю строку;
  вложенная транзакция `writeWithTags()` не ломает откат.
- Тест: существо с кастомными `choices` даёт экземпляр существа с теми же статами на ревизии игры.
- Vitest: сворачивание пачки и раскрытие; повтор запроса не дублирует строки UI.

## 7. Критерии готовности B3

- «Волки-мутанты ×3 + вожак» создаются одной командой; повтор команды не даёт шесть волков.
- Каждый экземпляр существа доступен в бою с инициативой, чатом и заметками как обычный `npc:<id>`.
- `kind` участника, `GameBattles::pair()`, расчёт урона и `game_battle_participant` не изменены.
- Старые NPC в `powerscale_test` продолжают работать с `NULL`-колонками.
