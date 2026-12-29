<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\DraftBooking;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class SearchController extends Controller
{
    public function bookings(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'q'    => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:upcoming,created_latest,start_desc'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Parameter pencarian tidak valid.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        /** @var User $user */
        $user = Auth::user();
        $q = trim((string) ($validator->validated()['q'] ?? ''));
        $sort = (string) ($validator->validated()['sort'] ?? 'upcoming');
        $like = $this->escapeLike($q);

        $query = Booking::with(['user', 'vehicle', 'log'])
            ->when(!in_array($user->role, ['admin_app', 'admin_lap', 'approver'], true), function ($builder) use ($user) {
                $builder->where(function ($sub) use ($user) {
                    $sub->where('user_id', $user->id)
                        ->orWhere('driver_id', $user->id)
                        ->orWhereJsonContains('participants', (string) $user->id)
                        ->orWhereJsonContains('participants', (int) $user->id);
                });
            })
            ->when($q !== '', function ($builder) use ($like) {
                $builder->where(function ($sub) use ($like) {
                    $sub->where('letter_number', 'LIKE', "%{$like}%")
                        ->orWhere('destination', 'LIKE', "%{$like}%")
                        ->orWhere('purpose', 'LIKE', "%{$like}%")
                        ->orWhereHas('user', function ($u) use ($like) {
                            $u->where('name', 'LIKE', "%{$like}%")
                              ->orWhere('nip', 'LIKE', "%{$like}%");
                        })
                        ->orWhereHas('vehicle', function ($v) use ($like) {
                            $v->where('brand', 'LIKE', "%{$like}%")
                              ->orWhere('model', 'LIKE', "%{$like}%")
                              ->orWhere('plate_number', 'LIKE', "%{$like}%");
                        });
                });
            });

        switch ($sort) {
            case 'created_latest':
                $query->latest();
                break;
            case 'start_desc':
                $query->orderBy('start_date', 'desc');
                break;
            case 'upcoming':
            default:
                $query->orderBy('start_date', 'asc');
                break;
        }

        $bookings = $query->paginate(10);

        // Ambil KM terakhir untuk semua kendaraan pada halaman ini tanpa N+1 query
        $vehicleIds = $bookings->getCollection()
            ->pluck('vehicle_id')
            ->filter()
            ->unique()
            ->values();

        $lastKms = [];
        if ($vehicleIds->isNotEmpty()) {
            $latestLogIds = VehicleLog::whereIn('vehicle_id', $vehicleIds)
                ->selectRaw('MAX(id) as id')
                ->groupBy('vehicle_id')
                ->pluck('id');

            $lastKms = VehicleLog::whereIn('id', $latestLogIds)
                ->get(['vehicle_id', 'start_km', 'end_km'])
                ->mapWithKeys(fn ($log) => [$log->vehicle_id => $log->end_km ?? $log->start_km ?? 0])
                ->toArray();
        }

        $bookings->getCollection()->transform(function ($booking) use ($lastKms) {
            $booking->formatted_start_date = $booking->start_date ? $booking->start_date->format('d M Y H:i') : '-';
            $booking->formatted_end_date   = $booking->end_date ? $booking->end_date->format('d M Y H:i') : '-';

            if ($booking->vehicle) {
                $booking->vehicle->last_km = $lastKms[$booking->vehicle_id] ?? 0;
            }

            return $booking;
        });

        return response()->json($bookings);
    }

    public function draftBookings(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'q'      => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,draft,approved,converted,rejected'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Parameter pencarian tidak valid.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        /** @var User $user */
        $user = Auth::user();
        $q = trim((string) ($validator->validated()['q'] ?? ''));
        $status = (string) ($validator->validated()['status'] ?? 'all');
        $like = $this->escapeLike($q);

        $baseQuery = DraftBooking::query()
            ->when(!in_array($user->role, ['admin_app', 'admin_lap', 'approver'], true), function ($builder) use ($user) {
                $builder->where(function ($sub) use ($user) {
                    $sub->where('user_id', $user->id)
                        ->orWhere('driver_id', $user->id);
                });
            })
            ->when($q !== '', function ($builder) use ($like) {
                $builder->where(function ($sub) use ($like) {
                    $sub->where('drivetrain', 'LIKE', "%{$like}%")
                        ->orWhere('admin_note', 'LIKE', "%{$like}%")
                        ->orWhereHas('user', function ($u) use ($like) {
                            $u->where('name', 'LIKE', "%{$like}%")
                              ->orWhere('nip', 'LIKE', "%{$like}%");
                        })
                        ->orWhereHas('driver', function ($d) use ($like) {
                            $d->where('name', 'LIKE', "%{$like}%");
                        })
                        ->orWhereHas('vehicle', function ($v) use ($like) {
                            $v->where('brand', 'LIKE', "%{$like}%")
                              ->orWhere('model', 'LIKE', "%{$like}%")
                              ->orWhere('plate_number', 'LIKE', "%{$like}%");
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
            ->when(in_array($status, ['draft', 'approved', 'converted', 'rejected'], true), function ($builder) use ($status) {
                $builder->where('status', $status);
            })
            ->latest()
            ->paginate(10);

        $response = $drafts->toArray();
        $response['status_counts'] = $statusCounts;

        return response()->json($response);
    }

    public function vehicles(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Parameter pencarian tidak valid.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $q = trim((string) ($validator->validated()['q'] ?? ''));
        $like = $this->escapeLike($q);

        $vehicles = Vehicle::query()
            ->when($q !== '', function ($builder) use ($like) {
                $builder->where(function ($sub) use ($like) {
                    $sub->where('brand', 'LIKE', "%{$like}%")
                        ->orWhere('model', 'LIKE', "%{$like}%")
                        ->orWhere('plate_number', 'LIKE', "%{$like}%")
                        ->orWhere('fuel_type', 'LIKE', "%{$like}%")
                        ->orWhere('status', 'LIKE', "%{$like}%");
                });
            })
            ->latest()
            ->paginate(10);

        return response()->json($vehicles);
    }

    public function users(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();
        abort_unless($user->isAdminApp(), 403, 'Akses ditolak.');

        $validator = Validator::make($request->query(), [
            'q'    => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:name_asc,name_desc,nip_asc,latest,oldest'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Parameter pencarian tidak valid.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $q = trim((string) ($validator->validated()['q'] ?? ''));
        $sort = (string) ($validator->validated()['sort'] ?? 'name_asc');
        $like = $this->escapeLike($q);

        $query = User::select([
            'id',
            'name',
            'slug',
            'nip',
            'email',
            'role',
            'is_active',
            'phone',
            'pangkat',
            'jabatan',
            'department',
            'profile_photo',
            'created_at',
            'updated_at',
        ])->when($q !== '', function ($builder) use ($like) {
            $builder->where(function ($sub) use ($like) {
                $sub->where('name', 'LIKE', "%{$like}%")
                    ->orWhere('nip', 'LIKE', "%{$like}%")
                    ->orWhere('email', 'LIKE', "%{$like}%")
                    ->orWhere('role', 'LIKE', "%{$like}%")
                    ->orWhere('department', 'LIKE', "%{$like}%");
            });
        });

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

        return response()->json($query->paginate(10));
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}