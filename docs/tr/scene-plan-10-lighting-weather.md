# Освещение и погода локации

**Статус:** ~СДЕЛАНО~, 2026-11-27 — код готов, ручная проверка на локации с
водой и камнем пройдена; полные прогоны зелёные.
**Реализация:** ~PHP~, ~VUE~
**Опираться на:** ~PHP~

## Зачем

Визуал локации сейчас всегда дневной и сухой: свет воды — константа
`SCENE_WATER_LIGHT`, а день/ночь, вечер и дождь прямо названы далёким будущим
(`scene-renderer.md`, «Вода на шейдерах»; открытый вопрос
`scene-plan-02-water-shaders.md` — «свет и палитра воды станут параметрами
сцены»). Автор локации не может задать настроение карты: вечернюю сцену, ночную
улицу или дождь.

План добавляет две настройки уровня локации:

- **Освещение:** `day` (день), `dusk` (сумерки), `night` (ночь).
- **Погода:** `none` (без эффекта), `rain` (дождь).

Это **визуальные пресеты автора**, а не игровые механики. Освещение не читают
чувства, «Зрение», LOS или тёмное зрение: срез `rule-content-plan-03-senses.md`
остаётся отложенным, runtime-туман и освещение Game не входят
(`scene-plan-08-fog.md`, «Не входит»).

## Решения

| Вопрос | Решение |
|---|---|
| Модуль | `Roleplay/Scene` (Pixi-редактор локации). `Roleplay/Map` — отдельный canvas-редактор карты-графа, шейдеров там нет, его не трогаем. |
| Уровень | Локация (`scene_location`): настройка действует на все поля и этажи. Не поле и не элемент. |
| Хранение | `scene.save`; новые поля снимка локации. Не `localStorage` и не временное состояние страницы. |
| Дефолт старых сцен | `day` / `none` — существующие локации выглядят как сейчас. |
| Освещение | Свет воды (солнце, небо, блики) плюс общий тон содержательных слоёв мира. |
| Погода | Слой падающих капель над сценой плюс реакция воды: мелкая рябь, приглушённые блики и пена. |
| Граница рендерера | Отдельный `setSceneStyle({ lighting, weather })`, а не расширение `SceneRenderModel`: `setScene()` перезагружает текстуры и пересобирает мир, а селект должен применяться сразу. |

## Контракт

### Бэкенд

Новые колонки `scene_location`:

- `lighting` — строка, значения `day` / `dusk` / `night`, по умолчанию `day`.
- `weather` — строка, значения `none` / `rain`, по умолчанию `none`.

Правки по цепочке существующих полей локации:

- `modules/Roleplay/Scene/Table/SceneLocationTable.php` — два `StringField`
  с дефолтами (по образцу `name`).
- `modules/Roleplay/Scene/Repository/SceneLocationRepository.php` — параметры
  `add()` и поля `update()`.
- `modules/Roleplay/Scene/Dto/SceneRecord.php` — геттеры `getLighting()` /
  `getWeather()`; чтение из строки с дефолтами.
- `modules/Roleplay/Scene/Service/SceneSaveValidator.php` — приватные
  константы-whitelist по образцу `WATER_MOODS` в `SceneElementValidator.php`;
  неизвестное значение → `SceneInvalidException`, отсутствие → дефолт.
  Валидация живёт в `sceneFields()`, не в валидаторе элемента.
- `modules/Roleplay/Scene/Service/SceneSaveWriter.php` — `writeScene()`
  передаёт оба поля в репозиторий.
- `modules/Roleplay/Scene/Service/SceneViewAssembler.php` — `assembleDetail()`
  отдаёт `lighting` и `weather`. `assembleSummary()` не меняется: списку
  локаций эти настройки не нужны, каталог не трогаем.

DDL применяется штатным SmartTable-путём (`ModuleSetupRunner::updateTable()`);
отдельных миграций в модуле нет.

### Фронтенд

- `Enum/SceneLighting.ts` — `export type SceneLighting = 'day' | 'dusk' | 'night';`
- `Enum/SceneWeather.ts` — `export type SceneWeather = 'none' | 'rain';`
- `Constant/Scene/SCENE_LIGHTING_OPTIONS.ts` и
  `Constant/Scene/SCENE_WEATHER_OPTIONS.ts` — подписи селектов по образцу
  `RIVER_WATER_MOOD_OPTIONS.ts`.
- `Dto/SceneDetail.ts`, `Dto/SceneDraft.ts`, `Dto/SceneSaveSnapshot.ts` — поля
  `lighting: SceneLighting` и `weather: SceneWeather`.
- `Service/SceneDraftMapper.ts` — `fromDetail()` и `toSnapshot()` копируют
  значения без преобразований.
- `Composables/useSceneDraft.ts` — `setMeta()` принимает новые поля,
  `snapshot()` кладёт их в снимок.
- `Mock/mockSceneFixtures.ts` — в снимках явные `day` / `none`.

## UI

`Component/Scene/SceneLocationSettings.vue` (панель «Локация»):

- два `v-select`: «Освещение» и «Погода», рядом с названием и точностью;
- `emit('meta')` расширяется до `lighting` / `weather`;
- обработчик в `Page/SceneEditorPage.vue` идёт через существующий
  `state.setMeta`, без нового канала состояния.

Права редактирования уже ограничены `canEdit` на странице — отдельная проверка
не нужна.

## Рендер: освещение

### Пресеты

Новый `Constant/Scene/SCENE_LIGHTING_PRESETS.ts`:

- `sun`, `sunColor`, `skyColor`, `skyIntensity` — те же поля, что сейчас в
  `SCENE_WATER_LIGHT`;
- множитель яркости бликов;
- цвет и сила тонировки содержательных слоёв.

Дневной пресет **дословно повторяет** текущие значения `SCENE_WATER_LIGHT`,
поэтому старые сцены не меняются. `SCENE_WATER_LIGHT` остаётся источником
дневных значений и общих констант (размер искры и т. п.).

### Вода

`Service/SceneWaterService.ts` выбирает пресет по `lighting` и **умножает** его
на уже существующие множители `riverMood`. Бурная и спокойная река остаются
разными при любом освещении; настройки не заменяют друг друга.

Свет применяется к тем же юниформам, что уже есть (`uSun`, `uSunColor`,
`uSkyColor`, `uGlintIntensity`), поэтому вода меняет освещение без пересборки
шейдеров. Пересоздание шейдера нужно только при смене самого пресета, если
понадобится другая ветка GLSL; в первом срезе — только значения юниформ.

### Тон мира

Тонировка — `ColorMatrixFilter` на контейнере **содержательных** слоёв. В
`Service/PixiSceneRenderer.ts` группа поля делится на два контейнера:

- `painted` — `backdrop`, `grid`, `terrain`, `waterBody`, `underwater`,
  `waterPlane`, `islands`, `supports`, `obstacles`, `openings`, `ground`,
  `deckRoofs`, `decor`, `roofs`;
- `service` — `overlay`, `fog`, `route`, `selection`, `gizmos`.

Фильтр вешается только на `painted`: подсветка выбора и ручки остаются
читаемыми при любом освещении. `field.layers` не меняется — слои просто
получают разных родителей.

### Доставка в рендерер

- `Interface/ISceneRenderer.ts` — `setSceneStyle(style: SceneStyle)`.
- `Service/PixiSceneRenderer.ts` — хранит текущий стиль, обновляет юниформы
  воды и фильтр; при `destroy()` фильтр и контейнеры освобождаются.
- `Component/Scene/SceneCanvas.vue` — при монтировании и по `watch` стиля
  вызывает `setSceneStyle`.
- `Dto/SceneStyle.ts` — `{ lighting: SceneLighting; weather: SceneWeather }`.
- `Page/SceneEditorPage.vue` и `Page/SceneDetailPage.vue` собирают стиль из
  черновика/снимка и передают в `SceneCanvas` пропсом.

## Рендер: дождь

### Капли

Новый `Service/SceneRainService.ts`:

- детерминированный набор капель (сид от стиля/времени, без `Math.random` в
  кадре);
- фиксированный бюджет 240 капель, полупрозрачные штрихи: дождь — намёк, а
  не завеса, основную работу делают вода и круги;
- яркость слоя дополнительно падает от освещения (`rainAlphaShare` в пресете
  света): ночью капли почти растворяются в темноте;
- падение в screen-space с лёгким наклоном, переиспользование буфера без
  аллокаций на кадр;
- слой-контейнер на `app.stage` над `world`, поэтому дождь не зависит от зума
  и камеры.

Тайкер включается по образцу `syncWaterAnimation()`: дождь идёт, когда
`weather === 'rain'` и общая анимация сцены включена. При выключенной анимации
капли остаются статичными, как замороженная вода; это не ошибка и не повод
крутить таймер в редакторе.

### Вода под дождём

Новый юниформ `uRain` (0/1) в поверхностях воды:
`SceneRiverSurfaceShader`, `SceneWaterSurfaceShader`. Толща и дно не меняются:
рябь видна на плёнке, а лишние выборки в теле не нужны.

- прежняя шумовая рябь по всей воде — то самое мягкое «кипение», которое было
  до колец;
- круги от капель: место, фаза и время жизни берутся из хешей, и на каждый
  цикл место новое — капля не бьёт в одну точку;
- ячейки кругов просматриваются с соседями (3×3), поэтому волна свободно
  расходится за границу своей ячейки и рисунок не читается сеткой;
- за фронтом идёт затухающий цуг волн, а не одно кольцо: наклон нормалей
  берётся с производной профиля;
- светлый гребень поверх блика — отдельная добавка вне альфы;
- приглушение блика и пены;
- лёгкое охлаждение цвета.

Дорогие `sin`/`cos` считаются только для тех капель, чей фронт дошёл до
пикселя: ячейка без капли в этом цикле отсекается одним сравнением. Число
кругов задаёт масштаб сетки, а не отдельные объекты, поэтому рост плотности
не добавляет draw call.

Не трогаем `waveLod` и основную фазу волн: именно они раньше давали полосы и
«расчёску». Дождь — отдельная добавка, которая выключается в ноль при `none`.

## Файлы

Бэкенд (`www/mifrial/modules/Roleplay/Scene/`):

- `Table/SceneLocationTable.php`, `Repository/SceneLocationRepository.php`,
  `Dto/SceneRecord.php`, `Service/SceneSaveValidator.php`,
  `Service/SceneSaveWriter.php`, `Service/SceneViewAssembler.php`.

Фронтенд (`draft-front_1.2ds/src/modules/Roleplay/Scene/`):

- `Enum/SceneLighting.ts`, `Enum/SceneWeather.ts`;
- `Constant/Scene/SCENE_LIGHTING_OPTIONS.ts`,
  `Constant/Scene/SCENE_WEATHER_OPTIONS.ts`,
  `Constant/Scene/SCENE_LIGHTING_PRESETS.ts`,
  `Constant/Scene/SCENE_WEATHER_PRESETS.ts`;
- `Dto/SceneDetail.ts`, `Dto/SceneDraft.ts`, `Dto/SceneSaveSnapshot.ts`,
  `Dto/SceneStyle.ts`;
- `Service/SceneDraftMapper.ts`, `Service/SceneWaterService.ts`,
  `Service/SceneRiverSurfaceShader.ts`, `Service/SceneWaterSurfaceShader.ts`,
  `Service/SceneRainService.ts`, `Service/PixiSceneRenderer.ts`;
- `Interface/ISceneRenderer.ts`;
- `Component/Scene/SceneLocationSettings.vue`,
  `Component/Scene/SceneCanvas.vue`;
- `Page/SceneEditorPage.vue`, `Page/SceneDetailPage.vue`;
- `Mock/mockSceneFixtures.ts`.

## Этапы

1. **Контракт и сохранение.** Поля в таблице/записи/валидаторе/писателе/
   ассемблере; DTO, маппер, `useSceneDraft`, моки. Проверка: round-trip
   `scene.save` → `scene.get`, дефолты старых сцен.
2. **UI.** Два селекта в «Локации», сохранение через `setMeta`; сцена
   перезагружается с выбранными значениями.
3. **Свет.** Пресеты, композиция с `riverMood`, юниформы воды, тон мира,
   `setSceneStyle`; ручная проверка трёх режимов на воде и камне.
4. **Дождь.** Капли, тайкер, `uRain` и круги на воде; проверка бюджета кадров и
   отсутствия полос.
5. **Документация.** Этот план, правки `scene-renderer.md` и
   `scene-plan-02-water-shaders.md`; `docs-map`, `docs-check`, `maps-check`.

## Проверки

Итерация:

```bash
cd draft-front_1.2ds
npx prettier --check src/modules/Roleplay/Scene
npx eslint src/modules/Roleplay/Scene
npx vue-tsc --noEmit
npx vitest run src/modules/Roleplay/Scene
```

Бэкенд — точечно:

```bash
cd www/mifrial
php vendor/bin/phpunit --no-coverage modules/Roleplay/Scene/tests/SceneHttpMysqlTest.php
php vendor/bin/phpunit --no-coverage modules/Roleplay/Scene/tests/SceneSaveValidatorTest.php
```

Документация:

```bash
cd www/mifrial
composer docs-map && composer docs-check
composer maps && composer maps-check
```

Полный `bash tools/test-full.sh` — только после ручной проверки пользователем и
отдельной просьбы. Push выполняет пользователь.

## Риски

- **DDL.** Новые колонки появляются через `updateTable()`; на живой БД это
  изменение схемы, а не только кода. Прогон setup — отдельный шаг.
- **Старые сцены.** Дефолты обязаны совпасть с текущим видом; дневной пресет
  сверяется с `SCENE_WATER_LIGHT` по значениям.
- **Совместимость с `riverMood`.** Только умножение множителей; иначе спокойная
  река при ночи станет неотличима от бурной.
- **Тонировка и редактор.** Фильтр не должен накрывать `selection` и `gizmos`;
  для этого и делится группа поля.
- **Дождь и производительность.** Фиксированный бюджет капель и один
  screen-space слой; проверять на обзорном зуме и на большом мире.
- **Не игровые механики.** Поля не читают Game, правила чувств, LOS и туман;
  это отдельные срезы.

## Не входит

- Освещение в правилах: чувства, «Зрение», тёмное зрение, штрафы сумерек и
  тьмы.
- Runtime-туман и освещение Game по occupancy-блоку.
- `Roleplay/Map` (карта-граф) и её canvas-рендер.
- Цикл суток по времени, молнии, лужи, мокрые поверхности и звук дождя.
- Погода по полям/этажам: настройка одна на локацию.
