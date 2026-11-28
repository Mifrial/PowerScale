<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Exception;

use Throwable;

/**
 * CAS игровой сцены: геометрия, состояние или фигура устарели.
 */
final class GameSceneConflictException extends GameException
{
    /**
     * Создаёт конфликт версий.
     *
     * @param int|null $currentGeometryVersion Текущая версия геометрии.
     * @param int|null $currentStateVersion Текущая версия состояния.
     * @param int|null $currentPieceVersion Текущая версия фигуры.
     * @param string $message Уточнение.
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(
        private readonly ?int $currentGeometryVersion,
        private readonly ?int $currentStateVersion,
        private readonly ?int $currentPieceVersion = null,
        string $message = 'Game scene version conflict',
        ?Throwable $previous = null,
    ) {
        parent::__construct('GAME_CONFLICT', $message, $previous);
    }

    /**
     * Версии в конверте ошибки.
     *
     * @return array<string, int> Только известные счётчики.
     */
    public function getErrorDetails(): array
    {
        $details = [];
        if ($this->currentGeometryVersion !== null) {
            $details['currentGeometryVersion'] = $this->currentGeometryVersion;
        }

        if ($this->currentStateVersion !== null) {
            $details['currentStateVersion'] = $this->currentStateVersion;
        }

        if ($this->currentPieceVersion !== null) {
            $details['currentPieceVersion'] = $this->currentPieceVersion;
        }

        return $details;
    }
}
