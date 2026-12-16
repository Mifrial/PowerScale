import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { ICardGuidesAdminApi } from '@/modules/Cards/CardRules/Interface/ICardGuidesAdminApi';
import type { CardGuideSection } from '@/modules/Cards/CardRules/Dto/CardGuideSection';
import type { CardGuideSectionCreateRequest } from '@/modules/Cards/CardRules/Dto/CardGuideSectionCreateRequest';
import type { CardGuideSectionUpdateRequest } from '@/modules/Cards/CardRules/Dto/CardGuideSectionUpdateRequest';

/** Транспорт админского чтения и записи разделов правил игр. */
export class CardGuidesAdminApi implements ICardGuidesAdminApi {
  /**
   * @param engine Фасад HTTP-действий.
   */
  constructor(private readonly engine: Engine) {}

  /**
   * Список всех разделов системы, включая выключенные.
   *
   * @param ruleset Код системы правил.
   * @param signal Сигнал отмены.
   */
  async getList(ruleset: string, signal?: AbortSignal): Promise<CardGuideSection[]> {
    const data = await this.run<CardGuideSection[]>('cardGuide.adminList', { ruleset }, signal);
    if (!Array.isArray(data)) throw new ActionFailure('INTERNAL', 'Некорректный список разделов правил');

    return data;
  }

  /**
   * Раздел по id.
   *
   * @param id Идентификатор.
   * @param signal Сигнал отмены.
   */
  async get(id: number, signal?: AbortSignal): Promise<CardGuideSection> {
    return this.requireSection(await this.run<CardGuideSection>('cardGuide.get', { id }, signal));
  }

  /**
   * Создаёт раздел.
   *
   * @param request Поля раздела.
   * @param signal Сигнал отмены.
   */
  async create(request: CardGuideSectionCreateRequest, signal?: AbortSignal): Promise<CardGuideSection> {
    return this.requireSection(await this.run<CardGuideSection>('cardGuide.create', request, signal));
  }

  /**
   * Обновляет раздел.
   *
   * @param request Поля правки.
   * @param signal Сигнал отмены.
   */
  async update(request: CardGuideSectionUpdateRequest, signal?: AbortSignal): Promise<CardGuideSection> {
    return this.requireSection(await this.run<CardGuideSection>('cardGuide.update', request, signal));
  }

  /**
   * Меняет активность раздела.
   *
   * @param id Идентификатор.
   * @param active Флаг.
   * @param signal Сигнал отмены.
   */
  async setActive(id: number, active: boolean, signal?: AbortSignal): Promise<CardGuideSection> {
    return this.requireSection(await this.run<CardGuideSection>('cardGuide.setActive', { id, active }, signal));
  }

  /**
   * Переставляет все разделы системы.
   *
   * @param ruleset Код системы правил.
   * @param ids Полная перестановка id.
   * @param signal Сигнал отмены.
   */
  async reorder(ruleset: string, ids: number[], signal?: AbortSignal): Promise<void> {
    const res = await this.engine.runAction<null>('cardGuide.reorder', { ruleset, ids }, signal);
    if (res.success === true && (res.data === null || res.data === undefined)) return;

    throw new ActionFailure(
      res.error?.code ?? 'INTERNAL',
      res.error?.message ?? 'Не удалось изменить порядок разделов',
      res.error?.details,
    );
  }

  private async run<T>(action: string, payload: unknown, signal?: AbortSignal): Promise<T> {
    const res = await this.engine.runAction<T>(action, payload, signal);
    if (res.success === true && res.data !== null && res.data !== undefined) return res.data;

    throw new ActionFailure(
      res.error?.code ?? 'INTERNAL',
      res.error?.message ?? 'Ошибка запроса разделов правил',
      res.error?.details,
    );
  }

  private requireSection(data: unknown): CardGuideSection {
    if (data === null || typeof data !== 'object') {
      throw new ActionFailure('INTERNAL', 'Некорректный ответ раздела правил');
    }

    return data as CardGuideSection;
  }
}
