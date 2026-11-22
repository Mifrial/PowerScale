# План 03 — Спавн пачки из существа

**Статус:** ~СДЕЛАНО~, 2026-11-21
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
  `reserve()` через gateway). `add()` (одноразовая запись готовой команды) тоже получает
  `?int $sessionId` для единообразия, хотя в пути спавна не участвует. `findByKey()` не меняется.
- `GameNpcRepository::add(int $gameId, string $name, array $version, array $visibility)`
  расширяется необязательными `?int $creatureId = null`, `?int $batchId = null` — иначе записать
  происхождение экземпляра нечем.
- `Dto/GameNpcRecord`: принять `creatureId`/`batchId` из строки и геттеры (nullable `int`) —
  иначе список не сможет отдать происхождение.
- `Service/GameNpcListItem` + `Service/GameNpcList::itemsOf()`: поле `batchId` (и опционально
  `creatureId`) в JSON элемента — без него UI не сворачивает пачку.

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
): array                   // npcIds, creatureId, batchId — полный результат для complete() и ответа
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
   **Важно:** `GameReplayTransaction::find()` просто возвращает `$stored['result']`, а `reserve()`
   пишет `result => []`; поэтому `lookup`-замыкание должно явно считать `$found['result'] === []`
   зарезервированной, но незавершённой командой и бросать `GameBattleConflictException` —
   иначе `execute()` вернёт пустой список как replay.
4. `work`: для каждого экземпляра существа собрать лист на **ревизии игры**. Если `spaceId` и
   `rulesRevision` существа совпадают с игровыми — `build()`; иначе `remap()` с исходным
   `spaceId`/`rulesRevision` из `version` существа (расширение `remap()` сделано в B1, используется
   также в B4). Запись — через
   расширенный `GameNpcRepository::add()` с `version`, `creature_id`, `batch_id`, именем и
   `visibility`. Конфликт версии/ошибка откатывает всю пачку.
5. `batch_id` = `id` reservation, который вернул `reserve()`; единый для пачки, включает
   сворачивание в UI. `complete()` пишет в `result`: `npcIds`, `creatureId`, `batchId`.
6. Теги существа **не** наследуются экземпляром: они не входят в `version`, теги экземпляра —
   обычные `game_npc_tag` (B5). Сам спавн пишет строки через `GameNpcRepository::add()` без
   вызова `GameNpcTagWriter::writeWithTags()`. Если B5 позже захочет вешать теги в той же
   операции, `writeWithTags()` вложен в транзакцию `GameReplayTransaction` безопасно
   (`ISmartTableGateway::transaction()` при открытой TX просто выполняет `$work`), что покрывается
   тестом `isTransactionOpen()`.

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
- Тест `game.getNpcList`: в JSON элемента есть `batchId`, пачка сворачивается на клиенте.
- Vitest: сворачивание пачки и раскрытие; повтор запроса не дублирует строки UI.

## 7. Фактическая реализация (2026-11-21)

- **Модель:** `GameNpcTable` получил nullable `creature_id`/`batch_id`; `GameNpcRecord` и
  `GameNpcListItem` отдают их в JSON списка. `GameCommandTable::session_id` стал nullable,
  `GameCommandRepository::reserve()/add()` принимают `?int`. `GameNpcRepository::add()` получил
  `?int $creatureId, ?int $batchId`. `GameNpcTranslate::remapCreature()` — ремап существа с его
  `spaceId`/`rulesRevision` на ревизию игры через расширение `remap()` из B1.
- **Отклонение от плана:** спавн вынесен в отдельный `Service/GameBestiarySpawner`, а не в метод
  `GameNpcs`: у последней уже 6 зависимостей и 9 публичных методов, а сценарий добавил бы ещё три
  порта и ~110 строк. Публичная точка входа — `game.spawnBestiary` → `GameBestiarySpawnHttp`.
  Поведение (не переиспользовать `add()`, одна транзакция, `batch_id = reservation id`) сохранено.
- **Имена:** явный список `names` используется по индексу; для пропущенных индексов — маска
  `«Имя существа #N»`. Пустой `names` даёт маску для всех экземпляров.
- **Идемпотентность:** `GameReplayTransaction::execute()` с `lookup`, который явно бросает
  `GameBattleConflictException` на `$found['result'] === []` (зарезервировано, но не завершено).
  Тело команды — `creatureId`, `count`, `names`, `visibility`, `sessionId`; ключ — клиентский UUID.
- **Vue:** кнопка «Заспавнить» в `Component/BestiaryPicker.vue` (после упразднения
  `BestiaryCreatureEditor.vue` осталась только там);
  свёртка пачек вынесена в `Utils/npcBatchRows.ts` и покрыта Vitest — `NpcsTab.vue` только рендерит
  готовые строки и переключает `expandedBatches`. В бою каждая строка остаётся отдельной целью.
- **Миграция схемы:** новые колонки `game_npc` добавляются `updateTable()` со значением `NULL` для
  старых строк. Снятие `NOT NULL` с `game_command.session_id` уже существующей БД шагами `updateTable()`
  не делается (он только добавляет недостающие колонки): для старых установок нужна однократная
  ручная DDL `ALTER TABLE game_command MODIFY session_id INT NULL` либо пересоздание таблицы.
  На чистой схеме и в тестовом контейнере колонка уже nullable.

## 8. Критерии готовности B3

- «Волки-мутанты ×3 + вожак» создаются одной командой; повтор команды не даёт шесть волков.
- Каждый экземпляр существа доступен в бою с инициативой, чатом и заметками как обычный `npc:<id>`.
- `kind` участника, `GameBattles::pair()`, расчёт урона и `game_battle_participant` не изменены.
- Старые NPC в `powerscale_test` продолжают работать с `NULL`-колонками.
