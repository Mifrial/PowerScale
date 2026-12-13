/**
 * Процедурный манекен: силуэт стоящей фигуры без пола и предметов.
 *
 * Один рисунок на сцену и на превью редактора: фигура в шаге «Отображение»
 * должна быть ровно той, что игрок увидит на карте.
 */
export const SCENE_MANNEQUIN_WIDTH = 128;
export const SCENE_MANNEQUIN_HEIGHT = 256;

/** Рисует манекен в одних координатах: рост фигуры равен высоте холста. */
export function drawSceneMannequin(context: CanvasRenderingContext2D): void {
  // Плащ: расширяется к полу, читается как фигура в рост.
  context.fillStyle = '#d7dde8';
  context.beginPath();
  context.moveTo(34, 256);
  context.quadraticCurveTo(20, 200, 32, 96);
  context.quadraticCurveTo(40, 72, 60, 66);
  context.lineTo(68, 66);
  context.quadraticCurveTo(88, 72, 96, 96);
  context.quadraticCurveTo(108, 200, 94, 256);
  context.closePath();
  context.fill();

  // Плечи и опущенные руки: силуэт не «столбик», а фигура.
  context.beginPath();
  context.moveTo(32, 96);
  context.quadraticCurveTo(24, 112, 26, 164);
  context.lineTo(34, 164);
  context.quadraticCurveTo(32, 116, 38, 100);
  context.closePath();
  context.fill();
  context.beginPath();
  context.moveTo(96, 96);
  context.quadraticCurveTo(104, 112, 102, 164);
  context.lineTo(94, 164);
  context.quadraticCurveTo(96, 116, 90, 100);
  context.closePath();
  context.fill();

  // Голова и шея: верх фигуры у края холста.
  context.fillStyle = '#e8eef7';
  context.fillRect(57, 52, 14, 18);
  context.beginPath();
  context.arc(64, 32, 25, 0, Math.PI * 2);
  context.fill();

  // Пояс и центральная складка: объём без второго цвета.
  context.strokeStyle = 'rgba(92, 104, 120, 0.55)';
  context.lineWidth = 4;
  context.beginPath();
  context.moveTo(38, 158);
  context.lineTo(90, 158);
  context.stroke();
  context.strokeStyle = 'rgba(92, 104, 120, 0.3)';
  context.lineWidth = 3;
  context.beginPath();
  context.moveTo(64, 96);
  context.lineTo(64, 250);
  context.stroke();

  // Ступни: якорь фигуры читается на кольце.
  context.fillStyle = '#b9c2d0';
  context.beginPath();
  context.ellipse(52, 250, 12, 6, 0, 0, Math.PI * 2);
  context.fill();
  context.beginPath();
  context.ellipse(76, 250, 12, 6, 0, 0, Math.PI * 2);
  context.fill();
}

const tintedImages = new Map<number, string>();

/**
 * Манекен, окрашенный как на карте, в виде data URL для DOM-превью.
 *
 * Сцена красит текстуру тинтом (умножение), повторяем то же умножение на
 * холсте: силуэт сохраняет объём, а не превращается в плоское пятно.
 */
export function sceneMannequinImage(color: number): string {
  const cached = tintedImages.get(color);
  if (cached !== undefined) {
    return cached;
  }
  if (typeof document === 'undefined') {
    return '';
  }

  const base = document.createElement('canvas');
  base.width = SCENE_MANNEQUIN_WIDTH;
  base.height = SCENE_MANNEQUIN_HEIGHT;
  const baseContext = base.getContext('2d');
  if (baseContext === null) {
    return '';
  }
  drawSceneMannequin(baseContext);

  const tint = document.createElement('canvas');
  tint.width = SCENE_MANNEQUIN_WIDTH;
  tint.height = SCENE_MANNEQUIN_HEIGHT;
  const tintContext = tint.getContext('2d');
  if (tintContext === null) {
    return '';
  }
  tintContext.fillStyle = `#${(color & 0xffffff).toString(16).padStart(6, '0')}`;
  tintContext.fillRect(0, 0, SCENE_MANNEQUIN_WIDTH, SCENE_MANNEQUIN_HEIGHT);
  tintContext.globalCompositeOperation = 'destination-in';
  tintContext.drawImage(base, 0, 0);

  baseContext.globalCompositeOperation = 'multiply';
  baseContext.drawImage(tint, 0, 0);

  const url = base.toDataURL('image/png');
  tintedImages.set(color, url);

  return url;
}
