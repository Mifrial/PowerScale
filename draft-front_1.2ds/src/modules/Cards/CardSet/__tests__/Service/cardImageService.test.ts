import { describe, it, expect, beforeEach } from 'vitest';
import type { IFileApi } from '@/modules/Core/File/Interface/IFileApi';
import type { FileRecord } from '@/modules/Core/File/Dto/FileRecord';
import { registerFileApi } from '@/modules/Core/File/init';
import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import { registerCardSetsApi } from '@/modules/Cards/CardSet/init';
import { CardImageService } from '@/modules/Cards/CardSet/Service/CardImageService';
import type { ICardSetsApi } from '@/modules/Cards/CardSet/Interface/ICardSetsApi';

const record: FileRecord = {
  id: 12,
  publicId: 'a'.repeat(32),
  ownerId: 1,
  originalName: 'upload.png',
  mime: 'image/png',
  size: 10,
  width: 100,
  height: 200,
  contentBox: { x: 0, y: 0, width: 100, height: 200 },
  sha256: 'b'.repeat(64),
  isArchived: false,
  isDerived: false,
  archivedAt: null,
  createdAt: 1,
};

beforeEach(() => {
  serviceLocator.reset();
});

describe('CardImageService', () => {
  it('upload превращает FileRecord в CardFileSummary и даёт URL предпросмотра', async () => {
    const fileApi: IFileApi = {
      upload: async () => record,
      findPage: async () => ({ items: [], total: 0 }),
      findOwnImages: async () => ({ items: [], total: 0 }),
      get: async () => record,
      getViewUrl: (publicId) => `/api/file/${publicId}`,
    };
    registerFileApi(fileApi);
    const service = new CardImageService();
    const file = new File(['x'], 'upload.png', { type: 'image/png' });
    const summary = await service.upload(file);
    expect(summary).toEqual({
      id: 12,
      publicId: record.publicId,
      width: 100,
      height: 200,
      contentBox: record.contentBox,
    });
    expect(service.previewUrlForUploaded(summary)).toBe(`/api/file/${record.publicId}`);
  });

  it('getCardImageUrl идёт через ICardSetsApi, validateSelection проверяет тип', () => {
    const api = { getCardImageUrl: (fileId: number) => `/api/cards/image/${fileId}` } as unknown as ICardSetsApi;
    registerCardSetsApi(api);
    const service = new CardImageService();
    expect(service.getCardImageUrl(5)).toBe('/api/cards/image/5');
    expect(service.validateSelection(new File(['x'], 'a.txt', { type: 'text/plain' }), ['image/png'])).toContain(
      'не разрешён',
    );
    expect(service.validateSelection(new File(['x'], 'a.png', { type: 'image/png' }), ['image/png'])).toBeNull();
  });

  it('toSummary переносит поля без storagePath', () => {
    const summary = new CardImageService().toSummary(record);
    expect(summary).toEqual({
      id: 12,
      publicId: record.publicId,
      width: 100,
      height: 200,
      contentBox: { x: 0, y: 0, width: 100, height: 200 },
    });
    expect(summary).not.toHaveProperty('storagePath');
  });
});
