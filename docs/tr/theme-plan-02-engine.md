# План шага 2 — движок тем без визуальных изменений

**Статус:** ~СДЕЛАНО~ — шаг 2 роудмапа [`theme-roadmap.md`](theme-roadmap.md), 2026-12-20.

**Реализация:** ~VUE~.

**Опираться на:** ~VUE~ — фактическое состояние `draft-front_1.2ds` (Vuetify 3.12.11, тема-константа в `src/plugins/vuetify.ts`, единственный глобальный CSS `src/assets/global.css`, `main.ts` с обратным порядком router/vuetify) и канон шага 1 [`theme-system.md`](theme-system.md). ~НЕ ОСНОВА~ — `docs/specs/` без прямой ссылки; текущая Vue-реализация цветов карточного стола (вне скоупа роудмапа, отдельная сессия).

Цель шага: собрать в `Core/UI` движок тем — типы, закрытый набор токенов, реестр встроенных тем, компилятор seed → палитра, `useAppTheme`, localStorage-порт и параметрические тесты деривации/контраста, — и применить его на старте и на смене маршрута так, чтобы внешний вид по умолчанию не изменился. Переключение между двумя темами в DEV должно быть возможно, но UI-переключателя, новых тем и бэкенда в шаге нет.

---

## 1. Границы шага

| Входит | Не входит |
|---|---|
| Типы `ThemeSeeds` / `AppTheme` / кэша / `CompiledTheme`, `SemanticToken`, порты `ThemeApplyPort` и `ThemeStoragePort` | Миграция компонентов на семантические токены и CSS-override-слой focus-ring/теней (шаг 3) |
| Реестр встроенных тем `light`/`fairy` с целевыми seed и legacy-определения для визуальной эквивалентности | Пять авторских тем `fairy`/`shasui`/`ice-kingdom`/`gobus`/`orkhan` (шаг 4) |
| Компилятор деривации, WCAG-контраст, фиксированные семейства feedback | UI-переключатель темы и DEV-галерея предпросмотра (шаг 4) |
| `useAppTheme`, singleton-сервисы, localStorage-порт | Синхронизация с аккаунтом и бэкенд `Core/Theme` (шаги 5–6) |
| Порядок `main.ts`, `router.afterEach` | Ранний фон в `index.html` (шаг 6) |
| Параметрические тесты компилятора и контраста | Назначения тем по страницам (шаг 7) |
| DEV-переключатель через `window.__appTheme` с нормализацией ref | Редактор пользовательской темы (шаг 8) |
| | Карточный стол: `src/modules/Cards/CardTable/**` не меняется |

Отдельно: `draft-front_1.2ds/src/modules/Cards/CardTable/**` вне скоупа; dev-сервер пользователя уже запущен и агентом не трогается; `composer docs-map`/`docs-check` не запускаются (индексами управляет менеджер).

---

## 2. Ключевые решения

1. **Логический модуль `Core/UI/Theme` раскладывается по существующей анатомии `Core/UI`, без новой корневой папки.** Файлы живут в `Dto/Theme/`, `Enum/Theme/`, `Interface/Theme/`, `Constant/Theme/`, `Service/Theme/`, `Service/Instance/`, `Composables/useAppTheme.ts`, тесты — в `__tests__/`. Это соответствует правилам `frontend-rules.md` §2 (подпапки по домену внутри стандартных категорий) и тому, что `Core/UI` уже открыт целиком (`architecture.md:174`).
2. **В шаге 2 сохраняется визуальная эквивалентность текущим `light` и `fairy`.** `LEGACY_THEME_DEFINITIONS` переносятся из `src/plugins/vuetify.ts` без изменения значений и применяются до шага 4. `BUILTIN_THEMES` при этом содержит целевые канонические seed (`fairy` из [`theme-system.md` §4.3](theme-system.md), `light` — переходный), а не снимок legacy-цветов: реестр описывает будущую тему, а вид шага 2 задаёт legacy-определение. Причина legacy-слоя: до миграции компонентов (шаг 3) используются legacy-ключи `primaryLight`, `primaryDark`, `accent`; скомпилированная тема добавила бы новые `on-*`, изменила бы `--v-border-color` и могла бы изменить вид outlined-кнопок.
3. **`plugins/vuetify.ts` регистрирует эти определения при создании экземпляра Vuetify.** Иначе `createVuetify({ defaultTheme: 'fairy' })` без зарегистрированной `fairy` упадёт при install: `genCssVariables(current.value, …)` не проверяет `current` на `undefined` (Vuetify 3.12.11, `node_modules/vuetify/lib/composables/theme.js`). `defaultTheme` становится `GLOBAL_DEFAULT_THEME_REF = 'fairy'`.
4. **Порядок в `main.ts`: `app.use(vuetify)` → применить тему → `router.afterEach(...)` → `app.use(router)` → `app.mount`.** Vuetify раньше роутера; кэш читается после `app.use(vuetify)` и до монтирования, как требует канон §8.
5. **Кэш-порт сразу имеет области `guest` и `user-<id>`.** Шаг 2 пишет/читает только `guest`; подключение пользователя и `checkAuth()` — шаг 6. При logout шаг 6 сбрасывает `last-active` на `guest`. Запись кэша: `{ compilerVersion, activeRef, background }` (`background` пишется для раннего фона шага 6).
6. **Резолвер сразу четырёхуровневый, но в шаге 2 источники пустые.** Уровень 2 («тема пользователя по умолчанию») временно занимает cached active ref, уровень 1 и уровень 3 — пустые карты, уровень 4 — `fairy`. Так шаг 7 не переписывает логику, а только подаёт данные.
7. **Компилятор реализуется и тестируется полностью уже сейчас, но в рантайме шага 2 применяются только эквиваленты.** Параметрические тесты идут по seed-таблице [`theme-system.md` §4.3](theme-system.md) (пять тем) и граничным случаям, поэтому шаг 4 меняет лишь данные реестра, а не тесты.
8. **Переключение в DEV — `window.__appTheme` (`list`/`get`/`set`) только под `import.meta.env.DEV`, с нормализацией ref.** Неизвестный ref (включая `system` и `dark`) приводится к `fairy` до `change` и до записи в кэш. Выбор проходит через тот же `ThemeManager`, пишется в localStorage и переживает reload. UI-переключателя в шаге нет.
9. **Ранний фон в `index.html` отложен до шага 6.** В шаге 2 нет inline-скрипта и Vite-плагина версии; кэш и `compilerVersion` готовятся здесь, а потребитель фона появляется вместе с синхронизацией аккаунта. Это решение менеджера по ревизии.
10. **Контраст — WCAG 2.x (relative luminance), смеси — sRGB, сдвиги светлоты — HSL.** `on-*` выбирается по максимальному контрасту из двух тонированных кандидатов; если порог не достигнут, светлота детерминированно сдвигается к крайнему значению. Невалидная встроенная тема — ошибка сборки; невалидная пользовательская — диагностика и откат к глобальному дефолту.
11. **Один экспорт на файл, сервисы — классами, синглтоны — в `Service/Instance/`.** Это правило `frontend-rules.md` §2; `init.ts` при необходимости реэкспортирует узкие фасады.
12. **Доставка токенов разделена по канону §10.** Все обычные цвета идут через `colors`; `border` идёт и в `colors`, и в `variables['border-color']` с `border-opacity: 1`; `focus-ring` и `shadow-color` не становятся цветами Vuetify и доставляются через `variables['focus-ring-color']`/`variables['shadow-color']`. CSS-правила `:focus-visible` и теней — override-слой шага 3, в шаге 2 его нет.
13. **Канон §11.3 («`plugins/vuetify.ts` заменяется компилятором в шаге 2») уточняется, а не переписывается молча.** План: в шаге 2 плагин переходит на движок-эквивалент, компилятор включается в шаге 4. Уточнение вносится в канон отдельной правкой менеджера (в чеклисте).

---

## 3. Проверенные факты

### 3.1 Тема, плагин и точки применения

- `draft-front_1.2ds/src/plugins/vuetify.ts` (81 строка): `theme.defaultTheme: 'fairy'` (строка 16); две темы — `light` (18–39) и `fairy` (40–61), обе `dark: false`; ключи цветов: `primary`, `primaryLight`, `primaryDark`, `scrollbar`, `divider`, `scrim`, `secondary`, `accent`, `error`, `info`, `success`, `warning`, `background`, `surface`, `surface-variant`, `on-surface`, `on-surface-variant` (17 ключей; `on-primary`/`on-info` Vuetify генерирует сам); `defaults` для `VBtn`/`VTextField`/`VCard` (64–78). `vuetify/styles` импортируется из JS (строка 2), `<link>` в `index.html` нет.
- `draft-front_1.2ds/src/main.ts` (259 строк): асинхронный `bootstrap()`; текущий порядок — `app.use(router)` (254), `app.use(vuetify)` (255), `app.mount('#app')` (256). Регистрация модулей и API идёт до этого.
- `draft-front_1.2ds/src/router/index.ts` (45 строк): `createRouter` с `createWebHistory` (10–23); единственный guard `router.beforeEach` для доступа (27–43); `router.afterEach` нет.
- `draft-front_1.2ds/src/App.vue`: корень `<v-app>` (строка 24), внутри `<router-view />`; fallback ошибки использует `--v-theme-surface`.
- `draft-front_1.2ds/src/shell/AppShell.vue`: кода темы нет; оболочка (`TopBar`, `SideBar`, `ChatBar`, слайдеры) следует глобальной теме Vuetify.
- `draft-front_1.2ds/src/assets/global.css` (45 строк): `:root` с `--v-border-opacity: 0.12`, `--v-text-*-opacity`, `--v-scrim-opacity`, `--v-shadow-*-opacity` (1–8); Firefox `scrollbar-color` (11–15); `.v-btn--variant-outlined:hover` использует `--v-theme-primaryLight` (17–19); webkit-скроллбар (25–45). Override-правил для `:focus-visible` и теней нет.
- `draft-front_1.2ds/index.html` (12 строк): только `#app` и module-скрипт `main.ts`; раннего скрипта фона и CSS-ссылок нет.
- Во всём `src` нет `useTheme`, `v-theme-provider`, `theme.change` или `theme.global` (grep пуст): тема пока живёт только в конфиге плагина.

### 3.2 Модуль и тестовая инфраструктура

- `draft-front_1.2ds/src/modules/Core/UI` уже имеет анатомию: `Component/`, `Composables/`, `Constant/` (в т.ч. `Color/`, `Grid/`, `Filter/`, `LevelTint/`), `Dto/`, `Enum/`, `Interface/`, `Page/`, `Service/` + `Service/Instance/`, `Utils/`, `__tests__/`, `init.ts`, `routes.ts`.
- `Core/UI/init.ts` (33 строки) — фасад реестра меню: `registerMenuSection`/`registerMenuItem`/`registerMenuContribution`/`applyMenuContributions`/`getMenuTree`/`resetMenuRegistry`/`assertMenuTree`.
- `Core/UI/Service/Instance/menuRegistry.ts` — эталон синглтона: `export const menuRegistry = new MenuRegistry();` (один экспорт).
- Тесты модуля лежат в `Core/UI/__tests__/` с папками, повторяющими структуру (`Composables/`, `Service/Field/`, `Utils/`), например `__tests__/Service/menuRegistry.test.ts`.
- `draft-front_1.2ds/vite.config.ts` (33–39): `test.globals: true`, `environment: 'jsdom'`, `include: ['src/**/*.{test,spec}.ts', 'eslint/**/*.test.ts']`, `isolate: false`, `setupFiles: ['./src/test/setup.ts']`.
- `draft-front_1.2ds/src/test/setup.ts`: `vi.resetModules()` перед каждым тестовым файлом (общий реестр модулей при `isolate:false`).
- `draft-front_1.2ds/package.json`: `vuetify: ^3.5.0` (строка 37), `vitest: ^4.1.10`, `vue-tsc: ^2.2.12`; фактически установлен Vuetify **3.12.11** (`node_modules/vuetify/package.json`, `package-lock.json`).
- `draft-front_1.2ds/tsconfig.json`: `strict: true`, `moduleResolution: bundler`, alias `@/* → ./src/*`, `include: ["src/**/*.ts", "src/**/*.vue"]`.
- `draft-front_1.2ds/frontend-rules.md` §8 (87–94): UI-хром только из семантических токенов; набор закрыт каноном; контентная палитра отдельно; `text-medium-emphasis` и `color="primary"` разрешены; тема страницы — резолвером; ratchet шага 3.

### 3.3 Vuetify 3.12.11: что важно для движка

- `ThemeDefinition` и `ThemeInstance` экспортируются из `'vuetify'` (`lib/framework.d.ts:2745`), `useTheme()` тоже (`2744`).
- `createVuetify().theme` сразу содержит `change(name)`, `themes` (`Ref<Record<string, InternalThemeDefinition>>`), `name` и `global.name`.
- `theme.change(name)` предупреждает и ничего не делает, если имени нет среди `computedThemes` (`theme.js`, `change`).
- Каждая тема при создании сливается (`mergeDeep`) с дефолтной светлой или тёмной по флагу `dark` (`parseThemeOptions`). При рантайм-добавлении темы в `theme.themes` этого слияния уже нет: `computedThemes` только добавляет variations и `on-*`.
- `genCssVariables` не защищён от `undefined`-темы: `defaultTheme` обязан существовать в момент `app.use(vuetify)`, иначе install упадёт на immediate-watcher стилей.
- Стили темы генерируются в `<style id="vuetify-theme-stylesheet">` вотчером; после `change()` обновление приходит микрозадачей до отрисовки, но до `app.mount` его нужно успеть применить.
- `useTheme()` требует текущий инстанс компонента и injection `ThemeSymbol`; поэтому в `main.ts`/`router.afterEach` используется `vuetify.theme`, а не `useTheme()`.

---

## 4. Структура модуля `Core/UI/Theme`

Новых корневых папок нет: «модуль» `Core/UI/Theme` — это набор файлов в стандартных подпапках `Core/UI`.

```text
src/modules/Core/UI/
├── Composables/
│   └── useAppTheme.ts
├── Constant/Theme/
│   ├── Compiler/
│   │   ├── COMPILER_VERSION.ts
│   │   ├── CONTRAST_THRESHOLDS.ts
│   │   ├── FEEDBACK_COLORS.ts
│   │   └── THEME_COMPILER_CONFIG.ts
│   ├── Registry/
│   │   ├── BUILTIN_THEMES.ts
│   │   ├── GLOBAL_DEFAULT_THEME_REF.ts
│   │   ├── LEGACY_THEME_DEFINITIONS.ts
│   │   └── RESERVED_THEME_REFS.ts
│   ├── Schema/
│   │   └── CURRENT_SEED_SCHEMA_VERSION.ts
│   ├── Storage/
│   │   └── THEME_STORAGE_KEYS.ts
│   └── Token/
│       └── SEMANTIC_TOKENS.ts
├── Dto/Theme/
│   ├── AppTheme.ts
│   ├── AppThemeDevApi.ts
│   ├── CompiledTheme.ts
│   ├── ContrastThresholds.ts
│   ├── FeedbackPalette.ts
│   ├── Hsl.ts
│   ├── Rgb.ts
│   ├── ThemeCacheEntry.ts
│   ├── ThemeColors.ts
│   ├── ThemeCompilerConfig.ts
│   ├── ThemePalette.ts
│   ├── ThemeResolutionSources.ts
│   └── ThemeSeeds.ts
├── Enum/Theme/
│   ├── FeedbackFamily.ts
│   ├── SemanticToken.ts
│   ├── ThemeMode.ts
│   └── ThemeStorageScope.ts
├── Interface/Theme/
│   ├── ThemeApplyPort.ts
│   └── ThemeStoragePort.ts
├── Service/Theme/
│   ├── ColorMathService.ts
│   ├── ThemeCompiler.ts
│   ├── ThemeManager.ts
│   ├── ThemeRegistry.ts
│   ├── ThemeResolver.ts
│   └── ThemeStorage.ts
├── Service/Instance/
│   ├── colorMathService.ts
│   ├── themeCompiler.ts
│   ├── themeManager.ts
│   ├── themeRegistry.ts
│   ├── themeResolver.ts
│   └── themeStorage.ts
└── __tests__/
    ├── Composables/useAppTheme.test.ts
    └── Service/Theme/
        ├── ColorMathService.test.ts
        ├── ThemeCompiler.test.ts
        ├── ThemeManager.test.ts
        ├── ThemeRegistry.test.ts
        ├── ThemeResolver.test.ts
        ├── ThemeStorage.test.ts
        └── vuetifyThemeSnapshot.ts
```

`init.ts` дополняется реэкспортом:

```ts
export { useAppTheme } from '@/modules/Core/UI/Composables/useAppTheme';
export { themeManager } from '@/modules/Core/UI/Service/Instance/themeManager';
```

---

## 5. Типы и контракты

### 5.1 Seed и тема

```ts
// Enum/Theme/ThemeMode.ts
export type ThemeMode = 'light' | 'dark';

// Dto/Theme/ThemeSeeds.ts
export interface ThemeSeeds {
  schemaVersion: number;
  mode: ThemeMode;
  primary: string;
  surface: string;
  secondary?: string;
  tint?: string;
}

// Dto/Theme/AppTheme.ts
export interface AppTheme {
  ref: string; // 'fairy' | 'light' | 'user-12'
  title: string;
  builtIn: boolean;
  seeds: ThemeSeeds;
}
```

Правила:

- `ref` валидируется реестром: `^[a-z0-9-]+$`; для не-встроенных тем зарезервированы `system`, `light`, `dark`; дубликат — ошибка. Встроенные темы могут занимать `light` (это текущая тема приложения).
- `mode` живёт только в seed; отдельной колонки/поля нет.
- `schemaVersion` описывает форму (`CURRENT_SEED_SCHEMA_VERSION = 1`), `compilerVersion` — формулы деривации и в seed не пишется.
- Цвета seed — только `#RRGGBB` (регистр любой, компилятор нормализует к нижнему). `rgb()`, имена цветов, `#RGB`, `#RRGGBBAA` отклоняются.
- `surface` и `tint` не могут быть чистыми крайностями режима: светлая тема отвергает `#ffffff`, тёмная — `#000000` (канон §7: «не `#fff`», «не `#000`»). `primary`/`secondary` крайности допускают: `on-*` обязан их пережить.
- Компилятор валидирует seed на входе: `schemaVersion`, `mode`, обязательные `primary`/`surface`, необязательные `secondary`/`tint`, отсутствие лишних ключей. Ошибка содержит имя поля.

### 5.2 Порт применения темы

```ts
// Interface/Theme/ThemeApplyPort.ts
import type { ThemeDefinition } from 'vuetify';

export interface ThemeApplyPort {
  readonly name: { readonly value: string };
  readonly themes: { value: Record<string, ThemeDefinition> };
  change(themeName: string): void;
}
```

`ThemeInstance` из Vuetify структурно удовлетворяет порту (проверено `tsc`), поэтому в коде используется `vuetify.theme`, а в тестах — простая заглушка. `themes` типизирован `ThemeDefinition` (DeepPartial), потому что порт должен принимать реальный `ThemeInstance`; полная база для merge читается из уже зарегистрированной `light`/`dark` в рантайме (см. §7.2).

### 5.3 Кэш и localStorage-порт

```ts
// Enum/Theme/ThemeStorageScope.ts
export type ThemeStorageScope = 'guest' | `user-${number}`;

// Dto/Theme/ThemeCacheEntry.ts
export interface ThemeCacheEntry {
  compilerVersion: number;
  activeRef: string;
  background: string;
}

// Interface/Theme/ThemeStoragePort.ts
export interface ThemeStoragePort {
  read(scope: ThemeStorageScope): ThemeCacheEntry | null;
  write(scope: ThemeStorageScope, entry: ThemeCacheEntry): void;
  clear(scope: ThemeStorageScope): void;
  readLastActiveScope(): ThemeStorageScope;
  writeLastActiveScope(scope: ThemeStorageScope): void;
}
```

`ThemeStorage` реализует порт поверх `localStorage`:

- ключи: `powerscale:theme:<scope>` и `powerscale:theme:last-active` (`THEME_STORAGE_KEYS`);
- `localStorage` берётся лениво и в `try/catch` (приватный режим, квота, отсутствие window не ломают приложение);
- запись/чтение валидируют форму JSON: `compilerVersion` — число, `activeRef` — `^[a-z0-9-]+$` и не `system`, `background` — `#RRGGBB`; несовпадение `compilerVersion` с `COMPILER_VERSION` → запись игнорируется;
- `last-active` принимает только `guest` или `user-<n>`; `system`, `light`, `dark` и мусор → `guest`;
- битый JSON и неизвестный scope → `null` / `'guest'`, без исключений;
- в шаге 2 кэш восстанавливает `activeRef` зарегистрированной встроенной темы. `background` пишется, но потребителя (early script) в шаге 2 нет. Пользовательская тема, ещё не загруженная с бэкенда, из кэша не применяется: в шаге 6 из кэша мгновенно применится только ранний фон, а сама тема — после `theme.getState`.

### 5.4 Разрешение темы

```ts
// Dto/Theme/ThemeResolutionSources.ts
export interface ThemeResolutionSources {
  userPageThemes: Readonly<Record<string, string>>;
  userDefaultRef: string | null;
  builtInPageDefaults: Readonly<Record<string, string>>;
  globalDefaultRef: string;
}
```

`ThemeResolver.resolve(routeName, sources)` возвращает первый непустой уровень строго по канону §8:

1. `routeName && userPageThemes[routeName]`;
2. `userDefaultRef`;
3. `routeName && builtInPageDefaults[routeName]`;
4. `globalDefaultRef`.

`routeName === undefined` пропускает уровни 1 и 3. В шаге 2 `userPageThemes` и `builtInPageDefaults` пусты, `userDefaultRef` = cached active ref, `globalDefaultRef` = `'fairy'`. Уровень 2 временно представляет `user_theme_preference.default`; шаг 6 заменит источник, шаг 7 добавит карты страниц.

### 5.5 Палитра, конфиг и доставка токенов

```ts
// Enum/Theme/SemanticToken.ts
export type SemanticToken =
  | 'background' | 'on-background' | 'surface' | 'on-surface'
  | 'surface-variant' | 'on-surface-variant' | 'surface-raised'
  | 'surface-inverse' | 'on-surface-inverse'
  | 'border' | 'border-strong' | 'divider'
  | 'primary' | 'on-primary' | 'primary-hover' | 'primary-container' | 'on-primary-container'
  | 'secondary' | 'on-secondary'
  | 'error' | 'on-error' | 'error-container' | 'on-error-container'
  | 'warning' | 'on-warning' | 'warning-container' | 'on-warning-container'
  | 'success' | 'on-success' | 'success-container' | 'on-success-container'
  | 'info' | 'on-info' | 'info-container' | 'on-info-container'
  | 'scrim' | 'scrollbar' | 'focus-ring' | 'shadow-color';

// Dto/Theme/ThemePalette.ts
export type ThemePalette = Record<SemanticToken, string>;

// Dto/Theme/ThemeColors.ts
export type ThemeColors = Omit<ThemePalette, 'focus-ring' | 'shadow-color'>;

// Dto/Theme/CompiledTheme.ts
export interface CompiledTheme {
  dark: boolean;
  colors: ThemeColors;
  variables: {
    'border-color': string;
    'border-opacity': number;
    'focus-ring-color': string;
    'shadow-color': string;
  };
}
```

`SEMANTIC_TOKENS: readonly SemanticToken[]` — ровно 39 имён; тест проверяет длину, уникальность и полноту по `ThemePalette`.

Доставка: **37 цветов** в `colors` (все токены, кроме `focus-ring`/`shadow-color`; `border` входит и туда, и в `variables`), **2 токена только через `variables`** (`focus-ring`, `shadow-color`), плюс `border-color`/`border-opacity`. Итого 39 токенов доставлены. `CompiledTheme` структурно присваивается `ThemeDefinition` (`const definition: ThemeDefinition = compiled`). Правила `:focus-visible` и теней, потребляющие `--v-focus-ring-color`/`--v-shadow-color`, — override-слой шага 3; в шаге 2 токены доставлены, но визуально не применены.

Allowlist `on-*` после этого: генерируются `on-surface-raised`, `on-primary-hover`, `on-border-strong`, `on-border`, `on-divider`, `on-scrim`, `on-scrollbar` и служебные Vuetify; `on-primary-container` — явный токен набора, `genOnColors` его пропускает; `on-focus-ring`/`on-shadow-color` больше не появляются.

`ThemeCompilerConfig` (`Dto/Theme/ThemeCompilerConfig.ts`) содержит только числа и цвета деривации; начальные значения лежат в `THEME_COMPILER_CONFIG`:

| Поле | Значение | Смысл |
|---|---|---|
| `tintMinGap` | `0.04` | минимальный зазор HSL-светлоты tint/surface в тёмной теме |
| `backgroundDerivedGap` | `0.05` | зазор background от surface, когда tint нет или он слишком близок |
| `surfaceRaisedDelta` | `0.04` | сдвиг светлоты `surface-raised` (ограничивается половиной расстояния до границы) |
| `surfaceInverseDelta` | `0.75` | сдвиг для `surface-inverse` |
| `primaryHoverDelta` | `0.08` | стартовый сдвиг `primary-hover` от primary |
| `primaryHoverStep` | `0.02` | шаг уменьшения hover-сдвига, если `on-primary/primary-hover` не держит 4.5 |
| `primaryContainerRatio` | `0.15` | доля primary в `primary-container` |
| `surfaceVariantRatio` | `0.06` | доля primary в `surface-variant` |
| `secondaryMix` | `0.20` | примесь крайнего тона к primary, если `secondary` не задан |
| `borderMix` | `0.08` | стартовая доля `primary` в `border` (ось `surface → primary`) |
| `borderStep` | `0.02` | шаг усиления `border` до 1.4:1 и `border-strong` до 3:1 |
| `borderStrongExtra` | `0.15` | добавка к доле `border` для старта `border-strong` |
| `dividerRatio` | `0.50` | divider как доля итоговой доли `border` |
| `feedbackContainerRatio` | `0.15` | доля семейства в `*-container` |
| `scrollbarMix` | `0.35` | стартовая доля primary в `scrollbar` |
| `scrollbarMixStep` | `0.05` | шаг подбора видимости scrollbar |
| `onTintRatio` | `0.06` | тонировка кандидатов `on-*` |
| `onShiftStep` | `0.05` | шаг сдвига кандидата к крайнему значению |
| `onMaxShifts` | `20` | предел сдвигов |
| `shadowPrimaryMix` | `0.10` | примесь primary к `shadow-color` |
| `scrimColor` | `#0b0b0b` | `scrim` в обеих темах |
| `lightExtreme` | `#ffffff` | светлый край для смесей и кандидатов |
| `darkExtreme` | `#000000` | тёмный край для смесей и кандидатов |

`CONTRAST_THRESHOLDS` (`Dto/Theme/ContrastThresholds.ts`): `text: 4.5`, `largeText: 3`, `border: 1.4`, `borderStrong: 3`, `onSurface: 7`, `scrollbar: 1.5`.

`FEEDBACK_COLORS` (`Dto/Theme/FeedbackPalette.ts` — `Record<ThemeMode, Record<FeedbackFamily, string>>`):

```ts
export const FEEDBACK_COLORS = {
  light: { error: '#b3261e', warning: '#7a5300', success: '#2e6b34', info: '#1a5c8a' },
  dark: { error: '#f2b8b5', warning: '#f5d48a', success: '#a6d8a8', info: '#a8cbe8' },
} as const;
```

Значения стартовые; тест проверяет `family/surface ≥ 3` в обоих режимах на seed-фикстурах. Пользователь их не задаёт.

---

## 6. Компилятор

### 6.1 Вход и выход

```ts
// Service/Theme/ThemeCompiler.ts
compile(seeds: ThemeSeeds): CompiledTheme
```

- Детерминирован: без случайности, без зависимости от порядка объектов; повторный вызов с теми же seed даёт deep-equal результат.
- Не мутирует входной объект.
- Возвращает `CompiledTheme` с обязательными `colors`/`variables`; в `ThemeManager` он присваивается `ThemeDefinition`.
- `colors` содержит 37 токенов, `variables` — `border-color`, `border-opacity: 1`, `focus-ring-color`, `shadow-color`. `shadow-color` не становится самостоятельным цветом Vuetify (канон §10).
- `border-opacity: 1` обязателен: иначе эффективная структурная граница = `rgba(border, 0.12)` и мягкий порог 1.4:1 недостижим. `global.css:2` держит `--v-border-opacity: 0.12`; шаг 2 не меняет вид, потому что компилятор к встроенным не применяется, а шаг 3 при миграции убирает эту локальную переменную (чеклист).

### 6.2 Порядок деривации

Порядок в целом совпадает с каноном §5.4: нормализация seed → поверхности (`background`, `surface`, `surface-raised`, `surface-variant`, `surface-inverse`) → `primary`/`secondary` → **`on-surface`** (зависит только от `surface`/`surface-raised`) → границы `border`/`border-strong`/`divider` от `surface → primary` → `on-primary`, `primary-hover` (клампится по `on-primary`), `primary-container` → feedback-семейства и их контейнеры → остальные `on-*` → служебные (`focus-ring` проверяется порогом `borderStrong`) → проверка контраста → `CompiledTheme`. Изменение формул и констант границ меняет `COMPILER_VERSION`.

### 6.3 Формулы

`ColorMathService` реализует `parseHex`, `toHex`, `mix` (sRGB, линейная интерполяция с округлением), `shiftLightness` (HSL, `clamp(l + δ, 0, 1)`, hue/saturation сохраняются), `getLightness`, `getRelativeLuminance` (WCAG 2.x), `getContrast`, `pickAccessibleOn`.

| Токен | Деривация |
|---|---|
| `surface` | seed |
| `background` | light: `tint ?? surface`; dark: `tint`, если `L(surface) − L(tint) ≥ tintMinGap`, иначе `shiftLightness(surface, −min(backgroundDerivedGap, L(surface)/2))` |
| `surface-raised` | `shiftLightness(surface, +min(surfaceRaisedDelta, (1 − L(surface))/2))` |
| `surface-variant` | `mix(surface, primary, surfaceVariantRatio)` |
| `surface-inverse` | `shiftLightness(surface, mode === 'light' ? −surfaceInverseDelta : +surfaceInverseDelta)` |
| `primary` | seed |
| `secondary` | seed, иначе `mix(primary, mode === 'light' ? darkExtreme : lightExtreme, secondaryMix)` |
| `on-surface` | `pickAccessibleOn(surface, primary, onSurface)`; затем сдвиг к крайнему тону, пока `surface-raised` не даст 4.5 |
| `border` | `mix(surface, primary, t)`, `t` стартует с `borderMix` и растёт на `borderStep`, пока контраст к surface `< border`-порога (1.4:1) |
| `border-strong` | `mix(surface, primary, t)`, `t` стартует с `min(1, tBorder + borderStrongExtra)` и растёт на `borderStep`, пока контраст к surface `< borderStrong`-порога (3:1) |
| `divider` | `mix(surface, primary, tBorder × dividerRatio)` |
| `on-primary` | `pickAccessibleOn(primary, primary, text)` |
| `primary-hover` | `shiftLightness(primary, ±primaryHoverDelta)`; сдвиг уменьшается на `primaryHoverStep`, пока `on-primary/primary-hover < text`; при нуле берётся `primary` |
| `primary-container` | `mix(surface, primary, primaryContainerRatio)` |
| `error`/`warning`/`success`/`info` | фиксированные константы `FEEDBACK_COLORS[mode]` |
| `*-container` | `mix(surface, family, feedbackContainerRatio)` |
| `scrollbar` | `mix(surface, primary, t)`: `t` стартует с `scrollbarMix`, уменьшается, пока `contrast(scrollbar, surface) > contrast(primary, surface)`, затем растёт, пока `< scrollbar`-порога; без решения — ошибка |
| `focus-ring` | `primary`, если `contrast(primary, background) ≥ borderStrong`-порога, иначе `on-background` |
| `scrim` | `scrimColor` (всегда с `--v-scrim-opacity`) |
| `shadow-color` | `mix(darkExtreme, primary, shadowPrimaryMix)` |
| остальные `on-*` | `pickAccessibleOn(поверхность, hue семьи, порог)` |

Крайний тон для сдвигов и кандидатов берётся из `lightExtreme`/`darkExtreme`; осью границ служит `surface → primary`. Все числа и цвета таблицы приходят из `THEME_COMPILER_CONFIG`, в `Service/Theme/*` нет собственных конфигурационных литералов. Алгоритмические коэффициенты WCAG/HSL (например, `0.03928`, `12.92`, `0.2126`) остаются реализацией зафиксированной каноном формулы §4.1 и конфигом темы не являются.

### 6.4 Выбор `on-*` и пороги

`pickAccessibleOn(surface, hue, minContrast, config)`:

1. кандидаты: `mix(lightExtreme, hue, onTintRatio)` и `mix(darkExtreme, hue, onTintRatio)`;
2. берётся кандидат с большим контрастом к surface;
3. пока контраст ниже порога и сдвигов меньше `onMaxShifts`, кандидат смешивается с ближайшим крайним тоном на `onShiftStep`;
4. если порог не достигнут — исключение с диагностикой «не удалось подобрать on-цвет для …».

Пороги по канону §4.2–4.3:

| Пара | Порог |
|---|---|
| `on-primary/primary`, `on-secondary/secondary`, `on-error/error`, `on-warning/warning`, `on-success/success`, `on-info/info` | 4.5 |
| все `on-*-container/*-container` | 4.5 |
| `on-primary/primary-hover` | 4.5 |
| `on-surface/surface`, `on-surface/background`, `on-background/background` | 7 |
| `on-surface/surface-raised` | 4.5 |
| `on-surface-variant/surface`, `on-surface-variant/surface-variant` | 4.5 |
| `primary/surface`, `primary/background`, `secondary/surface`, `secondary/background` | 4.5 |
| `error/surface`, `warning/surface`, `success/surface`, `info/surface` | 3 (индикатор; текст проверяется через `on-*`) |
| `border/surface` (эффективная граница с `border-opacity: 1`) | 1.4 |
| `border-strong/surface`, `focus-ring/background` | 3 |
| `on-surface-inverse/surface-inverse` | 4.5 |

Дополнительные инварианты: `divider` слабее `border`; в тёмной теме зазор background/surface (HSL) 4–8 % для производного фона; `surface-raised` светлее `surface`; `contrast(scrollbar, surface) ≤ contrast(primary, surface)` и `≥ scrollbar`-порога.

### 6.5 Ошибки

- Невалидный seed (hex, mode, schemaVersion, лишний ключ, чистый `#ffffff`/`#000000` в surface/tint) → `Error` с именем поля.
- Невозможный контраст (например, среднесерый `surface`, где ни 7:1, ни 4.5:1 не достигаются) → `Error` с парой токенов.
- `ThemeManager`: ошибка компиляции встроенной темы пробрасывается; ошибка пользовательской — `console.error` с диагностикой и откат к глобальному дефолту (канон §5.4 п. 9).

---

## 7. Реестр, хранение, разрешение и применение

### 7.1 `ThemeRegistry`

```ts
class ThemeRegistry {
  constructor(builtIns: readonly AppTheme[], reservedRefs: readonly string[]);
  register(theme: AppTheme): void; // ref-формат, резерв, дубликат
  remove(ref: string): boolean;    // встроенную не удаляет
  has(ref: string): boolean;
  get(ref: string): AppTheme | undefined;
  list(): readonly AppTheme[];
}
```

`BUILTIN_THEMES` в шаге 2:

| ref | title | mode | primary | surface | secondary | tint |
|---|---|---|---|---|---|---|
| `fairy` | Фейская | light | `#d60069` | `#fff7fb` | `#9a46a0` | `#fdebf3` |
| `light` | Светлая | light | `#1565c0` | `#fafafa` | `#757575` | — |

Реестр содержит целевые seed: `fairy` уже канонический из [`theme-system.md` §4.3](theme-system.md); `light` — переходная тема того же голубого семейства с чуть более тёмным primary, чтобы seed был контрастен к `#fafafa`. Это не снимок текущих Vuetify-цветов (в текущей редакции `fairy` здесь `#d60069`, а не legacy `#ff00ac`; `light` — `#1565c0`/`#fafafa`, а не `#1976D2`/`#FFFFFF`). Визуальную эквивалентность шага 2 даёт не реестр, а `LEGACY_THEME_DEFINITIONS`; шаг 4 удаляет legacy-слой и `light`, оставляя пять тем канона. `GLOBAL_DEFAULT_THEME_REF = 'fairy'`. `RESERVED_THEME_REFS = ['system', 'light', 'dark']` действует для не-встроенных тем; встроенная `light` регистрируется через конструктор.

### 7.2 `ThemeManager`

```ts
class ThemeManager {
  constructor(
    registry: ThemeRegistry,
    storage: ThemeStoragePort,
    compiler: ThemeCompiler,
    resolver: ThemeResolver,
    equivalentDefinitions: Readonly<Record<string, ThemeDefinition>>,
  );
  listThemes(): readonly AppTheme[];
  getDefinition(ref: string): ThemeDefinition;
  applyTheme(theme: ThemeApplyPort, ref: string): void;
  selectTheme(theme: ThemeApplyPort, ref: string, scope?: ThemeStorageScope): void;
  applyInitial(theme: ThemeApplyPort): void;
  applyForRoute(theme: ThemeApplyPort, routeName?: string): void;
}
```

- `normalizeRef(ref)`: `registry.has(ref) ? ref : GLOBAL_DEFAULT_THEME_REF`. Применяется в `getDefinition`, `applyTheme`, `selectTheme`, `applyForRoute` и к cached ref в `applyInitial`. Поэтому `system` и `dark` не попадают ни в `change`, ни в `activeRef` кэша.
- `getDefinition(ref)`: после нормализации эквивалент из `LEGACY_THEME_DEFINITIONS` → он; иначе компиляция с кэшем в памяти по `ref` (канон §5.4/§9.5). Кэш живёт в пределах сессии; при обновлении seed в шагах 6/8 он сбрасывается по ref (метод `invalidate` добавляется тогда же).
- `applyTheme`: если `theme.themes.value[ref]` уже есть (встроенные темы зарегистрированы при создании Vuetify), запись не перезаписывается; иначе `CompiledTheme` сливается с базовой темой `light`/`dark` из `theme.themes.value` по флагу `dark` (`colors` и `variables` — поверх базы) и кладётся новым объектом. Merge-функция принимает `ThemeDefinition | undefined`; отсутствие базы в рантайме (кроме тестовой заглушки) — ошибка с диагностикой. Затем `theme.change(ref)` только если тема реально другая. Перезапись raw-объекта без слияния недопустима: `parseThemeOptions` сливает с дефолтами только при создании, а `computedThemes` при рантайм-добавлении — нет, и тема потеряла бы служебные переменные и ключи вроде `surface-light`.
- `selectTheme`: `applyTheme` + запись `{ compilerVersion, activeRef, background }` в `scope` (по умолчанию `guest`) и отметка scope как `last-active`. `activeRef` и `background` берутся только от нормализованной темы.
- `applyInitial`: читает `last-active` scope, нормализует cached ref и применяет его (или `fairy`).
- `applyForRoute`: читает тот же `last-active` scope, собирает `ThemeResolutionSources` (пустые карты страниц, `userDefaultRef` из кэша), нормализует результат резолвера и применяет.

### 7.3 `useAppTheme`

```ts
export function useAppTheme(theme: ThemeApplyPort = useTheme()) {
  const activeRef = computed(() => theme.name.value);
  const activeTheme = computed(() => themeRegistry.get(activeRef.value));
  const themes = computed(() => themeManager.listThemes());

  function applyTheme(ref: string): void {
    themeManager.selectTheme(theme, ref);
  }

  return { activeRef, activeTheme, themes, applyTheme };
}
```

Параметр с дефолтом `useTheme()` нужен для теста: логику можно проверить без монтирования Vuetify, передав структуральную заглушку. Нормализация ref живёт в `ThemeManager`, не в композабле.

### 7.4 DEV-переключатель

```ts
// Dto/Theme/AppThemeDevApi.ts
export interface AppThemeDevApi {
  list(): string[];
  get(): string;
  set(ref: string): void;
}
```

В `main.ts` только под `import.meta.env.DEV`:

```ts
window.__appTheme = {
  list: () => themeManager.listThemes().map((theme) => theme.ref),
  get: () => vuetify.theme.name.value,
  set: (ref) => themeManager.selectTheme(vuetify.theme, ref),
};
```

`env.d.ts` остаётся ambient-скриптом (не модулем, чтобы не сломать `declare module '*.vue'`) и получает только аугментацию без top-level import (эквивалент `declare global { interface Window … }`):

```ts
interface Window {
  __appTheme?: import('@/modules/Core/UI/Dto/Theme/AppThemeDevApi').AppThemeDevApi;
}
```

Это ручной инструмент разработчика, не UI: `__appTheme.set('light')`, `__appTheme.set('fairy')`; `__appTheme.set('system')` и `set('dark')` нормализуются в `fairy`. Reload сохраняет выбор.

---

## 8. Интеграция

### 8.1 `plugins/vuetify.ts`

- Тематические объекты `light` и `fairy` переносятся дословно в `LEGACY_THEME_DEFINITIONS`; конфиг плагина получает `theme: { defaultTheme: GLOBAL_DEFAULT_THEME_REF, themes: LEGACY_THEME_DEFINITIONS }`.
- Остальные настройки (`locale`, `icons`, `defaults`) не меняются.
- Эффективная тема Vuetify идентична, потому что в `themes` уходят те же объекты; слияние с дефолтами выполняет сам Vuetify при создании.

### 8.2 `main.ts`

```ts
app.use(vuetify);
themeManager.applyInitial(vuetify.theme);
router.afterEach((to) => {
  themeManager.applyForRoute(vuetify.theme, typeof to.name === 'string' ? to.name : undefined);
});
app.use(router);
app.mount('#app');
```

Плюс DEV-блок из §7.4. `router/index.ts` не меняется: afterEach регистрируется в composition root, где доступен экземпляр Vuetify. Ранний фон в `index.html` и Vite-плагин версии в шаг 2 не входят (шаг 6).

---

## 9. Тесты

### 9.1 Файлы и кейсы

| Файл | Кейсы |
|---|---|
| `__tests__/Service/Theme/ColorMathService.test.ts` | `parseHex`: валидный/невалидный, нормализация регистра; `contrast('#000000','#ffffff') = 21`; `contrast('#d60069','#fff7fb') ≈ 4.91`; `mix` на концах и в середине; `shiftLightness` сохраняет hue и клампит; `pickAccessibleOn` достигает порога и бросает на среднесерой поверхности |
| `__tests__/Service/Theme/ThemeCompiler.test.ts` | Параметрически по seed-таблицам ([`theme-system.md` §4.3](theme-system.md): пять тем + минимальные light/dark без secondary/tint + далёкий tint + surface на границе допустимого): 39 токенов доставлены (37 colors + focus-ring/shadow-color в variables), формат `#rrggbb`, `dark === (mode === 'dark')`, все пары §6.4, `divider < border`, зазор dark-background для производного фона (явный tint отдельно), `surface-raised` светлее, `scrollbar` в коридоре видимости, детерминизм, отсутствие мутации seed. Негативные: невалидный `mode`, отсутствие `primary`/`surface`, `schemaVersion`, битый hex, лишний ключ, чистый `#ffffff`/`#000000` в surface/tint, низкий контраст primary/surface, среднесерый surface. `on-*`: белый primary → тёмный on, чёрный primary → светлый on; `on-primary/primary-hover` держит 4.5. Family-цвета feedback не зависят от primary и дают ≥3 к surface |
| `__tests__/Service/Theme/ThemeRegistry.test.ts` | Встроенные `light`/`fairy`, дефолт `fairy`, регистрация `user-12`, дубликат, `user:12`/`System`, резерв `system`/`dark`/`light` для не-встроенных, удаление пользовательской и запрет удаления встроенной |
| `__tests__/Service/Theme/ThemeStorage.test.ts` | round-trip guest и `user-12` изолированно; битый JSON; чужая `compilerVersion`; неверная форма; `activeRef: 'system'` отвергается; `last-active` round-trip, `system`/мусор → `guest`; исключение storage не пробрасывается; `localStorage.clear()` в `beforeEach`/`afterEach` |
| `__tests__/Service/Theme/ThemeResolver.test.ts` | Все четыре уровня, приоритет user default над built-in page default, `routeName === undefined`, пустые карты, неизвестный маршрут |
| `__tests__/Service/Theme/ThemeManager.test.ts` | Эффективный снимок `computedThemes`/`:root` для `light`/`fairy` равен переходной фикстуре (`vuetifyThemeSnapshot.ts`, удаляется после шага 4); неизвестный ref (включая `system` и `dark`) → `fairy` в `change` и в кэше; initial из кэша; unknown cached ref → `fairy`; `selectTheme` пишет кэш и меняет тему; `applyForRoute` не сбрасывает DEV-выбор; повторное применение не вызывает `change` и не перезаписывает уже зарегистрированную тему; новая тема регистрируется со служебными ключами базовой `light`/`dark`; ошибка пользовательской темы → откат |
| `__tests__/Composables/useAppTheme.test.ts` | `activeRef`/`activeTheme`/`themes`; `applyTheme('light')` вызывает `change` и сохраняет; неизвестный ref → `fairy`; `localStorage` чистится в `afterEach` |

Переходная фикстура `__tests__/Service/Theme/vuetifyThemeSnapshot.ts` снимается с текущего кода **до** переноса темы: эффективные `computedThemes.light`/`computedThemes.fairy` (после `mergeDeep` с дефолтами и генерации `on-*`) и фрагмент `styles` с `:root`-переменными активной `fairy`. Тест сравнивает снимок после переноса и помечается `// TODO(step 4): удалить вместе с LEGACY_THEME_DEFINITIONS`. Сравнение с raw `LEGACY_THEME_DEFINITIONS` как oracle не используется: оно тавтологично и не ловит потерю слияния. Тесты реестра проверяют состав ref/title и резервы, а не совпадение seed с legacy-цветами: реестр хранит целевые seed, визуальную эквивалентность проверяет снимок эффективной темы.

### 9.2 Параметризация

Основные таблицы задаются в одном тестовом файле `ThemeCompiler.test.ts` через `describe.each`/`it.each`; шаг 4 берёт те же seed в реестр, не переписывая ассерты. Пороговые пары вынесены в локальную константу того же файла.

---

## 10. Чеклист

- [ ] Типы: `ThemeMode`, `SemanticToken`, `ThemeStorageScope`, `FeedbackFamily`, `ThemeSeeds`, `AppTheme`, `AppThemeDevApi`, `ThemeCacheEntry`, `ThemePalette`, `ThemeColors`, `CompiledTheme`, `ContrastThresholds`, `FeedbackPalette`, `Rgb`, `Hsl`, `ThemeCompilerConfig`, `ThemeResolutionSources`.
- [ ] Порты: `ThemeApplyPort`, `ThemeStoragePort`.
- [ ] Константы: 39 токенов, `COMPILER_VERSION = 1`, `CURRENT_SEED_SCHEMA_VERSION = 1`, `GLOBAL_DEFAULT_THEME_REF = 'fairy'`, `RESERVED_THEME_REFS`, `BUILTIN_THEMES`, `LEGACY_THEME_DEFINITIONS`, `THEME_COMPILER_CONFIG`, `CONTRAST_THRESHOLDS`, `FEEDBACK_COLORS`, `THEME_STORAGE_KEYS`.
- [ ] Сервисы: `ColorMathService`, `ThemeCompiler`, `ThemeRegistry`, `ThemeStorage`, `ThemeResolver`, `ThemeManager`.
- [ ] Синглтоны в `Service/Instance/` (один экспорт на файл), включая `colorMathService`; `themeCompiler` собирается как `new ThemeCompiler(colorMathService, THEME_COMPILER_CONFIG, CONTRAST_THRESHOLDS)`.
- [ ] `Composables/useAppTheme.ts` + реэкспорт в `init.ts`.
- [ ] `plugins/vuetify.ts`: тема-константа перенесена без изменения значений, `defaultTheme` из константы.
- [ ] `main.ts`: порядок `vuetify → applyInitial → afterEach → router → mount`, DEV-переключатель с нормализацией.
- [ ] `env.d.ts`: только `interface Window` с inline-типом из `Dto/Theme/AppThemeDevApi`, без top-level import.
- [ ] Доставка: 37 colors + `focus-ring`/`shadow-color` в variables + `border-color`/`border-opacity: 1`; override-слой `:focus-visible`/теней отложен на шаг 3.
- [ ] Шаг 3 при миграции убирает `--v-border-opacity: 0.12` из `global.css`, если она перекрывает тему.
- [ ] Уточнение канона §11.3 (vuetify.ts заменяется эквивалентом в шаге 2, компилятор включается в шаге 4) внесено менеджером отдельной правкой.
- [ ] Ранний фон в `index.html` не реализуется: шаг 6.
- [ ] Тесты §9 зелёные, чистят `localStorage`; `npx vue-tsc --noEmit`; `npm run lint:check`; `npm run format:check`.
- [ ] Ручной smoke в DEV: вид по умолчанию не изменился; `__appTheme.set('light')` и обратно работают; reload сохраняет выбор.

---

## 11. Проверки

```bash
cd draft-front_1.2ds
npx vitest run src/modules/Core/UI/__tests__/Service/Theme \
  src/modules/Core/UI/__tests__/Composables/useAppTheme.test.ts
npx vue-tsc --noEmit
npm run lint:check
npm run format:check
```

Полный прогон (`npm run test`, `bash tools/test-full.sh`) самостоятельно не запускается: после проверок и ручного smoke пользователю даётся инструкция и предложение прогнать полный гейт.

Ручная проверка (dev-сервер уже запущен пользователем):

1. Открыть приложение: тема по умолчанию визуально та же (розовая `fairy`).
2. В консоли: `__appTheme.list()` → `['fairy', 'light']`; `__appTheme.set('light')` → светлая тема; `__appTheme.set('fairy')` → обратно; `__appTheme.set('dark')` и `set('system')` → `fairy`.
3. Reload после `set('light')`: выбор сохранился.
4. Перейти по нескольким маршрутам: тема не сбрасывается.

---

## 12. Риски

1. **Эквивалент и компилятор расходятся.** В шаге 2 применяется `LEGACY_THEME_DEFINITIONS`, а не результат компилятора. Митигация: снимок эффективной темы `computedThemes`/`:root` до переноса; шаг 4 удаляет эквивалент и включает компилятор, тесты уже готовы.
2. **Регистрация темы до install.** Если `defaultTheme` не существует в `themes` к моменту `app.use(vuetify)`, Vuetify падает в `genCssVariables`. Митигация: `plugins/vuetify.ts` регистрирует эквиваленты сразу.
3. **Порядок router/vuetify.** `app.use(router)` до `app.use(vuetify)` может дать afterEach раньше темы. Митигация: порядок из §8.2 + ручной smoke.
4. **Мутация `theme.themes.value`.** Прямая запись в ref может не триггерить вотчер, а частичное определение без слияния с базовой темой потеряет служебные переменные Vuetify (слияние с дефолтами происходит только в `parseThemeOptions` при создании). Митигация: присваивать новый объект и сливать с уже зарегистрированной `light`/`dark`; встроенные записи не перезаписывать.
5. **`border-opacity` и каскад.** `global.css:2` задаёт `0.12`; при включении компилятора (шаг 4) тема ставит `1`. Если локальное правило выиграет каскад, эффективная граница снова ослабнет. Митигация: тест эффективной границы; удаление локальной переменной на шаге 3.
6. **Компилятор не достигает контраста на «средних» seed.** Митигация: детерминированный сдвиг кандидата, затем явная ошибка; пользовательская тема откатывается к дефолту, встроенная падает на сборке.
7. **`isolate:false` и глобальные синглтоны/`localStorage`.** Митигация: тесты чистят `localStorage` и реестр в `afterEach`, для проверок используются локальные экземпляры классов.
8. **Расширение CSS-утилит Vuetify.** Компилятор добавляет новые ключи в `colors`, Vuetify генерирует для них `.bg-*`/`.text-*`. В шаге 2 новые темы не применяются к built-in, поэтому рост ограничен пользовательскими темами (их пока нет).
9. **Переходная фикстура устареет.** Снимок эффективной темы живёт до шага 4 и удаляется вместе с эквивалентами; если его забыть, тест начнёт падать после смены палитры.

---

## 13. Открытые вопросы

Блокирующих нет. Решения, которые ревизор может пересмотреть:

1. Судьба переходной темы `light`: план удаляет её в шаге 4 при переходе на пять тем канона.
2. Начальные константы деривации (`THEME_COMPILER_CONFIG`, `FEEDBACK_COLORS`) — стартовые значения; их доводка на шаге 4 обязана увеличить `COMPILER_VERSION`.
3. Форма DEV-переключателя: `window.__appTheme` в плане; UI-переключатель появится в шаге 4.
4. `border-opacity: 1` как способ доставки `border`; альтернатива — не перезаписывать `--v-border-color` и мигрировать компоненты на `--v-theme-border` в шаге 3. План выбирает первое, потому что это канон §10.
