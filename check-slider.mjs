// Opens a page in headless Chrome and checks that every slider on it starts and
// that a marquee moves. Run daily against production by
// .github/workflows/check-slider.yml, because a WordPress update can stop the
// sliders without any change in this repo (#397).
//
//   node check-slider.mjs [url]   default: https://allevandreture.dk/
//
// Needs Chrome (CHROME_PATH if it is not in the usual place) and the Node in .nvmrc.
import { spawn } from 'node:child_process';
import { existsSync, mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const url = process.argv[2] || 'https://allevandreture.dk/';
const chromePath =
  process.env.CHROME_PATH ||
  [
    '/usr/bin/google-chrome',
    '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
  ].find(existsSync);

// Runs in the page. Waits for the sliders to start, then samples the marquees.
const probe = async () => {
  const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
  const sliders = [
    ...document.querySelectorAll('.wp-block-vandrekalender-slider'),
  ];
  const started = el => el.classList.contains('swiper-initialized');
  for (let i = 0; i < 40 && !sliders.every(started); i++) await sleep(500);

  const position = el =>
    new DOMMatrix(
      getComputedStyle(el.querySelector('.swiper-wrapper')).transform
    ).m41;
  const before = sliders.map(position);
  await sleep(2000);
  return sliders.map((el, i) => ({
    marquee: el.classList.contains('is-marquee'),
    started: started(el),
    moved: position(el) !== before[i],
  }));
};

const withTimeout = (promise, ms, what) =>
  Promise.race([
    promise,
    new Promise((_, reject) => {
      setTimeout(() => reject(new Error(`Timed out: ${what}`)), ms).unref();
    }),
  ]);

const run = async chrome => {
  // Chrome prints its address on stderr when it is ready.
  const browserUrl = await withTimeout(
    new Promise((resolve, reject) => {
      let output = '';
      chrome.on('error', reject);
      chrome.on('exit', () => reject(new Error(`Chrome stopped: ${output}`)));
      chrome.stderr.on('data', data => {
        output += data;
        const match = output.match(/DevTools listening on ws:\/\/([^/\s]+)\//);
        if (match) resolve(`http://${match[1]}`);
      });
    }),
    30000,
    'Chrome did not start'
  );

  const tabs = await (await fetch(`${browserUrl}/json`)).json();
  const tab = tabs.find(({ type }) => type === 'page');
  const socket = new WebSocket(tab.webSocketDebuggerUrl);
  await new Promise((resolve, reject) => {
    socket.onopen = resolve;
    socket.onerror = () => reject(new Error('No connection to Chrome'));
  });

  let lastId = 0;
  const pending = new Map();
  let onLoad;
  const loaded = new Promise(resolve => (onLoad = resolve));
  socket.onmessage = ({ data }) => {
    const message = JSON.parse(data);
    if (message.method === 'Page.loadEventFired') onLoad();
    pending.get(message.id)?.(message);
  };
  const send = (method, params = {}) =>
    new Promise((resolve, reject) => {
      const id = ++lastId;
      pending.set(id, ({ error, result }) =>
        error ? reject(new Error(error.message)) : resolve(result)
      );
      socket.send(JSON.stringify({ id, method, params }));
    });

  await send('Page.enable');
  // Reduced motion stops the marquee on purpose.
  await send('Emulation.setEmulatedMedia', {
    features: [{ name: 'prefers-reduced-motion', value: 'no-preference' }],
  });
  const { errorText } = await send('Page.navigate', { url });
  if (errorText) throw new Error(`${url}: ${errorText}`);
  await withTimeout(loaded, 60000, `${url} did not load`);

  const { result, exceptionDetails } = await withTimeout(
    send('Runtime.evaluate', {
      expression: `(${probe})()`,
      awaitPromise: true,
      returnByValue: true,
    }),
    60000,
    'the page did not answer'
  );
  if (exceptionDetails) {
    throw new Error(
      exceptionDetails.exception?.description || exceptionDetails.text
    );
  }
  return result.value;
};

if (!chromePath) {
  console.error('Chrome not found: set CHROME_PATH.');
  process.exit(1);
}

const profile = mkdtempSync(join(tmpdir(), 'check-slider-'));
const chrome = spawn(
  chromePath,
  [
    '--headless=new',
    '--remote-debugging-port=0',
    `--user-data-dir=${profile}`,
    '--no-first-run',
    '--window-size=1440,900',
    'about:blank',
  ],
  { stdio: ['ignore', 'ignore', 'pipe'] }
);

const problems = [];
try {
  const sliders = await run(chrome);
  // No slider means the check tests nothing, so that is a failure too.
  if (sliders.length === 0) problems.push('no slider on the page');
  sliders.forEach(({ marquee, started, moved }, i) => {
    const name = `${marquee ? 'marquee' : 'slider'} ${i + 1}`;
    if (!started) problems.push(`${name} did not start`);
    else if (marquee && !moved) problems.push(`${name} does not move`);
    else console.log(`✓ ${name} ${marquee ? 'moves' : 'started'}`);
  });
} catch (error) {
  problems.push(error.message);
} finally {
  chrome.removeAllListeners('exit');
  const closed = new Promise(resolve => chrome.once('exit', resolve));
  if (chrome.pid && chrome.exitCode === null && chrome.kill()) await closed;
  rmSync(profile, { recursive: true, force: true, maxRetries: 5 });
}

if (problems.length > 0) {
  console.error(`✗ ${url}: ${problems.join('; ')}`);
  process.exit(1);
}
process.exit(0);
