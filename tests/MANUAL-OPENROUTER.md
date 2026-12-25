# Manual OpenRouter checks

The automated tests answer every request locally. These checks need a real
OpenRouter API key with a little credit and a low spending limit. Use a test
site and never commit the key.

## Settings

- [ ] Save a key: the card shows "API key saved" and the key is not in the page source or any AJAX response.
- [ ] Replace and remove the key.
- [ ] Switch between all four providers, save and reload: each keeps its key and model.
- [ ] New setup: Free Models (Auto) is selected. Save and reload each of the three options.
- [ ] Others Model, enter an ID, save, switch to Free Models (Auto), save, reload, switch back: the ID is still there.
- [ ] Others Model: a vision model, `deepseek/deepseek-chat` (text-only), an unknown ID, and one ending in `:batch`.
- [ ] With "Send Image to AI" on, the text-only model shows the warning and both automatic options show their image note.

## Generation

For Free Models (Auto), Auto Model, and Others Model with one free vision, one paid vision and one text-only model:

- [ ] Free: one suggestion for title, alt text, caption, description and filename.
- [ ] OpenRouter's activity page shows only free models, at no cost, for Free Models (Auto), and the routed model and its cost for Auto Model.
- [ ] Pro: 10 suggestions, numbered correctly, with no introduction text.
- [ ] Pro with the image: the text describes what is visible, not only the file name. The text-only model gives an error.
- [ ] Pro: custom instructions and a non-English content language are followed.
- [ ] Pro bulk: images, a PDF and an item with a missing file in one run.

## Errors

- [ ] Invalid key, no credit, and a spending limit that is already used up.
- [ ] Free Models (Auto) until it is rate limited.
- [ ] A model excluded by the account's privacy settings.
- [ ] OpenRouter's activity page shows no reasoning tokens for Others Model `openai/gpt-6-luna`.
