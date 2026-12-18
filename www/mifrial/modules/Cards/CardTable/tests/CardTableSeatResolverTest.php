<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Service\CardTableSeatResolver;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\DateTime;
use PHPUnit\Framework\TestCase;

final class CardTableSeatResolverTest extends TestCase
{
    /**
     * Обычный стол: собственный/default стул, явный только свой, чужие и отсутствующие ошибаются.
     *
     * @return void
     */
    public function testNormalTableResolutionAndControl(): void
    {
        $resolver = new CardTableSeatResolver();
        $table = $this->table('running');
        $seats = [
            $this->seat(10, 1, 1, null),
            $this->seat(20, 2, 2, null),
            $this->seat(30, 3, null, null),
        ];
        $actorOne = new RequestActor(1, [], false);
        $actorTwo = new RequestActor(2, [], false);
        self::assertSame('host', $resolver->getRelation($table, $seats, 1));
        self::assertSame('seat', $resolver->getRelation($table, $seats, 2));
        self::assertSame('none', $resolver->getRelation($table, $seats, 9));
        self::assertTrue($resolver->hasOpenSeat($table, $seats));

        $one = $resolver->resolve($table, $seats, $actorOne);
        self::assertSame('host', $one->getRelation());
        self::assertSame(10, $one->getSeatId());
        $two = $resolver->resolve($table, $seats, $actorTwo, 20);
        self::assertSame('seat', $two->getRelation());
        self::assertSame(20, $two->getSeatId());

        $this->assertDeniedField(
            fn () => $resolver->resolve($table, $seats, $actorTwo, 10),
            'seatId',
        );
        $this->assertDeniedField(
            fn () => $resolver->resolve($table, $seats, $actorTwo, 30),
            'seatId',
        );
        $this->assertNotFound(fn () => $resolver->resolve($table, $seats, $actorTwo, 999));

        $hostWithoutSeat = $this->table('running');
        $noHostSeat = [
            $this->seat(21, 2, 2, null),
            $this->seat(31, 3, null, null),
        ];
        self::assertNull($resolver->resolve($hostWithoutSeat, $noHostSeat, $actorOne)->getSeat());
        $this->assertDeniedField(
            fn () => $resolver->resolve($hostWithoutSeat, $noHostSeat, $actorOne, 21),
            'seatId',
        );

        // Подготовка: reserved/open без стула, явный seatId запрещён.
        $preparing = $this->table('preparing');
        $reservedSeats = [
            $this->seat(11, 1, 1, null),
            $this->seat(22, 2, null, 5),
            $this->seat(33, 3, null, null),
        ];
        $reserved = $resolver->resolve($preparing, $reservedSeats, new RequestActor(5, [], false));
        self::assertSame('reserved', $reserved->getRelation());
        self::assertNull($reserved->getSeatId());
        $this->assertDeniedField(
            fn () => $resolver->resolve($preparing, $reservedSeats, new RequestActor(5, [], false), 22),
            'seatId',
        );
        $open = $resolver->resolve($preparing, $reservedSeats, new RequestActor(9, [], false));
        self::assertSame('open', $open->getRelation());
        self::assertNull($open->getSeatId());
        $this->assertDeniedField(
            fn () => $resolver->resolve($preparing, $reservedSeats, new RequestActor(9, [], false), 33),
            'seatId',
        );
        $this->assertNotFound(
            fn () => $resolver->resolve($preparing, $reservedSeats, new RequestActor(9, [], false), 999),
        );

        self::assertTrue($resolver->isSeatOccupied($table, $seats[0]));
        self::assertTrue($resolver->isSeatOccupied($table, $seats[1]));
        self::assertFalse($resolver->isSeatOccupied($table, $seats[2]));
        self::assertTrue($resolver->isSeatControlled($table, $seats[0], 1));
        self::assertFalse($resolver->isSeatControlled($table, $seats[1], 1));
        self::assertTrue($resolver->isSeatControlled($table, $seats[1], 2));

        self::assertSame(10, $resolver->assertControlledSeat($table, $seats, $actorOne, 10)->getId());
        self::assertSame(20, $resolver->assertControlledSeat($table, $seats, $actorTwo, 20)->getId());
        $this->assertDeniedField(
            fn () => $resolver->assertControlledSeat($table, $seats, $actorTwo, 10),
            'seatId',
        );
        $this->assertNotFound(fn () => $resolver->assertControlledSeat($table, $seats, $actorTwo, 999));
        $this->assertNotFound(
            fn () => $resolver->assertControlledSeat($table, $seats, new RequestActor(9, [], false), 10),
        );
    }

    /**
     * Хот-сит 3 и 5 стульев: только хост, default position 1, явный любой стул, остальные CARD_NOT_FOUND.
     *
     * @return void
     */
    public function testHotSeatResolutionForThreeAndFiveSeats(): void
    {
        $resolver = new CardTableSeatResolver();
        $host = new RequestActor(1, [], false);
        foreach ([3, 5] as $count) {
            $table = $this->table('preparing', true);
            $seats = [];
            for ($position = 1; $position <= $count; $position++) {
                $id = $position * 10;
                $userId = $position === 1 ? 1 : null;
                $seats[] = $this->seat($id, $position, $userId, null);
            }

            self::assertSame('host', $resolver->getRelation($table, $seats, 1));
            self::assertSame('none', $resolver->getRelation($table, $seats, 2));
            self::assertFalse($resolver->hasOpenSeat($table, $seats));
            self::assertSame(10, $resolver->resolve($table, $seats, $host)->getSeatId());
            for ($position = 1; $position <= $count; $position++) {
                $expected = $position * 10;
                $resolution = $resolver->resolve($table, $seats, $host, $expected);
                self::assertSame('host', $resolution->getRelation());
                self::assertSame($expected, $resolution->getSeatId());
                self::assertTrue($resolver->isSeatOccupied($table, $seats[$position - 1]));
                self::assertTrue($resolver->isSeatControlled($table, $seats[$position - 1], 1));
                self::assertFalse($resolver->isSeatControlled($table, $seats[$position - 1], 2));
                self::assertSame(
                    $expected,
                    $resolver->assertControlledSeat($table, $seats, $host, $expected)->getId(),
                );
            }

            $this->assertNotFound(fn () => $resolver->resolve($table, $seats, $host, 999));
            $other = new RequestActor(2, [], false);
            $this->assertNotFound(fn () => $resolver->resolve($table, $seats, $other));
            $this->assertNotFound(fn () => $resolver->resolve($table, $seats, $other, 20));
            $this->assertNotFound(fn () => $resolver->assertControlledSeat($table, $seats, $other, 20));
            $this->assertNotFound(fn () => $resolver->assertControlledSeat($table, $seats, $host, 999));
        }
    }

    /**
     * Стол.
     *
     * @param string $status Статус.
     * @param bool $hotSeat Хот-сит режим.
     *
     * @return CardTableRecord Запись.
     */
    private function table(string $status, bool $hotSeat = false): CardTableRecord
    {
        return CardTableRecord::fromNormalized([
            'id' => 1,
            'host_id' => 1,
            'ruleset' => 'dki',
            'mode' => 'commander',
            'name' => 'Стол',
            'status' => $status,
            'chat_id' => null,
            'version' => 1,
            'turn_seat_id' => null,
            'round' => 0,
            'phase' => '',
            'hot_seat' => $hotSeat,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]);
    }

    /**
     * Стул.
     *
     * @param int $id Id.
     * @param int $position Позиция.
     * @param int|null $userId Занявший.
     * @param int|null $reserved Резерв.
     *
     * @return CardTableSeatRecord Запись.
     */
    private function seat(int $id, int $position, ?int $userId, ?int $reserved): CardTableSeatRecord
    {
        return CardTableSeatRecord::fromNormalized([
            'id' => $id,
            'table_id' => 1,
            'user_id' => $userId,
            'reserved_user_id' => $reserved,
            'position' => $position,
            'deck_id' => null,
        ]);
    }

    /**
     * Ожидает CARD_NOT_FOUND.
     *
     * @param callable $action Действие.
     *
     * @return void
     */
    private function assertNotFound(callable $action): void
    {
        try {
            $action();
            self::fail('CARD_NOT_FOUND expected');
        } catch (CardNotFoundException $exception) {
            self::assertSame('CARD_NOT_FOUND', $exception->getErrorCode());
        }
    }

    /**
     * Ожидает CARD_TABLE_DENIED с полем.
     *
     * @param callable $action Действие.
     * @param string $field Ожидаемое поле.
     *
     * @return void
     */
    private function assertDeniedField(callable $action, string $field): void
    {
        try {
            $action();
            self::fail('CARD_TABLE_DENIED expected');
        } catch (CardTableDeniedException $exception) {
            self::assertSame('CARD_TABLE_DENIED', $exception->getErrorCode());
            self::assertSame($field, $exception->getErrorDetails()['field'] ?? null);
        }
    }
}
