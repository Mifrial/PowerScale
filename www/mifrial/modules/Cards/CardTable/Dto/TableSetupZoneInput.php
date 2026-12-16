<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

/**
 * Разобранный ручной стартовый выбор одной зоны.
 */
final class TableSetupZoneInput
{
    /**
     * Создаёт выбор зоны.
     *
     * @param string $zoneCode Код зоны.
     * @param array<int, int> $definitionIds Определения в порядке выбора.
     *
     * @return void
     */
    public function __construct(
        public readonly string $zoneCode,
        public readonly array $definitionIds,
    ) {
    }
}
