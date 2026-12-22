<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Tests;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Standee\Dto\StandeeFrameRecord;
use Mifrial\Roleplay\Standee\Dto\StandeePackRecord;
use Mifrial\Roleplay\Standee\Exception\StandeeInvalidException;
use Mifrial\Roleplay\Standee\Service\StandeeFrameValidator;
use PHPUnit\Framework\TestCase;

final class StandeeFrameValidatorTest extends TestCase
{
    /**
     * Код, название, вид, поиск и страница.
     *
     * @return void
     */
    public function testInputNormalization(): void
    {
        $validator = new StandeeFrameValidator();

        self::assertSame('dragonborn', $validator->code('  Dragonborn  '));
        self::assertSame('Драконид', $validator->title('  Драконид  '));
        self::assertSame('front34', $validator->view('front34'));
        self::assertSame('front34Mirror', $validator->view('front34Mirror'));
        self::assertSame('дракон', $validator->search('  дракон  '));
        self::assertNull($validator->search('   '));
        $validator->assertPage(50, 0);

        $this->assertInvalid(fn () => $validator->code('Плохой код'));
        $this->assertInvalid(fn () => $validator->title(''));
        $this->assertInvalid(fn () => $validator->view('top'));
        $this->assertInvalid(fn () => $validator->assertPage(0, 0));
        $this->assertInvalid(fn () => $validator->assertPage(50, -1));
    }

    /**
     * Ассет должен быть общим и по холсту.
     *
     * @return void
     */
    public function testAsset(): void
    {
        $validator = new StandeeFrameValidator();
        $pack = $this->pack();
        $asset = $this->asset();

        $validator->assertAsset($asset, $pack);
        $this->assertInvalid(fn () => $validator->assertAsset(['collectionModule' => 'Roleplay/Map'] + $asset, $pack));
        $this->assertInvalid(fn () => $validator->assertAsset(['isShared' => false] + $asset, $pack));
        $this->assertInvalid(fn () => $validator->assertAsset(['width' => 100] + $asset, $pack));
        $this->assertInvalid(fn () => $validator->assertAsset(['filePublicId' => null] + $asset, $pack));
    }

    /**
     * Файл до создания ассета.
     *
     * @return void
     */
    public function testFile(): void
    {
        $validator = new StandeeFrameValidator();
        $pack = $this->pack();

        $validator->assertFile($this->file('image/png', 208, 200), $pack);
        $this->assertInvalid(fn () => $validator->assertFile($this->file('image/gif', 208, 200), $pack));
        $this->assertInvalid(fn () => $validator->assertFile($this->file('image/png', 200, 200), $pack));
    }

    /**
     * Полнота набора и статусы.
     *
     * @return void
     */
    public function testState(): void
    {
        $validator = new StandeeFrameValidator();
        $pack = $this->pack();
        $frames = [];
        $assets = [];
        foreach (['front', 'front34', 'side', 'back34'] as $index => $view) {
            $frames[] = $this->frame($index + 1, $view, $index + 1);
            $assets[$index + 1] = $this->asset();
        }

        $this->assertInvalid(fn () => $validator->assertState($pack, $frames, $assets));
        $frames[] = $this->frame(5, 'back', 5);
        $assets[5] = $this->asset();
        $validator->assertState($pack, $frames, $assets);
    }

    /**
     * Зеркальные кадры необязательны, но при наличии проверяются как остальные.
     *
     * @return void
     */
    public function testMirrorFramesAreOptional(): void
    {
        $validator = new StandeeFrameValidator();
        $pack = $this->pack();
        $frames = [];
        $assets = [];
        foreach (['front', 'front34', 'side', 'back34', 'back'] as $index => $view) {
            $frames[] = $this->frame($index + 1, $view, $index + 1);
            $assets[$index + 1] = $this->asset();
        }
        $validator->assertState($pack, $frames, $assets);

        $frames[] = $this->frame(6, 'sideMirror', 6);
        $assets[6] = $this->asset();
        $validator->assertState($pack, $frames, $assets);

        $assets[6] = ['isArchived' => true] + $assets[6];
        $this->assertInvalid(fn () => $validator->assertState($pack, $frames, $assets));
    }

    /**
     * Переопределения вида.
     *
     * @return void
     */
    public function testOverrides(): void
    {
        $validator = new StandeeFrameValidator();

        $validator->assertOverride(null, -64, 64, 'bad');
        $validator->assertOverride(64, -64, 64, 'bad');
        $this->assertInvalid(fn () => $validator->assertOverride(65, -64, 64, 'bad'));
    }

    /**
     * Набор с дефолтной геометрией.
     *
     * @return StandeePackRecord Набор.
     */
    private function pack(): StandeePackRecord
    {
        return StandeePackRecord::fromNormalized([
            'id' => 1,
            'code' => 'dragonborn',
            'title' => 'Драконид',
            'sort_order' => 0,
            'is_active' => true,
            'is_listed' => true,
            'canvas_width' => 208,
            'canvas_height' => 200,
            'anchor_x' => 104,
            'anchor_y' => 192,
            'design_height' => 180,
            'offset_x' => 0,
            'offset_y' => 0,
            'scale' => 100,
            'created_at' => DateTime::now(),
            'updated_at' => DateTime::now(),
            'updated_by' => null,
        ]);
    }

    /**
     * Вид ассета из `IAssetLookup`.
     *
     * @return array<string, mixed> Ассет.
     */
    private function asset(): array
    {
        return [
            'id' => 10,
            'collectionModule' => 'Roleplay/Standee',
            'collectionCode' => 'frames',
            'filePublicId' => str_repeat('a', 32),
            'previewPublicId' => null,
            'width' => 208,
            'height' => 200,
            'meta' => [],
            'isShared' => true,
            'ownerId' => null,
            'isArchived' => false,
        ];
    }

    /**
     * Кадр.
     *
     * @param int $id Id.
     * @param string $view Вид.
     * @param int $assetId Ассет.
     *
     * @return StandeeFrameRecord Кадр.
     */
    private function frame(int $id, string $view, int $assetId): StandeeFrameRecord
    {
        return StandeeFrameRecord::fromNormalized([
            'id' => $id,
            'pack_id' => 1,
            'view' => $view,
            'asset_id' => $assetId,
            'offset_x' => null,
            'offset_y' => null,
            'scale' => null,
            'meta' => [],
        ]);
    }

    /**
     * Файл.
     *
     * @param string $mime Тип.
     * @param int $width Ширина.
     * @param int $height Высота.
     *
     * @return FileRecord Файл.
     */
    private function file(string $mime, int $width, int $height): FileRecord
    {
        return FileRecord::fromNormalized([
            'id' => 1,
            'public_id' => str_repeat('b', 32),
            'owner_id' => 1,
            'original_name' => 'front.png',
            'mime' => $mime,
            'size' => 1024,
            'sha256' => str_repeat('c', 64),
            'storage_path' => 'test/front.png',
            'width' => $width,
            'height' => $height,
            'is_archived' => false,
            'is_derived' => false,
            'created_at' => DateTime::now(),
        ]);
    }

    /**
     * Ожидает ошибку Standee.
     *
     * @param callable $callback Проверка.
     *
     * @return void
     */
    private function assertInvalid(callable $callback): void
    {
        try {
            $callback();
            self::fail('Expected StandeeInvalidException');
        } catch (StandeeInvalidException) {
            self::assertTrue(true);
        }
    }
}
