# Manual OpenRouter checks

The automated tests answer every request locally. These checks need a real
OpenRouter API key with a little credit and a low spending limit. Use a test
site and never commit the key.

## Settings

- [ ] Save a key: the card shows "API key saved" and the key is not in the page source or any AJAX response.
- [ ] Replace and remove the key.
- [ ] Switch between all four providers, save and reload: each keeps its key and model.
- [ ] New setup: Free Models is selected. Save and reload each of the three options.
- [ ] Others (May Be Paid), enter an ID, save, switch to Free Models, save, reload, switch back: the ID is still there.
- [ ] Others (May Be Paid): a vision model, `deepseek/deepseek-chat` (text-only), an unknown ID, and one ending in `:batch`.
- [ ] With "Send Image to AI" on, the text-only model shows the warning and both automatic options show their image note.

## Generation

For Free Models, Auto Model (Paid), and Others (May Be Paid) with one free vision, one paid vision and one text-only model:

- [ ] Free: one suggestion for title, alt text, caption, description and filename.
- [ ] OpenRouter's activity page shows only free models, at no cost, for Free Models, and the routed model and its cost for Auto Model (Paid).
- [ ] Pro: 10 suggestions, numbered correctly, with no introduction text.
- [ ] Pro with the image: the text describes what is visible, not only the file name. The text-only model gives an error.
- [ ] Pro: custom instructions and a non-English content language are followed.
- [ ] Pro bulk: images, a PDF and an item with a missing file in one run.

## Errors

- [ ] Invalid key, no credit, and a spending limit that is already used up.
- [ ] Free Models until it is rate limited.
- [ ] A model excluded by the account's privacy settings.
- [ ] OpenRouter's activity page shows no reasoning tokens for Others (May Be Paid) `openai/gpt-6-luna`.
