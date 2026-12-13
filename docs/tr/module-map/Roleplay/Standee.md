# Roleplay/Standee

**СГЕНЕРИРОВАНО.** Не редактировать вручную.
Команда: `composer maps` (из `www/mifrial`); сверка — `composer maps-check`.
Источник: `module.config.php`, `Interface/`, импорты модуля; планы — `doc-index.json`.
Карточка небольшая: открывать можно. Детали по планам — `show.php --module=Roleplay/Standee --zone=tr`.

- **Путь:** `modules/Roleplay/Standee`
- **Неймспейс:** `Mifrial\Roleplay\Standee`
- **Контейнер:** `Mifrial\Roleplay\Standee\Container\StandeeContainer`
- **Локатор:** `Mifrial\Roleplay\Standee\Interface\Container\IStandeeContainer`
- **Setup:** `Closure(IServiceLocator)`
- **Канон:** не зафиксирован

## Порты

- `Mifrial\Roleplay\Standee\Service\StandeeHttpService`
- `Mifrial\Roleplay\Standee\Action\ListStandeeAction`
- `Mifrial\Roleplay\Standee\Action\FindStandeePageAction`
- `Mifrial\Roleplay\Standee\Action\GetStandeeAction`
- `Mifrial\Roleplay\Standee\Action\CreateStandeeAction`
- `Mifrial\Roleplay\Standee\Action\UpdateStandeeAction`
- `Mifrial\Roleplay\Standee\Action\SetStandeeFrameAction`
- `Mifrial\Roleplay\Standee\Action\ReplaceStandeeFrameAction`
- `Mifrial\Roleplay\Standee\Action\SetStandeeListedAction`
- `Mifrial\Roleplay\Standee\Action\DisableStandeeAction`

## Маршруты

| Action | Handler | CSRF |
|---|---|---|
| `standee.list` | `ListStandeeAction` | да |
| `standee.findPage` | `FindStandeePageAction` | да |
| `standee.get` | `GetStandeeAction` | да |
| `standee.create` | `CreateStandeeAction` | да |
| `standee.update` | `UpdateStandeeAction` | да |
| `standee.setFrame` | `SetStandeeFrameAction` | да |
| `standee.replaceFrame` | `ReplaceStandeeFrameAction` | да |
| `standee.setListed` | `SetStandeeListedAction` | да |
| `standee.disable` | `DisableStandeeAction` | да |

## Контракты `Interface/`

- `Interface/Container/IStandeeContainer.php` — Публичный контейнер модуля Roleplay/Standee.

## Зависимости

- **Зависит от:** [Core/File](../Core/File.md), [Core/Kernel](../Core/Kernel.md), [Core/SmartTable](../Core/SmartTable.md), [Core/User](../Core/User.md), [Library/Asset](../Library/Asset.md)
- **От него зависят:** —

## События

—

## Планы и документы

нет

