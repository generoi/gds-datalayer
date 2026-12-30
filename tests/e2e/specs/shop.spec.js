const {test, expect} = require('../helpers');

const cartEvents = (events) => [
  ...events('add_to_cart'),
  ...events('remove_from_cart'),
];
const items = ({ecommerce}) =>
  ecommerce.items.map(({item_id: id, quantity}) => [id, quantity]);

const addToCart = async (page, quantity = 1) => {
  await page.locator('form.cart input.qty').fill(String(quantity));
  await page.locator('.single_add_to_cart_button').click();
};

const fillAddress = async (page, classic) => {
  const values = {
    first_name: 'Test',
    last_name: 'Test',
    address_1: 'Street 1',
    postcode: classic ? '11122' : '111 22',
    city: 'Stockholm',
    phone: '0701234567',
  };
  await page
    .locator(classic ? '#billing_email' : '#email')
    .fill('test@example.com');
  for (const [name, value] of Object.entries(values)) {
    const field = page.locator(
      classic ? `#billing_${name}` : `#shipping-${name}`,
    );
    if (await field.count()) {
      await field.fill(value);
    }
  }
};

const placeOrder = async (page, classic) => {
  if (classic) {
    await expect(page.locator('.blockOverlay')).toHaveCount(0);
    await page.locator('label[for=payment_method_cod]').click();
    await page.locator('#place_order').click();
  } else {
    await page.getByRole('radio', {name: /Cash on delivery/}).check();
    await page.getByRole('button', {name: /Place order/i}).click();
  }
  await page.waitForURL(/order-received/);
};

test('From the product to the purchase, without VAT', async ({
  page,
  site,
  events,
}) => {
  const classic = site.mode === 'classic';
  const line = {item_id: 'COVER', item_name: 'Cover', price: 100};
  await page.goto(site.simple);
  await expect
    .poll(() => events('view_item'))
    .toMatchObject([{ecommerce: {currency: 'EUR', value: 100, items: [line]}}]);

  await addToCart(page, 2);
  await expect
    .poll(() => events('add_to_cart'))
    .toMatchObject([
      {ecommerce: {value: 200, items: [{...line, quantity: 2}]}},
    ]);

  await page.goto(site.cart);
  await expect
    .poll(() => events('view_cart'))
    .toMatchObject([
      {ecommerce: {value: 200, items: [{...line, quantity: 2}]}},
    ]);

  await page.goto(site.checkout);
  await expect
    .poll(() => events('begin_checkout'))
    .toMatchObject([
      {ecommerce: {value: 200, items: [{...line, quantity: 2}]}},
    ]);
  await fillAddress(page, classic);
  await page.getByRole('radio', {name: /Express/}).check();
  await expect
    .poll(() => events('add_shipping_info'))
    .toMatchObject([{ecommerce: {value: 200, shipping_tier: 'Express'}}]);

  await placeOrder(page, classic);
  await expect
    .poll(() => events('purchase'))
    .toMatchObject([
      {
        ecommerce: {
          transaction_id: expect.stringMatching(/^\d+$/),
          currency: 'EUR',
          value: 200,
          shipping: 20,
          tax: 55,
          items: [{...line, quantity: 2}],
        },
      },
    ]);
  expect(events('add_payment_info')).toMatchObject([
    {ecommerce: {payment_type: 'cod'}},
  ]);

  // Neither a reload nor the emptied cart sends anything.
  await page.reload();
  const views = events('view_item').length;
  await page.goto(site.simple);
  await expect.poll(() => events('view_item')).toHaveLength(views + 1);
  expect(events('purchase')).toHaveLength(1);
  expect(cartEvents(events)).toHaveLength(1);
});

test('An order with a sale price, two VAT rates and a coupon', async ({
  page,
  site,
  events,
}) => {
  const classic = site.mode === 'classic';
  await page.goto(site.simple);
  await addToCart(page);
  await expect.poll(() => events('add_to_cart')).toHaveLength(1);
  await page.goto(site.sale);
  await addToCart(page);
  await expect.poll(() => events('add_to_cart')).toHaveLength(2);
  expect(events('add_to_cart')[1]).toMatchObject({
    ecommerce: {value: 100, items: [{item_id: 'FRAME', price: 100}]},
  });

  await page.goto(site.cart);
  if (classic) {
    await page.locator('#coupon_code').fill('save10');
    await page.locator('button[name=apply_coupon]').click();
    await expect(page.locator('tr.cart-discount')).toBeVisible();
  } else {
    await page.getByRole('button', {name: /Add coupons/}).click();
    await page.getByLabel(/Enter code/).fill('save10');
    await page.getByRole('button', {name: 'Apply'}).click();
    await expect(
      page.locator('.wc-block-components-totals-discount'),
    ).toBeVisible();
  }

  await page.goto(site.checkout);
  await fillAddress(page, classic);
  await page.getByRole('radio', {name: /Standard/}).check();
  await placeOrder(page, classic);
  // The two at 90 each, 22.50 and 10.80 VAT, and 2.50 on the delivery.
  await expect
    .poll(() => events('purchase'))
    .toMatchObject([
      {
        ecommerce: {
          value: 180,
          shipping: 10,
          tax: 35.8,
          coupon: 'save10',
          items: [
            {item_id: 'COVER', price: 90, quantity: 1},
            {item_id: 'FRAME', price: 90, quantity: 1},
          ],
        },
      },
    ]);
  // A coupon removes nothing from the cart.
  expect(events('remove_from_cart')).toHaveLength(0);
});

test('The cart page sends what changes', async ({page, site, events}) => {
  await page.goto(site.simple);
  await addToCart(page, 2);
  await expect
    .poll(() => events('add_to_cart').map(items))
    .toEqual([[['COVER', 2]]]);

  await page.goto(site.cart);
  const setQuantity = async (quantity) => {
    if (site.mode === 'classic') {
      await page
        .locator('.woocommerce-cart-form input.qty')
        .fill(`${quantity}`);
      await page.locator('button[name=update_cart]').click();
    } else {
      const field = page.locator(
        '.wc-block-components-quantity-selector__input',
      );
      await field.fill(`${quantity}`);
      await field.blur();
    }
  };
  await setQuantity(3);
  await expect
    .poll(() => events('add_to_cart').map(items))
    .toEqual([[['COVER', 2]], [['COVER', 1]]]);
  await setQuantity(1);
  await expect
    .poll(() => events('remove_from_cart').map(items))
    .toEqual([[['COVER', 2]]]);

  await page
    .locator('a.remove, .wc-block-cart-item__remove-link')
    .first()
    .click();
  await expect
    .poll(() => events('remove_from_cart').map(items))
    .toEqual([[['COVER', 2]], [['COVER', 1]]]);
});

test('Adding from a product list', async ({page, site, events}) => {
  await page.goto(site.list);
  await page.locator('.add_to_cart_button').click();
  await expect
    .poll(() => events('add_to_cart').map(items))
    .toEqual([[['COVER', 1]]]);
});

test('A product list is sent once seen, and its products when opened', async ({
  page,
  site,
  events,
}) => {
  const list = {item_list_id: 'best-sellers', item_list_name: 'best-sellers'};
  await page.goto(site.collection);
  await expect
    .poll(() => events('view_item_list'))
    .toMatchObject([{ecommerce: {currency: 'EUR', ...list}}]);
  const listed = events('view_item_list')[0].ecommerce.items;
  expect(listed.map(({index}) => index)).toEqual(listed.map((_, i) => i));
  const frame = listed.find(({item_id: id}) => id === 'FRAME');
  expect(frame).toMatchObject({item_name: 'Frame', price: 100, ...list});

  await page.getByRole('link', {name: 'Frame', exact: true}).click();
  await page.waitForURL(site.sale);
  expect(events('select_item')).toMatchObject([
    {ecommerce: {...list, items: [frame]}},
  ]);
});

test('A classic product list, whose cart button opens nothing', async ({
  page,
  site,
  events,
}) => {
  await page.goto(site.list);
  await expect
    .poll(() => events('view_item_list'))
    .toMatchObject([
      {
        ecommerce: {
          item_list_id: 'products',
          items: [{item_id: 'COVER', index: 0}],
        },
      },
    ]);
  await page.locator('.add_to_cart_button').click();
  await expect.poll(() => events('add_to_cart')).toHaveLength(1);
  expect(events('select_item')).toHaveLength(0);
  await page.locator('.woocommerce-LoopProduct-link').first().click();
  await page.waitForURL(site.simple);
  expect(events('select_item')).toHaveLength(1);
});

test('A search without results, and one that opens its only product', async ({
  page,
  site,
  events,
}) => {
  const search = async (term) => {
    await page.goto(site.search);
    const form = page.locator('.wp-block-search', {hasText: 'Find'});
    await form.getByRole('searchbox').fill(term);
    await form.getByRole('button', {name: 'Find'}).click();
  };
  await search('nothing like it');
  await expect
    .poll(() => events('search'))
    .toEqual([
      {
        event: 'search',
        search_term: 'nothing like it',
        search_results: 0,
      },
    ]);
  await search('Frame');
  await page.waitForURL(site.sale);
  await expect.poll(() => events('search')).toHaveLength(2);
  expect(events('search')[1]).toEqual({
    event: 'search',
    search_term: 'Frame',
    search_results: 1,
  });

  // The product opened again is not a search.
  await page.reload();
  await expect.poll(() => events('view_item')).toHaveLength(2);
  expect(events('search')).toHaveLength(2);
});

test('A chosen variation is its own item', async ({page, site, events}) => {
  await page.goto(site.variable);
  await page.locator('form.cart select').selectOption('800');
  // WooCommerce has found the variation.
  await expect(page.locator('input.variation_id')).toHaveValue(/^[1-9]/);
  await expect(page.locator('.single_add_to_cart_button')).not.toHaveClass(
    /disabled/,
  );
  await addToCart(page);
  await expect
    .poll(() => events('add_to_cart'))
    .toMatchObject([
      {
        ecommerce: {
          value: 400,
          items: [{item_id: 'HATCH-800', item_variant: '800', price: 400}],
        },
      },
    ]);
});

test('A cart this browser has not seen before is not an addition', async ({
  page,
  site,
  events,
}) => {
  await page.goto(site.simple);
  await addToCart(page);
  await expect.poll(() => events('add_to_cart')).toHaveLength(1);

  await page.evaluate(() => window.localStorage.clear());
  const cart = page.waitForResponse(/store(\/|%2F)v1(\/|%2F)cart/);
  await page.goto(site.contact);
  await cart;
  await page.goto(site.cart);
  await expect.poll(() => events('view_cart')).toHaveLength(1);
  expect(cartEvents(events)).toHaveLength(1);
});
