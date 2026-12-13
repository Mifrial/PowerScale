<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Value;

/**
 * Коллекции библиотеки ассетов, которыми владеет Roleplay/Standee.
 */
final class StandeeAssetCollections
{
    /**
     * Модуль-владелец коллекций в библиотеке.
     */
    public const MODULE = 'Roleplay/Standee';

    /**
     * Кадры моделек.
     */
    public const FRAMES = 'frames';

    /**
     * Подпись коллекции кадров.
     */
    public const FRAMES_TITLE = 'Кадры моделек';

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
