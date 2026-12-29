<x-app-layout>
    <x-slot name="title">Kelola Peminjaman</x-slot>
    <x-slot name="header">
        <h2 class="font-bold text-xl text-gray-800 leading-tight">
            {{ __('Daftar Perjalanan/Peminjaman Kendaraan Dinas') }}
        </h2>
    </x-slot>
    <script>
        // Simpan data master checklist ke window global agar tidak merusak atribut x-data HTML
        window.masterChecklistsData = {!! json_encode($masterChecklists ?? []) !!};
    </script>

    <div class="pt-2 pb-8" 
        x-data="{ 
            search: '', 
            sort: 'upcoming',
            statusTab: 'all',
            bookings: {{ Illuminate\Support\Js::from($bookings->items()) }}, 
            selectedBooking: null,
            activeBooking: null,
            isLoading: false,

            vehicles: {{ Illuminate\Support\Js::from($availableVehicles) }},
            drivers: {{ Illuminate\Support\Js::from($availableDrivers) }},
            activeBookings: {{ Illuminate\Support\Js::from($activeBookings) }},
            attendances: {{ Illuminate\Support\Js::from($attendances) }},

            getStatusLabel(status) {
                const labels = {
                    'pending': 'Menunggu Review',
                    'waiting': 'Menunggu Persetujuan',
                    'approved': 'Disetujui',
                    'trip_started': 'Perjalanan Dimulai',
                    'on_trip': 'Dalam Perjalanan',
                    'trip_completed': 'Perjalanan Selesai',
                    'returned': 'Armada Dikembalikan',
                    'checked': 'Selesai Diperiksa',
                    'completed': 'Selesai',
                    'canceled': 'Dibatalkan',
                    'rejected': 'Ditolak'
                };
                return labels[status] || status;
            },

            getStatusDotClass(status) {
                const dots = {
                    'pending': 'bg-yellow-500',
                    'waiting': 'bg-amber-500',
                    'approved': 'bg-blue-500',
                    'trip_started': 'bg-emerald-500',
                    'on_trip': 'bg-purple-500',
                    'trip_completed': 'bg-violet-500',
                    'returned': 'bg-indigo-500',
                    'checked': 'bg-cyan-500',
                    'completed': 'bg-teal-500',
                    'canceled': 'bg-gray-400',
                    'rejected': 'bg-rose-500'
                };
                return dots[status] || 'bg-gray-400';
            },

            getWaitingActorHint(status) {
                const hints = {
                    'pending': 'Menunggu Admin Lapangan',
                    'waiting': 'Menunggu Approver',
                    'approved': 'Menunggu Keberangkatan',
                    'trip_started': 'Menunggu TTD Pemohon',
                    'on_trip': 'Sedang Bertugas',
                    'trip_completed': 'Menunggu TTD Pemohon',
                    'returned': 'Menunggu Cek Fisik Admin',
                    'checked': 'Menunggu Pengesahan Approver'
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

            // Cek apakah booking membutuhkan tindakan langsung dari user yang login
            needsMyAction(booking) {
                if (!booking) return false;
                const userId = {{ Auth::id() }};
                const userRole = '{{ Auth::user()->role }}';

                if (booking.status === 'rejected' && booking.user_id === userId) return true;
                if (booking.status === 'approved' && this.canOperateTrip(booking)) return true;
                if (booking.status === 'trip_started' && (booking.user_id === userId || ['admin_lap', 'admin_app'].includes(userRole))) return true;
                if (booking.status === 'on_trip' && this.canOperateTrip(booking)) return true;
                if (booking.status === 'trip_completed' && (booking.user_id === userId || ['admin_lap', 'admin_app'].includes(userRole))) return true;
                if (['admin_lap', 'admin_app'].includes(userRole) && ['pending', 'returned'].includes(booking.status)) return true;
                if (userRole === 'approver' && ['waiting', 'checked'].includes(booking.status)) return true;

                return false;
            },

            get actionNeededCount() {
                return (this.bookings || []).filter(b => this.needsMyAction(b)).length;
            },

            get filteredBookings() {
                const list = this.bookings || [];
                if (this.statusTab === 'all') return list;
                if (this.statusTab === 'action_needed') {
                    return list.filter(b => this.needsMyAction(b));
                }
                if (this.statusTab === 'in_progress') {
                    return list.filter(b => ['pending', 'waiting', 'approved', 'trip_started', 'on_trip', 'trip_completed', 'returned', 'checked'].includes(b.status));
                }
                if (this.statusTab === 'completed') {
                    return list.filter(b => b.status === 'completed');
                }
                if (this.statusTab === 'closed') {
                    return list.filter(b => ['rejected', 'canceled'].includes(b.status));
                }
                return list;
            },

            showReviewModal: false,
            reviewForm: {
                action: 'approve',
                vehicle_id: '',
                driver_id: '',
                admin_note: '',
                signaturePad: null,
                signatureData: '',
                signatureError: '',
            },

            // HELPER: Hak Akses Operasional Perjalanan (Driver, Admin, Anggota Tim)
            canOperateTrip(booking) {
                if (!booking) return false;
                const userId = {{ Auth::id() }};
                const userRole = '{{ Auth::user()->role }}';

                if (['admin_lap', 'admin_app'].includes(userRole)) return true;
                if (booking.driver_id == userId) return true;

                const participants = Array.isArray(booking.participants) ? booking.participants : [];
                return participants.includes(userId) || participants.includes(String(userId));
            },

            // HELPER: Filter Armada yang Tidak Bentrok
            getAvailableVehicles() {
                if (!this.selectedBooking) return this.vehicles;

                const reqStart = new Date(this.selectedBooking.start_date);
                const reqEnd   = new Date(this.selectedBooking.end_date);
                const currentBookingId = this.selectedBooking.id;

                return (this.vehicles || []).filter(vehicle => {
                    const isConflict = (this.activeBookings || []).some(active => {
                        if (active.id === currentBookingId) return false;
                        if (active.vehicle_id !== vehicle.id) return false;

                        const actStart = new Date(active.start_date);
                        const actEnd   = new Date(active.end_date);

                        return (reqStart <= actEnd && reqEnd >= actStart);
                    });

                    return !isConflict;
                });
            },

            // HELPER: Filter Driver yang Tidak Bentrok (Booking Aktif & Ketidakhadiran/Cuti)
            getAvailableDrivers() {
                if (!this.selectedBooking) return { primaryDrivers: this.drivers, participants: [] };

                const reqStart = new Date(this.selectedBooking.start_date);
                const reqEnd   = new Date(this.selectedBooking.end_date);
                const currentBookingId = this.selectedBooking.id;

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

                const participantsList = this.selectedBooking.participants_users || [];
                
                return {
                    primaryDrivers: freeDrivers,
                    participants: participantsList
                };
            },

            masterChecklists: window.masterChecklistsData || [],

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
            openReviewModal(booking) {
                this.selectedBooking = booking;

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
                this.completeTripForm.letter_slug = booking.letter_slug;
                this.completeTripForm.end_fuel_level = 'Full';
                
                if (booking.start_date && booking.end_date) {
                    const startDateStr = booking.start_date.substring(0, 10);
                    const endDateStr = booking.end_date.substring(0, 10);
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
                this.signReturnForm.letter_slug = booking.letter_slug;
                this.signReturnForm.return_letter_number = booking?.log?.return_letter_number || '';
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

            showCancelBookingModal: false,
            cancelBookingForm: {
                letter_slug: '',
                letter_number: ''
            },
            openCancelBookingModal(booking) {
                this.cancelBookingForm.letter_slug = booking.letter_slug;
                this.cancelBookingForm.letter_number = booking.letter_number;
                this.showCancelBookingModal = true;
            },

            showCancelApprovalModal: false,
            cancelApprovalForm: {
                letter_slug: '',
                letter_number: '',
                vehicle_name: '',
                cancel_reason: ''
            },
            openCancelApprovalModal(booking) {
                this.cancelApprovalForm.letter_slug = booking.letter_slug;
                this.cancelApprovalForm.letter_number = booking.letter_number;
                this.cancelApprovalForm.vehicle_name = booking.vehicle ? `${booking.vehicle.brand} ${booking.vehicle.model} (${booking.vehicle.plate_number})` : 'Armada Operasional';
                this.cancelApprovalForm.cancel_reason = '';
                this.showCancelApprovalModal = true;
            },

            formatDate(dateString) {
                if (!dateString) return '-';
                const date = new Date(dateString);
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
                return date.toLocaleTimeString('id-ID', {
                    hour: '2-digit',
                    minute: '2-digit'
                });
            },

            isSameDay(startStr, endStr) {
                if (!startStr || !endStr) return false;
                return startStr.substring(0, 10) === endStr.substring(0, 10);
            },

            fetchBookings() {
                this.isLoading = true;
                fetch(`/api/search/bookings?q=${encodeURIComponent(this.search)}&sort=${this.sort}`)
                    .then(res => res.json())
                    .then(data => {
                        this.bookings = data.data;
                        this.isLoading = false;
                    })
                    .catch(() => { this.isLoading = false; });
            }
        }">
        
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            
            {{-- TOOLBAR: QUICK FILTER TABS, SEARCH, SORT & CTA --}}
            <div class="bg-white rounded-2xl p-4 border border-gray-200/80 shadow-xs space-y-3.5">
                
                {{-- BARIS 1: SEARCH, SORT & TOMBOL AJUKAN --}}
                <div class="flex flex-col md:flex-row justify-between items-stretch md:items-center gap-3">
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 flex-1 max-w-2xl">
                        {{-- INPUT PENCARIAN --}}
                        <div class="relative flex-1">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-gray-400 stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="11" cy="11" r="8"/>
                                    <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                                </svg>
                            </div>

                            <input type="text" 
                                x-model="search" 
                                @input.debounce.350ms="fetchBookings()" 
                                placeholder="Cari No. Surat, Tujuan, Pemohon, atau Mobil..." 
                                class="pl-10 pr-9 py-2.5 w-full text-sm font-medium text-gray-900 bg-gray-50/70 border border-gray-200 rounded-xl focus:bg-white focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 hover:border-gray-300 transition-all">
                            
                            {{-- CLEAR SEARCH / LOADING --}}
                            <div class="absolute inset-y-0 right-0 pr-3 flex items-center">
                                <svg x-show="isLoading" class="animate-spin h-4 w-4 text-indigo-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" x-cloak>
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <button type="button" 
                                        x-show="!isLoading && search.length > 0" 
                                        @click="search = ''; fetchBookings()" 
                                        class="text-gray-400 hover:text-gray-600 p-0.5 rounded-md transition" 
                                        title="Bersihkan pencarian"
                                        x-cloak>
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                        <line x1="18" y1="6" x2="6" y2="18"/>
                                        <line x1="6" y1="6" x2="18" y2="18"/>
                                    </svg>
                                </button>
                            </div>
                        </div>

                        {{-- DROPDOWN URUTKAN --}}
                        <div class="relative shrink-0">
                            <select x-model="sort" 
                                @change="fetchBookings()" 
                                aria-label="Urutkan Peminjaman"
                                class="appearance-none w-full sm:w-auto pl-3.5 pr-9 py-2.5 text-sm font-semibold text-gray-700 bg-gray-50/70 hover:bg-gray-100/80 border border-gray-200 rounded-xl focus:bg-white focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 transition-all cursor-pointer">
                                <option value="created_latest">Urutkan: Terbaru</option>
                                <option value="upcoming">Urutkan: Jadwal Terdekat</option>
                                <option value="start_desc">Urutkan: Jadwal Terjauh</option>
                            </select>
                        </div>
                    </div>

                    <a href="{{ route('bookings.create') }}" class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 active:bg-indigo-800 text-white rounded-xl text-sm font-bold shadow-sm transition shrink-0 inline-flex items-center justify-center gap-2">
                        <svg class="w-4 h-4 text-white shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4.5v15m7.5-7.5h-15"/>
                        </svg>
                        <span>Ajukan Peminjaman</span>
                    </a>
                </div>

                {{-- BARIS 2: QUICK FILTER TABS (WRAP DI MOBILE AGAR TIDAK PERLU SCROLL) --}}
                <div class="flex flex-wrap items-center gap-1.5 pt-2.5 border-t border-gray-100">
                    <button type="button"
                            @click="statusTab = 'all'"
                            class="px-3 py-1.5 rounded-lg text-xs sm:text-sm font-semibold transition cursor-pointer"
                            :class="statusTab === 'all' ? 'bg-indigo-50 text-indigo-700 border border-indigo-200/80' : 'text-gray-600 hover:bg-gray-100 border border-transparent'">
                        Semua (<span x-text="(bookings || []).length"></span>)
                    </button>

                    <button type="button"
                            @click="statusTab = 'action_needed'"
                            class="px-3 py-1.5 rounded-lg text-xs sm:text-sm font-semibold transition inline-flex items-center gap-1.5 cursor-pointer"
                            :class="statusTab === 'action_needed' ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'text-gray-600 hover:bg-gray-100 border border-transparent'">
                        <span>Perlu Tindakan</span>
                        <span x-show="actionNeededCount > 0"
                              class="px-1.5 py-0.5 text-[11px] font-extrabold rounded-full leading-none"
                              :class="statusTab === 'action_needed' ? 'bg-amber-600 text-white' : 'bg-rose-100 text-rose-700'"
                              x-text="actionNeededCount">
                        </span>
                    </button>

                    <button type="button"
                            @click="statusTab = 'in_progress'"
                            class="px-3 py-1.5 rounded-lg text-xs sm:text-sm font-semibold transition cursor-pointer"
                            :class="statusTab === 'in_progress' ? 'bg-blue-50 text-blue-700 border border-blue-200/80' : 'text-gray-600 hover:bg-gray-100 border border-transparent'">
                        Dalam Proses
                    </button>

                    <button type="button"
                            @click="statusTab = 'completed'"
                            class="px-3 py-1.5 rounded-lg text-xs sm:text-sm font-semibold transition cursor-pointer"
                            :class="statusTab === 'completed' ? 'bg-teal-50 text-teal-700 border border-teal-200/80' : 'text-gray-600 hover:bg-gray-100 border border-transparent'">
                        Selesai
                    </button>

                    <button type="button"
                            @click="statusTab = 'closed'"
                            class="px-3 py-1.5 rounded-lg text-xs sm:text-sm font-semibold transition cursor-pointer"
                            :class="statusTab === 'closed' ? 'bg-gray-200/80 text-gray-800 border border-gray-300' : 'text-gray-600 hover:bg-gray-100 border border-transparent'">
                        Ditolak / Batal
                    </button>
                </div>
            </div>

            {{-- EMPTY STATE (TAMPIL JIKA DATA KOSONG) --}}
            <template x-if="!isLoading && filteredBookings.length === 0">
                <div class="bg-white rounded-2xl border border-gray-200/80 p-10 text-center shadow-xs">
                    <div class="w-12 h-12 rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center mx-auto mb-3">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 fill-none stroke-current stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                            <line x1="16" y1="2" x2="16" y2="6"/>
                            <line x1="8" y1="2" x2="8" y2="6"/>
                            <line x1="3" y1="10" x2="21" y2="10"/>
                        </svg>
                    </div>
                    <h3 class="text-base font-bold text-gray-900">Tidak ada data perjalanan ditemukan</h3>
                    <p class="text-sm text-gray-500 mt-1 max-w-md mx-auto">
                        Belum ada pengajuan peminjaman pada kategori ini atau kata kunci pencarian tidak cocok.
                    </p>
                    <button type="button"
                            x-show="search !== '' || statusTab !== 'all'"
                            @click="search = ''; statusTab = 'all'; fetchBookings()"
                            class="mt-4 px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold rounded-xl transition">
                        Reset Filter & Pencarian
                    </button>
                </div>
            </template>

            {{-- 1. TAMPILAN KARTU SMARTPHONE (block md:hidden) --}}
            <div class="block md:hidden space-y-3" x-show="filteredBookings.length > 0">
                <template x-for="booking in filteredBookings" :key="booking.id">
                    <div class="bg-white rounded-2xl border border-gray-200/80 p-4 shadow-xs space-y-3">
                        <div class="flex items-start justify-between gap-2 border-b border-gray-100 pb-2.5">
                            <div class="min-w-0 flex-1">
                                <a :href="`/bookings/${booking.letter_slug}`" class="font-mono font-bold text-sm text-indigo-600 hover:underline block break-words" x-text="booking.letter_number"></a>
                                <p class="text-xs text-gray-600 font-medium mt-0.5 truncate" x-text="booking.user ? booking.user.name : '-'"></p>
                            </div>
                            <span class="px-2.5 py-1 text-[10px] font-bold rounded-full shrink-0 uppercase tracking-wide whitespace-nowrap border inline-flex items-center gap-1.5"
                                :class="{
                                    'bg-yellow-50 text-yellow-800 border-yellow-200': booking.status === 'pending',
                                    'bg-amber-50 text-amber-800 border-amber-200': booking.status === 'waiting',
                                    'bg-blue-50 text-blue-800 border-blue-200': booking.status === 'approved',
                                    'bg-emerald-50 text-emerald-800 border-emerald-200': booking.status === 'trip_started',
                                    'bg-purple-50 text-purple-800 border-purple-200': booking.status === 'on_trip',
                                    'bg-violet-50 text-violet-800 border-violet-200': booking.status === 'trip_completed',
                                    'bg-indigo-50 text-indigo-800 border-indigo-200': booking.status === 'returned',
                                    'bg-cyan-50 text-cyan-800 border-cyan-200': booking.status === 'checked',
                                    'bg-teal-50 text-teal-800 border-teal-200': booking.status === 'completed',
                                    'bg-gray-100 text-gray-700 border-gray-300': booking.status === 'canceled',
                                    'bg-rose-50 text-rose-800 border-rose-200': booking.status === 'rejected'
                                }">
                                <span class="w-1.5 h-1.5 rounded-full" :class="getStatusDotClass(booking.status)"></span>
                                <span x-text="getStatusLabel(booking.status)"></span>
                            </span>
                        </div>

                        <div class="space-y-1.5 text-xs text-gray-700">
                            {{-- ARMADA & DRIVER --}}
                            <div class="flex items-start gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-indigo-600 fill-none stroke-current stroke-2 shrink-0 mt-0.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/>
                                    <circle cx="7" cy="17" r="2"/>
                                    <path d="M9 17h6"/>
                                    <circle cx="17" cy="17" r="2"/>
                                </svg>
                                <div class="min-w-0 flex-1">
                                    <p class="font-bold text-gray-900" x-text="booking.vehicle ? `${booking.vehicle.brand} ${booking.vehicle.model} (${booking.vehicle.plate_number})` : 'Belum Dialokasikan'"></p>
                                    <p class="text-[11px] text-gray-500" x-show="booking.driver" x-text="'Driver: ' + (booking.driver?.name || '-')"></p>
                                </div>
                            </div>

                            {{-- TUJUAN --}}
                            <div class="flex items-center gap-2 text-gray-600" x-show="booking.destination">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-gray-400 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/>
                                    <circle cx="12" cy="10" r="3"/>
                                </svg>
                                <span class="truncate" x-text="booking.destination"></span>
                            </div>

                            {{-- JADWAL --}}
                            <div class="flex items-center gap-2 text-gray-600">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-gray-400 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                                    <line x1="16" y1="2" x2="16" y2="6"/>
                                    <line x1="8" y1="2" x2="8" y2="6"/>
                                    <line x1="3" y1="10" x2="21" y2="10"/>
                                </svg>
                                <div>
                                    <span x-text="formatDate(booking.start_date)"></span> 
                                    <span class="font-bold text-gray-500">s.d.</span> 
                                    <span x-text="formatDate(booking.end_date)"></span>
                                </div>
                            </div>
                        </div>

                        {{-- AKSI UTAMA MOBILE --}}
                        <div class="pt-2.5 border-t border-gray-100 flex items-center justify-between gap-2" x-data="{ menuOpen: false }">
                            <div class="flex-1 flex items-center gap-1.5">
                                <template x-if="booking.status === 'rejected' && booking.user_id === {{ Auth::id() }}">
                                    <a :href="`/bookings/${booking.letter_slug}/edit`" 
                                    class="w-full py-2 px-3 bg-amber-50 border border-amber-300 text-amber-700 hover:bg-amber-100 font-semibold rounded-xl text-xs text-center inline-flex items-center justify-center gap-1.5 transition">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-current shrink-0" viewBox="0 0 24 24">
                                            <path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/>
                                        </svg>
                                        <span>Perbaiki Permohonan</span>
                                    </a>
                                </template>

                                <template x-if="booking.status === 'approved' && canOperateTrip(booking)">
                                    <button type="button" 
                                            @click="openStartTripModal(booking)" 
                                            class="w-full py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-xl text-xs shadow-xs inline-flex items-center justify-center gap-1.5 transition">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-current shrink-0" viewBox="0 0 24 24">
                                            <path d="M14.4 6L14 4H5v17h2v-7h5.6l.4 2h7V6h-5.6z"/>
                                        </svg>
                                        <span>Isi Log Keberangkatan</span>
                                    </button>
                                </template>

                                <template x-if="booking.status === 'trip_started' && (booking.user_id === {{ Auth::id() }} || ['admin_lap','admin_app'].includes('{{ Auth::user()->role }}'))">
                                    <button type="button" 
                                            @click="openSignDepartureModal(booking)" 
                                            class="w-full py-2 bg-teal-600 hover:bg-teal-700 text-white font-semibold rounded-xl text-xs shadow-xs animate-pulse inline-flex items-center justify-center gap-1.5 transition">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M12 20h9"/>
                                            <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                                        </svg>
                                        <span>TTD Keberangkatan</span>
                                    </button>
                                </template>

                                <template x-if="booking.status === 'on_trip' && canOperateTrip(booking)">
                                    <button type="button" 
                                            @click="openCompleteModal(booking)" 
                                            class="w-full py-2 bg-purple-600 hover:bg-purple-700 text-white font-semibold rounded-xl text-xs shadow-xs inline-flex items-center justify-center gap-1.5 transition">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                                            <polyline points="22 4 12 14.01 9 11.01"/>
                                        </svg>
                                        <span>Isi Log Kepulangan</span>
                                    </button>
                                </template>

                                <template x-if="booking.status === 'trip_completed' && (booking.user_id === {{ Auth::id() }} || ['admin_lap','admin_app'].includes('{{ Auth::user()->role }}'))">
                                    <button type="button" 
                                            @click="openSignReturnModal(booking)" 
                                            class="w-full py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-xl text-xs shadow-xs animate-pulse inline-flex items-center justify-center gap-1.5 transition">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M12 20h9"/>
                                            <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                                        </svg>
                                        <span>TTD Pengembalian</span>
                                    </button>
                                </template>

                                @if(in_array(Auth::user()->role, ['admin_lap', 'admin_app']))
                                    <template x-if="booking.status === 'pending'">
                                        <button type="button" 
                                                @click="openReviewModal(booking);" 
                                                class="w-full py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-xl text-xs shadow-xs inline-flex items-center justify-center gap-1.5 transition">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-current shrink-0" viewBox="0 0 24 24">
                                                <path d="M19 3h-4.18C14.4 1.84 13.3 1 12 1c-1.3 0-2.4.84-2.82 2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 0c.55 0 1 .45 1 1s-.45 1-1 1-1-.45-1-1 .45-1 1-1zm2 14H7v-2h7v2zm3-4H7v-2h10v2zm0-4H7V7h10v2z"/>
                                            </svg>
                                            <span>Tinjau & Plot Armada</span>
                                        </button>
                                    </template>
                                    <template x-if="booking.status === 'returned'">
                                        <button type="button" 
                                                @click="openVerifyReturnModal(booking)" 
                                                class="w-full py-2 bg-cyan-600 hover:bg-cyan-700 text-white font-semibold rounded-xl text-xs shadow-xs inline-flex items-center justify-center gap-1.5 transition">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>
                                                <rect x="8" y="2" width="8" height="4" rx="1" ry="1"/>
                                                <path d="m9 14 2 2 4-4"/>
                                            </svg>
                                            <span>Tinjau Kepulangan</span>
                                        </button>
                                    </template>
                                @endif

                                @if(Auth::user()->role === 'approver')
                                    <template x-if="booking.status === 'waiting'">
                                        <button type="button" 
                                                @click="openApproverModal(booking, 'waiting')" 
                                                class="w-full py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-xl text-xs shadow-xs inline-flex items-center justify-center gap-1.5 transition">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>
                                                <rect x="8" y="2" width="8" height="4" rx="1" ry="1"/>
                                                <path d="m9 14 2 2 4-4"/>
                                            </svg>
                                            <span>Tinjau & Setujui</span>
                                        </button>
                                    </template>
                                    <template x-if="booking.status === 'checked'">
                                        <button type="button" 
                                                @click="openApproverModal(booking, 'checked')" 
                                                class="w-full py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-xl text-xs shadow-xs inline-flex items-center justify-center gap-1.5 transition">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                                <path d="m9 15 2 2 4-4"/>
                                            </svg>
                                            <span>Sahkan Pengembalian</span>
                                        </button>
                                    </template>
                                @endif

                                {{-- FALLBACK TOMBOL DETAIL DI MOBILE --}}
                                <template x-if="!needsMyAction(booking)">
                                    <a :href="`/bookings/${booking.letter_slug}`"
                                       class="w-full py-2 px-3 bg-gray-50 hover:bg-gray-100 text-gray-700 border border-gray-200 font-semibold rounded-xl text-xs text-center inline-flex items-center justify-center gap-1.5 transition">
                                        <span>Lihat Detail</span>
                                    </a>
                                </template>
                            </div>

                            {{-- MENU TITIK TIGA MOBILE --}}
                            <div class="relative shrink-0">
                                <button @click="menuOpen = !menuOpen" @click.away="menuOpen = false" type="button" class="p-2 text-gray-500 hover:text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-xl focus:outline-none transition" aria-label="Menu Opsi Aksi Mobile">
                                    <svg class="w-4 h-4 fill-current" viewBox="0 0 20 20">
                                        <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z"/>
                                    </svg>
                                </button>

                                <div x-show="menuOpen" x-cloak class="absolute right-0 bottom-full mb-1 w-52 bg-white rounded-xl shadow-xl border border-gray-100 py-1.5 z-30 text-left text-xs space-y-0.5">
                                    <template x-if="booking.user_id === {{ Auth::id() }} && booking.status === 'pending'">
                                        <a :href="`/bookings/${booking.letter_slug}/edit`" class="flex items-center gap-2 px-4 py-2 text-gray-700 hover:bg-amber-50 hover:text-amber-600 font-medium transition">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-amber-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M12 20h9"/>
                                                <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                                            </svg>
                                            <span>Edit Permohonan</span>
                                        </a>
                                    </template>

                                    <template x-if="booking.user_id === {{ Auth::id() }} && ['pending', 'waiting', 'approved'].includes(booking.status)">
                                        <button type="button" @click="openCancelBookingModal(booking); menuOpen = false;" class="w-full flex items-center gap-2 px-4 py-2 text-amber-600 hover:bg-amber-50 font-bold transition text-left">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-amber-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                <circle cx="12" cy="12" r="10"/>
                                                <line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/>
                                            </svg>
                                            <span>Batalkan Pengajuan</span>
                                        </button>
                                    </template>

                                    @if(in_array(Auth::user()->role, ['admin_lap', 'admin_app']))
                                        <template x-if="booking.status === 'waiting'">
                                            <div class="space-y-0.5 border-t border-gray-100 pt-1 mt-1">
                                                <button type="button" @click="openReviewModal(booking); menuOpen = false;" class="w-full flex items-center gap-2 px-4 py-2 text-indigo-600 hover:bg-indigo-50 font-medium transition text-left">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-indigo-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/>
                                                        <path d="M3 3v5h5"/>
                                                        <path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/>
                                                        <path d="M16 16h5v5"/>
                                                    </svg>
                                                    <span>Re-assign Armada</span>
                                                </button>
                                                <button type="button" @click="openCancelApprovalModal(booking); menuOpen = false;" class="w-full flex items-center gap-2 px-4 py-2 text-rose-600 hover:bg-rose-50 font-bold transition text-left">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-rose-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                        <circle cx="12" cy="12" r="10"/>
                                                        <line x1="15" y1="9" x2="9" y2="15"/>
                                                        <line x1="9" y1="9" x2="15" y2="15"/>
                                                    </svg>
                                                    <span>Batalkan Persetujuan</span>
                                                </button>
                                            </div>
                                        </template>
                                    @endif

                                    <button type="button" @click="openRouteDetailModal(booking); menuOpen = false;" class="w-full flex items-center gap-2 px-4 py-2 text-indigo-600 hover:bg-indigo-50 font-medium transition text-left border-t border-gray-100 mt-1 pt-1">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-indigo-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                            <polygon points="1 6 1 22 8 18 15 22 23 18 23 2 15 6 8 2 1 6"/>
                                            <line x1="8" y1="2" x2="8" y2="18"/>
                                            <line x1="15" y1="6" x2="15" y2="22"/>
                                        </svg>
                                        <span>Detail Rute & Tim</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            {{-- 2. TAMPILAN TABEL DESKTOP (hidden md:block) --}}
            <div class="hidden md:block bg-white rounded-2xl border border-gray-200/80 shadow-xs overflow-visible" x-show="filteredBookings.length > 0">
                <div class="w-full">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-gray-200/80 bg-gray-50/80 text-xs font-bold text-gray-500 uppercase tracking-wider">
                                <th class="py-3 px-3">Surat &amp; Tujuan</th>
                                <th class="py-3 px-3">Peminjam</th>
                                <th class="py-3 px-3">Armada &amp; Pengemudi</th>
                                <th class="py-3 px-3">Jadwal</th>
                                <th class="py-3 px-3">Status</th>
                                <th class="py-3 px-3 text-right">Aksi</th>
                                <th class="py-3 px-2 w-9 text-center"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm">
                            <template x-for="(booking, idx) in filteredBookings" :key="booking.id">
                                <tr class="hover:bg-slate-50/80 transition-colors group">
                                    
                                    {{-- KOLOM 1: NO SURAT & TUJUAN --}}
                                    <td class="py-3.5 px-3 align-middle max-w-[190px] xl:max-w-[235px]">
                                        <div class="flex items-center gap-1.5 min-w-0">
                                            <span class="px-1.5 py-0.5 text-[11px] font-bold rounded bg-slate-100 text-slate-600 uppercase shrink-0"
                                                  x-text="booking.letter_type === 'nota_dinas' ? 'ND' : 'ST'"></span>
                                            <a :href="`/bookings/${booking.letter_slug}`" 
                                               class="font-mono font-bold text-sm text-indigo-600 hover:text-indigo-800 hover:underline truncate" 
                                               :title="booking.letter_number"
                                               x-text="booking.letter_number"></a>
                                        </div>
                                        <div class="flex items-center gap-1 text-xs text-gray-500 mt-1 min-w-0" x-show="booking.destination">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-gray-400 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/>
                                                <circle cx="12" cy="10" r="3"/>
                                            </svg>
                                            <span class="truncate" :title="booking.destination" x-text="booking.destination"></span>
                                        </div>
                                    </td>
                                    
                                    {{-- KOLOM 2: PEMINJAM DENGAN FOTO PROFIL / AVATAR INISIAL --}}
                                    <td class="py-3.5 px-3 align-middle max-w-[175px]">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <div x-data="{ imgError: false }" class="relative shrink-0">
                                                <template x-if="booking.user?.profile_photo && !imgError">
                                                    <img :src="booking.user.profile_photo_url || ('/storage/' + booking.user.profile_photo)"
                                                        :alt="booking.user?.name || 'Pemohon'"
                                                        x-on:error="imgError = true"
                                                        class="w-8 h-8 rounded-full object-cover border border-indigo-200/80 shadow-2xs bg-white">
                                                </template>
                                                <div x-show="!booking.user?.profile_photo || imgError"
                                                    x-cloak
                                                    class="w-8 h-8 rounded-full bg-indigo-50 border border-indigo-200/80 text-indigo-700 font-extrabold text-xs flex items-center justify-center select-none"
                                                    x-text="getInitials(booking.user?.name)">
                                                </div>
                                            </div>
                                            <div class="min-w-0">
                                                <p class="font-semibold text-sm text-gray-900 truncate" :title="booking.user?.name" x-text="booking.user ? booking.user.name : '-'"></p>
                                                <p class="text-xs text-gray-400 truncate"
                                                x-show="Array.isArray(booking.participants) && booking.participants.length > 0"
                                                x-text="'+' + booking.participants.length + ' anggota tim'"></p>
                                            </div>
                                        </div>
                                    </td>
                                    
                                    {{-- KOLOM 3: ARMADA & DRIVER --}}
                                    <td class="py-3.5 px-3 align-middle">
                                        <template x-if="booking.vehicle">
                                            <div>
                                                <div class="flex items-center gap-1.5 flex-wrap">
                                                    <span class="font-semibold text-sm text-gray-900" x-text="`${booking.vehicle.brand} ${booking.vehicle.model}`"></span>
                                                    <span class="px-1.5 py-0.5 text-xs font-mono font-bold bg-gray-100 text-gray-700 border border-gray-200/80 rounded"
                                                          x-text="booking.vehicle.plate_number"></span>
                                                </div>
                                                <div class="text-xs text-gray-500 mt-1 flex items-center gap-1">
                                                    <span>Driver:</span>
                                                    <span class="font-medium text-gray-700" x-text="booking.driver ? booking.driver.name : 'Tanpa Driver / Mandiri'"></span>
                                                </div>
                                            </div>
                                        </template>
                                        <template x-if="!booking.vehicle">
                                            <div class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-50/80 border border-amber-200/80 text-amber-800 text-xs font-semibold">
                                                <span>Belum Dialokasikan</span>
                                                <span class="text-[11px] text-amber-600 font-normal" x-text="booking.vehicle_type === 'monitoring' ? '(Monitoring)' : '(Operasional)'"></span>
                                            </div>
                                        </template>
                                    </td>
                                    
                                    {{-- KOLOM 4: JADWAL --}}
                                    <td class="py-3.5 px-3 align-middle whitespace-nowrap">
                                        <template x-if="isSameDay(booking.start_date, booking.end_date)">
                                            <div>
                                                <div class="font-semibold text-sm text-gray-800" x-text="formatDate(booking.start_date).split(',')[0]"></div>
                                                <div class="text-xs text-gray-500 mt-0.5 font-mono">
                                                    <span x-text="formatTimeOnly(booking.start_date)"></span>
                                                    <span>–</span>
                                                    <span x-text="formatTimeOnly(booking.end_date)"></span>
                                                </div>
                                            </div>
                                        </template>
                                        <template x-if="!isSameDay(booking.start_date, booking.end_date)">
                                            <div class="space-y-0.5">
                                                <div class="text-sm text-gray-800 font-medium" x-text="formatDate(booking.start_date)"></div>
                                                <div class="text-xs text-gray-500">s.d. <span x-text="formatDate(booking.end_date)"></span></div>
                                            </div>
                                        </template>
                                    </td>
                                    
                                    {{-- KOLOM 5: STATUS BADGE + DOT --}}
                                    <td class="py-3.5 px-3 align-middle whitespace-nowrap">
                                        <span class="px-2.5 py-1 text-[11px] font-bold rounded-full uppercase tracking-wide border inline-flex items-center gap-1.5"
                                            :class="{
                                                'bg-yellow-50 text-yellow-800 border-yellow-200': booking.status === 'pending',
                                                'bg-amber-50 text-amber-800 border-amber-200': booking.status === 'waiting',
                                                'bg-blue-50 text-blue-800 border-blue-200': booking.status === 'approved',
                                                'bg-emerald-50 text-emerald-800 border-emerald-200': booking.status === 'trip_started',
                                                'bg-purple-50 text-purple-800 border-purple-200': booking.status === 'on_trip',
                                                'bg-violet-50 text-violet-800 border-violet-200': booking.status === 'trip_completed',
                                                'bg-indigo-50 text-indigo-800 border-indigo-200': booking.status === 'returned',
                                                'bg-cyan-50 text-cyan-800 border-cyan-200': booking.status === 'checked',
                                                'bg-teal-50 text-teal-800 border-teal-200': booking.status === 'completed',
                                                'bg-gray-100 text-gray-700 border-gray-300': booking.status === 'canceled',
                                                'bg-rose-50 text-rose-800 border-rose-200': booking.status === 'rejected'
                                            }">
                                            <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="getStatusDotClass(booking.status)"></span>
                                            <span x-text="getStatusLabel(booking.status)"></span>
                                        </span>
                                    </td>

                                    {{-- KOLOM 6: AKSI OPERASIONAL --}}
                                    <td class="py-3.5 px-3 align-middle text-right">
                                        <div class="inline-flex items-center justify-end gap-1.5">
                                            {{-- PERBAIKI PERMOHONAN DITOLAK --}}
                                            <template x-if="booking.status === 'rejected' && booking.user_id === {{ Auth::id() }}">
                                                <a :href="`/bookings/${booking.letter_slug}/edit`" 
                                                class="py-1.5 px-3 border border-amber-300 text-amber-700 bg-amber-50 hover:bg-amber-100 font-semibold rounded-lg text-xs inline-flex items-center gap-1.5 whitespace-nowrap transition">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 fill-current shrink-0 text-amber-600" viewBox="0 0 24 24">
                                                        <path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/>
                                                    </svg>
                                                    <span>Perbaiki</span>
                                                </a>
                                            </template>

                                            {{-- 1. ISI LOG KEBERANGKATAN --}}
                                            <template x-if="booking.status === 'approved' && canOperateTrip(booking)">
                                                <button type="button" 
                                                        @click="openStartTripModal(booking)" 
                                                        class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-lg text-xs shadow-2xs inline-flex items-center gap-1.5 whitespace-nowrap transition cursor-pointer">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 fill-current shrink-0" viewBox="0 0 24 24">
                                                        <path d="M14.4 6L14 4H5v17h2v-7h5.6l.4 2h7V6h-5.6z"/>
                                                    </svg>
                                                    <span>Log Berangkat</span>
                                                </button>
                                            </template>

                                            {{-- 2. TTD KEBERANGKATAN --}}
                                            <template x-if="booking.status === 'trip_started' && (booking.user_id === {{ Auth::id() }} || ['admin_lap','admin_app'].includes('{{ Auth::user()->role }}'))">
                                                <button type="button" 
                                                        @click="openSignDepartureModal(booking)" 
                                                        class="px-3 py-1.5 bg-teal-600 hover:bg-teal-700 text-white font-semibold rounded-lg text-xs shadow-2xs animate-pulse inline-flex items-center gap-1.5 whitespace-nowrap transition cursor-pointer">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M12 20h9"/>
                                                        <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                                                    </svg>
                                                    <span>TTD Berangkat</span>
                                                </button>
                                            </template>

                                            {{-- 3. ISI LOG KEPULANGAN --}}
                                            <template x-if="booking.status === 'on_trip' && canOperateTrip(booking)">
                                                <button type="button" 
                                                        @click="openCompleteModal(booking)" 
                                                        class="px-3 py-1.5 bg-purple-600 hover:bg-purple-700 text-white font-semibold rounded-lg text-xs shadow-2xs inline-flex items-center gap-1.5 whitespace-nowrap transition cursor-pointer">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                                                        <polyline points="22 4 12 14.01 9 11.01"/>
                                                    </svg>
                                                    <span>Log Pulang</span>
                                                </button>
                                            </template>

                                            {{-- 4. TTD KEPULANGAN / PENGEMBALIAN --}}
                                            <template x-if="booking.status === 'trip_completed' && (booking.user_id === {{ Auth::id() }} || ['admin_lap','admin_app'].includes('{{ Auth::user()->role }}'))">
                                                <button type="button" 
                                                        @click="openSignReturnModal(booking)" 
                                                        class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-lg text-xs shadow-2xs animate-pulse inline-flex items-center gap-1.5 whitespace-nowrap transition cursor-pointer">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M12 20h9"/>
                                                        <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                                                    </svg>
                                                    <span>TTD Pulang</span>
                                                </button>
                                            </template>

                                            {{-- AKSI ADMIN LAPANGAN --}}
                                            @if(in_array(Auth::user()->role, ['admin_lap', 'admin_app']))
                                                <template x-if="booking.status === 'pending'">
                                                    <button type="button" 
                                                            @click="openReviewModal(booking);" 
                                                            class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-lg text-xs shadow-2xs inline-flex items-center gap-1.5 whitespace-nowrap transition cursor-pointer">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 fill-current shrink-0" viewBox="0 0 24 24">
                                                            <path d="M19 3h-4.18C14.4 1.84 13.3 1 12 1c-1.3 0-2.4.84-2.82 2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 0c.55 0 1 .45 1 1s-.45 1-1 1-1-.45-1-1 .45-1 1-1zm2 14H7v-2h7v2zm3-4H7v-2h10v2zm0-4H7V7h10v2z"/>
                                                        </svg>
                                                        <span>Tinjau &amp; Plot Armada</span>
                                                    </button>
                                                </template>
                                                <template x-if="booking.status === 'returned'">
                                                    <button type="button" 
                                                            @click="openVerifyReturnModal(booking)" 
                                                            class="px-3 py-1.5 bg-cyan-600 hover:bg-cyan-700 text-white font-semibold rounded-lg text-xs shadow-2xs inline-flex items-center gap-1.5 whitespace-nowrap transition cursor-pointer">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                            <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>
                                                            <rect x="8" y="2" width="8" height="4" rx="1" ry="1"/>
                                                            <path d="m9 14 2 2 4-4"/>
                                                        </svg>
                                                        <span>Tinjau Kepulangan</span>
                                                    </button>
                                                </template>
                                            @endif

                                            {{-- AKSI APPROVER --}}
                                            @if(Auth::user()->role === 'approver')
                                                <template x-if="booking.status === 'waiting'">
                                                    <button type="button" 
                                                            @click="openApproverModal(booking, 'waiting')" 
                                                            class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-lg text-xs shadow-2xs inline-flex items-center gap-1.5 whitespace-nowrap transition cursor-pointer">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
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
                                                            class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-lg text-xs shadow-2xs inline-flex items-center gap-1.5 whitespace-nowrap transition cursor-pointer">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                            <polyline points="14 2 14 8 20 8"/>
                                                            <path d="m9 15 2 2 4-4"/>
                                                        </svg>
                                                        <span>Sahkan Pengembalian</span>
                                                    </button>
                                                </template>
                                            @endif

                                            {{-- INDIKATOR POSISI ANTREAN SAAT TIDAK ADA AKSI LANGSUNG --}}
                                            <template x-if="!needsMyAction(booking)">
                                                <div>
                                                    <span x-show="getWaitingActorHint(booking.status)"
                                                          class="text-xs text-gray-400 italic leading-snug block"
                                                          x-text="getWaitingActorHint(booking.status)"></span>
                                                    <span x-show="!getWaitingActorHint(booking.status)"
                                                          class="text-xs text-gray-300 select-none">—</span>
                                                </div>
                                            </template>
                                        </div>
                                    </td>

                                    {{-- KOLOM 7: MENU TITIK TIGA DESKTOP --}}
                                    <td class="py-3.5 px-2 w-9 text-center relative align-middle" x-data="{ open: false }">
                                        <button @click="open = !open" @click.away="open = false" class="p-1.5 text-gray-400 hover:text-gray-700 rounded-lg hover:bg-gray-100 transition focus:outline-none cursor-pointer" aria-label="Menu Opsi Aksi">
                                            <svg class="w-4 h-4 fill-current" viewBox="0 0 20 20">
                                                <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z"/>
                                            </svg>
                                        </button>

                                        <div x-show="open" x-cloak 
                                             :class="idx >= filteredBookings.length - 2 && filteredBookings.length > 2 ? 'bottom-full mb-1' : 'top-full mt-1'"
                                             class="absolute right-2 w-52 bg-white rounded-xl shadow-xl border border-gray-100 py-1.5 z-50 text-left text-xs space-y-0.5">
                                            
                                            <a :href="`/bookings/${booking.letter_slug}`" class="flex items-center gap-2 px-4 py-2 text-gray-700 hover:bg-gray-50 font-medium transition">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-gray-500 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                                    <circle cx="12" cy="12" r="3"/>
                                                </svg>
                                                <span>Buka Halaman Detail</span>
                                            </a>

                                            <template x-if="booking.user_id === {{ Auth::id() }} && booking.status === 'pending'">
                                                <a :href="`/bookings/${booking.letter_slug}/edit`" class="flex items-center gap-2 px-4 py-2 text-gray-700 hover:bg-amber-50 hover:text-amber-600 font-medium transition">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-amber-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M12 20h9"/>
                                                        <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                                                    </svg>
                                                    <span>Edit Permohonan</span>
                                                </a>
                                            </template>

                                            <template x-if="booking.user_id === {{ Auth::id() }} && ['pending', 'waiting', 'approved'].includes(booking.status)">
                                                <button type="button" @click="openCancelBookingModal(booking); open = false;" class="w-full flex items-center gap-2 px-4 py-2 text-amber-600 hover:bg-amber-50 font-bold transition text-left">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-amber-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                        <circle cx="12" cy="12" r="10"/>
                                                        <line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/>
                                                    </svg>
                                                    <span>Batalkan Pengajuan</span>
                                                </button>
                                            </template>

                                            @if(in_array(Auth::user()->role, ['admin_lap', 'admin_app']))
                                                <template x-if="booking.status === 'waiting'">
                                                    <div class="space-y-0.5 border-t border-gray-100 pt-1 mt-1">
                                                        <button type="button" @click="openReviewModal(booking); open = false;" class="w-full flex items-center gap-2 px-4 py-2 text-indigo-600 hover:bg-indigo-50 font-medium transition text-left">
                                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-indigo-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                                <path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/>
                                                                <path d="M3 3v5h5"/>
                                                                <path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/>
                                                                <path d="M16 16h5v5"/>
                                                            </svg>
                                                            <span>Re-assign Armada</span>
                                                        </button>
                                                        <button type="button" @click="openCancelApprovalModal(booking); open = false;" class="w-full flex items-center gap-2 px-4 py-2 text-rose-600 hover:bg-rose-50 font-bold transition text-left">
                                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-rose-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                                <circle cx="12" cy="12" r="10"/>
                                                                <line x1="15" y1="9" x2="9" y2="15"/>
                                                                <line x1="9" y1="9" x2="15" y2="15"/>
                                                            </svg>
                                                            <span>Batalkan Persetujuan</span>
                                                        </button>
                                                    </div>
                                                </template>
                                            @endif

                                            <button type="button" @click="openRouteDetailModal(booking); open = false;" class="w-full flex items-center gap-2 px-4 py-2 text-indigo-600 hover:bg-indigo-50 font-medium transition text-left border-t border-gray-100 mt-1 pt-1">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-indigo-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                    <polygon points="1 6 1 22 8 18 15 22 23 18 23 2 15 6 8 2 1 6"/>
                                                    <line x1="8" y1="2" x2="8" y2="18"/>
                                                    <line x1="15" y1="6" x2="15" y2="22"/>
                                                </svg>
                                                <span>Detail Rute &amp; Tim</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-4" x-show="search === '' && statusTab === 'all'">
                {{ $bookings->links('vendor.pagination.tailwind') }}
            </div>

        </div>

        {{-- IMPOR SELURUH MODAL OPERASIONAL --}}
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