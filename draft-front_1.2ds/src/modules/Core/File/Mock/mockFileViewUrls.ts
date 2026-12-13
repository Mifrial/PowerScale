/**
 * Подмены URL мок-файлов.
 *
 * Фикстуры других модулей регистрируют здесь свои картинки, чтобы мок отдавал
 * осмысленное изображение вместо серой заглушки.
 */
const urls = new Map<string, string>();

/** Карта подмен: публичный id файла → адрес картинки. */
export const mockFileViewUrls = {
  /** Запоминает адрес файла. */
  set(publicId: string, url: string): void {
    urls.set(publicId, url);
  },

  /** Адрес подмены или null. */
  get(publicId: string): string | null {
    return urls.get(publicId) ?? null;
  },
};
