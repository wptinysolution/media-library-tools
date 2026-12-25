/** OpenRouter's own routers. The first is the default (AiApi::DEFAULT_MODELS). */
export const FREE_ROUTER = 'openrouter/free';
export const AUTO_ROUTER = 'openrouter/auto';

/**
 * Stands in for the model while "Others (May Be Paid)" is chosen but no ID is entered.
 * It is not a valid ID, so the server keeps the saved model instead of quietly
 * falling back to the default.
 */
export const EMPTY_MODEL_ID = 'custom';

export type OpenRouterMode = 'free' | 'auto' | 'others';

/** The model option a saved model ID belongs to. Nothing saved means the default. */
export const openRouterMode = (model?: string): OpenRouterMode => {
    if (!model || model === FREE_ROUTER) return 'free';
    return model === AUTO_ROUTER ? 'auto' : 'others';
};

/** Result of the tsmlt_ai_check_openrouter_model action. */
export type OpenRouterModelCheck = {
    status: 'vision' | 'text_only' | 'invalid' | 'not_found' | 'unsupported' | 'unknown';
    message: string;
};

/** Clean a typed or pasted model ID; OpenRouter IDs are lowercase. */
export const normalizeModelId = (value: string): string => value.trim().toLowerCase();

/** Why a model ID cannot be used, or ''. Same rules as OpenRouterModels::format_error(). */
export const modelIdError = (model: string): string => {
    if (model.length > 120 || !/^~?[a-z0-9][a-z0-9._-]*\/[a-z0-9][a-z0-9._-]*(:[a-z0-9][a-z0-9-]*)?$/.test(model)) {
        return 'Enter the model ID as vendor/model, for example openai/gpt-4o-mini.';
    }
    if (model.endsWith(':batch')) {
        return 'Models ending in :batch need a different API and cannot be used here. Remove :batch from the ID.';
    }
    return '';
};
