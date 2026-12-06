@extends('layouts.app')
@section('title', $service->exists ? 'Edit procedure' : 'Add procedure')
@section('page_title', $service->exists ? 'Edit procedure' : 'Add procedure')
@section('page_subtitle', 'Set the procedure details, price, and booking duration.')
@section('content')
<form method="POST" action="{{ $service->exists ? route('admin.services.update', $service) : route('admin.services.store') }}" class="card">
  @csrf @if($service->exists) @method('PUT') @endif
  <div class="card-body"><div class="row g-3">
    <div class="col-md-8"><label class="form-label" for="service_name">Procedure name *</label><input id="service_name" name="service_name" required maxlength="150" class="form-control" value="{{ old('service_name', $service->service_name) }}"></div>
    <div class="col-md-4"><label class="form-label" for="category_id">Category *</label><select id="category_id" name="category_id" required class="form-select"><option value="">Choose category</option>@foreach($categories as $category)<option value="{{ $category->category_id }}" @selected(old('category_id', $service->category_id) == $category->category_id)>{{ $category->category_name }}</option>@endforeach</select></div>
    <div class="col-12"><label class="form-label" for="description">Description</label><textarea id="description" name="description" rows="2" class="form-control">{{ old('description', $service->description) }}</textarea></div>
    <div class="col-md-4"><label class="form-label" for="pricing_unit">Pricing unit *</label><select id="pricing_unit" name="pricing_unit" class="form-select" required>@foreach($units as $unit)<option value="{{ $unit }}" @selected(old('pricing_unit', $service->pricing_unit) === $unit)>{{ str_replace('_', ' ', ucfirst($unit)) }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label" for="price_min_amount">Minimum price *</label><input id="price_min_amount" name="price_min_amount" type="number" min="0" step="0.01" required class="form-control" value="{{ old('price_min_amount', $service->price_min_amount) }}"></div>
    <div class="col-md-4"><label class="form-label" for="price_max_amount">Maximum price</label><input id="price_max_amount" name="price_max_amount" type="number" min="0" step="0.01" class="form-control" value="{{ old('price_max_amount', $service->price_max_amount) }}"></div>
    <div class="col-md-4"><label class="form-label" for="original_price_amount">Original / promo price</label><input id="original_price_amount" name="original_price_amount" type="number" min="0" step="0.01" class="form-control" value="{{ old('original_price_amount', $service->original_price_amount) }}"></div>
    <div class="col-md-4"><label class="form-label" for="additional_unit_price_amount">Additional unit price</label><input id="additional_unit_price_amount" name="additional_unit_price_amount" type="number" min="0" step="0.01" class="form-control" value="{{ old('additional_unit_price_amount', $service->additional_unit_price_amount) }}"></div>
    <div class="col-md-4"><label class="form-label" for="duration_minutes">Duration (minutes) *</label><input id="duration_minutes" name="duration_minutes" type="number" min="0" max="480" step="1" required class="form-control" value="{{ old('duration_minutes', $service->duration_minutes) }}"><div class="form-text">Time the dentist is blocked, in minutes. Buffer after treatment is added automatically. Bookable procedures must use a multiple of {{ $slotInterval }} minutes.</div></div>
    <div class="col-md-6"><label class="form-label" for="required_specialty_id">Required specialty</label><select id="required_specialty_id" name="required_specialty_id" class="form-select"><option value="">Any dentist</option>@foreach($specialties as $specialty)<option value="{{ $specialty->specialty_id }}" @selected(old('required_specialty_id', $service->required_specialty_id) == $specialty->specialty_id)>{{ $specialty->specialty_name }}</option>@endforeach</select></div>
    <div class="col-md-6 d-flex flex-wrap gap-4 align-items-end pb-2">
      @foreach(['is_multi_visit' => 'Multi-visit', 'is_bookable' => 'Bookable', 'is_addon' => 'Add-on'] as $key => $label)<div class="form-check"><input class="form-check-input" type="checkbox" name="{{ $key }}" id="{{ $key }}" value="1" @checked(old($key, $service->$key))><label class="form-check-label" for="{{ $key }}">{{ $label }}</label></div>@endforeach
    </div>
    <div id="packageFields" class="col-12 row g-3 mx-0"><div class="col-md-4"><label class="form-label" for="downpayment_amount">Package downpayment *</label><input id="downpayment_amount" name="downpayment_amount" type="number" min="0" step="0.01" class="form-control" value="{{ old('downpayment_amount', $service->packageTerm?->downpayment_amount) }}"></div><div class="col-md-4"><label class="form-label" for="monthly_adjustment_amount">Monthly adjustment *</label><input id="monthly_adjustment_amount" name="monthly_adjustment_amount" type="number" min="0" step="0.01" class="form-control" value="{{ old('monthly_adjustment_amount', $service->packageTerm?->monthly_adjustment_amount) }}"></div><div class="col-md-4"><label class="form-label" for="terms_note">Terms note</label><input id="terms_note" name="terms_note" maxlength="500" class="form-control" value="{{ old('terms_note', $service->packageTerm?->terms_note) }}"></div><div class="col-12"><label class="form-label" for="inclusions">Inclusions (one per line)</label><textarea id="inclusions" name="inclusions" rows="3" class="form-control">{{ old('inclusions', implode("\n", $service->packageTerm?->inclusions ?? [])) }}</textarea></div></div>
  </div></div>
  <div class="card-footer d-flex justify-content-between"><a href="{{ route('admin.services') }}" class="btn btn-outline-secondary">Cancel</a><button class="btn btn-primary">{{ $service->exists ? 'Save changes' : 'Add procedure' }}</button></div>
</form>
@endsection
@push('scripts')
<script>
(() => {
  const unit = document.getElementById('pricing_unit');
  const packageFields = document.getElementById('packageFields');
  const downpayment = document.getElementById('downpayment_amount');
  const monthlyAdjustment = document.getElementById('monthly_adjustment_amount');
  const bookable = document.getElementById('is_bookable');
  const addon = document.getElementById('is_addon');

  function togglePackageFields() {
    const isPackage = unit.value === 'package';
    packageFields.classList.toggle('d-none', !isPackage);
    downpayment.required = isPackage;
    monthlyAdjustment.required = isPackage;
  }

  function syncBookingFlags(changed) {
    if (changed === 'bookable' && bookable.checked) addon.checked = false;
    if (changed === 'addon' && addon.checked) bookable.checked = false;
    addon.disabled = bookable.checked;
    bookable.disabled = addon.checked;
  }

  unit.addEventListener('change', togglePackageFields);
  bookable.addEventListener('change', () => syncBookingFlags('bookable'));
  addon.addEventListener('change', () => syncBookingFlags('addon'));
  togglePackageFields();
  syncBookingFlags();
})();
</script>
@endpush
