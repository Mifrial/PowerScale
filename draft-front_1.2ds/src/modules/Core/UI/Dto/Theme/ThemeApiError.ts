/** Типизированный отказ темы с кодом конверта и деталями. */
export class ThemeApiError extends Error {
  constructor(
    public readonly code: string,
    message: string,
    public readonly details?: unknown,
  ) {
    super(message);
    this.name = 'ThemeApiError';
  }
}
