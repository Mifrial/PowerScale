<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Interface;

/**
 * Политика допустимых типов элементов сцены.
 *
 * Локация и игровая сцена используют разные политики: игровая добавляет
 * `deploy_zone`, не меняя валидатор и общий редактор.
 */
interface ISceneElementKindPolicy
{
    /**
     * Допустимые типы элементов.
     *
     * @return array<int, string> Типы.
     */
    public function getKinds(): array;

    /**
     * Допустимые типы геометрии для элемента.
     *
     * @param string $kind Тип элемента.
     *
     * @return array<int, string> Типы геометрии.
     */
    public function getShapes(string $kind): array;

    /**
     * Нормализует свойства элемента.
     *
     * @param string $kind Тип элемента.
     * @param array<string|int, mixed> $shape Нормализованная геометрия.
     * @param array<string|int, mixed> $props Свойства.
     * @param string $path Путь для сообщения об ошибке.
     *
     * @return array{props: array<string, mixed>, assetFileId: int|null} Свойства и ассет.
     */
    public function normalize(string $kind, array $shape, array $props, string $path): array;
}
