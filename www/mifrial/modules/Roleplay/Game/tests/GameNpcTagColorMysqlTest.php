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
 * Цвета тегов NPC: автозаполнение, пакетная смена и изоляция игр.
 */
final class GameNpcTagColorMysqlTest extends TestCase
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
     * Цвет создаётся автоматически, детерминирован и один на код игры.
     *
     * @return void
     */
    public function testAutoColorsAreGeneratedAndSharedPerGame(): void
    {
        $gameId = $this->prepareGame();
        $first = $this->createNpc($gameId, 'Ирвинг', ['Торговец', 'Информатор']);
        $colors = self::colorsOf($first['tags']);

        self::assertMatchesRegularExpression('/^#[0-9A-F]{6}$/', $colors['торговец']);
        self::assertMatchesRegularExpression('/^#[0-9A-F]{6}$/', $colors['информатор']);
        self::assertNotSame($colors['торговец'], $colors['информатор']);

        $detail = $this->dispatch('game.getNpc', ['gameId' => $gameId, 'npcId' => $first['npcId']]);
        self::assertSame($first['tags'], $detail['data']['tags']);

        $second = $this->createNpc($gameId, 'Страж', ['Торговец']);
        self::assertSame($colors['торговец'], self::colorsOf($second['tags'])['торговец']);

        $list = $this->npcList($gameId, ['withFacets' => true]);
        $facetColors = self::colorsOf($list['facets']['tags']);
        self::assertSame($colors['торговец'], $facetColors['торговец']);
        self::assertSame($colors['информатор'], $facetColors['информатор']);
    }

    /**
     * Смена цвета одним запросом видна у всех NPC игры, HEX upper case.
     *
     * @return void
     */
    public function testSetColorsChangesAllNpcsAndUppercasesHex(): void
    {
        $gameId = $this->prepareGame();
        $first = $this->createNpc($gameId, 'Ирвинг', ['Торговец', 'Информатор']);
        $second = $this->createNpc($gameId, 'Страж', ['Торговец']);
        $before = self::colorsOf($first['tags']);

        $response = $this->setColors($gameId, [['code' => 'торговец', 'color' => '#abcdef']]);
        self::assertSame([], $response['data']);

        foreach ([$first, $second] as $npc) {
            $detail = $this->dispatch('game.getNpc', ['gameId' => $gameId, 'npcId' => $npc['npcId']]);
            $colors = self::colorsOf($detail['data']['tags']);
            self::assertSame('#ABCDEF', $colors['торговец']);
            if ($npc['npcId'] === $first['npcId']) {
                self::assertSame($before['информатор'], $colors['информатор']);
            }
        }

        $list = $this->npcList($gameId, ['withFacets' => true]);
        self::assertSame('#ABCDEF', self::colorsOf($list['facets']['tags'])['торговец']);
    }

    /**
     * Невалидный ввод и чужой код не создают записей словаря.
     *
     * @return void
     */
    public function testRejectsInvalidPayload(): void
    {
        $gameId = $this->prepareGame();
        $created = $this->createNpc($gameId, 'Ирвинг', ['Торговец']);
        $original = self::colorsOf($created['tags'])['торговец'];

        $badHex = $this->setColors($gameId, [['code' => 'торговец', 'color' => 'ABCDEF']], false);
        self::assertSame('INVALID_PARAMS', $badHex['error']['code']);

        $unknownCode = $this->setColors($gameId, [['code' => 'невиданный', 'color' => '#123456']], false);
        self::assertSame('INVALID_PARAMS', $unknownCode['error']['code']);

        $duplicate = $this->setColors($gameId, [
            ['code' => 'торговец', 'color' => '#123456'],
            ['code' => 'торговец', 'color' => '#654321'],
        ], false);
        self::assertSame('INVALID_PARAMS', $duplicate['error']['code']);

        $emptyCode = $this->setColors($gameId, [['code' => '', 'color' => '#123456']], false);
        self::assertSame('INVALID_PARAMS', $emptyCode['error']['code']);

        $list = $this->npcList($gameId);
        self::assertSame($original, self::colorsOf($list['items'][0]['tags'])['торговец']);
    }

    /**
     * Игрок не может менять цвета; одинаковый код в разных играх независим.
     *
     * @return void
     */
    public function testPermissionsAndGameIsolation(): void
    {
        $gameId = $this->prepareGame();
        $otherGameId = $this->addGame($this->addWorldWithRevision('color-other-world')->getId(), 1);
        $first = $this->createNpc($gameId, 'Ирвинг', ['Торговец']);
        $other = $this->createNpc($otherGameId, 'Чужой', ['Торговец']);
        $otherColor = self::colorsOf($other['tags'])['торговец'];

        $playerId = $this->gameUserAccounts()->addFromInput(['login' => 'color-pl', 'name' => 'Pl']);
        $this->gameFacade()->addMember(NewGameMember::fromNormalized([
            'gameId' => $gameId,
            'userId' => $playerId,
            'role' => 'player',
        ]));
        $this->setActor($playerId, []);
        $denied = $this->setColors($gameId, [['code' => 'торговец', 'color' => '#111111']], false);
        self::assertSame('GAME_NOT_FOUND', $denied['error']['code']);

        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $this->setColors($gameId, [['code' => 'торговец', 'color' => '#222222']]);
        $updated = $this->dispatch('game.getNpc', ['gameId' => $gameId, 'npcId' => $first['npcId']]);
        self::assertSame('#222222', self::colorsOf($updated['data']['tags'])['торговец']);

        $otherList = $this->npcList($otherGameId);
        self::assertSame($otherColor, self::colorsOf($otherList['items'][0]['tags'])['торговец']);
    }

    /**
     * Игра с миром и актор-владелец.
     *
     * @return int Игра.
     */
    private function prepareGame(): int
    {
        $world = $this->addWorldWithRevision('color-world');
        $gameId = $this->addGame($world->getId(), 1);
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);

        return $gameId;
    }

    /**
     * Игра без актор-владельца.
     *
     * @param int $spaceId Мир.
     * @param int $rulesRevision Ревизия.
     *
     * @return int Игра.
     */
    private function addGame(int $spaceId, int $rulesRevision): int
    {
        return $this->gameFacade()->add(NewGame::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'name' => 'Color Tale',
            'status' => 'draft',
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
     * Создаёт NPC с тегами.
     *
     * @param int $gameId Игра.
     * @param string $name Имя.
     * @param array<int, string> $tags Теги.
     *
     * @return array<string, mixed> Ответ.
     */
    private function createNpc(int $gameId, string $name, array $tags): array
    {
        $response = $this->dispatch('game.createNpc', [
            'gameId' => $gameId,
            'name' => $name,
            'visibility' => ['scope' => 'all', 'userIds' => [], 'sections' => []],
            'tags' => $tags,
        ]);
        self::assertTrue($response['success'], json_encode($response));

        return $response['data'];
    }

    /**
     * Меняет цвета тегов.
     *
     * @param int $gameId Игра.
     * @param array<int, array<string, string>> $colors Цветы.
     * @param bool $expectSuccess Ждать успеха.
     *
     * @return array<string, mixed> Конверт.
     */
    private function setColors(int $gameId, array $colors, bool $expectSuccess = true): array
    {
        $response = $this->dispatch('game.setNpcTagColors', ['gameId' => $gameId, 'colors' => $colors]);
        if ($expectSuccess) {
            self::assertTrue($response['success'], json_encode($response));
        }

        return $response;
    }

    /**
     * Страница списка NPC.
     *
     * @param int $gameId Игра.
     * @param array<string, mixed> $extra Дополнительные поля.
     *
     * @return array<string, mixed> Ответ.
     */
    private function npcList(int $gameId, array $extra = []): array
    {
        $response = $this->dispatch('game.getNpcList', array_merge(['gameId' => $gameId], $extra));
        self::assertTrue($response['success'], json_encode($response));

        return $response['data'];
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
     * Цвета тегов по кодам.
     *
     * @param array<int, array<string, mixed>> $tags Теги.
     *
     * @return array<string, string> code → color.
     */
    private static function colorsOf(array $tags): array
    {
        $colors = [];
        foreach ($tags as $tag) {
            $code = $tag['code'] ?? null;
            $color = $tag['color'] ?? null;
            if (is_string($code) && is_string($color)) {
                $colors[$code] = $color;
            }
        }

        return $colors;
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
