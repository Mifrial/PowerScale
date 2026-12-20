# Cards/CardTable

**СГЕНЕРИРОВАНО.** Не редактировать вручную.
Команда: `composer maps` (из `www/mifrial`); сверка — `composer maps-check`.
Источник: `module.config.php`, `Interface/`, импорты модуля; планы — `doc-index.json`.
Карточка небольшая: открывать можно. Детали по планам — `show.php --module=Cards/CardTable --zone=tr`.

- **Путь:** `modules/Cards/CardTable`
- **Неймспейс:** `Mifrial\Cards\CardTable`
- **Контейнер:** `Mifrial\Cards\CardTable\Container\CardTableContainer`
- **Локатор:** `Mifrial\Cards\CardTable\Interface\Container\ICardTableContainer`
- **Setup:** `Mifrial\Cards\CardTable\Setup\CardTableModuleSetup`
- **Канон:** не зафиксирован

## Порты

- `Mifrial\Cards\CardTable\Interface\Service\ICardTables`
- `Mifrial\Cards\CardTable\Interface\Service\ICardTableSeats`
- `Mifrial\Cards\CardTable\Interface\Service\ICardTableCommands`
- `Mifrial\Cards\CardTable\Service\CardTableHttpService`
- `Mifrial\Cards\CardTable\Action\FindCardTablePageAction`
- `Mifrial\Cards\CardTable\Action\GetCardTableAction`
- `Mifrial\Cards\CardTable\Action\CreateCardTableAction`
- `Mifrial\Cards\CardTable\Action\UpdateCardTableAction`
- `Mifrial\Cards\CardTable\Action\DeleteCardTableAction`
- `Mifrial\Cards\CardTable\Action\JoinCardTableAction`
- `Mifrial\Cards\CardTable\Action\LeaveCardTableAction`
- `Mifrial\Cards\CardTable\Action\AddCardTableSeatAction`
- `Mifrial\Cards\CardTable\Action\RemoveCardTableSeatAction`
- `Mifrial\Cards\CardTable\Action\SetCardTableReservationAction`
- `Mifrial\Cards\CardTable\Action\SetCardTableSeatDeckAction`
- `Mifrial\Cards\CardTable\Action\SetCardTableSeatSetupAction`
- `Mifrial\Cards\CardTable\Action\SetCardTableTableSetupAction`
- `Mifrial\Cards\CardTable\Action\StartCardTableAction`
- `Mifrial\Cards\CardTable\Action\FinishCardTableAction`
- `Mifrial\Cards\CardTable\Action\ShuffleCardTableDeckAction`
- `Mifrial\Cards\CardTable\Action\MoveCardTableCardAction`
- `Mifrial\Cards\CardTable\Action\DrawCardTableTopAction`
- `Mifrial\Cards\CardTable\Action\RotateCardTableCardAction`
- `Mifrial\Cards\CardTable\Action\FlipCardTableCardAction`
- `Mifrial\Cards\CardTable\Action\TransferCardTableCardAction`
- `Mifrial\Cards\CardTable\Action\DealCardTableSharedAction`
- `Mifrial\Cards\CardTable\Action\SetCardTableTurnAction`
- `Mifrial\Cards\CardTable\Interface\Service\ICardTableCounters`
- `Mifrial\Cards\CardTable\Interface\Service\ICardTableOverrides`
- `Mifrial\Cards\CardTable\Interface\Service\ICardTableLinks`
- `Mifrial\Cards\CardTable\Interface\Service\ICardTableOffers`
- `Mifrial\Cards\CardTable\Interface\Service\ICardTableTokens`
- `Mifrial\Cards\CardTable\Interface\Service\ICardTableStack`
- `Mifrial\Cards\CardTable\Interface\Service\ICardTableBulk`
- `Mifrial\Cards\CardTable\Interface\Service\ICardTableProgress`
- `Mifrial\Cards\CardTable\Service\CardTableToolsHttpService`
- `Mifrial\Cards\CardTable\Service\CardTableTokensHttpService`
- `Mifrial\Cards\CardTable\Service\CardTableFlowHttpService`
- `Mifrial\Cards\CardTable\Action\SetCardTableCounterAction`
- `Mifrial\Cards\CardTable\Action\AdjustCardTableCounterAction`
- `Mifrial\Cards\CardTable\Action\RemoveCardTableCounterAction`
- `Mifrial\Cards\CardTable\Action\SetCardTableOverrideAction`
- `Mifrial\Cards\CardTable\Action\RemoveCardTableOverrideAction`
- `Mifrial\Cards\CardTable\Action\LinkCardTableCardsAction`
- `Mifrial\Cards\CardTable\Action\UnlinkCardTableCardsAction`
- `Mifrial\Cards\CardTable\Action\ShowCardTableHandAction`
- `Mifrial\Cards\CardTable\Action\ClaimCardTableOfferAction`
- `Mifrial\Cards\CardTable\Action\ResolveCardTableOfferClaimAction`
- `Mifrial\Cards\CardTable\Action\CancelCardTableOfferAction`
- `Mifrial\Cards\CardTable\Action\CancelCardTableOffersAction`
- `Mifrial\Cards\CardTable\Action\CreateCardTableTokenAction`
- `Mifrial\Cards\CardTable\Action\DeleteCardTableTokenAction`
- `Mifrial\Cards\CardTable\Action\ConvertCardTableTokenAction`
- `Mifrial\Cards\CardTable\Action\PushCardTableStackAction`
- `Mifrial\Cards\CardTable\Action\PopCardTableStackAction`
- `Mifrial\Cards\CardTable\Action\StackToGraveyardAction`
- `Mifrial\Cards\CardTable\Action\UntapCardTableMineAction`
- `Mifrial\Cards\CardTable\Action\ResetCardTableHandAction`
- `Mifrial\Cards\CardTable\Action\SetCardTableRoundAction`
- `Mifrial\Cards\CardTable\Action\SetCardTablePhaseAction`

## Маршруты

| Action | Handler | CSRF |
|---|---|---|
| `cardTable.findPage` | `FindCardTablePageAction` | да |
| `cardTable.get` | `GetCardTableAction` | да |
| `cardTable.create` | `CreateCardTableAction` | да |
| `cardTable.update` | `UpdateCardTableAction` | да |
| `cardTable.delete` | `DeleteCardTableAction` | да |
| `cardTable.join` | `JoinCardTableAction` | да |
| `cardTable.leave` | `LeaveCardTableAction` | да |
| `cardTable.addSeat` | `AddCardTableSeatAction` | да |
| `cardTable.removeSeat` | `RemoveCardTableSeatAction` | да |
| `cardTable.setReservation` | `SetCardTableReservationAction` | да |
| `cardTable.setSeatDeck` | `SetCardTableSeatDeckAction` | да |
| `cardTable.setSeatSetup` | `SetCardTableSeatSetupAction` | да |
| `cardTable.setTableSetup` | `SetCardTableTableSetupAction` | да |
| `cardTable.start` | `StartCardTableAction` | да |
| `cardTable.finish` | `FinishCardTableAction` | да |
| `cardTable.shuffleDeck` | `ShuffleCardTableDeckAction` | да |
| `cardTable.moveCard` | `MoveCardTableCardAction` | да |
| `cardTable.drawTop` | `DrawCardTableTopAction` | да |
| `cardTable.rotateCard` | `RotateCardTableCardAction` | да |
| `cardTable.flipCard` | `FlipCardTableCardAction` | да |
| `cardTable.transferCard` | `TransferCardTableCardAction` | да |
| `cardTable.dealFromSharedDeck` | `DealCardTableSharedAction` | да |
| `cardTable.setTurn` | `SetCardTableTurnAction` | да |
| `cardTable.setCounter` | `SetCardTableCounterAction` | да |
| `cardTable.adjustCounter` | `AdjustCardTableCounterAction` | да |
| `cardTable.removeCounter` | `RemoveCardTableCounterAction` | да |
| `cardTable.setOverride` | `SetCardTableOverrideAction` | да |
| `cardTable.removeOverride` | `RemoveCardTableOverrideAction` | да |
| `cardTable.linkCard` | `LinkCardTableCardsAction` | да |
| `cardTable.unlinkCard` | `UnlinkCardTableCardsAction` | да |
| `cardTable.showHand` | `ShowCardTableHandAction` | да |
| `cardTable.claimOffer` | `ClaimCardTableOfferAction` | да |
| `cardTable.resolveOfferClaim` | `ResolveCardTableOfferClaimAction` | да |
| `cardTable.cancelOffer` | `CancelCardTableOfferAction` | да |
| `cardTable.cancelOffers` | `CancelCardTableOffersAction` | да |
| `cardTable.createToken` | `CreateCardTableTokenAction` | да |
| `cardTable.deleteToken` | `DeleteCardTableTokenAction` | да |
| `cardTable.convertToken` | `ConvertCardTableTokenAction` | да |
| `cardTable.pushToStack` | `PushCardTableStackAction` | да |
| `cardTable.popFromStack` | `PopCardTableStackAction` | да |
| `cardTable.stackToGraveyard` | `StackToGraveyardAction` | да |
| `cardTable.untapMine` | `UntapCardTableMineAction` | да |
| `cardTable.resetHand` | `ResetCardTableHandAction` | да |
| `cardTable.setRound` | `SetCardTableRoundAction` | да |
| `cardTable.setPhase` | `SetCardTablePhaseAction` | да |

## Контракты `Interface/`

- `Interface/Container/ICardTableContainer.php` — Публичный контейнер модуля Cards/CardTable.
- `Interface/Service/ICardTableBulk.php` — Порт массовых атомарных команд стола.
- `Interface/Service/ICardTableCommands.php` — Публичный порт базовых игровых команд стола.
- `Interface/Service/ICardTableCounters.php` — Порт счётчиков на карту, стул, зону или стол.
- `Interface/Service/ICardTableDelivery.php` — Публичный контракт доставки изменений стола: вход, хвост и проверка доступа.
- `Interface/Service/ICardTableLinks.php` — Порт связей карт attach/embed.
- `Interface/Service/ICardTableOffers.php` — Публичный порт показа карт из руки и заявок на них.
- `Interface/Service/ICardTableOverrides.php` — Порт оверрайдов полей экземпляра карты.
- `Interface/Service/ICardTableProgress.php` — Порт раунда и подписи фазы стола.
- `Interface/Service/ICardTableSeats.php` — Публичный порт стульев, резервов, дек и сетапа стола.
- `Interface/Service/ICardTableStack.php` — Порт LIFO-стека без авторазрешения.
- `Interface/Service/ICardTableSyncClock.php` — Время, пауза и обрыв для цикла SSE-потока стола.
- `Interface/Service/ICardTableTokens.php` — Порт фишек и копий экземпляров.
- `Interface/Service/ICardTables.php` — Публичный порт жизненного цикла карточных столов.

## Зависимости

- **Зависит от:** [Cards/Card](Card.md), [Cards/CardDeck](CardDeck.md), [Cards/CardSet](CardSet.md), [Core/File](../Core/File.md), [Core/Kernel](../Core/Kernel.md), [Core/SmartTable](../Core/SmartTable.md), [Core/User](../Core/User.md), [Messages/Chat](../Messages/Chat.md)
- **От него зависят:** —

## События

—

## Планы и документы

нет

