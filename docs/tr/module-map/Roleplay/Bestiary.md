# Roleplay/Bestiary

**СГЕНЕРИРОВАНО.** Не редактировать вручную.
Команда: `composer maps` (из `www/mifrial`); сверка — `composer maps-check`.
Источник: `module.config.php`, `Interface/`, импорты модуля; планы — `doc-index.json`.
Карточка небольшая: открывать можно. Детали по планам — `show.php --module=Roleplay/Bestiary --zone=tr`.

- **Путь:** `modules/Roleplay/Bestiary`
- **Неймспейс:** `Mifrial\Roleplay\Bestiary`
- **Контейнер:** `Mifrial\Roleplay\Bestiary\Container\BestiaryContainer`
- **Локатор:** `Mifrial\Roleplay\Bestiary\Interface\Container\IBestiaryContainer`
- **Setup:** `Mifrial\Roleplay\Bestiary\Setup\BestiaryModuleSetup`
- **Канон:** не зафиксирован

## Порты

- `Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures`
- `Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryPacks`
- `Mifrial\Roleplay\Bestiary\Service\BestiaryEditor`
- `Mifrial\Roleplay\Bestiary\Service\BestiaryCopier`
- `Mifrial\Roleplay\Bestiary\Service\BestiaryCopyHttp`
- `Mifrial\Roleplay\Bestiary\Service\BestiaryHttpService`
- `Mifrial\Roleplay\Bestiary\Service\BestiaryPackHttp`
- `Mifrial\Roleplay\Bestiary\Service\BestiaryPackVariationHttp`
- `Mifrial\Roleplay\Bestiary\Service\BestiaryPackPickerHttp`
- `Mifrial\Roleplay\Bestiary\Action\CreateBestiaryCreatureAction`
- `Mifrial\Roleplay\Bestiary\Action\UpdateBestiaryCreatureAction`
- `Mifrial\Roleplay\Bestiary\Action\GetBestiaryCreatureAction`
- `Mifrial\Roleplay\Bestiary\Action\FindBestiaryCreaturePageAction`
- `Mifrial\Roleplay\Bestiary\Action\PublishBestiaryCreatureAction`
- `Mifrial\Roleplay\Bestiary\Action\CopyBestiaryCreatureAction`
- `Mifrial\Roleplay\Bestiary\Action\CreateBestiaryPackAction`
- `Mifrial\Roleplay\Bestiary\Action\UpdateBestiaryPackAction`
- `Mifrial\Roleplay\Bestiary\Action\SetBestiaryPackActiveAction`
- `Mifrial\Roleplay\Bestiary\Action\GetBestiaryPackAction`
- `Mifrial\Roleplay\Bestiary\Action\FindBestiaryPackPageAction`
- `Mifrial\Roleplay\Bestiary\Action\SaveBestiaryPackTreeAction`
- `Mifrial\Roleplay\Bestiary\Action\CreateBestiaryPackVariationAction`
- `Mifrial\Roleplay\Bestiary\Action\SetBestiaryPackVariationActiveAction`
- `Mifrial\Roleplay\Bestiary\Action\SetBestiaryPackCreatureAction`
- `Mifrial\Roleplay\Bestiary\Action\MoveBestiaryPackCreatureAction`
- `Mifrial\Roleplay\Bestiary\Action\RemoveBestiaryPackCreatureAction`
- `Mifrial\Roleplay\Bestiary\Action\FindBestiaryPackCreaturesAction`
- `Mifrial\Roleplay\Bestiary\Action\FindBestiaryVariationCandidatesAction`

## Маршруты

| Action | Handler | CSRF |
|---|---|---|
| `bestiary.create` | `CreateBestiaryCreatureAction` | да |
| `bestiary.update` | `UpdateBestiaryCreatureAction` | да |
| `bestiary.get` | `GetBestiaryCreatureAction` | да |
| `bestiary.findPage` | `FindBestiaryCreaturePageAction` | да |
| `bestiary.publish` | `PublishBestiaryCreatureAction` | да |
| `bestiary.copyTo` | `CopyBestiaryCreatureAction` | да |
| `bestiary.createPack` | `CreateBestiaryPackAction` | да |
| `bestiary.updatePack` | `UpdateBestiaryPackAction` | да |
| `bestiary.setPackActive` | `SetBestiaryPackActiveAction` | да |
| `bestiary.getPack` | `GetBestiaryPackAction` | да |
| `bestiary.findPackPage` | `FindBestiaryPackPageAction` | да |
| `bestiary.savePackTree` | `SaveBestiaryPackTreeAction` | да |
| `bestiary.createPackVariation` | `CreateBestiaryPackVariationAction` | да |
| `bestiary.setPackActiveVariation` | `SetBestiaryPackVariationActiveAction` | да |
| `bestiary.setPackCreature` | `SetBestiaryPackCreatureAction` | да |
| `bestiary.movePackCreature` | `MoveBestiaryPackCreatureAction` | да |
| `bestiary.removePackCreature` | `RemoveBestiaryPackCreatureAction` | да |
| `bestiary.findPackCreatures` | `FindBestiaryPackCreaturesAction` | да |
| `bestiary.findVariationCandidates` | `FindBestiaryVariationCandidatesAction` | да |

## Контракты `Interface/`

- `Interface/Container/IBestiaryContainer.php` — Публичный контейнер модуля Roleplay/Bestiary.
- `Interface/Service/IBestiaryCreatures.php` — Низкоуровневый порт хранения существ без прав и HTTP.
- `Interface/Service/IBestiaryGameScope.php` — Игровая область бестиария. Реализацию даёт Game (инверсия зависимостей).
- `Interface/Service/IBestiaryPacks.php` — Публичная поверхность паков для Game (B7). Только чтение.

## Зависимости

- **Зависит от:** [Core/Kernel](../Core/Kernel.md), [Core/SmartTable](../Core/SmartTable.md), [Core/User](../Core/User.md), [Roleplay/Character](Character.md), [Roleplay/Game](Game.md), [Roleplay/RuleSpace](RuleSpace.md)
- **От него зависят:** [Roleplay/Game](Game.md)

## События

—

## Планы и документы

нет

