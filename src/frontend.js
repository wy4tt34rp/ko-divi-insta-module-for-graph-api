(function () {
  'use strict';

  var CAROUSEL_SELECTOR = '[data-ko-divi-insta-carousel]';
  var CARD_SELECTOR = '.ko_divi_insta_graph__card';
  var states = new WeakMap();
  var mutationTimer = 0;

  function clampColumns(value) {
    var parsed = parseInt(value, 10);
    return Number.isFinite(parsed) ? Math.max(1, Math.min(6, parsed)) : 3;
  }

  function closestCardIndex(state) {
    var feedLeft = state.feed.getBoundingClientRect().left;
    var closestIndex = 0;
    var closestDistance = Number.POSITIVE_INFINITY;

    state.cards.forEach(function (card, index) {
      var distance = Math.abs(card.getBoundingClientRect().left - feedLeft);
      if (distance < closestDistance) {
        closestDistance = distance;
        closestIndex = index;
      }
    });

    return closestIndex;
  }

  function updateStatus(state) {
    var first = state.current + 1;
    var last = Math.min(state.cards.length, first + state.fullCards - 1);

    state.status.textContent = state.cards.length
      ? 'Showing posts ' + first + ' through ' + last + ' of ' + state.cards.length
      : '';
  }

  function updateCardVisibility(state) {
    var feedRect = state.feed.getBoundingClientRect();
    var activeElement = document.activeElement;

    state.cards.forEach(function (card) {
      var cardRect = card.getBoundingClientRect();
      var isVisible = cardRect.right > feedRect.left + 1
        && cardRect.left < feedRect.right - 1;
      var ownsFocus = card === activeElement || card.contains(activeElement);

      if (isVisible || ownsFocus) {
        card.removeAttribute('aria-hidden');
        card.removeAttribute('tabindex');
      } else {
        card.setAttribute('aria-hidden', 'true');
        card.setAttribute('tabindex', '-1');
      }
    });
  }

  function maximumStartIndex(state) {
    var maxScroll = Math.max(0, state.feed.scrollWidth - state.feed.clientWidth);
    var maxIndex = 0;
    var closestDistance = Number.POSITIVE_INFINITY;

    state.cards.forEach(function (candidate, index) {
      var distance = Math.abs(candidate.offsetLeft - maxScroll);
      if (distance < closestDistance) {
        closestDistance = distance;
        maxIndex = index;
      }
    });

    return maxIndex;
  }

  function refresh(state) {
    var styles = window.getComputedStyle(state.feed);
    var columns = clampColumns(
      styles.getPropertyValue('--ko-divi-insta-graph-columns')
    );
    var isPhone = window.matchMedia('(max-width: 767px)').matches;
    var isNarrow = window.matchMedia('(max-width: 1384px)').matches;
    var fullCards = isPhone ? 1 : (isNarrow ? 2 : columns);
    var peek = isNarrow ? 0.28 : 0;
    var gap = parseFloat(styles.columnGap || styles.gap) || 0;
    var availableWidth = state.root.clientWidth || state.feed.clientWidth;
    var feedWidth = availableWidth;

    if (isPhone) {
      feedWidth = Math.min(300, Math.max(0, availableWidth - 16));
    } else if (isNarrow) {
      var threeCardWidth = Math.max(0, (availableWidth - (2 * gap)) / 3);
      feedWidth = Math.min(
        availableWidth,
        (threeCardWidth * 2.28) + (2 * gap)
      );
    }

    var gapSlots = peek > 0 ? fullCards : Math.max(0, fullCards - 1);
    var cardWidth = (
      feedWidth - (gapSlots * gap)
    ) / (fullCards + peek);
    state.feed.dataset.koColumns = String(columns);
    state.fullCards = fullCards;
    state.root.style.setProperty(
      '--ko-divi-insta-graph-feed-width',
      feedWidth + 'px'
    );
    if (Number.isFinite(cardWidth) && cardWidth > 0) {
      state.feed.style.setProperty(
        '--ko-divi-insta-graph-card-width',
        cardWidth + 'px'
      );
    }
    var hasOverflow = state.cards.length > 1
      && state.feed.scrollWidth > state.feed.clientWidth + 1;

    state.controls.hidden = !hasOverflow;
    state.previous.disabled = !hasOverflow;
    state.next.disabled = !hasOverflow;
    state.root.classList.toggle('ko_divi_insta_graph__carousel--ready', hasOverflow);
    state.current = closestCardIndex(state);
    updateCardVisibility(state);
    updateStatus(state);
  }

  function queueRefresh(state) {
    window.cancelAnimationFrame(state.animationFrame);
    state.animationFrame = window.requestAnimationFrame(function () {
      refresh(state);
    });
  }

  function goTo(state, requestedIndex) {
    if (state.cards.length < 2) {
      return;
    }

    var maxIndex = maximumStartIndex(state);

    var index = requestedIndex < 0
      ? maxIndex
      : (requestedIndex > maxIndex ? 0 : requestedIndex);
    var card = state.cards[index];
    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    state.current = index;
    state.feed.scrollTo({
      left: card.offsetLeft,
      behavior: reduceMotion ? 'auto' : 'smooth',
    });
    updateStatus(state);
  }

  function init(root) {
    if (!root || states.has(root)) {
      return;
    }

    var feed = root.querySelector('.ko_divi_insta_graph__feed');
    var controls = root.querySelector('.ko_divi_insta_graph__controls');
    var previous = root.querySelector('.ko_divi_insta_graph__arrow--prev');
    var next = root.querySelector('.ko_divi_insta_graph__arrow--next');
    var status = root.querySelector('.ko_divi_insta_graph__status');
    var cards = feed ? Array.prototype.slice.call(feed.querySelectorAll(CARD_SELECTOR)) : [];

    if (!feed || !controls || !previous || !next || !status || cards.length < 1) {
      return;
    }

    var state = {
      animationFrame: 0,
      cards: cards,
      controls: controls,
      current: 0,
      feed: feed,
      fullCards: 3,
      next: next,
      previous: previous,
      resizeObserver: null,
      root: root,
      status: status,
    };

    states.set(root, state);

    previous.addEventListener('click', function () {
      goTo(state, state.current - 1);
    });
    next.addEventListener('click', function () {
      goTo(state, state.current + 1);
    });
    feed.addEventListener('scroll', function () {
      queueRefresh(state);
    }, { passive: true });
    feed.addEventListener('focusin', function () {
      queueRefresh(state);
    });
    feed.addEventListener('focusout', function () {
      queueRefresh(state);
    });
    feed.addEventListener('keydown', function (event) {
      if (event.target !== feed) {
        return;
      }

      if (event.key === 'ArrowLeft') {
        event.preventDefault();
        goTo(state, state.current - 1);
      } else if (event.key === 'ArrowRight') {
        event.preventDefault();
        goTo(state, state.current + 1);
      } else if (event.key === 'Home') {
        event.preventDefault();
        goTo(state, 0);
      } else if (event.key === 'End') {
        event.preventDefault();
        goTo(state, maximumStartIndex(state));
      }
    });

    if (typeof window.ResizeObserver === 'function') {
      state.resizeObserver = new window.ResizeObserver(function () {
        queueRefresh(state);
      });
      state.resizeObserver.observe(feed);
    } else {
      window.addEventListener('resize', function () {
        queueRefresh(state);
      });
    }

    queueRefresh(state);
  }

  function initAll(scope) {
    if (scope.matches && scope.matches(CAROUSEL_SELECTOR)) {
      init(scope);
    }
    if (scope.querySelectorAll) {
      scope.querySelectorAll(CAROUSEL_SELECTOR).forEach(init);
    }
  }

  function observe() {
    if (!document.body || typeof window.MutationObserver !== 'function') {
      return;
    }

    new window.MutationObserver(function (mutations) {
      window.clearTimeout(mutationTimer);
      mutationTimer = window.setTimeout(function () {
        mutations.forEach(function (mutation) {
          mutation.addedNodes.forEach(function (node) {
            if (node.nodeType === 1) {
              initAll(node);
            }
          });
        });
      }, 60);
    }).observe(document.body, {
      childList: true,
      subtree: true,
    });
  }

  function boot() {
    initAll(document);
    observe();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot, { once: true });
  } else {
    boot();
  }
}());
