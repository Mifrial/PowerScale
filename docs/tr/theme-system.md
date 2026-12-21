# Система тем

**Статус:** канон, 2026-12-20. Контракт фронтенда и бэкенда для системы тем; код реализуется шагами 2–8 роудмапа [`theme-roadmap.md`](theme-roadmap.md), контракт хранения пока не реализован.

## 1. Назначение и границы

Канон фиксирует семантические токены, контрастные требования, формулы деривации, модель темы, разрешение темы страницы, контракт хранения и правила применения цветов. Он обязателен для кода шагов 2–8 роудмапа и для ревью любого UI-хрома.

Темируется только **UI-хром**: оболочка (топбар, сайдбар, хлебные крошки), меню, попапы, диалоги, уведомления, snackbar, формы, таблицы, кнопки, панели, вкладки, чат, заметки, профиль, админка и UI-хром карточного стола. Не темируется **контент**: лица карт, поле, фишки, зоны, canvas сцен и карт (PixiJS), изображения, аватары и загруженные файлы. Контентная палитра (цвет объекта сцены, карты, карты-игрока, identity-палитры) ведётся отдельным треком шага 10.

Правило: цвет интерфейса берётся только из семантического токена темы; цвет содержания берётся из контентной палитры и от темы не зависит. Полная таблица границ — §1 роудмапа.

**Вне скоупа: токены карточного стола.** Миграция палитры стола (сырые локальные `--v-theme-*:`, hex, разделение хрома и контента) ведётся отдельной сессией. Для системы тем здесь важны только назначение `CardTable -> orkhan` (§8) и правило «контент не темируется».

## 2. Источники и термины

Источники: [`TR.md`](TR.md) — архитектурный канон; [`architecture.md`](architecture.md) — модули и рёбра DAG; [`ui-system.md`](ui-system.md) — UI-разделы и frontend-паттерны; [`frontend-rules.md`](../../draft-front_1.2ds/frontend-rules.md) — правила фронтенда; [`php-coding-standards.md`](php-coding-standards.md) — стандарты бэкенда; [`theme-roadmap.md`](theme-roadmap.md) и [`theme-plan-01-tokens-canon.md`](theme-plan-01-tokens-canon.md) — решения и план шага 1. Материалы `docs/specs/` без прямой ссылки не используются.

- **Токен** — именованная цветовая роль из закрытого набора §3. Vuetify превращает её в CSS-переменную `--v-theme-<token>` (в виде RGB-триплета).
- **Тема** — полный разрешённый набор значений токенов плюс режим (`light`/`dark`).
- **Seed** — минимальный набор входных цветов темы (`ThemeSeeds`, §7), из которого компилятор выводит все токены.
- **Компилятор** (`compileTheme`) — детерминированная функция `ThemeSeeds -> ThemeDefinition`; её формулы версионируются `compilerVersion` (§5.4).
- **Встроенная тема** (`builtIn: true`) — тема, поставляемая в коде (`fairy`, `shasui`, `ice-kingdom`, `gobus`, `orkhan`, `ordinary`).
- **Тема пользователя** — seed-JSON в БД, `ref = user-<id>` (`<id>` — `user_theme.id`), компилируется на клиенте.
- **Страница** — маршрут приложения; ключ назначения темы — `route.name`.
- **UI-хром** и **контент** — граница §1.

## 3. Семантические токены

### 3.1 Закрытый набор

Набор закрыт: 39 ключей в шести группах. Новый ключ вводится только правкой этого канона; `accent` и `on-surface-muted` в набор не входят.

- **База и поверхности (9):** `background`, `on-background`, `surface`, `on-surface`, `surface-variant`, `on-surface-variant`, `surface-raised`, `surface-inverse`, `on-surface-inverse`.
- **Границы (3):** `border`, `border-strong`, `divider`.
- **Основное действие (5):** `primary`, `on-primary`, `primary-hover`, `primary-container`, `on-primary-container`.
- **Дополнительное (2):** `secondary`, `on-secondary`.
- **Обратная связь (16):** `error`, `on-error`, `error-container`, `on-error-container`, `warning`, `on-warning`, `warning-container`, `on-warning-container`, `success`, `on-success`, `success-container`, `on-success-container`, `info`, `on-info`, `info-container`, `on-info-container`.
- **Служебное (4):** `scrim`, `scrollbar`, `focus-ring`, `shadow-color`.

Имена — kebab-case. Все `on-*` задаются явно и проверяются по WCAG; на эвристику Vuetify (APCA) не полагаемся.

### 3.2 Роли токенов

Порог контраста в последней колонке уточняется по §4.2.

| Токен | Группа | Роль | Где применяется | Парный `on-*` | Legacy | Проверяемая пара |
|---|---|---|---|---|---|---|
| `background` | база | фон страницы и приложения | `body`, `v-app`, страницы | `on-background` | `background` | `on-background/background` |
| `on-background` | база | основной текст на фоне | текст страниц | `background` | — (авто Vuetify) | `on-background/background` ≥ 7:1 |
| `surface` | база | поверхность контейнеров | карточки, диалоги, меню, таблицы | `on-surface` | `surface` | `on-surface/surface` ≥ 7:1 |
| `on-surface` | база | основной текст на поверхностях | текст, иконки | `surface` | `on-surface` | `on-surface/surface` ≥ 7:1 |
| `surface-variant` | база | альтернативная поверхность | чипы, поля, вкладки, строки таблиц | `on-surface-variant` | `surface-variant` (Material-имя) | `on-surface-variant/surface-variant` ≥ 4.5:1 |
| `on-surface-variant` | база | вторичный текст и иконки | подписи, placeholder, вспомогательный текст | `surface-variant` | `on-surface-variant` | `on-surface-variant/surface` ≥ 4.5:1 |
| `surface-raised` | база | приподнятая поверхность | меню, попапы, диалоги над `surface` | `on-surface` | — | `on-surface/surface-raised` |
| `surface-inverse` | база | инверсная поверхность | snackbar, tooltip, badge | `on-surface-inverse` | — | `on-surface-inverse/surface-inverse` |
| `on-surface-inverse` | база | текст и иконки на инверсной поверхности | snackbar, tooltip, badge | `surface-inverse` | — | `on-surface-inverse/surface-inverse` ≥ 4.5:1 |
| `border` | границы | мягкая структурная граница | карточки, панели, структурные контейнеры, декоративные границы | — | `--v-border-color` | `border/surface` ≥ 1.4:1 |
| `border-strong` | границы | контрастная граница интерактивных элементов | кастомные кнопки, кликабельные ячейки, поля ввода, контуры интерактивных элементов | — | `outline` | `border-strong/surface` ≥ 3:1 |
| `divider` | границы | разделитель, слабее `border` | `v-divider`, границы строк | — | `divider` | `divider/surface` при видимой границе |
| `primary` | действие | основное действие и акцент | кнопки, ссылки, активные вкладки, иконки | `on-primary` | `primary` | `primary/surface`, `primary/background` |
| `on-primary` | действие | текст и иконки на `primary` | кнопки | `primary` | `on-primary` (авто) | `on-primary/primary` ≥ 4.5:1 |
| `primary-hover` | действие | hover/active основного действия | кнопки, ссылки | `on-primary` | `primaryDark` | `on-primary/primary-hover` ≥ 4.5:1 |
| `primary-container` | действие | тонированный контейнер основного действия | плашки, outlined hover | `on-primary-container` | `primaryLight` | `on-primary-container/primary-container` ≥ 4.5:1 |
| `on-primary-container` | действие | текст и иконки на `primary-container` | плашки | `primary-container` | — | `on-primary-container/primary-container` ≥ 4.5:1 |
| `secondary` | доп. | второй акцент | альтернативные действия, chips, `accent` UI | `on-secondary` | `secondary`, `accent` (UI) | `secondary/surface`, `secondary/background` |
| `on-secondary` | доп. | текст и иконки на `secondary` | chips, кнопки | `secondary` | `on-secondary` (авто) | `on-secondary/secondary` ≥ 4.5:1 |
| `error` | feedback | ошибка | alerts, ошибки форм, badges, иконки | `on-error` | `error` | `error/surface` |
| `on-error` | feedback | текст и иконки на `error` | alerts, кнопки | `error` | `on-error` (авто) | `on-error/error` ≥ 4.5:1 |
| `error-container` | feedback | тонированный контейнер ошибки | плашки, alerts | `on-error-container` | — | `on-error-container/error-container` ≥ 4.5:1 |
| `on-error-container` | feedback | текст на `error-container` | alerts | `error-container` | — | `on-error-container/error-container` ≥ 4.5:1 |
| `warning` | feedback | предупреждение | alerts, badges, иконки | `on-warning` | `warning` | `warning/surface` |
| `on-warning` | feedback | текст и иконки на `warning` | alerts, кнопки | `warning` | `on-warning` (авто) | `on-warning/warning` ≥ 4.5:1 |
| `warning-container` | feedback | тонированный контейнер предупреждения | плашки, alerts | `on-warning-container` | — | `on-warning-container/warning-container` ≥ 4.5:1 |
| `on-warning-container` | feedback | текст на `warning-container` | alerts | `warning-container` | — | `on-warning-container/warning-container` ≥ 4.5:1 |
| `success` | feedback | успех | alerts, badges, иконки | `on-success` | `success` | `success/surface` |
| `on-success` | feedback | текст и иконки на `success` | alerts, кнопки | `success` | `on-success` (авто) | `on-success/success` ≥ 4.5:1 |
| `success-container` | feedback | тонированный контейнер успеха | плашки, alerts | `on-success-container` | — | `on-success-container/success-container` ≥ 4.5:1 |
| `on-success-container` | feedback | текст на `success-container` | alerts | `success-container` | — | `on-success-container/success-container` ≥ 4.5:1 |
| `info` | feedback | информация | alerts, badges, иконки | `on-info` | `info` | `info/surface` |
| `on-info` | feedback | текст и иконки на `info` | alerts, кнопки | `info` | `on-info` (авто; используется без определения) | `on-info/info` ≥ 4.5:1 |
| `info-container` | feedback | тонированный контейнер информации | плашки, alerts | `on-info-container` | — | `on-info-container/info-container` ≥ 4.5:1 |
| `on-info-container` | feedback | текст на `info-container` | alerts | `info-container` | — | `on-info-container/info-container` ≥ 4.5:1 |
| `scrim` | служ. | затемнение под модалками | overlay, dialog backdrop — только с альфой | — | `scrim` | — (только с альфой) |
| `scrollbar` | служ. | цвет скроллбара | `::-webkit-scrollbar-thumb`, Firefox | — | `scrollbar` | не ярче `primary` |
| `focus-ring` | служ. | контур фокуса | `:focus-visible` | — | — | `focus-ring/background` ≥ 3:1 |
| `shadow-color` | служ. | цвет теней | elevation, box-shadow | — | — | — |

### 3.3 Запрещённые имена и практики

- camelCase-имена токенов (`primaryLight`, `primaryDark`) запрещены; это legacy-имена только на время миграции (§6).
- `accent` не токен: в UI-хроме он означает `secondary`. Контентные `accentColor` остаются в контентной палитре.
- `on-surface-muted` не вводится. Ослабленный текст делается через `on-surface`/`on-surface-variant` и существующие opacity-переменные (`--v-text-medium-opacity` = 0.72, `--v-text-disabled-opacity` = 0.38 в `global.css`); 799 использований `text-medium-emphasis` не мигрируются.
- Новые `on-*` вместо opacity-переменных не вводятся.
- Material-цвета вне темы (`deep-purple`, `grey`, `indigo`, `orange`, `teal` и т.п.) запрещены в UI-хроме.
- `color="medium-emphasis"` запрещён: это opacity-утилита, а не цвет темы; использовать класс `text-medium-emphasis` или `on-surface-variant`.
- `outline` как имя цвета после миграции запрещён; роль выполняет `border-strong`.
- Локальные переопределения `--v-theme-*:` в SFC не являются механизмом темы; карточный стол вне скоупа.

### 3.4 Слияние с дефолтной темой Vuetify и allowlist

Vuetify сливает каждую тему с дефолтной светлой или тёмной (`mergeDeep`), поэтому закрытость набора проверяется на **эффективной** теме после слияния, а не на исходном объекте. Allowlist эффективной темы:

| Ключ | Откуда | Причина |
|---|---|---|
| `surface-bright`, `surface-light` | слияние с дефолтной темой | служебные ключи слияния; код приложения их напрямую не использует (Vuetify использует внутри) |
| `primary-darken-1`, `secondary-darken-1` | слияние с дефолтной темой | служебные ключи слияния; код приложения их напрямую не использует (Vuetify использует внутри) |
| Все `on-*` без собственного токена в §3.1, которые генерирует `genOnColors()`: `on-surface-bright`, `on-surface-light`, `on-primary-darken-1`, `on-secondary-darken-1`, `on-surface-raised`, `on-primary-hover`, `on-border-strong`, `on-divider`, `on-scrim`, `on-scrollbar`, `on-focus-ring`/`on-shadow-color` (если эти токены попадут в `colors`), `on-border` (если `border` попадёт в `colors`) | автогенерация Vuetify | нет собственного токена; приложение их не использует |
| `theme-kbd`, `theme-on-kbd`, `theme-code`, `theme-on-code` | служебные переменные Vuetify | цвета служебной разметки, не UI-хром |
| `border-color` | служебная переменная Vuetify | доставляется из токена `border` (§10) |
| `focus-ring-color`, `shadow-color` | служебные переменные Vuetify | доставляются CSS/variables-слоем: `focus-ring` используется в `:focus-visible`, `shadow-color` — в тенях; не самостоятельные цвета Vuetify |
| `border-opacity`, `high-emphasis-opacity`, `medium-emphasis-opacity`, `disabled-opacity`, `idle-opacity`, `hover-opacity`, `focus-opacity`, `selected-opacity`, `activated-opacity`, `pressed-opacity`, `dragged-opacity` | служебные переменные Vuetify | не цвета; часть переопределяется в `assets/global.css` |

Любой другой ключ, появившийся после слияния, — дефект, а не запись allowlist: его либо удаляют настройкой темы, либо вносят в этот канон правкой.

## 4. Контраст

### 4.1 Метрика WCAG 2.x

Считается relative luminance в sRGB, не APCA и не «на глаз»:

- канал: `c = C/255`;
- линеаризация: `c ≤ 0.03928 ? c/12.92 : ((c+0.055)/1.055)^2.4`;
- яркость: `L = 0.2126R + 0.7152G + 0.0722B`;
- контраст: `(L1 + 0.05) / (L2 + 0.05)`, где `L1` — большая яркость.

Сравнение идёт по неокруглённому значению, в документе числа округляются до двух знаков. Воспроизведение:

```js
// node contrast.mjs
const channel = (v) => (v / 255 <= 0.03928 ? v / 255 / 12.92 : ((v / 255 + 0.055) / 1.055) ** 2.4);
const luminance = (hex) => {
  const [r, g, b] = [1, 3, 5].map((i) => channel(parseInt(hex.slice(i, i + 2), 16)));
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};
const contrast = (a, b) => {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
  return ((hi + 0.05) / (lo + 0.05)).toFixed(2);
};
console.log(contrast('#d60069', '#fff7fb')); // 4.91
```

### 4.2 Пороги

- Текст: ≥ 4.5:1.
- Крупный текст, иконки и границы интерактивных элементов (`border-strong`, `focus-ring`): ≥ 3:1.
- Структурная граница `border` — мягкий декоративный контур: ≥ 1.4:1; интерактивные контролы используют `border-strong`, а не `border`.
- `on-background/background` ≥ 7:1; `on-surface` к `surface` и `background`: ≥ 7:1.
- `on-surface-variant`: ≥ 4.5:1.

### 4.3 Обязательные пары

- `on-primary/primary`, `on-secondary/secondary`, `on-error/error` и остальные `on-<family>/<family>` (§3.2), все `on-*-container/*-container`.
- `error/surface`, `warning/surface`, `success/surface`, `info/surface` (≥ 3:1 как индикатор; ≥ 4.5:1 как текст).
- `primary/surface`, `primary/background`, `secondary/surface`, `secondary/background`.
- `on-background/background`, `on-surface/background`, `on-surface-variant/surface`.
- `border/surface` ≥ 1.4:1, `border-strong/surface` ≥ 3:1, `focus-ring/background` ≥ 3:1.
- `divider/surface` при видимой границе.
- `on-surface-inverse/surface-inverse`.

Стартовые seed-цвета и проверенные пары (значения роудмапа §2.6, пересчитаны по §4.1):

| Тема | Режим | Primary | Surface | Secondary | Tint | primary/surface | primary/tint | secondary/surface | secondary/tint | on-primary/primary |
|---|---|---|---|---|---|---|---|---|---|---|
| `fairy` | light | `#d60069` | `#fff7fb` | `#9a46a0` | `#fdebf3` | 4.91 | 4.52 | 5.31 | 4.88 | 5.17 |
| `shasui` | dark | `#ff7ac8` | `#201320` | `#b388ff` | `#120a11` | 7.55 | 8.23 | 6.71 | 7.32 | 8.87 |
| `ice-kingdom` | light | `#1867c0` | `#f0f5fa` | `#2a6f8f` | `#fbfdff` | 5.12 | 5.51 | 5.08 | 5.46 | 5.61 |
| `gobus` | light | `#6f5119` | `#f3e8cd` | `#4c6029` | `#e9d9b5` | 6.01 | 5.25 | 5.72 | 5.00 | 7.32 |
| `orkhan` | dark | `#8ab4ff` | `#141a26` | `#d9b36a` | `#0b0f17` | 8.34 | 9.18 | 8.80 | 9.69 | 10.05 |
| `ordinary` | light | `#1867c0` | `#fafafa` | `#2b6f9c` | `#fcfcfc` | 5.38 | 5.47 | 5.22 | 5.31 | 5.61 |

`on-primary` в таблице — стартовый выбор максимального контраста: белый для светлых тем, чёрный для тёмных. Финальный `on-*` выбирает компилятор по §5.2. Значения seed стартовые: их доводка и проверка уже выведенных токенов — шаг 4.

## 5. Деривация

### 5.1 Цветовое пространство

- sRGB (8-бит на канал) — хранение, смеси и WCAG-яркость.
- HSL — только сдвиги светлоты.
- Формулы детерминированы: без случайности, без зависимости от порядка объектов, все константы зафиксированы в компиляторе.

### 5.2 Формулы

- `mix(a, b, t)` — покомпонентная линейная интерполяция в sRGB: `round(a_c·(1−t) + b_c·t)`, `t ∈ [0, 1]`.
- `shiftLightness(color, delta)` — перевод в HSL, `l' = clamp(l + delta, 0, 1)`, hue и saturation не меняются, обратно в sRGB.
- `primary-hover = shiftLightness(primary, ±δ)` — сдвиг от поверхности: в светлой теме темнее, в тёмной светлее.
- `primary-container = mix(surface, primary, 0.10–0.20)` (доля `primary`; эквивалентно `mix(primary, surface, 0.80–0.90)`). `on-primary-container` выбирается по правилу `on-*`.
- `border = mix(surface, primary, t_b)`, `border-strong = mix(surface, primary, t_s)`, `divider = mix(surface, primary, t_d)`, причём `0 < t_d < t_b`. `t_b` стартует с `borderMix = 0.08` и растёт шагом `borderStep = 0.02`, пока `border` не достигнет ≥ 1.4:1 к `surface`. `border-strong` стартует с `t_s = min(1, t_b + borderStrongExtra)` (`borderStrongExtra = 0.15`) и растёт тем же шагом, пока не достигнет ≥ 3:1 к `surface`. `divider` берёт `t_d = t_b × dividerRatio` (`dividerRatio = 0.5`), поэтому всегда слабее `border`. Ось границ — `surface → primary`, а не `on-surface`. Структурные границы (в том числе `--v-border-color`) используют `border`; кастомные интерактивные контролы — `border-strong`, их контуры обязаны держать 3:1.
- `on-*` = выбор максимального контраста из двух тонированных кандидатов (светлого и тёмного, тонированных hue темы, не чистых `#000`/`#fff`) к своей поверхности. Если максимум ниже порога §4.2, светлота кандидата детерминированно сдвигается до порога: пользовательский seed не может сделать текст невидимым.
- `background = tint ?? surface`. Seed `surface` авторитетен: в тёмной теме зазор 4–8% обеспечивает производный `background` (если `tint` слишком близок к `surface`, компилятор опускает `background`, не меняя `surface`; если `tint` нет, `background` выводится на 4–8% темнее `surface`); `surface-raised = shiftLightness(surface, +δr)`. В светлой теме поверхности берутся из seed.
- `scrim` — почти чёрный в обеих темах, используется только с альфой (`--v-scrim-opacity`).
- `scrollbar` — приглушённый `primary` или текст: `mix(surface, primary, t_s)`, не ярче `primary`.

Точные значения констант (`δ`, `t_b`, `t_d`, `t_s`, `δr`, доли смесей) задаются компилятором и проверяются контрастными тестами; их изменение меняет `compilerVersion` (§5.4).

### 5.3 Фиксированные семейства обратной связи

`error`, `warning`, `success`, `info` и их container/on-пары — константы компилятора: фиксированные hue-семейства, светлота подстраивается под режим. Пользователь их не задаёт, поэтому seed не может сделать ошибку невидимой. Контейнеры строятся как тонированные поверхности семейства, `on-*` — по правилу §5.2.

### 5.4 Порядок деривации и `compilerVersion`

1. Нормализация и валидация seed.
2. `background`, `surface` (правило режима), `surface-raised`, `surface-inverse`.
3. `primary`, `secondary`.
4. `border`, `border-strong`, `divider` (ось `surface → primary`).
5. `primary-hover`, `primary-container`.
6. Фиксированные семейства `error`/`warning`/`success`/`info` и их контейнеры.
7. Все `on-*` пары — после того как готовы все поверхности.
8. Служебные: `scrim`, `scrollbar`, `focus-ring` (порог `border-strong`), `shadow-color`.
9. Проверка контраста §4.3: невалидная встроенная тема — ошибка сборки; невалидная пользовательская — отказ с диагностикой и откат к дефолту.
10. `ThemeDefinition` для Vuetify и запись кэша `{ background, compilerVersion, … }`.

`compilerVersion` — целое число компилятора. Любое изменение формулы, константы или порядка деривации обязано увеличить его; кэш с другой версией не используется. Версия не хранится в seed-JSON.

## 6. Legacy → semantic

| Legacy | Semantic | Область | Примечание |
|---|---|---|---|
| `primaryLight` | `primary-container` | UI-хром | 22 обращения `var(--v-theme-primaryLight)`, включая hover outlined-кнопки в `assets/global.css` |
| `primaryDark` | `primary-hover` | UI-хром | у `fairy` скопирован из `light` и равен синему `#0D47A1` — известный дефект |
| `outline` | `border-strong` | UI-хром | используется (`LootDistributeDialog.vue:307`), но нигде не определён |
| `accent` | `secondary` | только UI-хром | `bg-accent` — 6 мест; отдельного токена `accent` нет |
| `on-info` | `on-info` | UI-хром | используется (`GameChatTab.vue:103`) без явного определения; теперь задаётся явно |
| `surface-variant`, `on-surface-variant` | те же имена | UI-хром | остаются стандартными Material-именами с ролью из §3.2 |
| `scrollbar`, `divider`, `scrim` | те же имена | UI-хром | уже используются; входят в набор |
| `text-medium-emphasis` | не мигрирует | UI-хром | opacity-утилита; остаётся разрешённой (799 использований) |
| `avatarColors`, `accentColor` (`Scene`, `Map`), `LEVEL_TINT_COLORS` | контентная палитра | контент | на токены UI-темы не маппятся; трек шага 10 |

## 7. Модель темы и `schemaVersion`

```ts
type ThemeMode = 'light' | 'dark';

interface ThemeSeeds {
  schemaVersion: number;
  mode: ThemeMode;
  primary: string;
  surface: string;
  secondary?: string;
  tint?: string;
}

interface AppTheme {
  ref: string;       // 'fairy' | 'ice-kingdom' | 'user-12'
  title: string;
  builtIn: boolean;
  seeds: ThemeSeeds;
}
```

`primary` и `surface` обязательны; `secondary` и `tint` опциональны и при отсутствии выводятся компилятором. `tint` — фон страницы (если он отличается от `surface`).

- `ref` обязан быть CSS-идентификатором `[a-z0-9-]+`: Vuetify строит селектор `.v-theme--<name>`. Пользовательская тема — `user-<id>`, где `<id>` — `user_theme.id` (не `user:<id>`). Ключ `system` зарезервирован.
- `mode` живёт только в seed-JSON: отдельной колонки в БД нет. Режим задаётся явно, а не выводится из светлоты.
- `background = tint ?? surface`: seed `surface` авторитетен, а зазор 4–8% в тёмной теме обеспечивает производный `background` (§5.2).
- `schemaVersion` описывает форму данных (текущая — `1`); при несовместимом изменении формы версия увеличивается, старые seed мигрируются компилятором. `compilerVersion` (§5.4) описывает формулы деривации, а не форму.
- Встроенные темы хранятся в коде как данные. Пользовательские темы хранятся в БД как seed-JSON и компилируются на клиенте.
- Режим «как в системе» (`prefers-color-scheme`) в v1 не закладывается.

Общие требования к палитре:

- светлые `background`/`surface` — светлые и тонированные, не `#fff`; тёмные — тёмные и тонированные, не `#000`;
- в тёмной теме поверхности на 4–8% светлее фона (обеспечивается деривацией `background`, §5.2);
- один основной акцент; не больше двух хроматических семейств в хроме;
- темы различаются hue и режимом;
- изображения и аватары не перекрашиваются;
- `primary` и `secondary` используются и как текст/иконки, поэтому проверяются к `surface` и `background`;
- насыщенность больших площадей умеренная, кислотные акценты — только на мелких элементах.

## 8. Разрешение темы страницы

```
resolveTheme(routeName):
  1. user_theme_page[routeName]        // явное переопределение страницы
  2. user_theme_preference.default     // тема пользователя по умолчанию
  3. builtInPageDefault[routeName]     // CardTable -> orkhan
  4. builtInGlobalDefault              // fairy
```

- Ключ страницы — `route.name`: 87 уникальных именованных маршрутов (§11.1). Параметризованные страницы (`UserProfile`, `CardSet` и т.п.) делят одну тему на все экземпляры.
- Если `route.name` нет (часть записей без имени, catch-all, редиректы): берётся пользовательский default, иначе глобальный; исключение карточного стола сюда не применяется.
- `CardTable` (route name страницы стола) по умолчанию получает `orkhan`; явный выбор пользователя его перекрывает. Если стол должен быть ночным всегда, это меняется одной строкой в резолвере.
- Применение: `router.afterEach` плюс старт приложения. В `main.ts` и `afterEach` нельзя вызывать `useTheme()`; используется инстанс Vuetify: `vuetify.theme.change(...)`.
- Порядок старта: `app.use(vuetify)` раньше `app.use(router)` **или** монтирование после `router.isReady()`. Сейчас в `src/main.ts` обратный порядок (`app.use(router)` — строка 254, `app.use(vuetify)` — 255); шаг 2 его исправляет.
- Vuetify пишет CSS-переменные в `:root` (и `.v-theme--<name>` для scope), поэтому телепорты в `body` и `#editor-actions` получают ту же тему. Оболочка следует теме страницы.
- Локальные `v-theme-provider` допустимы только для контентных островов и не участвуют в разрешении темы страницы.
- Ранний фон в `index.html`: инлайн-скрипт читает из кэша только сохранённый `background` и `compilerVersion`. Текущая версия компилятора встраивается в `index.html` при сборке; при несовпадении ранний фон не применяется. TS-компилятор в `index.html` не импортируется.

## 9. Контракт хранения

### 9.1 Таблицы

| Таблица | Колонки | Ключи и связи |
|---|---|---|
| `user_theme` | `id`, `user_id`, `title`, `seeds` (`JsonField`), `created_at`, `updated_at` | `user_id` → `user` (`cascade`); unique `(user_id, title)` |
| `user_theme_preference` | `id`, `user_id`, `default_theme_ref` (nullable), `updated_at` | `user_id` уникален и → `user` (`cascade`) |
| `user_theme_page` | `id`, `user_id`, `page_key`, `theme_ref`, `updated_at` | `user_id` → `user` (`cascade`); unique `(user_id, page_key)` |

`seeds` содержит `schemaVersion`, `mode` и hex-цвета. `mode` не дублируется отдельной колонкой.

### 9.2 HTTP

| Действие | Контракт |
|---|---|
| `theme.getState` | → `{ themes, defaultThemeRef, pageThemes }`; `themes` — только пользовательские темы (встроенные знает фронтенд) |
| `theme.create`, `theme.update`, `theme.delete` | CRUD пользовательских тем |
| `theme.setDefault` | `default_theme_ref` (nullable) |
| `theme.setPageTheme`, `theme.clearPageTheme` | назначение и снятие темы страницы |

Все действия: `csrf: true`, только свой аккаунт, `requireActor()` плюс проверка владельца строки. Синхронизация между устройствами — last-write-wins по отдельным операциям; сложные конфликты не разрешаются (данные косметические).

### 9.3 Seed-JSON и валидация

```json
{ "schemaVersion": 1, "mode": "light", "primary": "#D60069", "surface": "#FFF7FB", "secondary": "#9A46A0", "tint": "#FDEBF3" }
```

Валидация на бэкенде сверх `JsonField`: строгая форма объекта, белый список ключей `ThemeSeeds`, `mode` из перечисления, цвета только `#RRGGBB`, поддерживаемый `schemaVersion`, лимиты длины, `page_key` по формату route name (`^[A-Za-z][A-Za-z0-9]*$`), `theme_ref` по формату и владению. Произвольные CSS-строки запрещены. Hex принимается в любом регистре и нормализуется к `#RRGGBB` (пример выше — нормализованный вид; `<input type="color">` отдаёт нижний регистр).

### 9.4 Ссылки на темы

- Встроенная тема — строковый ключ из реестра (`fairy`, `orkhan`, …).
- Пользовательская тема — `user-<id>`, где `<id>` — `user_theme.id`; при записи проверяется владение.
- Неизвестный ключ при чтении трактуется как «сброшено к дефолту», а не подставляется в CSS.
- Удаление темы в одной транзакции: `default_theme_ref`, указывающий на неё, сбрасывается в `null`, строки `user_theme_page` удаляются.

### 9.5 Лимиты и кэш

- Не больше 20 пользовательских тем на аккаунт; лимит проверяет сервер.
- localStorage-кэш: ключ «последний активный пользователь» плюс отдельный ключ гостя. При старте тема применяется мгновенно, после `checkAuth()` сверяется с бэкендом.
- При logout кэш пользователя сохраняется, но не применяется.
- Гостевая тема не сливается с аккаунтом (побеждает аккаунт); локальные кастомные темы гостя автоматически не переносятся.
- В кэше лежат разрешённые значения (включая `background`) и `compilerVersion` для раннего фона.

## 10. Доставка токенов в Vuetify и CSS

- Цвета UI-хрома доставляются через `themes[...].colors`: для каждого такого токена Vuetify публикует `--v-theme-<token>` (RGB-триплет) в `:root` активной темы.
- `border` доставляется через `theme.variables['border-color']` (RGB-триплет) вместе с `border-opacity`; opacity-переменные остаются переменными Vuetify. Структурные потребители и Vuetify-компоненты берут `rgb(var(--v-border-color))`/`rgba(var(--v-border-color), var(--v-border-opacity))`, кастомные интерактивные контролы — `rgb(var(--v-theme-border-strong))` (§3.2, §5.2).
- `scrim`, `scrollbar`, `divider` доставляются как обычные цвета.
- `shadow-color` не становится самостоятельным цветом Vuetify: он питает `--v-shadow-key-*-opacity` или собственные `box-shadow`-override'ы. Тени Vuetify захардкожены чёрным с opacity-переменными.
- `focus-ring` и `shadow-color` доставляются CSS-override-слоем (правила `:focus-visible` и теней), а не через локальный `v-theme-provider`.
- Ни один токен §3.1 не остаётся без потребителя в CSS: цветовые идут через `--v-theme-*`, `border`/`focus-ring`/`shadow-color` — через переменные и правила override-слоя.
- Регистрируются только нужные темы (встроенные + темы пользователя), а не все подряд.

## 11. Аудит цветов

### 11.1 Инвентаризация: команды и числа

Замер 2026-12-20 из `draft-front_1.2ds`. На момент замера рабочее дерево содержало правки параллельной сессии (CardTable, RuleSpace, Game), поэтому числа фиксируются вместе с датой и командой; дельта к роудмапу объяснена ниже. После коммита этих правок дерево чистое, значения метрик не изменились.

| Метрика | Число | В роудмапе | Оговорка |
|---|---|---|---|
| hex, строк (вне тестов) | 408 | 406 | +2 из `CardTable` |
| hex, вхождений (вне тестов) | 454 | 452 | там же |
| hex, вхождений во `.vue` | 198 | 196 | там же |
| hex вне `CardTable` | 332 строки / 358 вхождений | — | стабильная цифра |
| литералы `rgb/rgba` без `var(`, строк | 277 | 275 | полной команды в роудмапе нет |
| то же вне `CardTable` | 165 строк | — | стабильная цифра |
| уникальных ключей `var(--v-theme-*)` | 18 | 18 | совпадает |
| обращений к `var(--v-theme-*)` | 371 | — | 183 `rgb(...)` + 188 `rgba(..., alpha)` |
| `text-medium-emphasis` | 799 | 799 | совпадает |
| `color="primary"` | 566 | 566 | совпадает |
| именованных маршрутов | 87 уникальных | 87 | 22 файла `routes.ts` |
| hex в тестах (исключены) | 106 строк | — | исключение не пустое |
| hex внутри `<style>` SFC | 113 строк | — | из 172 строк hex во `.vue` |
| hex вне `<style>` SFC | 59 строк | — | script/template: JS-строки цветов |
| hex в `Mock/` (вне тестов) | 33 строки | — | мок-контент |
| hex в `Constant/` | 122 строки | — | палитры и пресеты |

Команды:

```bash
cd draft-front_1.2ds

# hex: строки / вхождения / вхождения во .vue
grep -rnE "#[0-9a-fA-F]{3,8}\b" src --include=*.vue --include=*.ts --include=*.css \
  | grep -v __tests__ | grep -v '\.test\.' | wc -l                              # 408
grep -rnE "#[0-9a-fA-F]{3,8}\b" src --include=*.vue --include=*.ts --include=*.css \
  | grep -v __tests__ | grep -v '\.test\.' | grep -ohE "#[0-9a-fA-F]{3,8}\b" | wc -l  # 454
grep -rnE "#[0-9a-fA-F]{3,8}\b" src --include=*.vue \
  | grep -v __tests__ | grep -v '\.test\.' | grep -ohE "#[0-9a-fA-F]{3,8}\b" | wc -l  # 198

# hex вне CardTable
grep -rnE "#[0-9a-fA-F]{3,8}\b" src --include=*.vue --include=*.ts --include=*.css \
  | grep -v __tests__ | grep -v '\.test\.' | grep -v CardTable | wc -l           # 332
grep -rnE "#[0-9a-fA-F]{3,8}\b" src --include=*.vue --include=*.ts --include=*.css \
  | grep -v __tests__ | grep -v '\.test\.' | grep -v CardTable | grep -ohE "#[0-9a-fA-F]{3,8}\b" | wc -l  # 358

# литералы rgb/rgba без var()
grep -rnE "\brgba?\(" src --include=*.vue --include=*.ts --include=*.css \
  | grep -v __tests__ | grep -v '\.test\.' | grep -v 'var(' | wc -l              # 277
grep -rnE "\brgba?\(" src --include=*.vue --include=*.ts --include=*.css \
  | grep -v __tests__ | grep -v '\.test\.' | grep -v 'var(' | grep -v CardTable | wc -l  # 165

# уникальные ключи и обращения var(--v-theme-*)
grep -rohE "var\(--v-theme-[a-zA-Z0-9_-]+" src --include=*.vue --include=*.ts --include=*.css \
  | sed 's/var(--v-theme-//' | sort | uniq -c | sort -rn                         # 18 ключей

# разбивка 371 = 183 rgb + 188 rgba
grep -rohE "rgb\(var\(--v-theme-[a-zA-Z0-9_-]+\)" src --include=*.vue --include=*.ts --include=*.css | wc -l   # 183
grep -rohE "rgba\(var\(--v-theme-[a-zA-Z0-9_-]+" src --include=*.vue --include=*.ts --include=*.css | wc -l   # 188

# счётчики Vuetify-классов и пропов
grep -rn "text-medium-emphasis" src --include=*.vue --include=*.ts | grep -v __tests__ | wc -l   # 799
grep -rn 'color="primary"' src --include=*.vue | wc -l                            # 566

# именованные маршруты: 22 файла routes.ts, имена есть в 21 из них
grep -rhoE "name: '[^']+'" src --include=routes.ts | sort -u | wc -l              # 87
find src -name routes.ts | wc -l                                                  # 22

# hex в тестах (для контроля исключения)
grep -rnE "#[0-9a-fA-F]{3,8}\b" src --include=*.vue --include=*.ts --include=*.css \
  | grep -E "__tests__|\.test\." | wc -l                                          # 106

# hex в <style> vs вне <style> во .vue
awk '/<style/ { inStyle=1 }
     inStyle && /#[0-9a-fA-F][0-9a-fA-F][0-9a-fA-F]/ { styleHex++ }
     !inStyle && /#[0-9a-fA-F][0-9a-fA-F][0-9a-fA-F]/ { otherHex++ }
     /<\/style>/ { inStyle=0 }
     END { printf "style: %d, other: %d\n", styleHex, otherHex }' \
  $(grep -rlE "#[0-9a-fA-F]{3,8}\b" src --include=*.vue | grep -v __tests__)       # style: 113, other: 59

# hex в Mock/ и Constant/ (вне тестов)
grep -rnE "#[0-9a-fA-F]{3,8}\b" src --include=*.vue --include=*.ts \
  | grep -v __tests__ | grep "/Mock/" | wc -l                          # 33
grep -rnE "#[0-9a-fA-F]{3,8}\b" src --include=*.vue --include=*.ts \
  | grep -v __tests__ | grep "/Constant/" | wc -l                      # 122
```

Почему числа отличаются от роудмапа: дельта +2 hex-строки и +2 вхождения целиком лежат в `Cards/CardTable` (76 hex-строк по зоне §11.3); вне `CardTable` числа стабильны (332 строки / 358 вхождений). Для литералов `rgb/rgba` полной команды в роудмапе нет, а правки `CardTable` добавляют и удаляют такие строки, поэтому здесь зафиксированы моя команда и оба числа (277 всего / 165 вне `CardTable`); baseline ratchet шага 3 строится заново.

### 11.2 Классификация R1–R7

- **R1. UI-хром → семантический токен.** Всё, что влияет на фон, текст, границу, иконку, тень, overlay или фокус интерфейсного элемента: топбар, сайдбар, меню, попапы, диалоги, формы, таблицы, кнопки, панели, вкладки, уведомления, snackbar, чат, заметки, профиль, админка, UI-хром карточного стола.
- **R2. Контент → контентная палитра.** Canvas-рендер, лица карт, фишки, объекты сцены/карты, изображения, превью, палитры выбора цвета для контента. От темы не зависит; трек шага 10.
- **R3. Идентичность → контентная палитра с владельцем.** Цвет, который означает сущность (аватар пользователя, тег NPC, точка уровня), а не роль UI. Живёт в `Constant/` модуля-владельца и попадает в allowlist с причиной.
- **R4. Техническое исключение → allowlist с причиной.** Запись обязана содержать путь, причину, владельца и условие снятия.
- **R5. Тесты исключены из аудита.** Моки считаются контентом, если воспроизводят данные, а не UI-хром.
- **R6. Вне скоупа → исключение по пути.** `draft-front_1.2ds/src/modules/Cards/CardTable/**` исключается из ratchet по путям до отдельной сессии, а не записывается в allowlist.
- **R7. Спорное не решается молча.** Вхождение, не подходящее ни под одну категорию, фиксируется как открытый вопрос шага 3.

### 11.3 Вёдра по зонам (предварительно; не ratchet-исключение)

Это карта для ревью, а не список исключений: зональное ведро не работает как ratchet-исключение. Ratchet шага 3 знает только allowlist (§11.4) и явный список путей-исключений; категория каждого файла с hex определяется индивидуально.

| Зона | Число | Категория | Комментарий |
|---|---|---|---|
| `Roleplay/Map` | 171 | R2 контент | painters, пресеты, canvas-цвета объектов карты |
| `Cards/CardTable` | 76 | R6 вне скоупа | отдельная сессия; локальные `--v-theme-*:` тоже |
| `Core/UI` | 48 | 46 R2/R3 + 2 R1 | `UI_COLOR_PALETTE` и `LEVEL_TINT_COLORS` (identity) — контентная палитра; `useFileDragGhost` — хром |
| `src/plugins/vuetify.ts` | 34 | источник темы | в шаге 2 заменяется движком с legacy-эквивалентными определениями; компилятор становится источником тем в шаге 4; не «хардкод» |
| `Roleplay/Scene` | 29 | R2 контент | canvas, мебель, перф-оверлей редактора |
| `Cards/Card` | 16 | R2/мок | `rulesetManifests` — данные карт |
| `Cards/CardSet` | 15 | R2 контент | лицо карты `CardPreview` |
| `Roleplay/Game` | 10 | 7 R2/R3 + 3 R2 | мок NPC и теги, зона деплоя, фон canvas |
| `Roleplay/Standee` | 6 | R2 контент | превью и обработка изображения |
| `Core/File` | 2 | мок | SVG в `mockFileApi` |
| `Core/User` | 1 | R4 allowlist | `AvatarCropStage.vue`: `background: #111` — подложка кропа |
| тесты | 106 | R5 | исключены командами |

Команда (та же методика подсчёта строк, что в §11.1):

```bash
cd draft-front_1.2ds
grep -rnE "#[0-9a-fA-F]{3,8}\b" src --include=*.vue --include=*.ts --include=*.css \
  | grep -v __tests__ | grep -v '\.test\.' | cut -d: -f1 | awk '
    /^src\/plugins\/vuetify\.ts$/ { print "vuetify"; next }
    /Roleplay\/Map\// { print "Roleplay/Map"; next }
    /Cards\/CardTable\// { print "Cards/CardTable"; next }
    /Core\/UI\// { print "Core/UI"; next }
    /Roleplay\/Scene\// { print "Roleplay/Scene"; next }
    /Cards\/Card\// { print "Cards/Card"; next }
    /Cards\/CardSet\// { print "Cards/CardSet"; next }
    /Roleplay\/Game\// { print "Roleplay/Game"; next }
    /Roleplay\/Standee\// { print "Roleplay/Standee"; next }
    /Core\/File\// { print "Core/File"; next }
    /Core\/User\// { print "Core/User"; next }
    { print "OTHER:" $0 }' | sort | uniq -c | sort -rn
```

Известные примеры UI-хрома внутри «контентных» зон, которым нужна индивидуальная классификация на шаге 3:

- `Roleplay/Map/Component/Map/MapRecognitionPanel.vue:464-465` — `background: #37474f`, `color: #fff`;
- `Roleplay/Scene/Page/SceneDetailPage.vue:433`;
- `Roleplay/Scene/Component/Scene/ScenePerfOverlay.vue:211,250,261`;
- `Roleplay/Scene/Component/Scene/SceneCanvas.vue:1943,1965,1979,1996,2056`;
- `Roleplay/Game/Component/Session/GameMapPanel.vue:190,201`;
- `Roleplay/Game/Component/Scene/GameSceneWorkspace.vue:585`.

### 11.4 Allowlist первого этапа

| Запись | Категория | Причина | Владелец | Условие снятия |
|---|---|---|---|---|
| `Core/User/Component/AvatarCropStage.vue` — `#111` | R4 | подложка кропа аватара, не UI-хром | Core/User | появится токен подложки медиа |
| `Core/UI/Constant/LevelTint/LEVEL_TINT_COLORS.ts` | R3 identity | identity = контентная палитра, не UI-хром и не feedback | Core/UI | трек контентной палитры (шаг 10) с сохранением владельца |
| `Messages/Chat/Constant/avatarColors.ts` | R3 identity | identity = контентная палитра, не UI-хром и не feedback; содержит `accent` и Material-цвета | Messages/Chat | трек контентной палитры (шаг 10) с сохранением владельца |
| `Cards/CardTable/**` | R6 | вне скоупа | Cards/CardTable | отдельная сессия (не allowlist, а исключение путей) |

Не allowlist, а отдельные треки: `UI_COLOR_PALETTE` и палитры `Map`/`Scene`/`CardPreview`/`StandeePreview`/`mock*` — контентная палитра (шаг 10); `src/plugins/vuetify.ts` — источник темы, заменяется движком.

### 11.5 Вторая ось: имена цветов в пропах и классах

Hex — не единственный способ задать цвет. Пропы Vuetify уже в основном семантические, и это надо сохранить:

| Использование | Число | Комментарий |
|---|---|---|
| `color="primary"` | 566 | канон: разрешено |
| `color="error"` | 138 | разрешено |
| `color="warning"` | 55 | разрешено |
| `color="success"` | 20 | разрешено |
| `color="surface-variant"` | 16 | разрешено |
| `color="secondary"` | 11 | разрешено |
| `color="info"` | 9 | разрешено |
| `color="medium-emphasis"` | 7 | не цвет темы, а opacity-утилита: заменить на класс `text-medium-emphasis` или `on-surface-variant` (шаг 3) |
| `color="deep-purple"` (3) + `color="grey"` (2) | 5 | Material-цвета вне темы: не адаптируются к тёмной теме |
| `bg-accent` | 6 | legacy `accent`: алиас `secondary` |
| `text-primary` / `text-error` / `text-warning` / `text-success` | 12 / 61 / 14 / 13 | разрешено |
| `text-medium-emphasis` | 799 | разрешено, не мигрируется |
| `bg-surface` | 9 | разрешено |

```bash
cd draft-front_1.2ds
for c in primary error warning success surface-variant secondary info medium-emphasis deep-purple grey; do
  printf 'color="%s": %s\n' "$c" "$(grep -rn "color=\"$c\"" src --include=*.vue | wc -l)"
done
for c in bg-accent text-primary text-error text-warning text-success text-medium-emphasis bg-surface; do
  printf '%s: %s\n' "$c" "$(grep -rn "$c" src --include=*.vue | wc -l)"
done
```

`text-medium-emphasis` и `color="primary"` остаются разрешёнными без миграции: это семантические механизмы Vuetify (opacity-утилита и имя токена), а не сырые цвета. `Messages/Chat/Constant/avatarColors.ts` смешивает имена темы, legacy `accent` и Material-цвета; это контентная identity-палитра, а не UI-хром.

### 11.6 Контракт ratchet шага 3

Ratchet шага 3 запрещает:

- hex в `<style>` SFC (baseline — 113 строк);
- литералы `rgb/rgba` (baseline — 277 строк);
- ключи темы вне канона (baseline — 18 уникальных ключей; legacy-ключи допустимы только по таблице §6 до миграции).

Allowlist допускается только с комментарием: путь, причина, владелец, условие снятия. Пути `Cards/CardTable/**` исключены до отдельной сессии. Тесты исключены. Baseline строится заново из команд §11.1, а не копируется из этого документа.

## 12. Правила применения и запреты

- В UI-хроме цвет задаётся только как `rgb(var(--v-theme-<token>))` или `rgba(var(--v-theme-<token>), alpha)`, либо каноническим пропом Vuetify.
- Пропы — только каноническими именами токенов и стандартными именами Vuetify (`primary`, `error`, `surface-variant`, …).
- `text-medium-emphasis` и `color="primary"` разрешены и не мигрируются. `color="medium-emphasis"` запрещён.
- Material-цвета вне темы запрещены в хроме.
- Контент не использует токены UI-темы; UI-хром не использует контентную палитру.
- `on-*` не применяется для декоративных фонов; `primary` не используется для ошибок (для них `error`).
- Локальный `v-theme-provider` не используется для темы страницы; тема страницы разрешается резолвером §8.
- Новые токены вводятся только правкой этого канона.
- Локальные `--v-theme-*:` в SFC не являются механизмом темы (карточный стол вне скоупа).

## 13. Связанные документы

- [`theme-roadmap.md`](theme-roadmap.md) — роудмап системы тем.
- [`theme-plan-01-tokens-canon.md`](theme-plan-01-tokens-canon.md) — план шага 1.
- [`TR.md`](TR.md) — технические требования.
- [`architecture.md`](architecture.md) — модули и рёбра.
- [`ui-system.md`](ui-system.md) — UI-разделы и frontend-паттерны.
- [`frontend-rules.md`](../../draft-front_1.2ds/frontend-rules.md) — правила фронтенда.
- [`php-coding-standards.md`](php-coding-standards.md) — стандарты бэкенда.
- [`contract-status.md`](contract-status.md) — статусы и владельцы контрактов.
