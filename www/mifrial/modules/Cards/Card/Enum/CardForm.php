<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Enum;

/**
 * Форма карты: только изображение или типизированная карта по манифесту.
 */
enum CardForm: string
{
    case IMAGE = 'image';
    case TYPED = 'typed';
}
