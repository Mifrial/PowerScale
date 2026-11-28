<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service\ElementKind;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;
use Mifrial\Roleplay\Scene\Interface\IElementPropsNormalizer;
use Mifrial\Roleplay\Scene\Service\SceneSaveFields;

/**
 * Свойства опоры: вид, высота, отметка, поворот и скорость.
 */
final class SupportElementProps implements IElementPropsNormalizer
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

    /**
     * Создаёт нормализатор.
     *
     * @param SceneSaveFields $fields Скалярные поля.
     *
     * @return void
     */
    public function __construct(private readonly SceneSaveFields $fields)
    {
    }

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
        $supportKind = $this->fields->stringOrDefault($props, 'kind', $path . '.kind', 'ground');
        if (!in_array($supportKind, self::SUPPORT_KINDS, true)) {
            throw new SceneInvalidException($path . '.kind is unknown');
        }

        $normalized = [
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

        // Проходимая крыша — настил над домом, а не потолок. Признак есть
        // только у крыши: остальные опоры и так проходимы.
        if ($supportKind === 'roof') {
            $normalized['walkable'] = $this->fields->boolOrDefault(
                $props,
                'walkable',
                $path . '.walkable',
                false,
            );
        }

        // Перила есть только у лестницы: у моста и съезда они всегда, а у
        // остальных опор их нет. По умолчанию выключены: марш может идти в
        // клетке стен, где полосы перил только сужают проход.
        if ($supportKind === 'stairs') {
            $normalized['railing'] = $this->fields->boolOrDefault(
                $props,
                'railing',
                $path . '.railing',
                false,
            );
            // Материал подложки: доски по умолчанию, как пол дома. У старых
            // лестниц без поля подложка тоже деревянная.
            $material = $this->fields->stringOrDefault($props, 'material', $path . '.material', 'wood');
            if (!in_array($material, self::STAIR_MATERIALS, true)) {
                throw new SceneInvalidException($path . '.material is unknown');
            }

            $normalized['material'] = $material;
        }

        return [
            'props' => $normalized,
            'assetFileId' => null,
        ];
    }

    // phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter
}
