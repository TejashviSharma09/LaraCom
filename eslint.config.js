import js from '@eslint/js';
import tseslint from 'typescript-eslint';
import hooks from 'eslint-plugin-react-hooks';
export default tseslint.config(
  { ignores: ['public/build/**', 'node_modules/**', 'resources/js/**/*.jsx'] },
  { files: ['resources/js/**/*.{ts,tsx}'], extends: [js.configs.recommended, ...tseslint.configs.recommended],
    plugins: { 'react-hooks': hooks }, rules: {
      'react-hooks/rules-of-hooks': 'error', 'react-hooks/exhaustive-deps': 'warn',
      '@typescript-eslint/no-explicit-any': 'error'
    } }
);
