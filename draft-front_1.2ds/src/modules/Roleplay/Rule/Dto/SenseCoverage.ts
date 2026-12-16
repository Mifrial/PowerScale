/** Форма области чувства: круговая или сектор по взгляду. */
export interface SenseCoverage {
  shape: 'circle' | 'sector';
  /** Угол сектора в градусах; у круга 360. */
  angle: number;
}
