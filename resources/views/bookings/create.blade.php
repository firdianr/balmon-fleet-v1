<x-app-layout>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        .autofill-highlight {
            animation: highlightGreen 2s ease-out;
        }
        @keyframes highlightGreen {
            0% {
                border-color: #22c55e;
                box-shadow: 0 0 0 4px rgba(34, 197, 94, 0.25);
            }
            100% {
                border-color: #d1d5db;
                box-shadow: none;
            }
        }
    </style>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h2 class="font-bold text-2xl text-gray-800 leading-tight">
                    {{ __('Pengajuan Permohonan Peminjaman Armada') }}
                </h2>
                <p class="text-sm text-gray-600 mt-1">
                    Lengkapi formulir permohonan untuk pengajuan kendaraan dinas operasional maupun monitoring.
                </p>
            </div>
            <a href="{{ route('bookings.index') }}" 
               class="inline-flex items-center gap-2 px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-bold rounded-lg transition">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-gray-600 stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="19" y1="12" x2="5" y2="12"/>
                    <polyline points="12 19 5 12 12 5"/>
                </svg>
                <span>Kembali ke Riwayat Booking</span>
            </a>
        </div>
    </x-slot>

    @php
        $oldStart = old('start_date');
        $oldEnd   = old('end_date');
        $oldType  = old('booking_type', 'single_day');

        $oldSingleDate = '';
        $oldStartTime  = '08:00';
        $oldEndTime    = '17:00';

        $oldStartMultiDate = '';
        $oldStartMultiTime = '08:00';
        $oldEndMultiDate   = '';
        $oldEndMultiTime   = '17:00';

        if ($oldStart && $oldEnd) {
            $sParts = explode(' ', str_replace('T', ' ', $oldStart));
            $eParts = explode(' ', str_replace('T', ' ', $oldEnd));

            if ($oldType === 'single_day') {
                $oldSingleDate = $sParts[0] ?? '';
                $oldStartTime  = isset($sParts[1]) ? substr($sParts[1], 0, 5) : '08:00';
                $oldEndTime    = isset($eParts[1]) ? substr($eParts[1], 0, 5) : '17:00';
            } else {
                $oldStartMultiDate = $sParts[0] ?? '';
                $oldStartMultiTime = isset($sParts[1]) ? substr($sParts[1], 0, 5) : '08:00';
                $oldEndMultiDate   = $eParts[0] ?? '';
                $oldEndMultiTime   = isset($eParts[1]) ? substr($eParts[1], 0, 5) : '17:00';
            }
        }
    @endphp

    <div class="pt-2 pb-6 px-1" x-data="{
        // State Tipe Dokumen (Surat Tugas / Nota Dinas)
        documentType: '{{ old('letter_type', 'surat_tugas') }}',
        
        vehicleType: '{{ old('vehicle_type', 'operational') }}',
        selectedVehicleId: '{{ old('vehicle_id', '') }}',
        showConfirmModal: false,
        isParsing: false,
        
        users: {{ Illuminate\Support\Js::from($users) }},
        monitoringVehicles: {{ Illuminate\Support\Js::from($monitoringVehicles) }},
        
        letterNumber: '{{ old('letter_number', '') }}',
        letterFile: '{{ old('letter_file_temp', '') }}',
        destination: '{{ old('destination', '') }}',
        purpose: '{{ old('purpose', '') }}',

        bookingType: '{{ $oldType }}',
        singleDate: '{{ $oldSingleDate }}',
        startTime: '{{ $oldStartTime }}',
        endTime: '{{ $oldEndTime }}',

        startDateOnlyMulti: '{{ $oldStartMultiDate }}',
        startTimeMulti: '{{ $oldStartMultiTime }}',
        endDateOnlyMulti: '{{ $oldEndMultiDate }}',
        endTimeMulti: '{{ $oldEndMultiTime }}',

        get finalStartDate() {
            if (this.bookingType === 'single_day') {
                return this.singleDate ? `${this.singleDate} ${this.startTime}:00` : '';
            }
            return (this.startDateOnlyMulti && this.startTimeMulti) ? `${this.startDateOnlyMulti} ${this.startTimeMulti}:00` : '';
        },

        get finalEndDate() {
            if (this.bookingType === 'single_day') {
                return this.singleDate ? `${this.singleDate} ${this.endTime}:00` : '';
            }
            return (this.endDateOnlyMulti && this.endTimeMulti) ? `${this.endDateOnlyMulti} ${this.endTimeMulti}:00` : '';
        },

        formatHumanDate(dateTimeString) {
            if (!dateTimeString) return '-';
            
            // Mengubah string tanggal menjadi objek Date
            const date = new Date(dateTimeString.replace(' ', 'T'));
            if (isNaN(date.getTime())) return dateTimeString; // Fallback jika format tidak valid

            // Format tanggal ke Bahasa Indonesia
            const formattedDate = new Intl.DateTimeFormat('id-ID', {
                day: 'numeric',
                month: 'long',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                hour12: false
            }).format(date);

            return formattedDate.replace('.', ':') + ' WIB';
        },

        selectedUserIds: {{ Illuminate\Support\Js::from(old('participants', [''])) }}.map(id => String(id)),

        addMember() {
            this.selectedUserIds.push('');
        },

        removeMember(index) {
            if (this.selectedUserIds.length > 1) {
                this.selectedUserIds.splice(index, 1);
            }
        },

        getAvailableUsers(currentIndex) {
            return this.users.filter(u => {
                const isSelectedElsewhere = this.selectedUserIds.some((selectedId, idx) => {
                    return idx !== currentIndex && String(selectedId) === String(u.id);
                });
                return !isSelectedElsewhere;
            });
        },

        showToast(icon, title, text = '') {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: icon,
                title: title,
                text: text,
                showConfirmButton: false,
                timer: 3500,
                timerProgressBar: true
            });
        },

        triggerHighlight() {
            this.$nextTick(() => {
                const fields = ['document_type_section', 'letter_number', 'destination', 'purpose', 'single_date', 'start_date_multi', 'end_date_multi'];
                fields.forEach(fieldId => {
                    const el = document.getElementById(fieldId);
                    if (el) {
                        el.classList.remove('autofill-highlight');
                        void el.offsetWidth;
                        el.classList.add('autofill-highlight');
                    }
                });
            });
        },

        async handleFileUpload(event) {
            const file = event.target.files[0];
            if (!file) return;

            const formData = new FormData();
            formData.append('document', file);
            formData.append('document_type', this.documentType);
            formData.append('_token', '{{ csrf_token() }}');

            this.isParsing = true;
            this.showToast('info', 'Menganalisis & mengekstrak dokumen...');

            try {
                const response = await fetch('{{ route('bookings.parse_document') }}', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    const data = result.data;

                    // Otomatis pilih radio button Surat Tugas / Nota Dinas
                    if (data.letter_type && ['surat_tugas', 'nota_dinas'].includes(data.letter_type)) {
                        this.documentType = data.letter_type;
                    }

                    if (data.letter_number) this.letterNumber = data.letter_number;
                    if (data.letter_file) this.letterFile = data.letter_file;
                    if (data.destination) this.destination = data.destination;
                    if (data.purpose) this.purpose = data.purpose;

                    if (data.start_date && data.end_date) {
                        const sParts = data.start_date.replace('T', ' ').split(' ');
                        const eParts = data.end_date.replace('T', ' ').split(' ');

                        const sDate = sParts[0];
                        const eDate = eParts[0];
                        
                        const sTime = (sParts[1] && sParts[1].length >= 5) ? sParts[1].substring(0, 5) : '08:00';
                        const eTime = (eParts[1] && eParts[1].length >= 5) ? eParts[1].substring(0, 5) : '17:00';

                        if (sDate === eDate) {
                            this.bookingType = 'single_day';
                            this.singleDate = sDate;
                            this.startTime = sTime;
                            this.endTime = eTime;
                        } else {
                            this.bookingType = 'multi_day';
                            this.startDateOnlyMulti = sDate;
                            this.startTimeMulti = sTime;
                            this.endDateOnlyMulti = eDate;
                            this.endTimeMulti = eTime;
                        }
                    }

                    if (data.user_ids && data.user_ids.length > 0) {
                        this.selectedUserIds = data.user_ids.map(id => String(id));
                    }

                    const detectedLabel = this.documentType === 'nota_dinas' ? 'Nota Dinas' : 'Surat Tugas';
                    this.showToast('success', 'Autofill Berhasil!', `Data ${detectedLabel} berhasil diekstrak.`);
                    this.triggerHighlight();
                } else {
                    this.showToast('error', 'Gagal Membaca Dokumen', result.message || 'Terjadi kesalahan pada parsing file.');
                }
            } catch (error) {
                this.showToast('error', 'Kesalahan Server', 'Gagal memproses dokumen.');
            } finally {
                this.isParsing = false;
            }
        },

        getSelectedVehicleDetail() {
            if (this.vehicleType === 'monitoring' && this.selectedVehicleId) {
                return this.monitoringVehicles.find(v => v.id == this.selectedVehicleId);
            }
            return null;
        },

        signaturePad: null,
        signatureData: '',
        signatureError: '',

        initSignaturePad() {
            this.$nextTick(() => {
                setTimeout(() => {
                    const canvas = this.$refs.signatureCanvas;
                    if (!canvas) return;

                    // Dapatkan lebar real dari kontainer canvas
                    const width = canvas.offsetWidth || canvas.parentElement.clientWidth || 400;
                    const height = 160; // Tinggi fixed canvas (px)

                    const ratio = Math.max(window.devicePixelRatio || 1, 1);
                    canvas.width = width * ratio;
                    canvas.height = height * ratio;
                    
                    const ctx = canvas.getContext('2d');
                    ctx.scale(ratio, ratio);

                    // Inisialisasi SignaturePad jika belum ada, atau clear jika sudah ada
                    const SignaturePadClass = window.SignaturePad || SignaturePad;
                    
                    if (!this.signaturePad) {
                        this.signaturePad = new SignaturePadClass(canvas, {
                            backgroundColor: 'rgba(255, 255, 255)', // Transparan
                            penColor: 'rgb(0, 0, 128)',                // Biru Navy
                            minWidth: 1.5,
                            maxWidth: 3.5
                        });
                    } else {
                        this.signaturePad.clear();
                    }
                }, 150); // Delay 150ms memberi waktu CSS modal tampil utuh
            });
        },

        clearSignature() {
            if (this.signaturePad) {
                this.signaturePad.clear();
                this.signatureError = '';
            }
        },

        submitForm() {
            if (!this.signaturePad || this.signaturePad.isEmpty()) {
                this.signatureError = 'Tanda tangan wajib diisi sebelum mengirimkan pengajuan!';
                return;
            }

            this.signatureError = '';
            // Ambil string Base64 PNG dan set ke x-model signatureData
            this.signatureData = this.signaturePad.toDataURL('image/png');

            this.$nextTick(() => {
                this.$refs.bookingForm.submit();
            });
        }
    }">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">

            {{-- CARD BIRU --}}
            <div class="bg-indigo-50/80 p-5 rounded-xl border border-indigo-200 shadow-xs space-y-4">

                {{-- AUTO-FILL UPLOAD CARD --}}
                {{-- <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                    <div class="flex items-start gap-3">
                        <div class="p-2.5 bg-indigo-600 text-white rounded-lg shadow-xs shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 fill-none stroke-current stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                <polyline points="14 2 14 8 20 8"/>
                                <line x1="16" y1="13" x2="8" y2="13"/>
                                <line x1="16" y1="17" x2="8" y2="17"/>
                            </svg>
                        </div>
                        <div>
                            <h4 class="font-bold text-indigo-950 text-sm">Unggah Dokumen (Auto-Fill Form)</h4>
                            <p class="text-xs text-indigo-700 mt-0.5">Unggah berkas PDF Surat Tugas atau Nota Dinas untuk mengekstrak data otomatis via AI.</p>
                        </div>
                    </div>

                    <label class="cursor-pointer inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-lg shadow-xs transition shrink-0 w-full sm:w-auto" :class="{ 'opacity-50 cursor-not-allowed': isParsing }">
                        <template x-if="!isParsing">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                <polyline points="17 8 12 3 7 8"/>
                                <line x1="12" y1="3" x2="12" y2="15"/>
                            </svg>
                        </template>
                        <span x-text="isParsing ? 'Membaca Dokumen...' : 'Unggah PDF Dokumen'"></span>
                        <input type="file" accept="application/pdf" class="hidden" @change="handleFileUpload" :disabled="isParsing">
                    </label>
                </div> --}}

                {{-- PILIHAN JENIS DOKUMEN (CARD VISUAL) --}}
                <div id="document_type_section" class="pt-3 border-indigo-200/70 space-y-2.5">
                    {{-- kalau mau di tambah garis, tambah ini pada class "border-t" --}}
                    <span class="block text-xs font-bold text-indigo-950">Pilih Jenis Dokumen:</span>
                    
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        {{-- CARD SURAT TUGAS --}}
                        <label class="relative flex flex-col p-3.5 bg-white border-2 rounded-xl cursor-pointer transition hover:border-indigo-300"
                            :class="documentType === 'surat_tugas' ? 'border-indigo-600 bg-indigo-50/40 ring-2 ring-indigo-500/20 shadow-2xs' : 'border-gray-200'">
                            <div class="flex items-center justify-between mb-1.5">
                                <div class="flex items-center gap-2 font-bold text-xs sm:text-sm text-gray-900">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-indigo-600 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>
                                        <rect x="8" y="2" width="8" height="4" rx="1" ry="1"/>
                                    </svg>
                                    <span>Surat Tugas</span>
                                </div>
                                <input type="radio" name="document_type_radio" value="surat_tugas" x-model="documentType" class="text-indigo-600 focus:ring-indigo-500">
                            </div>
                            <p class="text-[11px] text-gray-500 leading-relaxed">
                                Dokumen resmi Surat Tugas yang diterbitkan dan ditandatangani Pejabat.
                            </p>
                        </label>

                        {{-- CARD NOTA DINAS --}}
                        <label class="relative flex flex-col p-3.5 bg-white border-2 rounded-xl cursor-pointer transition hover:border-amber-300"
                            :class="documentType === 'nota_dinas' ? 'border-amber-500 bg-amber-50/40 ring-2 ring-amber-500/20 shadow-2xs' : 'border-gray-200'">
                            <div class="flex items-center justify-between mb-1.5">
                                <div class="flex items-center gap-2 font-bold text-xs sm:text-sm text-gray-900">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-amber-600 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                        <polyline points="14 2 14 8 20 8"/>
                                    </svg>
                                    <span>Nota Dinas</span>
                                </div>
                                <input type="radio" name="document_type_radio" value="nota_dinas" x-model="documentType" class="text-amber-600 focus:ring-amber-500">
                            </div>
                            <p class="text-[11px] text-gray-500 leading-relaxed">
                                Peminjaman berbasis Nota Dinas internal (Surat Tugas disusulkan saat pengembalian).
                            </p>
                        </label>
                    </div>
                </div>
            </div>

            {{-- FORM PERMOHONAN --}}
            <div class="bg-white pt-2 pb-6 sm:p-8 rounded-xl border border-gray-200 shadow-xs px-2">
                <form x-ref="bookingForm" 
                    action="{{ route('bookings.store') }}" 
                    method="POST" 
                    enctype="multipart/form-data" 
                    @submit.prevent="showConfirmModal = true; initSignaturePad();" 
                    class="space-y-6">
                    @csrf

                    <input type="hidden" name="letter_type" x-model="documentType">
                    <input type="hidden" name="letter_file_temp" x-model="letterFile">
                    <input type="hidden" name="booking_type" x-model="bookingType">
                    <input type="hidden" name="start_date" :value="finalStartDate">
                    <input type="hidden" name="end_date" :value="finalEndDate">
                    <input type="hidden" name="signature" x-model="signatureData">

                    <div class="space-y-2">
                        <label class="block text-sm font-bold text-gray-700">
                            Berkas <span x-text="documentType === 'nota_dinas' ? 'Nota Dinas' : 'Surat Tugas'"></span> (PDF) <span class="text-rose-500">*</span>
                        </label>

                        <div x-show="letterFile" x-transition class="p-3 bg-emerald-50 border border-emerald-200 rounded-xl flex items-center justify-between">
                            <div class="flex items-center gap-2.5">
                                <div class="p-2 bg-emerald-600 text-white rounded-lg shadow-xs">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                                </div>
                                <div>
                                    <p class="text-xs font-bold text-emerald-900">Berkas Dokumen Terhubung</p>
                                    <p class="text-[11px] text-emerald-700 font-mono" x-text="letterFile ? letterFile.split('/').pop() : ''"></p>
                                </div>
                            </div>
                            <button type="button" @click="letterFile = ''" class="text-xs text-rose-600 hover:text-rose-800 font-bold px-2 py-1 rounded hover:bg-rose-50 transition">
                                Ganti File
                            </button>
                        </div>

                        <div x-show="!letterFile" x-transition>
                            <input type="file" name="letter_file" accept="application/pdf"
                                class="block w-full text-xs text-gray-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 transition cursor-pointer">
                            <p class="text-[11px] text-gray-500 mt-1">Format dokumen harus .PDF (Maksimal 5MB)</p>
                        </div>
                    </div>

                    {{-- NOMOR SURAT / NOTA DINAS --}}
                    <div>
                        <label class="block text-sm font-bold text-gray-700">
                            Nomor <span x-text="documentType === 'nota_dinas' ? 'Nota Dinas' : 'Surat Tugas'"></span> <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" id="letter_number" name="letter_number" x-model="letterNumber" placeholder="Contoh: xxx/Balmon.xx/KP.xx.xx/xx/20xx" required
                               class="mt-1 block w-full rounded-lg border-gray-300 shadow-2xs focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 text-sm font-mono font-bold">
                    </div>

                    {{-- PEMILIHAN JENIS KENDARAAN DINAS --}}
                    <div>
                        <h3 class="text-base font-bold text-gray-900 border-b pb-2 mb-4 flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 fill-none stroke-indigo-600 stroke-2" viewBox="0 0 24 24"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A2 2 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
                            <span>Kebutuhan Jenis Armada</span>
                        </h3>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <label class="relative flex flex-col p-4 bg-white border-2 rounded-xl cursor-pointer transition hover:border-indigo-300"
                                   :class="vehicleType === 'operational' ? 'border-indigo-600 bg-indigo-50/40 ring-2 ring-indigo-500/20' : 'border-gray-200'">
                                <div class="flex items-center justify-between mb-2">
                                    <div class="flex items-center gap-2 font-bold text-sm text-gray-900">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 fill-none stroke-indigo-600 stroke-2" viewBox="0 0 24 24"><rect x="1" y="3" width="15" height="13" rx="2"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                                        <span>Kendaraan Operasional</span>
                                    </div>
                                    <input type="radio" name="vehicle_type" value="operational" x-model="vehicleType" class="text-indigo-600 focus:ring-indigo-500">
                                </div>
                                <p class="text-xs text-gray-500 leading-relaxed">
                                    Dinas umum, rapat eksternal, atau kunjungan kerja. Unit mobil akan dialokasikan oleh Admin Lapangan.
                                </p>
                            </label>

                            <label class="relative flex flex-col p-4 bg-white border-2 rounded-xl cursor-pointer transition hover:border-indigo-300"
                                   :class="vehicleType === 'monitoring' ? 'border-indigo-600 bg-indigo-50/40 ring-2 ring-indigo-500/20' : 'border-gray-200'">
                                <div class="flex items-center justify-between mb-2">
                                    <div class="flex items-center gap-2 font-bold text-sm text-gray-900">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 fill-none stroke-indigo-600 stroke-2" viewBox="0 0 24 24"><path d="M2 12h5l2 5 3-10 3 7 2-2h5"/></svg>
                                        <span>Kendaraan Monitoring</span>
                                    </div>
                                    <input type="radio" name="vehicle_type" value="monitoring" x-model="vehicleType" class="text-indigo-600 focus:ring-indigo-500">
                                </div>
                                <p class="text-xs text-gray-500 leading-relaxed">
                                    Kegiatan pengukuran, pengujian frekuensi, atau tugas teknis spesifik. Anda dapat memilih unit armada secara langsung.
                                </p>
                            </label>
                        </div>
                    </div>

                    {{-- DROPDOWN MOBIL MONITORING --}}
                    <div x-show="vehicleType === 'monitoring'" x-transition class="bg-indigo-50/60 p-4 rounded-xl border border-indigo-200 space-y-3">
                        <label class="block text-sm font-bold text-indigo-950 flex items-center gap-1.5">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-indigo-600 stroke-2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                            <span>Pilih Mobil Monitoring</span> <span class="text-rose-500">*</span>
                        </label>

                        {{-- INPUT HIDDEN UNTUK MENAMPUNG VALUE DAN SYARAT REQUIRED FORM --}}
                        <input type="hidden" 
                            name="vehicle_id" 
                            x-model="selectedVehicleId" 
                            :required="vehicleType === 'monitoring'">

                        {{-- GRID CARD KENDARAAN MONITORING --}}
                        <div class="space-y-2">
                            <label class="sr-only">Pilih Unit Armada Monitoring</label>
                            
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <template x-for="v in monitoringVehicles" :key="v.id">
                                    <div @click="selectedVehicleId = v.id"
                                        :class="{
                                            'border-indigo-600 bg-indigo-50/50 ring-2 ring-indigo-500/20': selectedVehicleId == v.id,
                                            'border-gray-200 bg-white hover:border-gray-300 hover:bg-gray-50/50': selectedVehicleId != v.id
                                        }"
                                        class="relative p-3.5 rounded-xl border cursor-pointer transition flex items-start gap-3 shadow-2xs group">
                                        
                                        {{-- BADGE CHECKMARK JIKA TERPILIH --}}
                                        <div class="absolute top-3 right-3">
                                            <div :class="selectedVehicleId == v.id ? 'bg-indigo-600 border-indigo-600 text-white' : 'border-gray-300 bg-white'"
                                                class="w-5 h-5 rounded-full border flex items-center justify-center transition">
                                                <svg x-show="selectedVehicleId == v.id" class="w-3 h-3 stroke-current stroke-3 fill-none" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                    <polyline points="20 6 9 17 4 12"/>
                                                </svg>
                                            </div>
                                        </div>

                                        {{-- THUMBNAIL FOTO --}}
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
                                            <span class="absolute top-0 left-0 bg-gray-900/80 backdrop-blur-xs text-white text-[9px] font-mono font-black px-1.5 py-0.5 rounded-br-md" x-text="v.code"></span>
                                        </div>

                                        {{-- RINCIAN INFORMASI --}}
                                        <div class="space-y-1 pr-6 min-w-0">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <h4 class="font-bold text-sm text-gray-900 truncate" x-text="v.brand + ' ' + v.model"></h4>
                                            </div>

                                            <p class="font-mono text-xs font-bold text-indigo-600 uppercase" x-text="v.plate_number"></p>

                                            <div class="flex items-center gap-2 text-[11px] text-gray-500 pt-0.5 flex-wrap">
                                                {{-- KAPASITAS --}}
                                                <span class="flex items-center gap-1">
                                                    <svg class="w-3.5 h-3.5 stroke-gray-400 fill-none stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                                                        <circle cx="9" cy="7" r="4"/>
                                                    </svg>
                                                    <span x-text="v.capacity + ' Kursi'"></span>
                                                </span>

                                                <span>•</span>

                                                {{-- DRIVETRAIN --}}
                                                <span class="uppercase font-semibold text-gray-700 bg-gray-100 px-1.5 py-0.2 rounded border border-gray-200" x-text="v.drivetrain || '2WD'"></span>

                                                <span>•</span>

                                                {{-- BAHAN BAKAR --}}
                                                <span class="capitalize" x-text="v.fuel_type"></span>
                                            </div>
                                        </div>

                                    </div>
                                </template>
                            </div>

                            {{-- PESAN JIKA TIDAK ADA FLEET MONITORING TERSEDIA --}}
                            <template x-if="monitoringVehicles.length === 0">
                                <div class="p-4 bg-gray-50 border border-gray-200 rounded-xl text-center text-xs text-gray-500 italic">
                                    Tidak ada unit armada monitoring yang tersedia untuk dipilih.
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- CATATAN SPESIFIKASI KENDARAAN --}}
                    <div>
                        <label class="block text-sm font-bold text-gray-700 flex items-center gap-1.5">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-indigo-600 stroke-2" viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                            <span>Catatan Kebutuhan Kendaraan</span>
                        </label>
                        <textarea name="vehicle_requirements" rows="2" 
                            placeholder="Contoh: Rute pegunungan menanjak tinggi (butuh 4WD) atau perjalanan dalam kota." 
                            class="mt-1 block w-full rounded-lg border-gray-300 shadow-2xs focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 text-sm font-medium">{{ old('vehicle_requirements') }}</textarea>
                    </div>

                    {{-- JADWAL & DESTINASI --}}
                    <div>
                        <h3 class="text-base font-bold text-gray-900 border-b pb-2 mb-4 flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 fill-none stroke-indigo-600 stroke-2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                            <span>Waktu & Destinasi Perjalanan</span>
                        </h3>

                        {{-- TOGGLE MODE WAKTU --}}
                        <div class="p-3 bg-gray-50 rounded-xl border border-gray-200/80 mb-4 flex items-center gap-4">
                            <span class="text-xs font-bold text-gray-600 uppercase flex items-center gap-1">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 fill-none stroke-gray-500 stroke-2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                <span>Durasi Perjalanan:</span>
                            </span>
                            <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-bold text-gray-800">
                                <input type="radio" x-model="bookingType" value="single_day" class="text-indigo-600 focus:ring-indigo-500">
                                <span>1 Hari (PP)</span>
                            </label>
                            <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-bold text-gray-800">
                                <input type="radio" x-model="bookingType" value="multi_day" class="text-indigo-600 focus:ring-indigo-500">
                                <span>Lebih dari 1 Hari</span>
                            </label>
                        </div>

                        {{-- INPUT 1 HARI (PP) --}}
                        <div x-show="bookingType === 'single_day'" x-transition class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Tanggal Perjalanan <span class="text-rose-500">*</span></label>
                                <input type="date" id="single_date" x-model="singleDate" :required="bookingType === 'single_day'" class="w-full rounded-lg border-gray-300 text-xs font-medium focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Jam Berangkat <span class="text-rose-500">*</span></label>
                                <select x-model="startTime" :required="bookingType === 'single_day'" class="w-full rounded-lg border-gray-300 text-xs font-medium focus:ring-indigo-500 focus:border-indigo-500 cursor-pointer">
                                    @for ($h = 0; $h < 24; $h++)
                                        @foreach (['00', '30'] as $m)
                                            @php $timeVal = sprintf('%02d:%s', $h, $m); @endphp
                                            <option value="{{ $timeVal }}">{{ $timeVal }} WIB</option>
                                        @endforeach
                                    @endfor
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Jam Est. Kembali <span class="text-rose-500">*</span></label>
                                <select x-model="endTime" :required="bookingType === 'single_day'" class="w-full rounded-lg border-gray-300 text-xs font-medium focus:ring-indigo-500 focus:border-indigo-500 cursor-pointer">
                                    @for ($h = 0; $h < 24; $h++)
                                        @foreach (['00', '30'] as $m)
                                            @php $timeVal = sprintf('%02d:%s', $h, $m); @endphp
                                            <option value="{{ $timeVal }}">{{ $timeVal }} WIB</option>
                                        @endforeach
                                    @endfor
                                </select>
                            </div>
                        </div>

                        {{-- INPUT MULTI HARI --}}
                        <div x-show="bookingType === 'multi_day'" x-transition class="space-y-4 mb-4" x-cloak>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-3 bg-gray-50 rounded-xl border border-gray-200/80">
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Tanggal Mulai <span class="text-rose-500">*</span></label>
                                    <input type="date" id="start_date_multi" x-model="startDateOnlyMulti" :required="bookingType === 'multi_day'" class="w-full rounded-lg border-gray-300 text-xs font-medium focus:ring-indigo-500 focus:border-indigo-500">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Jam Mulai <span class="text-rose-500">*</span></label>
                                    <select x-model="startTimeMulti" :required="bookingType === 'multi_day'" class="w-full rounded-lg border-gray-300 text-xs font-medium focus:ring-indigo-500 focus:border-indigo-500 cursor-pointer">
                                        @for ($h = 0; $h < 24; $h++)
                                            @foreach (['00', '30'] as $m)
                                                @php $timeVal = sprintf('%02d:%s', $h, $m); @endphp
                                                <option value="{{ $timeVal }}">{{ $timeVal }} WIB</option>
                                            @endforeach
                                        @endfor
                                    </select>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-3 bg-gray-50 rounded-xl border border-gray-200/80">
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Tanggal Selesai <span class="text-rose-500">*</span></label>
                                    <input type="date" id="end_date_multi" x-model="endDateOnlyMulti" :required="bookingType === 'multi_day'" class="w-full rounded-lg border-gray-300 text-xs font-medium focus:ring-indigo-500 focus:border-indigo-500">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Jam Selesai <span class="text-rose-500">*</span></label>
                                    <select x-model="endTimeMulti" :required="bookingType === 'multi_day'" class="w-full rounded-lg border-gray-300 text-xs font-medium focus:ring-indigo-500 focus:border-indigo-500 cursor-pointer">
                                        @for ($h = 0; $h < 24; $h++)
                                            @foreach (['00', '30'] as $m)
                                                @php $timeVal = sprintf('%02d:%s', $h, $m); @endphp
                                                <option value="{{ $timeVal }}">{{ $timeVal }} WIB</option>
                                            @endforeach
                                        @endfor
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="space-y-4">
                            <div>
                                <label class="block text-sm font-bold text-gray-700 flex items-center gap-1.5">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-indigo-600 stroke-2" viewBox="0 0 24 24"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                                    <span>Tujuan Perjalanan Dinas</span> <span class="text-rose-500">*</span>
                                </label>
                                <input type="text" id="destination" name="destination" x-model="destination" placeholder="Contoh: Kota Semarang" required class="mt-1 block w-full rounded-lg border-gray-300 shadow-2xs focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 text-sm font-medium">
                            </div>

                            <div>
                                <label class="block text-sm font-bold text-gray-700 flex items-center gap-1.5">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-indigo-600 stroke-2" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                    <span>Maksud / Keperluan Perjalanan</span> <span class="text-rose-500">*</span>
                                </label>
                                <textarea id="purpose" name="purpose" x-model="purpose" rows="3" placeholder="Jelaskan maksud agenda kegiatan..." required class="mt-1 block w-full rounded-lg border-gray-300 shadow-2xs focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 text-sm font-medium"></textarea>
                            </div>
                        </div>
                    </div>

                    {{-- ANGGOTA TIM DINAMIS DARI DATABASE --}}
                    <div>
                        <div class="flex items-center justify-between border-b pb-2 mb-4">
                            <div>
                                <h3 class="text-base font-bold text-gray-900 flex items-center gap-2">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 fill-none stroke-indigo-600 stroke-2" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                    <span>Anggota Tim / Pengikut Dinas</span>
                                </h3>
                                <p class="text-xs text-gray-500">Pilih anggota tim dan driver terdaftar.</p>
                            </div>
                            <button type="button" @click="addMember()" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 rounded-lg text-xs font-bold transition">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 fill-none stroke-current stroke-2" viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                <span>Tambah Anggota</span>
                            </button>
                        </div>

                        <div class="space-y-3">
                            <template x-for="(selectedId, index) in selectedUserIds" :key="index">
                                <div class="p-3 bg-gray-50 rounded-xl border border-gray-200 flex items-center gap-3">
                                    <span class="text-xs font-bold text-gray-400 w-6" x-text="'#' + (index + 1)"></span>
                                    
                                    <div class="flex-grow">
                                        <select name="participants[]" 
                                                x-model="selectedUserIds[index]" 
                                                class="block w-full rounded-lg border-gray-300 text-xs font-medium focus:ring-indigo-500 focus:border-indigo-500">
                                            <option value="">-- Pilih Anggota Tim --</option>
                                            <template x-for="u in getAvailableUsers(index)" :key="u.id">
                                                <option :value="u.id" x-text="u.name + (u.nip ? ' (NIP: ' + u.nip + ')' : '') + ' - ' + u.role.toUpperCase()"></option>
                                            </template>
                                        </select>
                                    </div>

                                    <button type="button" 
                                            @click="removeMember(index)" 
                                            x-show="selectedUserIds.length > 1" 
                                            class="text-rose-600 hover:text-rose-800 p-1 font-bold rounded hover:bg-rose-50 transition">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- SUBMIT --}}
                    <div class="flex items-center justify-end gap-3 pt-4 border-t">
                        <a href="{{ route('bookings.index') }}" class="px-5 py-2.5 bg-gray-100 text-gray-700 text-sm font-bold rounded-lg hover:bg-gray-200 transition">
                            Batal
                        </a>
                        <button type="submit" class="px-6 py-2.5 bg-indigo-600 text-white text-sm font-bold rounded-lg hover:bg-indigo-700 shadow-xs transition flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2" viewBox="0 0 24 24"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                            <span>Lanjutkan Permohonan</span>
                        </button>
                    </div>

                </form>
            </div>
        </div>

        {{-- MODAL KONFIRMASI PEMINJAMAN & TANDA TANGAN --}}
        <div x-show="showConfirmModal" 
            class="fixed inset-0 bg-black/60 backdrop-blur-xs flex items-center justify-center p-4 z-50" 
            x-cloak>
            
            <div class="bg-white rounded-xl shadow-xl max-w-lg w-full overflow-hidden max-h-[90vh] flex flex-col" @click.away="showConfirmModal = false">
                {{-- Header Modal --}}
                <div class="bg-indigo-600 px-6 py-4 text-white flex justify-between items-center shrink-0">
                    <h3 class="font-bold text-base flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 fill-none stroke-indigo-100 stroke-2" viewBox="0 0 24 24"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1" ry="1"/><path d="m9 14 2 2 4-4"/></svg>
                        <span>Konfirmasi Pengajuan & Tanda Tangan</span>
                    </h3>
                    <button type="button" @click="showConfirmModal = false" class="text-white/80 hover:text-white p-1 rounded-lg hover:bg-white/10 transition">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 fill-none stroke-current stroke-2" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                </div>

                {{-- Body Modal (Scrollable) --}}
                <div class="p-6 space-y-4 overflow-y-auto flex-1">
                    <p class="text-xs text-gray-500">Pastikan rincian permohonan sudah benar dan bubuhkan tanda tangan Anda di bawah ini:</p>

                    {{-- Ringkasan Permohonan --}}
                    <div class="bg-gray-50 p-3.5 rounded-lg border border-gray-200 text-xs space-y-2">
                        <div class="flex justify-between border-b pb-1.5">
                            <span class="text-gray-500 font-semibold">Jenis Dokumen:</span>
                            <span class="font-bold text-indigo-700" x-text="documentType === 'nota_dinas' ? 'Nota Dinas' : 'Surat Tugas'"></span>
                        </div>

                        <div class="flex justify-between border-b pb-1.5">
                            <span class="text-gray-500 font-semibold">Tipe Armada:</span>
                            <span class="font-bold text-indigo-700 uppercase" x-text="vehicleType === 'monitoring' ? 'Monitoring' : 'Operasional'"></span>
                        </div>

                        <template x-if="vehicleType === 'monitoring'">
                            <div class="flex justify-between border-b pb-1.5">
                                <span class="text-gray-500 font-semibold">Mobil Dipilih:</span>
                                <span class="font-bold text-gray-900" x-text="getSelectedVehicleDetail() ? (getSelectedVehicleDetail().brand + ' ' + getSelectedVehicleDetail().model + ' (' + getSelectedVehicleDetail().plate_number + ')') : 'Belum dipilih'"></span>
                            </div>
                        </template>

                        <template x-if="vehicleType === 'operational'">
                            <div class="flex justify-between border-b pb-1.5">
                                <span class="text-gray-500 font-semibold">Penentuan Unit:</span>
                                <span class="font-bold text-amber-700 italic">Akan Ditentukan Admin Lapangan</span>
                            </div>
                        </template>

                        <div class="flex justify-between border-b border-gray-200 pb-1.5">
                            <span class="text-gray-500 text-xs font-semibold">Waktu Mulai:</span>
                            <span class="font-bold text-gray-900 text-xs" x-text="formatHumanDate(finalStartDate)"></span>
                        </div>

                        <div class="flex justify-between border-b border-gray-200 pb-1.5">
                            <span class="text-gray-500 text-xs font-semibold">Waktu Selesai:</span>
                            <span class="font-bold text-gray-900 text-xs" x-text="formatHumanDate(finalEndDate)"></span>
                        </div>

                        <div class="flex justify-between border-b border-gray-200 pb-1.5">
                            <span class="text-gray-500 text-xs font-semibold">Tujuan:</span>
                            <span class="font-bold text-gray-900 text-xs" x-text="destination || '-'"></span>
                        </div>

                        <div class="flex justify-between border-b border-gray-200 pb-1.5">
                            <span class="text-gray-500 text-xs font-semibold">Keperluan:</span>
                            <span class="font-bold text-gray-900 text-xs" x-text="purpose || '-'"></span>
                        </div>
                    </div>

                    {{-- ARENA TANDA TANGAN (SIGNATURE PAD) --}}
                    <div class="space-y-2 pt-1">
                        <div class="flex items-center justify-between gap-2">
                            <label class="text-xs font-bold text-gray-700 flex items-center gap-1 leading-snug">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-indigo-600 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 20h9"/>
                                    <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                                </svg>
                                <span>Dengan ini Anda menandatangani Formulir Peminjaman</span> 
                                <span class="text-rose-500">*</span>
                            </label>

                            {{-- TOMBOL BERSIHKAN CANVAS --}}
                            <button type="button" 
                                    @click="clearSignature()" 
                                    class="inline-flex items-center gap-1 px-2.5 py-1 bg-rose-50 hover:bg-rose-100 text-rose-600 hover:text-rose-700 border border-rose-200 rounded-lg text-[11px] font-bold transition shrink-0 shadow-2xs cursor-pointer">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M3 6h18"/>
                                    <path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/>
                                    <path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>
                                </svg>
                                <span>Bersihkan</span>
                            </button>
                        </div>

                        {{-- Pemberitahuan Peruntukan & Keamanan TTD --}}
                        <div class="p-2.5 bg-indigo-50/70 border border-indigo-200/80 rounded-xl text-[11px] text-indigo-950 flex items-start gap-2 leading-relaxed">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-indigo-600 fill-none stroke-current stroke-2 shrink-0 mt-0.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                                <path d="m9 12 2 2 4-4"/>
                            </svg>
                            <div>
                                <p><strong>Peruntukan:</strong> Pengesahan pengajuan serta pernyataan tanggung jawab penggunaan kendaraan dinas selaku <strong>Pemohon</strong> pada <strong>Formulir Permohonan Peminjaman Kendaraan Dinas</strong>.</p>
                                <p class="text-indigo-800/90 mt-0.5"><strong>Keamanan &amp; Enkripsi:</strong> Berkas TTD disimpan terisolasi di <em>private storage</em>. Setelah permohonan dikirim, dokumen PDF final <strong>Formulir Permohonan</strong> langsung dikunci secara permanen (<em>immutable</em>) menggunakan enkripsi <strong>AES-256-CBC</strong>, divalidasi <em>checksum</em> <strong>SHA-256</strong>, serta dilengkapi <strong>QR Code Jejak Audit</strong> (NIP, waktu, &amp; IP perangkat).</p>
                            </div>
                        </div>

                        <div class="border-2 border-dashed border-gray-300 rounded-xl bg-white p-1 relative">
                            <canvas x-ref="signatureCanvas" 
                                style="mix-blend-mode: normal;"
                                class="w-full h-40 bg-white rounded-lg cursor-pointer touch-none block"></canvas>
                        </div>

                        <template x-if="signatureError">
                            <p class="text-[11px] font-bold text-rose-600 mt-1" x-text="signatureError"></p>
                        </template>
                    </div>

                    {{-- Tombol Aksi --}}
                    <div class="flex items-center gap-3 pt-2">
                        <button type="button" @click="showConfirmModal = false" class="w-1/2 py-2.5 bg-gray-100 text-gray-700 text-xs font-bold rounded-lg hover:bg-gray-200 transition">
                            Periksa Kembali
                        </button>
                        <button type="button" @click="submitForm()" class="w-1/2 py-2.5 bg-indigo-600 text-white text-xs font-bold rounded-lg hover:bg-indigo-700 shadow-xs transition flex items-center justify-center gap-1.5">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                            <span>Ya, Kirim Pengajuan</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>