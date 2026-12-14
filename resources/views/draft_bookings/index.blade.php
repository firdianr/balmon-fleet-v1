<x-app-layout>
    <x-slot name="title">Booking Kendaraan</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="font-bold text-xl text-gray-800 leading-tight">
                Booking Kendaraan Dinas
            </h2>
            <p class="text-xs sm:text-sm text-gray-500 mt-0.5">
                Pengajuan ketersediaan awal &amp; penjadwalan alokasi armada sebelum penerbitan surat tugas resmi.
            </p>
        </div>
    </x-slot>

    @php
        $currentStatus = $statusFilter ?? request('status', 'all');
        $currentSearch = $search ?? request('search', '');
        $counts = $statusCounts ?? [
            'all'       => $drafts->total(),
            'draft'     => 0,
            'approved'  => 0,
            'converted' => 0,
            'rejected'  => 0,
        ];
    @endphp

    <div class="pt-2 pb-8" x-data="{ 
        // State Pencarian, Filter Status & Paginasi (Reaktif Tanpa Reload)
        search: {{ Illuminate\Support\Js::from($currentSearch) }},
        statusTab: {{ Illuminate\Support\Js::from($currentStatus) }},
        isLoading: false,
        statusCounts: {{ Illuminate\Support\Js::from($counts) }},
        currentPage: {{ $drafts->currentPage() }},
        lastPage: {{ $drafts->lastPage() }},
        totalItems: {{ $drafts->total() }},
        fromItem: {{ $drafts->firstItem() ?? 0 }},
        toItem: {{ $drafts->lastItem() ?? 0 }},

        // Info Pengguna Login untuk Kontrol Aksi
        currentUserId: {{ Auth::id() }},
        currentUserRole: '{{ Auth::user()->role }}',

        // State Modal & Form Review
        reviewModal: false, 
        activeDraft: null,
        selectedVehicleId: '',
        selectedDriverId: '',
        adminNote: '',
        actionType: 'approve',
        errorMessage: '',

        // State Modal Hapus
        deleteModal: false,
        deleteActionUrl: '',

        // Master Data dari Controller
        vehicles: {{ Illuminate\Support\Js::from($vehicles) }},
        drivers: {{ Illuminate\Support\Js::from($drivers) }},
        activeBookings: {{ Illuminate\Support\Js::from($activeBookings ?? []) }},
        drafts: {{ Illuminate\Support\Js::from($drafts->items() ?? []) }},
        attendances: {{ Illuminate\Support\Js::from($attendances ?? []) }},

        // Variable Penampung Hasil Filter Modal
        availableVehicles: [],
        availableDrivers: [],

        // Getter: Filter instan di sisi klien saat tab diklik (0ms)
        get filteredDrafts() {
            if (this.statusTab === 'all') return this.drafts;
            return (this.drafts || []).filter(item => item.status === this.statusTab);
        },

        // Ambil Data dari API Tanpa Reload
        async fetchDrafts(page = 1) {
            this.isLoading = true;
            try {
                const params = new URLSearchParams({
                    q: this.search,
                    status: this.statusTab,
                    page: page
                });

                const response = await fetch(`{{ route('api.search.draft_bookings') }}?${params.toString()}`, {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                if (!response.ok) throw new Error('Gagal memuat data permohonan');

                const result = await response.json();
                this.drafts = result.data || [];
                this.currentPage = result.current_page || 1;
                this.lastPage = result.last_page || 1;
                this.totalItems = result.total || 0;
                this.fromItem = result.from || 0;
                this.toItem = result.to || 0;

                if (result.status_counts) {
                    this.statusCounts = result.status_counts;
                }

                // Sinkronkan query URL secara halus tanpa reload
                const cleanUrl = new URL(window.location.href);
                if (this.statusTab && this.statusTab !== 'all') {
                    cleanUrl.searchParams.set('status', this.statusTab);
                } else {
                    cleanUrl.searchParams.delete('status');
                }
                if (this.search.trim() !== '') {
                    cleanUrl.searchParams.set('search', this.search.trim());
                } else {
                    cleanUrl.searchParams.delete('search');
                }
                window.history.replaceState({}, '', cleanUrl.toString());
            } catch (error) {
                console.error(error);
            } finally {
                this.isLoading = false;
            }
        },

        selectStatus(tab) {
            if (this.statusTab === tab) return;
            this.statusTab = tab;
            this.fetchDrafts(1);
        },

        resetFilters() {
            this.search = '';
            this.statusTab = 'all';
            this.fetchDrafts(1);
        },

        // Helper Hak Akses Baris
        isAdmin() {
            return ['admin_app', 'admin_lap'].includes(this.currentUserRole);
        },

        canReview(d) {
            return this.isAdmin() && d.status === 'draft';
        },

        canContinueToBooking(d) {
            return d.status === 'approved' && (Number(d.user_id) === Number(this.currentUserId) || this.isAdmin());
        },

        canEditOrDelete(d) {
            return d.status === 'draft' && (Number(d.user_id) === Number(this.currentUserId) || this.isAdmin());
        },

        // Helper Status Label
        getStatusLabel(status) {
            const labels = {
                'approved': 'Disetujui',
                'rejected': 'Ditolak',
                'converted': 'Peminjaman Resmi',
                'draft': 'Menunggu Review'
            };
            return labels[status] || 'Menunggu Review';
        },

        // Helper: Inisial 2 Huruf dari Nama
        getInitials(name, fallback = 'U') {
            return (name || fallback).trim().split(/\s+/).map(n => n[0]).slice(0, 2).join('').toUpperCase() || fallback;
        },

        // Helper: Parsing Tanggal yang Aman
        parseDate(dateStr) {
            if (!dateStr) return null;
            const formatted = String(dateStr).trim().replace(' ', 'T');
            const d = new Date(formatted);
            return isNaN(d.getTime()) ? null : d;
        },

        isSameDay(startStr, endStr) {
            const s = this.parseDate(startStr);
            const e = this.parseDate(endStr);
            if (!s || !e) return true;
            return s.getFullYear() === e.getFullYear() &&
                   s.getMonth() === e.getMonth() &&
                   s.getDate() === e.getDate();
        },

        getTotalDays(startStr, endStr) {
            const s = this.parseDate(startStr);
            const e = this.parseDate(endStr);
            if (!s || !e) return 1;
            const startDay = new Date(s.getFullYear(), s.getMonth(), s.getDate());
            const endDay = new Date(e.getFullYear(), e.getMonth(), e.getDate());
            return Math.round((endDay - startDay) / (1000 * 60 * 60 * 24)) + 1;
        },

        formatTimeDot(dateStr) {
            const d = this.parseDate(dateStr);
            if (!d) return '--.--';
            const hh = String(d.getHours()).padStart(2, '0');
            const mm = String(d.getMinutes()).padStart(2, '0');
            return `${hh}.${mm}`;
        },

        formatDayDate(dateStr) {
            const d = this.parseDate(dateStr);
            if (!d) return '-';
            return d.toLocaleDateString('id-ID', {
                weekday: 'long',
                day: '2-digit',
                month: 'short',
                year: 'numeric'
            });
        },

        formatShortDate(dateStr) {
            const d = this.parseDate(dateStr);
            if (!d) return '-';
            return d.toLocaleDateString('id-ID', {
                day: '2-digit',
                month: 'short',
                year: 'numeric'
            });
        },

        formatDayMonth(dateStr) {
            const d = this.parseDate(dateStr);
            if (!d) return '-';
            return d.toLocaleDateString('id-ID', {
                day: '2-digit',
                month: 'short'
            });
        },

        // Helper: Cek Bentrok Waktu (Overlapping)
        isOverlapping(startA, endA, startB, endB) {
            const sA = this.parseDate(startA);
            const eA = this.parseDate(endA);
            const sB = this.parseDate(startB);
            const eB = this.parseDate(endB);

            if (!sA || !eA || !sB || !eB) return false;
            return (sA < eB && eA > sB);
        },

        formatDate(dateString) {
            if (!dateString) return '-';
            const date = this.parseDate(dateString);
            if (!date) return '-';
            return date.toLocaleDateString('id-ID', {
                day: '2-digit',
                month: 'short',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
        },
        
        openReviewModal(draftId) {
            const draft = (this.drafts || []).find(item => String(item.id) === String(draftId));
            if (!draft) return;

            this.activeDraft = draft;
            this.selectedVehicleId = draft.vehicle_id ? String(draft.vehicle_id) : '';
            this.selectedDriverId = draft.driver_id ? String(draft.driver_id) : '';
            this.adminNote = '';
            this.errorMessage = '';
            this.actionType = 'approve';

            const reqStart = draft.start_date;
            const reqEnd   = draft.end_date;

            // 1. FILTER ARMADA KENDARAAN READY
            this.availableVehicles = (this.vehicles || []).filter(v => {
                const isBooked = (this.activeBookings || []).some(b => {
                    if (b.draft_booking_id && String(b.draft_booking_id) === String(draft.id)) return false;
                    if (!b.vehicle_id || String(b.vehicle_id) !== String(v.id)) return false;
                    return this.isOverlapping(reqStart, reqEnd, b.start_date, b.end_date);
                });

                if (isBooked) return false;

                const isDrafted = (this.drafts || []).some(d => {
                    if (String(d.id) === String(draft.id)) return false;
                    if (!d.vehicle_id || String(d.vehicle_id) !== String(v.id)) return false;
                    return this.isOverlapping(reqStart, reqEnd, d.start_date, d.end_date);
                });

                return !isDrafted;
            });

            // 2. FILTER DRIVER READY
            this.availableDrivers = (this.drivers || []).filter(d => {
                if (d.role !== 'driver') return false;

                const isBooked = (this.activeBookings || []).some(b => {
                    if (b.draft_booking_id && String(b.draft_booking_id) === String(draft.id)) return false;
                    if (!b.driver_id || String(b.driver_id) !== String(d.id)) return false;
                    return this.isOverlapping(reqStart, reqEnd, b.start_date, b.end_date);
                });

                if (isBooked) return false;

                const isDrafted = (this.drafts || []).some(dr => {
                    if (String(dr.id) === String(draft.id)) return false;
                    if (!dr.driver_id || String(dr.driver_id) !== String(d.id)) return false;
                    return this.isOverlapping(reqStart, reqEnd, dr.start_date, dr.end_date);
                });

                if (isDrafted) return false;

                const isAbsent = (this.attendances || []).some(att => {
                    const driverIdInAttendance = att.driver_id || att.user_id;
                    if (!driverIdInAttendance || String(driverIdInAttendance) !== String(d.id)) return false;
                    return this.isOverlapping(reqStart, reqEnd, att.start_date, att.end_date);
                });

                return !isAbsent;
            });

            this.reviewModal = true;
        },

        submitReview(e) {
            if (this.actionType === 'reject' && !this.adminNote.trim()) {
                e.preventDefault();
                this.errorMessage = 'Alasan penolakan wajib diisi jika Anda menolak permohonan ini!';
                return;
            }
            if (this.actionType === 'approve' && !this.selectedVehicleId) {
                e.preventDefault();
                this.errorMessage = 'Silakan alokasikan unit kendaraan sebelum menyetujui permohonan!';
                return;
            }
            this.errorMessage = '';
        },

        openDeleteModal(url) {
            this.deleteActionUrl = url;
            this.deleteModal = true;
        }
    }">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">

            {{-- TOOLBAR: LIVE SEARCH, CTA & QUICK FILTER TABS (REAKTIF TANPA RELOAD) --}}
            <div class="bg-white rounded-2xl border border-gray-200/80 p-4 shadow-xs space-y-3.5">
                
                {{-- BARIS 1: INPUT LIVE SEARCH & TOMBOL PERMOHONAN BARU --}}
                <div class="flex flex-col md:flex-row justify-between items-stretch md:items-center gap-3">
                    <div class="flex items-center gap-2.5 flex-1 max-w-2xl">
                        <div class="relative flex-1">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                                <svg x-show="!isLoading" xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-gray-400 stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="11" cy="11" r="8"/>
                                    <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                                </svg>
                                <svg x-show="isLoading" x-cloak class="w-4 h-4 text-indigo-600 animate-spin" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                </svg>
                            </div>
                            <input type="text"
                                   x-model="search"
                                   @input.debounce.350ms="fetchDrafts(1)"
                                   @keydown.enter.prevent="fetchDrafts(1)"
                                   placeholder="Cari nama pemohon, NIP, driver, atau plat nomor kendaraan..."
                                   class="pl-10 pr-9 py-2.5 w-full text-sm font-medium text-gray-900 bg-gray-50/70 border border-gray-200 rounded-xl focus:bg-white focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 hover:border-gray-300 transition-all">

                            <button type="button"
                                    x-show="search !== ''"
                                    x-cloak
                                    @click="search = ''; fetchDrafts(1)"
                                    title="Hapus kata kunci"
                                    class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600 cursor-pointer">
                                <svg class="w-4 h-4 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>

                        <button type="button"
                                x-show="search !== '' || statusTab !== 'all'"
                                x-cloak
                                @click="resetFilters()"
                                class="px-3.5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-sm font-semibold transition shrink-0 cursor-pointer">
                            Reset
                        </button>
                    </div>

                    <a href="{{ route('draft-bookings.create') }}" class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 active:bg-indigo-800 text-white rounded-xl text-sm font-bold shadow-sm transition shrink-0 inline-flex items-center justify-center gap-2">
                        <svg class="w-4 h-4 text-white shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4.5v15m7.5-7.5h-15"/>
                        </svg>
                        <span>Permohonan Baru</span>
                    </a>
                </div>

                {{-- BARIS 2: QUICK FILTER TABS (REAKTIF TANPA RELOAD) --}}
                <div class="flex flex-wrap items-center gap-1.5 pt-2.5 border-t border-gray-100">
                    {{-- Tab: Semua Pengajuan --}}
                    <button type="button"
                            @click="selectStatus('all')"
                            :class="statusTab === 'all' ? 'bg-indigo-50 text-indigo-700 border-indigo-200/80' : 'text-gray-600 hover:bg-gray-100 border-transparent'"
                            class="px-3 py-1.5 rounded-lg text-xs sm:text-sm font-semibold border transition inline-flex items-center gap-1.5 cursor-pointer">
                        <span>Semua Pengajuan</span>
                        <span :class="statusTab === 'all' ? 'bg-indigo-600 text-white' : 'bg-gray-200/80 text-gray-700'"
                              class="px-1.5 py-0.5 text-[11px] font-extrabold rounded-full leading-none"
                              x-text="statusCounts.all ?? 0"></span>
                    </button>

                    {{-- Tab: Menunggu Review --}}
                    <button type="button"
                            @click="selectStatus('draft')"
                            :class="statusTab === 'draft' ? 'bg-amber-50 text-amber-800 border-amber-200' : 'text-gray-600 hover:bg-gray-100 border-transparent'"
                            class="px-3 py-1.5 rounded-lg text-xs sm:text-sm font-semibold border transition inline-flex items-center gap-1.5 cursor-pointer">
                        <span>Menunggu Review</span>
                        <span x-show="(statusCounts.draft ?? 0) > 0"
                              :class="statusTab === 'draft' ? 'bg-amber-600 text-white' : 'bg-gray-200/80 text-gray-700'"
                              class="px-1.5 py-0.5 text-[11px] font-extrabold rounded-full leading-none"
                              x-text="statusCounts.draft ?? 0"></span>
                    </button>

                    {{-- Tab: Disetujui --}}
                    <button type="button"
                            @click="selectStatus('approved')"
                            :class="statusTab === 'approved' ? 'bg-emerald-50 text-emerald-700 border-emerald-200/80' : 'text-gray-600 hover:bg-gray-100 border-transparent'"
                            class="px-3 py-1.5 rounded-lg text-xs sm:text-sm font-semibold border transition inline-flex items-center gap-1.5 cursor-pointer">
                        <span>Disetujui</span>
                        <span x-show="(statusCounts.approved ?? 0) > 0"
                              :class="statusTab === 'approved' ? 'bg-emerald-600 text-white' : 'bg-gray-200/80 text-gray-700'"
                              class="px-1.5 py-0.5 text-[11px] font-extrabold rounded-full leading-none"
                              x-text="statusCounts.approved ?? 0"></span>
                    </button>

                    {{-- Tab: Peminjaman Resmi --}}
                    <button type="button"
                            @click="selectStatus('converted')"
                            :class="statusTab === 'converted' ? 'bg-blue-50 text-blue-700 border-blue-200/80' : 'text-gray-600 hover:bg-gray-100 border-transparent'"
                            class="px-3 py-1.5 rounded-lg text-xs sm:text-sm font-semibold border transition inline-flex items-center gap-1.5 cursor-pointer">
                        <span>Peminjaman Resmi</span>
                        <span x-show="(statusCounts.converted ?? 0) > 0"
                              :class="statusTab === 'converted' ? 'bg-blue-600 text-white' : 'bg-gray-200/80 text-gray-700'"
                              class="px-1.5 py-0.5 text-[11px] font-extrabold rounded-full leading-none"
                              x-text="statusCounts.converted ?? 0"></span>
                    </button>

                    {{-- Tab: Ditolak --}}
                    <button type="button"
                            @click="selectStatus('rejected')"
                            :class="statusTab === 'rejected' ? 'bg-rose-50 text-rose-700 border-rose-200/80' : 'text-gray-600 hover:bg-gray-100 border-transparent'"
                            class="px-3 py-1.5 rounded-lg text-xs sm:text-sm font-semibold border transition inline-flex items-center gap-1.5 cursor-pointer">
                        <span>Ditolak</span>
                        <span x-show="(statusCounts.rejected ?? 0) > 0"
                              :class="statusTab === 'rejected' ? 'bg-rose-600 text-white' : 'bg-gray-200/80 text-gray-700'"
                              class="px-1.5 py-0.5 text-[11px] font-extrabold rounded-full leading-none"
                              x-text="statusCounts.rejected ?? 0"></span>
                    </button>
                </div>
            </div>

            {{-- 1. TAMPILAN KARTU (MOBILE) --}}
            <div class="block md:hidden space-y-3" :class="{ 'opacity-60 pointer-events-none transition-opacity': isLoading }">
                <template x-for="d in filteredDrafts" :key="d.id">
                    <div class="bg-white rounded-2xl border border-gray-200/80 p-4 shadow-xs space-y-3.5">
                        {{-- Header Kartu: Pemohon + Foto + Status --}}
                        <div class="flex items-start justify-between gap-2.5 border-b border-gray-100 pb-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <div x-data="{ imgError: false }" class="shrink-0">
                                    <template x-if="d.user?.profile_photo && !imgError">
                                        <img :src="d.user.profile_photo_url"
                                             :alt="d.user.name"
                                             x-on:error="imgError = true"
                                             class="w-10 h-10 rounded-full object-cover border border-indigo-200 shadow-2xs">
                                    </template>
                                    <template x-if="!d.user?.profile_photo || imgError">
                                        <div class="w-10 h-10 rounded-full bg-indigo-50 border border-indigo-200/80 text-indigo-700 font-extrabold text-xs flex items-center justify-center"
                                             x-text="getInitials(d.user?.name, 'U')">
                                        </div>
                                    </template>
                                </div>
                                <div class="min-w-0">
                                    <p class="font-bold text-gray-900 text-sm leading-snug truncate" x-text="d.user?.name || '-'"></p>
                                    <p class="text-xs font-mono text-gray-400 mt-0.5" x-text="'NIP: ' + (d.user?.nip || '-')"></p>
                                </div>
                            </div>

                            <div class="shrink-0">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border font-bold text-[11px] uppercase tracking-wide whitespace-nowrap"
                                      :class="{
                                          'bg-emerald-50 text-emerald-800 border-emerald-200': d.status === 'approved',
                                          'bg-rose-50 text-rose-800 border-rose-200': d.status === 'rejected',
                                          'bg-blue-50 text-blue-800 border-blue-200': d.status === 'converted',
                                          'bg-amber-50 text-amber-800 border-amber-200': !['approved', 'rejected', 'converted'].includes(d.status)
                                      }">
                                    <span class="w-1.5 h-1.5 rounded-full"
                                          :class="{
                                              'bg-emerald-500': d.status === 'approved',
                                              'bg-rose-500': d.status === 'rejected',
                                              'bg-blue-500': d.status === 'converted',
                                              'bg-amber-500 animate-pulse': !['approved', 'rejected', 'converted'].includes(d.status)
                                          }"></span>
                                    <span x-text="getStatusLabel(d.status)"></span>
                                </span>
                            </div>
                        </div>

                        {{-- Isi Detail Kartu --}}
                        <div class="space-y-3 text-sm">
                            {{-- Jadwal & Drivetrain --}}
                            <div class="p-3 bg-slate-50/80 rounded-xl border border-slate-200/70 space-y-1.5">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-1.5 font-bold text-gray-900 text-sm">
                                        <svg class="w-4 h-4 text-indigo-500 shrink-0 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/>
                                        </svg>
                                        <span x-text="isSameDay(d.start_date, d.end_date) ? formatDayDate(d.start_date) : (formatShortDate(d.start_date) + ', ' + formatTimeDot(d.start_date))"></span>
                                    </div>
                                    <div class="flex items-center gap-1 shrink-0">
                                        <template x-if="!isSameDay(d.start_date, d.end_date)">
                                            <span class="text-xs font-semibold px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200/80"
                                                  x-text="getTotalDays(d.start_date, d.end_date) + ' Hari'"></span>
                                        </template>
                                        <span class="text-xs font-bold uppercase px-2 py-0.5 rounded border"
                                              :class="(d.drivetrain || '2wd') === '4wd' ? 'bg-indigo-100 text-indigo-800 border-indigo-200' : 'bg-white text-gray-700 border-gray-200'"
                                              x-text="(d.drivetrain || '2WD').toUpperCase()"></span>
                                    </div>
                                </div>
                                <p class="text-xs text-gray-600 font-medium">
                                    <template x-if="isSameDay(d.start_date, d.end_date)">
                                        <span>Pukul <span class="font-mono font-semibold text-gray-800" x-text="formatTimeDot(d.start_date) + ' – ' + formatTimeDot(d.end_date) + ' WIB'"></span></span>
                                    </template>
                                    <template x-if="!isSameDay(d.start_date, d.end_date)">
                                        <span>s.d. <span class="font-semibold text-gray-800" x-text="formatShortDate(d.end_date) + ', ' + formatTimeDot(d.end_date) + ' WIB'"></span></span>
                                    </template>
                                </p>
                            </div>

                            {{-- Armada & Driver --}}
                            <div class="space-y-2.5">
                                <div>
                                    <p class="text-gray-400 font-bold uppercase text-[11px] tracking-wider mb-1">Armada Kendaraan</p>
                                    <template x-if="d.vehicle">
                                        <div class="flex items-center gap-2.5 p-2.5 rounded-xl border border-gray-200/80 bg-gray-50/60">
                                            <div class="w-12 h-12 rounded-lg bg-gray-100 border border-gray-200 overflow-hidden shrink-0">
                                                <template x-if="d.vehicle.photo">
                                                    <img :src="'/storage/' + d.vehicle.photo" :alt="d.vehicle.brand" class="w-full h-full object-cover">
                                                </template>
                                                <template x-if="!d.vehicle.photo">
                                                    <div class="w-full h-full flex items-center justify-center text-gray-400">
                                                        <svg class="w-5 h-5 stroke-1.5 fill-none stroke-current" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                                                    </div>
                                                </template>
                                            </div>
                                            <div class="min-w-0">
                                                <p class="font-bold text-gray-900 text-sm truncate" x-text="d.vehicle.brand + ' ' + d.vehicle.model"></p>
                                                <div class="flex items-center gap-1.5 mt-0.5">
                                                    <span class="px-2 py-0.5 text-xs font-mono font-bold bg-white text-gray-800 border border-gray-200 rounded whitespace-nowrap" x-text="d.vehicle.plate_number"></span>
                                                    <span class="text-xs text-gray-500 uppercase font-medium" x-text="d.vehicle.type"></span>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                    <template x-if="!d.vehicle">
                                        <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50/80 border border-amber-200/80 text-amber-800 text-xs font-semibold">
                                            <span>Ditentukan Admin Lapangan</span>
                                        </div>
                                    </template>
                                </div>

                                <div>
                                    <p class="text-gray-400 font-bold uppercase text-[11px] tracking-wider mb-1">Driver Ditugaskan</p>
                                    <template x-if="d.driver">
                                        <div class="flex items-center gap-2.5 p-2 bg-gray-50/80 border border-gray-200/80 rounded-xl">
                                            <div x-data="{ imgError: false }" class="shrink-0">
                                                <template x-if="d.driver.profile_photo && !imgError">
                                                    <img :src="d.driver.profile_photo_url"
                                                         :alt="d.driver.name"
                                                         x-on:error="imgError = true"
                                                         class="w-8 h-8 rounded-full object-cover border border-gray-200">
                                                </template>
                                                <template x-if="!d.driver.profile_photo || imgError">
                                                    <div class="w-8 h-8 rounded-full bg-amber-100 text-amber-800 font-extrabold text-xs flex items-center justify-center"
                                                         x-text="getInitials(d.driver.name, 'D')">
                                                    </div>
                                                </template>
                                            </div>
                                            <div class="min-w-0">
                                                <span class="font-semibold text-sm text-gray-900 block leading-tight" x-text="d.driver.name"></span>
                                                <template x-if="d.driver.phone">
                                                    <span class="text-xs text-gray-500 font-mono" x-text="d.driver.phone"></span>
                                                </template>
                                            </div>
                                        </div>
                                    </template>
                                    <template x-if="!d.driver">
                                        <span class="inline-flex items-center gap-1.5 text-gray-600 font-medium text-xs">
                                            <svg class="w-4 h-4 text-gray-400 shrink-0 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z"/>
                                            </svg>
                                            <span>Tanpa Driver / Lepas Kunci</span>
                                        </span>
                                    </template>
                                </div>
                            </div>

                            {{-- Catatan / Alasan Penolakan Admin --}}
                            <template x-if="d.admin_note">
                                <div class="p-2.5 rounded-xl text-xs border"
                                     :class="d.status === 'rejected' ? 'bg-rose-50/80 border-rose-200 text-rose-800' : 'bg-indigo-50/70 border-indigo-200/70 text-indigo-900'">
                                    <span class="font-bold" x-text="d.status === 'rejected' ? 'Alasan Penolakan:' : 'Catatan Admin:'"></span>
                                    <span x-text="d.admin_note"></span>
                                </div>
                            </template>
                        </div>

                        {{-- TOMBOL AKSI MOBILE --}}
                        <div class="pt-3 border-t border-gray-100 flex items-center justify-between gap-2">
                            <div class="flex-1 flex items-center gap-2">
                                <template x-if="canReview(d)">
                                    <button type="button" 
                                            @click="openReviewModal(d.id)" 
                                            class="w-full py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl text-xs shadow-xs inline-flex items-center justify-center gap-1.5 transition cursor-pointer">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-current shrink-0" viewBox="0 0 24 24">
                                            <path d="M19 3h-4.18C14.4 1.84 13.3 1 12 1c-1.3 0-2.4.84-2.82 2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 0c.55 0 1 .45 1 1s-.45 1-1 1-1-.45-1-1 .45-1 1-1zm2 14H7v-2h7v2zm3-4H7v-2h10v2zm0-4H7V7h10v2z"/>
                                        </svg>
                                        <span>Tinjau &amp; Plot Armada</span>
                                    </button>
                                </template>

                                <template x-if="canContinueToBooking(d)">
                                    <a :href="`/bookings/from-draft/${d.id}`" class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-xs shadow-sm transition inline-flex items-center justify-center gap-1.5">
                                        <span>Lanjutkan ke Peminjaman Resmi</span>
                                        <svg class="w-4 h-4 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                                    </a>
                                </template>

                                <template x-if="d.status === 'converted' && d.booking?.letter_slug">
                                    <a :href="`/bookings/${d.booking.letter_slug}`" class="w-full py-2 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 font-bold rounded-xl text-xs transition inline-flex items-center justify-center gap-1.5">
                                        <span class="font-mono" x-text="d.booking.letter_number || 'Lihat Surat Tugas'"></span>
                                    </a>
                                </template>
                            </div>

                            {{-- DROPDOWN TITIK TIGA MOBILE --}}
                            <template x-if="canEditOrDelete(d)">
                                <div class="relative shrink-0" x-data="{ open: false }">
                                    <button @click="open = !open" @click.away="open = false" type="button" class="p-2.5 text-gray-500 hover:text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-xl focus:outline-hidden transition cursor-pointer">
                                        <svg class="w-4 h-4 fill-current" viewBox="0 0 20 20">
                                            <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z"/>
                                        </svg>
                                    </button>
                                    <div x-show="open" x-cloak class="absolute right-0 bottom-full mb-1.5 w-44 bg-white rounded-xl shadow-xl border border-gray-100 py-1.5 z-30 text-left text-xs space-y-0.5">
                                        <a :href="`/draft-bookings/${d.id}/edit`" class="flex items-center gap-2 px-3.5 py-2 text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 font-semibold transition">
                                            <svg class="w-4 h-4 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125"/></svg>
                                            <span>Edit Draft</span>
                                        </a>
                                        <button type="button" @click="openDeleteModal(`/draft-bookings/${d.id}`); open = false;" class="w-full flex items-center gap-2 px-3.5 py-2 text-rose-600 hover:bg-rose-50 font-bold transition text-left cursor-pointer">
                                            <svg class="w-4 h-4 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                                            <span>Hapus Draft</span>
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                {{-- Empty State Mobile --}}
                <template x-if="!isLoading && filteredDrafts.length === 0">
                    <div class="bg-white rounded-2xl p-8 text-center border border-gray-200 space-y-2">
                        <p class="text-gray-700 font-bold text-base">Belum ada data permohonan armada</p>
                        <p class="text-sm text-gray-500">Silakan buat permohonan baru atau ubah kata kunci/filter status di atas.</p>
                    </div>
                </template>
            </div>

            {{-- 2. TAMPILAN TABEL DESKTOP (REAKTIF TANPA RELOAD) --}}
            <div class="hidden md:block bg-white rounded-2xl border border-gray-200/80 shadow-xs overflow-hidden" :class="{ 'opacity-70 transition-opacity': isLoading }">
                <div class="w-full overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-gray-200/80 bg-gray-50/80 text-xs font-bold text-gray-500 uppercase tracking-wider">
                                <th class="py-3.5 px-3 text-left">Pemohon</th>
                                <th class="py-3.5 px-3 text-left">Jadwal &amp; Kebutuhan</th>
                                <th class="py-3.5 px-3 text-left">Driver Ditugaskan</th>
                                <th class="py-3.5 px-3 text-left">Armada Kendaraan</th>
                                <th class="py-3.5 px-3 text-left">Status</th>
                                <th class="py-3.5 px-3 text-right">Aksi</th>
                                <th class="py-3.5 px-2 w-9 text-center"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm">
                            <template x-for="(d, index) in filteredDrafts" :key="d.id">
                                <tr class="hover:bg-slate-50/80 transition-colors group">
                                    {{-- 1. PEMOHON --}}
                                    <td class="py-3.5 px-3 align-middle max-w-[175px]">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <div x-data="{ imgError: false }" class="shrink-0">
                                                <template x-if="d.user?.profile_photo && !imgError">
                                                    <img :src="d.user.profile_photo_url"
                                                         :alt="d.user.name"
                                                         x-on:error="imgError = true"
                                                         class="w-8 h-8 rounded-full object-cover border border-indigo-200 shadow-2xs">
                                                </template>
                                                <template x-if="!d.user?.profile_photo || imgError">
                                                    <div class="w-8 h-8 rounded-full bg-indigo-50 border border-indigo-200/80 text-indigo-700 font-extrabold text-xs flex items-center justify-center"
                                                         x-text="getInitials(d.user?.name, 'U')">
                                                    </div>
                                                </template>
                                            </div>
                                            <div class="min-w-0">
                                                <div class="font-semibold text-gray-900 text-sm leading-tight truncate" :title="d.user?.name || '-'" x-text="d.user?.name || '-'"></div>
                                                <div class="text-xs font-mono text-gray-400 mt-0.5 truncate" x-text="d.user?.nip || '-'"></div>
                                            </div>
                                        </div>
                                    </td>

                                    {{-- 2. JADWAL & KEBUTUHAN --}}
                                    <td class="py-3.5 px-3 align-middle whitespace-nowrap">
                                        <template x-if="isSameDay(d.start_date, d.end_date)">
                                            <div>
                                                <div class="font-semibold text-sm text-gray-800" x-text="formatDayDate(d.start_date)"></div>
                                                <div class="flex items-center gap-1.5 mt-1">
                                                    <span class="text-xs text-gray-500 font-mono" x-text="formatTimeDot(d.start_date) + ' – ' + formatTimeDot(d.end_date)"></span>
                                                    <span class="px-1.5 py-0.5 text-[11px] font-bold uppercase rounded border"
                                                          :class="(d.drivetrain || '2wd') === '4wd' ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-gray-100 text-gray-700 border-gray-200/80'"
                                                          x-text="(d.drivetrain || '2WD').toUpperCase()"></span>
                                                </div>
                                            </div>
                                        </template>
                                        <template x-if="!isSameDay(d.start_date, d.end_date)">
                                            <div>
                                                <div class="font-semibold text-sm text-gray-800" x-text="formatDayMonth(d.start_date) + ' – ' + formatShortDate(d.end_date)"></div>
                                                <div class="flex items-center gap-1.5 mt-1">
                                                    <span class="text-xs text-gray-500 font-mono" x-text="formatTimeDot(d.start_date) + ' – ' + formatTimeDot(d.end_date)"></span>
                                                    <span class="px-1.5 py-0.5 text-[11px] font-semibold rounded bg-indigo-50 text-indigo-700 border border-indigo-200/70"
                                                          x-text="getTotalDays(d.start_date, d.end_date) + ' Hari'"></span>
                                                    <span class="px-1.5 py-0.5 text-[11px] font-bold uppercase rounded border"
                                                          :class="(d.drivetrain || '2wd') === '4wd' ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-gray-100 text-gray-700 border-gray-200/80'"
                                                          x-text="(d.drivetrain || '2WD').toUpperCase()"></span>
                                                </div>
                                            </div>
                                        </template>
                                    </td>

                                    {{-- 3. DRIVER DITUGASKAN --}}
                                    <td class="py-3.5 px-3 align-middle whitespace-nowrap">
                                        <template x-if="d.driver">
                                            <div class="flex items-center gap-2.5">
                                                <div x-data="{ imgError: false }" class="shrink-0">
                                                    <template x-if="d.driver.profile_photo && !imgError">
                                                        <img :src="d.driver.profile_photo_url"
                                                             :alt="d.driver.name"
                                                             x-on:error="imgError = true"
                                                             class="w-8 h-8 rounded-full object-cover border border-gray-200">
                                                    </template>
                                                    <template x-if="!d.driver.profile_photo || imgError">
                                                        <div class="w-8 h-8 rounded-full bg-amber-100 border border-amber-200 text-amber-800 font-extrabold text-xs flex items-center justify-center"
                                                             x-text="getInitials(d.driver.name, 'D')">
                                                        </div>
                                                    </template>
                                                </div>
                                                <div>
                                                    <div class="font-semibold text-sm text-gray-900 leading-tight" x-text="d.driver.name"></div>
                                                    <div class="text-xs text-gray-500 font-mono mt-0.5" x-text="d.driver.phone || 'Tanpa Kontak'"></div>
                                                </div>
                                            </div>
                                        </template>
                                        <template x-if="!d.driver">
                                            <span class="inline-flex items-center gap-1.5 text-gray-600 font-medium text-sm">
                                                <svg class="w-4 h-4 text-gray-400 shrink-0 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z"/>
                                                </svg>
                                                <span>Lepas Kunci</span>
                                            </span>
                                        </template>
                                    </td>

                                    {{-- 4. ARMADA KENDARAAN --}}
                                    <td class="py-3.5 px-3 align-middle whitespace-nowrap">
                                        <template x-if="d.vehicle">
                                            <div class="flex items-center gap-2.5">
                                                <div class="w-10 h-10 rounded-lg bg-gray-100 border border-gray-200 overflow-hidden shrink-0">
                                                    <template x-if="d.vehicle.photo">
                                                        <img :src="'/storage/' + d.vehicle.photo" :alt="d.vehicle.brand" class="w-full h-full object-cover">
                                                    </template>
                                                    <template x-if="!d.vehicle.photo">
                                                        <div class="w-full h-full flex items-center justify-center text-gray-400">
                                                            <svg class="w-5 h-5 stroke-1.5 fill-none stroke-current" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                                                        </div>
                                                    </template>
                                                </div>
                                                <div>
                                                    <div class="font-semibold text-gray-900 text-sm max-w-[165px] truncate" :title="d.vehicle.brand + ' ' + d.vehicle.model" x-text="d.vehicle.brand + ' ' + d.vehicle.model"></div>
                                                    <div class="mt-0.5 flex items-center gap-1.5">
                                                        <span class="px-1.5 py-0.5 text-xs font-mono font-bold bg-gray-100 text-gray-700 border border-gray-200/80 rounded" x-text="d.vehicle.plate_number"></span>
                                                        <span class="text-[11px] text-gray-500 uppercase font-medium" x-text="d.vehicle.type"></span>
                                                    </div>
                                                </div>
                                            </div>
                                        </template>
                                        <template x-if="!d.vehicle">
                                            <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50/80 border border-amber-200/80 text-amber-800 text-xs font-semibold">
                                                <span>Ditentukan Admin Lapangan</span>
                                            </div>
                                        </template>
                                    </td>

                                    {{-- 5. STATUS --}}
                                    <td class="py-3.5 px-3 align-middle whitespace-nowrap">
                                        <div class="inline-flex flex-col items-start gap-1">
                                            <span class="px-2.5 py-1 text-xs font-bold rounded-full uppercase tracking-wide border inline-flex items-center gap-1.5"
                                                  :class="{
                                                      'bg-emerald-50 text-emerald-800 border-emerald-200': d.status === 'approved',
                                                      'bg-rose-50 text-rose-800 border-rose-200': d.status === 'rejected',
                                                      'bg-blue-50 text-blue-800 border-blue-200': d.status === 'converted',
                                                      'bg-amber-50 text-amber-800 border-amber-200': !['approved', 'rejected', 'converted'].includes(d.status)
                                                  }">
                                                <span class="w-1.5 h-1.5 rounded-full shrink-0"
                                                      :class="{
                                                          'bg-emerald-500': d.status === 'approved',
                                                          'bg-rose-500': d.status === 'rejected',
                                                          'bg-blue-500': d.status === 'converted',
                                                          'bg-amber-500 animate-pulse': !['approved', 'rejected', 'converted'].includes(d.status)
                                                      }"></span>
                                                <span x-text="getStatusLabel(d.status)"></span>
                                            </span>

                                            <template x-if="d.admin_note">
                                                <span :title="d.admin_note"
                                                      class="text-xs max-w-[145px] truncate cursor-help"
                                                      :class="d.status === 'rejected' ? 'text-rose-600 font-medium' : 'text-gray-400'"
                                                      x-text="d.admin_note"></span>
                                            </template>
                                        </div>
                                    </td>

                                    {{-- 6. AKSI OPERASIONAL --}}
                                    <td class="py-3.5 px-3 align-middle text-right whitespace-nowrap">
                                        <div class="inline-flex items-center justify-end gap-1.5">
                                            <template x-if="canReview(d)">
                                                <button type="button" 
                                                        @click="openReviewModal(d.id)" 
                                                        class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-lg text-xs shadow-2xs inline-flex items-center gap-1.5 transition cursor-pointer">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 fill-current shrink-0" viewBox="0 0 24 24">
                                                        <path d="M19 3h-4.18C14.4 1.84 13.3 1 12 1c-1.3 0-2.4.84-2.82 2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 0c.55 0 1 .45 1 1s-.45 1-1 1-1-.45-1-1 .45-1 1-1zm2 14H7v-2h7v2zm3-4H7v-2h10v2zm0-4H7V7h10v2z"/>
                                                    </svg>
                                                    <span>Tinjau &amp; Plot Armada</span>
                                                </button>
                                            </template>

                                            <template x-if="canContinueToBooking(d)">
                                                <a :href="`/bookings/from-draft/${d.id}`" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-lg text-xs shadow-2xs transition inline-flex items-center gap-1.5">
                                                    <span>Lanjutkan Peminjaman</span>
                                                    <svg class="w-3.5 h-3.5 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                                                </a>
                                            </template>

                                            <template x-if="d.status === 'converted' && d.booking?.letter_slug">
                                                <a :href="`/bookings/${d.booking.letter_slug}`"
                                                   :title="d.booking.letter_number || 'Lihat Surat Tugas'"
                                                   class="font-mono font-bold text-xs text-indigo-600 hover:text-indigo-800 hover:underline max-w-[165px] truncate inline-block align-bottom"
                                                   x-text="d.booking.letter_number || 'Lihat Surat Tugas'"></a>
                                            </template>

                                            <template x-if="d.status === 'rejected' || (d.status === 'draft' && !isAdmin())">
                                                <span class="text-xs text-gray-400 italic" x-text="d.status === 'draft' ? 'Menunggu Admin Lapangan' : '—'"></span>
                                            </template>
                                        </div>
                                    </td>

                                    {{-- 7. MENU TITIK TIGA --}}
                                    <td class="py-3.5 px-2 w-9 text-center relative align-middle" x-data="{ open: false }">
                                        <template x-if="canEditOrDelete(d)">
                                            <div>
                                                <button @click="open = !open" @click.away="open = false" type="button" class="p-1.5 text-gray-400 hover:text-gray-700 rounded-lg hover:bg-gray-100 transition focus:outline-hidden cursor-pointer" aria-label="Menu Opsi Aksi">
                                                    <svg class="w-4 h-4 fill-current" viewBox="0 0 20 20">
                                                        <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z"/>
                                                    </svg>
                                                </button>

                                                <div x-show="open" x-cloak 
                                                     :class="(filteredDrafts.length - index <= 2 && filteredDrafts.length > 2) ? 'bottom-full mb-1' : 'top-full mt-1'"
                                                     class="absolute right-2 w-44 bg-white rounded-xl shadow-xl border border-gray-100 py-1.5 z-50 text-left text-xs space-y-0.5">
                                                    <a :href="`/draft-bookings/${d.id}/edit`" class="flex items-center gap-2 px-3.5 py-2 text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 font-semibold transition">
                                                        <svg class="w-4 h-4 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125"/></svg>
                                                        <span>Edit Draft</span>
                                                    </a>
                                                    <button type="button" @click="openDeleteModal(`/draft-bookings/${d.id}`); open = false;" class="w-full flex items-center gap-2 px-3.5 py-2 text-rose-600 hover:bg-rose-50 font-bold transition text-left cursor-pointer">
                                                        <svg class="w-4 h-4 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                                                        <span>Hapus Draft</span>
                                                    </button>
                                                </div>
                                            </div>
                                        </template>
                                    </td>
                                </tr>
                            </template>

                            {{-- Empty State Desktop --}}
                            <template x-if="!isLoading && filteredDrafts.length === 0">
                                <tr>
                                    <td colspan="7" class="p-12 text-center">
                                        <div class="max-w-sm mx-auto space-y-1.5">
                                            <p class="text-gray-700 font-bold text-base">Belum ada data permohonan armada</p>
                                            <p class="text-sm text-gray-500">Klik tombol <span class="font-semibold text-indigo-600">Permohonan Baru</span> di kanan atas untuk mengajukan peminjaman kendaraan.</p>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- PAGINASI REAKTIF TANPA RELOAD --}}
            <div x-show="lastPage > 1" x-cloak class="bg-white rounded-2xl border border-gray-200/80 px-4 py-3 shadow-xs flex flex-col sm:flex-row items-center justify-between gap-3">
                <p class="text-xs text-gray-500 font-medium">
                    Menampilkan <span class="font-bold text-gray-800" x-text="fromItem"></span> – <span class="font-bold text-gray-800" x-text="toItem"></span> dari <span class="font-bold text-gray-800" x-text="totalItems"></span> pengajuan
                </p>
                <div class="flex items-center gap-1.5">
                    <button type="button"
                            @click="fetchDrafts(currentPage - 1)"
                            :disabled="currentPage <= 1 || isLoading"
                            class="px-3 py-1.5 text-xs font-semibold rounded-lg border border-gray-200 bg-white text-gray-700 hover:bg-gray-50 disabled:opacity-40 disabled:cursor-not-allowed transition cursor-pointer">
                        Sebelumnya
                    </button>
                    <span class="px-3 py-1.5 text-xs font-bold text-gray-700">
                        Halaman <span x-text="currentPage"></span> / <span x-text="lastPage"></span>
                    </span>
                    <button type="button"
                            @click="fetchDrafts(currentPage + 1)"
                            :disabled="currentPage >= lastPage || isLoading"
                            class="px-3 py-1.5 text-xs font-semibold rounded-lg border border-gray-200 bg-white text-gray-700 hover:bg-gray-50 disabled:opacity-40 disabled:cursor-not-allowed transition cursor-pointer">
                        Berikutnya
                    </button>
                </div>
            </div>
        </div>
        
        {{-- MODAL KONFIRMASI HAPUS (DELETE MODAL) --}}
        <div x-show="deleteModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-xs p-4">
            <div class="bg-white rounded-2xl max-w-sm w-full p-6 space-y-4 shadow-2xl overflow-hidden text-center" @click.away="deleteModal = false">
                <div class="mx-auto flex items-center justify-center h-12 w-12 rounded-full bg-rose-100 text-rose-600 mb-2">
                    <svg class="h-6 w-6 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                </div>

                <h3 class="text-base font-bold text-gray-900">Hapus Draft Permohonan?</h3>
                <p class="text-sm text-gray-500">Tindakan ini tidak dapat dibatalkan. Data draft permohonan armada akan dihapus secara permanen dari sistem.</p>

                <div class="flex items-center justify-center gap-2 pt-2">
                    <button type="button" @click="deleteModal = false" class="w-full px-4 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-xl text-sm transition cursor-pointer">
                        Batal
                    </button>
                    
                    <form :action="deleteActionUrl" method="POST" class="w-full">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="w-full px-4 py-2.5 bg-rose-600 hover:bg-rose-700 text-white font-bold rounded-xl text-sm shadow-md transition cursor-pointer">
                            Ya, Hapus
                        </button>
                    </form>
                </div>
            </div>
        </div>

        {{-- MODAL REVIEW ADMIN LAPANGAN --}}
        <div x-show="reviewModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-xs p-4">
            <div class="bg-white rounded-2xl max-w-lg w-full overflow-hidden shadow-2xl border border-gray-100 max-h-[90vh] flex flex-col" @click.away="reviewModal = false">
                
                {{-- HEADER MODAL --}}
                <div class="bg-indigo-600 px-6 py-4 text-white flex justify-between items-center shrink-0">
                    <div>
                        <h3 class="font-bold text-base flex items-center gap-2">
                            <svg class="w-5 h-5 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>
                                <rect x="8" y="2" width="8" height="4" rx="1" ry="1"/>
                                <path d="m9 14 2 2 4-4"/>
                            </svg>
                            <span>Tinjau &amp; Alokasikan Armada</span>
                        </h3>
                        <p class="text-xs text-indigo-100 font-mono mt-0.5" x-text="activeDraft ? activeDraft.letter_number || 'Draft Permohonan' : ''"></p>
                    </div>
                    <button type="button" @click="reviewModal = false" class="text-white/80 hover:text-white p-1 rounded-lg hover:bg-white/10 transition cursor-pointer">
                        <svg class="w-5 h-5 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <form :action="`/draft-bookings/${activeDraft?.id}/review`" 
                      method="POST" 
                      @submit="submitReview($event)"
                      class="p-6 space-y-4 overflow-y-auto flex-1">
                    @csrf

                    {{-- RINCIAN DRAFT PERMOHONAN --}}
                    <div class="p-3.5 bg-gray-50 rounded-xl space-y-2 text-xs border border-gray-200/80">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-gray-500 font-medium">Pemohon:</span>
                            <div class="flex items-center gap-2 min-w-0"
                                 x-data="{ imgError: false }"
                                 x-effect="activeDraft; imgError = false">
                                <template x-if="activeDraft?.user?.profile_photo && !imgError">
                                    <img :src="activeDraft.user.profile_photo_url"
                                         :alt="activeDraft.user.name"
                                         x-on:error="imgError = true"
                                         class="w-5 h-5 rounded-full object-cover border border-gray-200 shrink-0">
                                </template>
                                <template x-if="!activeDraft?.user?.profile_photo || imgError">
                                    <div class="w-5 h-5 rounded-full bg-indigo-100 border border-indigo-200 text-indigo-700 font-extrabold text-[10px] flex items-center justify-center shrink-0"
                                         x-text="getInitials(activeDraft?.user?.name, 'U')">
                                    </div>
                                </template>
                                <span class="font-bold text-gray-900 truncate" x-text="activeDraft?.user?.name || '-'"></span>
                            </div>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-500 font-medium">Kebutuhan Kendaraan:</span>
                            <span class="font-bold text-indigo-600 uppercase" x-text="activeDraft?.drivetrain || '2WD'"></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-500 font-medium">Waktu Mulai:</span>
                            <span class="font-bold text-gray-900" x-text="formatDate(activeDraft?.start_date)"></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-500 font-medium">Waktu Selesai:</span>
                            <span class="font-bold text-gray-900" x-text="formatDate(activeDraft?.end_date)"></span>
                        </div>
                    </div>

                    {{-- PESAN ERROR MODAL --}}
                    <div x-show="errorMessage" x-cloak class="p-3 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-700 font-bold flex items-center gap-2">
                        <svg class="w-4 h-4 text-rose-600 shrink-0 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                        <span x-text="errorMessage"></span>
                    </div>

                    {{-- RADIO KEPUTUSAN (SETUJUI / TOLAK) --}}
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">Keputusan Alokasi <span class="text-rose-500">*</span></label>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="cursor-pointer p-2.5 rounded-xl border text-center text-xs font-bold transition flex items-center justify-center gap-1.5"
                                :class="actionType === 'approve' ? 'bg-emerald-50 border-emerald-500 text-emerald-700 shadow-xs' : 'border-gray-200 text-gray-600 hover:bg-gray-50'">
                                <input type="radio" name="action" value="approve" x-model="actionType" class="hidden">
                                <svg class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                                    <polyline points="22 4 12 14.01 9 11.01"/>
                                </svg>
                                <span>Setujui &amp; Alokasi</span>
                            </label>

                            <label class="cursor-pointer p-2.5 rounded-xl border text-center text-xs font-bold transition flex items-center justify-center gap-1.5"
                                :class="actionType === 'reject' ? 'bg-rose-50 border-rose-500 text-rose-700 shadow-xs' : 'border-gray-200 text-gray-600 hover:bg-gray-50'">
                                <input type="radio" name="action" value="reject" x-model="actionType" class="hidden">
                                <svg class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="10"/>
                                    <line x1="15" y1="9" x2="9" y2="15"/>
                                    <line x1="9" y1="9" x2="15" y2="15"/>
                                </svg>
                                <span>Tolak Permohonan</span>
                            </label>
                        </div>
                    </div>

                    {{-- FORM CARD GRID PILIHAN KENDARAAN & DRIVER --}}
                    <div x-show="actionType === 'approve'" class="space-y-5 pt-1" x-cloak>
                        
                        {{-- 1. CARD GRID PILIHAN ARMADA KENDARAAN READY --}}
                        <div class="space-y-2">
                            <label class="block text-xs font-bold text-gray-700">
                                Pilih Unit Armada Kendaraan <span class="text-rose-500">*</span>
                            </label>

                            <input type="hidden" name="vehicle_id" x-model="selectedVehicleId" :required="actionType === 'approve'">

                            <div class="space-y-2">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <template x-for="v in availableVehicles" :key="v.id">
                                        <div @click="selectedVehicleId = v.id"
                                            :class="{
                                                'border-indigo-600 bg-indigo-50/50 ring-2 ring-indigo-500/20 shadow-2xs': selectedVehicleId == v.id,
                                                'border-gray-200 bg-white hover:border-gray-300 hover:bg-gray-50/50': selectedVehicleId != v.id
                                            }"
                                            class="relative p-3.5 rounded-xl border cursor-pointer transition flex items-start gap-3 group">
                                            
                                            <div class="absolute top-3 right-3">
                                                <div :class="selectedVehicleId == v.id ? 'bg-indigo-600 border-indigo-600 text-white' : 'border-gray-300 bg-white'"
                                                    class="w-5 h-5 rounded-full border flex items-center justify-center transition">
                                                    <svg x-show="selectedVehicleId == v.id" class="w-3 h-3 stroke-current stroke-3 fill-none" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                        <polyline points="20 6 9 17 4 12"/>
                                                    </svg>
                                                </div>
                                            </div>

                                            <div class="w-16 h-16 rounded-lg bg-gray-100 border border-gray-200 overflow-hidden shrink-0 relative">
                                                <template x-if="v.photo">
                                                    <img :src="'/storage/' + v.photo" :alt="v.brand" class="w-full h-full object-cover">
                                                </template>
                                                <template x-if="!v.photo">
                                                    <div class="w-full h-full flex flex-col items-center justify-center text-gray-400 bg-gray-50">
                                                        <svg class="w-6 h-6 stroke-1.5 fill-none stroke-current" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                            <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                                                            <circle cx="8.5" cy="8.5" r="1.5"/>
                                                            <polyline points="21 15 16 10 5 21"/>
                                                        </svg>
                                                    </div>
                                                </template>
                                                <span class="absolute top-0 left-0 bg-gray-900/80 backdrop-blur-xs text-white text-[10px] font-mono font-black px-1.5 py-0.5 rounded-br-md" x-text="v.code || 'N/A'"></span>
                                            </div>

                                            <div class="space-y-1 pr-6 min-w-0">
                                                <div class="flex items-center gap-1.5 flex-wrap">
                                                    <span class="text-[10px] font-extrabold uppercase px-1.5 py-0.5 rounded border"
                                                        :class="v.type === 'monitoring' 
                                                            ? 'bg-amber-50 text-amber-800 border-amber-200' 
                                                            : 'bg-indigo-50 text-indigo-800 border-indigo-200'"
                                                        x-text="v.type === 'monitoring' ? 'Monitoring' : 'Operational'">
                                                    </span>
                                                    <h4 class="font-bold text-xs text-gray-900 truncate" x-text="v.brand + ' ' + v.model"></h4>
                                                </div>

                                                <p class="font-mono text-xs font-bold text-indigo-600 uppercase" x-text="v.plate_number"></p>

                                                <div class="flex items-center gap-1.5 text-[11px] text-gray-500 pt-0.5 flex-wrap">
                                                    <span x-text="(v.capacity || '4') + ' Kursi'"></span>
                                                    <span>•</span>
                                                    <span class="uppercase font-semibold text-gray-700 bg-gray-100 px-1.5 py-0.2 rounded border border-gray-200 text-[10px]" x-text="v.drivetrain ? v.drivetrain.toUpperCase() : '2WD'"></span>
                                                </div>
                                            </div>

                                        </div>
                                    </template>
                                </div>

                                <template x-if="availableVehicles.length === 0">
                                    <p class="text-xs text-rose-600 font-bold p-3 bg-rose-50 border border-rose-200 rounded-xl flex items-center gap-2">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0 text-rose-600" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/>
                                            <line x1="12" y1="9" x2="12" y2="13"/>
                                            <line x1="12" y1="17" x2="12.01" y2="17"/>
                                        </svg>
                                        <span>Seluruh armada telah terpakai / bentrok pada rentang jadwal ini.</span>
                                    </p>
                                </template>
                            </div>
                        </div>

                        {{-- 2. CARD GRID PILIHAN DRIVER / PENGEMUDI --}}
                        <div class="space-y-2">
                            <label class="block text-xs font-bold text-gray-700">
                                Penunjukan Driver / Pengemudi <span class="text-gray-400 font-normal lowercase">(opsional)</span>
                            </label>

                            <input type="hidden" name="driver_id" x-model="selectedDriverId">

                            <div class="space-y-3">
                                {{-- DRIVER UTAMA / RESMI --}}
                                <template x-if="availableDrivers.length > 0">
                                    <div class="space-y-2">
                                        <span class="text-xs font-extrabold text-indigo-900 uppercase tracking-wider block">Driver Utama / Resmi:</span>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                            <template x-for="d in availableDrivers" :key="d.id">
                                                <div @click="selectedDriverId = (selectedDriverId == d.id ? '' : d.id)"
                                                    :class="{
                                                        'border-indigo-600 bg-indigo-50/50 ring-2 ring-indigo-500/20 shadow-2xs': selectedDriverId == d.id,
                                                        'border-gray-200 bg-white hover:border-gray-300 hover:bg-gray-50/50': selectedDriverId != d.id
                                                    }"
                                                    class="relative p-3 rounded-xl border cursor-pointer transition flex items-center gap-3 group">
                                                    
                                                    <div class="absolute top-3 right-3">
                                                        <div :class="selectedDriverId == d.id ? 'bg-indigo-600 border-indigo-600 text-white' : 'border-gray-300 bg-white'"
                                                            class="w-5 h-5 rounded-full border flex items-center justify-center transition">
                                                            <svg x-show="selectedDriverId == d.id" class="w-3 h-3 stroke-current stroke-3 fill-none" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                                <polyline points="20 6 9 17 4 12"/>
                                                            </svg>
                                                        </div>
                                                    </div>

                                                    {{-- FOTO PROFIL / AVATAR INISIAL DRIVER --}}
                                                    <div x-data="{ imgError: false }" class="shrink-0">
                                                        <template x-if="d.profile_photo && !imgError">
                                                            <img :src="d.profile_photo_url"
                                                                 :alt="d.name"
                                                                 x-on:error="imgError = true"
                                                                 class="w-10 h-10 rounded-lg object-cover border border-indigo-200 bg-indigo-50">
                                                        </template>
                                                        <template x-if="!d.profile_photo || imgError">
                                                            <div class="w-10 h-10 rounded-lg bg-indigo-100 border border-indigo-200 text-indigo-700 font-extrabold text-sm flex items-center justify-center"
                                                                 x-text="getInitials(d.name, 'D')">
                                                            </div>
                                                        </template>
                                                    </div>

                                                    <div class="space-y-0.5 pr-6 min-w-0">
                                                        <h4 class="font-bold text-xs text-gray-900 truncate" x-text="d.name"></h4>
                                                        <div class="flex items-center gap-1 text-[11px] font-semibold text-emerald-600">
                                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                                <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>
                                                            </svg>
                                                            <span x-text="d.phone || 'Tidak Ada Kontak'"></span>
                                                        </div>
                                                    </div>

                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </template>

                                {{-- ANGGOTA TIM PERMOHONAN INI --}}
                                <template x-if="activeDraft && activeDraft.participants_users && activeDraft.participants_users.length > 0">
                                    <div class="space-y-2 pt-1">
                                        <span class="text-xs font-extrabold text-amber-900 uppercase tracking-wider block">Anggota Tim Permohonan Ini (Pengemudi Cadangan):</span>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                            <template x-for="p in activeDraft.participants_users" :key="p.id">
                                                <div @click="selectedDriverId = (selectedDriverId == p.id ? '' : p.id)"
                                                    :class="{
                                                        'border-amber-500 bg-amber-50/60 ring-2 ring-amber-500/20 shadow-2xs': selectedDriverId == p.id,
                                                        'border-gray-200 bg-white hover:border-gray-300 hover:bg-gray-50/50': selectedDriverId != p.id
                                                    }"
                                                    class="relative p-3 rounded-xl border cursor-pointer transition flex items-center gap-3 group">
                                                    
                                                    <div class="absolute top-3 right-3">
                                                        <div :class="selectedDriverId == p.id ? 'bg-amber-600 border-amber-600 text-white' : 'border-gray-300 bg-white'"
                                                            class="w-5 h-5 rounded-full border flex items-center justify-center transition">
                                                            <svg x-show="selectedDriverId == p.id" class="w-3 h-3 stroke-current stroke-3 fill-none" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                                <polyline points="20 6 9 17 4 12"/>
                                                            </svg>
                                                        </div>
                                                    </div>

                                                    {{-- FOTO PROFIL / AVATAR INISIAL ANGGOTA TIM --}}
                                                    <div x-data="{ imgError: false }" class="shrink-0">
                                                        <template x-if="p.profile_photo && !imgError">
                                                            <img :src="p.profile_photo_url"
                                                                 :alt="p.name"
                                                                 x-on:error="imgError = true"
                                                                 class="w-10 h-10 rounded-lg object-cover border border-amber-200 bg-amber-50">
                                                        </template>
                                                        <template x-if="!p.profile_photo || imgError">
                                                            <div class="w-10 h-10 rounded-lg bg-amber-100 border border-amber-200 text-amber-800 font-extrabold text-sm flex items-center justify-center"
                                                                 x-text="getInitials(p.name, 'P')">
                                                            </div>
                                                        </template>
                                                    </div>

                                                    <div class="space-y-0.5 pr-6 min-w-0">
                                                        <h4 class="font-bold text-xs text-gray-900 truncate" x-text="p.name"></h4>
                                                        <span class="inline-block text-[10px] font-bold text-amber-800 bg-amber-100/80 px-1.5 py-0.2 rounded border border-amber-200/80">Anggota Tim</span>
                                                    </div>

                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </template>

                                {{-- ALERT DRIVER KOSONG --}}
                                <template x-if="availableDrivers.length === 0">
                                    <p class="text-xs text-amber-800 font-medium p-3 bg-amber-50 border border-amber-200 rounded-xl flex items-center gap-2">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0 text-amber-600" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                            <circle cx="12" cy="12" r="10"/>
                                            <line x1="12" y1="16" x2="12" y2="12"/>
                                            <line x1="12" y1="8" x2="12.01" y2="8"/>
                                        </svg>
                                        <span>Seluruh driver resmi sedang bertugas. Anda dapat menunjuk Anggota Tim di atas atau biarkan lepas kunci.</span>
                                    </p>
                                </template>
                            </div>
                        </div>

                    </div>

                    {{-- CATATAN ADMIN / ALASAN PENOLAKAN --}}
                    <div>
                        <label class="block text-xs font-bold text-gray-800 uppercase mb-1">
                            <span x-text="actionType === 'reject' ? 'Alasan Penolakan' : 'Catatan Admin Lapangan'"></span>
                            <span x-show="actionType === 'reject'" class="text-rose-500">*</span>
                            <span x-show="actionType === 'approve'" class="text-gray-400 font-normal lowercase">(opsional)</span>
                        </label>
                        <textarea name="admin_note" 
                                  x-model="adminNote" 
                                  rows="2" 
                                  :required="actionType === 'reject'"
                                  class="w-full rounded-xl border-gray-300 text-xs focus:ring-indigo-500 focus:border-indigo-500" 
                                  :placeholder="actionType === 'reject' ? 'Tuliskan alasan penolakan permohonan secara jelas...' : 'Tuliskan catatan tambahan jika ada...'"></textarea>
                    </div>

                    {{-- TOMBOL SUBMIT DYNAMIS --}}
                    <div class="flex items-center justify-end gap-2 pt-3 border-t">
                        <button type="button" @click="reviewModal = false" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-xl text-xs transition cursor-pointer">
                            Batal
                        </button>

                        <button type="submit" 
                                class="px-4 py-2 text-white font-bold rounded-xl text-xs shadow-md transition flex items-center gap-1.5 cursor-pointer"
                                :class="actionType === 'approve' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-rose-600 hover:bg-rose-700'">
                            <template x-if="actionType === 'approve'">
                                <svg class="w-4 h-4 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><path d="m5 12 5 5L20 7"/></svg>
                            </template>
                            <template x-if="actionType === 'reject'">
                                <svg class="w-4 h-4 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                            </template>
                            <span x-text="actionType === 'approve' ? 'Setujui & Alokasikan' : 'Konfirmasi Penolakan'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>