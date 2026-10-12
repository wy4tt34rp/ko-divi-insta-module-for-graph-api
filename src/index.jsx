import React, { useEffect, useRef, useState } from 'react';
import { addAction } from '@wordpress/hooks';
import {
  ElementComponents,
  ModuleContainer,
  StyleContainer,
  elementClassnames,
} from '@divi/module';
import { registerModule } from '@divi/module-library';
import { useFetch } from '@divi/rest';
import metadata from './components/instagram-feed/module.json';

const layoutDefaults = metadata.attributes.layoutOptions.default.advanced;
const feedDefaults = metadata.attributes.feedOptions.default.advanced;
const MINIMUM_CARD_WIDTH = 24;

const settingValue = (attrs, group, name, fallback = '') => (
  attrs?.[group]?.advanced?.[name]?.desktop?.value ?? fallback
);

const settingEnabled = (attrs, group, name, fallback = false) => (
  settingValue(attrs, group, name, fallback ? 'on' : 'off') === 'on'
);

const clampPostCount = (value) => {
  const parsed = Number.parseInt(value, 10);
  return Number.isFinite(parsed) ? Math.max(1, Math.min(12, parsed)) : 3;
};

const clampHorizontalGap = (
  value,
  availableWidth,
  feedWidth,
  fullCards,
  peek,
  fillPreviewWidth,
) => {
  const parsed = Number.parseFloat(value);
  const requestedGap = Number.isFinite(parsed) ? Math.max(0, parsed) : 0;
  const gapSlots = peek > 0 ? fullCards : Math.max(0, fullCards - 1);

  if (gapSlots < 1) {
    return 0;
  }

  const previewUsesFullGrid = !fillPreviewWidth && peek > 0 && fullCards > 1;
  const widthBasis = previewUsesFullGrid ? availableWidth : feedWidth;
  const cardSlots = previewUsesFullGrid ? fullCards + 1 : fullCards + peek;
  const maximumGap = Math.max(
    0,
    (Math.max(0, widthBasis) - (cardSlots * MINIMUM_CARD_WIDTH)) / gapSlots,
  );

  return Math.min(requestedGap, maximumGap);
};

const ModuleScriptData = ({ elements }) => elements.scriptData({ attrName: 'module' });

const moduleClassnames = ({ classnamesInstance, attrs }) => {
  classnamesInstance.add(elementClassnames({ attrs: attrs?.module?.decoration ?? {} }));
};

const InstagramFeedStyles = ({ attrs, elements, settings, mode, state, noStyleTag }) => {
  const layoutDefinitions = [
    ['fullCards', '--ko-divi-insta-graph-columns', layoutDefaults.fullCards],
    ['cardPeek', '--ko-divi-insta-graph-card-peek', layoutDefaults.cardPeek],
    [
      'fillPreviewWidth',
      '--ko-divi-insta-graph-fill-preview-width',
      layoutDefaults.fillPreviewWidth,
    ],
    ['horizontalGap', '--ko-divi-insta-graph-horizontal-gap'],
    ['verticalGap', '--ko-divi-insta-graph-vertical-gap'],
    ['cardRadius', '--ko-divi-insta-graph-card-radius'],
  ];

  return (
    <StyleContainer mode={mode} state={state} noStyleTag={noStyleTag}>
      {elements.style({
        attrName: 'module',
        styleProps: {
          disabledOn: {
            disabledModuleVisibility: settings?.disabledModuleVisibility,
          },
        },
      })}
      {elements.style({
        attrName: 'layoutOptions',
        styleProps: {
          advancedStyles: layoutDefinitions.map(([name, property, fallback]) => ({
            componentName: 'divi/common',
            props: {
              attr: attrs?.layoutOptions?.advanced?.[name] ?? fallback ?? {},
              property,
            },
          })),
        },
      })}
      {elements.style({
        attrName: 'feedOptions',
        styleProps: {
          advancedStyles: [{
            componentName: 'divi/common',
            props: {
              attr: attrs?.feedOptions?.advanced?.showArrows ?? feedDefaults.showArrows,
              property: '--ko-divi-insta-graph-show-arrows',
            },
          }],
        },
      })}
      {elements.style({ attrName: 'caption' })}
    </StyleContainer>
  );
};

const InstagramCard = ({
  item,
  isVisible,
  showCaptions,
  openNewTab,
  position,
  total,
}) => {
  const caption = typeof item?.caption === 'string' ? item.caption.trim() : '';
  const timestamp = item?.timestamp ? new Date(item.timestamp) : null;
  const date = timestamp && !Number.isNaN(timestamp.valueOf())
    ? timestamp.toLocaleDateString(undefined, {
      year: 'numeric',
      month: 'long',
      day: 'numeric',
    })
    : '';
  const label = date ? `View Instagram post from ${date}` : 'View Instagram post';

  if (!item?.image_url || !item?.permalink) {
    return null;
  }

  return (
    <a
      className="ko_divi_insta_graph__card"
      role="listitem"
      aria-posinset={position}
      aria-setsize={total}
      aria-hidden={isVisible ? undefined : true}
      tabIndex={isVisible ? undefined : -1}
      href={item.permalink}
      target={openNewTab ? '_blank' : undefined}
      rel={openNewTab ? 'noopener noreferrer' : undefined}
      aria-label={label}
      onClick={(event) => event.preventDefault()}
    >
      <span className="ko_divi_insta_graph__media">
        <img src={item.image_url} alt="" />
      </span>
      {showCaptions && caption && (
        <span className="ko_divi_insta_graph__caption">{caption.slice(0, 220)}</span>
      )}
    </a>
  );
};

const InstagramCarousel = ({
  ariaLabel,
  aspectRatio,
  id,
  imageFit,
  items,
  layoutKey,
  openNewTab,
  showCaptions,
}) => {
  const feedRef = useRef();
  const [currentIndex, setCurrentIndex] = useState(0);
  const [fullCards, setFullCards] = useState(3);
  const [showControls, setShowControls] = useState(false);
  const [visibleIndexes, setVisibleIndexes] = useState(
    () => items.map((item, index) => index),
  );
  const safeId = String(id || 'preview').replace(/[^A-Za-z0-9_-]/g, '-');
  const feedId = `ko-divi-insta-graph-feed-${safeId}`;

  const syncLayout = () => {
    const feed = feedRef.current;

    if (!feed) {
      return;
    }

    feed.style.removeProperty('column-gap');
    const styles = window.getComputedStyle(feed);
    const columns = Number.parseInt(
      styles.getPropertyValue('--ko-divi-insta-graph-columns'),
      10,
    );
    const configuredColumns = Number.isFinite(columns)
      ? Math.max(1, Math.min(6, columns))
      : 2;
    const peekValue = Number.parseFloat(
      styles.getPropertyValue('--ko-divi-insta-graph-card-peek'),
    );
    const peek = Number.isFinite(peekValue)
      ? Math.max(0, Math.min(0.5, peekValue))
      : 0.28;
    const showArrows = (
      styles.getPropertyValue('--ko-divi-insta-graph-show-arrows')
        .trim()
        .toLowerCase()
    ) !== 'off';
    const fillPreviewWidth = (
      styles.getPropertyValue('--ko-divi-insta-graph-fill-preview-width')
        .trim()
        .toLowerCase()
    ) === 'on';
    const visibleCards = configuredColumns;
    const requestedGap = Number.parseFloat(styles.columnGap || styles.gap) || 0;
    const carousel = feed.closest('.ko_divi_insta_graph__carousel');
    const availableWidth = Math.max(0, carousel?.clientWidth || feed.clientWidth);
    let feedWidth = availableWidth;

    if (!fillPreviewWidth && visibleCards === 1 && peek > 0) {
      feedWidth = Math.min(300, Math.max(0, availableWidth - 16));
    }

    const gap = clampHorizontalGap(
      requestedGap,
      availableWidth,
      feedWidth,
      visibleCards,
      peek,
      fillPreviewWidth,
    );

    if (!fillPreviewWidth && visibleCards > 1 && peek > 0) {
      const baseColumns = visibleCards + 1;
      const baseCardWidth = Math.max(
        0,
        (availableWidth - ((baseColumns - 1) * gap)) / baseColumns,
      );
      feedWidth = Math.min(
        availableWidth,
        (baseCardWidth * (visibleCards + peek)) + (visibleCards * gap),
      );
    }

    const gapSlots = peek > 0 ? visibleCards : Math.max(0, visibleCards - 1);
    feedWidth = Math.max(1, feedWidth);
    const cardWidth = Math.max(1, (
      feedWidth - (gapSlots * gap)
    ) / (visibleCards + peek));

    feed.dataset.koColumns = String(configuredColumns);
    feed.style.setProperty('column-gap', `${gap}px`);
    carousel?.style.setProperty(
      '--ko-divi-insta-graph-feed-width',
      `${feedWidth}px`,
    );
    feed.style.setProperty(
      '--ko-divi-insta-graph-card-width',
      `${cardWidth}px`,
    );
    setFullCards(visibleCards);
    setShowControls(
      showArrows
      && items.length > 1
      && feed.scrollWidth > feed.clientWidth + 1,
    );
  };

  const syncIndex = () => {
    const feed = feedRef.current;

    if (!feed) {
      return;
    }

    const feedLeft = feed.getBoundingClientRect().left;
    const feedRight = feed.getBoundingClientRect().right;
    const cards = Array.from(feed.querySelectorAll('.ko_divi_insta_graph__card'));
    let closestIndex = 0;
    let closestDistance = Number.POSITIVE_INFINITY;
    const nextVisibleIndexes = [];

    cards.forEach((card, index) => {
      const cardRect = card.getBoundingClientRect();
      const distance = Math.abs(cardRect.left - feedLeft);
      const ownsFocus = card === document.activeElement
        || card.contains(document.activeElement);

      if (
        ownsFocus
        || (cardRect.left >= feedLeft - 1 && cardRect.right <= feedRight + 1)
      ) {
        nextVisibleIndexes.push(index);
      }

      if (distance < closestDistance) {
        closestDistance = distance;
        closestIndex = index;
      }
    });

    setCurrentIndex(closestIndex);
    setVisibleIndexes((previous) => (
      previous.length === nextVisibleIndexes.length
      && previous.every((value, index) => value === nextVisibleIndexes[index])
        ? previous
        : nextVisibleIndexes
    ));
  };

  const maximumStartIndex = () => {
    const feed = feedRef.current;

    if (!feed) {
      return 0;
    }

    const cards = Array.from(feed.querySelectorAll('.ko_divi_insta_graph__card'));
    const maxScroll = Math.max(0, feed.scrollWidth - feed.clientWidth);
    let maxIndex = 0;
    let closestDistance = Number.POSITIVE_INFINITY;

    cards.forEach((candidate, index) => {
      const distance = Math.abs(candidate.offsetLeft - maxScroll);
      if (distance < closestDistance) {
        closestDistance = distance;
        maxIndex = index;
      }
    });

    return maxIndex;
  };

  const scrollToIndex = (requestedIndex) => {
    const feed = feedRef.current;

    if (!feed || items.length < 2) {
      return;
    }

    const cards = Array.from(feed.querySelectorAll('.ko_divi_insta_graph__card'));
    const maxIndex = maximumStartIndex();

    const index = requestedIndex < 0
      ? maxIndex
      : (requestedIndex > maxIndex ? 0 : requestedIndex);
    const card = cards[index];

    if (!card) {
      return;
    }

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    feed.scrollTo({
      left: card.offsetLeft,
      behavior: reduceMotion ? 'auto' : 'smooth',
    });
    setCurrentIndex(index);
  };

  useEffect(() => {
    const feed = feedRef.current;

    if (!feed) {
      return undefined;
    }

    let animationFrame = 0;
    const queueSync = () => {
      window.cancelAnimationFrame(animationFrame);
      animationFrame = window.requestAnimationFrame(() => {
        syncLayout();
        syncIndex();
      });
    };
    const resizeObserver = typeof ResizeObserver === 'function'
      ? new ResizeObserver(queueSync)
      : null;
    const carousel = feed.closest('.ko_divi_insta_graph__carousel');

    feed.scrollLeft = 0;
    setCurrentIndex(0);
    setVisibleIndexes(items.map((item, index) => index));
    queueSync();
    feed.addEventListener('scroll', queueSync, { passive: true });
    window.addEventListener('resize', queueSync);
    resizeObserver?.observe(carousel || feed);

    return () => {
      window.cancelAnimationFrame(animationFrame);
      feed.removeEventListener('scroll', queueSync);
      window.removeEventListener('resize', queueSync);
      resizeObserver?.disconnect();
    };
  }, [items.length, layoutKey]);

  const lastVisible = Math.min(items.length, currentIndex + fullCards);
  const status = items.length > 0
    ? `Showing posts ${currentIndex + 1} through ${lastVisible} of ${items.length}`
    : '';

  return (
    <div
      className="ko_divi_insta_graph__carousel"
      role="region"
      aria-roledescription="carousel"
      aria-label={ariaLabel}
    >
      <div
        ref={feedRef}
        id={feedId}
        className={`ko_divi_insta_graph__feed ko_divi_insta_graph__feed--${aspectRatio} ko_divi_insta_graph__feed--fit-${imageFit}`}
        role="list"
        tabIndex="0"
        onBlur={() => window.requestAnimationFrame(syncIndex)}
        onFocus={() => window.requestAnimationFrame(syncIndex)}
        onKeyDown={(event) => {
          if (event.target !== event.currentTarget) {
            return;
          }

          if (event.key === 'ArrowLeft') {
            event.preventDefault();
            scrollToIndex(currentIndex - 1);
          } else if (event.key === 'ArrowRight') {
            event.preventDefault();
            scrollToIndex(currentIndex + 1);
          } else if (event.key === 'Home') {
            event.preventDefault();
            scrollToIndex(0);
          } else if (event.key === 'End') {
            event.preventDefault();
            scrollToIndex(maximumStartIndex());
          }
        }}
      >
        {items.map((item, index) => (
          <InstagramCard
            key={item.id}
            item={item}
            isVisible={visibleIndexes.includes(index)}
            showCaptions={showCaptions}
            openNewTab={openNewTab}
            position={index + 1}
            total={items.length}
          />
        ))}
      </div>
      <div className="ko_divi_insta_graph__controls" hidden={!showControls}>
        <button
          type="button"
          className="ko_divi_insta_graph__arrow ko_divi_insta_graph__arrow--prev"
          aria-label="Previous Instagram post"
          aria-controls={feedId}
          onClick={() => scrollToIndex(currentIndex - 1)}
        >
          <span className="et-pb-icon" aria-hidden="true">4</span>
        </button>
        <button
          type="button"
          className="ko_divi_insta_graph__arrow ko_divi_insta_graph__arrow--next"
          aria-label="Next Instagram post"
          aria-controls={feedId}
          onClick={() => scrollToIndex(currentIndex + 1)}
        >
          <span className="et-pb-icon" aria-hidden="true">5</span>
        </button>
      </div>
      <p
        className="ko_divi_insta_graph__status"
        aria-live="polite"
        aria-atomic="true"
      >
        {status}
      </p>
    </div>
  );
};

const InstagramFeedEdit = ({ attrs, elements, id, name }) => {
  const postCount = clampPostCount(settingValue(attrs, 'feedOptions', 'postCount', '6'));
  const showCaptions = settingEnabled(attrs, 'feedOptions', 'showCaptions', false);
  const openNewTab = settingEnabled(attrs, 'feedOptions', 'openNewTab', true);
  const layoutKey = JSON.stringify({
    fullCards: attrs?.layoutOptions?.advanced?.fullCards ?? {},
    cardPeek: attrs?.layoutOptions?.advanced?.cardPeek ?? {},
    fillPreviewWidth: attrs?.layoutOptions?.advanced?.fillPreviewWidth ?? {},
    horizontalGap: attrs?.layoutOptions?.advanced?.horizontalGap ?? {},
    imageFit: attrs?.layoutOptions?.advanced?.imageFit ?? {},
    showArrows: attrs?.feedOptions?.advanced?.showArrows ?? {},
  });
  const ariaLabel = settingValue(
    attrs,
    'feedOptions',
    'ariaLabel',
    'Latest Instagram posts',
  );
  const requestedRatio = settingValue(attrs, 'layoutOptions', 'aspectRatio', 'portrait');
  const validRatios = ['portrait', 'four-five', 'square', 'landscape', 'natural'];
  const aspectRatio = validRatios.includes(requestedRatio) ? requestedRatio : 'portrait';
  const requestedImageFit = settingValue(attrs, 'layoutOptions', 'imageFit', 'cover');
  const validImageFits = ['cover', 'contain'];
  const imageFit = validImageFits.includes(requestedImageFit) ? requestedImageFit : 'cover';
  const { fetch, response, isLoading } = useFetch([]);
  const abortRef = useRef();
  const [requestFailed, setRequestFailed] = useState(false);

  useEffect(() => {
    if (abortRef.current) {
      abortRef.current.abort();
    }

    abortRef.current = new AbortController();
    setRequestFailed(false);

    fetch({
      restRoute: `/ko-divi-insta-graph/v1/feed?limit=${postCount}`,
      method: 'GET',
      signal: abortRef.current.signal,
    }).catch((error) => {
      if (error?.name !== 'AbortError') {
        setRequestFailed(true);
      }
    });

    return () => {
      if (abortRef.current) {
        abortRef.current.abort();
      }
    };
  }, [postCount]);

  const items = Array.isArray(response?.items) ? response.items : [];
  const message = requestFailed
    ? 'The Instagram preview could not be loaded.'
    : (response?.message || 'No Instagram media is available.');

  return (
    <ModuleContainer
      attrs={attrs}
      elements={elements}
      id={id}
      moduleClassName="ko_divi_insta_graph"
      name={name}
      scriptDataComponent={ModuleScriptData}
      stylesComponent={InstagramFeedStyles}
      classnamesFunction={moduleClassnames}
    >
      {elements.styleComponents({ attrName: 'module' })}
      <ElementComponents attrs={attrs?.module?.decoration ?? {}} id={id} />
      {isLoading && (
        <div className="ko_divi_insta_graph__state" role="status">Loading Instagram posts...</div>
      )}
      {!isLoading && items.length > 0 && (
        <InstagramCarousel
          ariaLabel={ariaLabel}
          aspectRatio={aspectRatio}
          id={id}
          imageFit={imageFit}
          items={items.slice(0, postCount)}
          layoutKey={layoutKey}
          openNewTab={openNewTab}
          showCaptions={showCaptions}
        />
      )}
      {!isLoading && items.length < 1 && (
        <div className="ko_divi_insta_graph__state" role="status">{message}</div>
      )}
    </ModuleContainer>
  );
};

const instagramFeedModule = {
  metadata,
  renderers: {
    edit: InstagramFeedEdit,
  },
};

addAction(
  'divi.moduleLibrary.registerModuleLibraryStore.after',
  'ko.diviInstaModuleForGraphApi',
  () => registerModule(instagramFeedModule.metadata, instagramFeedModule),
);
