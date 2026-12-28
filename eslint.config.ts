import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript';
import prettier from 'eslint-config-prettier';
import { createTypeScriptImportResolver } from 'eslint-import-resolver-typescript';
import { importX } from 'eslint-plugin-import-x';
import vue from 'eslint-plugin-vue';

export default defineConfigWithVueTs(
    vue.configs['flat/essential'],
    vueTsConfigs.recommended,
    {
        ignores: [
            'vendor',
            'node_modules',
            'public',
            'tailwind.config.js',
            'maizzle/.maizzle',
            'resources/js/components/ui/*',
            // Wayfinder regenerates these on every build with import order
            // matching PHP file scan, not alphabetical. Excluding them avoids
            // a perpetual fight between the generator and import-x/order.
            'resources/js/actions/**',
            'resources/js/routes/**',
        ],
    },
    {
        // Email templates carry Blade inside <Raw>, which is not a Vue expression.
        files: ['maizzle/**/*.vue'],
        rules: {
            'vue/no-parsing-error': 'off',
        },
    },
    {
        plugins: {
            'import-x': importX,
        },
        settings: {
            'import-x/resolver-next': [
                createTypeScriptImportResolver({
                    alwaysTryTypes: true,
                    project: './tsconfig.json',
                }),
            ],
        },
        rules: {
            'vue/multi-word-component-names': 'off',
            '@typescript-eslint/no-explicit-any': 'off',
            'no-restricted-imports': [
                'error',
                {
                    patterns: [
                        {
                            group: ['./*', '../*'],
                            message: "Import through the '@/' alias, e.g. '@/lib/utils'.",
                        },
                    ],
                },
            ],
            'import-x/order': [
                'error',
                {
                    groups: ['builtin', 'external', 'internal', 'parent', 'sibling', 'index'],
                    'newlines-between': 'always',
                    alphabetize: {
                        order: 'asc',
                        caseInsensitive: true,
                    },
                },
            ],
        },
    },
    {
        // Vite loads its config before the '@/' alias exists, so the config
        // reaches its own plugins in vite/ by a relative path.
        files: ['vite.config.ts'],
        rules: {
            'no-restricted-imports': 'off',
        },
    },
    prettier,
);
