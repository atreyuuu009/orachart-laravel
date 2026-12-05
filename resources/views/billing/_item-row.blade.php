@php
  $item = $item ?? [];
  $selectedId = old('service_id', $item['service_id'] ?? null);
  $quantity = old('quantity', $item['quantity'] ?? 1);
  $unitPrice = old('unit_price_amount', $item['unit_price_amount'] ?? 0);
  $tooth = old('tooth_number', $item['tooth_number'] ?? null);
  $needsActual = (bool) ($item['needs_actual_price'] ?? false);
@endphp
<tr class="item-row" data-auto-price="1">
  <td>
    <select class="form-select service-select" required>
      <option value="">Choose service</option>
      @foreach ($services as $service)
        <option value="{{ $service['id'] }}"
          data-price="{{ $service['price'] }}"
          data-max="{{ $service['max'] !== null ? $service['max'] : '' }}"
          data-extra="{{ $service['extra'] }}"
          data-unit="{{ $service['unit'] }}"
          data-addon="{{ $service['is_addon'] ? '1' : '0' }}"
          @selected((string) $selectedId === (string) $service['id'])>{{ $service['name'] }}</option>
      @endforeach
    </select>
    <div class="small text-secondary mt-1 row-hint"></div>
  </td>
  <td>
    <input type="number" class="form-control tooth-input" min="1" max="85" step="1" value="{{ $tooth }}" placeholder="—">
  </td>
  <td>
    <input type="number" class="form-control qty-input" min="1" step="1" value="{{ $quantity }}" required>
  </td>
  <td>
    <div class="input-group input-group-sm">
      <span class="input-group-text">₱</span>
      <input type="number" class="form-control price-input {{ $needsActual ? 'border-warning bg-warning-subtle' : '' }}" min="0" step="0.01" value="{{ number_format((float) $unitPrice, 2, '.', '') }}" required>
    </div>
    <div class="small text-warning-emphasis mt-1 price-hint {{ $needsActual ? '' : 'd-none' }}">Enter the actual amount charged.</div>
  </td>
  <td class="text-end fw-semibold text-nowrap line-total">₱0.00</td>
  <td class="text-end">
    <button type="button" class="btn btn-sm btn-outline-danger remove-item" aria-label="Remove item">&times;</button>
  </td>
</tr>
