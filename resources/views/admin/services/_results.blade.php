<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
  <thead class="table-light"><tr><th>Procedure</th><th>Category</th><th>Price</th><th>Duration</th><th>Specialty</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
  @forelse($services as $service)
    <tr><td><span class="fw-semibold">{{ $service->service_name }}</span>@if($service->is_addon) <span class="badge text-bg-info">Add-on</span>@endif</td><td>{{ $service->category?->category_name ?? '—' }}</td><td>{{ $service->price_label }}</td><td>{{ $service->duration_label }}</td><td>{{ $service->requiredSpecialty?->specialty_name ?? 'Any dentist' }}</td>
      <td><span class="badge text-bg-{{ $service->is_active ? 'success' : 'secondary' }}">{{ $service->is_active ? 'Active' : 'Archived' }}</span></td>
      <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.services.edit', $service) }}">Edit</a>
        @if($service->is_active)
          <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#archive-{{ $service->service_id }}">Archive</button>
          <div class="modal fade" id="archive-{{ $service->service_id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5">Archive procedure?</h2><button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><p>Archive <strong>{{ $service->service_name }}</strong>?</p>@php($count = (int) ($upcomingCounts[$service->service_id] ?? 0))<p class="mb-0">{{ $count }} upcoming {{ \Illuminate\Support\Str::plural('appointment', $count) }} use this procedure. They will NOT be cancelled.</p></div><div class="modal-footer"><button class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep active</button><form method="POST" action="{{ route('admin.services.archive', $service) }}">@csrf<button class="btn btn-danger">Archive procedure</button></form></div></div></div></div>
        @else
          <form class="d-inline" method="POST" action="{{ route('admin.services.restore', $service) }}">@csrf<button class="btn btn-sm btn-outline-success">Restore</button></form>
        @endif
      </td></tr>
  @empty<tr><td colspan="7" class="text-center text-secondary py-4">No procedures match these filters.</td></tr>@endforelse
  </tbody></table></div></div>
<div class="mt-3">{{ $services->links('pagination::bootstrap-5') }}</div>
