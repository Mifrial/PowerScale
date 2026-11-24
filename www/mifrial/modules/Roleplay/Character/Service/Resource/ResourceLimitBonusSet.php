<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Resource;

use Mifrial\Roleplay\Character\Dto\ResourceLimitBonus;
use Mifrial\Roleplay\Rule\Service\SourceDeltas;

/**
 * Схлопывание вкладов лимита ресурса по источнику.
 */
final class ResourceLimitBonusSet
{
    /**
     * От одного источника — сильнейший бонус и сильнейший штраф.
     *
     * @param array<int, ResourceLimitBonus> $bonuses Вклады.
     *
     * @return array<int, ResourceLimitBonus> Схлопнутые вклады.
     */
    public static function collapse(array $bonuses): array
    {
        $entries = [];
        foreach ($bonuses as $bonus) {
            $entries[] = [
                'source' => $bonus->getSourceRuleCode(),
                'delta' => $bonus->getDelta(),
            ];
        }

        $result = [];
        foreach (SourceDeltas::collapse($entries) as $entry) {
            $result[] = new ResourceLimitBonus($entry['source'], $entry['delta']);
        }

        return $result;
    }
}
