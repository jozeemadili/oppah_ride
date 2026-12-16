<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DriverDocument;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\Zone;
use App\Services\AppProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Driver sign-up in the driver app: personal details, vehicle, documents,
 * then send for review. Changes are allowed only before review (or after a
 * rejection); an admin approves in the portal.
 */
class DriverOnboardingController extends Controller
{
    /** Everything the sign-up screens need in one call. */
    public function show(Request $request)
    {
        return [
            'zones' => Zone::where('active', true)->orderBy('name')->get(['id', 'name']),
            'vehicle_categories' => VehicleCategory::where('active', true)->orderBy('sort')->get(['id', 'code', 'name', 'seats']),
            'driver' => AppProfile::driver($request->user()),
        ];
    }

    public function details(Request $request)
    {
        $driver = $this->editableDriver($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:100'],
            'licence_no' => ['required', 'string', 'max:30'],
            'nida_no' => ['required', 'string', 'max:30'],
            'zone_id' => ['required', Rule::exists('zones', 'id')->where('active', true)],
        ]);

        $request->user()->update(['name' => $data['name']]);
        $driver->update(collect($data)->except('name')->all());

        return ['driver' => AppProfile::driver($request->user())];
    }

    public function vehicle(Request $request)
    {
        $driver = $this->editableDriver($request);
        $current = $driver->currentVehicle;
        $request->merge(['plate_no' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('plate_no')))]);
        $data = $request->validate([
            'vehicle_category_id' => ['required', Rule::exists('vehicle_categories', 'id')->where('active', true)],
            'plate_no' => ['required', 'string', 'max:15', Rule::unique('vehicles', 'plate_no')->ignore($current?->id)],
            'make' => ['required', 'string', 'max:40'],
            'model' => ['required', 'string', 'max:40'],
            'colour' => ['required', 'string', 'max:30'],
            'year' => ['nullable', 'integer', 'min:1990', 'max:'.(now()->year + 1)],
            'latra_no' => ['nullable', 'string', 'max:40'],
        ]);

        $current
            ? $current->update($data + ['status' => 'pending'])
            : Vehicle::create($data + ['driver_profile_id' => $driver->id, 'is_current' => true]);

        return ['driver' => AppProfile::driver($request->user())];
    }

    public function document(Request $request)
    {
        $driver = $this->editableDriver($request);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(config('ride.driver_documents')))],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'expires_on' => ['nullable', 'date', 'after:today'],
        ]);

        // Private disk: only admins see the files, through the portal.
        $path = $request->file('file')->store("drivers/{$driver->id}", 'local');

        DB::transaction(function () use ($driver, $data, $path) {
            $old = DriverDocument::where('driver_profile_id', $driver->id)->where('type', $data['type'])->first();
            if ($old) {
                Storage::disk('local')->delete($old->file_path);
                $old->delete();
            }
            DriverDocument::create([
                'driver_profile_id' => $driver->id,
                'type' => $data['type'],
                'file_path' => $path,
                'expires_on' => $data['expires_on'] ?? null,
            ]);
        });

        return ['driver' => AppProfile::driver($request->user())];
    }

    /** Send the finished application for review. */
    public function submit(Request $request)
    {
        $driver = $this->editableDriver($request);
        $state = AppProfile::driver($request->user());
        if (! $state['can_submit']) {
            throw ValidationException::withMessages([
                'driver' => 'Fill in your details, vehicle and all required documents first. / Jaza taarifa zako, chombo na nyaraka zote zinazohitajika kwanza.',
            ]);
        }

        $driver->update(['status' => 'pending', 'rejection_reason' => null]);
        $driver->documents()->where('status', 'rejected')->update(['status' => 'pending']);

        return ['driver' => AppProfile::driver($request->user())];
    }

    private function editableDriver(Request $request)
    {
        $driver = $request->user()->driverProfile;
        if (! $driver || ! in_array($driver->status, ['incomplete', 'rejected'], true)) {
            throw ValidationException::withMessages([
                'driver' => 'Your application is already sent and cannot be changed now. / Maombi yako yameshatumwa, huwezi kuyabadilisha sasa.',
            ]);
        }

        return $driver;
    }
}
