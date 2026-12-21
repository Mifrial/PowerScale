<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Tests\Support\MysqlSchemaFixture;
use Mifrial\Core\Theme\Dto\NewTheme;
use Mifrial\Core\Theme\Dto\ThemePatch;
use Mifrial\Core\Theme\Dto\ThemeRecord;
use Mifrial\Core\Theme\Dto\ThemeState;
use Mifrial\Core\Theme\Exception\ThemeInvalidException;
use Mifrial\Core\Theme\Interface\Container\IThemeContainer;
use Mifrial\Core\Theme\Interface\Service\IThemes;
use Mifrial\Core\Theme\Schema\ThemeSchema;
use Mifrial\Core\Theme\Table\UserThemePageTable;
use Mifrial\Core\Theme\Table\UserThemePreferenceTable;
use Mifrial\Core\Theme\Table\UserThemeTable;
use Mifrial\Core\Theme\Tests\Fixture\ThemeFixtures;
use Mifrial\Core\Theme\Value\ThemeSeeds;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccounts;
use Mifrial\Core\User\Schema\UserSchema;
use Mifrial\Core\User\Table\UserAvatarTable;
use Mifrial\Core\User\Table\UserGroupMemberTable;
use Mifrial\Core\User\Table\UserGroupTable;
use Mifrial\Core\User\Table\UserTable;
use PHPUnit\Framework\TestCase;

final class ThemeMysqlTest extends TestCase
{
    use MysqlSchemaFixture;

    private ?IThemes $themes = null;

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
            self::markTestSkipped($exception->getErrorCode() . ': MySQL is not available for Theme tests');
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
     * Create: ref, seed round-trip, равные времена и presence в state.
     *
     * @return void
     */
    public function testCreateAndState(): void
    {
        $userId = $this->addUser('theme-create');
        $actor = ThemeFixtures::actor($userId);
        $seedInput = ThemeFixtures::seeds('#7b4bb7', '#f9dcec');
        $created = $this->themes()->add($actor, NewTheme::fromNormalized([
            'title' => '  Моя тема  ',
            'seeds' => $seedInput,
        ]));

        self::assertSame('user-' . $created->getId(), $created->getRef());
        self::assertSame($userId, $created->getUserId());
        self::assertSame('Моя тема', $created->getTitle());
        self::assertSame(ThemeFixtures::seeds(), $created->getSeeds()->toArray());
        self::assertSame($created->getCreatedAt()->toUnix(), $created->getUpdatedAt()->toUnix());
        self::assertSame(
            $created->getSeeds()->toArray(),
            ThemeSeeds::fromNormalized($created->getSeeds()->toArray())->toArray(),
        );

        $state = $this->themes()->getState($actor);
        self::assertCount(1, $state->getThemes());
        self::assertSame($created->getId(), $state->getThemes()[0]->getId());
        self::assertNull($state->getDefaultThemeRef());
        self::assertSame([], $state->getPageThemes());
    }

    /**
     * Владение: чужая тема не видна и не меняется.
     *
     * @return void
     */
    public function testOwnership(): void
    {
        $alice = $this->addUser('theme-alice');
        $bob = $this->addUser('theme-bob');
        $aliceActor = ThemeFixtures::actor($alice);
        $bobActor = ThemeFixtures::actor($bob);
        $aliceTheme = $this->addTheme($aliceActor, 'Тема Alice');

        $bobState = $this->themes()->getState($bobActor);
        self::assertSame([], $bobState->getThemes());
        self::assertNull($bobState->getDefaultThemeRef());
        self::assertSame([], $bobState->getPageThemes());

        $this->assertError('THEME_NOT_FOUND', fn () => $this->themes()->update(
            $bobActor,
            $aliceTheme->getId(),
            ThemePatch::fromNormalized(['title' => 'Взлом']),
        ));
        $this->assertError('THEME_NOT_FOUND', fn () => $this->themes()->delete(
            $bobActor,
            $aliceTheme->getId(),
        ));
        self::assertSame('Тема Alice', $this->themes()->getState($aliceActor)->getThemes()[0]->getTitle());
    }

    /**
     * Уникальность названия только внутри аккаунта.
     *
     * @return void
     */
    public function testTitleIsUniquePerUser(): void
    {
        $alice = $this->addUser('theme-unique-alice');
        $bob = $this->addUser('theme-unique-bob');
        $aliceTheme = $this->addTheme(ThemeFixtures::actor($alice), 'Одинаковая');
        $bobTheme = $this->addTheme(ThemeFixtures::actor($bob), 'Одинаковая');

        self::assertNotSame($aliceTheme->getId(), $bobTheme->getId());
        $this->assertError('THEME_DUPLICATE', fn () => $this->addTheme(
            ThemeFixtures::actor($alice),
            'Одинаковая',
        ));
    }

    /**
     * Лимит 20 и освобождение слота удалением.
     *
     * @return void
     */
    public function testThemeLimitAndSlotRelease(): void
    {
        $userId = $this->addUser('theme-limit');
        $actor = ThemeFixtures::actor($userId);
        $firstTheme = null;
        for ($index = 1; $index <= 20; $index++) {
            $theme = $this->addTheme($actor, 'Тема ' . $index);
            $firstTheme ??= $theme;
        }

        $this->assertError('THEME_LIMIT', fn () => $this->addTheme($actor, 'Тема 21'));

        self::assertInstanceOf(ThemeRecord::class, $firstTheme);
        $this->themes()->delete($actor, $firstTheme->getId());
        $replacement = $this->addTheme($actor, 'Тема 21');
        self::assertSame('Тема 21', $replacement->getTitle());
        self::assertCount(20, $this->themes()->getState($actor)->getThemes());
    }

    /**
     * setDefault: своя, встроенная, null; неизвестная и чужая отвергаются.
     *
     * @return void
     */
    public function testSetDefaultVariants(): void
    {
        $userId = $this->addUser('theme-default');
        $otherId = $this->addUser('theme-default-other');
        $actor = ThemeFixtures::actor($userId);
        $theme = $this->addTheme($actor, 'Своя');
        $foreignTheme = $this->addTheme(ThemeFixtures::actor($otherId), 'Чужая');

        $this->themes()->setDefault($actor, $theme->getRef());
        self::assertSame($theme->getRef(), $this->themes()->getState($actor)->getDefaultThemeRef());
        $this->themes()->setDefault($actor, 'fairy');
        self::assertSame('fairy', $this->themes()->getState($actor)->getDefaultThemeRef());
        $this->themes()->setDefault($actor, null);
        self::assertNull($this->themes()->getState($actor)->getDefaultThemeRef());

        $this->assertError('THEME_INVALID', fn () => $this->themes()->setDefault($actor, 'light'));
        $this->assertError('THEME_INVALID', fn () => $this->themes()->setDefault($actor, 'unknown-theme'));
        $this->assertError('THEME_NOT_FOUND', fn () => $this->themes()->setDefault(
            $actor,
            $foreignTheme->getRef(),
        ));
    }

    /**
     * setPageTheme вставляет и перезаписывает, clear идемпотентен.
     *
     * @return void
     */
    public function testPageThemeSetUpdateClear(): void
    {
        $userId = $this->addUser('theme-page');
        $otherId = $this->addUser('theme-page-other');
        $actor = ThemeFixtures::actor($userId);
        $theme = $this->addTheme($actor, 'Своя');
        $foreignTheme = $this->addTheme(ThemeFixtures::actor($otherId), 'Чужая');

        $this->themes()->setPageTheme($actor, 'CardTable', $theme->getRef());
        self::assertSame(['CardTable' => $theme->getRef()], $this->pageMap($this->themes()->getState($actor)));
        $this->themes()->setPageTheme($actor, 'CardTable', 'fairy');
        self::assertSame(['CardTable' => 'fairy'], $this->pageMap($this->themes()->getState($actor)));
        $this->themes()->clearPageTheme($actor, 'CardTable');
        self::assertSame([], $this->pageMap($this->themes()->getState($actor)));
        $this->themes()->clearPageTheme($actor, 'CardTable');

        $this->assertError('THEME_INVALID', fn () => $this->themes()->setPageTheme(
            $actor,
            'card-table',
            'fairy',
        ));
        $this->assertError('THEME_NOT_FOUND', fn () => $this->themes()->setPageTheme(
            $actor,
            'CardTable',
            $foreignTheme->getRef(),
        ));
    }

    /**
     * page_key сравнивается регистрозависимо.
     *
     * @return void
     */
    public function testPageKeyIsCaseSensitive(): void
    {
        $userId = $this->addUser('theme-case');
        $actor = ThemeFixtures::actor($userId);
        $this->themes()->setPageTheme($actor, 'CardTable', 'fairy');
        $this->themes()->setPageTheme($actor, 'cardtable', 'orkhan');
        self::assertSame(
            ['CardTable' => 'fairy', 'cardtable' => 'orkhan'],
            $this->pageMap($this->themes()->getState($actor)),
        );

        $this->themes()->clearPageTheme($actor, 'cardtable');
        self::assertSame(['CardTable' => 'fairy'], $this->pageMap($this->themes()->getState($actor)));
    }

    /**
     * Удаление темы чистит default и страницы владельца.
     *
     * @return void
     */
    public function testDeleteClearsReferences(): void
    {
        $userId = $this->addUser('theme-delete-refs');
        $actor = ThemeFixtures::actor($userId);
        $theme = $this->addTheme($actor, 'Удаляемая');
        $this->themes()->setDefault($actor, $theme->getRef());
        $this->themes()->setPageTheme($actor, 'CardTable', $theme->getRef());
        $this->themes()->setPageTheme($actor, 'UserProfile', $theme->getRef());

        $this->themes()->delete($actor, $theme->getId());

        $state = $this->themes()->getState($actor);
        self::assertSame([], $state->getThemes());
        self::assertNull($state->getDefaultThemeRef());
        self::assertSame([], $this->pageMap($state));
        self::assertSame(0, $this->countRows(UserThemePageTable::class, ['user_id' => $userId]));
        $preference = $this->records(UserThemePreferenceTable::class)->getUnique(ListQuery::fromOptions([
            'filter' => ['user_id' => $userId],
            'limit' => 1,
        ]));
        self::assertNull($preference['default_theme_ref'] ?? null);
    }

    /**
     * Удаление учётки каскадом чистит все три таблицы.
     *
     * @return void
     */
    public function testUserDeleteCascades(): void
    {
        $userId = $this->addUser('theme-cascade');
        $actor = ThemeFixtures::actor($userId);
        $theme = $this->addTheme($actor, 'Каскад');
        $this->themes()->setDefault($actor, $theme->getRef());
        $this->themes()->setPageTheme($actor, 'CardTable', $theme->getRef());

        $this->smartTableGateway()->open(UserTable::class)->records()->delete($userId);

        foreach (
            [UserThemeTable::class, UserThemePreferenceTable::class, UserThemePageTable::class] as $tableClass
        ) {
            self::assertSame(0, $this->countRows($tableClass, ['user_id' => $userId]), $tableClass);
        }
    }

    /**
     * Невалидный seed через фасад не оставляет строки.
     *
     * @return void
     */
    public function testInvalidSeedLeavesNoRows(): void
    {
        $userId = $this->addUser('theme-invalid-seed');
        $actor = ThemeFixtures::actor($userId);
        $invalidSeeds = ThemeFixtures::seeds();
        unset($invalidSeeds['primary']);

        $this->assertError('THEME_INVALID', fn () => $this->themes()->add(
            $actor,
            NewTheme::fromNormalized(['title' => 'Битая', 'seeds' => $invalidSeeds]),
        ));
        self::assertSame(0, $this->countRows(UserThemeTable::class, ['user_id' => $userId]));
        self::assertSame([], $this->themes()->getState($actor)->getThemes());
    }

    /**
     * Повторная запись перезаписывает default и страницу.
     *
     * @return void
     */
    public function testLastWriteWins(): void
    {
        $userId = $this->addUser('theme-lww');
        $actor = ThemeFixtures::actor($userId);
        $first = $this->addTheme($actor, 'Первая');
        $second = $this->addTheme($actor, 'Вторая');

        $this->themes()->setDefault($actor, $first->getRef());
        $this->themes()->setDefault($actor, $second->getRef());
        $this->themes()->setPageTheme($actor, 'CardTable', $first->getRef());
        $this->themes()->setPageTheme($actor, 'CardTable', $second->getRef());

        $state = $this->themes()->getState($actor);
        self::assertSame($second->getRef(), $state->getDefaultThemeRef());
        self::assertSame(['CardTable' => $second->getRef()], $this->pageMap($state));
    }

    /**
     * Чтение отбрасывает валидные по формату, но висячие ссылки.
     *
     * @return void
     */
    public function testReadSanitizesDanglingRefs(): void
    {
        $userId = $this->addUser('theme-sanitize');
        $actor = ThemeFixtures::actor($userId);
        $now = DateTime::now();
        $this->records(UserThemePreferenceTable::class)->add([
            'user_id' => $userId,
            'default_theme_ref' => 'user-999',
            'updated_at' => $now,
        ]);
        $this->records(UserThemePageTable::class)->add([
            'user_id' => $userId,
            'page_key' => 'CardTable',
            'theme_ref' => 'user-999',
            'updated_at' => $now,
        ]);
        $this->records(UserThemePageTable::class)->add([
            'user_id' => $userId,
            'page_key' => 'UserProfile',
            'theme_ref' => 'unknown-theme',
            'updated_at' => $now,
        ]);

        $danglingState = $this->themes()->getState($actor);
        self::assertNull($danglingState->getDefaultThemeRef());
        self::assertSame([], $this->pageMap($danglingState));

        $this->themes()->setDefault($actor, 'fairy');
        $this->themes()->setPageTheme($actor, 'CardTable', 'orkhan');
        $knownState = $this->themes()->getState($actor);
        self::assertSame('fairy', $knownState->getDefaultThemeRef());
        self::assertSame(['CardTable' => 'orkhan'], $this->pageMap($knownState));
    }

    /**
     * Битый формат ссылки в строке страницы даёт THEME_INVALID.
     *
     * @return void
     */
    public function testBrokenPageRefIsInvalidOnRead(): void
    {
        $userId = $this->addUser('theme-broken-page');
        $actor = ThemeFixtures::actor($userId);
        $this->records(UserThemePageTable::class)->add([
            'user_id' => $userId,
            'page_key' => 'CardTable',
            'theme_ref' => 'bad ref',
            'updated_at' => DateTime::now(),
        ]);

        $this->expectException(ThemeInvalidException::class);
        $this->themes()->getState($actor);
    }

    /**
     * Bypass не расширяет доступ к чужим темам.
     *
     * @return void
     */
    public function testBypassDoesNotExpandAccess(): void
    {
        $alice = $this->addUser('theme-bypass-alice');
        $bob = $this->addUser('theme-bypass-bob');
        $bobTheme = $this->addTheme(ThemeFixtures::actor($bob), 'Тема Bob');

        $aliceBypass = ThemeFixtures::actor($alice, true);
        self::assertSame([], $this->themes()->getState($aliceBypass)->getThemes());
        $this->assertError('THEME_NOT_FOUND', fn () => $this->themes()->update(
            $aliceBypass,
            $bobTheme->getId(),
            ThemePatch::fromNormalized(['title' => 'Взлом']),
        ));
        $this->assertError('THEME_NOT_FOUND', fn () => $this->themes()->delete(
            $aliceBypass,
            $bobTheme->getId(),
        ));
        $this->assertError('THEME_NOT_FOUND', fn () => $this->themes()->setDefault(
            $aliceBypass,
            $bobTheme->getRef(),
        ));
    }

    /**
     * Rename, пустой patch и дубль названия.
     *
     * @return void
     */
    public function testRenameEmptyPatchAndDuplicate(): void
    {
        $userId = $this->addUser('theme-rename');
        $actor = ThemeFixtures::actor($userId);
        $first = $this->addTheme($actor, 'A');
        $second = $this->addTheme($actor, 'B');

        $renamed = $this->themes()->update($actor, $first->getId(), ThemePatch::fromNormalized([
            'title' => '  A2  ',
        ]));
        self::assertSame('A2', $renamed->getTitle());
        $this->assertError('THEME_INVALID', fn () => $this->themes()->update(
            $actor,
            $first->getId(),
            ThemePatch::fromNormalized([]),
        ));
        $this->assertError('THEME_DUPLICATE', fn () => $this->themes()->update(
            $actor,
            $first->getId(),
            ThemePatch::fromNormalized(['title' => $second->getTitle()]),
        ));
    }

    /**
     * Подключает приложение и порты Theme.
     *
     * @return void
     */
    private function connectTheme(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $locator = $application->getLocator();
        $themeContainer = $locator->get(IThemeContainer::class);
        self::assertInstanceOf(IThemeContainer::class, $themeContainer);
        $themes = $themeContainer->get(IThemes::class);
        self::assertInstanceOf(IThemes::class, $themes);
        $this->themes = $themes;
        $userAccounts = $locator->get(IUserContainer::class)->get(IUserAccounts::class);
        self::assertInstanceOf(IUserAccounts::class, $userAccounts);
        $this->userAccounts = $userAccounts;
        $smartTableContainer = $locator->get(ISmartTableContainer::class);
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
     * Создаёт тему валидным seed.
     *
     * @param RequestActor $actor Владелец.
     * @param string $title Название.
     *
     * @return ThemeRecord Запись.
     */
    private function addTheme(RequestActor $actor, string $title): ThemeRecord
    {
        return $this->themes()->add($actor, NewTheme::fromNormalized([
            'title' => $title,
            'seeds' => ThemeFixtures::seeds(),
        ]));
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
     * Карта назначений страниц из состояния.
     *
     * @param ThemeState $state Снимок.
     *
     * @return array<string, string> page_key → theme_ref.
     */
    private function pageMap(ThemeState $state): array
    {
        $pageMap = [];
        foreach ($state->getPageThemes() as $pageTheme) {
            $pageMap[$pageTheme->getPageKey()] = $pageTheme->getThemeRef();
        }

        return $pageMap;
    }

    /**
     * Число строк таблицы по фильтру.
     *
     * @param class-string $tableClass Карта.
     * @param array<string, mixed> $filter Условия.
     *
     * @return int Количество.
     */
    private function countRows(string $tableClass, array $filter): int
    {
        return count($this->records($tableClass)->getList(ListQuery::fromOptions([
            'filter' => $filter,
            'limit' => 100,
        ]))->rows());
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
     * Проверяет доменный код ошибки.
     *
     * @param string $errorCode Код.
     * @param callable $work Сценарий.
     *
     * @return void
     */
    private function assertError(string $errorCode, callable $work): void
    {
        try {
            $work();
            self::fail('Expected error ' . $errorCode);
        } catch (ActionException $exception) {
            self::assertSame($errorCode, $exception->getErrorCode());
        }
    }

    /**
     * Фасад тем после setUp.
     *
     * @return IThemes Фасад.
     */
    private function themes(): IThemes
    {
        self::assertInstanceOf(IThemes::class, $this->themes);

        return $this->themes;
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
