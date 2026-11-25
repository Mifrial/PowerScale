<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;

/**
 * Проверка элементов поля: kind, shape и props.
 */
final class SceneElementValidator
{
    private const KINDS = ['support', 'obstacle', 'opening', 'terrain', 'decor', 'marker'];

    /**
     * @var array<string, array<int, string>>
     */
    private const SHAPES = [
        'support' => ['rect', 'circle', 'wall'],
        'obstacle' => ['rect', 'circle', 'wall'],
        'opening' => ['wall', 'rect'],
        'terrain' => ['rect', 'circle', 'polygon', 'path'],
        'decor' => ['point', 'rect', 'circle'],
        'marker' => ['point'],
    ];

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

    private const OPENING_KINDS = ['door', 'window', 'gate', 'stairs', 'teleport'];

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
     * Материал подложки лестницы: тот же, что у пола.
     *
     * Марш лежит подложкой из материала пола, поэтому набор — материалы
     * поверхностей, а не стен.
     */
    private const STAIR_MATERIALS = ['wood', 'stone', 'tile'];

    private const OPENING_STATES = ['open', 'closed'];

    private const MARKER_ROLES = ['player_start', 'npc_spawn', 'entrance', 'exit', 'loot', 'cover'];

    /**
     * Создаёт валидатор.
     *
     * @param SceneSaveFields $fields Скалярные поля.
     * @param SceneSaveFileResolver $files Файлы декора.
     * @param SceneBoardBounds $bounds Границы полей.
     *
     * @return void
     */
    public function __construct(
        private readonly SceneSaveFields $fields,
        private readonly SceneSaveFileResolver $files,
        private readonly SceneBoardBounds $bounds,
    ) {
    }

    /**
     * Проверяет элементы снимка.
     *
     * @param array<int, array<string|int, mixed>> $rows Элементы.
     * @param array<int, array<string, mixed>> $boards Нормализованные поля.
     *
     * @return array<int, array<string, mixed>> Элементы.
     *
     * @throws SceneInvalidException Если элемент недопустим.
     */
    public function validate(array $rows, array $boards): array
    {
        $boundsById = $this->bounds->byId($boards);
        $elements = [];
        foreach ($rows as $index => $row) {
            $elements[] = $this->elementRow($row, $index, $boundsById);
        }

        return $elements;
    }

    /**
     * Один элемент.
     *
     * @param array<string|int, mixed> $row Строка.
     * @param int $index Индекс.
     * @param array<int, array{width: int, height: int}> $boundsById Границы полей.
     *
     * @return array<string, mixed> Элемент.
     *
     * @throws SceneInvalidException Если элемент недопустим.
     */
    private function elementRow(array $row, int $index, array $boundsById): array
    {
        $path = 'elements[' . $index . ']';
        $boardId = $this->fields->identifier($row, 'boardId', $path . '.boardId');
        if (!isset($boundsById[$boardId])) {
            throw new SceneInvalidException($path . '.boardId is unknown');
        }

        $kind = $this->fields->stringValue($row, 'kind', $path . '.kind');
        if (!in_array($kind, self::KINDS, true)) {
            throw new SceneInvalidException($path . '.kind is unknown');
        }

        $shape = $this->validateShape(
            $this->fields->arrayValue($row, 'shape', $path . '.shape'),
            $boundsById[$boardId],
            $path . '.shape',
            self::SHAPES[$kind],
        );
        $props = $this->normalizeProps(
            $kind,
            $shape,
            $this->fields->optionalArrayValue($row, 'props', $path . '.props'),
            $path . '.props',
        );

        return [
            'id' => $this->fields->identifier($row, 'id', $path . '.id'),
            'boardId' => $boardId,
            'kind' => $kind,
            'shape' => $shape,
            'props' => $props['props'],
            'sortOrder' => $this->fields->intValue($row, 'sortOrder', $path . '.sortOrder', 0, 1000000),
            'targetBoardId' => $this->resolveTargetBoardId($row, $kind, $props['props'], $boardId, $boundsById, $path),
            'assetFileId' => $props['assetFileId'],
        ];
    }

    /**
     * Целевое поле проёма или марша.
     *
     * Марш — опора с `props.kind = stairs`: через неё редактор задаёт поле, на
     * которое ведёт лестница, а генератор строит площадки и колодец.
     *
     * @param array<string|int, mixed> $row Строка.
     * @param string $kind Тип элемента.
     * @param array<string, mixed> $props Нормализованные свойства.
     * @param int $boardId Поле элемента.
     * @param array<int, array{width: int, height: int}> $boundsById Границы полей.
     * @param string $path Путь.
     *
     * @return int|null Id или null.
     *
     * @throws SceneInvalidException Если ссылка недопустима.
     */
    private function resolveTargetBoardId(
        array $row,
        string $kind,
        array $props,
        int $boardId,
        array $boundsById,
        string $path,
    ): ?int {
        $targetBoardId = $this->fields->optionalIdentifier($row, 'targetBoardId', $path . '.targetBoardId');
        if ($targetBoardId === null) {
            return null;
        }

        $isOpening = $kind === 'opening';
        $isStairs = $kind === 'support' && ($props['kind'] ?? null) === 'stairs';
        if (!$isOpening && !$isStairs) {
            throw new SceneInvalidException($path . '.targetBoardId is only allowed for opening or stairs');
        }

        if ($targetBoardId === $boardId || !isset($boundsById[$targetBoardId])) {
            throw new SceneInvalidException($path . '.targetBoardId is invalid');
        }

        return $targetBoardId;
    }

    /**
     * Проверяет shape по разрешённым типам.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param array{width: int, height: int} $bounds Границы поля.
     * @param string $path Путь.
     * @param array<int, string> $allowedTypes Разрешённые типы.
     *
     * @return array<string, mixed> Нормализованная геометрия.
     *
     * @throws SceneInvalidException Если геометрия недопустима.
     */
    public function validateShape(array $shape, array $bounds, string $path, array $allowedTypes): array
    {
        $type = $this->fields->stringValue($shape, 'type', $path . '.type');
        if (!in_array($type, $allowedTypes, true)) {
            throw new SceneInvalidException($path . '.type is not allowed');
        }

        return match ($type) {
            'rect' => $this->rectShape($shape, $bounds, $path),
            'circle' => $this->circleShape($shape, $bounds, $path),
            'wall' => $this->wallShape($shape, $bounds, $path),
            'polygon' => $this->polygonShape($shape, $bounds, $path),
            'path' => $this->pathShape($shape, $bounds, $path),
            'point' => $this->pointShape($shape, $bounds, $path),
            default => throw new SceneInvalidException($path . '.type is not allowed'),
        };
    }

    /**
     * Прямоугольник.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param array{width: int, height: int} $bounds Границы.
     * @param string $path Путь.
     *
     * @return array<string, mixed> Геометрия.
     *
     * @throws SceneInvalidException Если геометрия недопустима.
     */
    private function rectShape(array $shape, array $bounds, string $path): array
    {
        $x = $this->fields->intValue($shape, 'x', $path . '.x', 0, $bounds['width']);
        $y = $this->fields->intValue($shape, 'y', $path . '.y', 0, $bounds['height']);
        $width = $this->fields->intValue($shape, 'w', $path . '.w', 1, $bounds['width']);
        $height = $this->fields->intValue($shape, 'h', $path . '.h', 1, $bounds['height']);
        if ($x + $width > $bounds['width'] || $y + $height > $bounds['height']) {
            throw new SceneInvalidException($path . ' is outside the board');
        }

        return ['type' => 'rect', 'x' => $x, 'y' => $y, 'w' => $width, 'h' => $height];
    }

    /**
     * Круг.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param array{width: int, height: int} $bounds Границы.
     * @param string $path Путь.
     *
     * @return array<string, mixed> Геометрия.
     *
     * @throws SceneInvalidException Если геометрия недопустима.
     */
    private function circleShape(array $shape, array $bounds, string $path): array
    {
        $centerX = $this->fields->intValue($shape, 'cx', $path . '.cx', 0, $bounds['width']);
        $centerY = $this->fields->intValue($shape, 'cy', $path . '.cy', 0, $bounds['height']);
        $radius = $this->fields->intValue($shape, 'r', $path . '.r', 1, min($bounds['width'], $bounds['height']));
        if ($centerX - $radius < 0 || $centerY - $radius < 0) {
            throw new SceneInvalidException($path . ' is outside the board');
        }

        if ($centerX + $radius > $bounds['width'] || $centerY + $radius > $bounds['height']) {
            throw new SceneInvalidException($path . ' is outside the board');
        }

        return ['type' => 'circle', 'cx' => $centerX, 'cy' => $centerY, 'r' => $radius];
    }

    /**
     * Стена-полоса.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param array{width: int, height: int} $bounds Границы.
     * @param string $path Путь.
     *
     * @return array<string, mixed> Геометрия.
     *
     * @throws SceneInvalidException Если геометрия недопустима.
     */
    private function wallShape(array $shape, array $bounds, string $path): array
    {
        $points = $this->points($shape, $path, 2, $bounds);
        $width = $this->fields->intValue($shape, 'width', $path . '.width', 1, 100000);

        return ['type' => 'wall', 'points' => $points, 'width' => $width];
    }

    /**
     * Полигон.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param array{width: int, height: int} $bounds Границы.
     * @param string $path Путь.
     *
     * @return array<string, mixed> Геометрия.
     *
     * @throws SceneInvalidException Если геометрия недопустима.
     */
    private function polygonShape(array $shape, array $bounds, string $path): array
    {
        $points = $this->points($shape, $path, 3, $bounds);
        $handles = $this->handles($shape, $path, count($points));
        $normalized = ['type' => 'polygon', 'points' => $points];
        if ($handles !== null) {
            $normalized['handles'] = $handles;
        }

        return $normalized;
    }

    /**
     * Лента: осевая линия с шириной по вершинам.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param array{width: int, height: int} $bounds Границы.
     * @param string $path Путь.
     *
     * @return array<string, mixed> Геометрия.
     *
     * @throws SceneInvalidException Если геометрия недопустима.
     */
    private function pathShape(array $shape, array $bounds, string $path): array
    {
        $points = $this->points($shape, $path, 2, $bounds);
        $widths = $this->widths($shape, $path, count($points));
        $handles = $this->handles($shape, $path, count($points));
        $normalized = ['type' => 'path', 'points' => $points, 'widths' => $widths];
        if ($handles !== null) {
            $normalized['handles'] = $handles;
        }

        return $normalized;
    }

    /**
     * Ручки Безье по вершинам.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param string $path Путь.
     * @param int $count Число вершин.
     *
     * @return array<int, array{in: array{0: int, 1: int}, out: array{0: int, 1: int}}>|null Ручки или null.
     *
     * @throws SceneInvalidException Если ручки недопустимы.
     */
    private function handles(array $shape, string $path, int $count): ?array
    {
        if (!array_key_exists('handles', $shape) || $shape['handles'] === null) {
            return null;
        }

        $handles = $shape['handles'];
        if (!is_array($handles) || !array_is_list($handles) || count($handles) !== $count) {
            throw new SceneInvalidException($path . '.handles is invalid');
        }

        $normalized = [];
        foreach ($handles as $index => $handle) {
            if (!is_array($handle) || !isset($handle['in'], $handle['out'])) {
                throw new SceneInvalidException($path . '.handles[' . $index . '] is invalid');
            }

            $normalized[] = [
                'in' => $this->offsetPoint($handle['in'], $path . '.handles[' . $index . '].in'),
                'out' => $this->offsetPoint($handle['out'], $path . '.handles[' . $index . '].out'),
            ];
        }

        return $normalized;
    }

    /**
     * Ширины ленты по вершинам.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param string $path Путь.
     * @param int $count Число вершин.
     *
     * @return array<int, int> Ширины.
     *
     * @throws SceneInvalidException Если ширины недопустимы.
     */
    private function widths(array $shape, string $path, int $count): array
    {
        $widths = $shape['widths'] ?? null;
        if (!is_array($widths) || !array_is_list($widths) || count($widths) !== $count) {
            throw new SceneInvalidException($path . '.widths is invalid');
        }

        $normalized = [];
        foreach ($widths as $index => $width) {
            $value = $this->pointInt($width, $path . '.widths[' . $index . ']');
            if ($value < 1 || $value > 100000) {
                throw new SceneInvalidException($path . '.widths[' . $index . '] is invalid');
            }

            $normalized[] = $value;
        }

        return $normalized;
    }

    /**
     * Смещение ручки: точка может быть отрицательной.
     *
     * @param mixed $point Точка.
     * @param string $path Путь.
     *
     * @return array{0: int, 1: int} Смещение.
     *
     * @throws SceneInvalidException Если смещение недопустимо.
     */
    private function offsetPoint(mixed $point, string $path): array
    {
        if (!is_array($point) || !array_is_list($point) || count($point) !== 2) {
            throw new SceneInvalidException($path . ' is invalid');
        }

        return [
            $this->signedInt($point[0], $path . '[0]'),
            $this->signedInt($point[1], $path . '[1]'),
        ];
    }

    /**
     * Целое смещение в пределах ±100000.
     *
     * @param mixed $value Значение.
     * @param string $path Путь.
     *
     * @return int Смещение.
     *
     * @throws SceneInvalidException Если значение неверно.
     */
    private function signedInt(mixed $value, string $path): int
    {
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }

        if (!is_int($value) || $value < -100000 || $value > 100000) {
            throw new SceneInvalidException($path . ' is not a valid offset');
        }

        return $value;
    }

    /**
     * Точка.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param array{width: int, height: int} $bounds Границы.
     * @param string $path Путь.
     *
     * @return array<string, mixed> Геометрия.
     *
     * @throws SceneInvalidException Если геометрия недопустима.
     */
    private function pointShape(array $shape, array $bounds, string $path): array
    {
        return [
            'type' => 'point',
            'x' => $this->fields->intValue($shape, 'x', $path . '.x', 0, $bounds['width']),
            'y' => $this->fields->intValue($shape, 'y', $path . '.y', 0, $bounds['height']),
        ];
    }

    /**
     * Список точек внутри поля.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param string $path Путь.
     * @param int $min Минимум точек.
     * @param array{width: int, height: int} $bounds Границы.
     *
     * @return array<int, array{0: int, 1: int}> Точки.
     *
     * @throws SceneInvalidException Если точки недопустимы.
     */
    private function points(array $shape, string $path, int $min, array $bounds): array
    {
        $points = $shape['points'] ?? null;
        if (!is_array($points) || !array_is_list($points) || count($points) < $min) {
            throw new SceneInvalidException($path . '.points is invalid');
        }

        $normalized = [];
        foreach ($points as $index => $point) {
            if (!is_array($point) || !array_is_list($point) || count($point) !== 2) {
                throw new SceneInvalidException($path . '.points[' . $index . '] is invalid');
            }

            $x = $this->pointInt($point[0], $path . '.points[' . $index . '][0]');
            $y = $this->pointInt($point[1], $path . '.points[' . $index . '][1]');
            if ($x > $bounds['width'] || $y > $bounds['height']) {
                throw new SceneInvalidException($path . '.points[' . $index . '] is outside the board');
            }

            $normalized[] = [$x, $y];
        }

        return $normalized;
    }

    /**
     * Координата точки.
     *
     * @param mixed $value Значение.
     * @param string $path Путь.
     *
     * @return int Координата.
     *
     * @throws SceneInvalidException Если значение неверно.
     */
    private function pointInt(mixed $value, string $path): int
    {
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }

        if (!is_int($value) || $value < 0) {
            throw new SceneInvalidException($path . ' is not an integer');
        }

        return $value;
    }

    /**
     * Свойства элемента по типу.
     *
     * @param string $kind Тип.
     * @param array<string, mixed> $shape Проверенная геометрия.
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return array{props: array<string, mixed>, assetFileId: int|null} Свойства и ассет.
     *
     * @throws SceneInvalidException Если свойства недопустимы.
     */
    private function normalizeProps(string $kind, array $shape, array $props, string $path): array
    {
        return match ($kind) {
            'support' => $this->normalizeSupportProps($props, $path),
            'obstacle' => $this->normalizeObstacleProps($props, $path, (string) ($shape['type'] ?? '')),
            'opening' => $this->normalizeOpeningProps($props, $path),
            'terrain' => $this->normalizeTerrainProps($props, $path),
            'decor' => $this->normalizeDecorProps($props, $path),
            'marker' => $this->normalizeMarkerProps($props, $path),
            default => throw new SceneInvalidException($path . ' kind is not allowed'),
        };
    }

    /**
     * Свойства опоры.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return array{props: array<string, mixed>, assetFileId: int|null} Свойства.
     *
     * @throws SceneInvalidException Если свойства недопустимы.
     */
    private function normalizeSupportProps(array $props, string $path): array
    {
        $supportKind = $this->stringOrDefault($props, 'kind', $path . '.kind', 'ground');
        if (!in_array($supportKind, self::SUPPORT_KINDS, true)) {
            throw new SceneInvalidException($path . '.kind is unknown');
        }

        $normalized = [
            'kind' => $supportKind,
            'height' => $this->intOrDefault($props, 'height', $path . '.height', 0, 0, 100000),
            'elevation' => $this->intOrDefault($props, 'elevation', $path . '.elevation', 0, 0, 100000),
            'rotation' => $this->intOrDefault($props, 'rotation', $path . '.rotation', 0, 0, 359),
            'speed' => $this->intOrDefault(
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
            $normalized['walkable'] = $this->boolOrDefault($props, 'walkable', $path . '.walkable', false);
        }

        // Перила есть только у лестницы: у моста и съезда они всегда, а у
        // остальных опор их нет. По умолчанию выключены: марш может идти в
        // клетке стен, где полосы перил только сужают проход.
        if ($supportKind === 'stairs') {
            $normalized['railing'] = $this->boolOrDefault($props, 'railing', $path . '.railing', false);
            // Материал подложки: доски по умолчанию, как пол дома. У старых
            // лестниц без поля подложка тоже деревянная.
            $material = $this->stringOrDefault($props, 'material', $path . '.material', 'wood');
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

    /**
     * Свойства препятствия.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     * @param string $shapeType Тип фигуры.
     *
     * @return array{props: array<string, mixed>, assetFileId: int|null} Свойства.
     *
     * @throws SceneInvalidException Если свойства недопустимы.
     */
    private function normalizeObstacleProps(array $props, string $path, string $shapeType): array
    {
        $furniture = $this->fields->optionalStringValue($props, 'kind', $path . '.kind');
        if ($furniture !== null && !in_array($furniture, self::FURNITURE_KINDS, true)) {
            throw new SceneInvalidException($path . '.kind is unknown');
        }

        $defaults = $furniture === null ? null : self::FURNITURE_DEFAULTS[$furniture];
        $normalized = [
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
            'height' => $this->intOrDefault(
                $props,
                'height',
                $path . '.height',
                $defaults['height'] ?? 0,
                0,
                100000,
            ),
        ];

        if ($furniture !== null) {
            $normalized['kind'] = $furniture;
            $material = $this->stringOrDefault(
                $props,
                'material',
                $path . '.material',
                $defaults['material'],
            );
            if (!in_array($material, self::FURNITURE_MATERIALS, true)) {
                throw new SceneInvalidException($path . '.material is unknown');
            }

            $normalized['material'] = $material;

            $color = $this->fields->optionalStringValue($props, 'color', $path . '.color');
            if ($color !== null) {
                $normalized['color'] = $this->normalizeHexColor($color, $path . '.color');
            }

            if ($furniture === 'rug') {
                $accentColor = $this->fields->optionalStringValue($props, 'accentColor', $path . '.accentColor');
                if ($accentColor !== null) {
                    $normalized['accentColor'] = $this->normalizeHexColor($accentColor, $path . '.accentColor');
                }

                $pattern = $this->fields->optionalStringValue($props, 'pattern', $path . '.pattern');
                if ($pattern !== null) {
                    if (!in_array($pattern, self::RUG_PATTERNS, true)) {
                        throw new SceneInvalidException($path . '.pattern is unknown');
                    }

                    $normalized['pattern'] = $pattern;
                }
            }
        }

        // Материал — только у стены-ленты: у стены сверху видна её полоса, и
        // тон, ребро и швы задаются материалом. У прочих препятствий верх не
        // рисуется, поэтому поле молча отбрасывается, как глубина у суши.
        if ($shapeType === 'wall') {
            $material = $this->stringOrDefault($props, 'material', $path . '.material', 'plaster');
            if (!in_array($material, self::WALL_MATERIALS, true)) {
                throw new SceneInvalidException($path . '.material is unknown');
            }

            $normalized['material'] = $material;
        }

        return [
            'props' => $normalized,
            'assetFileId' => null,
        ];
    }

    /**
     * Свойства проёма.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return array{props: array<string, mixed>, assetFileId: int|null} Свойства.
     *
     * @throws SceneInvalidException Если свойства недопустимы.
     */
    private function normalizeOpeningProps(array $props, string $path): array
    {
        $openingKind = $this->stringOrDefault($props, 'kind', $path . '.kind', 'door');
        if (!in_array($openingKind, self::OPENING_KINDS, true)) {
            throw new SceneInvalidException($path . '.kind is unknown');
        }

        $state = $this->stringOrDefault($props, 'state', $path . '.state', 'closed');
        if (!in_array($state, self::OPENING_STATES, true)) {
            throw new SceneInvalidException($path . '.state is invalid');
        }

        // Дверь закрыта — глухая стена, окно — видно выше подоконника.
        $blocksVisionDefault = $openingKind !== 'window';

        $normalized = [
            'kind' => $openingKind,
            'state' => $state,
            'blocksVision' => $this->boolOrDefault(
                $props,
                'blocksVision',
                $path . '.blocksVision',
                $blocksVisionDefault,
            ),
            'sill' => $this->intOrDefault($props, 'sill', $path . '.sill', 0, 0, 100000),
            'lintel' => $this->intOrDefault($props, 'lintel', $path . '.lintel', 0, 0, 100000),
        ];

        // Метки технического перехода лестницы живут в props проёма: без них
        // после записи генератор не найдёт свои площадки и создаст дубликаты.
        if ($openingKind === 'stairs') {
            $normalized = array_merge($normalized, $this->stairsTransitionProps($props, $path));
        }

        return [
            'props' => $normalized,
            'assetFileId' => null,
        ];
    }

    /**
     * Метки технического перехода лестницы: id марша и роль элемента.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return array<string, mixed> Метки.
     *
     * @throws SceneInvalidException Если роль неизвестна.
     */
    private function stairsTransitionProps(array $props, string $path): array
    {
        $generatedByStairs = $this->fields->optionalIdentifier(
            $props,
            'generatedByStairs',
            $path . '.generatedByStairs',
        );
        $role = $this->stringOrDefault($props, 'stairsTransitionRole', $path . '.stairsTransitionRole', '');
        if ($role !== '' && !in_array($role, ['lower', 'upper', 'well'], true)) {
            throw new SceneInvalidException($path . '.stairsTransitionRole is invalid');
        }

        $transition = [];
        if ($generatedByStairs !== null) {
            $transition['generatedByStairs'] = $generatedByStairs;
        }

        if ($role !== '') {
            $transition['stairsTransitionRole'] = $role;
        }

        return $transition;
    }

    /**
     * Свойства террейна.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return array{props: array<string, mixed>, assetFileId: int|null} Свойства.
     *
     * @throws SceneInvalidException Если свойства недопустимы.
     */
    private function normalizeTerrainProps(array $props, string $path): array
    {
        $terrainKind = $this->stringOrDefault($props, 'kind', $path . '.kind', 'grass');
        if (!in_array($terrainKind, self::TERRAIN_KINDS, true)) {
            throw new SceneInvalidException($path . '.kind is unknown');
        }

        $assetPublicId = $this->fields->optionalStringValue($props, 'assetPublicId', $path . '.assetPublicId');
        $fileRecord = $this->files->resolve($assetPublicId, $path . '.assetPublicId');

        $shoreKind = $this->stringOrDefault($props, 'shoreKind', $path . '.shoreKind', 'none');
        if (!in_array($shoreKind, self::TERRAIN_SHORE_KINDS, true)) {
            throw new SceneInvalidException($path . '.shoreKind is unknown');
        }

        $shoreWidth = $shoreKind === 'none'
            ? 0
            : $this->intOrDefault($props, 'shoreWidth', $path . '.shoreWidth', 0, 0, 100000);

        $normalized = [
            'kind' => $terrainKind,
            'shoreKind' => $shoreKind,
            'shoreWidth' => $shoreWidth,
            'speed' => $this->intOrDefault(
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

        // Глубину несёт только вода: у остального террейна русла нет, и поле
        // молча отбрасывается, чтобы старые сцены не обрастали мусором.
        if ($terrainKind === 'water') {
            $normalized['depth'] = $this->intOrDefault($props, 'depth', $path . '.depth', 0, 0, 100000);

            $riverMood = $this->stringOrDefault($props, 'riverMood', $path . '.riverMood', 'storm');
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

    /**
     * Свойства декора.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return array{props: array<string, mixed>, assetFileId: int|null} Свойства.
     *
     * @throws SceneInvalidException Если свойства недопустимы.
     */
    private function normalizeDecorProps(array $props, string $path): array
    {
        $assetPublicId = $this->fields->optionalStringValue($props, 'assetPublicId', $path . '.assetPublicId');
        $fileRecord = $this->files->resolve($assetPublicId, $path . '.assetPublicId');

        $normalized = [
            'rotation' => $this->intOrDefault($props, 'rotation', $path . '.rotation', 0, 0, 359),
            'scale' => $this->intOrDefault($props, 'scale', $path . '.scale', 100, 1, 1000),
            'baseRadius' => $this->intOrDefault($props, 'baseRadius', $path . '.baseRadius', 30, 1, 200),
            'sightRadius' => $this->intOrDefault($props, 'sightRadius', $path . '.sightRadius', 45, 1, 400),
            'sightBottom' => $this->intOrDefault($props, 'sightBottom', $path . '.sightBottom', 0, 0, 400),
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

        return [
            'props' => $normalized,
            'assetFileId' => $fileRecord?->getId(),
        ];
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

        if ($shape === 'circle') {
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

        if ($shape !== 'polygon') {
            throw new SceneInvalidException($path . '.shape is invalid');
        }

        $points = $this->localPoints($value, $path);
        $normalized = ['shape' => 'polygon', 'points' => $points];
        $handles = $this->handles($value, $path, count($points));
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

        return $this->offsetPoint($value['offset'], $path . '.offset');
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

    /**
     * Локальные точки основания: они могут быть отрицательными.
     *
     * @param array<string|int, mixed> $value Основание.
     * @param string $path Путь.
     *
     * @return array<int, array{0: int, 1: int}> Точки.
     *
     * @throws SceneInvalidException Если точки недопустимы.
     */
    private function localPoints(array $value, string $path): array
    {
        $points = $value['points'] ?? null;
        if (!is_array($points) || !array_is_list($points) || count($points) < 3 || count($points) > 64) {
            throw new SceneInvalidException($path . '.points is invalid');
        }

        $normalized = [];
        foreach ($points as $index => $point) {
            if (!is_array($point) || !array_is_list($point) || count($point) !== 2) {
                throw new SceneInvalidException($path . '.points[' . $index . '] is invalid');
            }

            $normalized[] = [
                $this->signedInt($point[0], $path . '.points[' . $index . '][0]'),
                $this->signedInt($point[1], $path . '.points[' . $index . '][1]'),
            ];
        }

        return $normalized;
    }

    /**
     * Свойства маркера.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return array{props: array<string, mixed>, assetFileId: int|null} Свойства.
     *
     * @throws SceneInvalidException Если свойства недопустимы.
     */
    private function normalizeMarkerProps(array $props, string $path): array
    {
        $role = $this->stringOrDefault($props, 'role', $path . '.role', 'entrance');
        if (!in_array($role, self::MARKER_ROLES, true)) {
            throw new SceneInvalidException($path . '.role is unknown');
        }

        return [
            'props' => [
                'role' => $role,
                'label' => $this->label($props, $path . '.label'),
            ],
            'assetFileId' => null,
        ];
    }

    /**
     * Целое с умолчанием.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $key Ключ.
     * @param string $path Путь.
     * @param int $default Умолчание.
     * @param int $min Минимум.
     * @param int|null $max Максимум.
     *
     * @return int Значение.
     *
     * @throws SceneInvalidException Если значение неверно.
     */
    private function intOrDefault(array $props, string $key, string $path, int $default, int $min, ?int $max): int
    {
        if (!array_key_exists($key, $props) || $props[$key] === null) {
            return $default;
        }

        return $this->fields->intValue($props, $key, $path, $min, $max);
    }

    /**
     * Строка с умолчанием.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $key Ключ.
     * @param string $path Путь.
     * @param string $default Умолчание.
     *
     * @return string Значение.
     *
     * @throws SceneInvalidException Если значение не строка.
     */
    private function stringOrDefault(array $props, string $key, string $path, string $default): string
    {
        $value = $this->fields->optionalStringValue($props, $key, $path);

        return $value ?? $default;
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

    /**
     * Bool с умолчанием.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $key Ключ.
     * @param string $path Путь.
     * @param bool $default Умолчание.
     *
     * @return bool Значение.
     *
     * @throws SceneInvalidException Если значение не bool.
     */
    private function boolOrDefault(array $props, string $key, string $path, bool $default): bool
    {
        if (!array_key_exists($key, $props) || $props[$key] === null) {
            return $default;
        }

        return $this->fields->boolValue($props, $key, $path);
    }

    /**
     * Подпись элемента.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь.
     *
     * @return string Подпись.
     *
     * @throws SceneInvalidException Если подпись слишком длинная.
     */
    private function label(array $props, string $path): string
    {
        $label = $this->fields->optionalStringValue($props, 'label', $path) ?? '';
        if (mb_strlen($label) > 255) {
            throw new SceneInvalidException($path . ' is too long');
        }

        return $label;
    }
}
