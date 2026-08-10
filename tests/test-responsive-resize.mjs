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
  let viewportWidth = 375;
  let rootWidth = 324;
  let feedWidth = 300;
  let nextAnimationFrame = 0;
  const observedTargets = [];
  const resizeCallbacks = [];
  const observerCallbacks = [];

  const eventTarget = () => ({
    addEventListener() {},
  });

  const cards = Array.from({ length: 6 }, (unused, index) => ({
    ...eventTarget(),
    contains: () => false,
    offsetLeft: index * 238,
    removeAttribute() {},
    setAttribute() {},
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
      setProperty() {},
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
      columnGap: '16px',
      gap: '16px',
      getPropertyValue: (name) => (
        name === '--ko-divi-insta-graph-columns' ? '3' : ''
      ),
    }),
    matchMedia: (query) => ({
      matches: query.includes('767px')
        ? viewportWidth <= 767
        : (query.includes('1384px') ? viewportWidth <= 1384 : false),
    }),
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

  viewportWidth = 1289;
  rootWidth = 727;
  resizeCallbacks[0]();

  const expectedWideWidth = (((rootWidth - 32) / 3) * 2.28) + 32;
  if (feedWidth <= 300 || Math.abs(feedWidth - expectedWideWidth) > 0.5) {
    throw new Error(`${relativePath} remained stuck at its phone width after growing: ${feedWidth}.`);
  }

  const previousFeedWidth = feedWidth;
  rootWidth = 800;
  observerCallbacks[0]();

  if (feedWidth <= previousFeedWidth) {
    throw new Error(`${relativePath} did not recalculate after its Divi container grew.`);
  }
}

frontendFiles.forEach(runResizeScenario);

console.log('Source and compiled responsive resize regression tests passed.');
