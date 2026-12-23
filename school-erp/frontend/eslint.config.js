import js from '@eslint/js';
import hooks from 'eslint-plugin-react-hooks';
import globals from 'globals';
import ts from 'typescript-eslint';

// Every string a person reads must come from the en/hi files (UI_UX_GUIDELINES section 8).
const copy = 'Put user-facing text in src/shared/i18n and use t().';

export default ts.config(
  { ignores: ['dist', 'test-results', 'playwright-report'] },
  js.configs.recommended,
  ...ts.configs.recommended,
  { files: ['**/*.{ts,tsx,js}'], languageOptions: { globals: { ...globals.browser, ...globals.node } } },
  {
    files: ['src/**/*.{ts,tsx}'],
    ignores: ['src/**/*.test.{ts,tsx}'],
    plugins: { 'react-hooks': hooks },
    rules: {
      ...hooks.configs.recommended.rules,
      'no-restricted-syntax': ['error',
        { selector: 'JSXText[value=/[A-Za-z\\u0900-\\u097F]/]', message: copy },
        { selector: 'JSXAttribute[name.name=/^(aria-label|placeholder|title|label|alt|hint|description)$/] > Literal[value=/[A-Za-z]/]', message: copy },
      ],
    },
  },
);
