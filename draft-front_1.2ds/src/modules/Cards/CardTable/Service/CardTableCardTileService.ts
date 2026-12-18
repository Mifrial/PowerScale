import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardPreviewModel } from '@/modules/Cards/CardSet/Dto/CardPreviewModel';
import type { CardTableCardTileModel } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardTileModel';
import type { CardTableCardTileField } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardTileField';
import type { CardTableCardTileImage } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardTileImage';
import { CARD_TABLE_LIMITS } from '@/modules/Cards/CardTable/Constant/CardTableLimits';
import { getCardDefinitionViewService } from '@/modules/Cards/CardSet/init';
import { cardTableBoardService } from '@/modules/Cards/CardTable/Service/Instance/cardTableBoardService';
import { cardTableOverrideService } from '@/modules/Cards/CardTable/Service/Instance/cardTableOverrideService';

/**
 * Лёгкая модель плитки карты на доске: имя, картинка и статблок слота `corner`
 * из эффективного определения. Без DOM и без полного CardPreview.
 */
export class CardTableCardTileService {
  /**
   * Модель плитки по карте; зона находится по card.zoneId.
   *
   * @param detail Состояние стола.
   * @param card Экземпляр.
   * @param failedFileIds Уже неудачно загруженные файлы.
   */
  getTileModel(detail: CardTableDetail, card: CardInstanceView, failedFileIds: number[] = []): CardTableCardTileModel {
    const zone = detail.zones.find((entry) => entry.id === card.zoneId) ?? null;

    return this.getTileModelForZone(detail, zone, card, failedFileIds);
  }

  /**
   * Модель плитки для конкретной зоны.
   *
   * @param detail Состояние стола.
   * @param zone Зона карты.
   * @param card Экземпляр.
   * @param failedFileIds Уже неудачно загруженные файлы.
   */
  getTileModelForZone(
    detail: CardTableDetail,
    zone: CardTableZone | null,
    card: CardInstanceView,
    failedFileIds: number[] = [],
  ): CardTableCardTileModel {
    if (zone === null || !cardTableBoardService.isCardFaceVisible(zone, card)) {
      return this.buildBackModel(card);
    }
    const effective = cardTableOverrideService.applyToDefinition(card.definition, card.overrides, detail.manifest);
    if (effective === null) return this.buildBackModel(card);
    const viewService = getCardDefinitionViewService();
    const preview = viewService.build(effective, detail.manifest);
    const cornerFields =
      preview.form === 'image'
        ? []
        : viewService.getSlotFields(preview, 'corner').filter((field) => viewService.isDisplayField(field));
    const numericCodes = new Set(cornerFields.filter((field) => field.type === 'number').map((field) => field.code));
    const mapped = cornerFields
      .map((field) => ({
        code: field.code,
        title: field.title,
        text: field.type === 'bool' ? (field.booleanValue ? '✓' : '') : viewService.formatInlineField(field),
        icon: field.icon,
        color: field.color,
      }))
      .filter((field) => field.text !== '');
    const counterTypeCodes = new Set(
      detail.manifest.tokenTypes.filter((tokenType) => tokenType.active !== false).map((tokenType) => tokenType.code),
    );
    const showsCounterStats =
      mapped.length > 3 ||
      mapped.some(
        (field) => numericCodes.has(field.code) && card.counters.some((counter) => counter.type === field.code),
      );
    const counterStats = showsCounterStats
      ? mapped.filter((field) => numericCodes.has(field.code) && counterTypeCodes.has(field.code))
      : [];
    const statblock = mapped.filter((field) => !counterStats.includes(field));

    return {
      cardId: card.id,
      faceVisible: true,
      name: preview.name,
      form: preview.form,
      image: this.getImage(card, preview, failedFileIds, detail),
      statblock,
      counterStats,
      typeIcons: detail.manifest.types
        .filter((type) => preview.types.includes(type.code))
        .map((type) => type.icon ?? '')
        .filter((icon) => icon !== ''),
      rotated: card.rotated,
      isToken: card.isToken,
      destroyMarked: cardTableOverrideService.hasDestroyAtTurnEnd(card),
      counters: card.counters,
      overrideCount: card.overrides.filter((override) => override.field !== CARD_TABLE_LIMITS.destroyMarkerField)
        .length,
    };
  }

  /**
   * Есть ли у карты боевой статблок для плитки.
   *
   * @param detail Состояние стола.
   * @param card Экземпляр.
   */
  hasCornerStatblock(detail: CardTableDetail, card: CardInstanceView): boolean {
    return this.getTileModel(detail, card).statblock.length > 0;
  }

  /**
   * Поля статблока плитки в порядке манифеста.
   *
   * @param detail Состояние стола.
   * @param card Экземпляр.
   */
  getStatblockFields(detail: CardTableDetail, card: CardInstanceView): CardTableCardTileField[] {
    return this.getTileModel(detail, card).statblock;
  }

  private buildBackModel(card: CardInstanceView): CardTableCardTileModel {
    return {
      cardId: card.id,
      faceVisible: false,
      name: '',
      form: null,
      image: null,
      statblock: [],
      counterStats: [],
      typeIcons: [],
      rotated: card.rotated,
      isToken: card.isToken,
      destroyMarked: false,
      counters: [],
      overrideCount: 0,
    };
  }

  private getImage(
    card: CardInstanceView,
    preview: CardPreviewModel,
    failedFileIds: number[],
    detail: CardTableDetail,
  ): CardTableCardTileImage | null {
    const fallbacks = cardTableOverrideService.getImageFallbacks(card, detail.manifest, failedFileIds);
    const isFallback = (fileId: number | null): boolean =>
      fileId !== null && (failedFileIds.includes(fileId) || fallbacks.some((fallback) => fallback.fileId === fileId));
    const artField = preview.slots.find((slot) => slot.slot === 'art')?.fields.find((field) => field.isImage) ?? null;
    if (artField) {
      const fileId = artField.fileId ?? artField.summary?.id ?? null;
      if (fileId === null && artField.summary === null) return null;

      return {
        fileId,
        summary: artField.summary,
        isFallback: isFallback(fileId),
      };
    }
    const fileId = preview.imageId ?? preview.image?.id ?? null;
    if (fileId === null && preview.image === null) return null;

    return {
      fileId,
      summary: preview.image,
      isFallback: isFallback(fileId),
    };
  }
}
