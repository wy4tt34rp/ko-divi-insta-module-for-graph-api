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

const InstagramCard = ({ item, showCaptions, openNewTab }) => {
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

const InstagramFeedEdit = ({ attrs, elements, id, name }) => {
  const postCount = clampPostCount(settingValue(attrs, 'feedOptions', 'postCount', '3'));
  const showCaptions = settingEnabled(attrs, 'feedOptions', 'showCaptions', false);
  const openNewTab = settingEnabled(attrs, 'feedOptions', 'openNewTab', true);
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
        <div
          className={`ko_divi_insta_graph__feed ko_divi_insta_graph__feed--${aspectRatio}`}
          role="list"
          aria-label={ariaLabel}
        >
          {items.slice(0, postCount).map((item) => (
            <InstagramCard
              key={item.id}
              item={item}
              showCaptions={showCaptions}
              openNewTab={openNewTab}
            />
          ))}
        </div>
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
