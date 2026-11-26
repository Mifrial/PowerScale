import type { BestiaryPackPickerSource } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackPickerSource';
import type { BestiaryPackAttachment } from '@/modules/Roleplay/Game/Dto/BestiaryPackAttachment';

/** Подключённые к игре вариации в виде источников для пикера существ. */
export function bestiaryPickerSources(attachments: BestiaryPackAttachment[]): BestiaryPackPickerSource[] {
  return attachments
    .filter((attachment) => attachment.active && attachment.packActive)
    .map((attachment) => ({
      variationId: attachment.id,
      packId: attachment.packId,
      packName: attachment.packName,
      spaceCode: attachment.spaceCode,
      revision: attachment.revision,
    }));
}
