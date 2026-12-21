# План шага 4 — шесть встроенных тем и переключатель

**Статус:** ~СДЕЛАНО~ — шаг 4 роудмапа [`theme-roadmap.md`](theme-roadmap.md), 2026-12-20.

**Реализация:** ~VUE~.

**Опираться на:** ~VUE~ — канон [`theme-system.md`](theme-system.md) (обязательно §3 токены, §4 контраст, §5 деривация, §7 модель темы, §9 хранение, §10 доставка, §11–12 аудит и правила применения), роудмап [`theme-roadmap.md`](theme-roadmap.md) (шаг 4 в §3, seed-таблица §2.6, гейты §5, риски §6), планы шагов 2–3 [`theme-plan-02-engine.md`](theme-plan-02-engine.md) и [`theme-plan-03-token-migration.md`](theme-plan-03-token-migration.md), фактическое состояние `draft-front_1.2ds` (Vuetify 3.12.11, движок `Core/UI/Theme`, ратчет `tools/theme-ratchet/`), правила [`frontend-rules.md`](../../draft-front_1.2ds/frontend-rules.md) §2, §3, §8. ~НЕ ОСНОВА~ — `docs/specs/` без прямой ссылки; контентная палитра `Map`/`Scene`/`CardPreview`/`StandeePreview` как источник UI-цветов; текущая Vue-реализация карточного стола (вне скоупа роудмапа, отдельная сессия).

Цель шага: довести движок до единственного источника истины. Компилятор шага 2 становится тем, что реально применяется в рантайме; legacy-слой и переходная тема `light` удаляются; реестр встроенных тем становится шестёркой канона `fairy`, `shasui`, `ice-kingdom`, `gobus`, `orkhan`, `ordinary`; все шесть тем проходят параметрические контрастные тесты и доступны из UI-переключателя в профиле и DEV-галереи предпросмотра.

---

## 1. Границы шага

| Входит | Не входит |
|---|---|
| Удаление `LEGACY_THEME_DEFINITIONS` и переходной фикстуры эффективной темы; компилятор как источник истины | Бэкенд `Core/Theme`, синхронизация тем с аккаунтом (шаги 5–6) |
| Шесть встроенных тем по seed-таблице канона §2.6; удаление переходной темы `light` | Темы по страницам, резолвер назначений и `CardTable -> orkhan` (шаг 7) |
| Параметрическая проверка контраста всех пар §4.2–4.3 по шести темам, светлым и тёмным | Редактор пользовательской темы (шаг 8) |
| Аудит тёмных режимов: тени, overlay/scrim, иконки, изображения; аудит R4-оверлеев со `removeWhen` шага 4 | Контентная палитра как отдельный трек (шаг 10) |
| UI-переключатель темы в профиле (локально, без бэкенда) и DEV-галерея предпросмотра | Публикация/обмен темами, быстрый переключатель в топбаре (открытые вопросы роудмапа §7) |
| Правка allowlist ратчета по итогам аудита | `draft-front_1.2ds/src/modules/Cards/CardTable/**` |
| | Правки `docs/tr/ui-system.md`, doc-index, канона и роудмапа (делает менеджер) |

Отдельно: dev-сервер фронтенда запускает пользователь, агент его не запускает и не трогает. Рабочее дерево содержит изменения параллельных сессий — читать только. `composer docs-map`/`docs-check` в шаге не запускаются. Код `Cards/CardTable/**` не меняется, но глобальные изменения (`border-opacity: 1`, `.v-overlay__scrim`, shadow-переменные, шесть тем) влияют и на него: read-only визуальная проверка входит в §10, полноценная проверка стола — в его отдельной сессии.

---

## 2. Ключевые решения

1. **Компилятор становится источником истины полностью.** `ThemeManager.getDefinition` больше не ищет эквивалент в legacy-слое, а компилирует seed (с кэшем в памяти). `LEGACY_THEME_DEFINITIONS.ts` удаляется целиком вместе с импортами в `plugins/vuetify.ts`, `themeManager.ts` и тестах.
2. **`plugins/vuetify.ts` регистрирует скомпилированные встроенные темы при создании Vuetify.** `defaultTheme` остаётся `fairy`, но `fairy` обязана существовать к моменту `app.use(vuetify)`: `genCssVariables` в Vuetify 3.12.11 падает на `undefined`-теме. Новый `ThemeManager.getBuiltInDefinitions()` возвращает `Record<string, ThemeDefinition>` из зарегистрированных встроенных тем через тот же кэш `getDefinition`.
3. **Переходная фикстура эффективной темы удаляется, а не обновляется.** `__tests__/Service/Theme/vuetifyThemeSnapshot.ts` снимает эффективные `computedThemes.light`/`fairy` и фрагмент `:root` legacy-слоя. После удаления legacy и темы `light` она проверяет несуществующее состояние. Взамен — параметрические проверки шести встроенных тем на реальном `createVuetify` (имя, доставленные токены, служебные переменные), без снимка целиком.
4. **`light` уходит из реестра встроенных тем, но остаётся зарезервированным именем.** `RESERVED_THEME_REFS` остаётся `['system', 'light', 'dark']`: `light` и `dark` — базовые темы Vuetify, с которыми `ThemeManager` сливает тему пользователя (`ensureRegistered`), и пользовательская тема не должна занимать эти имена. Комментарий в константе фиксирует это.
5. **Пять тем хранятся в одном реестре `BUILTIN_THEMES.ts`** как `AppTheme[]` с seed из канона §2.6 и названиями из роудмапа §0: Фейская, Шасуи, Ледяное королевство, Гобус, Орхан. Порядок массива — порядок канона.
6. **Колонка `on-primary` seed-таблицы не является seed.** `ThemeSeeds` не содержит `on-primary`; компилятор выводит его по максимальному контрасту. Значения канона (чистые белый/чёрный) — ориентир: `pickAccessibleOn` строит тонированные кандидаты и при необходимости сдвигает их до порога, поэтому точный результат проверяется контрастом, а не равенством таблице.
7. **Параметрические тесты шага 2 не переписываются, а переиспользуют единый канонический фикстур-набор.** Пять seed-наборов выносятся в `__tests__/Service/Theme/canonThemeFixtures.ts` (`CANON_THEME_FIXTURES`, один экспорт) и используются `ThemeCompiler.test.ts` (контраст) и `ThemeRegistry.test.ts` (состав реестра совпадает с каноном). Так реестр и тест компилятора не расходятся молча.
8. **Контрастный тест обязан покрывать все пары канона §4.3**, а не только те, что уже были: все `on-<family>/<family>` и `on-*-container/*-container`, `primary`/`secondary` к `surface` и `background`, `on-background/background`, `on-surface/surface` и `on-surface/background`, `on-surface-variant` к `surface` и `surface-variant`, `border`/`border-strong`/`focus-ring`, `on-surface-inverse/surface-inverse`, `on-primary/primary-hover`. Дополнительно для шести встроенных тем проверяется `error|warning|success|info/surface ≥ 4.5` (текстовая роль): текущие seed и `FEEDBACK_COLORS` дают минимум 5.27, порог 3 канона остаётся нижней границей компилятора.
9. **`on-info` исправляется самим включением компилятора.** В legacy-слое Vuetify автогенерировал `on-info` (`#fff`, контраст ≈3.6 к `#ff00a8` и ≈3.1 к `#2196F3`). Скомпилированная тема задаёт `on-info` явно через `pickAccessibleOn`; отдельной правки `GameChatTab.vue:103` не требуется, но пара `on-info/info ≥ 4.5` проверяется по всем шести темам.
10. **R4-оверлеи со `removeWhen` шага 4 проходят аудит и мигрируют на семантические токены.** Правило разделяет два случая. **Read-only HUD** (текст и нативные элементы, без Vuetify-контролов): `SceneCanvas` legend/levels, `ScenePerfOverlay` → `surface-inverse`/`on-surface-inverse` с alpha; границы и hover внутри inverse-панели — `rgba(var(--v-theme-on-surface-inverse), …)`, не `border`; предупреждающий HUD — `warning-container`/`on-warning-container`. **HUD с Vuetify-контролами**: `SceneOverlayControls` (`v-btn`), `ScenePreviewActorPanel` (`v-chip`, `SceneDistanceField`), панель `SceneFxLabPage` (`v-select`/`v-slider`/`v-btn`) → обычная `surface`/`on-surface`, потому что дети Vuetify берут `on-*` от темы страницы, а не от фона родителя. Страничный хром (`SceneEditorSurface`, `SceneFxLabPage`) следует обычной теме; вода-переключатель в `SceneEditorSurface` — интерактивный Vuetify-контрол, а не read-only HUD, поэтому следует теме. Причина: это DOM-хром вокруг контента (канон §1), а не контент; фиксированный тёмный хром не читается в светлой теме и не проверяется контрастом.
11. **`border-opacity: 1` сохраняется, но Vuetify-потребители аудируются.** Значение 1 нужно для мягкого порога `border` (1.4:1; канон §4.2, §10), а контуры интерактивных контролов идут через непрозрачный `border-strong` (3:1). При этом Vuetify использует ту же переменную не только как границу, но и как opacity декоративных элементов. Решение: оставить 1 для структурных внешних границ (`VCard`, `VSheet`, `VTable`-рамка, `VList`, `VChip`, `VBtn` outlined, `VExpansionPanel`, `VNavigationDrawer`, `VBottomNavigation`), но переопределить разделители, треки и overlay: `VDivider` → `divider`; `VProgressLinear__background`/`__buffer` и `VProgressCircular`-трек → `.12`; строки `VTable`/`VDataTable` и линию `VTimeline` → `divider`; overlay активной `v-pagination` → `var(--v-activated-opacity, .12)`. `VSkeletonLoader` в приложении не используется и фиксируется риском. Точных строк `rgba(var(--v-border-color), var(--v-border-opacity))` — 90 в 53 файлах, 91-я — `FilterBar.vue:155` с `0.7`; все классифицируются по роли (структурная граница остаётся, разделитель уходит на `divider` или явную alpha).
12. **Служебные переменные Vuetify в `global.css` исправляются: `--v-shadow-color` и `--v-focus-ring-color` приходят RGB-триплетом, а не цветом.** `genCssVariables` (Vuetify 3.12.11) парсит любое строковое значение, начинающееся с `#`, и печатает `r, g, b`. Поэтому `color-mix(… var(--v-shadow-color) …)` и `outline: 2px solid var(--v-focus-ring-color)` невалидны. Правильно: `rgb(var(--v-shadow-color, var(--v-theme-on-surface)))` и `rgb(var(--v-focus-ring-color, var(--v-theme-primary)))`.
13. **`COMPILER_VERSION` увеличивается 1 → 2.** Формулы не меняются, но меняется источник палитры (legacy → компилятор) и кэш шага 3 хранит legacy `background`/`activeRef: light`; старый кэш обязан инвалидироваться до появления раннего фона шага 6. Дальнейшая доводка seed или констант компилятора в этом шаге тоже требует версии 2 (или выше).
14. **Переключатель в профиле регистрируется в `main.ts`, а не в `Core/User/init.ts`.** `registerProfileSection` — точка расширения хоста `Core/User`; `Core/UI` не может импортировать `Core/User` (Core — фундамент), поэтому композиция делается в composition root, как и предписывает `frontend-rules.md` §2. Секция использует `useAppTheme` и пишет выбор в локальный кэш `guest` до шага 6.
15. **DEV-галерея живёт как fullscreen-диалог из секции профиля, без нового маршрута.** Это сохраняет каноническое число именованных маршрутов (87) и не добавляет production-страницу. Диалог и его компоненты подключаются только под `import.meta.env.DEV`; это статический guard, фактическая проверка production-бандла делается при релизной сборке.

---

## 3. Проверенные факты

### 3.1 Движок после шагов 2–3

- `src/plugins/vuetify.ts` (38 строк): `theme: { defaultTheme: GLOBAL_DEFAULT_THEME_REF, themes: LEGACY_THEME_DEFINITIONS }`; других определений темы нет.
- `src/modules/Core/UI/Constant/Theme/Registry/LEGACY_THEME_DEFINITIONS.ts` (63 строки): темы `light` и `fairy`, 17 legacy-цветов плюс переходные алиасы `primary-container`, `on-primary-container`, `primary-hover`, `border-strong`; `fairy.primaryDark` уже исправлен на `#d60090`.
- `src/modules/Core/UI/Service/Theme/ThemeManager.ts` (124 строки): конструктор `(registry, storage, compiler, resolver, equivalentDefinitions)`; `getDefinition` сначала возвращает legacy-эквивалент, потом компилирует; `applyTheme` сливает новые темы с базовой `light`/`dark`; `normalizeRef` откатывает неизвестный ref к `fairy`.
- `src/modules/Core/UI/Service/Instance/themeManager.ts`: синглтон передаёт `LEGACY_THEME_DEFINITIONS` пятым аргументом.
- `src/main.ts`: порядок `app.use(vuetify)` → `themeManager.applyInitial` → `router.afterEach` → `app.use(router)` → `mount`; DEV-блок `window.__appTheme` (`list`/`get`/`set`).
- `ThemeCompiler` (394 строки) реализует полную деривацию 39 токенов, фиксированные feedback-семейства и внутреннюю проверку контраста. Он уже сейчас принимает все шесть seed-тем канона: `npx vitest run src/modules/Core/UI/__tests__/Service/Theme/ThemeCompiler.test.ts` — 95 тестов зелёные (2026-12-20).
- `ThemeManager.test.ts` сравнивает эффективные `computedThemes.light`/`fairy` и `:root` с `VUETIFY_THEME_SNAPSHOT` (`vuetifyThemeSnapshot.ts`, шапка `// TODO(step 4): удалить вместе с LEGACY_THEME_DEFINITIONS`).

### 3.2 Реестр, хранение и потребители `light`

- `BUILTIN_THEMES.ts` (30 строк): `fairy` и переходная `light` (`#1565c0`/`#fafafa`).
- `GLOBAL_DEFAULT_THEME_REF = 'fairy'`; `RESERVED_THEME_REFS = ['system', 'light', 'dark']`; для не-встроенных тем резерв проверяется в `ThemeRegistry.register`.
- `ThemeStorage` отвергает `system` как cached `activeRef`, а `last-active` принимает только `guest`/`user-<n>`; `light`/`dark` в `last-active` уже считаются мусором (`ThemeStorage.test.ts:77`). Cached `activeRef: 'light'` формально валиден и будет нормализован менеджером в `fairy`.
- `light` как тема приложения используется в тестах: `ThemeManager.test.ts` (много мест), `useAppTheme.test.ts`, `ThemeStorage.test.ts` (round-trip), `ThemeRegistry.test.ts` (состав и длина 2).
- `ThemeMode = 'light' | 'dark'` и базовые Vuetify-темы `light`/`dark` остаются: это режимы и база слияния, а не тема приложения `light`.

### 3.3 Профиль и точка расширения

- `Core/User/init.ts:56-66`: `ProfileSection[]`, `registerProfileSection(section)` (дедупликация по `id`), `getProfileSections()`.
- `Core/User/Dto/ProfileSection.ts`: `{ id: string; component: Component }`.
- `Core/User/Page/UserProfilePage.vue:17,177-179`: секции читаются один раз в setup и рендерятся только для своего профиля (`isOwnProfile`).
- Пример донора: `Roleplay/Game/init.ts:61,180` — `MacrosSection` через `defineAsyncComponent` и `registerProfileSection({ id: 'macros', ... })` внутри `registerGameModule()`.

### 3.4 Ратчет и R4-записи шага 4

- Allowlist `tools/theme-ratchet/allowlist.mjs`: 41 запись, из них 10 с `removeWhen: 'шаг 4 (визуальный аудит оверлеев)'`.
- Файлы этих 10 записей: `SceneCanvas.vue` (style-hex 5, raw-rgb 10), `SceneEditorSurface.vue` (1, 7), `ScenePerfOverlay.vue` (3, 7), `SceneFxLabPage.vue` (1, 2), `SceneOverlayControls.vue` (raw-rgb 2), `ScenePreviewActorPanel.vue` (raw-rgb 2).
- `Cards/CardTable/**` исключён префиксом пути; тесты исключены шаблонами; `AvatarCropStage.vue` (`#111`, подложка кропа) и `AppearanceTab.vue` (overlay на контентных свотчах) имеют `removeWhen` не шага 4.
- Потребителей `var(--v-border-color)` вне `CardTable`/тестов: 91 строка в 53 файлах, из них 90 — точный паттерн `rgba(var(--v-border-color), var(--v-border-opacity))`, 91-я — `Core/UI/Component/FilterBar.vue:155` с `0.7`. Крупнейшие: `InventoryItemRow.vue` 13, `EditorAbilityRow.vue` 5, `EditorStageRail.vue` 4, `NotesPage.vue` 4.
- Потребители `--v-border-opacity` в приложении (инвентаризация ревизии 2026-12-21): `v-progress-linear` 31, `v-card border` 31, `v-sheet border` 14, `v-table`/`v-data-table` 16, `.border*`-утилита 51, `v-pagination` 7, `v-timeline` 2. `v-divider` — 87, `v-skeleton-loader` не используется.

### 3.5 Служебные переменные Vuetify

- `genCssVariables` (`node_modules/vuetify/lib/composables/theme.js`): строка из `variables`, начинающаяся с `#`, превращается в `--v-<key>: r, g, b`; числа и прочие строки печатаются как есть. Значит `--v-border-color`, `--v-shadow-color`, `--v-focus-ring-color` в `:root` — триплеты.
- `global.css` сейчас использует `var(--v-shadow-color, rgb(var(--v-theme-on-surface)))` внутри `color-mix` и `var(--v-focus-ring-color, rgb(var(--v-theme-primary)))` внутри `outline` без `rgb()`-обёртки. До шага 4 это скрыто: у legacy-темы нет `variables`, работают fallback-значения. После включения компилятора оба `var()` станут триплетами и правила сломаются.
- `parseThemeOptions` сливает переданные `themes` с дефолтными `light`/`dark`, поэтому базовые темы остаются доступны для `ensureRegistered` и после удаления `light` из реестра приложения.

---

## 4. Реестр шести встроенных тем

### 4.1 Seed-таблица

Источник — канон §2.6 (стартовые значения; доводка допустима только с пересчётом контраста и bump `COMPILER_VERSION`).

| ref | title | mode | primary | surface | secondary | tint |
|---|---|---|---|---|---|---|
| `fairy` | Фейская | light | `#d60069` | `#fff7fb` | `#9a46a0` | `#fdebf3` |
| `shasui` | Шасуи | dark | `#ff7ac8` | `#201320` | `#b388ff` | `#120a11` |
| `ice-kingdom` | Ледяное королевство | light | `#1867c0` | `#f0f5fa` | `#2a6f8f` | `#fbfdff` |
| `gobus` | Гобус | light | `#6f5119` | `#f3e8cd` | `#4c6029` | `#e9d9b5` |
| `orkhan` | Орхан | dark | `#8ab4ff` | `#141a26` | `#d9b36a` | `#0b0f17` |
| `ordinary` | Обыденность | light | `#1867c0` | `#fafafa` | `#2b6f9c` | `#fcfcfc` |

`on-primary` из канона (чистые белый для `fairy`/`ice-kingdom`/`gobus`, чёрный для `shasui`/`orkhan`) — ориентир, а не поле seed и не точное ожидаемое значение: `pickAccessibleOn` строит тонированные кандидаты и при необходимости сдвигает их до порога. Результат проверяется контрастом `on-primary/primary ≥ 4.5`, а не равенством таблице. `schemaVersion` берётся из `CURRENT_SEED_SCHEMA_VERSION` (1).

### 4.2 Регистрация

```text
BUILTIN_THEMES.ts                 // 5 AppTheme, данные канона
themeRegistry.ts                  // new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS)
ThemeManager.getBuiltInDefinitions() // Record<string, ThemeDefinition> через getDefinition
plugins/vuetify.ts                // theme: { defaultTheme: 'fairy', themes: getBuiltInDefinitions() }
main.ts                           // applyInitial + afterEach, как сейчас
```

- `ThemeRegistry` не меняется: встроенные темы регистрируются конструктором и не удаляются.
- `RESERVED_THEME_REFS` не меняет значения; добавляется комментарий, что `light`/`dark` — базовые темы Vuetify, а не темы приложения.
- `GLOBAL_DEFAULT_THEME_REF` остаётся `fairy`.
- `plugins/vuetify.ts` не содержит ручных цветов: только производные определения из реестра и компилятора.

### 4.3 Доставка в Vuetify

`getBuiltInDefinitions()` вызывается при создании экземпляра Vuetify; каждая тема сливается Vuetify с дефолтной светлой/тёмной по флагу `dark`, а `on-*` и служебные ключи генерируются Vuetify поверх полного набора компилятора. Встроенные темы в `theme.themes` уже зарегистрированы, поэтому `ThemeManager.applyTheme` не перезаписывает их (текущее поведение сохраняется).

---

## 5. Удаление legacy-слоя и включение компилятора

### 5.1 Что удаляется

- `Core/UI/Constant/Theme/Registry/LEGACY_THEME_DEFINITIONS.ts` — целиком.
- Импорт и использование в `plugins/vuetify.ts`, `Service/Instance/themeManager.ts`, `__tests__/Service/Theme/ThemeManager.test.ts`.
- Пятый аргумент конструктора `ThemeManager` и поле `equivalentDefinitions`; ветка `if (equivalent)` в `getDefinition`.
- `__tests__/Service/Theme/vuetifyThemeSnapshot.ts` и тест «эффективный снимок … равен переходной фикстуре».
- Переходная тема `light` из `BUILTIN_THEMES.ts`.

### 5.2 `ThemeManager`

```ts
constructor(registry, storage, compiler, resolver)
getBuiltInDefinitions(): Record<string, ThemeDefinition>
getDefinition(ref): ThemeDefinition  // normalize → cache → registry → compile
```

- `getDefinition` не бросает на неизвестный ref: `normalizeRef` сначала откатывает его к `fairy`; исключение возможно только если в реестре нет самой `fairy`.
- `getBuiltInDefinitions` собирает только `builtIn`-темы реестра через `getDefinition`, поэтому компиляция происходит один раз на ref за сессию.
- `applyTheme` сохраняет откат к `fairy` только для пользовательских тем; ошибка встроенной темы пробрасывается (канон §5.4 п. 9).
- `mergeWithBase` остаётся: он нужен для пользовательских тем, добавляемых в рантайме.

### 5.3 Судьба переходной фикстуры

`vuetifyThemeSnapshot.ts` удаляется. Взамен в `ThemeManager.test.ts`:

1. `createVuetify({ theme: { defaultTheme: 'fairy', themes: manager.getBuiltInDefinitions() } })`;
2. `theme.themes.value` содержит `fairy`, `shasui`, `ice-kingdom`, `gobus`, `orkhan`, `ordinary` плюс базовые `light`/`dark`;
3. параметрически по шести темам: `applyTheme` выставляет имя, `computedThemes[ref].dark === (mode === 'dark')`, `computedThemes[ref].colors.primary` равен `themeCompiler.compile(seeds).colors.primary`, присутствуют служебные ключи базовой темы (`surface-light`, `high-emphasis-opacity`);
4. `computedThemes[ref].colors` не содержит ключей вне 39 канонических токенов и allowlist Vuetify §3.4 (служебные `surface-bright`, `surface-light`, `primary-darken-1`, `secondary-darken-1`; автогенерируемые `on-*` без собственного токена; `theme-kbd`/`theme-on-kbd`/`theme-code`/`theme-on-code`);
5. сгенерированный `:root` содержит `--v-border-opacity: 1`, все 37 `--v-theme-*` токенов из `ThemeColors` (39 канонических минус `focus-ring`/`shadow-color`) и `--v-border-color`/`--v-shadow-color`/`--v-focus-ring-color` в виде триплетов `r, g, b` (регрессия к §7.6);
6. в `theme.styles.value` есть блок `.v-theme--<ref>` с тем же набором `--v-theme-*` и `color-scheme` по `dark`.

Снимок `:root` фрагментом не хранится: он ломается от любого служебного ключа Vuetify и не описывает контракт. Точечные утверждения выше ловят потерю слияния, доставки и allowlist-чистоту эффективной темы.

### 5.4 Судьба `light`

`light` перестаёт быть темой приложения. Затронутые места:

| Файл | Изменение |
|---|---|
| `BUILTIN_THEMES.ts` | запись `light` удалена |
| `ThemeRegistry.test.ts` | список шести ref, `has('light') === false`, длина 6 |
| `ThemeManager.test.ts` | сценарии на `gobus`/`orkhan`/`shasui`/`ice-kingdom`; `light` добавлен в кейс «неизвестный ref → fairy» |
| `useAppTheme.test.ts` | `applyTheme('gobus')` вместо `light`; список тем — шесть |
| `ThemeStorage.test.ts` | round-trip с `gobus` вместо `light`; `light`/`dark` остаются мусором в `last-active` |
| `RESERVED_THEME_REFS.ts` | значения не меняются, добавлен комментарий |
| `plugins/vuetify.ts` | legacy-определение `light` больше не регистрируется; базовая Vuetify `light` остаётся |

Старые кэши с `activeRef: 'light'` не ломаются: `normalizeRef` откатывает их к `fairy`, а bump `COMPILER_VERSION` делает запись недействительной.

### 5.5 `COMPILER_VERSION` и кэш

`COMPILER_VERSION` 1 → 2. Причина: палитра рантайма меняется с legacy на скомпилированную, а кэш шага 3 содержит legacy `background`; до шага 6 раннего фона это не видно, но после подключения кэша к `index.html` старый фон дал бы ложную вспышку. Тесты `ThemeStorage` используют константу и остаются валидными. Любая правка seed-значений или констант компилятора после этого тоже повышает версию.

### 5.6 Что остаётся

- `ThemeMode`, `'light'`/`'dark'` как режимы и базовые темы Vuetify.
- `ThemeStorage` с ключами гостя/пользователя и отказом от `system`.
- `ThemeResolver` (четыре уровня) без изменений: карты страниц появятся в шаге 7.
- `window.__appTheme`: после шага 4 `list()` возвращает шесть тем, `set('light')` нормализует в `fairy`.
- `focus-ring`/`shadow-color` в `variables` (не в `colors`).

---

## 6. Контраст

### 6.1 Обязательные пары

Тест дублирует контракт канона независимо от `ThemeCompiler` (оракул), список живёт в `ThemeCompiler.test.ts` как `CONTRAST_PAIRS`.

| Пара | Порог | Источник |
|---|---|---|
| `on-primary/primary`, `on-secondary/secondary`, `on-error/error`, `on-warning/warning`, `on-success/success`, `on-info/info` | 4.5 | §3.2, §4.3 |
| `on-primary-container/primary-container`, `on-error-container/error-container`, `on-warning-container/warning-container`, `on-success-container/success-container`, `on-info-container/info-container` | 4.5 | §3.2, §4.3 |
| `on-primary/primary-hover` | 4.5 | §3.2 |
| `on-surface/surface`, `on-surface/background`, `on-background/background` | 7 | §3.2, §4.2 |
| `on-surface/surface-raised` | 4.5 | §3.2 |
| `on-surface-variant/surface`, `on-surface-variant/surface-variant` | 4.5 | §3.2, §4.2 |
| `on-surface-inverse/surface-inverse` | 4.5 | §3.2, §4.3 |
| `primary/surface`, `primary/background`, `secondary/surface`, `secondary/background` | 4.5 | §3.2, §4.3 |
| `error/surface`, `warning/surface`, `success/surface`, `info/surface` | 3 (компилятор) + 4.5 (тест текстовой роли) | §4.3 |
| `border/surface` | 1.4 | §3.2, §4.2 |
| `border-strong/surface`, `focus-ring/background` | 3 | §3.2, §4.2 |
| `divider/surface` | относительная: `divider < border` | §3.2, §6.4 плана 2 |

Инварианты дополнительно: `surface-raised` светлее `surface`; в тёмной теме производный зазор `surface/background` 4–8 % (или явный tint); `scrollbar` в коридоре `[1.5, контраст primary/surface]`; `dark === (mode === 'dark')`; детерминизм и отсутствие мутации seed.

### 6.2 Параметризация по шести темам

`ThemeCompiler.test.ts` гоняет `describe.each(CANON_THEME_FIXTURES)` — шесть тем канона, 3 светлых и 2 тёмных, плюс локальные граничные фикстуры (`minimal-light`, `minimal-dark`, `far-tint-dark`, `surface-boundary-light`, `surface-boundary-dark`). Для каждой темы проверяются: 39 доставленных токенов (37 `colors` + `focus-ring`/`shadow-color` в `variables`), формат `#rrggbb`, `dark`, все пары §6.1, `divider < border`, `surface-raised`, зазор фона, `scrollbar`, детерминизм.

Негативные кейсы не меняются: невалидный `mode`, отсутствие `primary`/`surface`, чужой `schemaVersion`, битый hex, лишний ключ, чистые `#ffffff`/`#000000` в `surface`/`tint`, низкий контраст `primary/surface`, среднесерый `surface`.

### 6.3 `on-info`

- После включения компилятора `on-info` приходит из `deriveFeedback` (`pickAccessibleOn(info, info, text)`); в `GameChatTab.vue:103` фон `info`, текст `on-info` — пара проверяется тестом.
- Legacy-дефект (автогенерация `#fff`) исчезает вместе с legacy-слоем; отдельный хардкод в компоненте не вводится.
- Визуальная проверка: бейдж счётчика в чате игры в каждой теме.

### 6.4 Политика ошибок

- Невалидная встроенная тема: исключение при компиляции `BUILTIN_THEMES` в `getBuiltInDefinitions()`/создании Vuetify и падение параметрического теста. Это «ошибка сборки» канона §5.4 п. 9.
- Невалидная пользовательская тема: `console.error` и откат к `fairy` (существующее поведение `ThemeManager.applyTheme`).

---

## 7. Аудит тёмных режимов и R4-оверлеев

### 7.1 R4-записи шага 4: файлы и решения

Все пути — от `draft-front_1.2ds`. Классификация: **read-only HUD** (только текст и нативные элементы) → `surface-inverse`/`on-surface-inverse`; **HUD с Vuetify-контролами** → обычная `surface`/`on-surface`, потому что дети Vuetify берут `on-*` от темы страницы, а не от фона родителя; **страничный хром** → `background`/`surface`/`on-surface`. В inverse-панелях границы и hover задаются `rgba(var(--v-theme-on-surface-inverse), …)`, а не токеном `border` (его порог 1.4:1 и `border-strong` 3:1 гарантированы только к `surface`); предупреждения — `warning-container`/`on-warning-container`, ошибки — `error-container`/`on-error-container`.

| Файл | Записи allowlist | Сейчас | Решение шага 4 | Итог allowlist |
|---|---|---|---|---|
| `Roleplay/Scene/Component/Scene/SceneEditorSurface.vue` | style-hex 1, raw-rgb 7 | `#0b1220` фон fullscreen-редактора, серые границы/скроллбар, вода-переключатель — `v-switch` над canvas | страничный хром: фон → `background`, панели → `surface`, границы → `border`/`divider`, скроллбар → `scrollbar` + alpha; вода-переключатель — интерактивный контроль, следует теме (`surface`/`on-surface`), не HUD | обе записи удалить |
| `Roleplay/Scene/Page/SceneFxLabPage.vue` | style-hex 1, raw-rgb 2 | `#0b1120`, серый HUD с `v-select`/`v-slider`/`v-btn` | страница и панель → `background`/`surface`/`on-surface`; inverse не применять | обе удалить |
| `Roleplay/Scene/Component/Scene/ScenePerfOverlay.vue` | style-hex 3, raw-rgb 7 | тёмный HUD `rgba(15,23,42,.94)`, `#e2e8f0`, красный warn; нативная кнопка копирования | read-only HUD → `surface-inverse`/`on-surface-inverse`; warn → `warning-container`/`on-warning-container`; hover → `rgba(var(--v-theme-on-surface-inverse), .12)`; границы → `rgba(var(--v-theme-on-surface-inverse), …)`; тень → `rgba(var(--v-theme-scrim), .35)` | обе удалить |
| `Roleplay/Scene/Component/Scene/SceneOverlayControls.vue` | raw-rgb 2 | `rgba(15,23,42,.82)`, серый border, два `v-btn` | HUD с Vuetify-контролами → `surface`/`on-surface`, границы `border`/`divider`; inverse не применять | удалить |
| `Roleplay/Scene/Component/Scene/ScenePreviewActorPanel.vue` | raw-rgb 2 | `rgba(15,23,42,.86)`, серый border, `v-chip` и `SceneDistanceField` (`DimensionalNumberField`) | HUD с Vuetify-контролами → `surface`/`on-surface`, границы `border`/`divider`; inverse не применять | удалить |
| `Roleplay/Scene/Component/Scene/SceneCanvas.vue` | style-hex 5, raw-rgb 10 | HUD legend/levels нативные, warning/error, фон canvas `#0f172a` | read-only HUD → `surface-inverse`/`on-surface-inverse`; warning → `warning-container`/`on-warning-container`; error → `error-container`/`on-error-container`; `.scene-canvas` фон остаётся контентным R2 | style-hex: expected 1, reason R2, removeWhen шаг 10; raw-rgb удалить |

Итог: 9 записей удаляются, 1 обновляется (`SceneCanvas` style-hex, R2). В allowlist остаётся 32 записи, все — R2/R3/R4 с причиной, владельцем и условием снятия. Если при реализации окажется, что какой-то HUD нельзя перевести на токены без потери контраста над произвольным canvas, запись не остаётся молча: она переклассифицируется в R2 с `removeWhen` шага 10 и обоснованием «цвет контента под overlay», а не «шаг 4».

### 7.2 Тени

- Глобальные Vuetify-тени потребляют `--v-shadow-*`-переменные из `global.css`; исправление `rgb(var(--v-shadow-color, …))` (§7.6) обязательно.
- `shadow-color = mix(#000, primary, 0.10)` почти чёрный в обеих темах; в тёмных темах тень сама по себе не читается. Аудит: у меню/диалогов/поповеров должна быть видна граница или `surface-raised`, а не только elevation.
- Локальные тени компонентов уже на `scrim` + alpha (37 `box-shadow` вне `CardTable`). В UI-хроме сырых чёрных теней не осталось; `CardPreview.vue` (R2) содержит чёрные `box-shadow`/`drop-shadow` и остаётся в контентной палитре шага 10. Миграция R4-файлов переводит их тени на `scrim`.
- Решение: формулы `shadowPrimaryMix` в этом шаге не менять; если smoke покажет невидимую тень, менять константу с bump `COMPILER_VERSION`.

### 7.3 Overlay и scrim

- `scrim` доставляется как обычный цвет; приложение использует `rgba(var(--v-theme-scrim), alpha)` (SlidePanel, drag-ghost, тени).
- Vuetify `.v-overlay__scrim` захардкожен `#000` с `--v-overlay-opacity: 0.32` и не использует токен. Решение: в `global.css` добавить `.v-overlay__scrim { background: rgb(var(--v-theme-scrim)); }`; opacity не менять. Визуально это почти без изменений (scrim почти чёрный), но токен получает потребителя.
- При аудите тёмных тем проверить диалоги/меню: при 0.32 затемнения поверх тёмной поверхности разница слабая; если контент под диалогом читается слишком хорошо, поднять `--v-overlay-opacity` локально в `global.css` (одно число, без темы).

### 7.4 Иконки и изображения

- MDI-иконки наследуют `currentColor`; правило — иконка на `primary`/`secondary`/`error`/`surface-inverse` должна стоять с парным `on-*`. Проверка: галерея и ручной smoke.
- `text-white` в аватарах/инициалах (3 записи allowlist) не мигрирует: фон identity, не тема. В тёмных темах он остаётся читаемым.
- Изображения, аватары, превью карт/станд и canvas не перекрашиваются (канон §1). Аудит: хром вокруг них (рамки, подписи, кнопки) использует токены; сами изображения остаются как есть.
- `AvatarCropStage.vue` (`#111`) остаётся техническим исключением до появления токена подложки медиа.

### 7.5 `border-opacity: 1`

Риск: Vuetify использует `--v-border-opacity` шире, чем «граница элемента». Решение: значение 1 сохраняется, потребители аудируются.

| Потребитель Vuetify | Где/сколько | Решение |
|---|---|---|
| `VProgressLinear` (`__background`, `__buffer`) | 31 использование вне `CardTable` | Явный override: `.v-progress-linear__background, .v-progress-linear__buffer { opacity: .12; }` — трек не сливается с indeterminate-полосой |
| `VCard` `border` | 31 | Структурная внешняя граница: оставить 1 (`border` — мягкий, 1.4:1); визуальная проверка в галерее |
| `VSheet` `border` | 14 | Структурная внешняя граница: оставить 1 |
| `VTable`/`VDataTable` | 16 таблиц вне `CardTable` | Внешнюю рамку/шапку оставить на `border`; строки и разделители — `rgb(var(--v-theme-divider))` (`.v-table .v-table__wrapper > table > tbody > tr > td`, `thead > tr > th`) |
| `VBtn` (outlined) | массово | Оставить 1 на `--v-border-color`: Vuetify-компоненты следуют мягкому `border`; контуры кастомных интерактивных контролов переведены на `border-strong` (3:1) |
| `VBtn` overlay активной `v-pagination` | 7 `v-pagination` | Override: `.v-pagination .v-pagination__item--is-active .v-btn__overlay { opacity: var(--v-activated-opacity, .12); }` |
| `VTimeline` | 2 | Линия/разделитель → `rgb(var(--v-theme-divider))` |
| `VDivider` | 87, ни одного с `color` | Override: `.v-divider:not([class*='text-']) { opacity: 1; border-color: rgb(var(--v-theme-divider)); }`; цветной `color`-проп сохраняется |
| `VProgressCircular` (трек) | — | Override: `.v-progress-circular__underlay { color: rgba(var(--v-theme-on-surface), .12); }`; индикатор остаётся цветным |
| `VList`/`VListItem`, `VChip`, `VExpansionPanel`, `VNavigationDrawer`, `VBottomNavigation` | — | Оставить 1: структурные границы; визуальный аудит |
| `.border*`-утилита | 51 | Оставить 1 для структурной границы; где нужна тонкая линия — `.border-divider` или явная alpha |
| `VSkeletonLoader` | не используется | Риск: при появлении нужен локальный opacity-override, иначе кости станут сплошного цвета `on-surface` |
| `rgba(var(--v-border-color), var(--v-border-opacity))` в коде | структурные потребители + 12 интерактивных контролов | Структурные карточки/панели/превью/свотчи остаются на мягком `border`; интерактивные контролы (`LightButton`, `DimensionalNumberInput`, `DimensionalNumberField`, `ThemeColorField`, `CharacteristicsTab`, `EditorInnateMatrix`, `EditorAbilityRow.__add`, `EditorStageRail__index`, `ItemModifierPickerDialog`, `MapSymbolPanel`, `RichTextEditor`, `RuleDescriptionEditor`) переведены на `rgb(var(--v-theme-border-strong))`. `FilterBar` — структурный контейнер: мягкая граница и деликатный hover на `primary-container`; попап фильтра — тень `elevation="8"` вместо `variant="outlined"` (чёрный `currentColor`). Тонкие разделители — `divider` или явная alpha |

Критерий приёмки: в галерее и на основных страницах нет «тяжёлых» линий у чипов/списков/таблиц; `v-divider` не ярче `border`; трек `v-progress-linear` не сливается с полосой; активная страница пагинации не залита сплошным overlay; у интерактивных элементов граница видна.

### 7.6 Служебные переменные в `global.css`

Точечные правки (без новых hex):

```css
--v-shadow-key-umbra-opacity: color-mix(in srgb, rgb(var(--v-shadow-color, var(--v-theme-on-surface))) 20%, transparent);
/* аналогично 14% и 12% */

:where(:focus-visible) {
  outline: 2px solid rgb(var(--v-focus-ring-color, var(--v-theme-primary)));
  outline-offset: 2px;
}
```

Причина: `--v-shadow-color`/`--v-focus-ring-color` в `:root` Vuetify печатает как `r, g, b`. Fallback тоже триплет (`--v-theme-on-surface`/`--v-theme-primary`), поэтому `rgb(...)` оборачивает оба случая.

### 7.7 Потребитель `surface-raised`

`surface-raised` сейчас не имеет потребителя в CSS (только `SEMANTIC_TOKENS.ts`, компилятор и тесты), а канон §10 требует потребителя для каждого токена. Решение: меню, поповеры и диалоги получают приподнятую поверхность явно.

```css
.v-menu > .v-overlay__content > .v-list:not([class*='bg-']),
.v-menu > .v-overlay__content > .v-sheet:not([class*='bg-']),
.v-menu > .v-overlay__content > .v-card:not([class*='bg-']),
.v-dialog > .v-overlay__content > .v-card:not([class*='bg-']),
.v-dialog > .v-overlay__content > .v-sheet:not([class*='bg-']),
.v-dialog > .v-overlay__content > form > .v-card:not([class*='bg-']),
.v-dialog > .v-overlay__content > form > .v-sheet:not([class*='bg-']) {
  background-color: rgb(var(--v-theme-surface-raised));
}
```

`:not([class*='bg-'])` сохраняет цветные поверхности (`color="primary"` и т.п.): Vuetify вешает на них `bg-<color>`. Правило использует только токен, не hex; `background-color`, а не `background`, чтобы не затирать градиенты. Галерея показывает меню и диалог с дефолтной и цветной поверхностью. Если визуальный аудит покажет, что разница `surface`/`surface-raised` слишком сильная или слабая, меняется `surfaceRaisedDelta` с bump `COMPILER_VERSION`; если правило конфликтует с компонентами — оно откладывается на шаг 9 с записанным риском, и `surface-raised` не заявляется как результат шага 4.

---

## 8. UI: переключатель в профиле и DEV-галерея

### 8.1 Переключатель в профиле

Файлы:

```text
Core/UI/Component/Theme/ThemeProfileSection.vue   // карточка-секция профиля
Core/UI/Component/Theme/ThemeOptionCard.vue        // опция: название, режим, свежие seed-цвета, selected
```

- `ThemeProfileSection` использует `useAppTheme()`: `themes`, `activeRef`, `applyTheme`. Контейнер списка — `role="group" aria-label="Тема интерфейса"`.
- Пять тем показываются карточками в порядке реестра; у каждой — название, метка «светлая/тёмная», полоски `primary`/`surface`/`secondary`/`tint` из `seeds` (без компиляции) и состояние выбора.
- `ThemeOptionCard` — настоящая кнопка `<button type="button">` с `:aria-pressed="selected"` и доступным именем «Тема <название>, <светлая|тёмная>». Enter/Space работают нативно, `focus-visible` использует глобальный focus-ring. Выбранное состояние дублируется иконкой `mdi-check-circle` и текстом «Выбрана», не только цветом/рамкой.
- Нажатие вызывает `applyTheme(ref)` → `ThemeManager.selectTheme` → применение и запись в `guest`-кэш. Это локально до шага 6; синхронизация с аккаунтом и `user-<id>`-scope вне границ.
- Подпись-пояснение: выбор сохраняется на этом устройстве.
- Регистрация в `main.ts` (composition root):
  ```ts
  const ThemeProfileSection = defineAsyncComponent(
    () => import('@/modules/Core/UI/Component/Theme/ThemeProfileSection.vue'),
  );
  // после registerUserModule()
  registerProfileSection({ id: 'theme', component: ThemeProfileSection });
  ```
- `UserProfilePage.vue` не меняется: секция рендерится существующим циклом `profileSections` для своего профиля.

### 8.2 DEV-галерея

Файлы:

```text
Core/UI/Component/Theme/ThemeGalleryDialog.vue      // fullscreen v-dialog, выбор темы, секции
Core/UI/Component/Theme/ThemeTokenSwatches.vue      // 39 токенов из CompiledTheme
Core/UI/Component/Theme/ThemeComponentSamples.vue   // образцы компонентов
Core/UI/Composables/useThemePreview.ts              // activeTheme + compiled palette (один computed)
```

- Кнопка «Галерея темы» показывается в `ThemeProfileSection` только при `import.meta.env.DEV`; `ThemeGalleryDialog` подключается через `import.meta.env.DEV ? defineAsyncComponent(...) : null`, чтобы production-бандл не содержал компонент. Это статический guard; фактическая проверка отсутствия галереи в production-бандле делается при релизной сборке пользователем (шаг 9), потому что `vite build` в этом шаге не запускается.
- Диалог закрывается по Esc (нативное поведение `VDialog`) и явной кнопкой закрытия с `aria-label="Закрыть галерею"`; focus trap и возврат фокуса обеспечивает `VDialog`.
- Внутри: селектор шести тем, все 39 токенов (37 цветов + `focus-ring`/`shadow-color` из `variables`), образцы `v-btn` (все варианты), `v-text-field`, `v-card` (elevation 0/4/8 и `border`), `v-sheet border`, `v-alert` error/warning/success/info, `v-chip`, `v-tabs`, `v-table` (шапка и строки), `v-list`, `v-expansion-panels`, `v-progress-circular`, `v-progress-linear` (determinate/indeterminate), `v-skeleton-loader`, `v-divider`, `v-pagination`, `v-timeline`, `v-menu` (дефолтная и цветная поверхность), `v-dialog` (дефолтная и цветная поверхность), `v-snackbar`, `v-tooltip`, `v-badge`, `.border*`-утилита, иконки на цветных фонах, аватар-заглушка изображения.
- Секции галереи повторяют пункты аудита §7: «границы и border-opacity», «тени и elevation», «overlay/scrim», «`surface-raised` и меню/диалоги», «иконки», «изображения».
- Логика: `useThemePreview` возвращает `{ activeRef, activeTheme, themes, applyTheme, palette }`; `palette` — `computed(() => themeCompiler.compile(activeTheme.seeds))`, собранный в `ThemePalette` (39 токенов). В `.vue` нет расчётов, только рендер.
- Галерея не участвует в разрешении темы страницы и не использует `v-theme-provider`: она меняет глобальную тему через тот же `ThemeManager`, что и профиль.

---

## 9. Тесты

| Файл | Что проверяется |
|---|---|
| `Core/UI/__tests__/Service/Theme/ThemeCompiler.test.ts` | Пять тем из `CANON_THEME_FIXTURES` + граничные фикстуры: 39 токенов, формат, `dark`, все пары §6.1, `divider < border`, `surface-raised`, зазор фона, `scrollbar`, детерминизм; негативные seed |
| `Core/UI/__tests__/Service/Theme/ThemeRegistry.test.ts` | Ровно шесть встроенных ref в порядке канона; `light` отсутствует; seed каждой темы равен `CANON_THEME_FIXTURES`; дубликат/формат/резерв; `fairy` нельзя удалить; `list` не мутирует; длина 6 |
| `Core/UI/__tests__/Service/Theme/ThemeManager.test.ts` | `getBuiltInDefinitions` даёт шесть тем; параметрически по шести: `applyTheme` меняет имя, `dark`-флаг, скомпилированные цвета, служебные ключи базовой темы; ключи `computedThemes[ref].colors` в пределах канона + allowlist §3.4; в `:root` `--v-border-opacity: 1`, все 37 `--v-theme-*` и триплеты `--v-shadow-color`/`--v-focus-ring-color`; блок `.v-theme--<ref>`; неизвестные ref (`system`, `dark`, `light`, `unknown`) → `fairy`; initial из кэша; кэш пишется; `applyForRoute` не сбрасывает выбор; повторное применение не вызывает `change`; merge пользовательской темы со служебными ключами; откат пользовательской темы |
| `Core/UI/__tests__/Composables/useAppTheme.test.ts` | `activeRef`/`activeTheme`/`themes` (шесть); `applyTheme('gobus')` меняет и сохраняет; неизвестный ref → `fairy`; `localStorage` чистится |
| `Core/UI/__tests__/Service/Theme/ThemeStorage.test.ts` | round-trip `guest`/`user-12` на реальном встроенном ref; мусор и `light`/`dark` в `last-active`; чужая `compilerVersion`; битый JSON |
| `Core/UI/__tests__/Service/Theme/ThemeResolver.test.ts` | Без изменений: четыре уровня, `routeName === undefined`, пустые карты |

Правила: тесты не используют переходную фикстуру; каждый тестовый файл чистит `localStorage`; для проверок создаются локальные экземпляры сервисов (глобальные синглтоны не мутируются). `CANON_THEME_FIXTURES` — единственный экспорт файла-фикстуры, импортируется через `@/`.

---

## 10. Ручной smoke

Dev-сервер запускает пользователь. Переключение — новый селектор в профиле или `window.__appTheme.set('<ref>')`. Для каждой из шести тем (`fairy`, `shasui`, `ice-kingdom`, `gobus`, `orkhan`, `ordinary`) пройти:

| Экран | Что проверять |
|---|---|
| Профиль | переключатель: активная карточка, смена темы без reload, карточки/поля/меню; Tab до карточек, Enter/Space переключают, выбранное состояние видно иконкой и текстом |
| Оболочка | топбар, сайдбар, хлебные крошки, hover |
| Чат, заметки, уведомления | пузыри, `primary-container`-выделения, разделители |
| RuleSpace и редакторы правил | фон раскрытых блоков, бывшие `bg-accent`, границы |
| Редактор персонажа | выбранные способности/инвентарь, поля, чипы |
| Игра/сессия/чат | `GameChatTab` бейдж `info/on-info`; диалоги; меню |
| Scene/Map | `SceneCanvas` HUD, `ScenePerfOverlay`, `SceneEditorSurface` (включая воду-переключатель), `SceneOverlayControls`, `ScenePreviewActorPanel`, `SceneFxLabPage` |
| Cards (наборы/колоды) | превью не перекрашены, хром читается |
| CardTable (read-only) | глобальные overrides (`border-opacity`, `.v-overlay__scrim`, shadow-переменные, шесть тем) не ломают стол; код не меняется, полноценная проверка — отдельная сессия |
| Галерея | все токены/компоненты, границы, `v-progress-linear`, `v-pagination`, строки `v-table`, `v-timeline`, `surface-raised` в меню/диалоге, тени, overlay, иконки, изображения; Esc и кнопка закрытия закрывают диалог |
| Клавиатура | Tab по интерактивным элементам: видимый `focus-visible`; Enter/Space на карточках темы и кнопках; Esc в галерее |
| Изображения/аватары | не перекрашены, подписи и рамки читаются |

Отдельно в каждой теме: нет невидимого текста, нет светлых артефактов на тёмных поверхностях и наоборот, `v-divider` не ярче `border`, меню/диалоги отделены от фона, в консоли нет предупреждений Vuetify о теме.

---

## 11. Порядок работ

Этапы выполняются последовательно. «Зелёно» после этапа означает: команда этапа завершилась успешно, ратчет не показывает ни новых нарушений, ни устаревших записей, а ручной smoke затронутых экранов не нашёл регрессий. Dev-сервер запускает пользователь; команды сборки и полного прогона в этапы не входят.

### 11.1 Этапы

| # | Этап | Работа | Команда | Зелёный результат |
|---|---|---|---|---|
| 1 | Baseline | Ничего не менять: зафиксировать текущие числа ратчета (41 запись), 91 строку `--v-border-color` (90 точных + 1 с `0.7`) и зелёные тесты темы | `cd draft-front_1.2ds && npm run theme:ratchet && npx vitest run src/modules/Core/UI/__tests__/Service/Theme src/modules/Core/UI/__tests__/Composables/useAppTheme.test.ts` | Ratchet зелёный, тесты темы зелёные; baseline записан в отчёт |
| 2 | Реестр, legacy, `light`, `COMPILER_VERSION=2` | Пять тем в `BUILTIN_THEMES`; удалить `LEGACY_THEME_DEFINITIONS` и `vuetifyThemeSnapshot`; обновить `ThemeManager`, синглтон, `plugins/vuetify.ts`, тесты; bump версии | `npx vitest run src/modules/Core/UI/__tests__/Service/Theme src/modules/Core/UI/__tests__/Composables/useAppTheme.test.ts && npx vue-tsc --noEmit` | Нет импортов legacy; шесть тем; тесты и типы зелёные |
| 3 | `global.css` и `border-opacity` | `rgb()`-обёртки; `.v-divider`; `.v-overlay__scrim`; треки `v-progress-linear`/`v-progress-circular`; строки `v-table`; overlay `v-pagination`; `v-timeline`; потребитель `surface-raised` | `npx vitest run src/modules/Core/UI/__tests__/Service/Theme/ThemeManager.test.ts && npm run theme:ratchet && npx vue-tsc --noEmit` | Новых сырых цветов нет, ratchet зелёный, тема-тесты зелёные; smoke оболочки и профиля |
| 4 | R4-оверлеи по файлам | По одному файлу из §7.1: миграция и правка allowlist; после каждого файла — ратчет | `npm run theme:ratchet` после каждого файла | 0 нарушений, 0 устаревших; после всех — 32 записи; smoke Scene/Map |
| 5 | Переключатель в профиле | `ThemeProfileSection`/`ThemeOptionCard`, регистрация в `main.ts`, доступность из §8.1 | `npm run theme:ratchet && npx vue-tsc --noEmit && npm run lint:check && npm run format:check` | Команды зелёные; выбор темы работает и переживает reload (guest-кэш) |
| 6 | DEV-галерея | `ThemeGalleryDialog`/`ThemeTokenSwatches`/`ThemeComponentSamples`/`useThemePreview`, DEV-guard | `npm run theme:ratchet && npx vue-tsc --noEmit && npm run lint:check && npm run format:check` | Команды зелёные; в DEV галерея открывается, в production-ветке нет статического импорта (проверка бандла — при релизной сборке) |
| 7 | Smoke и гейт | Матрица §10 по шести темам; финальные проверки | `npm run theme:ratchet && npm run theme:ratchet:test && npx vue-tsc --noEmit && npm run lint:check && npm run format:check && npx vitest run src/modules/Core/UI/__tests__/Service/Theme src/modules/Core/UI/__tests__/Composables/useAppTheme.test.ts` | Все полосы зелёные; пользователю предложен полный прогон |

### 11.2 Чеклист

- [ ] `BUILTIN_THEMES` содержит шесть тем канона с названиями §0; `light` удалена.
- [ ] `LEGACY_THEME_DEFINITIONS.ts` удалён; импортов и пятого аргумента `ThemeManager` нет.
- [ ] `plugins/vuetify.ts` регистрирует `themeManager.getBuiltInDefinitions()`; `defaultTheme` — `fairy`.
- [ ] `vuetifyThemeSnapshot.ts` удалён; `ThemeManager.test.ts` проверяет шесть тем на реальном Vuetify без снимка.
- [ ] `COMPILER_VERSION` увеличен до 2 с комментарием причины.
- [ ] Все тесты, использовавшие `light` как тему приложения, переведены на встроенные темы; `light` проверяется как неизвестный ref → `fairy`.
- [ ] `RESERVED_THEME_REFS` сохраняет `light`/`dark` с комментарием; `ThemeStorage` не ломается на старом кэше.
- [ ] `CONTRAST_PAIRS` покрывает все пары §6.1; шесть тем проходят контраст в светлом и тёмном режиме; `error…info/surface ≥ 4.5` для встроенных.
- [ ] `on-info/info ≥ 4.5` во всех шести темах; бейдж в `GameChatTab` читается.
- [ ] `global.css`: `rgb()`-обёртки для `--v-shadow-color`/`--v-focus-ring-color`; `v-divider`-override; `.v-overlay__scrim` на `scrim`; треки `v-progress-linear`/`v-progress-circular`, строки `v-table`, overlay `v-pagination`, `v-timeline`; потребитель `surface-raised` для меню/диалогов.
- [ ] R4-записи шага 4 закрыты: 9 удалены, `SceneCanvas` style-hex обновлена до 1 (R2, шаг 10); `npm run theme:ratchet` зелёный; в allowlist 32 записи, все с полями.
- [ ] `border-opacity: 1` аудит §7.5 пройден: `v-divider`, `v-progress-linear`, `v-progress-circular`, строки `v-table`/`v-data-table`, `v-pagination`, `v-timeline`, `v-card`/`v-sheet border`, `.border*`, чипы, списки, кнопки; `v-skeleton-loader` отмечен риском.
- [ ] 90 точных строк `rgba(var(--v-border-color), var(--v-border-opacity))` + `FilterBar.vue:155` с `0.7` классифицированы: структурные границы остались, разделители переведены на `divider` или явную alpha.
- [ ] `ThemeProfileSection`/`ThemeOptionCard` созданы как доступные кнопки (`aria-pressed`, Enter/Space, focus-visible, выбранное состояние иконкой и текстом); секция зарегистрирована в `main.ts`; выбор работает и переживает reload (guest-кэш).
- [ ] DEV-галерея доступна из профиля только в DEV, закрывается Esc и кнопкой, не имеет статического импорта в production-ветке; фактическая проверка бандла — при релизной сборке.
- [ ] Ручной smoke §10 пройден по каждой из шести тем.
- [ ] `npx vue-tsc --noEmit`, `npm run lint:check`, `npm run format:check`, точечный `npx vitest` зелёные.
- [ ] `Cards/CardTable/**`, бэкенд, `ui-system.md`, doc-index, канон и роудмап не менялись; read-only smoke CardTable из §10 пройден.

---

## 12. Проверки

```bash
cd draft-front_1.2ds
npx vitest run src/modules/Core/UI/__tests__/Service/Theme \
  src/modules/Core/UI/__tests__/Composables/useAppTheme.test.ts
npm run theme:ratchet
npm run theme:ratchet:test
npx vue-tsc --noEmit
npm run lint:check
npm run format:check
```

Полный прогон (`npm run test`, `bash tools/test-full.sh`) самостоятельно не запускается: после ручного smoke пользователю даётся инструкция и предложение прогнать полный гейт (`AGENTS.md`). Dev-сервер не запускается агентом.

Проверка production-бандла на отсутствие DEV-галереи выполняется при релизной сборке (`vite build` делает пользователь, `frontend-rules.md` §6); в этом шаге статически проверяется, что галерея подключена только через `import.meta.env.DEV` и динамический импорт.

---

## 13. Риски

1. **Большой визуальный diff.** Компилятор даёт другие значения, чем legacy (`primary-container`, `primary-hover`, `error/info`, все `on-*`). Это ожидаемо; митигация — галерея, smoke по каждой теме, отсутствие пиксельного паритета как критерия.
2. **`border-opacity: 1` усиливает служебные границы Vuetify.** `v-divider`, `v-progress-linear`, `v-progress-circular`, `v-table`/`v-data-table`, `v-card`/`v-sheet border`, `v-pagination`, `v-timeline`, чипы, списки. Митигация: аудит §7.5, точечные overrides, галерея; `v-skeleton-loader` зафиксирован риском.
3. **Служебные переменные-триплеты.** `--v-shadow-color`/`--v-focus-ring-color` ломают `global.css`, если их не обернуть в `rgb()`. Митигация: правка §7.6 и регрессионный тест на `:root`.
4. **Тёмные темы вскрывают светлые допущения.** Тени почти невидимы, overlay слабый, изображения без тёмных вариантов. Митигация: `surface-raised` + границы вместо тени, scrim-токен, аудит R4, smoke.
5. **R4-оверлеи над canvas.** `surface-inverse` меняет фон, но не перекрашивает `on-*` у Vuetify-детей; миграция может дать светлый текст на светлой панели (и наоборот) либо потерять контраст границы. Митигация: разделение read-only HUD / HUD с контролами (§7.1), `rgba(var(--v-theme-on-surface-inverse), …)` вместо `border`, галерея, smoke Scene/Map; спорное переклассифицируется в R2 с обоснованием, а не остаётся молча.
6. **Деривация не достигает контраста на каком-то seed.** Компилятор бросает; встроенная тема валит сборку/тест. Митигация: параметрический тест, детерминированный сдвиг кандидата, правка seed только с bump версии.
7. **Старый кэш.** Без bump `COMPILER_VERSION` legacy-фон вернулся бы в шаг 6. Митигация: версия 2.
8. **Тесты всё ещё ссылаются на `light`.** Митигация: таблица §5.4 и полный `emit`-список при удалении.
9. **Удаление снимка скрывает регрессию слияния.** Митигация: точечные проверки эффективной темы и служебных ключей вместо снимка.
10. **Порядок регистрации профильной секции.** `getProfileSections()` читается в setup страницы; регистрация обязана быть до монтирования (main.ts). Митигация: регистрация в composition root рядом с `registerUserModule`.
11. **DEV-галерея в production-бандле.** Митигация: `import.meta.env.DEV`-ветка и динамический импорт.
12. **Allowlist не тянется.** После миграции 9 записей должны исчезнуть; ратчет валит устаревшие записи. Митигация: `theme:ratchet` после каждого файла.
13. **Параллельные сессии меняют дерево.** Baseline ратчета и числа канона не копируются; всё пересчитывается на момент реализации.
14. **Правило `surface-raised` для меню/диалогов может перекрыть цветные поверхности.** Митигация: `:not([class*='bg-'])`, `background-color` вместо `background`, галерея с дефолтной и цветной поверхностью; при конфликте правило откладывается на шаг 9 с записанным риском.

---

## 14. Решения на пересмотр

Блокирующих нет. Решения, которые ревизор может пересмотреть:

1. **`border-opacity`**: оставить 1 с точечными overrides (§7.5) или вернуть Vuetify-дефолт 0.12 и мигрировать интерактивные границы на `rgb(var(--v-theme-border))` вручную. План выбирает первое: канон §10 уже доставляет `border` через `border-color`, а overrides дешевле ручной миграции полей/кнопок.
2. **R4-оверлеи**: принять разделение «read-only HUD → `surface-inverse`, HUD с Vuetify-контролами → `surface`» или часть оставить фиксированным тёмным контентом. План выбирает разделение и миграцию, потому что это DOM-хром; при провале контраста на canvas запись переклассифицируется в R2 с шагом 10.
3. **Scope профильного выбора**: писать в `guest`-кэш (план) или сразу в `user-<id>`-scope. План выбирает `guest`: идентичность пользователя в секции не пробрасывается, а синхронизация — шаг 6.
4. **`COMPILER_VERSION`**: bump ради инвалидации кэша (план) или только при реальной правке формул. План выбирает bump: источник палитры меняется на компилятор.
