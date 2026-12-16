<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Service;

use Mifrial\Cards\CardSet\Dto\CardSetRecord;

/**
 * Собирает JSON-вид набора карт.
 */
final class CardSetViewAssembler
{
    /**
     * Собирает JSON набора.
     *
     * @param CardSetRecord $record Запись.
     *
     * @return array<string, mixed> JSON.
     */
    public function assemble(CardSetRecord $record): array
    {
        return [
            'id' => $record->getId(),
            'ownerId' => $record->getOwnerId(),
            'ruleset' => $record->getRuleset(),
            'name' => $record->getName(),
            'active' => $record->isActive(),
            'createdAt' => $record->getCreatedAt()->toUnix(),
            'updatedAt' => $record->getUpdatedAt()->toUnix(),
        ];
    }
}
