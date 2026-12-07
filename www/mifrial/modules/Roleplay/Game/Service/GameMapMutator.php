<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Exception\GameBattleConflictException;
use Mifrial\Roleplay\Game\Repository\GameCommandRepository;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;

/**
 * Журнал и сигнал изменений набора карт игры.
 *
 * Пишет одну строку `game_command` с `source='map'` и после неё шлёт
 * `GameDeliverySignal`. Саму мутацию набора не выполняет: вызывающий сервис
 * уже записал строку и передал готовое тело события.
 */
final class GameMapMutator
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
     * Записывает изменение набора и шлёт его в outbox.
     *
     * @param int $gameId Игра.
     * @param array<string, mixed> $body Тело команды.
     *
     * @return void
     */
    public function announce(int $gameId, array $body): void
    {
        $session = $this->sessions->findSessionId($gameId);
        try {
            $commandId = $this->commands->add(
                $gameId,
                $session,
                'map',
                $this->autoKey($gameId),
                $body,
                [],
            );
        } catch (GameBattleConflictException) {
            return;
        }

        $this->delivery->recorded($gameId, 'map', $commandId, []);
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
        return 'map-' . $gameId . '-' . bin2hex(random_bytes(12));
    }
}
