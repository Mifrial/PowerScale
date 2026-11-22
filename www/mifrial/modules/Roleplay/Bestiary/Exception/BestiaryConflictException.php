<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Exception;

use Throwable;

/**
 * CAS существа устарел: запись изменилась между чтением и записью.
 */
final class BestiaryConflictException extends BestiaryException
{
    /**
     * Создаёт ошибку конфликта версии.
     *
     * @param string $message Уточнение.
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(
        string $message = 'Creature was changed concurrently',
        ?Throwable $previous = null,
    ) {
        parent::__construct('BESTIARY_CONFLICT', $message, $previous);
    }
}
