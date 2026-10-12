import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const rootDirectory = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const frontendFiles = [
  'src/frontend.js',
  'assets/js/ko-divi-insta-module-for-graph-api-frontend.js',
];

function runResizeScenario(relativePath) {
  const source = fs.readFileSync(path.join(rootDirectory, relativePath), 'utf8');
  let rootWidth = 324;
  let feedWidth = 300;
  let cardWidth = 0;
  let configuredColumns = '1';
  let configuredPeek = '0.28';
  let configuredFillPreviewWidth = 'off';
  let configuredShowArrows = 'on';
  let configuredGap = '16px';
  let appliedGap = 0;
  let nextAnimationFrame = 0;
  const observedTargets = [];
  const resizeCallbacks = [];
  const observerCallbacks = [];

  const eventTarget = () => ({
    addEventListener() {},
  });

  const cardAttributes = Array.from({ length: 6 }, () => ({}));
  const cards = Array.from({ length: 6 }, (unused, index) => ({
    ...eventTarget(),
    contains: () => false,
    offsetLeft: index * 238,
    removeAttribute(name) {
      delete cardAttributes[index][name];
    },
    setAttribute(name, value) {
      cardAttributes[index][name] = value;
    },
    getBoundingClientRect() {
      const left = index * 238;
      return {
        left,
        right: left + 222,
      };
    },
  }));

  const feed = {
    ...eventTarget(),
    dataset: {},
    scrollLeft: 0,
    scrollWidth: 1410,
    style: {
      removeProperty() {},
      setProperty(name, value) {
        if (name === '--ko-divi-insta-graph-card-width') {
          cardWidth = Number.parseFloat(value);
        }
        if (name === 'column-gap') {
          appliedGap = Number.parseFloat(value);
        }
      },
    },
    get clientWidth() {
      return feedWidth;
    },
    getBoundingClientRect() {
      return {
        left: 0,
        right: feedWidth,
      };
    },
    querySelectorAll: () => cards,
    scrollTo() {},
  };

  const controls = {
    hidden: false,
  };
  const previous = {
    ...eventTarget(),
    disabled: false,
  };
  const next = {
    ...eventTarget(),
    disabled: false,
  };
  const status = {
    textContent: '',
  };

  const root = {
    classList: {
      toggle() {},
    },
    matches: () => false,
    style: {
      setProperty(name, value) {
        if (name === '--ko-divi-insta-graph-feed-width') {
          feedWidth = Number.parseFloat(value);
        }
      },
    },
    get clientWidth() {
      return rootWidth;
    },
    querySelector(selector) {
      return {
        '.ko_divi_insta_graph__feed': feed,
        '.ko_divi_insta_graph__controls': controls,
        '.ko_divi_insta_graph__arrow--prev': previous,
        '.ko_divi_insta_graph__arrow--next': next,
        '.ko_divi_insta_graph__status': status,
      }[selector] ?? null;
    },
  };

  const document = {
    activeElement: null,
    body: {},
    readyState: 'complete',
    querySelectorAll: () => [root],
  };

  class ResizeObserverStub {
    constructor(callback) {
      observerCallbacks.push(callback);
    }

    observe(target) {
      observedTargets.push(target);
    }
  }

  class MutationObserverStub {
    observe() {}
  }

  const window = {
    MutationObserver: MutationObserverStub,
    ResizeObserver: ResizeObserverStub,
    cancelAnimationFrame() {},
    clearTimeout() {},
    getComputedStyle: () => ({
      columnGap: configuredGap,
      gap: configuredGap,
      getPropertyValue(name) {
        return {
          '--ko-divi-insta-graph-columns': configuredColumns,
          '--ko-divi-insta-graph-card-peek': configuredPeek,
          '--ko-divi-insta-graph-fill-preview-width': configuredFillPreviewWidth,
          '--ko-divi-insta-graph-show-arrows': configuredShowArrows,
        }[name] ?? '';
      },
    }),
    matchMedia: () => ({ matches: false }),
    requestAnimationFrame(callback) {
      nextAnimationFrame += 1;
      callback();
      return nextAnimationFrame;
    },
    setTimeout() {
      return 1;
    },
    addEventListener(type, callback) {
      if (type === 'resize') {
        resizeCallbacks.push(callback);
      }
    },
  };

  vm.runInNewContext(
    source,
    {
      document,
      window,
    },
    { filename: relativePath },
  );

  if (observedTargets.length !== 1 || observedTargets[0] !== root) {
    throw new Error(`${relativePath} must observe only the responsive carousel root.`);
  }

  if (resizeCallbacks.length !== 1) {
    throw new Error(`${relativePath} must listen for viewport changes when ResizeObserver exists.`);
  }

  if (Math.round(feedWidth) !== 300) {
    throw new Error(`${relativePath} initialized the phone feed at an unexpected width: ${feedWidth}.`);
  }

  if (cardAttributes[0]['aria-hidden'] || cardAttributes[1]['aria-hidden'] !== 'true') {
    throw new Error(`${relativePath} exposed a partial preview card to keyboard users.`);
  }

  rootWidth = 727;
  configuredColumns = '2';
  configuredPeek = '0.28';
  observerCallbacks[0]();

  const expectedWideWidth = (((rootWidth - 32) / 3) * 2.28) + 32;
  if (feedWidth <= 300 || Math.abs(feedWidth - expectedWideWidth) > 0.5) {
    throw new Error(`${relativePath} ignored Divi's responsive two-card preview: ${feedWidth}.`);
  }

  rootWidth = 472.5;
  configuredColumns = '2';
  configuredPeek = '0.35';
  configuredFillPreviewWidth = 'on';
  observerCallbacks[0]();

  const expectedTwoCardFillWidth = (rootWidth - 32) / 2.35;
  if (Math.abs(feedWidth - rootWidth) > 0.5
    || Math.abs(cardWidth - expectedTwoCardFillWidth) > 0.5) {
    throw new Error(`${relativePath} did not fill a two-card preview to the right edge.`);
  }

  rootWidth = 373.5;
  configuredColumns = '1';
  configuredPeek = '0.4';
  observerCallbacks[0]();

  const expectedOneCardFillWidth = (rootWidth - 16) / 1.4;
  if (Math.abs(feedWidth - rootWidth) > 0.5
    || Math.abs(cardWidth - expectedOneCardFillWidth) > 0.5) {
    throw new Error(`${relativePath} did not fill a one-card preview to the right edge.`);
  }

  configuredShowArrows = 'off';
  observerCallbacks[0]();

  if (!controls.hidden || !previous.disabled || !next.disabled) {
    throw new Error(`${relativePath} ignored Divi's responsive arrow setting.`);
  }

  rootWidth = 800;
  configuredColumns = '3';
  configuredPeek = '0';
  configuredShowArrows = 'on';
  resizeCallbacks[0]();

  if (Math.abs(feedWidth - 800) > 0.5 || Math.abs(cardWidth - 256) > 0.5) {
    throw new Error(`${relativePath} ignored Divi's responsive full-card layout.`);
  }

  if (controls.hidden || previous.disabled || next.disabled) {
    throw new Error(`${relativePath} did not restore enabled carousel controls.`);
  }

  rootWidth = 320;
  configuredColumns = '6';
  configuredPeek = '0.28';
  configuredGap = '100px';
  observerCallbacks[0]();

  if (!Number.isFinite(cardWidth) || cardWidth < 1 || appliedGap >= 100) {
    throw new Error(`${relativePath} allowed a responsive gap to create invalid card geometry.`);
  }

  rootWidth = 640;
  configuredColumns = '1';
  configuredPeek = '0';
  configuredGap = '16px';
  observerCallbacks[0]();

  if (Math.abs(feedWidth - 640) > 0.5 || Math.abs(cardWidth - 640) > 0.5) {
    throw new Error(`${relativePath} capped a one-card layout without a preview.`);
  }
}

frontendFiles.forEach(runResizeScenario);

console.log('Source and compiled responsive resize regression tests passed.');
