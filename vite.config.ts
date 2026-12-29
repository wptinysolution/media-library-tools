import path from "path"
import tailwindcss from "@tailwindcss/vite";
import react from "@vitejs/plugin-react"
import { defineConfig } from "vite"
import { viteStaticCopy } from "vite-plugin-static-copy";
import type { Plugin } from "vite";
import type {OutputBundle} from "rolldown";

/**
 * Wraps one or more specific JS files in an IIFE.
 * @param targetFiles - A string or array of strings representing file names in the bundle
 */
export function wrapSpecificFilesInIIFE(targetFiles: string | string[]): Plugin {
    const files = Array.isArray(targetFiles) ? targetFiles : [targetFiles];
    return {
        name: "wrap-specific-files-in-iife",
        generateBundle(_options: unknown, bundle: OutputBundle) {
            for (const file of files) {
                const chunk = bundle[file];
                if (chunk && chunk.type === "chunk") {
                    chunk.code = `(() => {${chunk.code}})();`;
                }
            }
        },
    };
}

const wordpressLib = path.resolve(__dirname, 'src/js/lib/wordpress');

export default defineConfig(({ command }) => ({
    plugins: [
        react({
            include: '**/*.{jsx,tsx,js,ts}',
        }),
        tailwindcss(),
        viteStaticCopy({
            targets: [
                {
                    src: "src/images/",   // source folder
                    dest: "./",            // destination inside "assets/"
                }
            ],
        }),
        wrapSpecificFilesInIIFE([
            "js/backend/admin-settings.js"
        ]),
    ],
    build: {
        outDir: 'assets', // compiled files output
        chunkSizeWarningLimit: 5000, // Increase from default 500 kB
        rollupOptions: {
            onwarn(warning, warn) {
                if (warning.code === 'FILE_NAME_CONFLICT') return;
                warn(warning);
            },
            input: {
                'js/backend/admin-settings': path.resolve(__dirname, 'src/js/admin-settings.tsx')
             },
            output: {
                entryFileNames: "[name].js",
                assetFileNames: (assetInfo) => {
                    // Rollup 4+ uses `names` instead of deprecated `name`
                    const names = assetInfo.names || [];
                    const firstName = names[0] || ""; // handle array safely
                    if (firstName.endsWith(".css")) {
                        if (firstName.includes("settings")) {
                            // Force this CSS to admin/css folder
                            return "css/backend/admin-settings.css";
                        }
                        // Preserve original output structure
                        return "[name].css";
                    }
                    return "[name][extname]";
                },
            },
        },
    },
    resolve: {
        alias: [
            // Builds load React from WordPress instead of bundling a copy. Keep
            // in step with the script dependencies in AssetsController.php.
            ...(command === 'build' ? [
                { find: /^react$/, replacement: `${wordpressLib}/react.cjs` },
                { find: /^react-dom(\/client)?$/, replacement: `${wordpressLib}/react-dom.cjs` },
                { find: /^react\/jsx-runtime$/, replacement: `${wordpressLib}/jsx-runtime.cjs` },
            ] : []),
            { find: '@', replacement: path.resolve(__dirname, 'src') },
        ],
    },
}));