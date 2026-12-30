const {test, expect} = require('../helpers');

test('The page data comes first, and contact clicks keep the address out', async ({
  page,
  site,
  events,
}) => {
  await page.goto(site.contact);
  const [first] = await page.evaluate(() => window.dataLayer);
  expect(first).toMatchObject({
    pageType: 'page',
    pageName: 'contact',
    pageLanguage: 'en-US',
  });

  await page.evaluate(() =>
    document.addEventListener('click', (event) => event.preventDefault()),
  );
  await page.getByRole('link', {name: 'Call'}).click();
  await page.getByRole('link', {name: 'Write'}).click();
  await expect
    .poll(() => events('email_click'))
    .toEqual([{event: 'email_click'}]);
  expect(events('phone_click')).toEqual([{event: 'phone_click'}]);
});

test('A translated page says its own language', async ({page, site}) => {
  await page.goto(site.swedish);
  const [first] = await page.evaluate(() => window.dataLayer);
  expect(first).toMatchObject({pageName: 'kontakt', pageLanguage: 'sv-SE'});
});
