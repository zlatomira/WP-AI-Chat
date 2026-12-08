
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
    plugins: [react()],

    base: './',

    build: {
        outDir: 'assets',
        emptyOutDir: true,
        cssCodeSplit: false,

        rolldownOptions: {
            input: 'src/main.tsx',
            output: {
                format: 'iife',
                name: 'WpAiAssistant',
                entryFileNames: 'chat.js',
                assetFileNames: (asset) =>
                    asset.names?.some((n) => n.endsWith('.css')) ? 'chat.css' : '[name][extname]',
                inlineDynamicImports: true,
            },
        },
    },
});
