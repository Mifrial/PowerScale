# План шага 1 — канон токенов и аудит цветов

**Статус:** ~СДЕЛАНО~ — шаг 1 роудмапа [`theme-roadmap.md`](theme-roadmap.md), 2026-12-20.

**Реализация:** ~НИГДЕ~ — шаг документный: создаётся канон `theme-system.md` и правки правил, код не пишется. Система тем целиком реализуется шагами 2–8.

**Опираться на:** ~VUE~ — фактическое состояние `draft-front_1.2ds`: Vuetify 3.12.11 (`package-lock.json`), тема-константа в `src/plugins/vuetify.ts`, 18 ключей `var(--v-theme-*)` в компонентах, единственный глобальный CSS `src/assets/global.css`. ~НЕ ОСНОВА~ — `docs/specs/` без прямой ссылки; текущая Vue-реализация цветов карточного стола (вне скоупа роудмапа, отдельная сессия); числа роудмапа без перепроверки командой.

Цель шага: зафиксировать в `docs/tr/theme-system.md` закрытый набор семантических токенов, их роли, контрастные требования, формулы деривации, модель темы с `schemaVersion`, порядок разрешения темы страницы, контракт хранения и правила применения; отдельно описать аудит текущих цветов и классификацию вхождений. Код в этом шаге не меняется.

---

## 1. Ключевые решения плана

1. **Набор токенов закрыт и берётся из §2.1 роудмапа** — 39 ключей в шести группах. Новые ключи вводятся только правкой канона; `accent` и `on-surface-muted` в набор не входят.
2. **`text-medium-emphasis` остаётся разрешённым** (799 использований не мигрируются): ослабленный текст делается через `on-surface`/`on-surface-variant` и существующие `--v-text-*-opacity`, а не новыми токенами.
3. **Все `on-*` задаются явно** и проверяются по WCAG; на эвристику Vuetify (APCA) не полагаемся.
4. **Аудит считает эффективную тему после слияния с дефолтной темой Vuetify**, а не только исходный объект. Автогенерируемые `on-*` и служебные ключи Vuetify попадают в allowlist.
5. **Три категории цвета:** UI-хром → семантический токен; контент → контентная палитра (шаг 10); фиксированное исключение → allowlist с причиной и владельцем.
6. **Карточный стол вне скоупа** этого роудмапа: его пути исключаются из ratchet шага 3 отдельной сессией; для системы тем важны только `CardTable -> orkhan` и общее правило «контент не темируется».
7. **Seed-JSON — единственный источник темы.** `mode` живёт только там (в БД нет отдельной колонки). `schemaVersion` описывает форму данных, `compilerVersion` — формулы деривации (для кэша раннего фона).
8. **`ref` темы обязан быть CSS-идентификатором** `[a-z0-9-]+`; пользовательская тема — `user-<id>`, ключ `system` зарезервирован.
9. **Тема страницы разрешается по `route.name`** в четыре уровня: страница пользователя → дефолт пользователя → встроенный дефолт страницы (`CardTable -> orkhan`) → глобальный встроенный дефолт (`fairy`).
10. **Контраст считается по WCAG 2.x** (relative luminance), не по APCA и не «на глаз»; смеси считаются в sRGB + HSL, формулы фиксируются в каноне.
11. **`accent` в UI-хроме = алиас `secondary`** (без альтернативы `primary-container`): `bg-accent` (6 мест) ведётся в `secondary`.
12. **Identity-палитры = контентная палитра.** `LEVEL_TINT_COLORS` и `avatarColors` не UI-хром и не feedback-токены; они снимаются треком контентной палитры (шаг 10) с сохранением владельца.
13. **`CardTable` — `orkhan` по умолчанию**, явный выбор пользователя перекрывает.
14. **Режим «как в системе» (`prefers-color-scheme`) в v1 не закладывается.**

---

## 2. Проверенные факты

### 2.1 Инвентаризация цветов

Все команды выполнены из `draft-front_1.2ds` 2026-12-20. Рабочее дерево содержит незакоммиченные правки параллельной сессии (CardTable, RuleSpace, Game), поэтому числа фиксируются вместе с датой и командой; расхождение с роудмапом объяснено ниже.

| Метрика | Число | В роудмапе | Оговорка |
|---|---|---|---|
| hex, строк (вне тестов) | 408 | 406 | +2 от правок параллельной сессии в `CardTable` |
| hex, вхождений (вне тестов) | 454 | 452 | там же |
| hex, вхождений во `.vue` | 198 | 196 | там же |
| hex вне `CardTable` | 332 строки / 358 вхождений | — | стабильная цифра, не зависит от параллельной сессии |
| литералы `rgb/rgba` без `var(`, строк | 277 | 275 | рабочее дерево |
| то же вне `CardTable` | 165 строк | — | стабильная цифра |
| уникальных ключей `var(--v-theme-*)` | 18 | 18 | совпадает |
| обращений к `var(--v-theme-*)` | 371 | — | 183 `rgb(...)` + 188 `rgba(..., alpha)` |
| `text-medium-emphasis` | 799 | 799 | совпадает |
| `color="primary"` | 566 | 566 | совпадает |
| именованных маршрутов | 87 уникальных | 87 | в 22 файлах `routes.ts` |
| hex в тестах (исключены из аудита) | 106 строк | — | показываем, что исключение не пустое |
| hex внутри `<style>` SFC | 113 строк | — | из 172 строк hex во `.vue` |
| hex вне `<style>` SFC | 59 строк | — | script/template: JS-строки цветов |
| hex в `Mock/` (вне тестов) | 33 строки | — | мок-контент |
| hex в `Constant/` | 122 строки | — | палитры и пресеты |

Команды (сокращённые подписи — из таблицы выше):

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

# литералы rgb/rgba без var()
grep -rnE "\brgba?\(" src --include=*.vue --include=*.ts --include=*.css \
  | grep -v __tests__ | grep -v '\.test\.' | grep -v 'var(' | wc -l              # 277

# уникальные ключи и обращения var(--v-theme-*)
grep -rohE "var\(--v-theme-[a-zA-Z0-9_-]+" src --include=*.vue --include=*.ts --include=*.css \
  | sed 's/var(--v-theme-//' | sort | uniq -c | sort -rn                         # 18 ключей

# счётчики Vuetify-классов и пропов
grep -rn "text-medium-emphasis" src --include=*.vue --include=*.ts | grep -v __tests__ | wc -l   # 799
grep -rn 'color="primary"' src --include=*.vue | wc -l                            # 566

# именованные маршруты
grep -rhoE "name: '[^']+'" src --include=routes.ts | sort -u | wc -l              # 87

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
```

```bash
# hex в Mock/ и Constant/ (вне тестов)
grep -rnE "#[0-9a-fA-F]{3,8}\b" src --include=*.vue --include=*.ts \
  | grep -v __tests__ | grep "/Mock/" | wc -l                          # 33
grep -rnE "#[0-9a-fA-F]{3,8}\b" src --include=*.vue --include=*.ts \
  | grep -v __tests__ | grep "/Constant/" | wc -l                      # 122

# разбивка 371 = 183 rgb + 188 rgba
grep -rohE "rgb\(var\(--v-theme-[a-zA-Z0-9_-]+\)" src --include=*.vue --include=*.ts --include=*.css | wc -l   # 183
grep -rohE "rgba\(var\(--v-theme-[a-zA-Z0-9_-]+" src --include=*.vue --include=*.ts --include=*.css | wc -l   # 188

# вхождения hex и rgb-строки вне CardTable
grep -rnE "#[0-9a-fA-F]{3,8}\b" src --include=*.vue --include=*.ts --include=*.css \
  | grep -v __tests__ | grep -v '\.test\.' | grep -v CardTable | grep -ohE "#[0-9a-fA-F]{3,8}\b" | wc -l  # 358
grep -rnE "\brgba?\(" src --include=*.vue --include=*.ts --include=*.css \
  | grep -v __tests__ | grep -v '\.test\.' | grep -v 'var(' | grep -v CardTable | wc -l                 # 165
```

Почему числа отличаются от роудмапа: `git diff` по `draft-front_1.2ds/src/modules/Cards/CardTable` добавляет ровно 2 строки с hex и не удаляет ни одной. Это правки параллельной сессии, а не изменение методики:

```bash
git diff -- draft-front_1.2ds/src/modules/Cards/CardTable \
  | grep -E '^\+' | grep -v '^+++' | grep -cE "#[0-9a-fA-F]{3,8}\b"   # 2
git diff -- draft-front_1.2ds/src/modules/Cards/CardTable \
  | grep -E '^-' | grep -v '^---' | grep -cE "#[0-9a-fA-F]{3,8}\b"   # 0
```

`git diff` не видит untracked-файлы, поэтому объяснение дрейфа через него неполное. Полный источник — `git status --porcelain`: во фронтенд-дереве 21 untracked-путь (по репозиторию — 42), и 7 hex-строк лежат в untracked-файлах `CardTable` (`CardTableOffersDialog.vue`, `CardTableShowHandDialog.vue`, `CardTableJournalNotifier.vue`), вне `git diff`.

Для литералов `rgb/rgba` точного объяснения дельты +2 нет: роудмап не приводит полную команду, а правки `CardTable` добавляют и удаляют такие строки. Поэтому канон фиксирует мою команду и оба числа (277 всего / 165 вне `CardTable`), а ratchet шага 3 строит baseline заново.

### 2.2 Текущая тема и точки применения

- `src/plugins/vuetify.ts`: `defaultTheme: 'fairy'`; объявлены две темы — `light` и `fairy`, обе `dark: false`. Тёмной темы нет вообще.
- Ключи, определённые в темах: `primary`, `primaryLight`, `primaryDark`, `scrollbar`, `divider`, `scrim`, `secondary`, `accent`, `error`, `info`, `success`, `warning`, `background`, `surface`, `surface-variant`, `on-surface`, `on-surface-variant` (+ `on-primary` и `on-info` Vuetify генерирует сам).
- Известные дефекты: `fairy.primaryDark` скопирован из `light` и равен синему `#0D47A1`; `outline` используется (`Roleplay/Game/Component/Detail/LootDistributeDialog.vue:307`), но нигде не определён; `accent` определён, но в канон токенов не входит; `on-info` используется (`GameChatTab.vue:103`) без явного определения.
- `src/main.ts`: порядок сейчас `app.use(router)` (строка 254) → `app.use(vuetify)` (255). Для темы нужен обратный порядок или монтирование после `router.isReady()` (шаг 2).
- `index.html` не содержит раннего скрипта фона; `src/assets/global.css` (45 строк) держит opacity-переменные и цвет скроллбара.
- `v-theme-provider` и `useTheme`/`theme.change` в коде пока не используются ни разу.
- `CardTable` локально переопределяет `--v-theme-*:` в десятках SFC — это известная зона отдельной сессии, не трогаем и не нормируем.
- Установленная версия Vuetify — 3.12.11, хотя `package.json` просит `^3.5.0`.
- После слияния с дефолтной темой Vuetify в эффективной теме появляются чужие ключи: `surface-bright`, `surface-light`, `primary-darken-1`, `secondary-darken-1` и служебные переменные (`theme-kbd`, `theme-code` и их `on-*`). Это и есть источник allowlist в §3.4 канона.

### 2.3 Второй срез аудита: имена цветов в пропах и классах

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
| `color="deep-purple"`, `color="grey"` | 5 | Material-цвета вне темы: не адаптируются к тёмной теме |
| `bg-accent` | 6 | legacy `accent`: алиас `secondary` (решение §1 п.11) |
| `text-primary` / `text-error` / `text-warning` / `text-success` | 12 / 61 / 14 / 13 | разрешено |
| `text-medium-emphasis` | 799 | разрешено, не мигрируется |
| `bg-surface` | 9 | разрешено |

`text-medium-emphasis` и `color="primary"` остаются разрешёнными без миграции: это семантические механизмы Vuetify (opacity-утилита и имя токена), а не сырые цвета.

`Messages/Chat/Constant/avatarColors.ts` смешивает имена темы (`primary`, `secondary`, `success`, …), legacy `accent` и Material-цвета `indigo`, `orange`, `teal`; последние приходят из `main.css` Vuetify, а не из темы, и в тёмной теме не меняются. Файл относится к контентной палитре (identity), не к UI-хрому.

---

## 3. Классификация вхождений

### 3.1 Правила классификации (входят в канон)

- **R1. UI-хром → семантический токен.** Всё, что влияет на фон, текст, границу, иконку, тень, overlay или фокус интерфейсного элемента: топбар, сайдбар, меню, попапы, диалоги, формы, таблицы, кнопки, панели, вкладки, уведомления, snackbar, чат, заметки, профиль, админка, UI-хром карточного стола.
- **R2. Контент → контентная палитра.** Canvas-рендер, лица карт, фишки, объекты сцены/карты, изображения, превью, палитры выбора цвета для контента. От темы не зависит; трек шага 10.
- **R3. Идентичность → контентная палитра с владельцем.** Цвет, который означает сущность (аватар пользователя, тег NPC, точка уровня), а не роль UI. Identity-палитра относится к контентной палитре, не к UI-хрому и не к feedback-токенам; живёт в `Constant/` модуля-владельца и попадает в allowlist с причиной.
- **R4. Техническое исключение → allowlist с причиной.** Например, подложка кропа аватара. Запись обязана содержать путь, причину, владельца и условие снятия.
- **R5. Тесты исключены из аудита.** Моки считаются контентом, если воспроизводят данные, а не UI-хром.
- **R6. Вне скоупа → исключение по пути.** `draft-front_1.2ds/src/modules/Cards/CardTable/**` исключается из ratchet по путям до отдельной сессии, а не записывается в allowlist.
- **R7. Спорное не решается молча.** Вхождение, которое не подходит ни под одну категорию, фиксируется как открытый вопрос плана шага 3.

### 3.2 Ведра по зонам (предварительно; не ratchet-исключение)

Таблица ниже — предварительная карта для ревью, **не список исключений**: зональное ведро не работает как ratchet-исключение. Ratchet шага 3 знает только два механизма: allowlist (§3.3) и явный список путей-исключений; категория каждого файла с hex определяется индивидуально на шаге 3.

| Зона | Число | Категория | Комментарий |
|---|---|---|---|
| `Roleplay/Map` | 171 | R2 контент | painters, пресеты, canvas-цвета объектов карты |
| `Cards/CardTable` | 76 | R6 вне скоупа | отдельная сессия; локальные `--v-theme-*:` тоже |
| `Core/UI` | 48 | 46 R2/R3 (identity = контент) + 2 R1 | `UI_COLOR_PALETTE` и `LEVEL_TINT_COLORS` (identity) — контентная палитра; `useFileDragGhost` — хром |
| `src/plugins/vuetify.ts` | 34 | источник темы | заменяется компилятором в шаге 2, не «хардкод» |
| `Roleplay/Scene` | 29 | R2 контент | canvas, мебель, перф-оверлей редактора |
| `Cards/Card` | 16 | R2/мок | `rulesetManifests` — данные карт |
| `Cards/CardSet` | 15 | R2 контент | лицо карты `CardPreview` |
| `Roleplay/Game` | 10 | 7 R2/R3 + 3 R2 | мок NPC и теги, зона деплоя, фон canvas |
| `Roleplay/Standee` | 6 | R2 контент | превью и обработка изображения |
| `Core/File` | 2 | мок | SVG в `mockFileApi` |
| `Core/User` | 1 | R4 allowlist | `AvatarCropStage.vue`: `background: #111` — подложка кропа |
| тесты | 106 | R5 | исключены командами |

Известные примеры UI-хрома внутри «контентных» зон, которым нужна индивидуальная классификация на шаге 3:

- `Roleplay/Map/Component/Map/MapRecognitionPanel.vue:464-465` — `background: #37474f`, `color: #fff`;
- `Roleplay/Scene/Page/SceneDetailPage.vue:433`;
- `Roleplay/Scene/Component/Scene/ScenePerfOverlay.vue:211,250,261`;
- `Roleplay/Scene/Component/Scene/SceneCanvas.vue:1943,1965,1979,1996,2056`;
- `Roleplay/Game/Component/Session/GameMapPanel.vue:190,201`;
- `Roleplay/Game/Component/Scene/GameSceneWorkspace.vue:585`.

### 3.3 Allowlist первого этапа

| Запись | Категория | Причина | Владелец | Условие снятия |
|---|---|---|---|---|
| `Core/User/Component/AvatarCropStage.vue` — `#111` | R4 | подложка кропа аватара, не UI-хром | Core/User | появится токен подложки медиа |
| `Core/UI/Constant/LevelTint/LEVEL_TINT_COLORS.ts` | R3 identity | identity = контентная палитра, не UI-хром и не feedback | Core/UI | трек контентной палитры (шаг 10) с сохранением владельца |
| `Messages/Chat/Constant/avatarColors.ts` | R3 identity | identity = контентная палитра, не UI-хром и не feedback; содержит `accent` и Material-цвета | Messages/Chat | трек контентной палитры (шаг 10) с сохранением владельца |
| `Cards/CardTable/**` | R6 | вне скоупа | Cards/CardTable | отдельная сессия (не allowlist, а исключение путей) |

Не allowlist, а отдельные треки: `UI_COLOR_PALETTE` и палитры `Map`/`Scene`/`CardPreview`/`StandeePreview`/`mock*` — контентная палитра (шаг 10); `src/plugins/vuetify.ts` — источник темы, заменяется движком.

---

## 4. Канон `theme-system.md`: структура

Итоговый документ создаётся в `docs/tr/` и регистрируется в doc-index. Предлагаемые разделы:

1. **Назначение и границы** — что темируется и что нет (кратко, со ссылкой на §1 роудмапа); правило «UI-хром из токена, контент из контентной палитры».
2. **Источники и термины** — ссылки на `TR.md`, `architecture.md`, `ui-system.md`, `frontend-rules.md`, `php-coding-standards.md`; определения: токен, тема, seed, компилятор, встроенная тема, тема пользователя, страница.
3. **Семантические токены.**
   - 3.1 Закрытый набор 39 ключей: база и поверхности (9), границы (3), основное действие (5), дополнительное (2), обратная связь (16), служебное (4).
   - 3.2 Таблица ролей: токен | группа | роль | где применяется | парный `on-*` | legacy-имя | проверяемая контрастная пара.
   - 3.3 Запрещённые имена и практики: camelCase (`primaryLight`), `accent`, `on-surface-muted`, новые `on-*` вместо opacity-переменных.
   - 3.4 Слияние с дефолтной темой Vuetify и allowlist эффективной темы: `surface-bright`, `surface-light`, `primary-darken-1`, `secondary-darken-1`, автогенерируемые `on-*` для них, служебные переменные Vuetify.
4. **Контраст.**
   - 4.1 Метрика WCAG 2.x: relative luminance `L = 0.2126R + 0.7152G + 0.0722B`, канал `c/12.92` при `c ≤ 0.03928`, иначе `((c+0.055)/1.055)^2.4`; отношение `(L1+0.05)/(L2+0.05)`.
   - 4.2 Пороги: текст ≥ 4.5:1; крупный текст, иконки, границы интерактивных элементов ≥ 3:1; `on-surface` к `surface` и `background` ≥ 7:1; `on-surface-variant` ≥ 4.5:1.
   - 4.3 Обязательные пары: `on-primary/primary`, `on-secondary/secondary`, `on-error/error`, `error/surface`, `warning/surface`, `success/surface`, `info/surface`, `primary/surface`, `primary/background`, `secondary/surface`, `secondary/background`, `on-background/background`, `on-surface-variant/surface`, все `on-*-container/*-container`, `border/surface` (≥ 3:1), `focus-ring/background` (≥ 3:1), `divider/surface` при видимой границе, `on-surface-inverse/surface-inverse`.
5. **Деривация.**
   - 5.1 Пространство: sRGB для смесей и WCAG, HSL для сдвигов светлоты; формулы детерминированы, без случайности.
   - 5.2 Формулы: `mix(a, b, t)`; `primary-hover` = сдвиг светлоты primary; `primary-container` = `mix(primary, surface, 0.10–0.20)`; `border`/`divider` = смесь текста с поверхностью (divider слабее); `on-*` = выбор максимального контраста из тонированных кандидатов; поверхности = фон + 4–8% светлоты в тёмной теме; `scrim` = почти чёрный в обеих темах, используется только с альфой; `scrollbar` = приглушённый primary/текст, не ярче primary.
   - 5.3 Фиксированные семейства `error/warning/success/info` и их container/on-пары: константы компилятора, светлота подстраивается под режим; пользователь их не задаёт.
   - 5.4 Порядок деривации (зависимости) и `compilerVersion`: смена формулы обязана менять версию кэша.
6. **Legacy → semantic.** `primaryLight → primary-container`; `primaryDark → primary-hover`; `outline → border-strong`; `accent → secondary` только для UI-хрома; `avatarColors` и `accentColor` контента (`Scene`, `Map`) остаются в контентной палитре и на токен не маппятся; `on-info` → явный `on-info`; `surface-variant`/`on-surface-variant` остаются Material-именами с описанной ролью; `text-medium-emphasis` не мигрируется.
7. **Модель темы и `schemaVersion`.** `ThemeMode = 'light' | 'dark'`; `ThemeSeeds { schemaVersion, mode, primary, surface, secondary?, tint? }`; `AppTheme { ref, title, builtIn, seeds }`; `ref` = `[a-z0-9-]+`, `user-<id>`, `system` зарезервирован; `mode` только в JSON; `schemaVersion` (форма) vs `compilerVersion` (деривация); встроенные темы — данные в коде, пользовательские — seed-JSON в БД и компиляция на клиенте. Общие требования к палитре (роудмап §2.6): светлые поверхности и фон не чистые `#fff`, тёмные не `#000`; в тёмной теме поверхности на 4–8% светлее фона; один основной акцент и не больше двух хроматических семейств в хроме; темы различаются hue и режимом; изображения и аватары не перекрашиваются.
8. **Разрешение темы страницы.** Четыре уровня (§1 роудмапа); ключ — `route.name`, 87 именованных маршрутов, параметризованные страницы делят тему; fallback без имени; `CardTable -> orkhan`; применение через `router.afterEach` и старт приложения; порядок `main.ts` (Vuetify раньше роутера или mount после `router.isReady()`); `:root`-переменные покрывают телепорты в `body` и `#editor-actions`; `v-theme-provider` только для контентных островов. Ранний фон в `index.html`: инлайн-скрипт читает из кэша только сохранённый `background` и `compilerVersion`; TS-компилятор туда не импортируется.
9. **Контракт хранения.**
   - 9.1 Таблицы `user_theme`, `user_theme_preference`, `user_theme_page` (колонки, FK `cascade`, unique `(user_id, title)` и `(user_id, page_key)`).
   - 9.2 HTTP: `theme.getState`, `theme.create`, `theme.update`, `theme.delete`, `theme.setDefault`, `theme.setPageTheme`, `theme.clearPageTheme`; `theme.getState` → `{themes, defaultThemeRef, pageThemes}` (только пользовательские темы, встроенные знает фронтенд); `csrf: true`, только свой аккаунт, `requireActor()` + владелец строки; синхронизация между устройствами — last-write-wins по отдельным операциям, сложные конфликты не разрешаются.
   - 9.3 Seed-JSON: строгая форма, `mode` из перечисления, цвета только `#RRGGBB`, белый список ключей, лимиты длины, `page_key` по формату route name; произвольные CSS-строки запрещены.
   - 9.4 Ссылки: встроенный ключ, `user-<id>` с проверкой владения, неизвестный ключ = сброс к дефолту; удаление темы в транзакции сбрасывает ссылки.
   - 9.5 Лимиты и кэш: 20 тем на аккаунт; localStorage по «последнему активному пользователю» + гость; поведение при logout и отсутствии слияния гостевой темы с аккаунтом.
10. **Доставка токенов в Vuetify и CSS.** `themes[...].colors` для цветов; `theme.variables` для `--v-border-color` и служебных; CSS-override для теней и focus-ring; `scrim`/`scrollbar`/`divider` как обычные цвета; соответствие `shadow-color` → `--v-shadow-key-*-opacity`/собственные box-shadow.
11. **Аудит цветов.** Команды инвентаризации (§2.1 с оговорками), классификация R1–R7, allowlist, вторая ось — имена цветов в пропах/классах (§2.3), контракт ratchet шага 3 (запрет hex в `<style>` SFC, литералов `rgb/rgba` и ключей вне канона; allowlist только с комментарием; пути карточного стола исключены).
12. **Правила применения и запреты.** Только `rgb(var(--v-theme-<token>))` / `rgba(var(--v-theme-<token>), alpha)` для хрома; пропы только каноническими именами; `text-medium-emphasis` и `color="primary"` разрешены и не мигрируются; `color="medium-emphasis"` запрещён; Material-цвета вне темы запрещены; контент не использует токены UI-темы, UI-хром не использует контентную палитру; `on-*` не для декоративных фонов; `primary` не для ошибок; локальный `v-theme-provider` не для темы страницы; новые токены — только правкой канона.
13. **Связанные документы.** `theme-roadmap.md`, `TR.md`, `architecture.md`, `ui-system.md`, `frontend-rules.md`, `php-coding-standards.md`, `contract-status.md`.

---

## 5. Правки существующих документов

| Документ | Действие | Содержание |
|---|---|---|
| `docs/tr/TR.md` | в этом шаге | добавить в «Канонические документы» пункт: `[Система тем](theme-system.md) — токены, контраст, деривация, модель темы, хранение и аудит цветов.` — рядом с `ui-system.md` |
| `draft-front_1.2ds/frontend-rules.md` | в этом шаге | новый §8 «Цвета и тема»: UI-хром только из семантических токенов; сырые hex/`rgb`/`rgba` в хроме запрещены; контентная палитра отдельно; `text-medium-emphasis` и `color="primary"` разрешены; канон — `docs/tr/theme-system.md`; ссылка на ratchet шага 3 |
| `docs/tr/ui-system.md` | **отложено** | файл изменён параллельной сессией (1 строка про хот-сит) — не трогать. После сессии добавить в «Current visual contracts» пункт: «цвета и темы интерфейса следуют канону [`theme-system.md`](theme-system.md)» |
| `docs/tr/doc-index.md`, `doc-index.json` | **отложено** | doc-index занят параллельной сессией. После неё: `composer docs-map`, затем `composer docs-check` из `www/mifrial`; регенерация подхватит `theme-roadmap.md`, этот план и `theme-system.md` |
| `docs/tr/architecture.md` | не сейчас | Vue-модуль `Core/UI/Theme` не меняет дерево фронта (`Core/UI` уже открыт целиком); регистрация бэкенд-модуля `Core/Theme` — шаг 5 |
| `docs/tr/module-map/**` | не нужно | кода в этом шаге нет, карточки модулей не меняются |

---

## 6. Чеклист реализации и проверок

- [ ] Создать `docs/tr/theme-system.md` по outline §4, с шапкой `**Статус:** канон …`.
- [ ] Перенести в §11 канона команды и числа §2.1 с оговорками (дата, рабочее дерево, исключение тестов, `CardTable`).
- [ ] Написать таблицу 39 токенов с ролями, парами `on-*`, legacy-именами и контрастными парами.
- [ ] Зафиксировать allowlist эффективной темы после слияния с Vuetify.
- [ ] Зафиксировать формулы деривации, цветовое пространство и `compilerVersion`.
- [ ] Зафиксировать `ThemeSeeds`/`AppTheme`/`schemaVersion`/`ref`/валидацию.
- [ ] Зафиксировать 4-уровневое разрешение темы и порядок применения в `main.ts`/`afterEach`.
- [ ] Зафиксировать таблицы, HTTP-действия, seed-JSON, лимиты и кэш.
- [ ] Зафиксировать правила применения и запреты (§12 канона).
- [ ] Добавить пункт в `TR.md`.
- [ ] Добавить §8 в `frontend-rules.md`.
- [ ] Записать отложенные правки `ui-system.md` и doc-index (§5) в ledger менеджера.
- [ ] Повторить команды §2.1 и сверить числа (с допустимым дрейфом от параллельной сессии).
- [ ] Ревью документа ревизором плана.
- [ ] После освобождения doc-index: `composer docs-map` и `composer docs-check` из `www/mifrial`.

В этом шаге **не запускаются**: `npm`-скрипты фронта, PHPUnit, `composer docs-map`/`docs-check` (занято), `bash tools/test-full.sh`. Кода нет — тестовые полосы не применимы.

---

## 7. Риски

1. **Дрейф чисел** из-за незакоммиченных правок параллельной сессии. Митигация: фиксировать команду, дату и стабильные числа вне `CardTable`; baseline ratchet строить заново на шаге 3.
2. **doc-index и `ui-system.md` заняты.** Митигация: отложенные шаги в §5, ничего не трогаем.
3. **Граница «хром vs контент»** неоднозначна в canvas-оверлеях редакторов и UI-вкраплениях в контентные зоны. Решения по `LEVEL_TINT_COLORS`, `avatarColors` и `accent` уже приняты (§1 пп. 11–12). Митигация: правила R1–R7, allowlist с владельцем; спорное фиксируется как вопрос шага 3, а не решается молча.
4. **Слияние с Vuetify** подмешивает дефолтные ключи и автогенерирует `on-*`; без аудита эффективной темы «закрытость» набора ложная.
5. **Эвристика Vuetify для `on-*`** может дать нечитаемый текст на светлом primary: все `on-*` задаём явно и проверяем WCAG.
6. **Канон может залезть в реализацию шагов 2–8** и разойтись с ними. Митигация: canon описывает контракт и правила, а не код; детали реализации остаются в планах шагов.
7. **`text-medium-emphasis` (799) и `color="primary"` (566)** соблазняют «массовой миграцией»; канон фиксирует, что они не мигрируются.
8. **CardTable** имеет собственные `--v-theme-*:` и hex; любая попытка нормировать их в этом роудмапе создаст конфликт с параллельной сессией. Митигация: R6.

Открытых вопросов нет: решения по identity-палитрам, `accent`, `CardTable` и system-режиму приняты менеджером и зафиксированы в §1 (пп. 11–14). `LEVEL_TINT_COLORS` и `avatarColors` — identity = контентная палитра, не UI-хром и не feedback; снимаются треком контентной палитры (шаг 10) с сохранением владельца.
