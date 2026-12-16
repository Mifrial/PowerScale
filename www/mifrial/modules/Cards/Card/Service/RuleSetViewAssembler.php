<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Dto\RuleSetRecord;

/**
 * Собирает JSON-вид системы правил.
 */
final class RuleSetViewAssembler
{
    /**
     * Собирает JSON системы правил.
     *
     * @param RuleSetRecord $ruleSetRecord Запись.
     *
     * @return array<string, mixed> JSON-вид.
     */
    public function assemble(RuleSetRecord $ruleSetRecord): array
    {
        return [
            'id' => $ruleSetRecord->getId(),
            'code' => $ruleSetRecord->getCode(),
            'active' => $ruleSetRecord->isActive(),
            'manifest' => $ruleSetRecord->getManifest()->toArray(),
        ];
    }
}
