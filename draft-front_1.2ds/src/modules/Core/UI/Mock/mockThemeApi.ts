import type { IThemeApi } from '@/modules/Core/UI/Interface/Theme/IThemeApi';
import * as mock from '@/modules/Core/UI/Mock/mockThemes';

export const mockThemeApi: IThemeApi = {
  getState: mock.mockGetThemeState,
  createTheme: mock.mockCreateTheme,
  updateTheme: mock.mockUpdateTheme,
  deleteTheme: mock.mockDeleteTheme,
  setDefaultTheme: mock.mockSetDefaultTheme,
  setPageTheme: mock.mockSetPageTheme,
  clearPageTheme: mock.mockClearPageTheme,
};
