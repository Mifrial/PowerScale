<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Interface\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Scene\Dto\SceneDetail;

/**
 * Чтение полного снимка локации для других модулей.
 */
interface ISceneDetails
{
    /**
     * Загружает локацию с проверкой доступа.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Локация.
     *
     * @return SceneDetail Снимок.
     */
    public function load(RequestActor $actor, int $sceneId): SceneDetail;
}
