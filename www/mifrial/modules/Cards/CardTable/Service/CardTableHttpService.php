<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\Card\Constant\CardPermissionKeys;
use Mifrial\Cards\CardTable\Dto\Action\AddCardTableSeatInput;
use Mifrial\Cards\CardTable\Dto\Action\CreateCardTableInput;
use Mifrial\Cards\CardTable\Dto\Action\DealCardTableSharedInput;
use Mifrial\Cards\CardTable\Dto\Action\DeleteCardTableInput;
use Mifrial\Cards\CardTable\Dto\Action\DrawCardTableTopInput;
use Mifrial\Cards\CardTable\Dto\Action\FindCardTablePageInput;
use Mifrial\Cards\CardTable\Dto\Action\FinishCardTableInput;
use Mifrial\Cards\CardTable\Dto\Action\FlipCardTableCardInput;
use Mifrial\Cards\CardTable\Dto\Action\GetCardTableInput;
use Mifrial\Cards\CardTable\Dto\Action\JoinCardTableInput;
use Mifrial\Cards\CardTable\Dto\Action\LeaveCardTableInput;
use Mifrial\Cards\CardTable\Dto\Action\MoveCardTableCardInput;
use Mifrial\Cards\CardTable\Dto\Action\RemoveCardTableSeatInput;
use Mifrial\Cards\CardTable\Dto\Action\RotateCardTableCardInput;
use Mifrial\Cards\CardTable\Dto\Action\SetCardTableReservationInput;
use Mifrial\Cards\CardTable\Dto\Action\SetCardTableSeatDeckInput;
use Mifrial\Cards\CardTable\Dto\Action\SetCardTableSeatSetupInput;
use Mifrial\Cards\CardTable\Dto\Action\SetCardTableTableSetupInput;
use Mifrial\Cards\CardTable\Dto\Action\SetCardTableTurnInput;
use Mifrial\Cards\CardTable\Dto\Action\ShuffleCardTableDeckInput;
use Mifrial\Cards\CardTable\Dto\Action\ShuffleCardTableDeckInput as ShuffleInput;
use Mifrial\Cards\CardTable\Dto\Action\StartCardTableInput;
use Mifrial\Cards\CardTable\Dto\Action\TransferCardTableCardInput;
use Mifrial\Cards\CardTable\Dto\Action\UpdateCardTableInput;
use Mifrial\Cards\CardTable\Dto\CardTableNew;
use Mifrial\Cards\CardTable\Dto\CardTableQuery;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableCommands;
use Mifrial\Cards\CardTable\Interface\Service\ICardTables;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableSeats;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * HTTP-сценарии карточного стола.
 */
final class CardTableHttpService
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard.
     * @param ICardTables $tables Жизненный цикл.
     * @param ICardTableSeats $seats Стулья и сетап.
     * @param ICardTableCommands $commands Команды.
     * @param CardTableHttpResponder $responder Пост-обработка HTTP.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly ICardTables $tables,
        private readonly ICardTableSeats $seats,
        private readonly ICardTableCommands $commands,
        private readonly CardTableHttpResponder $responder,
    ) {
    }

    /**
     * Страница столов.
     *
     * @param FindCardTablePageInput $input JSON.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int} Страница.
     */
    public function findPage(FindCardTablePageInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $page = $this->tables->findPage(
            $actor,
            new CardTableQuery($input->includeFinished, $input->limit, $input->offset),
        );
        $items = [];
        foreach ($page->getItems() as $summary) {
            $items[] = $summary->toArray();
        }

        return ['items' => $items, 'total' => $page->getTotal()];
    }

    /**
     * Чтение стола.
     *
     * @param GetCardTableInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function get(GetCardTableInput $input): array
    {
        return $this->responder->get($this->userAccess->requireActor(), $input->id);
    }

    /**
     * Создание стола.
     *
     * @param CreateCardTableInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function create(CreateCardTableInput $input): array
    {
        $actor = $this->userAccess->requireKey(CardPermissionKeys::TABLE_CREATE);
        $new = CardTableNew::fromNormalized([
            'ruleset' => $input->ruleset,
            'mode' => $input->mode,
            'name' => $input->name,
            'seats' => $input->seats,
        ]);
        $tableId = $this->tables->createTable($actor, $new);

        return $this->responder->afterCreate($actor, $tableId);
    }

    /**
     * Переименование стола.
     *
     * @param UpdateCardTableInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function update(UpdateCardTableInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->tables->updateTable($actor, $input->id, $input->name, $input->expectedVersion);

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Удаление стола.
     *
     * @param DeleteCardTableInput $input JSON.
     *
     * @return null Успех.
     */
    public function delete(DeleteCardTableInput $input): null
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->tables->deleteTable($actor, $input->id, $input->expectedVersion);

        return $this->responder->afterDelete($meta);
    }

    /**
     * Вход за стол.
     *
     * @param JoinCardTableInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function join(JoinCardTableInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->tables->joinTable($actor, $input->id, $input->seatId, $input->expectedVersion);

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Выход из-за стола.
     *
     * @param LeaveCardTableInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function leave(LeaveCardTableInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->tables->leaveTable($actor, $input->id, $input->expectedVersion);

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Добавление стула.
     *
     * @param AddCardTableSeatInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function addSeat(AddCardTableSeatInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->seats->addSeat(
            $actor,
            $input->id,
            $input->position,
            $input->reservedUserId,
            $input->expectedVersion,
        );

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Удаление стула.
     *
     * @param RemoveCardTableSeatInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function removeSeat(RemoveCardTableSeatInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->seats->removeSeat($actor, $input->id, $input->seatId, $input->expectedVersion);

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Резерв стула.
     *
     * @param SetCardTableReservationInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function setReservation(SetCardTableReservationInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->seats->setReservation(
            $actor,
            $input->id,
            $input->seatId,
            $input->reservedUserId,
            $input->expectedVersion,
        );

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Дека стула.
     *
     * @param SetCardTableSeatDeckInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function setSeatDeck(SetCardTableSeatDeckInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->seats->setSeatDeck($actor, $input->id, $input->seatId, $input->deckId, $input->expectedVersion);

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Сетап стула.
     *
     * @param SetCardTableSeatSetupInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function setSeatSetup(SetCardTableSeatSetupInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->seats->setSeatSetup($actor, $input->id, $input->seatId, $input->zones, $input->expectedVersion);

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Табличный сетап.
     *
     * @param SetCardTableTableSetupInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function setTableSetup(SetCardTableTableSetupInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->seats->setTableSetup($actor, $input->id, $input->zones, $input->expectedVersion);

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Старт стола.
     *
     * @param StartCardTableInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function start(StartCardTableInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->tables->startTable($actor, $input->id, $input->expectedVersion);

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Завершение стола.
     *
     * @param FinishCardTableInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function finish(FinishCardTableInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->tables->finishTable($actor, $input->id, $input->expectedVersion);

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Перемешивание колоды.
     *
     * @param ShuffleCardTableDeckInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function shuffleDeck(ShuffleInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->commands->shuffleDeck($actor, $input->id, $input->zoneId, $input->expectedVersion);

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Перемещение карты.
     *
     * @param MoveCardTableCardInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function moveCard(MoveCardTableCardInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->commands->moveCard(
            $actor,
            $input->id,
            $input->cardId,
            $input->targetZoneId,
            $input->targetPosition,
            $input->expectedVersion,
        );

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Добор верха колоды.
     *
     * @param DrawCardTableTopInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function drawTop(DrawCardTableTopInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->commands->drawTop(
            $actor,
            $input->id,
            $input->deckZoneId,
            $input->handZoneId,
            $input->expectedVersion,
        );

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Поворот карты.
     *
     * @param RotateCardTableCardInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function rotateCard(RotateCardTableCardInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->commands->rotateCard(
            $actor,
            $input->id,
            $input->cardId,
            $input->rotated,
            $input->expectedVersion,
        );

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Переворот карты.
     *
     * @param FlipCardTableCardInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function flipCard(FlipCardTableCardInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->commands->flipCard($actor, $input->id, $input->cardId, $input->faceUp, $input->expectedVersion);

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Передача карты.
     *
     * @param TransferCardTableCardInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function transferCard(TransferCardTableCardInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->commands->transferCard(
            $actor,
            $input->id,
            $input->cardId,
            $input->targetZoneId,
            $input->expectedVersion,
        );

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Раздача из общей колоды.
     *
     * @param DealCardTableSharedInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function dealFromSharedDeck(DealCardTableSharedInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->commands->dealFromSharedDeck(
            $actor,
            $input->id,
            $input->deckZoneId,
            $input->targetZoneId,
            $input->expectedVersion,
        );

        return $this->responder->afterCommand($actor, $meta);
    }

    /**
     * Маркер хода.
     *
     * @param SetCardTableTurnInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function setTurn(SetCardTableTurnInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->commands->setTurn($actor, $input->id, $input->targetSeatId, $input->expectedVersion);

        return $this->responder->afterCommand($actor, $meta);
    }
}
