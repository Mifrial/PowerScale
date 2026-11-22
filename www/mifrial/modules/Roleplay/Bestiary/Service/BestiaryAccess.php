<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Enum\BestiaryScope;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryDeniedException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryGameScope;

/**
 * Центральная проверка прав по области существа.
 */
final class BestiaryAccess
{
    /**
     * Создаёт проверку.
     *
     * @param IBestiaryGameScope $gameScope Игровая область (инверсия зависимостей).
     *
     * @return void
     */
    public function __construct(
        private readonly IBestiaryGameScope $gameScope,
    ) {
    }

    /**
     * Чтение существа. bypass не открывает чужую личную и игровую область.
     *
     * @param BestiaryCreatureRecord $record Существо.
     * @param RequestActor $actor Актор.
     * @param int|null $contextGameId Игра контекста вызова или null.
     *
     * @return void
     *
     * @throws BestiaryDeniedException Если чтение запрещено.
     */
    public function assertCanRead(
        BestiaryCreatureRecord $record,
        RequestActor $actor,
        ?int $contextGameId = null,
    ): void {
        $scope = BestiaryScope::fromInput($record->getScope());
        if ($scope === BestiaryScope::Personal) {
            $this->assertOwner($record, $actor);

            return;
        }

        if ($scope === BestiaryScope::Game) {
            $this->assertGameScope($record->getGameId(), $actor, $contextGameId, false);
        }
    }

    /**
     * Список игровых существ доступен ведущему даже после завершения игры.
     *
     * @param int $gameId Игра.
     * @param RequestActor $actor Актор.
     *
     * @return void
     *
     * @throws BestiaryDeniedException Если актор не ведущий.
     */
    public function assertGameReadable(int $gameId, RequestActor $actor): void
    {
        if (!$this->gameScope->isGameEditor($gameId, $actor->getUserId())) {
            throw new BestiaryDeniedException('Only a game editor can list game creatures');
        }
    }

    /**
     * Запись существа. Общая часть — только bypass, игровая — ведущий открытой игры.
     *
     * @param BestiaryCreatureRecord $record Существо.
     * @param RequestActor $actor Актор.
     *
     * @return void
     *
     * @throws BestiaryDeniedException Если запись запрещена.
     */
    public function assertCanWrite(BestiaryCreatureRecord $record, RequestActor $actor): void
    {
        $scope = BestiaryScope::fromInput($record->getScope());
        if ($scope === BestiaryScope::Personal) {
            $this->assertOwner($record, $actor);

            return;
        }

        if ($scope === BestiaryScope::Shared) {
            if (!$actor->hasBypass()) {
                throw new BestiaryDeniedException('Only a bypass actor can change shared creatures');
            }

            return;
        }

        $this->assertGameScope($record->getGameId(), $actor, null, true);
    }

    /**
     * Создание существа в области.
     *
     * @param BestiaryScope $scope Область.
     * @param RequestActor $actor Актор.
     * @param int|null $gameId Игра для игровой области.
     *
     * @return void
     *
     * @throws BestiaryDeniedException Если создание запрещено.
     */
    public function assertCanCreate(BestiaryScope $scope, RequestActor $actor, ?int $gameId): void
    {
        if ($scope === BestiaryScope::Shared && !$actor->hasBypass()) {
            throw new BestiaryDeniedException('Only a bypass actor can add shared creatures');
        }

        if ($scope === BestiaryScope::Game) {
            $this->assertGameScope($gameId, $actor, null, true);
        }
    }

    /**
     * Личная часть доступна только владельцу, без исключений для bypass.
     *
     * @param BestiaryCreatureRecord $record Существо.
     * @param RequestActor $actor Актор.
     *
     * @return void
     *
     * @throws BestiaryDeniedException Если актор не владелец.
     */
    private function assertOwner(BestiaryCreatureRecord $record, RequestActor $actor): void
    {
        if ($record->getOwnerId() !== $actor->getUserId()) {
            throw new BestiaryDeniedException('Personal creature is not accessible');
        }
    }

    /**
     * Игровая часть: ведущий, совпадение контекста и открытая игра для записи.
     *
     * @param int|null $gameId Игра существа.
     * @param RequestActor $actor Актор.
     * @param int|null $contextGameId Игра контекста вызова или null.
     * @param bool $requireOpen Требовать открытую игру.
     *
     * @return void
     *
     * @throws BestiaryDeniedException Если доступ запрещён.
     * @throws BestiaryInvalidException Если игры нет.
     */
    private function assertGameScope(
        ?int $gameId,
        RequestActor $actor,
        ?int $contextGameId,
        bool $requireOpen,
    ): void {
        if ($gameId === null) {
            throw new BestiaryInvalidException('Game is required for game scope');
        }

        if ($contextGameId !== null && $contextGameId !== $gameId) {
            throw new BestiaryDeniedException('Creature belongs to another game');
        }

        if (!$this->gameScope->isGameEditor($gameId, $actor->getUserId())) {
            throw new BestiaryDeniedException('Only a game editor can access game creatures');
        }

        if ($requireOpen && !$this->gameScope->isGameOpen($gameId)) {
            throw new BestiaryDeniedException('Game creatures are read-only after completion');
        }
    }
}
