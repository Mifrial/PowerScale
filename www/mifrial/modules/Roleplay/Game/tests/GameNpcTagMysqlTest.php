<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Game\Dto\NewGameMember;
use Mifrial\Roleplay\Game\Service\GamePermissionKeys;
use PHPUnit\Framework\TestCase;

/**
 * Теги NPC и серверный список: запись, поиск, видимость и курсор.
 */
final class GameNpcTagMysqlTest extends TestCase
{
    use GameMysqlFixture;

    private ?IRequestContext $requestContext = null;

    /**
     * MySQL или skip.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->connectGameMysql();
        $requestContext = $this->gameApplication()->getLocator()->get(IKernelContainer::class)->get(IRequestContext::class);
        self::assertInstanceOf(IRequestContext::class, $requestContext);
        $this->requestContext = $requestContext;
    }

    /**
     * Создание пишет теги, detail и список отдают метки, дубли по code не множатся.
     *
     * @return void
     */
    public function testCreateStoresTagsAndDetailReturnsLabels(): void
    {
        $gameId = $this->prepareGame();
        $created = $this->createNpc($gameId, 'Ирвинг', ['Торговец', 'торговец', ' Информатор ']);
        self::assertSame(['Торговец', 'Информатор'], array_column($created['tags'], 'label'));
        self::assertSame(['code', 'label', 'color'], array_keys($created['tags'][0]));
        self::assertMatchesRegularExpression('/^#[0-9A-F]{6}$/', $created['tags'][0]['color']);

        $detail = $this->dispatch('game.getNpc', ['gameId' => $gameId, 'npcId' => $created['npcId']]);
        self::assertSame($created['tags'], $detail['data']['tags']);

        $list = $this->npcList($gameId);
        self::assertCount(1, $list['items']);
        self::assertSame($created['tags'], $list['items'][0]['tags']);
        self::assertSame(
            [
                'id',
                'name',
                'actualVersion',
                'tags',
                'rulesRevision',
                'spaceCode',
                'batchId',
                'creatureId',
                'folderCode',
                'sortOrder',
                'dead',
            ],
            array_keys($list['items'][0]),
        );
        self::assertNull($list['items'][0]['batchId']);
        self::assertNull($list['items'][0]['creatureId']);
    }

    /**
     * Update заменяет теги; отсутствие ключа сохраняет; пустой массив очищает.
     *
     * @return void
     */
    public function testUpdateReplacesKeepsAndClearsTags(): void
    {
        $gameId = $this->prepareGame();
        $created = $this->createNpc($gameId, 'Ирвинг', ['Торговец', 'Информатор']);

        $replaced = $this->updateNpc($gameId, $created, ['Антагонист']);
        self::assertSame(['Антагонист'], array_column($replaced['tags'], 'label'));

        $kept = $this->updateNpc($gameId, $replaced, null);
        self::assertSame(['Антагонист'], array_column($kept['tags'], 'label'));

        $cleared = $this->updateNpc($gameId, $kept, []);
        self::assertSame([], $cleared['tags']);
        self::assertSame([], $this->npcList($gameId)['items'][0]['tags']);
    }

    /**
     * CAS-конфликт и conflicts сборки не меняют теги.
     *
     * @return void
     */
    public function testConflictDoesNotWriteTags(): void
    {
        $gameId = $this->prepareGame();
        $created = $this->createNpc($gameId, 'Ирвинг', ['Торговец']);

        $stale = $this->updateNpc($gameId, $created, ['Антагонист'], 99, false);
        self::assertSame('GAME_CONFLICT', $stale['error']['code']);
        self::assertSame(['Торговец'], array_column($this->npcList($gameId)['items'][0]['tags'], 'label'));

        $badChoices = $created['version']['choices'];
        $badChoices['raceCode'] = 'ghost';
        $conflict = $this->dispatch('game.updateNpc', [
            'gameId' => $gameId,
            'npcId' => $created['npcId'],
            'name' => 'Ирвинг',
            'visibility' => $created['visibility'],
            'choices' => $badChoices,
            'sheet' => $created['version']['sheet'],
            'expectedNpcActualVersion' => $created['actualVersion'],
            'tags' => ['Антагонист'],
        ]);
        self::assertSame('conflicts', $conflict['data']['kind'] ?? null);
        self::assertSame(['Торговец'], array_column($this->npcList($gameId)['items'][0]['tags'], 'label'));
    }

    /**
     * Точные теги — AND, подстрока — OR по имени и тегам, `%` не wildcard.
     *
     * @return void
     */
    public function testFiltersByTagsAndQuery(): void
    {
        $gameId = $this->prepareGame();
        $this->createNpc($gameId, 'Торговец Ирвинг', ['Торговец', 'Информатор']);
        $this->createNpc($gameId, 'Стражник', ['Торговец']);
        $this->createNpc($gameId, '50% скидка', ['Скидка']);

        $and = $this->npcList($gameId, ['tags' => ['Торговец', 'Информатор']]);
        self::assertSame(['Торговец Ирвинг'], array_column($and['items'], 'name'));

        $byName = $this->npcList($gameId, ['query' => 'страж']);
        self::assertSame(['Стражник'], array_column($byName['items'], 'name'));

        $byTag = $this->npcList($gameId, ['query' => 'информатор']);
        self::assertSame(['Торговец Ирвинг'], array_column($byTag['items'], 'name'));

        $literal = $this->npcList($gameId, ['query' => '%']);
        self::assertSame(['50% скидка'], array_column($literal['items'], 'name'));
    }

    /**
     * Скрытый NPC не съедает слот, курсор идёт по последней просмотренной сырой строке.
     *
     * @return void
     */
    public function testVisibilityBeforePaginationAndCursor(): void
    {
        $gameId = $this->prepareGame('recruiting');
        $playerId = $this->addPlayer($gameId);
        $first = $this->createNpc($gameId, 'Видимый 1');
        $hidden = $this->createNpc($gameId, 'Скрытый', [], 'gm');
        $second = $this->createNpc($gameId, 'Видимый 2');
        $third = $this->createNpc($gameId, 'Видимый 3');

        $this->setActor($playerId, []);
        $page = $this->npcList($gameId, ['limit' => 2]);
        self::assertSame(['Видимый 1', 'Видимый 2'], array_column($page['items'], 'name'));
        self::assertSame((string) $second['npcId'], $page['nextCursor']);
        self::assertTrue($hidden['npcId'] > $first['npcId'] && $hidden['npcId'] < $second['npcId']);

        $next = $this->npcList($gameId, ['limit' => 2, 'cursor' => $page['nextCursor']]);
        self::assertSame(['Видимый 3'], array_column($next['items'], 'name'));
        self::assertNull($next['nextCursor']);

        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $all = $this->npcList($gameId, ['limit' => 1]);
        self::assertSame(['Видимый 1'], array_column($all['items'], 'name'));
        self::assertSame((string) $first['npcId'], $all['nextCursor']);
        self::assertTrue($hidden['npcId'] > $first['npcId']);
        self::assertTrue($third['npcId'] > $second['npcId']);
    }

    /**
     * facets по запросу и по одной на code; лимит 200 принимается.
     *
     * @return void
     */
    public function testFacetsAndLimits(): void
    {
        $gameId = $this->prepareGame();
        $this->createNpc($gameId, 'Ирвинг', ['Торговец', 'Информатор']);
        $this->createNpc($gameId, 'Страж', ['Торговец', 'Антагонист']);

        $with = $this->npcList($gameId, ['withFacets' => true]);
        self::assertSame(['Антагонист', 'Информатор', 'Торговец'], array_column($with['facets']['tags'], 'label'));
        self::assertSame(['code', 'label', 'color'], array_keys($with['facets']['tags'][0]));
        self::assertMatchesRegularExpression('/^#[0-9A-F]{6}$/', $with['facets']['tags'][0]['color']);

        $without = $this->npcList($gameId);
        self::assertArrayNotHasKey('facets', $without);

        $big = $this->npcList($gameId, ['limit' => 200]);
        self::assertCount(2, $big['items']);

        $invalid = $this->npcList($gameId, ['limit' => 201], false);
        self::assertSame('INVALID_PARAMS', $invalid['error']['code']);
    }

    /**
     * Теги другой игры в поиск не попадают.
     *
     * @return void
     */
    public function testOtherGameIsNotMatched(): void
    {
        $gameId = $this->prepareGame();
        $world = $this->addWorldWithRevision('other-world');
        $otherGameId = $this->addGame($world->getId(), 1);
        $this->createNpc($otherGameId, 'Чужой', ['Торговец']);
        $this->createNpc($gameId, 'Свой');

        $result = $this->npcList($gameId, ['tags' => ['Торговец']]);
        self::assertSame([], $result['items']);
    }

    /**
     * Игра с миром и актор-владелец.
     *
     * @param string $status Статус игры.
     *
     * @return int Игра.
     */
    private function prepareGame(string $status = 'draft'): int
    {
        $world = $this->addWorldWithRevision('tag-world');
        $gameId = $this->addGame($world->getId(), 1, $status);
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);

        return $gameId;
    }

    /**
     * Игрок-участник игры.
     *
     * @param int $gameId Игра.
     *
     * @return int Id учётки.
     */
    private function addPlayer(int $gameId): int
    {
        $playerId = $this->gameUserAccounts()->addFromInput(['login' => 'pl', 'name' => 'Pl']);
        $this->gameFacade()->addMember(NewGameMember::fromNormalized([
            'gameId' => $gameId,
            'userId' => $playerId,
            'role' => 'player',
        ]));

        return $playerId;
    }

    /**
     * Создаёт NPC с тегами.
     *
     * @param int $gameId Игра.
     * @param string $name Имя.
     * @param array<int, string> $tags Теги.
     * @param string $scope Область видимости.
     *
     * @return array<string, mixed> Ответ.
     */
    private function createNpc(int $gameId, string $name, array $tags = [], string $scope = 'all'): array
    {
        $response = $this->dispatch('game.createNpc', [
            'gameId' => $gameId,
            'name' => $name,
            'visibility' => ['scope' => $scope, 'userIds' => [], 'sections' => []],
            'tags' => $tags,
        ]);
        self::assertTrue($response['success'], json_encode($response));

        return $response['data'];
    }

    /**
     * Обновляет NPC; null тегов — не передавать ключ.
     *
     * @param int $gameId Игра.
     * @param array<string, mixed> $created Текущая строка.
     * @param array<int, string>|null $tags Теги или null.
     * @param int|null $expectedVersion CAS.
     * @param bool $expectSuccess Ждать успеха.
     *
     * @return array<string, mixed> Ответ.
     */
    private function updateNpc(
        int $gameId,
        array $created,
        ?array $tags,
        ?int $expectedVersion = null,
        bool $expectSuccess = true,
    ): array {
        $payload = [
            'gameId' => $gameId,
            'npcId' => $created['npcId'],
            'name' => $created['name'],
            'visibility' => $created['visibility'],
            'choices' => $created['version']['choices'],
            'sheet' => $created['version']['sheet'],
            'expectedNpcActualVersion' => $expectedVersion ?? $created['actualVersion'],
        ];
        if ($tags !== null) {
            $payload['tags'] = $tags;
        }

        $response = $this->dispatch('game.updateNpc', $payload);
        if ($expectSuccess) {
            self::assertTrue($response['success'], json_encode($response));
        }

        return $response['data'] ?? $response;
    }

    /**
     * Страница списка NPC.
     *
     * @param int $gameId Игра.
     * @param array<string, mixed> $extra Дополнительные поля.
     *
     * @return array<string, mixed> Ответ.
     */
    private function npcList(int $gameId, array $extra = [], bool $expectSuccess = true): array
    {
        $response = $this->dispatch('game.getNpcList', array_merge(['gameId' => $gameId], $extra));
        if ($expectSuccess) {
            self::assertTrue($response['success'], json_encode($response));
        }

        return $response['data'] ?? $response;
    }

    /**
     * Тело игры.
     *
     * @param int $spaceId Мир.
     * @param int $rulesRevision Ревизия.
     * @param string $status Статус.
     *
     * @return int Игра.
     */
    private function addGame(int $spaceId, int $rulesRevision, string $status = 'draft'): int
    {
        return $this->gameFacade()->add(NewGame::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'name' => 'Tale',
            'status' => $status,
            'visibility' => 'all',
            'joinPolicy' => 'anyone',
            'spaceId' => $spaceId,
            'rulesRevision' => $rulesRevision,
            'osPointsLimit' => null,
            'olPointsLimit' => null,
            'orPointsLimit' => null,
            'moneyLimit' => null,
        ]));
    }

    /**
     * Актор HTTP.
     *
     * @param int $userId Учётка.
     * @param array<int, string> $permissionKeys Ключи.
     *
     * @return void
     */
    private function setActor(int $userId, array $permissionKeys): void
    {
        self::assertInstanceOf(IRequestContext::class, $this->requestContext);
        $this->requestContext->setActor(new RequestActor($userId, $permissionKeys, false));
    }

    /**
     * Action.
     *
     * @param string $action Код.
     * @param mixed $payload Тело.
     *
     * @return array<string, mixed> Конверт.
     */
    private function dispatch(string $action, mixed $payload): array
    {
        return $this->gameApplication()->dispatch($action, $payload)->toArray();
    }
}
