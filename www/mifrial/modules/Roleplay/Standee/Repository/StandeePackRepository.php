<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Repository;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Roleplay\Standee\Dto\StandeePackPage;
use Mifrial\Roleplay\Standee\Dto\StandeePackRecord;
use Mifrial\Roleplay\Standee\Exception\StandeeInvalidException;
use Mifrial\Roleplay\Standee\Exception\StandeeNotFoundException;
use Mifrial\Roleplay\Standee\Value\StandeeDefaults;

/**
 * Строки `standee_pack`.
 */
final class StandeePackRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $records Строки.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $records,
    ) {
    }

    /**
     * Добавляет набор с дефолтной геометрией.
     *
     * @param string $code Уже проверенный код.
     * @param string $title Уже проверенное название.
     * @param int $userId Автор.
     *
     * @return int Id.
     *
     * @throws StandeeInvalidException Если поле, карта или unique.
     */
    public function add(string $code, string $title, int $userId): int
    {
        try {
            return $this->records->add([
                'code' => $code,
                'title' => $title,
                'sort_order' => 0,
                'is_active' => false,
                'is_listed' => false,
                'canvas_width' => StandeeDefaults::CANVAS_WIDTH,
                'canvas_height' => StandeeDefaults::CANVAS_HEIGHT,
                'anchor_x' => StandeeDefaults::ANCHOR_X,
                'anchor_y' => StandeeDefaults::ANCHOR_Y,
                'design_height' => StandeeDefaults::DESIGN_HEIGHT,
                'offset_x' => StandeeDefaults::OFFSET_X,
                'offset_y' => StandeeDefaults::OFFSET_Y,
                'scale' => StandeeDefaults::SCALE,
                'updated_by' => $userId,
            ]);
        } catch (UniqueConstraintException $exception) {
            throw new StandeeInvalidException('Standee code is already used', $exception);
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new StandeeInvalidException('Standee pack field is invalid', $exception);
        }
    }

    /**
     * Набор по id.
     *
     * @param int $packId Id.
     *
     * @return StandeePackRecord Набор.
     *
     * @throws StandeeNotFoundException Если строки нет.
     * @throws StandeeInvalidException Если строка битая.
     */
    public function getById(int $packId): StandeePackRecord
    {
        $row = $this->records->getById($packId);
        if ($row === null) {
            throw new StandeeNotFoundException();
        }

        return StandeePackRecord::fromNormalized($row);
    }

    /**
     * Набор по коду.
     *
     * @param string $code Код.
     *
     * @return StandeePackRecord Набор.
     *
     * @throws StandeeNotFoundException Если строки нет.
     * @throws StandeeInvalidException Если строка битая.
     */
    public function getByCode(string $code): StandeePackRecord
    {
        $row = $this->records->getUnique(ListQuery::fromOptions([
            'filter' => ['code' => $code],
            'limit' => 1,
        ]));
        if ($row === null) {
            throw new StandeeNotFoundException();
        }

        return StandeePackRecord::fromNormalized($row);
    }

    /**
     * Активные наборы в порядке показа.
     *
     * @return array<int, StandeePackRecord> Наборы.
     *
     * @throws StandeeInvalidException Если выборка битая.
     */
    public function findActive(): array
    {
        try {
            $listResult = $this->records->getList(new ListQuery(
                new FilterGroup('AND', [
                    new FilterCondition('is_active', '=', true),
                ]),
                ['sort_order' => 'ASC', 'id' => 'ASC'],
                ListQuery::MAX_LIMIT,
                0,
                false,
                null,
            ));
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new StandeeInvalidException('Standee list is invalid', $exception);
        }

        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = StandeePackRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Страница наборов.
     *
     * @param string|null $search Подстрока кода или названия.
     * @param bool|null $isActive Фильтр активности.
     * @param bool|null $isListed Фильтр показа.
     * @param int $limit Размер страницы.
     * @param int $offset Сдвиг.
     *
     * @return StandeePackPage Страница.
     *
     * @throws StandeeInvalidException Если выборка битая.
     */
    public function findPage(
        ?string $search,
        ?bool $isActive,
        ?bool $isListed,
        int $limit,
        int $offset,
    ): StandeePackPage {
        $conditions = [];
        if ($isActive !== null) {
            $conditions[] = new FilterCondition('is_active', '=', $isActive);
        }

        if ($isListed !== null) {
            $conditions[] = new FilterCondition('is_listed', '=', $isListed);
        }

        if ($search !== null && $search !== '') {
            $like = '%' . $search . '%';
            $conditions[] = new FilterGroup('OR', [
                new FilterCondition('code', '%', $like),
                new FilterCondition('title', '%', $like),
            ]);
        }

        $filter = $conditions === [] ? null : new FilterGroup('AND', $conditions);
        try {
            $listResult = $this->records->getList(new ListQuery(
                $filter,
                ['sort_order' => 'ASC', 'id' => 'ASC'],
                $limit,
                $offset,
                true,
                null,
            ));
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new StandeeInvalidException('Standee page is invalid', $exception);
        }

        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = StandeePackRecord::fromNormalized($row);
        }

        return new StandeePackPage($records, $listResult->total() ?? count($records));
    }

    /**
     * Пишет изменяемые поля набора и отметку автора.
     *
     * @param int $packId Id.
     * @param array<string, mixed> $fields Колонки.
     * @param int $userId Автор.
     *
     * @return void
     *
     * @throws StandeeNotFoundException Если строки нет.
     * @throws StandeeInvalidException Если поле.
     */
    public function update(int $packId, array $fields, int $userId): void
    {
        try {
            $this->records->update($packId, $fields + [
                'updated_at' => DateTime::now(),
                'updated_by' => $userId,
            ]);
        } catch (RowNotFoundException $exception) {
            throw new StandeeNotFoundException('Standee pack was not found', $exception);
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new StandeeInvalidException('Standee pack field is invalid', $exception);
        }
    }

    /**
     * Обновляет только отметку изменения.
     *
     * @param int $packId Id.
     * @param int $userId Автор.
     *
     * @return void
     *
     * @throws StandeeNotFoundException Если строки нет.
     * @throws StandeeInvalidException Если поле.
     */
    public function touch(int $packId, int $userId): void
    {
        $this->update($packId, [], $userId);
    }
}
