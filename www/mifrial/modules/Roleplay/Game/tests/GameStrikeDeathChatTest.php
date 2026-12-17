<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Messages\Chat\Interface\Service\IChats;
use Mifrial\Roleplay\Game\Service\GameStrikeConsequenceChat;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Чат удара: проверка на смерть и её итог.
 */
final class GameStrikeDeathChatTest extends TestCase
{
    /**
     * После увечья в чат идут бросок смерти и отдельная строка итога.
     *
     * @return void
     */
    public function testOutcomeSendsDeathRollAndText(): void
    {
        $sent = [];
        $chats = $this->createMock(IChats::class);
        $chats->method('send')->willReturnCallback(
            static function (
                int $chatId,
                int $userId,
                string $content,
                array $attachments,
            ) use (&$sent): int {
                $sent[] = ['content' => $content, 'attachments' => $attachments];

                return count($sent);
            },
        );
        $chat = new GameStrikeConsequenceChat($chats);
        $deathRoll = ['label' => 'Проверка на смерть', 'success' => false, 'rating' => -8];
        $method = new ReflectionMethod(GameStrikeConsequenceChat::class, 'sendOutcome');
        $method->setAccessible(true);
        $method->invoke(
            $chat,
            10,
            20,
            'Цель получает рану.',
            [],
            null,
            [
                'roll' => ['label' => 'Maim'],
                'text' => 'Цель получает смертельное увечье с силой 8.',
                'details' => ['injury' => ['strength' => 8]],
                'death' => [
                    'roll' => $deathRoll,
                    'died' => true,
                    'text' => 'Цель погибает от смертельного увечья.',
                ],
            ],
            ['id' => 'thread-1', 'kind' => 'attack'],
            null,
        );

        $deathRollSent = false;
        $deathTextSent = false;
        foreach ($sent as $message) {
            foreach ($message['attachments'] as $attachment) {
                if ($attachment['type'] === 'roll' && $attachment['payload'] === $deathRoll) {
                    $deathRollSent = true;
                }
            }

            if ($message['content'] === 'Цель погибает от смертельного увечья.') {
                $deathTextSent = true;
            }
        }

        self::assertTrue($deathRollSent);
        self::assertTrue($deathTextSent);
    }
}
