<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

/**
 * Доменные метаданные выполненной команды стола для будущего журнала.
 */
final class CardTableCommandMeta
{
    /**
     * Создаёт метаданные.
     *
     * @param string $action Код действия.
     * @param int $tableId Стол.
     * @param int $actorUserId Актор.
     * @param int $version Версия после коммита.
     * @param string $visibility Видимость: public|private.
     * @param int $affectedCount Число затронутых сущностей.
     * @param int|null $cardId Публичная карта.
     * @param string|null $cardName Имя определения публичной карты.
     * @param array<string, mixed> $details Проверенные скалярные факты команды.
     * @param int|null $relatedCardId Публичная парная карта связи.
     * @param string|null $relatedCardName Имя парной карты связи.
     *
     * @return void
     */
    public function __construct(
        private readonly string $action,
        private readonly int $tableId,
        private readonly int $actorUserId,
        private readonly int $version,
        private readonly string $visibility,
        private readonly int $affectedCount,
        private readonly ?int $cardId,
        private readonly ?string $cardName,
        private readonly array $details = [],
        private readonly ?int $relatedCardId = null,
        private readonly ?string $relatedCardName = null,
    ) {
    }

    /**
     * Код действия.
     *
     * @return string Код.
     */
    public function getAction(): string
    {
        return $this->action;
    }

    /**
     * Стол.
     *
     * @return int Id стола.
     */
    public function getTableId(): int
    {
        return $this->tableId;
    }

    /**
     * Актор.
     *
     * @return int Id учётки.
     */
    public function getActorUserId(): int
    {
        return $this->actorUserId;
    }

    /**
     * Версия после коммита.
     *
     * @return int Версия.
     */
    public function getVersion(): int
    {
        return $this->version;
    }

    /**
     * Видимость записи.
     *
     * @return string public|private.
     */
    public function getVisibility(): string
    {
        return $this->visibility;
    }

    /**
     * Число затронутых сущностей.
     *
     * @return int Число.
     */
    public function getAffectedCount(): int
    {
        return $this->affectedCount;
    }

    /**
     * Публичная карта.
     *
     * @return int|null Id экземпляра.
     */
    public function getCardId(): ?int
    {
        return $this->cardId;
    }

    /**
     * Имя определения публичной карты.
     *
     * @return string|null Имя.
     */
    public function getCardName(): ?string
    {
        return $this->cardName;
    }

    /**
     * Проверенные скалярные факты команды.
     *
     * @return array<string, mixed> Детали.
     */
    public function getDetails(): array
    {
        return $this->details;
    }

    /**
     * Публичная парная карта связи.
     *
     * @return int|null Id экземпляра.
     */
    public function getRelatedCardId(): ?int
    {
        return $this->relatedCardId;
    }

    /**
     * Имя определения публичной парной карты связи.
     *
     * @return string|null Имя.
     */
    public function getRelatedCardName(): ?string
    {
        return $this->relatedCardName;
    }
}
