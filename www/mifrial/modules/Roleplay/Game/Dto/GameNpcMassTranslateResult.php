<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

/**
 * Итог одного батча массового перевода NPC.
 */
final class GameNpcMassTranslateResult
{
    /**
     * Создаёт итог батча.
     *
     * @param int $translated Переведено.
     * @param int $unchanged Не нуждались.
     * @param int $changed Были изменения.
     * @param int $total Всего NPC игры.
     * @param int $nextCursorNpcId Следующий курсор.
     * @param bool $done Батч был последним.
     * @param array<int, array<string, mixed>> $skipped Не переведённые строки с причиной.
     *
     * @return void
     */
    public function __construct(
        private readonly int $translated,
        private readonly int $unchanged,
        private readonly int $changed,
        private readonly int $total,
        private readonly int $nextCursorNpcId,
        private readonly bool $done,
        private readonly array $skipped = [],
    ) {
    }

    /**
     * Число прочитанных строк: сумма исходов.
     *
     * @return int Число.
     */
    public function getProcessed(): int
    {
        return $this->translated + $this->unchanged + $this->changed;
    }

    /**
     * Переведено.
     *
     * @return int Число.
     */
    public function getTranslated(): int
    {
        return $this->translated;
    }

    /**
     * Не нуждались.
     *
     * @return int Число.
     */
    public function getUnchanged(): int
    {
        return $this->unchanged;
    }

    /**
     * Были изменения и не переведены.
     *
     * @return int Число.
     */
    public function getChanged(): int
    {
        return $this->changed;
    }

    /**
     * Всего NPC игры.
     *
     * @return int Число.
     */
    public function getTotal(): int
    {
        return $this->total;
    }

    /**
     * Следующий курсор.
     *
     * @return int id последней прочитанной строки.
     */
    public function getNextCursorNpcId(): int
    {
        return $this->nextCursorNpcId;
    }

    /**
     * Последний ли батч.
     *
     * @return bool true, если строк было меньше лимита.
     */
    public function isDone(): bool
    {
        return $this->done;
    }

    /**
     * Не переведённые строки с причиной.
     *
     * @return array<int, array<string, mixed>> Строки.
     */
    public function getSkipped(): array
    {
        return $this->skipped;
    }

    /**
     * JSON контракта game.translateNpcs.
     *
     * @return array<string, mixed> Тело ответа.
     */
    public function toJson(): array
    {
        return [
            'processed' => $this->getProcessed(),
            'translated' => $this->translated,
            'unchanged' => $this->unchanged,
            'changed' => $this->changed,
            'total' => $this->total,
            'nextCursorNpcId' => $this->nextCursorNpcId,
            'done' => $this->done,
            'skipped' => $this->skipped,
        ];
    }
}
