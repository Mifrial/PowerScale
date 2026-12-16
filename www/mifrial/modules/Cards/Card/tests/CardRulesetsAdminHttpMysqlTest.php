<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests;

use Mifrial\Cards\Card\Constant\CardPermissionKeys;
use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Setup\SeedDkiManifestStep;
use Mifrial\Cards\Card\Table\CardRulesetTable;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\Kernel\Interface\Service\IApplication;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Tests\Support\MysqlSchemaFixture;
use PHPUnit\Framework\TestCase;

final class CardRulesetsAdminHttpMysqlTest extends TestCase
{
    use MysqlSchemaFixture;

    private ?IApplication $application = null;

    private ?IRequestContext $requestContext = null;

    private ?ISmartTableGateway $gateway = null;

    /**
     * MySQL или skip; ставит card_ruleset.
     *
     * @return void
     */
    protected function setUp(): void
    {
        try {
            $this->connectPorts();
        } catch (DatabaseException $exception) {
            self::markTestSkipped($exception->getErrorCode() . ': MySQL is not available for admin tests');
        }

        $connection = $this->connection();
        $gateway = $this->gateway();
        $this->prepareMysql(
            $connection,
            'cards_admin_rulesets',
            ['card_ruleset'],
            static function () use ($gateway): void {
                $schema = $gateway->open(CardRulesetTable::class)->schema();
                if (!$schema->exists()) {
                    $schema->createTable();
                }
            },
        );
    }

    /**
     * Сносит card_ruleset после теста.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if (!$this->gateway instanceof ISmartTableGateway) {
            return;
        }

        $schema = $this->gateway->open(CardRulesetTable::class)->schema();
        if ($schema->exists()) {
            $schema->deleteTable();
        }
    }

    /**
     * Права, CRUD и мягкая активность систем.
     *
     * @return void
     */
    public function testAuthCrudAndActive(): void
    {
        $this->setActor(0);
        self::assertSame('AUTH_REQUIRED', $this->dispatch('cardRuleset.getList', null)['error']['code']);
        $this->setActor(1);
        self::assertSame('AUTH_DENIED', $this->dispatch('cardRuleset.getList', null)['error']['code']);
        $this->setActor(1, [CardPermissionKeys::RULESET_MANAGE]);
        $empty = $this->dispatch('cardRuleset.getList', null);
        self::assertTrue($empty['success']);
        self::assertSame([], $empty['data']);

        $created = $this->dispatch('cardRuleset.create', ['manifest' => DuelManifest::data()]);
        self::assertTrue($created['success']);
        $id = $created['data']['id'];
        self::assertSame('duel', $created['data']['code']);
        self::assertTrue($created['data']['active']);
        self::assertSame(['id', 'code', 'active', 'manifest'], array_keys($created['data']));
        self::assertTrue($created['data']['manifest']['types'][0]['fields'][0]['active']);
        self::assertTrue($created['data']['manifest']['tokenTypes'][0]['active']);

        self::assertSame('CARD_INVALID', $this->dispatch('cardRuleset.create', [
            'manifest' => DuelManifest::data(),
        ])['error']['code']);
        self::assertSame('CARD_MANIFEST_INVALID', $this->dispatch('cardRuleset.create', [
            'manifest' => new JsonObject([]),
        ])['error']['code']);
        self::assertSame('CARD_MANIFEST_INVALID', $this->dispatch('cardRuleset.create', [
            'manifest' => 'bad',
        ])['error']['code']);
        self::assertSame('INVALID_PARAMS', $this->dispatch('cardRuleset.get', ['id' => $id, 'extra' => 1])['error']['code']);
        self::assertSame('INVALID_PARAMS', $this->dispatch('cardRuleset.get', ['id' => $id, 'manifest' => new JsonObject([])])['error']['code']);

        $changed = DuelManifest::data();
        $changed['title'] = 'Дуэль 2';
        $updated = $this->dispatch('cardRuleset.update', ['id' => $id, 'manifest' => $changed]);
        self::assertTrue($updated['success']);
        self::assertSame('Дуэль 2', $updated['data']['manifest']['title']);

        $codeChanged = $changed;
        $codeChanged['code'] = 'other';
        self::assertSame('CARD_MANIFEST_INVALID', $this->dispatch('cardRuleset.update', [
            'id' => $id,
            'manifest' => $codeChanged,
        ])['error']['code']);

        $inactive = $this->dispatch('cardRuleset.setActive', ['id' => $id, 'active' => false]);
        self::assertTrue($inactive['success']);
        self::assertFalse($inactive['data']['active']);
        $list = $this->dispatch('cardRuleset.getList', null);
        self::assertCount(1, $list['data']);
        self::assertFalse($list['data'][0]['active']);
        self::assertSame($id, $this->dispatch('cardRuleset.get', ['id' => $id])['data']['id']);
        self::assertSame('CARD_NOT_FOUND', $this->dispatch('cardRuleset.get', ['id' => 999])['error']['code']);
        $this->setActor(0);
        self::assertSame([], $this->dispatch('card.getRulesets', null)['data']);
        $byCode = $this->dispatch('card.getRulesetByCode', ['code' => 'duel']);
        self::assertFalse($byCode['data']['active']);
    }

    /**
     * Конфликты удаления кодов и пар с деталями.
     *
     * @return void
     */
    public function testConflictDetailsForPairs(): void
    {
        $this->setActor(1, [CardPermissionKeys::RULESET_MANAGE]);
        $id = $this->dispatch('cardRuleset.create', ['manifest' => DuelManifest::data()])['data']['id'];
        $data = DuelManifest::data();
        array_splice($data['modes'][0]['zones'], 3, 1);
        $zoneConflict = $this->dispatch('cardRuleset.update', ['id' => $id, 'manifest' => $data]);
        self::assertSame('CARD_RULESET_CONFLICT', $zoneConflict['error']['code']);
        self::assertSame('zone', $zoneConflict['error']['details']['kind']);
        self::assertSame('board', $zoneConflict['error']['details']['code']);
        self::assertSame('arena', $zoneConflict['error']['details']['modeCode']);

        $data = DuelManifest::data();
        unset($data['types'][0]['fields'][3]);
        $data['types'][0]['fields'] = array_values($data['types'][0]['fields']);
        foreach ($data['types'][0]['layout'] as &$slot) {
            $slot['fields'] = array_values(array_filter(
                $slot['fields'],
                static fn (string $fieldCode): bool => $fieldCode !== 'elite',
            ));
        }
        unset($slot);
        $fieldConflict = $this->dispatch('cardRuleset.update', ['id' => $id, 'manifest' => $data]);
        self::assertSame('CARD_RULESET_CONFLICT', $fieldConflict['error']['code']);
        self::assertSame('field', $fieldConflict['error']['details']['kind']);
        self::assertSame('elite', $fieldConflict['error']['details']['code']);
        self::assertSame('fighter', $fieldConflict['error']['details']['typeCode']);

        $data = DuelManifest::data();
        $board = $data['modes'][0]['zones'][3];
        array_splice($data['modes'][0]['zones'], 3, 1);
        $data['modes'][] = ['code' => 'other', 'title' => 'Другой', 'zones' => [$board]];
        $moved = $this->dispatch('cardRuleset.update', ['id' => $id, 'manifest' => $data]);
        self::assertSame('CARD_RULESET_CONFLICT', $moved['error']['code']);
        self::assertSame('zone', $moved['error']['details']['kind']);
        self::assertSame('arena', $moved['error']['details']['modeCode']);

        $soft = DuelManifest::data();
        $soft['modes'][0]['active'] = false;
        $soft['types'][1]['active'] = false;
        $soft['types'][0]['fields'][3]['active'] = false;
        $soft['tokenTypes'][1]['active'] = false;
        $ok = $this->dispatch('cardRuleset.update', ['id' => $id, 'manifest' => $soft]);
        self::assertTrue($ok['success']);
        self::assertFalse($ok['data']['manifest']['modes'][0]['active']);
        self::assertFalse($ok['data']['manifest']['tokenTypes'][1]['active']);
    }

    /**
     * Seed DKI не перезаписывает админскую правку; битый stored — CARD_MANIFEST_INVALID.
     *
     * @return void
     */
    public function testSeedDoesNotOverwriteAdminEditAndBrokenStored(): void
    {
        $this->setActor(1, [CardPermissionKeys::RULESET_MANAGE]);
        $created = $this->dispatch('cardRuleset.create', ['manifest' => DkiManifest::data()]);
        $id = $created['data']['id'];
        $data = $created['data']['manifest'];
        $data['title'] = 'DKI правленый';
        self::assertTrue($this->dispatch('cardRuleset.update', ['id' => $id, 'manifest' => $data])['success']);
        self::assertTrue($this->dispatch('cardRuleset.setActive', ['id' => $id, 'active' => false])['success']);
        $manifests = $this->application()->getLocator()->get(ICardContainer::class)
            ->get(IRuleSetManifests::class);
        self::assertInstanceOf(IRuleSetManifests::class, $manifests);
        (new SeedDkiManifestStep($manifests))->run();
        $record = $this->dispatch('cardRuleset.get', ['id' => $id]);
        self::assertSame('DKI правленый', $record['data']['manifest']['title']);
        self::assertFalse($record['data']['active']);

        $this->gateway()->open(CardRulesetTable::class)->records()->update($id, ['manifest' => ['code' => 'dki']]);
        self::assertSame('CARD_MANIFEST_INVALID', $this->dispatch('cardRuleset.getList', null)['error']['code']);
        $this->setActor(0);
        self::assertSame('CARD_MANIFEST_INVALID', $this->dispatch('card.getRulesetByCode', ['code' => 'dki'])['error']['code']);
    }

    /**
     * Актор HTTP.
     *
     * @param int $userId Id; 0 — гость.
     * @param array<int, string> $keys Ключи.
     *
     * @return void
     */
    private function setActor(int $userId, array $keys = []): void
    {
        $context = $this->requestContext();
        $context->setActor($userId === 0 ? null : new RequestActor($userId, $keys, false));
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
        return $this->application()->dispatch($action, $payload)->toArray();
    }

    /**
     * Приложение.
     *
     * @return IApplication Приложение.
     */
    private function application(): IApplication
    {
        $application = $this->application;
        self::assertInstanceOf(IApplication::class, $application);

        return $application;
    }

    /**
     * Контекст.
     *
     * @return IRequestContext Контекст.
     */
    private function requestContext(): IRequestContext
    {
        $context = $this->requestContext;
        self::assertInstanceOf(IRequestContext::class, $context);

        return $context;
    }

    /**
     * Шлюз SmartTable.
     *
     * @return ISmartTableGateway Шлюз.
     */
    private function gateway(): ISmartTableGateway
    {
        $gateway = $this->gateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);

        return $gateway;
    }

    /**
     * Соединение.
     *
     * @return IlluminateDatabaseConnection Соединение.
     */
    private function connection(): IlluminateDatabaseConnection
    {
        $connection = $this->application()->getLocator()->get(ISmartTableContainer::class)
            ->get(IDatabaseConnection::class);
        self::assertInstanceOf(IlluminateDatabaseConnection::class, $connection);

        return $connection;
    }

    /**
     * Поднимает приложение.
     *
     * @return void
     *
     * @throws DatabaseException Если MySQL недоступен.
     */
    private function connectPorts(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $this->application = $application;
        $this->requestContext = $application->getLocator()->get(IKernelContainer::class)
            ->get(IRequestContext::class);
        self::assertInstanceOf(IRequestContext::class, $this->requestContext);
        $this->gateway = $application->getLocator()->get(ISmartTableContainer::class)
            ->get(ISmartTableGateway::class);
        self::assertInstanceOf(ISmartTableGateway::class, $this->gateway);
        $connection = $application->getLocator()->get(ISmartTableContainer::class)
            ->get(IDatabaseConnection::class);
        if (!$connection instanceof IlluminateDatabaseConnection) {
            self::markTestSkipped('test connection is not Illuminate');
        }

        $connection->ping();
    }
}
