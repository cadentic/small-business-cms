<?php

namespace Tests\Feature;

use App\Billing\Billing;
use App\Billing\Money;
use App\Mail\Notice;
use App\Support\JsonStore;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    private function seller(array $extra = []): void
    {
        $this->asStaff('finance')->putJson('/api/billing', [
            'business_name' => 'Cadentic Pvt Ltd', 'gstin' => '29ABCDE1234F1Z5', 'address' => 'MG Road, Bengaluru',
            'state' => 'Karnataka', 'invoice_prefix' => 'CAD',
        ] + $extra)->assertOk()->assertJsonPath('state_code', '29');
    }

    private function draft(array $customer = [], ?array $items = null): array
    {
        return $this->asStaff('finance')->postJson('/api/invoices', [
            'customer' => $customer + ['name' => 'Acme Traders', 'email' => 'acme@example.com', 'state_code' => '29'],
            'items' => $items ?? [
                ['description' => 'Database health check', 'hsn_sac' => '998313', 'quantity' => 2, 'unit_price' => 5000, 'gst_rate' => 18],
                ['description' => 'Licence', 'quantity' => 1, 'unit_price' => 999.99, 'gst_rate' => 12],
                // An empty line is ignored.
                ['description' => '', 'quantity' => 1, 'unit_price' => 1],
            ],
            // A total sent by the browser is ignored.
            'totals' => ['total' => 1],
        ])->assertCreated()->json();
    }

    public function test_totals_are_worked_out_on_the_server_with_cgst_and_sgst_in_state(): void
    {
        $this->seller();
        $invoice = $this->draft();

        $this->assertCount(2, $invoice['items']);
        $this->assertSame('cgst_sgst', $invoice['tax_type']);
        $this->assertEquals(10999.99, $invoice['totals']['taxable']);
        $this->assertEquals(960.0, $invoice['totals']['cgst']); // 900 + 60
        $this->assertEquals(960.0, $invoice['totals']['sgst']);
        $this->assertEquals(0.0, $invoice['totals']['igst']);
        $this->assertEquals(12919.99, $invoice['totals']['total']);
        $this->assertSame('Twelve thousand nine hundred nineteen rupees and ninety nine paise only', $invoice['amount_in_words']);
        $this->assertNull($invoice['number']);
    }

    public function test_out_of_state_supply_is_charged_igst(): void
    {
        $this->seller();
        $invoice = $this->draft(['state_code' => '27', 'gstin' => '27AAACR5055K1Z5']);

        $this->assertSame('igst', $invoice['tax_type']);
        $this->assertSame('27', $invoice['place_of_supply']);
        $this->assertEquals(1920.0, $invoice['totals']['igst']);
        $this->assertEquals(0.0, $invoice['totals']['cgst']);
    }

    public function test_numbers_are_given_on_issue_in_order_for_each_financial_year(): void
    {
        $this->seller();
        $a = $this->draft();
        $b = $this->draft();

        $this->asStaff('finance')->putJson("/api/invoices/{$a['id']}", ['customer' => ['name' => 'Acme'], 'items' => $a['items'], 'issue_date' => '2027-03-31'])->assertOk();
        $this->asStaff('finance')->putJson("/api/invoices/{$b['id']}", ['customer' => ['name' => 'Acme'], 'items' => $b['items'], 'issue_date' => '2027-04-01'])->assertOk();
        $c = $this->draft();

        $this->assertSame('CAD/2026-27/0001', $this->asStaff('finance')->postJson("/api/invoices/{$a['id']}/issue")->assertOk()->json('number'));
        $this->assertSame('CAD/2027-28/0001', $this->asStaff('finance')->postJson("/api/invoices/{$b['id']}/issue")->assertOk()->json('number'));
        $this->asStaff('finance')->postJson("/api/invoices/{$a['id']}/issue")->assertStatus(422);

        // An issued invoice can't be edited or deleted.
        $this->asStaff('finance')->putJson("/api/invoices/{$a['id']}", ['customer' => ['name' => 'x'], 'items' => []])->assertStatus(422);
        $this->asStaff('finance')->deleteJson("/api/invoices/{$a['id']}")->assertStatus(422);
        $this->asStaff('finance')->deleteJson("/api/invoices/{$c['id']}")->assertNoContent();
    }

    public function test_issuing_needs_the_sellers_details(): void
    {
        $invoice = $this->draft();
        $this->asStaff('finance')->postJson("/api/invoices/{$invoice['id']}/issue")->assertStatus(422)->assertJsonPath('message', 'Fill in your business details on the Billing details screen first.');
    }

    public function test_paid_and_void(): void
    {
        $this->seller();
        $id = $this->draft()['id'];
        $this->asStaff('finance')->postJson("/api/invoices/{$id}/paid")->assertStatus(422);
        $this->asStaff('finance')->postJson("/api/invoices/{$id}/issue")->assertOk();
        $this->asStaff('finance')->postJson("/api/invoices/{$id}/paid", ['date' => '2026-12-24', 'method' => 'UPI', 'reference' => 'UTR123'])->assertOk()->assertJsonPath('status', 'paid');
        $this->asStaff('finance')->postJson("/api/invoices/{$id}/void", ['reason' => 'Raised twice'])->assertOk()->assertJsonPath('status', 'void');
        $this->assertSame(['created', 'issued', 'marked paid', 'voided: Raised twice'], array_column(Billing::find($id)['history'], 'event'));
    }

    public function test_customers_see_only_their_own_issued_invoices(): void
    {
        $this->seller();
        $this->asCustomer('business', 1, 'one@example.com');
        $this->asCustomer('business', 2, 'two@example.com');
        $mine = $this->draft(['ref' => 'business:1', 'name' => '', 'email' => ''])['id'];
        $theirs = $this->draft(['ref' => 'business:2'])['id'];
        $draft = $this->draft(['ref' => 'business:1'])['id'];
        $this->asStaff('finance')->postJson("/api/invoices/{$mine}/issue")->assertOk();
        $this->asStaff('finance')->postJson("/api/invoices/{$theirs}/issue")->assertOk();

        $this->flushSession();
        $me = $this->asCustomer('business', 1, 'one@example.com');
        $me->getJson('/api/invoices')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $mine);
        $me->getJson("/api/invoices/{$mine}")->assertOk()->assertJsonPath('customer.email', 'one@example.com');
        $me->getJson("/api/invoices/{$mine}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $me->getJson("/api/invoices/{$theirs}")->assertNotFound();
        $me->getJson("/api/invoices/{$draft}")->assertNotFound();
        $me->postJson('/api/invoices', ['customer' => ['name' => 'x'], 'items' => []])->assertForbidden();

        $this->flushSession();
        $this->getJson('/api/invoices')->assertForbidden();
        $this->getJson("/api/invoices/{$mine}/pdf")->assertNotFound();
    }

    public function test_the_pdf_and_email(): void
    {
        Mail::fake();
        $this->seller(['bank_name' => 'HDFC', 'account_number' => '123', 'ifsc' => 'HDFC0001']);
        $id = $this->draft()['id'];
        $this->asStaff('finance')->postJson("/api/invoices/{$id}/email")->assertStatus(422);
        $this->asStaff('finance')->postJson("/api/invoices/{$id}/issue")->assertOk();

        $pdf = $this->asStaff('finance')->get("/api/invoices/{$id}/pdf")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('CAD-', $pdf->headers->get('content-disposition'));

        $this->asStaff('finance')->postJson("/api/invoices/{$id}/email")->assertOk()->assertJsonPath('sent_to', 'acme@example.com');
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('acme@example.com') && $m->attachPath !== null);
    }

    public function test_products_carry_price_gst_and_hsn(): void
    {
        $this->asStaff('finance')->postJson('/api/products', ['name' => 'Health check', 'hsn_sac' => '998313', 'unit_price' => 5000, 'gst_rate' => 18])->assertCreated();
        $this->asStaff('finance')->postJson('/api/products', ['name' => 'Bad', 'hsn_sac' => 'ab', 'unit_price' => 1, 'gst_rate' => 5])->assertStatus(422);
        $id = $this->asStaff('finance')->getJson('/api/products')->assertJsonCount(1)->json('0.id');
        $this->asStaff('finance')->putJson("/api/products/{$id}", ['name' => 'Health check', 'unit_price' => 5500, 'gst_rate' => 18])->assertOk()->assertJsonPath('unit_price', 5500);
        $this->asStaff('finance')->deleteJson("/api/products/{$id}")->assertNoContent();
        $this->asStaff('finance')->getJson('/api/products')->assertJsonCount(0);
    }

    public function test_gstin_is_checked(): void
    {
        $this->asStaff('finance')->putJson('/api/billing', ['business_name' => 'X', 'gstin' => 'NOTAGSTIN'])->assertStatus(422);
        $this->asStaff('finance')->postJson('/api/invoices', ['customer' => ['name' => 'X', 'gstin' => 'BAD'], 'items' => []])->assertStatus(422);
    }

    public function test_money_in_indian_style(): void
    {
        $this->assertSame('Rs. 12,34,567.80', Money::format(1234567.8));
        $this->assertSame('One crore two lakh three thousand four hundred five rupees only', Money::words(10203405));
        $this->assertSame('2026-27', Billing::financialYear('2027-03-31'));
        $this->assertSame('2027-28', Billing::financialYear('2027-04-01'));
    }

    public function test_old_invoices_move_to_the_new_files(): void
    {
        JsonStore::write(JsonStore::privatePath('invoice.json'), [
            ['invoice_detail' => ['invoice_no' => '10110', 'tax' => 18, 'billing_detail' => ['customer' => 'Old Co', 'issued_date' => '2020-01-10']], 'items' => [['description' => 'Support', 'rate' => 100, 'quantity' => 2]], 'total_amount' => 236],
        ]);

        $this->artisan('app:move-private-data')->assertSuccessful();

        $invoice = Billing::all()[0];
        $this->assertSame('10110', $invoice['number']);
        $this->assertSame('issued', $invoice['status']);
        $this->assertEquals(236.0, $invoice['totals']['total']);
        $this->assertTrue($invoice['legacy']);
    }
}
