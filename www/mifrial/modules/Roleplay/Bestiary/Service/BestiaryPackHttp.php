<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Bestiary\Dto\Action\CreateBestiaryPackInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\FindBestiaryPackPageInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\GetBestiaryPackInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\SaveBestiaryPackTreeInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\SetBestiaryPackActiveInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\UpdateBestiaryPackInput;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackQuery;
use Mifrial\Roleplay\Bestiary\Enum\BestiaryScope;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * HTTP-сценарии паков и разделов.
 */
final class BestiaryPackHttp
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard учёток.
     * @param BestiaryPacks $packs Паки.
     * @param BestiaryPackSections $sections Разделы.
     * @param BestiaryPackViewAssembler $viewAssembler Вид пака.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly BestiaryPacks $packs,
        private readonly BestiaryPackSections $sections,
        private readonly BestiaryPackViewAssembler $viewAssembler,
    ) {
    }

    /**
     * Создаёт пак.
     *
     * @param CreateBestiaryPackInput $input JSON.
     *
     * @return array<string, mixed> Пак.
     *
     * @throws ActionException Если вход или права недопустимы.
     */
    public function create(CreateBestiaryPackInput $input): array
    {
        $actor = $this->userAccess->requireActor();

        return $this->packs->create(
            $input->code,
            $input->name,
            $input->description,
            $input->icon,
            $input->scope,
            $input->sortOrder,
            $actor,
        )->toArray();
    }

    /**
     * Обновляет пак.
     *
     * @param UpdateBestiaryPackInput $input JSON.
     *
     * @return array<string, mixed> Пак.
     *
     * @throws ActionException Если вход или права недопустимы.
     */
    public function update(UpdateBestiaryPackInput $input): array
    {
        $actor = $this->userAccess->requireActor();

        return $this->packs->update(
            $input->packId,
            $input->name,
            $input->description,
            $input->icon,
            $input->sortOrder,
            $actor,
        )->toArray();
    }

    /**
     * Включает или выключает пак.
     *
     * @param SetBestiaryPackActiveInput $input JSON.
     *
     * @return array<string, mixed> Пак.
     *
     * @throws ActionException Если права недопустимы.
     */
    public function setActive(SetBestiaryPackActiveInput $input): array
    {
        $actor = $this->userAccess->requireActor();

        return $this->packs->setActive($input->packId, $input->active, $actor)->toArray();
    }

    /**
     * Полный вид пака.
     *
     * @param GetBestiaryPackInput $input JSON.
     *
     * @return array<string, mixed> Вид.
     *
     * @throws ActionException Если чтение запрещено.
     */
    public function get(GetBestiaryPackInput $input): array
    {
        $actor = $this->userAccess->requireActor();

        return $this->viewAssembler->assemble($input->packId, $actor)->toArray();
    }

    /**
     * Список паков.
     *
     * @param FindBestiaryPackPageInput $input JSON.
     *
     * @return array<string, mixed> `items` и `total`.
     *
     * @throws ActionException Если область или границы недопустимы.
     */
    public function findPage(FindBestiaryPackPageInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $scope = BestiaryScope::fromInput($input->scope);
        if ($scope === BestiaryScope::Game) {
            throw new BestiaryInvalidException('Game packs are not supported');
        }

        $limit = $input->limit->isPresent() ? (int) $input->limit->getValue() : 20;
        if ($limit < 1 || $limit > 100) {
            throw new BestiaryInvalidException('Pack page limit is out of range');
        }

        $query = new BestiaryPackQuery(
            $scope->value,
            null,
            $input->query->isPresent() ? $input->query->getValue() : null,
            $input->cursor->isPresent() ? (int) $input->cursor->getValue() : 0,
            $limit,
        );

        return [
            'items' => array_map(
                static fn ($pack): array => $pack->toArray(),
                $this->packs->findPage($query, $actor),
            ),
            'total' => $this->packs->count($query, $actor),
        ];
    }

    /**
     * Атомарная замена дерева разделов.
     *
     * @param SaveBestiaryPackTreeInput $input JSON.
     *
     * @return array<string, mixed> Разделы.
     *
     * @throws ActionException Если дерево некорректно.
     */
    public function saveTree(SaveBestiaryPackTreeInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $sections = $this->sections->replaceTree($input->packId, $input->sections, $actor);

        return [
            'sections' => array_map(static fn ($section): array => $section->toArray(), $sections),
        ];
    }
}
