<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service\ElementKind;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;
use Mifrial\Roleplay\Scene\Service\SceneElementShapeValues;
use Mifrial\Roleplay\Scene\Service\SceneSaveFields;
use Mifrial\Roleplay\Scene\Service\SceneSaveFileResolver;

/**
 * Свойства декора: поворот, масштаб, обзор, основание и силуэт.
 */
final class DecorElementProps extends AbstractElementProps
{
    /**
     * Создаёт нормализатор.
     *
     * @param SceneSaveFields $fields Скалярные поля.
     * @param SceneSaveFileResolver $files Файлы декора.
     * @param SceneElementShapeValues $shapes Геометрические значения.
     *
     * @return void
     */
    public function __construct(
        SceneSaveFields $fields,
        private readonly SceneSaveFileResolver $files,
        private readonly SceneElementShapeValues $shapes,
    ) {
        parent::__construct($fields);
    }

    // phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- форма входит в контракт нормализатора.

    /**
     * Нормализует свойства декора.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     * @param array<string|int, mixed> $shape Геометрия.
     *
     * @return array{props: array<string, mixed>, assetFileId: int|null} Свойства.
     *
     * @throws SceneInvalidException Если свойства недопустимы.
     */
    public function normalize(array $props, string $path, array $shape): array
    {
        $assetPublicId = $this->fields->optionalStringValue($props, 'assetPublicId', $path . '.assetPublicId');
        $fileRecord = $this->files->resolve($assetPublicId, $path . '.assetPublicId');

        return [
            'props' => $this->decorProps($props, $path),
            'assetFileId' => $fileRecord?->getId(),
        ];
    }

    // phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter

    /**
     * Свойства декора без ассета.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return array<string, mixed> Свойства.
     *
     * @throws SceneInvalidException Если основание или силуэт недопустимы.
     */
    private function decorProps(array $props, string $path): array
    {
        $normalized = [
            'rotation' => $this->fields->intOrDefault($props, 'rotation', $path . '.rotation', 0, 0, 359),
            'scale' => $this->fields->intOrDefault($props, 'scale', $path . '.scale', 100, 1, 1000),
            'baseRadius' => $this->fields->intOrDefault($props, 'baseRadius', $path . '.baseRadius', 30, 1, 200),
            'sightRadius' => $this->fields->intOrDefault($props, 'sightRadius', $path . '.sightRadius', 45, 1, 400),
            'sightBottom' => $this->fields->intOrDefault($props, 'sightBottom', $path . '.sightBottom', 0, 0, 400),
            'blocksVision' => $this->boolOrDefault($props, 'blocksVision', $path . '.blocksVision', true),
            'label' => $this->label($props, $path . '.label'),
        ];

        $footprint = $this->footprintValue($props, 'footprint', $path . '.footprint');
        if ($footprint !== null) {
            $normalized['footprint'] = $footprint;
        }

        $silhouette = $this->silhouetteValue($props, 'silhouette', $path . '.silhouette');
        if ($silhouette !== null) {
            $normalized['silhouette'] = $silhouette;
        }

        return $normalized;
    }

    /**
     * Основание декора: круг или локальный полигон в единицах сцены.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $key Ключ.
     * @param string $path Путь.
     *
     * @return array<string, mixed>|null Нормализованное основание или null.
     *
     * @throws SceneInvalidException Если основание недопустимо.
     */
    private function footprintValue(array $props, string $key, string $path): ?array
    {
        if (!array_key_exists($key, $props) || $props[$key] === null) {
            return null;
        }

        $value = $this->fields->arrayValue($props, $key, $path);
        $shape = $this->fields->stringValue($value, 'shape', $path . '.shape');

        return match ($shape) {
            'circle' => $this->circleFootprint($value, $path),
            'polygon' => $this->polygonFootprint($value, $path),
            default => throw new SceneInvalidException($path . '.shape is invalid'),
        };
    }

    /**
     * Круглое основание.
     *
     * @param array<string|int, mixed> $value Основание.
     * @param string $path Путь.
     *
     * @return array<string, mixed> Основание.
     *
     * @throws SceneInvalidException Если смещение недопустимо.
     */
    private function circleFootprint(array $value, string $path): array
    {
        $normalized = [
            'shape' => 'circle',
            'radius' => $this->fields->intValue($value, 'radius', $path . '.radius', 1, 100000),
        ];
        $offset = $this->offsetValue($value, $path);
        if ($offset !== null) {
            $normalized['offset'] = $offset;
        }

        return $normalized;
    }

    /**
     * Полигональное основание.
     *
     * @param array<string|int, mixed> $value Основание.
     * @param string $path Путь.
     *
     * @return array<string, mixed> Основание.
     *
     * @throws SceneInvalidException Если точки, ручки или смещение недопустимы.
     */
    private function polygonFootprint(array $value, string $path): array
    {
        $points = $this->shapes->normalizeLocalPoints($value, $path);
        $normalized = ['shape' => 'polygon', 'points' => $points];

        $handles = $this->shapes->normalizeHandles($value, $path, count($points));
        if ($handles !== null) {
            $normalized['handles'] = $handles;
        }

        $offset = $this->offsetValue($value, $path);
        if ($offset !== null) {
            $normalized['offset'] = $offset;
        }

        return $normalized;
    }

    /**
     * Смещение формы от якоря.
     *
     * @param array<string|int, mixed> $value Основание или силуэт.
     * @param string $path Путь.
     *
     * @return array{0: int, 1: int}|null Смещение или null.
     *
     * @throws SceneInvalidException Если смещение недопустимо.
     */
    private function offsetValue(array $value, string $path): ?array
    {
        if (!array_key_exists('offset', $value) || $value['offset'] === null) {
            return null;
        }

        return $this->shapes->normalizeOffsetPoint($value['offset'], $path . '.offset');
    }

    /**
     * Силуэт декора: та же форма плюс низ над землёй.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $key Ключ.
     * @param string $path Путь.
     *
     * @return array<string, mixed>|null Нормализованный силуэт или null.
     *
     * @throws SceneInvalidException Если силуэт недопустим.
     */
    private function silhouetteValue(array $props, string $key, string $path): ?array
    {
        $silhouette = $this->footprintValue($props, $key, $path);
        if ($silhouette === null) {
            return null;
        }

        $value = $this->fields->arrayValue($props, $key, $path);
        $silhouette['bottom'] = $this->fields->intValue($value, 'bottom', $path . '.bottom', 0, 100000);

        // Потолок силуэта: без поля перекрытие идёт до неба. Нужен настилу,
        // который перекрывает только свою толщину.
        $top = $this->fields->optionalIntValue($value, 'top', $path . '.top', 0);
        if ($top !== null) {
            $silhouette['top'] = $top;
        }

        return $silhouette;
    }
}
