# GDS DataLayer

Fills `window.dataLayer` for Google Tag Manager: page data, GA4 shop events,
sent forms and contact clicks. It loads no container and decides nothing about
consent: that's Cookiebot's and the container's job. No settings; a site adds
its own through filters.

```sh
composer require generoi/gds-datalayer
```

Works with WooCommerce's cart and checkout as blocks and as shortcodes, Gravity
Forms, and Polylang. All three are optional.

## Page data

Pushed in the head before GTM loads. Pages are cached, so nothing in it depends
on the visitor.

| Key                              | Value                                                                                                                                              |
| -------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| `pagePostType`                   | Post type or taxonomy (`product`, `product_cat`, `home`, …)                                                                                        |
| `pageType`                       | `home`, `shop`, `category` (products), `product`, `cart`, `checkout`, `order_received`, `account`, `search`, `error`, or the post type or taxonomy |
| `pageLanguage`                   | The page's language, such as `sv-SE`. Names and categories are in it too                                                                           |
| `pageTitle`, `pageName`          | The document title; the post's or term's own name                                                                                                  |
| `tax_{taxonomy}`                 | The post's term slugs, one key per public taxonomy                                                                                                 |
| `primaryCategory`, `subCategory` | Names of the top category and the page's own                                                                                                       |
| `search_term`, `search_results`  | On a results page: what was searched for, and the number of results                                                                                |

## Events

`view_item_list`, `select_item`, `view_item`, `add_to_cart`, `remove_from_cart`, `view_cart`, `begin_checkout`,
`add_shipping_info`, `add_payment_info` and `purchase`, in GA4's shape, and
`phone_click` and `email_click` (without the number or address).

- Amounts are always without VAT.
- WooCommerce doesn't say what was added to the cart, so every change compares
  the cart with the last one seen, which the browser remembers in
  `localStorage`. Only the cart and checkout pages print the cart: the others
  are cached for everyone. A cart the browser hasn't seen before, as after
  signing in on a new device, isn't an addition.
- `view_item_list` is sent once a list is scrolled into view, and again for
  products added to it later. `item_list_id` is the page's `pageType` for its
  own list (`category`, `shop`, `search`), else the list's kind (`cross-sells`,
  `related`, `best-sellers`, or `products`).
- `purchase` is sent once per order (order meta `_gds_datalayer_sent`), when the
  thank-you page shows it as processing, on hold or completed.
- A script that changes variation without a page load dispatches
  `gds-datalayer:view-item` on `document`, with the variation's `id` in `detail`.
  The site turns on `gds_datalayer_switches_variation`, which prints every
  variation's item on the product page.

`search`, with `search_term` and `search_results`, is sent for each search, also
one with no results and one that opens the only product found directly. GA4's
enhanced measurement sends its own `view_search_results` for results pages:
report on one of them.

A sent Gravity Forms form pushes `gravityFormSubmission` with `form_id`,
`form_title`, `entry_id`, `source_url` and `is_lead` (`'true'`, or what a filter
says), as generogrowth.com does with Gravity Forms' Google Analytics add-on.
Don't run both on a site. When the form confirms with a page or a redirect, the
event is pushed on that page (a one-minute cookie, `gds_datalayer_form`, carries
it), if it's on this site.

Tag Manager tells the forms apart by `form_title` or `form_id`. To send a form's
fields, or keep the event names an existing container listens for:

```php
add_filter('gds_datalayer_form_event', function (array $event, array $form, array $entry) {
    if ((int) $form['id'] === 1) {
        $event['event'] = 'GFTrackEventContactUs';
        $event['industry'] = rgar($entry, '11');
    }

    return $event;
}, 10, 3);
```

## Performance

What it costs doesn't grow with the shop: at most one database query for a list,
cart or order, however many products (the tests check it), and none on a plain
page. In the browser it's one deferred script of 2.4 KB gzipped. A page view
makes no request; each change to the cart makes one, after it.

## Filters

| Filter                             | Arguments                                                    |
| ---------------------------------- | ------------------------------------------------------------ |
| `gds_datalayer_page`               | The page data                                                |
| `gds_datalayer_taxonomies`         | Taxonomies for `tax_*`, the post                             |
| `gds_datalayer_current_product`    | The product on show, on its page or a card                   |
| `gds_datalayer_switches_variation` | False, the product: true prints every variation's item       |
| `gds_datalayer_item`               | A GA4 item, the product                                      |
| `gds_datalayer_form_event`         | A sent form's event (empty sends none), the form, the entry  |
| `gds_datalayer_order_event`        | The order's event or null, the order, its items, their total |

## Development

The tests run in [wp-env](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/)
(Docker), against the latest WooCommerce, Polylang and Gravity Forms. The paid
ones, Gravity Forms and Polylang Pro, come from Genero's private Packagist.
Without them their tests are skipped.

```sh
composer install && pnpm install
pnpm run env:commercial   # with access to the private Packagist
pnpm run env:start

pnpm run test:php         # plain WordPress
pnpm run test:plugins     # each real plugin in a process of its own
pnpm run test:e2e         # in Chrome: a block shop, then a classic one

composer lint && composer stan && pnpm run lint
```

`resources/scripts/datalayer.js` is built with `@wordpress/scripts`:
`pnpm run build`, or `pnpm run start` while working. Commit `build/` with it:
sites install the package from Packagist, without a build step.

A site can run the same tests against the versions of WordPress and the plugins
that it has installed, see `tests/bootstrap-site.php`.

Release with `gh release create vX.Y.Z` after raising the version in
`gds-datalayer.php`. Packagist picks up the tag.
