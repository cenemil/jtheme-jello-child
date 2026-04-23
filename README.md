# jtheme-jello-child

Jtheme Jello Child theme by Jezweb — generic child theme for the Jello parent.

## Features

### Deferred Tracking (v1.1.0+)

Customizer toggle that moves Google Tag Manager, Google Analytics, Meta Pixel, and any other tracking scripts to the footer and defers them until the browser has finished painting the page. Improves LCP / Core Web Vitals without losing tracking data.

**Usage:**

1. WordPress admin → **Appearance → Customize → Deferred Tracking**.
2. Paste your tracking snippets (GTM / GA / Pixel / etc.) into the **Tracking code** textarea. Include both `<script>` and `<noscript>` tags as each vendor provides — multiple snippets can be stacked.
3. Tick **Enable deferred tracking**.
4. Publish.
5. If you previously had the same code in **Customizer → Header Box → GTM / GA**, clear those fields (an admin notice will warn you if they're still populated).

**How it works:**

- `<script>` blocks are parsed out and emitted as a single deferred loader in `wp_footer` at priority 99. Client-side IIFE waits for `window.load`, then `requestIdleCallback` (with 2s timeout fallback), then injects each block as a real `<script>` element.
- `<noscript>` blocks are emitted at `wp_body_open` (body-top) per GTM specification. Pure HTML — zero performance cost.

**Kill switch:**

```php
// wp-config.php
define( 'JW_DISABLE_DEFERRED_TRACKING', true );
```

Disables the feature regardless of Customizer toggle.
