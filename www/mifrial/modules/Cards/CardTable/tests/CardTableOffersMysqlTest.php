<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests;

use Mifrial\Cards\CardTable\Tests\Fixture\CardTableHttpTestCase;

/**
 * HTTP/MySQL-сценарии показа карт из руки и заявок на них.
 */
final class CardTableOffersMysqlTest extends CardTableHttpTestCase
{
    /**
     * Имя тестовой БД/фикстуры.
     *
     * @return string Имя.
     */
    protected function databaseName(): string
    {
        return 'cards_table_offers';
    }

    /**
     * Показ лицом вверх конкретному стулу, заявка «в руку» и подтверждение владельцем.
     *
     * @return void
     */
    public function testShowClaimTakeAndResolve(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $context = $this->createRunningDkiTable($alice, $bob);
        $tableId = $context['tableId'];
        $seat1 = $context['seat1'];
        $seat2 = $context['seat2'];

        $aliceView = $this->getAs($alice, $tableId);
        $aliceHand = $this->zoneByKey($aliceView, $seat1 . '|hand');
        $cardId = $aliceHand['cards'][0]['id'];
        $bobHandBefore = $this->zoneByKey($this->getAs($bob, $tableId), $seat2 . '|hand')['count'];

        $this->setCardsActor($alice);
        $shown = $this->dispatch('cardTable.showHand', [
            'id' => $tableId,
            'cardIds' => [$cardId],
            'targetSeatId' => $seat2,
            'faceUp' => true,
            'expectedVersion' => $aliceView['table']['version'],
        ]);
        self::assertTrue($shown['success'], json_encode($shown, JSON_UNESCAPED_UNICODE) ?: '');

        $bobView = $this->getAs($bob, $tableId);
        self::assertCount(1, $bobView['offers']);
        self::assertSame($cardId, $bobView['offers'][0]['card']['id']);
        self::assertNotNull($bobView['offers'][0]['card']['definition']);
        self::assertFalse($bobView['offers'][0]['mine']);

        $aliceView = $this->getAs($alice, $tableId);
        self::assertCount(1, $aliceView['offers']);
        self::assertTrue($aliceView['offers'][0]['mine']);

        $this->setCardsActor($bob);
        $claimed = $this->dispatch('cardTable.claimOffer', [
            'id' => $tableId,
            'offerId' => $bobView['offers'][0]['id'],
            'kind' => 'take',
            'expectedVersion' => $bobView['table']['version'],
        ]);
        self::assertTrue($claimed['success'], json_encode($claimed, JSON_UNESCAPED_UNICODE) ?: '');

        $aliceView = $this->getAs($alice, $tableId);
        self::assertSame($seat2, $aliceView['offers'][0]['claim']['seatId']);
        self::assertSame('take', $aliceView['offers'][0]['claim']['kind']);

        $this->setCardsActor($alice);
        $resolved = $this->dispatch('cardTable.resolveOfferClaim', [
            'id' => $tableId,
            'offerId' => $aliceView['offers'][0]['id'],
            'accept' => true,
            'expectedVersion' => $aliceView['table']['version'],
        ]);
        self::assertTrue($resolved['success'], json_encode($resolved, JSON_UNESCAPED_UNICODE) ?: '');

        $bobView = $this->getAs($bob, $tableId);
        self::assertSame([], $bobView['offers']);
        $bobHand = $this->zoneByKey($bobView, $seat2 . '|hand');
        self::assertSame($bobHandBefore + 1, $bobHand['count']);
        self::assertContains($cardId, array_column($bobHand['cards'], 'id'));
        self::assertNotContains($cardId, array_column($this->zoneByKey($bobView, $seat1 . '|hand')['cards'], 'id'));
    }

    /**
     * Показ рубашкой вниз всем, отклонение заявки и повторная заявка.
     *
     * @return void
     */
    public function testFaceDownShowAndDecline(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $context = $this->createRunningDkiTable($alice, $bob);
        $tableId = $context['tableId'];
        $seat1 = $context['seat1'];
        $seat2 = $context['seat2'];

        $aliceView = $this->getAs($alice, $tableId);
        $cardId = $this->zoneByKey($aliceView, $seat1 . '|hand')['cards'][0]['id'];
        $this->setCardsActor($alice);
        $shown = $this->dispatch('cardTable.showHand', [
            'id' => $tableId,
            'cardIds' => [$cardId],
            'targetSeatId' => null,
            'faceUp' => false,
            'expectedVersion' => $aliceView['table']['version'],
        ]);
        self::assertTrue($shown['success'], json_encode($shown, JSON_UNESCAPED_UNICODE) ?: '');

        $bobView = $this->getAs($bob, $tableId);
        self::assertCount(1, $bobView['offers']);
        self::assertNull($bobView['offers'][0]['card']);
        self::assertFalse($bobView['offers'][0]['faceUp']);

        $this->setCardsActor($bob);
        $claimed = $this->dispatch('cardTable.claimOffer', [
            'id' => $tableId,
            'offerId' => $bobView['offers'][0]['id'],
            'kind' => 'play',
            'expectedVersion' => $bobView['table']['version'],
        ]);
        self::assertTrue($claimed['success'], json_encode($claimed, JSON_UNESCAPED_UNICODE) ?: '');

        $aliceView = $this->getAs($alice, $tableId);
        $this->setCardsActor($alice);
        $declined = $this->dispatch('cardTable.resolveOfferClaim', [
            'id' => $tableId,
            'offerId' => $aliceView['offers'][0]['id'],
            'accept' => false,
            'expectedVersion' => $aliceView['table']['version'],
        ]);
        self::assertTrue($declined['success'], json_encode($declined, JSON_UNESCAPED_UNICODE) ?: '');

        $bobView = $this->getAs($bob, $tableId);
        self::assertNull($bobView['offers'][0]['claim']);
        self::assertFalse($bobView['offers'][0]['claimPending']);

        $this->setCardsActor($bob);
        $reclaimed = $this->dispatch('cardTable.claimOffer', [
            'id' => $tableId,
            'offerId' => $bobView['offers'][0]['id'],
            'kind' => 'take',
            'expectedVersion' => $bobView['table']['version'],
        ]);
        self::assertTrue($reclaimed['success'], json_encode($reclaimed, JSON_UNESCAPED_UNICODE) ?: '');

        $this->setCardsActor($alice);
        $aliceView = $this->getAs($alice, $tableId);
        $cancelled = $this->dispatch('cardTable.cancelOffer', [
            'id' => $tableId,
            'offerId' => $aliceView['offers'][0]['id'],
            'expectedVersion' => $aliceView['table']['version'],
        ]);
        self::assertTrue($cancelled['success'], json_encode($cancelled, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertSame([], $this->getAs($alice, $tableId)['offers']);
        self::assertSame([], $this->getAs($bob, $tableId)['offers']);

        $aliceView = $this->getAs($alice, $tableId);
        $handIds = array_column($this->zoneByKey($aliceView, $seat1 . '|hand')['cards'], 'id');
        $this->setCardsActor($alice);
        $shown = $this->dispatch('cardTable.showHand', [
            'id' => $tableId,
            'cardIds' => array_slice($handIds, 0, 2),
            'targetSeatId' => null,
            'faceUp' => true,
            'expectedVersion' => $aliceView['table']['version'],
        ]);
        self::assertTrue($shown['success'], json_encode($shown, JSON_UNESCAPED_UNICODE) ?: '');

        $this->setCardsActor($alice);
        $cancelledAll = $this->dispatch('cardTable.cancelOffers', [
            'id' => $tableId,
            'expectedVersion' => $shown['data']['table']['version'],
        ]);
        self::assertTrue($cancelledAll['success'], json_encode($cancelledAll, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertSame([], $this->getAs($alice, $tableId)['offers']);
        self::assertSame([], $this->getAs($bob, $tableId)['offers']);
    }

    /**
     * Хот-сит: показ виден только целевому активному стулу, заявка и подтверждение от разных стульев.
     *
     * @return void
     */
    public function testHotSeatTargetedOffer(): void
    {
        $host = $this->addUser('host');
        $context = $this->createRunningHotSeatDkiTable($host, 3);
        $tableId = $context['tableId'];
        [$seat1, $seat2, $seat3] = $context['seats'];

        $seat1View = $this->getAs($host, $tableId, $seat1);
        $cardId = $this->zoneByKey($seat1View, $seat1 . '|hand')['cards'][0]['id'];
        $this->setCardsActor($host);
        $shown = $this->dispatch('cardTable.showHand', [
            'id' => $tableId,
            'cardIds' => [$cardId],
            'targetSeatId' => $seat3,
            'faceUp' => true,
            'expectedVersion' => $seat1View['table']['version'],
            'seatId' => $seat1,
        ]);
        self::assertTrue($shown['success'], json_encode($shown, JSON_UNESCAPED_UNICODE) ?: '');

        self::assertSame([], $this->getAs($host, $tableId, $seat2)['offers']);
        $seat3View = $this->getAs($host, $tableId, $seat3);
        self::assertCount(1, $seat3View['offers']);
        self::assertSame($cardId, $seat3View['offers'][0]['card']['id']);

        $this->setCardsActor($host);
        $claimed = $this->dispatch('cardTable.claimOffer', [
            'id' => $tableId,
            'offerId' => $seat3View['offers'][0]['id'],
            'kind' => 'take',
            'expectedVersion' => $seat3View['table']['version'],
            'seatId' => $seat3,
        ]);
        self::assertTrue($claimed['success'], json_encode($claimed, JSON_UNESCAPED_UNICODE) ?: '');

        $seat1View = $this->getAs($host, $tableId, $seat1);
        $this->setCardsActor($host);
        $resolved = $this->dispatch('cardTable.resolveOfferClaim', [
            'id' => $tableId,
            'offerId' => $seat1View['offers'][0]['id'],
            'accept' => true,
            'expectedVersion' => $seat1View['table']['version'],
            'seatId' => $seat1,
        ]);
        self::assertTrue($resolved['success'], json_encode($resolved, JSON_UNESCAPED_UNICODE) ?: '');

        $seat3View = $this->getAs($host, $tableId, $seat3);
        self::assertSame([], $seat3View['offers']);
        self::assertContains($cardId, array_column($this->zoneByKey($seat3View, $seat3 . '|hand')['cards'], 'id'));
    }

    /**
     * Чтение стола под актора.
     *
     * @param int $userId Актор.
     * @param int $tableId Стол.
     * @param int|null $seatId Активный стул хот-сита.
     *
     * @return array<string, mixed> Detail.
     */
    private function getAs(int $userId, int $tableId, ?int $seatId = null): array
    {
        $this->setActor($userId, $this->allCardKeys(), true);
        $payload = ['id' => $tableId];
        if ($seatId !== null) {
            $payload['seatId'] = $seatId;
        }

        $result = $this->dispatch('cardTable.get', $payload);
        self::assertTrue($result['success'], json_encode($result, JSON_UNESCAPED_UNICODE) ?: '');
        $detail = $result['data'];
        self::assertIsArray($detail);

        return $detail;
    }

    /**
     * Все ключи Cards для чтения/команд.
     *
     * @return array<int, string> Ключи.
     */
    private function allCardKeys(): array
    {
        return [
            \Mifrial\Cards\Card\Constant\CardPermissionKeys::SET_CREATE,
            \Mifrial\Cards\Card\Constant\CardPermissionKeys::DECK_CREATE,
            \Mifrial\Cards\Card\Constant\CardPermissionKeys::TABLE_CREATE,
        ];
    }

    /**
     * Зона detail по ключу seatId|code.
     *
     * @param array<string, mixed> $detail Detail.
     * @param string $key Ключ.
     *
     * @return array<string, mixed> Зона.
     */
    private function zoneByKey(array $detail, string $key): array
    {
        [$seatId, $code] = explode('|', $key);
        foreach ($detail['zones'] as $zone) {
            if ((string) ($zone['seatId'] ?? '') === $seatId && $zone['code'] === $code) {
                return $zone;
            }
        }

        self::fail('Zone not found: ' . $key);
    }
}
