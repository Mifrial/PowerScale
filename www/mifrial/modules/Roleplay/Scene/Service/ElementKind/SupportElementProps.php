<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service\ElementKind;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;

/**
 * Свойства опоры: вид, высота, отметка, поворот и скорость.
 */
final class SupportElementProps extends AbstractElementProps
{
    private const SUPPORT_KINDS = ['ground', 'deck', 'roof', 'tabletop', 'bridge', 'ramp', 'stairs'];

    /**
     * Пресеты скорости опор: 100 — норма, мост и съезд быстрее.
     */
    private const SUPPORT_SPEEDS = [
        'ground' => 100,
        'deck' => 100,
        'roof' => 100,
        'tabletop' => 100,
        'bridge' => 150,
        'ramp' => 150,
        'stairs' => 100,
    ];

    private const STAIR_MATERIALS = ['wood', 'stone', 'tile'];

    // phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- форма входит в контракт нормализатора.

    /**
     * Нормализует свойства опоры.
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
        $supportKind = $this->supportKind($props, $path);

        return [
            'props' => $this->supportProps($props, $path, $supportKind),
            'assetFileId' => null,
        ];
    }

    // phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter

    /**
     * Вид опоры.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return string Вид.
     *
     * @throws SceneInvalidException Если вид неизвестен.
     */
    private function supportKind(array $props, string $path): string
    {
        $supportKind = $this->stringOrDefault($props, 'kind', $path . '.kind', 'ground');
        if (!in_array($supportKind, self::SUPPORT_KINDS, true)) {
            throw new SceneInvalidException($path . '.kind is unknown');
        }

        return $supportKind;
    }

    /**
     * Свойства опоры с учётом вида.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     * @param string $supportKind Вид опоры.
     *
     * @return array<string, mixed> Свойства.
     */
    private function supportProps(array $props, string $path, string $supportKind): array
    {
        $normalized = $this->baseProps($props, $path, $supportKind);

        // Проходимая крыша — настил над домом, а не потолок. Признак есть
        // только у крыши: остальные опоры и так проходимы.
        if ($supportKind === 'roof') {
            $normalized['walkable'] = $this->boolOrDefault(
                $props,
                'walkable',
                $path . '.walkable',
                false,
            );
        }

        if ($supportKind === 'stairs') {
            $normalized = array_merge($normalized, $this->stairProps($props, $path));
        }

        return $normalized;
    }

    /**
     * Вид, высота, отметка, поворот и скорость опоры.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     * @param string $supportKind Вид опоры.
     *
     * @return array<string, mixed> Свойства.
     */
    private function baseProps(array $props, string $path, string $supportKind): array
    {
        return [
            'kind' => $supportKind,
            'height' => $this->fields->intOrDefault($props, 'height', $path . '.height', 0, 0, 100000),
            'elevation' => $this->fields->intOrDefault($props, 'elevation', $path . '.elevation', 0, 0, 100000),
            'rotation' => $this->fields->intOrDefault($props, 'rotation', $path . '.rotation', 0, 0, 359),
            'speed' => $this->fields->intOrDefault(
                $props,
                'speed',
                $path . '.speed',
                self::SUPPORT_SPEEDS[$supportKind],
                0,
                10000,
            ),
        ];
    }

    /**
     * Свойства лестницы.
     *
     * Перила по умолчанию выключены: марш может идти в клетке стен, где полосы
     * перил только сужают проход. Материал подложки по умолчанию деревянный,
     * как пол дома.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return array<string, mixed> Свойства лестницы.
     *
     * @throws SceneInvalidException Если материал неизвестен.
     */
    private function stairProps(array $props, string $path): array
    {
        $material = $this->stringOrDefault($props, 'material', $path . '.material', 'wood');
        if (!in_array($material, self::STAIR_MATERIALS, true)) {
            throw new SceneInvalidException($path . '.material is unknown');
        }

        return [
            'railing' => $this->boolOrDefault($props, 'railing', $path . '.railing', false),
            'material' => $material,
        ];
    }
}
