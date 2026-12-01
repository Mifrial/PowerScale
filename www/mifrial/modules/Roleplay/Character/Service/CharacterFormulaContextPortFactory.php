<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service;

use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Roleplay\Character\Interface\Container\ICharacterContainer;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterFormulaContexts;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;

/**
 * Сборка контекста формулы из локатора.
 */
final class CharacterFormulaContextPortFactory
{
    /**
     * Создаёт порт.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return ICharacterFormulaContexts Порт.
     *
     * @throws KernelException Если нет фасада персонажа или среза.
     */
    public function create(IServiceLocator $serviceLocator): ICharacterFormulaContexts
    {
        return new CharacterFormulaContexts(
            (new CharacterPortFactory())->create($serviceLocator),
            $this->ruleSlices($serviceLocator),
            (new CharacterSheetPortFactory())->create($serviceLocator),
        );
    }

    /**
     * Срез правил: общий порт модуля, чтобы кэш на запрос был один.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICharacterRuleSlices Порт.
     *
     * @throws KernelException Если тип чужой.
     */
    private function ruleSlices(IServiceLocator $serviceLocator): ICharacterRuleSlices
    {
        $ruleSlices = $serviceLocator->get(ICharacterContainer::class)->get(ICharacterRuleSlices::class);
        if (!$ruleSlices instanceof ICharacterRuleSlices) {
            throw new KernelException('PORT_TYPE', 'Character requires ICharacterRuleSlices');
        }

        return $ruleSlices;
    }
}
