/**
 * Event Filters — frontend view module (Interactivity API).
 *
 * The controls are bound to the shared `vandrekalender/filters` store
 * (`store.js`) with directives; the store writes the URL and tells the
 * results blocks. The URL stays the single source of truth: render.php sets
 * the first state from it, so reloads and shared links keep their state.
 */

import './store.js';
