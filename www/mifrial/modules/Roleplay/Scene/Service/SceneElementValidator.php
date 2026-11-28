<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;
use Mifrial\Roleplay\Scene\Interface\ISceneElementKindPolicy;

/**
 * Проверка геометрии элементов поля и ссылок между полями.
 *
 * Допустимые типы, их геометрия и свойства задаёт политика; валидатор отвечает
 * за границы поля, идентификаторы и целевую доску.
 */
final class SceneElementValidator
{
    /**
     * Создаёт валидатор.
     *
     * @param SceneSaveFields $fields Скалярные поля.
     * @param SceneBoardBounds $bounds Границы полей.
     * @param ISceneElementKindPolicy $policy Политика типов элементов.
     * @param SceneElementShapeValues $shapes Геометрические значения.
     *
     * @return void
     */
    public function __construct(
        private readonly SceneSaveFields $fields,
        private readonly SceneBoardBounds $bounds,
        private readonly ISceneElementKindPolicy $policy,
        private readonly SceneElementShapeValues $shapes,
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
        $boardId = $this->elementBoardId($row, $path, $boundsById);
        $kind = $this->elementKind($row, $path);

        $shape = $this->validateShape(
            $this->fields->arrayValue($row, 'shape', $path . '.shape'),
            $boundsById[$boardId],
            $path . '.shape',
            $this->policy->getShapes($kind),
        );
        $props = $this->policy->normalize(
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
     * Поле элемента.
     *
     * @param array<string|int, mixed> $row Строка.
     * @param string $path Путь.
     * @param array<int, array{width: int, height: int}> $boundsById Границы полей.
     *
     * @return int Id поля.
     *
     * @throws SceneInvalidException Если поле неизвестно.
     */
    private function elementBoardId(array $row, string $path, array $boundsById): int
    {
        $boardId = $this->fields->identifier($row, 'boardId', $path . '.boardId');
        if (!isset($boundsById[$boardId])) {
            throw new SceneInvalidException($path . '.boardId is unknown');
        }

        return $boardId;
    }

    /**
     * Тип элемента по политике.
     *
     * @param array<string|int, mixed> $row Строка.
     * @param string $path Путь.
     *
     * @return string Тип.
     *
     * @throws SceneInvalidException Если тип не входит в политику.
     */
    private function elementKind(array $row, string $path): string
    {
        $kind = $this->fields->stringValue($row, 'kind', $path . '.kind');
        if (!in_array($kind, $this->policy->getKinds(), true)) {
            throw new SceneInvalidException($path . '.kind is unknown');
        }

        return $kind;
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
        $points = $this->shapes->normalizePoints($shape, $path, 2, $bounds);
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
        $points = $this->shapes->normalizePoints($shape, $path, 3, $bounds);
        $handles = $this->shapes->normalizeHandles($shape, $path, count($points));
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
        $points = $this->shapes->normalizePoints($shape, $path, 2, $bounds);
        $widths = $this->widths($shape, $path, count($points));
        $handles = $this->shapes->normalizeHandles($shape, $path, count($points));
        $normalized = ['type' => 'path', 'points' => $points, 'widths' => $widths];
        if ($handles !== null) {
            $normalized['handles'] = $handles;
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
            $value = $this->shapes->getCoordinate($width, $path . '.widths[' . $index . ']');
            if ($value < 1 || $value > 100000) {
                throw new SceneInvalidException($path . '.widths[' . $index . '] is invalid');
            }

            $normalized[] = $value;
        }

        return $normalized;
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
}
