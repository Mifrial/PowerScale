<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Service;

use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\Theme\Interface\Container\IThemeContainer;
use Mifrial\Core\Theme\Interface\Service\IThemes;
use Mifrial\Core\Theme\Repository\ThemePageRepository;
use Mifrial\Core\Theme\Repository\ThemePreferenceRepository;
use Mifrial\Core\Theme\Repository\ThemeRepository;
use Mifrial\Core\Theme\Table\UserThemePageTable;
use Mifrial\Core\Theme\Table\UserThemePreferenceTable;
use Mifrial\Core\Theme\Table\UserThemeTable;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * Сборка фасада и HTTP-сценария тем из портов.
 */
final class ThemePortFactory
{
    /**
     * Создаёт фасад тем.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return IThemes Фасад.
     *
     * @throws KernelException Если нет шлюза таблиц.
     */
    public function create(IServiceLocator $serviceLocator): IThemes
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new Themes(
            $gateway,
            new ThemeRepository($gateway->open(UserThemeTable::class)->records()),
            new ThemePreferenceRepository($gateway->open(UserThemePreferenceTable::class)->records()),
            new ThemePageRepository($gateway->open(UserThemePageTable::class)->records()),
        );
    }

    /**
     * Создаёт HTTP-сценарий тем.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ThemeHttpService Сценарий.
     *
     * @throws KernelException Если порт неверного типа.
     */
    public function createHttp(IServiceLocator $serviceLocator): ThemeHttpService
    {
        return new ThemeHttpService(
            $this->userAccess($serviceLocator),
            $this->themes($serviceLocator),
            new ThemeViewAssembler(),
        );
    }

    /**
     * HTTP-сценарий из контейнера Theme.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ThemeHttpService Сценарий.
     *
     * @throws KernelException Если тип неверен.
     */
    public function fromContainer(IServiceLocator $serviceLocator): ThemeHttpService
    {
        $themeContainer = $serviceLocator->get(IThemeContainer::class);
        $themeHttpService = $themeContainer->get(ThemeHttpService::class);
        if (!$themeHttpService instanceof ThemeHttpService) {
            throw new KernelException('PORT_TYPE', 'Theme HTTP service has a wrong type');
        }

        return $themeHttpService;
    }

    /**
     * Фасад из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IThemes Фасад.
     *
     * @throws KernelException Если тип чужой.
     */
    private function themes(IServiceLocator $serviceLocator): IThemes
    {
        $themes = $serviceLocator->get(IThemeContainer::class)->get(IThemes::class);
        if (!$themes instanceof IThemes) {
            throw new KernelException('PORT_TYPE', 'Theme HTTP requires IThemes');
        }

        return $themes;
    }

    /**
     * Guard учёток.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IUserAccess Guard.
     *
     * @throws KernelException Если тип чужой.
     */
    private function userAccess(IServiceLocator $serviceLocator): IUserAccess
    {
        $userAccess = $serviceLocator->get(IUserContainer::class)->get(IUserAccess::class);
        if (!$userAccess instanceof IUserAccess) {
            throw new KernelException('PORT_TYPE', 'Theme HTTP requires IUserAccess');
        }

        return $userAccess;
    }

    /**
     * Шлюз таблиц через контейнер SmartTable.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ISmartTableGateway Шлюз.
     *
     * @throws KernelException Если тип порта чужой.
     */
    private function smartTableGateway(IServiceLocator $serviceLocator): ISmartTableGateway
    {
        $gateway = $serviceLocator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$gateway instanceof ISmartTableGateway) {
            throw new KernelException('PORT_TYPE', 'Theme requires ISmartTableGateway');
        }

        return $gateway;
    }
}
