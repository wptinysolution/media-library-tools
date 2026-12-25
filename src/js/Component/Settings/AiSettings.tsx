import { useEffect, useState } from 'react';
import { useStore, type AiKeyProvider } from '@/js/Utils/store';
import SettingRow from '@/js/Component/Common/SettingRow';
import { checkOpenRouterModel } from '@/js/Utils/Data';
import { AUTO_ROUTER, EMPTY_MODEL_ID, FREE_ROUTER, modelIdError, normalizeModelId, openRouterMode, type OpenRouterMode, type OpenRouterModelCheck } from '@/js/Utils/openRouterModel';
import ProLabel from "@/js/Component/Badges/ProLabel";

const EyeIcon = () => (
    <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
    </svg>
);

const EyeOffIcon = () => (
    <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
    </svg>
);

// Kept in sync with AiApi::LOCALE_LANGUAGES on the PHP side.
const AI_LANGUAGES = [
    'English', 'German', 'French', 'Spanish', 'Italian', 'Dutch', 'Portuguese',
    'Polish', 'Swedish', 'Danish', 'Norwegian', 'Finnish', 'Czech', 'Slovak',
    'Hungarian', 'Romanian', 'Greek', 'Turkish', 'Russian', 'Ukrainian',
    'Arabic', 'Hebrew', 'Hindi', 'Bengali', 'Indonesian', 'Vietnamese',
    'Thai', 'Japanese', 'Korean', 'Chinese',
] as const;

type ModelOption = { id: string; label?: string };
type ModelCatalogue = {
    defaultModel: string;
    groups: { label: string; models: ModelOption[] }[];
    // Saved values no longer offered, with a note on what happens to them.
    legacy: Record<string, string>;
};

// Model IDs and defaults are kept in sync with AiApi::DEFAULT_MODELS and the
// retirement tables in AiApi.php (checked by tests/ModelCatalogueTest.php).
const MODEL_CATALOGUES: Record<Exclude<AiKeyProvider, 'openrouter'>, ModelCatalogue> = {
    // Chat Completions model list:
    // https://developers.openai.com/api/reference/resources/chat/subresources/completions/methods/create
    chatgpt: {
        defaultModel: 'gpt-6-luna',
        groups: [
            { label: 'GPT-6', models: [{ id: 'gpt-6-astra' }, { id: 'gpt-6.1-sol' }, { id: 'gpt-6-luna' }] },
            { label: 'GPT-5', models: [{ id: 'gpt-5.6-sol' }, { id: 'gpt-5.6-terra' }, { id: 'gpt-5.6-luna' }, { id: 'gpt-5.5' }] },
            { label: 'GPT-4o / GPT-4.1 (Legacy)', models: [{ id: 'gpt-4o-mini' }, { id: 'gpt-4o' }, { id: 'gpt-4.1' }, { id: 'gpt-4.1-mini' }] },
        ],
        legacy: {},
    },
    // https://ai.google.dev/gemini-api/docs/models and /deprecations
    gemini: {
        defaultModel: 'gemini-3.5-flash-lite',
        groups: [
            { label: 'Gemini 3', models: [{ id: 'gemini-3.5-flash-lite' }, { id: 'gemini-3.6-flash' }, { id: 'gemini-3.8-flash' }] },
            {
                label: 'Gemini 2.5 (only for Google accounts that used them before)',
                models: [{ id: 'gemini-2.5-flash' }, { id: 'gemini-2.5-flash-lite' }, { id: 'gemini-2.5-pro' }],
            },
        ],
        legacy: {
            'gemini-3.5-flash': 'deprecated — now uses gemini-3.6-flash',
            'gemini-3.7-flash': 'deprecated — now uses gemini-3.8-flash',
        },
    },
    // https://platform.claude.com/docs/en/about-claude/models/overview and /model-deprecations
    claude: {
        defaultModel: 'claude-haiku-5-5',
        groups: [
            { label: 'Claude 5.5', models: [{ id: 'claude-haiku-5-5' }, { id: 'claude-sonnet-5-5' }, { id: 'claude-opus-5-5' }] },
            {
                label: 'Claude 4',
                models: [{ id: 'claude-haiku-4-5-20251001', label: 'claude-haiku-4-5' }, { id: 'claude-sonnet-4-6' }, { id: 'claude-opus-4-6' }],
            },
        ],
        legacy: {
            'claude-sonnet-4-5': 'retires Nov 30, 2026 — then uses claude-sonnet-5-5',
            'claude-sonnet-4-5-20250929': 'retires Nov 30, 2026 — then uses claude-sonnet-5-5',
        },
    },
};

/**
 * Model dropdown for one provider. A saved model that is no longer offered
 * stays selected and is labelled, so the setting is never changed silently.
 */
function ModelSelect({ provider }: { provider: keyof typeof MODEL_CATALOGUES }) {
    const { options, setOptions } = useStore();
    const catalogue = MODEL_CATALOGUES[provider];
    const field = `ai_${provider}_model` as const;
    const value = (options[field] as string) || catalogue.defaultModel;
    const offered = catalogue.groups.flatMap((group) => group.models.map((model) => model.id));

    return (
        <select
            name={field}
            className="w-full max-w-md px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white"
            value={value}
            onChange={(e) => setOptions({ [field]: e.target.value })}
        >
            {!offered.includes(value) && (
                <option value={value}>{value} ({catalogue.legacy[value] ?? 'no longer offered'})</option>
            )}
            {catalogue.groups.map((group) => (
                <optgroup key={group.label} label={group.label}>
                    {group.models.map((model) => (
                        <option key={model.id} value={model.id}>
                            {(model.label ?? model.id) + (model.id === catalogue.defaultModel ? ' (default)' : '')}
                        </option>
                    ))}
                </optgroup>
            ))}
        </select>
    );
}

const MODEL_CHECK_TONES: Record<OpenRouterModelCheck['status'], string> = {
    vision: 'text-green-700',
    text_only: 'text-gray-600',
    invalid: 'text-red-700',
    not_found: 'text-red-700',
    unsupported: 'text-red-700',
    unknown: 'text-amber-700',
};

const OPENROUTER_MODES: { id: OpenRouterMode; label: string; description: string; imageNote?: string }[] = [
    {
        id: 'free',
        label: 'Free Models (Auto)',
        description: 'OpenRouter picks an available free model for each request. No model charges. Free models have low limits per minute and per day, can be slow, and may be unavailable at times.',
        imageNote: 'Only some free models accept images. If none is available, you will see an error and nothing is generated.',
    },
    {
        id: 'auto',
        label: 'Auto Model',
        description: 'OpenRouter picks a model for each request. Charges may apply: each request is billed to your OpenRouter account at the price of the model it picks.',
        imageNote: 'Not every model accepts images. If OpenRouter finds none that does, you will see an error and nothing is generated.',
    },
    {
        id: 'others',
        label: 'Others Model',
        description: 'You choose the model by its OpenRouter model ID. Pricing varies by model.',
    },
];

/**
 * OpenRouter model choice: the free router, the auto router, or any model by
 * ID. An entered ID is checked with OpenRouter so a missing or text-only model
 * is noticed before it is used.
 */
function OpenRouterModelField() {
    const { options, setOptions } = useStore();
    const saved = options.ai_openrouter_model ?? '';
    // Keeps the ID field open while an ID that starts like a router is typed.
    const [editingId, setEditingId] = useState(false);
    const mode: OpenRouterMode = editingId ? 'others' : openRouterMode(saved);
    const modelId = 'others' === mode && saved !== EMPTY_MODEL_ID ? saved : '';
    const formatError = modelId ? modelIdError(normalizeModelId(modelId)) : '';
    const [check, setCheck] = useState<OpenRouterModelCheck | null>(null);

    // Fresh statuses arrive after every save; show the saved choice then.
    useEffect(() => {
        setEditingId(false);
    }, [options.ai_key_status]);

    useEffect(() => {
        setCheck(null);
        if (!modelId || formatError) return;
        let stale = false;
        const timer = setTimeout(async () => {
            let result: OpenRouterModelCheck | null = null;
            try {
                result = await checkOpenRouterModel(normalizeModelId(modelId));
            } catch {
                // Handled below with a missing result.
            }
            if (stale) return;
            setCheck(result?.status ? result : { status: 'unknown', message: 'Could not check this model. You can still save it.' });
        }, 600);
        return () => {
            stale = true;
            clearTimeout(timer);
        };
    }, [modelId, formatError]);

    const chooseMode = (next: OpenRouterMode) => {
        setEditingId('others' === next);
        if ('others' === next) {
            setOptions({ ai_openrouter_model: options.ai_openrouter_custom_model || EMPTY_MODEL_ID });
        } else {
            setOptions({ ai_openrouter_model: 'free' === next ? FREE_ROUTER : AUTO_ROUTER });
        }
    };

    return (
        <div role="radiogroup" aria-label="OpenRouter model" className="w-full max-w-2xl space-y-3">
            {OPENROUTER_MODES.map(({ id, label, description, imageNote }) => {
                const selected = mode === id;
                return (
                    <div
                        key={id}
                        className={`rounded-lg border p-4 transition-colors ${selected ? 'border-blue-600 ring-1 ring-blue-600 bg-blue-50/40' : 'border-gray-200 bg-white'}`}
                    >
                        <label className="flex items-start gap-3 cursor-pointer">
                            <input
                                type="radio"
                                name="ai_openrouter_mode"
                                value={id}
                                className="mt-0.5! mr-0! shrink-0"
                                checked={selected}
                                onChange={() => chooseMode(id)}
                            />
                            <span className="min-w-0">
                                <span className="block text-sm font-semibold text-gray-900">
                                    {label}
                                    {'free' === id && <span className="ml-2 font-normal text-gray-500">Default</span>}
                                </span>
                                <span className="mt-1 block text-sm text-gray-500">{description}</span>
                            </span>
                        </label>
                        {selected && imageNote && options.ai_send_image && (
                            <p className="mt-3! mb-0! ml-7! text-sm text-amber-700">{imageNote}</p>
                        )}
                        {selected && 'others' === id && (
                            <div className="mt-3 ml-7 max-w-md space-y-2">
                                <input
                                    type="text"
                                    aria-label="OpenRouter model ID"
                                    aria-describedby="tsmlt-openrouter-model-help tsmlt-openrouter-model-status"
                                    autoComplete="off"
                                    spellCheck={false}
                                    className="w-full px-3 py-2 text-sm border border-gray-300 rounded-md bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                    placeholder="e.g. openai/gpt-4o-mini"
                                    value={modelId}
                                    onChange={(e) => {
                                        setEditingId(true);
                                        setOptions({ ai_openrouter_model: e.target.value.trim() || EMPTY_MODEL_ID });
                                    }}
                                />
                                <p id="tsmlt-openrouter-model-help" className="m-0! text-sm text-gray-500">
                                    Enter an OpenRouter model ID. You can use any supported free or paid model.{' '}
                                    <a href="https://openrouter.ai/models" target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:underline">
                                        Browse Available Models
                                        <span className="sr-only"> (opens in a new tab)</span>
                                    </a>
                                </p>
                                <div id="tsmlt-openrouter-model-status" aria-live="polite" className="text-sm">
                                    {!modelId && <p className="m-0! text-gray-500">Your current model stays in use until you save a valid ID.</p>}
                                    {formatError && <p className="m-0! text-red-700">{formatError}</p>}
                                    {modelId && !formatError && !check && <p className="m-0! text-gray-500">Checking model…</p>}
                                    {check && <p className={`m-0! ${MODEL_CHECK_TONES[check.status]}`}>{check.message}</p>}
                                </div>
                                {check?.status === 'text_only' && options.ai_send_image && (
                                    <p role="alert" className="m-0! rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                                        &quot;Send Image to AI&quot; is on, but this model cannot analyze images. Generating text for an image will fail with an error. Enter a model that accepts images, or turn off &quot;Send Image to AI&quot;.
                                    </p>
                                )}
                            </div>
                        )}
                    </div>
                );
            })}
        </div>
    );
}

const AI_PROVIDERS: { id: AiKeyProvider; name: string; byline: string; initials: string }[] = [
    { id: 'chatgpt', name: 'ChatGPT', byline: 'by OpenAI', initials: 'GP' },
    { id: 'gemini', name: 'Gemini', byline: 'by Google', initials: 'GE' },
    { id: 'claude', name: 'Claude', byline: 'by Anthropic', initials: 'CL' },
    { id: 'openrouter', name: 'OpenRouter', byline: 'Models from many companies', initials: 'OR' },
];

const KEY_STATUS_BADGES: Record<string, { label: string; className: string }> = {
    saved: { label: 'API key saved', className: 'bg-green-50 text-green-700 ring-green-600/20' },
    unreadable: { label: 'Key unreadable', className: 'bg-red-50 text-red-700 ring-red-600/20' },
    empty: { label: 'No API key', className: 'bg-gray-50 text-gray-600 ring-gray-500/20' },
};

const CheckIcon = () => (
    <svg className="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={3} d="M5 13l4 4L19 7" />
    </svg>
);

/**
 * Provider picker: one selectable card per provider, each a real radio
 * input (keyboard and screen-reader friendly) showing who makes it and
 * whether its API key is saved.
 */
function ProviderPicker() {
    const { options, setOptions } = useStore();
    const provider = options.ai_provider ?? 'gemini';

    return (
        <div role="radiogroup" aria-label="AI provider" className="grid grid-cols-1 sm:grid-cols-2 gap-3 w-full max-w-2xl">
            {AI_PROVIDERS.map(({ id, name, byline, initials }) => {
                const selected = provider === id;
                const badge = KEY_STATUS_BADGES[options.ai_key_status?.[id] ?? 'empty'] ?? KEY_STATUS_BADGES.empty;
                return (
                    <label key={id} className="relative block cursor-pointer">
                        <input
                            type="radio"
                            name="ai_provider"
                            value={id}
                            className="peer sr-only"
                            checked={selected}
                            onChange={() => setOptions({ ai_provider: id })}
                        />
                        <div
                            className={`h-full rounded-lg border bg-white p-4 transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-blue-500 peer-focus-visible:ring-offset-2 ${
                                selected ? 'border-blue-600 ring-1 ring-blue-600 bg-blue-50/40' : 'border-gray-200 hover:border-gray-300 hover:bg-gray-50'
                            }`}
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div className="flex items-center gap-3 min-w-0">
                                    <span
                                        aria-hidden="true"
                                        className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-xs font-semibold ${
                                            selected ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-600'
                                        }`}
                                    >
                                        {initials}
                                    </span>
                                    <span className="min-w-0">
                                        <span className="block text-sm font-semibold text-gray-900">{name}</span>
                                        <span className="block text-xs text-gray-500">{byline}</span>
                                    </span>
                                </div>
                                <span
                                    aria-hidden="true"
                                    className={`flex h-5 w-5 shrink-0 items-center justify-center rounded-full border ${
                                        selected ? 'border-blue-600 bg-blue-600 text-white' : 'border-gray-300 bg-white text-transparent'
                                    }`}
                                >
                                    <CheckIcon />
                                </span>
                            </div>
                            <div className="mt-3 flex items-center justify-between gap-2">
                                <span className={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset ${badge.className}`}>
                                    {badge.label}
                                </span>
                                {selected && <span className="text-xs font-medium text-blue-700">Active</span>}
                            </div>
                        </div>
                    </label>
                );
            })}
        </div>
    );
}

/** Shown under the provider cards while OpenRouter is selected, saved or not. */
function OpenRouterNotice() {
    const linkClass = 'font-medium text-blue-700 underline hover:text-blue-900';
    return (
        <div role="status" className="bg-blue-50 border border-blue-200 rounded-md px-4 py-3 mt-4 max-w-2xl">
            <p className="text-sm text-blue-900 m-0!">
                <strong>Use OpenRouter for Free AI Access</strong>
            </p>
            <p className="text-sm text-blue-800 mt-1! mb-0!">
                You can get a free API key from OpenRouter and start using free AI models with Media Library Tools. No paid subscription is required to get started. Free model availability and usage limits depend on OpenRouter.
            </p>
            <p className="flex flex-wrap gap-x-5 gap-y-1 text-sm mt-2! mb-0!">
                <a href="https://openrouter.ai/keys" target="_blank" rel="noopener noreferrer" className={linkClass}>
                    Get Your Free OpenRouter API Key
                    <span className="sr-only"> (opens in a new tab)</span>
                </a>
                <a href="https://openrouter.ai/docs/quickstart" target="_blank" rel="noopener noreferrer" className={linkClass}>
                    Read the OpenRouter Quickstart Guide
                    <span className="sr-only"> (opens in a new tab)</span>
                </a>
            </p>
        </div>
    );
}

const AI_PROMPT_FIELDS = [
    { key: 'ai_instruction_title', label: 'Title', placeholder: 'e.g. Always include the product colour.' },
    { key: 'ai_instruction_alt_text', label: 'Alt Text', placeholder: 'e.g. Describe the setting for screen readers.' },
    { key: 'ai_instruction_caption', label: 'Caption', placeholder: 'e.g. Keep it to one short sentence.' },
    { key: 'ai_instruction_description', label: 'Description', placeholder: 'e.g. Mention the material and intended use.' },
    { key: 'ai_instruction_filename', label: 'Filename', placeholder: 'e.g. Start with the product category.' },
] as const;

// Same for every key and provider, so it reveals nothing about the saved key.
const SAVED_KEY_PLACEHOLDER = '••••••••••••••••••••••••';

const AI_KEY_PLACEHOLDERS: Record<AiKeyProvider, string> = {
    chatgpt: 'sk-...',
    gemini: 'AIza...',
    claude: 'sk-ant-...',
    openrouter: 'sk-or-...',
};

/**
 * API key field. A saved key is never sent to the browser, so the field shows
 * only its status and offers Replace or Remove; a typed key is sent once on save.
 */
function ApiKeyField({ provider }: { provider: AiKeyProvider }) {
    const { options, setOptions } = useStore();
    const [showKey, setShowKey] = useState(false);
    const [replacing, setReplacing] = useState(false);

    const keyField = `ai_${provider}_key` as const;
    const removeField = `ai_${provider}_key_remove` as const;
    const status = options.ai_key_status?.[provider] ?? 'empty';
    const typed = (options[keyField] as string) || '';
    const removing = !!options[removeField];

    // Fresh statuses arrive after every save; leave "replace" mode then.
    useEffect(() => {
        setReplacing(false);
    }, [options.ai_key_status]);

    if (removing) {
        return (
            <div className="flex flex-wrap items-center gap-3 text-sm">
                <span className="text-gray-700">This API key will be removed when you save.</span>
                <button type="button" className="text-blue-600 hover:underline cursor-pointer" onClick={() => setOptions({ [removeField]: false })}>
                    Undo
                </button>
            </div>
        );
    }

    if ('saved' === status && !replacing && '' === typed) {
        return (
            <div className="w-full max-w-md space-y-2">
                <div className="flex items-center gap-3">
                    {/* A fixed placeholder: the saved key, and its length, never reach the browser. */}
                    <input
                        type="text"
                        readOnly
                        aria-label="Saved API key (hidden)"
                        className="w-full px-3 py-2 text-sm tracking-widest border border-gray-300 rounded-md bg-gray-50 text-gray-500 cursor-default"
                        value={SAVED_KEY_PLACEHOLDER}
                    />
                    <span className="shrink-0 inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full bg-green-100 text-green-800">
                        Saved
                    </span>
                </div>
                <div className="flex flex-wrap items-center gap-3 text-sm">
                    <button type="button" className="text-blue-600 hover:underline cursor-pointer" onClick={() => setReplacing(true)}>
                        Replace
                    </button>
                    <button type="button" className="text-red-600 hover:underline cursor-pointer" onClick={() => setOptions({ [removeField]: true })}>
                        Remove
                    </button>
                </div>
            </div>
        );
    }

    return (
        <div className="w-full max-w-md space-y-2">
            {'unreadable' === status && (
                <p className="m-0! text-sm text-red-700">
                    The saved API key can&apos;t be read, usually because this site&apos;s WordPress security keys changed. Enter the key again to keep using AI features.
                </p>
            )}
            <div className="relative w-full">
                <input
                    type={showKey ? 'text' : 'password'}
                    name={keyField}
                    autoComplete="off"
                    className="w-full px-3 py-2 pr-10 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                    placeholder={AI_KEY_PLACEHOLDERS[provider]}
                    value={typed}
                    onChange={(e) => setOptions({ [keyField]: e.target.value })}
                />
                <button type="button" onClick={() => setShowKey(v => !v)} className="absolute inset-y-0 right-0 flex items-center px-3 text-gray-400 hover:text-gray-600 cursor-pointer">
                    {showKey ? <EyeOffIcon /> : <EyeIcon />}
                </button>
            </div>
            {('saved' === status || 'unreadable' === status) && (
                <div className="flex gap-3 text-sm">
                    {'saved' === status && (
                        <button type="button" className="text-blue-600 hover:underline cursor-pointer" onClick={() => { setReplacing(false); setOptions({ [keyField]: '' }); }}>
                            Keep saved key
                        </button>
                    )}
                    {'unreadable' === status && (
                        <button type="button" className="text-red-600 hover:underline cursor-pointer" onClick={() => setOptions({ [keyField]: '', [removeField]: true })}>
                            Remove unreadable key
                        </button>
                    )}
                </div>
            )}
        </div>
    );
}

export default function AiSettings() {
    const { options, setOptions, setGeneralData } = useStore();

    const provider = options.ai_provider ?? 'gemini';
    const isPro = !!tsmltParams.hasExtended;

    return (
        <div className="bg-white rounded-lg border border-gray-200">
            <div className="px-6 py-5 border-b border-gray-200">
                <h3 className="text-xl m-0! font-semibold text-gray-900">AI Settings</h3>
            </div>
            <div className="p-6 space-y-6">
                <SettingRow label="AI Provider:">
                    <ProviderPicker />
                    <p className="text-sm text-gray-500 mt-3! mb-0!">
                        Choose the provider used for AI suggestions. Keys for every provider stay saved; only the active provider&apos;s key is used.
                    </p>
                    {provider === 'openrouter' && <OpenRouterNotice />}
                </SettingRow>

                {provider === 'chatgpt' && (
                    <>
                        <SettingRow label="ChatGPT API Key:" bordered>
                            <ApiKeyField provider="chatgpt" />
                        </SettingRow>
                        <SettingRow label="ChatGPT Model:" bordered>
                            <ModelSelect provider="chatgpt" />
                        </SettingRow>
                    </>
                )}

                {provider === 'gemini' && (
                    <>
                        <SettingRow label="Gemini API Key:" bordered>
                            <ApiKeyField provider="gemini" />
                        </SettingRow>
                        <SettingRow label="Gemini Model:" bordered>
                            <ModelSelect provider="gemini" />
                        </SettingRow>
                    </>
                )}

                {provider === 'claude' && (
                    <>
                        <SettingRow label="Claude API Key:" bordered>
                            <ApiKeyField provider="claude" />
                        </SettingRow>
                        <SettingRow label="Claude Model:" bordered>
                            <ModelSelect provider="claude" />
                        </SettingRow>
                    </>
                )}

                {provider === 'openrouter' && (
                    <>
                        <SettingRow label="OpenRouter API Key:" bordered>
                            <p className="text-sm text-gray-500 mt-0! max-w-2xl">
                                Access models from many AI companies with one OpenRouter API key. Quality, speed, cost and availability vary by model. If a model is slow or returns errors, try another one.
                            </p>
                            <ApiKeyField provider="openrouter" />
                        </SettingRow>
                        <SettingRow label="OpenRouter Model:" bordered>
                            <OpenRouterModelField />
                        </SettingRow>
                    </>
                )}

                <SettingRow label="Send Image to AI:" bordered>
                    <label className="inline-flex items-center gap-2 cursor-pointer">
                        <input
                            type="checkbox"
                            className="w-4 h-4 m-0! border-gray-300 text-blue-600 focus:ring-blue-500 rounded cursor-pointer"
                            checked={options.ai_send_image ?? false}
                            onChange={(e) => {
                                if ((options.ai_max_suggestion_count ?? 1) <= 1 && e.target.checked) {
                                    setGeneralData({ openProModal: true });
                                } else {
                                    setOptions({ ai_send_image: e.target.checked });
                                }
                            }}
                        />
                        <span className="text-base text-gray-900">Send image data to AI (uses more API tokens)</span>
                    </label>
                    <p className="text-sm text-gray-500 mt-0!">When enabled, the actual image is base64-encoded and sent to the AI for visual analysis. When disabled, the AI generates content using text context only: site title, tagline, filename, and attached post title.</p>
                    {(options.ai_max_suggestion_count ?? 1) <= 1 && (
                        <p className="text-sm text-amber-600">Sending image data requires Pro.</p>
                    )}
                </SettingRow>

                <SettingRow label="Number of Suggestions:" bordered>
                    <div className="flex items-center gap-3">
                        <select
                            className="w-24 px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white"
                            value={options.ai_suggestion_count ?? 5}
                            onChange={(e) => {
                                if ((options.ai_max_suggestion_count ?? 1) <= 1) {
                                    setGeneralData({ openProModal: true });
                                } else {
                                    setOptions({ ai_suggestion_count: parseInt(e.target.value, 10) });
                                }
                            }}
                        >
                            {Array.from({ length: 6 }, (_, i) => i + 5).map((n) => (
                                <option key={n} value={n}>{n}</option>
                            ))}
                        </select>
                        {(options.ai_max_suggestion_count ?? 1) <= 1 && <ProLabel /> }
                    </div>
                </SettingRow>

                <SettingRow label="Content Language:" bordered>
                    <select
                        name="ai_language"
                        className="w-full max-w-md px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white"
                        value={(options.ai_language as string) || ''}
                        onChange={(e) => setOptions({ ai_language: e.target.value })}
                    >
                        <option value="">Site language (default)</option>
                        {AI_LANGUAGES.map((lang) => (
                            <option key={lang} value={lang}>{lang}</option>
                        ))}
                    </select>
                    <p className="text-sm text-gray-500 mt-0!">Language used for AI-generated titles, alt text, captions and descriptions. &quot;Site language&quot; follows your WordPress language setting. AI-generated filenames always stay ASCII-safe (for example, ä becomes ae).</p>
                </SettingRow>

                <SettingRow label={<>Custom Instructions: {!isPro && <ProLabel />}</>} bordered>
                    <p className="text-sm text-gray-500 mt-0!">Optional. Each instruction is added to the built-in prompt when generating that field, so it takes precedence over the defaults. Leave a field empty to use the defaults.</p>

                    <div className="space-y-3 w-full max-w-md">
                        {AI_PROMPT_FIELDS.map(({ key, label, placeholder }) => (
                            <div key={key}>
                                <label className="block text-sm font-medium text-gray-700 mb-1">{label}</label>
                                <textarea
                                    name={key}
                                    rows={2}
                                    readOnly={!isPro}
                                    // Click only — firing on focus would open the modal when
                                    // tabbing past the field, interrupting keyboard users.
                                    onClick={() => { if (!isPro) setGeneralData({ openProModal: true }); }}
                                    className={`w-full px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500 ${isPro ? '' : 'bg-gray-100 text-gray-400 cursor-pointer'}`}
                                    placeholder={isPro ? placeholder : 'Custom instructions require Pro.'}
                                    value={(options[key] as string) || ''}
                                    onChange={(e) => {
                                        if (!isPro) {
                                            setGeneralData({ openProModal: true });
                                            return;
                                        }
                                        setOptions({ [key]: e.target.value });
                                    }}
                                />
                            </div>
                        ))}
                    </div>
                </SettingRow>
            </div>
        </div>
    );
}
