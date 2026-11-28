<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\RuleSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\RuleSpecRead;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;

/**
 * Разбор spec по типу правила. Неизвестный тип и типы без spec — не отказ.
 */
final class RuleSpecs
{
    /**
     * Читает документ версии.
     *
     * @param string $ruleType Тип правила.
     * @param array<string|int, mixed> $document Сырой JSON.
     *
     * @return RuleSpecRead Итог.
     */
    public static function read(string $ruleType, array $document): RuleSpecRead
    {
        if (!self::hasContract($ruleType)) {
            return new RuleSpecRead(null, false);
        }

        try {
            return new RuleSpecRead(self::parse($ruleType, $document), false);
        } catch (RuleSpecShapeException $exception) {
            return new RuleSpecRead(null, true, $exception->getMessage());
        }
    }

    /**
     * У типа есть контракт spec.
     *
     * @param string $ruleType Тип.
     *
     * @return bool true, если тип разбирается.
     */
    private static function hasContract(string $ruleType): bool
    {
        return !in_array($ruleType, ['simple', 'points', 'source'], true) && isset(self::parsers()[$ruleType]);
    }

    /**
     * Контракт известного типа.
     *
     * @param string $ruleType Тип.
     * @param array<string|int, mixed> $document Документ.
     *
     * @return RuleSpec Spec.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function parse(string $ruleType, array $document): RuleSpec
    {
        $parser = self::parsers()[$ruleType];

        return $parser($document);
    }

    /**
     * Разборщики корней RuleSpec.
     *
     * @return array<string, callable(array<string|int, mixed>): RuleSpec> Карта.
     */
    private static function parsers(): array
    {
        return [
            'race' => RaceSpecs::race(...),
            'species' => RaceSpecs::species(...),
            'body_plan' => RaceSpecs::bodyPlan(...),
            'ability' => AbilitySpecs::read(...),
            'item' => ItemSpecs::read(...),
            'magic_path' => MagicPathSpecs::read(...),
            'age' => AgeSpecs::age(...),
            'script' => RootSpecs::script(...),
            'weapon_family' => RootSpecs::weaponFamily(...),
            'language' => RootSpecs::language(...),
            'ethnicity' => EthnicitySpecs::ethnicity(...),
            'characteristic' => RootSpecs::characteristic(...),
            'resource' => RootSpecs::resource(...),
            'state' => RootSpecs::state(...),
            'check' => CheckSpecs::check(...),
            'damage_type' => RootSpecs::damageType(...),
            'sense' => RootSpecs::sense(...),
            'poison' => RootSpecs::poison(...),
            'item_modifier' => ItemModifiers::read(...),
            'item_modifier_type' => RootSpecs::modifierType(...),
        ];
    }
}
