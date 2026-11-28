<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service\ElementKind;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;
use Mifrial\Roleplay\Scene\Service\SceneSaveFields;
use Mifrial\Roleplay\Scene\Service\SceneSaveFileResolver;

/**
 * Свойства террейна: вид, скорость, кромка, вода и потолок пола.
 */
final class TerrainElementProps extends AbstractElementProps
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
        SceneSaveFields $fields,
        private readonly SceneSaveFileResolver $files,
    ) {
        parent::__construct($fields);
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
        $terrainKind = $this->terrainKind($props, $path);
        $assetPublicId = $this->fields->optionalStringValue($props, 'assetPublicId', $path . '.assetPublicId');
        $fileRecord = $this->files->resolve($assetPublicId, $path . '.assetPublicId');

        $normalized = $this->baseProps($props, $path, $terrainKind);

        // Глубину несёт только вода: у остального террейна русла нет, и поле
        // молча отбрасывается, чтобы старые сцены не обрастали мусором.
        if ($terrainKind === 'water') {
            $normalized = array_merge($normalized, $this->waterProps($props, $path));
        }

        // Потолок есть только у пола: у старого пола поля нет, и сцена берёт
        // высоту этажа по умолчанию. Явный 0 — открытое небо.
        $ceiling = $this->ceilingValue($props, $path, $terrainKind);
        if ($ceiling !== null) {
            $normalized['ceiling'] = $ceiling;
        }

        return [
            'props' => $normalized,
            'assetFileId' => $fileRecord?->getId(),
        ];
    }

    // phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter

    /**
     * Потолок пола или null, если его нет.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     * @param string $terrainKind Вид террейна.
     *
     * @return int|null Потолок или null.
     *
     * @throws SceneInvalidException Если потолок недопустим.
     */
    private function ceilingValue(array $props, string $path, string $terrainKind): ?int
    {
        if (!in_array($terrainKind, self::FLOOR_KINDS, true) || !array_key_exists('ceiling', $props)) {
            return null;
        }

        return $this->fields->intValue($props, 'ceiling', $path . '.ceiling', 0, 100000);
    }

    /**
     * Вид террейна.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return string Вид.
     *
     * @throws SceneInvalidException Если вид неизвестен.
     */
    private function terrainKind(array $props, string $path): string
    {
        $terrainKind = $this->stringOrDefault($props, 'kind', $path . '.kind', 'grass');
        if (!in_array($terrainKind, self::TERRAIN_KINDS, true)) {
            throw new SceneInvalidException($path . '.kind is unknown');
        }

        return $terrainKind;
    }

    /**
     * Основные свойства террейна.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     * @param string $terrainKind Вид террейна.
     *
     * @return array<string, mixed> Свойства.
     *
     * @throws SceneInvalidException Если кромка неизвестна.
     */
    private function baseProps(array $props, string $path, string $terrainKind): array
    {
        $shoreKind = $this->shoreKind($props, $path);

        return [
            'kind' => $terrainKind,
            'shoreKind' => $shoreKind,
            'shoreWidth' => $shoreKind === 'none'
                ? 0
                : $this->fields->intOrDefault($props, 'shoreWidth', $path . '.shoreWidth', 0, 0, 100000),
            'speed' => $this->fields->intOrDefault(
                $props,
                'speed',
                $path . '.speed',
                self::TERRAIN_SPEEDS[$terrainKind],
                0,
                10000,
            ),
            'label' => $this->label($props, $path . '.label'),
            'overWater' => $this->boolOrDefault($props, 'overWater', $path . '.overWater', false),
        ];
    }

    /**
     * Материал кромки террейна.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return string Материал кромки.
     *
     * @throws SceneInvalidException Если материал неизвестен.
     */
    private function shoreKind(array $props, string $path): string
    {
        $shoreKind = $this->stringOrDefault($props, 'shoreKind', $path . '.shoreKind', 'none');
        if (!in_array($shoreKind, self::TERRAIN_SHORE_KINDS, true)) {
            throw new SceneInvalidException($path . '.shoreKind is unknown');
        }

        return $shoreKind;
    }

    /**
     * Свойства воды: глубина и настроение реки.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return array<string, mixed> Свойства воды.
     *
     * @throws SceneInvalidException Если настроение неизвестно.
     */
    private function waterProps(array $props, string $path): array
    {
        $riverMood = $this->stringOrDefault($props, 'riverMood', $path . '.riverMood', 'storm');
        if (!in_array($riverMood, self::WATER_MOODS, true)) {
            throw new SceneInvalidException($path . '.riverMood is unknown');
        }

        return [
            'depth' => $this->fields->intOrDefault($props, 'depth', $path . '.depth', 0, 0, 100000),
            'riverMood' => $riverMood,
        ];
    }
}
