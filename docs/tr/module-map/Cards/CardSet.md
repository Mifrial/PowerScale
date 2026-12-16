# Cards/CardSet

**СГЕНЕРИРОВАНО.** Не редактировать вручную.
Команда: `composer maps` (из `www/mifrial`); сверка — `composer maps-check`.
Источник: `module.config.php`, `Interface/`, импорты модуля; планы — `doc-index.json`.
Карточка небольшая: открывать можно. Детали по планам — `show.php --module=Cards/CardSet --zone=tr`.

- **Путь:** `modules/Cards/CardSet`
- **Неймспейс:** `Mifrial\Cards\CardSet`
- **Контейнер:** `Mifrial\Cards\CardSet\Container\CardSetContainer`
- **Локатор:** `Mifrial\Cards\CardSet\Interface\Container\ICardSetContainer`
- **Setup:** `Mifrial\Cards\CardSet\Setup\CardSetModuleSetup`
- **Канон:** не зафиксирован

## Порты

- `Mifrial\Cards\CardSet\Interface\Service\ICardSets`
- `Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions`
- `Mifrial\Cards\CardSet\Interface\Service\ICardDefinitionViews`
- `Mifrial\Cards\CardSet\Interface\Service\ICardPublicImages`
- `Mifrial\Cards\CardSet\Service\CardSetHttpService`
- `Mifrial\Cards\CardSet\Service\CardDefinitionHttpService`
- `Mifrial\Cards\CardSet\Action\FindCardSetPageAction`
- `Mifrial\Cards\CardSet\Action\GetCardSetAction`
- `Mifrial\Cards\CardSet\Action\CreateCardSetAction`
- `Mifrial\Cards\CardSet\Action\UpdateCardSetAction`
- `Mifrial\Cards\CardSet\Action\DeactivateCardSetAction`
- `Mifrial\Cards\CardSet\Action\FindCardPageAction`
- `Mifrial\Cards\CardSet\Action\GetCardAction`
- `Mifrial\Cards\CardSet\Action\CreateCardAction`
- `Mifrial\Cards\CardSet\Action\UpdateCardAction`
- `Mifrial\Cards\CardSet\Action\DeactivateCardAction`

## Маршруты

| Action | Handler | CSRF |
|---|---|---|
| `cardSet.findPage` | `FindCardSetPageAction` | да |
| `cardSet.get` | `GetCardSetAction` | да |
| `cardSet.create` | `CreateCardSetAction` | да |
| `cardSet.update` | `UpdateCardSetAction` | да |
| `cardSet.deactivate` | `DeactivateCardSetAction` | да |
| `card.findPage` | `FindCardPageAction` | да |
| `card.get` | `GetCardAction` | да |
| `card.create` | `CreateCardAction` | да |
| `card.update` | `UpdateCardAction` | да |
| `card.deactivate` | `DeactivateCardAction` | да |

## Контракты `Interface/`

- `Interface/Container/ICardSetContainer.php` — Публичный контейнер модуля Cards/CardSet.
- `Interface/Service/ICardDefinitionViews.php` — Публичный порт батчевых JSON-видов определений карт.
- `Interface/Service/ICardDefinitions.php` — Порт определений карт.
- `Interface/Service/ICardPublicImages.php` — Публичная отдача байтов картинок, привязанных к активным картам.
- `Interface/Service/ICardSets.php` — Порт наборов карт и их публичного чтения.

## Зависимости

- **Зависит от:** [Cards/Card](Card.md), [Core/File](../Core/File.md), [Core/Image](../Core/Image.md), [Core/Kernel](../Core/Kernel.md), [Core/SmartTable](../Core/SmartTable.md), [Core/User](../Core/User.md)
- **От него зависят:** [Cards/CardDeck](CardDeck.md), [Cards/CardTable](CardTable.md)

## События

—

## Планы и документы

нет

