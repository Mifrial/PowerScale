<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

/**
 * Конфликт фигуры, мешающий включить проверяемую сцену.
 */
final class GameScenePolicyConflict
{
    /**
     * Создаёт конфликт.
     *
     * @param int $pieceId Фигура.
     * @param string $label Подпись фигуры.
     * @param string $code Код причины.
     * @param int $x Координата.
     * @param int $y Координата.
     *
     * @return void
     */
    public function __construct(
        private readonly int $pieceId,
        private readonly string $label,
        private readonly string $code,
        private readonly int $x,
        private readonly int $y,
    ) {
    }

    /**
     * JSON конфликта.
     *
     * @return array<string, mixed> Поля.
     */
    public function toArray(): array
    {
        return [
            'pieceId' => $this->pieceId,
            'label' => $this->label,
            'code' => $this->code,
            'x' => $this->x,
            'y' => $this->y,
        ];
    }
}
