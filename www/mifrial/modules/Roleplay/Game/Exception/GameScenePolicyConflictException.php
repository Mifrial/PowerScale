<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Exception;

use Throwable;

/**
 * Фигуры мешают включить проверяемую сцену.
 */
final class GameScenePolicyConflictException extends GameException
{
    /**
     * Создаёт отказ с конфликтами.
     *
     * @param array<int, array<string, mixed>> $conflicts Список конфликтов.
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(
        private readonly array $conflicts,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            'GAME_SCENE_POLICY_CONFLICT',
            'Game scene has placement conflicts',
            $previous,
        );
    }

    /**
     * Список конфликтов в конверте ошибки.
     *
     * @return array<string, mixed> Поля.
     */
    public function getErrorDetails(): array
    {
        return ['conflicts' => $this->conflicts];
    }
}
