<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Service;

use Mifrial\Core\Kernel\Value\Optional\OptionalArray;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Standee\Dto\StandeeAssetChange;
use Mifrial\Roleplay\Standee\Dto\StandeePackRecord;
use Mifrial\Roleplay\Standee\Exception\StandeeInvalidException;
use Mifrial\Roleplay\Standee\Repository\StandeeFrameRepository;
use Mifrial\Roleplay\Standee\Repository\StandeePackRepository;
use Throwable;

/**
 * Запись наборов и кадров Standee.
 */
final class StandeeAdmin
{
    /**
     * Создаёт сценарий.
     *
     * @param StandeePackRepository $packs Наборы.
     * @param StandeeFrameRepository $frames Кадры.
     * @param StandeeFrameAssets $assets Ассеты.
     * @param StandeeFrameValidator $validator Проверки.
     * @param ISmartTableGateway $gateway Шлюз для транзакций.
     *
     * @return void
     */
    public function __construct(
        private readonly StandeePackRepository $packs,
        private readonly StandeeFrameRepository $frames,
        private readonly StandeeFrameAssets $assets,
        private readonly StandeeFrameValidator $validator,
        private readonly ISmartTableGateway $gateway,
    ) {
    }

    /**
     * Создаёт неактивный набор.
     *
     * @param string $code Код.
     * @param string $title Название.
     * @param int $userId Автор.
     *
     * @return int Id.
     */
    public function create(string $code, string $title, int $userId): int
    {
        return $this->packs->add(
            $this->validator->code($code),
            $this->validator->title($title),
            $userId,
        );
    }

    /**
     * Меняет поля набора.
     *
     * @param int $packId Набор.
     * @param array<string, mixed> $patch Изменённые поля.
     * @param int $userId Автор.
     *
     * @return void
     *
     * @throws StandeeInvalidException Если поля или статус недопустимы.
     */
    public function update(int $packId, array $patch, int $userId): void
    {
        if ($patch === []) {
            throw new StandeeInvalidException('Standee update needs a field');
        }

        $fields = $this->patchFields($patch);
        $this->gateway->transaction(function () use ($packId, $fields, $userId): void {
            $this->packs->update($packId, $fields, $userId);
            $pack = $this->packs->getById($packId);
            $this->validator->assertGeometry($pack);
            $this->assertState($pack);
        });
    }

    /**
     * Привязывает существующий ассет к виду.
     *
     * @param int $packId Набор.
     * @param string $view Вид.
     * @param int $assetId Ассет.
     * @param OptionalInt $offsetX Свой сдвиг.
     * @param OptionalInt $offsetY Свой сдвиг.
     * @param OptionalInt $scale Свой масштаб.
     * @param OptionalArray $meta Данные сборки.
     * @param int $userId Автор.
     *
     * @return void
     *
     * @throws StandeeInvalidException Если кадр недопустим.
     */
    public function setFrame(
        int $packId,
        string $view,
        int $assetId,
        OptionalInt $offsetX,
        OptionalInt $offsetY,
        OptionalInt $scale,
        OptionalArray $meta,
        int $userId,
    ): void {
        $pack = $this->packs->getById($packId);
        $view = $this->validator->view($view);
        $this->assets->requireAsset($assetId, $pack);
        $this->persistFrame($packId, $view, $assetId, $offsetX, $offsetY, $scale, $meta, $userId);
    }

    /**
     * Создаёт или заменяет файл кадра.
     *
     * @param int $packId Набор.
     * @param string $view Вид.
     * @param string $filePublicId Новый файл.
     * @param OptionalInt $offsetX Свой сдвиг.
     * @param OptionalInt $offsetY Свой сдвиг.
     * @param OptionalInt $scale Свой масштаб.
     * @param OptionalArray $meta Данные сборки.
     * @param int $userId Автор.
     *
     * @return void
     *
     * @throws StandeeInvalidException Если файл или кадр недопустим.
     */
    public function replaceFrame(
        int $packId,
        string $view,
        string $filePublicId,
        OptionalInt $offsetX,
        OptionalInt $offsetY,
        OptionalInt $scale,
        OptionalArray $meta,
        int $userId,
    ): void {
        $pack = $this->packs->getById($packId);
        $view = $this->validator->view($view);
        $frame = $this->frames->findOne($packId, $view);
        $change = $this->assets->writeReplacement($pack, $view, $frame, $filePublicId);

        try {
            $this->persistFrame(
                $packId,
                $view,
                $change->getAssetId(),
                $offsetX,
                $offsetY,
                $scale,
                $meta,
                $userId,
            );
        } catch (Throwable $exception) {
            $this->rollbackAsset($change);
            throw $exception;
        }
    }

    /**
     * Снимает или возвращает набор в выбор.
     *
     * @param int $packId Набор.
     * @param bool $listed Флаг.
     * @param int $userId Автор.
     *
     * @return void
     *
     * @throws StandeeInvalidException Если набор не готов к показу.
     */
    public function setListed(int $packId, bool $listed, int $userId): void
    {
        $this->gateway->transaction(function () use ($packId, $listed, $userId): void {
            $this->packs->update($packId, ['is_listed' => $listed], $userId);
            $pack = $this->packs->getById($packId);
            $this->validator->assertGeometry($pack);
            if ($listed) {
                $this->assertState($pack);
            }
        });
    }

    /**
     * Отключает набор, не удаляя строку.
     *
     * @param int $packId Набор.
     * @param int $userId Автор.
     *
     * @return void
     */
    public function disable(int $packId, int $userId): void
    {
        $this->packs->update($packId, [
            'is_active' => false,
            'is_listed' => false,
        ], $userId);
    }

    /**
     * Пишет кадр и проверяет набор в транзакции.
     *
     * @param int $packId Набор.
     * @param string $view Вид.
     * @param int $assetId Ассет.
     * @param OptionalInt $offsetX Сдвиг.
     * @param OptionalInt $offsetY Сдвиг.
     * @param OptionalInt $scale Масштаб.
     * @param OptionalArray $meta Мета.
     * @param int $userId Автор.
     *
     * @return void
     *
     * @throws StandeeInvalidException Если кадр или набор недопустим.
     */
    private function persistFrame(
        int $packId,
        string $view,
        int $assetId,
        OptionalInt $offsetX,
        OptionalInt $offsetY,
        OptionalInt $scale,
        OptionalArray $meta,
        int $userId,
    ): void {
        $existing = $this->frames->findOne($packId, $view);
        $offsetXValue = $this->mergeOptional($offsetX, $existing?->getOffsetX());
        $offsetYValue = $this->mergeOptional($offsetY, $existing?->getOffsetY());
        $scaleValue = $this->mergeOptional($scale, $existing?->getScale());
        $this->validator->assertOverride($offsetXValue, -64, 64, 'Standee frame offset X is invalid');
        $this->validator->assertOverride($offsetYValue, -64, 64, 'Standee frame offset Y is invalid');
        $this->validator->assertOverride($scaleValue, 25, 400, 'Standee frame scale is invalid');
        $metaValue = $this->mergeMeta($meta, $existing?->getMeta() ?? []);

        $this->gateway->transaction(function () use (
            $packId,
            $view,
            $assetId,
            $offsetXValue,
            $offsetYValue,
            $scaleValue,
            $metaValue,
            $userId,
        ): void {
            $this->frames->save(
                $packId,
                $view,
                $assetId,
                $offsetXValue,
                $offsetYValue,
                $scaleValue,
                $metaValue,
            );
            $this->packs->touch($packId, $userId);
            $pack = $this->packs->getById($packId);
            $this->validator->assertGeometry($pack);
            $this->assertState($pack);
        });
    }

    /**
     * Проверяет статус и кадры после записи.
     *
     * @param StandeePackRecord $pack Набор.
     *
     * @return void
     *
     * @throws StandeeInvalidException Если набор не готов.
     */
    private function assertState(StandeePackRecord $pack): void
    {
        if (!$pack->isActive() && !$pack->isListed()) {
            return;
        }

        $frames = $this->frames->findByPack($pack->getId());
        $assets = $this->assets->usable($frames, $pack);
        $this->validator->assertState($pack, $frames, $assets);
    }

    /**
     * Собирает изменяемые поля из патча.
     *
     * @param array<string, mixed> $patch Патч.
     *
     * @return array<string, mixed> Колонки.
     *
     * @throws StandeeInvalidException Если значение не того типа.
     */
    private function patchFields(array $patch): array
    {
        $fields = [];
        if (array_key_exists('title', $patch)) {
            $fields['title'] = $this->validator->title($this->requireString($patch['title']));
        }

        $intFields = [
            'sortOrder' => 'sort_order',
            'canvasWidth' => 'canvas_width',
            'canvasHeight' => 'canvas_height',
            'anchorX' => 'anchor_x',
            'anchorY' => 'anchor_y',
            'designHeight' => 'design_height',
            'offsetX' => 'offset_x',
            'offsetY' => 'offset_y',
            'scale' => 'scale',
        ];
        foreach ($intFields as $key => $column) {
            if (array_key_exists($key, $patch)) {
                $fields[$column] = $this->requireInt($patch[$key]);
            }
        }

        $boolFields = [
            'isActive' => 'is_active',
            'isListed' => 'is_listed',
        ];
        foreach ($boolFields as $key => $column) {
            if (array_key_exists($key, $patch)) {
                $fields[$column] = $this->requireBool($patch[$key]);
            }
        }

        return $fields;
    }

    /**
     * Строка патча.
     *
     * @param mixed $value Значение.
     *
     * @return string Строка.
     *
     * @throws StandeeInvalidException Если не строка.
     */
    private function requireString(mixed $value): string
    {
        if (!is_string($value)) {
            throw new StandeeInvalidException('Standee patch string is invalid');
        }

        return $value;
    }

    /**
     * Целое патча.
     *
     * @param mixed $value Значение.
     *
     * @return int Целое.
     *
     * @throws StandeeInvalidException Если не int.
     */
    private function requireInt(mixed $value): int
    {
        if (!is_int($value)) {
            throw new StandeeInvalidException('Standee patch integer is invalid');
        }

        return $value;
    }

    /**
     * Bool патча.
     *
     * @param mixed $value Значение.
     *
     * @return bool Флаг.
     *
     * @throws StandeeInvalidException Если не bool.
     */
    private function requireBool(mixed $value): bool
    {
        if (!is_bool($value)) {
            throw new StandeeInvalidException('Standee patch bool is invalid');
        }

        return $value;
    }

    /**
     * Сливает необязательное число с текущим.
     *
     * @param OptionalInt $value Патч.
     * @param int|null $current Текущее.
     *
     * @return int|null Новое.
     */
    private function mergeOptional(OptionalInt $value, ?int $current): ?int
    {
        return $value->isPresent() ? $value->getValue() : $current;
    }

    /**
     * Сливает мету кадра.
     *
     * @param OptionalArray $value Патч.
     * @param array<string, mixed> $current Текущая.
     *
     * @return array<string, mixed> Новая.
     */
    private function mergeMeta(OptionalArray $value, array $current): array
    {
        return $value->isPresent() ? $value->getValue() : $current;
    }

    /**
     * Откат ассета без маскировки ошибки.
     *
     * @param StandeeAssetChange $change Изменение.
     *
     * @return void
     */
    private function rollbackAsset(StandeeAssetChange $change): void
    {
        $this->assets->rollback($change);
    }
}
