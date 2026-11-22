<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Exception;

use Throwable;

/**
 * Существа нет.
 */
final class BestiaryNotFoundException extends BestiaryException
{
    /**
     * Создаёт ошибку отсутствия.
     *
     * @param string $message Уточнение.
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(
        string $message = 'Creature was not found',
        ?Throwable $previous = null,
    ) {
        parent::__construct('BESTIARY_NOT_FOUND', $message, $previous);
    }
}
