<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Interface;

/**
 * Нормализатор свойств одного типа элемента сцены.
 *
 * Политика выбирает нормализатор по `kind`, поэтому новый тип добавляется
 * отдельным классом, а не веткой в общем валидаторе.
 */
interface IElementPropsNormalizer
{
    /**
     * Нормализует свойства элемента.
     *
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь для сообщения об ошибке.
     * @param array<string|int, mixed> $shape Нормализованная геометрия.
     *
     * @return array{props: array<string, mixed>, assetFileId: int|null} Свойства и ассет.
     */
    public function normalize(array $props, string $path, array $shape): array;
}
