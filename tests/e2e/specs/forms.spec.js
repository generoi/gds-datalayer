const {test, expect} = require('../helpers');

for (const name of ['message', 'page', 'redirect', 'multipage']) {
  for (const slug of [name, `${name}-ajax`]) {
    test(`A sent form sends its event once: ${slug}`, async ({
      page,
      site,
      events,
    }) => {
      const form = site.forms[slug];
      test.skip(
        !form && !process.env.GDS_DATALAYER_REQUIRE_COMMERCIAL,
        'Gravity Forms is not installed',
      );
      await page.goto(form.url);

      // Empty first: a form that fails validation isn't sent.
      const submit = page.getByRole('button', {name: 'Submit'});
      const next = page.getByRole('button', {name: 'Next'});
      await (name === 'multipage' ? next : submit).click();
      await expect(page.locator('.gform_validation_errors')).toBeVisible();
      expect(events('gravityFormSubmission')).toHaveLength(0);

      await page.locator('.gform_body input[type=text]:visible').fill('Test');
      if (name === 'multipage') {
        await next.click();
        await expect(submit).toBeVisible();
        expect(events('gravityFormSubmission')).toHaveLength(0);
        await page.locator('.gform_body input[type=text]:visible').fill('Test');
      }
      await submit.click();

      const leaves = name === 'page' || name === 'redirect';
      if (leaves) {
        await page.waitForURL(site.thanks);
      } else {
        await expect(page.locator('.gform_confirmation_message')).toBeVisible();
      }
      await expect
        .poll(() => events('gravityFormSubmission'))
        .toEqual([
          {
            event: 'gravityFormSubmission',
            form_id: form.id,
            form_title: `Form ${name}`,
            entry_id: expect.stringMatching(/^\d+$/),
            source_url: form.url,
            is_lead: 'true',
          },
        ]);

      await page.goto(site.thanks);
      expect(events('gravityFormSubmission')).toHaveLength(1);
    });
  }
}
