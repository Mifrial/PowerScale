<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service\ElementKind;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;
use Mifrial\Roleplay\Scene\Interface\IElementPropsNormalizer;
use Mifrial\Roleplay\Scene\Service\SceneSaveFields;
use Mifrial\Roleplay\Scene\Service\SceneSaveFileResolver;

/**
 * Свойства террейна: вид, скорость, кромка, вода и потолок пола.
 */
final class TerrainElementProps implements IElementPropsNormalizer
{
    private const TERRAIN_KINDS = ['grass', 'dirt', 'stone', 'sand', 'mud', 'water', 'ice', 'wood', 'tile'];

    /**
     * Полы, у которых есть потолок.
     *
     * Только доски и плитка: это пол дома или комнаты. У остального террейна
     * потолка нет, и поле молча отбрасывается.
     */
    private const FLOOR_KINDS = ['wood', 'tile'];

    /**
     * Пресеты скорости террейна: 100 — норма, 0 — непроходимо.
     */
    private const TERRAIN_SPEEDS = [
        'grass' => 100,
        'dirt' => 150,
        'stone' => 120,
        'sand' => 80,
        'mud' => 50,
        'water' => 20,
        'ice' => 70,
        'wood' => 120,
        'tile' => 120,
    ];

    /**
     * Материалы кромки террейна; `none` выключает кромку.
     */
    private const TERRAIN_SHORE_KINDS = ['none', 'grass', 'dirt', 'stone', 'sand', 'mud', 'ice'];

    /**
     * Настроения реки: бурная и спокойная вода.
     */
    private const WATER_MOODS = ['storm', 'calm'];

    /**
     * Создаёт нормализатор.
     *
     * @param SceneSaveFields $fields Скалярные поля.
     * @param SceneSaveFileResolver $files Файлы террейна.
     *
     * @return void
     */
    public function __construct(
        private readonly SceneSaveFields $fields,
        private readonly SceneSaveFileResolver $files,
    ) {
    }

    // phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- форма входит в контракт нормализатора.

    /**
     * Нормализует свойства террейна.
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
        $terrainKind = $this->fields->stringOrDefault($props, 'kind', $path . '.kind', 'grass');
        if (!in_array($terrainKind, self::TERRAIN_KINDS, true)) {
            throw new SceneInvalidException($path . '.kind is unknown');
        }

        $assetPublicId = $this->fields->optionalStringValue($props, 'assetPublicId', $path . '.assetPublicId');
        $fileRecord = $this->files->resolve($assetPublicId, $path . '.assetPublicId');

        $shoreKind = $this->fields->stringOrDefault($props, 'shoreKind', $path . '.shoreKind', 'none');
        if (!in_array($shoreKind, self::TERRAIN_SHORE_KINDS, true)) {
            throw new SceneInvalidException($path . '.shoreKind is unknown');
        }

        $shoreWidth = $shoreKind === 'none'
            ? 0
            : $this->fields->intOrDefault($props, 'shoreWidth', $path . '.shoreWidth', 0, 0, 100000);

        $normalized = [
            'kind' => $terrainKind,
            'shoreKind' => $shoreKind,
            'shoreWidth' => $shoreWidth,
            'speed' => $this->fields->intOrDefault(
                $props,
                'speed',
                $path . '.speed',
                self::TERRAIN_SPEEDS[$terrainKind],
                0,
                10000,
            ),
            'label' => $this->fields->label($props, $path . '.label'),
            'overWater' => $this->fields->boolOrDefault($props, 'overWater', $path . '.overWater', false),
        ];

        // Глубину несёт только вода: у остального террейна русла нет, и поле
        // молча отбрасывается, чтобы старые сцены не обрастали мусором.
        if ($terrainKind === 'water') {
            $normalized['depth'] = $this->fields->intOrDefault($props, 'depth', $path . '.depth', 0, 0, 100000);

            $riverMood = $this->fields->stringOrDefault($props, 'riverMood', $path . '.riverMood', 'storm');
            if (!in_array($riverMood, self::WATER_MOODS, true)) {
                throw new SceneInvalidException($path . '.riverMood is unknown');
            }

            $normalized['riverMood'] = $riverMood;
        }

        // Потолок есть только у пола: у старого пола поля нет, и сцена берёт
        // высоту этажа по умолчанию. Явный 0 — открытое небо.
        if (in_array($terrainKind, self::FLOOR_KINDS, true) && array_key_exists('ceiling', $props)) {
            $normalized['ceiling'] = $this->fields->intValue(
                $props,
                'ceiling',
                $path . '.ceiling',
                0,
                100000,
            );
        }

        return [
            'props' => $normalized,
            'assetFileId' => $fileRecord?->getId(),
        ];
    }

    // phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter
}
