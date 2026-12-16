<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests;

use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Dto\RuleSetManifest;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;
use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Setup\SeedDkiManifestStep;
use Mifrial\Cards\Card\Table\CardRulesetTable;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Tests\Support\MysqlSchemaFixture;
use PHPUnit\Framework\TestCase;

final class RuleSetManifestsMysqlTest extends TestCase
{
    use MysqlSchemaFixture;

    private ?IRuleSetManifests $manifests = null;

    private ?ISmartTableGateway $smartTableGateway = null;

    private ?IlluminateDatabaseConnection $databaseConnection = null;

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
            self::markTestSkipped($exception->getErrorCode() . ': MySQL is not available for Cards tests');
        }

        $connection = $this->connection();
        $gateway = $this->gateway();
        $this->prepareMysql(
            $connection,
            'cards_manifest',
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
     * Валидация не пишет, ensure идемпотентен, ручная правка не перезаписывается.
     *
     * @return void
     */
    public function testValidateEnsureIdempotentAndManualEditProtected(): void
    {
        $manifests = $this->manifests();
        $dto = $manifests->validateManifest(DkiManifest::data());
        self::assertInstanceOf(RuleSetManifest::class, $dto);
        self::assertSame([], $manifests->getList(true));

        self::assertTrue($manifests->ensureManifest($dto));
        self::assertFalse($manifests->ensureManifest($dto));
        $records = $this->records();
        self::assertCount(1, $manifests->getList(true));
        self::assertSame('dki', $manifests->getByCode('dki')->getCode());

        $editedManifest = $dto->toArray();
        $editedManifest['title'] = 'DKI правленый';
        $records->update(1, ['manifest' => $editedManifest, 'active' => false]);
        (new SeedDkiManifestStep($manifests))->run();

        $listAll = $manifests->getList(true);
        self::assertCount(1, $listAll);
        self::assertFalse($listAll[0]->isActive());
        self::assertSame('DKI правленый', $listAll[0]->getManifest()->getTitle());
        self::assertSame([], $manifests->getList(false));
        $byCode = $manifests->getByCode('dki');
        self::assertFalse($byCode->isActive());
        self::assertSame('DKI правленый', $byCode->getManifest()->getTitle());
    }

    /**
     * SeedDkiManifestStep.run вставляет DKI один раз.
     *
     * @return void
     */
    public function testSeedStepInsertsDkiOnce(): void
    {
        $manifests = $this->manifests();
        $step = new SeedDkiManifestStep($manifests);
        $step->run();
        self::assertCount(1, $manifests->getList(true));
        self::assertSame('dki', $manifests->getList(true)[0]->getCode());
        $step->run();
        self::assertCount(1, $manifests->getList(true));
    }

    /**
     * Дубль code — CARD_INVALID.
     *
     * @return void
     */
    public function testDuplicateCodeIsInvalid(): void
    {
        $manifests = $this->manifests();
        $dto = $manifests->validateManifest(DkiManifest::data());
        self::assertTrue($manifests->ensureManifest($dto));

        $repository = new CardRulesetRepository(
            $this->gateway()->open(CardRulesetTable::class)->records(),
            new RuleSetManifestValidator(),
        );
        try {
            $repository->add($dto);
            self::fail('Duplicate code must fail');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
        }
    }

    /**
     * Неактивная строка с битым манифестом не ломает getList(false), но видна при includeInactive.
     *
     * @return void
     */
    public function testInactiveBrokenManifestDoesNotBreakActiveList(): void
    {
        $manifests = $this->manifests();
        self::assertTrue($manifests->ensureManifest($manifests->validateManifest(DkiManifest::data())));
        $repository = new CardRulesetRepository(
            $this->gateway()->open(CardRulesetTable::class)->records(),
            new RuleSetManifestValidator(),
        );
        $duelId = $repository->add($manifests->validateManifest(DuelManifest::data()), false);
        $this->records()->update($duelId, ['manifest' => ['code' => 'duel']]);

        $active = $manifests->getList(false);
        self::assertCount(1, $active);
        self::assertSame('dki', $active[0]->getCode());

        try {
            $manifests->getList(true);
            self::fail('Broken inactive manifest must fail when requested');
        } catch (RuleSetManifestInvalidException $exception) {
            self::assertSame('CARD_MANIFEST_INVALID', $exception->getErrorCode());
        }
    }

    /**
     * Битый или несовпадающий stored-манифест — CARD_MANIFEST_INVALID.
     *
     * @return void
     */
    public function testBrokenStoredManifestIsInvalid(): void
    {
        $manifests = $this->manifests();
        $dto = $manifests->validateManifest(DkiManifest::data());
        self::assertTrue($manifests->ensureManifest($dto));

        $this->records()->update(1, ['manifest' => ['code' => 'dki']]);
        try {
            $manifests->getByCode('dki');
            self::fail('Broken manifest must fail');
        } catch (RuleSetManifestInvalidException $exception) {
            self::assertSame('CARD_MANIFEST_INVALID', $exception->getErrorCode());
        }

        $mismatch = (new RuleSetManifestValidator())->validateManifest(DuelManifest::data())->toArray();
        $this->records()->update(1, ['manifest' => $mismatch]);
        try {
            $manifests->getByCode('dki');
            self::fail('Mismatched code must fail');
        } catch (RuleSetManifestInvalidException $exception) {
            self::assertSame('CARD_MANIFEST_INVALID', $exception->getErrorCode());
        }
    }

    /**
     * Duel ставится, читается и resolveTypes объединяет выбранные типы.
     *
     * @return void
     */
    public function testDuelAndResolveTypes(): void
    {
        $manifests = $this->manifests();
        $duel = $manifests->validateManifest(DuelManifest::data());
        self::assertTrue($manifests->ensureManifest($duel));
        self::assertSame('duel', $manifests->getByCode('duel')->getManifest()->getCode());
        self::assertCount(1, $manifests->getList(false));

        self::assertTrue($manifests->ensureManifest($manifests->validateManifest(DkiManifest::data())));
        $schema = $manifests->resolveTypes('dki', ['artifact', 'creature']);
        $fieldCodes = array_map(
            static fn ($field): string => $field->getCode(),
            $schema->getFields(),
        );
        self::assertContains('attack', $fieldCodes);
        self::assertSame(count(array_unique($fieldCodes)), count($fieldCodes));
        self::assertSame(
            ['duel', 'dki'],
            array_map(static fn ($record): string => $record->getCode(), $manifests->getList(false)),
        );
    }

    /**
     * Репозиторий строк.
     *
     * @return \Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords Строки.
     */
    private function records(): \Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords
    {
        return $this->gateway()->open(CardRulesetTable::class)->records();
    }

    /**
     * Сервис из контейнера.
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
     * Тестовое соединение.
     *
     * @return IlluminateDatabaseConnection Соединение.
     */
    private function connection(): IlluminateDatabaseConnection
    {
        $connection = $this->databaseConnection;
        self::assertInstanceOf(IlluminateDatabaseConnection::class, $connection);

        return $connection;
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
        $container = $application->getLocator()->get(ISmartTableContainer::class);
        $gateway = $container->get(ISmartTableGateway::class);
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $this->smartTableGateway = $gateway;
        $connection = $container->get(IDatabaseConnection::class);
        if (!$connection instanceof IlluminateDatabaseConnection) {
            self::markTestSkipped('test connection is not Illuminate');
        }

        $connection->ping();
        $this->databaseConnection = $connection;
        $cardContainer = $application->getLocator()->get(ICardContainer::class);
        $manifests = $cardContainer->get(IRuleSetManifests::class);
        self::assertInstanceOf(IRuleSetManifests::class, $manifests);
        $this->manifests = $manifests;
    }
}
