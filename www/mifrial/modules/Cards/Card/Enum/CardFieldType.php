<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Enum;

/**
 * Допустимый тип поля карты в манифесте.
 */
enum CardFieldType: string
{
    case TEXT = 'text';
    case NUMBER = 'number';
    case TAGS = 'tags';
    case BOOL = 'bool';
    case IMAGE = 'image';
    case HTML = 'html';
    case TOKENS = 'tokens';
}
