<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h2 class="font-bold text-2xl text-gray-800 leading-tight flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7 stroke-indigo-600 fill-none stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                    </svg>
                    <span>{{ __('Edit Akun User / Pegawai') }}</span>
                </h2>
                <p class="text-sm text-gray-600 mt-1">
                    Perbarui informasi identitas dan hak akses pegawai: <span class="font-bold text-indigo-600">{{ $user->name }}</span>
                </p>
            </div>
            <a href="{{ route('admin_app.users.index') }}" 
               class="inline-flex items-center gap-2 px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-bold rounded-lg transition">
                <svg class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="19" y1="12" x2="5" y2="12"/>
                    <polyline points="12 19 5 12 12 5"/>
                </svg>
                <span>Kembali ke Daftar User</span>
            </a>
        </div>
    </x-slot>

    @php
        $standardDepartments = config('permissions.departments', [
            'Tata Usaha dan Rumah Tangga',
            'Tim Kualitas Layanan Infrastruktur Digital',
            'Tim Monitoring dan Penertiban Spektrum Frekuensi Radio dan Alat Telekomunikasi dan/atau Perangkat Telekomunikasi',
            'Tim Sarana dan Prasarana Monitoring dan Layanan',
        ]);
        $currentDepartment = old('department', $user->department ?? '');
        $isLegacyCustomDepartment = $currentDepartment !== '' && !in_array($currentDepartment, $standardDepartments, true);
    @endphp

    <div class="py-8" x-data="{ 
            showConfirmModal: false,
            defaultPhotoUrl: @js($user->profile_photo_url),
            hasExistingPhoto: @js((bool) $user->profile_photo),
            photoPreview: @js($user->profile_photo_url),
            originalData: {
                name: @js($user->name ?? ''),
                nip: @js($user->nip ?? ''),
                pangkat: @js($user->pangkat ?? ''),
                jabatan: @js($user->jabatan ?? ''),
                department: @js($user->department ?? ''),
                email: @js($user->email ?? ''),
                phone: @js($user->phone ?? ''),
                role: @js($user->role ?? ''),
                is_active: @js((bool) $user->is_active)
            },
            formData: {
                name: @js(old('name', $user->name ?? '')),
                nip: @js(old('nip', $user->nip ?? '')),
                pangkat: @js(old('pangkat', $user->pangkat ?? '')),
                jabatan: @js(old('jabatan', $user->jabatan ?? '')),
                department: @js($currentDepartment),
                email: @js(old('email', $user->email ?? '')),
                phone: @js(old('phone', $user->phone ?? '')),
                role: @js(old('role', $user->role ?? '')),
                is_active: @js((bool) old('is_active', $user->is_active)),
                passwordChanged: false,
                photoChanged: false,
                removePhoto: false
            },
            handlePhotoChange(event) {
                const file = event.target.files[0];
                if (file) {
                    this.photoPreview = URL.createObjectURL(file);
                    this.formData.photoChanged = true;
                    this.formData.removePhoto = false;
                }
            },
            cancelNewPhoto() {
                this.formData.photoChanged = false;
                this.photoPreview = this.defaultPhotoUrl;
                if (this.$refs.photoInput) {
                    this.$refs.photoInput.value = '';
                }
            },
            markRemovePhoto() {
                this.formData.removePhoto = true;
                this.formData.photoChanged = false;
                if (this.$refs.photoInput) {
                    this.$refs.photoInput.value = '';
                }
                this.photoPreview = 'https://ui-avatars.com/api/?name=' + encodeURIComponent((this.formData.name || 'U').substring(0, 2)) + '&color=1D4ED8&background=DBEAFE&bold=true';
            },
            undoRemovePhoto() {
                this.formData.removePhoto = false;
                this.photoPreview = this.defaultPhotoUrl;
            },
            getRoleLabel(role) {
                const labels = {
                    'admin_app': 'Admin Aplikasi',
                    'admin_lap': 'Admin Lapangan',
                    'approver': 'Approver (Kepala Kantor)',
                    'driver': 'Driver / Pengemudi',
                    'pegawai': 'Pegawai'
                };
                return labels[role] || role;
            },
            get changes() {
                const fields = [
                    { key: 'name', label: 'Nama Lengkap & Gelar' },
                    { key: 'nip', label: 'NIP' },
                    { key: 'pangkat', label: 'Pangkat / Golongan' },
                    { key: 'jabatan', label: 'Jabatan' },
                    {
                        key: 'department',
                        label: 'Seksi / Subbagian / Tim Kerja',
                        format: (val) => val || 'Tidak Ada Tim Kerja / Lainnya'
                    },
                    { key: 'email', label: 'Email Dinas' },
                    { key: 'phone', label: 'Nomor WhatsApp Dinas' },
                    { key: 'role', label: 'Role / Hak Akses', format: (val) => this.getRoleLabel(val) }
                ];

                const diff = [];

                fields.forEach(f => {
                    const oldRaw = (this.originalData[f.key] ?? '').toString().trim();
                    const newRaw = (this.formData[f.key] ?? '').toString().trim();

                    if (oldRaw !== newRaw) {
                        const oldDisplay = f.format ? f.format(oldRaw) : oldRaw;
                        const newDisplay = f.format ? f.format(newRaw) : newRaw;

                        diff.push({
                            key: f.key,
                            label: f.label,
                            oldVal: oldDisplay || '(Kosong)',
                            newVal: newDisplay || '(Kosong)',
                            isCleared: !newRaw
                        });
                    }
                });

                if (Boolean(this.originalData.is_active) !== Boolean(this.formData.is_active)) {
                    diff.push({
                        key: 'is_active',
                        label: 'Status Akun',
                        oldVal: this.originalData.is_active ? 'Aktif' : 'Nonaktif',
                        newVal: this.formData.is_active ? 'Aktif' : 'Nonaktif',
                        isCleared: !this.formData.is_active
                    });
                }

                if (this.formData.photoChanged) {
                    diff.push({
                        key: 'profile_photo',
                        label: 'Foto Profil',
                        oldVal: this.hasExistingPhoto ? 'Foto profil lama' : 'Avatar inisial',
                        newVal: 'Foto profil baru diunggah'
                    });
                } else if (this.formData.removePhoto) {
                    diff.push({
                        key: 'profile_photo',
                        label: 'Foto Profil',
                        oldVal: 'Foto profil tersimpan',
                        newVal: 'Dihapus (kembali ke avatar inisial)',
                        isCleared: true
                    });
                }

                if (this.formData.passwordChanged) {
                    diff.push({
                        key: 'password',
                        label: 'Password Akses',
                        oldVal: '••••••••',
                        newVal: 'Diperbarui dengan password baru',
                        isPassword: true
                    });
                }

                return diff;
            },
            submitForm() {
                $refs.editUserForm.submit();
            }
        }">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">

            {{-- KARTU FORMULIR EDIT USER --}}
            <div class="bg-white p-6 sm:p-8 rounded-xl border border-gray-200 shadow-sm">
                <form x-ref="editUserForm" action="{{ route('admin_app.users.update', $user->slug) }}" method="POST" enctype="multipart/form-data" @submit.prevent="showConfirmModal = true" class="space-y-6">
                    @csrf
                    @method('PUT')

                    {{-- 1. IDENTITAS & KEPEGAWAIAN --}}
                    <div>
                        <h3 class="text-base font-bold text-gray-900 border-b pb-2 mb-4 flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 stroke-indigo-600 fill-none stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                                <circle cx="12" cy="7" r="4"/>
                            </svg>
                            <span>Identitas & Data Kepegawaian</span>
                        </h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            {{-- FOTO PROFIL --}}
                            <div class="sm:col-span-2 p-4 bg-gray-50/80 border border-gray-200 rounded-xl flex flex-col sm:flex-row sm:items-center gap-4">
                                <img :src="photoPreview" alt="{{ $user->name }}" class="w-16 h-16 rounded-full object-cover border-2 border-indigo-200 shadow-2xs shrink-0">

                                <input type="hidden" name="remove_photo" :value="formData.removePhoto ? '1' : '0'">

                                <div class="flex-1 space-y-1.5">
                                    <label class="block text-sm font-bold text-gray-700">Foto Profil</label>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <label class="px-3.5 py-1.5 bg-white hover:bg-indigo-50 text-indigo-700 border border-indigo-200 rounded-lg text-xs font-bold cursor-pointer shadow-2xs transition">
                                            <span>Ganti Foto</span>
                                            <input type="file" name="profile_photo" x-ref="photoInput" accept="image/jpeg,image/png,image/webp" class="hidden" @change="handlePhotoChange($event)">
                                        </label>

                                        <button type="button" x-show="formData.photoChanged" @click="cancelNewPhoto()" x-cloak
                                                class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-xs font-bold transition">
                                            Batal Ganti
                                        </button>

                                        <button type="button" x-show="hasExistingPhoto && !formData.removePhoto && !formData.photoChanged" @click="markRemovePhoto()" x-cloak
                                                class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg text-xs font-bold transition">
                                            Hapus Foto
                                        </button>

                                        <button type="button" x-show="formData.removePhoto" @click="undoRemovePhoto()" x-cloak
                                                class="px-3 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 rounded-lg text-xs font-bold transition">
                                            Urungkan Hapus
                                        </button>
                                    </div>
                                    <p class="text-[11px] text-gray-500">Format JPG, JPEG, PNG, atau WEBP (Maks. 2 MB).</p>
                                    @error('profile_photo')
                                        <p class="text-xs text-red-600 font-semibold">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>

                            {{-- NAMA LENGKAP --}}
                            <div class="sm:col-span-2">
                                <label class="block text-sm font-bold text-gray-700">Nama Lengkap & Gelar <span class="text-red-500">*</span></label>
                                <input type="text" name="name" x-model="formData.name" 
                                    placeholder="Contoh: Pegawai, S.Kom." 
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm font-medium" required>
                                @error('name')
                                    <p class="mt-1 text-xs text-red-600 font-semibold">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- NIP --}}
                            <div>
                                <label class="block text-sm font-bold text-gray-700">NIP (Nomor Induk Pegawai)</label>
                                <input type="text" name="nip" x-model="formData.nip" 
                                    placeholder="Contoh: 198804122014021001" 
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm font-mono font-medium">
                                @error('nip')
                                    <p class="mt-1 text-xs text-red-600 font-semibold">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- PANGKAT / GOLONGAN --}}
                            <div>
                                <label class="block text-sm font-bold text-gray-700">Pangkat / Golongan</label>
                                <select name="pangkat" 
                                        x-model="formData.pangkat" 
                                        class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm font-medium">
                                    <option value="">-- Pilih Pangkat / Golongan --</option>
                                    
                                    {{-- KATEGORI PNS --}}
                                    <optgroup label="PNS - Golongan IV (Pembina)">
                                        <option value="Pembina Utama (IV/e)">Pembina Utama (IV/e)</option>
                                        <option value="Pembina Utama Madya (IV/d)">Pembina Utama Madya (IV/d)</option>
                                        <option value="Pembina Utama Muda (IV/c)">Pembina Utama Muda (IV/c)</option>
                                        <option value="Pembina Tk. I (IV/b)">Pembina Tk. I (IV/b)</option>
                                        <option value="Pembina (IV/a)">Pembina (IV/a)</option>
                                    </optgroup>

                                    <optgroup label="PNS - Golongan III (Penata)">
                                        <option value="Penata Tk. I (III/d)">Penata Tk. I (III/d)</option>
                                        <option value="Penata (III/c)">Penata (III/c)</option>
                                        <option value="Penata Muda Tk. I (III/b)">Penata Muda Tk. I (III/b)</option>
                                        <option value="Penata Muda (III/a)">Penata Muda (III/a)</option>
                                    </optgroup>

                                    <optgroup label="PNS - Golongan II (Pengatur)">
                                        <option value="Pengatur Tk. I (II/d)">Pengatur Tk. I (II/d)</option>
                                        <option value="Pengatur (II/c)">Pengatur (II/c)</option>
                                        <option value="Pengatur Muda Tk. I (II/b)">Pengatur Muda Tk. I (II/b)</option>
                                        <option value="Pengatur Muda (II/a)">Pengatur Muda (II/a)</option>
                                    </optgroup>

                                    <optgroup label="PNS - Golongan I (Juru)">
                                        <option value="Juru Tk. I (I/d)">Juru Tk. I (I/d)</option>
                                        <option value="Juru (I/c)">Juru (I/c)</option>
                                        <option value="Juru Muda Tk. I (I/b)">Juru Muda Tk. I (I/b)</option>
                                        <option value="Juru Muda (I/a)">Juru Muda (I/a)</option>
                                    </optgroup>

                                    {{-- KATEGORI PPPK --}}
                                    <optgroup label="PPPK (Pegawai Pemerintah dengan Perjanjian Kerja)">
                                        <option value="PPPK Golongan I">PPPK Golongan I</option>
                                        <option value="PPPK Golongan II">PPPK Golongan II</option>
                                        <option value="PPPK Golongan III">PPPK Golongan III</option>
                                        <option value="PPPK Golongan IV">PPPK Golongan IV</option>
                                        <option value="PPPK Golongan V">PPPK Golongan V</option>
                                        <option value="PPPK Golongan VI">PPPK Golongan VI</option>
                                        <option value="PPPK Golongan VII">PPPK Golongan VII</option>
                                        <option value="PPPK Golongan VIII">PPPK Golongan VIII</option>
                                        <option value="PPPK Golongan IX">PPPK Golongan IX</option>
                                        <option value="PPPK Golongan X">PPPK Golongan X</option>
                                        <option value="PPPK Golongan XI">PPPK Golongan XI</option>
                                        <option value="PPPK Golongan XII">PPPK Golongan XII</option>
                                        <option value="PPPK Golongan XIII">PPPK Golongan XIII</option>
                                        <option value="PPPK Golongan XIV">PPPK Golongan XIV</option>
                                        <option value="PPPK Golongan XV">PPPK Golongan XV</option>
                                        <option value="PPPK Golongan XVI">PPPK Golongan XVI</option>
                                        <option value="PPPK Golongan XVII">PPPK Golongan XVII</option>
                                    </optgroup>

                                    {{-- KATEGORI NON-ASN / LAINNYA --}}
                                    <optgroup label="Lainnya">
                                        <option value="Non-ASN / PPNPN">Non-ASN / PPNPN / Kontrak</option>
                                    </optgroup>
                                </select>
                                @error('pangkat')
                                    <p class="mt-1 text-xs text-red-600 font-semibold">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- JABATAN --}}
                            <div>
                                <label class="block text-sm font-bold text-gray-700">Jabatan</label>
                                <input type="text" name="jabatan" x-model="formData.jabatan" 
                                    placeholder="Contoh: PFR Ahli Muda" 
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm font-medium">
                                @error('jabatan')
                                    <p class="mt-1 text-xs text-red-600 font-semibold">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- SEKSI / DEPARTEMEN / TIM KERJA --}}
                            <div>
                                <label class="block text-sm font-bold text-gray-700">Seksi / Subbagian / Tim Kerja</label>
                                <select name="department" 
                                        x-model="formData.department" 
                                        class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm font-medium">
                                    <option value="">-- Tidak Ada Tim Kerja / Lainnya (Kepala Balmon, Pimpinan, dll.) --</option>

                                    <optgroup label="Subbagian & Tim Kerja Resmi">
                                        @foreach($standardDepartments as $dept)
                                            <option value="{{ $dept }}">{{ $dept }}</option>
                                        @endforeach
                                    </optgroup>

                                    @if($isLegacyCustomDepartment)
                                        <optgroup label="Data Tersimpan Sebelumnya">
                                            <option value="{{ $currentDepartment }}">{{ $currentDepartment }}</option>
                                        </optgroup>
                                    @endif
                                </select>
                                <p class="mt-1 text-[11px] text-gray-500">Pilih "Tidak Ada Tim Kerja / Lainnya" untuk Kepala Balmon atau jabatan di luar tim kerja.</p>
                                @error('department')
                                    <p class="mt-1 text-xs text-red-600 font-semibold">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </div>

                    {{-- 2. KONTAK DINAS --}}
                    <div>
                        <h3 class="text-base font-bold text-gray-900 border-b pb-2 mb-4 flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 stroke-indigo-600 fill-none stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="2" y="4" width="20" height="16" rx="2"/>
                                <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>
                            </svg>
                            <span>Kontak Dinas</span>
                        </h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            {{-- EMAIL DINAS --}}
                            <div>
                                <label class="block text-sm font-bold text-gray-700">Alamat Email Dinas <span class="text-red-500">*</span></label>
                                <input type="email" name="email" x-model="formData.email" 
                                    placeholder="Contoh: pegawai@balmon.go.id" 
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm font-medium" required>
                                @error('email')
                                    <p class="mt-1 text-xs text-red-600 font-semibold">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- TELEPON / WA --}}
                            <div>
                                <label class="block text-sm font-bold text-gray-700">Nomor WhatsApp Dinas</label>
                                <input type="text" name="phone" x-model="formData.phone" 
                                    placeholder="Contoh: 081234567890" 
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm font-medium">
                                @error('phone')
                                    <p class="mt-1 text-xs text-red-600 font-semibold">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </div>

                    {{-- 3. HAK AKSES & KEAMANAN AKUN --}}
                    <div>
                        <h3 class="text-base font-bold text-gray-900 border-b pb-2 mb-4 flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 stroke-indigo-600 fill-none stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                            </svg>
                            <span>Hak Akses & Keamanan Akun</span>
                        </h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            {{-- ROLE / HAK AKSES --}}
                            <div>
                                <label class="block text-sm font-bold text-gray-700">
                                    Role / Hak Akses Sistem <span class="text-red-500">*</span>
                                </label>
                                <select name="role" 
                                        x-model="formData.role" 
                                        @disabled(Auth::id() === $user->id)
                                        class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm font-medium disabled:bg-gray-100 disabled:text-gray-500 disabled:cursor-not-allowed" 
                                        required>
                                    <option value="pegawai">Pegawai</option>
                                    <option value="driver">Driver / Pengemudi Armada</option>
                                    <option value="approver">Approver (Kepala Kantor)</option>
                                    <option value="admin_lap">Admin Lapangan (Pengatur Armada)</option>
                                    <option value="admin_app">Admin Aplikasi (Pengelola Sistem)</option>
                                </select>

                                @if(Auth::id() === $user->id)
                                    <p class="mt-1 text-xs text-amber-600 font-medium">
                                        Role tidak dapat diubah saat mengedit akun Anda sendiri.
                                    </p>
                                @endif

                                @error('role')
                                    <p class="mt-1 text-xs text-red-600 font-semibold">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- PASSWORD --}}
                            <div x-data="{ showPassword: false }">
                                <label class="block text-sm font-bold text-gray-700">
                                    Password Baru <span class="text-xs text-gray-400 font-normal">(Opsional)</span>
                                </label>
                                
                                <div class="relative mt-1">
                                    <input :type="showPassword ? 'text' : 'password'" 
                                        name="password" 
                                        @input="formData.passwordChanged = $event.target.value.length > 0"
                                        class="block w-full rounded-lg border-gray-300 pr-10 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm font-medium"
                                        placeholder="Kosongkan jika tidak diganti">

                                    <button type="button" 
                                            @click="showPassword = !showPassword" 
                                            class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-gray-600 focus:outline-none"
                                            tabindex="-1">
                                        <svg x-show="!showPassword" class="w-5 h-5 fill-none stroke-current stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                            <circle cx="12" cy="12" r="3"/>
                                        </svg>
                                        <svg x-show="showPassword" class="w-5 h-5 fill-none stroke-current stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" x-cloak>
                                            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
                                            <line x1="1" y1="1" x2="23" y2="23"/>
                                        </svg>
                                    </button>
                                </div>
                                @error('password')
                                    <p class="mt-1 text-xs text-red-600 font-semibold">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- STATUS AKTIF AKUN --}}
                            <div class="sm:col-span-2 pt-2">
                                @if(Auth::id() !== $user->id)
                                    <input type="hidden" name="is_active" value="0">
                                @endif
                                <label class="flex items-center justify-between p-3.5 rounded-xl border border-gray-200 transition {{ Auth::id() === $user->id ? 'bg-gray-100 opacity-75 cursor-not-allowed' : 'bg-gray-50/70 hover:bg-gray-50 cursor-pointer' }}">
                                    <div>
                                        <span class="block text-sm font-bold text-gray-800">Status Akun Aktif</span>
                                        <span class="block text-xs text-gray-500">
                                            {{ Auth::id() === $user->id ? 'Status akun Anda sendiri tidak dapat dinonaktifkan.' : 'Jika dinonaktifkan, pengguna tidak dapat masuk (login) ke dalam sistem.' }}
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-2.5 shrink-0">
                                        <span class="text-xs font-extrabold uppercase px-2 py-0.5 rounded-full border"
                                              :class="formData.is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'"
                                              x-text="formData.is_active ? 'AKTIF' : 'NONAKTIF'"></span>
                                        <input type="checkbox" name="is_active" value="1" x-model="formData.is_active"
                                               @disabled(Auth::id() === $user->id)
                                               class="w-5 h-5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 disabled:cursor-not-allowed">
                                    </div>
                                </label>
                                @error('is_active')
                                    <p class="mt-1 text-xs text-red-600 font-semibold">{{ $message }}</p>
                                @enderror
                            </div>
                            
                        </div>
                    </div>

                    {{-- TOMBOL SUBMIT FORM --}}
                    <div class="flex items-center justify-end gap-3 pt-4 border-t">
                        <a href="{{ route('admin_app.users.index') }}" class="px-5 py-2.5 bg-gray-100 text-gray-700 text-sm font-bold rounded-lg hover:bg-gray-200 transition">
                            Batal
                        </a>
                        <button type="submit" class="px-6 py-2.5 bg-amber-500 text-white text-sm font-bold rounded-lg hover:bg-amber-600 shadow transition flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
                                <polyline points="17 21 17 13 7 13 7 21"/>
                                <polyline points="7 3 7 8 15 8"/>
                            </svg>
                            <span>Simpan Perubahan</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- MODAL KONFIRMASI PERUBAHAN DATA --}}
        <div x-show="showConfirmModal" 
            class="fixed inset-0 bg-black/60 backdrop-blur-xs flex items-center justify-center p-4 z-50" 
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
            x-cloak>
            
            <div class="bg-white rounded-xl shadow-xl max-w-lg w-full overflow-hidden max-h-[90vh] flex flex-col" @click.away="showConfirmModal = false">
                
                {{-- HEADER MODAL --}}
                <div class="bg-amber-600 px-6 py-4 text-white flex justify-between items-center shrink-0">
                    <div>
                        <h3 class="font-bold text-base flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 fill-none stroke-white stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                                <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                            </svg>
                            <span>Konfirmasi Perubahan Data User</span>
                        </h3>
                        <p class="text-xs text-amber-100 mt-0.5" x-text="originalData.name"></p>
                    </div>
                    <button type="button" @click="showConfirmModal = false" class="text-white/80 hover:text-white p-1 rounded-lg hover:bg-white/10 transition">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 fill-none stroke-current stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="18" y1="6" x2="6" y2="18"/>
                            <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </button>
                </div>

                {{-- BODY MODAL --}}
                <div class="p-6 space-y-4 overflow-y-auto flex-1">
                    
                    {{-- KONDISI 1: TIDAK ADA PERUBAHAN --}}
                    <template x-if="changes.length === 0">
                        <div class="p-4 bg-gray-50 border border-gray-200 rounded-xl text-center space-y-1.5">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8 mx-auto text-gray-400 fill-none stroke-current stroke-1.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"/>
                                <line x1="12" y1="8" x2="12" y2="12"/>
                                <line x1="12" y1="16" x2="12.01" y2="16"/>
                            </svg>
                            <p class="text-sm font-bold text-gray-800">Tidak Ada Perubahan Terdeteksi</p>
                            <p class="text-xs text-gray-500">Semua data pada formulir masih sama dengan data yang tersimpan saat ini.</p>
                        </div>
                    </template>

                    {{-- KONDISI 2: ADA PERUBAHAN (TAMPILKAN DIFF SEBELUM VS SESUDAH) --}}
                    <template x-if="changes.length > 0">
                        <div class="space-y-3">
                            <div class="flex items-center justify-between">
                                <p class="text-xs text-gray-600 font-medium">Ringkasan data yang diperbarui:</p>
                                <span class="px-2.5 py-0.5 bg-amber-100 text-amber-800 border border-amber-200 rounded-full text-[11px] font-extrabold"
                                    x-text="`${changes.length} Perubahan`"></span>
                            </div>

                            <div class="space-y-2.5">
                                <template x-for="item in changes" :key="item.key">
                                    <div class="p-3 bg-gray-50 rounded-xl border border-gray-200/90 space-y-1.5">
                                        <span class="block text-[11px] font-extrabold uppercase tracking-wider text-gray-500" x-text="item.label"></span>
                                        
                                        <div class="flex flex-wrap items-center gap-2 text-xs">
                                            {{-- NILAI SEBELUM --}}
                                            <span class="px-2 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200/70 line-through break-all"
                                                x-text="item.oldVal"></span>

                                            {{-- PANAH --}}
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-gray-400 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                                <line x1="5" y1="12" x2="19" y2="12"/>
                                                <polyline points="12 5 19 12 12 19"/>
                                            </svg>

                                            {{-- NILAI SESUDAH --}}
                                            <span class="px-2 py-0.5 rounded font-bold break-all border"
                                                :class="item.isCleared 
                                                    ? 'bg-gray-100 text-gray-600 border-gray-300 italic' 
                                                    : 'bg-emerald-50 text-emerald-800 border-emerald-200'"
                                                x-text="item.newVal"></span>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>

                    {{-- TOMBOL AKSI MODAL --}}
                    <div class="flex items-center gap-3 pt-2 border-t border-gray-100 shrink-0">
                        <button type="button" 
                                @click="showConfirmModal = false" 
                                class="w-1/2 py-2.5 bg-gray-100 text-gray-700 text-sm font-bold rounded-lg hover:bg-gray-200 transition">
                            Periksa Kembali
                        </button>
                        <button type="button" 
                                @click="submitForm()" 
                                :disabled="changes.length === 0"
                                class="w-1/2 py-2.5 bg-amber-600 text-white text-sm font-bold rounded-lg hover:bg-amber-700 disabled:opacity-50 disabled:cursor-not-allowed shadow transition flex items-center justify-center gap-1.5">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12"/>
                            </svg>
                            <span>Ya, Simpan Perubahan</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

    </div>
</x-app-layout>