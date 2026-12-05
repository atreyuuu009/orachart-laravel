@extends('layouts.app')
@section('title', 'Procedures')
@section('page_title', 'Procedures')
@section('page_subtitle', 'Manage the clinic procedure list and booking settings.')
@section('page_actions')
  <a href="{{ route('admin.services.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add procedure</a>
@endsection
@section('content')
<form id="serviceFilters" method="GET" action="{{ route('admin.services') }}" class="card card-body mb-3">
  <div class="row g-2 align-items-center">
    <div class="col-md-5"><input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search procedure name" aria-label="Search procedure name"></div>
    <div class="col-md-3"><select name="category" class="form-select"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category->category_id }}" @selected(request('category') == $category->category_id)>{{ $category->category_name }}</option>@endforeach</select></div>
    <div class="col-md-2 form-check ms-2"><input class="form-check-input" type="checkbox" name="archived" value="1" id="showArchived" @checked(request()->boolean('archived'))><label class="form-check-label" for="showArchived">Show archived</label></div>
    <div class="col-auto"><button class="btn btn-outline-primary">Filter</button><a class="btn btn-outline-secondary" href="{{ route('admin.services') }}">Clear</a></div>
  </div>
</form>
<div id="servicesResults" aria-live="polite">@include('admin.services._results')</div>
@endsection
@push('scripts')
<script>
(() => {
  const form = document.getElementById('serviceFilters');
  const results = document.getElementById('servicesResults');
  if (!form || !results) return;

  let timer;
  let controller;
  const load = async (url = null) => {
    controller?.abort();
    controller = new AbortController();
    const target = url || `${form.action}?${new URLSearchParams(new FormData(form)).toString()}`;
    try {
      const response = await fetch(target, {headers: {'X-Requested-With': 'XMLHttpRequest'}, signal: controller.signal});
      if (!response.ok) return;
      results.innerHTML = await response.text();
      history.replaceState({}, '', target);
    } catch (error) {
      if (error.name !== 'AbortError') console.error('Could not refresh procedures.', error);
    }
  };

  form.addEventListener('submit', event => { event.preventDefault(); clearTimeout(timer); load(); });
  form.elements.search.addEventListener('input', () => {
    clearTimeout(timer);
    timer = setTimeout(() => load(), 250);
  });
  form.elements.category.addEventListener('change', () => load());
  form.elements.archived.addEventListener('change', () => load());
  results.addEventListener('click', event => {
    const link = event.target.closest('.pagination a');
    if (!link) return;
    event.preventDefault();
    load(link.href);
  });
})();
</script>
@endpush
