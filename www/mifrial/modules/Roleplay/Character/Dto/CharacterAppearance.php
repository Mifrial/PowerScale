<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Dto;

/**
 * Выбор игрока: как персонаж выглядит на карте.
 *
 * Манекен красится в выбранный цвет, набор — готовые кадры стендалки; у набора
 * цвета нет. Значение живёт в документе `choices`, правилами не проверяется и
 * на лист не влияет.
 */
final class CharacterAppearance
{
    /**
     * Манекен-силуэт с цветом тела.
     */
    public const VARIANT_MANNEQUIN = 'mannequin';

    /**
     * Готовый набор кадров стендалки.
     */
    public const VARIANT_PACK = 'pack';

    /**
     * Предел кода набора: защита от мусора в JSON, а не каталог наборов.
     */
    private const MAX_PACK_CODE = 64;

    /**
     * Палитра манекена.
     *
     * Порядок совпадает с `CHARACTER_APPEARANCE_PALETTE` на фронте: запасной
     * цвет старого листа должен совпадать с тем, что показывает редактор.
     */
    private const PALETTE = [
        0xb91c1c,
        0xea580c,
        0xd97706,
        0xca8a04,
        0x65a30d,
        0x059669,
        0x0891b2,
        0x2563eb,
        0x4f46e5,
        0x7c3aed,
        0xdb2777,
        0x57534e,
    ];

    /**
     * Создаёт внешность.
     *
     * @param string $variant Вид: манекен или набор.
     * @param int|null $color Цвет манекена или null у набора.
     * @param string|null $packCode Код набора или null у манекена.
     *
     * @return void
     */
    private function __construct(
        private readonly string $variant,
        private readonly ?int $color,
        private readonly ?string $packCode,
    ) {
    }

    /**
     * Разбирает выбор из JSON. Негодное значение — null, а не отказ: внешность не правило.
     *
     * @param mixed $value Сырое значение из документа choices.
     *
     * @return self|null Разобранный выбор или null.
     */
    public static function fromInput(mixed $value): ?self
    {
        if (!is_array($value)) {
            return null;
        }

        $variant = $value['variant'] ?? null;
        if ($variant === self::VARIANT_PACK) {
            $packCode = $value['packCode'] ?? null;
            if (!is_string($packCode) || $packCode === '' || strlen($packCode) > self::MAX_PACK_CODE) {
                return null;
            }

            return new self(self::VARIANT_PACK, null, $packCode);
        }

        if ($variant !== self::VARIANT_MANNEQUIN) {
            return null;
        }

        $color = $value['color'] ?? null;
        if (!is_int($color) || $color < 0 || $color > 0xFFFFFF) {
            return null;
        }

        return new self(self::VARIANT_MANNEQUIN, $color, null);
    }

    /**
     * Внешность из документа или запасная для старого листа.
     *
     * Запасной цвет стабилен по seed: у листа без выбора он не меняется между
     * запросами, но у разных персонажей разный.
     *
     * @param mixed $value Значение из choices.
     * @param int $seed Устойчивое число листа.
     *
     * @return self Внешность.
     */
    public static function resolve(mixed $value, int $seed): self
    {
        return self::fromInput($value) ?? self::fallback($seed);
    }

    /**
     * Запасной манекен для листа без выбора.
     *
     * @param int $seed Устойчивое число листа.
     *
     * @return self Манекен с цветом из палитры.
     */
    public static function fallback(int $seed): self
    {
        $index = abs($seed) % count(self::PALETTE);

        return new self(self::VARIANT_MANNEQUIN, self::PALETTE[$index], null);
    }

    /**
     * Вид отображения.
     *
     * @return string Код вида.
     */
    public function getVariant(): string
    {
        return $this->variant;
    }

    /**
     * Цвет манекена.
     *
     * @return int|null Цвет или null у набора.
     */
    public function getColor(): ?int
    {
        return $this->color;
    }

    /**
     * Код набора кадров.
     *
     * @return string|null Код или null у манекена.
     */
    public function getPackCode(): ?string
    {
        return $this->packCode;
    }

    /**
     * Документ для choices и ответа клиенту.
     *
     * @return array{variant: string, color: int|null, packCode: string|null} Значения.
     */
    public function toArray(): array
    {
        return [
            'variant' => $this->variant,
            'color' => $this->color,
            'packCode' => $this->packCode,
        ];
    }
}
