<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Tests;

use Mifrial\Cards\Card\Constant\CardPermissionKeys;
use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\Card\Interface\Service\ICardRulesetAdmin;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Tests\Fixture\CardsMysqlTables;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionNew;
use Mifrial\Cards\CardRules\Interface\Container\ICardRulesContainer;
use Mifrial\Cards\CardRules\Interface\Service\ICardGuideAdmin;
use Mifrial\Cards\CardRules\Interface\Service\ICardGuides;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\Kernel\Interface\Service\IApplication;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Tests\Support\MysqlSchemaFixture;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccounts;
use PHPUnit\Framework\TestCase;

final class CardGuideHttpMysqlTest extends TestCase
{
    use MysqlSchemaFixture;

    private ?IApplication $application = null;

    private ?IRequestContext $requestContext = null;

    private ?IUserAccounts $userAccounts = null;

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
            'cards_guide_http',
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
     * Публичный cardGuide.list: гость, только active, сортировка, выключенная система, ошибки.
     *
     * @return void
     */
    public function testPublicListGuestActiveSortedDisabledAndErrors(): void
    {
        $this->seedManifests();
        $admin = $this->adminPort();
        $first = $admin->createSection($this->section('dki', 'Первый', '<p onclick="x()">Текст</p><script>evil()</script>'));
        $second = $admin->createSection($this->section('dki', 'Второй', '<p>Второй</p>'));
        $third = $admin->createSection($this->section('dki', 'Третий', '<p>Третий</p>'));
        $admin->setSectionActive($second->getId(), false);
        self::assertSame([1, 2, 3], [$first->getPosition(), $second->getPosition(), $third->getPosition()]);
        self::assertSame('<p>Текст</p>', $first->getHtml());

        $this->setActor(0);
        $list = $this->dispatch('cardGuide.list', ['ruleset' => 'dki']);
        self::assertTrue($list['success']);
        self::assertCount(2, $list['data']);
        self::assertSame(['id', 'ruleset', 'position', 'title', 'html', 'active'], array_keys($list['data'][0]));
        self::assertSame('Первый', $list['data'][0]['title']);
        self::assertSame('Третий', $list['data'][1]['title']);
        self::assertSame([1, 3], array_column($list['data'], 'position'));
        self::assertSame([true, true], array_column($list['data'], 'active'));

        $empty = $this->dispatch('cardGuide.list', ['ruleset' => 'duel']);
        self::assertTrue($empty['success']);
        self::assertSame([], $empty['data']);

        $this->assertError($this->dispatch('cardGuide.list', ['ruleset' => 'missing']), 'CARD_NOT_FOUND');
        $this->assertError($this->dispatch('cardGuide.list', ['ruleset' => 'dki', 'extra' => 1]), 'INVALID_PARAMS');

        $rulesets = $this->application()->getLocator()->get(ICardContainer::class);
        $rulesetAdmin = $rulesets->get(ICardRulesetAdmin::class);
        self::assertInstanceOf(ICardRulesetAdmin::class, $rulesetAdmin);
        $rulesetAdmin->setActive($this->manifests()->getByCode('dki')->getId(), false);
        $disabledList = $this->dispatch('cardGuide.list', ['ruleset' => 'dki']);
        self::assertTrue($disabledList['success']);
        self::assertCount(2, $disabledList['data']);
    }

    /**
     * Админские действия: права, CRUD, sanitize, ошибки с details.field, мягкое выключение, reorder.
     *
     * @return void
     */
    public function testAdminAuthCrudErrorsReorderAndInactive(): void
    {
        $this->seedManifests();
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');

        $adminPayloads = [
            'cardGuide.adminList' => ['ruleset' => 'dki'],
            'cardGuide.create' => ['ruleset' => 'dki', 'title' => 'Т', 'html' => '<p>x</p>'],
            'cardGuide.get' => ['id' => 1],
            'cardGuide.update' => ['id' => 1, 'title' => 'Т', 'html' => '<p>x</p>'],
            'cardGuide.setActive' => ['id' => 1, 'active' => false],
            'cardGuide.reorder' => ['ruleset' => 'dki', 'ids' => []],
        ];
        $this->setActor(0);
        foreach ($adminPayloads as $action => $payload) {
            $this->assertError($this->dispatch($action, $payload), 'AUTH_REQUIRED');
        }
        $this->setActor($alice);
        foreach ($adminPayloads as $action => $payload) {
            $this->assertError($this->dispatch($action, $payload), 'AUTH_DENIED');
        }

        $this->setActor($alice, [CardPermissionKeys::RULES_MANAGE]);
        $empty = $this->dispatch('cardGuide.adminList', ['ruleset' => 'dki']);
        self::assertTrue($empty['success']);
        self::assertSame([], $empty['data']);

        $created = $this->dispatch('cardGuide.create', [
            'ruleset' => 'dki',
            'title' => '  Раздел 1  ',
            'html' => '<p onclick="x()">Текст</p><script>evil()</script>',
        ]);
        self::assertTrue($created['success']);
        self::assertSame(
            ['id', 'ruleset', 'position', 'title', 'html', 'active'],
            array_keys($created['data']),
        );
        $firstId = $created['data']['id'];
        self::assertSame('Раздел 1', $created['data']['title']);
        self::assertSame('<p>Текст</p>', $created['data']['html']);
        self::assertSame(1, $created['data']['position']);
        self::assertTrue($created['data']['active']);

        $second = $this->dispatch('cardGuide.create', [
            'ruleset' => 'dki',
            'title' => 'Раздел 2',
            'html' => '<p>Второй</p>',
        ]);
        self::assertSame(2, $second['data']['position']);
        $secondId = $second['data']['id'];
        $this->assertError($this->dispatch('cardGuide.create', [
            'ruleset' => 'missing',
            'title' => 'Т',
            'html' => '<p>x</p>',
        ]), 'CARD_NOT_FOUND');

        $updated = $this->dispatch('cardGuide.update', [
            'id' => $firstId,
            'title' => ' Новый ',
            'html' => '<p><a href="javascript:alert(1)">X</a><s>ok</s></p>',
        ]);
        self::assertTrue($updated['success']);
        self::assertSame('Новый', $updated['data']['title']);
        self::assertStringContainsString('<s>ok</s>', $updated['data']['html']);
        self::assertStringNotContainsString('javascript', $updated['data']['html']);
        self::assertStringNotContainsString('href', $updated['data']['html']);

        $badTitle = $this->dispatch('cardGuide.update', ['id' => $firstId, 'title' => ' ', 'html' => '<p>x</p>']);
        $this->assertError($badTitle, 'CARD_INVALID', 'title');
        $badHtml = $this->dispatch('cardGuide.update', [
            'id' => $firstId,
            'title' => 'Т',
            'html' => '<script>alert(1)</script>',
        ]);
        $this->assertError($badHtml, 'CARD_INVALID', 'html');
        $this->assertError($this->dispatch('cardGuide.update', [
            'id' => 999,
            'title' => 'Т',
            'html' => '<p>x</p>',
        ]), 'CARD_NOT_FOUND');
        $this->assertError($this->dispatch('cardGuide.get', ['id' => 999]), 'CARD_NOT_FOUND');
        $this->assertError($this->dispatch('cardGuide.setActive', ['id' => 999, 'active' => false]), 'CARD_NOT_FOUND');
        $this->assertError($this->dispatch('cardGuide.adminList', ['ruleset' => 'missing']), 'CARD_NOT_FOUND');

        $deactivated = $this->dispatch('cardGuide.setActive', ['id' => $secondId, 'active' => false]);
        self::assertTrue($deactivated['success']);
        self::assertFalse($deactivated['data']['active']);
        self::assertSame($secondId, $this->dispatch('cardGuide.get', ['id' => $secondId])['data']['id']);

        $this->setActor(0);
        $public = $this->dispatch('cardGuide.list', ['ruleset' => 'dki']);
        self::assertCount(1, $public['data']);
        self::assertSame($firstId, $public['data'][0]['id']);
        $this->setActor($alice, [CardPermissionKeys::RULES_MANAGE]);
        $adminList = $this->dispatch('cardGuide.adminList', ['ruleset' => 'dki']);
        self::assertCount(2, $adminList['data']);
        self::assertFalse($adminList['data'][1]['active']);

        $third = $this->dispatch('cardGuide.create', [
            'ruleset' => 'dki',
            'title' => 'Раздел 3',
            'html' => '<p>Третий</p>',
        ]);
        self::assertSame(3, $third['data']['position']);
        $thirdId = $third['data']['id'];
        $reordered = $this->dispatch('cardGuide.reorder', ['ruleset' => 'dki', 'ids' => [$secondId, $thirdId, $firstId]]);
        self::assertTrue($reordered['success']);
        self::assertNull($reordered['data']);
        $after = $this->dispatch('cardGuide.adminList', ['ruleset' => 'dki']);
        self::assertSame([$secondId, $thirdId, $firstId], array_column($after['data'], 'id'));
        self::assertSame([1, 2, 3], array_column($after['data'], 'position'));

        $this->assertError(
            $this->dispatch('cardGuide.reorder', ['ruleset' => 'dki', 'ids' => [$firstId, $secondId]]),
            'CARD_INVALID',
            'ids',
        );
        $this->assertError(
            $this->dispatch('cardGuide.reorder', ['ruleset' => 'dki', 'ids' => [$firstId, $firstId, $secondId]]),
            'CARD_INVALID',
            'ids',
        );
        $this->assertError($this->dispatch('cardGuide.reorder', [
            'ruleset' => 'missing',
            'ids' => [$firstId, $secondId, $thirdId],
        ]), 'CARD_NOT_FOUND');
        $unchanged = $this->dispatch('cardGuide.adminList', ['ruleset' => 'dki']);
        self::assertSame([$secondId, $thirdId, $firstId], array_column($unchanged['data'], 'id'));

        $this->setActor($bob, [], true);
        self::assertTrue($this->dispatch('cardGuide.adminList', ['ruleset' => 'dki'])['success']);

        $routes = $this->application()->getModuleManager()->getRoutes();
        self::assertArrayNotHasKey('cardGuide.delete', $routes);
        foreach (['adminList', 'get', 'create', 'update', 'setActive', 'reorder', 'list'] as $suffix) {
            self::assertArrayHasKey('cardGuide.' . $suffix, $routes);
            self::assertTrue($routes['cardGuide.' . $suffix]['csrf'] ?? false);
        }
        $guides = $this->application()->getLocator()->get(ICardRulesContainer::class)
            ->get(ICardGuides::class);
        self::assertInstanceOf(ICardGuides::class, $guides);
        $this->setActor(0);
        self::assertCount(2, $guides->getSections('dki'));
    }

    /**
     * Проверяет ошибку конверта и details.field.
     *
     * @param array<string, mixed> $payload Конверт.
     * @param string $code Код.
     * @param string|null $field Поле.
     *
     * @return void
     */
    private function assertError(array $payload, string $code, ?string $field = null): void
    {
        self::assertFalse($payload['success'], $code);
        self::assertSame($code, $payload['error']['code']);
        if ($field !== null) {
            self::assertSame($field, $payload['error']['details']['field'] ?? null);
        }
    }

    /**
     * Новый раздел DKI.
     *
     * @param string $ruleset Система.
     * @param string $title Заголовок.
     * @param string $html HTML.
     *
     * @return CardGuideSectionNew Раздел.
     */
    private function section(string $ruleset, string $title, string $html): CardGuideSectionNew
    {
        return CardGuideSectionNew::fromNormalized([
            'ruleset' => $ruleset,
            'title' => $title,
            'html' => $html,
        ]);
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
     * Порт манифестов.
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
     * Админский порт правил.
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
     * Учётка.
     *
     * @param string $login Логин.
     *
     * @return int Id.
     */
    private function addUser(string $login): int
    {
        $accounts = $this->userAccounts;
        self::assertInstanceOf(IUserAccounts::class, $accounts);

        return $accounts->addFromInput(['login' => $login, 'name' => $login]);
    }

    /**
     * Актор HTTP; userId 0 — гость.
     *
     * @param int $userId Учётка.
     * @param array<int, string> $keys Ключи.
     * @param bool $bypass Обход.
     *
     * @return void
     */
    private function setActor(int $userId, array $keys = [], bool $bypass = false): void
    {
        $context = $this->requestContext;
        self::assertInstanceOf(IRequestContext::class, $context);
        $context->setActor($userId === 0 ? null : new RequestActor($userId, $keys, $bypass));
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
        $this->requestContext = $application->getLocator()->get(IKernelContainer::class)
            ->get(IRequestContext::class);
        self::assertInstanceOf(IRequestContext::class, $this->requestContext);
        $this->userAccounts = $application->getLocator()->get(IUserContainer::class)
            ->get(IUserAccounts::class);
        self::assertInstanceOf(IUserAccounts::class, $this->userAccounts);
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
