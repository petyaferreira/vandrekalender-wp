/**
 * The shared filters store, `vandrekalender/filters` (Interactivity API).
 *
 * Event Filters, Month Quick Filter and the Event Calendar's month arrows
 * change the filters through `actions.setFilters()`. It is the only place that
 * writes the filter URL, navigates the router once for the results blocks
 * (cards, calendar, past walks) and dispatches `vk:filters-change`, which the
 * map and the filtered count still listen for (step 3 of #203).
 * The first state comes from the URL, set in each block's render.php with
 * `Vandrekalender_Event_Rest_Api::seed_filters_state()`, so no state values
 * are declared here.
 */

import { store, getContext, withSyncEvent } from '@wordpress/interactivity';

const TEXT_KEYS = ['region', 'organiser', 'date_from', 'date_to'];

/**
 * The filters in `state` as URL params keyed by REST param name; filters
 * that are not set are left out.
 *
 * @param {Object} filters The store state.
 * @return {Object} Param values.
 */
function toQuery(filters) {
  const query = {};
  TEXT_KEYS.forEach(key => {
    if (filters[key]) {
      query[key] = filters[key];
    }
  });
  if (filters.length.length) {
    query.length = filters.length.join(',');
  }
  if (filters.is_free) {
    query.is_free = 'true';
  }
  return query;
}

const { state, actions } = store('vandrekalender/filters', {
  state: {
    // Whether a filter navigation is running, and the number of the latest
    // one. The results blocks show their loading style while it is true.
    isNavigating: false,
    navigationId: 0,
    // Whether the length pill in the current context is pressed.
    get lengthPressed() {
      return state.length.includes(getContext().value) ? 'true' : 'false';
    },
    // `aria-current` of the month chip in the current context: "true" when
    // its month is exactly the date range, no attribute otherwise.
    get monthCurrent() {
      const { from, to } = getContext();
      return state.date_from === from && state.date_to === to ? 'true' : null;
    },
  },
  actions: {
    /**
     * Update the filters, write the URL and navigate the router once to it:
     * the router fetches the page once and swaps every router region on it
     * (cards, calendar, past walks). The URL keeps only the filters, plus
     * `params` (the calendar's `maaned`), so `side`, `dag` and `maaned` are
     * dropped otherwise.
     *
     * @param {Object} next   Filters to change, keyed by state name.
     * @param {Object} params Other URL params to keep.
     */
    *setFilters(next, params = {}) {
      TEXT_KEYS.forEach(key => {
        if (key in next) {
          state[key] = next[key] || '';
        }
      });
      if ('length' in next) {
        state.length = [...next.length];
      }
      if ('is_free' in next) {
        state.is_free = Boolean(next.is_free);
      }

      const filters = toQuery(state);
      const query = new URLSearchParams({ ...filters, ...params }).toString();
      const url = query
        ? `${window.location.pathname}?${query}`
        : window.location.pathname;
      // The map and the filtered count read the filters from the URL.
      window.history.replaceState({}, '', url);
      document.dispatchEvent(
        new CustomEvent('vk:filters-change', { detail: filters })
      );

      state.navigationId += 1;
      const id = state.navigationId;
      state.isNavigating = true;
      try {
        const { actions: router } =
          yield import('@wordpress/interactivity-router');
        // `force` skips the router's page cache: the URL is already the new
        // one, and the router module loads on the first navigation, so it
        // would cache the page on screen under that URL and replay it
        // instead of fetching (PR #186). A newer navigation makes the router
        // drop an older one, so the last filter change wins.
        yield router.navigate(url, { force: true });
      } finally {
        if (state.navigationId === id) {
          state.isNavigating = false;
        }
      }
    },
    // A select, a date input or the checkbox of Event Filters changed.
    onChange(event) {
      const { filter } = event.target.dataset;
      actions.setFilters({
        [filter]:
          filter === 'is_free' ? event.target.checked : event.target.value,
      });
    },
    // Avoid full-page submits if the form is ever wrapped in a submit context.
    preventSubmit: withSyncEvent(event => {
      event.preventDefault();
    }),
    toggleLength() {
      const { value } = getContext();
      actions.setFilters({
        length: state.length.includes(value)
          ? state.length.filter(slug => slug !== value)
          : [...state.length, value],
      });
    },
    reset() {
      actions.setFilters({
        region: '',
        organiser: '',
        length: [],
        date_from: '',
        date_to: '',
        is_free: false,
      });
    },
    // A Month Quick Filter chip: its month, or no dates when it is the
    // active one. Modified clicks keep the link's own behaviour.
    // `withSyncEvent` because WordPress runs actions that need
    // `preventDefault()` asynchronously without it.
    selectMonth: withSyncEvent(event => {
      if (event.metaKey || event.ctrlKey || event.shiftKey) {
        return;
      }
      event.preventDefault();
      const { from, to } = getContext();
      const active = state.date_from === from && state.date_to === to;
      actions.setFilters({
        date_from: active ? '' : from,
        date_to: active ? '' : to,
      });
    }),
  },
});

export { state, actions };
