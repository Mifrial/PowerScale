<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Bestiary\Dto\BestiarySectionRecord;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryPackSectionRepository;

/**
 * Дерево разделов пака: валидация и атомарная замена.
 */
final class BestiaryPackSections
{
    /**
     * Создаёт сценарий.
     *
     * @param BestiaryPacks $packs Паки.
     * @param BestiaryPackAccess $access Права.
     * @param BestiaryPackSectionRepository $sections Разделы.
     * @param BestiarySectionTreeValidator $validator Валидатор дерева.
     * @param ISmartTableGateway $gateway Транзакции.
     *
     * @return void
     */
    public function __construct(
        private readonly BestiaryPacks $packs,
        private readonly BestiaryPackAccess $access,
        private readonly BestiaryPackSectionRepository $sections,
        private readonly BestiarySectionTreeValidator $validator,
        private readonly ISmartTableGateway $gateway,
    ) {
    }

    /**
     * Разделы пака.
     *
     * @param int $packId Пак.
     * @param RequestActor $actor Актор.
     *
     * @return array<int, BestiarySectionRecord> Разделы.
     */
    public function getListForPack(int $packId, RequestActor $actor): array
    {
        $this->packs->getForActor($packId, $actor);

        return $this->sections->getListByPack($packId);
    }

    /**
     * Атомарно заменяет дерево разделов.
     *
     * @param int $packId Пак.
     * @param array<mixed> $sections Узлы входа.
     * @param RequestActor $actor Актор.
     *
     * @return array<int, BestiarySectionRecord> Новое дерево.
     *
     * @throws BestiaryInvalidException Если дерево некорректно.
     */
    public function replaceTree(int $packId, array $sections, RequestActor $actor): array
    {
        $pack = $this->packs->getForActor($packId, $actor);
        $this->access->assertCanWrite($pack, $actor);
        $values = $this->validator->validate($sections);
        $now = DateTime::now();

        $this->gateway->transaction(function () use ($packId, $values, $now): void {
            $this->sections->replaceTree($packId, $values, $now);
        });

        return $this->sections->getListByPack($packId);
    }
}
