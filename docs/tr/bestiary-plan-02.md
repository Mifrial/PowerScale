# План 02 — Редактор существа, области и права

**Статус:** ~СДЕЛАНО~, 2026-11-21
**Реализация:** ~PHP~, ~VUE~, ~МОК~.
**Опираться на:** ~PHP~ (`Library/Asset` — `AssetScope`, `AssetHttpService`, action/DTO/routes как
образец HTTP-слоя; `Game` — `GamePortFactory`, `module.config.php:352` как образец порта;
`ICharacterSheetEngines::build()`), ~НЕ ОСНОВА~ (frontend `NpcEditPage.vue`, `GameNpc.ts` —
текущий UX, не контракт нового редактора).

См.: [`bestiary-concept.md`](bestiary-concept.md), шаг B2; [`bestiary-plan-01.md`](bestiary-plan-01.md).

## 1. Цель и границы

Дать автору возможность собрать существо из расы или из другого существа, выбрать область
(`personal`/`shared`/`game`) и редактировать его по правам. Спавн (B3), перенос между играми (B4),
теги и диалог выбора (B5) — вне шага.

## 2. Области и права

| Область | Читает | Пишет |
| --- | --- | --- |
| `personal` | Только владелец; чужую не видит даже администратор | Владелец |
| `shared` | Все | Только `bypass`/администратор |
| `game` | Только ведущий игры | Только ведущий через `isGameEditor()` + открытая игра через `isGameOpen()` |

- Публикация — **копирование** в новую запись с `source_creature_id`, а не смена `scope` у
  существующей. Владелец и lineage сохраняются.
- `game`-существо при `completed` становится read-only: запись запрещена через
  `IBestiaryGameScope::isGameOpen()`, но чтение ведущим сохраняется (`isGameEditor()` к чтению
  не применяется). Перенос доработки в `personal` — явная операция B4, а не подчистка data-step'ом.
- Новые коды ошибок и права — только внутри Бестиария (`BestiaryDeniedException` и т.д.);
  боевой контур их не получает.

## 3. Источник существа

Два режима создания:

1. **Из расы:** выбрать `baseRaceCode` в ревизии; список рас берётся из
   `ICharacterRuleSlices::get(spaceId, revision)->getLiveRules()` (фильтр по типу `race`).
   Стартовые `choices` пустые, `sheet` собирается `build()`.
2. **Из существа:** скопировать `choices` исходного существа, выставить `source_creature_id`,
   собрать `sheet` на целевой ревизии. Смена ревизии — только через B4 (`copyTo()`), здесь
   ревизия та же.

Для `scope='game'` `spaceId`/`revision` **не берутся из входа**: их возвращает
`IBestiaryGameScope::gameRules($gameId)` (вместе с `spaceCode`). Иначе клиент подменит метку
и лист существа будет собран не на ревизии игры. Для `personal`/`shared` метки приходят из
входа и проверяются через `ICharacterRuleSlices::get()`.

Кастомизация пишется **только в `choices`**: `characteristicPurchases`, `abilities`
(«фиты» = `abilities` типов `feature`/`trait`; отдельной rule-сущности «фит» нет), `customRules`
(«свои правила» автора). `sheet` пересобирается и хранится как снимок для CAS/`expectedSheet`.

## 4. PHP-слой

- `Enum/BestiaryScope.php` — `personal`/`shared`/`game` + `fromInput()` по образцу `AssetScope`.
- `Exception/` — `BestiaryException`, `BestiaryInvalidException`, `BestiaryNotFoundException`,
  `BestiaryDeniedException`, `BestiaryConflictException`.
- `Service/BestiaryAccess.php` — центральная проверка чтения/записи по области; для `game`
  вызывает порт `IBestiaryGameScope`.
- Публичный порт для B3: `getForActor(int $creatureId, int $userId, ?int $gameId)` читает
  существо с той же проверкой прав; Game вызывает его, а не HTTP-экшен `bestiary.get`.
  Третий аргумент сверяет контекст вызова: если существо игровое и `gameId` из вызова
  отличается от `game_id` строки, доступ запрещён.
- `Service/BestiaryEditor.php` — `createFromRace()`, `createFromCreature()`, `update()` (CAS),
  `publish(scope)`; сборка `version` через `ICharacterSheetEngines::build()`.
- `Action/`: `CreateBestiaryCreatureAction`, `UpdateBestiaryCreatureAction`,
  `GetBestiaryCreatureAction`, `FindBestiaryCreaturePageAction`, `PublishBestiaryCreatureAction`.
- `Dto/Action/`: `CreateBestiaryCreatureInput` (`name`, `scope`, `choices`, `baseRaceCode`?,
  `sourceCreatureId`?, `spaceId?`, `revision?`, `gameId?`; для `game` метки берутся из `gameRules()`),
  `UpdateBestiaryCreatureInput` (`id`, `expectedVersion`, `choices`, `meta?`),
  `PublishBestiaryCreatureInput` (`id`, `targetScope`), `GetBestiaryCreatureInput` (`id`, `gameId?`),
  `FindBestiaryCreatureInput` (`scope?`, `tags?`, `query?`, `cursor?`, `limit?`, `gameId?`).
  Уточнение реализации: `scope` в `findPage` обязателен (без него нельзя безопасно исключить
  игровую область), а для `scope='game'` обязателен `gameId`; `tags` принимается, но фильтрация
  по тегам появится в B5 вместе с самими тегами. `cursor` — последний виденный id.
- `Dto/`: `BestiaryCreatureView` (без отдельного поля `sheet`; `version` вместе с `sheet`
  хранится для CAS/`expectedSheet`), `BestiaryCreaturePage`.
- `Game/Service/GameBestiaryScope.php` — реализация `IBestiaryGameScope`: `isGameEditor()` через
  `IGameMemberships`/`IGameAdmissions` (роль ведущего), `isGameOpen()` — `IGames` (не `completed`),
  `gameRules()` — `spaceId`+`spaceCode`+`revision` игры.
  Регистрация в `Roleplay/Game/module.config.php` в секции `ports` рядом с
  `ICharacterSessionParticipants` (строка ~352).

## 5. HTTP (маршруты)

| Маршрут | Действие |
| --- | --- |
| `bestiary.create` | Создать из расы или из существа. |
| `bestiary.update` | Правки `choices`, CAS по `actual_version`. |
| `bestiary.get` | Прочитать существо (проверка области). |
| `bestiary.findPage` | Список доступных существ с фильтром по области и по тегам (`tags`, используется B5). |
| `bestiary.publish` | Копировать в `personal`/`shared` — единственная точка публикации. |

CSRF `true`, как у `asset.*`. `routes` и `ports` правятся в `module.config.php` Бестиария.

## 6. Vue

- Vue-папка `Roleplay/Bestiary` по [`architecture.md`](architecture.md):`init.ts` с фасадами
  `getBestiaryApi()`/`register*`, `Dto/`, `Interface/`, `Mock/`.
- Редактор существа: выбор расы/существа-основы, редактирование `choices`, выбор области, кнопка
  публикации. Использует существующие редакторы характеристик/способностей через динамический
  `import()` чужого `Component/`, статический импорт запрещён.
- Game импортирует только публичную поверхность Bestiary; компоненты — динамическим `import()`.
- Терминология UI фиксируется здесь: хранимая сущность — **существо** (*Creature*, «шаблон
  существа»), заспавненный NPC — **экземпляр существа**. Варианты «заготовка/прототип» и
  просто «экземпляр» отвергнуты. В коде: `creatureId`, `sourceCreatureId`, `bestiary_creature`;
  «маска имён» — не сущность, а формат имён.

**Фактическая реализация Vue (2026-11-21):** транспорт `IBestiaryApi`, `BestiaryApi`,
`mockBestiaryApi`, фасады `registerBestiaryApi`/`getBestiaryApi` и компонент
`Component/BestiaryCreatureEditor.vue` (выбор расы/существа-основы, области, `choices` как JSON,
кнопки создания и публикации). Встроить редакторы `Roleplay/Character` напрямую не удалось:
`CharacteristicsTab.vue`/`RaceTab.vue` требуют `characterDraft` store и загруженный `build`,
то есть не являются автономными. Поэтому в B2 редактор правит `choices` сам; подключение
чужих редакторов через динамический `import()` остаётся отдельной задачей интеграции и не
меняет PHP-контракт. Мок игровой области определяет ведущего по `mockGames.gameDetails`.

**Позже (B6):** интеграция выполнена — `BestiaryCreatureSheetDialog.vue` открывает публичный
`CharacterSheetEditor` с настройками NPC; JSON-форма `BestiaryCreatureEditor.vue` удалена. Бэкенд
`bestiary.update` тоже выровнен с `game.updateNpc`: имя берётся из `choices['name']`.

## 7. Тесты

- PHP: `BestiaryAccessTest` — матрица прав по трём областям, включая «чужую личную не видит admin»
  и `completed`-read-only (запись закрыта, чтение ведущим сохранено); `BestiaryEditorTest` —
  создание из расы/из существа, CAS, что в `version` попадают и `choices`, и `sheet`;
  `GameBestiaryScopeTest` — ведущий/не ведущий, открытая/завершённая игра, `gameRules()`.
- router/action smoke-тесты по образцу `AssetHttpMysqlTest`.
- Vitest: редактор существа — выбор основы, публикация создаёт копию, а не меняет `scope`.
- Mock: `mockBestiaryApi` для редактора.

## 8. Критерии готовности B2

- Существо «Волк» → «Волк-мутант» (статы+фиты через `choices`) → «вожак» создаётся в UI и сохраняется.
- Личное существо недоступно другому пользователю даже с bypass; общее пишется только админом;
  игровое — только ведущим открытой игры.
- Публикация оставляет исходное существо нетронутым и создаёт новую запись с `source_creature_id`.
- `BestiaryAccess` не знает про `game_npc` и бой.
