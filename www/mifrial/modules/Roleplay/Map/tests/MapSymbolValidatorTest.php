<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Library\Asset\Interface\Service\IAssetLookup;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Service\MapSaveFields;
use Mifrial\Roleplay\Map\Service\MapSaveSets;
use Mifrial\Roleplay\Map\Service\MapSymbolValidator;
use PHPUnit\Framework\TestCase;

/**
 * Проверка штампов снимка карты.
 */
final class MapSymbolValidatorTest extends TestCase
{
    /**
     * Штамп проходит и получает умолчания.
     *
     * @return void
     */
    public function testAcceptsSymbolAndFillsDefaults(): void
    {
        $validator = new MapSymbolValidator(new MapSaveFields(), new MapSaveSets(), $this->lookup());

        $symbols = $validator->symbols(
            ['symbols' => [['id' => -1, 'assetId' => 7, 'x' => 10, 'y' => 20]]],
            new RequestActor(1, [], false),
        );

        self::assertSame(100, $symbols[0]['scale']);
        self::assertSame(0, $symbols[0]['rotation']);
        self::assertSame('none', $symbols[0]['mirror']);
        self::assertNull($symbols[0]['footprint']);
        self::assertSame([], $symbols[0]['footprintHandles']);
        self::assertNull($symbols[0]['front']);
        self::assertSame([], $symbols[0]['frontHandles']);
        self::assertNull($symbols[0]['trampledFootprint']);
        self::assertSame([], $symbols[0]['trampledHandles']);
        self::assertNull($symbols[0]['shadowFootprint']);
        self::assertSame([], $symbols[0]['shadowHandles']);
        self::assertFalse($symbols[0]['trampled']);
        self::assertNull($symbols[0]['nodeId']);
    }

    /**
     * Штамп может ссылаться на узел из того же снимка.
     *
     * @return void
     */
    public function testAcceptsLinkedNode(): void
    {
        $validator = new MapSymbolValidator(new MapSaveFields(), new MapSaveSets(), $this->lookup());

        $symbols = $validator->symbols(
            ['symbols' => [['id' => -1, 'assetId' => 7, 'x' => 0, 'y' => 0, 'nodeId' => -2]]],
            new RequestActor(1, [], false),
            [['id' => -2]],
        );

        self::assertSame(-2, $symbols[0]['nodeId']);
    }

    /**
     * Ссылка на узел вне снимка отвергается.
     *
     * @return void
     */
    public function testRejectsUnknownLinkedNode(): void
    {
        $validator = new MapSymbolValidator(new MapSaveFields(), new MapSaveSets(), $this->lookup());
        $this->expectException(MapInvalidException::class);
        $validator->symbols(
            ['symbols' => [['id' => -1, 'assetId' => 7, 'x' => 0, 'y' => 0, 'nodeId' => 42]]],
            new RequestActor(1, [], false),
            [['id' => -2]],
        );
    }

    /**
     * Контур штампа сохраняется и округляется.
     *
     * @return void
     */
    public function testAcceptsFootprint(): void
    {
        $validator = new MapSymbolValidator(new MapSaveFields(), new MapSaveSets(), $this->lookup());

        $symbols = $validator->symbols(
            [
                'symbols' => [[
                    'id' => -1,
                    'assetId' => 7,
                    'x' => 10,
                    'y' => 20,
                    'footprint' => [[-10, -5], [12.345, 4.567], [0, 18]],
                ]],
            ],
            new RequestActor(1, [], false),
        );

        self::assertSame([[-10.0, -5.0], [12.35, 4.57], [0.0, 18.0]], $symbols[0]['footprint']);
    }

    /**
     * Ручки Безье контура сохраняются с дробной точностью.
     *
     * @return void
     */
    public function testAcceptsFootprintHandles(): void
    {
        $validator = new MapSymbolValidator(new MapSaveFields(), new MapSaveSets(), $this->lookup());

        $symbols = $validator->symbols(
            [
                'symbols' => [[
                    'id' => -1,
                    'assetId' => 7,
                    'x' => 10,
                    'y' => 20,
                    'footprint' => [[-10, -5], [12, 4], [0, 18]],
                    'footprintHandles' => [
                        ['in' => [-1.234, 2.345], 'out' => [3.4, -5.6]],
                        ['in' => [0, 0], 'out' => [1, 1]],
                        ['in' => [0, 0], 'out' => [-2, 2]],
                    ],
                ]],
            ],
            new RequestActor(1, [], false),
        );

        self::assertSame(
            [
                ['in' => [-1.23, 2.35], 'out' => [3.4, -5.6]],
                ['in' => [0.0, 0.0], 'out' => [1.0, 1.0]],
                ['in' => [0.0, 0.0], 'out' => [-2.0, 2.0]],
            ],
            $symbols[0]['footprintHandles'],
        );
    }

    /**
     * Ручки обязаны совпадать по числу с вершинами и быть числами.
     *
     * @return void
     */
    public function testRejectsBadFootprintHandles(): void
    {
        $validator = new MapSymbolValidator(new MapSaveFields(), new MapSaveSets(), $this->lookup());
        $badHandles = [
            [['in' => [0, 0], 'out' => [1, 1]]],
            [['in' => [0, 'x'], 'out' => [1, 1]], ['in' => [0, 0], 'out' => [0, 0]], ['in' => [0, 0], 'out' => [0, 0]]],
            'not-a-list',
        ];
        foreach ($badHandles as $handles) {
            try {
                $validator->symbols(
                    ['symbols' => [[
                        'id' => -1,
                        'assetId' => 7,
                        'x' => 0,
                        'y' => 0,
                        'footprint' => [[0, 0], [10, 0], [5, 10]],
                        'footprintHandles' => $handles,
                    ]]],
                    new RequestActor(1, [], false),
                );
                self::fail('Expected MAP_INVALID');
            } catch (MapInvalidException $exception) {
                self::assertSame('MAP_INVALID', $exception->getErrorCode());
            }
        }
    }

    /**
     * Флаг утоптанной земли сохраняется.
     *
     * @return void
     */
    public function testAcceptsTrampled(): void
    {
        $validator = new MapSymbolValidator(new MapSaveFields(), new MapSaveSets(), $this->lookup());

        $symbols = $validator->symbols(
            [
                'symbols' => [[
                    'id' => -1,
                    'assetId' => 7,
                    'x' => 10,
                    'y' => 20,
                    'trampled' => true,
                ]],
            ],
            new RequestActor(1, [], false),
        );

        self::assertTrue($symbols[0]['trampled']);
    }

    /**
     * Контуры земли и тени сохраняются отдельно от силуэта.
     *
     * @return void
     */
    public function testAcceptsTrampledAndShadowContours(): void
    {
        $validator = new MapSymbolValidator(new MapSaveFields(), new MapSaveSets(), $this->lookup());

        $symbols = $validator->symbols(
            [
                'symbols' => [[
                    'id' => -1,
                    'assetId' => 7,
                    'x' => 10,
                    'y' => 20,
                    'trampled' => true,
                    'trampledFootprint' => [[-12, -6], [14.321, 5], [0, 20]],
                    'trampledHandles' => [
                        ['in' => [0, 0], 'out' => [1.234, -2]],
                        ['in' => [0, 0], 'out' => [0, 0]],
                        ['in' => [0, 0], 'out' => [0, 0]],
                    ],
                    'shadowFootprint' => [[-15, 0], [15, 0], [2, 25]],
                    'shadowHandles' => [
                        ['in' => [0, 0], 'out' => [0, 0]],
                        ['in' => [0, 0], 'out' => [0, 0]],
                        ['in' => [0, 0], 'out' => [0, 0]],
                    ],
                ]],
            ],
            new RequestActor(1, [], false),
        );

        self::assertSame(
            [[-12.0, -6.0], [14.32, 5.0], [0.0, 20.0]],
            $symbols[0]['trampledFootprint'],
        );
        self::assertSame([1.23, -2.0], $symbols[0]['trampledHandles'][0]['out']);
        self::assertSame([[-15.0, 0.0], [15.0, 0.0], [2.0, 25.0]], $symbols[0]['shadowFootprint']);
        self::assertCount(3, $symbols[0]['shadowHandles']);
    }

    /**
     * Передний план горы сохраняется так же, как основание.
     *
     * @return void
     */
    public function testAcceptsFront(): void
    {
        $validator = new MapSymbolValidator(new MapSaveFields(), new MapSaveSets(), $this->lookup());

        $symbols = $validator->symbols(
            [
                'symbols' => [[
                    'id' => -1,
                    'assetId' => 7,
                    'x' => 10,
                    'y' => 20,
                    'footprint' => [[-10, -5], [12, 4], [0, 18]],
                    'front' => [[-8, -3], [9.876, 2], [1, 12]],
                ]],
            ],
            new RequestActor(1, [], false),
        );

        self::assertSame([[-10.0, -5.0], [12.0, 4.0], [0.0, 18.0]], $symbols[0]['footprint']);
        self::assertSame([[-8.0, -3.0], [9.88, 2.0], [1.0, 12.0]], $symbols[0]['front']);
    }

    /**
     * Слишком короткий или битый контур отвергается.
     *
     * @return void
     */
    public function testRejectsBadFootprint(): void
    {
        $validator = new MapSymbolValidator(new MapSaveFields(), new MapSaveSets(), $this->lookup());
        $badFootprints = [
            [[0, 0], [10, 0]],
            [[0, 0], [10, 0], ['x', 5]],
            [[0, 0], [10, 0], [INF, 5]],
            'not-a-list',
        ];
        foreach ($badFootprints as $footprint) {
            try {
                $validator->symbols(
                    ['symbols' => [[
                        'id' => -1,
                        'assetId' => 7,
                        'x' => 0,
                        'y' => 0,
                        'footprint' => $footprint,
                    ]]],
                    new RequestActor(1, [], false),
                );
                self::fail('Expected MAP_INVALID');
            } catch (MapInvalidException $exception) {
                self::assertSame('MAP_INVALID', $exception->getErrorCode());
            }
        }
    }

    /**
     * Без раздела штампов снимок считается пустым.
     *
     * @return void
     */
    public function testMissingSectionMeansEmpty(): void
    {
        $validator = new MapSymbolValidator(new MapSaveFields(), new MapSaveSets(), $this->lookup());

        self::assertSame([], $validator->symbols([], new RequestActor(1, [], false)));
    }

    /**
     * Недопустимые значения отвергаются.
     *
     * @return void
     */
    public function testRejectsBadValues(): void
    {
        $validator = new MapSymbolValidator(new MapSaveFields(), new MapSaveSets(), $this->lookup());
        $badRows = [
            ['id' => -1, 'assetId' => 7, 'x' => -1, 'y' => 0],
            ['id' => -1, 'assetId' => 7, 'x' => 0, 'y' => 0, 'scale' => 1000],
            ['id' => -1, 'assetId' => 7, 'x' => 0, 'y' => 0, 'rotation' => 400],
            ['id' => -1, 'assetId' => 7, 'x' => 0, 'y' => 0, 'mirror' => 'z'],
            ['id' => -1, 'assetId' => 0, 'x' => 0, 'y' => 0],
            ['id' => -1, 'assetId' => 99, 'x' => 0, 'y' => 0],
        ];
        foreach ($badRows as $row) {
            try {
                $validator->symbols(['symbols' => [$row]], new RequestActor(1, [], false));
                self::fail('Expected MAP_INVALID');
            } catch (MapInvalidException $exception) {
                self::assertSame('MAP_INVALID', $exception->getErrorCode());
            }
        }
    }

    /**
     * Чужой личный ассет не даёт сохранить карту.
     *
     * @return void
     */
    public function testRejectsForeignPersonalAsset(): void
    {
        $validator = new MapSymbolValidator(new MapSaveFields(), new MapSaveSets(), $this->lookup());
        $this->expectException(MapInvalidException::class);
        $validator->symbols(
            ['symbols' => [['id' => -1, 'assetId' => 8, 'x' => 0, 'y' => 0]]],
            new RequestActor(1, [], false),
        );
    }

    /**
     * Общий ассет доступен любому автору.
     *
     * @return void
     */
    public function testAcceptsSharedAssetForAnyone(): void
    {
        $validator = new MapSymbolValidator(new MapSaveFields(), new MapSaveSets(), $this->lookup());
        $symbols = $validator->symbols(
            ['symbols' => [['id' => -1, 'assetId' => 7, 'x' => 0, 'y' => 0]]],
            new RequestActor(2, [], false),
        );

        self::assertCount(1, $symbols);
    }

    /**
     * Подставной справочник: общий ассет 7 и личный чужой 8.
     *
     * @return IAssetLookup Справочник.
     */
    private function lookup(): IAssetLookup
    {
        return new class () implements IAssetLookup {
            /**
             * Ассеты по id.
             *
             * @param array<int, int> $assetIds Идентификаторы.
             *
             * @return array<int, array<string, mixed>> Данные.
             */
            public function findByIds(array $assetIds): array
            {
                $assets = [
                    7 => [
                        'id' => 7,
                        'collectionModule' => 'Roleplay/Map',
                        'collectionCode' => 'symbols',
                        'filePublicId' => 'file-7',
                        'previewPublicId' => null,
                        'meta' => ['code' => 'tree.cypress-01'],
                        'isShared' => true,
                        'ownerId' => null,
                        'isArchived' => false,
                    ],
                    8 => [
                        'id' => 8,
                        'collectionModule' => 'Roleplay/Map',
                        'collectionCode' => 'symbols',
                        'filePublicId' => 'file-8',
                        'previewPublicId' => null,
                        'meta' => [],
                        'isShared' => false,
                        'ownerId' => 5,
                        'isArchived' => false,
                    ],
                ];

                return array_intersect_key($assets, array_flip($assetIds));
            }

            /**
             * Коды не нужны валидатору.
             *
             * @param string $collectionModule Модуль.
             * @param string $collectionCode Коллекция.
             * @param array<int, string> $codes Коды.
             * @param int|null $ownerId Владелец.
             *
             * @return array<int, array<string, mixed>> Пусто.
             */
            public function findByCodes(
                string $collectionModule,
                string $collectionCode,
                array $codes,
                ?int $ownerId = null,
            ): array {
                return [];
            }
        };
    }
}
