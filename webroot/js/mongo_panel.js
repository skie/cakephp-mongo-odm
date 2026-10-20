/**
 * Mongo panel EXPLAIN runner.
 *
 * Vanilla, no shell hooks: the generic tab handler already shows the pane.
 * On first open of a `mongo:<key>:explain` tab this posts the stored
 * execution to the panel endpoint and fills the result hooks inline.
 * Loaded once per page via the host layout, not per panel render.
 */
(function () {
  function csrfToken() {
    if (typeof document === 'undefined' || typeof document.cookie !== 'string') {
      return null;
    }
    var match = document.cookie.match(/(?:^|;\s*)csrfToken=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : null;
  }

  function requestId() {
    var root = typeof document === 'undefined' ? null : document.getElementById('debugbar');
    var id = root && typeof root.getAttribute === 'function' ? root.getAttribute('data-dk-request-id') : null;

    return typeof id === 'string' ? id : '';
  }

  function show(element, visible) {
    if (!element || typeof element.setAttribute !== 'function') {
      return;
    }
    if (visible) {
      element.removeAttribute('hidden');
    } else {
      element.setAttribute('hidden', '');
    }
  }

  function fail(section, message) {
    show(section.querySelector('[data-dk-mongo-explain-loading]'), false);
    show(section.querySelector('[data-dk-mongo-explain-result]'), false);
    var box = section.querySelector('[data-dk-mongo-explain-error]');
    var text = section.querySelector('[data-dk-mongo-explain-error-text]');
    if (text) {
      text.textContent = message;
    }
    show(box, true);
  }

  function runExplain(section) {
    var loading = section.querySelector('[data-dk-mongo-explain-loading]');
    var result = section.querySelector('[data-dk-mongo-explain-result]');
    show(loading, true);
    show(result, false);
    show(section.querySelector('[data-dk-mongo-explain-error]'), false);

    var id = requestId();
    var execution = parseInt(section.getAttribute('data-dk-mongo-execution') || '0', 10);
    if (id === '' || !(execution > 0)) {
      fail(section, 'EXPLAIN is unavailable here.');
      return;
    }

    var token = csrfToken();
    fetch('/mongo/explain', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        ...(token !== null ? { 'X-CSRF-Token': token } : {}),
      },
      body: JSON.stringify({ request_id: id, execution: execution }),
    })
      .then(function (response) {
        return response.json();
      })
      .then(function (payload) {
        if (!payload || typeof payload !== 'object') {
          fail(section, 'EXPLAIN is unavailable here.');
          return;
        }
        if (typeof payload.error === 'string' && payload.error !== '') {
          fail(section, payload.error);
          return;
        }
        if (payload.unavailable_reason) {
          fail(section, String(payload.unavailable_reason));
          return;
        }
        if (payload.plan === null || typeof payload.plan !== 'object') {
          fail(section, 'EXPLAIN returned no plan.');
          return;
        }
        var driver = section.querySelector('[data-dk-mongo-explain-driver]');
        if (driver) {
          driver.textContent = typeof payload.driver === 'string' ? payload.driver : 'MongoDB';
        }
        var code = section.querySelector('[data-dk-mongo-explain-plan-code]');
        if (code) {
          code.textContent =
            typeof payload.pretty === 'string' && payload.pretty !== ''
              ? payload.pretty
              : JSON.stringify(payload.plan, null, 2);
          code.removeAttribute('data-highlighted');
          try {
            if (typeof window !== 'undefined' && typeof window.DebugBarHighlight === 'function') {
              window.DebugBarHighlight(section);
            }
          } catch (e) {
            /* highlighting is decorative */
          }
        }
        show(loading, false);
        show(result, true);
      })
      .catch(function () {
        fail(section, 'EXPLAIN request failed.');
      });
  }

  document.addEventListener('click', function (event) {
    var target = event.target instanceof Element ? event.target.closest('[data-dk-tab]') : null;
    if (!target || !target.closest('[data-dk-mongo-panel]')) {
      return;
    }
    var key = target.getAttribute('data-dk-tab') || '';
    if (key.slice(-8) !== ':explain') {
      return;
    }
    var section = target.closest('[data-dk-mongo-detail]');
    if (!section || section.getAttribute('data-dk-explain-loaded') === 'true') {
      return;
    }
    section.setAttribute('data-dk-explain-loaded', 'true');
    runExplain(section);
  });
})();
