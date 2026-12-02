<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Value;

/**
 * Коллекции библиотеки ассетов, которыми владеет Roleplay/Map.
 */
final class MapAssetCollections
{
    /**
     * Модуль-владелец коллекций в библиотеке.
     */
    public const MODULE = 'Roleplay/Map';

    /**
     * Символы карты: поселения, деревья, камни, горы.
     */
    public const SYMBOLS = 'symbols';

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }

    /**
     * Коды и подписи коллекций карты.
     *
     * @return array<string, string> Код → подпись.
     */
    public static function getTitles(): array
    {
        return [
            self::SYMBOLS => 'Символы карт',
        ];
    }
}
