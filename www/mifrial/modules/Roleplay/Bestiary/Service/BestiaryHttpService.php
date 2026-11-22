<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Bestiary\Dto\Action\CreateBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\FindBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\GetBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\PublishBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Dto\Action\UpdateBestiaryCreatureInput;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryListQuery;
use Mifrial\Roleplay\Bestiary\Enum\BestiaryScope;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryCreatureRepository;

/**
 * HTTP-сценарии редактора существа.
 */
final class BestiaryHttpService
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard учёток.
     * @param BestiaryEditor $editor Редактор.
     * @param IBestiaryCreatures $creatures Хранение существ.
     * @param BestiaryAccess $access Проверка прав.
     * @param BestiaryCreatureRepository $repository Выборки.
     * @param BestiaryViewAssembler $viewAssembler JSON-вид.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly BestiaryEditor $editor,
        private readonly IBestiaryCreatures $creatures,
        private readonly BestiaryAccess $access,
        private readonly BestiaryCreatureRepository $repository,
        private readonly BestiaryViewAssembler $viewAssembler,
    ) {
    }

    /**
     * Создаёт существо из расы или из другого существа.
     *
     * @param CreateBestiaryCreatureInput $input JSON.
     *
     * @return array<string, mixed> Вид существа.
     *
     * @throws ActionException Если актора нет, вход или права недопустимы.
     */
    public function create(CreateBestiaryCreatureInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $fields = $this->newFields($input, $actor);
        $sourceId = $input->sourceCreatureId->isPresent() ? $input->sourceCreatureId->getValue() : null;
        $record = $sourceId === null
            ? $this->editor->createFromRace($fields, $actor)
            : $this->editor->createFromCreature($sourceId, $fields, $actor);

        return $this->viewAssembler->assemble($record);
    }

    /**
     * Правит choices существа с CAS.
     *
     * @param UpdateBestiaryCreatureInput $input JSON.
     *
     * @return array<string, mixed> Вид существа.
     *
     * @throws ActionException Если актора нет, запись запрещена или версия устарела.
     */
    public function update(UpdateBestiaryCreatureInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $input->meta->isPresent() ? $input->meta->getValue() : null;
        $tags = $input->tags->isPresent() ? $input->tags->getValue() : null;
        $record = $this->editor->update($input->id, $input->expectedVersion, $input->choices, $meta, $actor, $tags);

        return $this->viewAssembler->assemble($record);
    }

    /**
     * Читает существо с проверкой области.
     *
     * @param GetBestiaryCreatureInput $input JSON.
     *
     * @return array<string, mixed> Вид существа.
     *
     * @throws ActionException Если чтение запрещено или строки нет.
     */
    public function get(GetBestiaryCreatureInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $gameId = $input->gameId->isPresent() ? $input->gameId->getValue() : null;
        $record = $this->creatures->getForActor($input->id, $actor->getUserId(), $gameId);

        return $this->viewAssembler->assemble($record);
    }

    /**
     * Список доступных существ с фильтром по области.
     *
     * @param FindBestiaryCreatureInput $input JSON.
     *
     * @return array<string, mixed> `items` и `total`.
     *
     * @throws ActionException Если актора нет, область или границы недопустимы.
     */
    public function findPage(FindBestiaryCreatureInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $query = $this->listQuery($input, $actor);

        return [
            'items' => $this->viewAssembler->assembleMany($this->repository->findPage($query)),
            'total' => $this->repository->count($query),
        ];
    }

    /**
     * Публикует копию в личную или общую область.
     *
     * @param PublishBestiaryCreatureInput $input JSON.
     *
     * @return array<string, mixed> Вид новой строки.
     *
     * @throws ActionException Если актора нет, цель или права недопустимы.
     */
    public function publish(PublishBestiaryCreatureInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $target = BestiaryScope::fromInput($input->targetScope);
        if ($target === BestiaryScope::Game) {
            throw new BestiaryInvalidException('Publishing to game scope is not supported');
        }

        return $this->viewAssembler->assemble($this->editor->publish($input->id, $target, $actor));
    }

    /**
     * Поля новой записи из входа.
     *
     * @param CreateBestiaryCreatureInput $input JSON.
     * @param RequestActor $actor Актор — владелец личной записи.
     *
     * @return array<string, mixed> Поля.
     *
     * @throws BestiaryInvalidException Если имя пустое.
     */
    private function newFields(CreateBestiaryCreatureInput $input, RequestActor $actor): array
    {
        $name = trim($input->name);
        if ($name === '') {
            throw new BestiaryInvalidException('Creature name is required');
        }

        if (mb_strlen($name) > 120) {
            throw new BestiaryInvalidException('Creature name is too long');
        }

        return [
            'name' => $name,
            'scope' => $input->scope,
            'ownerId' => BestiaryScope::fromInput($input->scope) === BestiaryScope::Personal
                ? $actor->getUserId()
                : null,
            'gameId' => $input->gameId->isPresent() ? $input->gameId->getValue() : null,
            'baseRaceCode' => $input->baseRaceCode->isPresent() ? $input->baseRaceCode->getValue() : null,
            'sourceCreatureId' => $input->sourceCreatureId->isPresent()
                ? $input->sourceCreatureId->getValue()
                : null,
            'choices' => $input->choices,
            'spaceId' => $input->spaceId->isPresent() ? $input->spaceId->getValue() : null,
            'revision' => $input->revision->isPresent() ? $input->revision->getValue() : null,
            'meta' => $input->meta->isPresent() ? $input->meta->getValue() : null,
            'tags' => $input->tags->isPresent() ? $input->tags->getValue() : null,
        ];
    }

    /**
     * Фильтр списка с проверкой области.
     *
     * @param FindBestiaryCreatureInput $input JSON.
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryListQuery Фильтр.
     *
     * @throws ActionException Если область или границы недопустимы.
     */
    private function listQuery(
        FindBestiaryCreatureInput $input,
        RequestActor $actor,
    ): BestiaryListQuery {
        if (!$input->scope->isPresent()) {
            throw new BestiaryInvalidException('Creature scope is required');
        }

        $scope = BestiaryScope::fromInput($input->scope->getValue());
        $gameId = $input->gameId->isPresent() ? $input->gameId->getValue() : null;
        $ownerId = $scope === BestiaryScope::Personal ? $actor->getUserId() : null;
        if ($scope === BestiaryScope::Game) {
            if ($gameId === null) {
                throw new BestiaryInvalidException('Game is required for game scope');
            }

            $this->access->assertGameReadable($gameId, $actor);
        }

        return new BestiaryListQuery(
            $scope->value,
            $ownerId,
            $scope === BestiaryScope::Game ? $gameId : null,
            $input->query->isPresent() ? $input->query->getValue() : null,
            $input->cursor->isPresent() ? (int) $input->cursor->getValue() : 0,
            $input->limit->isPresent() ? (int) $input->limit->getValue() : 20,
            $this->tagCodes($input->tags->isPresent() ? $input->tags->getValue() : []),
        );
    }

    /**
     * Нормализованные коды тегов для серверного фильтра.
     *
     * @param array<mixed> $rawTags Сырые теги.
     *
     * @return array<int, string> Коды.
     */
    private function tagCodes(array $rawTags): array
    {
        return array_column((new BestiaryCreatureTagNormalizer())->normalize($rawTags), 'code');
    }
}
