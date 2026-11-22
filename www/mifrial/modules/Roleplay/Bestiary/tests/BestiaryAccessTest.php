<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Enum\BestiaryScope;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryDeniedException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryGameScope;
use Mifrial\Roleplay\Bestiary\Service\BestiaryAccess;
use PHPUnit\Framework\TestCase;

/**
 * Матрица прав по трём областям бестиария.
 */
final class BestiaryAccessTest extends TestCase
{
    /**
     * Личную часть видит только владелец, даже actor с bypass — нет.
     *
     * @return void
     */
    public function testPersonalReadIsOwnerOnly(): void
    {
        $access = $this->access();
        $record = $this->record('personal', 5, null);

        $access->assertCanRead($record, new RequestActor(5, [], false));
        $this->expectException(BestiaryDeniedException::class);
        $access->assertCanRead($record, new RequestActor(9, [], true));
    }

    /**
     * Личную часть пишет только владелец.
     *
     * @return void
     */
    public function testPersonalWriteIsOwnerOnly(): void
    {
        $access = $this->access();
        $record = $this->record('personal', 5, null);

        $access->assertCanWrite($record, new RequestActor(5, [], false));
        $this->expectException(BestiaryDeniedException::class);
        $access->assertCanWrite($record, new RequestActor(9, [], true));
    }

    /**
     * Общую часть читает каждый, пишет только bypass.
     *
     * @return void
     */
    public function testSharedRules(): void
    {
        $access = $this->access();
        $record = $this->record('shared', null, null);

        $access->assertCanRead($record, new RequestActor(9, [], false));
        $access->assertCanWrite($record, new RequestActor(9, [], true));
        $this->expectException(BestiaryDeniedException::class);
        $access->assertCanWrite($record, new RequestActor(9, ['game.edit_all'], false));
    }

    /**
     * Игровую часть видит ведущий; контекст другой игры запрещён.
     *
     * @return void
     */
    public function testGameReadNeedsEditorAndContext(): void
    {
        $access = $this->access();
        $record = $this->record('game', null, 7);
        $gm = new RequestActor(5, [], false);

        $access->assertCanRead($record, $gm, 7);
        $this->expectException(BestiaryDeniedException::class);
        $access->assertCanRead($record, $gm, 8);
    }

    /**
     * Не ведущий не видит игровую часть.
     *
     * @return void
     */
    public function testGameReadDeniesNonEditor(): void
    {
        $access = $this->access();

        $this->expectException(BestiaryDeniedException::class);
        $access->assertCanRead($this->record('game', null, 7), new RequestActor(9, [], true));
    }

    /**
     * Завершённая игра читается ведущим, но не пишется.
     *
     * @return void
     */
    public function testCompletedGameIsReadOnly(): void
    {
        $access = $this->access(false);
        $record = $this->record('game', null, 7);

        $access->assertCanRead($record, new RequestActor(5, [], false));
        $this->expectException(BestiaryDeniedException::class);
        $access->assertCanWrite($record, new RequestActor(5, [], false));
    }

    /**
     * Создание в общей части требует bypass, в игровой — ведущего открытой игры.
     *
     * @return void
     */
    public function testCreateRules(): void
    {
        $access = $this->access();
        $access->assertCanCreate(BestiaryScope::Personal, new RequestActor(5, [], false), null);
        $access->assertCanCreate(BestiaryScope::Shared, new RequestActor(5, [], true), null);
        $access->assertCanCreate(BestiaryScope::Game, new RequestActor(5, [], false), 7);
        $this->expectException(BestiaryDeniedException::class);
        $access->assertCanCreate(BestiaryScope::Shared, new RequestActor(5, [], false), null);
    }

    /**
     * Игровая область без игры — ошибка входных данных.
     *
     * @return void
     */
    public function testGameScopeWithoutGameIsInvalid(): void
    {
        $access = $this->access();

        $this->expectException(BestiaryInvalidException::class);
        $access->assertCanCreate(BestiaryScope::Game, new RequestActor(5, [], false), null);
    }

    /**
     * Проверка прав с фиктивной игровой областью.
     *
     * @param bool $open Игра открыта.
     *
     * @return BestiaryAccess Проверка.
     */
    private function access(bool $open = true): BestiaryAccess
    {
        $scope = $this->createMock(IBestiaryGameScope::class);
        $scope->method('isGameEditor')->willReturnCallback(
            static fn (int $gameId, int $userId): bool => $gameId === 7 && $userId === 5,
        );
        $scope->method('isGameOpen')->willReturn($open);

        return new BestiaryAccess($scope);
    }

    /**
     * Строка существа.
     *
     * @param string $scope Область.
     * @param int|null $ownerId Владелец.
     * @param int|null $gameId Игра.
     *
     * @return BestiaryCreatureRecord Строка.
     */
    private function record(string $scope, ?int $ownerId, ?int $gameId): BestiaryCreatureRecord
    {
        return BestiaryCreatureRecord::fromNormalized([
            'id' => 1,
            'name' => 'Волк',
            'scope' => $scope,
            'owner_id' => $ownerId,
            'game_id' => $gameId,
            'base_race_code' => 'wolf',
            'source_creature_id' => null,
            'version' => ['choices' => [], 'spaceId' => 3, 'rulesRevision' => 2],
            'actual_version' => 1,
        ]);
    }
}
