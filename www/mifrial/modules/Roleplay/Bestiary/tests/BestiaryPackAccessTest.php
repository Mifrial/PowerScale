<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackRecord;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryDeniedException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Service\BestiaryPackAccess;
use PHPUnit\Framework\TestCase;

/**
 * Права на паки: чтение общего доступно всем, запись — только bypass.
 */
final class BestiaryPackAccessTest extends TestCase
{
    /**
     * Личный пак читает и пишет только владелец.
     *
     * @return void
     */
    public function testPersonalIsOwnerOnly(): void
    {
        $access = new BestiaryPackAccess();
        $pack = $this->pack('personal', 5);

        $access->assertCanRead($pack, new RequestActor(5, [], false));
        $access->assertCanWrite($pack, new RequestActor(5, [], false));
        self::assertFalse($access->canWrite($pack, new RequestActor(9, [], true)));

        $this->expectException(BestiaryDeniedException::class);
        $access->assertCanRead($pack, new RequestActor(9, [], true));
    }

    /**
     * Общий пак читает каждый, пишет только bypass.
     *
     * @return void
     */
    public function testSharedRules(): void
    {
        $access = new BestiaryPackAccess();
        $pack = $this->pack('shared', null);

        $access->assertCanRead($pack, new RequestActor(9, [], false));
        self::assertFalse($access->canWrite($pack, new RequestActor(9, [], false)));
        $access->assertCanWrite($pack, new RequestActor(9, [], true));
    }

    /**
     * Игровые паки не создаются.
     *
     * @return void
     */
    public function testGameScopeIsRejected(): void
    {
        $this->expectException(BestiaryInvalidException::class);
        (new BestiaryPackAccess())->assertCanCreate('game', new RequestActor(9, [], true));
    }

    /**
     * Собирает пак.
     *
     * @param string $scope Область.
     * @param int|null $ownerId Владелец.
     *
     * @return BestiaryPackRecord Пак.
     */
    private function pack(string $scope, ?int $ownerId): BestiaryPackRecord
    {
        return BestiaryPackRecord::fromNormalized([
            'id' => 1,
            'code' => 'bandits',
            'name' => 'Разбойники',
            'description' => '',
            'icon' => '',
            'scope' => $scope,
            'owner_id' => $ownerId,
            'active' => true,
            'sort_order' => 0,
        ]);
    }
}
