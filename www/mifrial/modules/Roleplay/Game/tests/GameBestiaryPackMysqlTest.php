<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Game\Repository\GameBestiaryPackRepository;
use Mifrial\Roleplay\Game\Table\GameBestiaryPackTable;
use PHPUnit\Framework\TestCase;

/**
 * Карта game_bestiary_pack ставится и хранит уникальные подключения.
 */
final class GameBestiaryPackMysqlTest extends TestCase
{
    use GameMysqlFixture;

    /**
     * MySQL или skip.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->connectGameMysql();
    }

    /**
     * Повторное подключение той же вариации не дублирует строку.
     *
     * @return void
     */
    public function testAttachIsIdempotent(): void
    {
        $gateway = $this->smartTableGateway();
        self::assertTrue($gateway->open(GameBestiaryPackTable::class)->schema()->exists());

        $world = $this->addWorldWithRevision('bestiary-pack');
        $gameId = $this->gameFacade()->add(NewGame::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'name' => 'Pack game',
            'status' => 'draft',
            'visibility' => 'all',
            'joinPolicy' => 'anyone',
            'spaceId' => $world->getId(),
            'rulesRevision' => 1,
            'osPointsLimit' => null,
            'olPointsLimit' => null,
            'orPointsLimit' => null,
            'moneyLimit' => null,
        ]));

        $repository = new GameBestiaryPackRepository(
            $gateway->open(GameBestiaryPackTable::class)->records(),
        );
        $repository->attach($gameId, 10);
        $repository->attach($gameId, 10);
        $repository->attach($gameId, 11);

        self::assertSame([10, 11], $repository->variationIdsForGame($gameId));

        $repository->detach($gameId, 10);
        self::assertSame([11], $repository->variationIdsForGame($gameId));
    }

    /**
     * Шлюз таблиц приложения.
     *
     * @return ISmartTableGateway Шлюз.
     */
    private function smartTableGateway(): ISmartTableGateway
    {
        $gateway = $this->gameApplication()
            ->getLocator()
            ->get(ISmartTableContainer::class)
            ->get(ISmartTableGateway::class);
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);

        return $gateway;
    }
}
