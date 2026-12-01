<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Exception\CharacterNotFoundException;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;

/**
 * Срез ревизии с кэшем на время запроса.
 *
 * Загрузка среза стоит два запроса мира и одно чтение всего справочника
 * признаков, поэтому один и тот же (spaceId, revision) в пределах запроса
 * отдаётся из памяти. Экземпляр живёт в контейнере запроса, ключ кэша не
 * переживает запрос. Срез ревизии неизменяем: правила не пишутся после
 * публикации, поэтому повторная выдача того же объекта эквивалентна повторной
 * загрузке.
 *
 * Действие, которое в одном запросе сначала коммитит ревизию, а затем строит
 * лист, обязано позвать {@see self::forget()} или {@see self::reset()}.
 */
final class CharacterRuleSliceCache implements ICharacterRuleSlices
{
    /**
     * @var array<string, CharacterRuleSlice>
     */
    private array $slices = [];

    /**
     * Создаёт кэширующий срез.
     *
     * @param ICharacterRuleSlices $source Источник срезов.
     *
     * @return void
     */
    public function __construct(private readonly ICharacterRuleSlices $source)
    {
    }

    /**
     * Срез ревизии из кэша или из источника.
     *
     * @param int $spaceId Мир.
     * @param int $revision Номер ревизии.
     *
     * @return CharacterRuleSlice Срез.
     *
     * @throws CharacterInvalidException Если мир выключен, номер или состав битые.
     * @throws CharacterNotFoundException Если мира или ревизии нет.
     */
    public function get(int $spaceId, int $revision): CharacterRuleSlice
    {
        $key = $spaceId . ':' . $revision;
        if (isset($this->slices[$key])) {
            return $this->slices[$key];
        }

        return $this->slices[$key] = $this->source->get($spaceId, $revision);
    }

    /**
     * Снимает одну пару из кэша.
     *
     * @param int $spaceId Мир.
     * @param int $revision Номер ревизии.
     *
     * @return void
     */
    public function forget(int $spaceId, int $revision): void
    {
        unset($this->slices[$spaceId . ':' . $revision]);
    }

    /**
     * Снимает все срезы из кэша.
     *
     * @return void
     */
    public function reset(): void
    {
        $this->slices = [];
    }
}
