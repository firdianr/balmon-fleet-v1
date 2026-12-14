<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\DraftBooking;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SearchController extends Controller
{
    public function bookings(Request $request)
    {
        $q = $request->get('q', '');
        $sort = $request->get('sort', 'upcoming'); // Default: Jadwal Terdekat

        $query = Booking::with(['user', 'vehicle', 'log'])
            ->where(function ($query) use ($q) {
                $query->where('letter_number', 'LIKE', "%{$q}%")
                    ->orWhere('destination', 'LIKE', "%{$q}%")
                    ->orWhere('purpose', 'LIKE', "%{$q}%")
                    ->orWhereHas('user', function ($u) use ($q) {
                        $u->where('name', 'LIKE', "%{$q}%")
                            ->orWhere('nip', 'LIKE', "%{$q}%");
                    })
                    ->orWhereHas('vehicle', function ($v) use ($q) {
                        $v->where('brand', 'LIKE', "%{$q}%")
                            ->orWhere('model', 'LIKE', "%{$q}%")
                            ->orWhere('plate_number', 'LIKE', "%{$q}%");
                    });
            });

        // Logika Sort
        switch ($sort) {
            case 'created_latest':
                $query->latest(); // Terbaru dibuat
                break;
            case 'start_desc':
                $query->orderBy('start_date', 'desc'); // Tanggal jalan terjauh
                break;
            case 'upcoming':
            default:
                $query->orderBy('start_date', 'asc'); // Tanggal jalan terdekat
                break;
        }

        $bookings = $query->paginate(10);

        // Format tanggal dan sertakan KM Terakhir Mobil untuk Modal Check-Out
        $bookings->getCollection()->transform(function ($booking) {
            $booking->formatted_start_date = $booking->start_date ? $booking->start_date->format('d M Y H:i') : '-';
            $booking->formatted_end_date = $booking->end_date ? $booking->end_date->format('d M Y H:i') : '-';

            // Ambil KM terakhir kendaraan jika kendaraan tersedia
            if ($booking->vehicle) {
                $lastLog = VehicleLog::where('vehicle_id', $booking->vehicle_id)->latest()->first();
                $booking->vehicle->last_km = $lastLog ? ($lastLog->end_km ?? $lastLog->start_km) : 0;
            }

            return $booking;
        });

        return response()->json($bookings);
    }

    // Search Draft Bookings (Layer 1)
    public function draftBookings(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $q = trim((string) $request->get('q', ''));
        $status = (string) $request->get('status', 'all');

        $baseQuery = DraftBooking::query()
            ->when(!in_array($user->role, ['admin_app', 'admin_lap', 'approver']), function ($query) use ($user) {
                $query->where(function ($sub) use ($user) {
                    $sub->where('user_id', $user->id)
                        ->orWhere('driver_id', $user->id);
                });
            })
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('drivetrain', 'LIKE', "%{$q}%")
                        ->orWhere('admin_note', 'LIKE', "%{$q}%")
                        ->orWhereHas('user', function ($u) use ($q) {
                            $u->where('name', 'LIKE', "%{$q}%")
                              ->orWhere('nip', 'LIKE', "%{$q}%");
                        })
                        ->orWhereHas('driver', function ($d) use ($q) {
                            $d->where('name', 'LIKE', "%{$q}%");
                        })
                        ->orWhereHas('vehicle', function ($v) use ($q) {
                            $v->where('brand', 'LIKE', "%{$q}%")
                              ->orWhere('model', 'LIKE', "%{$q}%")
                              ->orWhere('plate_number', 'LIKE', "%{$q}%");
                        });
                });
            });

        $statusCounts = [
            'all'       => (clone $baseQuery)->count(),
            'draft'     => (clone $baseQuery)->where('status', 'draft')->count(),
            'approved'  => (clone $baseQuery)->where('status', 'approved')->count(),
            'converted' => (clone $baseQuery)->where('status', 'converted')->count(),
            'rejected'  => (clone $baseQuery)->where('status', 'rejected')->count(),
        ];

        $drafts = (clone $baseQuery)
            ->with(['user', 'vehicle', 'driver', 'reviewer', 'booking'])
            ->when(in_array($status, ['draft', 'approved', 'converted', 'rejected']), function ($query) use ($status) {
                $query->where('status', $status);
            })
            ->latest()
            ->paginate(10);

        $response = $drafts->toArray();
        $response['status_counts'] = $statusCounts;

        return response()->json($response);
    }

    // Search Vehicles
    public function vehicles(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        $vehicles = Vehicle::where(function ($query) use ($q) {
                $query->where('brand', 'LIKE', "%{$q}%")
                    ->orWhere('model', 'LIKE', "%{$q}%")
                    ->orWhere('plate_number', 'LIKE', "%{$q}%")
                    ->orWhere('fuel_type', 'LIKE', "%{$q}%")
                    ->orWhere('status', 'LIKE', "%{$q}%");
            })
            ->latest()
            ->paginate(10);

        return response()->json($vehicles);
    }

    // Search Users
    public function users(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $role = (string) $request->get('role', 'all');
        $sort = (string) $request->get('sort', 'name_asc'); // Default A-Z

        $allowedRoles = ['admin_app', 'admin_lap', 'approver', 'driver', 'pegawai'];

        // Query dasar dengan filter kata kunci (dipakai juga untuk menghitung jumlah per tab role)
        $baseQuery = User::query()
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('name', 'LIKE', "%{$q}%")
                        ->orWhere('nip', 'LIKE', "%{$q}%")
                        ->orWhere('email', 'LIKE', "%{$q}%")
                        ->orWhere('role', 'LIKE', "%{$q}%")
                        ->orWhere('pangkat', 'LIKE', "%{$q}%")
                        ->orWhere('jabatan', 'LIKE', "%{$q}%")
                        ->orWhere('department', 'LIKE', "%{$q}%");
                });
            });

        $countsByRole = (clone $baseQuery)
            ->selectRaw('role, COUNT(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

        $roleCounts = [
            'all'       => (int) $countsByRole->sum(),
            'admin_app' => (int) ($countsByRole['admin_app'] ?? 0),
            'admin_lap' => (int) ($countsByRole['admin_lap'] ?? 0),
            'approver'  => (int) ($countsByRole['approver'] ?? 0),
            'driver'    => (int) ($countsByRole['driver'] ?? 0),
            'pegawai'   => (int) ($countsByRole['pegawai'] ?? 0),
        ];

        $query = (clone $baseQuery)
            ->when(in_array($role, $allowedRoles, true), function ($query) use ($role) {
                $query->where('role', $role);
            });

        // Menerapkan logika pengurutan
        switch ($sort) {
            case 'name_desc':
                $query->orderBy('name', 'desc');
                break;
            case 'nip_asc':
                $query->orderBy('nip', 'asc');
                break;
            case 'latest':
                $query->latest();
                break;
            case 'oldest':
                $query->oldest();
                break;
            case 'name_asc':
            default:
                $query->orderBy('name', 'asc');
                break;
        }

        $users = $query->paginate(10);

        // Sertakan accessor profile_photo_url agar tampilan hasil filter konsisten dengan SSR
        $users->getCollection()->transform(function ($user) {
            $user->append('profile_photo_url');
            return $user;
        });

        $response = $users->toArray();
        $response['role_counts'] = $roleCounts;

        return response()->json($response);
    }
}