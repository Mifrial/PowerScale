<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

/**
 * Набор разобранных ручных выборов зон для сохранения.
 */
final class TableSetupUpdate
{
    /**
     * Создаёт обновление сетапа.
     *
     * @param array<int, TableSetupZoneInput> $zones Выборы зон.
     *
     * @return void
     */
    public function __construct(
        public readonly array $zones,
    ) {
    }
}
