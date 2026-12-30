// The dataLayer's events (README). A plain script without a build. The page's
// shop data comes from `#gds-datalayer-data` (src/WooCommerce.php).
(() => {
  const layer = (window.dataLayer = window.dataLayer || []);
  const data = JSON.parse(
    document.getElementById('gds-datalayer-data')?.textContent || '{}',
  );

  // Clears the last event's `ecommerce` first: GTM merges objects.
  const push = (event) => {
    if ('ecommerce' in event) {
      layer.push({ecommerce: null});
    }
    layer.push(event);
  };

  const pushItems = (event, items, extra = {}) => {
    const value = items.reduce(
      (sum, {price = 0, quantity = 1}) => sum + price * quantity,
      0,
    );
    push({
      event,
      ecommerce: {
        currency: data.currency,
        value: Math.round(value * 100) / 100,
        ...extra,
        items,
      },
    });
  };

  // The product on show. A site that switches variation without a page load
  // says so: `gds-datalayer:view-item` on the document, with the variation's
  // `id`.
  const viewItem = (id) => {
    const item = data.product?.items[id];
    if (item) {
      pushItems('view_item', [{...item, quantity: 1}]);
    }
  };
  document.addEventListener('gds-datalayer:view-item', ({detail}) => {
    const name = data.product?.items[detail.id]?.item_name;
    if (name) {
      layer.push({pageName: name, pageTitle: document.title});
      viewItem(detail.id);
    }
  });

  // The cart. WooCommerce doesn't say what was added or removed, so each change
  // compares the cart with the last one seen. Pages are cached, so only the
  // cart and checkout pages print it; the browser remembers it for the others,
  // with WooCommerce's hash of it, which tells if it changed between two pages.
  const STORAGE_KEY = 'gds-datalayer-cart';
  const cookie = (name) =>
    document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`))?.[1];
  let memory = {};
  const seen = () => {
    try {
      return JSON.parse(window.localStorage.getItem(STORAGE_KEY)) ?? {};
    } catch {
      return memory;
    }
  };
  // A cart of null: there may be one, but what's in it isn't known.
  const remember = (cart) => {
    memory = {cart, hash: cookie('woocommerce_cart_hash')};
    try {
      window.localStorage.setItem(STORAGE_KEY, JSON.stringify(memory));
    } catch {
      // Storage is off: the next page fetches the cart instead.
    }
  };
  const lines = (items) =>
    items.flatMap(({key, quantity, extensions}) => {
      const item = extensions?.['gds-datalayer']?.item;
      return item ? [{key, quantity, item}] : [];
    });
  const withQuantity = ({item, quantity}) => ({...item, quantity});

  const fetchCart = async () => {
    const response = await fetch(data.cartUrl, {cache: 'no-store'});
    if (!response.ok) {
      throw new Error(`Cart ${response.status}`);
    }
    return lines((await response.json()).items);
  };

  // What `to` has more of than `from`.
  const more = (from, to) =>
    to.flatMap((line) => {
      const before = from.find(({key}) => key === line.key)?.quantity ?? 0;
      return line.quantity > before ?
          [withQuantity({...line, quantity: line.quantity - before})]
        : [];
    });

  const update = (next) => {
    const {cart} = seen();
    remember(next);
    if (!cart) {
      return;
    }
    const added = more(cart, next);
    const removed = more(next, cart);
    if (added.length) {
      pushItems('add_to_cart', added);
    }
    if (removed.length) {
      pushItems('remove_from_cart', removed);
    }
  };

  // One request at a time; a change meanwhile asks again after it.
  let pending = Promise.resolve();
  let queued = false;
  const later = (task) => {
    pending = pending.then(task).catch(() => {});
  };
  const refresh = () => {
    if (!queued) {
      queued = true;
      later(async () => {
        queued = false;
        update(await fetchCart());
      });
    }
  };

  // The Cart and Checkout blocks' own store, on their pages.
  const store = (name) => window.wp?.data?.select(name);

  const followCart = () => {
    if (data.page === 'order_received') {
      // The order emptied the cart: nobody removed anything.
      remember(null);
    }
    if (data.cart?.length) {
      update(data.cart);
    } else if (data.cart || !cookie('woocommerce_items_in_cart')) {
      remember([]);
    } else if (
      !seen().cart ||
      seen().hash !== cookie('woocommerce_cart_hash')
    ) {
      refresh();
    }

    window.addEventListener('wc-blocks_store_sync_required', ({detail}) => {
      const items =
        data.page &&
        detail?.type === 'from_@wordpress/data' &&
        store('wc/store/cart')?.getCartData?.().items;
      if (items) {
        later(() => update(lines(items)));
      } else {
        refresh();
      }
    });
  };

  // The classic cart page, mini cart and product lists.
  const CLASSIC_CART_EVENTS =
    'added_to_cart removed_from_cart updated_wc_div wc_cart_emptied';

  const classicShippingTier = () => {
    const field = document.querySelector(
      'input[name^="shipping_method"]:checked, input[name^="shipping_method"][type="hidden"]',
    );
    const label = field?.parentElement.querySelector('label')?.cloneNode(true);
    label?.querySelectorAll('.amount, small').forEach((node) => node.remove());
    return label?.textContent.trim().replace(/:$/, '');
  };

  // The checkout's delivery and payment, once each: when the customer changes
  // the choice it opened with, or places the order with it.
  const followCheckout = () => {
    const classic = document.querySelector('form.woocommerce-checkout');
    const steps = [
      {
        event: 'add_shipping_info',
        key: 'shipping_tier',
        read: () =>
          classic ?
            classicShippingTier()
          : store('wc/store/cart')
              ?.getCartData?.()
              .shippingRates?.flatMap((group) => group.shipping_rates)
              .find(({selected}) => selected)?.name,
      },
      {
        event: 'add_payment_info',
        key: 'payment_type',
        read: () =>
          classic ?
            classic.querySelector('input[name="payment_method"]:checked')?.value
          : store('wc/store/payment')?.getActivePaymentMethod?.(),
      },
    ];
    const check = (placing) =>
      steps
        .filter(({sent}) => !sent)
        .forEach((step) => {
          const value = step.read();
          if (!value) {
            return;
          }
          step.first ??= value;
          if (placing || value !== step.first) {
            step.sent = true;
            pushItems(
              step.event,
              (seen().cart ?? data.cart).map(withQuantity),
              {
                [step.key]: value,
              },
            );
          }
        });

    if (classic) {
      window
        .jQuery?.(document.body)
        .on('updated_checkout payment_method_selected', () => check(false));
      window.jQuery?.(classic).on('checkout_place_order', () => {
        check(true);
      });
      return;
    }
    const unsubscribe = window.wp?.data?.subscribe(() => {
      const checkout = store('wc/store/checkout');
      check(checkout?.isBeforeProcessing?.() || checkout?.isProcessing?.());
      if (steps.every(({sent}) => sent)) {
        unsubscribe();
      }
    });
  };

  viewItem(data.product?.current);
  if (data.order) {
    push(data.order);
  }
  if (data.cartUrl) {
    followCart();
  }
  if (data.cart?.length) {
    pushItems(
      data.page === 'cart' ? 'view_cart' : 'begin_checkout',
      data.cart.map(withQuantity),
    );
  }

  // Sent forms (src/Forms.php): on the page as loaded, put in with AJAX, or in
  // a cookie from the form's page when it led here.
  const readForms = () =>
    document.querySelectorAll('[data-gds-datalayer]').forEach((marker) => {
      push(JSON.parse(marker.dataset.gdsDatalayer));
      marker.remove();
    });
  readForms();
  const sent = document.cookie.match(/(?:^|; )gds_datalayer_form=([^;]+)/);
  if (sent) {
    document.cookie = 'gds_datalayer_form=; Max-Age=0; Path=/';
    push(JSON.parse(decodeURIComponent(sent[1])));
  }

  // Once every deferred script has run: jQuery and WooCommerce's stores.
  document.addEventListener('DOMContentLoaded', () => {
    window.jQuery?.(document).on('gform_confirmation_loaded', readForms);
    if (data.cartUrl) {
      window.jQuery?.(document.body).on(CLASSIC_CART_EVENTS, refresh);
    }
    if (data.cart?.length && data.page === 'checkout') {
      followCheckout();
    }
  });

  // The number or address stays out: it can be a customer's own.
  document.addEventListener('click', ({target}) => {
    const link = target.closest?.('a[href^="tel:"], a[href^="mailto:"]');
    if (link) {
      push({event: link.protocol === 'tel:' ? 'phone_click' : 'email_click'});
    }
  });
})();
