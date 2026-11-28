<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameSceneChange;
use Mifrial\Roleplay\Game\Exception\GameBattleConflictException;
use Mifrial\Roleplay\Game\Repository\GameCommandRepository;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;

/**
 * Журнал и сигнал изменений игровой сцены.
 *
 * Пишет одну строку `game_command` с `source='scene'` и после неё шлёт
 * `GameDeliverySignal`. Саму мутацию сцены не выполняет: вызывающий сервис
 * уже записал фигуру, фазу или геометрию и передал готовый дескриптор.
 */
final class GameSceneMutator
{
    /**
     * Создаёт журнал.
     *
     * @param GameCommandRepository $commands Команды игры.
     * @param GameSessionRepository $sessions Сессии игры.
     * @param GameDeliverySignal $delivery Сигнал доставки.
     *
     * @return void
     */
    public function __construct(
        private readonly GameCommandRepository $commands,
        private readonly GameSessionRepository $sessions,
        private readonly GameDeliverySignal $delivery,
    ) {
    }

    /**
     * Записывает изменение сцены и шлёт его в outbox.
     *
     * При пустом ключе генерирует служебный: сцена меняется сервисом, а не
     * клиентской командой, и повтор того же ключа не нужен. Занятый ключ
     * считается повтором и второй строки не пишет.
     *
     * @param int $gameId Игра.
     * @param int|null $sessionId Сессия или null — взять текущую.
     * @param string|null $idempotencyKey Ключ клиента или null.
     * @param array<string, mixed> $body Тело команды.
     * @param GameSceneChange $change Изменение.
     *
     * @return void
     */
    public function announce(
        int $gameId,
        ?int $sessionId,
        ?string $idempotencyKey,
        array $body,
        GameSceneChange $change,
    ): void {
        $key = $idempotencyKey ?? $this->autoKey($gameId);
        if ($this->commands->findByKey($gameId, 'scene', $key) !== null) {
            return;
        }

        $session = $sessionId ?? $this->sessions->findSessionId($gameId);
        try {
            $commandId = $this->commands->add(
                $gameId,
                $session,
                'scene',
                $key,
                $body,
                ['scene' => $change->delivery()],
            );
        } catch (GameBattleConflictException) {
            return;
        }

        $this->delivery->recorded($gameId, 'scene', $commandId, [$change->delivery()]);
    }

    /**
     * Служебный ключ изменения.
     *
     * @param int $gameId Игра.
     *
     * @return string Ключ.
     */
    private function autoKey(int $gameId): string
    {
        return 'scene-' . $gameId . '-' . bin2hex(random_bytes(12));
    }
}
