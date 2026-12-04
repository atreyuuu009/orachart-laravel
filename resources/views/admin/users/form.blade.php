@extends('layouts.app')
@section('title',$editing?'Edit User':'Add Staff User')
@section('page_title',$editing?'Edit User':'Add Staff User')
@section('page_subtitle','Account details only. Passwords are set by the user from an e-mail link.')
@section('page_actions')
  <a class="btn btn-outline-secondary bg-white" href="{{ route('admin.users') }}"><i class="bi bi-arrow-left me-1"></i>Back to Users</a>
@endsection
@section('content')
<form class="card" method="POST" action="{{ $editing?route('admin.users.update',$user):route('admin.users.store') }}">@csrf @if($editing)@method('PUT')@endif<div class="card-body"><div class="row g-3">
@foreach(['first_name'=>'First name','last_name'=>'Last name','email'=>'E-mail','contact_number'=>'Contact number'] as $field=>$label)<div class="col-md-6"><label class="form-label">{{ $label }}</label><input class="form-control" name="{{ $field }}" value="{{ old($field,$user->$field) }}" @if($field!=='contact_number') required @endif></div>@endforeach
<div class="col-md-6"><label class="form-label">Role</label><select class="form-select" name="role_id" id="roleSelect" required>@foreach($roles as $role)<option value="{{ $role->role_id }}" data-role="{{ $role->role_name }}" @selected(old('role_id',$user->role_id)==$role->role_id)>{{ $role->role_name }}</option>@endforeach</select></div>
<div id="dentistFields" class="row g-3 mt-1"><div class="col-md-6"><label class="form-label">License number</label><input class="form-control" name="license_number" value="{{ old('license_number',$user->dentist?->license_number) }}"></div><div class="col-md-6"><label class="form-label">Specialties</label><select class="form-select" name="specialties[]" multiple>@foreach($specialties as $s)<option value="{{ $s->specialty_id }}" @selected(in_array($s->specialty_id,old('specialties',$user->dentist?->specialties->pluck('specialty_id')->all()??[])))>{{ $s->specialty_name }}</option>@endforeach</select></div></div></div><div class="text-danger mt-3">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div></div><div class="card-footer d-flex gap-2"><button class="btn btn-primary">{{ $editing?'Save changes':'Create and send setup link' }}</button><a class="btn btn-outline-secondary" href="{{ route('admin.users') }}">Cancel</a></div></form>
<script>const roleSelect=document.getElementById('roleSelect'),dentistFields=document.getElementById('dentistFields');function toggleDentist(){dentistFields.hidden=roleSelect.selectedOptions[0].dataset.role!=='dentist'}roleSelect.addEventListener('change',toggleDentist);toggleDentist();</script>
@endsection
