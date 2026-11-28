<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Interface\Record;

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// Геттеры полей — данные, не порты DI; 11 методов читаются одной группой.

/**
 * Поле сцены в объёме, нужном представлению и копированию.
 *
 * Интерфейс общий для локации и игровой сцены: конкретные DTO не зависят
 * друг от друга, а сборщик представления читает только эти геттеры.
 */
interface ISceneBoardRecord
{
    /**
     * Идентификатор.
     *
     * @return int Id.
     */
    public function getId(): int;

    /**
     * Имя.
     *
     * @return string Имя.
     */
    public function getName(): string;

    /**
     * Порядок.
     *
     * @return int Порядок.
     */
    public function getSortOrder(): int;

    /**
     * Подложка.
     *
     * @return int|null Id файла или null.
     */
    public function getBaseFileId(): ?int;

    /**
     * Ширина подложки.
     *
     * @return int|null Пиксели или null.
     */
    public function getBaseFileWidth(): ?int;

    /**
     * Высота подложки.
     *
     * @return int|null Пиксели или null.
     */
    public function getBaseFileHeight(): ?int;

    /**
     * Логическая ширина.
     *
     * @return int Единицы сцены.
     */
    public function getBoundWidth(): int;

    /**
     * Логическая высота.
     *
     * @return int Единицы сцены.
     */
    public function getBoundHeight(): int;

    /**
     * Клетка occupancy.
     *
     * @return int Единицы сцены.
     */
    public function getOccupancyCell(): int;

    /**
     * Квант высоты.
     *
     * @return int Единицы сцены.
     */
    public function getZQuantum(): int;

    /**
     * Шаг сетки.
     *
     * @return int Единицы сцены; 0 — выключена.
     */
    public function getGridStep(): int;
}
