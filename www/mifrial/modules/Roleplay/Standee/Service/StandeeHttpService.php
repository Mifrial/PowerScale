<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Service;

use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Standee\Dto\Action\CreateStandeeInput;
use Mifrial\Roleplay\Standee\Dto\Action\FindStandeePageInput;
use Mifrial\Roleplay\Standee\Dto\Action\GetStandeeInput;
use Mifrial\Roleplay\Standee\Dto\Action\ReplaceStandeeFrameInput;
use Mifrial\Roleplay\Standee\Dto\Action\SetStandeeFrameInput;
use Mifrial\Roleplay\Standee\Dto\Action\SetStandeeListedInput;
use Mifrial\Roleplay\Standee\Dto\Action\UpdateStandeeInput;

/**
 * HTTP-сценарии наборов моделек.
 */
final class StandeeHttpService
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard.
     * @param StandeeCatalog $catalog Чтение.
     * @param StandeeAdmin $admin Запись.
     * @param StandeeFrameValidator $validator Проверки входа.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly StandeeCatalog $catalog,
        private readonly StandeeAdmin $admin,
        private readonly StandeeFrameValidator $validator,
    ) {
    }

    /**
     * Активные наборы для выбора и сцены.
     *
     * @return array<int, array<string, mixed>> Наборы.
     */
    public function list(): array
    {
        $this->userAccess->requireActor();

        return $this->catalog->list();
    }

    /**
     * Страница наборов для админки.
     *
     * @param FindStandeePageInput $input JSON.
     *
     * @return array<string, mixed> Страница.
     */
    public function findPage(FindStandeePageInput $input): array
    {
        $this->userAccess->requireKey(StandeePermissionKeys::VIEW);
        $this->validator->assertPage($input->limit, $input->offset);

        return $this->catalog->findPage(
            $this->validator->search($input->q->isPresent() ? $input->q->getValue() : null),
            $input->isActive->isPresent() ? $input->isActive->getValue() : null,
            $input->isListed->isPresent() ? $input->isListed->getValue() : null,
            $input->limit,
            $input->offset,
        );
    }

    /**
     * Набор для админки.
     *
     * @param GetStandeeInput $input JSON.
     *
     * @return array<string, mixed> Набор.
     */
    public function get(GetStandeeInput $input): array
    {
        $this->userAccess->requireKey(StandeePermissionKeys::VIEW);

        return $this->catalog->get($input->id);
    }

    /**
     * Создаёт набор.
     *
     * @param CreateStandeeInput $input JSON.
     *
     * @return array<string, mixed> Набор.
     */
    public function create(CreateStandeeInput $input): array
    {
        $actor = $this->userAccess->requireKey(StandeePermissionKeys::CREATE);
        $packId = $this->admin->create($input->code, $input->title, $actor->getUserId());

        return $this->catalog->get($packId);
    }

    /**
     * Меняет набор.
     *
     * @param UpdateStandeeInput $input JSON.
     *
     * @return array<string, mixed> Набор.
     */
    public function update(UpdateStandeeInput $input): array
    {
        $actor = $this->userAccess->requireKey(StandeePermissionKeys::EDIT);
        $this->admin->update($input->id, $this->updatePatch($input), $actor->getUserId());

        return $this->catalog->get($input->id);
    }

    /**
     * Привязывает готовый ассет кадра.
     *
     * @param SetStandeeFrameInput $input JSON.
     *
     * @return array<string, mixed> Набор.
     */
    public function setFrame(SetStandeeFrameInput $input): array
    {
        $actor = $this->userAccess->requireKey(StandeePermissionKeys::EDIT);
        $this->admin->setFrame(
            $input->packId,
            $input->view,
            $input->assetId,
            $input->offsetX,
            $input->offsetY,
            $input->scale,
            $input->meta,
            $actor->getUserId(),
        );

        return $this->catalog->get($input->packId);
    }

    /**
     * Создаёт или заменяет файл кадра.
     *
     * @param ReplaceStandeeFrameInput $input JSON.
     *
     * @return array<string, mixed> Набор.
     */
    public function replaceFrame(ReplaceStandeeFrameInput $input): array
    {
        $actor = $this->userAccess->requireKey(StandeePermissionKeys::EDIT);
        $this->admin->replaceFrame(
            $input->packId,
            $input->view,
            $input->filePublicId,
            $input->offsetX,
            $input->offsetY,
            $input->scale,
            $input->meta,
            $actor->getUserId(),
        );

        return $this->catalog->get($input->packId);
    }

    /**
     * Снимает или возвращает набор в выбор.
     *
     * @param SetStandeeListedInput $input JSON.
     *
     * @return array<string, mixed> Набор.
     */
    public function setListed(SetStandeeListedInput $input): array
    {
        $actor = $this->userAccess->requireKey(StandeePermissionKeys::EDIT);
        $this->admin->setListed($input->packId, $input->listed, $actor->getUserId());

        return $this->catalog->get($input->packId);
    }

    /**
     * Отключает набор.
     *
     * @param int $packId Набор.
     *
     * @return null Успех.
     */
    public function disable(int $packId): null
    {
        $actor = $this->userAccess->requireKey(StandeePermissionKeys::DISABLE);
        $this->admin->disable($packId, $actor->getUserId());

        return null;
    }

    /**
     * Собирает патч обновления.
     *
     * @param UpdateStandeeInput $input JSON.
     *
     * @return array<string, mixed> Патч.
     */
    private function updatePatch(UpdateStandeeInput $input): array
    {
        $patch = [];
        $fields = [
            'title' => $input->title,
            'sortOrder' => $input->sortOrder,
            'isActive' => $input->isActive,
            'isListed' => $input->isListed,
            'canvasWidth' => $input->canvasWidth,
            'canvasHeight' => $input->canvasHeight,
            'anchorX' => $input->anchorX,
            'anchorY' => $input->anchorY,
            'designHeight' => $input->designHeight,
            'offsetX' => $input->offsetX,
            'offsetY' => $input->offsetY,
            'scale' => $input->scale,
        ];
        foreach ($fields as $key => $field) {
            if ($field->isPresent()) {
                $patch[$key] = $field->getValue();
            }
        }

        return $patch;
    }
}
