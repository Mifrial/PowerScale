<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Service;

use Mifrial\Roleplay\Standee\Dto\StandeeFrameRecord;
use Mifrial\Roleplay\Standee\Dto\StandeePackRecord;
use Mifrial\Roleplay\Standee\Value\StandeeViews;

/**
 * JSON набора и кадров для каталога и админки.
 */
final class StandeeViewAssembler
{
    /**
     * Набор целиком.
     *
     * @param StandeePackRecord $pack Набор.
     * @param array<int, StandeeFrameRecord> $frames Кадры.
     * @param array<int, array<string, mixed>> $assets Допустимые ассеты по id.
     *
     * @return array<string, mixed> JSON.
     */
    public function pack(
        StandeePackRecord $pack,
        array $frames,
        array $assets,
    ): array {
        $byView = [];
        foreach ($frames as $frame) {
            $byView[$frame->getView()] = $frame;
        }

        $views = [];
        $missing = [];
        $publicIds = [];
        foreach (StandeeViews::ALL as $view) {
            $required = in_array($view, StandeeViews::REQUIRED, true);
            $frame = $byView[$view] ?? null;
            if ($frame === null) {
                if ($required) {
                    $missing[] = $view;
                }

                continue;
            }

            $frameView = $this->frame($frame, $assets[$frame->getAssetId()] ?? null);
            if ($frameView['publicId'] === null) {
                if ($required) {
                    $missing[] = $view;
                }

                continue;
            }

            $views[$view] = $frameView;
            $publicIds[] = $view . ':' . $frameView['publicId'];
        }

        return [
            'id' => $pack->getId(),
            'code' => $pack->getCode(),
            'title' => $pack->getTitle(),
            'sortOrder' => $pack->getSortOrder(),
            'isActive' => $pack->isActive(),
            'isListed' => $pack->isListed(),
            'geometry' => $this->geometry($pack),
            'views' => $views,
            'previewPublicId' => $views[StandeeViews::FRONT]['publicId'] ?? null,
            'missingViews' => $missing,
            'isBroken' => $missing !== [],
            'revision' => $this->revision($pack, $publicIds),
        ];
    }

    /**
     * Ревизия набора: время, геометрия, статусы и публичные id кадров.
     *
     * Одних секунд `updated_at` мало: две правки ползунка в одну секунду
     * иначе дадут одинаковую ревизию, и сцена не перерисует фигуру.
     *
     * @param StandeePackRecord $pack Набор.
     * @param array<int, string> $publicIds Вид:публичный id.
     *
     * @return string Ревизия.
     */
    private function revision(StandeePackRecord $pack, array $publicIds): string
    {
        return implode(':', [
            (string) $pack->getUpdatedAt()->toUnix(),
            $pack->getTitle(),
            (string) $pack->getSortOrder(),
            $pack->isActive() ? '1' : '0',
            $pack->isListed() ? '1' : '0',
            (string) $pack->getCanvasWidth(),
            (string) $pack->getCanvasHeight(),
            (string) $pack->getAnchorX(),
            (string) $pack->getAnchorY(),
            (string) $pack->getDesignHeight(),
            (string) $pack->getOffsetX(),
            (string) $pack->getOffsetY(),
            (string) $pack->getScale(),
            implode(',', $publicIds),
        ]);
    }

    /**
     * Кадр.
     *
     * @param StandeeFrameRecord $frame Кадр.
     * @param array<string, mixed>|null $asset Ассет или null.
     *
     * @return array<string, mixed> JSON.
     */
    private function frame(StandeeFrameRecord $frame, ?array $asset): array
    {
        return [
            'view' => $frame->getView(),
            'assetId' => $frame->getAssetId(),
            'publicId' => $asset['filePublicId'] ?? null,
            'previewPublicId' => $asset['previewPublicId'] ?? null,
            'width' => $asset['width'] ?? null,
            'height' => $asset['height'] ?? null,
            'offsetX' => $frame->getOffsetX(),
            'offsetY' => $frame->getOffsetY(),
            'scale' => $frame->getScale(),
            'meta' => $frame->getMeta(),
        ];
    }

    /**
     * Геометрия набора.
     *
     * @param StandeePackRecord $pack Набор.
     *
     * @return array<string, int> JSON.
     */
    private function geometry(StandeePackRecord $pack): array
    {
        return [
            'canvasWidth' => $pack->getCanvasWidth(),
            'canvasHeight' => $pack->getCanvasHeight(),
            'anchorX' => $pack->getAnchorX(),
            'anchorY' => $pack->getAnchorY(),
            'designHeight' => $pack->getDesignHeight(),
            'offsetX' => $pack->getOffsetX(),
            'offsetY' => $pack->getOffsetY(),
            'scale' => $pack->getScale(),
        ];
    }
}
