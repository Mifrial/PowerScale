<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Bestiary\Schema\BestiarySchema;
use Mifrial\Roleplay\Game\Dto\NewGame;
use PHPUnit\Framework\TestCase;

/**
 * Действие отчёта совместимости на реальной схеме.
 */
final class GameBestiaryCompatibilityMysqlTest extends TestCase
{
    use GameMysqlFixture;

    private ?IRequestContext $requestContext = null;

    /**
     * MySQL или skip; ставит таблицы бестиария рядом с игровыми.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->connectGameMysql();
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        foreach (BestiarySchema::getTableClasses() as $tableClass) {
            $schema = $gateway->open($tableClass)->schema();
            if (!$schema->exists()) {
                $schema->createTable();
            }
        }

        $context = $this->gameApplication()->getLocator()->get(IKernelContainer::class)->get(IRequestContext::class);
        self::assertInstanceOf(IRequestContext::class, $context);
        $this->requestContext = $context;
        $context->setActor(new RequestActor($this->ownerUserId, [], false));
    }

    /**
     * Недоступная вариация даёт GAME_NOT_FOUND, а не блокировку по ревизии.
     *
     * @return void
     */
    public function testMissingVariationIsNotFound(): void
    {
        $world = $this->addWorldWithRevision('compat');
        $gameId = $this->gameFacade()->add(NewGame::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'name' => 'Compat game',
            'status' => 'draft',
            'visibility' => 'all',
            'joinPolicy' => 'anyone',
            'spaceId' => $world->getId(),
            'rulesRevision' => 1,
        ]));

        $result = $this->dispatch('game.checkBestiaryPackCompatibility', [
            'gameId' => $gameId,
            'variationId' => 9999,
        ]);

        self::assertFalse($result['success']);
        self::assertSame('GAME_NOT_FOUND', $result['error']['code']);
    }

    /**
     * Отправляет действие через приложение.
     *
     * @param string $action Код.
     * @param array<string, mixed> $payload Тело.
     *
     * @return array<string, mixed> Конверт ответа.
     */
    private function dispatch(string $action, array $payload): array
    {
        return $this->gameApplication()->dispatch($action, $payload)->toArray();
    }
}
