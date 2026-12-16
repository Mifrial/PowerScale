<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Service;

use Mifrial\Cards\CardRules\Dto\CardGuideSectionRecord;

/**
 * Собирает JSON-вид раздела справочника правил.
 */
final class CardGuideViewAssembler
{
    /**
     * Собирает JSON раздела.
     *
     * @param CardGuideSectionRecord $record Запись.
     *
     * @return array<string, mixed> JSON-вид.
     */
    public function assemble(CardGuideSectionRecord $record): array
    {
        return [
            'id' => $record->getId(),
            'ruleset' => $record->getRuleset(),
            'position' => $record->getPosition(),
            'title' => $record->getTitle(),
            'html' => $record->getHtml(),
            'active' => $record->isActive(),
        ];
    }
}
