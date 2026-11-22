<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackRecord;
use Mifrial\Roleplay\Bestiary\Enum\BestiaryScope;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryDeniedException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * Права на пак: чтение и запись в personal/shared.
 */
final class BestiaryPackAccess
{
    /**
     * Чтение пака: личный — только владелец, общий — все.
     *
     * @param BestiaryPackRecord $pack Пак.
     * @param RequestActor $actor Актор.
     *
     * @return void
     *
     * @throws BestiaryDeniedException Если чтение запрещено.
     */
    public function assertCanRead(BestiaryPackRecord $pack, RequestActor $actor): void
    {
        if ($this->scope($pack) === BestiaryScope::Personal && $pack->getOwnerId() !== $actor->getUserId()) {
            throw new BestiaryDeniedException('Only the owner can read this pack');
        }
    }

    /**
     * Запись в пак: личный — владелец, общий — bypass.
     *
     * @param BestiaryPackRecord $pack Пак.
     * @param RequestActor $actor Актор.
     *
     * @return void
     *
     * @throws BestiaryDeniedException Если запись запрещена.
     */
    public function assertCanWrite(BestiaryPackRecord $pack, RequestActor $actor): void
    {
        if (!$this->canWrite($pack, $actor)) {
            throw new BestiaryDeniedException('Only the owner or a bypass actor can change this pack');
        }
    }

    /**
     * Есть ли право записи в пак.
     *
     * @param BestiaryPackRecord $pack Пак.
     * @param RequestActor $actor Актор.
     *
     * @return bool true, если есть.
     */
    public function canWrite(BestiaryPackRecord $pack, RequestActor $actor): bool
    {
        $scope = $this->scope($pack);
        if ($scope === BestiaryScope::Personal) {
            return $pack->getOwnerId() === $actor->getUserId();
        }

        return $actor->hasBypass();
    }

    /**
     * Создание пака в области.
     *
     * @param string $scope Scope.
     * @param RequestActor $actor Актор.
     *
     * @return void
     *
     * @throws BestiaryInvalidException Если область неподходит.
     * @throws BestiaryDeniedException Если нет права создавать shared.
     */
    public function assertCanCreate(string $scope, RequestActor $actor): void
    {
        $parsed = BestiaryScope::fromInput($scope);
        if ($parsed === BestiaryScope::Game) {
            throw new BestiaryInvalidException('Game packs are not supported');
        }

        if ($parsed === BestiaryScope::Shared && !$actor->hasBypass()) {
            throw new BestiaryDeniedException('Only a bypass actor can create shared packs');
        }
    }

    /**
     * Разбирает область пака.
     *
     * @param BestiaryPackRecord $pack Пак.
     *
     * @return BestiaryScope Область.
     *
     * @throws BestiaryInvalidException Если область битая.
     */
    private function scope(BestiaryPackRecord $pack): BestiaryScope
    {
        return BestiaryScope::fromInput($pack->getScope());
    }
}
