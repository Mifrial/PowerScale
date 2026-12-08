# Roleplay/Map

**СГЕНЕРИРОВАНО.** Не редактировать вручную.
Команда: `composer maps` (из `www/mifrial`); сверка — `composer maps-check`.
Источник: `module.config.php`, `Interface/`, импорты модуля; планы — `doc-index.json`.
Карточка небольшая: открывать можно. Детали по планам — `show.php --module=Roleplay/Map --zone=tr`.

- **Путь:** `modules/Roleplay/Map`
- **Неймспейс:** `Mifrial\Roleplay\Map`
- **Контейнер:** `Mifrial\Roleplay\Map\Container\MapContainer`
- **Локатор:** `Mifrial\Roleplay\Map\Interface\Container\IMapContainer`
- **Setup:** `Closure(IServiceLocator)`
- **Канон:** не зафиксирован

## Порты

- `Mifrial\Roleplay\Map\Service\MapCatalogHttp`
- `Mifrial\Roleplay\Map\Service\MapLibraryHttp`
- `Mifrial\Roleplay\Map\Service\MapSaveHttp`
- `Mifrial\Roleplay\Map\Service\MapRouteHttp`
- `Mifrial\Roleplay\Map\Interface\Service\IMapSharedViews`
- `Mifrial\Roleplay\Map\Action\FindMapPageAction`
- `Mifrial\Roleplay\Map\Action\GetMapAction`
- `Mifrial\Roleplay\Map\Action\ArchiveMapAction`
- `Mifrial\Roleplay\Map\Action\SaveMapAction`
- `Mifrial\Roleplay\Map\Action\RouteMapAction`
- `Mifrial\Roleplay\Map\Action\GetMapLibraryAction`
- `Mifrial\Roleplay\Map\Action\SaveMapLibraryAction`
- `Mifrial\Roleplay\Map\Action\FindMapLibrariesAction`
- `Mifrial\Roleplay\Map\Action\SaveMapFoldersAction`
- `Mifrial\Roleplay\Map\Action\MoveMapToFolderAction`

## Маршруты

| Action | Handler | CSRF |
|---|---|---|
| `map.findPage` | `FindMapPageAction` | да |
| `map.get` | `GetMapAction` | да |
| `map.save` | `SaveMapAction` | да |
| `map.archive` | `ArchiveMapAction` | да |
| `map.route` | `RouteMapAction` | да |
| `map.getLibrary` | `GetMapLibraryAction` | да |
| `map.saveLibrary` | `SaveMapLibraryAction` | да |
| `map.findLibraries` | `FindMapLibrariesAction` | да |
| `map.saveFolders` | `SaveMapFoldersAction` | да |
| `map.moveToFolder` | `MoveMapToFolderAction` | да |

## Контракты `Interface/`

- `Interface/Container/IMapContainer.php` — Публичный контейнер модуля Roleplay/Map.
- `Interface/Service/IMapSharedViews.php` — Чтение карт для других модулей без обычной проверки `map.get`.

## Зависимости

- **Зависит от:** [Core/File](../Core/File.md), [Core/Kernel](../Core/Kernel.md), [Core/SmartTable](../Core/SmartTable.md), [Core/User](../Core/User.md), [Library/Asset](../Library/Asset.md)
- **От него зависят:** [Roleplay/Game](Game.md)

## События

—

## Планы и документы

| Документ | Тип | Состояние | Дата |
|---|---|---|---|
| [map-plan-03.md](../../map-plan-03.md) | план | `~В РАБОТЕ~` | 2026-12-01 |
| [map-plan-04.md](../../map-plan-04.md) | план | `~В РАБОТЕ~` | 2026-12-08 |
| [map-plan-05.md](../../map-plan-05.md) | план | `~В РАБОТЕ~` | 2026-12-07 |
| [spatial-roadmap.md](../../spatial-roadmap.md) | план | `~В РАБОТЕ~` | 2026-12-07 |
| [map-plan-01.md](../../map-plan-01.md) | план | `~СДЕЛАНО~` | 2026-11-16 |
| [map-plan-02.md](../../map-plan-02.md) | план | `~СДЕЛАНО~` | 2026-11-16 |

