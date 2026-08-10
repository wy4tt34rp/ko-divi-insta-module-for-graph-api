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

const settingValue = (attrs, group, name, fallback = '') => (
  attrs?.[group]?.advanced?.[name]?.desktop?.value ?? fallback
);

const settingEnabled = (attrs, group, name, fallback = false) => (
  settingValue(attrs, group, name, fallback ? 'on' : 'off') === 'on'
);

const responsiveToggleValues = (attrs, group, name, fallback = false) => {
  const setting = attrs?.[group]?.advanced?.[name];
  const fallbackValue = fallback ? 'on' : 'off';

  if (setting === 'on' || setting === 'off') {
    return {
      desktop: setting,
      tablet: setting,
      phone: setting,
    };
  }

  let inherited = fallbackValue;
  return ['desktop', 'tablet', 'phone'].reduce((values, device) => {
    const deviceValue = setting?.[device]?.value;

    if (deviceValue === 'on' || deviceValue === 'off') {
      inherited = deviceValue;
    }

    return {
      ...values,
      [device]: inherited,
    };
  }, {});
};

const clampPostCount = (value) => {
  const parsed = Number.parseInt(value, 10);
  return Number.isFinite(parsed) ? Math.max(1, Math.min(12, parsed)) : 3;
};

const ModuleScriptData = ({ elements }) => elements.scriptData({ attrName: 'module' });

const moduleClassnames = ({ classnamesInstance, attrs }) => {
  classnamesInstance.add(elementClassnames({ attrs: attrs?.module?.decoration ?? {} }));
};

const InstagramFeedStyles = ({ attrs, elements, settings, mode, state, noStyleTag }) => {
  const definitions = [
    ['columns', '--ko-divi-insta-graph-columns'],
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
          advancedStyles: definitions.map(([name, property]) => ({
            componentName: 'divi/common',
            props: {
              attr: attrs?.layoutOptions?.advanced?.[name] ?? {},
              property,
            },
          })),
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
  arrowVisibility,
  aspectRatio,
  id,
  items,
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

    const styles = window.getComputedStyle(feed);
    const columns = Number.parseInt(
      styles.getPropertyValue('--ko-divi-insta-graph-columns'),
      10,
    );
    const configuredColumns = Number.isFinite(columns)
      ? Math.max(1, Math.min(6, columns))
      : 3;
    const isPhone = window.matchMedia('(max-width: 767px)').matches;
    const isNarrow = window.matchMedia('(max-width: 1384px)').matches;
    const visibleCards = isPhone ? 1 : (isNarrow ? 2 : configuredColumns);
    const peek = isNarrow ? 0.28 : 0;
    const gap = Number.parseFloat(styles.columnGap || styles.gap) || 0;
    const carousel = feed.closest('.ko_divi_insta_graph__carousel');
    const availableWidth = carousel?.clientWidth || feed.clientWidth;
    let feedWidth = availableWidth;

    if (isPhone) {
      feedWidth = Math.min(300, Math.max(0, availableWidth - 16));
    } else if (isNarrow) {
      const threeCardWidth = Math.max(0, (availableWidth - (2 * gap)) / 3);
      feedWidth = Math.min(
        availableWidth,
        (threeCardWidth * 2.28) + (2 * gap),
      );
    }

    const gapSlots = peek > 0 ? visibleCards : Math.max(0, visibleCards - 1);
    const cardWidth = (
      feedWidth - (gapSlots * gap)
    ) / (visibleCards + peek);

    feed.dataset.koColumns = String(configuredColumns);
    carousel?.style.setProperty(
      '--ko-divi-insta-graph-feed-width',
      `${feedWidth}px`,
    );
    if (Number.isFinite(cardWidth) && cardWidth > 0) {
      feed.style.setProperty(
        '--ko-divi-insta-graph-card-width',
        `${cardWidth}px`,
      );
    }
    setFullCards(visibleCards);
    setShowControls(items.length > 1 && feed.scrollWidth > feed.clientWidth + 1);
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
        || (cardRect.right > feedLeft + 1 && cardRect.left < feedRight - 1)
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
  }, [items.length]);

  const lastVisible = Math.min(items.length, currentIndex + fullCards);
  const status = items.length > 0
    ? `Showing posts ${currentIndex + 1} through ${lastVisible} of ${items.length}`
    : '';

  return (
    <div
      className="ko_divi_insta_graph__carousel"
      data-ko-arrows-desktop={arrowVisibility.desktop}
      data-ko-arrows-tablet={arrowVisibility.tablet}
      data-ko-arrows-phone={arrowVisibility.phone}
      role="region"
      aria-roledescription="carousel"
      aria-label={ariaLabel}
    >
      <div
        ref={feedRef}
        id={feedId}
        className={`ko_divi_insta_graph__feed ko_divi_insta_graph__feed--${aspectRatio}`}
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
  const arrowVisibility = responsiveToggleValues(
    attrs,
    'feedOptions',
    'showArrows',
    true,
  );
  const ariaLabel = settingValue(
    attrs,
    'feedOptions',
    'ariaLabel',
    'Latest Instagram posts',
  );
  const requestedRatio = settingValue(attrs, 'layoutOptions', 'aspectRatio', 'portrait');
  const validRatios = ['portrait', 'four-five', 'square', 'landscape'];
  const aspectRatio = validRatios.includes(requestedRatio) ? requestedRatio : 'portrait';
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
          arrowVisibility={arrowVisibility}
          aspectRatio={aspectRatio}
          id={id}
          items={items.slice(0, postCount)}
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
