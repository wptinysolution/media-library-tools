=== Media Library Tools - AI-Powered Rename, Clean & CSV Import/Export ===
Contributors: tinysolution, mehediihasan
Tags: rename, duplicate, compress images, csv export import, alt text
Requires at least: 6.5
Tested up to: 7.2
Stable tag: 2.5.1
Requires PHP: 7.4
License: GPLv3
License URI: http://www.gnu.org/licenses/gpl-3.0.html

AI-powered bulk rename, bulk edit metadata, compress images, find duplicates, clean up unused media, and more.

== Description ==

**Media Library Tools** is the most complete WordPress media management plugin available. It gives you full control over your media library — export your entire library to CSV, bulk-import metadata updates, rename files for better SEO, bulk edit alt text, compress JPEG, PNG, and WebP images and convert them to modern WebP/AVIF to speed up your site, find and remove duplicate images, clean up orphaned files, track where every image is used, and generate AI-powered metadata using ChatGPT, Gemini, Claude, or OpenRouter.

Whether you run a blog, WooCommerce store, or content-heavy site, Media Library Tools helps you keep your media library clean, organized, and SEO-optimized.

👉 [Documentation](https://wptinysolutions.com/docs/docs-category/media-library-tools/) | [Get Pro](https://www.wptinysolutions.com/tiny-products/media-library-tools/) 👈

[youtube https://www.youtube.com/watch?v=mpkeZ1-_AFU]

---

== Why Media Library Tools? ==

Most WordPress sites accumulate hundreds or thousands of media files over time — poorly named, missing alt text, duplicated across posts, and cluttered with orphaned files that waste disk space. Media Library Tools solves all of this from a single, intuitive admin interface:

* **SEO** — Rename files to keyword-rich slugs, bulk-fill missing alt text, and generate AI-optimized metadata.
* **Performance** — Compress images and generate modern WebP/AVIF copies to cut page weight, and delete duplicate images, rubbish files, and unnecessary image sizes to reduce server storage.
* **Organization** — Group media, track image usage across posts and pages, and filter by any column.
* **Automation** — Auto-rename on upload, auto-compress new uploads, auto-fill metadata from post titles, and inject missing alt text on the frontend.

---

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
* Supports four AI providers: **ChatGPT** (GPT-6, GPT-5.6, GPT-4o, and more), **Google Gemini** (3.5 Flash-Lite, 3.6 Flash, 3.8 Flash, and 2.5), **Anthropic Claude** (Haiku, Sonnet and Opus 5.5 and 4.x), and **OpenRouter** (models from many AI companies with one API key)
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
* See at a glance how many images your library has, how many are already compressed, and how many remain
* Choose a compression level and compress everything that is left in one click — progress is shown in real time
* Three compression presets: **High Quality** (smallest visual change), **Balanced** (recommended), and **Maximum Compression** (largest savings)
* Uses the image library already installed on your server — ImageMagick where available, otherwise GD
* Compress or restore an individual image straight from its row in the Media Table
* Results show the before and after size, the percentage saved, and the total disk space reclaimed
* Images that are already fully optimised are marked **skipped** rather than reported as failures — a file is never made larger
* Originals are never overwritten directly: each image is compressed to a temporary file that is validated before it replaces the original
* Compression runs on the server, so you can close the window and the job keeps going
* Free version compresses up to 20 images per run

= Convert to WebP/AVIF =
* Generate modern WebP copies of your JPEG and PNG images to cut page weight
* Converted files are saved alongside the originals — `image.jpg` keeps its place in the media library and `image.webp` is created next to it
* Your original images are never replaced, and the media library keeps one entry per image
* Detects what your server can actually produce and disables any format it cannot
* Uses the image library already installed on your server — ImageMagick where available, otherwise GD
* See how many images are convertible, how many are done, and how many remain
* Progress runs on the server, so you can close the window and the job keeps going
* Delete or regenerate the generated files at any time
* Free version converts up to 20 images per run

= Regenerate Thumbnails =
* Regenerate all registered image thumbnail sizes for every image in your media library in a single click
* Automatically detects and deletes orphaned thumbnail files for image sizes that are no longer registered — frees disk space without manual cleanup
* Processes images in batches of 10 to avoid server timeouts on large libraries
* Real-time progress bar with stats: total images, processed, succeeded, and errors
* Stop and restart at any time — the progress bar shows stopped, running, or completed state clearly
* Per-image error log with dismiss support so you can identify and track any failed regenerations
* After completion, jump directly to the Rubbish File Finder to clean up any remaining orphaned files

= Empty Directories Cleanup =
* Detects empty directories left behind in your WordPress uploads folder after files are deleted or moved
* View a full list of empty directories with their relative paths
* Delete directories one at a time or remove all empty directories at once with a single click
* Prevents confusion from stale folder structures and keeps your uploads directory tidy
* Accessible from within the Rubbish Files page

= CSV Export =
* Export Selected media items form "media table" library to a CSV file — IDs, slugs, URLs, titles, alt text, captions, descriptions, and custom meta fields
* Select which columns to include before exporting

[Documentation](https://www.wptinysolutions.com/docs/docs/media-library-tools/csv-export/#CSV-Export-Free-version)


---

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
* Keeps your site fully functional after cleanup — no broken image references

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
* Ideal for WooCommerce stores managing large product catalogs

= Bulk Rename by Alt Text =
* Rename media files using their existing alt text as the new filename
* Keeps filenames and alt text consistent for stronger SEO alignment

= Auto Rename on Upload =
* Automatically rename uploaded files based on the attached post title
* Or set a custom global rename pattern for all uploads

= Auto Metadata from Post Title =
* Automatically set alt text, caption, and description from the attached post title at upload time
* No manual editing needed for images uploaded directly to a post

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
* Reduce storage waste by generating only the sizes your theme actually uses

= Compress Images Pro =
* **Unlimited compression** — compress your entire media library instead of 20 images per run
* **Backup Original Images** — keep a pristine copy of every original before it is replaced, stored inside your uploads folder with the same year/month structure
* **Restore Original Images** — put any original back with one click; restores the full-size image and every backed-up thumbnail
* **Compress Generated Image Sizes** — also compress thumbnails, medium, large, and any custom registered image size, for substantially larger savings
* **Custom Compression Quality** — set an exact quality value from 1 to 100 instead of using a preset
* **Automatic Compression on Upload** — newly uploaded images are compressed automatically, after WordPress has finished generating all image sizes
* **Compression history** — see each image's original size, current size, percentage saved, engine used, quality, and compression date
* Backups are never deleted automatically, so a restore stays available for as long as you need it

= Convert to WebP/AVIF Pro =
* **AVIF conversion** — the smallest modern format, typically 20–30% below WebP
* **Unlimited conversion** — convert your whole library instead of 20 images per run
* **Convert generated image sizes** — also produce thumbnails and custom registered sizes in each format
* **Custom quality per format** — set WebP and AVIF quality independently
* **Automatic conversion on upload** — new uploads get their modern copies straight away

= Enhanced AI Features =
* Send the actual image to the AI provider for visual analysis — get far more accurate alt text and captions
* Up to 10 AI suggestions per field to choose from (vs. 1 in the free version)

---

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

---

== Media File Rename — SEO Benefits ==

Descriptive, keyword-rich filenames help search engines understand your images, improving rankings in Google Image Search and general web search. Well-named files also make your media library easier to navigate and audit over time.

**Before renaming, we strongly recommend:**

1. Practice on a staging environment first
2. Back up your database and files before any bulk rename operation
3. Test renaming a single file before running bulk actions
4. Clear your site and CDN cache after renaming to prevent broken references

---

== Frequently Asked Questions ==

= How do I view and manage all my media files in one place? =
Go to **Media > Media Tools > Media Table**. You will see your entire WordPress media library in a fast, paginated table with columns for thumbnail, filename, title, alt text, caption, description, attached post, and file type. You can sort by any column, filter by date, Group, or keyword, and perform bulk actions on selected items.

= How do I inline-edit a single media item's metadata? =
In the Media Table, click the **Enable Edit Mode** button on any row. The row expands to show editable fields for title, alt text, caption, and description. Make your changes and save. This is the fastest way to update metadata for individual images without leaving the table.

= How do I bulk edit alt text, title, caption, and description for multiple images at once? =
Select the images you want to edit using the checkboxes in the Media Table, then choose **Bulk Edit** from the Bulk Actions dropdown and click Apply. A modal will open where you can enter new values for title, alt text, caption, and description. Changes are applied to all selected items in one save action.

= Can I bulk edit media metadata based on the attached post title? (Pro) =
Yes — this is a Pro feature. Select images in the Media Table, choose **Bulk Edit by Post Title** from the Bulk Actions dropdown, and click Apply. The plugin will automatically populate alt text, caption, and description using the title of the post or page each image is attached to. This is ideal for sites where images are always uploaded directly inside a post.

= How do I move media files to trash or delete them permanently? =
Select items in the Media Table, then choose **Move to Trash** or **Delete Permanently** from the Bulk Actions dropdown. Trashed items can be restored at any time before you empty the trash.

= How do I create and assign media Groups? =
Create Groups under **Media > Groups**. To assign them, either turn on Edit Mode in the Media Table and tick the Groups checkboxes on an individual item, or select several items and choose **Bulk Edit** — the modal lets you pick Groups and decide whether to add to, replace, or remove them. You can also filter the Media Table by Group using the dropdown filter at the top, or assign Groups in bulk through CSV import using the `groups` column. Groups appear as clickable links in the native WordPress Media Library list view as well.

= How do I copy a media file URL quickly? =
Each row in the Media Table has a copy-to-clipboard icon next to the filename. Clicking it copies the full file URL to your clipboard instantly — no need to open the attachment edit screen.

= How do I rename a WordPress media file for better SEO? =
Go to **Media > Media Tools > Media Rename**. The rename table shows all your media files sorted by ID (newest first). Click into the filename field for any row, type your new SEO-friendly slug (no extension needed), and save. The plugin updates the filename on disk, the database record, all post content references, featured images, and Elementor data automatically.

= How do I bulk rename multiple media files at once? =
In the Media Rename table, select the files you want to rename using the checkboxes, then click **Bulk Rename** in the header. Choose a rename strategy — custom name, post title, SKU, or alt text — and confirm. All selected files are renamed in a single operation.

= Can I rename files based on the attached post title? (Pro) =
Yes — this is a Pro feature. Select images in the Media Rename table, click **Bulk Rename**, and choose **Rename Based on Attached Post Title**. The plugin reads the title of the post or page each image is attached to and uses it as the new filename. Prefix and suffix settings are applied automatically.

= Can I rename files based on WooCommerce product SKU? (Pro) =
Yes — this is a Pro feature available on WooCommerce sites. In the Bulk Rename modal, choose **Rename Based on Product SKU**. Each image is renamed using the SKU of its attached WooCommerce product. This is perfect for keeping product image filenames aligned with your inventory system.

= Can I rename files based on their existing alt text? (Pro) =
Yes — this is a Pro feature. Choose **Rename Based on Alt Text** in the Bulk Rename modal. The plugin uses each image's current alt text as the new filename, which keeps your filenames and alt text perfectly consistent for stronger SEO alignment.

= Can I add a prefix or suffix to all renamed files? (Pro) =
Yes — this is a Pro feature. Go to **Settings > Renamer Settings** and enter your desired prefix and/or suffix. These values are automatically prepended and appended to every filename during any bulk rename operation — whether by post title, SKU, alt text, or CSV import.

= Can WordPress automatically rename files when they are uploaded? (Pro) =
Yes — this is a Pro feature. Enable **Auto Rename on Upload** in **Settings > Renamer Settings**. You can rename uploaded files based on the attached post title or set a global custom rename pattern that applies to every upload.

= Does renaming a file break existing links or images on my site? =
No. When you rename a file, the plugin automatically updates the database record, all `<img>` tags in post content, featured image assignments, Elementor page builder data, and custom meta fields. Your site continues to work normally. We still recommend testing on a staging site first and clearing your cache after any bulk rename.

= How do I regenerate all image thumbnails after changing image sizes? =
Go to **Media > Media Tools > Regenerate Thumbs**. Click **Start Regenerating** to process all images in batches of 10 at a time. A progress bar shows real-time status. The process also automatically deletes orphaned thumbnail files for image sizes that are no longer registered, freeing up disk space.

= Can I stop the thumbnail regeneration process partway through? =
Yes. Click the **Stop** button at any time to pause. The progress bar turns amber to indicate a stopped state. You can resume by clicking **Restart from Beginning** or proceed to clean up orphaned files using the **Check Rubbish Files** button.

= How do I compress images in my WordPress media library? =
Go to **Media > Media Tools > Compress Images**. The page shows how many images your library contains, how many are already compressed, and how many remain. Pick a compression level and click the compress button to process the remaining images. You can also compress a single image using the **Compress image** link on its row in the Media Table.

= Which image formats can be compressed? =
JPEG, PNG, and WebP. Other file types are ignored and never modified.

= Does compression need an API key or an external service? =
No. Compression happens entirely on your own server using the image library it already has installed — ImageMagick if available, otherwise GD. Your images are never uploaded anywhere.

= What do the compression levels mean? =
**High Quality** applies the lightest compression with the smallest visual change. **Balanced** is the recommended default and usually saves a significant amount with no visible quality loss. **Maximum Compression** produces the smallest files, and quality loss may be visible on detailed images. Pro users can also set an exact quality value from 1 to 100.

= Will compression ever make my images larger or corrupt them? =
No. Every image is compressed to a temporary file first, which is validated as a proper image and compared against the original. If the result is not smaller, it is discarded and the original is kept untouched — the image is marked **skipped**, which is a normal outcome for files that are already optimised, not an error.

= How many images can I compress in the free version? =
The free version compresses up to 20 images per run. You can run it as many times as you like. Pro removes the limit entirely.

= Can I get my original images back after compressing? (Pro) =
Yes, if **Backup Original Images** was enabled before the compression ran. Pro stores a pristine copy of each original inside your uploads folder and adds a **Restore original** link to the image's row. Backups are never deleted automatically. If backups were switched off during the run, there is nothing to restore from.

= Does it compress thumbnails and other image sizes too? (Pro) =
Only when **Compress Generated Image Sizes** is enabled, which is a Pro feature and off by default. With it on, every size WordPress generated is compressed as well — thumbnail, medium, large, and any custom size registered by your theme or plugins — which typically increases total savings considerably.

= Can new uploads be compressed automatically? (Pro) =
Yes. Enable **Automatic Compression on Upload** in **Media Settings > Compress Images**. It is off by default. Compression runs after WordPress has finished generating all image sizes, so thumbnails are never affected, and an upload never fails because of it.

= What happens if my server has neither ImageMagick nor GD? =
The feature disables itself and explains that no image compression library is available, so nothing is ever modified. In practice this is rare — WordPress itself needs one of these to create thumbnails.

= Do I have to keep the browser open while images compress? =
No. Compression runs on the server. You can close the window and the job continues; reopening it reattaches to the run in progress.

= Will compressing images break my site or change image URLs? =
No. Filenames, URLs, and image dimensions all stay exactly the same — only the file contents are optimised. Nothing else on your site needs updating.

= How do I convert my images to WebP or AVIF? =
Go to **Media > Media Tools > Convert to WebP/AVIF**. Choose the formats you want, then start the conversion. The page shows how many images are convertible, how many are already done, and how many remain.

= Does converting replace my original images? =
No. Converted files are written alongside the originals — `image.jpg` stays exactly where it is and `image.webp` is created next to it. Your media library keeps one entry per image, and nothing is overwritten.

= What is the difference between Compress and Convert? =
Compress re-saves an image in its existing format at a smaller file size, replacing the file. Convert leaves the original untouched and generates an extra copy in a modern format. They work well together: compress first, then convert.

= Which is better, WebP or AVIF? =
AVIF files are usually 20–30% smaller than WebP, but take considerably longer to generate and need a slightly newer browser. WebP is supported almost everywhere. Generating both lets a browser pick whichever it can display.

= Why is AVIF greyed out? =
Either your server's image library was built without AVIF support, or AVIF conversion is a Pro feature on your licence. The page states which of the two applies.

= How do my visitors receive the converted files? =
Generating the files is the first step. Serving them requires either a plugin or a server rule that offers the modern format when the browser supports it — this feature creates the files, it does not change how your site delivers images.

= Can I remove the converted files later? =
Yes. Deleting a conversion removes every generated file for that image and leaves the original untouched. You can also regenerate them after changing formats or quality.

= How do I find duplicate images in my WordPress media library? =
Go to **Media > Media Tools > Duplicates**. Click **Scan for Duplicates**. The plugin compares every media file using MD5 hash fingerprinting — so it finds exact byte-for-byte duplicates regardless of filename. Results are grouped by file, showing how many copies exist, the file size, and the total wasted disk space across the group.

= Can I see where duplicate images are being used before deleting them? =
Yes. Each duplicate group shows every copy with its filename, file path, and a list of posts and pages where it is currently used — including post type and a direct link to view the post. This lets you make an informed decision before merging.

= What happens when I merge duplicate images? (Pro) =
Merging is a Pro feature. In the duplicate group, click **Merge**, select the copy you want to keep, and confirm. The plugin deletes all other copies and automatically updates every reference to them — in post content, excerpts, featured images, Elementor data, and custom post meta — to point to the kept copy. Your site continues to work without any broken images.

= Is merging duplicates reversible? =
No. Merged (deleted) files are permanently removed from disk and the media library. We strongly recommend reviewing which copy to keep and backing up before running a merge operation.

= What is a rubbish file? =
A rubbish file is a file that physically exists in your WordPress uploads directory but is not registered in the media library database. These are typically leftover files from deleted plugins, failed uploads, manual FTP operations, theme switches, or old image size variations that WordPress no longer generates. They waste disk space without serving any purpose.

= How do I scan for rubbish files? =
Go to **Media > Media Tools > Rubbish Files** and click **Find Rubbish Files**. The directory scan modal opens — select which directories to scan and click Start. The plugin scans in batches via WordPress cron and lists all files not found in the media library database. You can filter results by file type.

= Is it safe to delete rubbish files? =
Most rubbish files are safe to delete. However, some themes and plugins store files in the uploads directory that are not registered in the media library — for example, plugin data files, backup exports, or files used by page builders. Always review the list before deleting, and use the **Ignore** feature to mark files you want to keep so they are excluded from future scan results.

= How do I delete or restore rubbish files? (Pro) =
Deleting and restoring are Pro features. With Pro you can: **Bulk Delete** all selected files at once, **Single Delete** individual files, **Restore to Library** to import an orphaned file back into the WordPress media library with proper thumbnails and metadata generated, or **Ignore** a file to exclude it from future scans.

= Can rubbish files be deleted automatically during the scan? (Pro) =
Yes — this is a Pro option. In the directory scan modal, enable **Instant delete rubbish file during scan** before starting. Files identified as rubbish are deleted immediately as they are found. Note: this action is irreversible.

= How do I find out where a specific image is being used on my WordPress site? =
Go to **Media > Media Tools > Used Where** and click **Scan All Posts**. The plugin scans all your posts, pages, and custom post types in batches, detecting images used in post content, featured images, Elementor data, and custom meta fields. After scanning, click on any image in the results to expand a list of every post it appears in — with post type, usage type, and a direct View link.

= How do I find unused images that are safe to delete? =
After running a scan in **Used Where**, click the **Unused** tab. This lists all media files that were not found in any post, page, or custom field during the scan. You can select unused images using the checkboxes and delete them in bulk. A confirmation modal will appear with a disclaimer reminding you to verify manually before deleting.

= Can I delete unused images in bulk? =
Yes. On the **Unused** tab, use the **Select all** checkbox or select individual images, then click **Delete N images**. A confirmation modal will appear with a warning and disclaimer. Once confirmed, the selected attachments are permanently deleted from the media library and disk. The results list refreshes automatically after deletion.

= What types of image usage does the scanner detect? =
The scanner detects images used in: post content (via `<img>` tags and URLs), featured images (`_thumbnail_id`), Elementor page builder widget data, and custom post meta fields containing image URLs or IDs. You can also enable **Frontend Tracking** in Settings to passively capture additional usage as real visitors browse your site.

= Does the unused image list update in real time? =
The unused image list reflects the last completed scan. To get up-to-date results, click **Re-scan** after publishing new content or making changes to your media library. The scan processes posts in batches of 20 with a live progress bar so it handles large sites without timeouts.

= Can WordPress automatically fill in alt text when I upload an image? =
Yes. Go to **Settings > Alt Text Settings** and enable **Use Image Name as Alt Text** or **Custom Text**. When enabled, every newly uploaded image automatically gets alt text set from its filename or your custom default text — no manual entry needed.

= Can alt text, caption, and description be auto-filled from the attached post title at upload? (Pro) =
Yes — this is a Pro feature. Enable **Default Alt Text Based on Post Title**, **Default Caption Based on Post Title**, and/or **Default Description Based on Post Title** in the respective Settings sections. When you upload an image directly inside a post or page, the plugin automatically fills those fields using the post title.

= Can missing alt text be automatically injected on the frontend without editing every image? (Pro) =
Yes — this is a Pro feature. Enable **Auto Inject Alt Text** in **Settings > Renamer Settings**. When WordPress renders image tags on the frontend, the plugin fills in any missing `alt` attribute using a priority fallback: post title → filename → custom default text. This improves both SEO and WCAG 2.1 accessibility across your entire site without touching individual media records.

= How does the AI content generator work? =
Go to **Settings > AI Settings**, select your AI provider (ChatGPT, Google Gemini, Anthropic Claude, or OpenRouter), enter your API key, and choose a model. Then open the **Media Table** or **Media Rename** table and click the **AI** button on any media item. The plugin sends the file metadata (and the image itself in Pro) to the AI and returns SEO-optimized suggestions for title, alt text, caption, description, and filename.

= Which AI providers and models are supported? =
The plugin supports **ChatGPT** (GPT-6, GPT-5.6, GPT-5.5, GPT-4o, GPT-4.1, and more), **Google Gemini** (3.5 Flash-Lite, 3.6 Flash, 3.8 Flash, and the 2.5 models for accounts that already use them), **Anthropic Claude** (Haiku, Sonnet and Opus 5.5, plus Haiku 4.5, Sonnet 4.6 and Opus 4.6), and **OpenRouter** (Free Models, Auto Model (Paid), or any supported model by its ID). You can switch providers and models at any time in Settings. If a ChatGPT, Gemini or Claude model you saved is retired by its provider, the plugin switches to the provider's recommended replacement on the retirement date and the settings page shows the change. The plugin never changes your OpenRouter choice: if a model is unavailable you get an error and choose another yourself.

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
The free version returns 1 AI suggestion per field. The **Pro version** returns up to 10 suggestions per field so you can pick the best one, and it also supports **Image Vision** — sending the actual image file to the AI provider for visual analysis, which produces significantly more accurate and descriptive alt text and captions.

= Does AI generation send my images to a third-party server? =
In the free version, only text metadata (filename, existing alt text, post title, site name) is sent to the AI provider. In Pro, if you enable **Image Vision**, the image is base64-encoded and included in the API request. All communication is encrypted via HTTPS. No data is stored by this plugin; it is sent directly to your chosen provider (OpenAI, Google, Anthropic, or OpenRouter) under their respective privacy policies.

With **OpenRouter**, the prompt, and the image if Image Vision is on, goes to OpenRouter, which may forward it to the company hosting the model that answers. With **Free Models** and **Auto Model (Paid)**, that company can change with every request. Each of these companies has its own data policy, and some may keep or train on what you send unless your OpenRouter privacy settings exclude them. Review those settings before sending sensitive media. The plugin also asks OpenRouter what a model supports, for example when you enter a model ID; that request contains only the model ID, not your API key or media. See OpenRouter's [terms](https://openrouter.ai/terms) and [privacy policy](https://openrouter.ai/privacy).

= How are my AI API keys stored? =
API keys are encrypted before they are saved, using your site's WordPress security keys from `wp-config.php` — no setup is needed. Once saved, a key is never shown again: the settings page shows a hidden placeholder (••••) and lets you replace or remove it. Keys saved by earlier versions are encrypted automatically the next time someone opens the WordPress admin area; you do not need to re-enter them.

Encryption protects your keys if a copy of the database leaks. It cannot protect them if someone obtains both the database and `wp-config.php`, or can run code on your site. Use your AI provider's spending limits as a safeguard, and rotate a key with the provider if you suspect it was exposed.

If your WordPress security keys change — for example a security plugin rotates them, you move to a new host with a new `wp-config.php`, or you create a staging copy — saved API keys can no longer be read. AI generation pauses (nothing is sent to the provider) and an admin notice explains how to fix it: re-enter the key, or restore the previous security keys.

**Downgrading:** versions before 2.5.0 cannot read encrypted keys. If you go back to an older version, re-enter your API keys in Settings > AI Settings. Versions up to 2.5.0 do not know OpenRouter and use ChatGPT instead, so select another provider before you go back to one of them.

= Do I need to pay for AI generation? =
The plugin itself does not charge for AI generation. You need an API key from your chosen provider (OpenAI, Google AI Studio, Anthropic, or OpenRouter). Each provider has their own pricing — most offer a generous free tier that covers typical media library use. You are billed directly by the provider based on usage.

= How do I disable WordPress from generating unnecessary thumbnail sizes? =
Go to **Settings > Image Size Settings**. You will see a list of all registered image sizes — including default WordPress sizes and any added by your theme or plugins. Check the sizes you want to disable and save. WordPress will no longer generate those sizes for new uploads, saving disk space. Already-generated thumbnails are not deleted automatically; use Regenerate Thumbnails or the Rubbish File Finder to clean those up.

= How do I register new custom image sizes? (Pro) =
This is a Pro feature. Go to **Settings > Image Size Settings** and scroll to the **Register Custom Image Sizes** section. Click **Add New Size**, enter a name, width, height, and choose whether to crop. Save your settings. WordPress will generate this size for every new upload. You can edit or delete custom sizes at any time.

= How do I export my media library metadata to CSV? =
Go to **Media > Media Tools > CSV Export**. Choose which columns to include (ID, slug, URL, title, alt text, caption, description, and custom meta fields) and click Export. The plugin processes your entire library in batches and downloads a CSV file you can open in Excel, Google Sheets, or any spreadsheet application.

= How do I bulk-update media metadata using a CSV file? (Pro) =
This is a Pro feature. Go to **Media > Media Tools > CSV Import**, upload your CSV file, and click Import. The plugin matches rows by ID or slug and updates each media record. Supported columns include `rename_to`, `title`, `alt_text`, `caption`, `description`, `post_parent`, `menu_order`, `groups`, and custom meta fields using the `custom_meta:_key` format. Files can also be renamed during import using the `rename_to` column. The `groups` column accepts comma-separated group names and creates any that do not exist yet. Empty cells leave the existing value unchanged.

= Does the plugin allow SVG file uploads in WordPress? =
Yes. The plugin enables secure SVG uploads to WordPress. Every SVG file is sanitized on upload to remove XSS vulnerabilities, remote references, and embedded scripts. Proper width and height metadata is generated automatically. The maximum allowed SVG file size is 500KB by default (adjustable via the `tsmlt_upload_max_svg_file_size` filter).

= How do I add a download button for a media file in my content? =
Use the `[tsmlt_download_button]` shortcode anywhere in your posts, pages, or widgets:
* By attachment ID: `[tsmlt_download_button id='123' text='Download Now' /]`
* By direct URL: `[tsmlt_download_button url='https://example.com/file.pdf' text='Download PDF' /]`
The button forces a browser download prompt and works with images, PDFs, audio, video, archives, and documents.

= How do I regenerate all image thumbnail sizes in WordPress? =
Go to **Media > Media Tools > Regenerate Thumbs** and click **Start Regenerating**. The plugin processes your entire media library in batches of 10 images at a time, regenerating every registered thumbnail size for each image. A real-time progress bar shows total images, processed count, succeeded, and any errors. This is useful after changing image sizes in your theme, installing a new page builder, or adding new registered sizes.

= Does regenerating thumbnails delete old unused thumbnail files? =
Yes. When regenerating, the plugin automatically detects and deletes orphaned thumbnail files — size variants that exist on disk but are no longer registered as active image sizes. This frees up disk space without any manual cleanup. After regeneration finishes, you can also click **Check Rubbish Files** to scan for any remaining orphaned files.

= Can I stop the thumbnail regeneration partway through? =
Yes. Click the **Stop** button at any time. The progress bar turns amber to indicate a stopped state, showing exactly how many images were processed before stopping. You can then click **Restart from Beginning** to start over, or navigate to the Rubbish Files page to clean up already-processed orphans.

= What should I do if some images fail during thumbnail regeneration? =
Any failed images are listed in the error log below the progress bar. Each error shows the filename and the error message. You can dismiss individual errors or all at once. Common causes are unreadable files, unsupported file types, or insufficient server memory for very large images. Check your server's PHP `memory_limit` setting if you see repeated failures.

= How do I find and delete empty folders in my WordPress uploads directory? =
Go to **Media > Media Tools > Rubbish Files**. The page includes an **Empty Directories** section that lists all empty folders found in your uploads directory. You can delete them one by one or click **Delete All Empty Directories** to remove them all at once. Empty directories are commonly left behind after deleting media files, switching themes, or removing plugins.

= Does the plugin slow down my WordPress site? =
No. The plugin only loads its code in the WordPress admin on the Media Library Tools pages. No scripts, styles, or database queries are added to your frontend (except for optional frontend tracking and alt text injection, both of which are opt-in and lightweight). Admin scanning operations run via AJAX in batches specifically to avoid server timeouts.

= Is the plugin compatible with Elementor? =
Yes. File renames, duplicate merges, and usage tracking all correctly handle Elementor page builder data. When you rename or merge a file, the plugin updates Elementor's serialized widget data in the database so page builder layouts continue to work.

= Is the plugin compatible with WooCommerce? =
Yes. The Bulk Rename by Product SKU feature (Pro) is specifically designed for WooCommerce stores. The plugin also correctly handles product images in duplicate detection, usage tracking, and the CSV export/import workflow.

= Will the plugin work on WordPress multisite? =
The plugin is designed for single-site installations. Multisite compatibility is not officially tested or supported at this time.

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
= 2.5.1 (Dec 25, 2026)=
* Feature: OpenRouter as a fourth AI provider. Use models from many AI companies with one API key.
* Feature: Three OpenRouter model options: Free Models (default, `openrouter/free`), Auto Model (Paid), and Others (May Be Paid) for any supported model ID.
* Feature: Image analysis with OpenRouter models that accept images (Pro). A text-only model shows a clear message instead of guessing.
* Improvement: The AI settings explain how to get a free OpenRouter API key, with links to the key page and the Quickstart guide.
* Improvement: Clear messages for OpenRouter key, credit, rate limit, model and timeout errors. Incomplete replies are never used as suggestions.
* Change: OpenRouter is the default AI provider on new installs. Existing sites keep their provider, API keys and models.
* Security: OpenRouter API keys are encrypted when saved and never sent back to the browser, like the keys of the other providers.
* Fix: Bulk AI Generate no longer sends the previous item's image with a PDF or a missing file.

= 2.5.0 (Dec 01, 2026)=
* Feature: MCP integration. AI assistants such as Claude can search, review and update your media library through the official MCP Adapter plugin. Requires WordPress 6.9+.
* Feature: MCP tools for media details and metadata, image previews, EXIF fields, Media Groups, Used Where, duplicates, an EXIF privacy scan, media health, and read-only image sizes and settings.
* Feature: MCP tools to trash and restore media, rename files, compress images, create WebP copies, regenerate thumbnails and export selected media to CSV. File changes and trashing start with a preview and need your confirmation. Media is never deleted permanently through MCP.
* Feature: MCP Connection page with setup instructions for MCP clients and a switch to turn off MCP access. Connect through the MCP Adapter's default server or the administrator-only endpoint at /wp-json/media-library-tools/mcp.
* Feature: Move to Trash button for duplicate images.
* Feature: Unknown tab in Used Where that explains why an image's usage could not be confirmed.
* Feature: EXIF on Upload settings to process EXIF, fill metadata and set the media date from EXIF. Off by default.
* Improvement: Removing all EXIF is now lossless. Only metadata is removed; the image is not re-encoded. The full-size original, generated sizes and pre-edit backups are cleaned too, and each file is replaced only after the cleaned copy is verified.
* Improvement: Renaming a file now also renames the full-size original of large uploads and updates its image sizes and WebP copies.
* Improvement: Used Where scans cover WooCommerce products and variations even when WooCommerce is inactive, and work on databases without InnoDB tables.
* Improvement: Bulk trash and restore use the WordPress trash and skip media you cannot delete.
* Improvement: AI providers are shown as cards with the active key and model, and AI generation uses the current alt text as context.
* Improvement: New Claude models (Haiku 5.5, Sonnet 5.5, Opus 5.5) and Gemini models (3.5 Flash-Lite, 3.6 Flash, 3.8 Flash).
* Change: Claude Haiku 5.5 and Gemini 3.5 Flash-Lite are the new default models; a model you chose is kept. Claude Sonnet 4.5 retires on November 30, 2026 and is replaced by Claude Sonnet 5.5. Saved Gemini 3.5 Flash and 3.7 Flash settings now use Gemini 3.6 Flash and 3.8 Flash.
* Security: AI API keys are encrypted when saved and never sent back to the browser. Existing keys are encrypted automatically. If a key can no longer be read, AI generation pauses and a notice explains how to fix it.
* Security: Updated the bundled SVG sanitizer to fix CVE-2026-107379, CVE-2026-107380 and CVE-2026-107381. Malformed, empty and custom-entity SVG uploads are rejected.
* Security: AI generation works only on media items the user can edit.
* Security: Admin CSV exports are protected against spreadsheet formula injection.
* Security: The Used Where debug log is off by default, and the old public log file is removed.
* Fix: Used Where scans no longer reset the attached post of your media.
* Fix: EXIF is read from JPEG files stored with another MIME type, such as converted HEIC uploads.
* Fix: Thousands separators in EXIF shutter speed values.
* Fix: Backslashes are kept in new Media Group names.
* Note: If you downgrade below 2.5.0, re-enter your AI API keys.

= 2.4.0 (Sep 15, 2026)=
* Feature: Bulk AI Generate — select media and generate Title, Alt Text, Caption and Description for all of them. Pro only.
* Feature: Suggest Filename with AI in the Rename table. Files are never renamed until you apply a suggestion. Pro only.
* Improvement: Bulk generation asks the AI for all selected fields in one request, cutting API calls by up to 75%.

= 2.3.1 (Sep 05, 2026)=
* Feature: AI Content Language — generate metadata in your site language instead of English.
* Feature: Custom Instructions — add your own wording per AI field. Pro only.
* Fix: "Attached Post" could show internal WordPress records instead of a real post.

= 2.3.0 (Sep 05, 2026)=
* Feature: Compress Images — new page for compressing JPEG, PNG, and WebP images across your media library. Pro adds unlimited compression, original backups and restore, generated image sizes, custom quality, and automatic compression on upload.
* Feature: Convert to WebP/AVIF — generate modern WebP copies alongside your originals without replacing them. Pro adds AVIF, unlimited conversion, generated image sizes, custom quality, and automatic conversion on upload.
* Fix: The page number in the URL could disagree with the page shown in the table.

[See changelog for all versions.](https://raw.githubusercontent.com/wptinysolution/WP-Changelog/refs/heads/main/media-library-tools.txt)

== Upgrade Notice ==
= 2.5.0 =
AI API keys are now encrypted and migrate automatically. If you later downgrade below 2.5.0, re-enter your API keys.
