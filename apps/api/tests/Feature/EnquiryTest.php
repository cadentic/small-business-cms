<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Support\JsonStore;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EnquiryTest extends TestCase
{
    public function test_a_new_enquiry_is_saved_and_staff_are_told(): void
    {
        Mail::fake();
        $this->asStaff('support');
        $this->flushSession();

        $this->withVerifiedEmail('a@example.com', 'b@example.com')->postJson('/enquiry', ['name' => 'A', 'email' => 'a@example.com', 'message' => 'Hi', 'topic' => 'Sales'])->assertOk();
        $this->postJson('/enquiry', ['name' => 'B', 'email' => 'b@example.com', 'message' => 'Hello'])->assertOk();

        $saved = JsonStore::readArray(JsonStore::privatePath('enquiry.json'));
        $this->assertCount(2, $saved);
        $this->assertSame('new', $saved[1]['status']);
        $this->assertMatchesRegularExpression('/^[0-9a-z]{26}$/', $saved[0]['id']);
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('support@example.com') && str_contains($m->title, 'New enquiry from A'));
    }

    public function test_staff_answer_an_enquiry_and_set_its_status(): void
    {
        Mail::fake();
        $this->withVerifiedEmail('a@example.com')->postJson('/enquiry', ['name' => 'A', 'email' => 'a@example.com', 'message' => 'Hi'])->assertOk();
        $id = JsonStore::readArray(JsonStore::privatePath('enquiry.json'))[0]['id'];

        $this->asStaff('support')->postJson("/api/builder/enquiries/{$id}/reply", ['message' => 'Thanks, we will call you'])
            ->assertOk()->assertJsonPath('status', 'replied')->assertJsonPath('replies.0.body', 'Thanks, we will call you');
        $this->asStaff('support')->putJson("/api/builder/enquiries/{$id}/status", ['status' => 'closed'])->assertOk()->assertJsonPath('status', 'closed');
        $this->asStaff('finance')->postJson("/api/builder/enquiries/{$id}/reply", ['message' => 'x'])->assertForbidden();

        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('a@example.com') && $m->title === 'Re: your enquiry');
    }

    public function test_enquiries_saved_before_ids_can_still_be_answered(): void
    {
        Mail::fake();
        JsonStore::write(JsonStore::privatePath('enquiry.json'), [['name' => 'Old', 'email' => 'old@example.com', 'message' => 'Hi', 'date' => '2020-01-01 10:00:00']]);

        $this->asStaff('support')->getJson('/api/builder/enquiries')->assertJsonPath('0.id', 'legacy-0');
        $this->asStaff('support')->postJson('/api/builder/enquiries/legacy-0/reply', ['message' => 'Sorry for the wait'])->assertOk();
    }
}
