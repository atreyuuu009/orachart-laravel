@extends('layouts.app')

@section('title', 'Bill appointment')
@section('page_title', 'Billing')
@section('page_subtitle', $patient->full_name.' · '.$appointment->service?->service_name)
@section('page_actions')
  <a class="btn btn-outline-secondary bg-white" href="{{ route('billing.index') }}"><i class="bi bi-arrow-left me-1"></i>Back to Billing</a>
@endsection

@section('content')
<form method="POST" action="{{ route('billing.store', $appointment) }}" id="billing-form">
  @csrf

  <div class="card mb-3">
    <div class="card-body">
      <div class="row g-3">
        <div class="col-md-4">
          <div class="text-secondary small">Patient</div>
          <div class="fw-bold">{{ $patient->full_name }}</div>
          <div class="small text-secondary">{{ $patient->patient_code }}</div>
        </div>
        <div class="col-md-3">
          <div class="text-secondary small">Dentist</div>
          <div class="fw-semibold">{{ $appointment->dentist?->name ?? '—' }}</div>
        </div>
        <div class="col-md-2">
          <div class="text-secondary small">Date</div>
          <div class="fw-semibold">{{ $appointment->start_at->format('M j, Y') }}</div>
        </div>
        <div class="col-md-3">
          <div class="text-secondary small">Service</div>
          <div class="fw-semibold">{{ $appointment->service?->service_name }}</div>
          <div class="small text-secondary">{{ $appointment->service?->price_label }}</div>
        </div>
      </div>
    </div>
  </div>

  <div class="row g-3">
    <div class="col-lg-8">
      <div class="card">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
          <span class="fw-bold"><i class="bi bi-list-check me-2"></i>Services</span>
          <button class="btn btn-sm btn-outline-primary" type="button" id="add-item"><i class="bi bi-plus-lg me-1"></i>Add service</button>
        </div>
        <div class="card-body">
          <p class="small text-secondary mb-3">
            The visit's service is filled in automatically. Review it, adjust the actual amount charged, then add any add-ons.
            Prices in a range (or “on consultation”) are highlighted so staff can enter the real amount.
          </p>
          <div class="table-responsive">
            <table class="table align-middle mb-0" id="items-table">
              <thead>
                <tr>
                  <th style="min-width:250px">Service</th>
                  <th style="width:90px">Tooth</th>
                  <th style="width:90px">Qty</th>
                  <th style="width:160px">Unit price</th>
                  <th class="text-end" style="width:130px">Line total</th>
                  <th style="width:50px"></th>
                </tr>
              </thead>
              <tbody id="items-body">
                @foreach ($items as $item)
                  @include('billing._item-row', ['item' => $item, 'services' => $serviceOptions])
                @endforeach
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="card mb-3">
        <div class="card-body">
          <label class="form-label fw-semibold" for="discount-select">Discount</label>
          <select class="form-select" name="discount_id" id="discount-select">
            <option value="">No discount</option>
            @foreach ($discounts as $discount)
              <option value="{{ $discount->discount_id }}" data-percent="{{ $discount->discount_percent }}" @selected((string) old('discount_id') === (string) $discount->discount_id)>
                {{ $discount->discount_name }} ({{ rtrim(rtrim(number_format((float) $discount->discount_percent, 2, '.', ''), '0'), '.') }}%)
              </option>
            @endforeach
          </select>
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-body">
          <h2 class="h6 fw-bold mb-3">Payment</h2>
          <div class="mb-3">
            <label class="form-label" for="payment-method">Payment method</label>
            <select class="form-select" name="payment_method" id="payment-method" required>
              @foreach (['cash' => 'Cash', 'gcash' => 'GCash', 'bank_transfer' => 'Bank transfer', 'card' => 'Card', 'other' => 'Other'] as $value => $label)
                <option value="{{ $value }}" @selected(old('payment_method', 'cash') === $value)>{{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label" for="payment-date">Payment date</label>
            <input type="date" class="form-control" name="payment_date" id="payment-date" value="{{ old('payment_date', now()->toDateString()) }}" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="amount-paid">Amount paid</label>
            <div class="input-group">
              <span class="input-group-text">₱</span>
              <input type="number" class="form-control" name="amount_paid" id="amount-paid" min="0" step="0.01" value="{{ old('amount_paid', '0.00') }}" required>
            </div>
            <div class="form-text">Partial payments are allowed. The balance is calculated automatically.</div>
          </div>
          <div>
            <label class="form-label" for="invoice-number">Invoice number <span class="text-secondary">(optional)</span></label>
            <input type="text" class="form-control" name="invoice_number" id="invoice-number" maxlength="50" value="{{ old('invoice_number') }}">
          </div>
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-body">
          <h2 class="h6 fw-bold mb-3">Summary</h2>
          <div class="d-flex justify-content-between mb-1"><span class="text-secondary">Subtotal</span><span id="summary-subtotal">₱0.00</span></div>
          <div class="d-flex justify-content-between mb-1"><span class="text-secondary">Discount</span><span id="summary-discount">- ₱0.00</span></div>
          <hr class="my-2">
          <div class="d-flex justify-content-between fw-bold fs-5 mb-2"><span>Total</span><span id="summary-total">₱0.00</span></div>
          <div class="d-flex justify-content-between mb-1"><span class="text-secondary">Amount paid</span><span id="summary-paid">₱0.00</span></div>
          <div class="d-flex justify-content-between fw-semibold"><span>Balance</span><span id="summary-balance">₱0.00</span></div>
        </div>
      </div>

      <button class="btn btn-primary w-100" type="submit"><i class="bi bi-receipt me-1"></i>Save &amp; issue receipt</button>
      <p class="small text-secondary text-center mt-2 mb-0">Saving creates the bill, its line items and the receipt in one transaction.</p>
    </div>
  </div>
</form>

<template id="item-template">
  @include('billing._item-row', ['item' => [], 'services' => $serviceOptions])
</template>

<script>
(() => {
  const body = document.getElementById('items-body');
  const template = document.getElementById('item-template');
  const addButton = document.getElementById('add-item');
  const discountSelect = document.getElementById('discount-select');
  const amountPaid = document.getElementById('amount-paid');

  const money = (value) => '₱' + (Number(value) || 0).toLocaleString('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });

  const round = (value) => Math.round((Number(value) + Number.EPSILON) * 100) / 100;

  const setText = (id, value) => {
    const el = document.getElementById(id);
    if (el) el.textContent = value;
  };

  function nameInputs() {
    body.querySelectorAll('.item-row').forEach((row, index) => {
      row.querySelector('.service-select').name = `items[${index}][service_id]`;
      row.querySelector('.tooth-input').name = `items[${index}][tooth_number]`;
      row.querySelector('.qty-input').name = `items[${index}][quantity]`;
      row.querySelector('.price-input').name = `items[${index}][unit_price_amount]`;
    });
  }

  function selectedService(row) {
    return row.querySelector('.service-select').selectedOptions[0];
  }

  function updateHint(row) {
    const option = selectedService(row);
    const hint = row.querySelector('.row-hint');
    const price = row.querySelector('.price-input');
    const priceHint = row.querySelector('.price-hint');

    if (!option || !option.value) {
      hint.textContent = '';
      price.classList.remove('border-warning', 'bg-warning-subtle');
      priceHint.classList.add('d-none');
      return;
    }

    const base = Number(option.dataset.price) || 0;
    const max = option.dataset.max;
    const extra = Number(option.dataset.extra) || 0;
    const unit = option.dataset.unit;
    const needsActual = (max !== undefined && max !== '') || base <= 0;

    price.classList.toggle('border-warning', needsActual);
    price.classList.toggle('bg-warning-subtle', needsActual);
    priceHint.classList.toggle('d-none', !needsActual);

    if (max !== undefined && max !== '') {
      hint.textContent = `Price range ${money(base)} – ${money(Number(max))}. Enter the actual amount charged.`;
    } else if (base <= 0) {
      hint.textContent = 'Price on consultation. Enter the actual amount charged.';
    } else if (unit === 'per_surface' && extra > 0) {
      hint.textContent = `First surface ${money(base)} + ${money(extra)} for each extra surface.`;
    } else if (option.dataset.addon === '1') {
      hint.textContent = 'Add-on item.';
    } else {
      hint.textContent = '';
    }
  }

  function setPriceFromService(row) {
    const option = selectedService(row);
    if (!option || !option.value) return;

    const qty = Math.max(1, parseInt(row.querySelector('.qty-input').value, 10) || 1);
    const base = Number(option.dataset.price) || 0;
    const extra = Number(option.dataset.extra) || 0;
    const unit = option.dataset.unit;

    let unitPrice = base;
    if (unit === 'per_surface' && extra > 0) {
      unitPrice = (base + Math.max(0, qty - 1) * extra) / qty;
    }

    row.querySelector('.price-input').value = round(unitPrice).toFixed(2);
    row.dataset.autoPrice = '1';
    updateHint(row);
  }

  function recalc() {
    nameInputs();

    let subtotal = 0;
    body.querySelectorAll('.item-row').forEach((row) => {
      const qty = Math.max(0, parseFloat(row.querySelector('.qty-input').value) || 0);
      const price = Math.max(0, parseFloat(row.querySelector('.price-input').value) || 0);
      const line = round(qty * price);
      row.querySelector('.line-total').textContent = money(line);
      subtotal += line;
    });

    subtotal = round(subtotal);
    const discountOption = discountSelect.selectedOptions[0];
    const percent = discountOption ? Number(discountOption.dataset.percent) || 0 : 0;
    const discount = round(subtotal * percent / 100);
    const total = round(Math.max(0, subtotal - discount));
    const paid = Math.max(0, parseFloat(amountPaid.value) || 0);
    const balance = round(Math.max(0, total - paid));

    setText('summary-subtotal', money(subtotal));
    setText('summary-discount', '- ' + money(discount));
    setText('summary-total', money(total));
    setText('summary-paid', money(paid));
    setText('summary-balance', money(balance));
    amountPaid.max = total.toFixed(2);
  }

  function bindRow(row) {
    row.dataset.autoPrice = '1';

    row.querySelector('.service-select').addEventListener('change', () => {
      setPriceFromService(row);
      recalc();
    });

    row.querySelector('.qty-input').addEventListener('input', () => {
      if (row.dataset.autoPrice !== '0') setPriceFromService(row);
      recalc();
    });

    row.querySelector('.price-input').addEventListener('input', () => {
      row.dataset.autoPrice = '0';
      recalc();
    });

    row.querySelector('.tooth-input').addEventListener('input', recalc);

    row.querySelector('.remove-item').addEventListener('click', () => {
      row.remove();
      if (!body.querySelector('.item-row')) addRow();
      recalc();
    });
  }

  function addRow() {
    const fragment = template.content.cloneNode(true);
    const row = fragment.querySelector('.item-row');
    bindRow(row);
    body.appendChild(fragment);
    updateHint(row);
    recalc();
    return row;
  }

  body.querySelectorAll('.item-row').forEach((row) => {
    bindRow(row);
    updateHint(row);
  });

  addButton.addEventListener('click', addRow);
  discountSelect.addEventListener('change', recalc);
  amountPaid.addEventListener('input', recalc);

  if (!body.querySelector('.item-row')) addRow();
  recalc();
})();
</script>
@endsection
