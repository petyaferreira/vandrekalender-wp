/**
 * Event Calendar — frontend view module (Interactivity API).
 *
 * The month grid and the selected day's events are fully server-rendered (see
 * render.php). This module only triggers re-renders through
 * `@wordpress/interactivity-router`: month navigation writes the `maaned` URL
 * param and clicking a day toggles the `dag` param. A filter change needs
 * nothing here: the filters store navigates the router once and the router
 * swaps this block's router region too, so the calendar markup lives in one
 * place — render.php.
 */

import { store, getElement } from '@wordpress/interactivity';
import { actions as filterActions } from '../event-filters/store.js';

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
 * Fetch and morph a URL's router region into the page.
 *
 * @param {string} url Path plus query string to navigate to.
 */
function* navigate(url) {
  if (state.navigating) {
    return;
  }
  state.navigating = true;
  try {
    const { actions } = yield import('@wordpress/interactivity-router');
    // `force` skips the router's page cache. The filters store rewrites the
    // URL (history.replaceState) before it navigates, so if the router module
    // happens to initialise after that — it is imported lazily, on the first
    // navigation — it caches the current, unfiltered DOM under the new URL and
    // a plain navigate would replay that stale page instead of fetching.
    yield actions.navigate(url, { force: true });
  } finally {
    state.navigating = false;
  }
}

const { state } = store('vandrekalender/event-calendar', {
  state: {
    navigating: false,
    // Own navigation or a filter change (the filters store navigates once for
    // all result blocks). Used by the loading style and the disabled buttons.
    get isNavigating() {
      return (
        state.navigating ||
        Boolean(store('vandrekalender/filters').state?.isNavigating)
      );
    },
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
      // month empty, so leaving the month drops the range through the
      // filters store, which writes the URL (with this month) and navigates
      // once, so every block follows (cards, filter inputs, month chips).
      if (
        isWholeMonth(
          url.searchParams.get('date_from'),
          url.searchParams.get('date_to')
        )
      ) {
        yield filterActions.setFilters(
          { date_from: '', date_to: '' },
          { maaned: month }
        );
        return;
      }

      yield* navigate(`${url.pathname}${url.search}`);
    },
    *selectDay() {
      const { day } = getElement().ref.dataset;
      const url = new URL(window.location);
      // The button's `is-selected` class tells whether the day is open, not the
      // URL: today is open without a `dag` param. Closing sets an empty `dag=`,
      // which render.php reads as "closed by the visitor".
      if (getElement().ref.classList.contains('is-selected')) {
        url.searchParams.set('dag', '');
      } else {
        url.searchParams.set('dag', day);
      }
      yield* navigate(`${url.pathname}${url.search}`);
    },
  },
});
