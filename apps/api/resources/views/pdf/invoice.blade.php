<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>{{ $invoice['number'] ?? 'Draft invoice' }}</title>
<style>
    * { font-family: "DejaVu Sans", sans-serif; }
    body { font-size: 10px; color: #111; margin: 0; }
    h1 { font-size: 18px; margin: 0 0 4px; }
    table { width: 100%; border-collapse: collapse; }
    .box td { vertical-align: top; padding: 6px 8px; }
    .items th, .items td { border: 1px solid #999; padding: 4px 5px; }
    .items th { background: #eef2f7; font-size: 9px; }
    .r { text-align: right; }
    .muted { color: #555; }
    .stamp { position: absolute; top: 260px; left: 120px; font-size: 64px; color: rgba(200, 0, 0, 0.18); transform: rotate(-20deg); }
    .totals td { padding: 3px 6px; }
</style>
</head>
<body>
@if ($invoice['status'] === 'draft')<div class="stamp">DRAFT</div>@endif
@if ($invoice['status'] === 'void')<div class="stamp">VOID</div>@endif
@if ($invoice['status'] === 'paid')<div class="stamp" style="color: rgba(0, 128, 0, 0.18)">PAID</div>@endif

<table class="box">
    <tr>
        <td style="width: 60%">
            <h1>{{ $seller['business_name'] ?: 'Your business name' }}</h1>
            <div style="white-space: pre-line">{{ $seller['address'] }}</div>
            @if ($seller['gstin'])<div><strong>GSTIN:</strong> {{ $seller['gstin'] }}</div>@endif
            @if ($seller['pan'])<div><strong>PAN:</strong> {{ $seller['pan'] }}</div>@endif
            @if ($seller['state'])<div>State: {{ $seller['state'] }} ({{ $seller['state_code'] }})</div>@endif
            <div class="muted">{{ $seller['email'] }} {{ $seller['phone'] }}</div>
        </td>
        <td class="r">
            <h1>{{ $seller['gstin'] ? 'Tax invoice' : 'Invoice' }}</h1>
            <div><strong>No.:</strong> {{ $invoice['number'] ?? 'Not issued yet' }}</div>
            <div><strong>Date:</strong> {{ $invoice['issue_date'] ?? '' }}</div>
            @if ($invoice['due_date'])<div><strong>Due:</strong> {{ $invoice['due_date'] }}</div>@endif
            <div><strong>Place of supply:</strong> {{ $invoice['place_of_supply'] }}</div>
        </td>
    </tr>
</table>

<table class="box" style="margin-top: 6px; border: 1px solid #999;">
    <tr>
        <td>
            <div class="muted">Bill to</div>
            <strong>{{ $invoice['customer']['name'] }}</strong>
            <div style="white-space: pre-line">{{ $invoice['customer']['address'] }}</div>
            @if ($invoice['customer']['gstin'])<div>GSTIN: {{ $invoice['customer']['gstin'] }}</div>@endif
            @if ($invoice['customer']['state'])<div>State: {{ $invoice['customer']['state'] }} ({{ $invoice['customer']['state_code'] }})</div>@endif
            <div class="muted">{{ $invoice['customer']['email'] }}</div>
        </td>
    </tr>
</table>

@php($igst = $invoice['tax_type'] === 'igst')
<table class="items" style="margin-top: 10px;">
    <thead>
        <tr>
            <th>#</th><th>Description</th><th>HSN/SAC</th><th class="r">Qty</th><th class="r">Rate</th><th class="r">Taxable</th><th class="r">GST %</th>
            @if ($igst)<th class="r">IGST</th>@else<th class="r">CGST</th><th class="r">SGST</th>@endif
            <th class="r">Amount</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($invoice['items'] as $n => $line)
            <tr>
                <td>{{ $n + 1 }}</td>
                <td>{{ $line['description'] }}</td>
                <td>{{ $line['hsn_sac'] }}</td>
                <td class="r">{{ rtrim(rtrim(number_format($line['quantity'], 3, '.', ''), '0'), '.') }} {{ $line['unit'] }}</td>
                <td class="r">{{ $money($line['unit_price']) }}</td>
                <td class="r">{{ $money($line['taxable']) }}</td>
                <td class="r">{{ $line['gst_rate'] + 0 }}</td>
                @if ($igst)<td class="r">{{ $money($line['igst']) }}</td>@else<td class="r">{{ $money($line['cgst']) }}</td><td class="r">{{ $money($line['sgst']) }}</td>@endif
                <td class="r">{{ $money($line['total']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="totals" style="margin-top: 8px;">
    <tr><td style="width: 60%"></td><td>Taxable value</td><td class="r">{{ $money($invoice['totals']['taxable']) }}</td></tr>
    @if ($igst)
        <tr><td></td><td>IGST</td><td class="r">{{ $money($invoice['totals']['igst']) }}</td></tr>
    @else
        <tr><td></td><td>CGST</td><td class="r">{{ $money($invoice['totals']['cgst']) }}</td></tr>
        <tr><td></td><td>SGST</td><td class="r">{{ $money($invoice['totals']['sgst']) }}</td></tr>
    @endif
    <tr><td></td><td><strong>Total</strong></td><td class="r"><strong>{{ $money($invoice['totals']['total']) }}</strong></td></tr>
</table>
<p><strong>Amount in words:</strong> {{ $invoice['amount_in_words'] }}</p>

@if ($invoice['status'] === 'paid' && !empty($invoice['paid']))
    <p><strong>Paid</strong> on {{ $invoice['paid']['date'] }} {{ $invoice['paid']['method'] ? 'by '.$invoice['paid']['method'] : '' }} {{ $invoice['paid']['reference'] ? '(ref. '.$invoice['paid']['reference'].')' : '' }}</p>
@endif
@if ($invoice['status'] === 'void')<p><strong>Void:</strong> {{ $invoice['void_reason'] ?? '' }}</p>@endif

@if ($seller['bank_name'] || $seller['account_number'] || $seller['upi'])
    <p><strong>Bank details:</strong> {{ $seller['account_name'] }} · {{ $seller['bank_name'] }} · A/c {{ $seller['account_number'] }} · IFSC {{ $seller['ifsc'] }} @if ($seller['upi']) · UPI {{ $seller['upi'] }} @endif</p>
@endif
@if ($invoice['notes'])<p style="white-space: pre-line">{{ $invoice['notes'] }}</p>@endif
@if ($invoice['terms'])<p class="muted" style="white-space: pre-line"><strong>Terms:</strong> {{ $invoice['terms'] }}</p>@endif

<p class="r" style="margin-top: 30px;">For {{ $seller['business_name'] }}<br><br><br>Authorised signatory</p>
</body>
</html>
