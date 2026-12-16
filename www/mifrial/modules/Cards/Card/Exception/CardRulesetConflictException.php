<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Exception;

use Throwable;

/**
 * Попытка жёстко удалить уже сохранённый код манифеста.
 */
final class CardRulesetConflictException extends CardException
{
    /**
     * @var array<string, mixed>
     */
    private readonly array $conflictDetails;

    /**
     * Создаёт конфликт сохранённого кода.
     *
     * @param string $kind Вид кода.
     * @param string $code Код элемента.
     * @param string|null $modeCode Код режима для зоны.
     * @param string|null $typeCode Код типа для поля.
     * @param Throwable|null $previous Исходное исключение.
     *
     * @return void
     */
    public function __construct(
        string $kind,
        string $code,
        ?string $modeCode = null,
        ?string $typeCode = null,
        ?Throwable $previous = null,
    ) {
        $details = ['kind' => $kind, 'code' => $code];
        if ($modeCode !== null) {
            $details['modeCode'] = $modeCode;
        }

        if ($typeCode !== null) {
            $details['typeCode'] = $typeCode;
        }

        $this->conflictDetails = $details;
        parent::__construct('CARD_RULESET_CONFLICT', 'Saved ruleset code must not be removed', $previous);
    }

    /**
     * Детали конфликта для JSON-конверта.
     *
     * @return array<string, mixed> Вид, код и контекст пары.
     */
    public function getErrorDetails(): array
    {
        return $this->conflictDetails;
    }
}
