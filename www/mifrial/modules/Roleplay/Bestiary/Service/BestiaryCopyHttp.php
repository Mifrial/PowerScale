<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Bestiary\Dto\Action\CopyBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryConflict;

/**
 * HTTP-сценарий переноса существа между играми и ревизиями.
 */
final class BestiaryCopyHttp
{
    /**
     * Собирает сценарий.
     *
     * @param IUserAccess $userAccess Guard учёток.
     * @param BestiaryCopier $copier Перенос.
     * @param BestiaryViewAssembler $viewAssembler JSON-вид.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly BestiaryCopier $copier,
        private readonly BestiaryViewAssembler $viewAssembler,
    ) {
    }

    /**
     * Переносит существо, возвращая копию или conflicts.
     *
     * @param CopyBestiaryCreatureInput $input JSON.
     *
     * @return array<string, mixed> creature, conflicts, choices.
     *
     * @throws ActionException Если актора нет, вход или права недопустимы.
     */
    public function copyTo(CopyBestiaryCreatureInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $result = $this->copier->copyTo(
            $input->creatureId,
            $input->targetScope,
            $actor,
            $input->gameId->isPresent() ? $input->gameId->getValue() : null,
            $input->targetSpaceId->isPresent() ? $input->targetSpaceId->getValue() : null,
            $input->targetRevision->isPresent() ? $input->targetRevision->getValue() : null,
            $input->choices->isPresent() ? $input->choices->getValue() : null,
        );

        return [
            'creature' => $result->creature === null
                ? null
                : $this->viewAssembler->assemble($result->creature),
            'conflicts' => array_map(
                static fn (BestiaryConflict $conflict): array => $conflict->toArray(),
                $result->conflicts,
            ),
            'choices' => $result->choices,
        ];
    }
}
