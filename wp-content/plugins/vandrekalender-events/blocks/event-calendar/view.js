/**
 * Event Calendar — frontend view module (Interactivity API).
 *
 * The month grid and the selected day's events are fully server-rendered (see
 * render.php). This module only triggers re-renders through
 * `@wordpress/interactivity-router`: month navigation writes the `maaned` URL
 * param, clicking a day toggles the `dag` param, and a `vk:filters-change`
 * event from the Event Filters block re-navigates with the new filters. The
 * router fetches the page and swaps this block's router region, so the
 * calendar markup lives in one place — render.php.
 *
 * The filters listener is attached in `callbacks.init` rather than a
 * `data-wp-on-document--` directive because the directive parser rejects the
 * colon in the event name.
 */

import { store, getElement } from '@wordpress/interactivity';

// The filter params the `vk:filters-change` event carries, as in the Event
// Filters and Month Quick Filter blocks.
const FILTER_KEYS = [
  'region',
  'organiser',
  'length',
  'date_from',
  'date_to',
  'is_free',
];

/**
 * Whether a date range covers exactly one calendar month.
 *
 * @param {string|null} from Range start, YYYY-MM-DD.
 * @param {string|null} to   Range end, YYYY-MM-DD.
 * @return {boolean} True for e.g. 2027-02-01 to 2027-02-28.
 */
function isWholeMonth(from, to) {
  const match = /^(\d{4})-(\d{2})-01$/.exec(from || '');
  if (!match) {
    return false;
  }
  const year = Number(match[1]);
  const month = Number(match[2]);
  // Day 0 of the next month is the last day of this one.
  const lastDay = new Date(Date.UTC(year, month, 0)).getUTCDate();
  return to === `${match[1]}-${match[2]}-${String(lastDay).padStart(2, '0')}`;
}

/**
 * The filters in a query string, keyed by REST param name.
 *
 * @param {URLSearchParams} params The URL's params.
 * @return {Object} Filter values.
 */
function filtersFrom(params) {
  const filters = {};
  FILTER_KEYS.forEach(key => {
    if (params.get(key)) {
      filters[key] = params.get(key);
    }
  });
  return filters;
}

/**
 * Fetch and morph a URL's router region into the page.
 *
 * @param {string} url Path plus query string to navigate to.
 */
function* navigate(url) {
  if (state.isNavigating) {
    return;
  }
  state.isNavigating = true;
  try {
    const { actions } = yield import('@wordpress/interactivity-router');
    // `force` skips the router's page cache. The filters block rewrites the
    // URL (history.replaceState) before it dispatches, so if the router module
    // happens to initialise after that — it is imported lazily, on the first
    // navigation — it caches the current, unfiltered DOM under the new URL and
    // a plain navigate would replay that stale page instead of fetching.
    yield actions.navigate(url, { force: true });
  } finally {
    state.isNavigating = false;
  }
}

const { state, actions } = store('vandrekalender/event-calendar', {
  state: {
    isNavigating: false,
  },
  actions: {
    // The clicked button carries its payload in a plain data attribute (not
    // data-wp-context): the router morphs reused elements in place and their
    // context keeps its initial value, so context would go stale after the
    // first navigation.
    *goToMonth() {
      const { month } = getElement().ref.dataset;
      const url = new URL(window.location);
      url.searchParams.set('maaned', month);
      url.searchParams.delete('dag');

      // A date range of exactly one month is a month picked with the Month
      // Quick Filter (or typed as such). Keeping it would leave every other
      // month empty, so leaving the month drops the range, and the other
      // blocks (cards, filter inputs, month chips) follow through the usual
      // event. `refresh()` then navigates to this URL, so no second
      // navigation here.
      if (
        isWholeMonth(
          url.searchParams.get('date_from'),
          url.searchParams.get('date_to')
        )
      ) {
        url.searchParams.delete('date_from');
        url.searchParams.delete('date_to');
        url.searchParams.delete('side');
        window.history.replaceState({}, '', `${url.pathname}${url.search}`);
        document.dispatchEvent(
          new CustomEvent('vk:filters-change', {
            detail: filtersFrom(url.searchParams),
          })
        );
        return;
      }

      yield* navigate(`${url.pathname}${url.search}`);
    },
    *selectDay() {
      const { day } = getElement().ref.dataset;
      const url = new URL(window.location);
      if (url.searchParams.get('dag') === day) {
        url.searchParams.delete('dag');
      } else {
        url.searchParams.set('dag', day);
      }
      yield* navigate(`${url.pathname}${url.search}`);
    },
    *refresh() {
      // The filters block writes the new filter state into the URL (dropping
      // `maaned` and `dag`) before dispatching, so this resets the calendar
      // to the current month — deliberately the same URL the Event Cards
      // block navigates to, so the two concurrent navigations cannot land on
      // different pages.
      yield* navigate(`${window.location.pathname}${window.location.search}`);
    },
  },
  callbacks: {
    init() {
      const onFiltersChange = () => actions.refresh();
      document.addEventListener('vk:filters-change', onFiltersChange);
      return () =>
        document.removeEventListener('vk:filters-change', onFiltersChange);
    },
  },
});
