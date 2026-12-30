import js from '@eslint/js';
import globals from 'globals';

export default [
  {
    ignores: [
      'build',
      'vendor',
      'tests/commercial/vendor',
      'tests/e2e/artifacts',
    ],
  },
  js.configs.recommended,
  {
    languageOptions: {
      ecmaVersion: 2022,
      globals: {...globals.browser, ...globals.node},
    },
  },
];
