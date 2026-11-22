<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Bestiary\Dto\Action\CreateBestiaryPackVariationInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\MoveBestiaryPackCreatureInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\RemoveBestiaryPackCreatureInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\SetBestiaryPackCreatureInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\SetBestiaryPackVariationActiveInput;

/**
 * HTTP-сценарии вариаций паков и вхождений существ.
 */
final class BestiaryPackVariationHttp
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard учёток.
     * @param BestiaryPackVariations $variations Вариации.
     * @param BestiaryPackVariationCreator $creator Создание вариаций.
     * @param BestiaryPackMembers $members Вхождения.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly BestiaryPackVariations $variations,
        private readonly BestiaryPackVariationCreator $creator,
        private readonly BestiaryPackMembers $members,
    ) {
    }

    /**
     * Создаёт вариацию, пустую или с переносом существ.
     *
     * @param CreateBestiaryPackVariationInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws ActionException Если вход, правила или права недопустимы.
     */
    public function createVariation(CreateBestiaryPackVariationInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $source = $input->sourceVariationId->isPresent() ? $input->sourceVariationId->getValue() : null;

        return $this->creator->create(
            $input->packId,
            $source,
            $input->spaceId,
            $input->revision,
            $actor,
        )->toArray();
    }

    /**
     * Включает или выключает вариацию.
     *
     * @param SetBestiaryPackVariationActiveInput $input JSON.
     *
     * @return array<string, mixed> Вариация.
     *
     * @throws ActionException Если права недопустимы.
     */
    public function setVariationActive(SetBestiaryPackVariationActiveInput $input): array
    {
        $actor = $this->userAccess->requireActor();

        return $this->variations->setActive($input->variationId, $input->active, $actor)->toArray();
    }

    /**
     * Добавляет существо в вариацию.
     *
     * @param SetBestiaryPackCreatureInput $input JSON.
     *
     * @return array<string, mixed> Вхождение.
     *
     * @throws ActionException Если ревизия, раздел или права недопустимы.
     */
    public function setCreature(SetBestiaryPackCreatureInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $sectionCode = $input->sectionCode->isPresent() ? $input->sectionCode->getValue() : null;

        return $this->members->add(
            $input->variationId,
            $input->creatureId,
            $sectionCode,
            $input->sortOrder,
            $actor,
        )->toArray();
    }

    /**
     * Переносит существующее вхождение в другой раздел.
     *
     * @param MoveBestiaryPackCreatureInput $input JSON.
     *
     * @return array<string, mixed> Вхождение.
     *
     * @throws ActionException Если раздел, активность или права недопустимы.
     */
    public function moveCreature(MoveBestiaryPackCreatureInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $sectionCode = $input->sectionCode->isPresent() ? $input->sectionCode->getValue() : null;

        return $this->members->move(
            $input->variationId,
            $input->creatureId,
            $sectionCode,
            $actor,
        )->toArray();
    }

    /**
     * Убирает существо из вариации.
     *
     * @param RemoveBestiaryPackCreatureInput $input JSON.
     *
     * @return array<string, mixed> Пустой ответ.
     *
     * @throws ActionException Если права недопустимы.
     */
    public function removeCreature(RemoveBestiaryPackCreatureInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $this->members->remove($input->variationId, $input->creatureId, $actor);

        return [];
    }
}
