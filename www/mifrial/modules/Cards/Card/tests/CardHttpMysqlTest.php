<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests;

use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Table\CardRulesetTable;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\Kernel\Service\Dispatcher;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Tests\Support\MysqlSchemaFixture;
use PHPUnit\Framework\TestCase;

final class CardHttpMysqlTest extends TestCase
{
    use MysqlSchemaFixture;

    private ?\Mifrial\Core\Kernel\Service\Application $application = null;

    private ?ISmartTableGateway $smartTableGateway = null;

    private ?IRuleSetManifests $manifests = null;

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
            self::markTestSkipped($exception->getErrorCode() . ': MySQL is not available for Cards HTTP tests');
        }

        $application = $this->application();
        $container = $application->getLocator()->get(ISmartTableContainer::class);
        $connection = $container->get(IDatabaseConnection::class);
        self::assertInstanceOf(IlluminateDatabaseConnection::class, $connection);
        $gateway = $this->gateway();
        $this->prepareMysql(
            $connection,
            'cards_http',
            ['card_ruleset'],
            static function () use ($gateway): void {
                $schema = $gateway->open(CardRulesetTable::class)->schema();
                if (!$schema->exists()) {
                    $schema->createTable();
                }
            },
            ['card_ruleset'],
        );
    }

    /**
     * card.getRulesets публичный, отдаёт только активные правила и camelCase JSON.
     *
     * @return void
     */
    public function testPublicActiveRulesetsAndExtraParams(): void
    {
        $manifests = $this->manifests();
        $dki = $manifests->validateManifest(DkiManifest::data());
        $duel = $manifests->validateManifest(DuelManifest::data());
        self::assertTrue($manifests->ensureManifest($dki));
        $repository = new CardRulesetRepository(
            $this->gateway()->open(CardRulesetTable::class)->records(),
            new RuleSetManifestValidator(),
        );
        $duelId = $repository->add($duel, false);
        $this->gateway()->open(CardRulesetTable::class)->records()->update($duelId, ['manifest' => ['code' => 'duel']]);

        $payload = $this->dispatch('card.getRulesets', null);
        self::assertTrue($payload['success']);
        self::assertCount(1, $payload['data']);
        self::assertSame(['id', 'code', 'active', 'manifest'], array_keys($payload['data'][0]));
        self::assertSame('dki', $payload['data'][0]['code']);
        self::assertTrue($payload['data'][0]['active']);
        $manifest = $payload['data'][0]['manifest'];
        self::assertSame(['code', 'title', 'modes', 'types', 'tokenTypes'], array_keys($manifest));
        self::assertArrayHasKey('tokenTypes', $manifest);
        self::assertArrayHasKey('ownerOnly', $manifest['modes'][0]['zones'][0]);
        self::assertArrayHasKey('block', $manifest['types'][0]['layout'][0]);
        self::assertSame('dki', $manifest['code']);

        $extraParam = $this->dispatch('card.getRulesets', ['extra' => 1]);
        self::assertFalse($extraParam['success']);
        self::assertSame('INVALID_PARAMS', $extraParam['error']['code']);
        $brokenBody = $this->dispatch('card.getRulesets', 'broken');
        self::assertFalse($brokenBody['success']);
        self::assertSame('INVALID_PARAMS', $brokenBody['error']['code']);
    }

    /**
     * Битый stored-манифест даёт CARD_MANIFEST_INVALID; в проде без trace.
     *
     * @return void
     */
    public function testBrokenStoredManifestReturnsManifestInvalidWithoutTrace(): void
    {
        $manifests = $this->manifests();
        self::assertTrue($manifests->ensureManifest($manifests->validateManifest(DkiManifest::data())));
        $this->gateway()->open(CardRulesetTable::class)->records()->update(1, ['manifest' => ['code' => 'dki']]);

        $payload = $this->dispatch('card.getRulesets', null);
        self::assertFalse($payload['success']);
        self::assertSame('CARD_MANIFEST_INVALID', $payload['error']['code']);

        $dispatcher = new Dispatcher(
            $this->application()->getModuleManager(),
            serviceLocator: $this->application()->getLocator(),
            debug: false,
        );
        $prodPayload = $dispatcher->dispatch('card.getRulesets', null)->toArray();
        self::assertFalse($prodPayload['success']);
        self::assertSame('CARD_MANIFEST_INVALID', $prodPayload['error']['code']);
        self::assertArrayNotHasKey('trace', $prodPayload['error']);
    }

    /**
     * Action через Application.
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
     * @return \Mifrial\Core\Kernel\Service\Application Приложение.
     */
    private function application(): \Mifrial\Core\Kernel\Service\Application
    {
        $application = $this->application;
        self::assertInstanceOf(\Mifrial\Core\Kernel\Service\Application::class, $application);

        return $application;
    }

    /**
     * Шлюз SmartTable.
     *
     * @return ISmartTableGateway Шлюз.
     */
    private function gateway(): ISmartTableGateway
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);

        return $gateway;
    }

    /**
     * Порт систем правил.
     *
     * @return IRuleSetManifests Порт.
     */
    private function manifests(): IRuleSetManifests
    {
        $manifests = $this->manifests;
        self::assertInstanceOf(IRuleSetManifests::class, $manifests);

        return $manifests;
    }

    /**
     * Поднимает приложение и порт.
     *
     * @return void
     *
     * @throws DatabaseException Если MySQL недоступен.
     */
    private function connectPorts(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $this->application = $application;
        $container = $application->getLocator()->get(ISmartTableContainer::class);
        $gateway = $container->get(ISmartTableGateway::class);
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $this->smartTableGateway = $gateway;
        $connection = $container->get(IDatabaseConnection::class);
        if (!$connection instanceof IlluminateDatabaseConnection) {
            self::markTestSkipped('test connection is not Illuminate');
        }

        $connection->ping();
        $cardContainer = $application->getLocator()->get(ICardContainer::class);
        $manifests = $cardContainer->get(IRuleSetManifests::class);
        self::assertInstanceOf(IRuleSetManifests::class, $manifests);
        $this->manifests = $manifests;
    }
}
