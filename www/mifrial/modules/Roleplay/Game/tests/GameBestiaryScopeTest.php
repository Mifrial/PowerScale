<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedTable;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Repository\GameMemberRepository;
use Mifrial\Roleplay\Game\Service\GameBestiaryScope;
use PHPUnit\Framework\TestCase;

/**
 * Игровая область бестиария: ведущий, открытость и метки правил.
 */
final class GameBestiaryScopeTest extends TestCase
{
    /**
     * Владелец — ведущий даже без строки участника.
     *
     * @return void
     */
    public function testOwnerIsEditor(): void
    {
        $scope = $this->scope($this->game('draft'), null);

        self::assertTrue($scope->isGameEditor(7, 2));
        self::assertFalse($scope->isGameEditor(7, 9));
    }

    /**
     * gm — ведущий, player — нет.
     *
     * @return void
     */
    public function testGmIsEditor(): void
    {
        $scope = $this->scope($this->game('draft'), [7, 5, 'gm']);

        self::assertTrue($scope->isGameEditor(7, 5));
    }

    /**
     * Обычный участник не ведущий.
     *
     * @return void
     */
    public function testPlayerIsNotEditor(): void
    {
        $scope = $this->scope($this->game('draft'), [7, 5, 'player']);

        self::assertFalse($scope->isGameEditor(7, 5));
    }

    /**
     * Открытость зависит от статуса.
     *
     * @return void
     */
    public function testOpenDependsOnStatus(): void
    {
        self::assertTrue($this->scope($this->game('draft'), null)->isGameOpen(7));
        self::assertFalse($this->scope($this->game('completed'), null)->isGameOpen(7));
    }

    /**
     * Метки правил берутся из строки игры.
     *
     * @return void
     */
    public function testGameRules(): void
    {
        $scope = $this->scope($this->game('draft'), null);

        self::assertSame(
            ['spaceId' => 3, 'spaceCode' => 'world', 'revision' => 4],
            $scope->gameRules(7),
        );
    }

    /**
     * Нет игры — нет прав, открытости и меток.
     *
     * @return void
     */
    public function testMissingGame(): void
    {
        $games = $this->createMock(IGames::class);
        $games->method('get')->willThrowException(new GameNotFoundException());
        $scope = new GameBestiaryScope($games, $this->members(null));

        self::assertFalse($scope->isGameEditor(7, 2));
        self::assertFalse($scope->isGameOpen(7));
        self::assertNull($scope->gameRules(7));
    }

    /**
     * Собирает сценарий с заданной игрой и строкой участника.
     *
     * @param GameRecord $game Игра.
     * @param array{int, int, string}|null $member Участник: игра, пользователь, роль.
     *
     * @return GameBestiaryScope Сценарий.
     */
    private function scope(GameRecord $game, ?array $member): GameBestiaryScope
    {
        $games = $this->createMock(IGames::class);
        $games->method('get')->willReturn($game);

        return new GameBestiaryScope($games, $this->members($member));
    }

    /**
     * Репозиторий участников на одной строке.
     *
     * @param array{int, int, string}|null $member Участник или null.
     *
     * @return GameMemberRepository Репозиторий.
     */
    private function members(?array $member): GameMemberRepository
    {
        $row = null;
        if ($member !== null) {
            $row = [
                'id' => 11,
                'game_id' => $member[0],
                'user_id' => $member[1],
                'role' => $member[2],
            ];
        }

        $records = $this->createMock(IOpenedRecords::class);
        $records->method('getUnique')->willReturn($row);
        $table = $this->createMock(IOpenedTable::class);
        $table->method('records')->willReturn($records);
        $gateway = $this->createMock(ISmartTableGateway::class);
        $gateway->method('open')->willReturn($table);

        return new GameMemberRepository($gateway);
    }

    /**
     * Строка игры.
     *
     * @param string $status Статус.
     *
     * @return GameRecord Игра.
     */
    private function game(string $status): GameRecord
    {
        return GameRecord::fromNormalized([
            'id' => 7,
            'owner_id' => 2,
            'name' => 'Tale',
            'short_description' => '',
            'description' => '',
            'status' => $status,
            'visibility' => 'all',
            'join_policy' => 'anyone',
            'space_id' => 3,
            'space_code' => 'world',
            'rules_revision' => 4,
            'os_points_limit' => null,
            'ol_points_limit' => null,
            'or_points_limit' => null,
            'money_limit' => null,
            'whitelist' => [],
            'created_at' => DateTime::now(),
            'updated_at' => DateTime::now(),
        ]);
    }
}
