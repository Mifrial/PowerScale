<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Setup;

use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Core\Kernel\Exception\Setup\SetupException;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;

/**
 * Data-шаг установки seed-манифеста DKI 1.5.
 */
final class SeedDkiManifestStep implements ISetupStep
{
    public const ID = 'Cards/Card:seed.dki-manifest';

    /**
     * Создаёт шаг.
     *
     * @param IRuleSetManifests $ruleSetManifests Порт манифестов.
     *
     * @return void
     */
    public function __construct(
        private readonly IRuleSetManifests $ruleSetManifests,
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
     * Валидирует и идемпотентно вставляет DKI-манифест.
     *
     * @return void
     *
     * @throws SetupException Если данные DKI не проходят схему.
     */
    public function run(): void
    {
        try {
            $manifest = $this->ruleSetManifests->validateManifest(DkiManifest::data());
            $this->ruleSetManifests->ensureManifest($manifest);
        } catch (RuleSetManifestInvalidException $exception) {
            throw new SetupException('SETUP_INVALID', $exception->getMessage(), $exception);
        }
    }
}
