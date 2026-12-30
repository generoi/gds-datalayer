const fs = require('fs');
const path = require('path');
const {test: base, expect} = require('@playwright/test');

/**
 * `site`: what the seed set up. `events(name)`: every event with that name
 * sent so far, on any page of the test.
 */
const test = base.extend({
  // eslint-disable-next-line no-empty-pattern
  site: async ({}, use) => {
    await use(
      JSON.parse(
        fs.readFileSync(path.join(__dirname, 'artifacts', 'site.json'), 'utf8'),
      ),
    );
  },
  events: async ({context, page}, use) => {
    const sent = [];
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await context.exposeBinding('recordEvent', (_source, event) => {
      sent.push(event);
    });
    await context.addInitScript(() => {
      // Gravity Forms' AJAX frame has no dataLayer of its own.
      if (window !== window.top) {
        return;
      }
      const layer = (window.dataLayer = []);
      const push = layer.push.bind(layer);
      layer.push = (event) => {
        window.recordEvent(event);
        return push(event);
      };
    });
    await use((name) => sent.filter(({event}) => event === name));
    expect(errors).toEqual([]);
  },
});

module.exports = {test, expect};
