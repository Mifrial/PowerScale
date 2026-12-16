# Core/File

**СГЕНЕРИРОВАНО.** Не редактировать вручную.
Команда: `composer maps` (из `www/mifrial`); сверка — `composer maps-check`.
Источник: `module.config.php`, `Interface/`, импорты модуля; планы — `doc-index.json`.
Карточка небольшая: открывать можно. Детали по планам — `show.php --module=Core/File --zone=tr`.

- **Путь:** `modules/Core/File`
- **Неймспейс:** `Mifrial\Core\File`
- **Контейнер:** `Mifrial\Core\File\Container\FileContainer`
- **Локатор:** `Mifrial\Core\File\Interface\Container\IFileContainer`
- **Setup:** `Closure(IServiceLocator)`
- **Карта входа:** [README.md](../../../../www/mifrial/modules/Core/File/README.md)
- **Канон:** не зафиксирован

## Порты

- `Mifrial\Core\File\Interface\Service\IFiles`
- `Mifrial\Core\File\Interface\Service\IFileDerivedStore`
- `Mifrial\Core\File\Interface\Service\IFileAttachments`
- `Mifrial\Core\File\Interface\Service\IFilePublicBytes`
- `Mifrial\Core\File\Service\FileHttpService`
- `Mifrial\Core\File\Action\FindFilePageAction`
- `Mifrial\Core\File\Action\FindOwnImagesAction`
- `Mifrial\Core\File\Action\GetFileAction`

## Маршруты

| Action | Handler | CSRF |
|---|---|---|
| `file.findPage` | `FindFilePageAction` | да |
| `file.findOwnImages` | `FindOwnImagesAction` | да |
| `file.get` | `GetFileAction` | да |

## Контракты `Interface/`

- `Interface/Container/IFileContainer.php` — Публичный контейнер модуля File.
- `Interface/Service/IFileAttachments.php` — Узкий порт привязки активного файла актора к сущности.
- `Interface/Service/IFileDerivedStore.php` — Привилегированный вход File для setup/data-шагов: без текущего актора.
- `Interface/Service/IFilePublicBytes.php` — Узкий порт байтов файла по внутреннему id без актора.
- `Interface/Service/IFileStorage.php` — Хранение байтов: диск за интерфейсом, чтобы сервисы тестировались без ФС.
- `Interface/Service/IFiles.php` — Публичный порт метаданных файла для соседей.

## Зависимости

- **Зависит от:** [Core/Image](Image.md), [Core/Kernel](Kernel.md), [Core/SmartTable](SmartTable.md), [Core/User](User.md)
- **От него зависят:** [Cards/CardSet](../Cards/CardSet.md), [Cards/CardTable](../Cards/CardTable.md), [Core/User](User.md), [Library/Asset](../Library/Asset.md), [Roleplay/Game](../Roleplay/Game.md), [Roleplay/Map](../Roleplay/Map.md), [Roleplay/Scene](../Roleplay/Scene.md), [Roleplay/Standee](../Roleplay/Standee.md)

## События

—

## Планы и документы

| Документ | Тип | Состояние | Дата |
|---|---|---|---|
| [file-plan-01.md](../../file-plan-01.md) | план | `~СДЕЛАНО~` | — |

