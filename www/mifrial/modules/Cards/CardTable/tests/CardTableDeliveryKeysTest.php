<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardTable\Service\CardTableDeliveryKeys;
use PHPUnit\Framework\TestCase;

final class CardTableDeliveryKeysTest extends TestCase
{
    /**
     * Ключи нормализуются, дедуплицируются и сортируются по type/id; пустой список допустим для проекции.
     *
     * @return void
     */
    public function testNormalizesDeduplicatesAndSorts(): void
    {
        $keys = (new CardTableDeliveryKeys())->normalize([
            ['type' => 'seat', 'id' => 2],
            ['type' => 'table', 'id' => 1],
            ['type' => 'card', 'id' => 9],
            ['type' => 'seat', 'id' => 2],
            ['type' => 'zone', 'id' => 4],
            ['type' => 'card', 'id' => 3],
        ]);

        self::assertSame([
            ['type' => 'card', 'id' => 3],
            ['type' => 'card', 'id' => 9],
            ['type' => 'seat', 'id' => 2],
            ['type' => 'table', 'id' => 1],
            ['type' => 'zone', 'id' => 4],
        ], $keys);
        self::assertSame([], (new CardTableDeliveryKeys())->normalize([]));
    }

    /**
     * Неизвестный тип, ноль/строка id и лишние поля отклоняются.
     *
     * @return void
     */
    public function testRejectsInvalidKeys(): void
    {
        foreach ([
            [['type' => 'counter', 'id' => 1]],
            [['type' => 'card', 'id' => 0]],
            [['type' => 'card', 'id' => '1']],
            [['type' => 'card']],
            [['id' => 1]],
        ] as $keys) {
            try {
                (new CardTableDeliveryKeys())->normalize($keys);
                self::fail('CARD_INVALID expected');
            } catch (CardInvalidException $exception) {
                self::assertSame('CARD_INVALID', $exception->getErrorCode());
            }
        }
    }
}
