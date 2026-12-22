<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Tests;

use Mifrial\Core\File\Schema\FileSchema;
use Mifrial\Core\File\Table\FileTable;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\Kernel\Interface\Service\IApplication;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Database\DatabaseException;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\IDatabaseConnection;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedTable;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccounts;
use Mifrial\Core\User\Schema\UserSchema;
use Mifrial\Core\User\Table\UserAvatarTable;
use Mifrial\Core\User\Table\UserGroupMemberTable;
use Mifrial\Core\User\Table\UserGroupTable;
use Mifrial\Core\User\Table\UserTable;
use Mifrial\Core\User\Tests\UserMysqlTables;
use Mifrial\Library\Asset\Interface\Container\IAssetContainer;
use Mifrial\Library\Asset\Interface\Service\IAssetCollections;
use Mifrial\Library\Asset\Schema\AssetSchema;
use Mifrial\Library\Asset\Table\AssetCollectionTable;
use Mifrial\Library\Asset\Table\AssetItemTable;
use Mifrial\Roleplay\Standee\Schema\StandeeSchema;
use Mifrial\Roleplay\Standee\Service\StandeePermissionKeys;
use PHPUnit\Framework\TestCase;

final class StandeeHttpMysqlTest extends TestCase
{
    private const VIEWS = ['front', 'front34', 'side', 'back34', 'back'];

    private ?IApplication $application = null;

    private ?IRequestContext $requestContext = null;

    private ?IUserAccounts $userAccounts = null;

    private ?ISmartTableGateway $smartTableGateway = null;

    /**
     * MySQL или skip.
     *
     * @return void
     */
    protected function setUp(): void
    {
        try {
            $this->connectPorts();
        } catch (DatabaseException $exception) {
            self::markTestSkipped($exception->getErrorCode() . ': MySQL is not available for Standee HTTP tests');
        }

        $this->dropTables();
        $this->installSchemas();
    }

    /**
     * Снос таблиц.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->dropTables();
    }

    /**
     * Без актора — AUTH_REQUIRED, без ключей — чтение каталога разрешено.
     *
     * @return void
     */
    public function testAuthAndPermissionGuards(): void
    {
        $anon = $this->dispatch('standee.list', null);
        self::assertFalse($anon['success']);
        self::assertSame('AUTH_REQUIRED', $anon['error']['code']);

        $alice = $this->addUser('alice');
        $this->setActor($alice);
        $list = $this->dispatch('standee.list', null);
        self::assertTrue($list['success']);
        self::assertSame([], $list['data']);
        $getDenied = $this->dispatch('standee.get', ['id' => 1]);
        self::assertFalse($getDenied['success']);
        self::assertSame('AUTH_DENIED', $getDenied['error']['code']);
        $createDenied = $this->dispatch('standee.create', ['code' => 'test', 'title' => 'Test']);
        self::assertFalse($createDenied['success']);
        self::assertSame('AUTH_DENIED', $createDenied['error']['code']);
    }

    /**
     * Создание, пять кадров, показ и отключение.
     *
     * @return void
     */
    public function testCreateFramesListAndDisable(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice, $this->editorKeys(), true);
        $created = $this->dispatch('standee.create', ['code' => 'Test-Pack', 'title' => '  Тестовый набор  ']);
        self::assertTrue($created['success']);
        self::assertSame('test-pack', $created['data']['code']);
        self::assertSame('Тестовый набор', $created['data']['title']);
        self::assertFalse($created['data']['isActive']);
        self::assertCount(5, $created['data']['missingViews']);
        $packId = $created['data']['id'];

        $filePublicId = $this->addFile($alice, 208, 200);
        $assetId = $this->addAsset($this->collectionId(), $this->fileId($filePublicId), true);
        foreach (self::VIEWS as $view) {
            $frame = $this->dispatch('standee.setFrame', [
                'packId' => $packId,
                'view' => $view,
                'assetId' => $assetId,
            ]);
            self::assertTrue($frame['success']);
        }

        $active = $this->dispatch('standee.update', ['id' => $packId, 'isActive' => true]);
        self::assertTrue($active['success']);
        self::assertTrue($active['data']['isActive']);
        self::assertFalse($active['data']['isBroken']);
        self::assertSame($filePublicId, $active['data']['previewPublicId']);
        $listed = $this->dispatch('standee.update', ['id' => $packId, 'isListed' => true]);
        self::assertTrue($listed['success']);
        self::assertTrue($listed['data']['isListed']);
        $shifted = $this->dispatch('standee.update', ['id' => $packId, 'offsetX' => 1]);
        self::assertTrue($shifted['success']);
        self::assertNotSame($listed['data']['revision'], $shifted['data']['revision']);

        $this->setActor($alice);
        $list = $this->dispatch('standee.list', null);
        self::assertTrue($list['success']);
        self::assertCount(1, $list['data']);
        self::assertSame('test-pack', $list['data'][0]['code']);
        self::assertSame($filePublicId, $list['data'][0]['previewPublicId']);
        self::assertStringContainsString($filePublicId, $list['data'][0]['revision']);

        $this->setActor($alice, $this->editorKeys(), true);
        $badGeometry = $this->dispatch('standee.update', ['id' => $packId, 'canvasWidth' => 100]);
        self::assertFalse($badGeometry['success']);
        self::assertSame('STANDEE_INVALID', $badGeometry['error']['code']);

        $disabled = $this->dispatch('standee.disable', ['packId' => $packId]);
        self::assertTrue($disabled['success']);
        $this->setActor($alice);
        self::assertSame([], $this->dispatch('standee.list', null)['data']);
    }

    /**
     * Зеркальные кадры необязательны и не делают набор неполным.
     *
     * @return void
     */
    public function testMirrorFramesAreOptional(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice, $this->editorKeys(), true);
        $created = $this->dispatch('standee.create', ['code' => 'mirror-pack', 'title' => 'Mirror']);
        self::assertTrue($created['success']);
        $packId = (int) $created['data']['id'];
        $filePublicId = $this->addFile($alice, 208, 200);
        $assetId = $this->addAsset($this->collectionId(), $this->fileId($filePublicId), true);
        foreach (self::VIEWS as $view) {
            $frame = $this->dispatch('standee.setFrame', [
                'packId' => $packId,
                'view' => $view,
                'assetId' => $assetId,
            ]);
            self::assertTrue($frame['success']);
        }

        $active = $this->dispatch('standee.update', ['id' => $packId, 'isActive' => true, 'isListed' => true]);
        self::assertTrue($active['success']);
        self::assertFalse($active['data']['isBroken']);
        self::assertSame([], $active['data']['missingViews']);
        self::assertArrayNotHasKey('front34Mirror', $active['data']['views']);

        $mirrorFile = $this->addFile($alice, 208, 200);
        $mirror = $this->dispatch('standee.replaceFrame', [
            'packId' => $packId,
            'view' => 'front34Mirror',
            'filePublicId' => $mirrorFile,
        ]);
        self::assertTrue($mirror['success']);
        self::assertSame($mirrorFile, $mirror['data']['views']['front34Mirror']['publicId']);
        self::assertFalse($mirror['data']['isBroken']);
        self::assertSame([], $mirror['data']['missingViews']);
        self::assertStringContainsString($mirrorFile, $mirror['data']['revision']);
    }

    /**
     * Чужой ассет и неверный файл не привязываются.
     *
     * @return void
     */
    public function testFrameValidation(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice, $this->editorKeys(), true);
        $created = $this->dispatch('standee.create', ['code' => 'test-pack', 'title' => 'Test']);
        self::assertTrue($created['success']);
        $packId = $created['data']['id'];

        $filePublicId = $this->addFile($alice, 100, 200);
        $wrongSize = $this->addAsset($this->collectionId(), $this->fileId($filePublicId), true);
        $bad = $this->dispatch('standee.setFrame', [
            'packId' => $packId,
            'view' => 'front',
            'assetId' => $wrongSize,
        ]);
        self::assertFalse($bad['success']);
        self::assertSame('STANDEE_INVALID', $bad['error']['code']);

        $this->collections()->ensure('Roleplay/Standee', 'other', 'Другие кадры');
        $otherCollectionId = $this->collectionId('other');
        $goodFile = $this->addFile($alice, 208, 200);
        $foreign = $this->addAsset($otherCollectionId, $this->fileId($goodFile), true);
        $foreignFrame = $this->dispatch('standee.setFrame', [
            'packId' => $packId,
            'view' => 'front',
            'assetId' => $foreign,
        ]);
        self::assertFalse($foreignFrame['success']);
        self::assertSame('STANDEE_INVALID', $foreignFrame['error']['code']);

        $personal = $this->addAsset($this->collectionId(), $this->fileId($goodFile), false, $alice);
        $personalFrame = $this->dispatch('standee.setFrame', [
            'packId' => $packId,
            'view' => 'front',
            'assetId' => $personal,
        ]);
        self::assertFalse($personalFrame['success']);
        self::assertSame('STANDEE_INVALID', $personalFrame['error']['code']);
    }

    /**
     * Замена файла переиспользует ассет, плохой файл ничего не создаёт.
     *
     * @return void
     */
    public function testReplaceFrameCreatesAndReusesAsset(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice, $this->editorKeys(), true);
        $created = $this->dispatch('standee.create', ['code' => 'test-pack', 'title' => 'Test']);
        self::assertTrue($created['success']);
        $packId = $created['data']['id'];
        $collectionId = $this->collectionId();

        $first = $this->addFile($alice, 208, 200);
        $replaced = $this->dispatch('standee.replaceFrame', [
            'packId' => $packId,
            'view' => 'front',
            'filePublicId' => $first,
        ]);
        self::assertTrue($replaced['success']);
        $assetId = $replaced['data']['views']['front']['assetId'];
        self::assertSame($first, $replaced['data']['views']['front']['publicId']);
        self::assertSame(1, $this->assetCount($collectionId));

        $second = $this->addFile($alice, 208, 200);
        $again = $this->dispatch('standee.replaceFrame', [
            'packId' => $packId,
            'view' => 'front',
            'filePublicId' => $second,
        ]);
        self::assertTrue($again['success']);
        self::assertSame($assetId, $again['data']['views']['front']['assetId']);
        self::assertSame($second, $again['data']['views']['front']['publicId']);
        self::assertSame(1, $this->assetCount($collectionId));

        $bad = $this->addFile($alice, 100, 200);
        $rejected = $this->dispatch('standee.replaceFrame', [
            'packId' => $packId,
            'view' => 'front',
            'filePublicId' => $bad,
        ]);
        self::assertFalse($rejected['success']);
        self::assertSame('STANDEE_INVALID', $rejected['error']['code']);
        self::assertSame(1, $this->assetCount($collectionId));
        self::assertSame($second, $this->dispatch('standee.get', ['id' => $packId])['data']['views']['front']['publicId']);
    }

    /**
     * Страница наборов и фильтры.
     *
     * @return void
     */
    public function testFindPage(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice, $this->editorKeys(), true);
        self::assertTrue($this->dispatch('standee.create', ['code' => 'alpha', 'title' => 'Альфа'])['success']);
        self::assertTrue($this->dispatch('standee.create', ['code' => 'beta', 'title' => 'Бета'])['success']);

        $page = $this->dispatch('standee.findPage', ['limit' => 50, 'offset' => 0, 'q' => 'альф']);
        self::assertTrue($page['success']);
        self::assertSame(1, $page['data']['total']);
        self::assertSame('alpha', $page['data']['items'][0]['code']);
    }

    /**
     * boot и порты.
     *
     * @return void
     *
     * @throws DatabaseException Если MySQL недоступен.
     */
    private function connectPorts(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $this->application = $application;
        self::assertArrayHasKey('standee.list', $application->getModuleManager()->getRoutes());
        $kernelContainer = $application->getLocator()->get(IKernelContainer::class);
        $requestContext = $kernelContainer->get(IRequestContext::class);
        self::assertInstanceOf(IRequestContext::class, $requestContext);
        $this->requestContext = $requestContext;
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
    }

    /**
     * User + File + Asset + Standee.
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
        (new FileSchema($gateway->open(FileTable::class)->schema()))->install();
        foreach (AssetSchema::getTableClasses() as $tableClass) {
            $gateway->open($tableClass)->schema()->createTable();
        }

        foreach (StandeeSchema::getTableClasses() as $tableClass) {
            $gateway->open($tableClass)->schema()->createTable();
        }
    }

    /**
     * Снос.
     *
     * @return void
     */
    private function dropTables(): void
    {
        if (!$this->smartTableGateway instanceof ISmartTableGateway) {
            return;
        }

        $gateway = $this->smartTableGateway;
        foreach (array_reverse(StandeeSchema::getTableClasses()) as $tableClass) {
            $this->deleteIfExists($gateway->open($tableClass));
        }

        foreach (array_reverse(AssetSchema::getTableClasses()) as $tableClass) {
            $this->deleteIfExists($gateway->open($tableClass));
        }

        $this->deleteIfExists($gateway->open(FileTable::class));
        UserMysqlTables::drop($gateway);
    }

    /**
     * deleteTable если есть.
     *
     * @param IOpenedTable $openedTable Карта.
     *
     * @return void
     */
    private function deleteIfExists(IOpenedTable $openedTable): void
    {
        if ($openedTable->schema()->exists()) {
            $openedTable->schema()->deleteTable();
        }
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
        return $this->userAccounts()->addFromInput([
            'login' => $login,
            'name' => $login,
        ]);
    }

    /**
     * Актор HTTP.
     *
     * @param int $userId Учётка.
     * @param array<int, string> $permissionKeys Ключи.
     * @param bool $hasBypass Обход.
     *
     * @return void
     */
    private function setActor(int $userId, array $permissionKeys = [], bool $hasBypass = false): void
    {
        $this->requestContext()->setActor(new RequestActor($userId, $permissionKeys, $hasBypass));
    }

    /**
     * Ключи редактора.
     *
     * @return array<int, string> Ключи.
     */
    private function editorKeys(): array
    {
        return [
            StandeePermissionKeys::VIEW,
            StandeePermissionKeys::CREATE,
            StandeePermissionKeys::EDIT,
            StandeePermissionKeys::DISABLE,
        ];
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
     * Коллекции.
     *
     * @return IAssetCollections Порт.
     */
    private function collections(): IAssetCollections
    {
        $collections = $this->application()
            ->getLocator()
            ->get(IAssetContainer::class)
            ->get(IAssetCollections::class);
        self::assertInstanceOf(IAssetCollections::class, $collections);

        return $collections;
    }

    /**
     * Id коллекции кадров.
     *
     * @param string $code Код коллекции.
     *
     * @return int Id.
     */
    private function collectionId(string $code = 'frames'): int
    {
        $this->collections()->ensure('Roleplay/Standee', $code, 'Кадры');
        $row = $this->smartTableGateway()
            ->open(AssetCollectionTable::class)
            ->records()
            ->getUnique(ListQuery::fromOptions([
                'filter' => ['=module' => 'Roleplay/Standee', '=code' => $code],
                'limit' => 1,
            ]));
        self::assertIsArray($row);

        return (int) $row['id'];
    }

    /**
     * Файл с размерами.
     *
     * @param int $ownerId Владелец.
     * @param int $width Ширина.
     * @param int $height Высота.
     *
     * @return string Public id.
     */
    private function addFile(int $ownerId, int $width, int $height): string
    {
        $publicId = bin2hex(random_bytes(16));
        $this->smartTableGateway()->open(FileTable::class)->records()->add([
            'public_id' => $publicId,
            'owner_id' => $ownerId,
            'original_name' => 'frame.png',
            'mime' => 'image/png',
            'size' => 1024,
            'sha256' => hash('sha256', $publicId),
            'storage_path' => 'var/file/test/' . $publicId . '.png',
            'width' => $width,
            'height' => $height,
            'is_archived' => false,
            'is_derived' => false,
        ]);

        return $publicId;
    }

    /**
     * Внутренний id файла.
     *
     * @param string $publicId Public id.
     *
     * @return int Id.
     */
    private function fileId(string $publicId): int
    {
        $row = $this->smartTableGateway()
            ->open(FileTable::class)
            ->records()
            ->getUnique(ListQuery::fromOptions([
                'filter' => ['public_id' => $publicId],
                'limit' => 1,
            ]));
        self::assertIsArray($row);

        return (int) $row['id'];
    }

    /**
     * Ассет кадра.
     *
     * @param int $collectionId Коллекция.
     * @param int $fileId Файл.
     * @param bool $isShared Общий.
     * @param int|null $ownerId Владелец личного.
     *
     * @return int Id ассета.
     */
    private function addAsset(int $collectionId, int $fileId, bool $isShared, ?int $ownerId = null): int
    {
        return $this->smartTableGateway()->open(AssetItemTable::class)->records()->add([
            'collection_id' => $collectionId,
            'file_id' => $fileId,
            'preview_file_id' => null,
            'is_shared' => $isShared,
            'owner_id' => $isShared ? null : $ownerId,
            'name' => 'frame',
            'meta' => [],
            'is_archived' => false,
        ]);
    }

    /**
     * Число неархивных ассетов коллекции.
     *
     * @param int $collectionId Коллекция.
     *
     * @return int Число.
     */
    private function assetCount(int $collectionId): int
    {
        $rows = $this->smartTableGateway()
            ->open(AssetItemTable::class)
            ->records()
            ->getList(ListQuery::fromOptions([
                'filter' => ['=collection_id' => $collectionId, '=is_archived' => false],
                'limit' => 100,
            ]))
            ->rows();

        return count($rows);
    }

    /**
     * Приложение.
     *
     * @return IApplication Приложение.
     */
    private function application(): IApplication
    {
        self::assertInstanceOf(IApplication::class, $this->application);

        return $this->application;
    }

    /**
     * Контекст.
     *
     * @return IRequestContext Контекст.
     */
    private function requestContext(): IRequestContext
    {
        self::assertInstanceOf(IRequestContext::class, $this->requestContext);

        return $this->requestContext;
    }

    /**
     * Учётки.
     *
     * @return IUserAccounts Порт.
     */
    private function userAccounts(): IUserAccounts
    {
        self::assertInstanceOf(IUserAccounts::class, $this->userAccounts);

        return $this->userAccounts;
    }

    /**
     * Шлюз таблиц.
     *
     * @return ISmartTableGateway Шлюз.
     */
    private function smartTableGateway(): ISmartTableGateway
    {
        self::assertInstanceOf(ISmartTableGateway::class, $this->smartTableGateway);

        return $this->smartTableGateway;
    }
}
