# План 52 — производительность `game.runAction` (касты)

**Статус:** ~СДЕЛАНО~, 2026-12-09 — сняты замеры, убраны дубли пересчёта листа,
ленивый разбор `spec`, content-addressed кэш листа.

**Реализация:** ~PHP~ (`Game`, `Character`, `Rule`). ~VUE~ и ~МОК~ не менялись:
контракты `game.runAction` и ответы прежние.

**Опираться на:** ~PHP~ (`Game/Service/GameSpellCastFacts.php`,
`Game/Service/GameActionHands.php`, `Game/Service/GameStrikeParticipants.php`,
`Game/Service/GameCardAvailability.php`, `Character/Service/CharacterSheetCache.php`,
`Character/Service/CharacterSheetPortFactory.php`,
`Rule/Dto/RuleVersionRecord.php`,
[`php-coding-standards.md`](php-coding-standards.md)).

Родитель: [`game-plan-51-battle-sheets-performance.md`](game-plan-51-battle-sheets-performance.md)
(там же замеры чтения состава боя и общий кэш срезов ревизий).

## 1. Наблюдение

`game.runAction` с кастом занимал порядка **1,2 s** в браузере. Замеры на живых
данных (`gameId = 1`, `battleId = 157`) показали, что дело не в одном «тяжёлом»
месте, а в повторном пересчёте:

- `phase: "check"` — не сухая проверка: если насыщение не даёт выбора и
  отклонения нет, тот же запрос исполняет каст целиком (`finish()`), включая
  запись листов и чат. В сохранённой команде результат имел `phase: "resolve"`.
- При паузе (выбор насыщения/отклонение) каст идёт **двумя** запросами
  `check` → `resolve`, и каждый заново вызывает
  `GameSpellCastFacts::prepare()`.
- `GameActionHands::heldWounds()` ради проверки рук считал **полный** лист
  каждого персонажа игры (`characterSnapshot` → `CharacterSheets::compute`),
  хотя нужны только строки `states`.
- `RuleVersionRecord` разбирал `spec` **всех** правил ревизии в конструкторе,
  хотя в одном запросе нужны единицы.
- `CharacterSheets::compute()` для одного и того же листа повторялся в
  `check` и `resolve` и в соседних чтениях.

## 2. Замеры до (CLI, живые данные)

| Слой | Время |
|---|---|
| `CharacterRuleSlices::get(13, 126)` | 128 ms |
| `GameSpellCastFacts::prepare()` | 315–373 ms |
| в нём `GameActionHands::assertAvailable()` | ~100 ms |
| в нём лист кастера / цели | 35–51 ms / 90–120 ms |
| `GameSpellSceneDistance::apply()` | 21 ms |
| `GameSpellCastCheck::check()` | 5–9 ms |
| `GameSpellCast::finish()` (в откатываемой TX) | ~126 ms |
| HTTP `runAction` (check до проверки мощи) | ~520 ms |

`prepare` вызывался дважды на паузный каст: ~1,0–1,1 s суммарно — это и есть
наблюдаемые 1,2 s.

## 3. Что изменено

1. **`heldWounds` без полного пересчёта.** Добавлен
   `GameStrikeParticipants::characterStates()` (и фасад
   `GameStrikeData::characterStates()`): читает `states` из actual-документа,
   кэширует по `character:id:actualVersion`. `GameActionHands` больше не зовёт
   `characterSnapshot` ради зажимов.
2. **Ленивый `spec` в `RuleVersionRecord`.** Конструктор больше не разбирает
   `RuleSpecs::read`, `getSpecDocument()`/`getSpec()`/`isSpecBroken()`
   вычисляются при первом обращении и запоминаются. Это снимает разбор сотен
   правил при загрузке среза.
3. **`CharacterSheetCache`** — content-addressed кэш `CharacterSheets::compute()`
   в `Core/Cache`. Ключ — хэш входа (мир, код мира, ревизия, id версий live-
   правил, choices, sheet, runtime-состояния), поэтому устаревание невозможно.
   Значение — JSON-массив листа, TTL 1 час, ошибки кэша fail-soft. Подключён в
   `CharacterSheetPortFactory`, то есть и в порт `ICharacterSheets`, и в
   `CharacterActualMutations`.
4. **Один документ кастера на `prepare`.** `GameSpellCastFacts` строит
   участника один раз и передаёт готовый документ в
   `GameCardAvailability::assertAvailable()`; для NPC больше нет второго
   `compute` того же листа.

Поведение каста, права, ошибки и контракты не менялись. Для персонажей
(`character`) `assertAvailable` по-прежнему читает документ сам: у них
хранённый лист и computed-лист могут отличаться.

## 4. Замеры после

| Слой | Было | Стало |
|---|---|---|
| `CharacterRuleSlices::get(13, 126)` | 128 ms | ~57 ms |
| `GameSpellCastFacts::prepare()` | 315–373 ms | 141–180 ms первый, 11 ms тёплый |
| `GameActionHands::assertAvailable()` | ~100 ms | ~7 ms |
| HTTP `runAction` (check до проверки мощи) | ~520 ms | 0,15–0,22 s |
| Полный каст `check` → `finish` (CLI, откат TX) | ~535 ms | ~305–355 ms |

Тёплый лист берётся из `cs:sheet:`-кэша за доли миллисекунды (payload ~10 КБ
на NPC). Срез ревизии после ленивого `spec` строится заметно дешевле; отдельный
6-МБ кэш собранного `CharacterRuleSlice` не понадобился (unserialize 50 ms
дороже текущей сборки).

## 5. Осталось

- `resolve` по-прежнему вызывает `prepare()` заново. Это ~110–150 ms на втором
  запросе паузного каста; для отказа от него нужен переносимый снимок
  подготовки (не весь 6-МБ срез) или короткий серверный кэш по `castId`.
- `RuleSpaces::get()` в `CharacterRuleSlices::load()` стоит ~22 ms на запрос;
  можно кэшировать строку мира рядом со срезом, если понадобится.
- Сборка домена `GameStrikeHttpFactory` в CLI ~70 ms, но под opcache в
  HTTP-запросе существенно меньше; отдельная оптимизация не делалась.

## 6. Проверки

- `composer stan` — зелёный.
- `composer test:unit` — 1819 тестов, 1 skip (без MySQL).
- `composer test:module character` — 369 тестов.
- `composer test:module game` — 1058 тестов.
- `composer test:module rule` — 373 теста.
- `composer test:module versioning` — 22 теста.
- `tests/bootstrap.php` очищает каталог тестового кэша: тестовая БД
  пересоздаётся, а id строк начинаются заново.
- Полный `bash tools/test-full.sh` — после ручной проверки пользователя.
