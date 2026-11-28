import { describe, expect, it } from 'vitest';
import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';
import { gameSceneErrorMessage } from '@/modules/Roleplay/Game/Service/GameSceneErrorMessages';

describe('gameSceneErrorMessage', () => {
  it('переводит отказы постановки в понятные подсказки', () => {
    expect(gameSceneErrorMessage(new Error('Game piece overlaps an obstacle'), 'fallback')).toBe(
      'Здесь стена, мебель или закрытый проём',
    );
    expect(gameSceneErrorMessage(new Error('Game piece is outside deploy zone'), 'fallback')).toBe(
      'Фигура должна стоять внутри зоны расстановки',
    );
  });

  it('не показывает английский текст незнакомой ошибки', () => {
    expect(gameSceneErrorMessage(new Error('Something went wrong'), 'Не удалось выполнить действие')).toBe(
      'Не удалось выполнить действие',
    );
  });

  it('отдельно обрабатывает отказ прав', () => {
    expect(gameSceneErrorMessage(new GameApiError('AUTH_DENIED', 'Permission denied'), 'fallback')).toBe(
      'Нет прав на это действие',
    );
  });
});
