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
        self::assertNull($symbols[0]['front']);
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
        return new class implements IAssetLookup {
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
