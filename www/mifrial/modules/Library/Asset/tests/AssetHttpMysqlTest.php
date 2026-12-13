<?php

declare(strict_types=1);

namespace Mifrial\Library\Asset\Tests;

use Imagick;
use ImagickPixel;
use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Dto\FileSettings;
use Mifrial\Core\File\Repository\FileRepository;
use Mifrial\Core\File\Schema\FileSchema;
use Mifrial\Core\File\Service\FileDerivedService;
use Mifrial\Core\File\Service\FileIntake;
use Mifrial\Core\File\Service\FileReadService;
use Mifrial\Core\File\Service\FilesService;
use Mifrial\Core\File\Service\FileStorageFactory;
use Mifrial\Core\File\Table\FileTable;
use Mifrial\Core\Image\Service\ImagePortFactory;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\Kernel\Interface\Service\IApplication;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\Kernel\Value\Optional\OptionalArray;
use Mifrial\Core\Kernel\Value\Optional\OptionalString;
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
use Mifrial\Core\User\Service\UserAccess;
use Mifrial\Core\User\Table\UserAvatarTable;
use Mifrial\Core\User\Table\UserGroupMemberTable;
use Mifrial\Core\User\Table\UserGroupTable;
use Mifrial\Core\User\Table\UserTable;
use Mifrial\Library\Asset\Dto\Action\CreateAssetInput;
use Mifrial\Library\Asset\Dto\Action\ReplaceAssetFileInput;
use Mifrial\Library\Asset\Exception\AssetFileInvalidException;
use Mifrial\Library\Asset\Interface\Container\IAssetContainer;
use Mifrial\Library\Asset\Interface\Service\IAssetCollections;
use Mifrial\Library\Asset\Repository\AssetCollectionRepository;
use Mifrial\Library\Asset\Repository\AssetItemRepository;
use Mifrial\Library\Asset\Schema\AssetSchema;
use Mifrial\Library\Asset\Service\AssetFileResolver;
use Mifrial\Library\Asset\Service\AssetHttpService;
use Mifrial\Library\Asset\Service\AssetInputValidator;
use Mifrial\Library\Asset\Service\AssetLookupService;
use Mifrial\Library\Asset\Service\AssetPreviewService;
use Mifrial\Library\Asset\Service\AssetRowErrors;
use Mifrial\Library\Asset\Service\AssetViewAssembler;
use Mifrial\Library\Asset\Setup\BackfillAssetPreviewsStep;
use Mifrial\Library\Asset\Table\AssetCollectionTable;
use Mifrial\Library\Asset\Table\AssetItemTable;
use Mifrial\Library\Asset\Tests\Fixture\PreviewLogger;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class AssetHttpMysqlTest extends TestCase
{
    private const MODULE = 'Roleplay/Scene';

    private const COLLECTION = 'decor';

    private ?IApplication $application = null;

    private ?IRequestContext $requestContext = null;

    private ?IUserAccounts $userAccounts = null;

    private ?ISmartTableGateway $smartTableGateway = null;

    private string $storageRoot = '';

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
            self::markTestSkipped($exception->getErrorCode() . ': MySQL is not available for Asset HTTP tests');
        }

        $this->dropTables();
        $this->installSchemas();
        $this->storageRoot = sys_get_temp_dir() . '/opencode-asset-preview-' . bin2hex(random_bytes(6));
        mkdir($this->storageRoot, 0770, true);
    }

    /**
     * Снос таблиц.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->dropTables();
        $this->removeDirectory($this->storageRoot);
    }

    /**
     * Аноним, неизвестная коллекция и идемпотентный ensure.
     *
     * @return void
     */
    public function testAuthRequiredAndCollections(): void
    {
        $anonymous = $this->dispatch('asset.findPage', $this->pagePayload());
        self::assertFalse($anonymous['success']);
        self::assertSame('AUTH_REQUIRED', $anonymous['error']['code']);

        $alice = $this->addUser('alice');
        $this->setActor($alice);
        $unknown = $this->dispatch('asset.findPage', $this->pagePayload());
        self::assertFalse($unknown['success']);
        self::assertSame('ASSET_INVALID', $unknown['error']['code']);

        $this->collections()->ensure(self::MODULE, self::COLLECTION, 'Декор');
        $this->collections()->ensure(self::MODULE, self::COLLECTION, 'Декор');
        self::assertSame(1, $this->countCollections());

        $empty = $this->dispatch('asset.findPage', $this->pagePayload());
        self::assertTrue($empty['success']);
        self::assertSame(0, $empty['data']['total']);
    }

    /**
     * Общая и личная части, права и архив.
     *
     * @return void
     */
    public function testSharedAndPersonalVisibility(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $admin = $this->addUser('admin');
        $this->collections()->ensure(self::MODULE, self::COLLECTION, 'Декор');

        $this->setActor($alice);
        $aliceFile = $this->addFile($alice);
        $personal = $this->dispatch('asset.create', $this->createPayload($aliceFile, 'personal'));
        self::assertTrue($personal['success']);
        self::assertSame('tree', $personal['data']['name']);
        self::assertFalse($personal['data']['isShared']);
        self::assertSame($alice, $personal['data']['ownerId']);
        self::assertSame($aliceFile, $personal['data']['filePublicId']);
        // Байтов на диске нет: soft-fail оставляет превью пустым.
        self::assertNull($personal['data']['previewPublicId']);
        self::assertSame('tree.png', $personal['data']['originalName']);
        self::assertSame(256, $personal['data']['width']);
        self::assertSame(340, $personal['data']['height']);
        self::assertSame('image/png', $personal['data']['mime']);
        self::assertSame(self::MODULE, $personal['data']['collectionModule']);

        $sharedDenied = $this->dispatch('asset.create', $this->createPayload($aliceFile, 'shared'));
        self::assertFalse($sharedDenied['success']);
        self::assertSame('ASSET_DENIED', $sharedDenied['error']['code']);

        $this->setActor($bob);
        self::assertSame(0, $this->dispatch('asset.findPage', $this->pagePayload('personal'))['data']['total']);
        self::assertSame(0, $this->dispatch('asset.findPage', $this->pagePayload('shared'))['data']['total']);

        $this->setActor($admin, [], true);
        $adminFile = $this->addFile($admin);
        $shared = $this->dispatch('asset.create', $this->createPayload($adminFile, 'shared', 'Дерево'));
        self::assertTrue($shared['success']);
        self::assertTrue($shared['data']['isShared']);
        self::assertNull($shared['data']['ownerId']);
        self::assertSame('Дерево', $shared['data']['name']);
        self::assertSame(0, $this->dispatch('asset.findPage', $this->pagePayload('personal'))['data']['total']);

        $this->setActor($bob);
        $bobShared = $this->dispatch('asset.findPage', $this->pagePayload('shared'));
        self::assertSame(1, $bobShared['data']['total']);
        self::assertSame('Дерево', $bobShared['data']['items'][0]['name']);
        self::assertNull($bobShared['data']['items'][0]['previewPublicId']);

        $deniedUpdate = $this->dispatch('asset.update', ['id' => $shared['data']['id'], 'name' => 'Куст']);
        self::assertFalse($deniedUpdate['success']);
        self::assertSame('ASSET_DENIED', $deniedUpdate['error']['code']);

        $this->setActor($alice);
        $updated = $this->dispatch('asset.update', ['id' => $personal['data']['id'], 'name' => 'Моё дерево']);
        self::assertTrue($updated['success']);
        self::assertSame('Моё дерево', $updated['data']['name']);

        $this->setActor($bob);
        $foreignUpdate = $this->dispatch('asset.update', ['id' => $personal['data']['id'], 'name' => 'Чужое']);
        self::assertFalse($foreignUpdate['success']);
        self::assertSame('ASSET_DENIED', $foreignUpdate['error']['code']);

        $this->setActor($admin, [], true);
        $renamed = $this->dispatch('asset.update', ['id' => $shared['data']['id'], 'name' => 'Большое дерево']);
        self::assertTrue($renamed['success']);
        self::assertSame('Большое дерево', $renamed['data']['name']);

        $this->setActor($alice);
        $archiveDenied = $this->dispatch('asset.archive', ['id' => $shared['data']['id']]);
        self::assertFalse($archiveDenied['success']);
        self::assertSame('ASSET_DENIED', $archiveDenied['error']['code']);

        $this->setActor($admin, [], true);
        $archived = $this->dispatch('asset.archive', ['id' => $shared['data']['id']]);
        self::assertTrue($archived['success']);
        self::assertSame(0, $this->dispatch('asset.findPage', $this->pagePayload('shared'))['data']['total']);
        self::assertTrue($this->hasFileRow($adminFile));

        $this->setActor($alice);
        $ownArchive = $this->dispatch('asset.archive', ['id' => $personal['data']['id']]);
        self::assertTrue($ownArchive['success']);
        self::assertSame(0, $this->dispatch('asset.findPage', $this->pagePayload('personal'))['data']['total']);
        self::assertTrue($this->hasFileRow($aliceFile));
    }

    /**
     * Подмена файла сохраняет ассет и принимает только свой оригинал.
     *
     * @return void
     */
    public function testReplaceFileKeepsAssetAndRejectsForeignFile(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->collections()->ensure(self::MODULE, self::COLLECTION, 'Декор');
        $meta = ['code' => 'tree.olive-02', 'kind' => 'tree', 'size' => 30];

        $this->setActor($alice);
        $firstFile = $this->insertRealImage($alice, 640, 480);
        $created = $this->assetHttpService()->create(new CreateAssetInput(
            self::MODULE,
            self::COLLECTION,
            $firstFile,
            'personal',
            OptionalString::present('Олива'),
            OptionalArray::present($meta),
        ));
        $assetId = $created['id'];
        $oldPreview = $created['previewPublicId'];
        self::assertIsString($oldPreview);

        $secondFile = $this->insertRealImage($alice, 800, 600);
        $replaced = $this->assetHttpService()->replaceFile(new ReplaceAssetFileInput($assetId, $secondFile));
        self::assertSame($assetId, $replaced['id']);
        self::assertSame('Олива', $replaced['name']);
        self::assertEquals($meta, $replaced['meta']);
        self::assertSame($secondFile, $replaced['filePublicId']);
        self::assertNotSame($oldPreview, $replaced['previewPublicId']);
        self::assertSame(800, $replaced['width']);
        self::assertSame(600, $replaced['height']);

        // Маршрут тот же сценарий, но через контейнер приложения.
        $thirdFile = $this->insertRealImage($alice, 700, 500);
        $viaRoute = $this->dispatch('asset.replaceFile', ['id' => $assetId, 'filePublicId' => $thirdFile]);
        self::assertTrue($viaRoute['success']);
        self::assertSame($thirdFile, $viaRoute['data']['filePublicId']);
        self::assertSame($assetId, $viaRoute['data']['id']);

        $foreignFile = $this->insertRealImage($bob, 640, 480);
        $foreign = $this->dispatch('asset.replaceFile', ['id' => $assetId, 'filePublicId' => $foreignFile]);
        self::assertFalse($foreign['success']);
        self::assertSame('ASSET_FILE_INVALID', $foreign['error']['code']);

        $this->setActor($bob);
        $denied = $this->dispatch('asset.replaceFile', ['id' => $assetId, 'filePublicId' => $foreignFile]);
        self::assertFalse($denied['success']);
        self::assertSame('ASSET_DENIED', $denied['error']['code']);

        $this->setActor($alice);
        $missing = $this->dispatch('asset.replaceFile', ['id' => 99999, 'filePublicId' => $thirdFile]);
        self::assertFalse($missing['success']);
        self::assertSame('ASSET_NOT_FOUND', $missing['error']['code']);
    }

    /**
     * Поиск ассетов по коду коллекции: личный владельца важнее общего.
     *
     * @return void
     */
    public function testLookupByCodesPrefersOwnerAndKeepsShared(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $admin = $this->addUser('admin');
        $this->collections()->ensure(self::MODULE, self::COLLECTION, 'Декор');
        $meta = ['code' => 'tree.broadleaf-01', 'kind' => 'tree', 'size' => 120];

        $this->setActor($alice);
        $aliceFile = $this->addFile($alice);
        $personal = $this->dispatch('asset.create', $this->createPayload($aliceFile, 'personal', 'Дуб', $meta));
        self::assertTrue($personal['success']);

        $this->setActor($admin, [], true);
        $sharedFile = $this->addFile($admin);
        $shared = $this->dispatch('asset.create', $this->createPayload($sharedFile, 'shared', 'Общий дуб', $meta));
        self::assertTrue($shared['success']);

        $lookup = new AssetLookupService(
            $this->itemRepository(),
            $this->collectionRepository(),
            new AssetFileResolver($this->filesService()),
        );

        $owner = $lookup->findByCodes(self::MODULE, self::COLLECTION, ['tree.broadleaf-01'], $alice);
        self::assertCount(1, $owner);
        self::assertSame($aliceFile, $owner[0]['filePublicId']);
        self::assertSame('Дуб', $owner[0]['name']);
        self::assertSame(256, $owner[0]['width']);
        self::assertSame(340, $owner[0]['height']);

        $byId = $lookup->findByIds([(int) $personal['data']['id']]);
        self::assertSame(256, $byId[(int) $personal['data']['id']]['width']);
        self::assertSame(340, $byId[(int) $personal['data']['id']]['height']);

        $sharedOnly = $lookup->findByCodes(self::MODULE, self::COLLECTION, ['tree.broadleaf-01']);
        self::assertCount(1, $sharedOnly);
        self::assertSame($sharedFile, $sharedOnly[0]['filePublicId']);

        $foreign = $lookup->findByCodes(self::MODULE, self::COLLECTION, ['tree.broadleaf-01'], $bob);
        self::assertCount(1, $foreign);
        self::assertSame($sharedFile, $foreign[0]['filePublicId']);
    }

    /**
     * Ошибки файла, имени, границ, поиска и неизвестного ассета.
     *
     * @return void
     */
    public function testValidation(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice);
        $this->collections()->ensure(self::MODULE, self::COLLECTION, 'Декор');

        $gifFile = $this->addFile($alice, 'image/gif');
        $gif = $this->dispatch('asset.create', $this->createPayload($gifFile, 'personal'));
        self::assertFalse($gif['success']);
        self::assertSame('ASSET_FILE_INVALID', $gif['error']['code']);

        $archivedFile = $this->addFile($alice, 'image/png', true);
        $archived = $this->dispatch('asset.create', $this->createPayload($archivedFile, 'personal'));
        self::assertFalse($archived['success']);
        self::assertSame('ASSET_FILE_INVALID', $archived['error']['code']);

        $missingFile = $this->dispatch('asset.create', $this->createPayload(str_repeat('a', 32), 'personal'));
        self::assertFalse($missingFile['success']);
        self::assertSame('ASSET_FILE_INVALID', $missingFile['error']['code']);

        $file = $this->addFile($alice);
        $longName = $this->dispatch('asset.create', $this->createPayload($file, 'personal', str_repeat('a', 121)));
        self::assertFalse($longName['success']);
        self::assertSame('ASSET_INVALID', $longName['error']['code']);

        $invalidScope = $this->dispatch('asset.create', $this->createPayload($file, 'public'));
        self::assertFalse($invalidScope['success']);
        self::assertSame('ASSET_INVALID', $invalidScope['error']['code']);

        $unknownCollection = $this->createPayload($file, 'personal');
        $unknownCollection['collectionCode'] = 'unknown';
        $unknown = $this->dispatch('asset.create', $unknownCollection);
        self::assertFalse($unknown['success']);
        self::assertSame('ASSET_INVALID', $unknown['error']['code']);

        $badBounds = $this->pagePayload();
        $badBounds['limit'] = 0;
        self::assertSame('ASSET_INVALID', $this->dispatch('asset.findPage', $badBounds)['error']['code']);

        $longSearch = $this->pagePayload();
        $longSearch['q'] = str_repeat('a', 121);
        self::assertSame('ASSET_INVALID', $this->dispatch('asset.findPage', $longSearch)['error']['code']);

        $created = $this->dispatch('asset.create', $this->createPayload($file, 'personal', ' Дерево '));
        self::assertTrue($created['success']);
        self::assertSame('Дерево', $created['data']['name']);

        $emptyUpdate = $this->dispatch('asset.update', ['id' => $created['data']['id'], 'name' => '  ']);
        self::assertFalse($emptyUpdate['success']);
        self::assertSame('ASSET_INVALID', $emptyUpdate['error']['code']);

        $missingAsset = $this->dispatch('asset.archive', ['id' => 99999]);
        self::assertFalse($missingAsset['success']);
        self::assertSame('ASSET_NOT_FOUND', $missingAsset['error']['code']);
    }

    /**
     * Поиск по имени и выключенная коллекция.
     *
     * @return void
     */
    public function testSearchAndInactiveCollection(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice);
        $this->collections()->ensure(self::MODULE, self::COLLECTION, 'Декор');

        $this->dispatch('asset.create', $this->createPayload($this->addFile($alice), 'personal', 'Дерево'));
        $this->dispatch('asset.create', $this->createPayload($this->addFile($alice), 'personal', 'Камень'));

        $search = $this->pagePayload('personal');
        $search['q'] = 'дерево';
        $page = $this->dispatch('asset.findPage', $search);
        self::assertTrue($page['success']);
        self::assertSame(1, $page['data']['total']);
        self::assertSame('Дерево', $page['data']['items'][0]['name']);

        $this->setCollectionActive(false);
        $findInactive = $this->dispatch('asset.findPage', $this->pagePayload('personal'));
        self::assertFalse($findInactive['success']);
        self::assertSame('ASSET_INVALID', $findInactive['error']['code']);

        $createInactive = $this->dispatch('asset.create', $this->createPayload($this->addFile($alice), 'personal'));
        self::assertFalse($createInactive['success']);
        self::assertSame('ASSET_INVALID', $createInactive['error']['code']);

        $this->collections()->ensure(self::MODULE, self::COLLECTION, 'Декор');
        self::assertSame(1, $this->countCollections());
        self::assertSame('ASSET_INVALID', $this->dispatch('asset.findPage', $this->pagePayload('personal'))['error']['code']);
    }

    /**
     * Шаблон в `meta`: запись, фильтр палитры и очистка.
     *
     * @return void
     */
    public function testMetaTemplateAndFilter(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice);
        $this->collections()->ensure(self::MODULE, self::COLLECTION, 'Декор');

        $template = ['sceneObject' => ['version' => 1, 'scale' => 320, 'speed' => 0]];
        $file = $this->addFile($alice);
        $withMeta = $this->dispatch(
            'asset.create',
            $this->createPayload($file, 'personal', 'Дуб', $template),
        );
        self::assertTrue($withMeta['success']);
        self::assertEquals($template, $withMeta['data']['meta']);

        $plain = $this->dispatch(
            'asset.create',
            $this->createPayload($this->addFile($alice), 'personal', 'Просто файл'),
        );
        self::assertTrue($plain['success']);
        self::assertNull($plain['data']['meta']);

        $objects = $this->pagePayload('personal');
        $objects['hasMeta'] = true;
        $objectPage = $this->dispatch('asset.findPage', $objects);
        self::assertTrue($objectPage['success']);
        self::assertSame(1, $objectPage['data']['total']);
        self::assertSame('Дуб', $objectPage['data']['items'][0]['name']);
        self::assertEquals($template, $objectPage['data']['items'][0]['meta']);

        $allPage = $this->dispatch('asset.findPage', $this->pagePayload('personal'));
        self::assertSame(2, $allPage['data']['total']);

        $updated = $this->dispatch('asset.update', [
            'id' => $withMeta['data']['id'],
            'name' => 'Дуб',
            'meta' => ['sceneObject' => ['version' => 2]],
        ]);
        self::assertTrue($updated['success']);
        self::assertEquals(['sceneObject' => ['version' => 2]], $updated['data']['meta']);

        $cleared = $this->dispatch('asset.update', [
            'id' => $withMeta['data']['id'],
            'name' => 'Дуб',
            'meta' => [],
        ]);
        self::assertTrue($cleared['success']);
        self::assertNull($cleared['data']['meta']);
        self::assertSame(0, $this->dispatch('asset.findPage', $objects)['data']['total']);

        $invalid = $this->createPayload($this->addFile($alice), 'personal', 'Список', [1, 2, 3]);
        self::assertSame('ASSET_INVALID', $this->dispatch('asset.create', $invalid)['error']['code']);
    }

    /**
     * Создание строит webp-превью, страница его отдаёт, архив не трогает.
     *
     * @return void
     */
    public function testCreateBuildsPreviewAndPageExposesIt(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice);
        $this->collections()->ensure(self::MODULE, self::COLLECTION, 'Декор');

        $filePublicId = $this->insertRealImage($alice, 640, 480);
        $created = $this->assetHttpService()->create(new CreateAssetInput(
            self::MODULE,
            self::COLLECTION,
            $filePublicId,
            'personal',
            OptionalString::absent(),
            OptionalArray::absent(),
        ));

        self::assertSame($filePublicId, $created['filePublicId']);
        self::assertIsString($created['previewPublicId']);
        $previewPublicId = $created['previewPublicId'];

        $previewRecord = $this->fileRepository()->findByPublicId($previewPublicId);
        self::assertInstanceOf(FileRecord::class, $previewRecord);
        self::assertTrue($previewRecord->isDerived());
        self::assertFalse($previewRecord->isArchived());
        self::assertSame($alice, $previewRecord->getOwnerId());
        self::assertSame(320, $previewRecord->getWidth());
        self::assertSame(240, $previewRecord->getHeight());
        self::assertSame('image/webp', $previewRecord->getMime());

        $sourceRecord = $this->fileRepository()->findByPublicId($filePublicId);
        self::assertInstanceOf(FileRecord::class, $sourceRecord);
        self::assertFalse($sourceRecord->isArchived());

        $page = $this->dispatch('asset.findPage', $this->pagePayload('personal'));
        self::assertTrue($page['success']);
        self::assertSame(1, $page['data']['total']);
        self::assertSame($previewPublicId, $page['data']['items'][0]['previewPublicId']);

        $archived = $this->dispatch('asset.archive', ['id' => $created['id']]);
        self::assertTrue($archived['success']);
        self::assertTrue($this->hasFileRow($previewPublicId));
        self::assertFalse($this->fileRepository()->findByPublicId($previewPublicId)?->isArchived() ?? true);
    }

    /**
     * Чужой и производный источник ассетом не становятся.
     *
     * @return void
     */
    public function testCreateRejectsForeignAndDerivedSources(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->collections()->ensure(self::MODULE, self::COLLECTION, 'Декор');

        $this->setActor($bob);
        $bobFile = $this->insertRealImage($bob, 640, 480);

        $this->setActor($alice);
        $this->assertInvalidAssetFile($bobFile);
        $this->assertInvalidAssetFile(str_repeat('a', 32));

        $aliceFile = $this->insertRealImage($alice, 640, 480);
        $created = $this->assetHttpService()->create(new CreateAssetInput(
            self::MODULE,
            self::COLLECTION,
            $aliceFile,
            'personal',
            OptionalString::absent(),
            OptionalArray::absent(),
        ));
        self::assertIsString($created['previewPublicId']);
        $this->assertInvalidAssetFile($created['previewPublicId']);
    }

    /**
     * Маленькая картинка остаётся без превью.
     *
     * @return void
     */
    public function testSmallImageHasNoPreview(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice);
        $this->collections()->ensure(self::MODULE, self::COLLECTION, 'Декор');

        $filePublicId = $this->insertRealImage($alice, 200, 120);
        $created = $this->assetHttpService()->create(new CreateAssetInput(
            self::MODULE,
            self::COLLECTION,
            $filePublicId,
            'personal',
            OptionalString::absent(),
            OptionalArray::absent(),
        ));

        self::assertNull($created['previewPublicId']);
    }

    /**
     * Backfill берёт владельца исходника и не дублирует производную.
     *
     * @return void
     */
    public function testBackfillFillsPreviewForSharedAsset(): void
    {
        $admin = $this->addUser('admin');
        $this->setActor($admin, [], true);
        $this->collections()->ensure(self::MODULE, self::COLLECTION, 'Декор');

        $filePublicId = $this->insertRealImage($admin, 640, 480);
        $sourceRecord = $this->fileRepository()->findByPublicId($filePublicId);
        self::assertInstanceOf(FileRecord::class, $sourceRecord);

        $collectionRecord = $this->collectionRepository()->getActiveByModuleAndCode(self::MODULE, self::COLLECTION);
        $itemRepository = $this->itemRepository();
        $assetId = $itemRepository->add(
            $collectionRecord->getId(),
            $sourceRecord->getId(),
            true,
            null,
            'Дерево',
        );

        $step = new BackfillAssetPreviewsStep(
            $itemRepository,
            $this->previewService(),
            $this->filesService(),
            new PreviewLogger(),
        );
        $step->run();

        $assetRecord = $itemRepository->getById($assetId);
        self::assertNotNull($assetRecord->getPreviewFileId());
        $previewRecord = $this->fileRepository()->findById($assetRecord->getPreviewFileId());
        self::assertInstanceOf(FileRecord::class, $previewRecord);
        self::assertTrue($previewRecord->isDerived());
        self::assertSame($admin, $previewRecord->getOwnerId());

        $fileCount = $this->countFiles();
        $step->run();
        self::assertSame($fileCount, $this->countFiles());
        self::assertSame($assetRecord->getPreviewFileId(), $itemRepository->getById($assetId)->getPreviewFileId());
    }

    /**
     * Страница ассетов и части библиотеки.
     *
     * @param string $scope Часть библиотеки.
     *
     * @return array<string, mixed> Вход.
     */
    private function pagePayload(string $scope = 'shared'): array
    {
        return [
            'collectionModule' => self::MODULE,
            'collectionCode' => self::COLLECTION,
            'scope' => $scope,
            'limit' => 10,
            'offset' => 0,
        ];
    }

    /**
     * Вход создания.
     *
     * @param string $filePublicId Внешний id файла.
     * @param string $scope Часть библиотеки.
     * @param string|null $name Подпись.
     * @param array<int|string, mixed>|null $meta Данные потребителя.
     *
     * @return array<string, mixed> Вход.
     */
    private function createPayload(
        string $filePublicId,
        string $scope,
        ?string $name = null,
        ?array $meta = null,
    ): array {
        $payload = [
            'collectionModule' => self::MODULE,
            'collectionCode' => self::COLLECTION,
            'filePublicId' => $filePublicId,
            'scope' => $scope,
        ];
        if ($name !== null) {
            $payload['name'] = $name;
        }

        if ($meta !== null) {
            $payload['meta'] = $meta;
        }

        return $payload;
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
        self::assertArrayHasKey('asset.findPage', $application->getModuleManager()->getRoutes());
        self::assertArrayHasKey('asset.create', $application->getModuleManager()->getRoutes());
        self::assertArrayHasKey('asset.update', $application->getModuleManager()->getRoutes());
        self::assertArrayHasKey('asset.replaceFile', $application->getModuleManager()->getRoutes());
        self::assertArrayHasKey('asset.archive', $application->getModuleManager()->getRoutes());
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
     * User + File + Asset.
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
        foreach (array_reverse(AssetSchema::getTableClasses()) as $tableClass) {
            $this->deleteIfExists($gateway->open($tableClass));
        }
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
            'login' => $login . '_' . bin2hex(random_bytes(4)),
            'name' => $login,
        ]);
    }

    /**
     * Строка файла.
     *
     * @param int $ownerId Владелец.
     * @param string $mime Тип.
     * @param bool $isArchived Архив.
     *
     * @return string Внешний id.
     */
    private function addFile(int $ownerId, string $mime = 'image/png', bool $isArchived = false): string
    {
        $publicId = bin2hex(random_bytes(16));
        $this->smartTableGateway()->open(FileTable::class)->records()->add([
            'public_id' => $publicId,
            'owner_id' => $ownerId,
            'original_name' => 'tree.png',
            'mime' => $mime,
            'size' => 1024,
            'sha256' => hash('sha256', $publicId),
            'storage_path' => 'var/file/test/' . $publicId . '.png',
            'width' => 256,
            'height' => 340,
            'is_archived' => $isArchived,
            'is_derived' => false,
        ]);

        return $publicId;
    }

    /**
     * Файл ещё существует.
     *
     * @param string $publicId Внешний id.
     *
     * @return bool Флаг.
     */
    private function hasFileRow(string $publicId): bool
    {
        $listResult = $this->smartTableGateway()->open(FileTable::class)->records()->getList(
            ListQuery::fromOptions([
                'filter' => ['=public_id' => $publicId],
                'limit' => 1,
            ]),
        );

        return $listResult->rows() !== [];
    }

    /**
     * Число коллекций.
     *
     * @return int Всего.
     */
    private function countCollections(): int
    {
        return (int) $this->smartTableGateway()
            ->open(AssetCollectionTable::class)
            ->records()
            ->getList(ListQuery::fromOptions(['limit' => 100, 'countTotal' => true]))
            ->total();
    }

    /**
     * Включает или выключает коллекцию.
     *
     * @param bool $isActive Флаг.
     *
     * @return void
     */
    private function setCollectionActive(bool $isActive): void
    {
        $records = $this->smartTableGateway()->open(AssetCollectionTable::class)->records();
        $listResult = $records->getList(ListQuery::fromOptions([
            'filter' => [
                'LOGIC' => 'AND',
                ['=module' => self::MODULE],
                ['=code' => self::COLLECTION],
            ],
            'limit' => 1,
        ]));
        $row = $listResult->rows()[0] ?? null;
        self::assertIsArray($row);
        $records->update((int) $row['id'], ['is_active' => $isActive]);
    }

    /**
     * Порт коллекций.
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
     * Шлюз ST.
     *
     * @return ISmartTableGateway Шлюз.
     */
    private function smartTableGateway(): ISmartTableGateway
    {
        self::assertInstanceOf(ISmartTableGateway::class, $this->smartTableGateway);

        return $this->smartTableGateway;
    }

    /**
     * Настройки файлов на временном корне теста.
     *
     * @return FileSettings Настройки.
     */
    private function fileSettings(): FileSettings
    {
        return FileSettings::fromSection([
            'path' => $this->storageRoot,
            'max_size' => 33554432,
            'mime' => ['image/png', 'image/jpeg', 'image/webp'],
        ], $this->storageRoot);
    }

    /**
     * Строки файлов.
     *
     * @return FileRepository Репозиторий.
     */
    private function fileRepository(): FileRepository
    {
        return new FileRepository($this->smartTableGateway()->open(FileTable::class)->records());
    }

    /**
     * Приём файлов во временный корень.
     *
     * @return FileIntake Приём.
     */
    private function fileIntake(): FileIntake
    {
        $settings = $this->fileSettings();
        $repository = $this->fileRepository();

        return new FileIntake(
            $repository,
            (new FileStorageFactory())->create($settings),
            $settings,
            (new ImagePortFactory())->createFrame(),
        );
    }

    /**
     * Порт файлов на временном корне.
     *
     * @return FilesService Порт.
     */
    private function filesService(): FilesService
    {
        $settings = $this->fileSettings();
        $repository = $this->fileRepository();
        $storage = (new FileStorageFactory())->create($settings);
        $userAccess = new UserAccess($this->requestContext());

        return new FilesService(
            new FileReadService($userAccess, $repository),
            $repository,
            $storage,
            new FileIntake($repository, $storage, $settings, (new ImagePortFactory())->createFrame()),
            $userAccess,
        );
    }

    /**
     * Системный вход производных.
     *
     * @return FileDerivedService Сервис.
     */
    private function derivedStore(): FileDerivedService
    {
        $settings = $this->fileSettings();
        $repository = $this->fileRepository();
        $storage = (new FileStorageFactory())->create($settings);

        return new FileDerivedService(
            $repository,
            $storage,
            new FileIntake($repository, $storage, $settings, (new ImagePortFactory())->createFrame()),
        );
    }

    /**
     * Превью на временном корне.
     *
     * @return AssetPreviewService Сервис.
     */
    private function previewService(): AssetPreviewService
    {
        return new AssetPreviewService(
            $this->filesService(),
            $this->derivedStore(),
            (new ImagePortFactory())->create(),
            new PreviewLogger(),
        );
    }

    /**
     * Строки ассетов.
     *
     * @return AssetItemRepository Репозиторий.
     */
    private function itemRepository(): AssetItemRepository
    {
        return new AssetItemRepository(
            $this->smartTableGateway()->open(AssetItemTable::class)->records(),
            new AssetRowErrors(),
        );
    }

    /**
     * Строки коллекций.
     *
     * @return AssetCollectionRepository Репозиторий.
     */
    private function collectionRepository(): AssetCollectionRepository
    {
        return new AssetCollectionRepository(
            $this->smartTableGateway()->open(AssetCollectionTable::class)->records(),
            new AssetRowErrors(),
        );
    }

    /**
     * HTTP-сценарий на временном корне.
     *
     * @return AssetHttpService Сценарий.
     */
    private function assetHttpService(): AssetHttpService
    {
        return new AssetHttpService(
            new UserAccess($this->requestContext()),
            $this->collectionRepository(),
            $this->itemRepository(),
            new AssetFileResolver($this->filesService()),
            $this->previewService(),
            new AssetViewAssembler(),
            new AssetInputValidator(),
        );
    }

    /**
     * Кладёт настоящий png в хранилище и отдаёт public_id.
     *
     * @param int $ownerId Владелец.
     * @param int $width Ширина.
     * @param int $height Высота.
     *
     * @return string Внешний id.
     */
    private function insertRealImage(int $ownerId, int $width, int $height): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'opencode-asset-source-');
        $image = new Imagick();
        $image->newImage($width, $height, new ImagickPixel('white'));
        $image->setImageFormat('png');
        $image->writeImage('png:' . $path);
        $image->clear();

        return $this->fileIntake()->insert($ownerId, $path, 'tree.png')->getPublicId();
    }

    /**
     * Проверяет отказ `asset.create` на файле.
     *
     * @param string $publicId Внешний id.
     *
     * @return void
     */
    private function assertInvalidAssetFile(string $publicId): void
    {
        try {
            $this->assetHttpService()->create(new CreateAssetInput(
                self::MODULE,
                self::COLLECTION,
                $publicId,
                'personal',
                OptionalString::absent(),
                OptionalArray::absent(),
            ));
        } catch (AssetFileInvalidException $exception) {
            self::assertSame('ASSET_FILE_INVALID', $exception->getErrorCode());

            return;
        }

        self::fail('Asset file must be rejected');
    }

    /**
     * Число строк файлов.
     *
     * @return int Всего.
     */
    private function countFiles(): int
    {
        return (int) $this->smartTableGateway()
            ->open(FileTable::class)
            ->records()
            ->getList(ListQuery::fromOptions(['limit' => 1, 'countTotal' => true]))
            ->total();
    }

    /**
     * Удаляет временный каталог.
     *
     * @param string $path Каталог.
     *
     * @return void
     */
    private function removeDirectory(string $path): void
    {
        if ($path === '' || !is_dir($path)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($path);
    }
}
