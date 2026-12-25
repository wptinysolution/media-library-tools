/**
 * OpenRouter custom model IDs (src/js/Utils/openRouterModel.ts). The server
 * applies the same rules in OpenRouterModels::format_error().
 *
 *     node --test tests/js/
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { EMPTY_MODEL_ID, modelIdError, normalizeModelId, openRouterMode } from '../../src/js/Utils/openRouterModel.ts';

test('valid model IDs', () => {
    for (const id of ['openai/gpt-6-luna', 'google/gemma-4-31b-it:free', '~openai/gpt-latest', normalizeModelId(' OpenAI/GPT-6-Luna ')]) {
        assert.equal(modelIdError(id), '', id);
    }
});

test('invalid model IDs', () => {
    for (const id of ['', EMPTY_MODEL_ID, 'gpt-6-luna', 'https://openrouter.ai/openai/x', 'openai/..', 'openai/a b', `openai/${'a'.repeat(200)}`]) {
        assert.match(modelIdError(id), /vendor\/model/, id);
    }
    assert.match(modelIdError('openai/gpt-6-luna:batch'), /:batch/);
});

test('model mode', () => {
    assert.equal(openRouterMode(undefined), 'free');
    assert.equal(openRouterMode(''), 'free');
    assert.equal(openRouterMode('openrouter/free'), 'free');
    assert.equal(openRouterMode('openrouter/auto'), 'auto');
    assert.equal(openRouterMode('openai/gpt-6-luna'), 'others');
    assert.equal(openRouterMode('openrouter/auto-beta'), 'others');
    assert.equal(openRouterMode(EMPTY_MODEL_ID), 'others');
});
