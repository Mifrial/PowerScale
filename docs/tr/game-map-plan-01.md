# План: набор карт игры в play-режиме

**Статус:** ~В РАБОТЕ~, 2026-12-07 — реализовано, ждёт ручной проверки и полного гейта.
**Реализация:** ~PHP~ — сделано, ~VUE~ — сделано, ~МОК~ — сделано.
**Опираться на:** ~PHP~ (`Roleplay/Map`, `Roleplay/Game`), ~VUE~ (`Roleplay/Map`, `Roleplay/Game`), ~МОК~.

## Цель

Подключить авторские карты `Roleplay/Map` к игровой сессии `/games/:id/play`.

У игры есть **набор карт**: каждая карта набора либо открыта игрокам, либо
видна только ведущему. Одна карта набора — **текущая**: она загружается при
входе в play. Игрок может ходить по открытым картам набора через список и по
ссылкам `linkedMapId`. Карта не копируется в игру: игра ссылается на авторский
оригинал, изменения карты видны игре.

Управление набором — вкладка «Карты» в карточке игры и окно «Управление
картами» в рейле play. Панель «Карта» в play — только просмотр и навигация.

## Решения

- **Набор, а не одна карта.** `game_map` — строки набора игры, как `game_scene`,
  но со ссылкой на авторскую карту, а не с копией.
- **Видимость на строке набора.** `visibility` = `all` | `gm`. `all` — карта
  открыта игрокам, `gm` — только ведущему. Это не видимость самой карты в
  библиотеке: глобальные правила `map.get` не меняются.
- **Текущая карта — одна.** `is_current` хранится на `game_map`. Текущей может
  быть только карта `visibility = all`. Текущая переживает остановку сессии.
- **Карта принадлежит владельцу игры.** В набор можно добавить только карту,
  у которой `ownerId` совпадает с `game.ownerId`, и только если актор её видит.
  Так приватная библиотека ведущего не раскрывается через игру, а игроки
  получают ровно те карты, которые ведущий положил в набор.
- **Чтение — через порт.** `Game` не читает внутренности карты. Порт
  `IMapSharedViews` отдаёт краткие карты и полный снимок; доступ уже проверил
  `Game`.
- **В снимке для игры** `canEdit = false`; `publicInfo` отдаётся, `gmInfo` —
  нет. Ведущий в play видит то же, что игроки. Секреты ведущего остаются в
  редакторе карты.
- **Ссылки — только внутри разрешённого набора.** `linkedMap` показывается,
  если целевая карта входит в набор, доступный этому актору. Для игрока это
  карты `all`, для ведущего — весь набор. Ссылка на карту вне набора не
  раскрывается.
- **Вариант-эпоха — локальный.** На первом срезе панель выбирает вариант
  карты локально, по умолчанию — `isDefault`. Хранение эпохи в игре и
  `GameWorld.worldTimeMinutes` — следующий срез.
- **Удалённая карта не ломает набор.** Ведущий видит строку как битую и может
  убрать; игрок такую строку не видит.

## Модель

### Таблица `game_map`

| Поле | Тип | Смысл |
| --- | --- | --- |
| `id` | `IdField` | Строка набора. |
| `game_id` | `ReferenceField` → `GameTable`, `cascade` | Игра. |
| `map_id` | `IntField`, required, indexed | Авторская карта; FK нет. |
| `visibility` | `StringField(16)`, default `all` | `all` / `gm`. |
| `is_current` | `BoolField`, default `false`, indexed | Текущая карта игры. |
| `sort_order` | `IntField`, default `0` | Порядок в наборе. |
| `created_at` | `DateTimeField` | Создание. |
| `updated_at` | `DateTimeField` | Обновление. |

Unique `(game_id, map_id)` — одна и та же карта не добавляется дважды.

### Инварианты

- Не более одной `is_current = true` на игру; держит сервис, не БД.
- `is_current = true` допустим только при `visibility = all`.
- Если у игры есть хотя бы одна карта `all`, при добавлении первой карты она
  становится текущей.
- При удалении текущей выбирается следующая `all` по `sort_order`, `id`; если
  таких нет — текущей нет.
- Смена `visibility` у текущей с `all` на `gm` запрещена: сначала нужно
  назначить другую текущую.

## Бэкенд

### 1. Таблица, схема, репозиторий

- `www/mifrial/modules/Roleplay/Game/Table/GameMapTable.php`
- `www/mifrial/modules/Roleplay/Game/Schema/GameMapSchema.php`
- `www/mifrial/modules/Roleplay/Game/Repository/GameMapRepository.php`

Репозиторий:

- `findByGame(int $gameId): list<GameMapRecord>`
- `getById(int $gameId, int $gameMapId): GameMapRecord`
- `add(int $gameId, int $mapId, string $visibility, bool $isCurrent): int`
- `update(int $gameMapId, array $fields): void`
- `remove(int $gameMapId): void`
- `clearCurrent(int $gameId): void`
- `setCurrent(int $gameId, int $gameMapId): void` — в одной транзакции.

`GameMapRecord` повторяет поля строки, как `GameSceneRecord`.

Добавить `GameMapSchema::getTableClasses()` в `GameModuleSetup::getTableClasses()`
и в `tests/GameMysqlFixture.php`. Отдельный `GameMapSchema` — чтобы не менять
конструктор `GameSchema`.

### 2. Порт `Roleplay/Map` → `Roleplay/Game`

Новый файл:

`www/mifrial/modules/Roleplay/Map/Interface/Service/IMapSharedViews.php`

```php
public function summaries(array $mapIds): array;          // id => MapSummary JSON
public function load(int $mapId, array $allowedMapIds): array; // полный MapDetail JSON
public function canView(RequestActor $actor, int $mapId): bool;
```

Реализация:

`www/mifrial/modules/Roleplay/Map/Service/MapSharedViews.php`

- `summaries` — `MapRepository::getById` по каждому id, битые пропускает,
  собирает `MapViewAssembler::assembleSummary`.
- `canView` — существующий `MapAccessService::canView`.
- `load`:
  - `MapDetailService::loadUnrestricted($mapId)` — новый метод без проверки
    обычной видимости; `load()` остаётся прежним и вызывает проверку + новый
    метод.
  - `MapLinkResolver::resolveAllowed($allowedMapIds, $nodes)` — новый метод:
    цель ссылки отдаётся только если её id есть в разрешённом наборе; битые
    цели пропускаются.
  - `MapViewAssembler::assembleDetail($detail, $linkedMaps, true)` — третий
    аргумент `includePublicInfo`.

Правки `MapViewAssembler`:

- `assembleDetail(..., bool $includePublicInfo = false)`.
- `nodeViews(..., bool $includePublicInfo)`.
- `assembleNode(..., bool $includePublicInfo = false)`:
  - `publicInfo` пишется при `canEdit || includePublicInfo`;
  - `gmInfo` — только при `canEdit`.

Регистрация порта:

- `Map/module.config.php` — `IMapSharedViews::class` в `ports`.
- `Map/Service/MapPortFactory.php` — `createSharedViews(IServiceLocator)`.
- `Game/Service/GameMapPortFactory.php` (новый) получает порт через
  `IMapContainer` / `IMapSharedViews`.

### 3. Доступ

`www/mifrial/modules/Roleplay/Game/Service/GameMapAccess.php`

- `requireGameForView(RequestActor $actor, int $gameId): GameRecord` —
  `GameAccess::visible`.
- `requireGameForWrite(RequestActor $actor, int $gameId): GameRecord` —
  `visible` + `assertOpen` + `assertWriter`, как `GameSceneAccess`.
- `isMaster(RequestActor $actor, GameRecord $game): bool` — владелец, `gm`,
  `game.edit_all`; определяет, видит ли актор `visibility = gm`.

### 4. Сценарий `GameMapHttp`

`www/mifrial/modules/Roleplay/Game/Service/GameMapHttp.php`

Зависимости: `IUserAccess`, `GameMapAccess`, `GameMapRepository`,
`GameMapService`, `IMapSharedViews`, `GameMapViewAssembler`, `GameMapMutator`.

#### `game.worldMapList` `{ gameId }`

- Доступ: `requireGameForView`.
- Для игрока — только `visibility = all`; для ведущего — все строки.
- Краткая карта — через `IMapSharedViews::summaries`.
- Битые строки (`map` не найдена) игроку не отдаются; ведущему отдаются с
  `map: null`, `isBroken: true`.
- Ответ:

```json
{
  "maps": [
    {
      "id": 1,
      "mapId": 12,
      "visibility": "all",
      "isCurrent": true,
      "sortOrder": 0,
      "map": { "id": 12, "name": "Регион", "kind": "region", "isArchived": false },
      "isBroken": false
    }
  ],
  "canManage": true
}
```

#### `game.worldMapGet` `{ gameId, worldMapId, variantId? }`

- Доступ: `requireGameForView` + строка набора видна актору.
- `variantId` необязателен; если передан — должен принадлежать карте, иначе
  `GAME_INVALID` с путём `variantId`.
- Разрешённые для ссылок id — набор карт, видимый актору.
- Ответ: `{ "row": { ... }, "map": { ... MapDetail ... } }`.
- `map.canEdit` всегда `false`.

#### `game.worldMapAdd` `{ gameId, mapId }`

- Доступ: `requireGameForWrite`.
- Карта существует и `map.ownerId === game.ownerId`.
- `IMapSharedViews::canView($actor, $mapId)` истинно: ведущий не может
  протащить в игру чужую приватную карту по одному id.
- Дубликат `(gameId, mapId)` → `GAME_INVALID` с путём `mapId` (не 500).
- `visibility = all`, `sort_order = max + 1`.
- Если у игры нет текущей карты `all` — новая становится текущей.
- Ответ — свежий `worldMapList`.

#### `game.worldMapRemove` `{ gameId, worldMapId }`

- Доступ: `requireGameForWrite`.
- Строка удаляется.
- Если удалена текущая — выбрать следующую `all` по `sort_order`, `id`; если
  нет — текущей нет.
- Ответ — свежий `worldMapList`.

#### `game.worldMapUpdate` `{ gameId, worldMapId, visibility?, isCurrent? }`

- Доступ: `requireGameForWrite`.
- `visibility` только `all` | `gm`.
- `isCurrent = true`:
  - строка обязана быть `all`, иначе `GAME_INVALID`;
  - снять `is_current` у остальных и поставить этой в одной транзакции.
- `visibility = gm` у текущей строки — `GAME_INVALID`.
- Ответ — свежий `worldMapList`.

### 5. Realtime

- `GameMapMutator` по образцу `GameSceneMutator`:
  - `announce(int $gameId, ?int $sessionId, array $body): void`;
  - пишет `game_command` с `source = 'map'`, пустым `result` и шлёт
    `GameDeliverySignal`.
- `GameDelivery::deliveryOf`: добавить
  `'map' => ['source' => 'map', 'keys' => []]`.
- `GameDelivery::eventsOf`: событие `map` проходит как событие с пустыми
  `keys` (текущая ветка `sheetEventOf` это уже умеет).
- Клиент реагирует на `source === 'map'`: перечитывает `worldMapList`; если
  просматриваемая строка исчезла или стала недоступна — переходит к текущей.

### 6. Регистрация

- DTO входов: `Game/Dto/Action/GetGameWorldMapListInput.php`,
  `GetGameWorldMapInput.php`, `AddGameWorldMapInput.php`,
  `RemoveGameWorldMapInput.php`, `UpdateGameWorldMapInput.php`.
- Действия: `Game/Action/GetGameWorldMapListAction.php` и т.д.
- `Game/module.config.php`:
  - `ports` — фабрики;
  - `routes` — `game.worldMapList`, `game.worldMapGet`, `game.worldMapAdd`,
    `game.worldMapRemove`, `game.worldMapUpdate`, `csrf => true`.
- `GamePortBootTest` — ожидания новых маршрутов.
- `GameModuleSetup` — `GameMapSchema` в `getTableClasses()`.

## Фронтенд

### 1. API и DTO

- `Game/Dto/GameWorldMap.ts`:
  `id`, `mapId`, `visibility`, `isCurrent`, `sortOrder`, `map: MapSummary | null`,
  `isBroken`.
- `Game/Dto/GameWorldMapList.ts`: `{ maps: GameWorldMap[]; canManage: boolean }`.
- `Game/Dto/GameWorldMapDetail.ts`: `{ row: GameWorldMap; map: MapDetail }`.
- `Game/Interface/IGameMapApi.ts`:
  - `list(gameId)`
  - `get(gameId, worldMapId, variantId?)`
  - `add(gameId, mapId)`
  - `remove(gameId, worldMapId)`
  - `update(gameId, worldMapId, patch)`
- `Game/Service/GameMapApi.ts` — вызовы `game.worldMap*` через `Engine`.
- `Game/Mock/mockGameMapApi.ts` — набор на двух-трёх картах из `mockMaps`.
- `Game/init.ts`: `registerGameMapApi` / `getGameMapApi`.
- `main.ts`: регистрация mock и real, как у `GameSceneApi`.

### 2. Вкладка «Карты» в карточке игры

- `GameDetailPage.vue`:
  - `GAME_TABS` + `'maps'`;
  - guard: без `canManageMembers` прямой `/games/:id/maps` уводит на `overview`;
  - `v-tab v-if="canManageMembers" value="maps">Карты</v-tab>`;
  - `GameMapsTab v-if="activeTab === 'maps'" :game-id="detail.game.id" :owner-id="detail.game.ownerId"`;
- `Game/routes.ts`: подпись `maps: 'Карты'` в `GAME_TAB_CRUMBS`.
- `Game/Component/Map/GameMapsTab.vue`:
  - список строк набора: название, `kind`, чипы «Текущая», «Открыта игрокам» /
    «Только ведущему», «В архиве», «Карта удалена»;
  - кнопки: «Добавить карту», «Сделать текущей», «Скрыть/Открыть», «Убрать»;
  - «Открыть карту» — ссылка на `/maps/:id` в новой вкладке (для ведущего);
  - пустое состояние и ошибки.
- `Game/Component/Map/GameMapAddDialog.vue`:
  - `MapPickerDialog` с `ownerId = game.ownerId`;
  - исключает уже добавленные `mapId`;
  - при выборе — `GameMapApi.add`, обновление списка.
- `Composables/useGameMaps.ts`:
  - `maps`, `loading`, `error`, `canManage`;
  - `load`, `add`, `remove`, `update`, `setCurrent`, `toggleVisibility`.

### 3. Диалог выбора карты и просмотрщик (модуль Map)

- `Map/Component/Map/MapPickerDialog.vue`:
  - `props: open, ownerId, excludeMapIds, title`;
  - `map.findPage({ ownerId, q, limit, offset })`, поиск, пагинация/дозагрузка;
  - строка: название, `kind`, «в архиве»; выбор → `emit('select', map)`.
- `Map/Component/Map/MapViewer.vue`:
  - `props: map: MapDetail, variant: MapVariant | null, selected: MapHit | null`;
  - `emits: update:selected`, `open-linked-map`;
  - `MapCanvas` в режиме просмотра: `editing = false`, `viewMode = true`,
    `clipWorld = true`, `tool = 'view'`;
  - пан/зум/клик по месту — через `useMapEditor` с `editing = false` и
    локальным `useMapDraft` (редактирование недоступно) либо, если при
    реализации выяснится, что клонирование черновика дорого, — вынести
    view-часть `useMapEditor` в `useMapViewer` с тем же контрактом;
  - `expose`: `fit`, `zoomBy`, `viewport`.
- Если `MapViewer` тянет `useMapDraft`, экземпляр создаётся один раз на
  просматриваемую карту, `setBaseline` вызывается после `worldMapGet`.

### 4. Панель «Карта» в play

- `Game/Dto/Session/SessionPanelId.ts` — `'map'`.
- `Game/Constant/Session/SESSION_PANEL_META.ts`:
  `{ title: 'Карта', icon: 'mdi-map-outline', width: 560, visible: false }`.
- `Game/Constant/Session/SESSION_PANEL_ORDER.ts`:
  `['initiative', 'map', 'scene', 'chat']`.
- `Game/Composables/useGameSessionPanels.ts`:
  - растягивается `scene`, если видима; иначе `map`; иначе последняя видимая;
  - ширину `map` хранит как обычную панель;
  - старые записи localStorage без `map` получают её скрытой (текущая
    `load()` уже добавляет недостающие id; порядок для старых записей — в
    конец, это допустимо).
- `Game/Component/Session/SessionWorkspace.vue`:
  - `map` без внутренних отступов, как `scene`.
- `Game/Component/Session/GameSessionShell.vue`:
  - `mapPanelVisible = panelLayout.value.some((p) => p.id === 'map' && p.visible)`;
  - слот `#map`: `<GameMapPanel :game-id="gameId" :active="mapPanelVisible" />`.
- `Game/Composables/useGameMapPanel.ts`:
  - `maps`, `current`, `viewing`, `detail`, `variantId`, `selected`,
    `loading`, `error`;
  - `loadList()` — `worldMapList`; при первом открытии выбирает текущую, если
    её нет — первую открытую;
  - `open(rowId)` — `worldMapGet`;
  - `openByMapId(mapId)` — найти строку набора и открыть (переход по ссылке);
  - `selectVariant(variantId)` — локально;
  - `returnToCurrent()`;
  - подписка на realtime: `source === 'map'` → `loadList()`, при исчезновении
    просматриваемой строки — к текущей.
- `Game/Component/Session/GameMapPanel.vue`:
  - только `MapViewer`; поверх карты — уменьшение, увеличение, полный экран и
    селектор эпохи, если вариантов больше одного;
  - `MapInfoPanel` (`view-only`) открывается кликом по месту;
  - пустое состояние: «Нет карт, открытых игрокам»;
  - ошибка загрузки с повтором;
  - загрузка — только когда `active === true`.
- `Game/Component/Map/SessionMapManager.vue`:
  - окно «Управление картами» по образцу «Управления сценами»;
  - дерево `game_map_folder`, текущая карта, видимость, добавление из своих
    карт, «Открыть у себя»;
  - `Game/Composables/useGameMaps.ts` читает список, папки, сохраняет дерево и
    переносит строки.

## Поведение

- Вход в play: список набора → текущая карта. Если текущей нет — первая
  открытая.
- Игрок видит только `all`; ведущий — `all` + `gm`.
- Игрок может открыть любую `all`-карту набора и перейти по ссылке на карту,
  которая входит в его разрешённый набор.
- Ведущий видит ссылки на скрытые карты набора и может их открыть.
- Смена текущей в карточке игры не дёргает уже открытую панель у игроков:
  новый вход загрузит новую текущую; SSE обновляет только список.
- Если текущая карта удалена, панель игрока выбирает первую открытую; ведущий
  видит битую строку и убирает её.

## Тесты

### PHP

- `GameMapMysqlTest`:
  - add/list/remove/update;
  - игрок не видит `gm`-строку, ведущий видит;
  - `worldMapGet` скрытой карты игроку — `GAME_NOT_FOUND`;
  - текущая только `all`, смена текущей снимает флаг у остальных;
  - удаление текущей выбирает следующую `all`;
  - дубликат `(game_id, map_id)` — `GAME_INVALID`;
  - карта не владельца игры — `GAME_INVALID`;
  - удалённая карта: ведущему `isBroken`, игроку строки нет;
  - `publicInfo` есть, `gmInfo` нет, `canEdit = false`.
- `MapSharedViewsTest`:
  - `load` без обычной видимости карты;
  - `linkedMap` только на разрешённые id;
  - `canView` для add;
  - `summaries` пропускает битые id.
- `MapViewAssemblerTest`: новый флаг `includePublicInfo` не раскрывает
  `gmInfo`; старые вызовы не меняются.
- `GamePortBootTest`: новые маршруты и `csrf`.
- `GameDelivery`: событие `map` с пустыми `keys`.

### Vue

- `GameMapApi` — payload/ответы `game.worldMap*`.
- `useGameMaps` — add/remove/update/current, ошибки, перезагрузка.
- `useGameMapPanel` — текущая по умолчанию, выбор открытой, ссылка, реакция на
  `source='map'`, удаление просматриваемой.
- `useGameSessionPanels` — новый id, порядок, grow сцены/карты.
- `MapPickerDialog` / `MapViewer` — если появятся чистые функции, покрыть
  сервисные части; canvas-тесты не раздувать.

### Ручная проверка

1. Добавить в игру две карты: одну открытую, одну скрытую; открытая — текущая.
2. Войти в play игроком: загружается текущая; в селекторе только открытая;
   скрытая не видна; ссылка на скрытую отсутствует.
3. Войти ведущим: видны обе; ссылка на скрытую открывается.
4. Игрок переходит по ссылке на вторую открытую карту и возвращается к текущей.
5. Убрать текущую карту в карточке: текущей становится следующая открытая.
6. Удалить карту в библиотеке: ведущий видит битую строку, игрок — нет.
7. Перезагрузка play: снова загружается текущая.
8. SSE: добавить/убрать карту в карточке при открытом play — списки
   обновляются без перезагрузки.

## Уточнения после первой проверки

- **Карта и сцена — взаимоисключающие окна.** Открытие панели карты скрывает
  панель сцены и наоборот; в старой записи раскладки при двух открытых окнах
  остаётся сцена.
- **Панель карты — только карта.** Верхняя строка со списком карт, названием и
  «К текущей» убрана. Поверх карты остаются уменьшение, увеличение, полный
  экран и выбор эпохи, если вариантов больше одного. Остальные действия —
  в «Управлении картами».
- **Вид не уезжает за край и не показывает фон.** `MapViewportService::constrain`
  принимает экранный запас; просмотр в игре передаёт `0`, поэтому край карты не
  заходит внутрь кадра, а пан и зум сразу ограничиваются. Вписывание в просмотре
  — не «вместить», а «заполнить» (`cover`): масштаб не меньше
  `max(ширина кадра / ширина карты, высота кадра / высота карты)`, поэтому у
  краёв не остаётся полей, а уменьшение упирается в этот же масштаб.
- **Управление картами в play.** Кнопка «Управление картами» в рейле открывает
  окно, как «Управление сценами»: дерево папок, текущая карта, скрытие,
  добавление из своих карт и «Открыть у себя» для любого участника.
- **Папки — свои у игры, а не библиотеки.** Таблица `game_map_folder` и
  `game_map.folder_code` повторяют папки сцен: карта набора переносится без
  изменения авторской библиотеки.
- **Клик по месту совпадает с подсветкой.** Просмотр проверяет штамп-поселение,
  площадное место и точку в том же порядке, что и подсветка холста; поэтому
  клик по крупному штампу открывает его карточку, а не требует попасть в
  невидимую точку.
- **Спрайты засева отдаёт сервер.** В снимок для игры добавляется
  `spriteAssets` по кодам из `decor.seeding`; игрок видит деревья и камни из
  личной библиотеки ведущего, не получая доступа к самой библиотеке.

## Вне среза

- Токены, партия, координаты и движение по карте.
- Туман войны и раскрытие `publicInfo`/точек по игре.
- Связка «карта → сцена» и обратный переход.
- Мировое время, `GameWorld.worldTimeMinutes`, хранение эпохи за игрой.
- Права на отдельные карты для отдельных игроков; сейчас только `all` / `gm`.
- Порядок карт перетаскиванием; `sort_order` есть, UI сортировки нет.

## Порядок работ

1. `GameMapTable`, `GameMapSchema`, `GameMapRecord`, `GameMapRepository`; setup
   и mysql-фикстура.
2. `IMapSharedViews`, `MapSharedViews`, правки `MapDetailService`,
   `MapLinkResolver`, `MapViewAssembler`; тесты Map.
3. `GameMapAccess`, `GameMapService`, `GameMapHttp`, DTO/actions, регистрация
   маршрутов и фабрик; mysql-тесты Game.
4. `GameMapMutator` + `GameDelivery` (`source='map'`); тест доставки.
5. `GameMapApi`, DTO, mock, `init.ts`, `main.ts`.
6. `MapPickerDialog`, `MapViewer`.
7. `GameMapsTab`, `GameMapAddDialog`, `useGameMaps`; вкладка в `GameDetailPage`.
8. `GameMapPanel`, `useGameMapPanel`; `SessionPanelId`, meta/order, layout,
   `SessionWorkspace`, `GameSessionShell`.
9. Тесты Vue, `composer stan`, `composer test:unit`, затронутые mysql-тесты,
   `npx vitest run` по новым файлам.
10. Ручная проверка; после подтверждения — полный гейт `bash tools/test-full.sh`.
11. Документация: `spatial-roadmap.md` (шаг 3 частично), `game-system.md`,
    `composer maps` / `docs-check` / `maps-check`.

## Журнал решений

| Дата | Решение |
| --- | --- |
| 2026-12-07 | У игры — набор карт, а не одна карта. Видимость (`all`/`gm`) хранится на строке набора. |
| 2026-12-07 | Текущая карта одна, переживает сессию, может быть только открытой игрокам. |
| 2026-12-07 | Управление набором — вкладка «Карты» в карточке игры и окно «Управление картами» в play; панель карты — только просмотр и навигация. |
| 2026-12-07 | Приватные карты владельца игры открываются игрокам только через игру; глобальные правила `map.get` не меняются. |
| 2026-12-07 | В снимке для игры `publicInfo` отдаётся, `gmInfo` — нет; `canEdit = false` для всех. |
| 2026-12-07 | Ссылки `linkedMap` резолвятся только внутри доступного актору набора карт игры. |
| 2026-12-07 | Вариант-эпоха на первом срезе выбирается локально; хранение эпохи — следующий `GameWorld`. |
| 2026-12-07 | После проверки: карта и сцена — взаимоисключающие окна, панель карты оставляет только карту и оверлеи. |
| 2026-12-07 | Вид карты ограничен краями: пан и зум не открывают фон за картой. |
| 2026-12-07 | Вписывание в просмотре — заполнение кадра: карта всегда занимает всё место, зум не уменьшает её ниже этого. |
| 2026-12-07 | Папки набора карт — свои у игры (`game_map_folder`); управление в play повторяет «Управление сценами». |
| 2026-12-07 | Клик и подсветка места используют общий порядок: штамп, площадка, точка. |
| 2026-12-07 | Спрайты засева приходят в снимке игры, чтобы игрок видел лес из приватной библиотеки ведущего. |
