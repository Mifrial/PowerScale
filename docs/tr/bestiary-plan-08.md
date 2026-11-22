# План 08 — Папки и файлы во вкладке «Наборы»

**Статус:** ~СДЕЛАНО~, 2026-11-22
**Реализация:** ~PHP~, ~VUE~, ~МОК~.
**Опираться на:** ~PHP~ (`bestiary_pack_creature.section_code`/`sort_order` — колонки уже есть;
`BestiaryPackCreatureRepository` — чтение/запись вхождения, `assertSectionCode()` — принадлежность
кода паку; `BestiaryPackSectionRepository::codesForPack()`; `bestiary.savePackTree` — создание
раздела), `Core/UI/Component/Tree` — drag-and-drop-примитивы для будущего reorder,
~НЕ ОСНОВА~ (плоский список `BestiaryPackCreaturesPanel.vue` до B8 — прежний UX, не контракт).

См.: [`bestiary-plan-06.md`](bestiary-plan-06.md) (паки, вариации, вхождения).

## 1. Цель и границы

Вкладка «Наборы» должна ощущаться как файловый менеджер: разделы — папки, существа — файлы.
Один клик по папке входит внутрь, один клик по существу открывает общий редактор листа.
Перенос — только «в папку»: перетаскиванием на папку/крошку пути или кнопкой «Переместить».
Ручной reorder внутри папки и перетаскивание самих папок не входят в шаг — структура дерева
остаётся на вкладке «Разделы». Создание папки доступно и в проводнике (в текущей папке), и на
«Разделах». Существо остаётся общим шаблоном: переносится только вхождение в вариацию.

## 2. Контракт

Новое действие `bestiary.movePackCreature`:

- вход: `{ variationId, creatureId, sectionCode|null }`;
- `sectionCode = null` — корень; код проверяется по дереву пака;
- меняются только `section_code` и `sort_order` существующего вхождения; вариация и существо
  не меняются;
- `sort_order` — в конец целевой папки, считается на сервере;
- права — запись в пак (`canWrite`), неактивная вариация или пак — отказ;
- отсутствующее вхождение — `BESTIARY_NOT_FOUND`; чужой раздел — `BESTIARY_INVALID`.

## 3. Реализация

- **PHP:** `MoveBestiaryPackCreatureInput`, `MoveBestiaryPackCreatureAction`,
  `BestiaryPackVariationHttp::moveCreature()`, `BestiaryPackMembers::move()`,
  `BestiaryPackCreatureRepository::setSection()` и `nextSortOrder()`; маршрут
  `bestiary.movePackCreature` в `module.config.php`.
- **Vue:** `Component/BestiaryPackFileManager.vue` — путь, «Вверх», папки, файлы, drag-and-drop
  на папки и крошки; `Component/BestiaryPackMoveCreatureDialog.vue` — выбор папки (текущая
  недоступна); `Component/BestiaryPackCreaturesPanel.vue` — оркестрация вариации, переноса,
  удаления и создания папки через `bestiary.savePackTree`.
  Логика содержимого папки и пути — `Service/BestiaryPackFileTreeService.ts` (инстанс в
  `Service/Instance/`), а не в `.vue`.
- **Состояние страницы:** `BestiaryPackPage.vue` хранит `activeSectionCode`, сбрасывает его при
  исчезновении раздела и передаёт в диалоги создания/копирования, чтобы новое существо попадало
  в текущую папку. Диалог копирования и селектор раздела показывают пути, а `sortOrder` считают
  по целевой папке.
- **Мок:** `mockBestiaryPackApi.moveCreature()` — та же семантика (перенос в конец, no-op при
  совпадении, `BESTIARY_NOT_FOUND`).

## 4. Тесты

- PHP: `BestiaryPackCreatureMoveTest` — порядок в целевой папке, запись `section_code`/
  `sort_order`, отсутствующее вхождение; `BestiaryRoutesTest` — действие зарегистрировано и
  требует актора.
- Vue: `bestiaryPackFileTreeService.test.ts` — дочерние папки, существа выбранной вариации,
  рекурсивный счёт, путь и родитель; `mockBestiaryPackMove.test.ts` — перенос, no-op, ошибка.

## 5. Что не входит

- Ручной порядок файлов внутри папки и перетаскивание папок.
- Переименование/удаление разделов из проводника — это «Разделы».
- Перенос между вариациями: это копирование шаблона (`bestiary.copyTo`), отдельный сценарий.
