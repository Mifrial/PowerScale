# План шага 3 — миграция на семантические токены и чистка хардкода

**Статус:** ~СДЕЛАНО~ — шаг 3 роудмапа [`theme-roadmap.md`](theme-roadmap.md), 2026-12-20.

**Реализация:** ~VUE~.

**Опираться на:** ~VUE~ — канон [`theme-system.md`](theme-system.md) (особенно §3 токены, §4 контраст, §5 деривация, §6 legacy→semantic, §11 аудит и классификация, §12 правила применения); фактическое состояние `draft-front_1.2ds` (Vuetify 3.12.11, движок темы шага 2 уже в дереве); план шага 2 [`theme-plan-02-engine.md`](theme-plan-02-engine.md); правила [`frontend-rules.md`](../../draft-front_1.2ds/frontend-rules.md) §2, §3, §8. ~НЕ ОСНОВА~ — `docs/specs/` без прямой ссылки; контентная палитра `Map`/`Scene`/`CardPreview`/`StandeePreview` как источник UI-цветов; текущая реализация карточного стола (вне скоупа, отдельная сессия).

Цель шага: перевести UI-хром с ad-hoc цветов и legacy-ключей на семантические токены канона, определить отсутствующие ключи, исправить известные дефекты `outline` и `primaryDark`/`primary-hover`, поставить ratchet против возврата хардкода и оставить в allowlist только контент, identity-палитры и технически обоснованные исключения. Результат шага: ноль несанкционированных цветов в UI-хроме и ни одного обращения к ключу вне канона.

---

## 1. Границы шага

| Входит | Не входит |
|---|---|
| Замена legacy-ключей (`primaryLight`, `primaryDark`, `outline`, `accent`) на семантические токены | Новые встроенные темы и их авторская палитра (шаг 4) |
| Переходные семантические алиасы в legacy-слое и исправление fairy-бага | Редактор пользовательской темы (шаг 8) |
| Миграция hex/`rgb`/`rgba` в UI-хроме по модулям и слоям | Токены карточного стола: `src/modules/Cards/CardTable/**` |
| Allowlist для контентной палитры, identity-цветов и технических исключений | Контентная палитра как отдельный трек (шаг 10) |
| Скрипт-ратчет + allowlist с обязательными полями | Бэкенд, синхронизация тем с аккаунтом (шаги 5–6) |
| `:focus-visible` и потребители `--v-shadow-color` в `global.css` | Темы по страницам и резолвер назначений (шаг 7) |
| Обновление переходной фикстуры эффективной темы | Удаление `LEGACY_THEME_DEFINITIONS` (шаг 4) |

Отдельно: dev-сервер фронтенда запускает пользователь, агент его не трогает; `composer docs-map`/`docs-check` и `doc-index` в этом шаге не обновляются (это делает менеджер). «Редактор» в границах шага понимается как редактор темы (шаг 8); редакторы контента (`Scene`, `Map`, `Character`) входят в миграцию как UI-хром.

---

## 2. Ключевые решения

1. **Переходные алиасы живут в `LEGACY_THEME_DEFINITIONS`, а не в CSS.** До шага 4 в рантайме применяется legacy-слой, поэтому `primary-container`, `primary-hover` и `border-strong` должны быть настоящими цветами Vuetify-темы, иначе `rgb(var(--v-theme-…))` в мигрированных SFC станет невалидным. Алиасы удаляются вместе с legacy-слоем на шаге 4.
2. **`outline` не становится новым ключом.** Единственный потребитель (`LootDistributeDialog.vue:307`) переводится на `border-strong`; `outline` как имя цвета больше не существует (канон §3.3).
3. **Fairy-баг `primaryDark` исправляется в источнике.** В fairy `primaryDark` равен `#0D47A1` (синий, скопирован из `light`). Новое значение — `#d60090`: HSL-сдвиг `#ff00ac` на −8 % светлоты; контраст с белым `on-primary` 4.93:1. Тот же цвет получает алиас `primary-hover`.
4. **`accent` в UI-хроме = `secondary`.** Шесть `bg-accent` в редакторах Rule переводятся в `bg-secondary`; отдельного токена `accent` нет (канон §6). Исключение — identity-палитра `Messages/Chat/Constant/avatarColors.ts`: там `'accent'` заменяется фиксированным identity-hex `#82B1FF` (текущее legacy-значение), чтобы identity не зависела от темы.
5. **`color="medium-emphasis"` запрещён и мигрирует.** Семь мест переводятся на `color="on-surface-variant"` или класс `text-medium-emphasis`; `text-medium-emphasis` (799 использований) не мигрирует.
6. **`--v-border-opacity: 0.12` удаляется из `global.css`.** Это локальное перекрытие темы; Vuetify-дефолт тот же 0.12, поэтому сейчас вид не меняется, а шаг 4 сможет выставить `border-opacity: 1`. Из 103 потребителей `var(--v-border-opacity)` мигрируют только 13 строк `divider + border-opacity`; `rgba(var(--v-border-color), var(--v-border-opacity))` остаётся каноническим использованием служебной переменной и проверяется визуально на шаге 4.
7. **Override-слой шага 3 минимален.** В `global.css` добавляются `:where(:focus-visible)` (через `var(--v-focus-ring-color, rgb(var(--v-theme-primary)))`) и переопределение трёх Vuetify shadow-переменных через `color-mix` от `var(--v-shadow-color, rgb(var(--v-theme-on-surface)))`; `color-mix` уже используется в `CardPreview.vue`, новой зависимости не требуется, а новый hex в `global.css` не появляется. Полный аудит теней в тёмных темах — шаг 4/9.
8. **Ратчет — отдельный Node-скрипт в `draft-front_1.2ds/tools/theme-ratchet/`, не ESLint-правило и не тест.** Он запускается npm-скриптом `theme:ratchet` и проверяется в каждом подшаге. Причина: это инструмент разработки, а не код приложения; `eslint/` уже задаёт прецедент корневой папки инструментов.
9. **Allowlist структурированный, самопроверяющийся и с ожидаемым числом совпадений.** Каждая запись содержит `rule`, точный `path`, (`key` для ключей), `expected`, `reason`, `owner`, `removeWhen`. Рост числа совпадений и устаревшая запись (совпадений меньше ожидаемого или ноль) — ошибка ратчета, а не тишина: ратчет обязан затягиваться.
10. **`Cards/CardTable/**` исключается по префиксу пути в конфиге скрипта, а не записью allowlist** (канон §11.2 R6, §11.4). Тесты исключаются шаблоном путей.
11. **Порядок подшагов безопасный: сначала алиасы и ратчет, затем слои от ядра к периферии.** Каждый подшаг заканчивается зелёным ратчетом и точечными тестами; полный `npx vitest run` — перед финальным гейтом.
12. **Переходная фикстура эффективной темы не удаляется, а осознанно обновляется.** Изменения фикстуры перечислены явно (новые алиасы и fairy `primaryDark`), чтобы тест продолжал ловить незапланированные расхождения.
13. **Hex в `<template>`/`<script>` не ратчится** (канон §11.6 ограничивает правило `<style>` SFC): он классифицируется вручную в подшагах; расширение ратчета на inline-стили решением §11 не вводится сейчас.
14. **Material-цвета вне темы запрещены в хроме, а их инвентарь шире одного `grey`.** Кроме статических пропов есть динамические `'grey'` в чипах, иконках, grid-колонках и статусных константах, `'amber'`, `color="disabled"`, `text-white` и `bg-error-lighten-5`; полная классификация — §4.5. `grey` в позиции текста/иконки → `on-surface-variant`, в позиции чипа/фона → `surface-variant`.

---

## 3. Проверенные факты

Замеры 2026-12-20 из `draft-front_1.2ds`; рабочее дерево содержит правки параллельных сессий, поэтому числа по `CardTable` нестабильны, а числа «вне CardTable» стабильны.

### 3.1 Состояние движка после шага 2

- `src/plugins/vuetify.ts` уже не содержит темы-константы: `defaultTheme: GLOBAL_DEFAULT_THEME_REF`, `themes: LEGACY_THEME_DEFINITIONS`.
- `LEGACY_THEME_DEFINITIONS` (`Core/UI/Constant/Theme/Registry/`) содержит две темы — `light` и `fairy` — с 17 legacy-цветами: `primary`, `primaryLight`, `primaryDark`, `scrollbar`, `divider`, `scrim`, `secondary`, `accent`, `error`, `info`, `success`, `warning`, `background`, `surface`, `surface-variant`, `on-surface`, `on-surface-variant`. Служебных `variables` там нет.
- `ThemeManager.getDefinition` сначала возвращает эквивалент из `LEGACY_THEME_DEFINITIONS`, и только потом компилирует seed. Поэтому в шаге 3 рантайм-тема остаётся legacy, а скомпилированная палитра (`primary-container`, `primary-hover`, `border-strong`, все `on-*`) до шага 4 недоступна.
- `main.ts` уже имеет порядок `app.use(vuetify)` → `applyInitial` → `router.afterEach` → `app.use(router)` → `mount`; DEV-переключатель `window.__appTheme` реализован.
- `ThemeManager.test.ts` сравнивает эффективные `computedThemes.light`/`fairy` и фрагмент `:root` с фикстурой `vuetifyThemeSnapshot.ts` через строгий `toEqual`. Любая правка legacy-определений обязана обновить фикстуру.
- Во всём `src` нет `v-theme-provider` и нет локальных объявлений `--v-theme-*:` вне `CardTable`.

### 3.2 Legacy-ключи, дефекты и потребители

| Legacy | Semantic | Обращений | Где | Состояние |
|---|---|---|---|---|
| `primaryLight` | `primary-container` | 22 | `global.css` + 18 SFC | определён в обеих темах; потребителей много |
| `primaryDark` | `primary-hover` | 0 в CSS | только определения и фикстура | у `fairy` `#0D47A1`, скопирован из `light` — дефект |
| `outline` | `border-strong` | 1 | `Roleplay/Game/Component/Detail/LootDistributeDialog.vue:307` | **нигде не определён**: `border: 1px solid rgb(var(--v-theme-outline))` невалиден, рамка не рисуется |
| `accent` | `secondary` | 6 | 5 SFC в `Roleplay/Rule/Component/Editors/` | определён в обеих темах; `bg-accent` |
| `on-info` | `on-info` | 1 | `Roleplay/Game/Component/Detail/GameChatTab.vue:103` | Vuetify автогенерирует `#fff`: контраст к `#ff00a8` ≈ 3.6, к `#2196F3` ≈ 3.1 — ниже 4.5 |
| `color="medium-emphasis"` | не токен | 7 | `Core/UI` (5), `Core/User` (1), `Roleplay/Character` (1) | opacity-утилита в пропе цвета; запрещено каноном |
| Material-цвета и `color="disabled"` | см. §4.5 | ≈21 `grey` + `amber` + `disabled` + 3 `text-white` + `bg-error-lighten-5` | чипы, иконки, grid-колонки, статусные константы | часть мигрирует на токены, часть уходит в allowlist |

Уникальных ключей в `var(--v-theme-*)` — 18: `primary`, `on-surface`, `surface`, `primaryLight`, `divider`, `error`, `on-surface-variant`, `surface-variant`, `warning`, `scrim`, `on-primary`, `success`, `background`, `secondary`, `scrollbar`, `info`, `outline`, `on-info`.

### 3.3 Хардкод вне карточного стола

| Метрика | Число | Комментарий |
|---|---|---|
| hex в `<style>` SFC | 41 вхождение / 38 строк / 12 файлов | `CardPreview` 15, `StandeePreview` 5, `SceneCanvas` 5, `ScenePerfOverlay` 3, `MapRecognitionPanel`/`GameMapPanel` по 2, остальные по 1 |
| литералы `rgb/rgba` без `var(` | 170 вхождений / 165 строк / 45 файлов | преимущественно контентные painter'ы `Map`/`Scene`/`Standee`/`CardPreview`; ратчет считает вхождения `rgba?\((?!var\()`, а не строки |
| `var(--v-border-opacity)` | 103 строки | 90 — `--v-border-color`, 13 — `divider`; остальных паттернов нет |
| hex всего вне `CardTable` | 344 строки / 376 вхождений | включая TS-константы, моки и контент |
| hex в `CardTable` | 75 строк внутри `<style>` | исключены путём до отдельной сессии |
| hex в тестах | 285 строк | исключены шаблоном путей; число выросло после шага 2 из-за фикстуры `vuetifyThemeSnapshot.ts` |

Числа по hex и `rgb` пересняты после шага 2; baseline ратчета всё равно строится заново на момент реализации. Зональные числа ниже — предварительные и переснимаются вместе с baseline.

Зоны (предварительно, по методике канона §11.3): `Roleplay/Map` 171, `Core/UI` 94 (из них 45 — `UI_COLOR_PALETTE`, 34+7+3+2+2+1 — константы темы, `useFileDragGhost` и identity-палитра), `Roleplay/Scene` 29, `Cards/Card` 16, `Cards/CardSet` 15, `Roleplay/Game` 10, `Roleplay/Standee` 6, `Core/File` 2, `Core/User` 1. Зональное ведро не является ratchet-исключением: каждый файл классифицируется отдельно.

Ключевые команды (сокращённые, как в каноне §11.1):

```bash
cd draft-front_1.2ds

# hex в <style> SFC вне CardTable
awk '/<style/ { inStyle=1 }
     inStyle && /#[0-9a-fA-F][0-9a-fA-F][0-9a-fA-F]/ { styleHex++ }
     !inStyle && /#[0-9a-fA-F][0-9a-fA-F][0-9a-fA-F]/ { otherHex++ }
     /<\/style>/ { inStyle=0 }
     END { printf "style: %d, other: %d\n", styleHex, otherHex }' \
  $(grep -rlE "#[0-9a-fA-F]{3,8}\b" src --include=*.vue | grep -v __tests__ | grep -v CardTable)

# литералы rgb/rgba без var(): вхождения, не строки
grep -rnoP '\brgba?\((?!\s*var\()' src --include=*.vue --include=*.ts --include=*.css \
  | grep -v __tests__ | grep -v '\.test\.' | grep -v CardTable | wc -l   # 170

# ключи var(--v-theme-*)
grep -rohE "var\(--v-theme-[a-zA-Z0-9_-]+" src --include=*.vue --include=*.ts --include=*.css \
  | sed 's/var(--v-theme-//' | sort | uniq -c | sort -rn

# потребители border-opacity
grep -rn "var(--v-border-opacity)" src --include=*.vue --include=*.ts --include=*.css \
  | grep -v __tests__ | grep -v CardTable | wc -l                                   # 103
```

### 3.4 Ограничения инструментов

- В `draft-front_1.2ds` нет папки `tools/` или `scripts/`; прецедент корневого инструмента — `eslint/no-foreign-module-internals.js` + `eslint/no-foreign-module-internals.test.ts`.
- `package.json` не имеет скриптов цвета; есть `test`, `test:fast`, `format`, `format:check`, `lint`, `lint:check`.
- `vite.config.ts` включает тесты `src/**/*.{test,spec}.ts` и `eslint/**/*.test.ts`; `tools/**` в тестовую полосу не входит.
- `tsconfig.json` включает только `src/**/*.ts` и `src/**/*.vue`; скрипт в `tools/` не проверяется `vue-tsc`, но проверяется ESLint/Prettier.

---

## 4. Правила миграции

### 4.1 Таблица legacy → semantic

Берётся из канона §6 без изменений:

| Legacy | Semantic | Область | Примечание |
|---|---|---|---|
| `primaryLight` | `primary-container` | UI-хром | 22 обращения |
| `primaryDark` | `primary-hover` | UI-хром | fairy-дефект исправляется |
| `outline` | `border-strong` | UI-хром | нигде не определён |
| `accent` | `secondary` | только UI-хром | отдельного токена нет |
| `on-info` | `on-info` | UI-хром | остаётся автогенерируемым в шаге 3; явное значение и контраст — шаг 4 |
| `surface-variant`, `on-surface-variant` | те же имена | UI-хром | остаются Material-именами |
| `scrollbar`, `divider`, `scrim` | те же имена | UI-хром | уже в наборе |
| `text-medium-emphasis` | не мигрирует | UI-хром | opacity-утилита |
| `avatarColors`, `accentColor` (Scene/Map), `LEVEL_TINT_COLORS` | контентная палитра | контент | шаг 10; `accent` в `avatarColors` заменяется фиксированным hex уже в шаге 3 |

### 4.2 Паттерны замен

| Сейчас | Куда | Примечание |
|---|---|---|
| `rgb(var(--v-theme-primaryLight))` | `rgb(var(--v-theme-primary-container))` | механически |
| `rgba(var(--v-theme-primaryLight), α)` | `rgba(var(--v-theme-primary-container), α)` | α сохраняется |
| `rgb(var(--v-theme-primaryDark))` | `rgb(var(--v-theme-primary-hover))` | потребителей сейчас нет |
| `rgb(var(--v-theme-outline))` | `rgb(var(--v-theme-border-strong))` | `LootDistributeDialog` |
| `bg-accent` | `bg-secondary` | 6 мест |
| `color="medium-emphasis"` | `color="on-surface-variant"` или класс `text-medium-emphasis` | по контексту |
| Material-цвета (`grey`, `amber`, `white`, `bg-error-lighten-5`) и `color="disabled"` | см. §4.5 | классификация по позиции: токен или allowlist |
| `rgba(var(--v-theme-divider), var(--v-border-opacity))` | `rgb(var(--v-theme-divider))` (или явная α, если нужна прежняя едва заметность) | 13 строк |
| `rgba(var(--v-border-color), var(--v-border-opacity))` | не мигрирует | служебная переменная Vuetify; на шаге 4 станет сплошной — визуальный аудит там |
| `rgba(var(--v-theme-<token>), α)` | не мигрирует | канон §12 разрешает токен + явную α |
| чёрные тени `rgba(0, 0, 0, …)` | `rgba(var(--v-theme-scrim), var(--v-shadow-*-opacity))` или потребитель `--v-shadow-color` | по контексту |
| hex в `<style>` UI-хрома | `rgb(var(--v-theme-<token>))` / `rgba(...)` | контент → allowlist |
| hex/rgb в контентном painter'е | остаётся | allowlist R2, шаг 10 |

Правила применения (канон §12): цвет UI-хрома — только `rgb(var(--v-theme-<token>))`, `rgba(var(--v-theme-<token>), α)` или канонический проп Vuetify. `on-*` не используется для декоративных фонов; `primary` не используется для ошибок; Material-цвета в хроме запрещены.

### 4.3 Переходные алиасы в legacy-слое

Добавляются в оба объекта `LEGACY_THEME_DEFINITIONS` (значения стартовые, снимаются на шаге 4):

| Ключ | `light` | `fairy` | Откуда | Снимается |
|---|---|---|---|---|
| `primary-container` | `#EFF5FC` | `#ffe5f3` | текущий `primaryLight` | шаг 4 |
| `on-primary-container` | `#000000` | `#000000` | текущий автоген `on-primaryLight` | шаг 4 |
| `primary-hover` | `#0D47A1` | `#d60090` | `primaryDark`; fairy исправлен HSL-сдвигом −8 % | шаг 4 |
| `border-strong` | `#757575` | `#757575` | `secondary`; контраст к surface 4.61 / 4.09 | шаг 4 |

Дополнительно в том же слое:

- `fairy.colors.primaryDark`: `#0D47A1` → `#d60090` (исправление дефекта; потребителей в CSS нет).

`on-info` в шаге 3 не правится: контрастный дефект (§3.2) уходит в визуальный аудит шага 4.

Отдельно, не в theme-слое: `Messages/Chat/Constant/avatarColors.ts` содержит `'accent'`; он заменяется фиксированным identity-hex `#82B1FF` (текущее значение legacy `accent`), чтобы identity-палитра не зависела от темы. Остальные имена в массиве (`primary`, `secondary`, …) остаются как есть до трека контентной палитры (шаг 10).

`primaryLight`, `primaryDark` и `accent` остаются в определениях до шага 4: их удаление вместе с legacy-слоем не должно маскировать забытых потребителей. После миграции любые обращения к ним ловит ратчет.

### 4.4 Политика allowlist

Запись allowlist — это файл `tools/theme-ratchet/allowlist.mjs` со схемой:

```ts
interface ThemeRatchetAllowlistEntry {
  rule: 'style-hex' | 'raw-rgb' | 'theme-key';
  path: string;      // точный путь файла от draft-front_1.2ds; префиксы запрещены
  key?: string;      // обязателен для theme-key: 'primaryLight' | 'grey' | 'white' | …
  expected: number;  // ожидаемое число вхождений (matches), не строк; для theme-key — для пары path+key
  reason: string;    // почему цвет законен
  owner: string;     // модуль-владелец
  removeWhen: string;// условие снятия
}
```

Правила:

- все поля обязательны и непусты; `key` запрещён для `style-hex`/`raw-rgb` и обязателен для `theme-key`;
- путь существует, запись не дублируется по `(rule, path, key)`;
- `Cards/CardTable/**`, тесты и `__tests__` в allowlist запрещены — это исключения по пути;
- `expected` сверяется с фактическим числом вхождений: больше — новое нарушение, меньше или ноль — устаревшая запись; оба случая валят ратчет с просьбой убрать нарушение или понизить/удалить запись;
- для `theme-key` совпадение идёт по точной паре `(path, key)`, поэтому новый legacy-ключ в уже allowlisted-файле ловится; запись допустима только для `LEGACY`/`MATERIAL`-имени, неизвестный ключ в allowlist отвергается;
- для `style-hex`/`raw-rgb` счётчик ловит рост, но не замену одного значения на другое при том же числе; это осознанный компромисс, а файл-владелец должен уйти в шаг 10.

---

### 4.5 Material-цвета и opacity-утилиты в пропах

Классификация всех вхождений вне `CardTable` (файлы и строки проверены 2026-12-20):

| Место | Сейчас | Куда | Категория |
|---|---|---|---|
| `Core/UI/Component/Grid/cells/ActiveCell.vue:18`, `Core/User/Page/GroupDetailPage.vue:58`, `Core/User/Component/UserProfileSlider.vue:126`, `Core/User/Component/ProfileInfoCard.vue:68`, `Roleplay/RuleSpace/Page/SpacesPage.vue:64`, `Roleplay/Standee/Page/StandeeEditPage.vue:109` | `grey` в чипах статуса | `surface-variant` | токен |
| `Messages/Notifications/Component/NotificationItem.vue:22`, `Messages/Chat/init.ts:179` | `grey` в иконке/цвете | `on-surface-variant` | токен |
| `Core/User/Constant/Grid/groups/columns.ts:17`, `Core/File/Constant/Grid/files/columns.ts:21,36`, `Roleplay/Keyword/Constant/Grid/keywords/columns.ts:17`, `Roleplay/Standee/Constant/Grid/standees/columns.ts:16,29`, `Messages/Notifications/Constant/Grid/templates/columns.ts:16` | `grey` в `trueColor`/`falseColor` grid-колонок | `on-surface-variant` | токен |
| `Roleplay/Game/Constant/GameInvitationStatus/GAME_INVITATION_STATUS.ts:14`, `GameMembershipStatus/GAME_MEMBERSHIP_STATUS.ts:12`, `GameStatus/GAME_STATUS_COLOR.ts:4`, `Loot/GAME_LOOT_STATUS.ts:12`, `Roleplay/Character/Constant/CHARACTER_STATUS_COLOR.ts:4` | `grey` в статусных картах | `surface-variant` | токен |
| `Roleplay/Character/Component/Detail/AbilityTab.vue:163` | `amber` у звезды избранного | `warning` | токен (визуальный паритет важнее точной семантики) |
| `Roleplay/Character/Component/Detail/CharacterDetailPanel.vue:115` | `color="disabled"` | `class="text-disabled"` | opacity-утилита, не цвет |
| `Core/User/Component/UserAvatar.vue:43`, `Messages/Chat/Component/ChatMessageRow.vue:120`, `Messages/Chat/Component/ChatListItem.vue:67` | `text-white` на identity-фоне | allowlist R4 (`key: 'white'`) | identity: цвет фона не из темы; `removeWhen` — шаг 10 |
| `Roleplay/RuleSpace/Component/PublishDialog.vue:239` | `bg-error-lighten-5` | scoped-класс `background: rgba(var(--v-theme-error), 0.1)` | Material-вариация → токен + α |

`text-white` не мигрирует на `on-primary`: фон аватара/инициалов задаётся identity-палитрой, а не темой. Остальные Material-имена в контентных палитрах (`Map`, `Scene`, `CardPreview`, `avatarColors`) остаются в треке шага 10.

---

## 5. Подшаги

Три группы роудмапа разворачиваются в пять пакетов, чтобы каждый diff был обозримым: группа 1 роудмапа = 5.1, «Сообщения» = 5.2, «Пользователи и админка» = 5.3, «Roleplay» = 5.4, «Cards без стола» = 5.5.

Общий критерий «зелено» после каждого подшага:

1. `npm run theme:ratchet` — 0 несанкционированных нарушений и 0 устаревших записей для затронутых файлов; после 5.1 также `npm run theme:ratchet:test`;
2. точечный `npx vitest run` по затронутым тестам (полный прогон — перед финальным гейтом);
3. `npx vue-tsc --noEmit`;
4. `npm run lint:check`;
5. `npm run format:check`;
6. ручной smoke затронутых экранов в `fairy` и `light` (dev-сервер пользователя).

### 5.1 Подшаг 1. Ядро и оболочка (`Core/UI`, `shell`, `App.vue`, `global.css`)

Порядок внутри подшага:

1. **Алиасы и багфиксы.** Правки `LEGACY_THEME_DEFINITIONS` по §4.3; обновление `vuetifyThemeSnapshot.ts` строго по списку изменений (новые ключи и их автогенерированные `on-*`; `fairy.primaryDark`). Фикстура обновляется вручную по фактическому выводу, а не удаляется.
2. **`global.css`.** `primaryLight` → `primary-container` в `.v-btn--variant-outlined:hover`; удаление `--v-border-opacity: 0.12`; добавление override-слоя:
   - `:where(:focus-visible) { outline: 2px solid var(--v-focus-ring-color, rgb(var(--v-theme-primary))); outline-offset: 2px; }` — `:where` держит специфичность нулевой, чтобы компонентные стили могли переопределить;
   - переопределение `--v-shadow-key-umbra-opacity`/`-penumbra-`/`-ambient-` через `color-mix(in srgb, var(--v-shadow-color, rgb(var(--v-theme-on-surface))) N%, transparent)` с сохранением текущих долей; новый hex в `global.css` не вводится.
3. **`Core`.** `Component/FlatTextBtn.vue`, `Component/SlidePanel.vue` — `primaryLight` → `primary-container`; в `SlidePanel.vue` дополнительно одна строка `divider + border-opacity`. `Component/ExpandableItem.vue`, `Component/Input/TreeSelect.vue`, `Composables/useFileDragGhost.ts` — сырые чёрные тени/цвета на токены (`surface`/`on-surface`/`scrim` + opacity). `Component/FilterBar.vue`, `Component/FilterBar/FilterPopup.vue`, `Component/FieldPickerDialog.vue` — `medium-emphasis`. `Core/UI/Component/Grid/cells/ActiveCell.vue:18` — `grey` в чипе → `surface-variant`. `Core/File/Constant/Grid/files/columns.ts:21,36` — `grey` → `on-surface-variant`. `Core/File/Mock/mockFileApi.ts` (2 hex в SVG-моке) — контент/мок вне правила `style-hex` (оно ловит только `<style>` SFC), в ratchet-allowlist не заносится.
4. **Оболочка.** `App.vue`, `shell/AppShell.vue`, `shell/TopBar.vue`, `shell/SideBar.vue`, `shell/AppBreadcrumbs.vue` — проверка: сырых цветов нет, менять нечего; зафиксировать в отчёте подшага.
5. **Ратчет.** Создать скрипт и allowlist по §6, снять baseline со всего дерева вне `CardTable` и тестов, заполнить `expected`/`reason`/`owner`/`removeWhen` по §4.4 и прогнать `npm run theme:ratchet` + `npm run theme:ratchet:test`.

Файлы, которые точно меняются: `src/assets/global.css`, `src/modules/Core/UI/Constant/Theme/Registry/LEGACY_THEME_DEFINITIONS.ts`, `src/modules/Core/UI/__tests__/Service/Theme/vuetifyThemeSnapshot.ts`, `src/modules/Core/UI/Component/{FlatTextBtn,SlidePanel,ExpandableItem,FilterBar}.vue`, `src/modules/Core/UI/Component/FilterBar/FilterPopup.vue`, `src/modules/Core/UI/Component/FieldPickerDialog.vue`, `src/modules/Core/UI/Component/Input/TreeSelect.vue`, `src/modules/Core/UI/Component/Grid/cells/ActiveCell.vue`, `src/modules/Core/UI/Composables/useFileDragGhost.ts`, `src/modules/Core/File/Constant/Grid/files/columns.ts`, `package.json`, `tools/theme-ratchet/*`.

### 5.2 Подшаг 2. Сообщения

Модули: `Messages/Chat`, `Messages/Notes`, `Messages/Notifications`, `Messages/Inline`.

- `primaryLight` → `primary-container`: `Chat/Component/ChatInput.vue`, `Chat/Component/ChatListItem.vue`, `Notes/Page/NotesPage.vue`, `Notifications/Component/NotificationItem.vue`.
- `divider` + `--v-border-opacity`: `Chat/Page/MessengerPage.vue`, `Chat/Component/ChatThread.vue`, `Chat/Component/ChatListItem.vue`, `Notifications/Page/NotificationsPage.vue`, `Notifications/Component/NotificationItem.vue`.
- Material/identity: `Notifications/Component/NotificationItem.vue:22` (`grey` → `on-surface-variant`); `Chat/init.ts:179` (`grey` → `on-surface-variant`); `Notifications/Constant/Grid/templates/columns.ts:16` (`grey` → `on-surface-variant`); `Chat/Component/ChatMessageRow.vue:120`, `Chat/Component/ChatListItem.vue:67` (`text-white` → allowlist R4 identity, `removeWhen` — шаг 10).
- Проверка без изменений: `Chat/Component/ChatFoldChrome.vue`, `ChatFoldPanel.vue`, `ChatMessageRow.vue`, `ChatUserChip.vue`, `Notes/Component/NoteHostSidebar.vue`, `Inline/Component/RichTextEditor.vue`, `RichTextHtml.vue`, `InlineEntityView.vue` уже используют `rgba(var(--v-theme-<token>), α)` или служебную `--v-border-color` + `--v-border-opacity`; по §4.2 они не мигрируют. `ChatBar.vue`/`NoteList.vue` уже на `divider`/`scrim`-токенах.
- Проверка `text-medium-emphasis` в этих модулях: остаётся.
- После подшага удалить allowlist-записи мигрированных файлов; остаются только identity-записи `white` с причиной.

### 5.3 Подшаг 3. Пользователи и админка

Модули: `Core/User`, `Core/Auth` (страницы входа/пароля), админские страницы.

- `Core/User/Component/ProfileInfoCard.vue:68` — чип `grey` → `surface-variant`; `color="medium-emphasis"` → `on-surface-variant`.
- `Core/User/Page/GroupDetailPage.vue:58`, `Core/User/Component/UserProfileSlider.vue:126` — `grey` в чипе → `surface-variant`.
- `Core/User/Constant/Grid/groups/columns.ts:17` — `falseColor: 'grey'` → `on-surface-variant`.
- `Core/User/Component/UserAvatar.vue:43` — `text-white` на identity-фоне → allowlist R4 (`key: 'white'`), `removeWhen` — шаг 10.
- `Core/User/Component/UserForm.vue`, `Core/User/Page/UserProfilePage.vue`, `Core/Auth/Component/UserPasswordEditSection.vue` — остаются на служебной `--v-border-color` + `--v-border-opacity` (§4.2): не мигрируют, визуальный аудит шага 4.
- `Core/User/Component/UserAvatarDialog.vue` — уже токены, изменений нет.
- `Core/User/Component/AvatarCropStage.vue` — `#111` остаётся в allowlist (R4: подложка кропа, владелец `Core/User`, `removeWhen` — шаг 4 / появление токена подложки медиа).
- `Core/User/Page/AdminDashboard.vue` — тень уже на `scrim` + `--v-shadow-sm-opacity`, изменений нет.
- `Core/Auth/Page/LoginPage.vue` — `rgba(var(--v-theme-surface), 0.4)` разрешён (токен + α), не трогать.

### 5.4 Подшаг 4. Остальные модули Roleplay (кроме стола)

Модули: `Bestiary`, `Character`, `Game`, `Home`, `Keyword`, `Lore`, `Map`, `Mechanic`, `Rule`, `RuleSpace`, `Scene`, `Standee`.

- `primaryLight`: `Character/Component/Editor/{EditorAbilityRow,EditorAbilityGroupNode,InventoryItemRow}.vue`, `Character/Page/CharactersPage.vue`, `Game/Component/DiceRollResult.vue`, `Game/Component/Macros/{MacroForm,MacroRollEditor}.vue`, `Game/Page/GamesPage.vue`, `Home/Page/DashboardPage.vue`, `Lore/Component/{LoreArticleEditor,LoreSectionEditor}.vue`, `RuleSpace/Page/SpacesPage.vue`.
- `divider` + `--v-border-opacity`: `Game/Component/DiceRollResult.vue` (2), `Game/Component/MacrosSection.vue`, `Game/Component/Macros/MacroRollEditor.vue`, `Game/Component/DiceRollForm.vue`, `Game/Component/Detail/GameChatPanel.vue`, `Home/Page/DashboardPage.vue`.
- `outline` → `border-strong`: `Game/Component/Detail/LootDistributeDialog.vue:307`.
- `bg-accent` → `bg-secondary`: `Rule/Component/Editors/{AbilityEditor,ActionComponentsEditor,ProcessEditor,RaceCharacteristicsEditor}.vue`, `Rule/Component/Editors/Zone/ZoneParameterSumTablesCostFields.vue`.
- Material/opacity: `Standee/Page/StandeeEditPage.vue:109` (`grey` → `surface-variant`); `Game/Constant/GameInvitationStatus/GAME_INVITATION_STATUS.ts:14`, `GameMembershipStatus/GAME_MEMBERSHIP_STATUS.ts:12`, `GameStatus/GAME_STATUS_COLOR.ts:4`, `Loot/GAME_LOOT_STATUS.ts:12`, `Character/Constant/CHARACTER_STATUS_COLOR.ts:4` (`grey` → `surface-variant`); `Keyword/Constant/Grid/keywords/columns.ts:17`, `Standee/Constant/Grid/standees/columns.ts:16,29` (`grey` → `on-surface-variant`); `Character/Component/Detail/AbilityTab.vue:163` (`amber` → `warning`); `Character/Component/Detail/CharacterDetailPanel.vue:115` (`color="disabled"` → `class="text-disabled"`); `Character/Component/Editor/ItemModifierPickerDialog.vue:113` (`medium-emphasis` → `on-surface-variant`).
- Material-вариация: `RuleSpace/Component/PublishDialog.vue:239` — `bg-error-lighten-5` → scoped-класс `background: rgba(var(--v-theme-error), 0.1)`.
- Сырые цвета в UI-хроме, которые мигрируют: `Map/Component/Map/MapInfoPanel.vue:295,296,304` (`rgba(255,255,255,0.78)` → `rgba(var(--v-theme-surface), 0.78)`, `rgba(38,50,56,0.16)` и `rgba(0,0,0,0.2)` → `rgba(var(--v-theme-on-surface), …)`); `Map/Component/Map/MapLineDialog.vue:518` и `MapAreaDialog.vue:799` (рамка color-input `rgba(0,0,0,0.24)` → `rgba(var(--v-theme-on-surface), 0.24)`); `Map/Component/Map/MapRecognitionPanel.vue:452` (рамка свотча — UI-хром, мигрирует на `rgba(var(--v-theme-on-surface), 0.25)`, не R4; сам свотч показывает контентный цвет), а его кнопка удаления (`#37474f`/`#fff`, строки 464–465) → `rgb(var(--v-theme-on-surface))`/`rgb(var(--v-theme-surface))`; `Game/Component/Session/GameSessionShell.vue`, `SessionRail.vue`, `SessionPanelFrame.vue`, `Game/Component/Scene/GameSceneMovementPlanBar.vue`, `GameSceneActorMenu.vue`, `GameSceneZonePanel.vue`; `Character/Component/Detail/Characteristics/DerivedCharacteristicTile.vue` (inline `rgba(0,0,0,0.12)` → `divider`/α токена); `Standee/Page/StandeeEditPage.vue:394,396` (пустой слот без изображения внутри светлой `v-card variant="outlined"`: белая dashed-рамка и белая подпись почти невидимы в `light`/`fairy`; мигрируют на `rgb(var(--v-theme-divider))` и `rgb(var(--v-theme-on-surface-variant))` как UI-хром, это не R4).
- Allowlist R2/R4, не миграция, с разделённым `removeWhen`:
  - R2-контент, `removeWhen` — шаг 10: painter'ы и пресеты `Map`, canvas/painter'ы `Scene`, `StandeePreview.vue`, полноэкранные canvas-подложки `Game/Component/Session/GameMapPanel.vue`, `Game/Component/Scene/GameSceneWorkspace.vue`, `Scene/Page/SceneDetailPage.vue`.
  - R4-оверлеи, `removeWhen` — шаг 4: `ScenePerfOverlay.vue`, `SceneFxLabPage.vue`, `SceneOverlayControls.vue`, `ScenePreviewActorPanel.vue`; `SceneEditorSurface.vue` как фиксированный тёмный хром над canvas.
  - R4 поверх контента, `removeWhen` — шаг 10 (цвет зависит от контента, не от темы): `AppearanceTab.vue` (белые overlay на свотчах произвольного цвета).

### 5.5 Подшаг 5. Cards без карточного стола

Модули: `Cards/Card`, `Cards/CardSet`, `Cards/CardDeck`, `Cards/CardRules`.

- UI-хром: `CardSet/Component/CardDefinitionEditor.vue`, `CardDeck/Component/{CardDeckEntryRow,CardDeckEntryEditor}.vue`, `CardDeck/Page/CardDeckPage.vue`, `CardDeck/Component/CardDeckCardPicker.vue`, `CardSet/Page/CardSetPage.vue`, `CardRules/Component/CardGuideSectionEditor.vue`, `Card/Component/ManifestFieldEditor.vue` — тени/границы на токены.
- Контент (allowlist R2, `removeWhen` — шаг 10): `CardSet/Component/{CardPreview,CardFieldValue}.vue`.
- TS/Mock с hex-only (`Card/Constant`-манифесты, mock-данные): вне правила `style-hex` (оно ловит только `<style>` SFC), в ratchet-allowlist не заносятся; классифицируются как контент/моки.
- `Cards/CardTable/**` не открывается и не меняется.

### 5.6 Итог подшагов

После 5.5 allowlist должен содержать только:

- `style-hex`: контентные превью и фиксированные тёмные оверлеи (≈11 файлов), R2 → шаг 10, R4-оверлеи → шаг 4;
- `raw-rgb`: контентные painter'ы `Map`/`Scene`/`Standee`/`CardPreview` (шаг 10), фиксированный тёмный хром (шаг 4), overlay-свотчи (шаг 10), `AvatarCropStage`;
- `theme-key`: только Material identity-записи (`white` ×3 в аватарах/инициалах, `removeWhen` — шаг 10).

Любая запись `theme-key` с legacy-ключом (`primaryLight`, `primaryDark`, `outline`, `accent`) в конце шага 3 — стоп-сигнал: остался legacy-ключ. Material-записи допустимы только с причиной «identity-фон не из темы».

---

## 6. Скрипт-ратчет

### 6.1 Расположение и запуск

```text
draft-front_1.2ds/tools/theme-ratchet/
├── check.mjs        // CLI: --root (по умолчанию cwd), allowlist, вывод, exit code
├── scan.mjs         // чистая функция scan({ root, allowlist }) → { violations, staleEntries }
├── allowlist.mjs    // экспорт THEME_RATCHET_ALLOWLIST
└── scan.test.mjs    // node:test: правила, исключения, allowlist, exit codes на tmp-фикстурах
```

`package.json`:

```json
{
  "scripts": {
    "theme:ratchet": "node tools/theme-ratchet/check.mjs",
    "theme:ratchet:test": "node --test tools/theme-ratchet/"
  }
}
```

Новых зависимостей нет: только `node:fs`, `node:path`, `node:test` и `node:child_process` (для проверки exit codes).

### 6.2 Правила

| ID | Что сканируется | Условие | Baseline вне `CardTable` |
|---|---|---|---|
| `style-hex` | блоки `<style>…</style>` в `*.vue` | `#[0-9a-fA-F]{3,8}\b` | 41 вхождение / 38 строк / 12 файлов |
| `raw-rgb` | `*.vue`, `*.ts`, `*.css` | каждое вхождение `/rgba?\((?!\s*var\()/`, не строка | 170 вхождений / 45 файлов |
| `theme-key` | `*.vue`, `*.ts`, `*.css` | целые токены: `var(--v-theme-X)`, значение `color`-пропа, классы `bg-/text-/border-` | 18 var-ключей + Material/opacity-нарушения; переснимается |

Модель сопоставления `theme-key`:

- `var(--v-theme-X)` — кандидат `X` всегда;
- `color="X"` — значение целиком, без пробелов; `:color="…"` — только литералы в цветовой позиции: всё выражение, ветви `? :`, правые части `??`/`||` (то есть литерал сразу после `?`, `:`, `??`, `||`). Операнды сравнений (`=== 'all'`, `=== 'removed'`, `=== 'public'`) и прочие нецветовые литералы кандидатами не являются. Неизвестные литералы динамического выражения игнорируются; `'default'` зафиксирован как sentinel;
- классы — `class`-атрибут разбивается по пробелам, кандидат только целый токен `^(bg|text|border)-(.+)$`; поэтому `mdi-note-text-outline`, `text-h5` и `border-radius` кандидатами не становятся.

Наборы:

- `ALLOWED_THEME_COLORS` — 37 цветов: `SEMANTIC_TOKENS` минус `focus-ring` и `shadow-color` (они доставляются как `--v-focus-ring-color`/`--v-shadow-color`, а не `--v-theme-*`); список читается из `SEMANTIC_TOKENS.ts`, чтобы не дублировать канон.
- `LEGACY_COLOR_NAMES` — `primaryLight`, `primaryDark`, `outline`, `accent`: только через allowlist.
- `MATERIAL_COLOR_NAMES` — палитра Vuetify (`red`, `pink`, `purple`, `deep-purple`, `indigo`, `blue`, `light-blue`, `cyan`, `teal`, `green`, `light-green`, `lime`, `yellow`, `amber`, `orange`, `deep-orange`, `brown`, `blue-grey`, `grey`, `white`, `black`): только через allowlist.
- `FORBIDDEN_PROP_VALUES` — `medium-emphasis`, `disabled`: opacity-утилиты в цветовом пропе, всегда ошибка без allowlist.
- `IGNORE_PROP_VALUES` — `transparent`, `default` (sentinel Vuetify): не цвета темы.
- `IGNORE_CLASS_TOKENS` — `transparent`, `medium-emphasis`, `disabled`, `high-emphasis`, `h1`–`h6`, `subtitle-1/2`, `body-1/2`, `caption`, `overline`: не цвета темы.
- Material-вариации `<base>-lighten-N`/`<base>-darken-N` — всегда ошибка (`bg-error-lighten-5` → токен + α).

Классификация:

- `var`-ключ: в `ALLOWED` → ок; `focus-ring`/`shadow-color` → ошибка с подсказкой; `LEGACY`/`MATERIAL` → allowlist; неизвестный → ошибка без allowlist (новый токен вводится только правкой канона).
- `color`-проп: `FORBIDDEN` → ошибка; `ALLOWED` → ок; `LEGACY`/`MATERIAL` → allowlist; `IGNORE` → ок; неизвестное статическое значение → ошибка, неизвестный литерал динамического выражения → игнорируется.
- класс: `ALLOWED` → ок; `LEGACY`/`MATERIAL` → allowlist; `IGNORE` → ок; вариация → ошибка; прочее → не кандидат.

Граница: bare strings в массивах и константах (`avatarColors.ts`, `GAME_STATUS_COLOR.ts` до миграции) не сканируются, потому что это не цветовая позиция; их инвентарь ведётся вручную (§4.5), регрессия там ратчетом не ловится.

### 6.3 Исключения

Жёстко в конфиге `check.mjs`, не в allowlist:

```js
const EXCLUDED_PATH_PREFIXES = [
  'src/modules/Cards/CardTable/', // R6: отдельная сессия, канон §11.2/§11.4
];
const EXCLUDED_PATH_PATTERNS = [
  /\/__tests__\//,
  /\.(test|spec)\.[cm]?[jt]s$/,
];
```

Тесты исключены по канону R5. Мок-файлы автоматически не исключаются: если правило их ловит (`raw-rgb`), они идут в allowlist как контент; hex-only TS/Mock вне `style-hex` в allowlist не заносятся. Записи allowlist с путём под `EXCLUDED_PATH_PREFIXES` запрещены.

### 6.4 Вывод и exit code

- Нарушение: `rule  path:line  key?  фрагмент`.
- Сводка: число нарушений по правилам, число записей allowlist, число устаревших записей.
- `exit 0` — только если нет несанкционированных нарушений и нет устаревших записей; `exit 1` иначе.
- Флаг `--list` печатает только сводку/нарушения без провала — для снятия baseline; `--root <dir>` задаёт корень сканирования (по умолчанию `process.cwd()`), им пользуется self-test на tmp-фикстурах.

### 6.5 Самопроверка

`scan.test.mjs` импортирует чистую `scan({ root, allowlist })` из `scan.mjs` и создаёт фикстуры через `fs.mkdtemp` во временном каталоге; exit codes проверяются запуском `node check.mjs --root <tmp>` через `node:child_process`.

Проверяется:

- `style-hex`: hex внутри `<style>` ловится; hex в `<template>`/`<script>` не ловится; `CardTable` исключён; тест исключён.
- `raw-rgb`: `rgb(1,2,3)` ловится; `rgb(var(--v-theme-primary))` не ловится; смешанная строка `rgba(0,0,0,…) var(--x)` ловится по литералу, хотя содержит `var(`.
- `theme-key`: `var(--v-theme-primary)` разрешён; `var(--v-theme-outline)` и `bg-accent` требуют allowlist; `mdi-note-text-outline` не ловится; `text-medium-emphasis` разрешён; `text-h5`, `bg-transparent` и CSS-свойство `border-radius` не ловятся; `color="grey"` требует allowlist; `color="medium-emphasis"` и `color="disabled"` падают без allowlist; `bg-error-lighten-5` падает; `var(--v-theme-focus-ring)` и `var(--v-theme-shadow-color)` падают с подсказкой.
- `:color`-выражения: `cond ? 'success' : 'grey'` ловит `grey`; `row.visibility === 'all' ? 'success' : 'warning'` не ловит `all`; `record.active ? 'success' : 'default'` не ловит `default`; `kind === 'removed' ? 'error' : kind === 'added' ? 'success' : 'warning'` не ловит `removed`/`added`; `visibility === 'public' ? 'success' : undefined` не ловит `public`.
- Allowlist: пустой `reason` отвергается; дубль `(rule, path, key)` отвергается; несуществующий путь отвергается; `key` у `style-hex` отвергается; путь `CardTable` или теста в allowlist отвергается; `expected` больше факта, меньше факта и ноль дают ошибку; точное совпадение проходит.
- Exit codes: чистая фикстура → 0; нарушение → 1; устаревшая запись → 1.

---

## 7. Ручной smoke

Dev-сервер уже запущен пользователем; агент его не запускает. Проверка в двух доступных темах: `fairy` (дефолт) и `light` (`window.__appTheme.set('light')`).

| Экран | Что проверять |
|---|---|
| Вход | форма, фон, кнопки — без невидимого текста |
| Главная/дашборд | карточки, hover-панели |
| Чат, заметки, уведомления | primary-container-фоны выделения, разделители |
| Профиль, админка | границы полей, средний акцент |
| RuleSpace/списки правил | фон раскрытых блоков |
| Редакторы Rule | 6 бывших `bg-accent` — фон и читаемость текста |
| Редактор персонажа | выбранные способности/инвентарь, границы |
| Игра/сессия | `LootDistributeDialog` — рамка строки распределения видна |
| Scene/Map | оверлеи поверх canvas, отсутствие светлых артефактов |
| Cards (наборы/колоды) | превью карт не перекрашено, хром читается |
| Станде | чип «не рисуется» |
| Фокус | Tab по интерактивным элементам: видимый focus-ring |
| Карточный стол | не проверяется в этом шаге (вне скоупа) |

Отдельно: hover outlined-кнопки в `global.css` — розовый (fairy), а не синий; в консоли нет ошибок Vuetify о неизвестной теме.

---

## 8. Чеклист

- [ ] Алиасы §4.3 добавлены в `LEGACY_THEME_DEFINITIONS`, `fairy.primaryDark` исправлен; `on-info` не трогался (шаг 4).
- [ ] `vuetifyThemeSnapshot.ts` обновлён только запланированными изменениями; тест `ThemeManager` зелёный.
- [ ] `outline` не встречается в коде; `LootDistributeDialog` использует `border-strong`.
- [ ] `primaryLight`/`primaryDark`/`accent` не встречаются в CSS/классах/пропах вне legacy-определений.
- [ ] `bg-accent` (6), `color="medium-emphasis"` (7), `color="disabled"` (1), `bg-error-lighten-5` (1), `amber` (1) и все `grey` из §4.5 мигрированы на токены.
- [ ] `text-white` (3) занесены в allowlist как identity с `reason`/`owner`/`removeWhen`; `avatarColors` `accent` заменён на `#82B1FF`.
- [ ] Сырые цвета §5.4 классифицированы: `StandeeEditPage:394,396` и перечисленные хром-места мигрированы, остальные занесены в allowlist с `expected`/`reason`/`owner`/`removeWhen`.
- [ ] `--v-border-opacity: 0.12` удалён из `global.css`; 13 строк `divider + border-opacity` мигрированы.
- [ ] `:where(:focus-visible)` и shadow-переменные потребляют `focus-ring`/`shadow-color` с fallback без нового hex.
- [ ] Ратчет в `tools/theme-ratchet/` с allowlist-схемой §4.4 (точные пути, `expected`); `npm run theme:ratchet` и `npm run theme:ratchet:test` зелёные.
- [ ] `Cards/CardTable/**` не менялся и не попал в allowlist.
- [ ] Allowlist в конце содержит только R2/R3/R4-записи с причиной, владельцем и условием снятия; `theme-key` содержит только identity `white` (3), legacy-ключей нет.
- [ ] Ручной smoke §7 пройден.

---

## 9. Проверки

```bash
cd draft-front_1.2ds
npm run theme:ratchet
npm run theme:ratchet:test
npx vitest run
npx vue-tsc --noEmit
npm run lint:check
npm run format:check
```

Полный прогон `bash tools/test-full.sh` самостоятельно не запускается: после ручного smoke пользователю даётся инструкция и предложение прогнать полный гейт (`AGENTS.md`). `theme:ratchet` и `theme:ratchet:test` обязательны и в гейте шага 9, хотя не входят в `npm test`. Бэкенд в шаге не меняется.

---

## 10. Риски

1. **Алиасы расходятся с будущей компилированной палитрой.** В шаге 3 `primary-container` = legacy `primaryLight`, а в шаге 4 компилятор даст другое значение. Митигация: алиасы в одном файле с `TODO(step 4)`, фикстура фиксирует переходное состояние.
2. **`border-opacity` и каскад.** После удаления локальной переменной и включения компилятора (шаг 4) 90 строк `--v-border-color` станут сплошными. Митигация: шаг 3 мигрирует только `divider`-строки, остальные проходят визуальный аудит на шаге 4; риск зафиксирован в плане шага 4.
3. **Переходная фикстура устаревает.** Она специально временная и удаляется на шаге 4; обновление вручную может скрыть регрессию. Митигация: список разрешённых отличий §4.3 в чеклисте.
4. **Классификация «хром vs контент» спорна.** `MapRecognitionPanel`, `ScenePerfOverlay`, `AppearanceTab`, тёмные оверлеи на canvas. Митигация: R7 — сомнительное фиксируется записью allowlist с владельцем и условием снятия, а не решается молча.
5. **Allowlist-записи живут дольше нужного.** Митигация: устаревшая запись валит ратчет.
6. **Большой diff.** Митигация: пять подшагов, после каждого ратчет и точечные тесты.
7. **Параллельные сессии меняют дерево.** Baseline ратчета переснимается при реализации, числа канона не копируются.
8. **Hex в inline-стилях не ловится ратчетом.** Канон §11.6 ограничивает правило `<style>`; миграция классифицирует inline-цвета вручную, вопрос расширения правила закрыт решением «не сейчас» (§11).
9. **Identity-палитра невидима ратчету.** `avatarColors.ts` и другие bare strings не сканируются, поэтому замена `accent` → `#82B1FF` держится вручную и регрессия там не ловится. Митигация: §4.5, чеклист, трек шага 10.
10. **`expected`-счётчик allowlist не ловит равноценную замену.** При том же числе совпадений новый hex/rgb в разрешённом файле пройдёт. Митигация: файловый владелец указан в записи, полный аудит контентной палитры — шаг 10.
11. **`on-info` остаётся с контрастом ниже 4.5 до шага 4.** Зафиксировано как известный дефект §3.2; шаг 4 задаёт все `on-*` явно.

---

## 11. Закрытые вопросы

Открытых вопросов нет; решения зафиксированы.

| № | Вопрос | Решение |
|---|---|---|
| 1 | Когда удалять `primaryLight`/`primaryDark`/`accent` из `LEGACY_THEME_DEFINITIONS` | На шаге 4 вместе с legacy-слоем; в шаге 3 ключи остаются в определениях, но не используются |
| 2 | Нужен ли четвёртый ratchet-rule для hex в inline `style="…"` и JS-строках | Не сейчас: канон §11.6 ограничивает правило `<style>` SFC; inline-цвета классифицируются вручную |
| 3 | Включать ли `theme:ratchet` в `npm test` | Нет: `theme:ratchet` остаётся отдельной полосой, проверяется в каждом подшаге и обязателен в гейте шага 9 |
| 4 | Исправлять ли `on-info` в шаге 3 | Перенесено на шаг 4: визуальный аудит контраста |
| 5 | Переводить ли фиксированные тёмные оверлеи на `surface-inverse` | Нет: остаются R4-исключением, `removeWhen` — шаг 4; R2-контент — шаг 10 |
