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

  it('объясняет отказы смены политики', () => {
    expect(gameSceneErrorMessage(new Error('Game scene policy cannot be changed in this phase'), 'fallback')).toBe(
      'В этой фазе политику сцены менять нельзя',
    );
    expect(gameSceneErrorMessage(new Error('Game scene piece process is still open'), 'fallback')).toBe(
      'Сначала завершите открытое действие фигуры',
    );
    expect(gameSceneErrorMessage(new Error('Game scene piece move is unavailable in assisted scene'), 'fallback')).toBe(
      'В проверяемой сцене фигуру двигают по маршруту с карты',
    );
    expect(gameSceneErrorMessage(new Error('Game movement actor is not active'), 'fallback')).toBe(
      'Сейчас ходит другой участник',
    );
    expect(gameSceneErrorMessage(new Error('Game process is already open'), 'fallback')).toBe(
      'Предыдущее движение ещё не завершено',
    );
    expect(gameSceneErrorMessage(new Error('Game process step is not available'), 'fallback')).toBe(
      'Этот шаг движения сейчас недоступен',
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
