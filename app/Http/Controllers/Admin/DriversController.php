<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DriverDocument;
use App\Models\DriverProfile;
use App\Services\DriverReview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Driver applications and drivers: review documents, approve, reject, suspend. */
class DriversController extends Controller
{
    public const STATUSES = ['pending', 'incomplete', 'approved', 'rejected', 'suspended'];

    public function index(Request $request)
    {
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : 'pending';
        $search = trim((string) $request->query('q'));
        $phone = \App\Services\Phone::searchable($search);

        $drivers = DriverProfile::with(['user', 'currentVehicle.category', 'zone'])
            ->where('status', $status)
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$phone}%"))
                ->orWhereHas('vehicles', fn ($v) => $v->where('plate_no', 'like', "%{$search}%"))))
            ->orderBy($status === 'pending' ? 'updated_at' : 'id', $status === 'pending' ? 'asc' : 'desc')
            ->paginate(25)->withQueryString();

        $counts = DriverProfile::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.drivers.index', compact('drivers', 'status', 'counts', 'search'));
    }

    public function show(DriverProfile $driver)
    {
        $driver->load(['user', 'zone', 'currentVehicle.category', 'documents']);

        return view('admin.drivers.show', [
            'driver' => $driver,
            'documentTypes' => config('ride.driver_documents'),
            'documents' => $driver->documents->keyBy('type'),
        ]);
    }

    public function approve(Request $request, DriverProfile $driver, DriverReview $review)
    {
        abort_unless($driver->status === 'pending', 422, 'Only applications waiting for review can be approved.');
        $review->approve($driver, $request->user());

        return redirect()->route('admin.drivers.show', $driver)->with('success', 'Driver approved. They have been told by SMS and push.');
    }

    public function reject(Request $request, DriverProfile $driver, DriverReview $review)
    {
        abort_unless($driver->status === 'pending', 422, 'Only applications waiting for review can be rejected.');
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
            'notes' => ['array'],
            'notes.*' => ['nullable', 'string', 'max:255'],
        ]);
        $review->reject($driver, $request->user(), $data['reason'], array_filter($data['notes'] ?? []));

        return redirect()->route('admin.drivers.show', $driver)->with('success', 'Application sent back to the driver for changes.');
    }

    public function suspend(Request $request, DriverProfile $driver, DriverReview $review)
    {
        abort_unless($driver->status === 'approved', 422);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $review->suspend($driver, $data['reason']);

        return redirect()->route('admin.drivers.show', $driver)->with('success', 'Driver suspended.');
    }

    public function reinstate(DriverProfile $driver)
    {
        abort_unless($driver->status === 'suspended', 422);
        $driver->update(['status' => 'approved', 'rejection_reason' => null]);

        return redirect()->route('admin.drivers.show', $driver)->with('success', 'Driver can work again.');
    }

    /** Document files live on the private disk: only signed-in admins can open them. */
    public function document(DriverDocument $document)
    {
        abort_unless(Storage::disk('local')->exists($document->file_path), 404);

        return Storage::disk('local')->response($document->file_path);
    }
}
