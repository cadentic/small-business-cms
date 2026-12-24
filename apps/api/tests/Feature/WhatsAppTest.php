<?php

namespace Tests\Feature;

use App\Support\JsonStore;
use App\Support\WhatsApp;
use Tests\TestCase;

class WhatsAppTest extends TestCase
{
    public function test_a_choice_needs_a_number_confirmed_by_a_texted_code(): void
    {
        $this->getJson('/api/whatsapp')->assertOk()->assertJson(['phone' => null, 'opted_in' => null]);
        $this->postJson('/api/whatsapp', ['phone' => '+91 77602 71610', 'opted_in' => true])->assertForbidden();

        // Another number than the one confirmed is refused too.
        $this->withSession(['verified_mobile' => '917760271610'])->postJson('/api/whatsapp', ['phone' => '919999999999', 'opted_in' => true])->assertForbidden();

        $this->withSession(['verified_mobile' => '917760271610'])->postJson('/api/whatsapp', ['phone' => '+91 77602 71610', 'opted_in' => true])
            ->assertOk()->assertJson(['phone' => '917760271610', 'opted_in' => true]);
        $this->getJson('/api/whatsapp')->assertJson(['phone' => '917760271610', 'opted_in' => true]);

        $this->postJson('/api/whatsapp', ['phone' => '917760271610', 'opted_in' => false])->assertOk()->assertJson(['opted_in' => false]);

        $record = WhatsApp::find('917760271610');
        $this->assertFalse($record['opted_in']);
        $this->assertCount(2, $record['history']);
        $this->assertSame('127.0.0.1', $record['history'][0]['ip']);
    }

    public function test_a_signed_in_customer_uses_their_own_mobile(): void
    {
        $this->asCustomer('employee', 3, 'esha@example.com');
        JsonStore::update(JsonStore::privatePath('employeeregistration/user.json'), fn ($list) => array_map(fn ($u) => $u + ['mobile' => '919811112222'], $list));

        $this->getJson('/api/whatsapp')->assertJson(['phone' => '919811112222', 'opted_in' => false]);
        $this->postJson('/api/whatsapp', ['phone' => '919811112222', 'opted_in' => true])->assertOk();
        $this->assertSame('employee:3', WhatsApp::find('919811112222')['account']);
    }

    public function test_staff_see_the_choices_and_stop_messages_count(): void
    {
        WhatsApp::choose('whatsapp:+917760271610', false, 'whatsapp message');

        $this->getJson('/api/builder/whatsapp')->assertForbidden();
        $this->asStaff('support')->getJson('/api/builder/whatsapp')->assertOk()
            ->assertJsonPath('0.phone', '917760271610')
            ->assertJsonPath('0.opted_in', false)
            ->assertJsonPath('0.source', 'whatsapp message')
            ->assertJsonMissingPath('0.history');
    }
}
