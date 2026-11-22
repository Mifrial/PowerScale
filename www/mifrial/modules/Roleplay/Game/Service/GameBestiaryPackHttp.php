<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Game\Dto\Action\AttachBestiaryPackInput;
use Mifrial\Roleplay\Game\Dto\Action\DetachBestiaryPackInput;
use Mifrial\Roleplay\Game\Dto\Action\GetBestiaryPacksInput;

/**
 * HTTP-сценарии подключения паков бестиария к игре.
 */
final class GameBestiaryPackHttp
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard учёток.
     * @param GameBestiaryPacks $packs Подключения.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly GameBestiaryPacks $packs,
    ) {
    }

    /**
     * Подключает вариацию пака.
     *
     * @param AttachBestiaryPackInput $input JSON.
     *
     * @return array<string, mixed> Подключение.
     *
     * @throws ActionException Если права, доступ или ревизия недопустимы.
     */
    public function attach(AttachBestiaryPackInput $input): array
    {
        $actor = $this->userAccess->requireActor();

        return $this->packs->attach($input->gameId, $input->variationId, $actor)->toArray();
    }

    /**
     * Отключает вариацию пака.
     *
     * @param DetachBestiaryPackInput $input JSON.
     *
     * @return array<string, mixed> Пустой ответ.
     *
     * @throws ActionException Если права или доступ недопустимы.
     */
    public function detach(DetachBestiaryPackInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $this->packs->detach($input->gameId, $input->variationId, $actor);

        return [];
    }

    /**
     * Список подключённых вариаций.
     *
     * @param GetBestiaryPacksInput $input JSON.
     *
     * @return array<string, mixed> `items`.
     *
     * @throws ActionException Если актор не ведущий.
     */
    public function getPacks(GetBestiaryPacksInput $input): array
    {
        $actor = $this->userAccess->requireActor();

        return [
            'items' => array_map(
                static fn ($view): array => $view->toArray(),
                $this->packs->listForGame($input->gameId, $actor),
            ),
        ];
    }
}
