import type { ImageContentBox } from '@/modules/Core/File/Dto/ImageContentBox';

export interface CardFileSummary {
  id: number;
  publicId: string;
  width: number | null;
  height: number | null;
  contentBox: ImageContentBox | null;
}
