<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardTable\Enum\TableStatus;
use Mifrial\Core\Kernel\Value\DateTime;

/**
 * Прочитанная строка карточного стола `card_table`.
 */
final class CardTableRecord
{
    /**
     * Создаёт запись стола.
     *
     * @param int $id Идентификатор.
     * @param int $hostId Хост.
     * @param string $ruleset Система правил.
     * @param string $mode Режим.
     * @param string $name Название.
     * @param TableStatus $status Статус.
     * @param int|null $chatId Чат.
     * @param int $version Версия.
     * @param int|null $turnSeatId Стул хода.
     * @param int $round Раунд.
     * @param string $phase Фаза.
     * @param bool $hotSeat Хот-сит режим.
     * @param DateTime $createdAt Создан.
     * @param DateTime $updatedAt Изменён.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $hostId,
        private readonly string $ruleset,
        private readonly string $mode,
        private readonly string $name,
        private readonly TableStatus $status,
        private readonly ?int $chatId,
        private readonly int $version,
        private readonly ?int $turnSeatId,
        private readonly int $round,
        private readonly string $phase,
        private readonly bool $hotSeat,
        private readonly DateTime $createdAt,
        private readonly DateTime $updatedAt,
    ) {
    }

    /**
     * Собирает запись из строки.
     *
     * @param array<string, mixed> $fields Поля строки.
     *
     * @return self Запись.
     *
     * @throws CardInvalidException Если строка битая.
     */
    public static function fromNormalized(array $fields): self
    {
        $statusValue = $fields['status'] ?? null;
        $status = is_string($statusValue) ? TableStatus::tryFrom($statusValue) : null;
        $id = $fields['id'] ?? null;
        $hostId = $fields['host_id'] ?? null;
        $ruleset = $fields['ruleset'] ?? null;
        $mode = $fields['mode'] ?? null;
        $name = $fields['name'] ?? null;
        $chatId = $fields['chat_id'] ?? null;
        $version = $fields['version'] ?? null;
        $turnSeatId = $fields['turn_seat_id'] ?? null;
        $round = $fields['round'] ?? null;
        $phase = $fields['phase'] ?? null;
        $hotSeat = $fields['hot_seat'] ?? null;
        $createdAt = $fields['created_at'] ?? null;
        $updatedAt = $fields['updated_at'] ?? null;
        if (
            !is_int($id) || !is_int($hostId) || !is_string($ruleset) || !is_string($mode)
            || !is_string($name) || !$status instanceof TableStatus
            || ($chatId !== null && !is_int($chatId)) || !is_int($version)
            || ($turnSeatId !== null && !is_int($turnSeatId)) || !is_int($round)
            || !is_string($phase) || !is_bool($hotSeat)
            || !$createdAt instanceof DateTime || !$updatedAt instanceof DateTime
        ) {
            throw new CardInvalidException('Card table row is invalid');
        }

        return new self(
            $id,
            $hostId,
            $ruleset,
            $mode,
            $name,
            $status,
            $chatId,
            $version,
            $turnSeatId,
            $round,
            $phase,
            $hotSeat,
            $createdAt,
            $updatedAt,
        );
    }

    /**
     * Id.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Хост.
     *
     * @return int Id учётки.
     */
    public function getHostId(): int
    {
        return $this->hostId;
    }

    /**
     * Система правил.
     *
     * @return string Код.
     */
    public function getRuleset(): string
    {
        return $this->ruleset;
    }

    /**
     * Режим.
     *
     * @return string Код.
     */
    public function getMode(): string
    {
        return $this->mode;
    }

    /**
     * Название.
     *
     * @return string Название.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Статус.
     *
     * @return TableStatus Статус.
     */
    public function getStatus(): TableStatus
    {
        return $this->status;
    }

    /**
     * Чат.
     *
     * @return int|null Id чата.
     */
    public function getChatId(): ?int
    {
        return $this->chatId;
    }

    /**
     * Версия.
     *
     * @return int Версия.
     */
    public function getVersion(): int
    {
        return $this->version;
    }

    /**
     * Стул хода.
     *
     * @return int|null Id стула.
     */
    public function getTurnSeatId(): ?int
    {
        return $this->turnSeatId;
    }

    /**
     * Раунд.
     *
     * @return int Раунд.
     */
    public function getRound(): int
    {
        return $this->round;
    }

    /**
     * Фаза.
     *
     * @return string Фаза.
     */
    public function getPhase(): string
    {
        return $this->phase;
    }

    /**
     * Хот-сит режим.
     *
     * @return bool Признак.
     */
    public function isHotSeat(): bool
    {
        return $this->hotSeat;
    }

    /**
     * Создан.
     *
     * @return DateTime Время.
     */
    public function getCreatedAt(): DateTime
    {
        return $this->createdAt;
    }

    /**
     * Изменён.
     *
     * @return DateTime Время.
     */
    public function getUpdatedAt(): DateTime
    {
        return $this->updatedAt;
    }
}
