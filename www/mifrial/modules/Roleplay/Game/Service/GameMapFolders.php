<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GameMapFolderRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Repository\GameMapFolderRepository;

/**
 * Дерево папок набора карт: чтение, валидация и атомарная замена.
 */
final class GameMapFolders
{
    /**
     * Создаёт сценарий.
     *
     * @param GameMapFolderRepository $folders Папки.
     * @param GameMapFolderTreeValidator $validator Валидатор дерева.
     * @param GameMapFolderNormalizer $normalizer Нормализация кодов.
     * @param ISmartTableGateway $gateway Транзакции.
     *
     * @return void
     */
    public function __construct(
        private readonly GameMapFolderRepository $folders,
        private readonly GameMapFolderTreeValidator $validator,
        private readonly GameMapFolderNormalizer $normalizer,
        private readonly ISmartTableGateway $gateway,
    ) {
    }

    /**
     * Папки игры.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, GameMapFolderRecord> Папки.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public function getList(int $gameId): array
    {
        return $this->folders->getListByGame($gameId);
    }

    /**
     * Атомарно заменяет дерево папок.
     *
     * @param int $gameId Игра.
     * @param array<mixed> $rawFolders Узлы входа.
     *
     * @return void
     *
     * @throws ActionException INVALID_PARAMS, если дерево некорректно.
     * @throws GameInvalidException Если поле/batch недопустимо.
     */
    public function save(int $gameId, array $rawFolders): void
    {
        $values = $this->validator->validate($rawFolders);
        $this->gateway->transaction(function () use ($gameId, $values): void {
            $this->folders->replaceTree($gameId, $values);
        });
    }

    /**
     * Нормализует код папки и проверяет его существование ('', корень, допустим).
     *
     * @param int $gameId Игра.
     * @param string $rawCode Код из входа.
     *
     * @return string Нормализованный код.
     *
     * @throws ActionException INVALID_PARAMS, если код неизвестен.
     * @throws GameInvalidException Если строка битая.
     */
    public function assertCode(int $gameId, string $rawCode): string
    {
        if ($rawCode === '') {
            return '';
        }

        $code = $this->normalizer->normalizeCode($rawCode);
        $this->folders->assertCodes($gameId, [$code]);

        return $code;
    }
}
