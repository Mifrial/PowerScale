<?php

declare(strict_types=1);

namespace Mifrial\Core\File\Tests;

use Mifrial\Core\File\Repository\FileRepository;
use Mifrial\Core\File\Service\FilePublicBytes;
use Mifrial\Core\File\Tests\Fixture\ArrayOpenedRecords;
use Mifrial\Core\File\Tests\Fixture\ByteCapture;
use Mifrial\Core\File\Tests\Fixture\FakeFileStorage;
use Mifrial\Core\Kernel\Value\DateTime;
use PHPUnit\Framework\TestCase;

final class FilePublicBytesTest extends TestCase
{
    /**
     * Активный файл отдаёт байты и 304; архивный/отсутствующий/notFound — 404.
     *
     * @return void
     */
    public function testActiveArchivedMissingAndNotFound(): void
    {
        $rows = [
            1 => $this->row(1, false),
            2 => $this->row(2, true),
        ];
        $repository = new FileRepository(new ArrayOpenedRecords($rows));
        $storage = new FakeFileStorage();
        $storage->addSource('/tmp/source.png', 'abcdef', 'image/png');
        $storage->store('/tmp/source.png', $rows[1]['storage_path']);
        $storage->store('/tmp/source.png', $rows[2]['storage_path']);

        $capture = new ByteCapture();
        $service = new FilePublicBytes($repository, $storage, $capture->emitter());
        $service->emitActiveById(1, null);
        self::assertSame(200, $capture->statusCode);
        self::assertSame('abcdef', $capture->body);

        $notModified = new ByteCapture();
        (new FilePublicBytes($repository, $storage, $notModified->emitter()))
            ->emitActiveById(1, '"' . $rows[1]['sha256'] . '"');
        self::assertSame(304, $notModified->statusCode);

        foreach ([2, 99] as $missingId) {
            $missing = new ByteCapture();
            (new FilePublicBytes($repository, $storage, $missing->emitter()))->emitActiveById($missingId, null);
            self::assertSame(404, $missing->statusCode);
            self::assertSame('', $missing->body);
        }

        $notFound = new ByteCapture();
        (new FilePublicBytes($repository, $storage, $notFound->emitter()))->emitNotFound();
        self::assertSame(404, $notFound->statusCode);
    }

    /**
     * Строка файла.
     *
     * @param int $id Id.
     * @param bool $isArchived Архив.
     *
     * @return array<string, mixed> Поля.
     */
    private function row(int $id, bool $isArchived): array
    {
        $sha256 = hash('sha256', 'abcdef');

        return [
            'id' => $id,
            'public_id' => str_pad((string) $id, 32, 'a'),
            'owner_id' => 1,
            'original_name' => 'cover.png',
            'mime' => 'image/png',
            'size' => 6,
            'sha256' => $sha256,
            'storage_path' => substr($sha256, 0, 2) . '/' . substr($sha256, -2) . '/' . str_pad((string) $id, 32, 'a'),
            'width' => null,
            'height' => null,
            'is_archived' => $isArchived,
            'is_derived' => false,
            'archived_at' => $isArchived ? DateTime::fromUnix(2) : null,
            'created_at' => DateTime::fromUnix(1),
        ];
    }
}
