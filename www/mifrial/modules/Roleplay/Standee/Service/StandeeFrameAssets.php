<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Service;

use Mifrial\Core\File\Exception\FileException;
use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Core\Kernel\Value\Optional\OptionalArray;
use Mifrial\Core\Kernel\Value\Optional\OptionalString;
use Mifrial\Library\Asset\Dto\Action\ArchiveAssetInput;
use Mifrial\Library\Asset\Dto\Action\CreateAssetInput;
use Mifrial\Library\Asset\Dto\Action\ReplaceAssetFileInput;
use Mifrial\Library\Asset\Interface\Service\IAssetLookup;
use Mifrial\Library\Asset\Service\AssetHttpService;
use Mifrial\Roleplay\Standee\Dto\StandeeAssetChange;
use Mifrial\Roleplay\Standee\Dto\StandeeFrameRecord;
use Mifrial\Roleplay\Standee\Dto\StandeePackRecord;
use Mifrial\Roleplay\Standee\Exception\StandeeInvalidException;
use Mifrial\Roleplay\Standee\Value\StandeeAssetCollections;
use Throwable;

/**
 * Кадры Standee в библиотеке ассетов.
 *
 * Один кадр — shared-ассет коллекции `Roleplay/Standee:frames`. Замена идёт
 * поверх существующего ассета, чтобы не плодить строки; новый ассет
 * архивируется, если кадр не удалось записать.
 */
final class StandeeFrameAssets
{
    /**
     * Создаёт сервис.
     *
     * @param IAssetLookup $lookup Ассеты.
     * @param AssetHttpService $assets Библиотека.
     * @param IFiles $files Файлы.
     * @param StandeeFrameValidator $validator Проверки.
     *
     * @return void
     */
    public function __construct(
        private readonly IAssetLookup $lookup,
        private readonly AssetHttpService $assets,
        private readonly IFiles $files,
        private readonly StandeeFrameValidator $validator,
    ) {
    }

    /**
     * Ассеты кадров по id без проверки.
     *
     * @param array<int, StandeeFrameRecord> $frames Кадры.
     *
     * @return array<int, array<string, mixed>> id → ассет.
     */
    public function lookup(array $frames): array
    {
        $assetIds = [];
        foreach ($frames as $frame) {
            $assetIds[] = $frame->getAssetId();
        }

        return $assetIds === [] ? [] : $this->lookup->findByIds($assetIds);
    }

    /**
     * Ассеты кадров, прошедшие проверку.
     *
     * @param array<int, StandeeFrameRecord> $frames Кадры.
     * @param StandeePackRecord $pack Набор.
     *
     * @return array<int, array<string, mixed>> id → ассет.
     */
    public function usable(array $frames, StandeePackRecord $pack): array
    {
        $assets = $this->lookup($frames);
        $usable = [];
        foreach ($assets as $assetId => $asset) {
            try {
                $this->validator->assertAsset($asset, $pack);
                $usable[$assetId] = $asset;
            } catch (StandeeInvalidException) {
                continue;
            }
        }

        return $usable;
    }

    /**
     * Ассет кадра или ошибка.
     *
     * @param int $assetId Ассет.
     * @param StandeePackRecord $pack Набор.
     *
     * @return array<string, mixed> Ассет.
     *
     * @throws StandeeInvalidException Если ассета нет или он недопустим.
     */
    public function requireAsset(int $assetId, StandeePackRecord $pack): array
    {
        $assets = $this->lookup->findByIds([$assetId]);
        $asset = $assets[$assetId] ?? null;
        if ($asset === null) {
            throw new StandeeInvalidException('Standee frame asset is missing or archived');
        }

        $this->validator->assertAsset($asset, $pack);

        return $asset;
    }

    /**
     * Создаёт или заменяет файл кадра.
     *
     * @param StandeePackRecord $pack Набор.
     * @param string $view Вид.
     * @param StandeeFrameRecord|null $frame Текущий кадр или null.
     * @param string $filePublicId Новый файл.
     *
     * @return StandeeAssetChange Изменение для отката.
     *
     * @throws StandeeInvalidException Если файл недопустим.
     */
    public function writeReplacement(
        StandeePackRecord $pack,
        string $view,
        ?StandeeFrameRecord $frame,
        string $filePublicId,
    ): StandeeAssetChange {
        try {
            $file = $this->files->requireOwned($filePublicId);
        } catch (FileException $exception) {
            throw new StandeeInvalidException('Standee frame file is not readable', $exception);
        }

        $this->validator->assertFile($file, $pack);
        $oldAsset = $frame === null
            ? null
            : ($this->lookup->findByIds([$frame->getAssetId()])[$frame->getAssetId()] ?? null);
        $previousPublicId = $oldAsset === null ? null : ($oldAsset['filePublicId'] ?? null);

        if ($oldAsset === null) {
            $created = $this->assets->create(new CreateAssetInput(
                StandeeAssetCollections::MODULE,
                StandeeAssetCollections::FRAMES,
                $filePublicId,
                'shared',
                OptionalString::present($pack->getCode() . ':' . $view),
                OptionalArray::present([
                    'view' => $view,
                    'packCode' => $pack->getCode(),
                ]),
            ));
            $change = new StandeeAssetChange($created['id'], null, true);
        } else {
            $this->assets->replaceFile(new ReplaceAssetFileInput($oldAsset['id'], $filePublicId));
            $change = new StandeeAssetChange(
                $oldAsset['id'],
                is_string($previousPublicId) ? $previousPublicId : null,
                false,
            );
        }

        try {
            $this->requireAsset($change->getAssetId(), $pack);
        } catch (Throwable $exception) {
            $this->rollback($change);
            throw $exception;
        }

        return $change;
    }

    /**
     * Откатывает создание или замену файла.
     *
     * @param StandeeAssetChange $change Изменение.
     *
     * @return void
     */
    public function rollback(StandeeAssetChange $change): void
    {
        try {
            if ($change->isCreated()) {
                $this->assets->archive(new ArchiveAssetInput($change->getAssetId()));

                return;
            }

            if ($change->getPreviousPublicId() !== null) {
                $this->assets->replaceFile(new ReplaceAssetFileInput(
                    $change->getAssetId(),
                    $change->getPreviousPublicId(),
                ));
            }
        } catch (Throwable) {
            // Ошибка очистки не должна скрывать исходную ошибку записи кадра.
            return;
        }
    }
}
