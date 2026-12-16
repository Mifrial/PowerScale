<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Setup;

use Mifrial\Cards\Card\Exception\CardException;
use Mifrial\Cards\CardRules\Constant\DkiGuideSections;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionNew;
use Mifrial\Cards\CardRules\Interface\Service\ICardGuideAdmin;
use Mifrial\Core\Kernel\Exception\Setup\SetupException;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;

/**
 * Data-шаг установки восьми разделов правил DKI 1.5.
 */
final class SeedDkiGuideStep implements ISetupStep
{
    public const ID = 'Cards/CardRules:seed.dki-guide';

    /**
     * Создаёт шаг.
     *
     * @param ICardGuideAdmin $cardGuideAdmin Админский порт правил.
     *
     * @return void
     */
    public function __construct(
        private readonly ICardGuideAdmin $cardGuideAdmin,
    ) {
    }

    /**
     * Id шага.
     *
     * @return string Ключ шага.
     */
    public function getId(): string
    {
        return self::ID;
    }

    /**
     * Валидирует и идемпотентно вставляет разделы DKI, если их ещё нет.
     *
     * @return void
     *
     * @throws SetupException Если система отсутствует или данные не проходят проверку.
     */
    public function run(): void
    {
        try {
            $sections = [];
            foreach (DkiGuideSections::data() as $section) {
                $sections[] = CardGuideSectionNew::fromNormalized($section);
            }

            $this->cardGuideAdmin->ensureInitialSections('dki', $sections);
        } catch (CardException $exception) {
            throw new SetupException('SETUP_INVALID', $exception->getMessage(), $exception);
        }
    }
}
