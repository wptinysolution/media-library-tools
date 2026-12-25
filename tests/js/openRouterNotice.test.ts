/**
 * The OpenRouter notice on the AI settings screen. Renders the real component
 * from the real store, compiled by the project's own Vite.
 *
 *     node --test tests/js/
 */
import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { createServer, type ViteDevServer } from 'vite';

const root = fileURLToPath(new URL('../..', import.meta.url));
const TITLE = 'Use OpenRouter for Free AI Access';

let server: ViteDevServer;
let render: (provider?: string) => string;

before(async () => {
    const memory = { getItem: () => null, setItem: () => {}, removeItem: () => {} };
    Object.defineProperty(globalThis, 'localStorage', { value: memory, configurable: true });
    Object.assign(globalThis, { tsmltParams: { hasExtended: false, ajaxUrl: '', tsmlt_wpnonce: '' } });
    server = await createServer({
        root,
        configFile: false,
        logLevel: 'silent',
        server: { middlewareMode: true, hmr: false, ws: false, watch: null },
        optimizeDeps: { noDiscovery: true },
        resolve: { alias: { '@': `${root}/src` } },
    });
    const { useStore } = await server.ssrLoadModule('/src/js/Utils/store.ts');
    const { default: AiSettings } = await server.ssrLoadModule('/src/js/Component/Settings/AiSettings.tsx');
    render = (provider) => {
        // The same call a provider card makes when it is clicked; nothing is saved.
        useStore.getState().setOptions({ ai_provider: provider });
        // Server rendering reads the store's initial state, so mirror the current one.
        useStore.getInitialState().options = useStore.getState().options;
        return renderToStaticMarkup(createElement(AiSettings));
    };
});

after(() => server?.close());

test('appears as soon as OpenRouter is selected and stays until another provider is', () => {
    assert.ok(!render('gemini').includes(TITLE));
    assert.ok(render('openrouter').includes(TITLE));
    assert.ok(render('openrouter').includes(TITLE));
    for (const provider of ['chatgpt', 'gemini', 'claude', undefined]) {
        assert.ok(!render(provider).includes(TITLE), String(provider));
    }
    assert.ok(render('openrouter').includes(TITLE));
});

test('links open the key page and the Quickstart in a new tab', () => {
    const html = render('openrouter');
    for (const [url, label] of [
        ['https://openrouter.ai/keys', 'Get Your Free OpenRouter API Key'],
        ['https://openrouter.ai/docs/quickstart', 'Read the OpenRouter Quickstart Guide'],
    ]) {
        const link = html.match(new RegExp(`<a href="${url}"[^>]*>${label}`))?.[0];
        assert.ok(link, label);
        assert.match(link, /target="_blank" rel="noopener noreferrer"/);
    }
});
