import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { ICardGuidesApi } from '@/modules/Cards/CardRules/Interface/ICardGuidesApi';
import type { CardGuideSection } from '@/modules/Cards/CardRules/Dto/CardGuideSection';

/** Транспорт публичного чтения разделов правил игр. */
export class CardGuidesApi implements ICardGuidesApi {
  /**
   * @param engine Фасад HTTP-действий.
   */
  constructor(private readonly engine: Engine) {}

  /**
   * Возвращает активные разделы выбранной системы.
   *
   * @param ruleset Код системы правил.
   * @param signal Сигнал отмены.
   */
  async getSections(ruleset: string, signal?: AbortSignal): Promise<CardGuideSection[]> {
    const res = await this.engine.runAction<CardGuideSection[]>('cardGuide.list', { ruleset }, signal);
    if (res.success === true && Array.isArray(res.data)) return res.data;

    throw new ActionFailure(
      res.error?.code ?? 'INTERNAL',
      res.error?.message ?? 'Не удалось загрузить разделы правил',
      res.error?.details,
    );
  }
}
