(function () {
  'use strict';

  var CAROUSEL_SELECTOR = '[data-ko-divi-insta-carousel]';
  var CARD_SELECTOR = '.ko_divi_insta_graph__card';
  var states = new WeakMap();
  var mutationTimer = 0;
  var MINIMUM_CARD_WIDTH = 24;

  function clampColumns(value) {
    var parsed = parseInt(value, 10);
    return Number.isFinite(parsed) ? Math.max(1, Math.min(6, parsed)) : 2;
  }

  function clampPeek(value) {
    var parsed = parseFloat(value);
    return Number.isFinite(parsed) ? Math.max(0, Math.min(0.5, parsed)) : 0.28;
  }

  function clampHorizontalGap(
    value,
    availableWidth,
    feedWidth,
    fullCards,
    peek,
    fillPreviewWidth
  ) {
    var parsed = parseFloat(value);
    var requestedGap = Number.isFinite(parsed) ? Math.max(0, parsed) : 0;
    var gapSlots = peek > 0 ? fullCards : Math.max(0, fullCards - 1);

    if (gapSlots < 1) {
      return 0;
    }

    var previewUsesFullGrid = !fillPreviewWidth && peek > 0 && fullCards > 1;
    var widthBasis = previewUsesFullGrid ? availableWidth : feedWidth;
    var cardSlots = previewUsesFullGrid ? fullCards + 1 : fullCards + peek;
    var maximumGap = Math.max(
      0,
      (Math.max(0, widthBasis) - (cardSlots * MINIMUM_CARD_WIDTH)) / gapSlots
    );

    return Math.min(requestedGap, maximumGap);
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
      var isVisible = cardRect.left >= feedRect.left - 1
        && cardRect.right <= feedRect.right + 1;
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
    state.feed.style.removeProperty('column-gap');
    var styles = window.getComputedStyle(state.feed);
    var columns = clampColumns(
      styles.getPropertyValue('--ko-divi-insta-graph-columns')
    );
    var peek = clampPeek(
      styles.getPropertyValue('--ko-divi-insta-graph-card-peek')
    );
    var showArrows = (
      styles.getPropertyValue('--ko-divi-insta-graph-show-arrows')
        .trim()
        .toLowerCase()
    ) !== 'off';
    var fillPreviewWidth = (
      styles.getPropertyValue('--ko-divi-insta-graph-fill-preview-width')
        .trim()
        .toLowerCase()
    ) === 'on';
    var fullCards = columns;
    var requestedGap = parseFloat(styles.columnGap || styles.gap) || 0;
    var availableWidth = Math.max(
      0,
      state.root.clientWidth || state.feed.clientWidth
    );
    var feedWidth = availableWidth;

    if (!fillPreviewWidth && fullCards === 1 && peek > 0) {
      feedWidth = Math.min(300, Math.max(0, availableWidth - 16));
    }

    var gap = clampHorizontalGap(
      requestedGap,
      availableWidth,
      feedWidth,
      fullCards,
      peek,
      fillPreviewWidth
    );

    if (!fillPreviewWidth && fullCards > 1 && peek > 0) {
      var baseColumns = fullCards + 1;
      var baseCardWidth = Math.max(
        0,
        (availableWidth - ((baseColumns - 1) * gap)) / baseColumns
      );
      feedWidth = Math.min(
        availableWidth,
        (baseCardWidth * (fullCards + peek)) + (fullCards * gap)
      );
    }

    var gapSlots = peek > 0 ? fullCards : Math.max(0, fullCards - 1);
    feedWidth = Math.max(1, feedWidth);
    var cardWidth = Math.max(1, (
      feedWidth - (gapSlots * gap)
    ) / (fullCards + peek));
    state.feed.dataset.koColumns = String(columns);
    state.fullCards = fullCards;
    state.feed.style.setProperty('column-gap', gap + 'px');
    state.root.style.setProperty(
      '--ko-divi-insta-graph-feed-width',
      feedWidth + 'px'
    );
    state.feed.style.setProperty(
      '--ko-divi-insta-graph-card-width',
      cardWidth + 'px'
    );
    var hasOverflow = state.cards.length > 1
      && state.feed.scrollWidth > state.feed.clientWidth + 1;

    state.controls.hidden = !hasOverflow || !showArrows;
    state.previous.disabled = !hasOverflow || !showArrows;
    state.next.disabled = !hasOverflow || !showArrows;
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
      state.resizeObserver.observe(root);
    }

    window.addEventListener('resize', function () {
      queueRefresh(state);
    });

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
