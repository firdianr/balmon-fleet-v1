<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreVehicleRequest;
use App\Http\Requests\UpdateVehicleRequest;
use App\Models\Booking;
use App\Models\Vehicle;
use App\Services\WhatsAppService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class VehicleController extends Controller
{
    public function index()
    {
        $vehicles = Vehicle::orderBy('code', 'asc')->get();

        return view('vehicles.index', compact('vehicles'));
    }

    public function adminIndex()
    {
        $vehicles = Vehicle::orderBy('code', 'asc')->get();

        return view('admin.vehicles.index', compact('vehicles'));
    }

    public function create()
    {
        return view('admin.vehicles.create');
    }

    public function store(StoreVehicleRequest $request)
    {
        // Mengambil data yang sudah lolos validasi dari StoreVehicleRequest
        $validated = $request->validated();
        unset($validated['photo'], $validated['remove_photo']);

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath          = $request->file('photo')->store('vehicles', 'public');
            $validated['photo'] = $photoPath;
        }

        try {
            Vehicle::create($validated);
        } catch (Throwable $e) {
            if ($photoPath && Storage::disk('public')->exists($photoPath)) {
                Storage::disk('public')->delete($photoPath);
            }
            throw $e;
        }

        return redirect()->route('admin_app.vehicles.index')
            ->with('success', 'Armada kendaraan baru berhasil ditambahkan.');
    }

    public function edit(Vehicle $vehicle)
    {
        return view('admin.vehicles.edit', compact('vehicle'));
    }

    public function update(UpdateVehicleRequest $request, Vehicle $vehicle)
    {
        $validated = $request->validated();
        unset($validated['photo'], $validated['remove_photo']);

        $oldStatus            = $vehicle->status;
        $oldPhoto             = $vehicle->photo;
        $newPhoto             = null;
        $shouldDeleteOldPhoto = false;

        if ($request->hasFile('photo')) {
            $newPhoto             = $request->file('photo')->store('vehicles', 'public');
            $validated['photo']   = $newPhoto;
            $shouldDeleteOldPhoto = (bool) $oldPhoto;
        } elseif ($request->boolean('remove_photo') && $oldPhoto) {
            $validated['photo']   = null;
            $shouldDeleteOldPhoto = true;
        }

        // Simpan ke DB terlebih dahulu sebelum menghapus foto lama / mengirim WA
        try {
            $vehicle->update($validated);
        } catch (Throwable $e) {
            if ($newPhoto && Storage::disk('public')->exists($newPhoto)) {
                Storage::disk('public')->delete($newPhoto);
            }
            throw $e;
        }

        if ($shouldDeleteOldPhoto && $oldPhoto && Storage::disk('public')->exists($oldPhoto)) {
            Storage::disk('public')->delete($oldPhoto);
        }

        // Kirim notifikasi WA SETELAH data kendaraan berhasil diperbarui
        if ($oldStatus !== 'maintenance' && $vehicle->status === 'maintenance') {
            $affectedBookings = Booking::with(['user', 'driver'])
                ->where('vehicle_id', $vehicle->id)
                ->whereIn('status', ['waiting', 'approved', 'trip_started', 'on_trip', 'trip_completed'])
                ->where('end_date', '>=', now())
                ->get();

            foreach ($affectedBookings as $booking) {
                $phones = array_values(array_filter(array_unique([
                    $booking->user?->phone,
                    $booking->driver?->phone,
                ])));

                if (empty($phones)) {
                    continue;
                }

                $message = "⚠️ *PEMBERITAHUAN PERAWATAN ARMADA*\n\n"
                    . "Kendaraan *{$vehicle->brand} {$vehicle->model} ({$vehicle->plate_number})* "
                    . "baru saja diubah ke status *MAINTENANCE*.\n"
                    . "Terkait permohonan: *{$booking->letter_number}*\n"
                    . "Mohon koordinasi dengan Admin Lapangan untuk penjadwalan ulang/penggantian unit.";

                try {
                    WhatsAppService::sendBulkMessage($phones, $message);
                } catch (Throwable $e) {
                    Log::warning('Gagal mengirim WA pemberitahuan maintenance kendaraan.', [
                        'vehicle_id' => $vehicle->id,
                        'booking_id' => $booking->id,
                        'error'      => $e->getMessage(),
                    ]);
                }
            }
        }

        return redirect()
            ->route('admin_app.vehicles.index')
            ->with('success', 'Data armada kendaraan berhasil diperbarui.');
    }

    public function destroy(Vehicle $vehicle)
    {
        $photoPath   = $vehicle->photo;
        $plateNumber = $vehicle->plate_number;

        $vehicle->delete();

        if ($photoPath && Storage::disk('public')->exists($photoPath)) {
            Storage::disk('public')->delete($photoPath);
        }

        return redirect()->route('admin_app.vehicles.index')
            ->with('success', 'Armada kendaraan ' . $plateNumber . ' berhasil dihapus.');
    }
}