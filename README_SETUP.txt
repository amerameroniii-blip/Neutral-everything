NEUTRAL — Clean Build (EN-only, no service worker)

UPLOAD STEPS (InfinityFree / cPanel):
1) Upload this ZIP into public_html and Extract.
2) Rename:
   - theme.txt -> theme.js
   - brain.txt -> brain.js
3) Optional (AI enabled):
   - Create /public_html/api/analyze/.env.php  (hidden file!)
   - Content:
     <?php return "YOUR_OPENAI_API_KEY";
4) Visit your site with cache-bust:
   https://YOURDOMAIN/?v=2000

Notes:
- No service worker is included (on purpose) to avoid iOS caching bugs.
- "Coming soon" shows only when clicking pricing buttons.
- Gibberish / random text returns score 0 + low confidence.


LOGO / ICONS
- Upload the /assets folder too.
- Icons and favicon are inside /assets.
