<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Interface\Record;

/**
 * Элемент сцены в объёме, нужном представлению и копированию.
 */
interface ISceneElementRecord
{
    /**
     * Идентификатор.
     *
     * @return int Id.
     */
    public function getId(): int;

    /**
     * Поле.
     *
     * @return int Id поля.
     */
    public function getBoardId(): int;

    /**
     * Тип.
     *
     * @return string kind.
     */
    public function getKind(): string;

    /**
     * Геометрия.
     *
     * @return array<string|int, mixed> shape.
     */
    public function getShape(): array;

    /**
     * Свойства.
     *
     * @return array<string|int, mixed> props.
     */
    public function getProps(): array;

    /**
     * Порядок.
     *
     * @return int Порядок.
     */
    public function getSortOrder(): int;

    /**
     * Целевое поле.
     *
     * @return int|null Id поля или null.
     */
    public function getTargetBoardId(): ?int;

    /**
     * Ассет.
     *
     * @return int|null Id файла или null.
     */
    public function getAssetFileId(): ?int;
}
