<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\CardTable\Exception\CardTableDeniedException;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableDelivery;
use Mifrial\Cards\CardTable\Service\CardTableDeliverySync;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Http\SseEmitter;
use Mifrial\Core\Kernel\Interface\Http\IHttpRequest;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use PHPUnit\Framework\TestCase;

final class CardTableDeliverySyncTest extends TestCase
{
    /**
     * Hello, ping каждые 15 тиков, потолок 30-35 и узкая проверка доступа каждые 5 тиков.
     *
     * @return void
     */
    public function testLoopHelloPingAndLifetimeCap(): void
    {
        $delivery = $this->createMock(ICardTableDelivery::class);
        $delivery->method('open')->willReturn(['cursor' => 4, 'version' => 4]);
        $delivery->method('tail')->willReturn(null);
        $delivery->expects(self::atLeast(5))->method('assertStreamAccess');

        $userAccess = $this->createStub(IUserAccess::class);
        $userAccess->method('requireActor')->willReturn(new RequestActor(3, [], false));

        $request = $this->request(['tableId' => '5']);
        $clock = new FakeCardTableSyncClock(1000);
        $chunks = '';
        $sync = new CardTableDeliverySync($userAccess, $delivery, $clock);
        $sync->run($request, new SseEmitter(
            static function (string $chunk) use (&$chunks): void {
                $chunks .= $chunk;
            },
            false,
        ));

        self::assertGreaterThanOrEqual(30, $clock->ticks);
        self::assertLessThanOrEqual(35, $clock->ticks);
        self::assertStringContainsString("id: 5.4\nevent: sync\ndata: {\"cursor\":4,\"version\":4,\"keys\":[]}\n\n", $chunks);
        self::assertStringContainsString(': ping', $chunks);
    }

    /**
     * Потеря доступа после старта закрывает поток штатно: без ошибки и лишних байтов.
     *
     * @return void
     */
    public function testAccessLossClosesQuietly(): void
    {
        $delivery = $this->createMock(ICardTableDelivery::class);
        $delivery->method('open')->willReturn(['cursor' => 1, 'version' => 1]);
        $delivery->method('tail')->willReturn(null);
        $delivery->method('assertStreamAccess')->willThrowException(new CardTableDeniedException());

        $userAccess = $this->createStub(IUserAccess::class);
        $userAccess->method('requireActor')->willReturn(new RequestActor(3, [], false));
        $chunks = '';
        $sync = new CardTableDeliverySync($userAccess, $delivery, new FakeCardTableSyncClock(1000));
        $sync->run($this->request(['tableId' => '5']), new SseEmitter(
            static function (string $chunk) use (&$chunks): void {
                $chunks .= $chunk;
            },
            false,
        ));

        self::assertStringNotContainsString('CARD_TABLE_DENIED', $chunks);
        self::assertStringContainsString('event: sync', $chunks);
    }

    /**
     * Повтор lastCursor отдаёт кадр хвоста; кривой query падает до start().
     *
     * @return void
     */
    public function testCursorTailAndInvalidQueryBeforeStream(): void
    {
        $delivery = $this->createMock(ICardTableDelivery::class);
        $delivery->method('open')->willReturn(['cursor' => 5, 'version' => 5]);
        $delivery->method('tail')->willReturn([
            'cursor' => 5,
            'version' => 5,
            'keys' => [['type' => 'table', 'id' => 5]],
        ]);
        $userAccess = $this->createStub(IUserAccess::class);
        $userAccess->method('requireActor')->willReturn(new RequestActor(3, [], false));
        $chunks = '';
        $sync = new CardTableDeliverySync(
            $userAccess,
            $delivery,
            new FakeCardTableSyncClock(1),
        );
        $sync->run($this->request(['tableId' => '5', 'lastCursor' => '3']), new SseEmitter(
            static function (string $chunk) use (&$chunks): void {
                $chunks .= $chunk;
            },
            false,
        ));
        self::assertStringContainsString('id: 5.5', $chunks);
        self::assertStringContainsString('"type":"table"', $chunks);

        try {
            $sync->run($this->request(['tableId' => '5', 'extra' => '1']), new SseEmitter(
                static function (string $chunk): void {
                    unset($chunk);
                },
                false,
            ));
            self::fail('INVALID_PARAMS expected');
        } catch (\Mifrial\Core\Kernel\Exception\ActionException $exception) {
            self::assertSame('INVALID_PARAMS', $exception->getErrorCode());
        }
    }

    /**
     * Query-заглушка.
     *
     * @param array<string, string> $query Параметры.
     *
     * @return IHttpRequest Запрос.
     */
    private function request(array $query): IHttpRequest
    {
        $request = $this->createStub(IHttpRequest::class);
        $request->method('getQueryMap')->willReturn($query);
        $request->method('getQueryValue')->willReturnCallback(
            static fn (string $name): mixed => $query[$name] ?? null,
        );

        return $request;
    }
}
