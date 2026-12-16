@php
  $map = [
    'requested' => ['secondary', 'Requested'], 'searching' => ['warning', 'Finding driver'],
    'driver_assigned' => ['info', 'Driver coming'], 'driver_arrived' => ['info', 'Driver arrived'],
    'in_progress' => ['primary', 'On the way'], 'completed' => ['success', 'Completed'],
    'cancelled' => ['danger', 'Cancelled'], 'no_driver_found' => ['dark', 'No driver found'],
  ];
  [$colour, $label] = $map[$status] ?? ['secondary', $status];
@endphp
<span class="badge badge-{{ $colour }}">{{ $label }}</span>
