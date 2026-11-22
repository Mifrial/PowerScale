<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackVariationRecord;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryDeniedException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryNotFoundException;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryPackRepository;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryPackVariationRepository;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;
use Throwable;

/**
 * Чтение вариаций паков и деактивация.
 */
final class BestiaryPackVariations
{
    /**
     * Создаёт сценарий.
     *
     * @param BestiaryPackVariationRepository $variations Вариации.
     * @param BestiaryPackRepository $packs Паки.
     * @param BestiaryPackAccess $access Права.
     * @param IRuleSpaces $ruleSpaces Порт пространств правил.
     *
     * @return void
     */
    public function __construct(
        private readonly BestiaryPackVariationRepository $variations,
        private readonly BestiaryPackRepository $packs,
        private readonly BestiaryPackAccess $access,
        private readonly IRuleSpaces $ruleSpaces,
    ) {
    }

    /**
     * Вариация с контекстом пака для актора или null.
     *
     * @param int $variationId Вариация.
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryPackVariationRecord|null Запись или null.
     */
    public function findForActor(int $variationId, RequestActor $actor): ?BestiaryPackVariationRecord
    {
        try {
            $variation = $this->variations->getById($variationId);
            $pack = $this->packs->getById($variation->getPackId());
            $this->access->assertCanRead($pack, $actor);
        } catch (BestiaryNotFoundException | BestiaryDeniedException) {
            return null;
        }

        return $this->withSpaceName($variation->withPackContext($pack, $this->access->canWrite($pack, $actor)));
    }

    /**
     * Вариация с контекстом пака для актора.
     *
     * @param int $variationId Вариация.
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryPackVariationRecord Запись.
     *
     * @throws BestiaryNotFoundException Если вариация недоступна.
     */
    public function getForActor(int $variationId, RequestActor $actor): BestiaryPackVariationRecord
    {
        $variation = $this->findForActor($variationId, $actor);
        if ($variation === null) {
            throw new BestiaryNotFoundException('Variation was not found');
        }

        return $variation;
    }

    /**
     * Вариации пака с контекстом.
     *
     * @param int $packId Пак.
     * @param RequestActor $actor Актор.
     *
     * @return array<int, BestiaryPackVariationRecord> Вариации.
     */
    public function getListForPack(int $packId, RequestActor $actor): array
    {
        $pack = $this->packs->getById($packId);
        $this->access->assertCanRead($pack, $actor);
        $canWrite = $this->access->canWrite($pack, $actor);

        return array_map(
            fn ($variation): BestiaryPackVariationRecord => $this->withSpaceName(
                $variation->withPackContext($pack, $canWrite),
            ),
            $this->variations->getListByPack($packId),
        );
    }

    /**
     * Вариация по id без проверки прав (для внутренних сценариев).
     *
     * @param int $variationId Вариация.
     *
     * @return BestiaryPackVariationRecord Вариация.
     */
    public function getById(int $variationId): BestiaryPackVariationRecord
    {
        return $this->variations->getById($variationId);
    }

    /**
     * Вставляет вариацию без проверки прав (внутри транзакции создания).
     *
     * @param int $packId Пак.
     * @param int $spaceId Мир.
     * @param string $spaceCode Код мира.
     * @param int $revision Ревизия.
     * @param int|null $sourceVariationId Источник.
     *
     * @return BestiaryPackVariationRecord Вариация.
     */
    public function addRaw(
        int $packId,
        int $spaceId,
        string $spaceCode,
        int $revision,
        ?int $sourceVariationId,
    ): BestiaryPackVariationRecord {
        return $this->variations->add($packId, $spaceId, $spaceCode, $revision, $sourceVariationId);
    }

    /**
     * Поиск вариации пака по паре мир/ревизия.
     *
     * @param int $packId Пак.
     * @param int $spaceId Мир.
     * @param int $revision Ревизия.
     *
     * @return BestiaryPackVariationRecord|null Вариация или null.
     */
    public function findForPair(int $packId, int $spaceId, int $revision): ?BestiaryPackVariationRecord
    {
        return $this->variations->findForPair($packId, $spaceId, $revision);
    }

    /**
     * Включает или выключает вариацию.
     *
     * @param int $variationId Вариация.
     * @param bool $active Активность.
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryPackVariationRecord Вариация.
     */
    public function setActive(int $variationId, bool $active, RequestActor $actor): BestiaryPackVariationRecord
    {
        $variation = $this->variations->getById($variationId);
        $pack = $this->packs->getById($variation->getPackId());
        $this->access->assertCanWrite($pack, $actor);
        $updated = $this->variations->setActive($variationId, $active);

        return $this->withSpaceName($updated->withPackContext($pack, true));
    }

    /**
     * Добавляет к вариации живое имя мира из публичного порта RuleSpace.
     *
     * @param BestiaryPackVariationRecord $variation Вариация.
     *
     * @return BestiaryPackVariationRecord Вариация с именем.
     */
    public function withSpaceName(BestiaryPackVariationRecord $variation): BestiaryPackVariationRecord
    {
        try {
            return $variation->withSpaceName($this->ruleSpaces->get($variation->getSpaceId())->getName());
        } catch (Throwable) {
            return $variation->withSpaceName($variation->getSpaceCode());
        }
    }
}
