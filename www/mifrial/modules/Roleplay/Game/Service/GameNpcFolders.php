<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GameNpcFolderRecord;
use Mifrial\Roleplay\Game\Dto\GameNpcFolderValues;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Repository\GameNpcFolderRepository;

/**
 * Дерево папок NPC: чтение, валидация и атомарная замена.
 */
final class GameNpcFolders
{
    /**
     * Код корневой папки для существ, материализованных из бестиария.
     */
    public const EXTRAS_CODE = 'statisty';

    /**
     * Название корневой папки для существ, материализованных из бестиария.
     */
    public const EXTRAS_NAME = 'Статисты';

    /**
     * Создаёт сценарий.
     *
     * @param GameNpcFolderRepository $folders Папки.
     * @param GameNpcFolderTreeValidator $validator Валидатор дерева.
     * @param GameNpcFolderNormalizer $normalizer Нормализация кодов.
     * @param ISmartTableGateway $gateway Транзакции.
     *
     * @return void
     */
    public function __construct(
        private readonly GameNpcFolderRepository $folders,
        private readonly GameNpcFolderTreeValidator $validator,
        private readonly GameNpcFolderNormalizer $normalizer,
        private readonly ISmartTableGateway $gateway,
    ) {
    }

    /**
     * Папки игры.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, GameNpcFolderRecord> Папки.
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

    /**
     * Возвращает код папки «Статисты», создавая её в корне при отсутствии.
     *
     * @param int $gameId Игра.
     *
     * @return string Код папки.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public function ensureExtrasFolder(int $gameId): string
    {
        $folders = $this->getList($gameId);
        foreach ($folders as $folder) {
            if ($folder->getCode() === self::EXTRAS_CODE) {
                return self::EXTRAS_CODE;
            }
        }

        $sortOrder = array_reduce(
            $folders,
            static fn (int $max, GameNpcFolderRecord $folder): int => max($max, $folder->getSortOrder() + 1),
            0,
        );
        $values = new GameNpcFolderValues(self::EXTRAS_CODE, self::EXTRAS_NAME, '', '', $sortOrder, '');
        $this->gateway->transaction(fn (): bool => $this->folders->addIfAbsent($gameId, $values));

        return self::EXTRAS_CODE;
    }
}
