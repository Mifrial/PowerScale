<?php

declare(strict_types=1);

namespace Mifrial\API;

use Mifrial\Cards\CardTable\Service\CardTablePortFactory;
use Mifrial\Core\Kernel\Http\HttpRequest;
use Mifrial\Core\Kernel\Http\SseEmitter;
use Mifrial\Core\Kernel\Service\Application;
use Throwable;

/**
 * @var Application $application
 */
$application = require_once __DIR__ . '/../init.php';
$httpRequest = HttpRequest::fromGlobals();
$application->prepareHttp($httpRequest);
$sseEmitter = new SseEmitter();

try {
    (new CardTablePortFactory())->createSync($application->getLocator())->run(
        $httpRequest,
        $sseEmitter,
    );
} catch (Throwable $throwable) {
    $application->emitHttpError($httpRequest, $throwable, $sseEmitter->hasStarted());
}
