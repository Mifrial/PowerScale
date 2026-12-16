import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import { getCardRulesetsApi } from '@/modules/Cards/Card/init';

/**
 * Находит манифест системы правил, добирая выключенную через getRulesetByCode.
 */
export class ManifestLookupService {
  /**
   * Активные системы правил.
   *
   * @param signal Сигнал отмены.
   */
  async getActiveRulesets(signal?: AbortSignal): Promise<RuleSetRecord[]> {
    return getCardRulesetsApi().getRulesets(signal);
  }

  /**
   * Запись системы правил по коду (активная или выключенная).
   *
   * @param code Код системы.
   * @param signal Сигнал отмены.
   */
  async getRecord(code: string, signal?: AbortSignal): Promise<RuleSetRecord> {
    const active = await getCardRulesetsApi().getRulesets(signal);
    const found = active.find((record) => record.code === code);
    if (found) return found;

    return getCardRulesetsApi().getRulesetByCode(code, signal);
  }

  /**
   * Манифест по коду (активный или выключенный).
   *
   * @param code Код системы.
   * @param signal Сигнал отмены.
   */
  async getManifest(code: string, signal?: AbortSignal): Promise<RuleSetManifest> {
    return (await this.getRecord(code, signal)).manifest;
  }
}
