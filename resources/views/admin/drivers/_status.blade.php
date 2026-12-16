@php
  $tone = ['pending' => 'warning', 'incomplete' => 'light', 'approved' => 'success', 'rejected' => 'danger', 'suspended' => 'dark'][$status] ?? 'light';
@endphp
<span class="badge badge-{{ $tone }} {{ $tone === 'light' ? 'text-dark' : '' }}">{{ ucfirst($status) }}</span>
