# План 47 — теги NPC и серверный поиск по ним

**Статус:** ~СДЕЛАНО~

**Реализация:** ~PHP~, ~VUE~, ~МОК~.

**Опираться на:** ~PHP~ (`game_npc`, `GameNpcHttp`, `GameNpcs`, `GameNpcProjection`,
`GameProjectionAccess`, `GamePortFactory`, [`game-plan-06.md`](game-plan-06.md), [`game-plan-14.md`](game-plan-14.md),
[`game-system.md`](game-system.md), [`smarttable.md`](smarttable.md),
[`php-coding-standards.md`](php-coding-standards.md)), ~НЕ ОСНОВА~ (мок
`tags: string[]` в `GameNpc.ts` / `mockGameNpcs.ts` и имя `getNpcSummaries`:
показывают желаемое поведение поиска, но не являются контрактом бэкенда).

**Родитель:** [`game-roadmap.md`](game-roadmap.md) G6.
**Переопределяет:** [`game-plan-06.md`](game-plan-06.md) строка «поиск по тегам»
в разделе «Что не закрыто» (:40), пункт «`game.getNpcSummaries` и пачка листов»
(:122) и пункт «Отдельные `tags` … рядом с `version`» (:126) в разделе
«Дефекты эскиза». Само имя `game.getNpcSummaries` в PHP по-прежнему не появляется:
вместо него `game.getNpcList`.

Цель: у NPC появляются описательные теги с нормализованным хранением и
серверный поиск по ним (строка + точные теги) с пагинацией. Список NPC на
детальной странице игры перестаёт фильтроваться на клиенте по `getRoster`.

## 1. Сверка с текущим кодом

- `game_npc` (`Table/GameNpcTable.php:35–53`): `id`, `game_id`, `name`,
  `version` (JSON), `actual_version` (CAS), `visibility` (JSON). Тегов нет.
- `GameNpcRecord`, `CreateGameNpcInput`, `UpdateGameNpcInput`, `GameNpcView::detail`
  (`Service/GameNpcView.php:40–54`) поля `tags` не содержат.
- `GameNpcRepository::getListByGame()` (`Repository/GameNpcRepository.php:115–133`)
  грузит все строки игры одним `ListQuery`, без фильтра и пагинации.
- `GameNpcProjection::briefs()` / `brief()` (`Service/GameNpcProjection.php:86–113`)
  отдают `{type:'npc', id, name, actualVersion}`; видимость решает
  `GameProjectionAccess::npcAdmitted` (обёртка `GameNpcProjection::admitted`)
  в PHP, до ответа. У `GameCardAccess` метода `npcAdmitted` нет: там только
  `isVisible` и `retainVisible`.
- `game.findNpc` (`GameNpcHttp::find`, `Service/GameNpcHttp.php:94–106`) — получение
  одного NPC по id для контекста заметок, не текстовый поиск.
- Живой `GameApi.getNpcSummaries()` (`draft-front_1.2ds/.../Service/GameApi.ts:490–496`)
  не делает запроса: тянет `game.getRoster` и фильтрует **по имени** на клиенте,
  `nextCursor: null`. Теги в ростер не попадают, `createNpc`/`updateNpc` их не шлют.
- Мок (`Mock/mockGameNpcs.ts:136–143, 161–181`) ищет подстрокой в
  `[name, shortDescription, ...tags]`, `NpcCard.vue:118–126` уже рисует
  `v-combobox` тегов. Это желаемое поведение, не контракт.

Историческая SQL-таблица `tags` переименована в `keyword`
([`data-model.md`](data-model.md):171–172, [`history.md`](history.md):21–22):
глобальный справочник признаков правил. Для описательных тегов NPC он не
используется — у тегов NPC нет общего каталога и нет привязки к ревизии правил.

## 2. Границы

Входит:

- свободный ввод тегов (без справочника): строка → `code` + `label`;
  нормализованный `code` для поиска, `label` для показа;
- запись тегов при `game.createNpc` и `game.updateNpc` в одной транзакции со
  строкой NPC;
- новый action `game.getNpcList` с фильтром по строке и по точным тегам,
  курсорной пагинацией и тегами в записях;
- подсказки тегов — по одной записи на `code` игры (без отдельной таблицы-справочника);
- видимость по существующему `GameProjectionAccess::npcAdmitted` **до** среза страницы;
- реальный путь фронта: `NpcsTab` вызывает новый action, а не локальный фильтр.

Не входит:

- справочник тегов на игру/глобально, `game_npc_tag_dict`, FK на тег;
- переиспользование `keyword`/`linkset` (глобальный справочник признаков);
- теги карточки игры (`game.tags` / `forbiddenTags`) — их в PHP тоже нет
  ([`game-plan-01.md`](game-plan-01.md):38, 86, 131);
- модерация предложения игрока (`proposeNpc` в PHP не реализован), удаление NPC;
- полнотекстовый индекс MySQL и поиск по `shortDescription`/`fullDescription`:
  описания живут в `version` и в этом срезе не индексируются;
- миграция старых NPC: тегов до шага нет, писать нечего;
- новые коды ошибок и новые права.

## 3. Решения

1. **Новый action `game.getNpcList`, не `getNpcSummaries` и не `getNpcPage`.**
   `getNpcSummaries` — имя мок-метода, и тест
   `__tests__/Service/npcDetailAccess.test.ts:34` проверяет, что живой `GameApi`
   не вызывает `game.getNpcSummaries`; переносить это имя в PHP-контракт не нужно.
   `*Page` в проекте не встречается. У SmartTable `getList` — `limit + offset`,
   отдельного cursor-режима нет ([`smarttable.md`](smarttable.md):72); наш
   курсор — keyset-фильтр `id > :cursor`, как у ленты чата
   ([`smarttable.md`](smarttable.md):74), поверх `getList`. Конвенция имён:
   `game.getList`, `game.getMemberList`, `game.getCharacterList`,
   `game.getChronicleEntries`.
   Классы: `GetGameNpcListAction`, `GetGameNpcListInput`, `game.getNpcList`, CSRF `true`.
2. **Клиентский метод тоже переименовать в `getNpcList`.** Меньше расхождений
   между слоями: правятся `IGameApi`, `GameApi`, `MockGameApi`, все потребители
   из §7 и тесты. DTO `GameNpcListQuery`/`GameNpcListResult`
   сохраняют имена; `items` переводится на новый `GameNpcListItem`.
3. **Теги — метаданные строки, не часть листа.** `version` (choices/sheet)
   не трогается: это сохраняет мотив `game-plan-06.md:126`, снимая только
   запрет на отдельное хранилище.
4. **Свободный ввод, нормализация на записи.** `trim`, схлопывание пробелов,
   `mb_strtolower` → `code`; `label` — введённый текст без внешних пробелов.
   Пустые и дубли
   после нормализации отбрасываются (первый `label` побеждает). Лимит — 255
   символов по `StringField`; нарушение → `INVALID_PARAMS` до записи.
5. **Точные теги — AND, строка — подстрокой.** Набор чипов `tags[]` сужает
   результат по `code` (все указанные теги присутствуют). Строка `query` —
   подстрокой по `name` NPC и по `code`/`label` тегов. В SmartTable `LIKE` — это
   оператор `%` в `FilterCondition`, а не строка `LIKE`
   (`Core/SmartTable/Service/Query/ListScalarFilter.php:198`); шаблон
   `'%' . addcslashes($needle, '%_\\') . '%'` (прецедент —
   `Core/User/Repository/Query/UserPageQuery.php:147`). Подстрока идёт в рамках
   `game_id`, поэтому использует индекс `game_id`; при росте до тысяч NPC —
   отдельный шаг с FULLTEXT.
6. **Видимость — в PHP, до пагинации.** `GameProjectionAccess::npcAdmitted` —
   единственный источник истины (он же пускает владельца и `gm` через `leading`);
   дублировать scope в SQL нельзя. Сканируем сырые строки по `id ASC`, для каждой
   проверяем допуск и кладём в страницу, пока не набрали `limit`; `nextCursor` —
   id **последней просмотренной сырой строки**, в том числе скрытой. Так скрытые
   NPC не съедают слоты и не вызывают пропуск на следующей странице.
   `nextCursor === null` только когда сырые строки кончились. `total` не считается.
7. **Одна транзакция на запись.** `ISmartTableGateway::transaction()` уже
   используется в `GameNpcs::backfill()` (`Service/GameNpcs.php:87–90`), но
   `add()` и `change()` сейчас **не** в транзакции: именно их и оборачиваем.
   В ту же транзакцию: строка `game_npc` + полная замена строк `game_npc_tag`.
   При `GAME_CONFLICT` или `conflicts` сборки (`GameNpcs::change()` возвращает
   `['record' => null, ...]` до записи) теги не пишутся. Нормализация и валидация
   тегов — до входа в транзакцию.
8. **`tags` в ответах — `string[]` меток.** Фронтовый `GameNpc.tags` и
   `v-combobox` уже работают со строками, DTO менять не нужно. Сравнение и
   подсказки идут по `code`, который наружу не отдаётся.
9. **Отсутствие `tags` во входе `updateNpc` = «не менять»; пустой массив =
   «очистить».** Так старые клиенты не сотрут теги. В `createNpc` — `[]` по
   умолчанию.

## 4. Хранение

Новая карта `Table/GameNpcTagTable.php`, таблица `game_npc_tag`:

| Поле | Тип | Смысл |
| --- | --- | --- |
| `id` | `IdField` | Суррогат. |
| `npc_id` | `ReferenceField('npc_id', required, GameNpcTable::class)` | FK, `onDelete: cascade` — удаление NPC чистит теги. |
| `game_id` | `ReferenceField('game_id', required, GameTable::class)` | Скоуп запросов и подсказок; `restrict`. |
| `code` | `StringField('code', required + indexed, 255)` | Нормализованный тег, по нему ищем. |
| `label` | `StringField('label', required, 255)` | Что показывать в UI. |

`defineUniqueKeys(): [['npc_id', 'code']]` (синтаксис — как в
`RuleSpaceCatalogItemTable.php:53–58`) — один тег на NPC, идемпотентная запись.
Поля задаются в обычной форме:
`new StringField('code', FieldSettings::fromOptions(['required' => true, 'indexed' => true]), 255)`.
Индекс `code` + FK-индексы `npc_id`/`game_id` закрывают поиск по тегу и скоуп
по игре. Составного не-unique индекса `(game_id, code)` в SmartTable v1 нет;
`SELECT DISTINCT ...` работает по индексу `game_id` или `code` и на текущих
объёмах достаточен. Если понадобится — отдельный шаг через data-step по образцу
`Align*ColumnsStep`, не в этом плане. У SmartTable нет удаления по фильтру:
`replace()` сначала читает id строк NPC через `getList`, затем вызывает
`delete(id)` для каждого и пишет новые пачкой `addMany`.

Новая схема `Schema/GameNpcTagSchema.php` (`getTableClasses()` + `install()`)
регистрируется в `Setup/GameModuleSetup.php:48–61` рядом с `GameAdmissionSchema`
и др. Порядок DDL определяет `TableSetupOrder` по графу FK, так что добавление
в конец массива безопасно. `GameSchema` с его «потолком в шесть зависимостей»
не меняется — это уже принятый паттерн для новых таблиц Game.

Репозиторий `Repository/GameNpcTagRepository.php`:

- `replace(int $npcId, int $gameId, array $tags): void` — удалить все строки
  NPC и записать новые пачкой `addMany` (до 10000, план 19 SmartTable);
- `npcIdsByCode(int $gameId, string $code): array<int, int>` — точное совпадение;
- `npcIdsByText(int $gameId, string $needle): array<int, int>` — подстрокой по
  `code`/`label`;
- `tagsOfGame(int $gameId): array<int, array{code: string, label: string}>` —
  по одной записи на `code` для подсказок, через `aggregate()` с `group: ['code']`
  и детерминированным `new MinField('label', 'label')` (у `MinField` обязателен
  alias, `Core/SmartTable/Dto/MinField.php:24–35`); лимит групп SmartTable — 500
  ([`smarttable.md`](smarttable.md):72), поэтому `facets.tags` тоже ограничен 500;
- `forNpcIds(array $npcIds): array<int, list<string>>` — один запрос на страницу
  записей, без N+1.

Нормализация и LIKE-экранирование — отдельный маленький класс
`Service/GameNpcTagNormalizer.php` (чистая unit-функция, без БД).

## 5. Модуль и слои

| Тип | Файл | Задача |
| --- | --- | --- |
| карта | `Table/GameNpcTagTable.php` | `game_npc_tag`, unique `(npc_id, code)` |
| схема | `Schema/GameNpcTagSchema.php` | DDL, регистрация в `GameModuleSetup` |
| репозиторий | `Repository/GameNpcTagRepository.php` | замена и чтение тегов |
| репозиторий | `Repository/GameNpcRepository.php` | новый keyset-метод чтения `id > cursor` по наборам `npc_id`, вместо `getListByGame()` |
| нормализация | `Service/GameNpcTagNormalizer.php` | trim/lower/merge/dedup/LIKE |
| сценарий | `Service/GameNpcs.php`, `GameNpcTagWriter.php` | запись в транзакции |
| чтение | `Service/GameNpcList.php`, `GameNpcListItem.php` | фильтр, видимость, курсор |
| HTTP | `Service/GameNpcHttp.php` | `list()` + правка `create()`/`update()` |
| вид | `Service/GameNpcView.php` | `tags` в JSON карточки (4-я зависимость) |
| DTO | `Dto/Action/{GetGameNpcListInput,CreateGameNpcInput,UpdateGameNpcInput}.php` | вход |
| action | `Action/GetGameNpcListAction.php` | тонкий обработчик |
| конфиг | `module.config.php` | регистрация `game.getNpcList` рядом с `game.getNpc`/`game.findNpc` (:468–475), `csrf: true` |

DAG не меняется: новых рёбер и портов нет, `events` остаётся `[]` (фактические
зависимости Game перечислены в [`module-map/Roleplay/Game.md`](module-map/Roleplay/Game.md)).
`GameHttp`/`GameProjections` не расширяются: список NPC — отдельный тонкий
action, как и остальные NPC-actions в [`game-plan-06.md`](game-plan-06.md):94.
`GamePortFactory::createNpcHttp()` — единственное место сборки `GameNpcHttp`
(`Service/GamePortFactory.php:239–264`): там передаётся новая зависимость
`GameNpcList`, обновляется сборка `GameNpcs` и `GameNpcView` под репозиторий
тегов. Единственные вызовы `GameNpcs::add()`/`change()` — в `GameNpcHttp`
(`:59`, `:125`); `translate()` идёт через `GameNpcs::translate()` и теги не
пишет. Действие регистрируется в `module.config.php` с новым action и `use`-импортом.

## 6. HTTP

### `game.getNpcList`

Вход (`GetGameNpcListInput`): `gameId:int`, `query?:string`, `tags?:string[]`,
`cursor?:string` (id последней просмотренной сырой строки), `limit?:int`
(по умолчанию 50, допустимо 1..200 — существующий вызов с `limit: 200` из
`InitiativeTrack.vue` должен продолжать работать; вне диапазона — `INVALID_PARAMS`),
`withFacets?:bool` (по умолчанию false). Ключ `status` на сервер не идёт:
у `game_npc` нет колонки `status`, все NPC фактически active; клиентские вызовы
с `status: 'active'` остаются совместимыми.

Выход:

```json
{
  "items": [{ "id": 12, "name": "Торговец Ирвинг", "actualVersion": 3, "tags": ["Торговец", "Информатор"] }],
  "nextCursor": "17",
  "facets": { "tags": ["Антагонист", "Информатор", "Торговец"] }
}
```

`facets.tags` — метки подсказок по всей игре (без учёта фильтра), по одной на
`code` (детерминированный `label` — минимальный), отсортированы по `code`,
не более 500. Клиент шлёт эти метки в `tags[]`, сервер их нормализует.
Ключ `facets` присутствует только при `withFacets: true`; без него `aggregate()`
не вызывается. `NpcsTab` запрашивает подсказки, остальные потребители — нет.

Порядок обработки:

1. актор и игра; `GameProjectionAccess::open($gameId, $actorUserId, $viewAll)`
   (ключ `game.view_all` берётся как в `GameProjectionHttp::roster()`).
   Нет права → `GAME_NOT_FOUND`, нет актора → `AUTH_REQUIRED`;
2. сузить `npc_id` по `game_id`, затем по `tags[]` (пересечение) и `query`
   (объединение name/text), затем `id > cursor`; имя NPC — `LIKE` по
   `game_npc.name` в новом keyset-методе `GameNpcRepository`;
3. загрузить сырые записи по `id ASC` этим же методом и проверять `npcAdmitted`
   (PHP);
4. пока не набрали `limit`, добавлять допущенные записи, запоминая id каждого
   просмотренного сырого ряда; чтобы отличить «страница полная» от «строки
   кончились», после набора `limit` сделать ещё один шаг чтения сырой строки:
   есть она — `nextCursor` = id последнего просмотренного ряда, нет — `null`.
   После цикла подтянуть теги пачкой для страницы.

### `game.createNpc` / `game.updateNpc`

- `createNpc`: добавить `tags?:string[]` (по умолчанию `[]`).
- `updateNpc`: добавить `tags?:string[]`; отсутствие ключа — оставить как есть.
- Оба действия по-прежнему требуют игру не `completed` и право `game.edit` /
  `game.edit_all`. `game.translateNpc` теги не меняет: он трогает только лист
  и CAS.
- `GameNpcHttp::list()` — новый публичный метод; конструктор уже имеет 5
  зависимостей, предел 6 ([`php-coding-standards.md`](php-coding-standards.md):143),
  поэтому `GameNpcList` собирается в `GamePortFactory::createNpcHttp()` и
  передаётся шестым аргументом. Внутри `GameNpcHttp` собрать его нельзя: там нет
  ни `GameProjectionAccess`, ни доступа к фабрике.
- `GameNpcView::detail()` добавляет в JSON `'tags' => list<string>` (метки).
  Репозиторий тегов вводится четвёртой зависимостью в сам `GameNpcView` (сейчас
  их три) — так `GameNpcHttp` остаётся на шести зависимостях. Ответы `conflicts`
  тегов не содержат.

Ошибки: прежние `GAME_INVALID`, `GAME_NOT_FOUND`, `GAME_CONFLICT`,
`AUTH_REQUIRED`, `AUTH_DENIED`, `INVALID_PARAMS`. Новых нет. Невалидный тег
(пустой, >255, неверный тип) — `INVALID_PARAMS`, до изменения строк.

## 7. Фронтенд

- `Dto/GameNpcListItem.ts` — `{id, name, actualVersion, tags}`.
- `Dto/GameNpcListQuery.ts` — добавить `tags?: string[]` и `withFacets?: boolean`;
  `status` оставляем в DTO как no-op для совместимости со старыми вызовами,
  серверу его не передаём.
- `Dto/GameNpcListResult.ts` — `items: GameNpcListItem[]`, `facets?: { tags: string[] }`.
- `Interface/IGameApi.ts` — `getNpcList` вместо `getNpcSummaries`.
- `Service/GameApi.ts` — `getNpcList` вызывает `game.getNpcList`, убрать
  локальный фильтр и `nextCursor: null`, не слать на сервер `status` и
  передавать `withFacets`; `createNpc`/`updateNpc` передают `tags`; `npcOfPhp`
  продолжает читать `record.tags` (теперь ключ есть).
- `Mock/mockGameApi.ts`, `Mock/mockGameNpcs.ts` — переименовать метод, сохранить
  прежнюю подстроку по `[name, shortDescription, ...tags]` как мок-поведение и
  привести ответ к тому же контракту: `items` с `tags`, курсор по id последней
  строки (сейчас — числовой offset), опциональные `facets`, `status` игнорируется
  ([`frontend-rules.md`](../../draft-front_1.2ds/frontend-rules.md):50).
- `Component/Detail/NpcsTab.vue` — брать `getNpcList`, передавать `tags` и
  `withFacets: true`, показывать чипы в строке и добавить фильтр-чипы сверху
  (`facets.tags`); debounce 250 мс и «Загрузить ещё» остаются. Логику выбора
  чипов и работы с `facets` держать в `Service/`, не в `.vue`
  ([`frontend-rules.md`](../../draft-front_1.2ds/frontend-rules.md):12–21).
- **Все потребители старого метода**: `GameChatTab.vue` (два вызова),
  `ChronicleTab.vue`, `LootTab.vue`, `InitiativeTrack.vue` (`limit: 200`),
  `InitiativeDialog.vue`, `GameNoteContextService.ts`, `NpcsTab.vue`. Меняется
  имя метода и тип `items` (`GameNpcListItem` — надмножество `GameRosterNpc`,
  поэтому совместимость по полям `id`/`name`/`actualVersion` сохраняется);
  вызовы с `status: 'active'` и `limit: 100/200` остаются рабочими.
  Отдельно: `toLegacyNpc()` в `GameChatTab.vue:588`, `ChronicleTab.vue:125` и
  `LootTab.vue:169` сейчас жёстко пишут `tags: []` — заменить на `summary.tags`,
  иначе теги в этих представлениях потеряются.
- `__tests__/Service/npcDetailAccess.test.ts:31–34` — обновить ожидания
  (`getNpcList`, `game.getNpcList`, отсутствие `game.getNpcSummaries`).
  Остальные тесты, ссылающиеся на `getNpcSummaries`, — прогнать и поправить вызовы.
- Показ тегов игроку — как сейчас в `NpcCard.vue:137–141`; редактирование —
  только ведущий.

## 8. Канон и совместимость

- `game-plan-06.md:40` («поиск по тегам» не закрыт), `:122`
  («`game.getNpcSummaries` и пачка листов» — дефект эскиза, G14) и `:126`
  («отдельные `tags` рядом с `version`» — дефект эскиза) переопределяются
  этим планом. Теги хранятся отдельной таблицей, но **не** колонкой рядом с
  `version` и не в JSON листа. Причины прежнего запрета (нет модерации игрока,
  нет второго листа, описания в `choices`/`sheet`) сохраняются.
- `game-plan-14.md`: `game.getRoster` не меняется, краткий NPC в нём по-прежнему
  `{type,id,name,actualVersion}`. Список с тегами — отдельный action.
- `game-roadmap.md` G6/G14: при реализации добавить пометку о закрытом поиске
  по тегам; карточку модуля и индекс обновить `composer maps` и `composer docs-check`.
- Реализацию Vue и моков не считать основой для бэкенда; поведение сверять с
  этим планом и `~PHP~-контрактом`.

## 9. Тесты

PHP unit:

- `GameNpcTagNormalizerTest`: trim, регистр, двойные пробелы, пустые/дубли,
  лимит 255, экранирование `%`/`_` для `LIKE`.
- `GameNpcListTest`: `tags[]` AND против `query` OR, видимость до курсора,
  `nextCursor` по последнему просмотренному сырому ряду (скрытые строки не
  проваливаются), страница короче `limit`, если часть сырых строк скрыта.

PHP mysql (`GameNpcTagMysqlTest`, suite `game`, отдельный контейнер на 127.0.0.1:3307):

- создание пишет строки тегов и метки; повтор с тем же code не дублирует;
- изменение заменяет набор: старые теги исчезают, новые появляются;
- `GAME_CONFLICT` по `actual_version` и `conflicts` сборки не меняют теги;
- `tags[]` — AND: NPC с одним из двух тегов в выдачу не попадает;
- `query` — подстрокой по имени и по тегу; `%` не работает как wildcard;
- видимость: скрытый `scope: gm` NPC не попадает в страницу и не съедает слот;
- курсор: вторая страница продолжает после последней просмотренной сырой строки,
  включая скрытые;
- `facets.tags` — уникальные метки игры (по одной на `code`), отсортированы,
  не более 500; без `withFacets` ключа `facets` в ответе нет;
- соседняя игра по тегу не находится;
- `limit: 200` и вызовы с `status: 'active'` из фронта принимаются.

Фронт (vitest):

- `GameApi` вызывает `game.getNpcList` и мапит `tags`;
- `NpcsTab` передаёт `tags` из чипов и не вызывает локальный фильтр;
- все потребители (`GameChatTab`, `ChronicleTab`, `LootTab`, `InitiativeTrack`,
  `InitiativeDialog`, `GameNoteContextService`) находят метод под новым именем;
- мок-тесты `npcDetailAccess`, `gameApiNpcDescription`, `mockGameNpcs`.

Самопроверка: `composer stan`, `composer test:unit`, suite `game` +
`GameNpcTagMysqlTest`, `npx vitest run <затронутые файлы>`. Полный
`bash tools/test-full.sh` — только после ручной проверки и по подтверждению
пользователя ([`AGENTS.md`](../../AGENTS.md), [`php-coding-standards.md`](php-coding-standards.md)).

## 10. Todo

- [x] **table** — `game_npc_tag`, схема, регистрация в `GameModuleSetup`.
- [x] **normalizer** — нормализация и LIKE-экранирование.
- [x] **write** — теги в `createNpc`/`updateNpc`, одна транзакция.
- [x] **read** — `game.getNpcList`, фильтр, видимость, курсор, facets,
      регистрация действия в `module.config.php`.
- [x] **front** — `getNpcList`, чипы, фильтр, правка тестов и моков.
- [ ] **gates** — PHP unit/mysql, vitest, stan пройдены; ручная проверка и полный
      прогон — по подтверждению пользователя.

## 11. Acceptance

- Теги хранятся в `game_npc_tag`, не в `version` и не в колонке `game_npc`.
- `code` нормализован, `label` сохранён; дубли и пустые значения не пишутся.
- Запись тегов атомарна со строкой NPC; конфликт CAS ничего не пишет.
- Поиск работает на сервере: подстрока + точные теги (AND), видимость до
  пагинации, настоящий `nextCursor`.
- `game.getRoster` и `game.findNpc` не изменились; `game.getNpcSummaries` в PHP
  не появился.
- Все семь потребителей фронта переведены на `getNpcList`; вызовы с `limit: 200`
  и `status: 'active'` работают.
- Список на детальной странице игры показывает теги и фильтрует через
  `game.getNpcList`, а не локальным `filter()`.
- Новых кодов ошибок, прав и зависимостей модуля нет.

## 12. Документы захода

этот файл; [`game-roadmap.md`](game-roadmap.md) G6/G14;
[`game-plan-06.md`](game-plan-06.md); [`game-plan-14.md`](game-plan-14.md);
[`game-system.md`](game-system.md); [`data-model.md`](data-model.md);
[`smarttable.md`](smarttable.md); [`php-coding-standards.md`](php-coding-standards.md);
[`draft-front_1.2ds/frontend-rules.md`](../../draft-front_1.2ds/frontend-rules.md).

## 13. Журнал

| Дата | Результат |
| --- | --- |
| 2026-11-19 | План создан. Сверка с кодом: теги есть только в моке, в `game_npc` и PHP-контракте их нет; живой поиск — локальный фильтр по имени через `getRoster`. Решения: свободный ввод + нормализованный `code`; отдельная таблица `game_npc_tag` с unique `(npc_id, code)` и индексом `code`; новый action `game.getNpcList` (не `getNpcSummaries`, не `getNpcPage`); строка-подстрока + точные чипы AND; видимость в PHP до пагинации; запись в одной транзакции; клиентский метод тоже переименовывается. |
| 2026-11-19 | Перепроверка по коду и канону. Исправлено: `npcAdmitted` — метод `GameProjectionAccess`, а не `GameCardAccess`; предел 6 зависимостей — из `php-coding-standards.md:143`, а не `game-plan-06.md:94`; у `getList` нет cursor-режима, наш keyset — фильтр `id > cursor`; транзакция нужна именно для `add()`/`change()` (сейчас только `backfill()`); переименование задевает ещё пять компонентов и сервис; `limit: 200` существующего вызова и `status: 'active'`; сборка в `GamePortFactory`; уточнены курсор, лимит `facets` (500), оператор `%` и `addcslashes`, переопределение `game-plan-06.md:122`. |
| 2026-11-19 | Вторая перепроверка. Добавлено: регистрация `game.getNpcList` в `module.config.php`; `withFacets` во фронтовом DTO и передача его `NpcsTab`, `GameApi` не шлёт `status`; `MinField` требует alias; `translate` теги не трогает; три `toLegacyNpc()` жёстко пишут `tags: []` и их надо поправить; тест на отсутствие `facets` без `withFacets`; новый keyset-метод `GameNpcRepository`; уточнён `nextCursor` (дополнительный шаг чтения, чтобы отличить конец строк от полной страницы). |
| 2026-11-19 | Пользователь подтвердил три решения: пагинация — курсор `id > cursor` + кнопка «Загрузить ещё» (без номеров страниц и `total`); `withFacets?: bool` по умолчанию `false`; `limit` 1..200 по умолчанию 50. Решения считаются окончательными. |
| 2026-11-19 | Реализация. Отклонения от черновика плана, выявленные при кодировании: `MinField('label', 'label')` не работает — alias не может совпадать с колонкой карты, взят `min_label`; курсор `0` нельзя передавать в фильтр `id > :cursor` (`IdField` минимум 1), поэтому условие добавляется только при `cursor > 0`; `likePattern` экранирует `%` через `addcslashes`, подстрока `%` находит только NPC с буквальным `%`. Транзакция вынесена в `GameNpcTagWriter::writeWithTags()`, чтобы `GameNpcs` не превышал 500 строк. Помечен roadmap G6/G14 и `game-plan-06.md`. |
| 2026-11-19 | Самопроверка: `composer stan` чисто; `composer test:unit` 1238 тестов; suite `game` 771 тест, включая `GameNpcTagMysqlTest` (7 тестов) и `GameNpcTagNormalizerTest`; vitest — 4 файла / 19 тестов по NPC. `composer quality` падает только по унаследованным долгам (дубли, `NoteRepository`), файлы плана в PHPCS чистые. Полный прогон и ручная проверка — после подтверждения пользователя. |
