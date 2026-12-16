<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Service;

use Mifrial\Cards\Card\Constant\CardPermissionKeys;
use Mifrial\Cards\CardRules\Dto\Action\AdminListCardGuideSectionsInput;
use Mifrial\Cards\CardRules\Dto\Action\CreateCardGuideSectionInput;
use Mifrial\Cards\CardRules\Dto\Action\GetCardGuideSectionInput;
use Mifrial\Cards\CardRules\Dto\Action\ReorderCardGuideSectionsInput;
use Mifrial\Cards\CardRules\Dto\Action\SetCardGuideSectionActiveInput;
use Mifrial\Cards\CardRules\Dto\Action\UpdateCardGuideSectionInput;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionNew;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionPatch;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionRecord;
use Mifrial\Cards\CardRules\Interface\Service\ICardGuideAdmin;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * HTTP-сценарии админского редактора разделов правил игр.
 */
final class CardGuideAdminHttpService
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard прав.
     * @param ICardGuideAdmin $cardGuideAdmin Админский порт.
     * @param CardGuideViewAssembler $viewAssembler Сборка JSON.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly ICardGuideAdmin $cardGuideAdmin,
        private readonly CardGuideViewAssembler $viewAssembler,
    ) {
    }

    /**
     * Возвращает все разделы системы, включая выключенные.
     *
     * @param AdminListCardGuideSectionsInput $input JSON.
     *
     * @return array<int, array<string, mixed>> JSON-список.
     */
    public function getSections(AdminListCardGuideSectionsInput $input): array
    {
        $this->userAccess->requireKey(CardPermissionKeys::RULES_MANAGE);
        $views = [];
        foreach ($this->cardGuideAdmin->getSections($input->ruleset) as $record) {
            $views[] = $this->viewAssembler->assemble($record);
        }

        return $views;
    }

    /**
     * Возвращает один раздел.
     *
     * @param GetCardGuideSectionInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function get(GetCardGuideSectionInput $input): array
    {
        $this->userAccess->requireKey(CardPermissionKeys::RULES_MANAGE);

        return $this->assemble($this->cardGuideAdmin->getSection($input->id));
    }

    /**
     * Создаёт раздел.
     *
     * @param CreateCardGuideSectionInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function create(CreateCardGuideSectionInput $input): array
    {
        $this->userAccess->requireKey(CardPermissionKeys::RULES_MANAGE);
        $new = CardGuideSectionNew::fromNormalized([
            'ruleset' => $input->ruleset,
            'title' => $input->title,
            'html' => $input->html,
        ]);

        return $this->assemble($this->cardGuideAdmin->createSection($new));
    }

    /**
     * Обновляет раздел.
     *
     * @param UpdateCardGuideSectionInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function update(UpdateCardGuideSectionInput $input): array
    {
        $this->userAccess->requireKey(CardPermissionKeys::RULES_MANAGE);
        $patch = CardGuideSectionPatch::fromNormalized([
            'title' => $input->title,
            'html' => $input->html,
        ]);

        return $this->assemble($this->cardGuideAdmin->updateSection($input->id, $patch));
    }

    /**
     * Меняет активность раздела.
     *
     * @param SetCardGuideSectionActiveInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function setActive(SetCardGuideSectionActiveInput $input): array
    {
        $this->userAccess->requireKey(CardPermissionKeys::RULES_MANAGE);

        return $this->assemble($this->cardGuideAdmin->setSectionActive($input->id, $input->active));
    }

    /**
     * Переставляет разделы системы.
     *
     * @param ReorderCardGuideSectionsInput $input JSON.
     *
     * @return null Успех.
     */
    public function reorder(ReorderCardGuideSectionsInput $input): null
    {
        $this->userAccess->requireKey(CardPermissionKeys::RULES_MANAGE);
        $this->cardGuideAdmin->reorderSections($input->ruleset, $input->ids);

        return null;
    }

    /**
     * Собирает JSON раздела.
     *
     * @param CardGuideSectionRecord $record Запись.
     *
     * @return array<string, mixed> JSON.
     */
    private function assemble(CardGuideSectionRecord $record): array
    {
        return $this->viewAssembler->assemble($record);
    }
}
