<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
use Mifrial\Cards\CardTable\Service\CardTableZoneOrder;
use PHPUnit\Framework\TestCase;

final class CardTableZoneOrderTest extends TestCase
{
    /**
     * stackTop — максимальная позиция, при равенстве максимальный id; deck top не изменился.
     *
     * @return void
     */
    public function testStackTopAndDeckTop(): void
    {
        $order = new CardTableZoneOrder();
        $cards = [
            $this->card(1, 0),
            $this->card(2, 2),
            $this->card(3, 2),
            $this->card(4, 1),
        ];
        self::assertSame(3, $order->stackTop($cards)?->getId());
        self::assertSame(1, $order->top($cards)?->getId());
        self::assertNull($order->stackTop([]));
        $sorted = $order->sort(array_reverse($cards));
        self::assertSame([1, 4, 2, 3], array_map(
            static fn (CardInstanceRecord $card): int => $card->getId(),
            $sorted,
        ));
        self::assertSame([0, 1, 2, 3], array_column($order->planReindex($sorted), 'position'));
    }

    /**
     * Карта для порядка.
     *
     * @param int $id Id.
     * @param int $position Позиция.
     *
     * @return CardInstanceRecord Запись.
     */
    private function card(int $id, int $position): CardInstanceRecord
    {
        return CardInstanceRecord::fromNormalized([
            'id' => $id,
            'zone_id' => 1,
            'definition_id' => 1,
            'source_instance_id' => null,
            'owner_seat_id' => null,
            'controller_seat_id' => null,
            'face_up' => true,
            'rotated' => false,
            'is_token' => false,
            'position' => $position,
        ]);
    }
}
