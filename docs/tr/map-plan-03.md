# Карты: библиотеки и папки

**Статус:** ~В РАБОТЕ~, 2026-12-01 — библиотеки карт, дерево папок и цепочка видимости; ручная проверка впереди.
**Реализация:** ~PHP~ — готово, ~VUE~ — готово, ~МОК~ — да.
**Опираться на:** ~PHP~ (`Core/User`, `Core/SmartTable`), ~VUE~ (`Core/UI` папки).

Срез добавляет авторские библиотеки карт и раскладку по папкам. Посетитель видит
библиотеку владельца в его раскладке; менять структуру может только владелец
(или `map.edit_all`). Своя библиотека раскладывается независимо.

## Модель

- Одна библиотека на пользователя, создаётся лениво.
- Папки — дерево `code`/`parent_code` внутри библиотеки, как у НПС.
- Карта лежит в одной папке `folder_code`; `''` — корень.
- Посетитель видит карту, только если публичны библиотека, вся цепочка папок и
  сама карта. Приватная папка скрывает поддерево.
- Владелец и `map.view_all`/`map.edit_all` видят всё; менять библиотеку и папки
  может владелец или `map.edit_all`.

## Таблицы

- `map_library`: `owner_id` + `slot`, `name`, `description`, `visibility`,
  `created_at`, `updated_at`. Unique `(owner_id, slot)` — одна библиотека.
- `map_folder`: `owner_id`, `code`, `parent_code`, `name`, `description`,
  `visibility`, `sort_order`, `icon`. Unique `(owner_id, code)`.
- `map.folder_code` — папка карты, default `''`.

## HTTP

```
map.getLibrary     { ownerId?, q?, isArchived? }
map.saveLibrary    { name, description, visibility, ownerId? }
map.findLibraries  { limit, offset, q? }
map.saveFolders    { folders: [...], ownerId? }
map.moveToFolder   { id, folderCode }
```

`map.findPage` получил `folderCode`; `map.save` — `folderCode` только для
создания. Перенос не меняет `version` публикации.

## Слои

- `Roleplay/Map/Table/MapLibraryTable`, `MapFolderTable`, `Map.folder_code`.
- `Service/MapLibraryService` — библиотека, настройки и каталог;
  `Service/MapFolders` + валидатор/нормализатор — дерево;
  `Service/MapLibraryHttp` — пять сценариев.
- `MapLibraryAccess` — библиотека, папки и цепочка видимости; `MapAccessService`
  использует его для карт.
- `Repository/MapLibraryRepository`, `MapFolderRepository`; `MapRepository` —
  `folder_code`, счётчики и перенос.
- `Setup/BackfillMapLibrariesStep` — библиотеки владельцам существующих карт:
  public при наличии public-карты, иначе private.
- `Core/UI/Component/Folder/*`, `Core/UI/Service/FolderTreeService` — общий
  проводник; Game переведён на него, Map использует его с флагом видимости.
- Фронт Map: `useMapLibrary`, `useMapLibraries`, страницы `/maps`,
  `/maps/libraries`, `/maps/library/:ownerId`; `MapLibrarySettingsDialog`,
  `MapMoveToFolderDialog`.

## Проверки

- PHP: `MapFolderTreeValidatorTest`, `MapFolderNormalizerTest`, сценарии
  библиотеки/папок/видимости/каталога в `MapHttpMysqlTest`.
- Vue: `MapApi.test.ts` (библиотека, папки, перенос), существующие тесты Map и
  Game-папок.
- Ручной сценарий: владелец раскладывает карты и делает библиотеку публичной;
  посетитель видит ту же раскладку, не видит приватные папки и карты; `view_all`
  видит всё; своя библиотека у посетителя независима.
