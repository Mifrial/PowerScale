<?php

declare(strict_types=1);

namespace Mifrial\Core\File\Tests;

use Mifrial\Core\File\Exception\FileDeniedException;
use Mifrial\Core\File\Exception\FileNotFoundException;
use Mifrial\Core\File\Repository\FileRepository;
use Mifrial\Core\File\Service\FileAttachments;
use Mifrial\Core\File\Tests\Fixture\ArrayOpenedRecords;
use Mifrial\Core\File\Tests\Fixture\FakeUserAccess;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Value\DateTime;
use PHPUnit\Framework\TestCase;

final class FileAttachmentsTest extends TestCase
{
    /**
     * Свой активный файл проходит; чужой, архивный и отсутствующий отвергаются.
     *
     * @return void
     */
    public function testOwnedActiveFileOnly(): void
    {
        $repository = new FileRepository(new ArrayOpenedRecords([
            1 => $this->row(1, 1, false),
            2 => $this->row(1, 1, true),
            3 => $this->row(3, 2, false),
        ]));
        $service = new FileAttachments(new FakeUserAccess(new RequestActor(1, [], false)), $repository);
        self::assertSame(1, $service->requireOwnedActiveById(1)->getId());

        foreach ([2, 3] as $deniedId) {
            try {
                $service->requireOwnedActiveById($deniedId);
                self::fail('File must be denied: ' . $deniedId);
            } catch (FileDeniedException $exception) {
                self::assertSame('FILE_DENIED', $exception->getErrorCode());
            }
        }

        try {
            $service->requireOwnedActiveById(99);
            self::fail('Missing file must fail');
        } catch (FileNotFoundException $exception) {
            self::assertSame('FILE_NOT_FOUND', $exception->getErrorCode());
        }

        try {
            (new FileAttachments(new FakeUserAccess(), $repository))->requireOwnedActiveById(1);
            self::fail('No actor must fail');
        } catch (ActionException $exception) {
            self::assertSame('AUTH_REQUIRED', $exception->getErrorCode());
        }
    }

    /**
     * Строка файла.
     *
     * @param int $id Id.
     * @param int $ownerId Владелец.
     * @param bool $isArchived Архив.
     *
     * @return array<string, mixed> Поля.
     */
    private function row(int $id, int $ownerId, bool $isArchived): array
    {
        return [
            'id' => $id,
            'public_id' => str_pad((string) $id, 32, 'a'),
            'owner_id' => $ownerId,
            'original_name' => 'cover.png',
            'mime' => 'image/png',
            'size' => 6,
            'sha256' => hash('sha256', 'abcdef'),
            'storage_path' => 'aa/ff/' . str_pad((string) $id, 32, 'a'),
            'width' => 10,
            'height' => 10,
            'is_archived' => $isArchived,
            'is_derived' => false,
            'archived_at' => $isArchived ? DateTime::fromUnix(2) : null,
            'created_at' => DateTime::fromUnix(1),
        ];
    }
}
