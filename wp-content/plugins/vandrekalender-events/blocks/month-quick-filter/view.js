/**
 * Month Quick Filter — frontend view module (Interactivity API).
 *
 * Without JavaScript a chip is a plain link. With it, a click calls the
 * shared `vandrekalender/filters` store (see `blocks/event-filters/store.js`),
 * which sets `date_from` / `date_to`, keeps the other filters, drops `side`
 * and tells the results blocks. `aria-current` follows the store's state, so
 * it also follows the Event Filters date inputs and its reset button.
 * Clicking the active chip clears both dates.
 */

import '../event-filters/store.js';
