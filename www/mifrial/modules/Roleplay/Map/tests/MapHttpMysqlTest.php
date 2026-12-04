<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Tests;

use Mifrial\Core\File\Schema\FileSchema;
use Mifrial\Core\File\Table\FileTable;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\Kernel\Interface\Service\IApplication;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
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
use Mifrial\Roleplay\Map\Schema\MapSchema;
use PHPUnit\Framework\TestCase;

final class MapHttpMysqlTest extends TestCase
{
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
            self::markTestSkipped($exception->getErrorCode() . ': MySQL is not available for Map HTTP tests');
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
     * Создание публикацией, чтение и видимость.
     *
     * @return void
     */
    public function testSaveCreateReadAndVisibility(): void
    {
        $anonymous = $this->dispatch('map.findPage', ['limit' => 10, 'offset' => 0]);
        self::assertFalse($anonymous['success']);
        self::assertSame('AUTH_REQUIRED', $anonymous['error']['code']);

        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->setActor($alice, ['map.edit']);

        $public = $this->dispatch('map.save', ['map' => $this->emptyPayload('Austan', 'public')]);
        self::assertTrue($public['success']);
        self::assertSame('Austan', $public['data']['name']);
        self::assertTrue($public['data']['canEdit']);
        self::assertSame(1, $public['data']['version']);
        self::assertCount(1, $public['data']['variants']);
        self::assertSame([], $public['data']['nodes']);
        self::assertSame([], $public['data']['areas']);
        self::assertSame([], $public['data']['lines']);
        self::assertSame([], $public['data']['warnings']);

        $private = $this->dispatch('map.save', ['map' => $this->emptyPayload('Тайна', 'private')]);
        self::assertTrue($private['success']);

        $this->setActor($bob);
        $publicView = $this->dispatch('map.get', ['id' => $public['data']['id']]);
        self::assertTrue($publicView['success']);
        self::assertFalse($publicView['data']['canEdit']);
        $privateView = $this->dispatch('map.get', ['id' => $private['data']['id']]);
        self::assertFalse($privateView['success']);
        self::assertSame('MAP_DENIED', $privateView['error']['code']);

        $page = $this->dispatch('map.findPage', ['ownerId' => $alice, 'limit' => 10, 'offset' => 0]);
        self::assertSame(1, $page['data']['total']);

        $this->setActor($bob, ['map.view_all']);
        $allView = $this->dispatch('map.get', ['id' => $private['data']['id']]);
        self::assertTrue($allView['success']);
        self::assertFalse($allView['data']['canEdit']);
        $allPage = $this->dispatch('map.findPage', ['ownerId' => $alice, 'limit' => 10, 'offset' => 0]);
        self::assertSame(2, $allPage['data']['total']);
    }

    /**
     * Вид карты: создаётся регионом, а снимок без kind его не сбрасывает.
     *
     * @return void
     */
    public function testSaveKeepsMapKindWhenOmitted(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice, ['map.edit']);

        $created = $this->dispatch('map.save', ['map' => $this->emptyPayload('Регион') + ['kind' => 'region']]);
        self::assertTrue($created['success']);
        self::assertSame('region', $created['data']['kind']);

        $saved = $this->dispatch('map.save', [
            'id' => $created['data']['id'],
            'expectedVersion' => $created['data']['version'],
            'map' => $this->emptyPayload('Регион'),
        ]);
        self::assertTrue($saved['success']);
        self::assertSame('region', $saved['data']['kind']);
    }

    /**
     * Ссылки узлов: видимость цели, самоссылка и несуществующая цель.
     *
     * @return void
     */
    public function testLinkedMapVisibilityAndValidation(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice, ['map.edit']);
        $target = $this->dispatch('map.save', ['map' => $this->emptyPayload('Аустан', 'private')]);
        $targetId = $target['data']['id'];

        $payload = $this->graphPayload();
        $payload['name'] = 'Регион';
        $payload['nodes'][0]['linkedMapId'] = $targetId;
        $source = $this->dispatch('map.save', ['map' => $payload]);
        self::assertTrue($source['success']);
        self::assertSame($targetId, $source['data']['nodes'][0]['linkedMapId']);
        self::assertSame(
            ['id' => $targetId, 'name' => 'Аустан', 'isArchived' => false],
            $source['data']['nodes'][0]['linkedMap'],
        );
        $sourceId = $source['data']['id'];

        $selfPayload = $this->withIds($payload, $source['data']);
        $selfPayload['nodes'][0]['linkedMapId'] = $sourceId;
        $self = $this->dispatch('map.save', [
            'id' => $sourceId,
            'expectedVersion' => $source['data']['version'],
            'map' => $selfPayload,
        ]);
        self::assertFalse($self['success']);
        self::assertSame('MAP_INVALID', $self['error']['code']);

        $missingPayload = $this->withIds($payload, $source['data']);
        $missingPayload['nodes'][0]['linkedMapId'] = 999999;
        $missing = $this->dispatch('map.save', [
            'id' => $sourceId,
            'expectedVersion' => $source['data']['version'],
            'map' => $missingPayload,
        ]);
        self::assertFalse($missing['success']);
        self::assertSame('MAP_INVALID', $missing['error']['code']);

        $publicPayload = $this->withIds($payload, $source['data']);
        $publicPayload['visibility'] = 'public';
        $public = $this->dispatch('map.save', [
            'id' => $sourceId,
            'expectedVersion' => $source['data']['version'],
            'map' => $publicPayload,
        ]);
        self::assertTrue($public['success']);

        $bob = $this->addUser('bob');
        $this->setActor($bob);
        $bobView = $this->dispatch('map.get', ['id' => $sourceId]);
        self::assertTrue($bobView['success']);
        self::assertNull($bobView['data']['nodes'][0]['linkedMap']);
        self::assertSame($targetId, $bobView['data']['nodes'][0]['linkedMapId']);

        $this->setActor($bob, ['map.edit']);
        $bobPayload = $this->graphPayload();
        $bobPayload['nodes'][0]['linkedMapId'] = $targetId;
        $bobSave = $this->dispatch('map.save', ['map' => $bobPayload]);
        self::assertFalse($bobSave['success']);
        self::assertSame('MAP_INVALID', $bobSave['error']['code']);

        $this->setActor($alice, ['map.edit']);
        $targetPublic = $this->dispatch('map.save', [
            'id' => $targetId,
            'expectedVersion' => $target['data']['version'],
            'map' => $this->emptyPayload('Аустан', 'public'),
        ]);
        self::assertTrue($targetPublic['success']);

        $this->setActor($bob);
        $bobView = $this->dispatch('map.get', ['id' => $sourceId]);
        self::assertTrue($bobView['success']);
        self::assertSame('Аустан', $bobView['data']['nodes'][0]['linkedMap']['name']);
    }

    /**
     * Скорость, сегменты и маршрут по зоне.
     *
     * @return void
     */
    public function testSpeedRouteAndSegments(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice, ['map.edit']);
        $created = $this->dispatch('map.save', ['map' => $this->emptyPayload('Austan')]);
        $mapId = $created['data']['id'];

        $payload = $this->graphPayload();
        $saved = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $created['data']['version'],
            'map' => $payload,
        ]);
        self::assertTrue($saved['success']);
        self::assertCount(2, $saved['data']['nodes']);
        self::assertCount(1, $saved['data']['areas']);
        self::assertSame([], $saved['data']['warnings']);

        $variantId = $saved['data']['variants'][0]['id'];
        self::assertSame($variantId, $saved['data']['lines'][0]['variantId']);
        self::assertSame([60, 0], $saved['data']['lines'][0]['handles'][0]['out']);
        self::assertSame([-60, 0], $saved['data']['lines'][0]['handles'][1]['in']);
        self::assertSame('#5a7f9a', $saved['data']['areas'][0]['color']);
        self::assertSame('#315566', $saved['data']['areas'][0]['stroke']);
        self::assertSame(3, $saved['data']['areas'][0]['strokeWidth']);
        self::assertSame(0, $saved['data']['areas'][0]['speed']);
        self::assertSame(
            array_fill(0, 4, ['in' => [0, 0], 'out' => [0, 0]]),
            $saved['data']['areas'][0]['shapes'][0]['handles'],
        );
        self::assertSame(0, $saved['data']['areas'][0]['sortOrder']);
        self::assertCount(1, $saved['data']['groups']);
        self::assertSame($saved['data']['groups'][0]['id'], $saved['data']['areas'][0]['groupId']);
        self::assertSame([], $saved['data']['lines'][0]['segments']);
        self::assertSame(400, $saved['data']['lines'][0]['speed']);
        self::assertSame(16, $saved['data']['lines'][0]['colorBlend']);
        self::assertEquals((object) [], $saved['data']['lines'][0]['decor']);
        self::assertEquals((object) [], $saved['data']['areas'][0]['decor']);
        self::assertSame(55, $saved['data']['fillOpacity']);
        self::assertSame(0, $saved['data']['lines'][0]['sortOrder']);

        $aroundWater = $this->dispatch('map.route', [
            'mapId' => $mapId,
            'variantId' => $variantId,
            'fromX' => 10,
            'fromY' => 10,
            'toX' => 110,
            'toY' => 10,
        ]);
        self::assertTrue($aroundWater['success']);
        self::assertGreaterThan(100, $aroundWater['data']['distancePixels']);
        self::assertGreaterThan(0, $aroundWater['data']['distanceMeters']);
        self::assertGreaterThan(2, count($aroundWater['data']['points']));

        $bridge = $this->withIds($payload, $saved['data']);
        $bridge['areas'][] = [
            'id' => -2,
            'layer' => 'object',
            'color' => '#9a8b73',
            'speed' => 10000,
            'label' => 'Мост',
            'nodeId' => null,
            'sortOrder' => 9,
            'shapes' => [
                [
                    'variantId' => -1,
                    'path' => [[40, 0], [60, 0], [60, 20], [40, 20]],
                    'handles' => [
                        ['in' => [0, 0], 'out' => [0, 4]],
                        ['in' => [0, 4], 'out' => [0, 0]],
                        ['in' => [0, 0], 'out' => [0, 0]],
                        ['in' => [0, 0], 'out' => [0, 0]],
                    ],
                    'isPresent' => true,
                ],
            ],
        ];
        $bridge['areas'][1]['shapes'][0]['variantId'] = $variantId;
        $bridgeSaved = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $saved['data']['version'],
            'map' => $bridge,
        ]);
        self::assertTrue($bridgeSaved['success']);
        self::assertSame([0, 4], $bridgeSaved['data']['areas'][1]['shapes'][0]['handles'][0]['out']);

        $overBridge = $this->dispatch('map.route', [
            'mapId' => $mapId,
            'variantId' => $variantId,
            'fromX' => 10,
            'fromY' => 10,
            'toX' => 110,
            'toY' => 10,
        ]);
        self::assertTrue($overBridge['success']);
        self::assertLessThan($aroundWater['data']['distancePixels'], $overBridge['data']['distancePixels']);

        $withRoad = $this->withIds($payload, $bridgeSaved['data']);
        $withRoad['lines'][] = [
            'id' => -2,
            'variantId' => -1,
            'color' => '#C5C6C6',
            'speed' => 10000,
            'points' => [[0, 10], [200, 10]],
            'widths' => [8, 8],
            'handles' => [],
            'segments' => [],
            'label' => 'Дорога',
            'isPresent' => true,
            'sortOrder' => 1,
        ];
        $withRoad['lines'][1]['variantId'] = $variantId;
        $roadSaved = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $bridgeSaved['data']['version'],
            'map' => $withRoad,
        ]);
        self::assertTrue($roadSaved['success']);

        $alongRoad = $this->dispatch('map.route', [
            'mapId' => $mapId,
            'variantId' => $variantId,
            'fromX' => 10,
            'fromY' => 10,
            'toX' => 110,
            'toY' => 10,
        ]);
        self::assertTrue($alongRoad['success']);
        self::assertLessThan($aroundWater['data']['distancePixels'], $alongRoad['data']['distancePixels']);

        $withSegments = $this->withIds($payload, $roadSaved['data']);
        $withSegments['lines'][0]['segments'] = [['speed' => 1000, 'color' => '#B7A98A']];
        $segmentsSaved = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $roadSaved['data']['version'],
            'map' => $withSegments,
        ]);
        self::assertTrue($segmentsSaved['success']);
        self::assertSame(
            [['speed' => 1000, 'color' => '#B7A98A']],
            $segmentsSaved['data']['lines'][0]['segments'],
        );

        $withDecor = $this->withIds($payload, $segmentsSaved['data']);
        $withDecor['fillOpacity'] = 34;
        $withDecor['areas'][0]['decor'] = [
            'fillOpacity' => 72,
            'set' => 'mixed',
            'density' => 60,
            'scale' => 90,
            'jitter' => 80,
            'seed' => 5,
        ];
        $withDecor['lines'][0]['colorBlend'] = 24;
        $withDecor['lines'][0]['decor'] = [
            'water' => true,
            'road' => 'paved',
            'fillOpacity' => 80,
            'depth' => 45,
            'depthWidth' => 88,
            'flow' => [
                'enabled' => true,
                'speed' => 30,
                'density' => 45,
                'opacity' => 16,
                'color' => '#eaf6ff',
                'direction' => -1,
                'seed' => 7,
            ],
        ];
        $decorSaved = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $segmentsSaved['data']['version'],
            'map' => $withDecor,
        ]);
        self::assertTrue($decorSaved['success']);
        self::assertSame(34, $decorSaved['data']['fillOpacity']);
        self::assertSame(72, $decorSaved['data']['areas'][0]['decor']['fillOpacity']);
        self::assertSame('mixed', $decorSaved['data']['areas'][0]['decor']['set']);
        self::assertSame(60, $decorSaved['data']['areas'][0]['decor']['density']);
        self::assertSame(90, $decorSaved['data']['areas'][0]['decor']['scale']);
        self::assertSame(80, $decorSaved['data']['areas'][0]['decor']['jitter']);
        self::assertSame(5, $decorSaved['data']['areas'][0]['decor']['seed']);
        self::assertSame(24, $decorSaved['data']['lines'][0]['colorBlend']);
        self::assertTrue($decorSaved['data']['lines'][0]['decor']['water']);
        self::assertSame('paved', $decorSaved['data']['lines'][0]['decor']['road']);
        self::assertSame(80, $decorSaved['data']['lines'][0]['decor']['fillOpacity']);
        self::assertSame(45, $decorSaved['data']['lines'][0]['decor']['depth']);
        self::assertSame(88, $decorSaved['data']['lines'][0]['decor']['depthWidth']);
        self::assertSame(30, $decorSaved['data']['lines'][0]['decor']['flow']['speed']);
        self::assertSame(-1, $decorSaved['data']['lines'][0]['decor']['flow']['direction']);
        self::assertSame('#eaf6ff', $decorSaved['data']['lines'][0]['decor']['flow']['color']);

        $blocked = $this->withIds($payload, $decorSaved['data']);
        $blocked['areas'][] = [
            'id' => -3,
            'layer' => 'object',
            'color' => '#000000',
            'speed' => 0,
            'label' => 'Стена',
            'nodeId' => null,
            'sortOrder' => 10,
            'shapes' => [
                [
                    'variantId' => -1,
                    'path' => [[0, 0], [200, 0], [200, 200], [0, 200]],
                    'isPresent' => true,
                ],
            ],
        ];
        $blocked['areas'][1]['shapes'][0]['variantId'] = $variantId;
        $blockedSaved = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $decorSaved['data']['version'],
            'map' => $blocked,
        ]);
        self::assertTrue($blockedSaved['success']);

        $noRoute = $this->dispatch('map.route', [
            'mapId' => $mapId,
            'variantId' => $variantId,
            'fromX' => 10,
            'fromY' => 10,
            'toX' => 110,
            'toY' => 10,
        ]);
        self::assertFalse($noRoute['success']);
        self::assertSame('MAP_NO_ROUTE', $noRoute['error']['code']);
    }

    /**
     * Область ссылается на новую точку того же снимка.
     *
     * @return void
     */
    public function testAreaLinksNewNodeOfSameSnapshot(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice, ['map.edit']);
        $created = $this->dispatch('map.save', ['map' => $this->emptyPayload('Austan')]);
        $mapId = $created['data']['id'];

        $payload = $this->emptyPayload('Austan');
        $payload['nodes'] = [
            [
                'id' => -1,
                'name' => 'Ратуша',
                'shortInfo' => '',
                'publicInfo' => '',
                'gmInfo' => '',
                'linkedMapId' => null,
                'icon' => '',
                'placements' => [
                    ['variantId' => -1, 'x' => 50, 'y' => 50, 'isPresent' => true, 'labelOverride' => ''],
                ],
            ],
        ];
        $payload['areas'] = [
            [
                'id' => -1,
                'layer' => 'object',
                'color' => '#9e9e9e',
                'speed' => 0,
                'label' => 'Ратуша',
                'nodeId' => -1,
                'sortOrder' => 0,
                'shapes' => [
                    [
                        'variantId' => -1,
                        'path' => [[40, 40], [60, 40], [60, 60], [40, 60]],
                        'isPresent' => true,
                    ],
                ],
            ],
        ];

        $saved = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $created['data']['version'],
            'map' => $payload,
        ]);
        self::assertTrue($saved['success']);
        self::assertCount(1, $saved['data']['nodes']);
        self::assertGreaterThan(0, $saved['data']['areas'][0]['id']);
        self::assertSame($saved['data']['nodes'][0]['id'], $saved['data']['areas'][0]['nodeId']);

        $view = $this->dispatch('map.get', ['id' => $mapId]);
        self::assertTrue($view['success']);
        self::assertSame($saved['data']['nodes'][0]['id'], $view['data']['areas'][0]['nodeId']);
    }

    /**
     * Валидация снимка и неизменность id.
     *
     * @return void
     */
    public function testValidationAndStableIds(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice, ['map.edit']);
        $created = $this->dispatch('map.save', ['map' => $this->emptyPayload('Austan')]);
        $mapId = $created['data']['id'];

        $payload = $this->graphPayload();
        $first = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $created['data']['version'],
            'map' => $payload,
        ]);
        self::assertTrue($first['success']);

        $secondPayload = $this->withIds($payload, $first['data']);
        $secondPayload['nodes'][0]['name'] = 'Базар 2';
        $second = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $first['data']['version'],
            'map' => $secondPayload,
        ]);
        self::assertTrue($second['success']);
        self::assertSame(
            array_column($first['data']['nodes'], 'id'),
            array_column($second['data']['nodes'], 'id'),
        );
        self::assertSame('Базар 2', $second['data']['nodes'][0]['name']);

        $secondPayload['nodes'][0]['name'] = '';
        $bad = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $second['data']['version'],
            'force' => true,
            'map' => $secondPayload,
        ]);
        self::assertFalse($bad['success']);
        self::assertSame('MAP_INVALID', $bad['error']['code']);

        $secondPayload['nodes'][0]['name'] = 'Базар 2';
        $secondPayload['areas'][0]['color'] = 'red';
        $badColor = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $second['data']['version'],
            'force' => true,
            'map' => $secondPayload,
        ]);
        self::assertFalse($badColor['success']);
        self::assertSame('MAP_INVALID', $badColor['error']['code']);

        $secondPayload['areas'][0]['color'] = '#5a7f9a';
        $secondPayload['areas'][0]['stroke'] = 'blue';
        $badStroke = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $second['data']['version'],
            'force' => true,
            'map' => $secondPayload,
        ]);
        self::assertFalse($badStroke['success']);
        self::assertSame('MAP_INVALID', $badStroke['error']['code']);

        $secondPayload['areas'][0]['stroke'] = '#315566';
        $secondPayload['areas'][0]['speed'] = 20000;
        $badSpeed = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $second['data']['version'],
            'force' => true,
            'map' => $secondPayload,
        ]);
        self::assertFalse($badSpeed['success']);
        self::assertSame('MAP_INVALID', $badSpeed['error']['code']);

        $secondPayload['areas'][0]['speed'] = 0;
        $secondPayload['lines'][0]['colorBlend'] = 24;
        $secondPayload['lines'][0]['decor'] = ['flow' => ['enabled' => true, 'direction' => 0]];
        $badDecor = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $second['data']['version'],
            'force' => true,
            'map' => $secondPayload,
        ]);
        self::assertFalse($badDecor['success']);
        self::assertSame('MAP_INVALID', $badDecor['error']['code']);

        $secondPayload['lines'][0]['decor'] = ['road' => 'asphalt'];
        $badRoad = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $second['data']['version'],
            'force' => true,
            'map' => $secondPayload,
        ]);
        self::assertFalse($badRoad['success']);
        self::assertSame('MAP_INVALID', $badRoad['error']['code']);

        $secondPayload['lines'][0]['decor'] = ['fillOpacity' => 80, 'depth' => 101];
        $badDepth = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $second['data']['version'],
            'force' => true,
            'map' => $secondPayload,
        ]);
        self::assertFalse($badDepth['success']);
        self::assertSame('MAP_INVALID', $badDepth['error']['code']);

        $secondPayload['lines'][0]['decor'] = ['depth' => 45, 'depthWidth' => 10];
        $badDepthWidth = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $second['data']['version'],
            'force' => true,
            'map' => $secondPayload,
        ]);
        self::assertFalse($badDepthWidth['success']);
        self::assertSame('MAP_INVALID', $badDepthWidth['error']['code']);

        $secondPayload['lines'][0]['decor'] = [];
        $secondPayload['areas'][0]['decor'] = ['fillOpacity' => 101];
        $badAreaDecor = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $second['data']['version'],
            'force' => true,
            'map' => $secondPayload,
        ]);
        self::assertFalse($badAreaDecor['success']);
        self::assertSame('MAP_INVALID', $badAreaDecor['error']['code']);

        $secondPayload['areas'][0]['decor'] = ['set' => 'swamp'];
        $badAreaSet = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $second['data']['version'],
            'force' => true,
            'map' => $secondPayload,
        ]);
        self::assertFalse($badAreaSet['success']);
        self::assertSame('MAP_INVALID', $badAreaSet['error']['code']);

        $secondPayload['areas'][0]['decor'] = ['set' => 'grass', 'density' => 201];
        $badAreaDensity = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $second['data']['version'],
            'force' => true,
            'map' => $secondPayload,
        ]);
        self::assertFalse($badAreaDensity['success']);
        self::assertSame('MAP_INVALID', $badAreaDensity['error']['code']);

        $secondPayload['areas'][0]['decor'] = ['density' => 40];
        $orphanAreaDensity = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $second['data']['version'],
            'force' => true,
            'map' => $secondPayload,
        ]);
        self::assertFalse($orphanAreaDensity['success']);
        self::assertSame('MAP_INVALID', $orphanAreaDensity['error']['code']);

        $secondPayload['areas'][0]['decor'] = [];
        $secondPayload['fillOpacity'] = 101;
        $badMapOpacity = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $second['data']['version'],
            'force' => true,
            'map' => $secondPayload,
        ]);
        self::assertFalse($badMapOpacity['success']);
        self::assertSame('MAP_INVALID', $badMapOpacity['error']['code']);

        $secondPayload['fillOpacity'] = 55;
        $negative = $payload;
        $negative['nodes'][0]['placements'][0]['x'] = -1;
        $badPoint = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $second['data']['version'],
            'force' => true,
            'map' => $negative,
        ]);
        self::assertFalse($badPoint['success']);
        self::assertSame('MAP_INVALID', $badPoint['error']['code']);

        $noVersion = $this->dispatch('map.save', [
            'id' => $mapId,
            'map' => $payload,
        ]);
        self::assertFalse($noVersion['success']);
        self::assertSame('MAP_INVALID', $noVersion['error']['code']);
    }

    /**
     * Конфликт версий, force и копия.
     *
     * @return void
     */
    public function testVersionConflictForceAndCopy(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice, ['map.edit']);
        $created = $this->dispatch('map.save', ['map' => $this->emptyPayload('Austan')]);
        $mapId = $created['data']['id'];
        $staleVersion = $created['data']['version'];

        $updated = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $staleVersion,
            'map' => $this->emptyPayload('Austan 2'),
        ]);
        self::assertTrue($updated['success']);
        self::assertSame(2, $updated['data']['version']);

        $conflict = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $staleVersion,
            'map' => $this->emptyPayload('Austan 3'),
        ]);
        self::assertFalse($conflict['success']);
        self::assertSame('MAP_VERSION_CONFLICT', $conflict['error']['code']);
        self::assertSame(2, $conflict['error']['details']['currentVersion']);
        self::assertSame($alice, $conflict['error']['details']['updatedBy']);

        $forced = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $staleVersion,
            'force' => true,
            'map' => $this->emptyPayload('Austan 3'),
        ]);
        self::assertTrue($forced['success']);
        self::assertSame('Austan 3', $forced['data']['name']);

        $copy = $this->dispatch('map.save', ['map' => $this->emptyPayload('Austan (копия)')]);
        self::assertTrue($copy['success']);
        self::assertNotSame($mapId, $copy['data']['id']);
        self::assertSame(1, $copy['data']['version']);
    }

    /**
     * Секреты видны только редактору; edit_all и архив.
     *
     * @return void
     */
    public function testGmInfoAndEditAll(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->setActor($alice, ['map.edit']);
        $payload = $this->emptyPayload('Тайна', 'private');
        $payload['nodes'][] = [
            'id' => -1,
            'name' => 'Склад',
            'shortInfo' => 'коротко',
            'publicInfo' => 'публично',
            'gmInfo' => 'секрет',
            'linkedMapId' => null,
            'icon' => '',
            'placements' => [],
        ];
        $created = $this->dispatch('map.save', ['map' => $payload]);
        $mapId = $created['data']['id'];

        $this->setActor($bob, ['map.view_all']);
        $view = $this->dispatch('map.get', ['id' => $mapId]);
        self::assertTrue($view['success']);
        self::assertFalse($view['data']['canEdit']);
        self::assertSame('коротко', $view['data']['nodes'][0]['shortInfo']);
        self::assertArrayNotHasKey('publicInfo', $view['data']['nodes'][0]);
        self::assertArrayNotHasKey('gmInfo', $view['data']['nodes'][0]);

        $denied = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $view['data']['version'],
            'map' => $this->emptyPayload('Тайна'),
        ]);
        self::assertFalse($denied['success']);
        self::assertSame('MAP_DENIED', $denied['error']['code']);

        $this->setActor($bob, ['map.edit_all']);
        $edited = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $view['data']['version'],
            'map' => $payload,
        ]);
        self::assertTrue($edited['success']);
        self::assertArrayHasKey('gmInfo', $edited['data']['nodes'][0]);

        $archived = $this->dispatch('map.archive', ['id' => $mapId]);
        self::assertTrue($archived['success']);
        $page = $this->dispatch('map.findPage', ['ownerId' => $alice, 'limit' => 10, 'offset' => 0]);
        self::assertSame(0, $page['data']['total']);
        $archivePage = $this->dispatch(
            'map.findPage',
            ['ownerId' => $alice, 'limit' => 10, 'offset' => 0, 'isArchived' => true],
        );
        self::assertSame(1, $archivePage['data']['total']);
    }

    /**
     * Группа областей: запись, вывод члена, удаление и неверная ссылка.
     *
     * @return void
     */
    public function testGroupRoundtripAndMemberRemoval(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice, ['map.edit']);
        $created = $this->dispatch('map.save', ['map' => $this->emptyPayload('Austan')]);
        $mapId = $created['data']['id'];

        $payload = $this->graphPayload();
        $saved = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $created['data']['version'],
            'map' => $payload,
        ]);
        self::assertTrue($saved['success']);
        self::assertCount(1, $saved['data']['groups']);
        self::assertSame($saved['data']['groups'][0]['id'], $saved['data']['areas'][0]['groupId']);

        $next = $this->withIds($payload, $saved['data']);
        $next['areas'][0]['groupId'] = null;
        $ungrouped = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $saved['data']['version'],
            'map' => $next,
        ]);
        self::assertTrue($ungrouped['success']);
        self::assertNull($ungrouped['data']['areas'][0]['groupId']);
        self::assertCount(1, $ungrouped['data']['groups']);

        $next['groups'] = [];
        $removed = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $ungrouped['data']['version'],
            'map' => $next,
        ]);
        self::assertTrue($removed['success']);
        self::assertCount(0, $removed['data']['groups']);

        $next['areas'][0]['groupId'] = 999999;
        $failed = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $removed['data']['version'],
            'map' => $next,
        ]);
        self::assertFalse($failed['success']);
        self::assertSame('MAP_INVALID', $failed['error']['code']);
    }

    /**
     * Пачка областей: вставка чанками и повторное сохранение без дублей.
     *
     * @return void
     */
    public function testBatchSaveChunksAreasAndResavesCleanly(): void
    {
        $alice = $this->addUser('alice');
        $this->setActor($alice, ['map.edit']);
        $created = $this->dispatch('map.save', ['map' => $this->emptyPayload('Batch')]);
        self::assertTrue($created['success']);
        $mapId = $created['data']['id'];
        self::assertIsInt($mapId);

        $payload = $this->emptyPayload('Batch');
        $payload['groups'] = [['id' => -1, 'label' => 'Дома']];
        $payload['areas'] = [];
        for ($index = 0; $index < 600; $index += 1) {
            $x = 10 + ($index % 30) * 20;
            $y = 10 + intdiv($index, 30) * 20;
            $payload['areas'][] = [
                'id' => -($index + 1),
                'layer' => 'object',
                'color' => '#8b6b4a',
                'decor' => [],
                'speed' => 0,
                'label' => 'Дом',
                'nodeId' => null,
                'groupId' => -1,
                'sortOrder' => $index,
                'shapes' => [[
                    'variantId' => -1,
                    'path' => [[$x, $y], [$x + 10, $y], [$x + 10, $y + 10], [$x, $y + 10]],
                    'handles' => [],
                    'isPresent' => true,
                ]],
            ];
        }

        $saved = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $created['data']['version'],
            'map' => $payload,
        ]);
        self::assertTrue($saved['success']);
        self::assertCount(600, $saved['data']['areas']);
        self::assertCount(1, $saved['data']['groups']);

        $next = $this->withIds($payload, $saved['data']);
        $again = $this->dispatch('map.save', [
            'id' => $mapId,
            'expectedVersion' => $saved['data']['version'],
            'map' => $next,
        ]);
        self::assertTrue($again['success']);
        self::assertCount(600, $again['data']['areas']);
        self::assertSame($saved['data']['areas'][0]['id'], $again['data']['areas'][0]['id']);
        self::assertSame($saved['data']['areas'][599]['id'], $again['data']['areas'][599]['id']);
    }

    /**
     * Библиотека, дерево папок, перенос и сброс удалённой папки.
     *
     * @return void
     */
    public function testLibraryFoldersAndMove(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->setActor($alice, ['map.edit']);

        $library = $this->dispatch('map.getLibrary', []);
        self::assertTrue($library['success']);
        self::assertSame($alice, $library['data']['library']['ownerId']);
        self::assertSame('public', $library['data']['library']['visibility']);
        self::assertSame([], $library['data']['folders']);
        self::assertSame(0, $library['data']['totalMaps']);

        $folders = [
            ['code' => 'cities', 'name' => 'Города', 'parentCode' => '', 'sortOrder' => 0, 'icon' => 'mdi-city'],
            ['code' => 'ports', 'name' => 'Порты', 'parentCode' => 'cities', 'sortOrder' => 0, 'icon' => ''],
        ];
        self::assertTrue($this->dispatch('map.saveFolders', ['folders' => $folders])['success']);

        $created = $this->dispatch('map.save', [
            'folderCode' => 'cities',
            'map' => $this->emptyPayload('Порт', 'public'),
        ]);
        self::assertTrue($created['success']);
        self::assertSame('cities', $created['data']['folderCode']);

        $counts = $this->dispatch('map.getLibrary', []);
        self::assertSame(1, $counts['data']['totalMaps']);
        self::assertSame(1, $counts['data']['folders'][0]['count']);
        self::assertSame(0, $counts['data']['folders'][1]['count']);

        $moved = $this->dispatch('map.moveToFolder', ['id' => $created['data']['id'], 'folderCode' => 'ports']);
        self::assertTrue($moved['success']);
        self::assertSame('ports', $moved['data']['folderCode']);

        self::assertTrue($this->dispatch('map.saveFolders', ['folders' => [$folders[0]]])['success']);
        $afterRemove = $this->dispatch('map.get', ['id' => $created['data']['id']]);
        self::assertTrue($afterRemove['success']);
        self::assertSame('', $afterRemove['data']['folderCode']);

        $this->setActor($bob);
        $denied = $this->dispatch('map.saveFolders', ['ownerId' => $alice, 'folders' => []]);
        self::assertFalse($denied['success']);
        self::assertSame('MAP_DENIED', $denied['error']['code']);

        $this->setActor($alice, ['map.edit']);
        $unknown = $this->dispatch('map.moveToFolder', ['id' => $created['data']['id'], 'folderCode' => 'nope']);
        self::assertFalse($unknown['success']);
        self::assertSame('MAP_INVALID', $unknown['error']['code']);
    }

    /**
     * Цепочка видимости библиотеки, папок и карт.
     *
     * @return void
     */
    public function testLibraryFolderVisibilityChain(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->setActor($alice, ['map.edit']);

        $folders = [
            ['code' => 'open', 'name' => 'Открытое', 'visibility' => 'public'],
            ['code' => 'secret', 'name' => 'Секретное', 'visibility' => 'private'],
            ['code' => 'secret-child', 'name' => 'Глубина', 'parentCode' => 'secret', 'visibility' => 'public'],
        ];
        self::assertTrue($this->dispatch('map.saveFolders', ['folders' => $folders])['success']);

        $openMap = $this->dispatch('map.save', [
            'folderCode' => 'open',
            'map' => $this->emptyPayload('Открытая', 'public'),
        ]);
        $secretMap = $this->dispatch('map.save', [
            'folderCode' => 'secret-child',
            'map' => $this->emptyPayload('Глубина', 'public'),
        ]);
        $privateMap = $this->dispatch('map.save', [
            'folderCode' => 'open',
            'map' => $this->emptyPayload('Приватная', 'private'),
        ]);
        self::assertTrue($openMap['success']);
        self::assertTrue($secretMap['success']);
        self::assertTrue($privateMap['success']);

        $this->setActor($bob);
        $library = $this->dispatch('map.getLibrary', ['ownerId' => $alice]);
        self::assertTrue($library['success']);
        self::assertCount(1, $library['data']['folders']);
        self::assertSame('open', $library['data']['folders'][0]['code']);
        self::assertSame(1, $library['data']['totalMaps']);

        $page = $this->dispatch('map.findPage', ['ownerId' => $alice, 'limit' => 50, 'offset' => 0]);
        self::assertSame(1, $page['data']['total']);
        self::assertSame($openMap['data']['id'], $page['data']['items'][0]['id']);

        self::assertTrue($this->dispatch('map.get', ['id' => $openMap['data']['id']])['success']);
        self::assertSame(
            'MAP_DENIED',
            $this->dispatch('map.get', ['id' => $secretMap['data']['id']])['error']['code'],
        );
        self::assertSame(
            'MAP_DENIED',
            $this->dispatch('map.get', ['id' => $privateMap['data']['id']])['error']['code'],
        );

        $this->setActor($alice, ['map.edit']);
        self::assertTrue($this->dispatch(
            'map.saveLibrary',
            ['name' => 'Секретная', 'description' => '', 'visibility' => 'private'],
        )['success']);

        $this->setActor($bob);
        self::assertSame('MAP_DENIED', $this->dispatch('map.getLibrary', ['ownerId' => $alice])['error']['code']);
        self::assertSame(
            'MAP_DENIED',
            $this->dispatch('map.get', ['id' => $openMap['data']['id']])['error']['code'],
        );

        $this->setActor($bob, ['map.view_all']);
        $all = $this->dispatch('map.getLibrary', ['ownerId' => $alice]);
        self::assertTrue($all['success']);
        self::assertCount(3, $all['data']['folders']);
        self::assertSame(3, $all['data']['totalMaps']);
        self::assertTrue($this->dispatch('map.get', ['id' => $secretMap['data']['id']])['success']);
    }

    /**
     * Каталог библиотек: только публичные, с числом видимых карт.
     *
     * @return void
     */
    public function testLibraryCatalog(): void
    {
        $alice = $this->addUser('alice');
        $bob = $this->addUser('bob');
        $this->setActor($alice, ['map.edit']);
        $this->dispatch('map.save', ['map' => $this->emptyPayload('Публичная', 'public')]);
        $this->dispatch('map.save', ['map' => $this->emptyPayload('Приватная', 'private')]);
        $this->dispatch('map.saveLibrary', [
            'name' => 'Библиотека Алисы',
            'description' => 'Мир',
            'visibility' => 'public',
        ]);

        $this->setActor($bob, ['map.edit']);
        $this->dispatch('map.save', ['map' => $this->emptyPayload('Боб', 'private')]);
        $this->dispatch('map.saveLibrary', [
            'name' => 'Библиотека Боба',
            'description' => '',
            'visibility' => 'private',
        ]);

        $this->setActor($bob);
        $catalog = $this->dispatch('map.findLibraries', ['limit' => 20, 'offset' => 0]);
        self::assertTrue($catalog['success']);
        self::assertSame(1, $catalog['data']['total']);
        self::assertSame('Библиотека Алисы', $catalog['data']['items'][0]['name']);
        self::assertSame(1, $catalog['data']['items'][0]['mapCount']);

        $filtered = $this->dispatch('map.findLibraries', ['limit' => 20, 'offset' => 0, 'q' => 'Боба']);
        self::assertSame(0, $filtered['data']['total']);
    }

    /**
     * Снимок пустой карты.
     *
     * @param string $name Имя.
     * @param string $visibility Видимость.
     *
     * @return array<string, mixed> Данные.
     */
    private function emptyPayload(string $name, string $visibility = 'private'): array
    {
        return [
            'name' => $name,
            'description' => '',
            'visibility' => $visibility,
            'variants' => [
                [
                    'id' => -1,
                    'label' => 'Основная',
                    'fromMinutes' => null,
                    'sortOrder' => 0,
                    'filePublicId' => null,
                    'millimetersPerPixel' => 1000,
                    'isDefault' => true,
                ],
            ],
            'nodes' => [],
            'groups' => [],
            'areas' => [],
            'lines' => [],
        ];
    }

    /**
     * Подставляет реальные id из снимка, как это делает клиент.
     *
     * @param array<string, mixed> $payload Данные.
     * @param array<string, mixed> $snapshot Снимок.
     *
     * @return array<string, mixed> Данные.
     */
    private function withIds(array $payload, array $snapshot): array
    {
        $groupMap = [];
        foreach ($payload['groups'] as $index => $group) {
            $groupMap[$group['id']] = $snapshot['groups'][$index]['id'];
        }
        foreach ($payload['groups'] as $index => $group) {
            $payload['groups'][$index]['id'] = $snapshot['groups'][$index]['id'];
        }
        foreach (['variants', 'nodes', 'areas', 'lines'] as $key) {
            foreach ($payload[$key] as $index => $row) {
                $payload[$key][$index]['id'] = $snapshot[$key][$index]['id'];
            }
        }

        $variantId = $snapshot['variants'][0]['id'];
        foreach ($payload['nodes'] as $index => $node) {
            foreach ($node['placements'] as $placementIndex => $placement) {
                $payload['nodes'][$index]['placements'][$placementIndex]['variantId'] = $variantId;
            }
        }
        foreach ($payload['areas'] as $index => $area) {
            if ($area['groupId'] !== null && isset($groupMap[$area['groupId']])) {
                $payload['areas'][$index]['groupId'] = $groupMap[$area['groupId']];
            }
            foreach ($area['shapes'] as $shapeIndex => $shape) {
                $payload['areas'][$index]['shapes'][$shapeIndex]['variantId'] = $variantId;
            }
        }
        foreach ($payload['lines'] as $index => $line) {
            $payload['lines'][$index]['variantId'] = $variantId;
        }
        return $payload;
    }

    /**
     * Два места, вода и река.
     *
     * @return array<string, mixed> Данные.
     */
    private function graphPayload(): array
    {
        return [
            'name' => 'Austan',
            'description' => '',
            'visibility' => 'private',
            'variants' => [
                [
                    'id' => -1,
                    'label' => 'Основная',
                    'fromMinutes' => null,
                    'sortOrder' => 0,
                    'filePublicId' => null,
                    'millimetersPerPixel' => 1000,
                    'isDefault' => true,
                ],
            ],
            'nodes' => [
                [
                    'id' => -1,
                    'name' => 'Базар',
                    'shortInfo' => 'шумно',
                    'publicInfo' => '',
                    'gmInfo' => '',
                    'linkedMapId' => null,
                    'icon' => '',
                    'placements' => [
                        ['variantId' => -1, 'x' => 10, 'y' => 10, 'isPresent' => true, 'labelOverride' => ''],
                    ],
                ],
                [
                    'id' => -2,
                    'name' => 'Замок',
                    'shortInfo' => '',
                    'publicInfo' => '',
                    'gmInfo' => '',
                    'linkedMapId' => null,
                    'icon' => '',
                    'placements' => [
                        ['variantId' => -1, 'x' => 110, 'y' => 10, 'isPresent' => true, 'labelOverride' => ''],
                    ],
                ],
            ],
            'groups' => [
                [
                    'id' => -1,
                    'label' => 'Вода',
                ],
            ],
            'areas' => [
                [
                    'id' => -1,
                    'layer' => 'surface',
                    'color' => '#5a7f9a',
                    'stroke' => '#315566',
                    'strokeWidth' => 3,
                    'speed' => 0,
                    'label' => 'Ручей',
                    'nodeId' => null,
                    'groupId' => -1,
                    'sortOrder' => 0,
                    'shapes' => [
                        [
                            'variantId' => -1,
                            'path' => [[40, 0], [60, 0], [60, 20], [40, 20]],
                            'isPresent' => true,
                        ],
                    ],
                ],
            ],
            'lines' => [
                [
                    'id' => -1,
                    'variantId' => -1,
                    'color' => '#3F6F8F',
                    'speed' => 400,
                    'points' => [[0, 60], [200, 60]],
                    'widths' => [20, 20],
                    'handles' => [
                        ['in' => [0, 0], 'out' => [60, 0]],
                        ['in' => [-60, 0], 'out' => [0, 0]],
                    ],
                    'segments' => [],
                    'colorBlend' => 16,
                    'decor' => [],
                    'label' => 'Река',
                    'isPresent' => true,
                    'sortOrder' => 0,
                ],
            ],
        ];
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
        self::assertArrayHasKey('map.save', $application->getModuleManager()->getRoutes());
        self::assertArrayNotHasKey('map.getTerrains', $application->getModuleManager()->getRoutes());
        self::assertArrayNotHasKey('map.saveNode', $application->getModuleManager()->getRoutes());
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
     * User + Map.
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
        foreach (MapSchema::getTableClasses() as $tableClass) {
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
        foreach (array_reverse(MapSchema::getTableClasses()) as $tableClass) {
            $this->deleteIfExists($gateway->open($tableClass));
        }

        $this->deleteIfExists($gateway->open(FileTable::class));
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
            'login' => $login . bin2hex(random_bytes(4)),
            'name' => $login,
        ]);
    }

    /**
     * Актор HTTP.
     *
     * @param int $userId Учётка.
     * @param array<int, string> $permissionKeys Ключи.
     *
     * @return void
     */
    private function setActor(int $userId, array $permissionKeys = []): void
    {
        $this->requestContext()->setActor(new RequestActor($userId, $permissionKeys, false));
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
     * @return IUserAccounts Фасад.
     */
    private function userAccounts(): IUserAccounts
    {
        self::assertInstanceOf(IUserAccounts::class, $this->userAccounts);

        return $this->userAccounts;
    }

    /**
     * Шлюз.
     *
     * @return ISmartTableGateway Шлюз.
     */
    private function smartTableGateway(): ISmartTableGateway
    {
        self::assertInstanceOf(ISmartTableGateway::class, $this->smartTableGateway);

        return $this->smartTableGateway;
    }
}
