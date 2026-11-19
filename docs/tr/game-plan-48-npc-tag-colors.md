# План 48 — цвета тегов NPC, фильтр-бар и кликабельные теги

**Статус:** ~СДЕЛАНО~

**Реализация:** ~PHP~, ~VUE~, ~МОК~.

**Опираться на:** ~PHP~ (`game_npc_tag`, `GameNpcTagNormalizer`, `GameNpcTagRepository`,
`GameNpcTagWriter`, `GameNpcList`, `GameNpcView`, `GameNpcHttp`, `GamePortFactory`,
`GameModuleSetup`, `GamePermissionKeys`, [`game-plan-47-npc-tags.md`](game-plan-47-npc-tags.md),
[`game-plan-06.md`](game-plan-06.md), [`game-system.md`](game-system.md),
[`php-coding-standards.md`](php-coding-standards.md)), ~VUE~ (`FilterBar`,
`useFilterBuffer`, `fieldTypeRegistry`, реестр кастомных типов по образцу `user`),
~НЕ ОСНОВА~ (мок `mockGameNpcs.ts`: эталон контракта Filtering, но не источник
правил для PHP).

**Родитель:** [`game-roadmap.md`](game-roadmap.md) G6, продолжение плана 47.
**Переопределяет:** план 47 в части формы ответа `tags` (строка → объект с цветом)
и в части UI списка NPC (строка поиска + полоса чипов → единый `FilterBar`).

Цель: у тегов NPC появляется цвет на уровень игры, теги в списке становятся
кликабельными фильтрами, а поиск по имени и тега переносится в общий `FilterBar`
с кастомным полем мультивыбора. **Менять цвет можно только у уже созданных
тегов** — в отдельном диалоге управления цветами; при создании тега цвет не
выбирается и в карточке NPC редактора цвета нет.

## 1. Сверка с текущим кодом

- План 47 реализован: `game_npc_tag(npc_id, game_id, code, label)`,
  `UNIQUE (npc_id, code)`; цвета в хранилище и в DTO отсутствуют.
- `GameNpcTagNormalizer::normalize()` возвращает `{code, label}`;
  `GameNpcTagRepository::forNpcIds()` — `array<int, list<string>>` меток;
  `tagsOfGame()` — `{code, label}` по одному на code.
- `Service/GameNpcListItem::toJson()`, `GameNpcView::detail()` и
  `GameNpcList::itemsOf()` отдают `tags: string[]`; `facets.tags: string[]`
  (`facetLabels()` мапит `{code,label}` в метки).
- `game.getNpcList` уже умеет `query` (подстрока по имени и тегам) и
  `tags[]` (AND по code), курсор `id > cursor`, видимость до среза.
  Новый фильтрационный контракт не нужен.
- `NpcsTab.vue` сейчас держит `<v-text-field>` поиска, полосу facet-чипов,
  `selectedTags`, `query` и отдельный `reloadDebounced`.
- В проекте есть `Core/UI/Component/FilterBar.vue` (полоса чипов + попен с
  полями; свободный поиск живёт в ключе `q` через `useFilterBuffer`) и механизм
  кастомных типов: `Core/User/init.ts` регистрирует `'user'` с
  `UserFieldTypeInterpreter` + `UserSelectFilter.vue`. Пример поля —
  `charactersGridManifest.ts`: `{ key: 'ownerId', label: 'Владелец', type: 'user' }`.
- Мультивыбора среди фильтров нет, модель `FilterValue` не содержит массивов
  (но включает объекты с `mode`/`value`/`from`/`to`). FilterBar как компонент
  менять не требуется: новый тип регистрируется в реестре `fieldTypeRegistry`.

## 2. Границы

Входит:

- отдельная таблица-словарь цветов на игру: `(game_id, code) → color`;
- автоматическое заполнение цветом **уже существующих** тегов (детерминированный
  «свободный» цвет, не занятый другими кодами игры) и ручная смена цвета;
- action пакетной смены цветов существующих тегов игры, только для ведущего;
- цвет в ответах `game.getNpcList` и `game.getNpc` вместе с `code`/`label`;
- единый `FilterBar` в `NpcsTab`: `q` → `query`, кастомное поле `npc-tags`
  (мультивыбор кодов, AND) → `tags[]`;
- кликабельные теги в списке NPC и в карточке — добавляют/убирают код в фильтре;
- диалог «Цвета тегов» со списком всех существующих тегов игры и выбором HEX/случайного цвета.

Не входит:

- выбор цвета при создании тега и редактор цвета в `NpcCard`;
- цвет «на NPC»: один код = один цвет на игру, смена видна везде сразу;
- глобальный справочник цветов, привязка к `keyword`/`linkset` или ревизии правил;
- изменение CAS `actualVersion` NPC при смене цвета (цвет — не часть листа);
- удаление тегов, переименование `code` и смену `label` цветовым диалогом;
- новые режимы фильтрации (`OR` вместо AND, регулярки, полнотекстовый индекс);
- переделку runtime-кода `FilterBar`, `FilterPopup`, `useFilterBuffer` и
  `FilterChipService` (допускается только type-only расширение `FilterValue` и
  `FilterField.options` в `Core/UI`, см. §6.1).

## 3. Решения

| Решение | Обоснование |
| --- | --- |
| Цвет хранится в отдельной таблице `(game_id, code)`, а не в строке тега NPC | Один тег во всех NPC игры имеет один цвет; правка цвета — одна операция уровня игры |
| Формат `color` — `#RRGGBB`, uppercase; валидация на бэкенде | Простой HEX для `v-color-picker`, единый формат в БД и JSON |
| Цвет по умолчанию генерируется автоматически и является «свободным» | У существующих тегов цветов нет; нужно заполнить словарь без ручного ввода и без коллизий |
| Смена цвета — пакетный action `game.setNpcTagColors`, одна транзакция | Диалог меняет несколько тегов за раз; частичный успех нежелателен |
| Фильтр по тегам — кастомный тип поля `npc-tags`, не правка ядра | В проекте уже принят паттерн `user`; мультивыбор оформляется новым виджетом и интерпретатором |
| Значение поля `npc-tags` — массив `code` | Совпадает с контрактом `game.getNpcList.tags[]`, не требует перевода label → code |

**Центральная концепция:** цвет — свойство пары `(game_id, code)` в словаре, а
не поле строки NPC. При создании тега (вместе с NPC) пользователь цвет **не
выбирает**: для каждого нового кода автоматически берётся первый свободный
оттенок палитры игры. Цвет не пишется в `game_npc_tag`; чтение любого NPC
подставляет его по `code` из словаря. Поэтому смена цвета тега «Тест» в
диалоге мгновенно меняет этот тег у **всех** NPC игры — в списке, карточке и
фильтре. Один и тот же код в разных играх может иметь разные цвета.

## 4. Хранение

### 4.1. Карта `game_npc_tag_color`

`Table/GameNpcTagColorTable.php`:

- `id` (`IdField`);
- `game_id` — `ReferenceField` на `GameTable`, `required`, `indexed`;
- `code` — `StringField(255)`, `required`, `indexed`;
- `color` — `StringField(7)`, `required`;
- `defineUniqueKeys()` (protected) → `[['game_id', 'code']]` — валидный кортеж
  из двух полей; `code(255)` на границе допустимой длины для unique.

`Schema/GameNpcTagColorSchema.php` — по образцу существующего
`Schema/GameNpcTagSchema.php`: у схемы только `getTableClasses()` и `install()`,
а `install()` вызывает `createTable()` / `updateTable()` у `IOpenedSchema`.
Индексы и UNIQUE строятся из карты в `IndexSchema`, отдельно их создавать не нужно.
Регистрация: `Setup/GameModuleSetup.php` (добавить `getTableClasses()` в список),
`tests/GameMysqlFixture.php` (`install()` новой схемы),
`tests/GameMysqlTables.php` (класс таблицы в списке сноса — **до
`GameTable::class`**, лучше сразу перед `GameNpcTagTable::class`: `deleteTable()`
снимает только FK, объявленные самой удаляемой таблицей, поэтому родитель
нельзя сносить раньше ребёнка).

### 4.2. Генерация свободного цвета

`Service/GameNpcTagColorPalette.php`:

- `pickFree(string $code, array<string> $usedColors): string`;
- палитра из ~12 заранее подобранных HEX-оттенков, старт —
  `hexdec(hash('crc32b', $code)) % count` (
  **`hash()` возвращает hex-строку: `%` напрямую даёт PHP Warning и неверный индекс**;
  допустимо также `abs(crc32($code)) % count`);
- линейный поиск первого цвета, которого нет в `$usedColors` (сравнение в upper case);
- если палитра исчерпана — fallback: HSL «золотой угол» с индексом по хешу кода;
  индекс тоже перебирается вперёд, пока оттенок не окажется вне `$usedColors`:
  у разных кодов хеш может совпасть, и без этого probes они получат один цвет;
- результат детерминирован: повторный вызов для того же кода и набора занятых цветов
  даёт тот же цвет.

Существующие записи без цвета получают цвет через тот же `pickFree()` в
`getColorsOfGame()` — отдельная data-миграция не нужна. При создании тега
цвет **не выбирается и не передаётся клиентом**: `ensureForCodes()` подбирает
свободный оттенок палитры игры автоматически (см. §4.3).

### 4.3. Репозиторий

`Repository/GameNpcTagColorRepository.php` открывает записи `GameNpcTagTable`
через тот же `ISmartTableGateway` (для валидации кодов) и
`GameNpcTagColorTable`:

- `getColorsOfGame(int $gameId): array<string, string>` — `code → color` на
  всю игру. Коды собираются из `game_npc_tag` игры **в детерминированном
  порядке (`ORDER BY code`)**, цвета берутся из словаря; для кодов без записи
  считается `pickFree()`, при этом уже вычисленные fallback-цвета добавляются
  в `usedColors` — иначе два тега без записи могут получить один цвет, а
  нестабильный порядок обхода сделает результат невоспроизводимым. В
  `usedColors` попадают **все** цвета словаря игры, включая «сиротские» записи
  кодов, у которых больше нет строк в `game_npc_tag`: иначе такой оттенок будет
  выдан другому коду, а при повторном появлении первого тега два кода игры
  получат один цвет (см. §7);
- `ensureForCodes(int $gameId, array<string> $codes): void` — вставка
  недостающих `(game_id, code, color)`, причём цвет берётся из
  `getColorsOfGame($gameId)`, то есть совпадает с тем, что уже показывался
  читателю для этого кода. Существующие записи не перезаписываются.
  Вызывается из `GameNpcTagWriter::writeWithTags()` **внутри уже открытой
  транзакции**: запись NPC и словаря остаётся атомарной;
- `replace(int $gameId, array<string, string> $colors): void` — пакетная смена:
  сначала валидация всех кодов (код должен присутствовать в `game_npc_tag` этой
  игры), затем одна транзакция: одним `getList()` читаются уже существующие
  записи `(game_id, code)`, после чего для каждого кода вызывается `add()` или
  `update($id, ['color' => …])`. Нативного upsert в `IOpenedRecords` нет —
  он эмулируется чтением + `add`/`update` внутри транзакции.

**Важно:** ни сбор кодов для `getColorsOfGame()`, ни валидация кода в
`replace()` и `setNpcTagColors()` не идут через `tagsOfGame()` — тот ограничен
500 строками (`GameNpcTagRepository.php:137`) и предназначен только для
UI-подсказок. Оба используют отдельные запросы по `(game_id, code)` **без
лимита**, иначе у игры с большим числом тегов цвета и валидация «потеряют хвост».

`GameNpcTagRepository` цветов не знает: `forNpcIds()` лишь добавляет `code`
в список выбираемых полей (сейчас `['npc_id', 'label']`) и по-прежнему
возвращает `array<int, list<array{code, label}>>`, `tagsOfGame()` —
`list<array{code, label}>`. Объекты `{code, label, color}` собираются в
сервисах **одним вызовом `getColorsOfGame()` на запрос**, без N+1:

- `GameNpcList::list()` передаёт `gameId` в `itemsOf()` и `facetLabels()`; оба
  метода подставляют `color` по `code` из полученной карты;
- `GameNpcListItem` меняет тип конструктора `array<int, string> $tags` на
  `array<int, array{code, label, color}>`; `toJson()` отдаёт эти объекты как есть;
- `GameNpcView::detail()` берёт `gameId` из `$record->getGameId()` — работает
  и при `$game === null` (создание NPC).

`GamePortFactory::createNpcHttp()` — единственная точка сборки; туда же
добавляется передача `GameNpcTagColorRepository` во **все** потребители:
`GameNpcHttp` (`setTagColors()` + валидация кодов), `GameNpcTagWriter`
(`ensureForCodes()`), `GameNpcList` и `GameNpcView`.

## 5. HTTP и PHP-слои

### `game.setNpcTagColors`

Новый вход `Dto/Action/SetGameNpcTagColorsInput.php`:

- `int $gameId`;
- `array<mixed> $colors` — список `{code: string, color: string}`.

Обработчик `Action/SetGameNpcTagColorsAction.php` →
`GameNpcHttp::setTagColors()`:

- `assertEditor($gameId)` — только ведущий (как `createNpc`/`updateNpc`);
- `GameNpcTagNormalizer::normalizeColor()` проверяет `#RRGGBB` иначе
  `INVALID_PARAMS`;
- дубли кодов в payload и пустой `code` → `INVALID_PARAMS`;
- код не существует среди тегов игры → `INVALID_PARAMS` (не создаём «висячих»
  записей словаря); проверка — прямым запросом по `(game_id, code)` без лимита,
  не через `tagsOfGame()` с его лимитом 500 (см. §4.3);
- успех → обработчик возвращает `[]`; HTTP-обёртка `ActionResponse::ok()`
  даёт `{"success":true,"data":[]}`, без `actualVersion`.

Маршрут `game.setNpcTagColors` (с `'csrf' => true`, как у остальных мутирующих
NPC-роутов) и фабрика обработчика в `module.config.php`.

### Форма ответов

`GameNpcListItem`, `GameNpcView::detail()` и `facets.tags` отдают:

```json
{
  "items": [
    {
      "id": 12,
      "name": "Ирвинг",
      "actualVersion": 1,
      "tags": [{ "code": "торговец", "label": "Торговец", "color": "#42B883" }]
    }
  ],
  "nextCursor": null,
  "facets": { "tags": [{ "code": "торговец", "label": "Торговец", "color": "#42B883" }] }
}
```

Фильтрационный контракт плана 47 не меняется: `query` — подстрока,
`tags[]` — коды (AND), `cursor` — id, `limit` 1..200, `withFacets` — флаг.
`game.getRoster` и `game.findNpc` не трогаются.

## 6. Фронтенд

### 6.1. FilterBar и кастомный тип `npc-tags`

- `NpcsTab.vue`: убрать **поле поиска** `v-text-field` в `v-card-title`
  (`NpcsTab.vue:359-366`) и полосу facet-чипов; остальные `v-text-field`
  (инлайн-добавление и предложение НПС) остаются; поставить
  `<FilterBar :fields="filterFields" :model-value="filters" @update:model-value="onFilterChange" />`.
  `q` из модели FilterBar мапится в `query`, `tags` — в `tags[]`. Вместе со
  старыми `query` / `selectedTags` удаляются `watch(query)`, `watch(selectedTags)`,
  `reloadDebounced` и ставший неиспользуемым импорт `debounce` (`NpcsTab.vue:3`):
  единственным источником фильтра становится модель FilterBar, `onFilterChange`
  мапит её в `GameNpcListQuery` и вызывает `load()`.
- `filterFields` вычисляется из `facets.tags`:
  `[{ key: 'tags', label: 'Теги', type: 'npc-tags', options: … }]`, где option
  — `{ label, value: code, color }`. `settingsKey` не передаём.
- Новый тип регистрируется в `registerGameModule()` (`Game/init.ts`) по образцу
  `registerUserModule()`:
  `fieldTypeRegistry.register('npc-tags', { interpreter: new NpcTagsFieldTypeInterpreter(), filterWidget: NpcTagsFilter })`;
  виджет подключается через `defineAsyncComponent`, чтобы `init.ts` не тянул `.vue`
  в node-тесты.
- `Service/Field/NpcTagsFieldTypeInterpreter.ts`: реализовать **все 4 метода**
  `IFieldTypeInterpreter` — `isActive` (непустой массив), `format` («Теги: A, B»
  по подписям `field.options`; это подпись чипа в полосе), `predicate` (вхождение
  кода в массив — для локального использования; серверный список не фильтрует)
  и `compare` (можно делегировать `BaseFieldTypeInterpreter`). `labelOf`,
  который есть у `UserFieldTypeInterpreter`, в интерфейсе не значится — это
  приватный вспомогательный метод.
- `Component/Filter/NpcTagsFilter.vue` (не `Component/Detail/`: это виджет
  `FilterBar`, а не вкладки Detail): `v-select multiple` с цветными чипами
  в пунктах; эмитит `string[]` кодов. `FilterPopup` передаёт виджету `field` и
  `modelValue`; пустое значение приходит из `useFilterBuffer.syncOnOpen()`
  как `''` (и `null` для select-подобных полей) и из `resetAll()` как `''` —
  виджет нормализует оба варианта в `[]`. Пустой массив коммитится как ключ
  `tags: []` (серверу безвредно); цветной чип в самой полосе не делается —
  `ActiveChip` не несёт
  цвета, это потребовало бы правки `FilterChips.vue` (в план не входит).
- **Type-only изменения в `Core/UI` (два, оба обязательны):**
  1. `Dto/Filter/Values/FilterValue.ts` — добавить `string[]` в union;
     `MaybeFilterValue` подхватит его через `FilterValue | null | undefined`,
     отдельная правка не нужна;
  2. `Dto/Filter/Field.ts` — расширить тип `options` полем `color?: string`,
     иначе `strict` + `vue-tsc` отклонят литерал `{ label, value: code, color }`
     проверкой лишних свойств.
  Runtime-код `FilterBar`, `FilterPopup`, `useFilterBuffer`, `FilterChipService`
  не изменяется.

### 6.2. Кликабельные теги

- В строках списка `NpcsTab.vue` чип тега: `label` + `color`, клик —
  `toggleTag(code)`, который меняет `filters.tags` и через FilterBar уходит в
  `game.getNpcList`. На чипе нужен `@click.stop`: родительский `v-list-item`
  иначе откроет карточку.
- `NpcCard.vue`:
  - цветные чипы `{label, color}` рисуются **для обеих ролей** — у ведущего
    сейчас вместо read-only блока стоит `v-combobox`, поэтому чипы добавляются
    отдельным блоком рядом с редактором;
  - клик по чипу эмитит `tag-click` с `code`; родитель (`NpcsTab`) вешает его
    на `toggleTag`. Редактор цвета в карточке **не добавляется**;
  - `v-combobox` остаётся редактором **меток**: локальный `tags: string[]` и
    `NpcCardData.tags` не меняют тип. При получении `props.npc.tags` берём
    `.map(t => t.label)`, при сохранении отдаём метки как раньше.
- Адаптация к `{code, label, color}` (везде, где нужен текст, берём `label`) —
  только там, где объекты попадают во входные DTO со строками-метками:
  `NpcEditPage.vue:201`, `NpcMigrationDialog.vue:99`,
  `NpcsTab.vue::saveVisibility():298` (`tags: target.tags.map(t => t.label)`),
  парсеры `GameApi`, `GameNpcTagFilterService`,
  `__tests__/Service/gameApiNpcDescription.test.ts`. `ChronicleTab.vue:132`,
  `GameChatTab.vue:595` и `LootTab.vue:176` в `toLegacyNpc()` копируют
  `GameNpcListItem.tags` прямо в `GameNpc.tags` — после смены типа обе стороны
  становятся `GameNpcTag[]`, правки не требуют; пустые литералы `tags: []`
  в тестах и `GameChatTab.vue:1624` остаются совместимыми.
  Входные DTO `CreateNpcData` / `UpdateNpcData` и `NpcCardData` остаются на
  строках-метках — формат `game.createNpc` / `game.updateNpc` не меняется.

### 6.3. Диалог «Цвета тегов» (только для уже созданных тегов)

- Новый `Component/Detail/NpcTagColorsDialog.vue`: открывается кнопкой ведущего
  в `v-card-title` списка НПС в `NpcsTab.vue` (рядом с «Добавить НПС»), а не в
  шапке `NpcCard.vue` — диалог цветов относится к игре и должен быть доступен,
  даже когда карточка NPC не открыта; источник данных — `facets.tags` уже
  загруженного `game.getNpcList` (отдельный read-экшн не нужен).
- Список тегов игры из `facets.tags` (до 500 кодов — ограничение `tagsOfGame()`):
  цветной чип + `label` + кнопка цвета. По кнопке — `v-menu` с
  `v-color-picker` **`mode="hex"`** (в Vuetify 3 режим по умолчанию — `rgba`,
  который бэкенд отвергнет), текстовым полем `#RRGGBB` и кнопкой «Случайный».
  Значение пикера нормализуется к upper case `#RRGGBB` перед отправкой; сервер
  дополнительно валидирует формат.
- Локальная генерация свободного оттенка для кнопки «Случайный» — по
  `frontend-rules.md`: набор оттенков лежит в `Constant/`, логика — класс-сервис
  в `Service/` (не inline в компоненте); генератор исключает оттенки, уже
  присутствующие в `facets.tags`, сервер всё равно валидирует итог.
- Локальный draft цветов; кнопка «Сохранить» вызывает новый
  `GameApi.setNpcTagColors({ gameId, colors })` — один запрос на все изменения;
  после успеха `NpcsTab` обновляет `facets`, список и уже открытый
  `selectedNpc` (открытую карточку): смена цвета «Тест» сразу видна у всех NPC
  игры. `NpcDetailSlider` теги не отображает и обновления не требует.
- Тег можно только перекрасить: добавление/удаление тегов и правка `label`
  остаются в карточке NPC (`v-combobox` через `game.updateNpc`).

### 6.4. DTO и мок

- Новый `Dto/GameNpcTag.ts`: `{ code: string; label: string; color: string }`.
- `GameNpc.tags`, `GameNpcListItem.tags`, `GameNpcListResult.facets.tags` →
  `GameNpcTag[]`.
- `GameApi`: парсеры тегов в `npcOfPhp()` / `npcListItemOf()`, разбор
  `facets.tags`, метод `setNpcTagColors()`, запись в `IGameApi`.
- `GameNpcTagFilterService`: работать с объектами тегов (code/label/color),
  подсказки для options диалога и фильтра.
- `Mock/mockGameNpcs.ts`, `Mock/mockGameApi.ts`: цвета в seed-данных, новый
  контракт ответа, filter по code, `setNpcTagColors`; обновить
  `__tests__/Mock/mockGameNpcs.test.ts`.

## 7. Канон и совместимость

- Спека правил не затрагивается; цвет — атрибут тега NPC, не правило и не метка
  каталога `keyword`.
- Один `code` = один цвет на игру. Разные игры могут дать одному и тому же
  коду разные цвета.
- При удалении всех NPC с тегом запись словаря остаётся: если тег появится
  снова, цвет сохранится. Поэтому `getColorsOfGame()` считает занятыми цвета
  **всех** записей словаря игры, включая коды без текущих тегов.
- Цвет кода без записи в словаре — вычисляемый fallback, а не сохранённый:
  если другой тег игры вручную перекрасить в тот же оттенок, при следующем
  чтении этот код получит следующий свободный оттенок. Это допустимое следствие
  отказа от data-миграции; после первого изменения тега (создания NPC с ним)
  цвет фиксируется записью словаря через `ensureForCodes()`.
- Смена цвета не меняет `npc.version`, `npc.actual_version` и не пишет SSE-кадр
  `npc.changed`; UI обновляет цвет локально после успешного ответа.
- Старый формат `tags: string[]` в ответах клиенту больше не поддерживается —
  все потребители обновляются в одном заходе.

## 8. Тесты

PHP:

- `GameNpcTagNormalizerTest` — `normalizeColor()` (валидный/невалидный HEX,
  lowercase → uppercase).
- Новый `GameNpcTagColorMysqlTest`: автогенерация для существующих тегов;
  «свободный» цвет при занятой палитре; пакетная смена; отказ для чужого кода
  и не-HEX; изоляция игр; color в `game.getNpc` / `game.getNpcList` / `facets`.
- `GameNpcTagMysqlTest`: `forNpcIds()` / `tagsOfGame()` остаются на
  `{code, label}` (цвет не хранится в строке тега); ожидания с объектами
  `{code, label, color}` меняются только там, где тест читает
  `game.getNpc` / `game.getNpcList` / facets.

Фронт:

- vitest: `NpcTagsFieldTypeInterpreter`, мапинг FilterBar → `GameNpcListQuery`,
  `GameApi` (парсеры тегов и `setNpcTagColors`), обновлённый мок.
- Точные проверки: `npx vitest run <затронутые файлы>`; `npm run format`, `npm run lint`.

Гейты: `composer stan`, `composer test:unit`, suite `game`,
`composer maps` / `maps-check` / `docs-check`. Полный `bash tools/test-full.sh`
— только после ручной проверки и подтверждения пользователя.

## 9. Todo

- [ ] **table** — `game_npc_tag_color`, схема, регистрация в setup и фикстурах.
- [ ] **color** — нормализация HEX, палитра, репозиторий, автозаполнение в транзакции.
- [ ] **http** — `game.setNpcTagColors`, цвет в `getNpcList`/`getNpc`/facets.
- [ ] **front-filter** — `FilterBar` + кастомный тип `npc-tags` в `NpcsTab`.
- [ ] **front-color** — кликабельные теги и диалог смены цветов существующих тегов.
- [ ] **tests/docs** — PHP unit/mysql, vitest, обновление планов/карт; ручная проверка и полный гейт по подтверждению.

## 10. Acceptance

1. На вкладке НПС вместо строки поиска и полосы чипов — один `FilterBar`;
   ввод текста ищет по имени и тегам, попен позволяет выбрать несколько тегов
   сразу (AND), выбранное видно в полосе чипов и убирается кликом.
2. Тег в строке списка и в карточке кликабелен: клик включает/выключает его
   в фильтре; цвет чипа виден и в списке, и в карточке.
3. Кнопка «Цвета тегов» доступна только ведущему и показывает **только уже
   существующие** теги игры; смена цвета — HEX или «Случайный», сохраняется
   одним запросом и сразу видна списке/карточке.
4. При создании NPC тег не требует цвета: цвет подставляется автоматически.
   В карточке NPC нет редактора цвета.
5. Старые действия `game.getRoster`, `game.findNpc`, `game.createNpc`,
   `game.updateNpc`, пагинация и видимость работают как в плане 47.

## 11. Документы захода

- [`game-plan-47-npc-tags.md`](game-plan-47-npc-tags.md) — базовый контракт тегов;
  текущий план меняет только форму `tags` и UI.
- [`game-roadmap.md`](game-roadmap.md) G6 — после реализации отметить смену
  цветов и Filtering в заметке плана 47.
- [`doc-index.md`](doc-index.md) / [`module-map/index.md`](module-map/index.md)
  — перегенерировать `composer maps`.

## 12. Журнал

| Дата | Запись |
| --- | --- |
| 2026-11-19 | План записан. Уточнение пользователя: нужна только смена цветов уже созданных тегов, редактор цвета в карточке NPC не нужен — цвет меняется в отдельном диалоге. \| Согласовано: словарь на игру, HEX + автогенерация свободного цвета, мультивыбор AND через кастомный тип поля FilterBar. |
| 2026-11-19 | Вычитка плана по коду. Исправлено: хеш палитры (`hexdec(hash(...))`, иначе PHP Warning и неверный индекс); DDL-методы принадлежат `IOpenedSchema`, у схемы есть только `install()`; в `forNpcIds()` нужно выбирать ещё `code`; fallback-цвета нельзя считать без учёта уже сгенерированных; type-only правки в Core/UI — две (`FilterValue`, `FilterField.options.color`), интерпретатор реализует 4 метода включая `compare`; уточнены формат ответа action'а и список потребителей; новый метод
`colorsOfGame` переименован в `getColorsOfGame` — имена функций начинаются
с глагола. |
| 2026-11-19 | Вычитка перед билдом. Зафиксирована центральная концепция: цвет — свойство `(game_id, code)` в словаре, при создании тега берётся свободный оттенок палитры автоматически, смена цвета меняет тег у всех NPC игры. Устранено противоречие §4.3: `forNpcIds()` / `tagsOfGame()` остаются на `{code, label}`, объекты `{code, label, color}` собираются сервисами одним вызовом `getColorsOfGame()`; `ensureForCodes()` берёт цвет из той же карты и коды в `ORDER BY code`; добавлены проводка репозитория в `GameNpcHttp` / `GameNpcTagWriter` / `GameNpcList` / `GameNpcView`, `csrf` у роута, недостающие точки адаптации фронта (`saveVisibility`, комбобокс `NpcCard`, удаление watcher'ов), `@click.stop` на чипе и обновление открытой карточки после смены цвета. |
| 2026-11-19 | Повторная вычитка по коду. Уточнено: нативного upsert в `IOpenedRecords` нет — `replace()` делает чтение + `add`/`update` в одной транзакции; `v-color-picker` в Vuetify 3 по умолчанию работает в режиме `rgba` — в диалоге задан `mode="hex"` и нормализация к `#RRGGBB`; `usedColors` учитывает все записи словаря игры, включая коды без текущих тегов, и явно зафиксирована допустимая нестабильность fallback-цвета кода без записи; кнопка диалога перенесена в шапку списка `NpcsTab` (не в `NpcCard`); `NpcTagsFilter.vue` переехал в `Component/Filter/`; клиентская палитра описана как `Constant/` + класс-сервис в `Service/`; убрано обновление `NpcDetailSlider` (теги не отображает); добавлены импорт `debounce` и тип конструктора `GameNpcListItem` в список адаптации; указан лимит 500 у `tagsOfGame()` для диалога. |
| 2026-11-19 | Финальная вычитка. Уточнено: `getColorsOfGame()` и валидация кодов в `replace()` / `setNpcTagColors()` идут отдельными запросами по `(game_id, code)` без лимита, а не через `tagsOfGame()` (500 строк); fallback HSL «золотого угла» тоже проверяется на `$usedColors` (хеши разных кодов могут совпасть); список адаптации фронта сужен до точек со входными DTO — `ChronicleTab` / `GameChatTab` / `LootTab` копируют массив тегов напрямую и правки не требуют; уточнено поле поиска `v-card-title` (`NpcsTab.vue:359-366`); color-таблицу сносить до `GameTable` в `GameMysqlTables.php`; генератор «Случайный» исключает цвета из `facets.tags`. |
| 2026-11-19 | Реализация. Отклонения от черновика, вызванные гейтами: `string[]` в `FilterValue` ломает сужение `typeof value === 'object'`, поэтому добавлены минимальные `Array.isArray`-guard'ы в `BaseFieldTypeInterpreter` и трёх `FilterBar/handlers/*.vue` (запрещённые `FilterBar.vue`, `FilterPopup.vue`, `useFilterBuffer.ts`, `FilterChipService.ts` не тронуты); нормализация payload цветов перенесена в `GameNpcTagColorRepository::replaceFromPayload()`, а нормализация видимости — в `GameNpcs::add()/change()`, чтобы `GameNpcHttp` остался в лимите 6 конструкторных зависимостей и не превышал когнитивную сложность; мапинг модели FilterBar в `GameNpcListQuery` лежит в `GameNpcTagFilterService::toListQuery()`. В остальном контракт плана соблюдён. |
| 2026-11-19 | Самопроверка: `composer stan` чисто; `composer test:unit` 1239 тестов; suite `game` 776 тестов, включая `GameNpcTagColorMysqlTest` (4 теста); `npx vue-tsc --noEmit`, `npm run format:check`, `npm run lint:check` чисто; vitest 390 файлов / 2988 тестов зелёные. `composer quality` падает только по унаследованным долгам (дубли, `NoteRepository` и др.), файлы плана в PHPCS чистые. Полный прогон и ручная проверка — после подтверждения пользователя. |
| 2026-11-19 | Follow-up по просьбе пользователя: строка `v-card-title` с текстом «НПС» удалена полностью, все три кнопки («Цвета тегов», «Добавить НПС», «Предложить НПС») перенесены в глобальный топбар через `<Teleport to="#editor-actions" defer>` с `<template v-if="active">` (вкладка не размонтируется `v-window`-ом); ранее зафиксированное решение о кнопке в шапке списка утратило силу. Выбор тегов в FilterBar переведён с `v-select` на `v-autocomplete` (поиск по подписи, `hide-selected`, `hide-no-data`), контракт `update:modelValue` → `string[]` и интерпретатор `npc-tags` не менялись. Проверено: `vue-tsc`, `format:check`, `lint:check` чисто, vitest по фильтру и API-парсерам 7 тестов зелёные. |
