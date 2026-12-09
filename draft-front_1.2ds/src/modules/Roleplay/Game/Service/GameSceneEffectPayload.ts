import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePhpSceneVfxCue } from '@/modules/Roleplay/Game/Dto/GamePhpSceneVfxCue';
import type { GameSceneEffectRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneEffectRequest';

const TRIGGERS = new Set(['cast', 'hit', 'burst']);

const ANCHORS = new Set(['target', 'targets', 'caster', 'area']);

/** Ключ участника боя: `character:12` или `npc:3`. */
function entityKeyOf(value: unknown): CombatEntityKey | null {
  if (typeof value !== 'string') {
    return null;
  }
  const match = /^(character|npc):(\d+)$/.exec(value);

  return match === null ? null : (match[0] as CombatEntityKey);
}

/** Один эффект из вложения: чужая форма — null, а не «сыграем наугад». */
function cueOf(value: unknown): GamePhpSceneVfxCue | null {
  if (typeof value !== 'object' || value === null) {
    return null;
  }
  const row = value as Record<string, unknown>;
  const effectId = typeof row.effectId === 'string' ? row.effectId.trim() : '';
  const on = typeof row.on === 'string' ? row.on : '';
  const anchor = typeof row.anchor === 'string' ? row.anchor : '';
  if (effectId === '' || !TRIGGERS.has(on) || !ANCHORS.has(anchor)) {
    return null;
  }

  return {
    effectId,
    on: on as GamePhpSceneVfxCue['on'],
    anchor: anchor as GamePhpSceneVfxCue['anchor'],
    scale: typeof row.scale === 'number' && Number.isFinite(row.scale) ? row.scale : null,
    delay: typeof row.delay === 'number' && Number.isFinite(row.delay) ? row.delay : null,
  };
}

/**
 * Разбирает вложение чата с эффектами сцены.
 *
 * Вложение приходит из широковещательного сообщения, поэтому форма проверяется
 * как чужие данные: битое или чужое — пропуск, а не исключение в чате.
 *
 * @param payload Полезная нагрузка вложения.
 *
 * @returns Заказ сцене или null, если играть нечего.
 */
export function sceneEffectRequestOfPayload(payload: unknown): GameSceneEffectRequest | null {
  if (typeof payload !== 'object' || payload === null) {
    return null;
  }
  const row = payload as Record<string, unknown>;
  const trigger = typeof row.trigger === 'string' ? row.trigger : '';
  const casterKey = entityKeyOf(row.casterKey);
  if (!TRIGGERS.has(trigger) || casterKey === null || !Array.isArray(row.cues)) {
    return null;
  }

  const cues: GamePhpSceneVfxCue[] = [];
  for (const item of row.cues) {
    const cue = cueOf(item);
    if (cue !== null) {
      cues.push(cue);
    }
  }
  if (cues.length === 0) {
    return null;
  }

  const targetKeys: CombatEntityKey[] = [];
  if (Array.isArray(row.targetKeys)) {
    for (const item of row.targetKeys) {
      const key = entityKeyOf(item);
      if (key !== null) {
        targetKeys.push(key);
      }
    }
  }

  const castKey = typeof row.castKey === 'string' && row.castKey !== '' ? row.castKey : undefined;
  const fromKey = entityKeyOf(row.fromKey) ?? undefined;
  const radius =
    typeof row.radius === 'number' && Number.isFinite(row.radius) && row.radius > 0 ? row.radius : undefined;

  return {
    trigger: trigger as GameSceneEffectRequest['trigger'],
    cues,
    casterKey,
    targetKeys,
    ...(fromKey === undefined ? {} : { fromKey }),
    ...(radius === undefined ? {} : { radius }),
    ...(castKey === undefined ? {} : { castKey }),
  };
}
