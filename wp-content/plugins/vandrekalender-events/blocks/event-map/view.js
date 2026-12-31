/**
 * Event Map — frontend view module (Interactivity API).
 *
 * Leaflet needs the client, so unlike the Event Cards block this one only
 * partially server-renders: render.php embeds the map config and the initial
 * pin payload in the block context, and this module lazy-loads Leaflet (and
 * the marker-cluster plugin) from its npm bundle and drops the embedded pins — no REST
 * request on first paint. A filter change refetches pins from the
 * /events/locations endpoint. The map re-measures itself when it becomes
 * visible (e.g. inside a hidden tab).
 *
 * The filters listener is attached in `callbacks.init` rather than a
 * `data-wp-on-document--` directive because the directive parser rejects the
 * colon in the event name.
 */

import { store, getContext, getElement } from '@wordpress/interactivity';

// Leaflet and the cluster plugin are npm dependencies, imported lazily so
// pages without a map do not load them (webpack splits them into a chunk).
// The stylesheets are bundled into the block's style-index.css
// (leaflet/style.css, imported in index.js) and enqueued by WordPress: the
// interactivity router manages the <head> across client-side navigations, and
// JS-injected <link> tags come out of that morphing present but no longer
// applied.

// Leaflet instances per block wrapper, so actions (resetView) can reach the
// map created in callbacks.init. Leaflet objects are not serialisable, so
// they cannot live in the context itself.
const instances = new WeakMap();

/**
 * Ensure Leaflet and the cluster plugin are loaded.
 *
 * Leaflet stays on the global `L`, which the route map block shares. The
 * cluster plugin (2.x) is an ES module that imports Leaflet itself and no
 * longer adds itself to `L`, so its class is returned instead. A failed
 * import rejects, and the caller shows the init error: the map has no silent
 * unclustered fallback.
 *
 * @return {Promise<Function>} Resolves to the MarkerClusterGroup class.
 */
async function ensureLeaflet() {
  if (!window.L) {
    const leaflet = await import('leaflet');
    window.L = leaflet.default || leaflet;
  }
  const { MarkerClusterGroup } = await import('leaflet.markercluster');
  return MarkerClusterGroup;
}

/**
 * Read filters from the URL.
 *
 * @return {Object} Filter values keyed by REST param name.
 */
function readUrlFilters() {
  const params = new URLSearchParams(window.location.search);
  const filters = {};
  ['region', 'organiser', 'length', 'is_free', 'date_from', 'date_to'].forEach(
    key => {
      const value = params.get(key);
      if (value) {
        filters[key] = value;
      }
    }
  );
  return filters;
}

/**
 * Build popup HTML for an event.
 *
 * @param {Object} event Event payload.
 * @param {Object} i18n  Translated labels from the server-rendered context.
 * @return {string} Popup markup.
 */
function popupHtml(event, i18n) {
  // Preformatted server-side from Settings → General, so the popup matches
  // event cards and the info card. Falls back to the raw date if absent.
  const date = event.date_label || event.date || '';
  const dist = (event.distances_km || []).length
    ? `${event.distances_km.join(', ')} km`
    : '';
  const price = event.is_free
    ? i18n.free
    : event.price_from != null
      ? i18n.priceFrom.replace('%d', Math.round(event.price_from))
      : i18n.priceUnknown;
  const meta = [date, dist, price].filter(Boolean).join(' · ');

  return `<div class="vk-map__popup">
		<strong>${event.title}</strong>
		${meta ? `<span class="vk-map__popup-meta">${meta}</span>` : ''}
		<a href="${event.permalink}">${i18n.details}</a>
	</div>`;
}

store('vandrekalender/event-map', {
  actions: {
    resetView() {
      const ctx = getContext();
      const { ref } = getElement();
      const instance = instances.get(ref.closest('.vk-map'));
      if (instance) {
        instance.map.setView([ctx.lat, ctx.lng], ctx.zoom, { animate: false });
      }
    },
  },
  callbacks: {
    init() {
      // The island (getElement().ref) is only the small controls strip; the
      // canvas lives outside it so island re-renders can never wipe Leaflet's
      // DOM. The context is read-only config, and status/reset visibility are
      // mutated directly on the elements — a context write would re-render
      // the island and reset them to their server-rendered state.
      const ctx = getContext();
      const root = getElement().ref.closest('.vk-map');
      const canvas = root.querySelector('.vk-map__canvas');
      const statusEl = root.querySelector('.vk-map__status');
      const resetEl = root.querySelector('.vk-map__reset');

      let instance = null;
      let pendingReload = false;
      let cancelled = false;
      let requestId = 0;

      const setStatus = text => {
        statusEl.textContent = text || '';
        statusEl.hidden = !text;
      };

      const readFilters = () => ({ ...readUrlFilters(), ...ctx.presets });

      function renderPins(events) {
        const L = window.L;
        // The camera never follows the pins: this is a Denmark-only map, so
        // the view stays put and filter changes only swap markers. Moving the
        // camera here caused a family of bugs — fits computed against a
        // hidden (zero-size) container, and cluster-layer mutations landing
        // mid pan/zoom animation freeze Leaflet mid-frame. stop() guards
        // against a user-initiated pan/zoom still running.
        instance.map.stop();
        instance.layer.clearLayers();
        const points = [];
        (Array.isArray(events) ? events : []).forEach(event => {
          if (
            event.lat == null ||
            event.lng == null ||
            (event.lat === 0 && event.lng === 0)
          ) {
            return;
          }
          const marker = L.marker([event.lat, event.lng], {
            icon: instance.pinIcon,
          });
          marker.bindPopup(popupHtml(event, ctx.i18n), { closeButton: false });

          // Hovering shows the popup while the mouse is on the pin or the
          // popup. A click or tap keeps it open until the visitor closes it.
          let kept = false;
          let closeTimer;
          const cancelClose = () => clearTimeout(closeTimer);
          const scheduleClose = () => {
            if (!kept) {
              closeTimer = setTimeout(() => marker.closePopup(), 200);
            }
          };

          marker.on('mouseover', function () {
            cancelClose();
            this.openPopup();
          });
          marker.on('mouseout', scheduleClose);
          // Leaflet's own click handler, which runs first, closes a popup that
          // is already open. A tap sends a mouseover before its click, so on a
          // phone the popup would close at once.
          marker.on('click', function () {
            cancelClose();
            this.openPopup();
            kept = true;
          });
          marker.on('popupclose', () => {
            kept = false;
          });

          marker.on('popupopen', function () {
            const popupEl = this.getPopup().getElement();
            popupEl.addEventListener('mouseenter', cancelClose);
            popupEl.addEventListener('mouseleave', scheduleClose);
          });

          instance.layer.addLayer(marker);
          points.push([event.lat, event.lng]);
        });

        resetEl.hidden = false;

        if (points.length) {
          setStatus('');
        } else {
          setStatus(ctx.i18n.noMatches);
        }
      }

      async function load() {
        const current = ++requestId;
        setStatus(ctx.i18n.loading);

        try {
          const query = new URLSearchParams(readFilters()).toString();
          const response = await fetch(
            `${ctx.restUrl}${query ? `?${query}` : ''}`
          );
          if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
          }
          const events = await response.json();
          if (current !== requestId || cancelled) {
            return;
          }
          renderPins(events);
        } catch (err) {
          if (current !== requestId || cancelled) {
            return;
          }
          setStatus(ctx.i18n.loadError);
        }
      }

      const onFiltersChange = () => {
        if (instance) {
          load();
        } else {
          // Leaflet is still loading; render fresh pins once it is ready
          // instead of the (now stale) server-embedded ones.
          pendingReload = true;
        }
      };
      document.addEventListener('vk:filters-change', onFiltersChange);

      // Re-measure when the map becomes visible again, in case the layout
      // changed while it was hidden (e.g. the window was resized).
      const remeasure = () => {
        if (instance && canvas.offsetWidth > 0) {
          instance.map.invalidateSize();
        }
      };
      document.addEventListener('vk:tab-shown', remeasure);
      const observer =
        'ResizeObserver' in window ? new ResizeObserver(remeasure) : null;
      if (observer) {
        observer.observe(canvas);
      }

      // Resolve once the canvas has real dimensions. A Leaflet map must never
      // be created against a hidden (zero-size) container: every later
      // calculation — cluster maths, panning, tile layout — inherits the
      // broken geometry and no invalidateSize/setView repairs it. Inside a
      // hidden tab this waits for the Tabs block's `vk:tab-shown`, with a
      // slow poll as a safety net for any other way of becoming visible.
      const waitForVisible = () =>
        new Promise(resolve => {
          if (canvas.offsetWidth > 0) {
            resolve();
            return;
          }
          let timer = null;
          const check = () => {
            if (cancelled || canvas.offsetWidth > 0) {
              document.removeEventListener('vk:tab-shown', check);
              clearInterval(timer);
              resolve();
            }
          };
          document.addEventListener('vk:tab-shown', check);
          timer = setInterval(check, 500);
        });

      (async () => {
        let MarkerClusterGroup;
        try {
          MarkerClusterGroup = await ensureLeaflet();
        } catch (e) {
          setStatus(ctx.i18n.initError);
          return;
        }
        await waitForVisible();
        if (cancelled) {
          return;
        }

        const L = window.L;
        const map = L.map(canvas, { scrollWheelZoom: true }).setView(
          [ctx.lat, ctx.lng],
          ctx.zoom
        );

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
          attribution: '© OpenStreetMap',
          maxZoom: 18,
        }).addTo(map);

        const pinIcon = L.divIcon({
          className: 'vk-map__pin-wrap',
          html: '<span class="vk-map__pin"></span>',
          iconSize: [22, 22],
          iconAnchor: [11, 22],
          popupAnchor: [0, -20],
        });

        const layer = new MarkerClusterGroup();
        map.addLayer(layer);

        instance = { map, layer, pinIcon };
        instances.set(root, instance);

        if (pendingReload) {
          load();
        } else {
          renderPins(ctx.locations);
        }
      })();

      return () => {
        cancelled = true;
        requestId++;
        document.removeEventListener('vk:filters-change', onFiltersChange);
        document.removeEventListener('vk:tab-shown', remeasure);
        if (observer) {
          observer.disconnect();
        }
        if (instance) {
          instance.map.remove();
          instance = null;
        }
        instances.delete(root);
      };
    },
  },
});
