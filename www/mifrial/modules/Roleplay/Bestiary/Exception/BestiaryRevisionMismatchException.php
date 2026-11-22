<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Exception;

/**
 * Вариация пака и игра (или существо и вариация) относятся к разным ревизиям правил.
 */
final class BestiaryRevisionMismatchException extends BestiaryException
{
    /**
     * Создаёт несовпадение ревизии.
     *
     * @param int $variationSpaceId Мир вариации.
     * @param int $variationRevision Ревизия вариации.
     * @param int $targetSpaceId Мир цели.
     * @param int $targetRevision Ревизия цели.
     * @param string $message Уточнение.
     *
     * @return void
     */
    public function __construct(
        private readonly int $variationSpaceId,
        private readonly int $variationRevision,
        private readonly int $targetSpaceId,
        private readonly int $targetRevision,
        string $message = 'Bestiary revision mismatch',
    ) {
        parent::__construct('BESTIARY_REVISION_MISMATCH', $message);
    }

    /**
     * {@inheritDoc}
     */
    public function getErrorDetails(): array
    {
        return [
            'variationSpaceId' => $this->variationSpaceId,
            'variationRevision' => $this->variationRevision,
            'gameSpaceId' => $this->targetSpaceId,
            'gameRevision' => $this->targetRevision,
        ];
    }
}
