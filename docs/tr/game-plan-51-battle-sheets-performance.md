# План 51 — производительность чтения состава боя

**Статус:** ~СДЕЛАНО~, 2026-12-18 — P0a и P0b сделаны: срез ревизии грузится
один раз на запрос, ключевые слова читаются одним батчем. Эффект подтверждён в
браузере: `game.getBattleSheets` — 3,16 s → ~0,5 s, запросов 1 844 → 52.
Юнит-полоса, `composer stan` и затронутые MySQL-тесты зелёные; проверено
вручную. Закрыт только P0: другие тормоза — отдельные планы.

**Реализация:** ~PHP~ (`Character` — загрузчик среза и порт ключевых слов; `Game` —
потребители среза, правок поведения нет). ~VUE~ и ~МОК~ в этот шаг не входят.

**Опираться на:** ~PHP~ (`Character/Service/CharacterRuleSlices.php`,
`Character/Service/CharacterRuleSlicePortFactory.php`,
`Character/Service/CharacterPortFactory.php`, `Character/module.config.php`,
`Keyword/Service/Keywords.php`, `Keyword/Repository/KeywordRepository.php`,
`Keyword/Interface/Service/IKeywords.php`, `Game/Service/GameProjections.php`,
`Game/Service/GameNpcProjection.php`, `Game/Service/GameStrikeSlices.php`,
`Game/Service/GameProjectionPortFactory.php`, `Game/Service/GameStrikeHttpFactory.php`,
[`php-coding-standards.md`](php-coding-standards.md)).

Реализация Vue и моки — `~НЕ ОСНОВА~`: шаг серверный, ответы action не меняются.

**Родитель:** [`game-roadmap.md`](game-roadmap.md) G14 (проекции чтения).
Граница `game.getBattleSheets` описана в
[`game-plan-43-processes.md`](game-plan-43-processes.md) (сессии процессов и
слоты долга в том же ответе) и
[`game-plan-37-wide-strike-owner-actions.md`](game-plan-37-wide-strike-owner-actions.md)
(`openWideStrike`). Оба шага этот план не меняет.

Цель шага: убрать поштучную загрузку среза ревизии и ключевых слов на каждом
участнике боя. Контракты ответов, права и маски не меняются — меняется только
стоимость чтения.

## 1. Замеры (dev-база `powerscale`, игра 1, бой 130, 4 NPC)

Две разные величины, которые нельзя смешивать:

- **HTTP-запрос из браузера** — `Waiting for server response` в devtools, то есть
  то, что видит пользователь.
- **CLI-замер проекции** — `IGameProjections::battleSheets(1, 1, false, 130, true)`
  через тот же DI, без HTTP-слоя; число запросов — по
  `SHOW GLOBAL STATUS 'Questions'` до/после вызова.

| Замер | было | стало |
|---|---|---|
| HTTP из браузера (`Waiting for server response`) | **3,16 s** | **~0,5 s** |
| CLI, второй вызов в прогретом процессе | 1 863–2 019 ms | 127–160 ms |
| CLI, первый вызов в свежем процессе | не мерилось | 290–320 ms |
| запросов к MySQL | 1 844–1 849 | **52** |

Итог на реальном запросе: **×6 по времени и ×35 по запросам**. CLI-строка «было»
снята прогретым циклом без прогрева в начале, поэтому она занижена относительно
холодного процесса; доверять целиком можно только HTTP-строке — она измерена
сверху донизу.

По отдельности:

| Что | Время | Запросов |
|---|---|---|
| `CharacterRuleSlices::get(13, 98)` — было | 189 ms | **225** |
| `CharacterRuleSlices::get(13, 98)` — стало, второй вызов | 0,01 ms | 0 |
| `CharacterRuleSlices::get(13, 98)` — стало, холодный вызов в свежем процессе | **120–140 ms** | **11** |
| `ICharacterSheetEngines::build()` на 1 NPC — было (собственный срез) | 321 ms | ~225 |
| `ICharacterSheetEngines::build()` на 1 NPC — стало | 19–32 ms | ~5 |
| `ICharacterSheets::compute()` на 1 NPC | 25–37 ms | ~2 |
| `ICharacterSheets::validate()` | 2–3 ms | 0 |

**1 736 из 1 849 запросов** — это `CharacterRuleSlices::resolveKeywordCodesById()`:
по одному `SELECT` на каждое уникальное ключевое слово ревизии. В таблице
`keyword` 222 строки, в срезе ревизии 13:98 — ровно 217 уникальных id. На один
вызов `game.getBattleSheets` срез грузился **восемь** раз: 1 736 = 217 × 8.

### 1.1. Из чего состоят оставшиеся ~0,5 s

Срез теперь грузится один раз, но холодная загрузка всё равно стоит 120–140 ms,
и в каждом HTTP-запросе она повторяется заново — кэш живёт в пределах запроса.
Разложение холодной загрузки (`spaceId = 13`, `revision = 98`, 804 правила):

| Слой | Время | Запросов |
|---|---|---|
| сырая выборка строк ревизии (прямой SQL) | 7 ms | 1 |
| `json_decode` всех `spec`/`mechanics` (0,3 МБ) | 4 ms | 0 |
| чтение через SmartTable + `VersionRecord` DTO | 72 ms | 7 |
| `RuleClockMapper` + `RuleVersionRecord` (с валидацией `mechanics` каждого правила) | 62 ms | 2 |

То есть платится не JSON и не БД, а поштучная обработка 804 строк в PHP.

Кэша ревизии на этом пути **нет**: `config/local.php` объявляет `driver: file` без
`path`, из-за чего `CacheStoreFactory` отдаёт `UnusableCacheStore`
(`isUsable() === false`), а `Rule`/`RuleSpace` порт `ICacheStore` не используют
вовсе. `RevisionSliceStore` из `Versioning/Space` к срезу правил отношения не
имеет и здесь не срабатывает.

**Поправка 2026-12-09:** локально `cache.path` задан вне репозитория, поэтому
`Rules::getRevision` → `VersionedRepository::getRevision` берёт срез из
`RevisionSliceStore` (JSON, TTL 30 суток). Замер CLI на `(13, 98)`: холодный
вызов 317 ms, из кэша 131 ms. В запросе остаются `RuleClockMapper` и сборка
`CharacterRuleSlice`.

Остальное время запроса — сборка листов: 4 × 19–32 ms, то есть ~130 ms.

Кэшировать здесь имеет смысл только готовый объектный граф: `serialize` собранного
`CharacterRuleSlice` — 23 ms, `unserialize` — 47 ms при блобе 5,7 МБ, против
~134 ms сборки. Экономия ~80 ms на запрос ценой риска сталла после правки класса
и 5,7 МБ на чтение. В этот шаг не входит — см. §4.

## 2. Причина

1. `CharacterRuleSlices::get()` ничего не кэширует: каждый вызов — два запроса
   `RuleSpaces::requireWorld()` (в `load()` и внутри `getRevision()`), чтение
   ревизии из БД (804 правила, 7 запросов через SmartTable) и N запросов по
   ключевым словам через `IKeywords::get()`.
2. `CharacterRuleSlices` живёт в нескольких независимых экземплярах, потому что
   `CharacterPortFactory::ruleSlices()` создаёт `new CharacterRuleSlices(...)`
   напрямую, мимо порта `ICharacterRuleSlices` контейнера. Порты модулей
   (`Character/module.config.php`, `Game/Service/GameProjectionPortFactory.php`,
   `Game/Service/GameStrikeHttpFactory.php`) получают разные экземпляры.
3. Восемь загрузок складываются из двух источников по числу участников:
   `GameNpcProjection::withRuntimeSenses()` (4 — через порт) и
   `GameNpcSheetRefresh` → `CharacterSheetEngine` → `CharacterSaveAssembly`
   (4 — через собственную `CharacterSheetEngine`, собранную фабрикой напрямую).
4. `GameStrikeSlices` уже имеет кэш «на время запроса», но кэширует только
   срез, полученный его собственным экземпляром порта, поэтому общую проблему
   не решает.

## 3. Scope: только P0

### P0a. Один срез ревизии на запрос

Ввести декоратор `CharacterRuleSliceCache` (`Character/Service/`) над портом
`ICharacterRuleSlices`: `get($spaceId, $revision)` мемоизирует результат по ключу
`"{$spaceId}:{$revision}"`. Жизненный цикл кэша — один HTTP-запрос (экземпляр
порта живёт в контейнере запроса), ровно как у `GameStrikeSlices`.

- Объявить декоратор фабрикой порта `ICharacterRuleSlices` в
  `Character/module.config.php` (вместо прямого `CharacterRuleSlicePortFactory::create()`).
- `CharacterPortFactory::ruleSlices()` перевести на разрешение порта из
  `ICharacterContainer` — как это уже делает Game
  (`$serviceLocator->get(ICharacterContainer::class)->get(ICharacterRuleSlices::class)`).
  Это закрывает все пять вызовов `ruleSlices()` внутри фабрики и оба внешних
  вызова `createSheetEngine()`.
- Публичный `forget(int $spaceId, int $revision): void` и `reset(): void` — для
  явной инвалидации. В текущих действиях не вызываются: ни один action не
  коммитит правила и не строит лист в одном запросе (проверено по
  `RuleSpace`/`Rule`-действиям). Инвариант фиксируется в docblock класса.

Цикла в графе нет: фабрика порта среза зависит только от `IRuleSpaces` и
`IKeywords`, а `CharacterPortFactory` не участвует в её сборке.

### P0b. Батч ключевых слов

Добавить в порт `IKeywords` метод `getMany(array $ids): array<int, KeywordRecord>`:
одна выборка `KeywordRepository::getMany($ids)` через `ListQuery` с
`['filter' => ['=id' => $ids]]` (SmartTable уже транслирует список равенства в
`IN`) и лимитом по числу id. Отсутствующий id — `KeywordNotFoundException`, как
у `get()`; дубли id схлопываются, порядок результата не гарантируется.

`CharacterRuleSlices::resolveKeywordCodesById()` переходит на `getMany()` вместо
цикла `get()`. Остальные вызовы `IKeywords::get()` не трогаем.

Ожидаемый эффект P0 целиком: ~1 850 → ~52 запроса, 3,16 s → ~0,5 s на реальном
HTTP-запросе (замеры после реализации — §1).

Стоимость одного листа NPC после P0 — 19–32 ms чистой сборки (`build`), то есть
почти всё оставшееся время уходит в CPU, а не в MySQL.

## 4. Что в этот шаг не входит

- **P1 — пересборка листа на чтении.** Измерено: `ICharacterSheetEngines::build()`
  ≈ `ICharacterSheets::compute()` (32 ms против 32 ms), то есть **двойного
  расчёта листа нет**; прежняя догадка про «два compute» не подтвердилась —
  525 ms на 4 NPC в старом замере складывались из четырёх холодных загрузок
  среза, а не из двойной сборки. Реальный остаток — три фиксированных прохода
  `CharacterSheetLive::livePasses()` внутри одного compute. Канон
  `character-system.md` требует полного пересчёта при загрузке; пока пересчёт
  активно меняется, это удобно для проверки, поэтому шаг отложен и трогается
  отдельным заходом (в том числе через
  [`character-plan-14-single-sheet-compute.md`](character-plan-14-single-sheet-compute.md)).
- **P0-остаток — холодная загрузка среза (120–140 ms на запрос).** Кэш на запрос
  её не спасает: в каждом HTTP-запросе это новый процесс. Разложение и варианты —
  §1.1. Кэшировать готовый граф (`serialize`/`unserialize`) — ~80 ms экономии,
  но риск сталла после правки классов и блоб 5,7 МБ; точечные кандидаты —
  `assertMechanics()` на пути чтения и сужение набора колонок в SmartTable.
  Обе оценки требуют замера. Отложено: при 4 NPC это ~24% серверной работы, и
  возвращаться к этому имеет смысл при переходе на десятки NPC.
- **P2 — профиль `CharacterSheetLive::compute()`** (25–37 ms на лист).
  Профилировщика (`xdebug`/`tideways`) в окружении нет; нужен отдельный разбор
  `livePasses()` с микробенчмарком по частям.
- **P3 — кэш ответа `game.getBattleSheets` по версиям строк**
  (`game_battle.state_version`, `npc.actual_version`, версии эффектов/процессов)
  через `Core/Cache` с тегами. Даёт «0,1 s на 100 NPC», но расходится с
  каноном `character-system.md` («полный пересчёт при любой загрузке») и
  требует отдельного решения. Обсуждается позже, в этот заход не входит.
- Дедупликация/коалесинг одинаковых HTTP-запросов на фронте. Загрузка
  `/games/1/play` дёргает `game.getBattleSheets` пять раз; при ~0,5 s на запрос
  это ~2,5 s сетевой работы на вход в игру. Один слой коалесинга по ключу даёт
  больше, чем весь оставшийся бэкенд, но это отдельная задача фронта и здесь не
  решается.

## 5. Инварианты

- Ответы `game.getBattleSheets`, `game.getSheets`, `game.getRoster`,
  `game.get`, `game.getNpc` не меняются ни по составу ключей, ни по значениям.
- Срез ревизии неизменяем: правила ревизии не пишутся после публикации, поэтому
  повторная выдача того же `CharacterRuleSlice` в пределах запроса эквивалентна
  повторной загрузке. Исключение — действие, которое в одном запросе сначала
  коммитит правила, затем строит лист; сейчас такого нет, при появлении
  обязано звать `forget()`.
- Character не импортирует Game; правка живёт целиком в Character/Keyword.
- Порядок правил и кодов признаков в срезе сохраняется: `indexItems()` идёт по
  порядку состава, `getMany()` даёт карту `id → KeywordRecord`, порядок обхода
  ключевых слов берётся из `collectUniqueKeywordIds()`.
- Видимость, маски секций и права не затрагиваются: они живут выше, в
  `GameProjectionAccess` и `GameNpcVisibility`.

## 6. Тесты и самопроверка

- Юнит `CharacterRuleSliceCacheTest`: попадание в кэш (источник вызван один раз
  на пару `spaceId:revision`), изоляция ключей, `forget()`, `reset()`, отказ
  источника не запоминается.
- Юнит `CharacterPortBootTest::testRuleSlicePortIsSharedWithSheetEngine`: порт
  `ICharacterRuleSlices` — это `CharacterRuleSliceCache`, контейнер отдаёт тот же
  экземпляр, и `CharacterPortFactory::createSheetEngine()` собирает движок на
  нём же. Это защита от возврата к отдельным экземплярам среза.
- `KeywordMysqlTest::testGetManyReadsBySetOfIds`: набор id одним чтением, дубли
  схлопываются, пустой вход без запроса, отсутствующий id →
  `KeywordNotFoundException`, неположительный id → `KeywordInvalidException`.
- `CharacterRuleSlicesTest`: ключевые слова запрашиваются одним `getMany()`, а не
  циклом `get()`; неактивный мир ключевые слова не читает вовсе.
- `GameProjectionMysqlTest` и `GameNpc*` зелёные без правок: состав листов
  (`stateFields`, `damageScopes`) и ответ `game.getBattleSheets` не изменились.
- Маршруты, DTO входа и секция `routes` в `module.config.php` не менялись —
  новых действий нет.
- Итерация: `composer stan`, `composer test:unit`, затем затронутые MySQL-тесты
  (`composer test:db -- --filter 'GameProjectionMysql|CharacterRuleSlices|KeywordMysql'`).
  `KeywordMysql` нельзя фильтровать в одном прогоне с тестами Rule: таблица
  `keyword` держится чужим FK, `dropKeywordTable()` в setUp падает. Это
  свойство тестовой БД, не регресс этого шага.
- Полный прогон (`bash tools/test-full.sh`) — только после ручной проверки и
  подтверждения.

## 7. Ручная проверка

1. Активная игра с боем и 4+ NPC, открыть панель боя — состав, листы, сессии
   процессов, широкий удар отдаются как раньше.
2. Сравнить время ответа `game.getBattleSheets` в devtools до и после: ожидается
   падение с 3,16 s до ~0,5 s; число запросов к MySQL — с ~1 850 до ~50.
3. Проверить сценарий с открытым процессом и с наложенными эффектами (лист
   пересчитывается с оверлеями) — значения не расходятся с прежними.
4. Проверить ответ для `gm`-не-владельца и для `player`: видимость NPC и секций
   не изменилась.

## 8. Открытые вопросы

- Закреплять ли бенчмарк в репозитории (`tools/game-battle-sheets-bench.php`,
  по образцу `tools/battleground-model-benchmark.php`) или замеры остаются
  разовыми скриптами вне репозитория.
- Нужен ли `getMany()` с кэшем через `SmartTable` (`$cacheTtl`), или батча
  достаточно: справочник `keyword` меняется редко, но инвалидация тегов — это
  отдельная политика.
