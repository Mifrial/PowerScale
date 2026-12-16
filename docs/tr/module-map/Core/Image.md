# Core/Image

**СГЕНЕРИРОВАНО.** Не редактировать вручную.
Команда: `composer maps` (из `www/mifrial`); сверка — `composer maps-check`.
Источник: `module.config.php`, `Interface/`, импорты модуля; планы — `doc-index.json`.
Карточка небольшая: открывать можно. Детали по планам — `show.php --module=Core/Image --zone=tr`.

- **Путь:** `modules/Core/Image`
- **Неймспейс:** `Mifrial\Core\Image`
- **Контейнер:** `Mifrial\Core\Image\Container\ImageContainer`
- **Локатор:** `Mifrial\Core\Image\Interface\Container\IImageContainer`
- **Setup:** —
- **Канон:** не зафиксирован

## Порты

- `Mifrial\Core\Image\Interface\Service\IImageTransform`
- `Mifrial\Core\Image\Interface\Service\IImageFrame`

## Маршруты

| Action | Handler | CSRF |
|---|---|---|
| — | — | — |

## Контракты `Interface/`

- `Interface/Container/IImageContainer.php` — Контейнер портов модуля Image.
- `Interface/Service/IImageFrame.php` — Порт чтения видимой рамки картинки: где кончаются прозрачные поля.
- `Interface/Service/IImageTransform.php` — Порт построения производной картинки.

## Зависимости

- **Зависит от:** [Core/Kernel](Kernel.md)
- **От него зависят:** [Cards/CardSet](../Cards/CardSet.md), [Core/File](File.md), [Core/User](User.md), [Library/Asset](../Library/Asset.md)

## События

—

## Планы и документы

нет

