<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Receipt {{ $payment->receipt->receipt_number }}</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    :root { --brand: #243b8f; --brand-soft: #dff1ff; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { max-width: 820px; margin: 2rem auto; padding: 1rem; color: #172554; background: #f8fafc; }
    .receipt-paper { background: #fff; border: 1px solid #dbe3f0; border-radius: 14px; overflow: hidden; box-shadow: 0 12px 30px rgba(36, 59, 143, .08); }
    .receipt-head { background: var(--brand-soft); color: var(--brand); padding: 1.5rem 1.75rem; }
    .receipt-brand { color: var(--brand); font-weight: 800; letter-spacing: -.02em; }
    .receipt-body { padding: 1.5rem 1.75rem; }
    .receipt-meta { background: #f8fbff; border: 1px solid #e3edf9; border-radius: 10px; padding: .85rem 1rem; }
    .receipt-meta dt { color: #64748b; font-weight: 500; font-size: .78rem; text-transform: uppercase; letter-spacing: .04em; }
    .receipt-meta dd { margin-bottom: 0; font-weight: 600; }
    .receipt-line { border-bottom: 1px solid #e5e7eb; padding: .55rem 0; }
    .receipt-table th { color: var(--brand); border-bottom: 2px solid var(--brand-soft); font-size: .8rem; text-transform: uppercase; letter-spacing: .04em; }
    .receipt-total { background: var(--brand-soft); color: var(--brand); border-radius: 10px; padding: .75rem 1rem; }
    .receipt-amount { color: var(--brand); font-weight: 800; }
    @media print {
      @page { margin: 12mm; }
      body { margin: 0; max-width: none; padding: 0; background: #fff; }
      .no-print { display: none !important; }
      .receipt-paper { border: 0; box-shadow: none; border-radius: 0; }
    }
  </style>
</head>
<body>
  <div class="d-flex justify-content-between align-items-center gap-2 mb-3 no-print">
    <a class="btn btn-outline-secondary" href="{{ route('payments.index') }}">Back to Payments</a>
    <button class="btn btn-primary" type="button" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print receipt</button>
  </div>

  <div class="receipt-paper">
    <div class="receipt-head d-flex justify-content-between align-items-start gap-3 flex-wrap">
      <div>
        <h1 class="h3 receipt-brand mb-1">{{ \App\Support\Settings::get('clinic_name') }}</h1>
        <div>{{ \App\Support\Settings::get('clinic_address') }}</div>
      </div>
      <div class="text-end">
        <div class="text-uppercase small fw-semibold opacity-75">Official receipt</div>
        <div class="h5 mb-0 receipt-brand">{{ $payment->receipt->receipt_number }}</div>
      </div>
    </div>

    <div class="receipt-body">
      <div class="row g-3 mb-4">
        <div class="col-md-7">
          <div class="text-secondary small text-uppercase fw-semibold mb-1">Received from</div>
          <div class="h5 mb-0">{{ $payment->patient?->full_name }}</div>
          <div class="small text-secondary">{{ $payment->patient?->patient_code }} @if ($payment->patient?->contact_number) · {{ $payment->patient->contact_number }} @endif</div>
        </div>
        <div class="col-md-5">
          <dl class="receipt-meta row g-2 mb-0">
            <dt class="col-5">Receipt date</dt>
            <dd class="col-7">{{ $payment->receipt->issued_at?->format('F j, Y g:i A') }}</dd>
            <dt class="col-5">Service date</dt>
            <dd class="col-7">{{ $payment->appointment?->start_at?->format('F j, Y') ?? $payment->payment_date?->format('F j, Y') }}</dd>
            <dt class="col-5">Invoice</dt>
            <dd class="col-7">{{ $payment->invoice_number ?: '—' }}</dd>
          </dl>
        </div>
      </div>

      <div class="table-responsive mb-3">
        <table class="table receipt-table align-middle mb-0">
          <thead>
            <tr>
              <th>Service</th>
              <th class="text-center">Tooth</th>
              <th class="text-center">Qty</th>
              <th class="text-end">Unit price</th>
              <th class="text-end">Amount</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($payment->items as $item)
              <tr>
                <td>
                  <div class="fw-semibold">{{ $item->service?->service_name }}</div>
                  @if ($item->service?->pricing_unit && $item->service->pricing_unit !== 'flat')
                    <div class="small text-secondary">{{ \App\Models\Service::UNIT_LABELS[$item->service->pricing_unit] ?? '' }}</div>
                  @endif
                </td>
                <td class="text-center">{{ $item->tooth_number ?: '—' }}</td>
                <td class="text-center">{{ $item->quantity }}</td>
                <td class="text-end">₱{{ number_format((float) $item->unit_price_amount, 2) }}</td>
                <td class="text-end fw-semibold">₱{{ number_format((float) $item->line_total_amount, 2) }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>

      <div class="row justify-content-end">
        <div class="col-md-7">
          <div class="receipt-line d-flex justify-content-between"><span class="text-secondary">Subtotal</span><span>₱{{ number_format((float) $payment->subtotal_amount, 2) }}</span></div>
          <div class="receipt-line d-flex justify-content-between">
            <span class="text-secondary">{{ $payment->discount?->discount_name ?? ($payment->discount_amount > 0 ? 'Custom discount' : 'Discount') }}</span>
            <span>- ₱{{ number_format((float) $payment->discount_amount, 2) }}</span>
          </div>
          <div class="receipt-total d-flex justify-content-between align-items-center mt-3">
            <span class="fw-semibold">Total</span>
            <span class="fs-4 receipt-amount">₱{{ number_format((float) $payment->total_amount, 2) }}</span>
          </div>
          <div class="d-flex justify-content-between mt-3"><span class="text-secondary">Amount paid</span><span class="fw-semibold">₱{{ number_format((float) $payment->amount_paid, 2) }}</span></div>
          <div class="d-flex justify-content-between mt-1 {{ $payment->balance_amount > 0 ? 'text-danger' : 'text-success' }}">
            <span>Balance</span><span class="fw-bold">₱{{ number_format((float) $payment->balance_amount, 2) }}</span>
          </div>
        </div>
      </div>

      <div class="row g-3 mt-4 pt-3 border-top">
        <div class="col-md-6">
          <div class="text-secondary small text-uppercase fw-semibold mb-1">Payment method</div>
          <div class="fw-semibold">
            @php
              $methodLabel = ['cash' => 'Cash', 'gcash' => 'GCash', 'bank_transfer' => 'Bank transfer', 'card' => 'Card', 'hmo' => 'HMO', 'other' => 'Other'][$payment->payment_method] ?? ucwords(str_replace('_', ' ', $payment->payment_method));
            @endphp
            {{ $methodLabel }}
          </div>
        </div>
        <div class="col-md-6 text-md-end">
          <div class="text-secondary small text-uppercase fw-semibold mb-1">Issued by</div>
          <div class="fw-semibold">{{ $payment->receipt->issuedBy?->full_name ?? 'Clinic staff' }}</div>
        </div>
      </div>

      <p class="small text-secondary text-center mt-4 mb-0">Thank you for choosing {{ \App\Support\Settings::get('clinic_name') }}.</p>
    </div>
  </div>
</body>
</html>
