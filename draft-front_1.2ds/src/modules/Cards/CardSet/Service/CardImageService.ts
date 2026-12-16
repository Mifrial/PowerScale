import { getFileApi, validateFileSelection } from '@/modules/Core/File/init';
import type { FileRecord } from '@/modules/Core/File/Dto/FileRecord';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import { getCardSetsApi } from '@/modules/Cards/CardSet/init';

/**
 * Адаптер загрузки картинок карт над Core/File и карточным URL.
 */
export class CardImageService {
  /**
   * Загружает файл и возвращает сводку без FileRecord.
   *
   * @param file Файл из input.
   * @param signal Сигнал отмены.
   */
  async upload(file: File, signal?: AbortSignal): Promise<CardFileSummary> {
    const record = await getFileApi().upload(file, signal);

    return this.toSummary(record);
  }

  /**
   * URL только что загруженного (ещё не сохранённого) файла.
   *
   * @param summary Сводка файла.
   */
  previewUrlForUploaded(summary: CardFileSummary): string {
    return getFileApi().getViewUrl(summary.publicId);
  }

  /**
   * Публичный URL сохранённой картинки карты.
   *
   * @param fileId Внутренний id файла.
   */
  getCardImageUrl(fileId: number): string {
    return getCardSetsApi().getCardImageUrl(fileId);
  }

  /**
   * Проверяет выбранный файл до загрузки.
   *
   * @param file Файл.
   * @param accept Допустимые типы.
   */
  validateSelection(file: File, accept: string[] = []): string | null {
    return validateFileSelection(file, { accept });
  }

  /**
   * Преобразует строку файла в безопасную сводку.
   *
   * @param record Строка файла.
   */
  toSummary(record: FileRecord): CardFileSummary {
    return {
      id: record.id,
      publicId: record.publicId,
      width: record.width,
      height: record.height,
      contentBox: record.contentBox,
    };
  }
}
