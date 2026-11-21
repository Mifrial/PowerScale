# План 04 — Перенос существа между играми и ревизиями

**Статус:** ~ПЛАН~, 2026-11-19
**Реализация:** ~PHP~, ~VUE~, ~МОК~.
**Опираться на:** ~PHP~ (`ICharacterSheetEngines::remap()` с планируемым расширением
`(choices, spaceId, sourceRevision, targetRevision, ?previousSheet, ?sourceSpaceId)`;
`GameNpcs::remapReport()` и `GameNpcs::translate()` как
образец работы с `problems`/conflicts), ~НЕ ОСНОВА~ (концепт
[`bestiary-concept.md`](bestiary-concept.md) — согласованный авто-remap с показом конфликтов).

См.: [`bestiary-concept.md`](bestiary-concept.md), шаг B4; [`bestiary-plan-02.md`](bestiary-plan-02.md).

## 1. Цель и границы

Перенести доработку (например, «Волк-мутант» из игры A) в игру B с другой ревизией **и другим
`spaceId`**, не пересоздавая лист вручную. Вне шага: обновление уже заспавненных экземпляров существа — они остаются снимками;
публикация — единственная точка `bestiary.publish` из B2 (B5 вызывает её, а не `copyTo`).

## 2. Изменение в `Roleplay/Character`

Логика `CharacterRevisionRemap::remap($stored, $source, $target)` уже работает с двумя готовыми
срезами и не различает смену ревизии и смену мира. Единственное, что мешает cross-space,
— загрузка обоих срезов из одного `$spaceId` в `CharacterSheetEngine::remap()`. Минимальное
изменение: добавить в `ICharacterSheetEngines::remap()` необязательный
`?int $sourceSpaceId = null` (по умолчанию = `$spaceId`) и брать источник из него:
`ruleSlices->get($sourceSpaceId ?? $spaceId, $sourceRevision)`. Target-срез и сборка листа
остаются на `$spaceId`. Вызовы не ломаются, но реализация и мок интерфейса в тестах обновляются.

## 3. Операция

`BestiaryCopier::copyTo(int $creatureId, string $targetScope, int $targetSpaceId,
int $targetRevision, ?int $gameId, int $userId, ?array $choices = null): CopyResult`

1. Прочитать исходное существо с проверкой прав по его области (`personal` — владелец, `shared` —
   все, `game` — порт `IBestiaryGameScope`).
2. Целевой мир/ревизия: для `game`-области — из `IBestiaryGameScope::gameRules($gameId)`;
   для `personal`/`shared` — явные `targetSpaceId`/`targetRevision` из входа.
3. `ICharacterSheetEngines::remap($choices, $targetSpaceId, $sourceRevision, $targetRevision, null,
   $sourceSpaceId)` — ремапит `choices` по code и собирает `sheet` целевой ревизии.
   `$sourceRevision` и `$sourceSpaceId` берутся из `version['rulesRevision']` и
   `version['spaceId']` существа. Аргумент `$choices`, если передан в вызов, имеет приоритет над
   сохранённым (после ручной правки конфликтов).
4. Если `problems` непусто — **записи нет**: вернуть `conflicts` (список кодов/описаний) по
   образцу `game.translateNpc` вместе с перемапленными `choices`. Автор правит их в редакторе и
   повторяет `copyTo`, передав исправленные `choices`. Существо с неразрешёнными конфликтами
   не создаётся.
5. При успехе — новая запись `bestiary_creature` с `scope=$targetScope`, `source_creature_id =
   $creatureId`, `base_race_code` унаследован, `game_id` — только если `targetScope='game'`.
   Новая `version` содержит `choices` из remap, `sheet`, а также целевые `spaceId`,
   `spaceCode` и `rulesRevision` — иначе чтение и следующий remap будут идти по старой метке.
   Для `game`-области метки приходят из `gameRules()` (поэтому порт включает `spaceCode`),
   для `personal`/`shared` — из `ICharacterRuleSlices::get($targetSpaceId, $targetRevision)`
   (`getSpaceId()`/`getSpaceCode()`/`getRevision()`).
   CAS-поля новой записи начинаются с 1.
6. Операция не меняет исходное существо и не трогает экземпляры существа, уже заспавненные из него.

## 4. HTTP и DTO

- `Action/CopyBestiaryCreatureAction.php`, маршрут `bestiary.copyTo` (`csrf: true`).
- `Dto/Action/CopyBestiaryCreatureInput`: `creatureId`, `targetScope`, `targetSpaceId?`,
  `targetRevision?`, `gameId?`, `choices?` (исправленные после конфликта).
- `Dto/CopyResult`: `creatureId?` (если успешно), `conflicts: array`, `choices?` (перемапленные
  `choices` для ручной правки и повтора).
- `Dto/BestiaryConflict` — код+сообщение+путь в `choices`, чтобы редактор подсветил поле.

## 5. Vue

- Диалог «Перенести в другую игру»: выбор игры (или области), целевая ревизия/мир подставляется
  автоматически через `gameRules`.
- При `problems` — показать `conflicts` списком и предложить правильные `choices` в редакторе;
  повтор `copyTo` после правки. Кнопка «Создать» заблокирована, пока есть конфликты.
- Mock: `mockBestiaryApi.copyTo` с двумя сценариями — успех и конфликт.

## 6. Тесты

- `BestiaryCopierTest` (мок `ICharacterSheetEngines`): успешный remap с другим `spaceId`/`revision`;
  `remap()` вызван с правильными аргументами, включая `$sourceSpaceId`; `source_creature_id`,
  `base_race_code` и целевые `spaceId`/`spaceCode`/`rulesRevision` унаследованы/проставлены.
- Character: тест `remap()` с разными `$sourceSpaceId` и `$spaceId` (срезы грузятся из разных
  пространств), плюс регрессия старого вызова без нового аргумента.
- Тест конфликта: при `problems` запись в репозиторий не делается, `conflicts` возвращены.
- Тест прав: чтение `personal` другой игры/пользователя запрещено; `game` — только через порт.
- Mysql-тест: новая запись появляется с нужным `scope`/`game_id`, старая не изменена.
- Vitest: диалог показывает конфликты и блокирует создание.

## 7. Критерии готовности B4

- Доработку из игры A можно перенести в игру B с другой ревизией и другим `spaceId` без ручного
  пересоздания листа.
- Конфликты не пишут существо; после ручной правки `choices` повтор операции с `choices` создаёт запись.
- Уже заспавненные экземпляры существа не изменились.

## 8. Связь с B5

Перенос в `game`-область использует тот же порт `IBestiaryGameScope`, что и видимость/
теги в B5. Публикация в `shared`/`personal` остаётся операцией `bestiary.publish` из B2; B5
вызывает её для «в библиотеку»/«в общий каталог», а `copyTo()` — только для переноса между
играми и ревизиями.
