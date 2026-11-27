=== ForgeHub AI Content Translator ===
Contributors: wpforgehub
Tags: ai translator, multilingual, translate, openai, gemini
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

BYOK AI content translator for posts and pages. Preserves HTML and blocks while creating translated drafts, plus Pro bulk queue and Brand Glossary.

== Description ==

**ForgeHub AI Content Translator** is a lightweight, Bring-Your-Own-Key (BYOK) AI translation plugin for editorial teams, bloggers, and WooCommerce store owners. Directly from the post or page editor metabox, pick any target language and translate your title, excerpt, and content into a brand-new draft without breaking HTML tags, Gutenberg block comments, or shortcodes.

Zero monthly word-count markups, zero proxy servers, and zero aggressive admin banners—your site connects directly to your own OpenAI, Anthropic Claude, Google Gemini, or OpenAI-compatible API key.

### Key Features (Free Version)
* **One-Click Editor Metabox Translation**: Select from 16 built-in languages or enter any custom target language and generate a clean translated draft post or page.
* **Strict HTML, Block & Shortcode Preservation**: Keeps all HTML tags, attributes, classes, links, Gutenberg block comments (`<!-- wp:... -->`), and shortcodes (`[...]`) intact.
* **BYOK Multi-AI Support**: Works with your own **OpenAI (GPT-4o / GPT-4o-mini)**, **Anthropic Claude (3.5 Haiku / Sonnet)**, **Google Gemini (2.5 Flash / Pro)**, or any **Custom OpenAI-Compatible** endpoint (OpenRouter, DeepSeek, Ollama).
* **Custom Model Override & Connection Tester**: Pick a preset model or type any custom model ID, and verify your API key in one click.
* **Draft Metadata Preservation**: Optionally copies featured images, categories, and tags to the translated draft.
* **Zero-Nag Architecture**: Clean, WCAG 2.1 AA high-contrast admin UI with no intrusive banners or locked tabs.

### Pro Features (Separate Commercial Plugin)
Need to localize an entire blog or WooCommerce catalog? The separate commercial Pro edition is available at [WPForgeHub](https://wpforgehub.com/product/ai-translator/) and is not bundled in this free plugin:
* **Bulk AJAX Translation Queue**: Translate published blog posts, pages, and WooCommerce products one by one via AJAX with live progress tracking, stop control, and duplicate skip protection.
* **Auto-Translate Draft on Publish**: Automatically schedule translated draft(s) in your chosen target languages whenever a new post, page, or product is published.
* **Custom Brand Glossary**: Protect brand names and trademarks from translation or enforce exact terminology replacements across every single and bulk translation.

== Installation ==

1. Upload the `forgehub-ai-translator` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the **Plugins** menu.
3. Go to **Settings > AI Content Translator**, select your AI provider, enter your BYOK API key, and click **Test API Connection**.
4. Open any post or page in the editor, pick a target language in the **ForgeHub AI Content Translator (BYOK)** metabox, and click **Translate & Create Draft**.

== Frequently Asked Questions ==

= Do I need a paid subscription or translation proxy account? =
No. ForgeHub AI Content Translator is 100% Bring-Your-Own-Key (BYOK). Your site communicates directly with OpenAI, Anthropic, Google Gemini, or your custom endpoint using your own API key.

= Will translating a post break my Gutenberg blocks or HTML layout? =
No. The translation prompt strictly instructs the AI model to preserve all HTML tags, classes, URLs, and Gutenberg block comments, and shortcodes are tokenized before translation and restored afterward.

= Does it overwrite my original post? =
Never. Every translation creates a separate new **Draft** post linked to the source post so you can review and publish it when ready.

= Where is my API key stored? =
Your API key is stored locally in your site's own `wp_options` table and sent only to the AI provider endpoint you configure.

== Screenshots ==

1. ForgeHub AI Content Translator settings screen with BYOK multi-AI provider selection, HTML/shortcode preservation controls, and Pro bulk queue and Brand Glossary workspace.

== Changelog ==

= 1.0.0 =
* Initial stable release with BYOK Multi-AI support (OpenAI, Anthropic Claude, Google Gemini, Custom OpenAI-Compatible), editor metabox translation to new draft with HTML/Gutenberg/shortcode protection, and Pro bulk AJAX translation queue for posts and WooCommerce products, auto-translate draft on publish, and Brand Glossary.
