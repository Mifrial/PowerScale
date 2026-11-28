<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service\ElementKind;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;
use Mifrial\Roleplay\Scene\Interface\IElementPropsNormalizer;
use Mifrial\Roleplay\Scene\Interface\ISceneElementKindPolicy;

/**
 * Политика элементов локации: базовые типы авторинга сцены.
 *
 * Игровая политика расширяет набор (`deploy_zone`) и передаёт валидатору свой
 * экземпляр, поэтому `Scene` не знает игровых типов.
 */
final class LocationElementKindPolicy implements ISceneElementKindPolicy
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

    /**
     * Создаёт политику.
     *
     * @param IElementPropsNormalizer $support Опоры.
     * @param IElementPropsNormalizer $obstacle Препятствия.
     * @param IElementPropsNormalizer $opening Проёмы.
     * @param IElementPropsNormalizer $terrain Террейн.
     * @param IElementPropsNormalizer $decor Декор.
     * @param IElementPropsNormalizer $marker Маркеры.
     *
     * @return void
     */
    public function __construct(
        private readonly IElementPropsNormalizer $support,
        private readonly IElementPropsNormalizer $obstacle,
        private readonly IElementPropsNormalizer $opening,
        private readonly IElementPropsNormalizer $terrain,
        private readonly IElementPropsNormalizer $decor,
        private readonly IElementPropsNormalizer $marker,
    ) {
    }

    /**
     * Допустимые типы элементов локации.
     *
     * @return array<int, string> Типы.
     */
    public function getKinds(): array
    {
        return self::KINDS;
    }

    /**
     * Допустимые типы геометрии элемента.
     *
     * @param string $kind Тип элемента.
     *
     * @return array<int, string> Типы геометрии.
     */
    public function getShapes(string $kind): array
    {
        return self::SHAPES[$kind] ?? [];
    }

    /**
     * Нормализует свойства элемента.
     *
     * @param string $kind Тип элемента.
     * @param array<string|int, mixed> $shape Нормализованная геометрия.
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь для сообщения об ошибке.
     *
     * @return array{props: array<string, mixed>, assetFileId: int|null} Свойства и ассет.
     *
     * @throws SceneInvalidException Если тип не входит в политику.
     */
    public function normalize(string $kind, array $shape, array $props, string $path): array
    {
        $normalizer = match ($kind) {
            'support' => $this->support,
            'obstacle' => $this->obstacle,
            'opening' => $this->opening,
            'terrain' => $this->terrain,
            'decor' => $this->decor,
            'marker' => $this->marker,
            default => throw new SceneInvalidException($path . ' kind is not allowed'),
        };

        return $normalizer->normalize($props, $path, $shape);
    }
}
