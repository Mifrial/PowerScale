# План шага 7 — темы по страницам

**Статус:** ~СДЕЛАНО~ — шаг 7 роудмапа [`theme-roadmap.md`](theme-roadmap.md), 2026-12-21.

**Реализация:** ~VUE~.

**Опираться на:** ~VUE~, ~PHP~. ~VUE~ — текущий код `draft-front_1.2ds` (движок тем, store, маршруты, профиль, оболочка); ~PHP~ — уже реализованный и протестированный контракт `Core/Theme` (шаг 5, [`theme-plan-05-backend.md`](theme-plan-05-backend.md)), его план не меняет. Канон: [`theme-system.md`](theme-system.md) (§7 модель, §8 разрешение, §9 хранение/API/кэш, §10 доставка), роудмап [`theme-roadmap.md`](theme-roadmap.md) (§0 решения, §2.3–2.5, шаг 7 в §3, §5 гейты, §6 риски), планы [`theme-plan-02-engine.md`](theme-plan-02-engine.md), [`theme-plan-04-builtin-themes.md`](theme-plan-04-builtin-themes.md), [`theme-plan-06-account-sync.md`](theme-plan-06-account-sync.md), правила [`frontend-rules.md`](../../draft-front_1.2ds/frontend-rules.md) §2, §3, §5, §8, архитектурный канон [`TR.md`](TR.md)/[`architecture.md`](architecture.md). ~НЕ ОСНОВА~: `docs/specs/` без прямой ссылки; Vue-реализация `Cards/CardTable/**` (у стола свои локальные `--v-theme-*`-переопределения, отдельная сессия токенов); текущая реализация моков как контракт бэкенда.

Цель шага: сделать тему страницей, а не только аккаунтом. Каждая страница получает устойчивый ключ (`route.name`), реестр страниц даёт подписи и группы, резолвер выбирает тему по четырём уровням канона, тема применяется на каждой навигации и после синхронизации аккаунта. Пользователь может быстро сменить тему текущей страницы и снять переопределение в профиле; сброс возвращает к теме по умолчанию, встроенному дефолту страницы или глобальному дефолту.

---

## 1. Границы шага

| Входит | Не входит |
|---|---|
| Реестр страниц из `router.getRoutes()`: ключ `route.name`, подпись из `route.meta.title` + явные исключения, группы по модулям, fallback для безымянных маршрутов | Редактор палитры/seed пользовательской темы (шаг 8) |
| Источник данных для четырёх уровней разрешения: переопределение страницы, default пользователя, встроенный дефолт страницы (`CardTable -> orkhan`), глобальный дефолт | Правки бэкенда `Core/Theme`: API `theme.setPageTheme`/`theme.clearPageTheme` уже реализованы и используются как контракт |
| Применение на навигации (`router.afterEach`) и после синхронизации аккаунта; повторное применение после изменений темы в профиле | Правки `src/modules/Cards/CardTable/**`, `docs/tr/ui-system.md`, `doc-index`, канона и роудмапа |
| Store-действия `setPageTheme`/`clearPageTheme`, расширение кэша `defaultThemeRef`/`pageThemes` | Публикация/обмен темами между пользователями (открытый вопрос роудмапа §7) |
| UI: компактное меню темы текущей страницы в топбаре, список переопределений в профиле с изменением и сбросом | Полный редактор страничных назначений на все страницы реестра списком (в профиле показываются переопределения и страницы со встроенным дефолтом) |
| Тесты: матрица «страница × тема», источники, кэш, store, компоненты | Полный прогон `bash tools/test-full.sh` без подтверждения пользователя |

Отдельно:

- Рабочее дерево содержит чужие незакоммиченные изменения. Каждый файл перед правкой перечитывается: параллельная сессия могла его изменить.
- Dev-сервер фронтенда запускает пользователь; агент его не запускает и не трогает.
- `composer docs-map`/`docs-check` в шаге не запускаются: doc-index занят параллельной сессией.
- Тестовый MySQL для этого шага не нужен: бэкенд-код и его контракт не меняются.

---

## 2. Ключевые решения

1. **Ключ страницы — `route.name`, реестр строится на старте из `router.getRoutes()`, а не из ручной копии таблицы маршрутов.** Ручной список из 87 имён дублировал бы `routes.ts` и неизбежно разошёлся бы. Реестр читает уже нормализованные записи (полный `path`, собственный `meta.title`), применяет исключения и группировку. Реестр статичен после старта: он заполняется до монтирования приложения и не реактивен.
2. **`meta.title` — единственный источник подписи, кроме 13 явных исключений.** Исключения заведены только для именованных страниц без собственного `title` (§3.3, §4.3). Тест сверяет оба направления: у каждой безымянной страницы есть исключение, и каждое исключение указывает на существующую страницу без собственного `title` (иначе исключение «затеняет» реальный заголовок).
3. **Группировка по модулям выводится из полного пути упорядоченными префикс-правилами.** `RouteRecordNormalized` не несёт имя модуля, а статический файл `модуль → страница` был бы второй копией маршрутов. Правила разбирают `path` (`/admin/card-rulesets` → «Карты», `/admin/groups` → «Пользователи», `/admin` → «Администрирование» и т.д.). Порядок правил важен: частный префикс раньше общего.
4. **Встроенные дефолты страниц — отдельная константа `{ CardTable: 'orkhan' }`.** Резолвер получает её как `builtInPageDefaults`. Тема пользователя по умолчанию (уровень 2) по канону сильнее встроенного дефолта страницы: если у пользователя выбран ЛЮБОЙ default, стол получает его, а не `orkhan`. «Стол всегда ночной» менялось бы одной строкой константы, но в этом шаге не меняется.
5. **`ThemeManager.applyForRoute` получает необязательное `ThemePageState`.** Без него источники собираются из кэша (ранний старт); с ним — из состояния аккаунта (после `checkAuth`, из профиля и из меню). Менеджер сам добавляет встроенные дефолты и глобальный дефолт, поэтому вызывающий не дублирует константы.
6. **Неизвестная ссылка трактуется как «назначения нет», а не как тема-заглушка.** Перед резолвером `pageThemes` и `defaultThemeRef` фильтруются через `ThemeRegistry.has`: неизвестный `themeRef` не имеет права перекрыть уровень 3/4 и привести к `fairy` (канон §9.4: неизвестный ключ при чтении = сброшено к дефолту).
7. **Кэш расширяется необязательными `defaultThemeRef` и `pageThemes`; `activeRef` остаётся «последней явно выбранной темой» и не подменяет default.** Сейчас `applyForRoute` берёт `activeRef` за тему пользователя по умолчанию — после визита на `CardTable` (`orkhan`) это красит весь остальной сайт в `orkhan`. Разделение полей чинит баг. `activeRef` меняет только `selectTheme` (явный выбор/предпросмотр), а `applyForRoute` кэш не пишет. Для гостевой записи `defaultThemeRef` не пишется, поэтому `activeRef` остаётся «выбором гостя»; для аккаунта пишется даже `null` (явное «default нет»). Legacy-запись без поля временно использует `activeRef`, пока аккаунт не синхронизируется.
8. **Store остаётся без Vuetify.** `setPageTheme`/`clearPageTheme` оптимистично меняют карту, вызывают API и откатываются при ошибке; применение темы делает край (компонент/`main.ts`) через `applyForRoute`. Это продолжает решение шага 6.
9. **После синхронизации аккаунта применяется резолв текущего маршрута, а не `resolvedDefaultRef` напрямую.** Текущий `syncThemeWithAccount` после `loadAccount` вызывает `applyTheme(resolvedDefaultRef)` и стирает тему страницы/встроенный дефолт (например, `CardTable -> orkhan`). Шаг 7 заменяет это на повторный `applyForRoute`.
10. **Быстрый переключатель текущей страницы живёт в топбаре, список назначений — в профиле.** Компактное меню в `TopBar` — это ответ на открытый вопрос роудмапа §7 (вопрос 2): быстрый переключатель нужен, но не полный выбор темы. Полноэкранные `CardTable`/`GameSession` живут вне `AppShell` и топбара не имеют; для `CardTable` его строка со встроенным дефолтом всегда показывается в списке профиля, поэтому назначение остаётся доступным.
11. **Параметризованные страницы делят одну тему на все экземпляры.** Ключ — `route.name`, а не `path`/`params`: `CardSet` для всех наборов, `GameDetail` для всех игр и вкладок, `UserProfile` для всех профилей. Это канон §8; per-instance-темы не планируются (формат `page_key` бэкенда их и не поддержит).
12. **Матрица тестов строится по фактическому реестру, а не по выборочному списку.** Для каждой страницы реестра проверяется явное переопределение каждой встроенной темы + оба fallback-пути. Новый маршрут автоматически попадает в матрицу вместе с реестром.

---

## 3. Проверенные факты

### 3.1 Движок тем и применение

- `Core/UI/Service/Theme/ThemeResolver.ts` (21 строка): `resolve(routeName, sources)` — ровно четыре уровня; пустая строка и отсутствие ключа пропускаются; `routeName === undefined` пропускает уровни 1 и 3.
- `Core/UI/Dto/Theme/ThemeResolutionSources.ts`: `userPageThemes`, `userDefaultRef`, `builtInPageDefaults`, `globalDefaultRef`.
- `Core/UI/Service/Theme/ThemeManager.ts`:
  - `applyForRoute` (134–144) сам читает кэш и собирает источники: `userPageThemes: {}`, `userDefaultRef: cached.activeRef`, `builtInPageDefaults: {}`, `globalDefaultRef: 'fairy'`. Карты страниц и встроенный дефолт ещё не подключены.
  - `selectTheme` (77–90) при записи кэша сохраняет только `themes`, теряя новые поля, если их добавить.
  - `applyTheme` (59–75) нормализует ref через реестр, регистрирует тему в порту и вызывает `change` только при отличии.
  - `applyInitial` (92–105) читает `last-active` и применяет `activeRef` (или `fairy`).
- `Core/UI/Service/Instance/themeManager.ts` собирает менеджер из `themeRegistry`, `themeStorage`, `themeCompiler`, `themeResolver`; `themeResolver.ts` — один `new ThemeResolver()`.
- `Core/UI/Composables/useAppTheme.ts` (18 строк): `activeRef`, `activeTheme`, `themes`, `applyTheme(ref, scope?)`; `applyForRoute` в композабле нет.
- `src/plugins/vuetify.ts:17–20`: `defaultTheme: 'fairy'`, `themes: themeManager.getBuiltInDefinitions()`.
- `GLOBAL_DEFAULT_THEME_REF = 'fairy'`; `RESERVED_THEME_REFS = ['system', 'light', 'dark']`; `COMPILER_VERSION = 2`.
- `src/main.ts`: `app.use(vuetify)` (264), `themeManager.applyInitial` (265), `router.afterEach(applyForRoute)` (266–268), `app.use(router)` (276), `const auth`/`const themeStore` (278–279), `syncThemeWithAccount` (281–296), `router.isReady().then(sync)` (298–300), `watch([userId, isGuest])` (301–306), `app.mount` (308). Store объявлен **после** регистрации `afterEach`; колбэк, которому нужен store, обязан получить его до первого срабатывания (порядок меняется).

### 3.2 Store, API и кэш

- `Core/UI/Store/theme.ts`: `pageThemes = ref<Record<string, string>>({})` (28); `loadAccount` присваивает `state.pageThemes` (101) и пишет кэш (105); `clearAccount` сбрасывает карту (134); `deleteTheme` вычищает строки удалённой темы (239–243); наружу отдаются `pageThemes` (268), `resolvedDefaultRef`, `scope`, `isAccountLoaded`, `saving`, `error`. Действий `setPageTheme`/`clearPageTheme` в store **нет**.
- `Core/UI/Interface/Theme/IThemeApi.ts:13–14` и `Core/UI/Service/Theme/ThemeApi.ts:53–61`: `setPageTheme(pageKey, themeRef)`, `clearPageTheme(pageKey)` уже есть; mock — `Core/UI/Mock/mockThemes.ts:185–194`.
- `Core/UI/Service/Theme/ThemeAccountMapper.ts:97–115`: `pageThemes` нормализуется (ключ по формату, ref только известный встроенный или свой); `PAGE_KEY = /^[A-Za-z][A-Za-z0-9]*$/` (10) дублируется в `Mock/mockThemes.ts:19`.
- `Core/UI/Service/Theme/ThemeStorage.ts`: запись кэша собирается по полям (37–50), чтение — `parseEntry` (77–94), валидация — `isEntry` (96–111). `ThemeCacheEntry` (10 строк) содержит `compilerVersion`, `activeRef`, `background`, `themes?`.
- `Core/UI/__tests__/Store/theme.test.ts:441–450`: «`pageThemes` сохраняется, но резолвер не вызывается» — граница шага 6, которую шаг 7 меняет только в части применения на краю.

### 3.3 Маршруты, имена и `meta.title`

- 22 файла `routes.ts`; именованные записи есть в 21 (агрегатор `Roleplay/routes.ts` имён не содержит).
- **87 уникальных именованных маршрутов.** Это число включает DEV-only `SceneFxLab` (`Roleplay/Scene/routes.ts:49–60`, маршрут добавляется только под `import.meta.env.DEV`) и redirect-запись `NotFoundCatchAll`. В разборе `name:`-вхождений 88-е — объект `{ name: 'GameDetail' }` внутри redirect-функции старой ссылки battlemap (`Game/routes.ts:117–120`), а не маршрут.
- Страниц для реестра (без redirect-записей): **86 в DEV, 85 в production** (без `SceneFxLab`). Разница с «87 именованными маршрутами» объясняется ровно этими двумя записями.
- **13 именованных страниц без собственного `meta.title`:** `Admin`, `Files`, `Groups`, `Keywords`, `Logs`, `Mechanics`, `NotificationTemplates`, `RuleDetail`, `SpaceDetail`, `SpaceLanding`, `Spaces`, `Standees`, `Users`.
- `NotFoundCatchAll` (`/:pathMatch(.*)*`) — redirect на `/404`; `afterEach` видит уже `NotFound`, поэтому в реестр страниц redirect-запись не входит.
- **42 страницы с параметрами в пути** (§4.6). Из них `GameDetail` (`/games/:id/:tab?`) — одна тема на все вкладки, `CardTable` (`/cards/tables/:tableId`) — одна тема на все столы, `UserProfile` (`/users/:id`) — одна тема на все профили.
- `meta.title` читается в оболочке только для хлебных крошек (`src/shell/AppBreadcrumbs.vue:18`); отдельного реестра страниц нет.

### 3.3.1 Полный перечень страниц для реестра

Реестр не хранит этот список вручную: он строится из `router.getRoutes()` (§4.1). Перечень приведён для ревью состава и групп:

| Группа | Страницы |
|---|---|
| Главная (`home`) | `Home` |
| Вход и регистрация (`auth`) | `Login`, `Register`, `ForgotPassword`, `ResetPassword` |
| Игры (`games`) | `Games`, `GameNew`, `GameDetail`, `GameEdit`, `GameSceneDetail`, `GameSceneEditor`, `GameCharacterNew`, `NpcDetail`, `NpcEdit`, `GameSession` |
| Персонажи (`characters`) | `Characters`, `CharacterNew`, `CharacterNewEditor`, `CharacterDetail`, `CharacterEdit`, `CharacterMigrate` |
| Бестиарий (`bestiary`) | `BestiaryPacks`, `BestiaryPack` |
| Кодекс (`lore`) | `LoreWorlds`, `LoreWorld`, `LoreWorldSettings`, `LoreArticleNew`, `LoreArticleEdit`, `LoreArticle` |
| Карты мира (`maps`) | `Maps`, `MapLibraries`, `MapLibrary`, `MapDetail` |
| Локации (`scenes`) | `Scenes`, `SceneEditor`, `SceneDetail`, `SceneFxLab` (DEV) |
| Модельки (`standees`) | `Standees`, `StandeeNew`, `StandeeEdit` |
| Правила (`rules`) | `Keywords`, `KeywordNew`, `KeywordEdit`, `Mechanics`, `MechanicNew`, `MechanicEdit` |
| Пространства правил (`spaces`) | `Spaces`, `SpaceNew`, `SpaceLanding`, `SpaceDetail`, `SpaceSections`, `SpaceSettings`, `RuleNew`, `RuleDetail`, `RuleEdit` |
| Карты (`cards`) | `CardTables`, `CardDecks`, `CardDeck`, `CardSets`, `CardSet`, `CardDefinitionNew`, `CardDefinition`, `CardRules`, `CardTable` (session), `CardRulesets`, `CardRulesetNew`, `CardRulesetEdit`, `CardGuideAdmin` |
| Сообщения (`messages`) | `Messenger`, `Notes`, `Notifications`, `NotificationTemplates`, `TemplateNew`, `TemplateEdit` |
| Пользователи (`users`) | `Users`, `UserNew`, `UserProfile`, `UserEdit`, `Groups`, `GroupNew`, `GroupDetail`, `GroupEdit` |
| Администрирование (`admin`) | `Admin`, `Files`, `Logs` |
| Служебные (`system`) | `NotFound` |

`Keywords`, `Mechanics`, `Standees` находятся под `/admin/...`; по правилам §4.4 они попадают в «Правила»/«Модельки», а не в «Администрирование». `RuleNew`/`RuleDetail`/`RuleEdit` живут под `/space/:code/:ctx/rules/...` и попадают в «Пространства правил».

### 3.4 Оболочка и профиль

- `src/shell/AppShell.vue` собирает `TopBar`, `SideBar`, чат, уведомления и `<router-view />`.
- `src/shell/TopBar.vue` (48 строк): кнопка уведомлений (27–31) и слоты `#editor-status`, `#editor-mode`, `#editor-actions`; переключателя темы нет.
- `Core/User/Page/UserProfilePage.vue:177–178`: секции профиля рендерятся только для своего профиля (`isOwnProfile`), без props. `ThemeProfileSection` регистрируется в `main.ts:232–235`.
- `Core/UI/Component/Theme/ThemeProfileSection.vue` (267 строк): сетка тем по умолчанию (154–163), сброс default (165–175), список «Мои темы» (182–194), DEV-галерея (196–208); `selectTheme` (36–47), `resetDefault` (49–56), `retryLoad` (58–63) применяют тему напрямую.
- `CardTablePage` и `GameSessionPage` рендерятся вне `AppShell` (session-маршруты в `router/index.ts:14–15`), поэтому топбара и быстрого меню там нет.
- У `Cards/CardTable/**` есть собственные локальные `--v-theme-*`-переопределения в `<style>` (например, `CardTableShell.vue:417–421, 502–504`, `CardTableActionBar.vue:263–264, 285–287`). Они маскируют глобальную тему в этих островах; это не баг резолвера и не повод менять стол в этом шаге.

---

## 4. Реестр страниц

### 4.1 Входные данные и DTO

```ts
// Dto/Theme/PageRouteRecord.ts
export interface PageRouteRecord {
  name?: string | symbol | null;
  path: string;
  meta?: { title?: unknown };
  redirect?: unknown;
}
```

`RouteRecordNormalized` структурно совместим с `PageRouteRecord`, поэтому `main.ts` передаёт `router.getRoutes()` без адаптера. Реестр:

- пропускает записи без строкового `name`, с `redirect` и с пустым `path`;
- считает одну запись на имя; дубликат имени логируется и игнорируется (в DEV `assertUniqueRoutes` уже предупреждает);
- внутри группы сортирует страницы по подписи (`localeCompare('ru')`), чтобы порядок не зависел от порядка выдачи `router.getRoutes()`; группы идут в порядке `PAGE_THEME_GROUPS`.

### 4.2 Файлы

```text
Core/UI/
├── Constant/Theme/Page/
│   ├── BUILTIN_PAGE_THEME_DEFAULTS.ts   // { CardTable: 'orkhan' }
│   ├── PAGE_GROUP_RULES.ts              // упорядоченные префиксы пути
│   ├── PAGE_KEY_PATTERN.ts              // /^[A-Za-z][A-Za-z0-9]*$/
│   ├── PAGE_THEME_GROUPS.ts             // порядок и подписи групп
│   └── PAGE_TITLE_EXCEPTIONS.ts         // 13 подписей без meta.title
├── Dto/Theme/
│   ├── PageRouteRecord.ts
│   ├── PageThemeEntry.ts               // { key, title, group, path }
│   ├── PageThemeAssignment.ts          // { pageKey, pageTitle, themeRef: string | null, builtInThemeRef: string | null }
│   ├── PageThemeAssignmentGroup.ts     // { group, title, assignments }
│   └── ThemePageState.ts               // { pageThemes, defaultThemeRef }
├── Enum/Theme/PageThemeGroup.ts         // string-literal union
├── Service/Theme/PageThemeRegistry.ts
└── Service/Instance/pageThemeRegistry.ts
```

`PageThemeRegistry` не импортирует Vue, store или router: на вход только `PageRouteRecord[]`, на выходе plain-данные. Публичные методы: `register(records)`, `find(pageKey): PageThemeEntry | undefined`, `list()`, `groupAssignments(assignments)`, `clear()` (для тестов).

### 4.3 Подпись страницы

```text
title(record) =
  непустой и не пробельный record.meta.title
  ?? PAGE_TITLE_EXCEPTIONS[record.name]
  ?? record.name          // fallback с console.warn: тест требует, чтобы он не срабатывал
```

Исключения (13):

| route.name | Подпись |
|---|---|
| `Admin` | Администрирование |
| `Files` | Файлы |
| `Groups` | Группы пользователей |
| `Keywords` | Признаки |
| `Logs` | Журнал |
| `Mechanics` | Механики |
| `NotificationTemplates` | Шаблоны уведомлений |
| `RuleDetail` | Правило |
| `SpaceDetail` | Пространство |
| `SpaceLanding` | Старт пространства |
| `Spaces` | Пространства |
| `Standees` | Модельки |
| `Users` | Пользователи |

Правила:

- `meta.title` имеет приоритет над исключением; исключение для страницы с собственным `title` запрещено тестом.
- `crumb` не используется как источник подписи: он может зависеть от store и параметров, а реестр статичен.
- Подпись обрезается по краям; пустая строка равна отсутствию.

### 4.4 Группы

`PageThemeGroup` — string-literal union: `home`, `auth`, `games`, `characters`, `bestiary`, `lore`, `maps`, `scenes`, `standees`, `rules`, `spaces`, `cards`, `messages`, `users`, `admin`, `system`, `other`, `unknown`.

`PAGE_THEME_GROUPS` задаёт порядок отображения и подписи: Главная, Вход и регистрация, Игры, Персонажи, Бестиарий, Кодекс, Карты мира, Локации, Модельки, Правила, Пространства правил, Карты, Сообщения, Пользователи, Администрирование, Служебные страницы, Прочее, Страницы вне реестра.

`PAGE_GROUP_RULES` (первое совпадение выигрывает; правило совпадает при `path === prefix` или `path.startsWith(prefix + '/')`, для `'/'` — только точное равенство):

| Префикс | Группа |
|---|---|
| `/admin/card-rulesets`, `/admin/card-guide` | `cards` |
| `/admin/notification-templates` | `messages` |
| `/admin/groups` | `users` |
| `/admin/keywords`, `/admin/mechanics` | `rules` |
| `/admin/standees` | `standees` |
| `/admin` | `admin` |
| `/cards` | `cards` |
| `/games` | `games` |
| `/characters` | `characters` |
| `/bestiary` | `bestiary` |
| `/lore` | `lore` |
| `/maps` | `maps` |
| `/scenes-fx-lab` | `scenes` |
| `/scenes` | `scenes` |
| `/standees` | `standees` |
| `/spaces`, `/space` | `spaces` |
| `/messenger`, `/notes`, `/notifications` | `messages` |
| `/users` | `users` |
| `/login`, `/register`, `/forgot-password`, `/reset-password` | `auth` |
| `/404` | `system` |
| `/` (точное) | `home` |
| — (нет совпадения) | `other` |

Частные admin-префиксы стоят раньше `/admin`, чтобы доменная страница не попадала в «Администрирование» только из-за хоста. Правила `/rules` нет: `RuleNew`/`RuleDetail`/`RuleEdit` живут под `/space/:code/:ctx/rules/...` и попадают в `spaces`; отдельная префиксная запись не матчила бы ни одной страницы. Если появится новый раздел, он попадёт в `other`; тест «нет страниц в other» это поймает.

### 4.5 Поведение на краях

- **Безымянный маршрут** (`route.name === undefined`): в реестре записи нет; в резолвере пропускаются уровни 1 и 3 (§5.5); меню текущей страницы скрыто.
- **Redirect-запись** (`NotFoundCatchAll`): в реестр не входит, потому что конечная навигация получает имя цели. Fallback на `undefined` всё равно остаётся защитой.
- **Символьное имя**: пропускается; ключ API обязан быть строкой.
- **Дубликат имени**: остаётся первая запись, предупреждение в консоль.
- **Страница из старого `pageThemes`, которой больше нет в реестре**: показывается в группе `unknown` с подписью-ключом и доступным сбросом; так её можно убрать из аккаунта, а не потерять молча.
- **Ключ страницы не по формату бэкенда** (`PAGE_KEY_PATTERN`): тест по всем именам маршрутов падает раньше, чем пользователь получит ошибку `INVALID_PARAMS`.

### 4.6 Параметризованные маршруты: одна тема на все экземпляры

Все страницы делят тему на все значения `params` и вкладки. Это ожидаемо: ключ назначения — `route.name`.

| Модуль | Страницы с параметрами |
|---|---|
| Cards | `CardDeck`, `CardSet`, `CardDefinition`, `CardDefinitionNew`, `CardTable`, `CardRulesetEdit` |
| Roleplay/Game | `GameDetail` (`:tab?` — все вкладки), `GameEdit`, `GameSceneDetail`, `GameSceneEditor`, `GameCharacterNew`, `NpcDetail`, `NpcEdit`, `GameSession` |
| Roleplay/Character | `CharacterDetail`, `CharacterEdit`, `CharacterMigrate` |
| Roleplay/Bestiary | `BestiaryPack` |
| Roleplay/Lore | `LoreWorld`, `LoreWorldSettings`, `LoreArticle`, `LoreArticleNew`, `LoreArticleEdit` |
| Roleplay/Map | `MapDetail`, `MapLibrary` |
| Roleplay/Rule | `RuleNew` (наследует `:code`/`:ctx` пространства), `RuleDetail`, `RuleEdit` |
| Roleplay/Scene | `SceneDetail`, `SceneEditor` |
| Roleplay/RuleSpace | `SpaceLanding`, `SpaceDetail`, `SpaceSections`, `SpaceSettings` |
| Roleplay/Standee | `StandeeEdit` |
| Roleplay/Mechanic | `MechanicEdit` |
| Core/User | `UserProfile`, `UserEdit`, `GroupDetail`, `GroupEdit` |
| Roleplay/Keyword | `KeywordEdit` |
| Messages/Notifications | `TemplateEdit` |

Итого 42 страницы. Per-instance-тем нет и не появится без изменения канона и формата `page_key` (бэкенд допускает только буквы и цифры).

---

## 5. Сервис разрешения темы

### 5.1 Четыре уровня

```text
resolveTheme(routeName, sources):
  1. userPageThemes[routeName]        // явное переопределение страницы
  2. userDefaultRef                  // тема пользователя по умолчанию
  3. builtInPageDefaults[routeName]   // CardTable -> orkhan
  4. globalDefaultRef                // fairy
```

`ThemeResolver` уже реализует эту функцию (21 строка) и остаётся чистым: никакого router, store или Vuetify. Шаг 7 даёт ему настоящие источники и полную матрицу тестов.

### 5.2 `ThemePageState` и `applyForRoute`

```ts
// Dto/Theme/ThemePageState.ts
export interface ThemePageState {
  pageThemes: Readonly<Record<string, string>>;
  defaultThemeRef: string | null;
}

// ThemeManager
applyForRoute(theme: ThemeApplyPort, routeName?: string, pageState?: ThemePageState): void;
```

Сборка источников в менеджере:

- `pageState` передан → `userPageThemes = pageState.pageThemes`, `userDefaultRef = pageState.defaultThemeRef`;
- `pageState` не передан → читается кэш `last-active` scope:
  - `pageThemes` из записи или `{}`;
  - `defaultThemeRef`, если поле есть (включая `null`), иначе `activeRef` (legacy/гость);
- `builtInPageDefaults = BUILTIN_PAGE_THEME_DEFAULTS`, `globalDefaultRef = GLOBAL_DEFAULT_THEME_REF`;
- результат резолвера нормализуется существующим `applyTheme`.

`ThemePageState` структурно совпадает с подмножеством `ThemeAccountState`, поэтому store может отдать его одним computed-объектом.

### 5.3 Неизвестные и битые ссылки

Перед резолвером:

- `pageThemes`: запись остаётся только при валидном ключе (`PAGE_KEY_PATTERN`) и `themeRegistry.has(themeRef)`;
- `defaultThemeRef`: `null`, если ref пуст или неизвестен.

Следствия:

- `CardTable: 'user-99'` (тема удалена) не блокирует уровень 3 → применяется `orkhan` (или default пользователя).
- `defaultThemeRef: 'user-99'` не блокирует уровень 3/4.
- Опоздавшая ссылка на удалённую тему не подставляется в CSS (канон §9.4).
- Нормализация `applyTheme` (`registry.has ? ref : fairy`) остаётся последней защитой для глобального дефолта и битых входов.

### 5.4 Применение на навигации и синхронизации

```ts
// main.ts (порядок важен: stores объявлены до регистрации afterEach)
const auth = useAuthStore();
const themeStore = useThemeStore();

function currentRouteName(): string | undefined {
  const name = router.currentRoute.value.name;
  return typeof name === 'string' ? name : undefined;
}

function applyRouteTheme(routeName?: string): void {
  const pageState = themeStore.isAccountLoaded
    ? { pageThemes: themeStore.pageThemes, defaultThemeRef: themeStore.defaultThemeRef }
    : undefined;
  themeManager.applyForRoute(vuetify.theme, routeName, pageState);
}

router.afterEach((to) => applyRouteTheme(typeof to.name === 'string' ? to.name : undefined));
```

- `syncThemeWithAccount` после успешного `loadAccount` вызывает `applyRouteTheme(currentRouteName())`, а не `applyTheme(resolvedDefaultRef)`.
- Ветка logout/guest: `clearAccount()` → `applyInitial()` → `applyRouteTheme(currentRouteName())`.
- `watch` по `[auth.userId, auth.isGuest]` остаётся триггером синхронизации.
- `applyInitial` по-прежнему применяет `activeRef` для раннего фона; следующий `afterEach`/`applyRouteTheme` уточняет тему маршрута.
- `router.afterEach` не пишет кэш на каждой навигации: кэш меняют только явные действия (store/selectTheme).

### 5.5 `route.name === undefined`

Резолвер пропускает уровни 1 и 3: применяется default пользователя (или гостевой `activeRef`), иначе глобальный `fairy`. Исключение `CardTable` сюда не применяется. Практически все навигации приходят с именем (redirect разрешается до `afterEach`), поэтому путь в основном защитный; он покрывается unit-тестами.

### 5.6 `CardTable`

- Без default пользователя: `CardTable` → `orkhan` (уровень 3).
- С default пользователя: `CardTable` → default (уровень 2 сильнее уровня 3).
- Явное переопределение `CardTable` → выбранная тема (уровень 1).
- Сброс переопределения возвращает к default, а без default — к `orkhan`.
- Локальные `--v-theme-*`-переопределения самого стола не меняются и могут маскировать глобальную тему; это вне шага.

---

## 6. Кэш

### 6.1 Формат

```ts
// Dto/Theme/ThemeCacheEntry.ts (расширение)
export interface ThemeCacheEntry {
  compilerVersion: number;
  activeRef: string;
  background: string;
  themes?: ThemeCacheTheme[];
  /** Тема пользователя по умолчанию; null — явное «default нет». */
  defaultThemeRef?: string | null;
  /** Снимок назначений страниц: route.name -> themeRef. */
  pageThemes?: Record<string, string>;
}
```

`COMPILER_VERSION` не растёт: формулы деривации не менялись, новые поля необязательны и старые записи валидны.

### 6.2 Валидация `ThemeStorage`

- `defaultThemeRef`: `undefined` | `null` | строка по `^[a-z0-9-]+$`, не из `RESERVED_THEME_REFS`.
- `pageThemes`: `undefined` | plain-объект, где ключ по `PAGE_KEY_PATTERN`, значение — та же валидная строка ref.
- Невалидная форма любого из полей → вся запись кэша отбрасывается (`read` → `null`), как для `themes`: кэш не критичен, лучше чистый старт.
- Формат ref проверяется, но существование темы в снимке `themes`/реестре встроенных — нет: ссылка может быть на тему, удалённую на другом устройстве; резолвер отбросит её по §5.3.

### 6.3 Кто пишет и читает

- `ThemeStorage.write`/`parseEntry`: добавляют новые поля в JSON и разбор.
- `ThemeManager.selectTheme`: сохраняет прежние `themes`, `defaultThemeRef`, `pageThemes` (spread предыдущей записи, поверх которой пишутся `compilerVersion`/`activeRef`/`background`), иначе предпросмотр темы затирал бы снимок страниц.
- `Store/theme.persistCache`: пишет `defaultThemeRef` и `pageThemes`:
  - для scope `user-<id>` — всегда, включая `null` и `{}`;
  - для `guest` — не пишет `defaultThemeRef` (чтобы `activeRef` остался выбором гостя) и не пишет `pageThemes` (гость страницы не настраивает).
- `ThemeManager.applyForRoute`: читает новые поля по §5.2.
- `index.html` раннего фона не меняется: скрипт читает только `background` и `compilerVersion`.

### 6.4 Guest и legacy

- Гостевая запись: `activeRef` = последний выбор гостя; `defaultThemeRef` отсутствует; резолвер использует `activeRef` как уровень 2. Поведение гостя не регрессирует.
- Запись шага 6 без новых полей: `pageThemes = {}`, уровень 2 = `activeRef` до первого обновления кэша. После `loadAccount` запись перезаписывается полными полями.
- Аккаунтная запись с `defaultThemeRef: null`: fallback на `activeRef` **не** применяется. Это регрессионный тест на «стол покрасил весь сайт».
- Logout: кэш `user-<id>` остаётся на диске, `last-active` переходит на guest, применяется гостевая запись.

### 6.5 Почему поля нужны именно теперь

`pageThemes` в шаге 6 были мёртвым грузом: резолвер их не получал. Теперь:
- без `defaultThemeRef` нельзя отличить тему по умолчанию от последней явно выбранной (баг уровня 2);
- без `pageThemes` первый маршрут после перезагрузки покажет default до ответа `theme.getState` и перекрасится после — мигание ровно на той функции, которую делает шаг;
- оба поля маленькие (не больше числа маршрутов), а `compilerVersion` уже защищает от старого формата.

---

## 7. UI

### 7.1 Быстрый переключатель текущей страницы (топбар)

```text
Core/UI/Component/Theme/ThemePageMenu.vue
```

- `TopBar.vue` вычисляет `pageKey` из `useRoute()` и передаёт пропом; компонент не зависит от router.
- Подпись страницы и `aria-label` меню берутся из `pageThemeRegistry.find(pageKey)?.title ?? pageKey`: `TopBar` передаёт только `pageKey`, реестр остаётся единственным источником подписей.
- Кнопка-активатор: иконка `mdi-palette-outline`, `aria-label` вида «Тема страницы: Главная», рядом с уведомлениями.
- Меню:
  - заголовок с подписью страницы;
  - если аккаунт не загружен: подсказка «Войдите, чтобы настроить тему страницы» (для загрузки — `aria-live`);
  - список `store.availableThemes` с отметкой текущей темы; выбранная строка помечена иконкой и текстом, не только цветом;
  - пункт «Сбросить тему страницы» при наличии переопределения.
- Выбор: `store.setPageTheme(pageKey, ref)` (оптимистично) → сразу `applyForRoute(pageKey, pageState)`; при ошибке store откатывает, компонент повторно применяет и показывает локальную ошибку `role="alert"`.
- Сброс: `store.clearPageTheme(pageKey)` → `applyForRoute`.
- После `await` повторно применяется **текущий** `props.pageKey`, а не захваченный: если пользователь уже ушёл на другую страницу, резолв старой её не перекрасит (новый маршрут уже применён `afterEach`).
- `store.saving` блокирует повторные действия; `pageKey === undefined` скрывает меню.
- Для `CardTable`/`GameSession` меню нет (вне `AppShell`); их темы задаются через профиль/дефолт.

### 7.2 Список назначений в профиле

```text
Core/UI/Component/Theme/ThemePageOverrideList.vue
```

- Встраивается в `ThemeProfileSection` после «Мои темы», отделяется `v-divider`; заголовок «Темы страниц».
- Props: `pageThemes`, `availableThemes`, `saving`, `actionsDisabled`; эмиты: `set: [pageKey, themeRef]`, `clear: [pageKey]`. API не зовёт.
- Строки строятся `pageThemeRegistry.groupAssignments(pageThemes)`:
  - страницы с переопределением;
  - страницы со встроенным дефолтом (`CardTable`) даже без переопределения — иначе у стола вне `AppShell` не осталось бы пути к смене;
  - «вне реестра» для осиротевших ключей.
- Строка: подпись страницы, `v-select` (пункт «По умолчанию страницы» + темы), подпись «По умолчанию: Орхан» для встроенного дефолта, кнопка сброса с `aria-label` по названию страницы.
- Модель строки: `themeRef: string | null` (`null` = переопределения нет), в `v-select` показывается `themeRef ?? ''`. Пункт «По умолчанию страницы» кодируется пустой строкой, а не `null`: Vuetify не различает `null` и «ничего не выбрано», а резолвер и так трактует пустую строку как отсутствие назначения. Компонент переводит `''` в эмит `clear`.
- Смена значения `null`/`''` → `clear`, иначе → `set`. Недоступный ref остаётся видимым отдельным пунктом «<ref> (недоступна)», чтобы его можно было снять.
- Пустое состояние (если встроенных дефолтов когда-нибудь не станет): «Нет переопределений по страницам».
- `actionsDisabled` (аккаунт не загружен) отключает select и сброс; подсказка та же, что у остальных account-действий.

### 7.3 Повторное применение после изменений

`ThemeProfileSection` получает `useRoute()` и после каждого действия, меняющего участников резолва, вызывает `applyForRoute(currentRouteName, pageState)`:

- выбор темы по умолчанию и сброс default;
- `set`/`clear` переопределения страницы;
- успешный `retry` загрузки аккаунта;
- удаление пользовательской темы, которая могла быть default/страничной/активной.

Сетка «Тема по умолчанию» помечает только `store.defaultThemeRef`; `selectedRef` больше не склеивается как `defaultThemeRef ?? activeRef`. Если default не задан, ни одна карточка не выбрана, а активная тема показывается отдельной подписью «Сейчас на странице: <title>» из `activeTheme`. Так переопределение страницы не выглядит как тема по умолчанию.

Локальный предпросмотр (галерея, выбор темы без загруженного аккаунта) по-прежнему может применять тему напрямую через `applyTheme`; следующий резолв её уточнит.

### 7.4 Доступность

- Меню: кнопка с осмысленным `aria-label`, пункты — текстовые кнопки, отметка выбора дублируется текстом/иконкой; `VMenu` закрывается по Esc, фокус возвращается.
- Список: `v-select` с label (или `aria-label`), кнопки сброса с названием страницы, заголовки групп — реальные `h3`/`h4`.
- Ошибки — `role="alert"`, загрузка — `aria-live="polite"`.
- Только семантические токены в стилях: новых hex/rgb-литералов нет, `theme:ratchet` зелёный.

---

## 8. Тесты

| Файл | Что проверяется |
|---|---|
| `Core/UI/__tests__/Service/Theme/PageThemeRegistry.test.ts` | Реестр из полного memory-router: все именованные не-redirect записи покрыты, ключи уникальны, нет группы `other`; `meta.title` побеждает исключение, 13 исключений ровно для безымянных; `PAGE_KEY_PATTERN` по всем именам; `CardTable` есть и в группе `cards`; `SceneFxLab` в DEV в `scenes`; дубликат имени/символ/redirect/безымянная запись игнорируются; групповые правила для representative paths; `groupAssignments`: порядок групп, CardTable со встроенным дефолтом без переопределения, осиротевший ключ в `unknown`, сброс/очистка |
| `Core/UI/__tests__/Service/Theme/PageThemeMatrix.test.ts` | По фактическому реестру: для каждой страницы явное переопределение каждой темы набора побеждает default; набор = `BUILTIN_THEMES` + один синтетический `user-12` (не хардкод «пяти»); без переопределения побеждает default; без default — `builtInPageDefaults[key]` или `fairy`; `CardTable` — отдельно `orkhan`, default сильнее `orkhan`, сброс возвращает к `orkhan`; `routeName === undefined` пропускает 1/3; пустые строки не назначение |
| `Core/UI/__tests__/Service/Theme/ThemeManager.test.ts` (расширение) | `applyForRoute` с `pageState`: override страницы, default, встроенный дефолт; без `pageState`: `defaultThemeRef`/`pageThemes` из кэша; legacy-кэш без поля использует `activeRef`; аккаунтный кэш с `defaultThemeRef: null` **не** использует `activeRef`; `applyForRoute` не меняет кэш (`activeRef`/`defaultThemeRef`/`pageThemes` те же); неизвестные ref отбрасываются до резолва; `selectTheme` сохраняет новые поля кэша; повторное применение не вызывает `change` |
| `Core/UI/__tests__/Service/Theme/ThemeStorage.test.ts` (расширение) | Round-trip `defaultThemeRef` (строка/null) и `pageThemes`; старая запись без полей валидна; `system`/`dark`/битый ключ/битый ref → вся запись `null`; гостевая запись без поля читается с `activeRef`-семантикой (поле отсутствует); `write` отклоняет невалидные поля |
| `Core/UI/__tests__/Store/theme.test.ts` (расширение) | `setPageTheme`: оптимистичное обновление карты, вызов API с key/ref, запись кэша, откат и error при reject; `clearPageTheme`: то же; гонка по одному ключу — старый ответ не откатывает новый выбор; `deleteTheme` чистит `pageThemes` и кэш; `loadAccount` пишет `defaultThemeRef`/`pageThemes` в кэш; `persistCache` не кладёт default в guest; store не вызывает `applyForRoute`/`applyTheme` |
| `Core/UI/__tests__/Composables/useAppTheme.test.ts` (расширение) | `applyForRoute` передаёт маршрут и `pageState` в менеджер; без `pageState` применяется тема из кэша; существующие кейсы не меняются |
| `Core/UI/__tests__/Component/Theme/ThemePageMenu.test.ts` | Меню скрыто без `pageKey`; подпись страницы; список тем; выбор вызывает store-действие и применяет тему; сброс; подсказка и disabled при незагруженном аккаунте; ошибка откатывает; `saving` блокирует |
| `Core/UI/__tests__/Component/Theme/ThemePageOverrideList.test.ts` | Группировка строк, CardTable без переопределения, `set`/`clear`-эмиты, select «По умолчанию», недоступный ref, `actionsDisabled`/`saving`, подпись встроенного дефолта |
| `Core/UI/__tests__/Component/Theme/ThemeProfileSection.test.ts` (обновление) | Харнесс получает memory-router (нужен `useRoute`); после смены default/page-темы/retry/delete применяется резолв маршрута, а не выбранная тема напрямую; при переопределении страницы смена default не меняет активную тему; сетка помечает только `defaultThemeRef` (при `null` и активном переопределении ни одна карточка не выбрана, активная тема показана отдельной подписью); новые элементы списка и их гейты |

Правила: `beforeEach` каждого затронутого теста чистит `localStorage`, ставит `setActivePinia(createPinia())`, вызывает `resetRegisteredApis()`, `resetMockThemes()`, `themeManager.replaceUserThemes([])` и `pageThemeRegistry.clear()`; `afterEach` чистит `localStorage` и `vi.restoreAllMocks()`. Синглтоны при `isolate: false` обязаны сбрасываться явно.

Фикстура маршрутов одна на два теста реестра/матрицы: `__tests__/Service/Theme/pageRouteFixtures.ts` с одной экспортируемой функцией, которая собирает `createRouter({ history: createMemoryHistory(), routes: [...standaloneRoutes, ...sessionRoutes, ...cardsSessionRoutes, { path: '/', component: { render: () => null }, children: moduleChildren }] })` и отдаёт `router.getRoutes()`. `moduleChildren` относительные, поэтому их нельзя класть top-level: vue-router требует абсолютный путь у top-level записи. Заглушка оболочки — объект с `render`, без `template`, чтобы тесту не требовался runtime-компилятор Vue.

---

## 9. Порядок работ

«Зелёно» = команда этапа успешна, новых нарушений ратчета нет, ручной smoke затронутых экранов без регрессий. Dev-сервер запускает пользователь.

| # | Этап | Работа | Команда | Зелёный результат |
|---|---|---|---|---|
| 1 | Baseline | Ничего не менять: текущие тесты тем и ратчет | `cd draft-front_1.2ds && npx vitest run src/modules/Core/UI/__tests__/Service/Theme src/modules/Core/UI/__tests__/Store/theme.test.ts src/modules/Core/UI/__tests__/Component/Theme src/modules/Core/UI/__tests__/Composables/useAppTheme.test.ts && npm run theme:ratchet` | Все текущие тесты зелёные, числа записаны в отчёт |
| 2 | Реестр | §4: enum, DTO, константы, `PageThemeRegistry`, singleton, `registerPageThemeRoutes` в `init.ts`; фикстура маршрутов и тест реестра | `npx vitest run src/modules/Core/UI/__tests__/Service/Theme/PageThemeRegistry.test.ts && npx vue-tsc --noEmit` | Все страницы покрыты, групп `other` нет, исключения полные |
| 3 | Разрешение и кэш | §5 + §6.1–6.4: `ThemePageState`, `applyForRoute` с `pageState` и санитизацией, `applyForRoute` в `useAppTheme`, поля `ThemeCacheEntry`, чтение/запись/валидация `ThemeStorage`, сохранение полей в `selectTheme`, матрица | `npx vitest run src/modules/Core/UI/__tests__/Service/Theme/PageThemeMatrix.test.ts src/modules/Core/UI/__tests__/Service/Theme/ThemeResolver.test.ts src/modules/Core/UI/__tests__/Service/Theme/ThemeManager.test.ts src/modules/Core/UI/__tests__/Service/Theme/ThemeStorage.test.ts src/modules/Core/UI/__tests__/Composables/useAppTheme.test.ts && npx vue-tsc --noEmit` | Матрица зелёная; legacy/guest/null-семантика закреплена; кэш делает round-trip |
| 4 | Store и действия страниц | §6.3 `persistCache` + `Store/theme.ts`: запись новых полей кэша, `setPageTheme`/`clearPageTheme` с оптимистичным обновлением, откатом и защитой от гонок, согласованность `deleteTheme`/`loadAccount`/`clearAccount` | `npx vitest run src/modules/Core/UI/__tests__/Store/theme.test.ts src/modules/Core/UI/__tests__/Mock/mockThemes.test.ts && npx vue-tsc --noEmit` | Действия страниц, откат и гонки покрыты |
| 5 | Склейка | §5.4: порядок stores/afterEach в `main.ts`, `registerPageThemeRoutes`, повторный резолв после sync/logout | `npx vue-tsc --noEmit && npm run lint:check` | Приложение стартует, навигация/логин/логаут не ломают тему |
| 6 | UI | §7: `ThemePageMenu`, `ThemePageOverrideList`, встраивание в `TopBar`/`ThemeProfileSection`, тесты компонентов | `npx vitest run src/modules/Core/UI/__tests__/Component/Theme && npm run theme:ratchet && npx vue-tsc --noEmit && npm run lint:check && npm run format:check` | Компонентные тесты и ратчет зелёные; ручной smoke |
| 7 | Финальные проверки | §10 | см. §10 | Все полосы зелёные; полный прогон предложен пользователю |

После этапа 7 пользователю даётся инструкция ручной проверки (§10.2) и предложение запустить полный гейт.

---

## 10. Проверки

### 10.1 Команды

```bash
cd draft-front_1.2ds

npx vitest run \
  src/modules/Core/UI/__tests__/Service/Theme \
  src/modules/Core/UI/__tests__/Store/theme.test.ts \
  src/modules/Core/UI/__tests__/Component/Theme \
  src/modules/Core/UI/__tests__/Mock/mockThemes.test.ts \
  src/modules/Core/UI/__tests__/Composables/useAppTheme.test.ts

npm run theme:ratchet
npx vue-tsc --noEmit
npm run lint:check
npm run format:check
```

- Полный прогон `bash tools/test-full.sh` самостоятельно не запускается: после ручной проверки пользователю предлагается запуск.
- `composer docs-check`/`docs-map` не запускаются: doc-index занят параллельной сессией.
- Бэкенд-тесты не нужны: PHP-код и контракт не меняются.

### 10.2 Ручной прогон навигации

1. Войти, открыть профиль, задать тему по умолчанию (например, `gobus`). Пройти по 5–6 страницам: оболочка (топбар, сайдбар, меню, диалоги, телепорты) следует теме.
2. Открыть `CardTable`: без default — `orkhan`, с default — выбранный default. Сбросить default в профиле → стол снова `orkhan`.
3. В топбаре на `Home` поставить `shasui`: уйти и вернуться — `shasui`; перезагрузить страницу — тема не мигает на `fairy` дольше раннего фона.
4. В профиле найти переопределение `Home` и сбросить: страница возвращается к default/глобальной.
5. В списке профиля у `CardTable` поменять тему на `ice-kingdom`, открыть стол, вернуться и сбросить → тема по умолчанию (без default — `orkhan`).
6. Открыть два разных `CardSet` (или два профиля): тема одна на всех экземплярах.
7. Перейти на несуществующий URL → `NotFound`, тема как у обычной страницы.
8. Выйти: применяется гостевая тема, переопределения аккаунта не действуют; войти снова → тема и страницы восстанавливаются.
9. Проверить клавиатуру: меню топбара открывается, пункты фокусируются, Esc закрывает; select и кнопки сброса имеют доступные имена.

---

## 11. Риски

1. **Порядок `main.ts`.** `afterEach` регистрируется раньше, чем создаётся `themeStore`; обращение к store из колбэка до инициализации даст TDZ-ошибку. Митигация: объявить `auth`/`themeStore` до регистрации и покрыть старт ручным smoke.
2. **Двойное применение и гонки синхронизации.** `afterEach`, `watch` и `loadAccount` могут сработать подряд. Митигация: `applyTheme` идемпотентен (не вызывает `change` при том же ref), после sync применяется текущий маршрут, generation/abort шага 6 остаются.
3. **Кэш старого формата и устаревший кэш.** Legacy-поле `activeRef` может быть страничной темой (`orkhan`) и дать краткую вспышку до синхронизации; `pageThemes` на другом устройстве могут быть старее сервера. Митигация: fallback только при отсутствии `defaultThemeRef`, первая же запись аккаунта заменяет запись; тест на `defaultThemeRef: null` без fallback; после `getState` сервер всегда побеждает.
4. **Гость и default.** Если писать `defaultThemeRef: null` в гостевую запись, выбор гостя перестанет переживать навигацию. Митигация: для guest поле не пишется, `activeRef` остаётся уровнем 2; тест.
5. **Неизвестные ссылки в кэше/аккаунте.** Удалённая на другом устройстве тема может остаться в `pageThemes`. Митигация: санитизация по `ThemeRegistry.has` до резолвера, откат на уровень 3/4; тест.
6. **Реестр зависит от `router.getRoutes()`.** Динамически добавленный после старта маршрут не попадёт в реестр. Сейчас маршруты статичны; документируется как ограничение. `SceneFxLab` существует только в DEV — тест не должен хардкодить 87.
7. **Дубли имён маршрутов.** `assertUniqueRoutes` предупреждает, но не падает. Митигация: реестр оставляет первую запись и логирует; тест уникальности.
8. **Топбар как новая поверхность.** Меню может конфликтовать с мобильной шириной и чужими `#editor-actions`. Митигация: компактная иконка, ручной smoke, отсутствие изменений в слотах страниц.
9. **`CardTable` маскирует глобальную тему.** Локальные `--v-theme-*` в SFC стола не мигрируются в этом шаге; визуальная проверка не должна считать это дефектом резолвера.
10. **`CardTable`/`GameSession` без топбара.** Для стола путь смены темы остаётся через строку профиля; для `GameSession` доступен только default. Это ограничение зафиксировано в §7; расширение потребовало бы UI в session-оболочке.
11. **Тесты с синглтонами при `isolate: false`.** `pageThemeRegistry` и `themeManager` переживают файлы. Митигация: явный сброс в `beforeEach`, как для остальных синглтонов тем.
12. **Хрупкость компонентных тестов на стабах.** Новые Vuetify-компоненты (`v-menu`, `v-list`, `v-select`) требуют стабов или реального Vuetify по существующему паттерну. Митигация: минимум настоящего Vuetify там, где нужен порт темы.

---

## 12. Решения на пересмотр

1. **Класть ли в кэш `defaultThemeRef`/`pageThemes`.** План кладёт оба (потребитель появился); альтернатива — только `defaultThemeRef`, а страницы ждать `getState` (мигание). Если решено не расширять кэш, §6 и тесты сокращаются, а уровень 2 до синхронизации берётся из `activeRef`.
2. **Где быстрый переключатель: топбар или только профиль.** План выбирает топбар как ответ на открытый вопрос §7 (вопрос 2); если продукт решит иначе, компонент переносится в `ThemeProfileSection` без изменения сервисов, но теряет смысл «быстрой» смены с любой страницы.
3. **Строить реестр из router или из статической таблицы.** План выбирает router (нет дублирования); статическая таблица была бы проще для группировки по модулям, но расходилась бы с `routes.ts`.
4. **Показывать ли в профиле `CardTable` без переопределения.** План показывает (иначе у full-screen стола нет пути смены); альтернатива — оставить только реальные переопределения и зафиксировать ограничение.
5. **Считать ли тему гостя его default-ом.** План использует `activeRef` как уровень 2 для гостя; альтернатива — глобальный `fairy` после каждой навигации, что отменяет выбор гостя.
6. **Группировка по путям или явная карта модулей.** План выбирает пути; карта модулей точнее, но это второй источник истины о маршрутах.
7. **Уровень 2 против `CardTable -> orkhan`.** Это не выбор плана: канон §8 прямо ставит default пользователя выше встроенного дефолта страницы. Если продукт захочет «стол всегда ночной», меняется порядок уровней или строка в резолвере, но это правка канона.

---

## 13. Чеклист реализации

- [ ] `PageThemeGroup`, `PageRouteRecord`, `PageThemeEntry`, `PageThemeAssignment`, `PageThemeAssignmentGroup`, `ThemePageState`.
- [ ] `PAGE_THEME_GROUPS`, `PAGE_GROUP_RULES`, `PAGE_TITLE_EXCEPTIONS` (13), `BUILTIN_PAGE_THEME_DEFAULTS` (`CardTable -> orkhan`), `PAGE_KEY_PATTERN`; mapper и mock используют общий паттерн.
- [ ] `PageThemeRegistry` + `pageThemeRegistry`: регистрация из `router.getRoutes()`, подписи, группы, `find`/`list`/`groupAssignments`, `clear` для тестов; `registerPageThemeRoutes` в `Core/UI/init.ts`.
- [ ] `ThemeManager.applyForRoute(theme, routeName?, pageState?)`: источники из `pageState` или кэша, встроенные дефолты, глобальный дефолт, санитизация неизвестных ref; `selectTheme` сохраняет новые поля кэша.
- [ ] `ThemeCacheEntry.defaultThemeRef?/pageThemes?`; `ThemeStorage` пишет/читает/валидирует; guest не пишет default, аккаунт пишет `null` явно.
- [ ] `useAppTheme.applyForRoute`.
- [ ] Store: `setPageTheme`/`clearPageTheme` с оптимистичным обновлением, откатом, per-key защитой от гонок, записью кэша; `persistCache` пишет новые поля; `deleteTheme`/`loadAccount`/`clearAccount` согласованы.
- [ ] `main.ts`: `registerPageThemeRoutes(router.getRoutes())`; stores до `afterEach`; `afterEach` передаёт `pageState` при загруженном аккаунте; после sync/logout применяется резолв текущего маршрута.
- [ ] `ThemePageMenu.vue` в `TopBar.vue`; `ThemePageOverrideList.vue` в `ThemeProfileSection.vue`; повторное применение после всех мутаций; доступные имена.
- [ ] Тесты §8 зелёные; `npm run theme:ratchet`, `npx vue-tsc --noEmit`, `npm run lint:check`, `npm run format:check`.
- [ ] `Cards/CardTable/**`, бэкенд, `ui-system.md`, doc-index, канон и роудмап не менялись.
