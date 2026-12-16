<?php

declare(strict_types=1);

namespace Mifrial\Core\File\Service;

use Mifrial\Core\File\Dto\FileSettings;
use Mifrial\Core\File\Interface\Container\IFileContainer;
use Mifrial\Core\File\Interface\Service\IFileAttachments;
use Mifrial\Core\File\Interface\Service\IFileDerivedStore;
use Mifrial\Core\File\Interface\Service\IFilePublicBytes;
use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Core\File\Repository\FileRepository;
use Mifrial\Core\File\Setup\FileModuleSetup;
use Mifrial\Core\File\Table\FileTable;
use Mifrial\Core\Image\Interface\Service\IImageFrame;
use Mifrial\Core\Image\Service\ImagePortFactory;
use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Service\IRuntimeConfig;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * Сборка сервисов File из локатора.
 */
final class FilePortFactory
{
    /**
     * Порт метаданных и доступа для соседей.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IFiles Порт.
     */
    public function create(IServiceLocator $serviceLocator): IFiles
    {
        $fileRepository = $this->fileRepository($serviceLocator);
        $userAccess = $this->userAccess($serviceLocator);
        $fileSettings = $this->fileSettings($serviceLocator);
        $fileStorage = (new FileStorageFactory())->create($fileSettings);

        return new FilesService(
            new FileReadService($userAccess, $fileRepository),
            $fileRepository,
            $fileStorage,
            new FileIntake($fileRepository, $fileStorage, $fileSettings, $this->imageFrame()),
            $userAccess,
        );
    }

    /**
     * Узкий порт привязки активного файла актора.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IFileAttachments Порт.
     */
    public function createAttachments(IServiceLocator $serviceLocator): IFileAttachments
    {
        return new FileAttachments($this->userAccess($serviceLocator), $this->fileRepository($serviceLocator));
    }

    /**
     * Узкий порт байтов без актора.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IFilePublicBytes Порт.
     */
    public function createPublicBytes(IServiceLocator $serviceLocator): IFilePublicBytes
    {
        return new FilePublicBytes(
            $this->fileRepository($serviceLocator),
            (new FileStorageFactory())->create($this->fileSettings($serviceLocator)),
        );
    }

    /**
     * Привилегированный вход производных без актора.
     *
     * Нужен setup/data-шагам, у которых нет RequestActor.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IFileDerivedStore Порт.
     */
    public function createDerivedStore(IServiceLocator $serviceLocator): IFileDerivedStore
    {
        $fileSettings = $this->fileSettings($serviceLocator);
        $fileRepository = $this->fileRepository($serviceLocator);
        $fileStorage = (new FileStorageFactory())->create($fileSettings);

        return new FileDerivedService(
            $fileRepository,
            $fileStorage,
            new FileIntake($fileRepository, $fileStorage, $fileSettings, $this->imageFrame()),
        );
    }

    /**
     * HTTP-сценарий из контейнера File.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return FileHttpService Сценарий.
     *
     * @throws KernelException Если тип неверен.
     */
    public function fromContainer(IServiceLocator $serviceLocator): FileHttpService
    {
        $fileContainer = $serviceLocator->get(IFileContainer::class);
        $fileHttpService = $fileContainer->get(FileHttpService::class);
        if (!$fileHttpService instanceof FileHttpService) {
            throw new KernelException('PORT_TYPE', 'File HTTP service has a wrong type');
        }

        return $fileHttpService;
    }

    /**
     * HTTP-сценарий из локатора.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return FileHttpService Сценарий.
     */
    public function createHttp(IServiceLocator $serviceLocator): FileHttpService
    {
        return new FileHttpService(
            $this->userAccess($serviceLocator),
            $this->fileRepository($serviceLocator),
            new FilePageQueryParser(),
            new FileViewAssembler(),
            $this->createUpload($serviceLocator),
            $this->createByte($serviceLocator),
        );
    }

    /**
     * Сервис загрузки.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return FileUploadService Сервис.
     */
    public function createUpload(IServiceLocator $serviceLocator): FileUploadService
    {
        return new FileUploadService(
            $this->userAccess($serviceLocator),
            $this->createIntake($serviceLocator),
            new FileViewAssembler(),
        );
    }

    /**
     * Приём локального файла без HTTP-обёртки.
     *
     * Нужен CLI-импорту: он кладёт готовые кадры от имени указанного автора.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return FileIntake Приём файла.
     */
    public function createIntake(IServiceLocator $serviceLocator): FileIntake
    {
        $fileSettings = $this->fileSettings($serviceLocator);

        return new FileIntake(
            $this->fileRepository($serviceLocator),
            (new FileStorageFactory())->create($fileSettings),
            $fileSettings,
            $this->imageFrame(),
        );
    }

    /**
     * Сервис отдачи байтов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return FileByteService Сервис.
     */
    public function createByte(IServiceLocator $serviceLocator): FileByteService
    {
        return new FileByteService(
            $this->create($serviceLocator),
            (new FileStorageFactory())->create($this->fileSettings($serviceLocator)),
            new FileByteEmitter(),
        );
    }

    /**
     * Setup модуля: таблицы и досчёт видимой рамки старых картинок.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return FileModuleSetup Setup.
     */
    public function createSetup(IServiceLocator $serviceLocator): FileModuleSetup
    {
        $fileSettings = $this->fileSettings($serviceLocator);

        return new FileModuleSetup(
            $this->fileRepository($serviceLocator),
            (new FileStorageFactory())->create($fileSettings),
            $this->imageFrame(),
        );
    }

    /**
     * Порт видимой рамки картинки.
     *
     * @return IImageFrame Порт.
     */
    private function imageFrame(): IImageFrame
    {
        return (new ImagePortFactory())->createFrame();
    }

    /**
     * Репозиторий строк.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return FileRepository Строки.
     *
     * @throws KernelException Если нет шлюза.
     */
    private function fileRepository(IServiceLocator $serviceLocator): FileRepository
    {
        return new FileRepository($this->smartTableGateway($serviceLocator)->open(FileTable::class)->records());
    }

    /**
     * Настройки `files` из local.php.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return FileSettings Настройки.
     *
     * @throws KernelException Если порт неверного типа.
     */
    private function fileSettings(IServiceLocator $serviceLocator): FileSettings
    {
        $runtimeConfig = $serviceLocator->get(IKernelContainer::class)->get(IRuntimeConfig::class);
        if (!$runtimeConfig instanceof IRuntimeConfig) {
            throw new KernelException('PORT_TYPE', 'File requires IRuntimeConfig');
        }

        return FileSettings::fromSection(
            $runtimeConfig->section('files'),
            dirname(__DIR__, 4) . '/var/file',
        );
    }

    /**
     * Guard учёток.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IUserAccess Guard.
     *
     * @throws KernelException Если тип чужой.
     */
    private function userAccess(IServiceLocator $serviceLocator): IUserAccess
    {
        $userAccess = $serviceLocator->get(IUserContainer::class)->get(IUserAccess::class);
        if (!$userAccess instanceof IUserAccess) {
            throw new KernelException('PORT_TYPE', 'File requires IUserAccess');
        }

        return $userAccess;
    }

    /**
     * Шлюз ST.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ISmartTableGateway Шлюз.
     *
     * @throws KernelException Если нет шлюза.
     */
    private function smartTableGateway(IServiceLocator $serviceLocator): ISmartTableGateway
    {
        $smartTableGateway = $serviceLocator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$smartTableGateway instanceof ISmartTableGateway) {
            throw new KernelException('PORT_TYPE', 'File requires ISmartTableGateway');
        }

        return $smartTableGateway;
    }
}
