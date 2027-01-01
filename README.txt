=== Media Library Tools - AI-Powered Rename, Clean & CSV Import/Export ===
Contributors: tinysolution, mehediihasan
Tags: rename, duplicate, compress images, csv export import, alt text
Requires at least: 6.5
Tested up to: 7.2
Stable tag: 2.5.2
Requires PHP: 7.4
License: GPLv3
License URI: http://www.gnu.org/licenses/gpl-3.0.html

AI-powered bulk rename, bulk edit metadata, compress images, find duplicates, clean up unused media, and more.

== Description ==

**Media Library Tools** is the most complete WordPress media management plugin available. It gives you full control over your media library — export your entire library to CSV, bulk-import metadata updates, rename files for better SEO, bulk edit alt text, compress JPEG, PNG, and WebP images and convert them to modern WebP/AVIF to speed up your site, find and remove duplicate images, clean up orphaned files, track where every image is used, and generate AI-powered metadata using ChatGPT, Gemini, Claude, or OpenRouter.

Whether you run a blog, WooCommerce store, or content-heavy site, Media Library Tools helps you keep your media library clean, organized, and SEO-optimized.

👉 [Documentation](https://wptinysolutions.com/docs/docs-category/media-library-tools/) | [Get Pro](https://www.wptinysolutions.com/tiny-products/media-library-tools/) 👈

[youtube https://www.youtube.com/watch?v=mpkeZ1-_AFU]

== Why Media Library Tools? ==

Most WordPress sites accumulate hundreds or thousands of media files over time — poorly named, missing alt text, duplicated across posts, and cluttered with orphaned files that waste disk space. Media Library Tools solves all of this from a single, intuitive admin interface:

* **SEO** — Rename files to keyword-rich slugs, bulk-fill missing alt text, and generate AI-optimized metadata.
* **Performance** — Compress images and generate modern WebP/AVIF copies to cut page weight, and delete duplicate images, rubbish files, and unnecessary image sizes to reduce server storage.
* **Organization** — Group media, track image usage across posts and pages, and filter by any column.
* **Automation** — Auto-rename on upload, auto-compress new uploads, auto-fill metadata from post titles, and inject missing alt text on the frontend.

== Free Features ==

= Media Table =
* View your entire media library in a fast, paginated, and filterable table
* Sort by filename, date, alt text, caption, and description
* Filter by date range, Group, status, or keyword search
* Inline single-item editing — title, alt text, caption, and description
* Bulk edit multiple items at once with a single save action
* Move selected images to trash or restore them; permanently delete when ready
* Copy file URL to clipboard with one click

= AI Content Generator =
* Generate SEO-optimized alt text, title, caption, description, and filename for any media file
* Supports four AI providers: **ChatGPT**, **Google Gemini**, **Anthropic Claude**, and **OpenRouter** (models from many AI companies with one API key)
* AI considers your site name, tagline, existing metadata, and attached post context for accurate, relevant results
* Free plan includes 1 AI suggestion per field

= Media File Renamer =
* Rename individual media files with SEO-friendly slugs directly from the rename table
* Bulk rename selected files using a custom name
* See the attached post for each file to make informed rename decisions
* Inline AI filename suggestions in the rename table
* Prefix and suffix apply automatically during bulk rename (Pro)

= Duplicate Image Finder =
* Scan your entire media library for duplicate files using MD5 hash comparison
* View duplicate groups with file count, individual file size, and total wasted space
* See exactly where each duplicate is used — in posts, pages, featured images, and custom fields
* Batch scanning with a visual progress bar — no timeouts on large libraries

= Rubbish File Finder (Media Library Cleaner) =
* Scan your WordPress uploads directory for orphaned files not registered in the media library
* Identify leftover files from deleted plugins, failed uploads, or manual file operations
* Filter rubbish files by file extension
* Mark files as "ignored" to exclude known safe files from future scan results
* Re-scan specific directories or clear the full scan history
* Automated background scanning via WordPress cron

= Image Usage Tracker (Used Where) =
* Track exactly where every image is used across your WordPress site
* Detect images in post content, featured images, Elementor data, and custom meta fields
* Batch scan the full site or enable passive frontend tracking to capture usage automatically
* Filter media by "Used" vs "Unused" status to find images that can be safely removed
* View a per-image breakdown: how many posts use it, which post types, and direct links

= Auto Metadata on Upload =
* Automatically set alt text, caption, and description when a new image is uploaded
* Choose between using the image filename or a custom default text as the alt text source

= SVG Upload Support =
* Safely upload SVG files with automatic sanitization — removes XSS vectors, remote references, and other security risks
* Proper width and height metadata generation for SVG files
* Maximum SVG file size: 500KB (filterable via `tsmlt_upload_max_svg_file_size`)

= Disable Image Sizes =
* Stop WordPress from generating unnecessary thumbnail sizes and save disk space
* Disable default sizes: Thumbnail, Medium, Large, Medium Large (768px), 1536×1536, 2048×2048, and the "Big" scaled size
* Works with sizes added by your theme or other plugins

= Media Groups =
* Organize your media library with a custom Groups taxonomy
* Assign media to Groups from the media table — per item in Edit Mode, or in bulk via Bulk Edit
* Choose whether a bulk assignment adds to, replaces, or removes the selected Groups
* Filter media by Group using the dropdown filter
* Import and export Group assignments with the `groups` CSV column
* Groups appear as clickable links in the native WordPress media list view

= Media Download Shortcode =
* Add styled download buttons anywhere on your site using a simple shortcode:
  `[tsmlt_download_button id='123' text='Download Now' class='my-btn' /]`
* Also supports direct file URLs:
  `[tsmlt_download_button url='https://example.com/file.pdf' text='Download PDF' /]`
* Forces a browser download prompt — works with images, PDFs, documents, audio, video, archives, and more

= Compress Images =
* Compress JPEG, PNG, and WebP images from a dedicated Compress Images page — no external service or API key required
* Compress everything that is left in one click, with real-time progress
* Three compression presets: **High Quality** (smallest visual change), **Balanced** (recommended), and **Maximum Compression** (largest savings)
* Compress or restore an individual image straight from its row in the Media Table
* Safe by design: each result is validated before it replaces the original, and a file is never made larger
* Runs on the server, so you can close the window and the job keeps going
* Free version compresses up to 20 images per run

= Convert to WebP/AVIF =
* Generate modern WebP copies of your JPEG and PNG images to cut page weight
* Converted files are saved next to the originals, which are never replaced
* Detects which formats your server can produce
* Delete or regenerate the generated files at any time
* Free version converts up to 20 images per run

= Regenerate Thumbnails =
* Regenerate every registered image size for your whole library in a single click
* Deletes orphaned thumbnail files for image sizes that are no longer registered
* Processes images in batches of 10 to avoid timeouts, with real-time progress and an error log
* Stop and restart at any time

= Empty Directories Cleanup =
* Detects empty directories left behind in your WordPress uploads folder after files are deleted or moved
* Delete directories one at a time or all at once

= CSV Export =
* Export Selected media items form "media table" library to a CSV file — IDs, slugs, URLs, titles, alt text, captions, descriptions, and custom meta fields
* Select which columns to include before exporting

[Documentation](https://www.wptinysolutions.com/docs/docs/media-library-tools/csv-export/#CSV-Export-Free-version)

== Pro Features ==

All free features, plus:

= CSV Import =
* Upload a CSV file to bulk-update existing media metadata or create new attachments from external URLs
* Supported columns: `ID`, `slug`, `url`, `rename_to`, `title`, `caption`, `description`, `alt_text`, `post_parent`, `menu_order`, `groups`, `custom_meta:_key`
* Batch processing with progress tracking — handles large libraries without timeouts
* Rename files during import using the `rename_to` column
* Assign media to Groups with the `groups` column (comma-separated group names; missing groups are created)
* Set the attached post and sort order with the `post_parent` and `menu_order` columns

[youtube https://www.youtube.com/watch?v=CxBf8m3dTpo]
[youtube https://www.youtube.com/watch?v=uQ1KQqTLFss]
[youtube https://www.youtube.com/watch?v=4o17Q5gRSXs]

= Duplicate Merge =
* Select which copy of a duplicate group to keep, then merge with one click
* All references to the deleted copies are automatically updated across:
  - Post content and excerpts
  - Featured images
  - Elementor page builder data
  - Custom post meta fields

= Rubbish File Pro Actions =
* **Bulk Delete** — delete all selected rubbish files with a single confirmation
* **Single Delete** — delete individual rubbish files with confirmation
* **Restore to Library** — import a rubbish file back into the WordPress media library, generating proper thumbnails and metadata
* **Ignore / Unignore** — mark files as safe to keep and exclude them from future scan results

= Bulk Rename by Post Title =
* Rename all selected media files based on their attached post or page title
* Prefix and suffix are automatically applied

= Bulk Rename by Product SKU =
* Rename WooCommerce product images using the product's SKU

= Bulk Rename by Alt Text =
* Rename media files using their existing alt text as the new filename

= Auto Rename on Upload =
* Automatically rename uploaded files based on the attached post title
* Or set a custom global rename pattern for all uploads

= Auto Metadata from Post Title =
* Automatically set alt text, caption, and description from the attached post title at upload time

= Rename Prefix & Suffix =
* Prepend and append custom text to every renamed filename
* Applies to all bulk rename strategies: by post title, SKU, alt text, and CSV import

= Auto Alt Text on Frontend =
* Automatically inject missing alt text into image tags when WordPress renders frontend pages
* Fallback strategy: post title → filename → custom default text
* Improves accessibility (WCAG 2.1) and SEO without editing every image manually

= Register Custom Image Sizes =
* Define custom image sizes (width, height, crop) that WordPress generates on every upload
* Sizes are prefixed with `tsmlt_` to avoid conflicts

= Compress Images Pro =
* **Unlimited compression** — no 20-image limit per run
* **Backup Original Images** — keep a copy of every original before it is replaced
* **Restore Original Images** — put any original and its backed-up thumbnails back with one click
* **Compress Generated Image Sizes** — also compress thumbnails and all other registered sizes
* **Custom Compression Quality** — set an exact quality value from 1 to 100
* **Automatic Compression on Upload** — new uploads are compressed automatically
* **Compression history** — see sizes, percentage saved, engine, quality, and date for each image

= Convert to WebP/AVIF Pro =
* **AVIF conversion** — the smallest modern format, typically 20–30% below WebP
* **Unlimited conversion** — no 20-image limit per run
* **Convert generated image sizes** — also produce thumbnails and custom registered sizes in each format
* **Custom quality per format** — set WebP and AVIF quality independently
* **Automatic conversion on upload** — new uploads get their modern copies straight away

= Enhanced AI Features =
* Send the actual image to the AI provider for visual analysis — get far more accurate alt text and captions
* Up to 10 AI suggestions per field to choose from (vs. 1 in the free version)

== AI Content Generator – Supported Models ==

= ChatGPT =
GPT-6 Astra, GPT-6.1 Sol, GPT-6 Luna, GPT-5.6, GPT-5.5, GPT-4o, GPT-4o Mini, GPT-4.1, and more

= Google Gemini =
Gemini 3.5 Flash-Lite (default), Gemini 3.6 Flash, Gemini 3.8 Flash. Gemini 2.5 Flash, 2.5 Flash-Lite and 2.5 Pro remain available for Google accounts that have used them before; Google limits them for new accounts.

= Anthropic Claude =
Claude Haiku 5.5 (default), Claude Sonnet 5.5, Claude Opus 5.5, Claude Haiku 4.5, Claude Sonnet 4.6, Claude Opus 4.6

= OpenRouter =
* **Free Models** (default) — OpenRouter picks an available free model for each request
* **Auto Model (Paid)** — OpenRouter picks a model for each request; charges may apply
* **Others (May Be Paid)** — any supported OpenRouter model, free or paid, by its model ID

**What the AI generates:**

* **Title** — 3 to 8 words, title case
* **Alt Text** — SEO-friendly, WCAG 2.1 accessible, maximum 125 characters
* **Caption** — 1 to 2 sentence engaging description
* **Description** — 2 to 4 sentence SEO-optimized description
* **Filename** — lowercase, hyphenated, maximum 50 characters

== Media File Rename — SEO Benefits ==

Descriptive, keyword-rich filenames help search engines understand your images, improving rankings in Google Image Search and general web search. Well-named files also make your media library easier to navigate and audit over time.

**Before renaming, we strongly recommend:**

1. Practice on a staging environment first
2. Back up your database and files before any bulk rename operation
3. Test renaming a single file before running bulk actions
4. Clear your site and CDN cache after renaming to prevent broken references

== Frequently Asked Questions ==

= How do I view and manage all my media files in one place? =
Go to **Media > Media Tools > Media Table**. It lists your entire library with thumbnail, filename, title, alt text, caption, description, attached post, and file type. Sort by column, filter by date, Group, or keyword, and run bulk actions on selected items.

= How do I inline-edit a single media item's metadata? =
Click **Enable Edit Mode** on any row in the Media Table, edit the title, alt text, caption, or description, and save.

= How do I bulk edit alt text, title, caption, and description for multiple images at once? =
Select the images in the Media Table, choose **Bulk Edit** from the Bulk Actions dropdown, and click Apply. The values you enter are applied to all selected items in one save.

= Can I bulk edit media metadata based on the attached post title? (Pro) =
Yes. Select images in the Media Table, choose **Bulk Edit by Post Title** from the Bulk Actions dropdown, and click Apply. Alt text, caption, and description are filled in from the title of the attached post or page.

= How do I move media files to trash or delete them permanently? =
Select items in the Media Table, then choose **Move to Trash** or **Delete Permanently** from the Bulk Actions dropdown. Trashed items can be restored at any time before you empty the trash.

= How do I create and assign media Groups? =
Create Groups under **Media > Groups**. Assign them to one item in Edit Mode, to several items with **Bulk Edit** (add to, replace, or remove), or through CSV import (Pro) using the `groups` column. You can then filter the Media Table by Group.

= How do I copy a media file URL quickly? =
Click the copy icon next to the filename in the Media Table.

= How do I rename a WordPress media file for better SEO? =
Go to **Media > Media Tools > Media Rename**, type a new SEO-friendly name in the filename field (no extension needed), and save. The plugin updates the file on disk, the database record, post content references, featured images, and Elementor data automatically.

= How do I bulk rename multiple media files at once? =
In the Media Rename table, select the files, then click **Bulk Rename** in the header. Choose a rename strategy — custom name, post title, SKU, or alt text — and confirm.

= Can I rename files based on the attached post title? (Pro) =
Yes. Select images in the Media Rename table, click **Bulk Rename**, and choose **Rename Based on Attached Post Title**. Prefix and suffix settings are applied automatically.

= Can I rename files based on WooCommerce product SKU? (Pro) =
Yes, on WooCommerce sites. In the Bulk Rename modal, choose **Rename Based on Product SKU**. Each image is renamed using the SKU of its attached WooCommerce product.

= Can I rename files based on their existing alt text? (Pro) =
Yes. Choose **Rename Based on Alt Text** in the Bulk Rename modal. The plugin uses each image's current alt text as the new filename.

= Can I add a prefix or suffix to all renamed files? (Pro) =
Yes. Set them in **Settings > Renamer Settings**. They are added during every bulk rename — by post title, SKU, alt text, or CSV import.

= Can WordPress automatically rename files when they are uploaded? (Pro) =
Yes. Enable **Auto Rename on Upload** in **Settings > Renamer Settings**, and use either the attached post title or a custom rename pattern for every upload.

= Does renaming a file break existing links or images on my site? =
No. The plugin automatically updates the database record, `<img>` tags in post content, featured images, Elementor data, and custom meta fields. We still recommend testing on a staging site first and clearing your cache after any bulk rename.

= How do I compress images in my WordPress media library? =
Go to **Media > Media Tools > Compress Images**, pick a compression level, and click the compress button to process all remaining images. To compress a single image, use the **Compress image** link on its row in the Media Table.

= Which image formats can be compressed? =
JPEG, PNG, and WebP. Other file types are ignored and never modified.

= Does compression need an API key or an external service? =
No. Compression happens on your own server using ImageMagick if available, otherwise GD. Your images are never uploaded anywhere.

= What do the compression levels mean? =
**High Quality** has the smallest visual change. **Balanced** is the recommended default and usually saves a significant amount with no visible quality loss. **Maximum Compression** produces the smallest files, but quality loss may be visible on detailed images. Pro users can also set an exact quality from 1 to 100.

= Will compression ever make my images larger or corrupt them? =
No. Every image is compressed to a temporary file, validated, and compared with the original. If the result is not smaller, the original is kept and the image is marked **skipped** — a normal outcome for files that are already optimised.

= How many images can I compress in the free version? =
Up to 20 images per run, and you can run it as many times as you like. Pro removes the limit.

= Can I get my original images back after compressing? (Pro) =
Yes, if **Backup Original Images** was enabled before the compression ran. Use the **Restore original** link on the image's row. Backups are stored in your uploads folder and never deleted automatically. Without a backup, there is nothing to restore from.

= Does it compress thumbnails and other image sizes too? (Pro) =
Yes, when **Compress Generated Image Sizes** is enabled (off by default). Thumbnail, medium, large, and any custom registered sizes are then compressed as well.

= Can new uploads be compressed automatically? (Pro) =
Yes. Enable **Automatic Compression on Upload** in **Media Settings > Compress Images** (off by default). It runs after WordPress has generated all image sizes, and an upload never fails because of it.

= What happens if my server has neither ImageMagick nor GD? =
The feature disables itself, explains why, and modifies nothing. This is rare, because WordPress itself needs one of these to create thumbnails.

= Do I have to keep the browser open while images compress? =
No. Compression runs on the server, so the job continues after you close the window. Reopening it shows the run in progress.

= Will compressing images break my site or change image URLs? =
No. Filenames, URLs, and image dimensions all stay exactly the same — only the file contents are optimised.

= How do I convert my images to WebP or AVIF? =
Go to **Media > Media Tools > Convert to WebP/AVIF**, choose the formats you want, and start the conversion. The page shows how many images are convertible, done, and remaining.

= Does converting replace my original images? =
No. `image.jpg` stays where it is and `image.webp` is created next to it. Your media library keeps one entry per image.

= What is the difference between Compress and Convert? =
Compress replaces an image with a smaller file in the same format. Convert leaves the original untouched and adds a copy in a modern format. They work well together: compress first, then convert.

= Which is better, WebP or AVIF? =
AVIF files are usually 20–30% smaller, but take longer to generate and need a slightly newer browser. WebP is supported almost everywhere. You can generate both.

= Why is AVIF greyed out? =
Either your server's image library was built without AVIF support, or AVIF conversion is a Pro feature on your licence. The page states which of the two applies.

= How do my visitors receive the converted files? =
This feature creates the files; it does not change how your site delivers images. To serve them, use a plugin or a server rule that offers the modern format when the browser supports it.

= Can I remove the converted files later? =
Yes. Deleting a conversion removes every generated file for that image and leaves the original untouched. You can regenerate them at any time.

= How do I find duplicate images in my WordPress media library? =
Go to **Media > Media Tools > Duplicates** and click **Scan for Duplicates**. The plugin compares files by MD5 hash, so it finds exact duplicates regardless of filename. Each group shows the number of copies, file size, and total wasted disk space.

= Can I see where duplicate images are being used before deleting them? =
Yes. Every copy is listed with its filename, path, and the posts and pages that use it, with direct links.

= What happens when I merge duplicate images? (Pro) =
Click **Merge** in the duplicate group, select the copy to keep, and confirm. The other copies are deleted, and references to them in post content, excerpts, featured images, Elementor data, and custom post meta are updated to the kept copy.

= Is merging duplicates reversible? =
No. The other copies are permanently removed from disk and the media library. Check which copy to keep and back up your site before merging.

= What is a rubbish file? =
A file that exists in your WordPress uploads directory but is not registered in the media library — typically left over from deleted plugins, failed uploads, manual FTP operations, theme switches, or old image sizes.

= How do I scan for rubbish files? =
Go to **Media > Media Tools > Rubbish Files**, click **Find Rubbish Files**, select the directories to scan, and click Start. The scan runs in batches via WordPress cron. You can filter the results by file type.

= Is it safe to delete rubbish files? =
Usually, but not always. Some themes and plugins keep files in the uploads directory without registering them, such as plugin data, backup exports, or page builder files. Always review the list before deleting, and use **Ignore** to exclude files you want to keep from future scans.

= How do I delete or restore rubbish files? (Pro) =
Use **Bulk Delete** or **Single Delete** to remove files, **Restore to Library** to import a file back into the media library with thumbnails and metadata, or **Ignore** to exclude it from future scans.

= Can rubbish files be deleted automatically during the scan? (Pro) =
Yes. Enable **Instant delete rubbish file during scan** in the directory scan modal before starting. Files are deleted as soon as they are found, and this is irreversible.

= How do I find out where a specific image is being used on my WordPress site? =
Go to **Media > Media Tools > Used Where** and click **Scan All Posts**. When the scan finishes, click any image to see every post it appears in, with post type, usage type, and a direct View link.

= How do I find unused images that are safe to delete? =
Run a scan in **Used Where**, then click the **Unused** tab. It lists all media files that were not found in any post, page, or custom field. Verify them manually before deleting.

= Can I delete unused images in bulk? =
Yes. On the **Unused** tab, select the images and click **Delete N images**. After you confirm the warning, they are permanently deleted from the media library and disk.

= What types of image usage does the scanner detect? =
Images in post content (`<img>` tags and URLs), featured images, Elementor widget data, and custom post meta fields containing image URLs or IDs. You can also enable **Frontend Tracking** in Settings to capture additional usage as visitors browse your site.

= Does the unused image list update in real time? =
No. It reflects the last completed scan. Click **Re-scan** after publishing content or changing your media library.

= Can WordPress automatically fill in alt text when I upload an image? =
Yes. In **Settings > Alt Text Settings**, enable **Use Image Name as Alt Text** or **Custom Text**. Every newly uploaded image then gets its alt text automatically.

= Can alt text, caption, and description be auto-filled from the attached post title at upload? (Pro) =
Yes. Enable **Default Alt Text Based on Post Title**, and the matching caption and description options, in Settings. Images uploaded directly inside a post or page then take those fields from the post title.

= Can missing alt text be automatically injected on the frontend without editing every image? (Pro) =
Yes. Enable **Auto Inject Alt Text** in **Settings > Renamer Settings**. Missing `alt` attributes are filled in when the page renders, in this order: post title → filename → custom default text. Your media records are not changed.

= How does the AI content generator work? =
In **Settings > AI Settings**, select a provider, enter your API key, and choose a model. Then click the **AI** button on any item in the **Media Table** or **Media Rename** table. The plugin sends the file metadata (and the image itself in Pro) to the AI and returns suggestions for title, alt text, caption, description, and filename.

= Which AI providers and models are supported? =
**ChatGPT**, **Google Gemini**, **Anthropic Claude**, and **OpenRouter**. The models are listed under "Supported Models" in the plugin description, and you can switch at any time in Settings. If a ChatGPT, Gemini or Claude model you saved is retired, the plugin switches to the provider's recommended replacement and the settings page shows the change. Your OpenRouter choice is never changed: if a model is unavailable, you get an error and choose another yourself.

= How do I set up OpenRouter? =
OpenRouter is the selected provider on new installs. Sites that update keep the provider they already use.

1. Create an account at [openrouter.ai](https://openrouter.ai/) and [create a free API key](https://openrouter.ai/keys). The [Quickstart guide](https://openrouter.ai/docs/quickstart) explains the basics. Free models need no credit; for paid models, add credit and set a spending limit on the key.
2. Go to **Settings > AI Settings**, select **OpenRouter**, and paste the key.
3. Choose a model option and save.

= Which OpenRouter model option should I choose? =
* **Free Models** is the default. OpenRouter picks an available free model at random for each request, so results vary, and never a paid one. Free models have low limits: at the time of writing, 20 requests per minute and 50 per day, or 1,000 per day once you have bought at least 10 credits. Large bulk runs can reach these limits.
* **Auto Model (Paid)** lets OpenRouter pick the model for each request. It is not free: each request is billed at the price of the model it picks.
* **Others (May Be Paid)** uses the model ID you enter, free or paid. Copy it from [openrouter.ai/models](https://openrouter.ai/models), which the **Browse Available Models** link opens. An example is `openai/gpt-4o-mini`. Prices are shown there. Endings such as `:free` work; `:batch` models do not.

The plugin never moves you from one option to another.

= Can OpenRouter analyze my images? (Pro) =
Yes, when the model accepts images. With **Free Models** and **Auto Model (Paid)**, OpenRouter looks for a model that does; only some free models qualify, so there may be none available. With **Others (May Be Paid)**, the plugin checks the model ID you enter and warns you if it is text-only. If the model cannot analyze images, you get an error and the image is not sent to it. To generate from text context only, turn off **Send Image to AI**.

= OpenRouter shows an error. What should I do? =
* **Rejected the API key** — copy the key again from OpenRouter and replace it in the settings.
* **Not enough credit** — add credit at OpenRouter.
* **Blocked this request** — check the key's spending limit and permissions, and your guardrails, at OpenRouter.
* **Model not available** — check the model ID and your OpenRouter privacy settings, which can rule out some providers, or choose another model.
* **No free model available** — free models come and go. Try again later or choose another option.
* **Cannot analyze images** — choose a model that accepts images, or turn off **Send Image to AI**.
* **Rate limit reached** — wait and try again. Free models have low limits per minute and per day.
* **Took too long or temporarily unavailable** — try again, or choose another model.
* **Token limit reached** — ask for fewer suggestions, or choose another model.

= What is the difference between free and Pro AI generation? =
The free version returns 1 suggestion per field. **Pro** returns up to 10 and supports **Image Vision**, which sends the image itself to the AI provider for more accurate alt text and captions.

= Does AI generation send my images to a third-party server? =
In the free version, only text metadata (filename, existing alt text, post title, site name) is sent to the AI provider. In Pro, if you enable **Image Vision**, the image is base64-encoded and included in the API request. All communication is encrypted via HTTPS. No data is stored by this plugin; it is sent directly to your chosen provider (OpenAI, Google, Anthropic, or OpenRouter) under their respective privacy policies.

With **OpenRouter**, the prompt, and the image if Image Vision is on, goes to OpenRouter, which may forward it to the company hosting the model that answers. With **Free Models** and **Auto Model (Paid)**, that company can change with every request. Each of these companies has its own data policy, and some may keep or train on what you send unless your OpenRouter privacy settings exclude them. Review those settings before sending sensitive media. The plugin also asks OpenRouter what a model supports, for example when you enter a model ID; that request contains only the model ID, not your API key or media. See OpenRouter's [terms](https://openrouter.ai/terms) and [privacy policy](https://openrouter.ai/privacy).

= How are my AI API keys stored? =
API keys are encrypted before they are saved, using your site's WordPress security keys from `wp-config.php` — no setup is needed. Once saved, a key is never shown again: the settings page shows a hidden placeholder (••••) and lets you replace or remove it. Keys saved by earlier versions are encrypted automatically the next time someone opens the WordPress admin area; you do not need to re-enter them.

Encryption protects your keys if a copy of the database leaks. It cannot protect them if someone obtains both the database and `wp-config.php`, or can run code on your site. Use your AI provider's spending limits as a safeguard, and rotate a key with the provider if you suspect it was exposed.

If your WordPress security keys change — for example a security plugin rotates them, you move to a new host with a new `wp-config.php`, or you create a staging copy — saved API keys can no longer be read. AI generation pauses (nothing is sent to the provider) and an admin notice explains how to fix it: re-enter the key, or restore the previous security keys.

**Downgrading:** versions before 2.5.0 cannot read encrypted keys. If you go back to an older version, re-enter your API keys in Settings > AI Settings. Versions up to 2.5.0 do not know OpenRouter and use ChatGPT instead, so select another provider before you go back to one of them.

= Do I need to pay for AI generation? =
The plugin does not charge for AI generation. You need an API key from your chosen provider, which bills you directly based on usage. Pricing and free tiers differ between providers.

= How do I disable WordPress from generating unnecessary thumbnail sizes? =
Go to **Settings > Image Size Settings**, check the sizes you want to disable, and save. This includes sizes added by your theme or plugins. Existing thumbnails are not deleted automatically; use Regenerate Thumbnails or the Rubbish File Finder to clean those up.

= How do I register new custom image sizes? (Pro) =
Go to **Settings > Image Size Settings > Register Custom Image Sizes**, click **Add New Size**, enter a name, width, height, and crop option, and save. WordPress generates this size for every new upload.

= How do I export my media library metadata to CSV? =
Go to **Media > Media Tools > CSV Export**. Choose which columns to include (ID, slug, URL, title, alt text, caption, description, and custom meta fields) and click Export. The plugin processes your entire library in batches and downloads a CSV file you can open in Excel, Google Sheets, or any spreadsheet application.

= How do I bulk-update media metadata using a CSV file? (Pro) =
Go to **Media > Media Tools > CSV Import**, upload your CSV file, and click Import. Rows are matched by ID or slug. Supported columns include `rename_to`, `title`, `alt_text`, `caption`, `description`, `post_parent`, `menu_order`, `groups`, and `custom_meta:_key`. The `groups` column accepts comma-separated names and creates missing groups. Empty cells leave the existing value unchanged.

= Does the plugin allow SVG file uploads in WordPress? =
Yes. Every SVG is sanitized on upload to remove XSS vulnerabilities, remote references, and embedded scripts. The maximum file size is 500KB by default (adjustable via the `tsmlt_upload_max_svg_file_size` filter).

= How do I add a download button for a media file in my content? =
Use the `[tsmlt_download_button]` shortcode anywhere in your posts, pages, or widgets:
* By attachment ID: `[tsmlt_download_button id='123' text='Download Now' /]`
* By direct URL: `[tsmlt_download_button url='https://example.com/file.pdf' text='Download PDF' /]`
The button forces a browser download prompt and works with images, PDFs, audio, video, archives, and documents.

= How do I regenerate all image thumbnail sizes in WordPress? =
Go to **Media > Media Tools > Regenerate Thumbs** and click **Start Regenerating**. Do this after changing image sizes, switching themes, or installing a page builder.

= Does regenerating thumbnails delete old unused thumbnail files? =
Yes. It deletes size variants on disk that are no longer registered as image sizes. Afterwards, click **Check Rubbish Files** to scan for any remaining orphaned files.

= Can I stop the thumbnail regeneration partway through? =
Yes. Click **Stop** at any time. You can then click **Restart from Beginning** to start over.

= What should I do if some images fail during thumbnail regeneration? =
Check the error log below the progress bar, which shows the filename and error message for each failed image. Common causes are unreadable files, unsupported file types, or insufficient memory for very large images. If failures repeat, check your server's PHP `memory_limit` setting.

= How do I find and delete empty folders in my WordPress uploads directory? =
Go to **Media > Media Tools > Rubbish Files** and find the **Empty Directories** section. Delete folders one by one, or click **Delete All Empty Directories**.

= Does the plugin slow down my WordPress site? =
No. The plugin only loads its code in the WordPress admin on the Media Library Tools pages. No scripts, styles, or database queries are added to your frontend (except for optional frontend tracking and alt text injection, both of which are opt-in and lightweight). Admin scans run in batches to avoid server timeouts.

= Is the plugin compatible with Elementor? =
Yes. Renames, duplicate merges, and usage tracking all handle Elementor data, so your page builder layouts continue to work.

= Is the plugin compatible with WooCommerce? =
Yes. Product images are handled in duplicate detection, usage tracking, and CSV export/import, and Pro can bulk rename images by product SKU.

= Will the plugin work on WordPress multisite? =
The plugin is designed for single-site installations. Multisite is not officially tested or supported at this time.

= Where can I get support? =
Visit the [WordPress.org support forum](https://wordpress.org/support/plugin/media-library-tools/) for free support, or use the **Get Support** page inside the plugin admin for documentation, feature requests, and priority Pro support.

= Where is the source code? =
👉 [Official GitHub Repository](https://github.com/wptinysolution/media-library-tools) 👈


== Screenshots ==

01. Media Table — view, filter, sort, and inline-edit all media files
02. Media File Rename table with inline editing and AI suggestions
03. Garbage File notice and scan prompt
04. EXIF Data
05. Directory list with scan history for targeted rubbish scanning
06. Media Table in single-item edit mode
07. Media Usage & Unused Finder
08. Duplicate Files
09. Regenerate Thumbnails
10. Button For Download Media File
11. Image Size Settings
12. AI Suggestions — text
13. CSV Export
14. CSV Import
15. Media Table Settings
16. Ai Settings
17. Compress Images Settings
18. Convert to WebP/AVIF

---

== Changelog ==
= 2.5.2 (Dec 31, 2026)=
* Security: Fixed a PHP object injection vulnerability in the Used Where scan. Text sent with a WooCommerce guest order, or a custom field set by a Contributor, could be turned into a PHP object during a scan. Please update as soon as possible.
* Security: The Used Where scan never creates PHP objects from stored post meta, page builder data or options.
* Security: The Used Where scan refuses serialized data that contains PHP enums.
* Fix: Images used as Beaver Builder row and column backgrounds are now detected. Run a new scan to update the results.
* Fix: One post or order that cannot be scanned no longer stops the whole scan. Media without a recorded usage is then listed as Unknown, not Unused.
* Fix: Usage records are kept when the rescan after saving a post fails.
* Improvement: A completed CSV export now opens a window with the download button.

= 2.5.1 (Dec 25, 2026)=
* Feature: OpenRouter as a fourth AI provider. Use models from many AI companies with one API key.
* Feature: Three OpenRouter model options: Free Models (default, `openrouter/free`), Auto Model (Paid), and Others (May Be Paid) for any supported model ID.
* Feature: Image analysis with OpenRouter models that accept images (Pro). A text-only model shows a clear message instead of guessing.
* Improvement: The AI settings explain how to get a free OpenRouter API key, with a link to the key page.
* Improvement: Clear messages for OpenRouter key, credit, rate limit, model and timeout errors. Incomplete replies are never used as suggestions.
* Change: OpenRouter is the default AI provider on new installs. Existing sites keep their provider, API keys and models.
* Security: OpenRouter API keys are encrypted when saved and never sent back to the browser, like the keys of the other providers.
* Security: AI suggestion errors no longer show the provider's own error text, which could include part of an API key. Clear messages for each provider replace it.
* Fix: Bulk AI Generate no longer sends the previous item's image with a PDF or a missing file.
* Update: Notice text.

[See changelog for all versions.](https://raw.githubusercontent.com/wptinysolution/WP-Changelog/refs/heads/main/media-library-tools.txt)

== Upgrade Notice ==
= 2.5.2 =
Security release: fixes a PHP object injection vulnerability in the Used Where scan. Update as soon as possible.

= 2.5.0 =
AI API keys are now encrypted and migrate automatically. If you later downgrade below 2.5.0, re-enter your API keys.
