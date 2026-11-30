<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GameSceneFolderRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Repository\GameSceneFolderRepository;

/**
 * Дерево папок сцен: чтение, валидация и атомарная замена.
 */
final class GameSceneFolders
{
    /**
     * Создаёт сценарий.
     *
     * @param GameSceneFolderRepository $folders Папки.
     * @param GameSceneFolderTreeValidator $validator Валидатор дерева.
     * @param GameSceneFolderNormalizer $normalizer Нормализация кодов.
     * @param ISmartTableGateway $gateway Транзакции.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneFolderRepository $folders,
        private readonly GameSceneFolderTreeValidator $validator,
        private readonly GameSceneFolderNormalizer $normalizer,
        private readonly ISmartTableGateway $gateway,
    ) {
    }

    /**
     * Папки игры.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, GameSceneFolderRecord> Папки.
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
