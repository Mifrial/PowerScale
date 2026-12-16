<?php

declare(strict_types=1);

namespace Mifrial\API;

use Mifrial\Cards\CardSet\Interface\Container\ICardSetContainer;
use Mifrial\Cards\CardSet\Interface\Service\ICardPublicImages;
use Mifrial\Core\File\Service\FileByteEmitter;
use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Http\HttpRequest;
use Mifrial\Core\Kernel\Service\Application;
use Throwable;

/**
 * @var Application $application
 */
$application = require_once __DIR__ . '/../init.php';
$httpRequest = HttpRequest::fromGlobals();
$application->prepareHttp($httpRequest);

try {
    $rawFileId = $httpRequest->getQueryValue('fileId');
    $fileId = is_string($rawFileId) && ctype_digit($rawFileId) ? (int) $rawFileId : 0;
    $publicImages = $application->getLocator()
        ->get(ICardSetContainer::class)
        ->get(ICardPublicImages::class);
    if (!$publicImages instanceof ICardPublicImages) {
        throw new KernelException('PORT_TYPE', 'CardSet requires ICardPublicImages');
    }

    $publicImages->emitImage($fileId, $httpRequest->getHeader('If-None-Match'));
} catch (Throwable $throwable) {
    // Байтовый ответ не JSON: только лог; после начала потока статус уже не отправить.
    $application->emitHttpError($httpRequest, $throwable, true);
    if (!headers_sent()) {
        (new FileByteEmitter())->emitError(500);
    }
}
