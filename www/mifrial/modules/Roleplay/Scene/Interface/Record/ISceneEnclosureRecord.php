<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Interface\Record;

/**
 * Вложение поля сцены в объёме, нужном представлению и копированию.
 */
interface ISceneEnclosureRecord
{
    /**
     * Идентификатор.
     *
     * @return int Id.
     */
    public function getId(): int;

    /**
     * Родительское поле.
     *
     * @return int Id поля.
     */
    public function getParentBoardId(): int;

    /**
     * Вложенное поле.
     *
     * @return int Id поля.
     */
    public function getChildBoardId(): int;

    /**
     * Контур.
     *
     * @return array<string|int, mixed> shape.
     */
    public function getFootprint(): array;

    /**
     * Вертикальная отметка относительно родителя.
     *
     * @return int Отметка, единицы сцены.
     */
    public function getElevation(): int;

    /**
     * Имя строения или этажа.
     *
     * @return string|null Подпись или null.
     */
    public function getLabel(): ?string;

    /**
     * Порядок.
     *
     * @return int Порядок.
     */
    public function getSortOrder(): int;
}
