<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Exception;

use Throwable;

/**
 * Нет доступа к существу или области бестиария.
 */
final class BestiaryDeniedException extends BestiaryException
{
    /**
     * Создаёт ошибку доступа.
     *
     * @param string $message Уточнение.
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(
        string $message = 'Bestiary access is denied',
        ?Throwable $previous = null,
    ) {
        parent::__construct('BESTIARY_DENIED', $message, $previous);
    }
}
