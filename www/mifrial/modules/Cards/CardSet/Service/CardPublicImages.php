<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Service;

use Mifrial\Cards\Card\Enum\CardFieldType;
use Mifrial\Cards\Card\Enum\CardForm;
use Mifrial\Cards\Card\Exception\CardException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Cards\CardSet\Interface\Service\ICardPublicImages;
use Mifrial\Cards\CardSet\Repository\CardDefinitionRepository;
use Mifrial\Cards\CardSet\Repository\CardSetRepository;
use Mifrial\Core\File\Interface\Service\IFilePublicBytes;

/**
 * Публичная отдача картинок только привязанных к активным публичным картам.
 */
final class CardPublicImages implements ICardPublicImages
{
    private const CURSOR_PAGE = 500;

    /**
     * Создаёт сервис.
     *
     * @param CardSetRepository $cardSetRepository Наборы.
     * @param CardDefinitionRepository $definitionRepository Определения.
     * @param IRuleSetManifests $ruleSetManifests Манифесты.
     * @param IFilePublicBytes $filePublicBytes Байты файлов.
     *
     * @return void
     */
    public function __construct(
        private readonly CardSetRepository $cardSetRepository,
        private readonly CardDefinitionRepository $definitionRepository,
        private readonly IRuleSetManifests $ruleSetManifests,
        private readonly IFilePublicBytes $filePublicBytes,
    ) {
    }

    /**
     * Ищет привязку файла к активной карте и отдаёт байты или 404.
     *
     * @param int $fileId Внутренний id файла.
     * @param string|null $ifNoneMatch Заголовок клиента.
     *
     * @return void
     */
    public function emitImage(int $fileId, ?string $ifNoneMatch): void
    {
        if ($fileId < 1 || !$this->isReferenced($fileId)) {
            $this->filePublicBytes->emitNotFound();

            return;
        }

        $this->filePublicBytes->emitActiveById($fileId, $ifNoneMatch);
    }

    /**
     * Курсорно сканирует активные наборы и определения до первого совпадения.
     *
     * @param int $fileId Внутренний id файла.
     *
     * @return bool true, если файл привязан к активной публичной карте.
     */
    private function isReferenced(int $fileId): bool
    {
        $afterSetId = 0;
        while (true) {
            $sets = $this->cardSetRepository->findActiveAfter($afterSetId, self::CURSOR_PAGE);
            foreach ($sets as $set) {
                if ($this->scanSet($set, $fileId)) {
                    return true;
                }

                $afterSetId = $set->getId();
            }

            if (count($sets) < self::CURSOR_PAGE) {
                return false;
            }
        }
    }

    /**
     * Сканирует определения одного набора.
     *
     * @param CardSetRecord $set Набор.
     * @param int $fileId Внутренний id файла.
     *
     * @return bool true, если файл найден.
     */
    private function scanSet(CardSetRecord $set, int $fileId): bool
    {
        $afterDefinitionId = 0;
        while (true) {
            $definitions = $this->definitionRepository->findActiveBySetAfter(
                $set->getId(),
                $afterDefinitionId,
                self::CURSOR_PAGE,
            );
            foreach ($definitions as $definition) {
                if ($this->referencesFile($definition, $set->getRuleset(), $fileId)) {
                    return true;
                }

                $afterDefinitionId = $definition->getId();
            }

            if (count($definitions) < self::CURSOR_PAGE) {
                return false;
            }
        }
    }

    /**
     * Проверяет, ссылается ли определение на файл.
     *
     * @param CardDefinitionRecord $definition Определение.
     * @param string $ruleset Код системы правил.
     * @param int $fileId Внутренний id файла.
     *
     * @return bool true, если есть ссылка.
     */
    private function referencesFile(CardDefinitionRecord $definition, string $ruleset, int $fileId): bool
    {
        if ($definition->getForm() === CardForm::IMAGE) {
            return $definition->getImageId() === $fileId;
        }

        try {
            $schema = $this->ruleSetManifests->resolveTypes(
                $ruleset,
                $definition->getTypes(),
                $definition->getTypes(),
            );
        } catch (CardException) {
            return false;
        }

        if ($definition->getImageId() === $fileId) {
            return true;
        }

        $fields = $definition->getFields();
        foreach ($schema->getFields() as $field) {
            if ($field->getType() !== CardFieldType::IMAGE) {
                continue;
            }

            if (($fields[$field->getCode()] ?? null) === $fileId) {
                return true;
            }
        }

        return false;
    }
}
