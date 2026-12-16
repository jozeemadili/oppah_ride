<!DOCTYPE html>
<html lang="sw">
<head>
<meta charset="utf-8">
<title>Risiti {{ $r['code'] }}</title>
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #13211A; }
  h1 { font-size: 20px; margin: 0; color: #1E7A4C; }
  .muted { color: #6B7280; }
  table { width: 100%; border-collapse: collapse; margin-top: 14px; }
  td { padding: 6px 0; border-bottom: 1px solid #E9EAEE; }
  td.r { text-align: right; }
  .total td { font-size: 16px; font-weight: bold; border-bottom: none; }
</style>
</head>
<body>
  <table style="margin-top:0"><tr>
    <td style="border:none"><img src="{{ public_path('assets/images/logo/oppah.png') }}" style="height:48px" alt=""></td>
    <td class="r" style="border:none"><h1>Risiti / Receipt</h1><span class="muted">{{ $r['code'] }}</span></td>
  </tr></table>

  <p>
    <strong>{{ \Illuminate\Support\Carbon::parse($r['date'])->format('d M Y H:i') }}</strong> &middot; {{ $r['city'] }} &middot; {{ $r['category'] }}<br>
    <span class="muted">Kutoka / From:</span> {{ $r['from'] }}<br>
    @foreach ($r['stops'] as $stop)<span class="muted">Kituo / Stop:</span> {{ $stop }}<br>@endforeach
    <span class="muted">Kwenda / To:</span> {{ $r['to'] }}<br>
    <span class="muted">Dereva / Driver:</span> {{ $r['driver'] }} &middot; {{ $r['plate_no'] }}
  </p>

  @php $b = $r['breakdown']; @endphp
  <table>
    @if ($b)
      <tr><td>Msingi / Base fare</td><td class="r">TZS {{ number_format($b['base']) }}</td></tr>
      <tr><td>Umbali / Distance ({{ $b['km'] }} km)</td><td class="r">TZS {{ number_format($b['distance']) }}</td></tr>
      <tr><td>Muda / Time ({{ $b['minutes'] }} min)</td><td class="r">TZS {{ number_format($b['time']) }}</td></tr>
      @if ($b['minimum_applied'])<tr><td>Bei ya chini kabisa / Minimum fare</td><td class="r">TZS {{ number_format($b['minimum_fare']) }}</td></tr>@endif
      @if ($b['surge'] > 1)<tr><td>Mahitaji makubwa / Surge &times;{{ $b['surge'] }}</td><td class="r">TZS {{ number_format($b['surge_amount']) }}</td></tr>@endif
      @if ($b['rounding'])<tr><td>Kuzungusha / Rounding</td><td class="r">TZS {{ number_format($b['rounding']) }}</td></tr>@endif
    @endif
    <tr class="total"><td>Jumla / Total ({{ $r['payment_method'] === 'cash' ? 'taslimu / cash' : $r['payment_method'] }})</td><td class="r">TZS {{ number_format($r['total']) }}</td></tr>
    @if ($r['previous_fees'] ?? 0)
      <tr><td>Ada ya kughairi ya zamani / Earlier cancellation fee</td><td class="r">TZS {{ number_format($r['previous_fees']) }}</td></tr>
      <tr class="total"><td>Ulicholipa / Paid</td><td class="r">TZS {{ number_format($r['paid']) }}</td></tr>
    @endif
  </table>

  <p class="muted" style="margin-top:30px">{{ config('app.name') }} &middot; oppahride.co.tz &middot; Asante kwa kusafiri nasi / Thank you for riding with us.</p>
</body>
</html>
