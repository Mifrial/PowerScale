import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { ICardRulesetsAdminApi } from '@/modules/Cards/Card/Interface/ICardRulesetsAdminApi';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';

/**
 * Транспорт админского чтения и записи систем правил.
 */
export class CardRulesetsAdminApi implements ICardRulesetsAdminApi {
  /**
   * @param engine Фасад HTTP-действий.
   */
  constructor(private readonly engine: Engine) {}

  /**
   * Список всех систем, включая выключенные.
   *
   * @param signal Сигнал отмены.
   */
  async getList(signal?: AbortSignal): Promise<RuleSetRecord[]> {
    const data = await this.run<RuleSetRecord[]>('cardRuleset.getList', undefined, signal);
    if (!Array.isArray(data)) {
      throw new ActionFailure('INTERNAL', 'Не удалось загрузить системы правил');
    }

    return data;
  }

  /**
   * Система по id.
   *
   * @param id Идентификатор.
   * @param signal Сигнал отмены.
   */
  async get(id: number, signal?: AbortSignal): Promise<RuleSetRecord> {
    return this.requireRecord(await this.run<RuleSetRecord>('cardRuleset.get', { id }, signal));
  }

  /**
   * Создаёт систему.
   *
   * @param manifest Манифест.
   * @param signal Сигнал отмены.
   */
  async create(manifest: RuleSetManifest, signal?: AbortSignal): Promise<RuleSetRecord> {
    return this.requireRecord(await this.run<RuleSetRecord>('cardRuleset.create', { manifest }, signal));
  }

  /**
   * Обновляет систему.
   *
   * @param id Идентификатор.
   * @param manifest Манифест.
   * @param signal Сигнал отмены.
   */
  async update(id: number, manifest: RuleSetManifest, signal?: AbortSignal): Promise<RuleSetRecord> {
    return this.requireRecord(await this.run<RuleSetRecord>('cardRuleset.update', { id, manifest }, signal));
  }

  /**
   * Меняет активность системы.
   *
   * @param id Идентификатор.
   * @param active Флаг.
   * @param signal Сигнал отмены.
   */
  async setActive(id: number, active: boolean, signal?: AbortSignal): Promise<RuleSetRecord> {
    return this.requireRecord(await this.run<RuleSetRecord>('cardRuleset.setActive', { id, active }, signal));
  }

  private async run<T>(action: string, payload: unknown, signal?: AbortSignal): Promise<T> {
    const res = await this.engine.runAction<T>(action, payload, signal);
    if (res.success === true && res.data !== null) {
      return res.data;
    }

    throw new ActionFailure(
      res.error?.code ?? 'INTERNAL',
      res.error?.message ?? 'Ошибка запроса систем правил',
      res.error?.details,
    );
  }

  private requireRecord(data: unknown): RuleSetRecord {
    if (data === null || typeof data !== 'object') {
      throw new ActionFailure('INTERNAL', 'Некорректный ответ системы правил');
    }

    return data as RuleSetRecord;
  }
}
