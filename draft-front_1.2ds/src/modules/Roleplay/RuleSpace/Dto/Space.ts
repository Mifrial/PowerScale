import type { PublishedRead } from '@/modules/Roleplay/RuleSpace/Enum/PublishedRead';

export interface Space {
  id: number;
  code: string;
  name: string;
  description: string;
  ownerId: number;
  publishedRead: PublishedRead;
  revision: number;
  active: boolean;
  createdAt: number;
  rulesCount: number;
  /** Дефолт потолка ОС для новых игр; null — лимит не задан. */
  osPointsLimit?: number | null;
  /** Дефолт потолка ОР для новых игр; null — лимит не задан. */
  orPointsLimit?: number | null;
  /** Дефолт потолка денег для новых игр; null — лимит не задан. */
  moneyLimit?: number | null;
  inheritedFromSpaceId?: number | null;
  inheritedRevision?: number | null;
  mergeBaseRevision?: number | null;
}
