import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { ICardRulesetsApi } from '@/modules/Cards/Card/Interface/ICardRulesetsApi';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';

/**
 * Транспорт публичного чтения систем правил.
 */
export class CardRulesetsApi implements ICardRulesetsApi {
  /**
   * @param engine Фасад HTTP-действий.
   */
  constructor(private readonly engine: Engine) {}

  /**
   * Возвращает активные системы правил.
   *
   * @param signal Сигнал отмены запроса.
   */
  async getRulesets(signal?: AbortSignal): Promise<RuleSetRecord[]> {
    const res = await this.engine.runAction<RuleSetRecord[]>('card.getRulesets', undefined, signal);
    if (res.success === true && Array.isArray(res.data)) {
      return res.data;
    }

    throw new ActionFailure(
      res.error?.code ?? 'INTERNAL',
      res.error?.message ?? 'Не удалось загрузить системы правил',
      res.error?.details,
    );
  }

  /**
   * Возвращает систему правил по коду, включая выключенную.
   *
   * @param code Код системы правил.
   * @param signal Сигнал отмены запроса.
   */
  async getRulesetByCode(code: string, signal?: AbortSignal): Promise<RuleSetRecord> {
    const res = await this.engine.runAction<RuleSetRecord>('card.getRulesetByCode', { code }, signal);
    if (res.success === true && res.data !== null && typeof res.data === 'object') {
      return res.data;
    }

    throw new ActionFailure(
      res.error?.code ?? 'INTERNAL',
      res.error?.message ?? 'Не удалось загрузить систему правил',
      res.error?.details,
    );
  }
}
