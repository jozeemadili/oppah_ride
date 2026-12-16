<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DriverProfile;
use App\Models\LedgerEntry;
use App\Services\Ledger;
use App\Services\Phone;
use App\Services\Push\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Cash finance: what each driver owes (commission on cash trips), payments
 * they make, and the odd payout or correction. Every change is a ledger row.
 */
class FinanceController extends Controller
{
    public const TABS = ['owing' => 'Owe Oppah', 'blocked' => 'Blocked (over limit)', 'credit' => 'Oppah owes them', 'all' => 'All drivers'];

    public function balances(Request $request)
    {
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'owing';
        $search = trim((string) $request->query('q'));
        $phone = Phone::searchable($search);
        $limit = Ledger::debtLimit();

        $query = fn () => DriverProfile::query()->whereIn('status', ['approved', 'suspended']);
        $filter = fn ($q, $t) => match ($t) {
            'owing' => $q->where('balance', '<', 0),
            'blocked' => $q->where('balance', '<=', -$limit),
            'credit' => $q->where('balance', '>', 0),
            default => $q,
        };

        $drivers = $filter($query(), $tab)->with(['user', 'currentVehicle'])
            ->when($search !== '', fn ($q) => $q->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$phone}%")))
            ->orderBy('balance', $tab === 'credit' ? 'desc' : 'asc')
            ->paginate(30)->withQueryString();

        return view('admin.finance.balances', [
            'drivers' => $drivers, 'tab' => $tab, 'search' => $search, 'limit' => $limit,
            'counts' => collect(self::TABS)->map(fn ($_, $t) => $filter($query(), $t)->count()),
            'totals' => [
                'owed_to_oppah' => -(int) DriverProfile::where('balance', '<', 0)->sum('balance'),
                'owed_to_drivers' => (int) DriverProfile::where('balance', '>', 0)->sum('balance'),
                'paid_this_month' => (int) LedgerEntry::where('type', 'payment')->where('created_at', '>=', now()->startOfMonth())->sum('amount'),
            ],
        ]);
    }

    public function driver(DriverProfile $driver)
    {
        $driver->load(['user', 'currentVehicle.category']);

        return view('admin.finance.driver', [
            'driver' => $driver,
            'entries' => LedgerEntry::where('user_id', $driver->user_id)->where('account', 'driver')
                ->with(['trip:id,code', 'recorder:id,name'])->latest('id')->paginate(30),
            'limit' => Ledger::debtLimit(),
            'types' => Ledger::DRIVER_TYPES,
            'methods' => Ledger::METHODS,
        ]);
    }

    /** The driver paid Oppah (cash at the office, or mobile money to the company number). */
    public function payment(Request $request, DriverProfile $driver, Ledger $ledger, Notifier $push)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:100', 'max:10000000'],
            'method' => ['required', Rule::in(array_keys(Ledger::METHODS))],
            'reference' => [Rule::requiredIf($request->input('method') !== 'cash_office'), 'nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:250'],
        ]);
        $reference = isset($data['reference']) ? strtoupper(trim($data['reference'])) : null;
        if ($reference && LedgerEntry::where('type', 'payment')->where('method', $data['method'])->where('reference', $reference)->exists()) {
            throw ValidationException::withMessages(['reference' => 'This reference is already recorded. Check that the payment is not entered twice.']);
        }

        $wasBlocked = Ledger::blocked($driver);
        $ledger->driver($driver, 'payment', (int) $data['amount'], [
            'method' => $data['method'], 'reference' => $reference, 'note' => $data['note'] ?? null, 'by' => $request->user(),
        ]);

        $amount = number_format($data['amount']);
        $left = $driver->balance < 0 ? number_format(-$driver->balance) : '0';
        $push->send($driver->user, 'driver',
            ['en' => 'Payment received', 'sw' => 'Malipo yamepokelewa'],
            $wasBlocked && ! Ledger::blocked($driver)
                ? ['en' => "Thank you, TZS {$amount} received. You can get trips again.", 'sw' => "Asante, TZS {$amount} imepokelewa. Unaweza kupata safari tena."]
                : ['en' => "Thank you, TZS {$amount} received. Still owed: TZS {$left}.", 'sw' => "Asante, TZS {$amount} imepokelewa. Deni lililobaki: TZS {$left}."],
            ['type' => 'debt']);

        return back()->with('success', "Payment of TZS {$amount} recorded.");
    }

    /** Oppah pays out what it owes the driver (cancellation fees earned). */
    public function payout(Request $request, DriverProfile $driver, Ledger $ledger)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:100', 'max:'.max(100, $driver->balance)],
            'method' => ['required', Rule::in(array_keys(Ledger::METHODS))],
            'reference' => ['nullable', 'string', 'max:60'],
        ]);
        if ($driver->balance < $data['amount']) {
            throw ValidationException::withMessages(['amount' => 'Oppah owes this driver less than that.']);
        }
        $ledger->driver($driver, 'payout', -(int) $data['amount'], ['method' => $data['method'], 'reference' => $data['reference'] ?? null, 'by' => $request->user()]);

        return back()->with('success', 'Payout of TZS '.number_format($data['amount']).' recorded.');
    }

    /** A correction, with the reason kept (super admin only). */
    public function adjustment(Request $request, DriverProfile $driver, Ledger $ledger)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'not_in:0', 'between:-10000000,10000000'],
            'note' => ['required', 'string', 'min:5', 'max:250'],
        ]);
        $ledger->driver($driver, 'adjustment', (int) $data['amount'], ['note' => $data['note'], 'by' => $request->user()]);

        return back()->with('success', 'Adjustment recorded.');
    }

    /** All payments received, for checking against the bank / mobile money statements. */
    public function payments(Request $request)
    {
        [$from, $to] = $this->range($request);
        $rows = LedgerEntry::where('type', 'payment')->whereBetween('created_at', [$from, $to])
            ->with(['user', 'recorder:id,name'])->latest('id');

        if ($request->query('export') === 'csv') {
            return $this->csv("payments-{$from->toDateString()}-{$to->toDateString()}.csv",
                ['Date', 'Driver', 'Phone', 'Method', 'Reference', 'Amount (TZS)', 'Recorded by', 'Note'],
                $rows->get()->map(fn ($e) => [$e->created_at->format('Y-m-d H:i'), $e->user->name, $e->user->phone,
                    Ledger::METHODS[$e->method] ?? $e->method, $e->reference, $e->amount, $e->recorder?->name, $e->note]));
        }

        return view('admin.finance.payments', [
            'payments' => $rows->paginate(50)->withQueryString(),
            'from' => $from, 'to' => $to,
            'byMethod' => LedgerEntry::where('type', 'payment')->whereBetween('created_at', [$from, $to])
                ->selectRaw('method, count(*) as n, sum(amount) as total')->groupBy('method')->get(),
        ]);
    }

    /** @return array{Carbon, Carbon} */
    public static function range(Request $request): array
    {
        $from = rescue(fn () => Carbon::parse($request->query('from')), null, false) ?? now()->startOfMonth();
        $to = rescue(fn () => Carbon::parse($request->query('to')), null, false) ?? now();

        return [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
    }

    /** Spreadsheet download (opens in Excel). */
    public static function csv(string $name, array $header, iterable $rows)
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads Swahili names correctly
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, (array) $row));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
