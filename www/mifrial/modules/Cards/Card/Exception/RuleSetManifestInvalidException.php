<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Exception;

use Throwable;

/**
 * Манифест системы правил не соответствует схеме или хранится битым.
 */
final class RuleSetManifestInvalidException extends CardException
{
    /**
     * Создаёт ошибку недопустимого манифеста.
     *
     * @param string $message Уточнение.
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(
        string $message = 'Rule set manifest is invalid',
        ?Throwable $previous = null,
    ) {
        parent::__construct('CARD_MANIFEST_INVALID', $message, $previous);
    }
}
