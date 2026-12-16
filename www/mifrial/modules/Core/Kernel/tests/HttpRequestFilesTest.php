<?php

declare(strict_types=1);

namespace Mifrial\Core\Kernel\Tests;

use Mifrial\Core\Kernel\Http\HttpRequest;
use PHPUnit\Framework\TestCase;

final class HttpRequestFilesTest extends TestCase
{
    /**
     * @var array<string, mixed>
     */
    private array $previousFiles = [];

    private mixed $previousContentLength = null;

    /**
     * @var array<string, mixed>
     */
    private array $previousQuery = [];

    /**
     * Запоминает $_FILES, $_GET и CONTENT_LENGTH.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->previousFiles = $_FILES;
        $this->previousContentLength = $_SERVER['CONTENT_LENGTH'] ?? null;
        $this->previousQuery = $_GET;
    }

    /**
     * Возвращает суперглобальные значения.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_FILES = $this->previousFiles;
        $_GET = $this->previousQuery;
        if ($this->previousContentLength === null) {
            unset($_SERVER['CONTENT_LENGTH']);

            return;
        }

        $_SERVER['CONTENT_LENGTH'] = $this->previousContentLength;
    }

    /**
     * Багаж files попадает в снимок запроса.
     *
     * @return void
     */
    public function testExposesUploadedFiles(): void
    {
        $_FILES = [
            'file' => [
                'name' => 'cover.png',
                'type' => 'image/png',
                'tmp_name' => '/tmp/php-upload',
                'error' => UPLOAD_ERR_OK,
                'size' => 123,
            ],
        ];

        $_SERVER['CONTENT_LENGTH'] = '123';

        $httpRequest = HttpRequest::fromGlobals();
        self::assertSame($_FILES, $httpRequest->getFileMap());
        self::assertSame('/tmp/php-upload', $httpRequest->getFileMap()['file']['tmp_name']);
        self::assertSame('123', $httpRequest->getHeader('Content-Length'));
    }

    /**
     * Без upload карта пустая.
     *
     * @return void
     */
    public function testEmptyFiles(): void
    {
        $_FILES = [];

        self::assertSame([], HttpRequest::fromGlobals()->getFileMap());
    }

    /**
     * Карта query доступна для строгой проверки ключей.
     *
     * @return void
     */
    public function testExposesQueryMap(): void
    {
        $_GET = ['tableId' => '5', 'lastCursor' => '0'];

        $httpRequest = HttpRequest::fromGlobals();
        self::assertSame($_GET, $httpRequest->getQueryMap());
        self::assertSame('5', $httpRequest->getQueryValue('tableId'));
    }
}
