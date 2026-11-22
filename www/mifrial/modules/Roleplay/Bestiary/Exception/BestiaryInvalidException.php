<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Exception;

use Throwable;

/**
 * Поля существа, лист или границы запроса недопустимы.
 */
final class BestiaryInvalidException extends BestiaryException
{
    /**
     * Создаёт ошибку значений.
     *
     * @param string $message Уточнение.
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(
        string $message = 'Creature values are invalid',
        ?Throwable $previous = null,
    ) {
        parent::__construct('BESTIARY_INVALID', $message, $previous);
    }
}
