# План шага 6 — синхронизация тем с аккаунтом

**Статус:** ~СДЕЛАНО~ — шаг 6 роудмапа [`theme-roadmap.md`](theme-roadmap.md), 2026-12-21.

**Реализация:** ~VUE~.

**Опираться на:** ~VUE~, ~PHP~ — канон [`theme-system.md`](theme-system.md) (обязательно §7 модель темы, §8 разрешение, §9 хранение и API, §10 доставка), роудмап [`theme-roadmap.md`](theme-roadmap.md) (§0 решения, §2.4 хранение, шаг 6 в §3, §5 гейты, §6 риски), уже реализованный бэкенд `Core/Theme` и его план [`theme-plan-05-backend.md`](theme-plan-05-backend.md), планы движка [`theme-plan-02-engine.md`](theme-plan-02-engine.md) и переключателя [`theme-plan-04-builtin-themes.md`](theme-plan-04-builtin-themes.md), правила [`frontend-rules.md`](../../draft-front_1.2ds/frontend-rules.md) §2, §3, §5, §7, §8, архитектурный канон [`TR.md`](TR.md)/[`architecture.md`](architecture.md). ~НЕ ОСНОВА~ — `docs/specs/` без прямой ссылки; Vue-реализация карточного стола (вне скоупа роудмапа, отдельная сессия); текущий код `Cards/CardTable/**` как образец API/store.

Цель шага: подключить систему тем к аккаунту. Пользователь в профиле выбирает тему по умолчанию, создаёт, переименовывает и удаляет свои темы; выбор хранится на бэкенде `Core/Theme`, переживает перезагрузку и приходит на другое устройство. Локальный кэш остаётся для мгновенного старта: до `checkAuth()` берётся запись «последнего активного пользователя», после `checkAuth()` состояние сверяется с `theme.getState`.

---

## 1. Границы шага

| Входит | Не входит |
|---|---|
| Фронтовый API-клиент `IThemeApi`/`ThemeApi`, mock-API и DTO семи действий `theme.*` | Правки бэкенда `Core/Theme`: он уже реализован в шаге 5 и используется как контракт |
| Pinia-store тем аккаунта: `themes`, `defaultThemeRef`, `pageThemes`, загрузка, ошибки, мутации | Переопределения тем по страницам и их UI (шаг 7); `pageThemes` на этом шаге только читается в store |
| Кэш по пользователю: `guest` + `user-<id>`, ключ «последний активный пользователь», версия компилятора, поведение при logout и смене пользователя | Редактор палитры/seed пользовательской темы (шаг 8) |
| Синхронизация после `checkAuth()` и при смене актора, применение темы после синхронизации | Быстрый переключатель темы в топбаре и публикация/обмен темами (открытые вопросы роудмапа §7) |
| UI профиля: выбор темы по умолчанию, создание/переименование/удаление пользовательских тем, лимит 20, ошибки | `docs/tr/ui-system.md`, `doc-index`, канон и роудмап: их правит менеджер |
| Ранний фон в `index.html` из кэша (закрывает отложенный пункт плана шага 2) | Миграция `draft-front_1.2ds/src/modules/Cards/CardTable/**` |
| Тесты API, мока, mapper, кэша, store, компонентов профиля | Полный прогон `bash tools/test-full.sh` без подтверждения пользователя |

Отдельно:

- Рабочее дерево содержит чужие незакоммиченные изменения. Файлы, которые план предлагает менять, перед реализацией перечитываются: параллельная сессия могла их изменить.
- Dev-сервер фронтенда запускает пользователь; агент его не запускает и не трогает.
- `composer docs-map`/`docs-check` в шаге не запускаются: doc-index занят параллельной сессией.
- Тестовый MySQL (`127.0.0.1:3307`) поднимает пользователь/окружение; агент не запускает `up.sh`. Пропущенные MySQL-тесты не считаются зелёным гейтом.

---

## 2. Ключевые решения

1. **Фронтовая часть остаётся в логическом модуле `Core/UI/Theme`.** Канон §2.5 прямо перечисляет store назначений в `Core/UI/Theme`; нового корневого модуля `Core/Theme` на фронте нет. В `Core/UI` добавляются недостающие подпапки анатомии `Store/` и `Mock/` (правило `frontend-rules.md` §2 разрешает подпапки модуля; это осознанное расширение, а не новая структура).
2. **API повторяет существующий паттерн модуля: `Interface/IThemeApi` + реальный `Service/Theme/ThemeApi` + `Mock/mockThemeApi`.** Регистрация — через `ServiceLocator` функциями `registerThemeApi`/`getThemeApi` в `Core/UI/init.ts`; выбор mock/real — в `main.ts` (`registerApiLayer`), как у Notes/User/Auth. Прямой импорт реализации обходит подмену и запрещён.
3. **DTO повторяют JSON бэкенда шага 5.** Тема: `{id, ref, title, seeds, createdAt, updatedAt}`; состояние: `{themes, defaultThemeRef, pageThemes}`; `pageThemes` — `Record<string, string>`, а не список. Ключи входа: `title`, `seeds`, `themeId`, `themeRef`, `pageKey`.
4. **`ThemeCacheEntry` расширяется, а не заменяется.** К `compilerVersion`, `activeRef`, `background` добавляется необязательный `themes` (seed-снимки пользовательских тем). Это позволяет применить пользовательскую тему до `checkAuth()`, когда реестр ещё не получил её с сервера. `defaultThemeRef` в кэш **не пишется** до шага 7 (решение менеджера по §14.1): пока `pageThemes`/default не участвуют в разрешении из кэша, поле было бы мёртвым. Старые записи без нового поля остаются валидными; `compilerVersion` по-прежнему обязателен и проверяется. Это отменяет формулировку плана шага 2 (`theme-plan-02-engine.md` §5.3): «из кэша мгновенно применится только ранний фон, а сама тема — после `theme.getState`» — теперь из кэша применяются и тема (по seed-снимку), и ранний фон.
5. **Store владеет состоянием аккаунта и вызывает API, но не трогает Vuetify.** Применение темы остаётся на краях: `main.ts` (после синхронизации), компоненты профиля (`useAppTheme`), тесты (заглушка порта). Store возвращает/выставляет разрешённый ref, а не вызывает `theme.change`.
6. **Синхронизация запускается из `main.ts` после `router.isReady()` и по watch смены актора.** `router/index.ts` не меняется: `checkAuth()` живёт в его guard, но `Core/UI` не может импортировать `Core/Auth` (Core/UI не зависит от прикладных модулей), поэтому склейка auth → theme делается в composition root, как регистрация профильной секции.
7. **Logout: кэш пользователя сохраняется, но не применяется.** Store сбрасывает состояние аккаунта, `last-active` переводится на `guest`, применяется гостевая запись (или глобальный дефолт). Кэш `user-<id>` не удаляется; гостевая тема не сливается с аккаунтом.
8. **Реестр и менеджер получают массовую замену пользовательских тем и инвалидацию.** `ThemeRegistry.replaceUserThemes()` не трогает встроенные; `ThemeManager.invalidate()` сбрасывает и кэш компилятора, и отметку зарегистрированного Vuetify-определения, поэтому повторный вход с другими seed не оставит старую тему в `vuetify.theme.themes`.
9. **Оптимистично обновляется только тема по умолчанию.** `setDefaultTheme` применяется сразу, при ошибке откатывается к прежнему значению и прежней теме. Создание, переименование и удаление — пессимистично: сервер присваивает `id`, проверяет уникальность, лимит и владение, а удаление разрушительно.
10. **Создание темы без редактора палитры = клон активной темы.** Диалог спрашивает только название, seed берутся у текущей применённой темы (встроенной или пользовательской). Редактор seed — шаг 8; переименование идёт через `theme.update` с одним `title`.
11. **Лимит 20 подсказывается клиентом, но решает сервер.** Кнопка создания гаснет при 20 темах, текст ошибки `THEME_LIMIT` показывается пользователю. Лимита назначений по страницам на фронте нет.
12. **`pageThemes` читается и хранится, но не участвует в разрешении.** `ThemeResolver` на этом шаге по-прежнему получает пустую карту страниц: UI переопределений — шаг 7. Store отдаёт карту для будущего потребителя и сохраняет её в состоянии.
13. **Ошибки API типизируются кодом.** `ThemeApiError` несёт `code`, `message`, `details`; русские тексты для известных кодов лежат в `THEME_ERROR_MESSAGES`, presentation — в `ThemeErrorPresenter`. Технические английские сообщения бэкенда не показываются как есть.
14. **Ранний фон в `index.html` делается в этом шаге.** План шага 2 отложил его до шага 6; inline-скрипт читает только ключ записи, `background` и `compilerVersion` из кэша (seed/themes не разбирает), версия компилятора и ключи хранилища подставляются Vite-плагином при сборке. TS-компилятор в `index.html` не импортируется.
15. **Тесты не монтируют полный Vuetify без нужды.** API/mock/mapper/store проверяются без Vuetify; компонентные тесты профиля используют существующий паттерн со стабами Vuetify-компонентов и реальным `createVuetify` только там, где нужен порт темы.

---

## 3. Проверенные факты

### 3.1 Движок тем сейчас

- `Core/UI/Dto/Theme/ThemeCacheEntry.ts` (5 строк): `{ compilerVersion, activeRef, background }`. Больше в кэше ничего нет.
- `Core/UI/Service/Theme/ThemeStorage.ts` (134 строки): ключи `powerscale:theme:<scope>` и `powerscale:theme:last-active` (`THEME_STORAGE_KEYS`); scope — `guest` или `user-<n>`; `write`/`parseEntry` сверяют `compilerVersion` с `COMPILER_VERSION` и валидируют `activeRef` (`^[a-z0-9-]+$`, не `system`) и `background` (`#RRGGBB`); `readLastActiveScope()` отбрасывает всё, кроме `guest`/`user-<n>`; исключения localStorage не пробрасываются.
- `Core/UI/Enum/Theme/ThemeStorageScope.ts`: `'guest' | \`user-${number}\``.
- `Core/UI/Service/Theme/ThemeRegistry.ts` (66 строк): `register`, `remove` (встроенную не удаляет), `has`, `get`, `list`; массовой замены пользовательских тем нет.
- `Core/UI/Service/Theme/ThemeManager.ts` (130 строк): `getDefinition` с кэшем `Map<ref, ThemeDefinition>`; `applyTheme` регистрирует тему в порту при необходимости и вызывает `change`; `selectTheme(theme, ref, scope = 'guest')` пишет `{compilerVersion, activeRef, background}` и `last-active`; `applyInitial` читает `last-active`; `applyForRoute` собирает `ThemeResolutionSources` из кэша (`userPageThemes: {}`, `userDefaultRef: cached.activeRef`, `builtInPageDefaults: {}`).
- `Core/UI/Composables/useAppTheme.ts` (17 строк): `activeRef` из `theme.name`, `activeTheme` из реестра, `themes` из `themeManager.listThemes()`, `applyTheme(ref)` → `themeManager.selectTheme(theme, ref)`. `themes` — computed без реактивной зависимости от реестра: после регистрации пользовательских тем список сам не пересчитается.
- `Core/UI/init.ts` (36 строк): реестр меню и реэкспорт `useAppTheme`, `themeManager`; API тем не зарегистрирован.
- `Core/UI/Constant/Theme/Registry/BUILTIN_THEMES.ts` — пять тем канона; `GLOBAL_DEFAULT_THEME_REF = 'fairy'`; `RESERVED_THEME_REFS = ['system', 'light', 'dark']`.
- `COMPILER_VERSION = 2` с объяснением в `Core/UI/Constant/Theme/Compiler/COMPILER_VERSION.ts`.

### 3.2 Auth и порядок приложения

- `router/index.ts:25-43`: `authChecked = await auth.checkAuth()` выполняется один раз в первом `beforeEach`; затем `evaluateRouteAccess`. После logout повторный `checkAuth` не вызывается, `authChecked` не сбрасывается.
- `Core/Auth/Store/auth.ts:119-140`: `checkAuth` при `anon` спрашивает `getCurrentUser()`, ставит `guest` или `user`; при исключении оставляет `anon`. `userId` — computed (`user` → id, иначе `null`), `isGuest` — отдельный флаг.
- `Core/Auth/Store/auth.ts:104-117`: `logout` чистит сессию и `currentUserSessionService.clearCurrent()`; тема сейчас не трогается.
- `main.ts:258-271`: `app.use(vuetify)` → `themeManager.applyInitial` → `router.afterEach(applyForRoute)` → `app.use(router)` → `mount`. `ThemeProfileSection` регистрируется в `main.ts:226-229` через `registerProfileSection`.
- `Core/User/Page/UserProfilePage.vue:177-179`: секции профиля рендерятся только при `isOwnProfile`, без props; текущего пользователя в `Core/UI` секция не получает.

### 3.3 Паттерн API/mock/store

- `Core/Auth/init.ts:10-16` и `Core/User/init.ts:40-54`: `registerXxxApi`/`getXxxApi` поверх `serviceLocator`; реализации выбираются в `main.ts` по `VITE_API_MODE`.
- `Core/Auth/Service/AuthApi.ts` и `Messages/Notes/Service/NoteApi.ts`: класс с `Engine` в конструкторе, вызов `engine.runAction<T>(action, payload, signal)`, проверка `res.success`/`res.data`, ошибка `Error`/`UserApiError`.
- `Core/Engine/Dto/ActionResponse.ts`: `{ success, data, error? }`; `ActionError`: `{ code, message, details? }`.
- `Core/User/Service/UserApi.ts:77-82`: `requireData` бросает типизированный `UserApiError(code, message, details)`.
- `Mock/` у модулей: `mockNoteApi.ts` типизирован `INoteApi`, данные и поведение — в `mockNotes.ts`; `mockNotes` использует `getCurrentUserId()` из `Core/Auth/Mock/mockAuth`. Это допустимый межмодульный импорт мока.
- Pinia-стор теста: `setActivePinia(createPinia())` + `resetRegisteredApis()` + `registerXxxApi(stub)` (`Core/User/__tests__/Store/users.test.ts:11-14`).

### 3.4 Бэкенд-контракт (реализован в шаге 5)

- Маршруты `theme.getState`, `theme.create`, `theme.update`, `theme.delete`, `theme.setDefault`, `theme.setPageTheme`, `theme.clearPageTheme`, у всех `csrf: true` (`modules/Core/Theme/module.config.php:53-82`).
- Ответ темы (`ThemeViewAssembler::assemble`): `id`, `ref`, `title`, `seeds`, `createdAt`, `updatedAt` (unix int).
- Ответ состояния (`ThemeViewAssembler::assembleState`): `themes` (только пользовательские, `id ASC`), `defaultThemeRef`, `pageThemes` (JSON-объект, `page_key ASC`, пустая карта — `{}`).
- `theme.delete` → `{deleted: true, themeRef}`; `theme.setDefault` → `{defaultThemeRef}`; `theme.setPageTheme` → `{pageKey, themeRef}`; `theme.clearPageTheme` → `{pageKey, cleared: true}`.
- Коды ошибок: `AUTH_REQUIRED`, `INVALID_PARAMS`, `THEME_INVALID`, `THEME_DUPLICATE`, `THEME_NOT_FOUND`, `THEME_LIMIT`, `THEME_CONFLICT`, `CSRF`, `INTERNAL`. Сообщения бэкенда технические (`Theme is duplicate`, `Theme limit is reached`), поэтому фронт показывает свои тексты по коду.
- `user-<id>` — единственный формат пользовательской ссылки; встроенные ключи ограничены пятью; `page_key` — формат `route.name` (`^[A-Za-z][A-Za-z0-9]*$`).

### 3.5 Тестовая инфраструктура

- `vite.config.ts`: `globals: true`, `environment: 'jsdom'`, `isolate: false`, `setupFiles: ['./src/test/setup.ts']`; `src/test/setup.ts` делает `vi.resetModules()` перед файлом.
- Компонентные тесты тем уже монтируют `createApp` + `createVuetify`/стабы (`ThemeProfileSection.test.ts`, `ThemeGalleryDialog.test.ts`, `ThemeOptionCard.test.ts`); тесты store используют Pinia и ServiceLocator.
- `npm run theme:ratchet` проверяет сырые цвета; новый UI обязан использовать только `rgb(var(--v-theme-*))`/`rgba(var(--v-theme-*), alpha)`.

---

## 4. API-клиент и DTO

### 4.1 Файлы

```text
Core/UI/
├── Constant/Theme/
│   ├── Account/THEME_ACCOUNT_LIMITS.ts      // maxThemesPerUser = 20, titleMaxLength = 255
│   ├── Error/THEME_ERROR_MESSAGES.ts        // код → русский текст
│   └── Schema/SEED_KEYS.ts                  // общий белый список ключей seed
├── Dto/Theme/
│   ├── NewUserTheme.ts
│   ├── ThemeAccountState.ts
│   ├── ThemeApiError.ts
│   ├── ThemeCacheTheme.ts
│   ├── UserTheme.ts
│   └── UserThemePatch.ts
├── Interface/Theme/IThemeApi.ts
├── Service/Theme/ThemeApi.ts
├── Service/Theme/ThemeAccountMapper.ts
├── Service/Theme/ThemeSeedsValidator.ts
├── Service/Theme/ThemeErrorPresenter.ts
├── Service/Instance/themeAccountMapper.ts
├── Service/Instance/themeSeedsValidator.ts
└── Service/Instance/themeErrorPresenter.ts
```

`ThemeCacheEntry.ts` расширяется в §7. `init.ts` получает `registerThemeApi`/`getThemeApi`.

### 4.2 DTO

```ts
// Dto/Theme/UserTheme.ts
export interface UserTheme {
  id: number;
  ref: string; // 'user-<id>'
  title: string;
  seeds: ThemeSeeds;
  createdAt: number;
  updatedAt: number;
}

// Dto/Theme/ThemeAccountState.ts
export interface ThemeAccountState {
  themes: UserTheme[];
  defaultThemeRef: string | null;
  pageThemes: Record<string, string>;
}

// Dto/Theme/NewUserTheme.ts
export interface NewUserTheme {
  title: string;
  seeds: ThemeSeeds;
}

// Dto/Theme/UserThemePatch.ts
export interface UserThemePatch {
  title?: string;
  seeds?: ThemeSeeds;
}
```

`ThemeSeeds` переиспользуется существующий (`schemaVersion`, `mode`, `primary`, `surface`, `secondary?`, `tint?`); второй формы seed не вводится.

### 4.3 Интерфейс

```ts
// Interface/Theme/IThemeApi.ts
export interface IThemeApi {
  getState(signal?: AbortSignal): Promise<ThemeAccountState>;
  createTheme(data: NewUserTheme, signal?: AbortSignal): Promise<UserTheme>;
  updateTheme(themeId: number, patch: UserThemePatch, signal?: AbortSignal): Promise<UserTheme>;
  deleteTheme(themeId: number, signal?: AbortSignal): Promise<void>;
  setDefaultTheme(themeRef: string | null, signal?: AbortSignal): Promise<void>;
  setPageTheme(pageKey: string, themeRef: string, signal?: AbortSignal): Promise<void>;
  clearPageTheme(pageKey: string, signal?: AbortSignal): Promise<void>;
}
```

Имена доменные: `setDefaultTheme` одинаково называется в API и store; отдельного `setDefault` нет.

### 4.4 Реальный клиент

`ThemeApi implements IThemeApi`, конструктор `(engine: Engine)`; приватный `requireData<T>(response, fallback)` как в `UserApi`.

| Метод | Action | Payload | Используемый `data` |
|---|---|---|---|
| `getState` | `theme.getState` | — | `ThemeAccountState` |
| `createTheme` | `theme.create` | `{title, seeds}` | `UserTheme` |
| `updateTheme` | `theme.update` | `{themeId, ...patch}` (undefined-ключи не шлются) | `UserTheme` |
| `deleteTheme` | `theme.delete` | `{themeId}` | — (`{deleted, themeRef}` игнорируется) |
| `setDefaultTheme` | `theme.setDefault` | `{themeRef}` (ключ обязателен, значение может быть `null`) | — |
| `setPageTheme` | `theme.setPageTheme` | `{pageKey, themeRef}` | — |
| `clearPageTheme` | `theme.clearPageTheme` | `{pageKey}` | — |

Ошибка конверта → `ThemeApiError(code ?? 'INTERNAL', message, details)`; успех без данных там, где данные нужны, — тоже ошибка. `AbortSignal` пробрасывается во все вызовы.

### 4.5 Ошибки и тексты

`Dto/Theme/ThemeApiError.ts` повторяет `UserApiError`:

```ts
export class ThemeApiError extends Error {
  constructor(
    public readonly code: string,
    message: string,
    public readonly details?: unknown,
  ) {
    super(message);
    this.name = 'ThemeApiError';
  }
}
```

`Constant/Theme/Error/THEME_ERROR_MESSAGES.ts`:

| Код | Текст |
|---|---|
| `AUTH_REQUIRED` | «Нужно войти в аккаунт» |
| `INVALID_PARAMS` | «Некорректные параметры запроса» |
| `THEME_INVALID` | «Недопустимые данные темы» |
| `THEME_DUPLICATE` | «Тема с таким названием уже есть» |
| `THEME_NOT_FOUND` | «Тема не найдена» |
| `THEME_LIMIT` | «Достигнут лимит в 20 тем» |
| `THEME_CONFLICT` | «Не удалось сохранить изменения, попробуйте ещё раз» |
| `CSRF` | «Сессия устарела, обновите страницу» |
| `INTERNAL` | «Внутренняя ошибка сервера» |

`ThemeErrorPresenter.present(error: unknown): string` отдаёт наружу только русский текст: для `ThemeApiError` с известным кодом — значение из `THEME_ERROR_MESSAGES`; для неизвестного кода, сетевых и прочих ошибок — общий текст «Не удалось выполнить действие с темой». `Error.message` (в том числе английские сообщения бэкенда) не возвращается никогда. Store и диалоги используют один presenter, дублирования switch нет.

### 4.6 Нормализация ответа и seed

`ThemeSeedsValidator` проверяет форму seed без контраста: объект, белый список ключей `schemaVersion, mode, primary, surface, secondary?, tint?`, `schemaVersion === CURRENT_SEED_SCHEMA_VERSION`, `mode` из `light|dark`, обязательные и опциональные цвета `#RRGGBB` (hex принимается в любом регистре, `null` в опциональном ключе запрещён). Белый список ключей выносится в `Constant/Theme/Schema/SEED_KEYS.ts`; `ThemeCompiler` заменяет свой локальный `ALLOWED_SEED_KEYS` импортом этой константы, чтобы компилятор и валидатор не разошлись.

`ThemeAccountMapper`:

- `normalizeState(value: unknown): ThemeAccountState` — корень не plain object → `ThemeApiError('THEME_INVALID', …)`; `themes` не массив → та же ошибка. Темы: каждая проходит `normalizeTheme`, невалидные отбрасываются с `console.error` (одна битая тема не ломает весь аккаунт); после канонизации `ref` дубликаты `user-<id>` отбрасываются (остаётся первая запись, дубль логируется). `defaultThemeRef` остаётся, только если `null` или известная встроенная тема, либо `user-<id>` из полученного списка, иначе `null` с предупреждением; `pageThemes` не-объект → `{}` с предупреждением, ключ по формату `ThemePageKey`-эквивалента `^[A-Za-z][A-Za-z0-9]*$`, значение — известная/своя ссылка, иначе запись отбрасывается.
- `normalizeTheme(value: unknown): UserTheme` — `id` положительный int, `ref === 'user-' + id` (при расхождении ref ставится канонический, исходный логируется), непустой `title` 1..255 по code points (`[...title].length`, как `mb_strlen` на бэкенде), seed через валидатор, unix-времена числами. Невалидное → `ThemeApiError('THEME_INVALID', …)`.
- `toAppTheme(theme: UserTheme): AppTheme` — `{ref, title, builtIn: false, seeds}`.
- `toCacheTheme(theme: UserTheme): ThemeCacheTheme` — `{ref, title, seeds}`.

Валидация стоит на границе транспорта: `ThemeApi.getState` нормализует состояние, `createTheme`/`updateTheme` — одну тему. Mock уже типизирован интерфейсом, но использует тот же `ThemeSeedsValidator` на входе.

---

## 5. Mock API

```text
Core/UI/Mock/
├── mockThemeApi.ts   // IThemeApi поверх mockThemes
└── mockThemes.ts     // in-memory состояние, фикстуры, ошибки
```

`mockThemeApi: IThemeApi` повторяет паттерн `mockNoteApi`/`mockUserApi`.

### 5.1 Состояние

```ts
interface MockAccount {
  themes: UserTheme[];
  defaultThemeRef: string | null;
  pageThemes: Record<string, string>;
}
```

- `Map<number, MockAccount>` по `getCurrentUserId()` из `Core/Auth/Mock/mockAuth`; гостевой сессии мок не обслуживает (фронт не зовёт API для гостя). Импорт допустим: `Mock` — публичная точка межмодульного доступа (`frontend-rules.md` §2), а `mockAuth` не импортирует `Core/UI`, поэтому цикла нет.
- `nextThemeId` сквозной, id не переиспользуются.
- Фикстура: у пользователя 1 одна тема «Моя тема» (seed клона `gobus`), чтобы профиль демонстрировал переименование/удаление; `defaultThemeRef = null`.
- `resetMockThemes()` экспортируется для тестов и `beforeEach`; в приложении мок живёт до перезагрузки.

### 5.2 Поведение

| Операция | Правила |
|---|---|
| `getState` | возвращает только состояние текущего пользователя; `themes` и `pageThemes` отдаются копиями (`structuredClone`), вызывающий не мутирует состояние мока |
| `createTheme` | title trim, 1..255 по code points; уникальность в аккаунте → `THEME_DUPLICATE`; лимит 20 → `THEME_LIMIT`; seed через валидатор → `THEME_INVALID`; id++, `ref = user-<id>` |
| `updateTheme` | тема должна быть у текущего пользователя → иначе `THEME_NOT_FOUND`; пустой patch → `THEME_INVALID`; чужой id неотличим от несуществующего; дубль title → `THEME_DUPLICATE`; `updatedAt` обновляется |
| `deleteTheme` | владение; удаление темы, сброс `defaultThemeRef` при совпадении, удаление строк `pageThemes` с этой ссылкой |
| `setDefaultTheme` | `null` разрешён; встроенная должна быть из `BUILTIN_THEMES`; `user-<id>` — своя и существующая; иначе `THEME_INVALID`/`THEME_NOT_FOUND` |
| `setPageTheme` | `pageKey` по формату; `themeRef` по тем же правилам; upsert в карту |
| `clearPageTheme` | идемпотентно; невалидный ключ → `THEME_INVALID` |

Мок воспроизводит ошибки кодами `ThemeApiError`, а не строками: UI-обработка одинакова для mock и real.

---

## 6. Store

```text
Core/UI/Store/theme.ts     // useThemeStore, Pinia setup-store
```

### 6.1 Состояние и геттеры

```ts
const userThemes = ref<UserTheme[]>([]);
const defaultThemeRef = ref<string | null>(null);
const pageThemes = ref<Record<string, string>>({});
const scope = ref<ThemeStorageScope>('guest');
const accountUserId = ref<number | null>(null);
const isAccountLoaded = ref(false);
const loading = ref(false);
const saving = ref(false);
const error = ref<string | null>(null);

// Не реактивные поля: поколение загрузки и контроллер отмены.
let generation = 0;
let loadAbort: AbortController | null = null;

const userAppThemes = computed(() => userThemes.value.map((theme) => themeAccountMapper.toAppTheme(theme)));
const availableThemes = computed(() => [...BUILTIN_THEMES, ...userAppThemes.value]);
const resolvedDefaultRef = computed(() => defaultThemeRef.value ?? GLOBAL_DEFAULT_THEME_REF);
const canCreateTheme = computed(() => userThemes.value.length < THEME_ACCOUNT_LIMITS.maxThemesPerUser);
```

`availableThemes` реактивен от `userThemes`, поэтому не повторяет дефект вычисляемого `useAppTheme.themes` (§3.1). Порядок: пять встроенных, затем пользовательские по `id ASC`. Гейт account-действий — `isAccountLoaded`: `scope` сам по себе недостаточен, потому что не доказывает, что состояние аккаунта получено.

### 6.2 Загрузка после `checkAuth`

```text
loadAccount(userId):
  generation += 1; моё поколение = generation
  const controller = new AbortController()
  loadAbort?.abort(); loadAbort = controller
  accountUserId = userId
  isAccountLoaded = false
  loading = true; error = null
  state = await getThemeApi().getState(controller.signal)
  if поколение устарело → выйти (ничего не применять, loading/error не трогать)
  userThemes = state.themes
  defaultThemeRef = state.defaultThemeRef
  pageThemes = state.pageThemes
  themeManager.replaceUserThemes(state.themes.map(toAppTheme))
  scope = user-<userId>
  isAccountLoaded = true
  persistCache(resolvedDefaultRef.value, markLastActive = true)
  return true
  catch (e):
    if поколение устарело или e — AbortError → выйти без записи error/loading
    error = presenter.present(e)
    return false
  finally:
    if поколение === generation → loading = false
```

- Поколение и `AbortController` защищают от гонки «быстрый logout/login» и двух параллельных загрузок: `clearAccount` и новый `loadAccount` отменяют старую, а её reject не перетирает `error`/`loading` новой.
- `scope` переходит в `user-<id>` только после успешного `getState`; при ошибке остаётся прежним (обычно `guest`), `isAccountLoaded` остаётся `false`.
- При ошибке ничего не перезаписывается: остаётся тема из кэша, `last-active` не меняется, существующий снимок `user-<id>` не затирается пустым store. UI показывает ошибку и кнопку повтора (`retry()` использует `accountUserId`).
- После успеха вызывающий применяет `resolvedDefaultRef`.

### 6.3 Явные действия

| Действие | API | Обновление | Откат |
|---|---|---|---|
| `setDefaultTheme(ref: string \| null)` | `theme.setDefault` | оптимистично: `defaultThemeRef = ref`, кэш пишется сразу | при ошибке вернуть прежний default и прежний `activeRef` кэша, выставить error, пробросить ошибку |
| `createTheme(title, seeds)` | `theme.create` | пессимистично: добавить в `userThemes`, перерегистрировать, записать кэш | нет: сервер отказал — состояние не менялось |
| `renameTheme(id, title)` | `theme.update` | пессимистично: заменить тему в списке, перерегистрировать, записать кэш | нет |
| `deleteTheme(id)` | `theme.delete` | пессимистично: удалить тему, сбросить default при совпадении, убрать строки `pageThemes`, перерегистрировать, пересчитать `activeRef` кэша | нет |
| `clearAccount()` | — | `generation += 1`, `loadAbort?.abort()`, `loadAbort = null`, сброс полей (`loading = false` и т.д.), `scope = 'guest'`, `isAccountLoaded = false`, `themeManager.replaceUserThemes([])`, `last-active = guest` | кэш пользователя не удаляется |

`retry(): Promise<boolean>` вызывает `loadAccount(accountUserId)`; при `true` секция профиля применяет `resolvedDefaultRef`. Мутации аккаунта доступны только при `isAccountLoaded`; иначе UI работает как локальный выбор темы.

`persistCache(activeRef, markLastActive = false)` пишет `ThemeCacheEntry` (§7) в `scope`: `compilerVersion` из константы, `background` из `themeManager.getDefinition(activeRef).colors.background` (при ошибке — фон глобальной темы), `themes` из состояния. `defaultThemeRef` в кэш не пишется до шага 7 (§14.1). Если `activeRef` не передан, берётся текущий `activeRef` кэша, а при его отсутствии — `resolvedDefaultRef.value`: локальный предпросмотр галереи не затирается операцией CRUD.

`saving` выключает повторные мутации в UI; `setDefaultTheme` дополнительно сериализуется по последнему запросу (быстрые клики не откатывают более новый выбор).

### 6.4 Чего store не делает

- Не вызывает `theme.change`, не держит `ThemeApplyPort`, не импортирует Vuetify.
- Не импортирует `Core/Auth`/`Core/User`: `userId` приходит аргументом из `main.ts`, `scope` вычисляется здесь.
- Не разрешает тему страницы: `pageThemes` только хранится; резолвер получит её на шаге 7.
- Не переносит гостевые темы в аккаунт: при входе состояние аккаунта побеждает.

---

## 7. Кэш по пользователю и ранний фон

### 7.1 Формат записи

```ts
// Dto/Theme/ThemeCacheTheme.ts
export interface ThemeCacheTheme {
  ref: string; // 'user-<id>'
  title: string;
  seeds: ThemeSeeds;
}

// Dto/Theme/ThemeCacheEntry.ts (расширение)
export interface ThemeCacheEntry {
  compilerVersion: number;
  activeRef: string;
  background: string;
  themes?: ThemeCacheTheme[];
}
```

- Ключи остаются `powerscale:theme:<scope>` и `powerscale:theme:last-active`; формат scope не меняется.
- `themes` содержит только пользовательские темы (встроенные знает код). `defaultThemeRef` до шага 7 не хранится.
- Новое поле необязательно: запись шагов 2–4 без него читается как раньше.
- `compilerVersion` обязателен: запись с чужой версией отбрасывается целиком (§9.5 канона).

### 7.2 Валидация `ThemeStorage`

- `themes`: `undefined` или массив не длиннее `THEME_ACCOUNT_LIMITS.maxThemesPerUser` (20); элемент — `{ref: /^user-\d+$/, title: строка 1..255 по code points, seeds: валидный ThemeSeeds}`. Seed проверяется тем же `ThemeSeedsValidator` (локальный экземпляр без состояния), а не частичной формой: `schemaVersion`, `mode`, hex обязательных/опциональных цветов и белый список ключей. `ref` уникальны в массиве.
- Дубликат `ref`, больше 20 записей, битый seed или неверная форма `themes` → `read` возвращает `null` (битая запись не применяется), исключение не пробрасывается.
- `write` отклоняет запись с чужой `compilerVersion` и неверной формой, как сейчас.

### 7.3 Старт приложения

1. `app.use(vuetify)`.
2. `themeManager.applyInitial(vuetify.theme)`: читает `last-active`, затем запись scope; всегда вызывает `replaceUserThemes(cached?.themes ?? [])` (даже при пустом кэше), оборачивает регистрацию в try/catch: при ошибке логирует, очищает пользовательские темы и применяет `fairy`. Затем применяет `activeRef` (неизвестный → `fairy`). Пользовательская тема из кэша применяется до `checkAuth`.
3. `router.afterEach` применяет тему маршрута из кэша.
4. После `checkAuth()` (и `router.isReady()`) `main.ts` синхронизирует аккаунт: успех → применить `resolvedDefaultRef`; ошибка → оставить кэш и существующий снимок; гость/аноним → `clearAccount()` и `applyInitial` (гостевая запись).

Если кэша нет или версия компилятора устарела, шаг 2 применяет `fairy`; после синхронизации применяется серверная тема.

### 7.4 Logout и смена пользователя

- Logout (или `checkAuth` → аноним/гость): `clearAccount()` увеличивает поколение и абортит текущую загрузку, переводит `last-active` на `guest`, снимает пользовательские темы из реестра; затем применяется гостевая запись. Кэш `user-<id>` остаётся на диске.
- Вход: `loadAccount(userId)` пишет `last-active = user-<id>` только после успеха; старая запись другого пользователя не удаляется.
- Смена пользователя без промежуточного logout (в реальности всегда через logout) обрабатывается тем же `loadAccount` + поколением: старая загрузка отменяется, её результат не применяется.
- Гостевая тема не загружается в аккаунт и не перетирает его: после входа побеждает `getState`.

### 7.5 Ранний фон в `index.html`

Inline-скрипт в `<head>` без импортов:

```html
<script>
  (function () {
    try {
      var last = localStorage.getItem('__THEME_LAST_ACTIVE_KEY__') || 'guest';
      if (!/^(guest|user-\d+)$/.test(last)) last = 'guest';
      var raw = localStorage.getItem('__THEME_SCOPE_PREFIX__' + last);
      if (!raw) return;
      var entry = JSON.parse(raw);
      if (!entry || String(entry.compilerVersion) !== '__THEME_COMPILER_VERSION__') return;
      var background = entry.background;
      if (typeof background !== 'string' || !/^#[0-9a-fA-F]{6}$/.test(background)) return;
      document.documentElement.style.backgroundColor = background;
    } catch {
      /* кэш не критичен: без него стартует обычная тема */
    }
  })();
</script>
```

- Vite-плагин `transformIndexHtml` в `vite.config.ts` подставляет три плейсхолдера из TS-констант: `THEME_STORAGE_KEYS.lastActive`, `THEME_STORAGE_KEYS.scopePrefix` и `COMPILER_VERSION`. Версия подставляется внутрь строкового литерала, сравнение идёт через `String(...)`: незаменённый плейсхолдер просто не совпадёт (никакого `ReferenceError`), а ключи хранилища не дублируются в HTML руками.
- Невалидный `last-active` трактуется как `guest` — так же, как `ThemeStorage.readLastActiveScope()`: фон соответствует теме, которую применит менеджер.
- Скрипт читает только ключ записи, `background` и версию; `activeRef`, seed и прочее в `index.html` не разбираются.
- `document.documentElement` красится до монтирования Vue; `body`/`#app` наследуют фон Vuetify после старта.
- Проверка ручная: тёмная тема → перезагрузка без белой вспышки; смена `COMPILER_VERSION` → ранний фон не применяется; мусор в `last-active` → применяется гостевая запись.

---

## 8. Интеграция в приложение

### 8.1 `main.ts`

```ts
// импорт mock/real API
registerThemeApi(mockThemeApi);        // mock-ветка
registerThemeApi(new ThemeApi(engine)); // real-ветка

// после app.use(vuetify) и регистрации afterEach
const auth = useAuthStore();
const themeStore = useThemeStore();

async function syncThemeWithAccount(): Promise<void> {
  try {
    if (auth.userId !== null) {
      const loaded = await themeStore.loadAccount(auth.userId);
      if (loaded) themeManager.applyTheme(vuetify.theme, themeStore.resolvedDefaultRef);
      return;
    }
    themeStore.clearAccount();
    themeManager.applyInitial(vuetify.theme);
  } catch (error) {
    console.error('Не удалось синхронизировать тему с аккаунтом', error);
  }
}

void router.isReady().then(() => { void syncThemeWithAccount(); });
watch(() => [auth.userId, auth.isGuest] as const, () => { void syncThemeWithAccount(); });
```

- `router.isReady()` гарантирует, что первый `beforeEach` с `checkAuth()` уже завершился; вызов ставится **после** `app.use(router)` (до или после `app.mount`).
- `watch` ловит последующие login/logout/guestLogin.
- Здесь же остаётся существующий `window.__appTheme`; он работает с тем же `themeManager`.
- `router/index.ts` не меняется: это отдельный факт плана, а не забытый файл.

Почему не в router guard: `Core/UI` не может импортировать `Core/Auth`, а composition root — единственное место, где склеиваются прикладные модули и где уже регистрируется профильная секция (`frontend-rules.md` §2, плагинные точки).

### 8.2 `ThemeManager` и `ThemeRegistry`

`ThemeRegistry`:

```ts
replaceUserThemes(themes: readonly AppTheme[]): void;
```

- Удаляет все не-встроенные темы, затем регистрирует переданные; встроенные не трогает.
- Дубликат ref среди переданных — ошибка вызывающего кода; mapper гарантирует `user-<id>`.

`ThemeManager`:

```ts
invalidate(ref?: string): void;
replaceUserThemes(themes: readonly AppTheme[]): void;
```

- `invalidate(ref)` удаляет `ref` из кэша компилятора и из `registeredCompiled`; без аргумента чистит весь пользовательский набор.
- `replaceUserThemes` вызывает `registry.replaceUserThemes`, затем `invalidate()` без аргумента. Инвалидация всего набора, а не только «удалённых ∪ новых» ref: если тот же `user-<id>` остался, но seed изменился, ref не попал бы ни в одно множество, и `ensureRegistered` оставил бы старое Vuetify-определение. Тест обязан переиспользовать тот же `user-<id>` с новым seed.
- `ensureRegistered` для не-встроенной темы перезаписывает `theme.themes.value[ref]`, если определение в порту устарело (сравнение по объекту из кэша компилятора). Это закрывает случай «вошёл снова, а Vuetify помнит старые seed».
- `applyInitial` всегда вызывает `replaceUserThemes(cached?.themes ?? [])` в try/catch с откатом на `fairy` (§7.3), затем применяет `activeRef`.
- `selectTheme` при записи кэша сохраняет прежний `themes` того же scope (иначе переключение темы в профиле затирало бы снимок для раннего старта). Scope по умолчанию — текущий `readLastActiveScope()`, а не жёсткий `guest`: после входа предпросмотр пишется в пользовательскую запись.

### 8.3 `useAppTheme`

Сигнатура расширяется необязательным scope: `useAppTheme(theme: ThemeApplyPort = useTheme())` и `applyTheme(ref: string, scope?: ThemeStorageScope)`. Без scope `ThemeManager.selectTheme` пишет в текущий `readLastActiveScope()` (гость/галерея); профиль передаёт `store.scope`, чтобы выбор не уходил в гостевую запись, пока загрузка аккаунта не завершилась. `ThemeManager.selectTheme(theme, ref, scope?)` вычисляет цель как `scope ?? readLastActiveScope()`.

`useAppTheme.themes` остаётся списком реестра для галереи. Профиль берёт `availableThemes` из store, потому что реестр не реактивен.

### 8.4 Регистрация API и секции

- `Core/UI/init.ts`: `registerThemeApi(api: IThemeApi)` / `getThemeApi(): IThemeApi` поверх `serviceLocator` (`'Core.UI.Service.ThemeApi'`), без реэкспорта store.
- `main.ts`: mock/real регистрация в `registerApiLayer`, store и sync-код в `bootstrap`; существующая регистрация `ThemeProfileSection` сохраняется.
- Store импортируется напрямую внутри `Core/UI` и из `main.ts` (composition root); в `init.ts` не реэкспортируется, чтобы не получить цикл `init → store → init` из-за `getThemeApi`.

---

## 9. UI профиля

### 9.1 Компоненты

```text
Core/UI/Component/Theme/
├── ThemeProfileSection.vue   // хост: тема по умолчанию, статус синхронизации, «мои темы», DEV-галерея
├── ThemeOptionCard.vue       // существующая карточка + disabled
├── ThemeUserThemeList.vue    // список пользовательских тем с действиями
└── ThemeTitleDialog.vue      // создание/переименование: только название
```

- `ThemeProfileSection` — единственный владелец store-состояния; дочерние компоненты получают props и эмитят события, API не зовут.
- `ThemeTitleDialog` принимает `mode: 'create' | 'rename'`, `initialTitle`, `sourceTheme` (для превью seed при создании), `loading`, `error`; отдаёт `submit(title)`.
- `ThemeUserThemeList` принимает `themes: UserTheme[]` (а не `AppTheme[]`: действиям нужен `id`, парсить его из `ref` хрупко), `defaultRef`, `activeRef`, `maxReached`, `saving`; эмитит `select: [ref]`, `rename: [id, title]`, `delete: [id]`, `create`. Для отображения названия/режима/полосок список сам собирает `AppTheme` через `themeAccountMapper` или получает готовые поля из `UserTheme`.

### 9.2 Тема по умолчанию

- Сетка `ThemeOptionCard` по `store.availableThemes`; `selected = theme.ref === (store.defaultThemeRef ?? activeRef)`.
- Клик: `applyTheme(ref, store.scope)` (немедленно). Если `store.isAccountLoaded` → `await store.setDefaultTheme(ref)`, при ошибке `applyTheme(previousRef, store.scope)` и показ `ThemeErrorPresenter`-текста. Если аккаунт ещё не загружен или загрузка упала (guest, loading, error) → только локальное применение: API гостя не обслуживает, `scope` после неудачи не считается признаком загруженного аккаунта.
- Пока `store.saving` карточки `disabled`; повторный клик не создаёт гонку.
- Кнопка «Сбросить по умолчанию» показывается при `store.isAccountLoaded && store.defaultThemeRef !== null`: `setDefaultTheme(null)`, затем применяется `GLOBAL_DEFAULT_THEME_REF`.
- Подпись объясняет: тема хранится в аккаунте и доступна на других устройствах; при ошибке — «применено локально, не сохранено».

### 9.3 Мои темы

- Список только `userThemes` (не встроенные), у каждой: название, режим, seed-полоски, метка «по умолчанию», кнопки «Переименовать» и «Удалить» с `aria-label`, содержащим название.
- «Создать тему» открывает `ThemeTitleDialog` в режиме `create`; seed-источник — `themeRegistry.get(activeRef)?.seeds` (или `fairy`). После успеха тема появляется в списке и в реестре; default не меняется автоматически.
- Переименование: диалог с текущим названием; `store.renameTheme(id, title)` → `theme.update` с `{title}`; дубль показывается ошибкой поля.
- Удаление: подтверждающий `v-dialog` с названием и предупреждением, что тема будет снята со страниц и из default; `store.deleteTheme(id)`; если удалённая была активной/дефолтной, применяется `applyTheme(store.resolvedDefaultRef, store.scope)`.
- Создание/переименование/удаление доступны только при `store.isAccountLoaded`; иначе кнопки disabled с подсказкой.
- При 20 темах кнопка создания disabled и рядом текст лимита.
- Пустой список: «У вас пока нет своих тем».

### 9.4 Состояния и доступность

- `loading` и первый вход: `v-progress-circular` + `aria-live="polite"` текст «Загружаем темы аккаунта…»; список built-in остаётся доступным.
- `error`: `v-alert type="error"` с `role="alert"` и кнопкой «Повторить». Повтор: `const ok = await store.retry(); if (ok) applyTheme(store.resolvedDefaultRef, store.scope)` — успешная перезагрузка обязана применить тему, иначе кнопка лишь обновляет store. Account-действия (create/rename/delete/set default) остаются disabled, пока `isAccountLoaded === false`.
- Guest/не синхронизировано: работает только локальный выбор `applyTheme(ref, store.scope)`; account-блок показывает подсказку «Войдите, чтобы сохранить тему в аккаунте» и не показывает/не включает create/rename/delete/сброс default (защита на случай нестандартного хоста; на своём профиле секция и так скрыта гостем).
- Сетка — `role="group" aria-label="Тема по умолчанию"`; выбранное состояние дублируется текстом и иконкой (существующий `ThemeOptionCard`), не только цветом.
- Диалоги закрываются Esc/кнопкой (VDialog), фокус возвращается; кнопки имеют `type="button"`.

### 9.5 DEV-галерея

Не меняется по смыслу: `ThemeGalleryDialog` продолжает локальный предпросмотр через `useAppTheme`, не сохраняет default и доступна только в DEV. После шага 6 её предпросмотр пишется в текущий scope (пользовательский после входа), но серверный default не меняет.

---

## 10. Тесты

| Файл | Что проверяется |
|---|---|
| `Core/UI/__tests__/Service/Theme/ThemeApi.test.ts` | Семь методов: точное имя action, payload, `AbortSignal`, разворачивание `data`; `updateTheme` без undefined-ключей; `setDefaultTheme(null)` шлёт `{themeRef: null}`; ошибка конверта → `ThemeApiError` с code/message/details; успех без нужных данных → ошибка; `delete/setPage/clear` не требуют данных |
| `Core/UI/__tests__/Service/Theme/ThemeAccountMapper.test.ts` | Валидное состояние; битая тема отбрасывается, остальные живы; `ref` несовпадающий нормализуется, дубликаты `user-<id>` дедуплицируются; неизвестный built-in/user ref в default → null; невалидные `pageThemes` отбрасываются; `toAppTheme` даёт `builtIn: false`; `toCacheTheme` не теряет seed; корень не-объект и `themes` не-массив → `ThemeApiError('THEME_INVALID')` |
| `Core/UI/__tests__/Service/Theme/ThemeSeedsValidator.test.ts` | Все обязательные/опциональные ключи; лишний ключ; `mode` значения; hex верх/низ; `#fff`, `red`, число, `null` в опциональном; `schemaVersion` не 1; валидный минимальный seed |
| `Core/UI/__tests__/Mock/mockThemes.test.ts` | Изоляция по пользователю; create/rename/delete; default и page upsert/clear; удаление темы чистит default и страницы; дубль title; лимит 20; чужой id → `THEME_NOT_FOUND`; невалидный seed/pageKey/themeRef; `resetMockThemes` возвращает фикстуру |
| `Core/UI/__tests__/Service/Theme/ThemeStorage.test.ts` (расширение) | Старая запись без нового поля валидна; round-trip `themes`; битый ref/hex/seed → null; дубликат `ref` → null; 21 запись → null; чужая `compilerVersion` → null; запись без `themes` не ломает `last-active`; исключения storage |
| `Core/UI/__tests__/Service/Theme/ThemeRegistry.test.ts` (расширение) | `replaceUserThemes` удаляет прежние пользовательские, встроенные остаются; повторная замена идемпотентна; пустой список; дубликат в переданном списке — ошибка |
| `Core/UI/__tests__/Service/Theme/ThemeManager.test.ts` (расширение) | `invalidate` заставляет перекомпилировать; после замены seed **того же** `user-<id>` и `replaceUserThemes` Vuetify-определение перезаписывается; `applyInitial` применяет пользовательскую тему из `themes` кэша; битый/дублирующий cached seed → откат на fairy без падения; `selectTheme` сохраняет прежний `themes`; scope по умолчанию из `last-active` |
| `Core/UI/__tests__/Service/Theme/ThemeErrorPresenter.test.ts` | Известный код → русский текст; неизвестный код → общий текст; сетевая/обычная ошибка → общий текст; `Error.message` (английский) не возвращается |
| `Core/UI/__tests__/Store/theme.test.ts` | `loadAccount`: состояние, регистрация тем, запись кэша и `last-active`, реактивный `availableThemes`, `isAccountLoaded`; ошибка API → прежнее состояние, error, `last-active` и снимок не переписаны; `clearAccount` во время `getState` отменяет загрузку и не применяет её результат; reject старой загрузки не перетирает `error`/`loading` новой; `setDefaultTheme` оптимистичен и откатывается; `create/rename/delete` пессимистичны; delete чистит default/pageThemes и кэш; лимит/дубль пробрасываются с кодом; `clearAccount` не удаляет `user-<id>` кэш и ставит guest; `retry` возвращает `true` после успеха; `pageThemes` сохраняется, но резолвер не вызывается |
| `Core/UI/__tests__/Component/Theme/ThemeProfileSection.test.ts` (переписать) | Рендер built-in при пустом store; тема по умолчанию выбрана; клик применяет и зовёт `setDefaultTheme` при загруженном аккаунте; без `isAccountLoaded` клик только локальный, API не зовётся; ошибка `setDefaultTheme` откатывает карточку; список пользовательских тем, создание/переименование/удаление через диалоги; лимит; alert ошибки и retry применяет тему; disabled во время saving |
| `Core/UI/__tests__/Component/Theme/ThemeTitleDialog.test.ts` | Обязательное название, trim, max 255 по code points, ошибка сервера, режимы create/rename, Esc/отмена |
| `Core/UI/__tests__/Component/Theme/ThemeUserThemeList.test.ts` | Принимает `UserTheme[]`; список, метка default, disabled-действия, лимит, aria-label кнопок, эмиты `rename: [id, title]`/`delete: [id]`, пустое состояние |
| `Core/UI/__tests__/Composables/useAppTheme.test.ts` (расширение) | Выбор пишется в переданный scope и в `last-active` по умолчанию, а не всегда в guest; существующие кейсы не меняются |

Правила: `beforeEach` каждого теста делает `localStorage.clear()`, `setActivePinia(createPinia())`, `resetRegisteredApis()`, `resetMockThemes()` и `themeManager.replaceUserThemes([])`; `afterEach` чистит `localStorage` и `vi.restoreAllMocks()`. Store работает через глобальные синглтоны `themeManager`/`themeRegistry`/`themeStorage`, поэтому при `isolate: false` их состояние обязано сбрасываться явно, а не «считаться чистым».

---

## 11. Порядок работ

«Зелёно» после этапа = команда этапа завершилась успешно, новых нарушений ратчета нет, ручной smoke затронутых экранов не нашёл регрессий. Dev-сервер запускает пользователь.

| # | Этап | Работа | Команда | Зелёный результат |
|---|---|---|---|---|
| 1 | Baseline | Ничего не менять: зафиксировать текущие тесты тем и ратчет | `cd draft-front_1.2ds && npx vitest run src/modules/Core/UI/__tests__/Service/Theme src/modules/Core/UI/__tests__/Component/Theme src/modules/Core/UI/__tests__/Composables/useAppTheme.test.ts && npm run theme:ratchet` | Все текущие тесты зелёные, ратчет без изменений; числа записаны в отчёт |
| 2 | DTO + API + mock | §4–5: типы, `IThemeApi`, `ThemeApi`, mapper, валидатор seed, `mockThemeApi`/`mockThemes`, регистрация в `init.ts`/`main.ts` | `npx vitest run src/modules/Core/UI/__tests__/Service/Theme/ThemeApi.test.ts src/modules/Core/UI/__tests__/Service/Theme/ThemeAccountMapper.test.ts src/modules/Core/UI/__tests__/Service/Theme/ThemeSeedsValidator.test.ts src/modules/Core/UI/__tests__/Mock/mockThemes.test.ts && npx vue-tsc --noEmit` | Тесты API/mock/mapper зелёные; типы сходятся с JSON шага 5 |
| 3 | Кэш, старт и реестр | §7.1–7.4, §8.2: расширить `ThemeCacheEntry`/`ThemeCacheTheme`, валидация storage через `ThemeSeedsValidator`, безопасный `applyInitial`, сохранение прежнего `themes` в `selectTheme`, `ThemeRegistry.replaceUserThemes`, `ThemeManager.invalidate`/`replaceUserThemes` | `npx vitest run src/modules/Core/UI/__tests__/Service/Theme/ThemeStorage.test.ts src/modules/Core/UI/__tests__/Service/Theme/ThemeManager.test.ts src/modules/Core/UI/__tests__/Service/Theme/ThemeRegistry.test.ts && npx vue-tsc --noEmit` | Кэш читается/пишется, старая запись совместима, пользовательская тема применяется до auth, битый/дублирующий снимок не роняет bootstrap |
| 4 | Store | §6: `useThemeStore`, `loadAccount`/`clearAccount` с поколением и abort, `isAccountLoaded`, `setDefaultTheme`, CRUD, `retry` | `npx vitest run src/modules/Core/UI/__tests__/Store/theme.test.ts && npx vue-tsc --noEmit` | Store зелёный; гонки поколений, отмены и откаты покрыты |
| 5 | Склейка auth → theme | §8.1: sync после `router.isReady`, watch актора, logout; `useAppTheme` scope | `npx vue-tsc --noEmit && npm run lint:check` | Приложение стартует без ошибок; после логина/логаута тема переключается; ручная проверка reload |
| 6 | UI профиля | §9: секция, список тем, диалоги, disabled/ошибки/лимит, гейт `isAccountLoaded`, retry с применением | `npx vitest run src/modules/Core/UI/__tests__/Component/Theme && npm run theme:ratchet && npx vue-tsc --noEmit && npm run lint:check && npm run format:check` | Компонентные тесты и ратчет зелёные; ручной smoke профиля |
| 7 | Ранний фон | §7.5: inline-скрипт, Vite-плагин версии | `npx vue-tsc --noEmit` + ручная перезагрузка | Тёмная тема без белой вспышки; устаревшая версия фон не применяет |
| 8 | Финальные проверки | §12: весь набор тестов и полос | см. §12 | Все полосы зелёные; полный прогон предложен пользователю |

После этапа 8 пользователю даётся инструкция ручной проверки (логин → смена темы → reload → второе устройство/второй профиль браузера → logout) и предложение запустить полный гейт.

---

## 12. Проверки

```bash
cd draft-front_1.2ds

# тесты шага: API, mock, mapper, store, кэш, компоненты
npx vitest run \
  src/modules/Core/UI/__tests__/Service/Theme \
  src/modules/Core/UI/__tests__/Mock/mockThemes.test.ts \
  src/modules/Core/UI/__tests__/Store/theme.test.ts \
  src/modules/Core/UI/__tests__/Component/Theme \
  src/modules/Core/UI/__tests__/Composables/useAppTheme.test.ts

npm run theme:ratchet
npx vue-tsc --noEmit
npm run lint:check
npm run format:check
```

Бэкенд-контракт шага 5 (код не меняется):

```bash
cd www/mifrial
php vendor/bin/phpunit --no-coverage --testsuite theme
# MySQL-полоса при поднятом контейнере 127.0.0.1:3307:
php vendor/bin/phpunit --no-coverage -c phpunit-db.xml.dist --filter 'Theme'
```

- Не запускать два PHPUnit одновременно: общая БД `powerscale_test`.
- Пропущенные MySQL-тесты (нет контейнера) не считать зелёным гейтом; зафиксировать в отчёте.
- Полный прогон `bash tools/test-full.sh` самостоятельно не запускается: после ручной проверки пользователю предлагается запуск.
- `composer docs-check`/`docs-map` в шаге не запускаются: doc-index занят параллельной сессией.

---

## 13. Риски

1. **Гонка `checkAuth` и синхронизации.** `router.isReady()`-хук может выполниться позже первого рендера, а login/logout меняют актора асинхронно. Митигация: поколение загрузки + `AbortController`, идемпотентное `applyTheme`, сохранение кэша при ошибке; reject отменённой загрузки не пишет `error`/`loading`.
2. **Устаревший кэш побеждает сервер.** До `checkAuth` применяется снимок; при смене темы на другом устройстве возможна короткая вспышка старой темы. Митигация: после `getState` сервер всегда перезаписывает кэш; last-write-wins и косметические данные приняты каноном §9.2.
3. **Битые cached seed.** Валидация storage решает только форму; компилятор может отвергнуть контраст. Митигация: `ThemeManager.applyTheme` уже логирует и откатывает не-встроенную тему к `fairy`; запись с чужим `compilerVersion` отбрасывается.
4. **Откат оптимистичного default при быстрых кликах.** Митигация: `saving` блокирует карточки, последний запрос выигрывает; UI показывает ошибку.
5. **Рост localStorage.** До 20 тем с seed в записи пользователя. Митигация: компактные seed-JSON, `try/catch` на квоте (кэш не критичен), отсутствие другой копии состояния.
6. **Старые Vuetify-определения пользовательских тем.** `theme.themes.value` не чистится при удалении. Митигация: `invalidate` + перезапись определения в `ensureRegistered` по объекту компилятора; тест на повторный вход с изменённым seed.
7. **`pageThemes` прочитана, но не применена.** Пользователь может ожидать работу переопределения уже сейчас. Митигация: явная подпись/граница шага, store-геттер без UI; шаг 7.
8. **Расхождение mock и бэкенда.** Коды ошибок и правила владения могут разойтись. Митигация: мок типизирован `IThemeApi`, те же коды `ThemeApiError`, тесты парных сценариев; контракт владения задаёт PHP-тест шага 5.
9. **Секция профиля не знает auth.** Она рендерится только на своём профиле, но store может быть ещё не синхронизирован. Митигация: loading-состояние, гейт `isAccountLoaded` (наличие user-scope не доказывает загрузку), локальный выбор работает всегда, account-действия скрыты/disabled до успешной загрузки.
10. **Ранний фон и CSP/плейсхолдер.** Inline-скрипт может быть запрещён политикой или остаться с незаменённым плейсхолдером. Митигация: безопасный отказ, `try/catch`, только `background`, ручная проверка.
11. **Тесты компонентов на Vuetify-стабах хрупкие.** Митигация: существующий паттерн (`ThemeProfileSection.test.ts`), реальный Vuetify только там, где нужен `useTheme`.
12. **Параллельные сессии меняют `Core/UI/init.ts`, `main.ts`, `useAppTheme.ts`.** Митигация: перечитать перед правкой, не копировать номера строк из плана.

---

## 14. Решения на пересмотр

1. **Расширять ли `ThemeCacheEntry` seed-снимком тем** или ограничиться `activeRef`/`background` и применять пользовательскую тему только после `getState`. Решено менеджером: `themes`-снимки остаются (без них пользовательскую тему до `checkAuth` не применить), `defaultThemeRef` в кэш не пишется до шага 7 — мёртвое поле, пока default/pageThemes не участвуют в разрешении из кэша. Формулировка плана шага 2 об «из кэша только ранний фон» этим отменена (§2.4).
2. **Включать ли ранний фон в шаг 6** или отложить до шага 9. План включает: это отложенный пункт плана шага 2 и единственный потребитель `compilerVersion` кэша. Работа изолирована в `index.html` + `vite.config.ts` и откатывается без влияния на синхронизацию.
3. **Где запускать синхронизацию** — `main.ts` (план) или второй `router.beforeEach`/правка `router/index.ts`. План выбирает `main.ts`: composition root уже знает и auth, и Vuetify, а `router/index.ts` не должен обрастать UI-плагинами.
4. **Создание темы клоном активной** или формой из двух цветов. План выбирает клон: «без редактора палитры» означает отсутствие выбора seed, а редактор — шаг 8. Форма из двух цветов была бы наполовину редактором.
5. **Оптимистичный `setDefaultTheme`** или пессимистичный. План выбирает оптимистичный для одного скалярного значения с откатом; CRUD остаётся пессимистичным.
6. **Хранить ли `pageThemes` в кэше уже сейчас.** План не хранит: шаг 6 её не применяет, а формат кэша расширится на шаге 7 вместе с потребителем. Store держит её в памяти.

---

## 15. Чеклист реализации

- [ ] `IThemeApi` и семь методов реального клиента с action/payload по §4.4; `ThemeApiError` с кодом.
- [ ] `UserTheme`, `ThemeAccountState`, `NewUserTheme`, `UserThemePatch`, `ThemeCacheTheme`, расширенный `ThemeCacheEntry`.
- [ ] `ThemeAccountMapper`: нормализация состояния, `toAppTheme`, `toCacheTheme`; `ThemeSeedsValidator` с общим `SEED_KEYS`.
- [ ] `mockThemeApi`/`mockThemes` по §5 с `resetMockThemes`.
- [ ] `registerThemeApi`/`getThemeApi` в `Core/UI/init.ts`; регистрация mock/real в `main.ts`.
- [ ] `ThemeStorage` валидирует `themes` общим `ThemeSeedsValidator`, уникальность `ref` и лимит 20, остаётся совместимым со старыми записями; `compilerVersion` обязателен; `defaultThemeRef` в кэш не пишется.
- [ ] `ThemeRegistry.replaceUserThemes`; `ThemeManager.invalidate`/`replaceUserThemes` с инвалидацией всего пользовательского набора; `applyInitial` всегда регистрирует кэшированные темы в try/catch с откатом на `fairy`; `selectTheme` сохраняет прежний `themes` и пишет в текущий scope.
- [ ] `useThemeStore`: `loadAccount` с поколением и `AbortController`, `clearAccount` с инкрементом поколения и abort, `isAccountLoaded`, `setDefaultTheme`, `createTheme`, `renameTheme`, `deleteTheme`, `retry`, геттеры §6.1, `saving`; после неудачной загрузки снимок не перезаписывается.
- [ ] `main.ts`: sync после `router.isReady()`, watch `userId`/`isGuest`, logout-путь; `router/index.ts` не изменён.
- [ ] `ThemeProfileSection`: default-сетка, сброс default, список своих тем, создание/переименование/удаление, лимит, loading/error/retry с применением темы, гейт `isAccountLoaded`, disabled, доступные имена.
- [ ] `ThemeOptionCard` получил `disabled`; `ThemeTitleDialog`/`ThemeUserThemeList` созданы; список принимает `UserTheme[]` и эмитит `id` для rename/delete.
- [ ] `index.html` ранний фон + Vite-плагин версии компилятора; плейсхолдер безопасно не применяется без замены.
- [ ] Тесты §10 зелёные; `npm run theme:ratchet`, `npx vue-tsc --noEmit`, `npm run lint:check`, `npm run format:check`.
- [ ] Backend suite `theme` прогнан (или пропуски MySQL честно зафиксированы).
- [ ] `Cards/CardTable/**`, бэкенд, `ui-system.md`, doc-index, канон и роудмап не менялись.
