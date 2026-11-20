<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

/**
 * Исход одной строки массового перевода: статус и причина, если не переведено.
 */
final class GameNpcTranslateOutcome
{
    public const TRANSLATED = 'translated';

    public const UNCHANGED = 'unchanged';

    public const CHANGED = 'changed';

    public const FOREIGN_SPACE = 'foreign_space';

    public const INVALID_SHEET = 'invalid_sheet';

    public const REPORT_PROBLEMS = 'report_problems';

    public const CONTENT_CHANGED = 'content_changed';

    public const CONFLICT = 'conflict';

    /**
     * Создаёт исход.
     *
     * @param string $status Один из statuses.
     * @param string $reason Код причины для changed.
     * @param array<int, string> $details Строки пояснения.
     *
     * @return void
     */
    public function __construct(
        private readonly string $status,
        private readonly string $reason = '',
        private readonly array $details = [],
    ) {
    }

    /**
     * Статус строки.
     *
     * @return string translated|unchanged|changed.
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Причина, по которой строка не переведена.
     *
     * @return string Код.
     */
    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * Пояснение причины.
     *
     * @return array<int, string> Строки.
     */
    public function getDetails(): array
    {
        return $this->details;
    }

    /**
     * Строка не переведена из-за изменений.
     *
     * @return bool true, если changed.
     */
    public function isChanged(): bool
    {
        return $this->status === self::CHANGED;
    }

    /**
     * Строка для списка пропущенных НПС попапа.
     *
     * @param GameNpcRecord $record Строка NPC.
     *
     * @return array<string, mixed> JSON.
     */
    public function toJson(GameNpcRecord $record): array
    {
        return [
            'npcId' => $record->getId(),
            'name' => $record->getName(),
            'reason' => $this->reason,
            'details' => $this->details,
        ];
    }
}
