# План 10 — Выбор существа из подключённых наборов деревом разделов

**Статус:** ~СДЕЛАНО~, 2026-11-26
**Реализация:** ~VUE~, ~МОК~.
**Опираться на:** ~PHP~ (`bestiary.getPack` и `game.spawnBestiary` не меняются).

## Решение

Плоский список «Имя / Теги / Найти» в пикере «Из бестиария» заменён на проводник, повторяющий
привычную навигацию по папкам-разделам бестиария. Уровни:

1. верхний — подключённые к игре вариации наборов (подпись `Название набора · пространство rN`);
2. средний — дерево разделов набора (`parentCode`), с хлебными крошками и «Наверх»;
3. листья — существа выбранной вариации в текущем разделе.

Дерево строится из ответа `bestiary.getPack(packId)` — секции и вхождения с `sectionCode` уже
есть в контракте, новый backend-actions не потребовался. Фильтрация по имени и подсчёт существ
в папке идут через `BestiaryPackFileTreeService.filterContent()` / `matchingCount()`. Поиск по
тегам в режиме наборов убран: у вхождений в набор тегов нет.

Выбор остаётся одиночным: клик по листу запоминает `{ creatureId, variationId }`, поля «Число»
и «Имена по строкам», контракт `game.spawnBestiary`, idempotency key и подтверждение потерь из B9
не изменились.

## Отличие от прежнего пикера

`BestiaryPackPickerHttp::findForVariations()` дедуплицировал существ по `creatureId` и брал первую
вариацию-источник. В дереве одно и то же существо может законно присутствовать в нескольких
подключённых вариациях/наборах; это теперь видно, а выбранный `variationId` явно уходит в спавн
и в отчёт совместимости.

## Состав

- `Bestiary/Dto/Pack/BestiaryPackPickerSource.ts` — подключённая вариация как источник пикера.
- `Bestiary/Component/BestiaryPackCreatureTree.vue` — read-only проводник.
- `Bestiary/Utils/packPickerTree.ts`, `Bestiary/Utils/creatureCountLabel.ts` — построение строк
  дерева и склонение; `creatureCountLabel` переиспользует редакторский `BestiaryPackFileManager`.
- `Bestiary/Component/BestiaryPicker.vue` — сохранил транспорт спавна и диалог потерь, в
  pack-режиме делегирует выбор дереву.
- `Game/Utils/bestiaryPickerSources.ts` — преобразование подключённых строк в источники; хосты `NpcsTab.vue`
  и `InitiativeDialog.vue` передают `packs` вместо `variationIds`/`packScope`.

## Проверки

`npx vue-tsc --noEmit`, Vitest по Game+Bestiary (156 файлов, 995 тестов), `npx eslint`,
`npx prettier --check`, `composer stan`, `composer test:unit`, `composer maps-check`.
Полный `bash tools/test-full.sh` — после ручной проверки; коммит — отдельным шагом.
