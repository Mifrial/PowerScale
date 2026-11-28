<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service\ElementKind;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;

/**
 * Свойства препятствия: блокировка хода и обзора, высота, мебель и материал стены.
 */
final class ObstacleElementProps extends AbstractElementProps
{
    /**
     * Материал стены: тон полосы, её ребро и швы.
     *
     * Материал есть только у стены-ленты: у прочих препятствий верх не
     * показывается, и свойство там бессмысленно.
     */
    private const WALL_MATERIALS = ['plaster', 'wood', 'log', 'brick', 'stone'];

    /**
     * Мебель — подтип препятствия с процедурным рисунком.
     *
     * Набор и умолчания совпадают с `SCENE_FURNITURE_OPTIONS` на фронте:
     * низкая мебель проходима сверху, высокая закрывает обзор.
     */
    private const FURNITURE_KINDS = [
        'bed',
        'table',
        'desk',
        'chair',
        'armchair',
        'sofa',
        'stool',
        'bench',
        'chest',
        'dresser',
        'wardrobe',
        'shelf',
        'barrel',
        'basket',
        'rug',
        'fireplace',
    ];

    private const FURNITURE_MATERIALS = ['wood', 'dark', 'stone', 'fabric'];

    /**
     * Узоры ковра; набор совпадает с `SCENE_RUG_PATTERNS` на фронте.
     */
    private const RUG_PATTERNS = ['diamond', 'stripes', 'checker', 'border', 'solid'];

    /**
     * Умолчания мебели: высота в единицах сцены, материал, обзор.
     *
     * @var array<string, array{height: int, material: string, vision: bool}>
     */
    private const FURNITURE_DEFAULTS = [
        'bed' => ['height' => 48, 'material' => 'dark', 'vision' => false],
        'table' => ['height' => 51, 'material' => 'wood', 'vision' => false],
        'desk' => ['height' => 58, 'material' => 'wood', 'vision' => false],
        'chair' => ['height' => 58, 'material' => 'wood', 'vision' => false],
        'armchair' => ['height' => 58, 'material' => 'fabric', 'vision' => false],
        'sofa' => ['height' => 62, 'material' => 'fabric', 'vision' => false],
        'stool' => ['height' => 52, 'material' => 'wood', 'vision' => false],
        'bench' => ['height' => 58, 'material' => 'wood', 'vision' => false],
        'chest' => ['height' => 45, 'material' => 'dark', 'vision' => false],
        'dresser' => ['height' => 76, 'material' => 'wood', 'vision' => false],
        'wardrobe' => ['height' => 128, 'material' => 'dark', 'vision' => true],
        'shelf' => ['height' => 115, 'material' => 'wood', 'vision' => true],
        'barrel' => ['height' => 58, 'material' => 'wood', 'vision' => false],
        'basket' => ['height' => 30, 'material' => 'wood', 'vision' => false],
        'rug' => ['height' => 0, 'material' => 'fabric', 'vision' => false],
        'fireplace' => ['height' => 96, 'material' => 'stone', 'vision' => true],
    ];

    /**
     * Нормализует свойства препятствия.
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
        $furniture = $this->furnitureKind($props, $path);
        $normalized = $this->baseProps($props, $path, $furniture);

        if ($furniture !== null) {
            $normalized = array_merge($normalized, $this->furnitureProps($props, $path, $furniture));
        }

        // Материал — только у стены-ленты: у стены сверху видна её полоса, и
        // тон, ребро и швы задаются материалом. У прочих препятствий верх не
        // рисуется, поэтому поле молча отбрасывается, как глубина у суши.
        if (($shape['type'] ?? null) === 'wall') {
            $normalized['material'] = $this->wallMaterial($props, $path);
        }

        return [
            'props' => $normalized,
            'assetFileId' => null,
        ];
    }

    /**
     * Подтип мебели препятствия.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return string|null Подтип или null для обычного препятствия.
     *
     * @throws SceneInvalidException Если подтип неизвестен.
     */
    private function furnitureKind(array $props, string $path): ?string
    {
        $furniture = $this->fields->optionalStringValue($props, 'kind', $path . '.kind');
        if ($furniture !== null && !in_array($furniture, self::FURNITURE_KINDS, true)) {
            throw new SceneInvalidException($path . '.kind is unknown');
        }

        return $furniture;
    }

    /**
     * Блокировка хода и обзора, высота.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     * @param string|null $furniture Подтип мебели.
     *
     * @return array<string, mixed> Свойства.
     */
    private function baseProps(array $props, string $path, ?string $furniture): array
    {
        $defaults = $furniture === null ? null : self::FURNITURE_DEFAULTS[$furniture];

        return [
            'blocksMovement' => $this->boolOrDefault(
                $props,
                'blocksMovement',
                $path . '.blocksMovement',
                $furniture === null ? true : $furniture !== 'rug',
            ),
            'blocksVision' => $this->boolOrDefault(
                $props,
                'blocksVision',
                $path . '.blocksVision',
                $defaults['vision'] ?? true,
            ),
            'height' => $this->fields->intOrDefault(
                $props,
                'height',
                $path . '.height',
                $defaults['height'] ?? 0,
                0,
                100000,
            ),
        ];
    }

    /**
     * Свойства мебели: подтип, материал и цвет.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     * @param string $furniture Подтип мебели.
     *
     * @return array<string, mixed> Свойства.
     *
     * @throws SceneInvalidException Если свойства недопустимы.
     */
    private function furnitureProps(array $props, string $path, string $furniture): array
    {
        $normalized = [
            'kind' => $furniture,
            'material' => $this->furnitureMaterial($props, $path, self::FURNITURE_DEFAULTS[$furniture]['material']),
        ];

        $color = $this->fields->optionalStringValue($props, 'color', $path . '.color');
        if ($color !== null) {
            $normalized['color'] = $this->normalizeHexColor($color, $path . '.color');
        }

        if ($furniture === 'rug') {
            $normalized = array_merge($normalized, $this->rugProps($props, $path));
        }

        return $normalized;
    }

    /**
     * Материал мебели.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     * @param string $default Умолчание подтипа.
     *
     * @return string Материал.
     *
     * @throws SceneInvalidException Если материал неизвестен.
     */
    private function furnitureMaterial(array $props, string $path, string $default): string
    {
        $material = $this->stringOrDefault($props, 'material', $path . '.material', $default);
        if (!in_array($material, self::FURNITURE_MATERIALS, true)) {
            throw new SceneInvalidException($path . '.material is unknown');
        }

        return $material;
    }

    /**
     * Дополнительные свойства ковра: акцентный цвет и узор.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return array<string, mixed> Свойства.
     *
     * @throws SceneInvalidException Если узор неизвестен.
     */
    private function rugProps(array $props, string $path): array
    {
        $normalized = [];
        $accentColor = $this->fields->optionalStringValue($props, 'accentColor', $path . '.accentColor');
        if ($accentColor !== null) {
            $normalized['accentColor'] = $this->normalizeHexColor($accentColor, $path . '.accentColor');
        }

        $pattern = $this->fields->optionalStringValue($props, 'pattern', $path . '.pattern');
        if ($pattern === null) {
            return $normalized;
        }

        if (!in_array($pattern, self::RUG_PATTERNS, true)) {
            throw new SceneInvalidException($path . '.pattern is unknown');
        }

        $normalized['pattern'] = $pattern;

        return $normalized;
    }

    /**
     * Материал стены-ленты.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return string Материал.
     *
     * @throws SceneInvalidException Если материал неизвестен.
     */
    private function wallMaterial(array $props, string $path): string
    {
        $material = $this->stringOrDefault($props, 'material', $path . '.material', 'plaster');
        if (!in_array($material, self::WALL_MATERIALS, true)) {
            throw new SceneInvalidException($path . '.material is unknown');
        }

        return $material;
    }

    /**
     * Проверяет цвет мебели и приводит его к `#RRGGBB` верхнего регистра.
     *
     * @param string $color Проверяемое значение.
     * @param string $path Путь до поля для сообщения об ошибке.
     *
     * @return string Нормализованный цвет.
     *
     * @throws SceneInvalidException Если значение не HEX.
     */
    private function normalizeHexColor(string $color, string $path): string
    {
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $color) !== 1) {
            throw new SceneInvalidException($path . ' is not a hex color');
        }

        return strtoupper($color);
    }
}
