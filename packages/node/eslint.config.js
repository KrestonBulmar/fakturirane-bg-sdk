import js from '@eslint/js';
import tseslint from 'typescript-eslint';

export default tseslint.config(
    {
        ignores: ['dist/', 'coverage/', 'src/generated/'],
    },
    js.configs.recommended,
    ...tseslint.configs.strict,
    {
        rules: {
            '@typescript-eslint/consistent-type-imports': 'error',
            eqeqeq: ['error', 'always'],
        },
    },
);
