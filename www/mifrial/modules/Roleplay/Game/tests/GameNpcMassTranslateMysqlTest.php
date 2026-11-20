<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Character\Interface\Container\ICharacterContainer;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Game\Dto\NewGameMember;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcTagColorRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcTagRepository;
use Mifrial\Roleplay\Game\Service\GameNpcDocument;
use Mifrial\Roleplay\Game\Service\GameNpcMassTranslate;
use Mifrial\Roleplay\Game\Service\GameNpcs;
use Mifrial\Roleplay\Game\Service\GameNpcTagColorPalette;
use Mifrial\Roleplay\Game\Service\GameNpcTagNormalizer;
use Mifrial\Roleplay\Game\Service\GameNpcTagWriter;
use Mifrial\Roleplay\Game\Service\GameNpcTranslate;
use Mifrial\Roleplay\Game\Service\GameNpcVisibility;
use Mifrial\Roleplay\Game\Service\GamePermissionKeys;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceRecord;
use PHPUnit\Framework\TestCase;

/**
 * Массовый перевод NPC: батчи, курсор, счётчики и guard.
 */
final class GameNpcMassTranslateMysqlTest extends TestCase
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
     * Курсор, счётчики и запись только неизменённого NPC.
     *
     * @return void
     */
    public function testBatchCountersAndCursor(): void
    {
        $world = $this->worldWithSecondRevision();
        $gameId = $this->addGame($world->getId(), 1);
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $clean = $this->createNpc($gameId, 'Clean');
        $changed = $this->createNpc($gameId, 'Changed');
        $this->tamper($changed);

        $this->updateGame($gameId, $world->getId(), 2);
        $actual = $this->createNpc($gameId, 'Actual');

        $sum = ['translated' => 0, 'unchanged' => 0, 'changed' => 0];
        $skipped = [];
        $cursor = 0;
        for ($batch = 0; $batch < 4; $batch++) {
            $result = $this->dispatch('game.translateNpcs', [
                'gameId' => $gameId,
                'cursorNpcId' => $cursor,
                'limit' => 1,
            ]);
            self::assertTrue($result['success'], json_encode($result));
            $data = $result['data'];
            self::assertSame($batch === 3, $data['done']);
            self::assertSame(3, $data['total']);
            foreach (array_keys($sum) as $key) {
                $sum[$key] += $data[$key];
            }
            $skipped = [...$skipped, ...$data['skipped']];
            $cursor = $data['nextCursorNpcId'];
        }

        self::assertSame(['translated' => 1, 'unchanged' => 1, 'changed' => 1], $sum);
        self::assertCount(1, $skipped);
        self::assertSame('Changed', $skipped[0]['name']);
        self::assertContains($skipped[0]['reason'], ['content_changed', 'report_problems']);
        self::assertSame(2, $this->versionOf($clean)['rulesRevision']);
        self::assertSame(2, $this->npcs()->getById($clean)->getActualVersion());
        self::assertSame(1, $this->versionOf($changed)['rulesRevision']);
        self::assertSame(2, $this->versionOf($actual)['rulesRevision']);

        $repeat = $this->dispatch('game.translateNpcs', ['gameId' => $gameId]);
        self::assertTrue($repeat['success'], json_encode($repeat));
        self::assertSame(0, $repeat['data']['translated']);
        self::assertSame(1, $repeat['data']['changed']);
        self::assertSame(2, $repeat['data']['unchanged']);
    }

    /**
     * Любой spaceCode, отличный от игрового, не переводится при любой ревизии.
     *
     * @return void
     */
    public function testForeignSpaceCodeIsChanged(): void
    {
        $world = $this->worldWithSecondRevision();
        $gameId = $this->addGame($world->getId(), 1);
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $sameRevision = $this->createNpc($gameId, 'SameRev');
        $oldRevision = $this->createNpc($gameId, 'OldRev');

        $this->updateGame($gameId, $world->getId(), 2);
        $this->setSpaceCode($sameRevision, 'foreign');
        $this->setSpaceCode($oldRevision, 'foreign');
        $before = $this->npcs()->getById($oldRevision)->getActualVersion();

        $result = $this->dispatch('game.translateNpcs', ['gameId' => $gameId, 'limit' => 50]);
        self::assertTrue($result['success'], json_encode($result));
        self::assertSame(0, $result['data']['translated']);
        self::assertSame(2, $result['data']['changed']);
        self::assertCount(2, $result['data']['skipped']);
        foreach ($result['data']['skipped'] as $skip) {
            self::assertSame('foreign_space', $skip['reason']);
        }
        self::assertSame($before, $this->npcs()->getById($oldRevision)->getActualVersion());
        self::assertSame(1, $this->versionOf($oldRevision)['rulesRevision']);
    }

    /**
     * Сессия и неверные параметры отказывают.
     *
     * @return void
     */
    public function testSessionAndValidationGuards(): void
    {
        $world = $this->worldWithSecondRevision();
        $gameId = $this->addGame($world->getId(), 1);
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $this->createNpc($gameId, 'Clean');
        $this->updateGame($gameId, $world->getId(), 2);

        foreach ([0, 51] as $limit) {
            $invalid = $this->dispatch('game.translateNpcs', ['gameId' => $gameId, 'limit' => $limit]);
            self::assertSame('INVALID_PARAMS', $invalid['error']['code']);
        }
        $negative = $this->dispatch('game.translateNpcs', ['gameId' => $gameId, 'cursorNpcId' => -1]);
        self::assertSame('INVALID_PARAMS', $negative['error']['code']);

        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $during = $this->dispatch('game.translateNpcs', ['gameId' => $gameId]);
        self::assertSame('GAME_INVALID', $during['error']['code']);
        $this->dispatch('game.stopSession', ['gameId' => $gameId]);
    }

    /**
     * Предпросмотр перевода возвращает отчёт и не меняет строку.
     *
     * @return void
     */
    public function testPreviewIsReadOnly(): void
    {
        $world = $this->worldWithSecondRevision();
        $gameId = $this->addGame($world->getId(), 1);
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $npcId = $this->createNpc($gameId, 'Preview');
        $this->updateGame($gameId, $world->getId(), 2);

        $before = $this->npcs()->getById($npcId)->getActualVersion();
        $result = $this->dispatch('game.previewNpcTranslation', ['npcId' => $npcId]);
        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('ok', $result['data']['kind']);
        self::assertSame([], $result['data']['problems']);
        self::assertIsArray($result['data']['changes']);
        self::assertSame($this->versionOf($npcId)['sheet'], $result['data']['before']['sheet']);
        self::assertArrayHasKey('choices', $result['data']['after']);
        self::assertArrayHasKey('sheet', $result['data']['after']);
        self::assertSame($before, $this->npcs()->getById($npcId)->getActualVersion());
        self::assertSame(1, $this->versionOf($npcId)['rulesRevision']);
    }

    /**
     * Предпросмотр объясняет расхождение словами, а не путями полей.
     *
     * @return void
     */
    public function testPreviewExplainsReadably(): void
    {
        $world = $this->worldWithSecondRevision();
        $gameId = $this->addGame($world->getId(), 1);
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $npcId = $this->createNpc($gameId, 'Explain');
        $this->updateGame($gameId, $world->getId(), 2);

        $record = $this->npcs()->getById($npcId);
        $version = $record->getVersion();
        $version['sheet']['characteristics'][] = [
            'characteristicCode' => 'custom-stat',
            'ruleCode' => 'custom-stat',
            'base' => ['base' => 3, 'size' => 0],
            'value' => ['base' => 3, 'size' => -3],
            'delta' => -9,
            'modifiers' => [['sourceRuleCode' => 'custom-source', 'delta' => -9]],
        ];
        $this->npcs()->replaceVersion($npcId, $version, $record->getActualVersion());

        $result = $this->dispatch('game.previewNpcTranslation', ['npcId' => $npcId]);
        self::assertTrue($result['success'], json_encode($result));
        self::assertNotEmpty($result['data']['changes']);
        self::assertStringContainsString('удалено', $result['data']['changes'][0]);
        self::assertStringNotContainsString('sheet.', $result['data']['changes'][0]);
    }

    /**
     * CAS-конфликт гасится перечиткой: доехал ли конкурент до целевой ревизии.
     *
     * @return void
     */
    public function testConflictOutcomeUsesFreshVersion(): void
    {
        $world = $this->worldWithSecondRevision();
        $gameId = $this->addGame($world->getId(), 1);
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $reachedTarget = $this->createNpc($gameId, 'Reached');
        $stayedBehind = $this->createNpc($gameId, 'Behind');
        $this->updateGame($gameId, $world->getId(), 2);

        $game = $this->gameFacade()->get($gameId);
        $stale = $this->npcs()->getById($reachedTarget);
        $target = $stale->getVersion();
        $target['rulesRevision'] = 2;
        $this->npcs()->replaceVersion($reachedTarget, $target, $stale->getActualVersion());
        self::assertSame('translated', $this->massTranslate()->translateIfUnchanged($stale, $game));

        $stale = $this->npcs()->getById($stayedBehind);
        $this->tamper($stayedBehind);
        self::assertSame('changed', $this->massTranslate()->translateIfUnchanged($stale, $game));
    }

    /**
     * Завершённая игра не переводится.
     *
     * @return void
     */
    public function testCompletedGameIsRejected(): void
    {
        $world = $this->worldWithSecondRevision();
        $gameId = $this->addGame($world->getId(), 1);
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $this->createNpc($gameId, 'Clean');
        $this->updateGame($gameId, $world->getId(), 2, 'completed');

        $result = $this->dispatch('game.translateNpcs', ['gameId' => $gameId]);
        self::assertSame('GAME_INVALID', $result['error']['code']);
    }

    /**
     * Права: player не видит action, gm и edit_all проходят.
     *
     * @return void
     */
    public function testPermissions(): void
    {
        $world = $this->worldWithSecondRevision();
        $gameId = $this->addGame($world->getId(), 1);
        $playerId = $this->gameUserAccounts()->addFromInput(['login' => 'pl', 'name' => 'Pl']);
        $gmId = $this->gameUserAccounts()->addFromInput(['login' => 'gm', 'name' => 'Gm']);
        $this->gameFacade()->addMember(NewGameMember::fromNormalized([
            'gameId' => $gameId,
            'userId' => $playerId,
            'role' => 'player',
        ]));
        $this->gameFacade()->addMember(NewGameMember::fromNormalized([
            'gameId' => $gameId,
            'userId' => $gmId,
            'role' => 'gm',
        ]));
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $this->createNpc($gameId, 'Clean');
        $this->updateGame($gameId, $world->getId(), 2);

        $this->setActor($playerId, []);
        $denied = $this->dispatch('game.translateNpcs', ['gameId' => $gameId]);
        self::assertSame('GAME_NOT_FOUND', $denied['error']['code']);

        $this->setActor($gmId, []);
        self::assertTrue($this->dispatch('game.translateNpcs', ['gameId' => $gameId])['success']);
        $this->setActor($playerId, [GamePermissionKeys::EDIT_ALL]);
        self::assertTrue($this->dispatch('game.translateNpcs', ['gameId' => $gameId])['success']);
    }

    /**
     * Мир с второй ревизией.
     *
     * @return RuleSpaceRecord Мир.
     */
    private function worldWithSecondRevision(): RuleSpaceRecord
    {
        $world = $this->addWorldWithRevision('razrabotka');
        $this->gameRuleSpaces()->commit($world->getId(), [
            RuleCommitEntry::put('note', new RuleVersionBody('trait', 'Note', '', [], [], [], 'needs_work')),
        ]);

        return $world;
    }

    /**
     * Черновик игры.
     *
     * @param int $spaceId Мир.
     * @param int $rulesRevision Ревизия.
     *
     * @return int id игры.
     */
    private function addGame(int $spaceId, int $rulesRevision): int
    {
        return $this->gameFacade()->add(NewGame::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'name' => 'Tale',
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
     * Создаёт NPC через action.
     *
     * @param int $gameId Игра.
     * @param string $name Имя.
     *
     * @return int id NPC.
     */
    private function createNpc(int $gameId, string $name): int
    {
        $created = $this->dispatch('game.createNpc', [
            'gameId' => $gameId,
            'name' => $name,
            'visibility' => ['scope' => 'gm', 'userIds' => [], 'sections' => []],
        ]);
        self::assertTrue($created['success'], json_encode($created));

        return (int) $created['data']['npcId'];
    }

    /**
     * Переводит игру на ревизию.
     *
     * @param int $gameId Игра.
     * @param int $spaceId Мир.
     * @param int $revision Ревизия.
     * @param string $status Статус.
     *
     * @return void
     */
    private function updateGame(int $gameId, int $spaceId, int $revision, string $status = 'draft'): void
    {
        $updated = $this->dispatch('game.update', [
            'id' => $gameId,
            'name' => 'Tale',
            'status' => $status,
            'visibility' => 'all',
            'joinPolicy' => 'anyone',
            'spaceId' => $spaceId,
            'rulesRevision' => $revision,
            'osPointsLimit' => null,
            'olPointsLimit' => null,
            'orPointsLimit' => null,
            'moneyLimit' => null,
        ]);
        self::assertTrue($updated['success'], json_encode($updated));
    }

    /**
     * Портит choices строки: неизвестный в target ability даёт изменения при ремапе.
     *
     * @param int $npcId NPC.
     *
     * @return void
     */
    private function tamper(int $npcId): void
    {
        $record = $this->npcs()->getById($npcId);
        $version = $record->getVersion();
        $version['choices']['abilities'][] = ['ruleCode' => 'unknown-rule', 'level' => 1];
        $this->npcs()->replaceVersion($npcId, $version, $record->getActualVersion());
    }

    /**
     * Подменяет spaceCode в сохранённом листе.
     *
     * @param int $npcId NPC.
     * @param string $spaceCode Код.
     *
     * @return void
     */
    private function setSpaceCode(int $npcId, string $spaceCode): void
    {
        $record = $this->npcs()->getById($npcId);
        $version = $record->getVersion();
        $version['spaceCode'] = $spaceCode;
        $this->npcs()->replaceVersion($npcId, $version, $record->getActualVersion());
    }

    /**
     * Сохранённый лист NPC.
     *
     * @param int $npcId NPC.
     *
     * @return array<string, mixed> Лист.
     */
    private function versionOf(int $npcId): array
    {
        return $this->npcs()->getById($npcId)->getVersion();
    }

    /**
     * Репозиторий NPC.
     *
     * @return GameNpcRepository Репозиторий.
     */
    private function npcs(): GameNpcRepository
    {
        $gateway = $this->gameApplication()->getLocator()
            ->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);

        return new GameNpcRepository($gateway);
    }

    /**
     * Настоящий батч на тех же портах, что и action.
     *
     * @return GameNpcMassTranslate Сервис.
     */
    private function massTranslate(): GameNpcMassTranslate
    {
        $locator = $this->gameApplication()->getLocator();
        $engines = $locator->get(ICharacterContainer::class)->get(ICharacterSheetEngines::class);
        self::assertInstanceOf(ICharacterSheetEngines::class, $engines);
        $gateway = $locator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $repository = new GameNpcRepository($gateway);
        $documents = new GameNpcDocument();
        $translator = new GameNpcTranslate($engines, $documents, $repository);
        $tagRepository = new GameNpcTagRepository($gateway);
        $normalizer = new GameNpcTagNormalizer();
        $colors = new GameNpcTagColorRepository($gateway, new GameNpcTagColorPalette(), $normalizer);
        $npcs = new GameNpcs(
            $repository,
            $this->gameFacade(),
            $translator,
            $gateway,
            new GameNpcTagWriter($tagRepository, $colors, $normalizer, $gateway),
            new GameNpcVisibility(),
        );

        return new GameNpcMassTranslate($npcs, $translator, $repository, $documents);
    }

    /**
     * Актор HTTP.
     *
     * @param int $userId Учётка.
     * @param array<int, string> $keys Ключи.
     *
     * @return void
     */
    private function setActor(int $userId, array $keys): void
    {
        self::assertInstanceOf(IRequestContext::class, $this->requestContext);
        $this->requestContext->setActor(new RequestActor($userId, $keys, false));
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
