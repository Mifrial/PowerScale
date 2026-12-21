<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\Kernel\Interface\Service\IApplication;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Tests\Support\MysqlSchemaFixture;
use Mifrial\Core\Theme\Interface\Container\IThemeContainer;
use Mifrial\Core\Theme\Interface\Service\IThemes;
use Mifrial\Core\Theme\Schema\ThemeSchema;
use Mifrial\Core\Theme\Table\UserThemePageTable;
use Mifrial\Core\Theme\Table\UserThemePreferenceTable;
use Mifrial\Core\Theme\Table\UserThemeTable;
use Mifrial\Core\Theme\Tests\Fixture\ThemeFixtures;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccounts;
use Mifrial\Core\User\Schema\UserSchema;
use Mifrial\Core\User\Table\UserAvatarTable;
use Mifrial\Core\User\Table\UserGroupMemberTable;
use Mifrial\Core\User\Table\UserGroupTable;
use Mifrial\Core\User\Table\UserTable;
use PHPUnit\Framework\TestCase;

final class ThemeHttpMysqlTest extends TestCase
{
    use MysqlSchemaFixture;

    private ?IApplication $application = null;

    private ?IRequestContext $requestContext = null;

    private ?IUserAccounts $userAccounts = null;

    private ?ISmartTableGateway $smartTableGateway = null;

    private ?IlluminateDatabaseConnection $databaseConnection = null;

    /**
     * Подключается к MySQL или skip; готовит схемы User и Theme.
     *
     * @return void
     */
    protected function setUp(): void
    {
        try {
            $this->connectTheme();
        } catch (DatabaseException $exception) {
            self::markTestSkipped($exception->getErrorCode() . ': MySQL is not available for Theme HTTP tests');
        }

        $databaseConnection = $this->databaseConnection;
        self::assertInstanceOf(IlluminateDatabaseConnection::class, $databaseConnection);
        $this->prepareMysql(
            $databaseConnection,
            'theme',
            ['user', 'user_theme', 'user_theme_preference', 'user_theme_page'],
            function (): void {
                $this->installSchemas();
            },
        );
    }

    /**
     * Снимает таблицы Theme: их FK на `user` мешает соседним наборам
     * пересоздавать таблицу пользователя через UserMysqlTables::drop.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $gateway = $this->smartTableGateway;
        if (!$gateway instanceof ISmartTableGateway) {
            return;
        }

        foreach ([UserThemePageTable::class, UserThemePreferenceTable::class, UserThemeTable::class] as $tableClass) {
            $schema = $gateway->open($tableClass)->schema();
            if ($schema->exists()) {
                $schema->deleteTable();
            }
        }
    }

    /**
     * Без актора все семь действий дают AUTH_REQUIRED.
     *
     * @return void
     */
    public function testAuthRequiredForAllActions(): void
    {
        $cases = [
            ['theme.getState', null],
            ['theme.create', ['title' => 'Тема', 'seeds' => ThemeFixtures::seeds()]],
            ['theme.update', ['themeId' => 1, 'title' => 'T']],
            ['theme.delete', ['themeId' => 1]],
            ['theme.setDefault', ['themeRef' => null]],
            ['theme.setPageTheme', ['pageKey' => 'CardTable', 'themeRef' => 'orkhan']],
            ['theme.clearPageTheme', ['pageKey' => 'CardTable']],
        ];

        foreach ($cases as [$action, $payload]) {
            $this->assertError('AUTH_REQUIRED', $this->dispatch($action, $payload));
        }
    }

    /**
     * Полный цикл темы через HTTP и формы ответов.
     *
     * @return void
     */
    public function testFullCycle(): void
    {
        $alice = $this->addUser('theme-http-cycle');
        $this->setActor($alice);

        $created = $this->dispatch('theme.create', [
            'title' => '  Моя тема  ',
            'seeds' => ThemeFixtures::seeds('#7b4bb7', '#f9dcec'),
        ]);
        self::assertTrue($created['success']);
        self::assertSame(['id', 'ref', 'title', 'seeds', 'createdAt', 'updatedAt'], array_keys($created['data']));
        self::assertSame('Моя тема', $created['data']['title']);
        self::assertSame('user-' . $created['data']['id'], $created['data']['ref']);
        self::assertSame(ThemeFixtures::seeds(), $created['data']['seeds']);
        self::assertIsInt($created['data']['createdAt']);
        self::assertIsInt($created['data']['updatedAt']);
        $themeId = $created['data']['id'];
        $themeRef = $created['data']['ref'];

        $state = $this->dispatch('theme.getState', null);
        self::assertTrue($state['success']);
        self::assertCount(1, $state['data']['themes']);
        self::assertSame($themeId, $state['data']['themes'][0]['id']);
        self::assertNull($state['data']['defaultThemeRef']);
        self::assertSame([], $this->pageMap($state['data']));

        $default = $this->dispatch('theme.setDefault', ['themeRef' => $themeRef]);
        self::assertSame(['defaultThemeRef' => $themeRef], $default['data']);
        $page = $this->dispatch('theme.setPageTheme', ['pageKey' => 'CardTable', 'themeRef' => $themeRef]);
        self::assertSame(['pageKey' => 'CardTable', 'themeRef' => $themeRef], $page['data']);

        $updated = $this->dispatch('theme.update', [
            'themeId' => $themeId,
            'title' => 'Новая',
            'seeds' => ThemeFixtures::seeds(null, null),
        ]);
        self::assertSame('Новая', $updated['data']['title']);
        self::assertSame(ThemeFixtures::seeds(null, null), $updated['data']['seeds']);

        $cleared = $this->dispatch('theme.clearPageTheme', ['pageKey' => 'CardTable']);
        self::assertSame(['pageKey' => 'CardTable', 'cleared' => true], $cleared['data']);

        $deleted = $this->dispatch('theme.delete', ['themeId' => $themeId]);
        self::assertSame(['deleted' => true, 'themeRef' => $themeRef], $deleted['data']);

        $emptyState = $this->dispatch('theme.getState', null);
        self::assertSame([], $emptyState['data']['themes']);
        self::assertNull($emptyState['data']['defaultThemeRef']);
        self::assertInstanceOf(JsonObject::class, $emptyState['data']['pageThemes']);
        self::assertSame([], $this->pageMap($emptyState['data']));
        self::assertStringContainsString('"pageThemes":{}', (string) json_encode($emptyState['data']));
    }

    /**
     * Cross-user: чужая тема не меняется и не назначается.
     *
     * @return void
     */
    public function testCrossUserIsolation(): void
    {
        $alice = $this->addUser('theme-http-cross-alice');
        $bob = $this->addUser('theme-http-cross-bob');
        $this->setActor($alice);
        $aliceTheme = $this->dispatch('theme.create', [
            'title' => 'Alice',
            'seeds' => ThemeFixtures::seeds(),
        ])['data'];

        $this->setActor($bob);
        $this->assertError('THEME_NOT_FOUND', $this->dispatch('theme.update', [
            'themeId' => $aliceTheme['id'],
            'title' => 'Взлом',
        ]));
        $this->assertError('THEME_NOT_FOUND', $this->dispatch('theme.delete', ['themeId' => $aliceTheme['id']]));
        $this->assertError('THEME_NOT_FOUND', $this->dispatch('theme.setDefault', [
            'themeRef' => $aliceTheme['ref'],
        ]));
        $this->assertError('THEME_NOT_FOUND', $this->dispatch('theme.setPageTheme', [
            'pageKey' => 'CardTable',
            'themeRef' => $aliceTheme['ref'],
        ]));
        $bobState = $this->dispatch('theme.getState', null)['data'];
        self::assertSame([], $bobState['themes']);
        self::assertNull($bobState['defaultThemeRef']);
        self::assertSame([], $this->pageMap($bobState));

        $this->setActor($alice);
        self::assertSame('Alice', $this->dispatch('theme.getState', null)['data']['themes'][0]['title']);
    }

    /**
     * Ошибки seed и лишние ключи payload.
     *
     * @return void
     */
    public function testSeedAndPayloadShapeErrors(): void
    {
        $userId = $this->addUser('theme-http-seed');
        $this->setActor($userId);
        $extraKey = ThemeFixtures::seeds() + ['accent' => '#000000'];
        $badMode = ThemeFixtures::seeds();
        $badMode['mode'] = 'system';
        $badHex = ThemeFixtures::seeds();
        $badHex['primary'] = '#fff';
        $missingField = ThemeFixtures::seeds();
        unset($missingField['surface']);

        foreach ([$extraKey, $badMode, $badHex, $missingField] as $seeds) {
            $this->assertError('THEME_INVALID', $this->dispatch('theme.create', [
                'title' => 'Тема',
                'seeds' => $seeds,
            ]));
        }

        $this->assertError('INVALID_PARAMS', $this->dispatch('theme.create', [
            'title' => 'Тема',
            'seeds' => ThemeFixtures::seeds(),
            'extra' => 1,
        ]));
    }

    /**
     * Ошибки типов payload.
     *
     * @return void
     */
    public function testPayloadTypeErrors(): void
    {
        $userId = $this->addUser('theme-http-types');
        $this->setActor($userId);

        $this->assertError('INVALID_PARAMS', $this->dispatch('theme.create', [
            'title' => 'Тема',
            'seeds' => 'not-an-array',
        ]));
        $this->assertError('INVALID_PARAMS', $this->dispatch('theme.update', ['themeId' => '1', 'title' => 'T']));
        $this->assertError('INVALID_PARAMS', $this->dispatch('theme.setDefault', ['themeRef' => 5]));
    }

    /**
     * pageKey: валидный, невалидный и отсутствующий.
     *
     * @return void
     */
    public function testPageKeyVariants(): void
    {
        $userId = $this->addUser('theme-http-page-key');
        $this->setActor($userId);

        $valid = $this->dispatch('theme.setPageTheme', ['pageKey' => 'CardTable', 'themeRef' => 'fairy']);
        self::assertTrue($valid['success']);
        $this->assertError('THEME_INVALID', $this->dispatch('theme.setPageTheme', [
            'pageKey' => 'card-table',
            'themeRef' => 'fairy',
        ]));
        $this->assertError('INVALID_PARAMS', $this->dispatch('theme.setPageTheme', ['themeRef' => 'fairy']));
        $this->assertError('INVALID_PARAMS', $this->dispatch('theme.clearPageTheme', []));
    }

    /**
     * setDefault: встроенная, своя, null и отказы.
     *
     * @return void
     */
    public function testSetDefaultVariants(): void
    {
        $userId = $this->addUser('theme-http-default');
        $this->setActor($userId);
        $themeRef = $this->dispatch('theme.create', [
            'title' => 'Своя',
            'seeds' => ThemeFixtures::seeds(),
        ])['data']['ref'];

        self::assertSame('fairy', $this->dispatch('theme.setDefault', ['themeRef' => 'fairy'])['data']['defaultThemeRef']);
        self::assertSame($themeRef, $this->dispatch('theme.setDefault', ['themeRef' => $themeRef])['data']['defaultThemeRef']);
        self::assertNull($this->dispatch('theme.setDefault', ['themeRef' => null])['data']['defaultThemeRef']);
        $this->assertError('INVALID_PARAMS', $this->dispatch('theme.setDefault', []));
        $this->assertError('THEME_INVALID', $this->dispatch('theme.setDefault', ['themeRef' => 'light']));
        $this->assertError('THEME_INVALID', $this->dispatch('theme.setDefault', ['themeRef' => 'unknown-theme']));
    }

    /**
     * Лимит 20 через HTTP.
     *
     * @return void
     */
    public function testThemeLimit(): void
    {
        $userId = $this->addUser('theme-http-limit');
        $this->setActor($userId);
        for ($index = 1; $index <= 20; $index++) {
            $created = $this->dispatch('theme.create', [
                'title' => 'Тема ' . $index,
                'seeds' => ThemeFixtures::seeds(),
            ]);
            self::assertTrue($created['success']);
        }

        $this->assertError('THEME_LIMIT', $this->dispatch('theme.create', [
            'title' => 'Тема 21',
            'seeds' => ThemeFixtures::seeds(),
        ]));
    }

    /**
     * Дубль названия через HTTP.
     *
     * @return void
     */
    public function testDuplicateTitle(): void
    {
        $userId = $this->addUser('theme-http-duplicate');
        $this->setActor($userId);
        $payload = ['title' => 'Одинаковая', 'seeds' => ThemeFixtures::seeds()];
        self::assertTrue($this->dispatch('theme.create', $payload)['success']);
        $this->assertError('THEME_DUPLICATE', $this->dispatch('theme.create', $payload));
    }

    /**
     * getState: только свои темы и санитизированная карта.
     *
     * @return void
     */
    public function testGetStateIsOwnAndSanitized(): void
    {
        $alice = $this->addUser('theme-http-state-alice');
        $bob = $this->addUser('theme-http-state-bob');
        $this->setActor($alice);
        $aliceRef = $this->dispatch('theme.create', [
            'title' => 'Alice',
            'seeds' => ThemeFixtures::seeds(),
        ])['data']['ref'];
        $this->setActor($bob);
        $this->dispatch('theme.create', ['title' => 'Bob', 'seeds' => ThemeFixtures::seeds()]);

        $this->setActor($alice);
        $this->records(UserThemePreferenceTable::class)->add([
            'user_id' => $alice,
            'default_theme_ref' => 'user-999',
            'updated_at' => DateTime::now(),
        ]);
        $this->records(UserThemePageTable::class)->add([
            'user_id' => $alice,
            'page_key' => 'CardTable',
            'theme_ref' => 'unknown-theme',
            'updated_at' => DateTime::now(),
        ]);

        $state = $this->dispatch('theme.getState', null)['data'];
        self::assertCount(1, $state['themes']);
        self::assertSame($aliceRef, $state['themes'][0]['ref']);
        self::assertNull($state['defaultThemeRef']);
        self::assertSame([], $this->pageMap($state));
    }

    /**
     * Rename, пустой patch и дубль названия через HTTP.
     *
     * @return void
     */
    public function testRenameEmptyPatchAndDuplicate(): void
    {
        $userId = $this->addUser('theme-http-rename');
        $this->setActor($userId);
        $firstId = $this->dispatch('theme.create', [
            'title' => 'A',
            'seeds' => ThemeFixtures::seeds(),
        ])['data']['id'];
        $this->dispatch('theme.create', ['title' => 'B', 'seeds' => ThemeFixtures::seeds()]);

        $renamed = $this->dispatch('theme.update', ['themeId' => $firstId, 'title' => '  A2  ']);
        self::assertSame('A2', $renamed['data']['title']);
        $this->assertError('THEME_INVALID', $this->dispatch('theme.update', ['themeId' => $firstId]));
        $this->assertError('THEME_DUPLICATE', $this->dispatch('theme.update', [
            'themeId' => $firstId,
            'title' => 'B',
        ]));
    }

    /**
     * Регистр page_key через HTTP.
     *
     * @return void
     */
    public function testPageKeyCaseSensitivity(): void
    {
        $userId = $this->addUser('theme-http-case');
        $this->setActor($userId);
        $this->dispatch('theme.setPageTheme', ['pageKey' => 'CardTable', 'themeRef' => 'fairy']);
        $this->dispatch('theme.setPageTheme', ['pageKey' => 'cardtable', 'themeRef' => 'orkhan']);
        self::assertSame(
            ['CardTable' => 'fairy', 'cardtable' => 'orkhan'],
            $this->pageMap($this->dispatch('theme.getState', null)['data']),
        );

        $this->dispatch('theme.clearPageTheme', ['pageKey' => 'cardtable']);
        self::assertSame(
            ['CardTable' => 'fairy'],
            $this->pageMap($this->dispatch('theme.getState', null)['data']),
        );
    }

    /**
     * Bypass не расширяет доступ к чужим темам.
     *
     * @return void
     */
    public function testBypassDoesNotExpandAccess(): void
    {
        $alice = $this->addUser('theme-http-bypass-alice');
        $bob = $this->addUser('theme-http-bypass-bob');
        $this->setActor($bob);
        $bobTheme = $this->dispatch('theme.create', [
            'title' => 'Bob',
            'seeds' => ThemeFixtures::seeds(),
        ])['data'];

        $this->setActor($alice, true);
        self::assertSame([], $this->dispatch('theme.getState', null)['data']['themes']);
        $this->assertError('THEME_NOT_FOUND', $this->dispatch('theme.update', [
            'themeId' => $bobTheme['id'],
            'title' => 'Взлом',
        ]));
        $this->assertError('THEME_NOT_FOUND', $this->dispatch('theme.delete', ['themeId' => $bobTheme['id']]));
    }

    /**
     * Подключает приложение, контекст запроса и порты.
     *
     * @return void
     */
    private function connectTheme(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $this->application = $application;
        $requestContext = $application->getLocator()->get(IKernelContainer::class)->get(IRequestContext::class);
        self::assertInstanceOf(IRequestContext::class, $requestContext);
        $this->requestContext = $requestContext;
        $themeContainer = $application->getLocator()->get(IThemeContainer::class);
        self::assertInstanceOf(IThemeContainer::class, $themeContainer);
        self::assertInstanceOf(IThemes::class, $themeContainer->get(IThemes::class));
        $userAccounts = $application->getLocator()->get(IUserContainer::class)->get(IUserAccounts::class);
        self::assertInstanceOf(IUserAccounts::class, $userAccounts);
        $this->userAccounts = $userAccounts;
        $smartTableContainer = $application->getLocator()->get(ISmartTableContainer::class);
        $smartTableGateway = $smartTableContainer->get(ISmartTableGateway::class);
        self::assertInstanceOf(ISmartTableGateway::class, $smartTableGateway);
        $this->smartTableGateway = $smartTableGateway;
        $databaseConnection = $smartTableContainer->get(IDatabaseConnection::class);
        if (!$databaseConnection instanceof IlluminateDatabaseConnection) {
            self::markTestSkipped('test connection is not Illuminate');
        }

        $databaseConnection->ping();
        $this->databaseConnection = $databaseConnection;
    }

    /**
     * Ставит User, затем Theme.
     *
     * @return void
     */
    private function installSchemas(): void
    {
        $gateway = $this->smartTableGateway();
        (new UserSchema(
            $gateway->open(UserTable::class)->schema(),
            $gateway->open(UserGroupTable::class)->schema(),
            $gateway->open(UserGroupMemberTable::class)->schema(),
            $gateway->open(UserAvatarTable::class)->schema(),
        ))->install();
        (new ThemeSchema(
            $gateway->open(UserThemeTable::class)->schema(),
            $gateway->open(UserThemePreferenceTable::class)->schema(),
            $gateway->open(UserThemePageTable::class)->schema(),
        ))->install();
    }

    /**
     * Учётка с login=name.
     *
     * @param string $login Логин.
     *
     * @return int Id.
     */
    private function addUser(string $login): int
    {
        return $this->userAccounts()->addFromInput([
            'login' => $login,
            'name' => $login,
        ]);
    }

    /**
     * Актор запроса.
     *
     * @param int $userId Учётка.
     * @param bool $bypass Обход ACL.
     *
     * @return void
     */
    private function setActor(int $userId, bool $bypass = false): void
    {
        $this->requestContext()->setActor(new RequestActor($userId, [], $bypass));
    }

    /**
     * Вызывает action через приложение.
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
     * Карта назначений страниц из JSON состояния.
     *
     * @param array<string, mixed> $state JSON состояния.
     *
     * @return array<string, mixed> page_key → theme_ref.
     */
    private function pageMap(array $state): array
    {
        $pageThemes = $state['pageThemes'] ?? null;
        if (!$pageThemes instanceof JsonObject) {
            return [];
        }

        return $pageThemes->getMembers();
    }

    /**
     * Строки таблицы после setUp.
     *
     * @param class-string $tableClass Карта.
     *
     * @return IOpenedRecords Строки.
     */
    private function records(string $tableClass): IOpenedRecords
    {
        return $this->smartTableGateway()->open($tableClass)->records();
    }

    /**
     * Ошибка конверта.
     *
     * @param string $errorCode Код.
     * @param array<string, mixed> $payload Конверт.
     *
     * @return void
     */
    private function assertError(string $errorCode, array $payload): void
    {
        self::assertFalse($payload['success']);
        self::assertSame($errorCode, $payload['error']['code']);
    }

    /**
     * Приложение после setUp.
     *
     * @return IApplication Приложение.
     */
    private function application(): IApplication
    {
        self::assertInstanceOf(IApplication::class, $this->application);

        return $this->application;
    }

    /**
     * Контекст запроса после setUp.
     *
     * @return IRequestContext Контекст.
     */
    private function requestContext(): IRequestContext
    {
        self::assertInstanceOf(IRequestContext::class, $this->requestContext);

        return $this->requestContext;
    }

    /**
     * Фасад учётки после setUp.
     *
     * @return IUserAccounts Фасад.
     */
    private function userAccounts(): IUserAccounts
    {
        self::assertInstanceOf(IUserAccounts::class, $this->userAccounts);

        return $this->userAccounts;
    }

    /**
     * Шлюз после setUp.
     *
     * @return ISmartTableGateway Шлюз.
     */
    private function smartTableGateway(): ISmartTableGateway
    {
        self::assertInstanceOf(ISmartTableGateway::class, $this->smartTableGateway);

        return $this->smartTableGateway;
    }
}
