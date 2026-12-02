import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';

/**
 * Русские подсказки для отказов игровой сцены.
 *
 * Сервер отвечает кодами и короткими английскими сообщениями: клиент не
 * должен показывать их игроку как есть, иначе непонятно, что именно чинить.
 */
const MESSAGES: Record<string, string> = {
  'Game piece is outside board': 'Точка за пределами карты',
  'Game piece overlaps an obstacle': 'Здесь стена, мебель или закрытый проём',
  'Game piece overlaps another piece': 'Здесь уже стоит фигура',
  'Game piece deploy zone is missing': 'На сцене нет зоны расстановки',
  'Game piece is outside deploy zone': 'Фигура должна стоять внутри зоны расстановки',
  'Game piece board is not in scene': 'Поле не принадлежит этой сцене',
  'Game piece NPC is required': 'Выберите НПС',
  'Game piece NPC is not found': 'НПС не найден в игре',
  'Game piece NPC belongs to another game': 'НПС принадлежит другой игре',
  'Game piece kind is not addable': 'Этот вид фигуры нельзя добавить',
  'Game scene roster is locked': 'Состав сцены уже нельзя менять в этой фазе',
  'Game scene roster is duplicated': 'Этот участник уже добавлен в сцену',
  'Game scene roster entry is invalid': 'Некорректный участник сцены',
  'Game scene roster character is not in game': 'Персонаж не участвует в этой игре',
  'Game scene roster character is not active': 'Персонаж не активен в игре',
  'Game scene roster NPC is not found': 'НПС не найден',
  'Game scene roster NPC belongs to another game': 'НПС принадлежит другой игре',
  'Game scene is finished': 'Сцена завершена и доступна только для чтения',
  'Game scene policy cannot be changed in this phase': 'В этой фазе политику сцены менять нельзя',
  'Game scene policy is not supported': 'Такую политику сцены нельзя включить',
  'Game scene piece process is still open': 'Сначала завершите открытое действие фигуры',
  'Game scene piece move is unavailable in assisted scene': 'В проверяемой сцене фигуру двигают по маршруту с карты',
  'Game movement turn is not started': 'Бой ещё не начался',
  'Game movement actor is not active': 'Сейчас ходит другой участник',
  'Game movement distance is out of range': 'Дистанция не входит в вилку карточки',
  'Game movement direction is not allowed': 'Карточка не разрешает движение в эту сторону',
  'Game movement free turn is too large': 'Поворот больше свободного',
  'Game movement path is blocked': 'Путь перекрыт',
  'Game movement between boards or levels is not supported': 'Переходы между полями и уровнями пока не поддерживаются',
  'Game process is already open': 'Предыдущее движение ещё не завершено',
  'Game process step is not available': 'Этот шаг движения сейчас недоступен',
  'Game process step is invalid': 'Некорректный шаг процесса движения',
  'Game movement operation is missing or ambiguous': 'У карточки нет операции движения',
  'Game process interruption is invalid': 'Не удалось закрыть процесс движения',
  'Permission denied': 'Нет прав на это действие',
};

/** Текст ошибки сцены для пользователя. */
export function gameSceneErrorMessage(exception: unknown, fallback: string): string {
  if (exception instanceof GameApiError && exception.code === 'AUTH_DENIED') {
    return 'Нет прав на это действие';
  }

  const message = exception instanceof Error ? exception.message.trim() : '';
  if (message === '') return fallback;

  return MESSAGES[message] ?? fallback;
}
