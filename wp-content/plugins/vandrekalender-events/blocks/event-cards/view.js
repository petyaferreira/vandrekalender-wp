/**
 * Event Cards — frontend view module (Interactivity API).
 *
 * The cards are fully server-rendered (see render.php). This module only
 * triggers re-renders through `@wordpress/interactivity-router`: "Vis flere"
 * bumps the `side` URL param. A filter change needs nothing here: the filters
 * store navigates the router once and the router swaps this block's router
 * region too, so the card markup lives in one place — render.php.
 */

import { store } from '@wordpress/interactivity';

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
    yield actions.navigate(url);
  } finally {
    state.navigating = false;
  }
}

const { state } = store('vandrekalender/event-cards', {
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
    *loadMore() {
      const url = new URL(window.location);
      const current = parseInt(url.searchParams.get('side'), 10) || 1;
      url.searchParams.set('side', current + 1);
      yield* navigate(`${url.pathname}${url.search}`);
    },
  },
});
