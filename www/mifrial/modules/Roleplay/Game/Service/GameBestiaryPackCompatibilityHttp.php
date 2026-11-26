<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Game\Dto\Action\CheckBestiaryPackCompatibilityInput;

/**
 * HTTP-сценарий отчёта совместимости вариации пака и игры.
 */
final class GameBestiaryPackCompatibilityHttp
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard учёток.
     * @param GameBestiaryPackCompatibility $compatibility Отчёт.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly GameBestiaryPackCompatibility $compatibility,
    ) {
    }

    /**
     * Возвращает отчёт без записи в БД.
     *
     * @param CheckBestiaryPackCompatibilityInput $input JSON.
     *
     * @return array<string, mixed> Отчёт.
     *
     * @throws ActionException AUTH_REQUIRED, INVALID_PARAMS или GAME_NOT_FOUND.
     */
    public function check(CheckBestiaryPackCompatibilityInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $creatureIds = $input->creatureIds->isPresent() ? $input->creatureIds->getValue() : [];
        foreach ($creatureIds as $creatureId) {
            if (!is_int($creatureId)) {
                throw new ActionException('INVALID_PARAMS', 'Invalid parameter: creatureIds');
            }
        }

        return $this->compatibility->check(
            $input->gameId,
            $input->variationId,
            $actor,
            $creatureIds,
        )->toArray();
    }
}
