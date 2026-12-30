<?php

namespace GeneroWP\DataLayer;

/**
 * A sent Gravity Forms form: its confirmation message carries the event, or a
 * cookie does when it sends the visitor to another page (which is cached, so
 * PHP can't print it there). resources/scripts/datalayer.js pushes it. The
 * event and its fields are generogrowth.com's (from Gravity Forms' Google
 * Analytics add-on), without the email and phone.
 */
class Forms
{
    public const COOKIE = 'gds_datalayer_form';

    public function register(): void
    {
        add_filter('gform_confirmation', [$this, 'mark'], 20, 3);
    }

    /**
     * @param  array<string, mixed>  $form
     * @param  array<string, mixed>|null  $entry
     */
    public function mark(mixed $confirmation, array $form, ?array $entry): mixed
    {
        $redirects = is_array($confirmation) && ! empty($confirmation['redirect']);
        if (! ($redirects || is_string($confirmation)) || empty($entry['id']) || ($entry['status'] ?? '') === 'spam') {
            return $confirmation;
        }

        $event = apply_filters('gds_datalayer_form_event', [
            'event' => 'gravityFormSubmission',
            'form_id' => (string) $form['id'],
            'form_title' => $form['title'],
            'entry_id' => (string) $entry['id'],
            'source_url' => $entry['source_url'] ?? '',
            'is_lead' => 'true',
        ], $form, $entry);

        if (! $event) {
            return $confirmation;
        }
        if ($redirects) {
            $this->carry($event);

            return $confirmation;
        }

        return $confirmation.sprintf('<span hidden data-gds-datalayer="%s"></span>', esc_attr((string) wp_json_encode($event)));
    }

    /**
     * For the next page to push. Short-lived: the redirect can leave the site.
     *
     * @param  array<string, mixed>  $event
     */
    protected function carry(array $event): void
    {
        setrawcookie(self::COOKIE, rawurlencode((string) wp_json_encode($event)), [
            'expires' => time() + MINUTE_IN_SECONDS,
            'path' => '/',
            'secure' => is_ssl(),
            'samesite' => 'Lax',
        ]);
    }
}
