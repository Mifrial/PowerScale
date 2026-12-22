<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Service;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Roleplay\Standee\Dto\StandeeFrameRecord;
use Mifrial\Roleplay\Standee\Dto\StandeePackRecord;
use Mifrial\Roleplay\Standee\Exception\StandeeInvalidException;
use Mifrial\Roleplay\Standee\Value\StandeeAssetCollections;
use Mifrial\Roleplay\Standee\Value\StandeeViews;

/**
 * Проверка входа и кадров Standee.
 *
 * Сервер видит только файл, его размеры и коллекцию. Обрезку альфы, контур и
 * «фигура целиком» проверяет браузер или CLI при сборке кадров.
 */
final class StandeeFrameValidator
{
    /**
     * Допустимые типы картинки.
     *
     * @var array<int, string>
     */
    private const IMAGE_MIMES = ['image/png', 'image/jpeg', 'image/webp'];

    /**
     * Нормализует код набора.
     *
     * @param string $code Сырой код.
     *
     * @return string Код.
     *
     * @throws StandeeInvalidException Если код не slug.
     */
    public function code(string $code): string
    {
        $code = strtolower(trim($code));
        if (preg_match('/^[a-z][a-z0-9-]{0,63}$/', $code) !== 1) {
            throw new StandeeInvalidException('Standee code must be a lowercase slug');
        }

        return $code;
    }

    /**
     * Нормализует название.
     *
     * @param string $title Сырое название.
     *
     * @return string Название.
     *
     * @throws StandeeInvalidException Если название пустое или длинное.
     */
    public function title(string $title): string
    {
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 120) {
            throw new StandeeInvalidException('Standee title is invalid');
        }

        return $title;
    }

    /**
     * Проверяет вид кадра.
     *
     * @param string $view Вид.
     *
     * @return string Вид.
     *
     * @throws StandeeInvalidException Если вид неизвестен.
     */
    public function view(string $view): string
    {
        $view = trim($view);
        if (!in_array($view, StandeeViews::ALL, true)) {
            throw new StandeeInvalidException('Standee view is invalid');
        }

        return $view;
    }

    /**
     * Нормализует поисковую подстроку.
     *
     * @param string|null $search Сырая подстрока.
     *
     * @return string|null Подстрока или null.
     *
     * @throws StandeeInvalidException Если подстрока длинная.
     */
    public function search(?string $search): ?string
    {
        $search = $search === null ? null : trim($search);
        if ($search === null || $search === '') {
            return null;
        }

        if (mb_strlen($search) > 120) {
            throw new StandeeInvalidException('Standee search is too long');
        }

        return $search;
    }

    /**
     * Проверяет границы страницы.
     *
     * @param int $limit Размер.
     * @param int $offset Сдвиг.
     *
     * @return void
     *
     * @throws StandeeInvalidException Если границы недопустимы.
     */
    public function assertPage(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > 200 || $offset < 0) {
            throw new StandeeInvalidException('Standee page bounds are invalid');
        }
    }

    /**
     * Проверяет геометрию набора.
     *
     * @param StandeePackRecord $pack Набор.
     *
     * @return void
     *
     * @throws StandeeInvalidException Если геометрия вне диапазонов.
     */
    public function assertGeometry(StandeePackRecord $pack): void
    {
        if ($pack->getCanvasWidth() < 1 || $pack->getCanvasWidth() > 4096) {
            throw new StandeeInvalidException('Standee canvas width is invalid');
        }

        if ($pack->getCanvasHeight() < 1 || $pack->getCanvasHeight() > 4096) {
            throw new StandeeInvalidException('Standee canvas height is invalid');
        }

        if ($pack->getAnchorX() < 0 || $pack->getAnchorX() > $pack->getCanvasWidth()) {
            throw new StandeeInvalidException('Standee anchor X is outside the canvas');
        }

        if ($pack->getAnchorY() < 0 || $pack->getAnchorY() > $pack->getCanvasHeight()) {
            throw new StandeeInvalidException('Standee anchor Y is outside the canvas');
        }

        if ($pack->getDesignHeight() < 1 || $pack->getDesignHeight() > 4096) {
            throw new StandeeInvalidException('Standee design height is invalid');
        }

        $this->assertRange($pack->getOffsetX(), -64, 64, 'Standee offset X is invalid');
        $this->assertRange($pack->getOffsetY(), -64, 64, 'Standee offset Y is invalid');
        $this->assertRange($pack->getScale(), 25, 400, 'Standee scale is invalid');
    }

    /**
     * Проверяет ассет кадра из библиотеки.
     *
     * @param array<string, mixed> $asset Вид ассета из `IAssetLookup`.
     * @param StandeePackRecord $pack Набор.
     *
     * @return void
     *
     * @throws StandeeInvalidException Если ассет чужой, архивный или не по холсту.
     */
    public function assertAsset(array $asset, StandeePackRecord $pack): void
    {
        if (
            ($asset['collectionModule'] ?? null) !== StandeeAssetCollections::MODULE
            || ($asset['collectionCode'] ?? null) !== StandeeAssetCollections::FRAMES
        ) {
            throw new StandeeInvalidException('Standee frame asset is from another collection');
        }

        if (($asset['isArchived'] ?? false) === true) {
            throw new StandeeInvalidException('Standee frame asset is archived');
        }

        if (($asset['isShared'] ?? false) !== true) {
            throw new StandeeInvalidException('Standee frame asset must be shared');
        }

        if (($asset['filePublicId'] ?? null) === null) {
            throw new StandeeInvalidException('Standee frame asset has no file');
        }

        $this->assertCanvasSize($asset['width'] ?? null, $asset['height'] ?? null, $pack);
    }

    /**
     * Проверяет загружаемый файл до создания ассета.
     *
     * @param FileRecord $file Файл.
     * @param StandeePackRecord $pack Набор.
     *
     * @return void
     *
     * @throws StandeeInvalidException Если файл не картинка или не по холсту.
     */
    public function assertFile(FileRecord $file, StandeePackRecord $pack): void
    {
        if (
            $file->isArchived()
            || $file->isDerived()
            || !in_array($file->getMime(), self::IMAGE_MIMES, true)
        ) {
            throw new StandeeInvalidException('Standee frame file must be an active png, jpeg or webp image');
        }

        $this->assertCanvasSize($file->getWidth(), $file->getHeight(), $pack);
    }

    /**
     * Проверяет обязательные и допустимые кадры набора.
     *
     * @param StandeePackRecord $pack Набор.
     * @param array<int, StandeeFrameRecord> $frames Кадры.
     * @param array<int, array<string, mixed>> $assets Ассеты по id.
     * @param bool $requireComplete Требовать все пять видов.
     *
     * @return void
     *
     * @throws StandeeInvalidException Если кадр отсутствует или недопустим.
     */
    public function assertFrames(
        StandeePackRecord $pack,
        array $frames,
        array $assets,
        bool $requireComplete,
    ): void {
        $views = [];
        foreach ($frames as $frame) {
            $asset = $assets[$frame->getAssetId()] ?? null;
            if ($asset === null) {
                if ($requireComplete) {
                    throw new StandeeInvalidException('Standee frame asset is missing');
                }

                continue;
            }

            $this->assertAsset($asset, $pack);
            $views[$frame->getView()] = true;
        }

        if (!$requireComplete) {
            return;
        }

        // Зеркальные кадры необязательны: без них сектор рисуется зеркалом базового.
        foreach (StandeeViews::REQUIRED as $view) {
            if (!isset($views[$view])) {
                throw new StandeeInvalidException('Standee pack is missing view ' . $view);
            }
        }
    }

    /**
     * Проверяет статусы набора.
     *
     * @param StandeePackRecord $pack Набор.
     * @param array<int, StandeeFrameRecord> $frames Кадры.
     * @param array<int, array<string, mixed>> $assets Ассеты по id.
     *
     * @return void
     *
     * @throws StandeeInvalidException Если активный набор неполон или снят с показа.
     */
    public function assertState(
        StandeePackRecord $pack,
        array $frames,
        array $assets,
    ): void {
        if ($pack->isListed() && !$pack->isActive()) {
            throw new StandeeInvalidException('Standee pack must be active to be listed');
        }

        $this->assertFrames($pack, $frames, $assets, $pack->isActive() || $pack->isListed());
    }

    /**
     * Проверяет переопределение сдвига или масштаба.
     *
     * @param int|null $value Значение.
     * @param int $minimum Минимум.
     * @param int $maximum Максимум.
     * @param string $message Текст ошибки.
     *
     * @return void
     *
     * @throws StandeeInvalidException Если значение вне диапазона.
     */
    public function assertOverride(?int $value, int $minimum, int $maximum, string $message): void
    {
        if ($value !== null) {
            $this->assertRange($value, $minimum, $maximum, $message);
        }
    }

    /**
     * Проверяет размеры кадра по холсту набора.
     *
     * @param mixed $width Ширина.
     * @param mixed $height Высота.
     * @param StandeePackRecord $pack Набор.
     *
     * @return void
     *
     * @throws StandeeInvalidException Если размеры не совпали.
     */
    private function assertCanvasSize(mixed $width, mixed $height, StandeePackRecord $pack): void
    {
        if (!is_int($width) || !is_int($height)) {
            throw new StandeeInvalidException('Standee frame size is unknown');
        }

        if ($width !== $pack->getCanvasWidth() || $height !== $pack->getCanvasHeight()) {
            throw new StandeeInvalidException('Standee frame size does not match the pack canvas');
        }
    }

    /**
     * Проверяет значение в диапазоне.
     *
     * @param int $value Значение.
     * @param int $minimum Минимум.
     * @param int $maximum Максимум.
     * @param string $message Текст ошибки.
     *
     * @return void
     *
     * @throws StandeeInvalidException Если значение вне диапазона.
     */
    private function assertRange(int $value, int $minimum, int $maximum, string $message): void
    {
        if ($value < $minimum || $value > $maximum) {
            throw new StandeeInvalidException($message);
        }
    }
}
