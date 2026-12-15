# План шага 0 — секция меню «Ролевые игры»

**Статус:** ~ПЛАН~ — план, 2026-12-15.

**Реализация:** ~VUE~.

**Опираться на:** ~НЕ ОСНОВА~ — `~PHP~` и `~МОК~` в шаге не участвуют: доменные модели, моки, экраны и бэкенд не затрагиваются; опора — контракт реестра меню Core/UI и текущие Vue-модули Roleplay. Канон нарезки — [`cards-roadmap.md`](cards-roadmap.md), контракт реестра — [`core-ui-navigation-plan-01.md`](core-ui-navigation-plan-01.md), текущая IA — [`ui-system.md`](ui-system.md).

Цель: собрать корневые пункты группы Roleplay в раскрываемую секцию «Ролевые игры» без изменения маршрутов, прав и логики экранов. «Главная» (`Roleplay/Home`) и остальные корневые разделы остаются на месте.

## 1. Текущее состояние

Сейчас все пункты регистрируются плоским списком в корне дерева:

| Пункт | Модуль | id | Маршрут | order |
|---|---|---|---|---|
| Главная | `Roleplay/Home` | `home` | `/` | 10 |
| Мессенджер | `Messages/Chat` | `messenger` | `/messenger` | 20 |
| Заметки | `Messages/Notes` | `notes` | `/notes` | 25 |
| Уведомления | `Messages/Notifications` | `notifications` | `/notifications` | 30 |
| Пространства | `Roleplay/RuleSpace` | `spaces` | `/spaces` | 40 |
| Кодекс | `Roleplay/Lore` | `lore` | `/lore` | 45 |
| Бестиарий | `Roleplay/Bestiary` | `bestiary` | `/bestiary` | 46 |
| Персонажи | `Roleplay/Character` | `characters` | `/characters` | 50 |
| Карты | `Roleplay/Map` | `maps` | `/maps` | 55 |
| Локации | `Roleplay/Scene` | `scenes` | `/scenes` | 56 |
| Игры | `Roleplay/Game` | `games` | `/games` | 60 |
| Пользователи | `Core/User` | `users` | `/users` | 70 |
| Секция «Администрирование» | `Core/User` | `administration` | — | 100 |

Каждый пункт уже лежит в отдельном файле `Constant/Navigation/*_MENU_ITEM.ts` и регистрируется из `init.ts` своего модуля. Секции регистрируются через `registerMenuSection`, пустые секции отсекаются `pruneEmptySections` в `getMenuTree()`.

## 2. Секция `roleplay`

- **Владелец константы id и самой секции** — модуль `Roleplay/Home` (группа Roleplay, модуль уже существует).
- **id секции:** `roleplay`. Константа `ROLEPLAY_MENU_SECTION_ID` живёт в `Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION_ID.ts` и экспортирует строку `'roleplay'`.
- **Объект секции:** `ROLEPLAY_MENU_SECTION` в `Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION.ts` (тип `MenuSection`) собирается из `ROLEPLAY_MENU_SECTION_ID`.
- **Заголовок:** «Ролевые игры».
- **Иконка:** `mdi-dice-multiple`.
- **order:** `40` — секция встаёт на место бывшего первого пункта Roleplay, после «Уведомлений» (`30`) и «Заметок» (`25`), перед «Пользователями» (`70`) и «Администрированием» (`100`).
- **Регистрация:** `registerMenuSection(ROLEPLAY_MENU_SECTION)` в `Roleplay/Home/init.ts` (`registerHomeModule()`), рядом с уже существующим `registerMenuItem(HOME_MENU_ITEM)`. Секцию не регистрирует больше ни один модуль.
- **Кто импортирует константу:** только семь модулей-владельцев переносимых пунктов — `RuleSpace`, `Character`, `Game`, `Lore`, `Bestiary`, `Map`, `Scene`. Они импортируют `ROLEPLAY_MENU_SECTION_ID` из `@/modules/Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION_ID` и проставляют его в `sectionId` своего `*_MENU_ITEM`. Строку `'roleplay'` в пунктах не дублируют.
- Импорт идёт из публичной папки `Constant/Navigation` (поверхность `Constant` разрешена по `DEC-082` и правилом `powerscale/no-foreign-module-internals`); `Home` не импортирует другие модули Roleplay, цикла нет. Это новое ребро `RuleSpace, Lore, Character, Game, Bestiary, Map, Scene → Roleplay/Home`, поэтому оно явно фиксируется в `architecture.md` (см. раздел 4 и раздел 6).

## 3. Переносимые и остающиеся пункты

### В секцию `roleplay`

Порядок внутри секции сохраняется текущими значениями `order` (пересортировка не нужна: `sortNodes` сортирует соседей по `order`, затем `id`). Поля `id`, `to`, `icon`, `title`, `order` не меняются; добавляется только `sectionId: ROLEPLAY_MENU_SECTION_ID`.

| Модуль | Файл константы | id | Название | Маршрут | order |
|---|---|---|---|---|---|
| `Roleplay/RuleSpace` | `Constant/Navigation/SPACES_MENU_ITEM.ts` | `spaces` | Пространства | `/spaces` | 40 |
| `Roleplay/Lore` | `Constant/Navigation/LORE_MENU_ITEM.ts` | `lore` | Кодекс | `/lore` | 45 |
| `Roleplay/Bestiary` | `Constant/Navigation/BESTIARY_MENU_ITEM.ts` | `bestiary` | Бестиарий | `/bestiary` | 46 |
| `Roleplay/Character` | `Constant/Navigation/CHARACTERS_MENU_ITEM.ts` | `characters` | Персонажи | `/characters` | 50 |
| `Roleplay/Map` | `Constant/Navigation/MAPS_MENU_ITEM.ts` | `maps` | Карты | `/maps` | 55 |
| `Roleplay/Scene` | `Constant/Navigation/SCENES_MENU_ITEM.ts` | `scenes` | Локации | `/scenes` | 56 |
| `Roleplay/Game` | `Constant/Navigation/GAMES_MENU_ITEM.ts` | `games` | Игры | `/games` | 60 |

Итоговый порядок детей секции: `spaces`, `lore`, `bestiary`, `characters`, `maps`, `scenes`, `games`.

### Остаётся в корне

| Пункт / секция | Модуль | id | Примечание |
|---|---|---|---|
| Главная | `Roleplay/Home` | `home` | корневой пункт, не переносится; регистрируется в `registerHomeModule()` вместе с секцией |
| Мессенджер | `Messages/Chat` | `messenger` | корень, order 20 |
| Заметки | `Messages/Notes` | `notes` | корень, order 25; модуль Messages/Notes, не Roleplay |
| Уведомления | `Messages/Notifications` | `notifications` | корень, order 30 |
| Пользователи | `Core/User` | `users` | корень, order 70 |
| «Администрирование» | `Core/User` | `administration` | корневая секция, order 100 |

Корневой порядок после изменения: `home` (10), `messenger` (20), `notes` (25), `notifications` (30), `roleplay` (40), `users` (70), `administration` (100).

### Админ-пункты Roleplay не трогаются

`keywords` (`Roleplay/Keyword`, `/admin/keywords`), `mechanics` (`Roleplay/Mechanic`, `/admin/mechanics`), `standees` (`Roleplay/Standee`, `/admin/standees`) уже лежат в секции `administration` (`ADMINISTRATION_MENU_SECTION_ID`) и регистрируются вкладами актора через `registerMenuContribution`. Их константы, `sectionId`, порядок и условия показа не меняются. Остальные админ-пункты (`groups`, `logs`, `files`, `notification-templates`) и секция `administration` также не меняются.

## 4. Точные правки по файлам

Все пути — от `draft-front_1.2ds/src/modules/` и `draft-front_1.2ds/src/`.

1. **Создать** `Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION_ID.ts` — одна экспортируемая константа `ROLEPLAY_MENU_SECTION_ID` со значением `'roleplay'` (один экспорт на файл, как у `ADMINISTRATION_MENU_SECTION_ID`).
2. **Создать** `Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION.ts` — одна экспортируемая константа `ROLEPLAY_MENU_SECTION: MenuSection` с полями `kind: 'menuSection'`, `id: ROLEPLAY_MENU_SECTION_ID`, `title: 'Ролевые игры'`, `icon: 'mdi-dice-multiple'`, `order: 40`.
3. **Изменить** `Roleplay/Home/init.ts` — импортировать `registerMenuSection` из `@/modules/Core/UI/init` и `ROLEPLAY_MENU_SECTION`; в `registerHomeModule()` до или после `registerMenuItem(HOME_MENU_ITEM)` вызвать `registerMenuSection(ROLEPLAY_MENU_SECTION)`. Пункт «Главная» остаётся корневым (`HOME_MENU_ITEM` без `sectionId`).
4. **Изменить семь файлов `*_MENU_ITEM.ts`** из таблицы раздела 3 — в каждом добавить импорт `ROLEPLAY_MENU_SECTION_ID` из `@/modules/Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION_ID` и поле `sectionId: ROLEPLAY_MENU_SECTION_ID` в объект пункта. Остальные поля и экспорт не трогать.
5. **Изменить `docs/tr/architecture.md`** — в разделе «Разрешённые рёбра» зафиксировать правило общего id секции и новое ребро: `Roleplay/Home` — владелец id и объекта секции меню `roleplay` в `Constant/Navigation`; модули `RuleSpace`, `Lore`, `Character`, `Game`, `Bestiary`, `Map`, `Scene` могут импортировать `Constant/Navigation/ROLEPLAY_MENU_SECTION_ID` из `Roleplay/Home` (только `Constant`, не `init`/`Service`/`Component`), а `Home` эти модули не импортирует. Остальные рёбра и `Поверхность` не меняются.
6. **Не менять:**
   - `init.ts` семи модулей (`registerRuleSpaceModule`, `registerCharacterModule`, `registerGameModule`, `registerLoreModule`, `registerBestiaryModule`, `registerMapModule`, `registerSceneModule`): они уже вызывают `registerMenuItem(...)` со своими константами;
   - `main.ts`: `registerHomeModule()` уже вызывается до регистрации семи модулей, порядок вызовов и состав `register*Module` не меняется;
   - `routes.ts` модулей, `Roleplay/routes.ts`, `router/moduleRoutes.ts`, `router/access.ts`, `meta`/guard'ы — маршруты и права не меняются;
   - `src/shell/`, `Core/UI/Service/MenuRegistry.ts`, `Core/UI/Component/Navigation/*`, `Core/UI/init.ts` — реестр и отрисовка дерева уже поддерживают секции и prune пустых;
   - константы и `init.ts` административных пунктов (`Keyword`, `Mechanic`, `Standee`, `User`, `Logger`, `File`, `Notifications`), а также корневые пункты `home`, `messenger`, `notes`, `notifications`, `users`.

Итого код: 2 новых файла констант, 1 изменённый `init.ts`, 7 изменённых констант пунктов; документация: `architecture.md` (правило ребра/общего id), `ui-system.md` (IA).

## 5. Тесты

### Затрагиваемые существующие тесты

- `src/modules/Core/UI/__tests__/Service/menuRegistry.test.ts` — менять не требуется: уже проверяет вложение пункта в секцию и сортировку, prune пустой секции, вложенные секции, дубль id, отсутствие родителя, цикл секций, снятие узлов вклада и несохранение стартовых, `revision`/подписчик. Прогон обязателен, чтобы подтвердить, что поведение реестра не сломано.
- `src/modules/Core/Logger/__tests__/Service/logsAdminSection.test.ts` — не затрагивается по коду (журнал и `administration` не меняются), но прогон нужен как проверка вкладов админов.
- `src/router/__tests__/moduleRoutes.test.ts` — не затрагивается (маршруты не меняются); прогон для контроля.

### Новый тест

Создать `src/modules/Roleplay/Home/__tests__/Service/roleplayMenuSection.test.ts` (unit-тест без монтирования Vue, по стратегии F8). В `beforeEach` вызывать `resetMenuRegistry()` и `resetPermissionRegistries()`. В тесте не вызывать тяжёлые `registerCharacterModule`/`registerGameModule` и т. п., чтобы не трогать посторонние реестры (Chat, Notes, права); использовать реальные константы пунктов и секций: `registerHomeModule()` и `registerMenuItem`/`registerMenuSection` из `Core/UI/init` с реальными `*_MENU_ITEM`/`*_MENU_SECTION`:
- корневые: `MESSENGER_MENU_ITEM` (`Messages/Chat/Constant/Navigation`), `NOTES_MENU_ITEM` (`Messages/Notes/Constant/Navigation`), `NOTIFICATIONS_MENU_ITEM` (`Messages/Notifications/Constant/Navigation`), `USERS_MENU_ITEM` (`Core/User/Constant/Navigation`), `ADMINISTRATION_MENU_SECTION` (`Core/User/Constant/Navigation`);
- Roleplay: семь `*_MENU_ITEM` из таблицы раздела 3;
- админ-пункты Roleplay: `KEYWORDS_MENU_ITEM` (`Roleplay/Keyword/Constant/Navigation`), `MECHANICS_MENU_ITEM` (`Roleplay/Mechanic/Constant/Navigation`), `STANDEES_MENU_ITEM` (`Roleplay/Standee/Constant/Navigation`).

Проверки:

1. **Пустая секция не попадает в дерево:** после одного `registerHomeModule()` `getMenuTree()` содержит корневой пункт `home` и не содержит секцию `roleplay`.
2. **Секция и состав:** после регистрации `registerHomeModule()` и семи Roleplay-пунктов дерево содержит корневую секцию `roleplay` с заголовком «Ролевые игры», иконкой `mdi-dice-multiple` и `order` 40; её дети в порядке `['spaces', 'lore', 'bestiary', 'characters', 'maps', 'scenes', 'games']`; у каждого пункта правильный `to` (`/spaces`, `/lore`, `/bestiary`, `/characters`, `/maps`, `/scenes`, `/games`). «Главная» остаётся в корне и не попадает в секцию.
3. **Полный корневой состав и порядок:** зарегистрировать все реальные корневые константы из списка выше, `registerHomeModule()` и все Roleplay/админ-пункты; `getMenuTree()` в корне даёт ровно `['home', 'messenger', 'notes', 'notifications', 'roleplay', 'users', 'administration']` в этом порядке. Секция `roleplay` не содержит `home`, `messenger`, `notes`, `notifications`, `users`, `administration`; секция `administration` содержит ровно `['keywords', 'mechanics', 'standees']` в этом порядке (orders 20/30/30, затем id). Проверять отсутствие этих пунктов в `roleplay` и их наличие в своих местах напрямую по `getMenuTree()`, а не через «достаточно»-проверки.
4. **Админ-пункты Roleplay не перенесены:** после регистрации реальных `KEYWORDS_MENU_ITEM`, `MECHANICS_MENU_ITEM`, `STANDEES_MENU_ITEM` их `sectionId` равен `ADMINISTRATION_MENU_SECTION_ID` и не равен `ROLEPLAY_MENU_SECTION_ID`; они присутствуют в детях `administration` и отсутствуют в детях `roleplay`.
5. **Уникальность id:** отдельный новый тест не нужен — существующий тест `menuRegistry.test.ts` уже проверяет дубль id; регистрация всех перечисленных реальных констант в новом тесте подтверждает отсутствие коллизий их id между собой.

Существующие проверки prune пустых секций и дубля id в `menuRegistry.test.ts` не ослаблять и не дублировать.

### Команды запуска

Из `draft-front_1.2ds`:

```text
npx vitest run src/modules/Roleplay/Home/__tests__/Service/roleplayMenuSection.test.ts
npx vitest run src/modules/Core/UI/__tests__/Service/menuRegistry.test.ts
npx vitest run src/modules/Core/Logger/__tests__/Service/logsAdminSection.test.ts
npx vitest run src/router/__tests__/moduleRoutes.test.ts
```

## 6. Документация

- **`docs/tr/ui-system.md`** — конкретная правка: в разделе `## Current visual contracts` в пункте `Shell` дополнить формулировку о sidebar: после «sidebar — user block и дерево из реестра Core/UI (`menuSection` / `menuItem`)» добавить, что корневые пункты — «Главная», мессенджер, заметки, уведомления, пользователи и «Администрирование», а секция «Ролевые игры» (`roleplay`, `mdi-dice-multiple`) объединяет пространства, кодекс, бестиарий, персонажей, карты, локации и игры; в пункте `## Интерфейсные разделы` в перечне групп экранов добавить строку, что эти семь сущностей Roleplay сгруппированы в секции «Ролевые игры», админ-пункты Roleplay (признаки, механики, модельки) остаются в «Администрировании». `core-ui-navigation-plan-01.md` — исторический план, его не менять.
- **`docs/tr/architecture.md`** — правка из раздела 4: в «Разрешённых рёбрах» явно добавить новое ребро `RuleSpace, Lore, Character, Game, Bestiary, Map, Scene → Roleplay/Home` (публично только `Constant/Navigation` — общий id секции меню `roleplay`; `Home` их не импортирует) и правило, что id секции меню принадлежит модулю-владельцу секции и импортируется из его `Constant/Navigation`. Противоречия с «рёбра прежние» нет: ребро добавляется именно этим шагом.
- **`docs/tr/doc-index.md` / `doc-index.json`** — пересобрать из `www/mifrial` командой `composer docs-map`, затем проверить `composer docs-check`. Новый план должен попасть в индекс без новых битых ссылок; существующие предупреждения `docs-check` не являются падением гейта.
- **Статус шага и worklog** — строку шага 0 в `docs/tr/cards-roadmap.md` и записи `docs/tr/cards-worklog.md` обновлять только после реализации и прохождения всех гейтов (format/lint, точечные vitest, docs-check, ручная проверка пользователя и подтверждённый полный гейт); в рамках этого плана они не меняются.

## 7. Гейты итерации

Из `draft-front_1.2ds`:

1. `npm run format`
2. `npm run lint`
3. Точечные прогоны `npx vitest run ...` из раздела 5.

Из `www/mifrial`: `composer docs-map`, `composer docs-check`.

Dev-сервер фронтенда агент не запускает и не перенастраивает. Полный `bash tools/test-full.sh` и полный фронтовый `npm run test` самостоятельно не запускать: после точечных тестов передать пользователю ручную проверку (вход в приложение, sidebar: «Ролевые игры» раскрывается, семь подпунктов ведут на прежние страницы, «Главная» и остальные корневые пункты на месте, админка не изменилась) и предложить полный прогон после подтверждения.

## 8. Критерии готовности

- Секция `roleplay` («Ролевые игры», `mdi-dice-multiple`, order 40) зарегистрирована один раз из `Roleplay/Home/init.ts`; константа id принадлежит `Roleplay/Home` и импортируется семью модулями; правило и новое ребро зафиксированы в `architecture.md`.
- Семь пунктов Roleplay лежат в секции в порядке `spaces`, `lore`, `bestiary`, `characters`, `maps`, `scenes`, `games`, их `id`, маршруты, иконки, подписи и `order` не изменились.
- «Главная», мессенджер, уведомления, заметки, пользователи и «Администрирование» остаются в корне; админ-пункты Roleplay (признаки, механики, модельки) не перенесены.
- Маршруты, права, shell, реестр Core/UI, логика экранов и бэкенд не изменены.
- Новый тест меню (полный корневой состав и порядок, состав секции, админ-пункты) и существующие тесты меню/роутера зелёные; `format`/`lint` без замечаний; `ui-system.md` и `architecture.md` актуализированы; `composer docs-check` не добавляет новых ошибок.
- Статус шага в `cards-roadmap.md` и `cards-worklog.md` обновлены только после прохождения гейтов.
- Ручная проверка пользователем пройдена; полный гейт запускается только по его подтверждению.

## 9. Не входит

- Секция `cards`, её константа и пункты «Столы», «Колоды», «Наборы карт», «Правила игр» — это шаг 1 и последующие планы.
- Изменение маршрутов, `meta`, guard'ов, прав, `AdminSection`, ролей и видимости меню.
- Перенос корневых пунктов, не относящихся к Roleplay (заметки — `Messages/Notes`), и любых админ-пунктов.
- Изменение реестра меню, компонентов `MenuTree`/`SideBar`, порядка регистрации в `main.ts`.
- Отдельный механизм идемпотентной регистрации для HMR-дубля (известное ограничение контракта реестра, чинить отдельным заходом).
- Редизайн sidebar, новые иконки экранов, сквозные/UI-mount-тесты с Vuetify.

## 10. Оценка, риски и открытые вопросы

- **Оценка:** полдня (по роудмапу): 2 новые константы, правка `Home/init.ts` и 7 констант пунктов, один unit-тест, правка `ui-system.md`, прогон format/lint/точечных тестов и docs-гейта.
- **Риски:**
  - Порядок пунктов внутри секции зависит от существующих глобальных `order` (40…60); сохранение значений — минимальный diff, но новые пункты Roleplay в будущем должны получать order в этом же диапазоне либо будет принят новый порядок. Это осознанно фиксируется планом.
  - Импорт константы из `Roleplay/Home` создаёт новое ребро модулей Roleplay на публичный `Constant/Navigation` Home; это не циклическая и не внутренняя зависимость (Home никого из Roleplay не импортирует), линтер пропускает публичный `Constant`. Ребро и правило общего id явно фиксируются в `architecture.md` этим шагом; если позже Home обрастёт доменными импортами, константу можно вынести в нейтральное место отдельным решением, сейчас не делать.
  - HMR-повтор `register*Module` может дать дубль id — известное ограничение, отдельным механизмом не чиним.
- **Открытые вопросы:** нет; решения по владельцу, id, заголовку, иконке, order секции и составу пунктов приняты в разделах 2–3.
