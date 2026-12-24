<?php

namespace App\Billing;

use App\Access\Accounts;
use App\Support\JsonStore;
use Illuminate\Validation\ValidationException;

/**
 * Invoices, one private JSON file each (invoices/{id}.json), the seller's billing details
 * (billing.json) and the products offered on invoices (products.json).
 *
 * Totals are worked out here, never taken from the browser. GST is split into CGST and
 * SGST when the place of supply is the seller's own state, and charged as IGST otherwise.
 * Numbers are given when an invoice is issued, one series per financial year (April to March).
 */
final class Billing
{
    public const STATUSES = ['draft', 'issued', 'paid', 'void'];

    /* ------------------------------------------------------------ seller details */

    public const SELLER_FIELDS = ['business_name', 'gstin', 'pan', 'address', 'state', 'state_code', 'email', 'phone', 'logo', 'bank_name', 'account_name', 'account_number', 'ifsc', 'upi', 'invoice_prefix', 'terms', 'notes'];

    public static function seller(): array
    {
        $saved = JsonStore::readArray(JsonStore::privatePath('billing.json'));

        return array_merge(array_fill_keys(self::SELLER_FIELDS, ''), ['invoice_prefix' => 'INV'], array_intersect_key($saved, array_flip(self::SELLER_FIELDS)));
    }

    public static function saveSeller(array $data): array
    {
        $clean = array_map(fn ($v) => is_string($v) ? trim($v) : '', array_intersect_key($data, array_flip(self::SELLER_FIELDS)));

        if (($clean['gstin'] ?? '') !== '' && ! self::validGstin($clean['gstin'])) {
            throw ValidationException::withMessages(['gstin' => 'That GSTIN does not look right: 15 characters, starting with the 2-digit state code.']);
        }
        if (($clean['gstin'] ?? '') !== '' && ($clean['state_code'] ?? '') === '') {
            $clean['state_code'] = substr($clean['gstin'], 0, 2);
        }

        JsonStore::writePretty(JsonStore::privatePath('billing.json'), array_merge(self::seller(), $clean));

        return self::seller();
    }

    public static function validGstin(string $gstin): bool
    {
        return (bool) preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', strtoupper($gstin));
    }

    /* ------------------------------------------------------------ products */

    public static function products(): array
    {
        $list = JsonStore::readArray(JsonStore::privatePath('products.json'));

        // Products saved before prices existed were plain names (product.json).
        if ($list === [] && is_file(JsonStore::privatePath('product.json'))) {
            $list = array_map(fn ($name) => ['id' => JsonStore::id(), 'name' => (string) $name, 'hsn_sac' => '', 'unit_price' => 0, 'gst_rate' => 0, 'unit' => ''], JsonStore::readArray(JsonStore::privatePath('product.json')));
        }

        return array_values($list);
    }

    public static function saveProduct(?string $id, array $data): array
    {
        $product = [
            'id' => $id ?: JsonStore::id(),
            'name' => trim((string) $data['name']),
            'hsn_sac' => trim((string) ($data['hsn_sac'] ?? '')),
            'unit_price' => Money::round((float) ($data['unit_price'] ?? 0)),
            'gst_rate' => (float) ($data['gst_rate'] ?? 0),
            'unit' => trim((string) ($data['unit'] ?? '')),
        ];

        $current = self::products();
        JsonStore::update(JsonStore::privatePath('products.json'), function (array $list) use ($product, $current) {
            $list = $list ?: $current;
            $found = false;
            foreach ($list as $i => $p) {
                if (($p['id'] ?? null) === $product['id']) {
                    $list[$i] = $product;
                    $found = true;
                }
            }
            if (! $found) {
                $list[] = $product;
            }

            return array_values($list);
        }, pretty: true);

        return $product;
    }

    public static function deleteProduct(string $id): void
    {
        $current = self::products();
        JsonStore::update(JsonStore::privatePath('products.json'), fn (array $list) => array_values(array_filter($list ?: $current, fn ($p) => ($p['id'] ?? null) !== $id)), pretty: true);
    }

    /* ------------------------------------------------------------ invoices */

    public static function dir(): string
    {
        return JsonStore::privatePath('invoices');
    }

    public static function path(string $id): string
    {
        return self::dir()."/{$id}.json";
    }

    public static function all(): array
    {
        return collect(glob(self::dir().'/*.json') ?: [])
            ->reject(fn ($f) => basename($f) === 'counters.json')
            ->map(fn ($f) => JsonStore::readArray($f))
            ->filter(fn ($i) => isset($i['id']))
            ->sortByDesc(fn ($i) => $i['issue_date'] ?? $i['created_at'] ?? '')
            ->values()
            ->all();
    }

    public static function find(string $id): ?array
    {
        if (! preg_match('/^[a-z0-9-]{1,40}$/', $id) || ! is_file(self::path($id))) {
            return null;
        }

        return JsonStore::readArray(self::path($id)) ?: null;
    }

    /** Creates or changes a draft. Issued, paid and void invoices can't be edited. */
    public static function saveDraft(?string $id, array $input, ?string $by): array
    {
        $existing = $id ? self::find($id) : null;
        abort_if($id && ! $existing, 404);
        abort_if($existing && $existing['status'] !== 'draft', 422, 'Only draft invoices can be changed. Void it and make a new one instead.');

        $seller = self::seller();
        $customer = self::customer($input['customer'] ?? []);
        $placeOfSupply = (string) ($input['place_of_supply'] ?? '') ?: ($customer['state_code'] ?: $seller['state_code']);

        $invoice = [
            'id' => $existing['id'] ?? JsonStore::id(),
            'status' => 'draft',
            'number' => null,
            'financial_year' => null,
            'owner' => $customer['ref'] ?: null,
            'customer' => $customer,
            'place_of_supply' => $placeOfSupply,
            'issue_date' => $input['issue_date'] ?? null,
            'due_date' => $input['due_date'] ?? null,
            'currency' => 'INR',
            'items' => self::lines($input['items'] ?? []),
            'notes' => trim((string) ($input['notes'] ?? '')),
            'terms' => trim((string) ($input['terms'] ?? $seller['terms'])),
            'created_at' => $existing['created_at'] ?? now()->toIso8601String(),
            'created_by' => $existing['created_by'] ?? $by,
            'updated_at' => now()->toIso8601String(),
            'history' => array_merge($existing['history'] ?? [], [['at' => now()->toIso8601String(), 'by' => $by, 'event' => $existing ? 'edited' : 'created']]),
        ];

        $invoice = self::withTotals($invoice, $seller);
        JsonStore::writePretty(self::path($invoice['id']), $invoice);

        return $invoice;
    }

    public static function deleteDraft(string $id): void
    {
        $invoice = self::find($id);
        abort_unless($invoice, 404);
        abort_if($invoice['status'] !== 'draft', 422, 'Only drafts can be deleted. Void an issued invoice instead.');
        @unlink(self::path($id));
    }

    /** Gives the invoice its number and freezes the seller's details on it. */
    public static function issue(string $id, ?string $by): array
    {
        $invoice = self::find($id);
        abort_unless($invoice, 404);
        abort_if($invoice['status'] !== 'draft', 422, 'This invoice has already been issued.');
        abort_if($invoice['items'] === [], 422, 'Add at least one item before issuing.');
        abort_if(trim((string) ($invoice['customer']['name'] ?? '')) === '', 422, 'Add the customer before issuing.');

        $seller = self::seller();
        abort_if($seller['business_name'] === '', 422, 'Fill in your business details on the Billing details screen first.');

        // The number is taken inside the invoice's lock, so issuing twice at once can't use two numbers.
        return self::change($id, function (array $i) use ($seller, $by) {
            abort_if($i['status'] !== 'draft', 422, 'This invoice has already been issued.');

            $date = $i['issue_date'] ?: now()->toDateString();
            $fy = self::financialYear($date);
            $serial = JsonStore::update(self::dir().'/counters.json', function (array $counters) use ($fy) {
                $counters[$fy] = ($counters[$fy] ?? 0) + 1;

                return [$counters, $counters[$fy]];
            }, returnPair: true);

            $i = self::withTotals($i, $seller);
            $i['status'] = 'issued';
            $i['issue_date'] = $date;
            $i['financial_year'] = $fy;
            $i['number'] = sprintf('%s/%s/%04d', $seller['invoice_prefix'] ?: 'INV', $fy, $serial);
            $i['seller'] = $seller;
            $i['history'][] = ['at' => now()->toIso8601String(), 'by' => $by, 'event' => 'issued'];

            return $i;
        });
    }

    public static function markPaid(string $id, array $payment, ?string $by): array
    {
        $invoice = self::find($id);
        abort_unless($invoice, 404);
        abort_if($invoice['status'] !== 'issued', 422, 'Only an issued invoice can be marked paid.');

        return self::change($id, function (array $i) use ($payment, $by) {
            $i['status'] = 'paid';
            $i['paid'] = ['date' => $payment['date'] ?? now()->toDateString(), 'method' => $payment['method'] ?? '', 'reference' => $payment['reference'] ?? ''];
            $i['history'][] = ['at' => now()->toIso8601String(), 'by' => $by, 'event' => 'marked paid'];

            return $i;
        });
    }

    public static function void(string $id, string $reason, ?string $by): array
    {
        $invoice = self::find($id);
        abort_unless($invoice, 404);
        abort_if(! in_array($invoice['status'], ['issued', 'paid'], true), 422, 'Only an issued or paid invoice can be voided. Delete a draft instead.');

        return self::change($id, function (array $i) use ($reason, $by) {
            $i['status'] = 'void';
            $i['void_reason'] = $reason;
            $i['history'][] = ['at' => now()->toIso8601String(), 'by' => $by, 'event' => 'voided: '.$reason];

            return $i;
        });
    }

    /** April to March: 2026-04-01 .. 2027-03-31 is "2026-27". */
    public static function financialYear(string $date): string
    {
        $time = strtotime($date) ?: time();
        $year = (int) date('Y', $time);
        $start = (int) date('n', $time) >= 4 ? $year : $year - 1;

        return sprintf('%d-%02d', $start, ($start + 1) % 100);
    }

    /** Line amounts and totals, with GST split by place of supply. */
    public static function withTotals(array $invoice, array $seller): array
    {
        $intraState = $seller['state_code'] !== '' && $invoice['place_of_supply'] === $seller['state_code'];
        $totals = ['taxable' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0, 'total' => 0.0];

        foreach ($invoice['items'] as $n => $line) {
            $taxable = Money::round($line['quantity'] * $line['unit_price']);
            $tax = $taxable * $line['gst_rate'] / 100;
            $cgst = $intraState ? Money::round($tax / 2) : 0.0;
            $sgst = $intraState ? Money::round($tax / 2) : 0.0;
            $igst = $intraState ? 0.0 : Money::round($tax);
            $amounts = ['taxable' => $taxable, 'cgst' => $cgst, 'sgst' => $sgst, 'igst' => $igst, 'total' => Money::round($taxable + $cgst + $sgst + $igst)];
            $invoice['items'][$n] = $amounts + $line;

            foreach ($amounts as $k => $v) {
                $totals[$k] = Money::round($totals[$k] + $v);
            }
        }

        $invoice['tax_type'] = $intraState ? 'cgst_sgst' : 'igst';
        $invoice['totals'] = $totals;
        $invoice['amount_in_words'] = Money::words($totals['total']);

        return $invoice;
    }

    private static function change(string $id, callable $fn): array
    {
        return JsonStore::update(self::path($id), function (array $i) use ($fn) {
            $i = $fn($i);
            $i['updated_at'] = now()->toIso8601String();

            return $i;
        }, pretty: true);
    }

    private static function customer(array $c): array
    {
        $ref = (string) ($c['ref'] ?? '');
        $account = $ref !== '' ? Accounts::find($ref) : null;
        abort_if($ref !== '' && (! $account || $account['kind'] === 'staff'), 422, 'Pick a customer account, or type the customer in.');

        $gstin = strtoupper(trim((string) ($c['gstin'] ?? '')));
        if ($gstin !== '' && ! self::validGstin($gstin)) {
            throw ValidationException::withMessages(['customer.gstin' => 'The customer\'s GSTIN does not look right.']);
        }

        $address = trim((string) ($c['address'] ?? '')) ?: trim(implode(', ', array_filter([$account['street'] ?? null, $account['city'] ?? null, $account['country'] ?? null]))).(($account['pin'] ?? null) ? ' - '.$account['pin'] : '');

        return [
            'ref' => $account['ref'] ?? '',
            'name' => trim((string) ($c['name'] ?? '')) ?: ($account['businessName'] ?? null ?: ($account['name'] ?? '')),
            'email' => trim((string) ($c['email'] ?? '')) ?: ($account['email'] ?? ''),
            'gstin' => $gstin ?: strtoupper((string) ($account['taxNumber'] ?? '')),
            'address' => $address,
            'state' => trim((string) ($c['state'] ?? '')),
            'state_code' => trim((string) ($c['state_code'] ?? '')) ?: ($gstin !== '' ? substr($gstin, 0, 2) : ''),
        ];
    }

    private static function lines(array $items): array
    {
        $out = [];
        foreach (array_values($items) as $item) {
            $description = trim((string) ($item['description'] ?? ''));
            if ($description === '') {
                continue;
            }
            $quantity = (float) ($item['quantity'] ?? 1);
            $price = (float) ($item['unit_price'] ?? 0);
            $rate = (float) ($item['gst_rate'] ?? 0);
            if ($quantity <= 0 || $price < 0 || $rate < 0 || $rate > 100) {
                throw ValidationException::withMessages(['items' => "Check the quantity, price and GST rate of \"{$description}\"."]);
            }
            $out[] = ['description' => $description, 'hsn_sac' => trim((string) ($item['hsn_sac'] ?? '')), 'quantity' => $quantity, 'unit' => trim((string) ($item['unit'] ?? '')), 'unit_price' => Money::round($price), 'gst_rate' => $rate];
        }

        return $out;
    }
}
