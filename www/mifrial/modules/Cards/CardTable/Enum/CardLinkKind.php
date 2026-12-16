<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Enum;

/**
 * Вид связи между двумя экземплярами карт.
 */
enum CardLinkKind: string
{
    case ATTACH = 'attach';
    case EMBED = 'embed';
}
