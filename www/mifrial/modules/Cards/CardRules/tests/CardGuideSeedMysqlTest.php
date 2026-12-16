<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Tests;

use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Tests\Fixture\CardsMysqlTables;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionPatch;
use Mifrial\Cards\CardRules\Interface\Container\ICardRulesContainer;
use Mifrial\Cards\CardRules\Interface\Service\ICardGuideAdmin;
use Mifrial\Cards\CardRules\Setup\SeedDkiGuideStep;
use Mifrial\Core\Kernel\Exception\Setup\SetupException;
use Mifrial\Core\Kernel\Interface\Service\IApplication;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Tests\Support\MysqlSchemaFixture;
use PHPUnit\Framework\TestCase;

final class CardGuideSeedMysqlTest extends TestCase
{
    use MysqlSchemaFixture;

    private ?IApplication $application = null;

    private ?ISmartTableGateway $gateway = null;

    /**
     * MySQL или skip; ставит таблицы Cards.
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
        $tables = array_merge(
            ['user', 'file'],
            array_map(
                static fn (string $tableClass): string => (new $tableClass())->getName(),
                CardsMysqlTables::getTableClasses(),
            ),
        );
        $gateway = $this->gateway();
        $this->prepareMysql(
            $connection,
            'cards_guide_seed',
            $tables,
            static function () use ($gateway): void {
                CardsMysqlTables::install($gateway);
            },
        );
    }

    /**
     * Сносит таблицы Cards после теста.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if ($this->gateway instanceof ISmartTableGateway) {
            CardsMysqlTables::drop($this->gateway);
        }
    }

    /**
     * Seed вставляет 8 разделов dki и сохраняет правки админа и активность при повторе.
     *
     * @return void
     */
    public function testSeedEightSectionsAndPreservesAdminEdits(): void
    {
        $this->seedManifests();
        $admin = $this->adminPort();
        $step = new SeedDkiGuideStep($admin);
        self::assertSame('Cards/CardRules:seed.dki-guide', $step->getId());

        $step->run();
        $sections = $admin->getSections('dki');
        self::assertCount(8, $sections);
        self::assertSame(
            [
                'Общая концепция и формат',
                'Характеристики (Статичные пороги)',
                'Структура хода',
                'Дополнительные механики и Артефакты',
                'Бой и Стенки',
                'Система Опыта (XP) и Прокачка',
                'Словарь ключевых слов',
                'Эталон баланса стоимостей (Калибровка)',
            ],
            array_map(static fn ($record): string => $record->getTitle(), $sections),
        );
        self::assertSame(range(1, 8), array_map(static fn ($record): int => $record->getPosition(), $sections));
        foreach ($sections as $record) {
            self::assertTrue($record->isActive());
            self::assertNotSame('', trim($record->getHtml()));
            self::assertStringNotContainsString('<script', $record->getHtml());
        }
        self::assertSame([], $admin->getSections('duel'));

        $step->run();
        self::assertCount(8, $admin->getSections('dki'));

        $firstId = $sections[0]->getId();
        $admin->updateSection($firstId, CardGuideSectionPatch::fromNormalized([
            'title' => 'Правка админа',
            'html' => '<p>Правленый текст</p>',
        ]));
        $admin->setSectionActive($firstId, false);
        $reversedIds = array_reverse(array_map(static fn ($record): int => $record->getId(), $sections));
        $admin->reorderSections('dki', $reversedIds);

        $step->run();
        $after = $admin->getSections('dki');
        self::assertCount(8, $after);
        self::assertSame($reversedIds, array_map(static fn ($record): int => $record->getId(), $after));
        self::assertSame(range(1, 8), array_map(static fn ($record): int => $record->getPosition(), $after));
        $edited = $admin->getSection($firstId);
        self::assertSame('Правка админа', $edited->getTitle());
        self::assertSame('<p>Правленый текст</p>', $edited->getHtml());
        self::assertFalse($edited->isActive());

        foreach ($after as $record) {
            $admin->setSectionActive($record->getId(), false);
        }
        $step->run();
        $allInactive = $admin->getSections('dki');
        self::assertCount(8, $allInactive);
        foreach ($allInactive as $record) {
            self::assertFalse($record->isActive());
        }
        self::assertSame([], $admin->getSections('duel'));
    }

    /**
     * Без системы dki seed даёт SetupException SETUP_INVALID.
     *
     * @return void
     */
    public function testMissingDkiRulesetIsSetupInvalid(): void
    {
        $step = new SeedDkiGuideStep($this->adminPort());
        try {
            $step->run();
            self::fail('SetupException expected');
        } catch (SetupException $exception) {
            self::assertSame('SETUP_INVALID', $exception->getErrorCode());
        }
    }

    /**
     * Сеет манифесты dki и duel.
     *
     * @return void
     */
    private function seedManifests(): void
    {
        $manifests = $this->manifests();
        $manifests->ensureManifest($manifests->validateManifest(DkiManifest::data()));
        $manifests->ensureManifest($manifests->validateManifest(DuelManifest::data()));
    }

    /**
     * Порт манифестов из контейнера Card.
     *
     * @return IRuleSetManifests Порт.
     */
    private function manifests(): IRuleSetManifests
    {
        $manifests = $this->application()->getLocator()->get(ICardContainer::class)
            ->get(IRuleSetManifests::class);
        self::assertInstanceOf(IRuleSetManifests::class, $manifests);

        return $manifests;
    }

    /**
     * Админский порт правил из контейнера CardRules.
     *
     * @return ICardGuideAdmin Порт.
     */
    private function adminPort(): ICardGuideAdmin
    {
        $admin = $this->application()->getLocator()->get(ICardRulesContainer::class)
            ->get(ICardGuideAdmin::class);
        self::assertInstanceOf(ICardGuideAdmin::class, $admin);

        return $admin;
    }

    /**
     * Приложение после setUp.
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
     * Соединение после setUp.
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
        $gateway = $application->getLocator()->get(ISmartTableContainer::class)
            ->get(ISmartTableGateway::class);
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $this->gateway = $gateway;
        $connection = $application->getLocator()->get(ISmartTableContainer::class)
            ->get(IDatabaseConnection::class);
        if (!$connection instanceof IlluminateDatabaseConnection) {
            self::markTestSkipped('test connection is not Illuminate');
        }

        $connection->ping();
    }
}
