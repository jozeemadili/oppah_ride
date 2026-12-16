{{-- Balance in colour: red = owes Oppah, green = Oppah owes them. --}}
@if ($value < 0)
  <span class="text-danger fw-bold">&minus;{{ number_format(-$value) }}</span>
@elseif ($value > 0)
  <span class="text-success fw-bold">+{{ number_format($value) }}</span>
@else
  <span class="text-muted">0</span>
@endif
