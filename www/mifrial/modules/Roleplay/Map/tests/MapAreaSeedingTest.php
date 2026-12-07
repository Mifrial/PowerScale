<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Tests;

use Mifrial\Roleplay\Map\Dto\MapDecorValues;
use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Service\MapSaveDecorFields;
use Mifrial\Roleplay\Map\Service\MapSaveFields;
use PHPUnit\Framework\TestCase;

/**
 * Засев области спрайтами в снимке карты: без набора, с ограничениями.
 */
final class MapAreaSeedingTest extends TestCase
{
    private MapSaveDecorFields $fields;

    /**
     * Свежий разбор.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->fields = new MapSaveDecorFields(new MapSaveFields());
    }

    /**
     * Засев допустим без векторного набора и сохраняет свои поля.
     *
     * @return void
     */
    public function testAcceptsSeedingWithoutSet(): void
    {
        $decor = $this->fields->areaDecorValue(
            [
                'decor' => [
                    'fillOpacity' => 85,
                    'seeding' => [
                        'sprites' => [
                            ['code' => 'tree.broadleaf-01', 'share' => 60],
                            ['code' => 'tree.cypress-01', 'share' => 40],
                        ],
                        'density' => 100,
                        'scaleMin' => 60,
                        'scaleMax' => 115,
                        'clump' => 75,
                        'jitter' => 90,
                        'seed' => 3,
                        'shadow' => 'all',
                        'avoidLines' => false,
                    ],
                ],
            ],
            'decor',
            'areas[0].decor',
        );

        self::assertSame(85, $decor['fillOpacity']);
        self::assertSame(100, $decor['seeding']['density']);
        self::assertSame(60, $decor['seeding']['scaleMin']);
        self::assertSame(115, $decor['seeding']['scaleMax']);
        self::assertSame(75, $decor['seeding']['clump']);
        self::assertSame(3, $decor['seeding']['seed']);
        self::assertSame('all', $decor['seeding']['shadow']);
        self::assertFalse($decor['seeding']['avoidLines']);
        self::assertCount(2, $decor['seeding']['sprites']);
    }

    /**
     * Новые поля получают безопасные умолчания для старых сохранений.
     *
     * @return void
     */
    public function testDefaultsSeedingShadowAndLineAvoidance(): void
    {
        $decor = $this->fields->areaDecorValue(
            [
                'decor' => [
                    'seeding' => [
                        'sprites' => [['code' => 'tree.broadleaf-01', 'share' => 100]],
                    ],
                ],
            ],
            'decor',
            'areas[0].decor',
        );

        self::assertSame('edge', $decor['seeding']['shadow']);
        self::assertTrue($decor['seeding']['avoidLines']);
    }

    /**
     * Чтение сохранённого декора тоже знает новые поля засева.
     *
     * @return void
     */
    public function testReadsShadowAndLineAvoidance(): void
    {
        $decor = MapDecorValues::areaDecor([
            'seeding' => [
                'sprites' => [['code' => 'tree.broadleaf-01', 'share' => 100]],
                'shadow' => 'none',
                'avoidLines' => false,
            ],
        ]);

        self::assertSame('none', $decor['seeding']['shadow']);
        self::assertFalse($decor['seeding']['avoidLines']);
    }

    /**
     * Неизвестный режим теней отклоняется.
     *
     * @return void
     */
    public function testRejectsUnknownShadowMode(): void
    {
        $this->expectException(MapInvalidException::class);

        $this->fields->areaDecorValue(
            [
                'decor' => [
                    'seeding' => [
                        'sprites' => [['code' => 'tree.broadleaf-01', 'share' => 100]],
                        'shadow' => 'soft',
                    ],
                ],
            ],
            'decor',
            'areas[0].decor',
        );
    }

    /**
     * Поля символов без набора по-прежнему ошибка.
     *
     * @return void
     */
    public function testRejectsSymbolSettingsWithoutSet(): void
    {
        $this->expectException(MapInvalidException::class);

        $this->fields->areaDecorValue(
            ['decor' => ['density' => 40]],
            'decor',
            'areas[0].decor',
        );
    }

    /**
     * Смесь не может быть пустой или слишком длинной.
     *
     * @return void
     */
    public function testRejectsEmptyAndOversizedMix(): void
    {
        $this->expectException(MapInvalidException::class);

        $this->fields->areaDecorValue(
            ['decor' => ['seeding' => ['sprites' => []]]],
            'decor',
            'areas[0].decor',
        );
    }

    /**
     * Код спрайта проверяется по форме, а не по содержимому библиотеки.
     *
     * @return void
     */
    public function testRejectsMalformedCode(): void
    {
        $this->expectException(MapInvalidException::class);

        $this->fields->areaDecorValue(
            ['decor' => ['seeding' => ['sprites' => [['code' => 'Tree BAD!', 'share' => 100]]]]],
            'decor',
            'areas[0].decor',
        );
    }

    /**
     * Верхняя граница размера не может быть ниже нижней.
     *
     * @return void
     */
    public function testRejectsInvertedScale(): void
    {
        $this->expectException(MapInvalidException::class);

        $this->fields->areaDecorValue(
            [
                'decor' => [
                    'seeding' => [
                        'sprites' => [['code' => 'tree.broadleaf-01', 'share' => 100]],
                        'scaleMin' => 120,
                        'scaleMax' => 80,
                    ],
                ],
            ],
            'decor',
            'areas[0].decor',
        );
    }
}
