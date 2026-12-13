# Library/Asset

**СГЕНЕРИРОВАНО.** Не редактировать вручную.
Команда: `composer maps` (из `www/mifrial`); сверка — `composer maps-check`.
Источник: `module.config.php`, `Interface/`, импорты модуля; планы — `doc-index.json`.
Карточка небольшая: открывать можно. Детали по планам — `show.php --module=Library/Asset --zone=tr`.

- **Путь:** `modules/Library/Asset`
- **Неймспейс:** `Mifrial\Library\Asset`
- **Контейнер:** `Mifrial\Library\Asset\Container\AssetContainer`
- **Локатор:** `Mifrial\Library\Asset\Interface\Container\IAssetContainer`
- **Setup:** `Closure(IServiceLocator)`
- **Канон:** не зафиксирован

## Порты

- `Mifrial\Library\Asset\Interface\Service\IAssetCollections`
- `Mifrial\Library\Asset\Interface\Service\IAssetLookup`
- `Mifrial\Library\Asset\Service\AssetHttpService`
- `Mifrial\Library\Asset\Action\FindAssetPageAction`
- `Mifrial\Library\Asset\Action\CreateAssetAction`
- `Mifrial\Library\Asset\Action\UpdateAssetAction`
- `Mifrial\Library\Asset\Action\ReplaceAssetFileAction`
- `Mifrial\Library\Asset\Action\ArchiveAssetAction`

## Маршруты

| Action | Handler | CSRF |
|---|---|---|
| `asset.findPage` | `FindAssetPageAction` | да |
| `asset.create` | `CreateAssetAction` | да |
| `asset.update` | `UpdateAssetAction` | да |
| `asset.replaceFile` | `ReplaceAssetFileAction` | да |
| `asset.archive` | `ArchiveAssetAction` | да |

## Контракты `Interface/`

- `Interface/Container/IAssetContainer.php` — Публичный контейнер модуля Library/Asset.
- `Interface/Service/IAssetCollections.php` — Публичный порт коллекций для модулей-потребителей.
- `Interface/Service/IAssetLookup.php` — Чтение ассетов потребителем: что за файл и какие данные он несёт.

## Зависимости

- **Зависит от:** [Core/File](../Core/File.md), [Core/Image](../Core/Image.md), [Core/Kernel](../Core/Kernel.md), [Core/SmartTable](../Core/SmartTable.md), [Core/User](../Core/User.md)
- **От него зависят:** [Roleplay/Map](../Roleplay/Map.md), [Roleplay/Scene](../Roleplay/Scene.md), [Roleplay/Standee](../Roleplay/Standee.md)

## События

—

## Планы и документы

| Документ | Тип | Состояние | Дата |
|---|---|---|---|
| [asset-library-plan-01.md](../../asset-library-plan-01.md) | план | `~СДЕЛАНО~` | 2026-11-13 |
| [asset-library-plan-02-previews.md](../../asset-library-plan-02-previews.md) | план | `~СДЕЛАНО~` | 2026-11-24 |

