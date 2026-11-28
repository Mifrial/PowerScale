<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service\ElementKind;

use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;
use Mifrial\Roleplay\Scene\Interface\IElementPropsNormalizer;
use Mifrial\Roleplay\Scene\Interface\ISceneElementKindPolicy;

/**
 * Политика элементов игровой сцены: всё локационное плюс зоны развёртывания.
 *
 * `deploy_zone` знает только Game; политика локации остаётся без него, поэтому
 * Game оборачивает её, а не копирует нормализаторы базовых kind’ов.
 */
final class GameElementKindPolicy implements ISceneElementKindPolicy
{
    /**
     * Типы, которые добавляет игра.
     */
    private const KINDS = ['deploy_zone'];

    /**
     * Геометрия игровых типов.
     *
     * @var array<string, array<int, string>>
     */
    private const SHAPES = [
        'deploy_zone' => ['polygon', 'rect'],
    ];

    /**
     * Создаёт политику.
     *
     * @param ISceneElementKindPolicy $base Политика локации.
     * @param IElementPropsNormalizer $deployZone Зоны развёртывания.
     *
     * @return void
     */
    public function __construct(
        private readonly ISceneElementKindPolicy $base,
        private readonly IElementPropsNormalizer $deployZone,
    ) {
    }

    /**
     * Допустимые типы элементов игровой сцены.
     *
     * @return array<int, string> Типы.
     */
    public function getKinds(): array
    {
        return array_merge($this->base->getKinds(), self::KINDS);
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
        return self::SHAPES[$kind] ?? $this->base->getShapes($kind);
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
        if ($kind === 'deploy_zone') {
            return $this->deployZone->normalize($props, $path, $shape);
        }

        return $this->base->normalize($kind, $shape, $props, $path);
    }
}
