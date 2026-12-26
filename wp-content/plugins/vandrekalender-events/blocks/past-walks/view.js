/**
 * Past Walks — frontend view module (Interactivity API).
 *
 * The list is server-rendered (see render.php); this module only re-renders
 * it through `@wordpress/interactivity-router`, as Event Cards does. "Vis
 * flere ture" is a link to ?side=N+1: with JavaScript it navigates in place
 * instead of loading a new page. A filter change needs nothing here: the
 * filters store navigates the router once (to a URL without `side`, so the
 * list starts again at the first PER_PAGE walks) and the router swaps this
 * block's router region too.
 */

import { store, getElement, withSyncEvent } from '@wordpress/interactivity';

/**
 * Fetch and morph a URL's router region into the page.
 *
 * @param {string} url Path plus query string to navigate to.
 */
function* navigate(url) {
  // Like Event Cards: "Vis flere" is ignored while its own navigation or a
  // filter change runs. Its link was rendered with the old filters, so
  // following it would replace the filter navigation with the old filters.
  if (state.isNavigating) {
    return;
  }
  state.navigating = true;
  try {
    const { actions } = yield import('@wordpress/interactivity-router');
    // force: always fetch, never replay a page the router cached under this
    // URL. A newer navigation makes the router drop an older one.
    yield actions.navigate(url, { force: true });
  } finally {
    state.navigating = false;
  }
}

const { state } = store('vandrekalender/past-walks', {
  state: {
    navigating: false,
    // Own navigation or a filter change (the filters store navigates once for
    // all result blocks). Used by the loading style.
    get isNavigating() {
      return (
        state.navigating ||
        Boolean(store('vandrekalender/filters').state?.isNavigating)
      );
    },
  },
  actions: {
    loadMore: withSyncEvent(function* (event) {
      event.preventDefault();
      const url = new URL(getElement().ref.href);
      yield* navigate(`${url.pathname}${url.search}`);
    }),
  },
});
