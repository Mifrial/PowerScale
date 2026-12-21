# План шага 8 — редактор пользовательской темы

**Статус:** ~СДЕЛАНО~ — шаг 8 роудмапа [`theme-roadmap.md`](theme-roadmap.md), 2026-12-21.

**Реализация:** ~VUE~.

**Опираться на:** ~VUE~, ~PHP~. ~VUE~ — текущий код `draft-front_1.2ds`: компилятор и валидатор seed, store тем, API-клиент, профиль, DEV-галерея. ~PHP~ — уже реализованный и протестированный контракт `Core/Theme` (шаг 5): он используется только как напоминание о серверной валидации, его план не меняет. Канон: [`theme-system.md`](theme-system.md) (§3 токены, §4 контраст, §5 деривация, §7 модель seed, §9 хранение/API/валидация, §10 доставка, §12 правила применения), роудмап [`theme-roadmap.md`](theme-roadmap.md) (§0 решения, §2.2 компилятор, §2.6 палитра, шаг 8 в §3, §5 гейты, §6 риски), планы [`theme-plan-02-engine.md`](theme-plan-02-engine.md), [`theme-plan-04-builtin-themes.md`](theme-plan-04-builtin-themes.md), [`theme-plan-06-account-sync.md`](theme-plan-06-account-sync.md), [`theme-plan-07-page-themes.md`](theme-plan-07-page-themes.md), правила [`frontend-rules.md`](../../draft-front_1.2ds/frontend-rules.md) §1–3, §5–8. ~НЕ ОСНОВА~: `docs/specs/` без прямой ссылки; Vue-реализация `Cards/CardTable/**` (отдельная сессия токенов стола); текущая реализация моков как контракт бэкенда; DEV-галерея как готовый образец для встраивания (она preview-ит глобальную тему и допускает телепорты).

Цель шага: дать пользователю собрать собственную тему из seed-цветов с живым предпросмотром и понятной диагностикой контраста, сохранить её в аккаунте и потом менять или удалять. Редактор заменяет текущий поток шага 6, где «создание темы» было немедленным клоном активной темы: клон остаётся только стартовым черновиком, а сохранение происходит один раз по кнопке.

---

## 1. Границы шага

| Входит | Не входит |
|---|---|
| Seed-редактор: режим (`light`/`dark`), `primary`, `surface`, опциональные `secondary` и `tint`; hex-поля с цветовым пикером | Публикация, обмен, экспорт и импорт тем между пользователями (открытый вопрос роудмапа §7) |
| Живой предпросмотр черновика на компактном образце UI, scoped только на образец | Правки бэкенда `Core/Theme`: API `theme.create`/`update`/`delete` уже реализованы и используются как контракт |
| Диагностика контраста: ошибки, предупреждения, точные числа пар; детерминированная авто-подстройка по кнопке | Правки `src/modules/Cards/CardTable/**`, `docs/tr/ui-system.md`, doc-index, канона и роудмапа |
| Строгая клиентская санитизация seed перед компиляцией и сохранением | Новые семантические токены или правки `theme-system.md` |
| Создание, изменение seed, переименование и удаление темы; лимит 20; уникальность названия; защита от дублей | Полный редактор назначений на все страницы списком (UI шага 7 уже сделан в профиле) |
| Store-действие `updateTheme(themeId, patch)` и проброс ошибок API в `error` | Полный прогон `bash tools/test-full.sh` без подтверждения пользователя |

Отдельно:

- Рабочее дерево содержит чужие незакоммиченные изменения. Каждый файл перед правкой перечитывается: параллельная сессия могла его изменить.
- Dev-сервер фронтенда запускает пользователь; агент его не запускает и не трогает.
- `composer docs-map`/`docs-check` в шаге не запускаются: doc-index занят параллельной сессией. Новый документ попадёт в карту после `composer docs-map` в безопасный момент.
- Тестовый MySQL не нужен: PHP-код и контракт бэкенда не меняются.
- `COMPILER_VERSION` не растёт: формулы, константы и порядок деривации не меняются; новое в компиляторе — только вынос списка пар в константу и публичный `resolveBackground` (тот же алгоритм).

---

## 2. Ключевые решения

1. **Один диалог `ThemeEditorDialog` и для создания, и для изменения темы.** Он заменяет `ThemeTitleDialog` для create/rename: название редактируется там же, где seed. Отдельного «сначала имя, потом палитра» больше нет.
2. **Создание начинается с клона активной темы, но клон не сохраняется.** Шаг 6 сразу писал `theme.create` после диалога имени; теперь seed активной темы (или `fairy`-дефолт) кладётся в черновик, пользователь его правит и сохраняет один раз. Это и есть переход от «создание = клон» к «создание = редактор».
3. **Логика черновика — в `useThemeEditor`, цветовой анализ — в `ThemeSeedAdvisor`.** Компоненты остаются UI: поля, эмиты, разметка диагностики. Композабл держит состояние, проверки названия и дублей; сервис — детерминированную арифметику контраста и подбор.
4. **Набор полей seed: `mode`, `primary`, `surface`, опциональные `secondary` и `tint`.** `surface` подписан как «Фон и поверхности» (панели, диалоги, карточки), `tint` — как «Оттенок фона страницы» с режимом «авто». У опциональных полей явный флаг «авто»: выведенный цвет показывается, но не записывается в seed без действия пользователя. Так покрыты и формулировка шага «фон», и полная модель seed канона §7.
5. **Проверка идёт слоями:** hex-гейт поля → `ThemeSeedsValidator` (форма) → `ThemeSeedAdvisor` (пары seed и точные числа) → `ThemeCompiler` (производные инварианты). Нельзя отдавать пользователю сырое исключение компилятора как единственный диагноз.
6. **Ошибки блокируют сохранение, предупреждения — нет.** Авто-подстройка не срабатывает молча при сохранении: она явное действие, показывает `из → в`, применяется к черновику и имеет один шаг «Вернуть».
7. **Предпросмотр — локальный остров, а не смена темы приложения.** Скомпилированный черновик регистрируется в `themes.value` Vuetify под постоянным ref `theme-preview` и оборачивается `v-theme-provider` только вокруг образца. `theme.name`, реестр тем, кэш и назначения страниц не меняются.
8. **Образец предпросмотра — новый компактный `ThemePreviewSample` без телепортов.** `ThemeComponentSamples` из DEV-галереи содержит `v-dialog`/`v-menu`/`v-snackbar`/`v-tooltip`, которые телепортируются в `body` и выпадают из scoped-провайдера; переиспользовать его 1:1 нельзя.
9. **Store: `renameTheme` заменяется на `updateTheme(themeId, patch)`.** `UserThemePatch` уже несёт `title?` и `seeds?`, API шага 5 уже принимает оба. `createTheme`/`updateTheme`/`deleteTheme` начинают ловить ошибку, писать её в `error` и пробрасывать наружу: сейчас у них только `try/finally`, поэтому глобальный `error` при отказе остаётся пустым.
10. **Уникальность названия:** trim, длина по code points 1..255; точное совпадение с другой темой — ошибка; совпадение без учёта регистра — предупреждение (MySQL-коллация может считать его дублем). Сервер остаётся финальным арбитром (`THEME_DUPLICATE`).
11. **Защита от дублей двойная:** точный дубль seed (каноническая строка без учёта регистра) блокирует сохранение и называет существующую тему; сравнение идёт только с пользовательскими темами, исключая редактируемую и тему-источник клона при create; повторный submit блокируется `saving` и локальным `isSubmitting`.
12. **Лимит 20 проверяется и на клиенте, и сервером.** `canCreateTheme` гасит кнопку создания; редактор в create-режиме дополнительно блокирует сохранение при достигнутом лимите; ответ `THEME_LIMIT` показывается текстом из `THEME_ERROR_MESSAGES`.
13. **После успешного create/update/delete профиль повторно применяет резолв текущего маршрута.** `replaceUserThemes` инвалидирует скомпилированные определения, но не переписывает `themes.value` Vuetify сам по себе; без повторного `applyForRoute` активная тема осталась бы визуально старой.
14. **Никаких новых токенов и сырых цветов в новых компонентах.** Только семантические токены и канонические пропы; `npm run theme:ratchet` остаётся зелёным.

---

## 3. Проверенные факты

### 3.1 Компилятор и валидатор seed

- `Core/UI/Service/Theme/ThemeCompiler.ts` (394 строки):
  - `compile(seeds)` (L26) сам нормализует seed: белый список `SEED_KEYS`, `schemaVersion`, `mode`, `#RRGGBB`, запрет чистых `#ffffff`/`#000000` в `surface`/`tint` для соответствующего режима (`normalizeSeeds`, L132).
  - Деривация: `background` (L195–213), `surface-raised`, `surface-variant`, `surface-inverse`, `secondary` (если не задан), `border`/`border-strong`/`divider`, `primary-hover`, `primary-container`, фиксированные семейства feedback, все `on-*` через `pickAccessibleOn`, `scrollbar`, `focus-ring`, `shadow-color`.
  - `assertPaletteContrast` (L345–394) бросает обычный `Error` с русским текстом на первом нарушении; список из 30 пар (L346–377) включает `on-*`, контейнеры, `on-surface/surface` и `/background` (7), `primary/surface`, `primary/background`, `secondary/surface`, `secondary/background` (4.5), `error…info/surface` (3), `border/surface` (1.4), `border-strong/surface` и `focus-ring/background` (3), `on-surface-inverse/surface-inverse`; отдельно требует `divider` слабее `border`.
  - `ensureContrast` (L329) и `ColorMathService.pickAccessibleOn` (L95–109) после 20 сдвигов бросают «Не удалось подобрать…».
  - Ошибки не структурированы: это строки, а не поля. Парсить их для UI нельзя.
- `Core/UI/Service/Theme/ThemeSeedsValidator.ts` (73 строки): проверяет только форму — объект, белый список ключей, `schemaVersion === 1`, `mode` из перечисления, `primary`/`surface` обязательны, `secondary`/`tint` опциональны, каждый цвет строго `#RRGGBB`; бросает `ThemeApiError('THEME_INVALID', …)`. Регистр hex сохраняет, контраст не проверяет.
- `Core/UI/Service/Theme/ColorMathService.ts` (174 строки) уже даёт всё нужное: `parseHex`, `toHex`, `mix`, `shiftLightness`, `getLightness`, `getRelativeLuminance`, `getContrast` (WCAG 2.x, L86), `pickAccessibleOn` (L95).
- `Core/UI/Constant/Theme/Compiler/CONTRAST_THRESHOLDS.ts`: `text 4.5`, `largeText 3`, `border 3`, `onSurface 7`, `scrollbar 1.5`.
- `Core/UI/Constant/Theme/Compiler/THEME_COMPILER_CONFIG.ts`: `onShiftStep 0.05`, `onMaxShifts 20`, доли смесей, `lightExtreme '#ffffff'`, `darkExtreme '#000000'` и т.д.
- `Core/UI/Constant/Theme/Schema/SEED_KEYS.ts`: `schemaVersion`, `mode`, `primary`, `surface`, `secondary`, `tint`; `CURRENT_SEED_SCHEMA_VERSION = 1`.

### 3.2 Предпросмотр, компоненты и Vuetify

- Vuetify `3.12.11`. `v-theme-provider` принимает только строку-имя темы (`VThemeProvider.d.ts`), а `provideTheme` берёт `theme.themes.value[name]` и добавляет класс `v-theme--<name>` (`node_modules/vuetify/lib/composables/theme.js`). CSS для класса генерируется из `themes.value`, поэтому черновик должен быть зарегистрирован в этой карте, а не только передан пропом.
- `with-background` у провайдера даёт `background: rgb(var(--v-theme-background))` и `color: rgb(var(--v-theme-on-background))` (`VThemeProvider.css`).
- В проекте `v-theme-provider` пока не используется (поиск по `src` пуст).
- `Core/UI/Component/Theme/ThemeGalleryDialog.vue` (81 строка) — модель предпросмотра: `useThemePreview` отдаёт `activeRef`, `themes`, `applyTheme`, `palette`; выбор темы применяет её глобально.
- `Core/UI/Composables/useThemePreview.ts` (28 строк): `palette = { ...compiled.colors, 'focus-ring': compiled.variables['focus-ring-color'], 'shadow-color': compiled.variables['shadow-color'] }`.
- `Core/UI/Component/Theme/ThemeTokenSwatches.vue` (53 строки) принимает готовую `ThemePalette` и рисует 39 токенов.
- `Core/UI/Component/Theme/ThemeComponentSamples.vue` (252 строки) содержит телепортируемые `v-menu` (L75, L84), `v-dialog` (L95, L103), `v-tooltip` (L202), `v-snackbar` (L209) — внутри локального провайдера они потеряют тему.
- `ThemeManager.mergeWithBase` (L192–200) уже умеет сливать определение с базовой темой `light`/`dark`; `ensureRegistered` (L175–190) делает это для реальных тем.

### 3.3 Профиль, store и API

- `Core/UI/Component/Theme/ThemeProfileSection.vue` (326 строк):
  - `openCreate` (L113–119) и `openRename` (L121–127) открывают `ThemeTitleDialog`;
  - `submitTitle` (L129–146): в create-режиме берёт `sourceTheme.value?.seeds` (активная тема) и сразу вызывает `store.createTheme(title, seeds)`; в rename — `store.renameTheme(id, title)`;
  - `sourceTheme` (L22–24) — тема по `activeRef`; удаление уже реализовано отдельным диалогом (L281–307).
- `Core/UI/Component/Theme/ThemeTitleDialog.vue` (143 строки): единственная логика — название; `validationError` (L48–58) проверяет пустоту и 255 code points; в create-режиме показывает «Будет создана копия темы …» и свотчи seed (L98–109).
- `Core/UI/Component/Theme/ThemeUserThemeList.vue` (185 строк): эмиты `select`/`rename`/`delete`/`create` (L17–22), кнопка «Создать тему» с гейтом `maxReached || saving || actionsDisabled` (L54–63), действия «Применить»/«Переименовать»/«Удалить» (L86–118).
- `Core/UI/Store/theme.ts` (386 строк):
  - `canCreateTheme` — `userThemes.length < 20` (L46);
  - `createTheme` (L275–295), `renameTheme` (L297–320), `deleteTheme` (L322–346) пессимистичны, но у всех только `try/finally`: при отказе `error` не заполняется, исключение уходит вызывающему;
  - `persistCache` (L54–75) пишет снимок тем и состояние страниц; `deleteTheme` чистит default/pageThemes и пересчитывает активную тему.
- `Core/UI/Interface/Theme/IThemeApi.ts` (15 строк): семь методов, `updateTheme(themeId, patch: UserThemePatch)` на L10.
- `Core/UI/Service/Theme/ThemeApi.ts` (82 строки): `updateTheme` (L30–41) отправляет `{ themeId, title?, seeds? }` в `theme.update`.
- `Core/UI/Dto/Theme/UserThemePatch.ts`: `{ title?: string; seeds?: ThemeSeeds }`; `NewUserTheme.ts`: `{ title, seeds }`.
- `Core/UI/Mock/mockThemes.ts` (200 строк): уже поддерживает `mockUpdateTheme` с seed (L141–161), уникальность названия (L84–88), лимит 20 (L129–131) и `themeSeedsValidator` (L132, L156).
- `THEME_ACCOUNT_LIMITS`: `maxThemesPerUser: 20`, `titleMaxLength: 255` — зеркало `ThemeLimits` бэкенда.

### 3.4 Текущий поток создания (шаг 6)

Сейчас «Создать тему» — это диалог названия, за которым немедленно следует `theme.create` с seed активной темы. Пользователь не видит и не выбирает цвета до сохранения; после сохранения тема появляется в списке, но не применяется. Редактор шага 8 меняет ровно это место: seed становится редактируемым черновиком до первого запроса, а название можно поменять позже в том же диалоге.

### 3.5 Бэкенд-контракт (напоминание, не меняется)

- `www/mifrial/modules/Core/Theme/Value/ThemeSeeds.php`: строгая форма, белый список ключей, `mode` из перечисления, hex `#RRGGBB`, поддерживаемая `schemaVersion`; hex нормализуется к верхнему регистру (`normalizeHex`, L98–105).
- `ThemeLimits.php`: 20 тем, 255 символов названия, `SEED_SCHEMA_VERSION = 1`.
- `Service/Themes.php`: `add` с лимитом в транзакции (L88) и `update` с уникальностью названия и владением (L120); `THEME_DUPLICATE`/`THEME_LIMIT`/`THEME_NOT_FOUND` — коды конверта.
- Контраст на бэкенде **не проверяется нигде** (`grep contrast` по `Core/Theme` пуст): сервер примет форму-валидный, но нечитаемый seed. Клиентский компилятор и редактор — единственный контрастный гейт; серверные проверки остаются финальными для формы, лимита и дубля названия.

---

## 4. Модель редактора и файлы

### 4.1 Поток данных

```text
UserTheme / AppTheme (store, реестр)
        │  sanitize()          ThemeSeedsValidator + hex-нормализация
        ▼
   черновик ThemeSeeds  ──► ThemeSeedAdvisor.check() ──► ThemeSeedCheck
        │                        │                        │ issues / palette / compiled
        │                        └── suggest() ──► ThemeSeedSuggestion (явная кнопка)
        │
        ├──► useThemeDraftPreview: ThemeManager.applyPreview(compiled) под ref `theme-preview`
        │                          (только валидный compiled; debounce; clear на закрытии)
        └──► Save: { title, seeds } ──► ThemeProfileSection ──► store.createTheme/updateTheme
                                                               └── theme.create/theme.update
```

### 4.2 Новые файлы

```text
Core/UI/
├── Component/Theme/
│   ├── ThemeEditorDialog.vue      // диалог: название, форма, предпросмотр, диагностика, футер
│   ├── ThemeSeedForm.vue          // режим + 4 цветовых поля; эмитит patch ThemeSeeds
│   ├── ThemeColorField.vue        // нативный color input + hex-текст + label/error
│   ├── ThemeContrastReport.vue    // ошибки/предупреждения парами и числами + «Подстроить»
│   └── ThemePreviewSample.vue     // компактный образец UI без телепортов
├── Composables/
│   ├── useThemeEditor.ts          // черновик, проверки, название, дубли, canSave, adjust/undo
│   └── useThemeDraftPreview.ts    // жизненный цикл preview-ref: debounce, apply, clear
├── Constant/Theme/
│   ├── Compiler/CONTRAST_PAIRS.ts // единый список пар для компилятора и advisor
│   ├── Editor/THEME_EDITOR_CONFIG.ts
│   ├── Editor/THEME_EDITOR_DEFAULTS.ts
│   └── Registry/THEME_PREVIEW_REF.ts
├── Dto/Theme/
│   ├── ThemeEditorConfig.ts
│   ├── ThemeSeedIssue.ts
│   ├── ThemeSeedCheck.ts
│   ├── ThemeSeedSuggestion.ts
│   └── ThemeSeedAdjustment.ts
├── Enum/Theme/
│   ├── SeedField.ts
│   └── ThemeSeedIssueCode.ts
└── Service/
    ├── Theme/ThemeSeedAdvisor.ts
    └── Instance/themeSeedAdvisor.ts
```

Изменяемые файлы:

```text
Core/UI/Service/Theme/ThemeCompiler.ts     // вынести CONTRAST_PAIRS, публичный resolveBackground
Core/UI/Service/Theme/ThemeManager.ts      // applyPreview/clearPreview поверх mergeWithBase
Core/UI/Store/theme.ts                     // updateTheme вместо renameTheme; error в catch
Core/UI/Component/Theme/ThemeProfileSection.vue
Core/UI/Component/Theme/ThemeUserThemeList.vue
Core/UI/Utils/debounce.ts                  // .cancel() для снятия отложенного preview
```

Удаляемый файл (после того как редактор закрыл его сценарии): `Component/Theme/ThemeTitleDialog.vue` и его тест.

### 4.3 DTO, enum и константы

```ts
// Enum/Theme/SeedField.ts
export type SeedField = 'mode' | 'primary' | 'surface' | 'secondary' | 'tint';

// Enum/Theme/ThemeSeedIssueCode.ts
export type ThemeSeedIssueCode =
  | 'invalid-form'
  | 'surface-extreme'
  | 'surface-mid'
  | 'contrast'
  | 'near-threshold'
  | 'feedback-text'
  | 'mode-mismatch'
  | 'tint-ignored'
  | 'accent-equal'
  | 'adjust-failed';

// Dto/Theme/ThemeSeedIssue.ts
export interface ThemeSeedIssue {
  code: ThemeSeedIssueCode;
  severity: 'error' | 'warning';
  field: SeedField | null;
  message: string;
  pair?: string;
  actual?: number;
  required?: number;
}

// Dto/Theme/ThemeSeedCheck.ts
export interface ThemeSeedCheck {
  seeds: ThemeSeeds;
  compiled: CompiledTheme | null;
  palette: ThemePalette | null;
  issues: ThemeSeedIssue[];
}

// Dto/Theme/ThemeSeedAdjustment.ts
export interface ThemeSeedAdjustment {
  field: SeedField;
  from: string;
  to: string;
}

// Dto/Theme/ThemeSeedSuggestion.ts
export interface ThemeSeedSuggestion {
  seeds: ThemeSeeds;
  adjustments: ThemeSeedAdjustment[];
}

// Dto/Theme/ThemeEditorConfig.ts
export interface ThemeEditorConfig {
  previewDebounceMs: number;
  warnMarginText: number;
  warnMarginLargeText: number;
  adjustStep: number;
  adjustMaxSteps: number;
  lightModeMinLightness: number;
  darkModeMaxLightness: number;
}
```

`THEME_EDITOR_CONFIG` (значения стартовые и правятся тестами): `previewDebounceMs: 150`, `warnMarginText: 0.5`, `warnMarginLargeText: 0.3`, `adjustStep: 0.05`, `adjustMaxSteps: 12`, `lightModeMinLightness: 0.4`, `darkModeMaxLightness: 0.6`.

`THEME_EDITOR_DEFAULTS` вычисляется из `BUILTIN_THEMES` как seed глобальной дефолтной темы (`GLOBAL_DEFAULT_THEME_REF`, сейчас `fairy`) и клонируется при выдаче: файл не хранит вторую копию канонических цветов.

`THEME_PREVIEW_REF = 'theme-preview'`: валидный CSS-идентификатор, не пересекается с `user-<id>`, встроенными ref и `RESERVED_THEME_REFS`. В реестр приложения он не попадает никогда.

### 4.4 Сервис `ThemeSeedAdvisor`

```ts
export class ThemeSeedAdvisor {
  constructor(
    private readonly colorMath: ColorMathService,
    private readonly compiler: ThemeCompiler,
    private readonly seedsValidator: ThemeSeedsValidator,
    private readonly thresholds: ContrastThresholds,
    private readonly config: ThemeEditorConfig,
  ) {}

  /** Возвращает каноническую форму seed или бросает ThemeApiError(THEME_INVALID). */
  sanitize(value: unknown): ThemeSeeds;

  /** Диагностика уже канонического по форме seed. Чистая и детерминированная. */
  check(seeds: ThemeSeeds): ThemeSeedCheck;

  /** Детерминированный подбор исправления для невалидного seed; null — не удалось. */
  suggest(seeds: ThemeSeeds): ThemeSeedSuggestion | null;
}
```

`ThemeSeedCheck.palette` собирается явно: `{ ...compiled.colors, 'focus-ring': compiled.variables['focus-ring-color'], 'shadow-color': compiled.variables['shadow-color'] }`. Spread `compiled.variables` целиком запрещён: кроме двух цветов там `border-color`/`border-opacity`, которых в `ThemePalette` нет.

`ThemeCompiler` получает два точечных публичных члена без изменения формул:

```ts
/** Фон страницы по правилу §5.2 канона (тот же deriveBackground). */
resolveBackground(seeds: ThemeSeeds): string;
```

Список пар выносится в `CONTRAST_PAIRS` (тип `readonly (readonly [SemanticToken, SemanticToken, number])[]`) и используется и в `assertPaletteContrast`, и в тестах, и в advisor для предупреждений. Это перенос константы в `Constant/` по правилам фронтенда, а не изменение поведения: `COMPILER_VERSION` не растёт.

`ThemeManager` получает:

```ts
/** Регистрирует скомпилированный черновик как `theme-preview` для локального провайдера. */
applyPreview(theme: ThemeApplyPort, compiled: CompiledTheme): void;

/** Удаляет только `theme-preview`; текущую тему не меняет. */
clearPreview(theme: ThemeApplyPort): void;
```

---

## 5. UI редактора

### 5.1 Диалог и компоновка

`ThemeEditorDialog.vue`:

- `v-dialog` с `max-width="960"`, `scrollable`, на мобильном — fullscreen;
- заголовок: «Новая тема» / «Редактировать тему»;
- две колонки на широком экране, одна на узком: слева название и форма seed, справа предпросмотр и диагностика;
- футер: «Отмена», «Сохранить» (`:loading="loading"`, disabled по `!canSave`);
- при закрытии с несохранёнными изменениями — подтверждение «Отменить изменения?» (не терять ввод молча);
- локальная ошибка сохранения — `v-alert type="error" role="alert"` над футером; текст из `themeErrorPresenter`.

Props: `modelValue`, `mode: 'create' | 'edit'`, `theme: UserTheme | null`, `sourceTheme: AppTheme | null`, `themes: UserTheme[]`, `loading`, `error`.
Emits: `update:modelValue`, `save: [{ title: string; seeds: ThemeSeeds }]`.

Диалог сам store не зовёт: сохранение выполняет `ThemeProfileSection`, как и раньше для диалогов имени/удаления.

### 5.2 Поля seed

| Контрол | Seed | Обязательность | Поведение |
|---|---|---|---|
| Режим: «Светлая» / «Тёмная» | `mode` | да | Радиогруппа с `fieldset`/`legend`; смена режима не меняет цвета, но пересчитывает диагностику |
| Фон и поверхности | `surface` | да | Цветовой пикер + hex-текст; подпись-подсказка «панели, диалоги, карточки» |
| Основной цвет | `primary` | да | Пикер + hex |
| Дополнительный цвет | `secondary` | нет | Явный флаг «авто»: у нативного пикера нет пустого значения. В авто показывается выведенный цвет, но ключ не пишется; первое действие пользователя снимает флаг, «Сбросить в авто» ставит его обратно и убирает ключ |
| Оттенок фона страницы | `tint` | нет | То же; в авто показывает выведенный `background` и подсказку «фон выводится автоматически из поверхности» |

`ThemeColorField.vue`:

- нативный `<input type="color">` связан с `v-text-field` через `id`/`for` и общее значение;
- у поля есть явный проп `isAuto` (только для `secondary`/`tint`): в авто пикер показывает выведенный цвет как подсказку, но **не эмитит** его; любое действие пользователя (ввод hex или выбор цвета) сначала снимает флаг и только потом эмитит значение, «Сбросить в авто» ставит флаг обратно и убирает ключ из seed;
- открытие редактора без действий не добавляет `secondary`/`tint` в seed (тест «открыл и не трогал → ключа нет»);
- hex-текст фильтрует ввод до `#` + 6 hex-символов, показывает ошибку при неполном/невалидном значении и **не эмитит** невалидное значение (черновик всегда формы-валиден);
- на blur значение нормализуется к нижнему регистру `#rrggbb`; `aria-describedby` указывает на ошибку и подсказку;
- пустое значение допустимо только для опциональных полей в состоянии «авто» (ключ не пишется).

### 5.3 Живой предпросмотр

`useThemeDraftPreview.ts`:

- `const theme = useTheme()` (инъекция Vuetify в setup диалога);
- принимает `isOpen: Ref<boolean>` (ref `modelValue` диалога) и `compiled: Ref<CompiledTheme | null>`; `v-dialog` после первого открытия остаётся смонтированным (`VOverlay` переключает `v-show`), поэтому очистка привязана к переходу `isOpen` в `false`, а не только к размонтированию;
- смотрит на `compiled`; при валидном результате вызывает `themeManager.applyPreview(theme, compiled)`, при невалидном — не трогает последний валидный предпросмотр;
- вызов debounce-ится `THEME_EDITOR_CONFIG.previewDebounceMs`: `input type="color"` сыпет событиями при перетаскивании, а Vuetify перегенерирует таблицу стилей всех тем на каждое изменение `themes.value`;
- при `isOpen === false` и при размонтировании: `debounced.cancel()` и `themeManager.clearPreview(theme)`; отложенный вызов после очистки не должен зарегистрировать `theme-preview` (покрыто тестом);
- возвращает `previewRef` и `hasPreview` (для заглушки «Предпросмотр появится после исправления ошибок», если валидной палитры ещё не было).

Разметка предпросмотра:

```vue
<v-theme-provider :theme="previewRef" with-background class="editor__preview-surface">
  <ThemePreviewSample />
</v-theme-provider>
<ThemeTokenSwatches v-if="check.palette" :palette="check.palette" />
```

`ThemePreviewSample.vue` показывает только локальные (не телепортируемые) компоненты: карточку с текстом, кнопки flat/tonal/outlined/text/disabled, четыре tonal-alert, чипы, текстовое поле, вкладки, список, таблицу, прогресс, divider, badge и иконки на `primary`/`secondary`/`surface-inverse`. Это даёт проверку основных ролей токенов без утечки за пределы провайдера.

Провайдер не участвует в разрешении темы страницы: `theme.name` не меняется, `afterEach`/резолвер его не видят. Это локальный образец, а не механизм темы (канон §8, §12).

### 5.4 Доступность

- Режим — настоящая радиогруппа с `legend`; каждое цветовое поле имеет видимый `label` и связанный `id`.
- Ошибки полей — текстом и иконкой, не только цветом; `role="alert"` для блокирующих, `aria-live="polite"` для отчёта контраста.
- Отчёт контраста показывает пару и числа текстом (`primary/surface: 3.10 < 4.5`), а не только красный свотч.
- Кнопка «Подстроить» объявляет, что изменится (список `из → в`), и доступна с клавиатуры; «Вернуть» возвращает черновик.
- `v-dialog` получает доступное имя через `aria-labelledby` на заголовок диалога (у самого `v-dialog` имени нет).
- Фокус при открытии ставится в поле названия по событию `afterEnter`; диалог открывается программно, поэтому активатора у Vuetify нет и автоматическое восстановление фокуса не сработает (`VDialog` фокусирует только `activatorEl`). Кнопка-триггер сохраняется до открытия и получает фокус вручную после закрытия.
- Образец предпросмотра содержит интерактивные `v-btn`/`v-text-field`/`v-tabs`, поэтому он не «не перехватывает фокус»: обёртка образца делается `inert` (и `aria-hidden` для декоративной демонстрации), чтобы Tab не уходил в демо-элементы; отчёт и поля формы остаются фокусируемыми.
- Декоративные свотчи скрыты `aria-hidden`.

---

## 6. Валидация, предупреждения и авто-подстройка

### 6.1 Слои проверки

1. **Поле:** допустим только `#RRGGBB`; незавершённый текст не попадает в черновик.
2. **Форма:** `ThemeSeedsValidator.validate` на каждом изменении черновика (защита от программных ошибок и будущих источников seed) и перед сохранением.
3. **Семантика seed:** `ThemeSeedAdvisor.check`:
   - нормализация hex к нижнему регистру;
   - запрет чистого `#ffffff`/`#000000` в `surface`/`tint` для режима;
   - проверка «поверхность слишком средняя»: если даже чёрный и белый не дают `on-surface/surface ≥ 7`;
   - прямые пары seed (таблица §6.2);
   - предупреждения о режиме/оттенке/одинаковых акцентах.
4. **Компилятор:** `themeCompiler.compile` как оракул производных пар. Успех даёт полную палитру; отказ даёт ошибку с техническим текстом компилятора и уже собранными прямыми диагнозами. Нечитаемый акцент отдельной диагностики не имеет: если `on-*` для `primary`/`secondary` подобрать невозможно, это ловится ошибкой компилятора.

`check` не бросает исключений на пользовательских данных: любой отказ компилятора превращается в `ThemeSeedIssue` с `severity: 'error'`.

### 6.2 Пары и пороги

Прямые пары seed (проверяет advisor, повторяет компилятор):

| Пара | Порог | При нарушении |
|---|---|---|
| `primary/surface` | 4.5 | error `contrast`, field `primary` |
| `primary/background` | 4.5 | error `contrast`, field `primary` |
| `secondary/surface` | 4.5 | error `contrast`, field `secondary` |
| `secondary/background` | 4.5 | error `contrast`, field `secondary` |

`background` для светлой темы — `tint ?? surface`, для тёмной — по правилу `resolveBackground` компилятора.

Производные инварианты (окончательно решает компилятор): `on-primary/primary`, `on-secondary/secondary`, `on-surface/surface` и `/background` ≥ 7, `on-background/background` ≥ 7, `on-surface-variant/surface` ≥ 4.5, контейнеры и `on-*-container` ≥ 4.5, `border` ≥ 1.4, `border-strong`/`focus-ring` ≥ 3, `on-surface-inverse/surface-inverse` ≥ 4.5, `divider` слабее `border`.

Предупреждения (не блокируют сохранение):

| Код | Условие |
|---|---|
| `near-threshold` | Любая пара из `CONTRAST_PAIRS` проходит, но `actual < required + warnMargin` (0.5 для текстовых порогов 4.5 и 7, 0.3 для 3) |
| `feedback-text` | `error`/`warning`/`success`/`info` к `surface` ≥ 3 (компилятор), но < 4.5 как цвет текста |
| `mode-mismatch` | `light` при светлоте поверхности ниже `lightModeMinLightness`, `dark` — выше `darkModeMaxLightness` |
| `tint-ignored` | Тёмная тема и `tint` ближе 4% к `surface`: компилятор выведет фон сам, оттенок пользователя не применится |
| `accent-equal` | `primary` и `secondary` совпадают |

`adjust-failed` в `check` не формируется: `check` не знает результата `suggest()` без дорогого перебора. Эту диагностику создаёт редактор после неудачного нажатия «Подстроить» (см. §6.3).

### 6.3 Авто-подстройка

`suggest(seeds)` — чистая детерминированная функция, вызывается только кнопкой «Подстроить»:

1. Если есть `mode-mismatch` и seed с противоположным режимом компилируется — предлагается смена режима (самое вероятное намерение пользователя), `adjustment.field = 'mode'`.
2. Иначе для `primary`, затем для `secondary` (если задан): на каждом шаге до `adjustMaxSteps` цвет сдвигается по HSL-светлоте на `adjustStep` в сторону, увеличивающую минимум из `contrast(color, surface)` и `contrast(color, background)`; каждый кандидат проверяется полным `compile`.
3. Первый кандидат, который компилируется целиком, возвращается как `ThemeSeedSuggestion` с полным списком `from → to`.
4. Если ничего не подошло — `null`; редактор добавляет диагностику `adjust-failed` и совет изменить `surface`/`tint`/режим вручную.

Ограничения: меняются только `primary`, `secondary` или режим; `surface` и `tint` не переписываются молча. Шаги ограничены, результат показывается пользователю, есть один откат. Сохранение с ошибками невозможно: «Подстроить» лишь приводит черновик к валидному виду.

### 6.4 Санитизация seed на клиенте

`sanitize(value)`:

1. `seedsValidator.validate(value)` — форма, белый список, `schemaVersion`, `mode`, `#RRGGBB` обязательных/опциональных.
2. Каждый присутствующий цвет проходит `colorMath.toHex(colorMath.parseHex(color))` → канонический нижний регистр `#rrggbb`.
3. Возвращается новый объект в порядке ключей `schemaVersion`, `mode`, `primary`, `surface`, `secondary?`, `tint?`; лишние ключи отклоняются валидатором на шаге 1, пустая строка опционального поля не допускается (форма обязана передать `undefined`).
4. Название: `trim`, длина `[...title].length` 1..255; других преобразований нет.

Почему это нужно, если бэкенд валидирует: сервер проверяет только форму и нормализует регистр hex (верхний), но не контраст; клиент обязан не отправить нечитаемый seed и не уронить предпросмотр. Ошибка сервера (`THEME_INVALID`, `THEME_DUPLICATE`, `THEME_LIMIT`) остаётся финальной и показывается через `ThemeErrorPresenter`.

---

## 7. Создание, изменение, переименование и удаление

### 7.1 Переход от шага 6

| | Шаг 6 | Шаг 8 |
|---|---|---|
| Создание | Диалог имени → немедленный `theme.create` с seed активной темы | Редактор с черновиком seed активной темы (только старт) → правка → один `theme.create` по «Сохранить» |
| Переименование | Отдельный `ThemeTitleDialog` → `renameTheme` | Поле названия в редакторе → `updateTheme(id, { title })` |
| Изменение цветов | Невозможно | Редактор → `updateTheme(id, { seeds })` |
| Удаление | Диалог подтверждения | Без изменений |

Стартовый черновик клонируется (`structuredClone`), активная тема не мутируется. Если активной темы нет или она не найдена в реестре, берётся `THEME_EDITOR_DEFAULTS`.

### 7.2 Сценарии

- **Создать:** «Создать тему» в списке → `openCreate()` в профиле → редактор `mode='create'`, название пустое, seed = клон активной/дефолтной. «Сохранить» вызывает `store.createTheme(title, seeds)`; при успехе диалог закрывается, список обновляется, тема **не** применяется автоматически (пользователь может нажать «Применить»).
- **Изменить:** «Изменить» в строке темы → `mode='edit'`, поля из `UserTheme`. «Сохранить» сравнивает `sanitize(draft)` с `sanitize(initialSnapshot)` (оба в нижнем регистре, поэтому серверный `#RRGGBB` верхнего регистра не считается изменением) и trim-название с исходным; в патч попадают только реально изменённые поля. Пустой патч просто закрывает диалог без запроса.
- **Переименовать:** то же действие с изменённым только названием; отдельная кнопка «Переименовать» уходит из списка.
- **Удалить:** существующий диалог подтверждения; после успеха `applyCurrentRouteTheme()` уже вызывается.
- **Отмена:** черновик отбрасывается; при изменениях — подтверждение.

### 7.3 Лимит, уникальность, дубли

- **Лимит 20:** `store.canCreateTheme` гасит кнопку создания и показывает текст лимита; редактор в create-режиме при `themes.length >= 20` показывает баннер и блокирует сохранение. Гонку закрывает сервер (`THEME_LIMIT`).
- **Уникальность названия:** точное совпадение trim-названия с другой темой (кроме редактируемой) — ошибка поля. Совпадение без учёта регистра (`toLocaleLowerCase('ru')`) — предупреждение: коллация MySQL может отклонить его как дубль. Финальное слово за сервером.
- **Дубль seed:** каноническая строка `mode|primary|surface|secondary|tint` в нижнем регистре сравнивается только с пользовательскими темами (`store.userThemes`), исключая редактируемую тему (режим edit) и тему-источник клона (режим create). Поэтому создание из клона не блокируется сразу: до первого изменения черновик совпадает с источником, но источник исключён. После изменения seed сравнение идёт с тем же набором. Точный дубль блокирует сохранение: «Такая тема уже есть: «Название»».
- **Двойной submit:** `store.saving` и локальный `isSubmitting` отключают кнопку; create/update пессимистичны, поэтому второй запрос не уйдёт.

---

## 8. Store и обработка ошибок API

### 8.1 Действия

| Действие | API | Поведение после успеха | Ошибка |
|---|---|---|---|
| `createTheme(title, seeds)` | `theme.create` | добавить в `userThemes`, `replaceUserThemes`, `persistCache` | `error = present(caught)`, `throw`; список не меняется |
| `updateTheme(themeId, patch)` | `theme.update` | заменить запись, `replaceUserThemes`, `persistCache` | то же; локальное состояние не меняется |
| `deleteTheme(themeId)` | `theme.delete` | удалить, почистить `defaultThemeRef`/`pageThemes`/активный кэш, `persistCache` | `error`, `throw` |
| `setDefaultTheme` (шаг 6) | `theme.setDefault` | оптимистично, откат | без изменений |

`updateTheme(themeId: number, patch: UserThemePatch): Promise<UserTheme>` заменяет `renameTheme`; вызовы и тесты обновляются. В том же этапе 5 `ThemeProfileSection.vue:139` переводится с `store.renameTheme(id, title)` на `store.updateTheme(id, { title })` без временного алиаса: иначе `vue-tsc` зелёный, а мёртвый путь остаётся. `generation`/`requestGeneration` сохраняются: ответ после `clearAccount` не пишет в гостевой store, кэш и реестр.

### 8.2 Ошибки и гонки

- Все три CRUD-действия теперь имеют `catch`, который при актуальном поколении пишет `error` и всегда пробрасывает исключение; вызывающий (профиль/редактор) показывает локальный текст и не теряет черновик.
- `THEME_DUPLICATE`, `THEME_LIMIT`, `THEME_NOT_FOUND`, `THEME_INVALID`, `THEME_CONFLICT`, `CSRF`, `AUTH_REQUIRED` переводятся `ThemeErrorPresenter`. При `THEME_CONFLICT` черновик остаётся открытым: можно повторить или отменить и перечитать список.
- `saving` глобальный: действия редактора, удаления и смены default не пересекаются.
- Если ответ пришёл после смены аккаунта, store его не применяет (generation guard); редактор закрывается только по успешному ответу текущего поколения, поэтому перед закрытием сверяется, что `store.accountUserId` не изменился.

### 8.3 После сохранения

`ThemeProfileSection` после `createTheme`/`updateTheme`/`deleteTheme` вызывает `applyCurrentRouteTheme()`:

- `replaceUserThemes` инвалидирует скомпилированные определения, но `themes.value` Vuetify обновится только при следующем `applyTheme`;
- если тема активна, тот же ref перерисуется новой палитрой;
- если тема default/page-назначена, резолвер выберет её на текущем маршруте;
- если тема не участвует, вызов идемпотентен.

---

## 9. Тесты

| Файл | Что проверяется |
|---|---|
| `Core/UI/__tests__/Service/Theme/ThemeSeedAdvisor.test.ts` | `sanitize`: верхний регистр → нижний, отсутствующий опциональный ключ не появляется, пустая строка опционального поля → `THEME_INVALID`, лишний ключ/битый hex/чужой mode/schemaVersion → `THEME_INVALID`; `check` на пяти канонических seed: нет ошибок, палитра из 39 токенов; крайние `#ffffff`/`#000000`; средняя поверхность; низкий контраст primary/secondary к surface и к tint; near-threshold warning; feedback-text warning; mode-mismatch; tint-ignored; accent-equal; `suggest` детерминирован, не мутирует вход, предлагаемый seed компилируется, список adjustments точен, для неподдающегося seed — `null` |
| `Core/UI/__tests__/Service/Theme/ThemeCompiler.test.ts` (расширение) | `CONTRAST_PAIRS` совпадает с каноническими порогами; `resolveBackground` совпадает с `compiled.colors.background` на всех фикстурах; каждый seed из `suggest` компилируется |
| `Core/UI/__tests__/Service/Theme/ThemeSeedsValidator.test.ts` (расширение) | Отсутствующий опциональный ключ не появляется в результате; пустая строка опционального поля отклоняется; регистр hex сохраняется (ответственность нормализации — у advisor); форма без изменений |
| `Core/UI/__tests__/Service/Theme/ThemeManager.test.ts` (расширение) | `applyPreview` регистрирует merged-определение под `theme-preview`, не меняет `name` и storage; повторный вызов заменяет; `clearPreview` удаляет только preview; ошибка компиляции не оставляет половину записи |
| `Core/UI/__tests__/Utils/debounce.test.ts` | Отложенный вызов, сброс таймера повторным вызовом, `cancel()` не вызывает функцию |
| `Core/UI/__tests__/Composables/useThemeDraftPreview.test.ts` | Валидный `compiled` → ровно один debounced `applyPreview`; невалидный → вызова нет; переход `isOpen` в `false` и размонтирование → `cancel()` + `clearPreview`; отложенный колбэк после очистки не регистрирует `theme-preview` |
| `Core/UI/__tests__/Composables/useThemeEditor.test.ts` | Сброс при открытии: create берёт активную тему, edit — свою; create-черновик не считается дублем темы-источника; `titleError` (пусто/255/точный дубль), `titleWarning` (регистр), `duplicateTheme` (seed), `canSave`, `isDirty`, `adjust`/`undoAdjust`, `patch` не теряет опциональные поля; авто-поля: открыл и не трогал → ключа нет |
| `Core/UI/__tests__/Component/Theme/ThemeColorField.test.ts` | Невалидный hex не эмитится; blur нормализует регистр; в авто выведенный цвет не эмитится, первое действие снимает флаг; «Сбросить в авто» убирает ключ; label/error связаны `aria-describedby` |
| `Core/UI/__tests__/Component/Theme/ThemeContrastReport.test.ts` | Ошибки и предупреждения разделены, пара и числа показаны текстом, `role="alert"`/`aria-live`, кнопка «Подстроить» доступна только при ошибках и эмитит событие, список `из → в` |
| `Core/UI/__tests__/Component/Theme/ThemeSeedForm.test.ts` | Смена режима эмитит полный seed; каждое цветовое поле эмитит канонический набор; авто-поле не эмитит выведенный цвет, первое действие снимает флаг, сброс возвращает авто; `disabled` блокирует эмиты |
| `Core/UI/__tests__/Component/Theme/ThemePreviewSample.test.ts` | Smoke-рендер со стабами Vuetify: секции образца на месте; стабы `v-dialog`/`v-menu`/`v-snackbar`/`v-tooltip` не вызываются (образец не должен телепортировать контент) |
| `Core/UI/__tests__/Component/Theme/ThemeEditorDialog.test.ts` | Create/edit префилл; смена полей; невалидный hex не эмитится и не меняет предпросмотр; ошибка контраста блокирует «Сохранить»; «Подстроить» применяет suggestion, неудачная попытка показывает `adjust-failed`; отмена с изменениями спрашивает подтверждение; `save` эмитит канонический seed; `loading`/`error`; заглушка без валидной палитры |
| `Core/UI/__tests__/Component/Theme/ThemeUserThemeList.test.ts` (обновление) | «Изменить» эмитит `edit(id)` вместо `rename`; гейты `saving`/`actionsDisabled`/`maxReached` не регрессируют |
| `Core/UI/__tests__/Component/Theme/ThemeProfileSection.test.ts` (обновление) | «Создать» открывает редактор, а не диалог имени; сохранение вызывает `createTheme` с отредактированным seed (не с клоном); «Изменить» вызывает `updateTheme(id, { title, seeds })`; изменение только title даёт патч только title (регистр hex не считается изменением); ошибка API показывается и не закрывает редактор; удаление и лимит без регрессий; после сохранения применяется резолв маршрута |
| `Core/UI/__tests__/Store/theme.test.ts` (обновление) | `updateTheme` пессимистичен: список/реестр/кэш после ответа; ошибка пишет `error` и пробрасывается; `createTheme`/`deleteTheme` тоже заполняют `error`; generation guard для update; `canCreateTheme` на 20 |
| `Core/UI/__tests__/Mock/mockThemes.test.ts` (расширение) | `mockUpdateTheme` меняет seed и название одновременно и сохраняет их в состоянии |

Правила прогона: `beforeEach` чистит `localStorage`, ставит `setActivePinia(createPinia())`, вызывает `resetRegisteredApis()`, `resetMockThemes()`, `themeManager.replaceUserThemes([])` и `pageThemeRegistry.clear()`; `afterEach` чистит `localStorage` и `vi.restoreAllMocks()`. Синглтоны при `isolate: false` сбрасываются явно. Компонентные тесты используют существующий паттерн стабов; preview-механика тестируется на уровне `ThemeManager` с фейковым `ThemeApplyPort`, а не через тяжёлый Vuetify-маунт.

---

## 10. Порядок работ

«Зелёно» = команда этапа успешна, новых нарушений ratchet нет, ручной smoke затронутых экранов без регрессий. Dev-сервер запускает пользователь.

| # | Этап | Работа | Команда | Зелёный результат |
|---|---|---|---|---|
| 1 | Baseline | Ничего не менять | `cd draft-front_1.2ds && npx vitest run src/modules/Core/UI/__tests__/Service/Theme src/modules/Core/UI/__tests__/Store/theme.test.ts src/modules/Core/UI/__tests__/Component/Theme && npm run theme:ratchet` | Текущие тесты тем зелёные, числа записаны в отчёт |
| 2 | Чистый слой | §4.3–4.4, §6: `CONTRAST_PAIRS`, `resolveBackground`, enum/DTO/конфиг, `ThemeSeedAdvisor` + singleton, тесты advisor и компилятора | `npx vitest run src/modules/Core/UI/__tests__/Service/Theme/ThemeSeedAdvisor.test.ts src/modules/Core/UI/__tests__/Service/Theme/ThemeCompiler.test.ts && npx vue-tsc --noEmit` | Все канонические seed валидны, диагностика и подбор детерминированы |
| 3 | Предпросмотр | §5.3, §4.4: `applyPreview`/`clearPreview`, `THEME_PREVIEW_REF`, `debounce.cancel` + тесты | `npx vitest run src/modules/Core/UI/__tests__/Service/Theme/ThemeManager.test.ts src/modules/Core/UI/__tests__/Utils/debounce.test.ts && npx vue-tsc --noEmit` | Preview не меняет текущую тему, кэш и storage; очистка полная |
| 4 | Композаблы | §5–7: `useThemeEditor`, `useThemeDraftPreview` (очистка по `isOpen === false` и размонтированию), тесты | `npx vitest run src/modules/Core/UI/__tests__/Composables/useThemeEditor.test.ts src/modules/Core/UI/__tests__/Composables/useThemeDraftPreview.test.ts && npx vue-tsc --noEmit` | Черновик сбрасывается, название/дубли/подстройка покрыты, preview не течёт после закрытия |
| 5 | Store | §8: `updateTheme`, `catch` в create/update/delete, замена `ThemeProfileSection.vue:139` на `store.updateTheme(id, { title })` без алиаса, обновление тестов store и профиля | `npx vitest run src/modules/Core/UI/__tests__/Store/theme.test.ts src/modules/Core/UI/__tests__/Mock/mockThemes.test.ts src/modules/Core/UI/__tests__/Component/Theme/ThemeProfileSection.test.ts && npx vue-tsc --noEmit` | Ошибки доходят до `error`, update меняет список/реестр/кэш, `vue-tsc` не видит мёртвого `renameTheme` |
| 6 | UI-листья | §5: `ThemeColorField`, `ThemeSeedForm`, `ThemePreviewSample`, `ThemeContrastReport` + тесты всех четырёх листовых компонентов | `npx vitest run src/modules/Core/UI/__tests__/Component/Theme && npx vue-tsc --noEmit` | Поля не эмитят мусор (тест), отчёт показывает числа и кнопку подстройки (тест), образец не телепортирует контент (тест) |
| 7 | Диалог редактора | §5.1: `ThemeEditorDialog` + тест | `npx vitest run src/modules/Core/UI/__tests__/Component/Theme/ThemeEditorDialog.test.ts` | Create/edit/сохранение/отмена/ошибки покрыты |
| 8 | Склейка профиля | §7: `ThemeProfileSection`, `ThemeUserThemeList`, удаление `ThemeTitleDialog` и его теста, обновление тестов профиля | `npx vitest run src/modules/Core/UI/__tests__/Component/Theme && npx vue-tsc --noEmit` | Старый поток создания заменён, удаление/лимит без регрессий |
| 9 | Финальные проверки | §11 | см. §11.1 | Все полосы зелёные; полный прогон предложен пользователю |

После этапа 9 пользователю даётся инструкция ручной проверки (§11.2) и предложение запустить полный гейт.

---

## 11. Проверки

### 11.1 Команды

```bash
cd draft-front_1.2ds

npx vitest run \
  src/modules/Core/UI/__tests__/Service/Theme \
  src/modules/Core/UI/__tests__/Store/theme.test.ts \
  src/modules/Core/UI/__tests__/Component/Theme \
  src/modules/Core/UI/__tests__/Composables/useThemeEditor.test.ts \
  src/modules/Core/UI/__tests__/Composables/useThemeDraftPreview.test.ts \
  src/modules/Core/UI/__tests__/Mock/mockThemes.test.ts \
  src/modules/Core/UI/__tests__/Utils/debounce.test.ts

npm run theme:ratchet
npx vue-tsc --noEmit
npm run lint:check
npm run format:check
```

- Полный прогон `bash tools/test-full.sh` самостоятельно не запускается: после ручной проверки пользователю предлагается запуск.
- `composer docs-map`/`docs-check` не запускаются: doc-index занят параллельной сессией.
- Бэкенд-тесты не нужны: PHP-код и контракт не меняются.

### 11.2 Ручной прогон

1. Войти, открыть профиль. Нажать «Создать тему»: открывается редактор с цветами активной темы, название пустое.
2. Переключить режим, поменять основной цвет, фон, дополнительный цвет и оттенок: образец и свотчи 39 токенов обновляются; остальная страница не перекрашивается.
3. Выбрать заведомо нечитаемую пару (например, светло-серый primary на почти белом фоне): появляется ошибка с числами, «Сохранить» недоступно. Нажать «Подстроить»: цвета меняются, список `из → в` показан, ошибка исчезает; «Вернуть» возвращает черновик.
4. Ввести название, сохранить. Тема появилась в «Моих темах», аккаунт не потерял другие темы. Перезагрузить страницу: тема на месте.
5. Нажать «Изменить» у темы, поменять цвета и название, сохранить. Если тема была применена/по умолчанию, интерфейс обновился; иначе — только список.
6. Попробовать создать тему с существующим названием и с точным дублем цветов: обе операции объяснены и заблокированы; серверный отказ (например, после гонки) показан текстом.
7. Довести число тем до 20 (или замокать состояние): кнопка создания погашена, показан лимит.
8. Удалить активную тему, которая была темой по умолчанию: подтверждение, затем интерфейс возвращается к резолву маршрута.
9. Проверить клавиатуру и скринридер: радиогруппа режима, поля с подписями, ошибки объявляются, диалог закрывается Esc, фокус возвращается.
10. Открыть DEV-галерею: она по-прежнему preview-ит глобальную тему и не сломана редактором.

---

## 12. Риски

1. **Неструктурированные ошибки компилятора.** `compile` бросает строки, а не поля. Митигация: прямые проверки seed в advisor с точными числами, `CONTRAST_PAIRS` как единый источник, тесты на все пользовательские диагнозы; текст компилятора остаётся деталью, а не основным сообщением.
2. **Перегенерация таблицы стилей Vuetify на каждое изменение preview.** Регистрация `theme-preview` в `themes.value` пересобирает CSS всех тем. Митигация: preview только для валидного `compiled`, debounce, `cancel` при закрытии.
3. **Толкование канона про `v-theme-provider`.** Канон §8 разрешает локальный provider только для контентных островов. План использует его для изолированного образца, который не участвует в разрешении темы страницы; если ревью прочитает §8 строже, альтернатива — глобальный preview без записи кэша (см. §13).
4. **Удаление `ThemeTitleDialog`.** Компонент используется только в профиле, но его тест и харнесс придётся удалить/переписать. Митигация: удалять после того, как редактор покрыл create/rename компонентными тестами.
5. **Регистр hex.** Бэкенд хранит верхний регистр, пикер отдаёт нижний, компилятор нормализует к нижнему. Митигация: `sanitize` всегда приводит к нижнему, сравнение дублей регистронезависимо, тест на загрузку/сохранение.
6. **Нечитаемый seed уже мог быть сохранён в обход редактора.** Бэкенд форму принимает, контраст не проверяет. Митигация: редактор открывает такую тему с ошибками и не даёт пересохранить, пока не исправлено; удалить её можно. Применение уже защищено откатом `ThemeManager.applyTheme` к `fairy`.
7. **Коллация MySQL при уникальности названия.** Клиент может пропустить регистр-дубль. Митигация: предупреждение клиента + финальный `THEME_DUPLICATE` сервера.
8. **Утечка preview-ref.** Если диалог закрыт до срабатывания debounce, отложенный вызов мог бы вернуть тему после очистки. Митигация: очистка по переходу `isOpen` в `false` и при размонтировании, `debounce.cancel()` и тест «отложенный колбэк после очистки не регистрирует `theme-preview`».
9. **Авто-подстройка даёт крайние цвета.** Ограниченные шаги могут увести насыщенность/светлоту далеко. Митигация: максимум шагов, показ изменений, один откат, отказ вместо бесконечного поиска.
10. **Глобальный `saving` и параллельные действия.** Пока идёт сохранение, другие действия заблокированы; это ожидаемо, но может вводить в заблуждение. Митигация: подпись загрузки на кнопке и `disabled` на полях.
11. **Хрупкость компонентных тестов на стабах Vuetify.** Новые `v-theme-provider`/`v-radio-group`/нативный color input требуют стабов. Митигация: preview-механика проверяется на сервисе, в маунт-тесте провайдер стабится слотом.
12. **Гонка сохранения со сменой аккаунта.** Ответ старого пользователя не должен закрыть редактор нового. Митигация: generation guard store + сверка `accountUserId` перед закрытием.

---

## 13. Решения на пересмотр

1. **Механизм предпросмотра.** План выбрал scoped `v-theme-provider` + `theme-preview` в `themes.value`. Альтернатива — глобально применять черновик без записи кэша (`theme.change`) и восстанавливать тему маршрута; это ближе к DEV-галерее, но перекрашивает сам редактор и требует аккуратного восстановления.
2. **Авто-подстройка по кнопке или при сохранении.** План выбрал явную кнопку, чтобы не переписывать цвета пользователя молча. Если продукт хочет «сохранить всегда», добавляется подтверждение с показанными изменениями.
3. **Объединение переименования с редактором.** План удаляет `ThemeTitleDialog`. Альтернатива — оставить его для быстрого rename, а редактор только для seed; это две формы одного действия и больше тестов.
4. **Поле `tint`.** План показывает его как опциональный «Оттенок фона страницы», потому что он есть в модели seed у всех встроенных тем. Если решено ограничиться `surface` + `secondary`, форма сокращается, но часть seed-модели останется недоступной.
5. **Регистронезависимая проверка названия.** План предупреждает, но блокирует только точное совпадение, потому что коллация сервера не зафиксирована в каноне. Если подтвердится `_ci`, проверку можно сделать блокирующей и поправить мок.
6. **Место редактора.** План держит его диалогом в профиле, рядом с существующими действиями. Полноэкранный редактор (как DEV-галерея) удобнее для цвета, но вырывает пользователя из контекста.
7. **Автоприменение новой темы.** План не применяет созданную тему автоматически, как шаг 6. Если нужно «сразу видеть результат», это отдельный чекбокс «Применить после сохранения».
8. **Смена режима в авто-подстройке.** План предлагает flip только при явном `mode-mismatch`. Если это слишком смело, ограничить подстройку цветами.

---

## 14. Чеклист реализации

- [ ] `SeedField`, `ThemeSeedIssueCode`, `ThemeSeedIssue`, `ThemeSeedCheck`, `ThemeSeedSuggestion`, `ThemeSeedAdjustment`, `ThemeEditorConfig`; `THEME_EDITOR_CONFIG`, `THEME_EDITOR_DEFAULTS`, `THEME_PREVIEW_REF`.
- [ ] `CONTRAST_PAIRS` вынесены в `Constant/`, компилятор использует их; `resolveBackground` публичен; `COMPILER_VERSION` не изменён.
- [ ] `ThemeSeedAdvisor` + singleton: `sanitize`, `check`, `suggest`; `palette` собран явно из `compiled.colors` + `focus-ring`/`shadow-color` из `compiled.variables`; детерминизм и отсутствие мутации входа закреплены тестами.
- [ ] `ThemeManager.applyPreview`/`clearPreview` поверх `mergeWithBase`; текущая тема, реестр и кэш не меняются.
- [ ] `debounce.cancel()` и его тест.
- [ ] `useThemeEditor`: reset create/edit, patch полей, title-ошибка/предупреждение, дубль seed по набору §7.3, `canSave`, `isDirty`, `adjust`/`undoAdjust`, `adjust-failed` после неудачной подстройки, авто-флаги `secondary`/`tint`.
- [ ] `useThemeDraftPreview`: debounce, только валидный `compiled`, очистка по `isOpen === false` и размонтированию; тест на отсутствие утечки `theme-preview`.
- [ ] `ThemeColorField`, `ThemeSeedForm`, `ThemePreviewSample` (без телепортов, `inert`), `ThemeContrastReport`; тесты всех четырёх листовых компонентов.
- [ ] `ThemeEditorDialog`: create/edit, title, save/cancel, dirty-confirm, loading/error, `aria-labelledby`, фокус в поле названия по `afterEnter` и ручное восстановление фокуса на триггер.
- [ ] `ThemeProfileSection`: create/edit через редактор, `updateTheme`, сравнение `sanitize(draft)`/`sanitize(initial)`, повторный резолв маршрута после мутаций; `ThemeUserThemeList` эмитит `edit`.
- [ ] `ThemeTitleDialog` и его тест удалены после покрытия сценариев редактором.
- [ ] Store: `updateTheme` вместо `renameTheme`; вызов профиля сразу переведён на `updateTheme(id, { title })` без алиаса; `catch` с `error` и rethrow в create/update/delete; generation guard; тесты обновлены.
- [ ] Тесты §9 зелёные; `npm run theme:ratchet`, `npx vue-tsc --noEmit`, `npm run lint:check`, `npm run format:check`.
- [ ] Ручной прогон §11.2 выполнен пользователем; полный гейт предложен.
- [ ] `Cards/CardTable/**`, бэкенд, `ui-system.md`, doc-index, канон и роудмап не менялись.
