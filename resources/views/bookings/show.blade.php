<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <a href="{{ route('bookings.index') }}"
                   class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-white border border-gray-200 text-gray-600 hover:text-indigo-600 hover:border-indigo-200 hover:bg-indigo-50/50 transition shadow-2xs shrink-0"
                   title="Kembali ke Daftar Peminjaman">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="19" y1="12" x2="5" y2="12"/>
                        <polyline points="12 19 5 12 12 5"/>
                    </svg>
                </a>
                <div class="min-w-0">
                    <h2 class="font-bold text-lg sm:text-xl text-gray-800 leading-tight truncate">
                        Detail Peminjaman Kendaraan Dinas
                    </h2>
                    <p class="text-xs text-gray-500 font-mono truncate">
                        {{ $booking->letter_number ?? 'Draft / Belum Bernomor' }}
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <a href="{{ route('bookings.index') }}"
                   class="px-3.5 py-2 bg-white hover:bg-gray-50 text-gray-700 border border-gray-200 rounded-xl text-xs font-bold transition shadow-2xs">
                    &larr; Daftar Peminjaman
                </a>
            </div>
        </div>
    </x-slot>

    @php
        $currentUser = Auth::user();
        $participantIds = collect(is_array($booking->participants)
            ? $booking->participants
            : (json_decode((string) $booking->participants, true) ?? []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values()
            ->all();

        $resolvedParticipants = isset($participantsUsers)
            ? $participantsUsers
            : \App\Models\User::whereIn('id', $participantIds)->get();

        // Status Badge Mapping (Seluruh 11 Status)
        $statusMeta = match($booking->status) {
            'pending'        => ['label' => 'Menunggu Verifikasi & Plot', 'badge' => 'bg-yellow-300/20 text-yellow-100 border-yellow-300/40'],
            'waiting'        => ['label' => 'Menunggu Persetujuan Approver', 'badge' => 'bg-amber-300/20 text-amber-100 border-amber-300/40'],
            'approved'       => ['label' => 'Disetujui (Siap Berangkat)', 'badge' => 'bg-sky-300/20 text-sky-100 border-sky-300/40'],
            'trip_started'   => ['label' => 'Menunggu TTD Keberangkatan', 'badge' => 'bg-emerald-300/25 text-emerald-100 border-emerald-300/40'],
            'on_trip'        => ['label' => 'Sedang Dalam Perjalanan', 'badge' => 'bg-purple-300/25 text-purple-100 border-purple-300/40'],
            'trip_completed' => ['label' => 'Menunggu TTD Pengembalian', 'badge' => 'bg-violet-300/25 text-violet-100 border-violet-300/40'],
            'returned'       => ['label' => 'Menunggu Verifikasi Kepulangan', 'badge' => 'bg-indigo-300/25 text-indigo-100 border-indigo-300/40'],
            'checked'        => ['label' => 'Menunggu Pengesahan Akhir', 'badge' => 'bg-cyan-300/25 text-cyan-100 border-cyan-300/40'],
            'completed'      => ['label' => 'Selesai (Closed)', 'badge' => 'bg-teal-300/25 text-teal-100 border-teal-300/40'],
            'rejected'       => ['label' => 'Ditolak', 'badge' => 'bg-rose-400/25 text-rose-100 border-rose-300/40'],
            'canceled'       => ['label' => 'Dibatalkan', 'badge' => 'bg-gray-300/20 text-gray-100 border-gray-300/40'],
            default          => ['label' => strtoupper((string) $booking->status), 'badge' => 'bg-white/20 text-white border-white/30'],
        };

        // Helper Inisial 2 Huruf
        $makeInitials = function (?string $name): string {
            return collect(explode(' ', trim((string) $name)))
                ->filter()
                ->take(2)
                ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))
                ->implode('') ?: 'U';
        };

        // Ekstraksi Catatan Log Kendaraan
        $log = $booking->log;
        $rawCondNotes = $log?->condition_notes;
        $condNotes = is_array($rawCondNotes)
            ? $rawCondNotes
            : (json_decode((string) $rawCondNotes, true) ?? []);

        $startNote = $condNotes['start'] ?? $startChecklist?->notes;
        $endNote   = $condNotes['end'] ?? $endChecklist?->notes;

        // Foto Bukti Keberangkatan & Kepulangan
        $startPhotos = collect(is_array($startChecklist?->photos)
            ? $startChecklist->photos
            : (json_decode((string) ($startChecklist?->photos ?? '[]'), true) ?? []))->filter()->values();

        $endPhotos = collect(is_array($endChecklist?->photos)
            ? $endChecklist->photos
            : (json_decode((string) ($endChecklist?->photos ?? '[]'), true) ?? []))->filter()->values();

        // Daftar Item Checklist
        $startItems = collect(is_array($startChecklist?->items)
            ? $startChecklist->items
            : (json_decode((string) ($startChecklist?->items ?? '[]'), true) ?? []));

        $endItems = collect(is_array($endChecklist?->items)
            ? $endChecklist->items
            : (json_decode((string) ($endChecklist?->items ?? '[]'), true) ?? []));
    @endphp

    <script>
        window.masterChecklistsData = {!! json_encode($masterChecklists ?? []) !!};

        function bookingShowPage(config) {
            return {
                booking: config.booking,
                selectedBooking: null,
                activeBooking: null,

                vehicles: config.availableVehicles || [],
                drivers: config.availableDrivers || [],
                availableVehicles: config.availableVehicles || [],
                availableDrivers: config.availableDrivers || [],
                activeBookings: config.activeBookings || [],
                attendances: config.attendances || [],
                masterChecklists: window.masterChecklistsData || config.masterChecklists || [],
                currentUserId: Number(config.currentUserId),
                currentUserRole: config.currentUserRole,

                photoLightbox: { open: false, url: '', title: '' },
                openPhotoLightbox(url, title) {
                    this.photoLightbox = { open: true, url, title };
                },

                getWaitingActorHint(status) {
                    const hints = {
                        'pending': 'Menunggu Verifikasi & Plot Admin Lapangan',
                        'waiting': 'Menunggu Persetujuan Approver',
                        'approved': 'Menunggu Log Keberangkatan Driver/Tim',
                        'trip_started': 'Menunggu TTD Serah Terima Pemohon',
                        'on_trip': 'Armada Sedang Bertugas di Lapangan',
                        'trip_completed': 'Menunggu TTD Pengembalian Pemohon',
                        'returned': 'Menunggu Verifikasi Fisik Admin Lapangan',
                        'checked': 'Menunggu Pengesahan Akhir Approver'
                    };
                    return hints[status] || '';
                },

                getInitials(name) {
                    return (name || 'U')
                        .trim()
                        .split(/\s+/)
                        .map(n => n[0])
                        .slice(0, 2)
                        .join('')
                        .toUpperCase();
                },

                needsMyAction(booking) {
                    if (!booking) return false;
                    const userId = this.currentUserId;
                    const userRole = this.currentUserRole;

                    if (booking.status === 'rejected' && Number(booking.user_id) === userId) return true;
                    if (booking.status === 'pending' && Number(booking.user_id) === userId) return true;
                    if (booking.status === 'approved' && this.canOperateTrip(booking)) return true;
                    if (booking.status === 'trip_started' && (Number(booking.user_id) === userId || ['admin_lap', 'admin_app'].includes(userRole))) return true;
                    if (booking.status === 'on_trip' && this.canOperateTrip(booking)) return true;
                    if (booking.status === 'trip_completed' && (Number(booking.user_id) === userId || ['admin_lap', 'admin_app'].includes(userRole))) return true;
                    if (['admin_lap', 'admin_app'].includes(userRole) && ['pending', 'waiting', 'returned'].includes(booking.status)) return true;
                    if (userRole === 'approver' && ['waiting', 'checked'].includes(booking.status)) return true;
                    if (Number(booking.user_id) === userId && ['pending', 'waiting', 'approved'].includes(booking.status)) return true;

                    return false;
                },

                // HELPER: Hak Akses Operasional Perjalanan (Selaras dengan bookings/index.blade.php)
                canOperateTrip(booking) {
                    if (!booking) return false;
                    const userId = this.currentUserId;
                    const userRole = this.currentUserRole;

                    if (['admin_lap', 'admin_app'].includes(userRole)) return true;
                    if (Number(booking.driver_id) === userId) return true;

                    const participants = Array.isArray(booking.participants) ? booking.participants : [];
                    return participants.includes(userId) || participants.includes(String(userId));
                },

                // HELPER: Filter Armada yang Tidak Bentrok
                getAvailableVehicles() {
                    const target = this.selectedBooking || this.booking;
                    if (!target) return this.vehicles;

                    const reqStart = new Date(target.start_date);
                    const reqEnd   = new Date(target.end_date);
                    const currentBookingId = target.id;

                    return (this.vehicles || []).filter(vehicle => {
                        const isConflict = (this.activeBookings || []).some(active => {
                            if (String(active.id) === String(currentBookingId)) return false;
                            if (String(active.vehicle_id) !== String(vehicle.id)) return false;

                            const actStart = new Date(active.start_date);
                            const actEnd   = new Date(active.end_date);

                            return (reqStart <= actEnd && reqEnd >= actStart);
                        });

                        return !isConflict;
                    });
                },

                // HELPER: Filter Driver yang Tidak Bentrok (Booking Aktif & Ketidakhadiran/Cuti)
                getAvailableDrivers() {
                    const target = this.selectedBooking || this.booking;
                    if (!target) return { primaryDrivers: this.drivers, participants: [] };

                    const reqStart = new Date(target.start_date);
                    const reqEnd   = new Date(target.end_date);
                    const currentBookingId = target.id;

                    const freeDrivers = (this.drivers || []).filter(driver => {
                        if (driver.role !== 'driver') return false;

                        const isBooked = (this.activeBookings || []).some(active => {
                            if (String(active.id) === String(currentBookingId)) return false;
                            if (!active.driver_id || String(active.driver_id) !== String(driver.id)) return false;

                            const actStart = new Date(active.start_date);
                            const actEnd   = new Date(active.end_date);

                            return (reqStart <= actEnd && reqEnd >= actStart);
                        });

                        if (isBooked) return false;

                        const isAbsent = (this.attendances || []).some(att => {
                            if (!att.driver_id || String(att.driver_id) !== String(driver.id)) return false;

                            const attStart = new Date(att.start_date);
                            const attEnd   = new Date(att.end_date);

                            return (reqStart <= attEnd && reqEnd >= attStart);
                        });

                        return !isAbsent;
                    });

                    const participantsList = target.participants_users || [];

                    return {
                        primaryDrivers: freeDrivers,
                        participants: participantsList
                    };
                },

                getInitialChecklistItems() {
                    if (!Array.isArray(this.masterChecklists) || this.masterChecklists.length === 0) {
                        return [];
                    }
                    return this.masterChecklists.map(item => ({
                        id: item.id,
                        name: item.name,
                        category: item.category,
                        is_checked: false
                    }));
                },

                checkDynamicIncidentStatus(formState) {
                    const items = formState.items || [];
                    const hasUncheckedItem = items.some(
                        item => ['condition', 'completeness'].includes(item.category) && !item.is_checked
                    );
                    formState.hasIncident = hasUncheckedItem;
                },

                // --- MODAL REVIEW ADMIN LAPANGAN ---
                showReviewModal: false,
                reviewForm: {
                    action: 'approve',
                    vehicle_id: '',
                    driver_id: '',
                    admin_note: '',
                    signaturePad: null,
                    signatureData: '',
                    signatureError: '',
                    driverError: '',
                },

                openReviewModal(booking) {
                    this.selectedBooking = booking;
                    this.activeBooking = booking;

                    if (booking.participants && Array.isArray(booking.participants)) {
                        this.selectedBooking.participants_users = (this.drivers || []).filter(d =>
                            booking.participants.includes(d.id) || booking.participants.includes(String(d.id))
                        );
                    } else {
                        this.selectedBooking.participants_users = [];
                    }

                    this.reviewForm.action = 'approve';
                    this.reviewForm.vehicle_id = booking.vehicle_id ? String(booking.vehicle_id) : '';
                    this.reviewForm.driver_id = booking.driver_id ? String(booking.driver_id) : '';
                    this.reviewForm.admin_note = booking.admin_note || '';
                    this.reviewForm.signatureError = '';
                    this.reviewForm.driverError = '';
                    this.reviewForm.signatureData = '';

                    this.showReviewModal = true;
                    this.initReviewSignaturePad();
                },

                initReviewSignaturePad() {
                    this.$nextTick(() => {
                        setTimeout(() => {
                            const canvas = this.$refs.reviewSignatureCanvas;
                            if (!canvas) return;

                            const width = canvas.offsetWidth || canvas.parentElement.clientWidth || 400;
                            const height = 144;

                            const ratio = Math.max(window.devicePixelRatio || 1, 1);
                            canvas.width = width * ratio;
                            canvas.height = height * ratio;

                            const ctx = canvas.getContext('2d');
                            ctx.scale(ratio, ratio);

                            const SignaturePadClass = window.SignaturePad || SignaturePad;

                            if (!this.reviewForm.signaturePad) {
                                this.reviewForm.signaturePad = new SignaturePadClass(canvas, {
                                    backgroundColor: 'rgb(255, 255, 255)',
                                    penColor: 'rgb(0, 0, 128)',
                                    minWidth: 1.5,
                                    maxWidth: 3.5
                                });
                            } else {
                                this.reviewForm.signaturePad.clear();
                            }
                        }, 150);
                    });
                },

                clearReviewSignature() {
                    if (this.reviewForm.signaturePad) {
                        this.reviewForm.signaturePad.clear();
                        this.reviewForm.signatureError = '';
                        this.reviewForm.signatureData = '';
                    }
                },

                submitReviewForm() {
                    if (this.reviewForm.action === 'approve') {
                        const isCanvasEmpty = !this.reviewForm.signaturePad || this.reviewForm.signaturePad.isEmpty();

                        if (isCanvasEmpty) {
                            this.reviewForm.signatureError = 'Tanda tangan Admin Lapangan wajib dibubuhkan untuk menyetujui!';
                            return;
                        }

                        this.reviewForm.signatureData = this.reviewForm.signaturePad.toDataURL('image/png');
                        this.reviewForm.signatureError = '';
                    } else {
                        this.reviewForm.signatureError = '';
                        this.reviewForm.signatureData = '';
                    }

                    this.$nextTick(() => {
                        this.$refs.reviewFormElement.submit();
                    });
                },

                // --- MODAL APPROVER REVIEW ---
                showApproverModal: false,
                showChecklistDetail: false,
                approverActionType: '',
                approverForm: {
                    action: 'approve',
                    admin_note: '',
                    signaturePad: null,
                    signatureData: '',
                    signatureError: '',
                },

                openApproverModal(booking, type) {
                    this.selectedBooking = booking;
                    this.activeBooking = booking;
                    this.approverActionType = type;
                    this.showChecklistDetail = false;
                    this.approverForm.action = 'approve';
                    this.approverForm.admin_note = '';
                    this.approverForm.signatureError = '';
                    this.approverForm.signatureData = '';

                    const activeLogId = booking.log?.id;
                    const allChecklists = booking.checklists || [];

                    if (type === 'waiting') {
                        const vehicleChecklists = booking.vehicle?.checklists || [];
                        const lastEndChecklist = vehicleChecklists.filter(c => c.type === 'end').slice(-1)[0];
                        const fallbackChecklist = vehicleChecklists.slice(-1)[0];

                        this.selectedBooking.displayChecklists = lastEndChecklist
                            ? [lastEndChecklist]
                            : (fallbackChecklist ? [fallbackChecklist] : []);
                    } else {
                        const startChecklist = allChecklists.find(c => c.type === 'start' && c.vehicle_log_id === activeLogId)
                            || allChecklists.filter(c => c.type === 'start').slice(-1)[0];

                        const endChecklist = allChecklists.find(c => c.type === 'end' && c.vehicle_log_id === activeLogId)
                            || allChecklists.filter(c => c.type === 'end').slice(-1)[0];

                        const displayList = [];
                        if (startChecklist) displayList.push(startChecklist);
                        if (endChecklist) displayList.push(endChecklist);

                        this.selectedBooking.displayChecklists = displayList;
                    }

                    let condNotes = booking.log?.condition_notes || {};
                    if (typeof condNotes === 'string') {
                        try { condNotes = JSON.parse(condNotes); } catch (e) { condNotes = {}; }
                    }

                    const startChk = this.selectedBooking.displayChecklists.find(c => c.type === 'start');
                    const endChk   = this.selectedBooking.displayChecklists.find(c => c.type === 'end');

                    this.selectedBooking.startNotes = startChk?.notes
                        || (typeof condNotes === 'object' && condNotes !== null ? condNotes.start : null)
                        || null;

                    this.selectedBooking.endNotes = endChk?.notes
                        || (typeof condNotes === 'object' && condNotes !== null ? condNotes.end : null)
                        || null;

                    this.selectedBooking.parsedStartPhotos = [];
                    this.selectedBooking.parsedEndPhotos   = [];

                    if (booking.log && booking.log.condition_photos) {
                        let rawPhotos = booking.log.condition_photos;
                        if (typeof rawPhotos === 'string') {
                            try { rawPhotos = JSON.parse(rawPhotos); } catch (e) { rawPhotos = {}; }
                        }

                        this.selectedBooking.parsedStartPhotos = Array.isArray(rawPhotos?.start) ? rawPhotos.start : [];
                        this.selectedBooking.parsedEndPhotos   = Array.isArray(rawPhotos?.end) ? rawPhotos.end : [];
                    }

                    this.showApproverModal = true;
                    this.initApproverSignaturePad();
                },

                initApproverSignaturePad() {
                    this.$nextTick(() => {
                        setTimeout(() => {
                            const canvas = this.$refs.approverSignatureCanvas;
                            if (!canvas) return;

                            const width = canvas.offsetWidth || canvas.parentElement.clientWidth || 400;
                            const height = 144;

                            const ratio = Math.max(window.devicePixelRatio || 1, 1);
                            canvas.width = width * ratio;
                            canvas.height = height * ratio;

                            const ctx = canvas.getContext('2d');
                            ctx.scale(ratio, ratio);

                            const SignaturePadClass = window.SignaturePad || SignaturePad;

                            if (!this.approverForm.signaturePad) {
                                this.approverForm.signaturePad = new SignaturePadClass(canvas, {
                                    backgroundColor: 'rgb(255, 255, 255)',
                                    penColor: 'rgb(0, 0, 128)',
                                    minWidth: 1.5,
                                    maxWidth: 3.5
                                });
                            } else {
                                this.approverForm.signaturePad.clear();
                            }
                        }, 150);
                    });
                },

                clearApproverSignature() {
                    if (this.approverForm.signaturePad) {
                        this.approverForm.signaturePad.clear();
                        this.approverForm.signatureError = '';
                        this.approverForm.signatureData = '';
                    }
                },

                submitApproverReviewForm() {
                    if (this.approverForm.action === 'approve') {
                        const isCanvasEmpty = !this.approverForm.signaturePad || this.approverForm.signaturePad.isEmpty();

                        if (isCanvasEmpty) {
                            this.approverForm.signatureError = 'Tanda tangan pengesahan Approver wajib dibubuhkan untuk menyetujui!';
                            return;
                        }

                        this.approverForm.signatureData = this.approverForm.signaturePad.toDataURL('image/png');
                        this.approverForm.signatureError = '';
                    } else {
                        this.approverForm.signatureError = '';
                        this.approverForm.signatureData = '';
                    }

                    this.$nextTick(() => {
                        this.$refs.approverFormElement.submit();
                    });
                },

                // --- MODAL DETAIL RUTE & TIM ---
                showRouteModal: false,
                routeBookingDetail: null,
                openRouteDetailModal(booking) {
                    this.routeBookingDetail = booking;
                    this.showRouteModal = true;
                },

                // --- 1. MODAL START TRIP ---
                showStartTripModal: false,
                startTripForm: {
                    letter_slug: '',
                    start_fuel_level: 'Full',
                    items: [],
                    hasIncident: false,
                    notes: ''
                },

                openStartTripModal(booking) {
                    this.selectedBooking = booking;
                    this.activeBooking = booking;
                    this.startTripForm.letter_slug = booking.letter_slug;
                    this.startTripForm.start_fuel_level = 'Full';
                    this.startTripForm.items = this.getInitialChecklistItems();
                    this.startTripForm.hasIncident = true;
                    this.startTripForm.notes = '';

                    this.showStartTripModal = true;
                },

                // --- 2. MODAL TTD KEBERANGKATAN ---
                showSignDepartureModal: false,
                signDepartureForm: {
                    letter_slug: '',
                    signaturePad: null,
                    signatureData: '',
                    signatureError: ''
                },

                openSignDepartureModal(booking) {
                    this.selectedBooking = booking;
                    this.activeBooking = booking;
                    this.signDepartureForm.letter_slug = booking.letter_slug;
                    this.signDepartureForm.signatureError = '';
                    this.signDepartureForm.signatureData = '';
                    this.showSignDepartureModal = true;

                    this.$nextTick(() => {
                        setTimeout(() => {
                            const canvas = this.$refs.signDepartureCanvas;
                            if (!canvas) return;
                            const width = canvas.offsetWidth || canvas.parentElement.clientWidth || 400;
                            const height = 144;
                            const ratio = Math.max(window.devicePixelRatio || 1, 1);
                            canvas.width = width * ratio;
                            canvas.height = height * ratio;
                            const ctx = canvas.getContext('2d');
                            ctx.scale(ratio, ratio);
                            const SignaturePadClass = window.SignaturePad || SignaturePad;
                            if (!this.signDepartureForm.signaturePad) {
                                this.signDepartureForm.signaturePad = new SignaturePadClass(canvas, {
                                    backgroundColor: 'rgb(255, 255, 255)',
                                    penColor: 'rgb(0, 0, 128)',
                                    minWidth: 1.5,
                                    maxWidth: 3.5
                                });
                            } else {
                                this.signDepartureForm.signaturePad.clear();
                            }
                        }, 150);
                    });
                },

                clearSignDeparture() {
                    if (this.signDepartureForm.signaturePad) {
                        this.signDepartureForm.signaturePad.clear();
                        this.signDepartureForm.signatureError = '';
                    }
                },

                submitSignDepartureForm() {
                    if (!this.signDepartureForm.signaturePad || this.signDepartureForm.signaturePad.isEmpty()) {
                        this.signDepartureForm.signatureError = 'Tanda tangan pemohon wajib dibubuhkan!';
                        return;
                    }
                    this.signDepartureForm.signatureError = '';
                    this.signDepartureForm.signatureData = this.signDepartureForm.signaturePad.toDataURL('image/png');
                    this.$nextTick(() => {
                        this.$refs.signDepartureFormElement.submit();
                    });
                },

                // --- 3. MODAL COMPLETE TRIP ---
                showCompleteModal: false,
                completeTripForm: {
                    letter_slug: '',
                    end_fuel_level: 'Full',
                    is_multi_day: false,
                    is_washed: false,
                    hasIncident: true,
                    condition_notes: '',
                    items: []
                },

                openCompleteModal(booking) {
                    this.selectedBooking = booking;
                    this.activeBooking = booking;
                    this.completeTripForm.letter_slug = booking.letter_slug;
                    this.completeTripForm.end_fuel_level = 'Full';

                    if (booking.start_date && booking.end_date) {
                        const startDateStr = String(booking.start_date).substring(0, 10);
                        const endDateStr = String(booking.end_date).substring(0, 10);
                        const start = new Date(startDateStr);
                        const end = new Date(endDateStr);
                        const diffTime = end.getTime() - start.getTime();
                        const diffDays = Math.round(diffTime / (1000 * 60 * 60 * 24));
                        this.completeTripForm.is_multi_day = diffDays >= 1;
                    } else {
                        this.completeTripForm.is_multi_day = false;
                    }

                    this.completeTripForm.is_washed = false;
                    this.completeTripForm.items = this.getInitialChecklistItems();
                    this.completeTripForm.hasIncident = true;
                    this.completeTripForm.condition_notes = '';

                    this.showCompleteModal = true;
                },

                // --- 4. MODAL TTD KEPULANGAN ---
                showSignReturnModal: false,
                signReturnForm: {
                    letter_slug: '',
                    return_letter_number: '',
                    signaturePad: null,
                    signatureData: '',
                    signatureError: ''
                },

                openSignReturnModal(booking) {
                    this.selectedBooking = booking;
                    this.activeBooking = booking;
                    this.signReturnForm.letter_slug = booking.letter_slug;
                    this.signReturnForm.return_letter_number = booking?.log?.return_letter_number || booking?.return_letter_number || '';
                    this.signReturnForm.signatureError = '';
                    this.signReturnForm.signatureData = '';
                    this.showSignReturnModal = true;

                    this.$nextTick(() => {
                        setTimeout(() => {
                            const canvas = this.$refs.signReturnCanvas;
                            if (!canvas) return;
                            const width = canvas.offsetWidth || canvas.parentElement.clientWidth || 400;
                            const height = 144;
                            const ratio = Math.max(window.devicePixelRatio || 1, 1);
                            canvas.width = width * ratio;
                            canvas.height = height * ratio;
                            const ctx = canvas.getContext('2d');
                            ctx.scale(ratio, ratio);
                            const SignaturePadClass = window.SignaturePad || SignaturePad;
                            if (!this.signReturnForm.signaturePad) {
                                this.signReturnForm.signaturePad = new SignaturePadClass(canvas, {
                                    backgroundColor: 'rgb(255, 255, 255)',
                                    penColor: 'rgb(0, 0, 128)',
                                    minWidth: 1.5,
                                    maxWidth: 3.5
                                });
                            } else {
                                this.signReturnForm.signaturePad.clear();
                            }
                        }, 150);
                    });
                },

                clearSignReturn() {
                    if (this.signReturnForm.signaturePad) {
                        this.signReturnForm.signaturePad.clear();
                        this.signReturnForm.signatureError = '';
                    }
                },

                submitSignReturnForm() {
                    if (!this.signReturnForm.signaturePad || this.signReturnForm.signaturePad.isEmpty()) {
                        this.signReturnForm.signatureError = 'Tanda tangan pemohon wajib dibubuhkan!';
                        return;
                    }

                    this.signReturnForm.signatureError = '';
                    this.signReturnForm.signatureData = this.signReturnForm.signaturePad.toDataURL('image/png');

                    this.$nextTick(() => {
                        const formElement = this.$refs.signReturnFormElement;
                        if (formElement) {
                            HTMLFormElement.prototype.submit.call(formElement);
                        }
                    });
                },

                // --- 5. MODAL VERIFY RETURN (ADMIN LAPANGAN) ---
                showVerifyReturnModal: false,
                verifyReturnForm: {
                    items: [],
                    is_washed: false,
                    wash_receipt_photo: null,
                    admin_verification_notes: '',
                    signaturePad: null,
                    signatureData: '',
                    signatureError: '',
                },

                openVerifyReturnModal(booking) {
                    this.selectedBooking = booking;
                    this.activeBooking = booking;
                    const endChk = (booking.checklists || []).find(c => c.type === 'end') || {};

                    if (endChk.items && Array.isArray(endChk.items) && endChk.items.length > 0) {
                        this.verifyReturnForm.items = JSON.parse(JSON.stringify(endChk.items));
                    } else {
                        this.verifyReturnForm.items = this.getInitialChecklistItems();
                    }

                    this.verifyReturnForm.is_washed = Boolean(endChk.is_washed);
                    this.verifyReturnForm.wash_receipt_photo = endChk.wash_receipt_photo || null;
                    this.verifyReturnForm.admin_verification_notes = booking.log?.admin_verification_notes || '';

                    this.verifyReturnForm.signatureError = '';
                    this.verifyReturnForm.signatureData = '';

                    this.showVerifyReturnModal = true;
                    this.initVerifyReturnSignaturePad();
                },

                initVerifyReturnSignaturePad() {
                    this.$nextTick(() => {
                        setTimeout(() => {
                            const canvas = this.$refs.verifyReturnSignatureCanvas;
                            if (!canvas) return;

                            const width = canvas.offsetWidth || canvas.parentElement.clientWidth || 400;
                            const height = 144;

                            const ratio = Math.max(window.devicePixelRatio || 1, 1);
                            canvas.width = width * ratio;
                            canvas.height = height * ratio;

                            const ctx = canvas.getContext('2d');
                            ctx.scale(ratio, ratio);

                            const SignaturePadClass = window.SignaturePad || SignaturePad;

                            if (!this.verifyReturnForm.signaturePad) {
                                this.verifyReturnForm.signaturePad = new SignaturePadClass(canvas, {
                                    backgroundColor: 'rgb(255, 255, 255)',
                                    penColor: 'rgb(0, 0, 128)',
                                    minWidth: 1.5,
                                    maxWidth: 3.5
                                });
                            } else {
                                this.verifyReturnForm.signaturePad.clear();
                            }
                        }, 150);
                    });
                },

                clearVerifyReturnSignature() {
                    if (this.verifyReturnForm.signaturePad) {
                        this.verifyReturnForm.signaturePad.clear();
                        this.verifyReturnForm.signatureError = '';
                        this.verifyReturnForm.signatureData = '';
                    }
                },

                submitVerifyReturnForm() {
                    const isCanvasEmpty = !this.verifyReturnForm.signaturePad || this.verifyReturnForm.signaturePad.isEmpty();

                    if (isCanvasEmpty) {
                        this.verifyReturnForm.signatureError = 'Tanda tangan verifikasi Admin Lapangan wajib dibubuhkan!';
                        return;
                    }

                    this.verifyReturnForm.signatureData = this.verifyReturnForm.signaturePad.toDataURL('image/png');
                    this.verifyReturnForm.signatureError = '';

                    this.$nextTick(() => {
                        this.$refs.verifyReturnFormElement.submit();
                    });
                },

                // --- 6. MODAL BATALKAN PENGAJUAN (PEMOHON) ---
                showCancelBookingModal: false,
                cancelBookingForm: {
                    letter_slug: '',
                    letter_number: ''
                },
                openCancelBookingModal(booking) {
                    this.selectedBooking = booking;
                    this.cancelBookingForm.letter_slug = booking.letter_slug;
                    this.cancelBookingForm.letter_number = booking.letter_number;
                    this.showCancelBookingModal = true;
                },

                // --- 7. MODAL BATALKAN PERSETUJUAN (ADMIN) ---
                showCancelApprovalModal: false,
                cancelApprovalForm: {
                    letter_slug: '',
                    letter_number: '',
                    vehicle_name: '',
                    cancel_reason: ''
                },
                openCancelApprovalModal(booking) {
                    this.selectedBooking = booking;
                    this.cancelApprovalForm.letter_slug = booking.letter_slug;
                    this.cancelApprovalForm.letter_number = booking.letter_number;
                    this.cancelApprovalForm.vehicle_name = booking.vehicle
                        ? `${booking.vehicle.brand} ${booking.vehicle.model} (${booking.vehicle.plate_number})`
                        : 'Armada Operasional';
                    this.cancelApprovalForm.cancel_reason = '';
                    this.showCancelApprovalModal = true;
                },

                // --- HELPER TANGGAL & TAUTAN ---
                formatDate(dateString) {
                    if (!dateString) return '-';
                    const date = new Date(dateString);
                    if (isNaN(date.getTime())) return dateString;
                    return date.toLocaleDateString('id-ID', {
                        day: '2-digit',
                        month: 'short',
                        year: 'numeric',
                        hour: '2-digit',
                        minute: '2-digit'
                    });
                },

                formatTimeOnly(dateString) {
                    if (!dateString) return '-';
                    const date = new Date(dateString);
                    if (isNaN(date.getTime())) return '-';
                    return date.toLocaleTimeString('id-ID', {
                        hour: '2-digit',
                        minute: '2-digit'
                    });
                },

                isSameDay(startStr, endStr) {
                    if (!startStr || !endStr) return false;
                    return String(startStr).substring(0, 10) === String(endStr).substring(0, 10);
                },

                getWaUrl(phone) {
                    if (!phone) return '#';
                    let clean = String(phone).replace(/[^0-9]/g, '');
                    if (clean.startsWith('0')) clean = '62' + clean.slice(1);
                    return `https://wa.me/${clean}`;
                },

                getGoogleMapsUrl(destination) {
                    if (!destination) return '#';
                    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(destination)}`;
                }
            };
        }
    </script>

    <div class="py-6 sm:py-8 bg-slate-50 min-h-screen"
         x-data="bookingShowPage({
            booking: @js($booking),
            availableVehicles: @js($availableVehicles ?? []),
            availableDrivers: @js($availableDrivers ?? []),
            activeBookings: @js($activeBookings ?? []),
            attendances: @js($attendances ?? []),
            masterChecklists: @js($masterChecklists ?? []),
            currentUserId: {{ (int) Auth::id() }},
            currentUserRole: @js(Auth::user()->role)
         })">

        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- HEADER BANNER CARD ATAS (FOKUS IDENTITAS SURAT & STATUS TRANSAKSI) --}}
            <div class="bg-indigo-600 rounded-2xl shadow-lg p-6 sm:p-7 text-white relative overflow-hidden">
                <div class="absolute -right-12 -bottom-12 w-56 h-56 bg-white/10 rounded-full blur-2xl pointer-events-none"></div>
                <div class="absolute right-24 -top-10 w-36 h-36 bg-indigo-400/20 rounded-full blur-xl pointer-events-none"></div>

                <div class="relative z-10 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                    <div class="space-y-2 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-3 py-1 rounded-full text-[11px] font-extrabold uppercase tracking-wider border {{ $statusMeta['badge'] }}">
                                {{ $statusMeta['label'] }}
                            </span>

                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-white/15 text-white border border-white/20 uppercase">
                                {{ ($booking->letter_type ?? $booking->document_type) === 'nota_dinas' ? 'Nota Dinas' : 'Surat Tugas' }}
                            </span>

                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-white/15 text-white border border-white/20 uppercase">
                                Armada {{ ($booking->vehicle_type ?? $booking->vehicle_category) === 'monitoring' ? 'Monitoring' : 'Operasional' }}
                            </span>
                        </div>

                        <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight font-mono break-all">
                            {{ $booking->letter_number ?? 'NOMOR SURAT BELUM TERSEDIA' }}
                        </h1>

                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs sm:text-sm text-indigo-100 pt-0.5">
                            <span class="inline-flex items-center gap-1.5">
                                <svg class="w-4 h-4 text-indigo-200 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                                <strong class="text-white">{{ $booking->destination }}</strong>
                            </span>
                            <span class="hidden sm:inline text-indigo-300">&bull;</span>
                            <span class="inline-flex items-center gap-1.5">
                                <svg class="w-4 h-4 text-indigo-200 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24">
                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                                    <line x1="16" y1="2" x2="16" y2="6"/>
                                    <line x1="8" y1="2" x2="8" y2="6"/>
                                    <line x1="3" y1="10" x2="21" y2="10"/>
                                </svg>
                                <span>
                                    {{ $booking->start_date?->translatedFormat('d M Y, H:i') }}
                                    <span class="text-indigo-200 font-semibold">s.d.</span>
                                    {{ $booking->end_date?->translatedFormat('d M Y, H:i') }} WIB
                                </span>
                            </span>
                        </div>
                    </div>

                    {{-- Ringkasan Singkat Unit di Pojok Kanan Banner --}}
                    <div class="bg-white/10 backdrop-blur-md border border-white/20 rounded-2xl p-3.5 sm:p-4 shrink-0 lg:min-w-[250px]">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-indigo-200 block mb-1">
                            Armada Dialokasikan
                        </span>
                        @if ($booking->vehicle)
                            <p class="font-bold text-sm text-white">
                                {{ $booking->vehicle->brand }} {{ $booking->vehicle->model }}
                            </p>
                            <div class="flex items-center gap-2 mt-1">
                                <span class="px-2 py-0.5 rounded bg-gray-900/70 text-white font-mono text-xs font-extrabold">
                                    {{ $booking->vehicle->plate_number }}
                                </span>
                                @if ($booking->vehicle->code)
                                    <span class="text-[11px] font-mono text-indigo-100">
                                        [{{ $booking->vehicle->code }}]
                                    </span>
                                @endif
                            </div>
                        @else
                            <p class="text-xs font-semibold text-indigo-100 italic">
                                Belum ada unit kendaraan dialokasikan
                            </p>
                        @endif
                    </div>
                </div>
            </div>

            {{-- PANEL TOMBOL AKSI OPERASIONAL (SELARAS DENGAN BOOKINGS/INDEX.BLADE.PHP) --}}
            <div class="bg-white rounded-2xl border border-gray-200/80 p-4 shadow-xs flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2 text-xs text-gray-600">
                    <span class="w-2 h-2 rounded-full bg-indigo-600 shrink-0"></span>
                    <span class="font-semibold">Aksi &amp; Tindak Lanjut:</span>
                    <template x-if="!needsMyAction(booking) && getWaitingActorHint(booking.status)">
                        <span class="text-gray-400 italic" x-text="'(' + getWaitingActorHint(booking.status) + ')'"></span>
                    </template>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    {{-- 1. PERBAIKI PERMOHONAN DITOLAK (PEMOHON) --}}
                    <template x-if="booking.status === 'rejected' && Number(booking.user_id) === currentUserId">
                        <a :href="`/bookings/${booking.letter_slug}/edit`"
                           class="px-4 py-2 bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-300 font-bold rounded-xl text-xs inline-flex items-center gap-1.5 transition">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-current shrink-0 text-amber-600" viewBox="0 0 24 24">
                                <path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/>
                            </svg>
                            <span>Perbaiki Permohonan</span>
                        </a>
                    </template>

                    {{-- 2. EDIT PERMOHONAN (PEMOHON SAAT PENDING) --}}
                    <template x-if="Number(booking.user_id) === currentUserId && booking.status === 'pending'">
                        <a :href="`/bookings/${booking.letter_slug}/edit`"
                           class="px-3.5 py-2 bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 font-bold rounded-xl text-xs inline-flex items-center gap-1.5 transition">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-amber-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 20h9"/>
                                <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                            </svg>
                            <span>Edit Permohonan</span>
                        </a>
                    </template>

                    {{-- 3. DRIVER / TIM / ADMIN: ISI LOG KEBERANGKATAN (APPROVED) --}}
                    <template x-if="booking.status === 'approved' && canOperateTrip(booking)">
                        <button type="button"
                                @click="openStartTripModal(booking)"
                                class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-xs shadow-xs inline-flex items-center gap-1.5 transition cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-current shrink-0" viewBox="0 0 24 24">
                                <path d="M14.4 6L14 4H5v17h2v-7h5.6l.4 2h7V6h-5.6z"/>
                            </svg>
                            <span>Isi Log Keberangkatan</span>
                        </button>
                    </template>

                    {{-- 4. PEMOHON / ADMIN: TTD SERAH TERIMA KEBERANGKATAN (TRIP_STARTED) --}}
                    <template x-if="booking.status === 'trip_started' && (Number(booking.user_id) === currentUserId || ['admin_lap', 'admin_app'].includes(currentUserRole))">
                        <button type="button"
                                @click="openSignDepartureModal(booking)"
                                class="px-4 py-2 bg-teal-600 hover:bg-teal-700 text-white font-bold rounded-xl text-xs shadow-xs animate-pulse inline-flex items-center gap-1.5 transition cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 20h9"/>
                                <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                            </svg>
                            <span>TTD Keberangkatan</span>
                        </button>
                    </template>

                    {{-- 5. DRIVER / TIM / ADMIN: ISI LOG KEPULANGAN (ON_TRIP) --}}
                    <template x-if="booking.status === 'on_trip' && canOperateTrip(booking)">
                        <button type="button"
                                @click="openCompleteModal(booking)"
                                class="px-4 py-2 bg-purple-600 hover:bg-purple-700 text-white font-bold rounded-xl text-xs shadow-xs inline-flex items-center gap-1.5 transition cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                                <polyline points="22 4 12 14.01 9 11.01"/>
                            </svg>
                            <span>Isi Log Kepulangan</span>
                        </button>
                    </template>

                    {{-- 6. PEMOHON / ADMIN: TTD SERAH TERIMA PENGEMBALIAN (TRIP_COMPLETED) --}}
                    <template x-if="booking.status === 'trip_completed' && (Number(booking.user_id) === currentUserId || ['admin_lap', 'admin_app'].includes(currentUserRole))">
                        <button type="button"
                                @click="openSignReturnModal(booking)"
                                class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl text-xs shadow-xs animate-pulse inline-flex items-center gap-1.5 transition cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 20h9"/>
                                <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                            </svg>
                            <span>TTD Pengembalian</span>
                        </button>
                    </template>

                    {{-- 7. ADMIN LAPANGAN / ADMIN APP --}}
                    @if (in_array(Auth::user()->role, ['admin_lap', 'admin_app']))
                        <template x-if="booking.status === 'pending'">
                            <button type="button"
                                    @click="openReviewModal(booking)"
                                    class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl text-xs shadow-xs inline-flex items-center gap-1.5 transition cursor-pointer">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-current shrink-0" viewBox="0 0 24 24">
                                    <path d="M19 3h-4.18C14.4 1.84 13.3 1 12 1c-1.3 0-2.4.84-2.82 2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 0c.55 0 1 .45 1 1s-.45 1-1 1-1-.45-1-1 .45-1 1-1zm2 14H7v-2h7v2zm3-4H7v-2h10v2zm0-4H7V7h10v2z"/>
                                </svg>
                                <span>Tinjau &amp; Plot Armada</span>
                            </button>
                        </template>

                        <template x-if="booking.status === 'waiting'">
                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button"
                                        @click="openReviewModal(booking)"
                                        class="px-3.5 py-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-bold rounded-xl text-xs inline-flex items-center gap-1.5 transition cursor-pointer">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-indigo-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/>
                                        <path d="M3 3v5h5"/>
                                        <path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/>
                                        <path d="M16 16h5v5"/>
                                    </svg>
                                    <span>Re-assign Armada</span>
                                </button>
                                <button type="button"
                                        @click="openCancelApprovalModal(booking)"
                                        class="px-3.5 py-2 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold rounded-xl text-xs inline-flex items-center gap-1.5 transition cursor-pointer">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-rose-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                        <circle cx="12" cy="12" r="10"/>
                                        <line x1="15" y1="9" x2="9" y2="15"/>
                                        <line x1="9" y1="9" x2="15" y2="15"/>
                                    </svg>
                                    <span>Batalkan Persetujuan</span>
                                </button>
                            </div>
                        </template>

                        <template x-if="booking.status === 'returned'">
                            <button type="button"
                                    @click="openVerifyReturnModal(booking)"
                                    class="px-4 py-2 bg-cyan-600 hover:bg-cyan-700 text-white font-bold rounded-xl text-xs shadow-xs inline-flex items-center gap-1.5 transition cursor-pointer">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>
                                    <rect x="8" y="2" width="8" height="4" rx="1" ry="1"/>
                                    <path d="m9 14 2 2 4-4"/>
                                </svg>
                                <span>Tinjau Kepulangan</span>
                            </button>
                        </template>
                    @endif

                    {{-- 8. APPROVER: SETUJUI PERMOHONAN (WAITING) & SAHKAN PENGEMBALIAN (CHECKED) --}}
                    @if (Auth::user()->role === 'approver')
                        <template x-if="booking.status === 'waiting'">
                            <button type="button"
                                    @click="openApproverModal(booking, 'waiting')"
                                    class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl text-xs shadow-xs inline-flex items-center gap-1.5 transition cursor-pointer">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>
                                    <rect x="8" y="2" width="8" height="4" rx="1" ry="1"/>
                                    <path d="m9 14 2 2 4-4"/>
                                </svg>
                                <span>Tinjau &amp; Setujui</span>
                            </button>
                        </template>

                        <template x-if="booking.status === 'checked'">
                            <button type="button"
                                    @click="openApproverModal(booking, 'checked')"
                                    class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-xs shadow-xs inline-flex items-center gap-1.5 transition cursor-pointer">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                    <polyline points="14 2 14 8 20 8"/>
                                    <path d="m9 15 2 2 4-4"/>
                                </svg>
                                <span>Sahkan Pengembalian</span>
                            </button>
                        </template>
                    @endif

                    {{-- 9. PEMOHON: BATALKAN PENGAJUAN (PENDING / WAITING / APPROVED) --}}
                    <template x-if="Number(booking.user_id) === currentUserId && ['pending', 'waiting', 'approved'].includes(booking.status)">
                        <button type="button"
                                @click="openCancelBookingModal(booking)"
                                class="px-3.5 py-2 bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 font-bold rounded-xl text-xs inline-flex items-center gap-1.5 transition cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-amber-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"/>
                                <line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/>
                            </svg>
                            <span>Batalkan Pengajuan</span>
                        </button>
                    </template>

                    {{-- 10. DETAIL RUTE & TIM --}}
                    <button type="button"
                            @click="openRouteDetailModal(booking)"
                            class="px-3.5 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-xl text-xs inline-flex items-center gap-1.5 transition cursor-pointer">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-indigo-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                            <polygon points="1 6 1 22 8 18 15 22 23 18 23 2 15 6 8 2 1 6"/>
                            <line x1="8" y1="2" x2="8" y2="18"/>
                            <line x1="15" y1="6" x2="15" y2="22"/>
                        </svg>
                        <span>Detail Rute &amp; Tim</span>
                    </button>
                </div>
            </div>

            {{-- MAIN CONTENT GRID (12 KOLOM) --}}
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

                {{-- ======================================================================= --}}
                {{-- KOLOM KIRI (8 KOLOM): CARD 1 - CARD 4                                   --}}
                {{-- ======================================================================= --}}
                <div class="lg:col-span-8 space-y-6">

                    {{-- CARD 1: DETAIL PERJALANAN & TUJUAN --}}
                    <div class="bg-white rounded-2xl border border-gray-200/80 shadow-xs overflow-hidden">
                        <div class="px-5 py-4 border-b border-gray-100 bg-gray-50/60 flex items-center justify-between">
                            <h3 class="text-sm font-bold text-gray-900 flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-indigo-600 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                    <polyline points="14 2 14 8 20 8"/>
                                    <line x1="16" y1="13" x2="8" y2="13"/>
                                    <line x1="16" y1="17" x2="8" y2="17"/>
                                </svg>
                                <span>Detail Perjalanan &amp; Dasar Penugasan</span>
                            </h3>
                            <span class="text-[11px] font-semibold text-gray-500">
                                Diajukan {{ $booking->created_at?->translatedFormat('d M Y, H:i') }} WIB
                            </span>
                        </div>

                        <div class="p-5 sm:p-6 space-y-5 text-xs sm:text-sm">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="p-3.5 rounded-xl bg-gray-50/80 border border-gray-200/70">
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">Nomor Surat Tugas / Nota Dinas</span>
                                    <p class="font-mono font-bold text-gray-900 mt-1 break-all">{{ $booking->letter_number ?? '-' }}</p>
                                </div>

                                <div class="p-3.5 rounded-xl bg-gray-50/80 border border-gray-200/70">
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">Jenis Durasi Perjalanan</span>
                                    <p class="font-bold text-gray-900 mt-1">
                                        {{ $booking->trip_type === 'multi_day' ? 'Lebih dari 1 Hari (Menginap)' : '1 Hari Pulang-Pergi (PP)' }}
                                    </p>
                                </div>

                                <div class="p-3.5 rounded-xl bg-gray-50/80 border border-gray-200/70">
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">Jadwal Berangkat</span>
                                    <p class="font-bold text-gray-900 mt-1">
                                        {{ $booking->start_date?->translatedFormat('l, d F Y — H:i') }} WIB
                                    </p>
                                </div>

                                <div class="p-3.5 rounded-xl bg-gray-50/80 border border-gray-200/70">
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">Estimasi Kembali</span>
                                    <p class="font-bold text-gray-900 mt-1">
                                        {{ $booking->end_date?->translatedFormat('l, d F Y — H:i') }} WIB
                                    </p>
                                </div>
                            </div>

                            <div class="space-y-3 pt-1">
                                <div>
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">Wilayah / Lokasi Tujuan</span>
                                    <p class="font-bold text-gray-900 mt-0.5 text-sm sm:text-base">{{ $booking->destination }}</p>
                                </div>

                                <div>
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">Maksud / Keperluan Kegiatan Dinas</span>
                                    <p class="text-gray-700 mt-1 leading-relaxed whitespace-pre-line bg-slate-50 p-3.5 rounded-xl border border-slate-200/70 text-xs sm:text-sm">{{ $booking->purpose }}</p>
                                </div>

                                @if (!empty($booking->vehicle_requirements))
                                    <div>
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-indigo-500 block">Catatan Kebutuhan Kendaraan dari Pemohon</span>
                                        <p class="text-indigo-950 mt-1 leading-relaxed bg-indigo-50/60 p-3.5 rounded-xl border border-indigo-200/70 text-xs">{{ $booking->vehicle_requirements }}</p>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- CARD 2: INFORMASI ARMADA KENDARAAN --}}
                    <div class="bg-white rounded-2xl border border-gray-200/80 shadow-xs overflow-hidden">
                        <div class="px-5 py-4 border-b border-gray-100 bg-gray-50/60 flex items-center justify-between">
                            <h3 class="text-sm font-bold text-gray-900 flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-indigo-600 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/>
                                    <circle cx="7" cy="17" r="2"/>
                                    <path d="M9 17h6"/>
                                    <circle cx="17" cy="17" r="2"/>
                                </svg>
                                <span>Informasi Armada Kendaraan</span>
                            </h3>
                            @if ($booking->vehicle)
                            <span class="text-[11px] font-bold uppercase px-2.5 py-0.5 rounded-full {{ $booking->vehicle->type === 'monitoring' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-indigo-50 text-indigo-700 border border-indigo-200' }}">
                                {{ $booking->vehicle->type === 'monitoring' ? 'Monitoring' : 'Operasional' }}
                            </span>
                            @endif
                        </div>

                        <div class="p-5 sm:p-6">
                            @if ($booking->vehicle)
                                <div class="flex flex-col sm:flex-row items-start sm:items-center gap-5">
                                    {{-- Foto Armada --}}
                                    <div class="relative w-full sm:w-44 h-32 rounded-xl bg-gray-100 border border-gray-200 overflow-hidden shrink-0 group">
                                        @if ($booking->vehicle->photo)
                                            <img src="{{ Storage::url($booking->vehicle->photo) }}"
                                                 alt="{{ $booking->vehicle->brand }} {{ $booking->vehicle->model }}"
                                                 @click="openPhotoLightbox('{{ Storage::url($booking->vehicle->photo) }}', '{{ $booking->vehicle->brand }} {{ $booking->vehicle->model }} ({{ $booking->vehicle->plate_number }})')"
                                                 class="w-full h-full object-cover cursor-zoom-in group-hover:scale-105 transition duration-300">
                                        @else
                                            <div class="w-full h-full flex flex-col items-center justify-center text-gray-400 bg-gray-50 gap-1">
                                                <svg class="w-8 h-8 stroke-1.5 fill-none stroke-current" viewBox="0 0 24 24">
                                                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                                                    <circle cx="8.5" cy="8.5" r="1.5"/>
                                                    <polyline points="21 15 16 10 5 21"/>
                                                </svg>
                                                <span class="text-[10px] font-medium">Tanpa Foto Armada</span>
                                            </div>
                                        @endif

                                        @if ($booking->vehicle->code)
                                            <span class="absolute top-0 left-0 bg-gray-900/85 text-white text-[10px] font-mono font-extrabold px-2 py-0.5 rounded-br-lg">
                                                {{ $booking->vehicle->code }}
                                            </span>
                                        @endif
                                    </div>

                                    {{-- Spesifikasi Armada --}}
                                    <div class="flex-1 space-y-2.5 min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h4 class="font-extrabold text-base sm:text-lg text-gray-900">
                                                {{ $booking->vehicle->brand }} {{ $booking->vehicle->model }}
                                            </h4>
                                            <span class="px-2.5 py-0.5 rounded-lg bg-gray-900 text-white font-mono text-xs font-bold">
                                                {{ $booking->vehicle->plate_number }}
                                            </span>
                                        </div>

                                        <div class="flex flex-wrap items-center gap-2 text-xs">
                                            <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 font-semibold border border-slate-200">
                                                Tipe: {{ ucfirst((string) ($booking->vehicle->type ?? 'Operasional')) }}
                                            </span>
                                            <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 font-semibold border border-slate-200 uppercase">
                                                Penggerak: {{ $booking->vehicle->drivetrain ?? '2WD' }}
                                            </span>
                                            @if ($booking->vehicle->capacity)
                                                <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 font-semibold border border-slate-200">
                                                    Kapasitas: {{ $booking->vehicle->capacity }} Kursi
                                                </span>
                                            @endif
                                        </div>

                                        @if ($booking->vehicle->status === 'maintenance' && in_array($booking->status, ['waiting', 'approved'], true))
                                            <div class="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-semibold flex items-center gap-2">
                                                <svg class="w-4 h-4 text-amber-600 shrink-0 fill-none stroke-current stroke-2" viewBox="0 0 24 24">
                                                    <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/>
                                                    <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                                                </svg>
                                                <span>Unit ini sedang berstatus Maintenance/Servis. Admin Lapangan dapat melakukan Re-assign unit pengganti.</span>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @else
                                <div class="p-6 rounded-xl bg-gray-50 border border-dashed border-gray-300 text-center space-y-1">
                                    <p class="text-xs sm:text-sm font-bold text-gray-700">Armada Kendaraan Belum Dialokasikan</p>
                                    <p class="text-xs text-gray-500">Menunggu verifikasi dan penetapan unit kendaraan oleh Admin Lapangan.</p>
                                </div>
                            @endif
                        </div>
                    </div>

                    {{-- CARD 3: INFORMASI PEMOHON, PENGEMUDI & TIM PERJALANAN (DENGAN FOTO PROFIL) --}}
                    <div class="bg-white rounded-2xl border border-gray-200/80 shadow-xs overflow-hidden">
                        <div class="px-5 py-4 border-b border-gray-100 bg-gray-50/60 flex items-center justify-between">
                            <h3 class="text-sm font-bold text-gray-900 flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-indigo-600 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                                    <circle cx="9" cy="7" r="4"/>
                                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                                    <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                                </svg>
                                <span>Pemohon, Pengemudi &amp; Anggota Tim Perjalanan</span>
                            </h3>
                            <span class="text-[11px] font-semibold text-gray-500">
                                Total {{ 1 + $resolvedParticipants->count() }} Personel
                            </span>
                        </div>

                        <div class="p-5 sm:p-6 space-y-5">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                                {{-- 1. KARTU PEMOHON UTAMA --}}
                                @php
                                    $pemohon = $booking->user;
                                    $pemohonInitials = $makeInitials($pemohon?->name);
                                    $pemohonWa = $pemohon?->phone ? preg_replace('/[^0-9]/', '', $pemohon->phone) : null;
                                    if ($pemohonWa && str_starts_with($pemohonWa, '0')) {
                                        $pemohonWa = '62' . substr($pemohonWa, 1);
                                    }
                                @endphp
                                <div class="p-4 rounded-2xl border border-indigo-100 bg-indigo-50/30 flex flex-col justify-between gap-3">
                                    <div class="flex items-start gap-3.5">
                                        {{-- Foto Profil / Inisial Pemohon --}}
                                        <div x-data="{ imgError: false }" class="relative shrink-0">
                                            @if ($pemohon?->profile_photo)
                                                <img x-show="!imgError"
                                                     src="{{ $pemohon->profile_photo_url }}"
                                                     alt="{{ $pemohon->name }}"
                                                     x-on:error="imgError = true"
                                                     class="w-12 h-12 rounded-full object-cover border-2 border-indigo-200 shadow-2xs bg-white">
                                            @endif
                                            <div @if ($pemohon?->profile_photo) x-show="imgError" x-cloak @endif
                                                 class="w-12 h-12 rounded-full bg-indigo-600 text-white font-extrabold text-sm flex items-center justify-center border-2 border-indigo-200 shadow-2xs select-none">
                                                {{ $pemohonInitials }}
                                            </div>
                                        </div>

                                        <div class="min-w-0 flex-1 space-y-0.5">
                                            <span class="inline-block px-2 py-0.5 rounded-md bg-indigo-100 text-indigo-700 text-[10px] font-extrabold uppercase tracking-wider">
                                                Pemohon Utama
                                            </span>
                                            <h4 class="font-bold text-sm text-gray-900 truncate pt-0.5">
                                                {{ $pemohon?->name ?? '-' }}
                                            </h4>
                                            <p class="text-[11px] text-gray-600 font-mono">
                                                NIP: {{ $pemohon?->nip ?? '-' }}
                                            </p>
                                            <p class="text-[11px] text-gray-500 truncate">
                                                {{ $pemohon?->department ?? 'Unit Kerja / Seksi' }}
                                            </p>
                                        </div>
                                    </div>

                                    @if ($pemohonWa)
                                        <div class="pt-2 border-t border-indigo-100/80 flex items-center justify-between text-xs">
                                            <span class="text-gray-500 font-mono text-[11px]">{{ $pemohon->phone }}</span>
                                            <a href="https://wa.me/{{ $pemohonWa }}" target="_blank" rel="noopener"
                                               class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] inline-flex items-center gap-1.5 transition shadow-2xs">
                                                <svg class="w-3.5 h-3.5 fill-none stroke-current stroke-2" viewBox="0 0 24 24">
                                                    <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                                                </svg>
                                                <span>Chat WA</span>
                                            </a>
                                        </div>
                                    @endif
                                </div>

                                {{-- 2. KARTU PENGEMUDI / DRIVER DITUNJUK --}}
                                @php
                                    $driver = $booking->driver;
                                    $driverInitials = $makeInitials($driver?->name);
                                    $driverWa = $driver?->phone ? preg_replace('/[^0-9]/', '', $driver->phone) : null;
                                    if ($driverWa && str_starts_with($driverWa, '0')) {
                                        $driverWa = '62' . substr($driverWa, 1);
                                    }
                                @endphp
                                <div class="p-4 rounded-2xl border border-emerald-100 bg-emerald-50/30 flex flex-col justify-between gap-3">
                                    @if ($driver)
                                        <div class="flex items-start gap-3.5">
                                            {{-- Foto Profil / Inisial Driver --}}
                                            <div x-data="{ imgError: false }" class="relative shrink-0">
                                                @if ($driver->profile_photo)
                                                    <img x-show="!imgError"
                                                         src="{{ $driver->profile_photo_url }}"
                                                         alt="{{ $driver->name }}"
                                                         x-on:error="imgError = true"
                                                         class="w-12 h-12 rounded-full object-cover border-2 border-emerald-200 shadow-2xs bg-white">
                                                @endif
                                                <div @if ($driver->profile_photo) x-show="imgError" x-cloak @endif
                                                     class="w-12 h-12 rounded-full bg-emerald-600 text-white font-extrabold text-sm flex items-center justify-center border-2 border-emerald-200 shadow-2xs select-none">
                                                    {{ $driverInitials }}
                                                </div>
                                            </div>

                                            <div class="min-w-0 flex-1 space-y-0.5">
                                                <span class="inline-block px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[10px] font-extrabold uppercase tracking-wider">
                                                    {{ $driver->role === 'driver' ? 'Driver Operasional' : 'Pengemudi Ditunjuk (Tim)' }}
                                                </span>
                                                <h4 class="font-bold text-sm text-gray-900 truncate pt-0.5">
                                                    {{ $driver->name }}
                                                </h4>
                                                <p class="text-[11px] text-gray-600 font-mono">
                                                    NIP: {{ $driver->nip ?? '-' }}
                                                </p>
                                                <p class="text-[11px] text-gray-500 truncate">
                                                    {{ $driver->department ?? 'Pengemudi Dinas' }}
                                                </p>
                                            </div>
                                        </div>

                                        @if ($driverWa)
                                            <div class="pt-2 border-t border-emerald-100/80 flex items-center justify-between text-xs">
                                                <span class="text-gray-500 font-mono text-[11px]">{{ $driver->phone }}</span>
                                                <a href="https://wa.me/{{ $driverWa }}" target="_blank" rel="noopener"
                                                   class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] inline-flex items-center gap-1.5 transition shadow-2xs">
                                                    <svg class="w-3.5 h-3.5 fill-none stroke-current stroke-2" viewBox="0 0 24 24">
                                                        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                                                    </svg>
                                                    <span>Chat WA</span>
                                                </a>
                                            </div>
                                        @endif
                                    @else
                                        <div class="h-full flex flex-col items-center justify-center text-center py-4 space-y-1">
                                            <span class="px-2.5 py-0.5 rounded-md bg-gray-100 text-gray-600 text-[10px] font-bold uppercase">
                                                Pengemudi / Driver
                                            </span>
                                            <p class="text-xs font-bold text-gray-700 pt-1">Belum Ditunjuk</p>
                                            <p class="text-[11px] text-gray-500">Akan ditetapkan saat verifikasi Admin Lapangan.</p>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            {{-- 3. DAFTAR ANGGOTA TIM / PENUMPANG --}}
                            <div class="space-y-2.5 pt-1">
                                <h4 class="text-xs font-bold uppercase tracking-wider text-gray-500">
                                    Anggota Tim / Penumpang Dinas ({{ $resolvedParticipants->count() }})
                                </h4>

                                @if ($resolvedParticipants->isNotEmpty())
                                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                                        @foreach ($resolvedParticipants as $member)
                                            @php
                                                $memberInitials = $makeInitials($member->name);
                                            @endphp
                                            <div class="p-3 rounded-xl border border-gray-200/80 bg-gray-50/60 flex items-center gap-3 min-w-0">
                                                {{-- Foto Profil / Inisial Anggota Tim --}}
                                                <div x-data="{ imgError: false }" class="shrink-0">
                                                    @if ($member->profile_photo)
                                                        <img x-show="!imgError"
                                                             src="{{ $member->profile_photo_url }}"
                                                             alt="{{ $member->name }}"
                                                             x-on:error="imgError = true"
                                                             class="w-9 h-9 rounded-full object-cover border border-gray-200 bg-white">
                                                    @endif
                                                    <div @if ($member->profile_photo) x-show="imgError" x-cloak @endif
                                                         class="w-9 h-9 rounded-full bg-slate-200 text-slate-700 font-extrabold text-xs flex items-center justify-center border border-slate-300 select-none">
                                                        {{ $memberInitials }}
                                                    </div>
                                                </div>

                                                <div class="min-w-0 flex-1">
                                                    <p class="text-xs font-bold text-gray-900 truncate">{{ $member->name }}</p>
                                                    <p class="text-[10px] text-gray-500 truncate">
                                                        {{ $member->department ?? ($member->nip ? 'NIP. ' . $member->nip : 'Pegawai') }}
                                                    </p>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="text-xs text-gray-500 italic bg-gray-50 p-3 rounded-xl border border-gray-200/70">
                                        Tidak ada anggota tim tambahan (hanya pemohon utama).
                                    </p>
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- CARD 4: LOG OPERASIONAL & INSPEKSI CHECKLIST (KEBERANGKATAN & KEPULANGAN) --}}
                    <div class="bg-white rounded-2xl border border-gray-200/80 shadow-xs overflow-hidden">
                        <div class="px-5 py-4 border-b border-gray-100 bg-gray-50/60 flex items-center justify-between">
                            <h3 class="text-sm font-bold text-gray-900 flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-indigo-600 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M9 11l3 3L22 4"/>
                                    <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
                                </svg>
                                <span>Log Perjalanan &amp; Inspeksi Checklist Armada</span>
                            </h3>
                        </div>

                        <div class="p-5 sm:p-6 space-y-6">
                            @if ($log || $startChecklist || $endChecklist)
                                {{-- Ringkasan Waktu & BBM --}}
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    {{-- Blok Keberangkatan --}}
                                    <div class="p-4 rounded-2xl bg-emerald-50/50 border border-emerald-200/80 space-y-2.5">
                                        <div class="flex items-center justify-between">
                                            <span class="text-xs font-extrabold uppercase tracking-wider text-emerald-800">
                                                1. Inspeksi Keberangkatan
                                            </span>
                                            @if ($log?->start_fuel_level)
                                                <span class="px-2.5 py-0.5 rounded-full bg-emerald-600 text-white text-[11px] font-bold">
                                                    BBM Awal: {{ $log->start_fuel_level }}
                                                </span>
                                            @endif
                                        </div>

                                        <p class="text-[11px] text-gray-600">
                                            Waktu Cek:
                                            <strong class="text-gray-900">
                                                {{ ($log?->checked_out_at ?? $startChecklist?->created_at)?->translatedFormat('d M Y, H:i') ?? '-' }} WIB
                                            </strong>
                                        </p>

                                        @if ($startNote)
                                            <div class="p-2.5 rounded-xl bg-white border border-emerald-200 text-xs text-gray-800">
                                                <span class="text-[10px] font-bold uppercase text-emerald-700 block mb-0.5">Catatan Kondisi Awal:</span>
                                                <p class="whitespace-pre-line">{{ $startNote }}</p>
                                            </div>
                                        @endif

                                        {{-- Item Checklist Awal --}}
                                        @if ($startItems->isNotEmpty())
                                            <div class="space-y-1 pt-1">
                                                <span class="text-[10px] font-bold uppercase text-gray-500 block">Hasil Pengecekan Awal:</span>
                                                <div class="grid grid-cols-1 gap-1">
                                                    @foreach ($startItems as $item)
                                                        @php
                                                            $itemName = is_array($item) ? ($item['name'] ?? $item['label'] ?? '-') : (string) $item;
                                                            $itemOk   = is_array($item) ? (bool) ($item['is_checked'] ?? $item['checked'] ?? $item['status'] ?? $item['is_ok'] ?? true) : true;
                                                        @endphp
                                                        <div class="flex items-center justify-between text-[11px] bg-white/90 px-2.5 py-1.5 rounded-lg border border-emerald-100">
                                                            <span class="text-gray-700 font-medium">{{ $itemName }}</span>
                                                            <span class="font-bold {{ $itemOk ? 'text-emerald-600' : 'text-rose-600' }}">
                                                                {{ $itemOk ? 'Baik / Lengkap' : 'Perlu Perhatian' }}
                                                            </span>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endif

                                        {{-- Foto Bukti Keberangkatan --}}
                                        @if ($startPhotos->isNotEmpty())
                                            <div class="pt-1 space-y-1.5">
                                                <span class="text-[10px] font-bold uppercase text-gray-500 block">Foto Bukti Keberangkatan:</span>
                                                <div class="grid grid-cols-3 gap-2">
                                                    @foreach ($startPhotos as $idx => $photoPath)
                                                        <button type="button"
                                                                @click="openPhotoLightbox('{{ Storage::url($photoPath) }}', 'Foto Bukti Keberangkatan #{{ $idx + 1 }}')"
                                                                class="aspect-square rounded-xl overflow-hidden border border-emerald-200 bg-white group focus:outline-none">
                                                            <img src="{{ Storage::url($photoPath) }}"
                                                                 alt="Bukti Keberangkatan {{ $idx + 1 }}"
                                                                 class="w-full h-full object-cover group-hover:scale-105 transition">
                                                        </button>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endif
                                    </div>

                                    {{-- Blok Kepulangan --}}
                                    <div class="p-4 rounded-2xl bg-purple-50/50 border border-purple-200/80 space-y-2.5">
                                        <div class="flex items-center justify-between">
                                            <span class="text-xs font-extrabold uppercase tracking-wider text-purple-800">
                                                2. Inspeksi Kepulangan
                                            </span>
                                            @if ($log?->end_fuel_level)
                                                <span class="px-2.5 py-0.5 rounded-full bg-purple-600 text-white text-[11px] font-bold">
                                                    BBM Akhir: {{ $log->end_fuel_level }}
                                                </span>
                                            @endif
                                        </div>

                                        @if ($log?->checked_in_at || $endChecklist)
                                            <p class="text-[11px] text-gray-600">
                                                Waktu Cek:
                                                <strong class="text-gray-900">
                                                    {{ ($log?->checked_in_at ?? $endChecklist?->created_at)?->translatedFormat('d M Y, H:i') ?? '-' }} WIB
                                                </strong>
                                            </p>

                                            @if ($endNote)
                                                <div class="p-2.5 rounded-xl bg-white border border-purple-200 text-xs text-gray-800">
                                                    <span class="text-[10px] font-bold uppercase text-purple-700 block mb-0.5">Catatan Kondisi Kepulangan:</span>
                                                    <p class="whitespace-pre-line">{{ $endNote }}</p>
                                                </div>
                                            @endif

                                            {{-- Item Checklist Akhir --}}
                                            @if ($endItems->isNotEmpty())
                                                <div class="space-y-1 pt-1">
                                                    <span class="text-[10px] font-bold uppercase text-gray-500 block">Hasil Pengecekan Akhir:</span>
                                                    <div class="grid grid-cols-1 gap-1">
                                                        @foreach ($endItems as $item)
                                                            @php
                                                                $itemName = is_array($item) ? ($item['name'] ?? $item['label'] ?? '-') : (string) $item;
                                                                $itemOk   = is_array($item) ? (bool) ($item['is_checked'] ?? $item['checked'] ?? $item['status'] ?? $item['is_ok'] ?? true) : true;
                                                            @endphp
                                                            <div class="flex items-center justify-between text-[11px] bg-white/90 px-2.5 py-1.5 rounded-lg border border-purple-100">
                                                                <span class="text-gray-700 font-medium">{{ $itemName }}</span>
                                                                <span class="font-bold {{ $itemOk ? 'text-emerald-600' : 'text-rose-600' }}">
                                                                    {{ $itemOk ? 'Baik / Lengkap' : 'Perlu Perhatian' }}
                                                                </span>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            @endif

                                            {{-- Foto Bukti Kepulangan --}}
                                            @if ($endPhotos->isNotEmpty())
                                                <div class="pt-1 space-y-1.5">
                                                    <span class="text-[10px] font-bold uppercase text-gray-500 block">Foto Bukti Kepulangan:</span>
                                                    <div class="grid grid-cols-3 gap-2">
                                                        @foreach ($endPhotos as $idx => $photoPath)
                                                            <button type="button"
                                                                    @click="openPhotoLightbox('{{ Storage::url($photoPath) }}', 'Foto Bukti Kepulangan #{{ $idx + 1 }}')"
                                                                    class="aspect-square rounded-xl overflow-hidden border border-purple-200 bg-white group focus:outline-none">
                                                                <img src="{{ Storage::url($photoPath) }}"
                                                                     alt="Bukti Kepulangan {{ $idx + 1 }}"
                                                                     class="w-full h-full object-cover group-hover:scale-105 transition">
                                                            </button>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            @endif
                                        @else
                                            <div class="py-8 text-center">
                                                <p class="text-xs text-gray-500 italic">Log dan checklist kepulangan belum diisi.</p>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @else
                                <div class="p-6 rounded-xl bg-gray-50 border border-dashed border-gray-300 text-center space-y-1">
                                    <p class="text-xs sm:text-sm font-bold text-gray-700">Belum Ada Data Log &amp; Checklist Perjalanan</p>
                                    <p class="text-xs text-gray-500">Log keberangkatan dan pengembalian akan muncul setelah pengemudi mengisi checklist armada.</p>
                                </div>
                            @endif
                        </div>
                    </div>

                </div>

                {{-- ======================================================================= --}}
                {{-- KOLOM KANAN (4 KOLOM): CARD 5 (TIMELINE) & CARD 6 (CATATAN & DOKUMEN)   --}}
                {{-- ======================================================================= --}}
                <div class="lg:col-span-4 space-y-6">

                    {{-- CARD 5: RIWAYAT AKTIVITAS & JEJAK WAKTU PROSES (TIMELINE VERTIKAL) --}}
                    @if (!empty($timelineEvents))
                        <div class="bg-white rounded-2xl border border-gray-200/80 shadow-xs overflow-hidden">
                            <div class="px-5 py-4 border-b border-gray-100 bg-gray-50/60 flex items-center justify-between">
                                <h3 class="text-sm font-bold text-gray-900 flex items-center gap-2">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-indigo-600 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                        <circle cx="12" cy="12" r="10"/>
                                        <polyline points="12 6 12 12 16 14"/>
                                    </svg>
                                    <span>Riwayat &amp; Jejak Waktu Proses</span>
                                </h3>
                                <span class="text-[11px] font-semibold text-gray-500">
                                    {{ collect($timelineEvents)->where('state', 'done')->count() }}/{{ count($timelineEvents) }} Tahap
                                </span>
                            </div>

                            <div class="p-5">
                                <ol class="relative border-s-2 border-gray-200 ms-2.5 space-y-5">
                                    @foreach ($timelineEvents as $event)
                                        @php
                                            $dotClasses = match($event['state']) {
                                                'done'     => 'bg-emerald-500 ring-4 ring-emerald-50 text-white',
                                                'current'  => 'bg-indigo-600 ring-4 ring-indigo-100 text-white animate-pulse',
                                                'rejected' => 'bg-rose-600 ring-4 ring-rose-100 text-white',
                                                'canceled' => 'bg-gray-500 ring-4 ring-gray-100 text-white',
                                                default    => 'bg-white border-2 border-gray-300 text-gray-400',
                                            };

                                            $titleClasses = match($event['state']) {
                                                'done'     => 'text-gray-900',
                                                'current'  => 'text-indigo-700',
                                                'rejected' => 'text-rose-700',
                                                'canceled' => 'text-gray-700',
                                                default    => 'text-gray-400',
                                            };
                                        @endphp

                                        <li class="ms-5 relative">
                                            <span class="absolute -start-[29px] top-0.5 flex items-center justify-center w-5 h-5 rounded-full {{ $dotClasses }}">
                                                @if ($event['state'] === 'done')
                                                    <svg class="w-3 h-3 fill-none stroke-current stroke-2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                        <polyline points="20 6 9 17 4 12"/>
                                                    </svg>
                                                @elseif ($event['state'] === 'rejected' || $event['state'] === 'canceled')
                                                    <svg class="w-3 h-3 fill-none stroke-current stroke-2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                        <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                                                    </svg>
                                                @elseif ($event['state'] === 'current')
                                                    <span class="w-2 h-2 rounded-full bg-white"></span>
                                                @else
                                                    <span class="w-1.5 h-1.5 rounded-full bg-gray-300"></span>
                                                @endif
                                            </span>

                                            <div class="flex flex-wrap items-center justify-between gap-1">
                                                <h4 class="text-xs font-bold leading-snug {{ $titleClasses }}">
                                                    {{ $event['title'] }}
                                                </h4>

                                                @if ($event['state'] === 'current')
                                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                        Tahap Saat Ini
                                                    </span>
                                                @elseif ($event['state'] === 'rejected')
                                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-rose-50 text-rose-700 border border-rose-200">
                                                        Ditolak
                                                    </span>
                                                @elseif ($event['state'] === 'canceled')
                                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-gray-100 text-gray-700 border border-gray-300">
                                                        Dibatalkan
                                                    </span>
                                                @endif
                                            </div>

                                            @if ($event['state'] !== 'upcoming')
                                                <div class="mt-1 space-y-0.5 text-[11px] text-gray-600">
                                                    @if (!empty($event['actor']))
                                                        <p class="font-medium text-gray-700">
                                                            {{ $event['actor'] }}
                                                            <span class="text-gray-400 font-normal">({{ $event['role_label'] }})</span>
                                                        </p>
                                                    @endif

                                                    @if (!empty($event['timestamp']))
                                                        <p class="text-[10px] text-gray-500 flex items-center gap-1">
                                                            <span>{{ \Carbon\Carbon::parse($event['timestamp'])->translatedFormat('d M Y, H:i') }} WIB</span>
                                                            <span>&bull;</span>
                                                            <span>{{ \Carbon\Carbon::parse($event['timestamp'])->diffForHumans() }}</span>
                                                        </p>
                                                    @elseif ($event['state'] === 'current')
                                                        <p class="text-[10px] text-indigo-600 font-medium">Menunggu tindakan {{ $event['role_label'] }}...</p>
                                                    @endif

                                                    @if (!empty($event['meta']))
                                                        <p class="text-[10px] font-semibold text-gray-600 bg-gray-100 inline-block px-2 py-0.5 rounded-md mt-1">
                                                            {{ $event['meta'] }}
                                                        </p>
                                                    @endif
                                                </div>

                                                @if (!empty($event['note']))
                                                    <div class="mt-2 p-2.5 rounded-xl border text-[11px] leading-relaxed {{ in_array($event['state'], ['rejected', 'canceled']) ? 'bg-rose-50/80 border-rose-200 text-rose-900' : 'bg-amber-50/70 border-amber-200/80 text-gray-800' }}">
                                                        <span class="text-[10px] font-bold uppercase tracking-wider block mb-0.5 {{ in_array($event['state'], ['rejected', 'canceled']) ? 'text-rose-700' : 'text-amber-800' }}">
                                                            {{ $event['note_label'] ?? 'Catatan' }}:
                                                        </span>
                                                        <p class="whitespace-pre-line">{{ $event['note'] }}</p>
                                                    </div>
                                                @endif
                                            @else
                                                <p class="mt-0.5 text-[10px] text-gray-400">Menunggu tahapan sebelumnya ({{ $event['role_label'] }})</p>
                                            @endif
                                        </li>
                                    @endforeach
                                </ol>
                            </div>
                        </div>
                    @endif

                    {{-- CARD 6: CATATAN VERIFIKASI & BERKAS DOKUMEN CETAK --}}
                    <div class="bg-white rounded-2xl border border-gray-200/80 shadow-xs overflow-hidden">
                        <div class="px-5 py-4 border-b border-gray-100 bg-gray-50/60">
                            <h3 class="text-sm font-bold text-gray-900 flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-indigo-600 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/>
                                </svg>
                                <span>Catatan Verifikasi &amp; Berkas Cetak</span>
                            </h3>
                        </div>

                        <div class="p-5 space-y-4 text-xs">
                            {{-- Ringkasan Catatan Peran (Terpisah Tanpa Saling Menimpa) --}}
                            @php
                                $hasAnyNote = $booking->admin_note
                                    || $booking->approver_note
                                    || $log?->admin_verification_notes
                                    || $booking->return_approver_note
                                    || $booking->cancel_reason;
                            @endphp

                            @if ($hasAnyNote)
                                <div class="space-y-2.5">
                                    @if ($booking->admin_note)
                                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                                            <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-600 block mb-0.5">
                                                Catatan Admin Lapangan
                                            </span>
                                            <p class="text-gray-800 whitespace-pre-line leading-relaxed">{{ $booking->admin_note }}</p>
                                        </div>
                                    @endif

                                    @if ($booking->approver_note)
                                        <div class="p-3 rounded-xl bg-indigo-50/60 border border-indigo-200/80">
                                            <span class="text-[10px] font-extrabold uppercase tracking-wider text-indigo-700 block mb-0.5">
                                                Catatan Persetujuan Approver
                                            </span>
                                            <p class="text-gray-800 whitespace-pre-line leading-relaxed">{{ $booking->approver_note }}</p>
                                        </div>
                                    @endif

                                    @if ($log?->admin_verification_notes)
                                        <div class="p-3 rounded-xl bg-cyan-50/60 border border-cyan-200/80">
                                            <span class="text-[10px] font-extrabold uppercase tracking-wider text-cyan-800 block mb-0.5">
                                                Catatan Verifikasi Fisik Kepulangan
                                            </span>
                                            <p class="text-gray-800 whitespace-pre-line leading-relaxed">{{ $log->admin_verification_notes }}</p>
                                        </div>
                                    @endif

                                    @if ($booking->return_approver_note)
                                        <div class="p-3 rounded-xl bg-teal-50/60 border border-teal-200/80">
                                            <span class="text-[10px] font-extrabold uppercase tracking-wider text-teal-800 block mb-0.5">
                                                Catatan Pengesahan Akhir Approver
                                            </span>
                                            <p class="text-gray-800 whitespace-pre-line leading-relaxed">{{ $booking->return_approver_note }}</p>
                                        </div>
                                    @endif

                                    @if ($booking->cancel_reason)
                                        <div class="p-3 rounded-xl bg-rose-50 border border-rose-200">
                                            <span class="text-[10px] font-extrabold uppercase tracking-wider text-rose-700 block mb-0.5">
                                                Alasan Pembatalan
                                            </span>
                                            <p class="text-rose-900 whitespace-pre-line leading-relaxed">{{ $booking->cancel_reason }}</p>
                                        </div>
                                    @endif
                                </div>
                            @else
                                <p class="text-[11px] text-gray-500 italic bg-gray-50 p-3 rounded-xl border border-gray-200/70">
                                    Belum ada catatan administratif tambahan.
                                </p>
                            @endif

                            {{-- Daftar Berkas Lampiran & Dokumen PDF BAST --}}
                            <div class="space-y-2 pt-2 border-t border-gray-100">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">
                                    Dokumen Lampiran &amp; Berita Acara (PDF)
                                </span>

                                {{-- 1. Berkas Surat Tugas / Nota Dinas Awal --}}
                                @if ($booking->letter_file)
                                    <a href="{{ route('bookings.files.letter', $booking) }}" target="_blank"
                                    class="w-full p-3 rounded-xl border border-gray-200 hover:border-indigo-300 hover:bg-indigo-50/40 flex items-center justify-between gap-2 transition group">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <span class="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 border border-rose-200 flex items-center justify-center font-extrabold text-[10px] shrink-0">
                                                PDF
                                            </span>
                                            <div class="min-w-0">
                                                <p class="font-bold text-gray-900 group-hover:text-indigo-700 truncate">
                                                    Dokumen Dasar ({{ $booking->letter_type === 'nota_dinas' ? 'Nota Dinas' : 'Surat Tugas' }})
                                                </p>
                                                <p class="text-[10px] text-gray-500">Lampiran resmi pemohon</p>
                                            </div>
                                        </div>
                                        <span class="text-[11px] font-bold text-indigo-600 shrink-0">Buka &rarr;</span>
                                    </a>
                                @endif

                                {{-- 2. Surat Tugas Susulan (Jika Ada) --}}
                                @if ($booking->return_letter_file)
                                    <a href="{{ route('bookings.files.return_letter', $booking) }}" target="_blank"
                                    class="w-full p-3 rounded-xl border border-gray-200 hover:border-indigo-300 hover:bg-indigo-50/40 flex items-center justify-between gap-2 transition group">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <span class="w-8 h-8 rounded-lg bg-amber-50 text-amber-700 border border-amber-200 flex items-center justify-center font-extrabold text-[10px] shrink-0">
                                                PDF
                                            </span>
                                            <div class="min-w-0">
                                                <p class="font-bold text-gray-900 group-hover:text-indigo-700 truncate">
                                                    Surat Tugas Susulan ({{ $booking->return_letter_number ?? 'Perpanjangan' }})
                                                </p>
                                                <p class="text-[10px] text-gray-500">Lampiran tambahan kepulangan</p>
                                            </div>
                                        </div>
                                        <span class="text-[11px] font-bold text-indigo-600 shrink-0">Buka &rarr;</span>
                                    </a>
                                @endif

                                {{-- 3. Formulir Permohonan Peminjaman --}}
                                <a href="{{ route('bookings.pdf.permohonan', $booking) }}" target="_blank"
                                class="w-full p-3 rounded-xl border border-gray-200 hover:border-indigo-300 hover:bg-indigo-50/40 flex items-center justify-between gap-2 transition group">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <span class="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-600 border border-indigo-200 flex items-center justify-center font-extrabold text-[10px] shrink-0">
                                            FORM
                                        </span>
                                        <div class="min-w-0">
                                            <p class="font-bold text-gray-900 group-hover:text-indigo-700 truncate">
                                                Formulir Permohonan Peminjaman
                                            </p>
                                            <p class="text-[10px] text-gray-500">Dokumen pengajuan &amp; alokasi</p>
                                        </div>
                                    </div>
                                    <span class="text-[11px] font-bold text-indigo-600 shrink-0">Unduh &rarr;</span>
                                </a>

                                {{-- 4. BAST Peminjaman Kendaraan Dinas --}}
                                @if (in_array($booking->status, ['waiting', 'approved', 'trip_started', 'on_trip', 'trip_completed', 'returned', 'checked', 'completed']) && Route::has('bookings.pdf.bast_peminjaman'))
                                    <a href="{{ route('bookings.pdf.bast_peminjaman', $booking) }}" target="_blank"
                                    class="w-full p-3 rounded-xl border border-emerald-200 bg-emerald-50/40 hover:bg-emerald-50 flex items-center justify-between gap-2 transition group">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <span class="w-8 h-8 rounded-lg bg-emerald-600 text-white flex items-center justify-center font-extrabold text-[10px] shrink-0">
                                                BAST
                                            </span>
                                            <div class="min-w-0">
                                                <p class="font-bold text-emerald-950 truncate">
                                                    BAST Peminjaman Kendaraan
                                                </p>
                                                <p class="text-[10px] text-emerald-700">Berita acara serah terima awal</p>
                                            </div>
                                        </div>
                                        <span class="text-[11px] font-bold text-emerald-700 shrink-0">Unduh &rarr;</span>
                                    </a>
                                @endif

                                {{-- 5. Formulir Pengembalian Kendaraan Dinas --}}
                                @if (in_array($booking->status, ['returned', 'checked', 'completed']) && Route::has('bookings.pdf.formulir_pengembalian'))
                                    <a href="{{ route('bookings.pdf.formulir_pengembalian', $booking) }}" target="_blank"
                                    class="w-full p-3 rounded-xl border border-cyan-200 bg-cyan-50/40 hover:bg-cyan-50 flex items-center justify-between gap-2 transition group">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <span class="w-8 h-8 rounded-lg bg-cyan-600 text-white flex items-center justify-center font-extrabold text-[10px] shrink-0">
                                                FORM
                                            </span>
                                            <div class="min-w-0">
                                                <p class="font-bold text-cyan-950 truncate">
                                                    Formulir Pengembalian Kendaraan
                                                </p>
                                                <p class="text-[10px] text-cyan-700">Laporan kepulangan &amp; pernyataan pemohon</p>
                                            </div>
                                        </div>
                                        <span class="text-[11px] font-bold text-cyan-700 shrink-0">Unduh &rarr;</span>
                                    </a>
                                @endif

                                {{-- 6. BAST Pengembalian Kendaraan Dinas --}}
                                @if (in_array($booking->status, ['returned', 'checked', 'completed']) && Route::has('bookings.pdf.bast_pengembalian'))
                                    <a href="{{ route('bookings.pdf.bast_pengembalian', $booking) }}" target="_blank"
                                    class="w-full p-3 rounded-xl border border-teal-200 bg-teal-50/40 hover:bg-teal-50 flex items-center justify-between gap-2 transition group">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <span class="w-8 h-8 rounded-lg bg-teal-600 text-white flex items-center justify-center font-extrabold text-[10px] shrink-0">
                                                BAST
                                            </span>
                                            <div class="min-w-0">
                                                <p class="font-bold text-teal-950 truncate">
                                                    BAST Pengembalian Kendaraan
                                                </p>
                                                <p class="text-[10px] text-teal-700">Berita acara pengembalian akhir</p>
                                            </div>
                                        </div>
                                        <span class="text-[11px] font-bold text-teal-700 shrink-0">Unduh &rarr;</span>
                                    </a>
                                @endif
                            </div>
                        </div>
                    </div>

                </div>
            </div>

        </div>

        {{-- LIGHTBOX MODAL PRATINJAU FOTO --}}
        <div x-show="photoLightbox.open"
             x-cloak
             @keydown.escape.window="photoLightbox.open = false"
             @click="photoLightbox.open = false"
             class="fixed inset-0 z-[70] bg-black/80 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="max-w-3xl w-full bg-white rounded-2xl overflow-hidden shadow-2xl" @click.stop>
                <div class="px-5 py-3.5 bg-gray-900 text-white flex items-center justify-between gap-3">
                    <p class="text-xs sm:text-sm font-bold truncate" x-text="photoLightbox.title"></p>
                    <button type="button" @click="photoLightbox.open = false" class="text-white/80 hover:text-white text-lg font-bold px-2">&times;</button>
                </div>
                <div class="bg-gray-950 flex items-center justify-center max-h-[75vh] overflow-auto">
                    <img :src="photoLightbox.url" :alt="photoLightbox.title" class="max-h-[75vh] w-auto object-contain">
                </div>
            </div>
        </div>

        {{-- IMPOR SELURUH MODAL OPERASIONAL (SELARAS DENGAN BOOKINGS/INDEX.BLADE.PHP) --}}
        @include('bookings.modals.review')
        @include('bookings.modals.approver')
        @include('bookings.modals.verify-return')
        @include('bookings.modals.route-detail')
        @include('bookings.modals.start-trip')
        @include('bookings.modals.complete-trip')
        @include('bookings.modals.sign-departure')
        @include('bookings.modals.sign-return')
        @include('bookings.modals.cancel-booking')
        @include('bookings.modals.cancel-approval')

    </div>
</x-app-layout>