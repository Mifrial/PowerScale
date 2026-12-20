# Cards/CardDeck

**СГЕНЕРИРОВАНО.** Не редактировать вручную.
Команда: `composer maps` (из `www/mifrial`); сверка — `composer maps-check`.
Источник: `module.config.php`, `Interface/`, импорты модуля; планы — `doc-index.json`.
Карточка небольшая: открывать можно. Детали по планам — `show.php --module=Cards/CardDeck --zone=tr`.

- **Путь:** `modules/Cards/CardDeck`
- **Неймспейс:** `Mifrial\Cards\CardDeck`
- **Контейнер:** `Mifrial\Cards\CardDeck\Container\CardDeckContainer`
- **Локатор:** `Mifrial\Cards\CardDeck\Interface\Container\ICardDeckContainer`
- **Setup:** `Mifrial\Cards\CardDeck\Setup\CardDeckModuleSetup`
- **Канон:** не зафиксирован

## Порты

- `Mifrial\Cards\CardDeck\Interface\Service\ICardDecks`
- `Mifrial\Cards\CardDeck\Service\CardDeckHttpService`
- `Mifrial\Cards\CardDeck\Action\FindCardDeckCandidatePageAction`
- `Mifrial\Cards\CardDeck\Action\FindCardDeckPageAction`
- `Mifrial\Cards\CardDeck\Action\GetCardDeckAction`
- `Mifrial\Cards\CardDeck\Action\CreateCardDeckAction`
- `Mifrial\Cards\CardDeck\Action\UpdateCardDeckAction`
- `Mifrial\Cards\CardDeck\Action\DeactivateCardDeckAction`
- `Mifrial\Cards\CardDeck\Action\UpdateCardDeckEntriesAction`

## Маршруты

| Action | Handler | CSRF |
|---|---|---|
| `cardDeck.findCandidates` | `FindCardDeckCandidatePageAction` | да |
| `cardDeck.findPage` | `FindCardDeckPageAction` | да |
| `cardDeck.get` | `GetCardDeckAction` | да |
| `cardDeck.create` | `CreateCardDeckAction` | да |
| `cardDeck.update` | `UpdateCardDeckAction` | да |
| `cardDeck.deactivate` | `DeactivateCardDeckAction` | да |
| `cardDeck.updateEntries` | `UpdateCardDeckEntriesAction` | да |

## Контракты `Interface/`

- `Interface/Container/ICardDeckContainer.php` — Публичный контейнер модуля Cards/CardDeck.
- `Interface/Service/ICardDecks.php` — Публичный порт колод карт.

## Зависимости

- **Зависит от:** [Cards/Card](Card.md), [Cards/CardSet](CardSet.md), [Core/Kernel](../Core/Kernel.md), [Core/SmartTable](../Core/SmartTable.md), [Core/User](../Core/User.md)
- **От него зависят:** [Cards/CardTable](CardTable.md)

## События

—

## Планы и документы

нет

