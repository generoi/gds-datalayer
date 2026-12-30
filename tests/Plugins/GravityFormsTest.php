<?php

namespace GeneroWP\DataLayer\Tests\Plugins;

use GeneroWP\DataLayer\Forms;
use GeneroWP\DataLayer\Tests\TestCase;
use GFAPI;
use GFFormDisplay;

class GravityFormsTest extends TestCase
{
    public function set_up(): void
    {
        parent::set_up();
        $this->requirePlugin(class_exists('GFAPI'), 'Gravity Forms', commercial: true);
    }

    /**
     * @param  array<string, mixed>  $confirmation
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function sent(array $confirmation, string $status = 'active'): array
    {
        $formId = GFAPI::add_form([
            'title' => 'Contact "us" <b>',
            'fields' => [['id' => 1, 'type' => 'text', 'label' => 'Industry']],
            'confirmations' => ['a' => ['id' => 'a', 'name' => 'Default', 'isDefault' => true] + $confirmation],
        ]);
        $entryId = GFAPI::add_entry(['form_id' => $formId, '1' => 'Mining', 'status' => $status, 'source_url' => 'https://example.com/?a=1&b=2']);

        return [GFAPI::get_form($formId), GFAPI::get_entry($entryId)];
    }

    /** @return array<string, mixed>|null */
    private function event(mixed $confirmation): ?array
    {
        return is_string($confirmation) && preg_match('/data-gds-datalayer="([^"]*)"/', $confirmation, $match)
            ? json_decode(html_entity_decode($match[1], ENT_QUOTES), true)
            : null;
    }

    public function test_a_message_carries_the_event_through_gravity_forms(): void
    {
        [$form, $entry] = $this->sent(['type' => 'message', 'message' => 'Thanks!']);

        $confirmation = GFFormDisplay::handle_confirmation($form, $entry);

        $this->assertStringContainsString('Thanks!', $confirmation);
        $this->assertSame([
            'event' => 'gravityFormSubmission',
            'form_id' => (string) $form['id'],
            'form_title' => 'Contact "us" <b>',
            'entry_id' => (string) $entry['id'],
            'source_url' => 'https://example.com/?a=1&b=2',
            'is_lead' => 'true',
        ], $this->event($confirmation));
    }

    public function test_a_site_can_rename_the_event_add_a_field_or_send_none(): void
    {
        [$form, $entry] = $this->sent(['type' => 'message', 'message' => 'Thanks!']);
        $filter = fn (array $event, array $form, array $entry) => ['event' => 'GFTrackEventContactUs', 'industry' => rgar($entry, '1')] + $event;
        add_filter('gds_datalayer_form_event', $filter, 10, 3);

        $event = $this->event(GFFormDisplay::handle_confirmation($form, $entry));
        $this->assertSame(['GFTrackEventContactUs', 'Mining'], [$event['event'], $event['industry']]);

        add_filter('gds_datalayer_form_event', '__return_empty_array', 20);
        $this->assertNull($this->event(GFFormDisplay::handle_confirmation($form, $entry)));
    }

    public function test_spam_sends_nothing(): void
    {
        [$form, $entry] = $this->sent(['type' => 'message', 'message' => 'Thanks!'], 'spam');

        $this->assertNull($this->event((new Forms)->mark('Thanks!', $form, $entry)));
    }

    public function test_a_page_or_redirect_hands_the_event_to_the_next_page(): void
    {
        $forms = new class extends Forms
        {
            /** @var list<array<string, mixed>> */
            public array $carried = [];

            protected function carry(array $event): void
            {
                $this->carried[] = $event;
            }
        };
        remove_all_filters('gform_confirmation');
        // PHPUnit has sent output, for which Gravity Forms redirects with a script instead.
        add_filter('gform_suppress_confirmation_redirect', '__return_true');
        $forms->register();

        $page = self::factory()->post->create(['post_type' => 'page']);
        foreach ([['type' => 'page', 'pageId' => $page, 'queryString' => ''], ['type' => 'redirect', 'url' => 'https://example.com/thanks/', 'queryString' => '']] as $confirmation) {
            [$form, $entry] = $this->sent($confirmation);
            $result = GFFormDisplay::handle_confirmation($form, $entry);
            $this->assertIsArray($result);
            $this->assertArrayHasKey('redirect', $result);
            $this->assertSame((string) $entry['id'], array_pop($forms->carried)['entry_id']);
        }
    }
}
