<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Enum;

/**
 * Статус карточного стола.
 */
enum TableStatus: string
{
    case PREPARING = 'preparing';
    case RUNNING = 'running';
    case FINISHED = 'finished';
}
