<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h2 class="font-bold text-2xl text-gray-800 leading-tight flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7 stroke-indigo-600 fill-none stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                        <circle cx="9" cy="7" r="4"/>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                    <span>{{ __('Kelola Akun Pegawai') }}</span>
                </h2>
                <p class="text-sm text-gray-600 mt-1">Manajemen identitas pegawai, jabatan, hak akses sistem, dan import data massal</p>
            </div>
        </div>
    </x-slot>

    <div class="pt-2 pb-6"
         x-data="{
            search: '',
            role: 'all',
            sort: 'name_asc',
            initialRoleCounts: @js($roleCounts),
            roleCounts: @js($roleCounts),
            initialUsers: @js($users->items()),
            users: [],
            isFiltered: false,
            showDeleteModal: false,
            selectedUser: null,
            isLoading: false,

            roleTabs: [
                {
                    key: 'all',
                    label: 'Semua Role',
                    dot: 'bg-indigo-500',
                    activeClass: 'bg-indigo-600 text-white border-indigo-600 shadow-xs',
                    badgeActive: 'bg-white/20 text-white',
                    badgeIdle: 'bg-gray-100 text-gray-600'
                },
                {
                    key: 'admin_app',
                    label: 'Admin App',
                    dot: 'bg-purple-500',
                    activeClass: 'bg-purple-600 text-white border-purple-600 shadow-xs',
                    badgeActive: 'bg-white/20 text-white',
                    badgeIdle: 'bg-purple-50 text-purple-700'
                },
                {
                    key: 'admin_lap',
                    label: 'Admin Lap',
                    dot: 'bg-amber-500',
                    activeClass: 'bg-amber-500 text-white border-amber-500 shadow-xs',
                    badgeActive: 'bg-white/25 text-white',
                    badgeIdle: 'bg-amber-50 text-amber-800'
                },
                {
                    key: 'approver',
                    label: 'Approver',
                    dot: 'bg-emerald-500',
                    activeClass: 'bg-emerald-600 text-white border-emerald-600 shadow-xs',
                    badgeActive: 'bg-white/20 text-white',
                    badgeIdle: 'bg-emerald-50 text-emerald-700'
                },
                {
                    key: 'driver',
                    label: 'Driver',
                    dot: 'bg-rose-500',
                    activeClass: 'bg-rose-600 text-white border-rose-600 shadow-xs',
                    badgeActive: 'bg-white/20 text-white',
                    badgeIdle: 'bg-rose-50 text-rose-700'
                },
                {
                    key: 'pegawai',
                    label: 'Pegawai',
                    dot: 'bg-blue-500',
                    activeClass: 'bg-blue-600 text-white border-blue-600 shadow-xs',
                    badgeActive: 'bg-white/20 text-white',
                    badgeIdle: 'bg-blue-50 text-blue-700'
                }
            ],

            // State Import & Pratinjau Seleksi
            showImportModal: {{ $errors->has('import_file') ? 'true' : 'false' }},
            showPreviewModal: false,
            importMode: 'skip',
            selectedImportName: '',
            previewFileName: '',
            previewError: '',
            isParsingImport: false,
            isSavingImport: false,
            previewRows: [],
            previewSearch: '',
            previewFilter: 'all',

            get filteredPreviewRows() {
                return this.previewRows.filter(row => {
                    const matchesFilter =
                        this.previewFilter === 'all' ||
                        (this.previewFilter === 'selected' && row.selected) ||
                        (this.previewFilter === 'valid' && ['new', 'update'].includes(row.status)) ||
                        (this.previewFilter === 'issue' && ['skip', 'invalid'].includes(row.status));

                    if (!matchesFilter) return false;

                    if (!this.previewSearch.trim()) return true;
                    const q = this.previewSearch.toLowerCase();
                    return (row.name || '').toLowerCase().includes(q) ||
                           (row.nip || '').toLowerCase().includes(q) ||
                           (row.email || '').toLowerCase().includes(q) ||
                           (row.department || '').toLowerCase().includes(q);
                });
            },

            get validPreviewRows() {
                return this.previewRows.filter(r => ['new', 'update'].includes(r.status));
            },

            get selectedPreviewCount() {
                return this.previewRows.filter(r => r.selected).length;
            },

            get allValidSelected() {
                return this.validPreviewRows.length > 0 && this.validPreviewRows.every(r => r.selected);
            },

            toggleAllValid(checked) {
                this.previewRows.forEach(r => {
                    if (['new', 'update'].includes(r.status)) {
                        r.selected = checked;
                    }
                });
            },

            async parseImportFile() {
                const fileInput = this.$refs.importFileInput;
                if (!fileInput || !fileInput.files.length) {
                    this.previewError = 'Silakan pilih berkas Excel (.xlsx) atau CSV terlebih dahulu.';
                    return;
                }

                this.isParsingImport = true;
                this.previewError = '';

                const formData = new FormData();
                formData.append('import_file', fileInput.files[0]);
                formData.append('import_mode', this.importMode);
                formData.append('_token', '{{ csrf_token() }}');

                try {
                    const response = await fetch('{{ route('admin_app.users.import.preview') }}', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json' },
                        body: formData
                    });

                    const result = await response.json();

                    if (response.ok && result.success) {
                        this.previewRows = result.rows;
                        this.previewFileName = result.file_name || this.selectedImportName;
                        this.previewSearch = '';
                        this.previewFilter = 'all';
                        this.showImportModal = false;
                        this.showPreviewModal = true;
                    } else {
                        this.previewError = result.message || 'Gagal membaca berkas spreadsheet.';
                    }
                } catch (e) {
                    this.previewError = 'Terjadi kesalahan jaringan saat membaca berkas.';
                } finally {
                    this.isParsingImport = false;
                }
            },

            selectRole(newRole) {
                if (this.role === newRole) return;
                this.role = newRole;
                this.fetchUsers();
            },

            resetFilters() {
                this.search = '';
                this.role = 'all';
                this.sort = 'name_asc';
                this.roleCounts = { ...this.initialRoleCounts };
                this.isFiltered = false;
            },

            getRoleBadgeLabel(role) {
                const map = {
                    'admin_app': 'ADMIN APP',
                    'admin_lap': 'ADMIN LAP',
                    'approver': 'APPROVER',
                    'driver': 'DRIVER',
                    'pegawai': 'PEGAWAI'
                };
                return map[role] || (role || '').toUpperCase();
            },

            getRoleBadgeClass(role) {
                const map = {
                    'admin_app': 'bg-purple-100 text-purple-800 border-purple-200',
                    'admin_lap': 'bg-amber-100 text-amber-800 border-amber-200',
                    'approver': 'bg-emerald-100 text-emerald-800 border-emerald-200',
                    'driver': 'bg-rose-100 text-rose-800 border-rose-200',
                    'pegawai': 'bg-blue-100 text-blue-800 border-blue-200'
                };
                return map[role] || 'bg-gray-100 text-gray-800 border-gray-200';
            },

            fetchUsers() {
                if (this.search.trim() === '' && this.role === 'all' && this.sort === 'name_asc') {
                    this.isFiltered = false;
                    this.roleCounts = { ...this.initialRoleCounts };
                    return;
                }

                this.isLoading = true;
                const params = new URLSearchParams({
                    q: this.search,
                    role: this.role,
                    sort: this.sort
                });

                fetch(`/api/search/users?${params.toString()}`)
                    .then(res => res.json())
                    .then(data => {
                        this.users = data.data || [];
                        if (data.role_counts) {
                            this.roleCounts = data.role_counts;
                        }
                        this.isFiltered = true;
                        this.isLoading = false;
                    })
                    .catch(() => { this.isLoading = false; });
            }
         }"
         x-init="$watch('search', () => fetchUsers()); $watch('sort', () => fetchUsers())">

        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-5">

            {{-- NOTIFIKASI SUKSES --}}
            {{-- @if(session('success'))
                <div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl shadow-xs flex items-center gap-3">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-emerald-600 shrink-0 fill-none stroke-current stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                        <polyline points="22 4 12 14.01 9 11.01"/>
                    </svg>
                    <span class="text-sm font-bold">{{ session('success') }}</span>
                </div>
            @endif --}}

            {{-- NOTIFIKASI ERROR VALIDASI / IMPORT --}}
            @if($errors->any())
                <div class="p-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-xl shadow-xs text-xs space-y-1">
                    @foreach($errors->all() as $error)
                        <p class="font-bold">• {{ $error }}</p>
                    @endforeach
                </div>
            @endif

            @if(session('import_errors'))
                <div class="p-4 bg-amber-50 border border-amber-200 text-amber-900 rounded-xl shadow-xs text-xs space-y-1.5">
                    <p class="font-bold">Beberapa baris gagal diimpor:</p>
                    <ul class="list-disc list-inside space-y-0.5">
                        @foreach(session('import_errors') as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- PANEL FILTER & AKSI UTAMA --}}
            <div class="bg-white rounded-2xl border border-gray-200/80 shadow-xs p-4 space-y-4">

                {{-- BARIS 1: PENCARIAN, URUTAN, & TOMBOL AKSI --}}
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 flex-1">
                        {{-- Input Pencarian --}}
                        <div class="relative flex-1 max-w-md">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-gray-400">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="11" cy="11" r="8"/>
                                    <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                                </svg>
                            </div>
                            <input type="text"
                                   x-model.debounce.300ms="search"
                                   placeholder="Cari nama, NIP, email, jabatan, atau seksi..."
                                   class="w-full pl-10 pr-9 py-2 text-sm rounded-xl border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 shadow-2xs">
                            <button type="button"
                                    x-show="search.length > 0"
                                    @click="search = ''"
                                    class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600"
                                    x-cloak>
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                    <line x1="18" y1="6" x2="6" y2="18"/>
                                    <line x1="6" y1="6" x2="18" y2="18"/>
                                </svg>
                            </button>
                        </div>

                        {{-- Dropdown Urutan --}}
                        <div class="sm:w-48">
                            <select x-model="sort"
                                    aria-label="Urutkan Pengguna"
                                    class="w-full py-2 px-3 text-sm rounded-xl border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 font-medium text-gray-700 shadow-2xs">
                                <option value="name_asc">Nama: A - Z</option>
                                <option value="name_desc">Nama: Z - A</option>
                                <option value="nip_asc">NIP: Terkecil</option>
                                <option value="latest">Terbaru Ditambahkan</option>
                                <option value="oldest">Terlama Ditambahkan</option>
                            </select>
                        </div>
                    </div>

                    {{-- Tombol Import & Tambah User --}}
                    <div class="flex items-center gap-2.5 shrink-0">
                        <button type="button"
                                @click="previewError = ''; showImportModal = true"
                                class="inline-flex items-center justify-center gap-2 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold rounded-xl shadow-xs transition cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                <polyline points="14 2 14 8 20 8"/>
                                <path d="M12 18v-6"/>
                                <path d="m9 15 3-3 3 3"/>
                            </svg>
                            <span>Import Excel</span>
                        </button>

                        <a href="{{ route('admin_app.users.create') }}"
                           class="inline-flex items-center justify-center gap-2 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold rounded-xl shadow-xs transition">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-none stroke-current stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="12" y1="5" x2="12" y2="19"/>
                                <line x1="5" y1="12" x2="19" y2="12"/>
                            </svg>
                            <span>Tambah User</span>
                        </a>
                    </div>
                </div>

                {{-- BARIS 2: TAB KATEGORI ROLE (PILLS) --}}
                <div class="pt-3 border-t border-gray-100 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2 overflow-x-auto pb-1 no-scrollbar">
                        <template x-for="tab in roleTabs" :key="tab.key">
                            <button type="button"
                                    @click="selectRole(tab.key)"
                                    :class="role === tab.key
                                        ? tab.activeClass
                                        : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50 hover:border-gray-300'"
                                    class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full border text-xs font-bold whitespace-nowrap transition cursor-pointer shrink-0">
                                <span class="w-2 h-2 rounded-full shrink-0"
                                      :class="role === tab.key ? 'bg-white' : tab.dot"></span>
                                <span x-text="tab.label"></span>
                                <span class="px-2 py-0.5 text-[11px] font-extrabold rounded-full transition"
                                      :class="role === tab.key ? tab.badgeActive : tab.badgeIdle"
                                      x-text="roleCounts[tab.key] ?? 0"></span>
                            </button>
                        </template>
                    </div>

                    <button type="button"
                            x-show="isFiltered"
                            @click="resetFilters()"
                            class="hidden sm:inline-flex items-center gap-1 text-xs font-bold text-indigo-600 hover:text-indigo-800 shrink-0 cursor-pointer"
                            x-cloak>
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 fill-none stroke-current stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/>
                            <path d="M3 3v5h5"/>
                        </svg>
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            {{-- INDIKATOR LOADING --}}
            <div x-show="isLoading" class="flex items-center justify-center py-6 text-indigo-600 gap-2 text-xs font-bold" x-cloak>
                <svg class="animate-spin h-4 w-4 text-indigo-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                </svg>
                <span>Memuat data pegawai...</span>
            </div>

            {{-- ============================================================== --}}
            {{-- 1. TAMPILAN DESKTOP (TABEL)                                    --}}
            {{-- ============================================================== --}}
            <div x-show="!isLoading" class="hidden md:block bg-white rounded-2xl border border-gray-200/80 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50/90 text-gray-600 text-xs uppercase tracking-wider font-extrabold">
                            <tr>
                                <th class="px-5 py-3.5 text-left">Pegawai & Email</th>
                                <th class="px-4 py-3.5 text-left">NIP & Pangkat</th>
                                <th class="px-4 py-3.5 text-left">Jabatan & Seksi</th>
                                <th class="px-4 py-3.5 text-center">Role</th>
                                <th class="px-4 py-3.5 text-center">Status</th>
                                <th class="px-5 py-3.5 text-right">Aksi</th>
                            </tr>
                        </thead>

                        {{-- A. DATA AWAL (SSR) --}}
                        <tbody x-show="!isFiltered" class="divide-y divide-gray-100 bg-white">
                            @forelse($users as $userItem)
                                <tr class="hover:bg-indigo-50/30 transition">
                                    <td class="px-5 py-3.5">
                                        <div class="flex items-center gap-3">
                                            @if($userItem->profile_photo_url)
                                                <img src="{{ $userItem->profile_photo_url }}" alt="{{ $userItem->name }}" class="w-10 h-10 rounded-full object-cover border border-gray-200 shrink-0">
                                            @else
                                                <div class="w-10 h-10 rounded-full bg-indigo-100 text-indigo-700 font-extrabold text-xs flex items-center justify-center border border-indigo-200 shrink-0">
                                                    {{ strtoupper(mb_substr($userItem->name, 0, 2)) }}
                                                </div>
                                            @endif
                                            <div class="min-w-0">
                                                <p class="font-bold text-gray-900 truncate">{{ $userItem->name }}</p>
                                                <p class="text-xs text-gray-500 truncate">{{ $userItem->email }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <p class="font-mono text-xs font-bold text-gray-800">{{ $userItem->nip ?: '-' }}</p>
                                        <p class="text-xs text-gray-500 mt-0.5">{{ $userItem->pangkat ?: '-' }}</p>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <p class="font-semibold text-gray-800 text-xs">{{ $userItem->jabatan ?: '-' }}</p>
                                        <p class="text-xs text-gray-500 mt-0.5">{{ $userItem->department ?: '-' }}</p>
                                    </td>
                                    <td class="px-4 py-3.5 text-center">
                                        @php
                                            $roleBadge = match($userItem->role) {
                                                'admin_app' => 'bg-purple-100 text-purple-800 border-purple-200',
                                                'admin_lap' => 'bg-amber-100 text-amber-800 border-amber-200',
                                                'approver'  => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                                'driver'    => 'bg-rose-100 text-rose-800 border-rose-200',
                                                default     => 'bg-blue-100 text-blue-800 border-blue-200',
                                            };
                                            $roleLabel = match($userItem->role) {
                                                'admin_app' => 'ADMIN APP',
                                                'admin_lap' => 'ADMIN LAP',
                                                'approver'  => 'APPROVER',
                                                'driver'    => 'DRIVER',
                                                default     => 'PEGAWAI',
                                            };
                                        @endphp
                                        <span class="inline-flex px-2.5 py-1 text-[11px] font-extrabold rounded-full border {{ $roleBadge }}">
                                            {{ $roleLabel }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3.5 text-center">
                                        @if($userItem->is_active)
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-bold rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Aktif
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-bold rounded-full bg-gray-100 text-gray-600 border border-gray-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span> Nonaktif
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <a href="{{ route('admin_app.users.edit', $userItem->slug) }}"
                                               class="px-3 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 rounded-lg text-xs font-bold transition">
                                                Edit
                                            </a>
                                            @if($userItem->id !== Auth::id())
                                                <button type="button"
                                                        @click="selectedUser = {{ \Illuminate\Support\Js::from(['name' => $userItem->name, 'slug' => $userItem->slug, 'email' => $userItem->email]) }}; showDeleteModal = true"
                                                        class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg text-xs font-bold transition cursor-pointer">
                                                    Hapus
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-6 py-10 text-center text-gray-500 text-sm">
                                        Belum ada data akun pegawai.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>

                        {{-- B. DATA HASIL FILTER / TAB / PENCARIAN (ALPINE) --}}
                        <tbody x-show="isFiltered" class="divide-y divide-gray-100 bg-white" x-cloak>
                            <template x-for="u in users" :key="u.id">
                                <tr class="hover:bg-indigo-50/30 transition">
                                    <td class="px-5 py-3.5">
                                        <div class="flex items-center gap-3">
                                            <template x-if="u.profile_photo_url">
                                                <img :src="u.profile_photo_url" :alt="u.name" class="w-10 h-10 rounded-full object-cover border border-gray-200 shrink-0">
                                            </template>
                                            <template x-if="!u.profile_photo_url">
                                                <div class="w-10 h-10 rounded-full bg-indigo-100 text-indigo-700 font-extrabold text-xs flex items-center justify-center border border-indigo-200 shrink-0"
                                                     x-text="(u.name || 'US').substring(0, 2).toUpperCase()"></div>
                                            </template>
                                            <div class="min-w-0">
                                                <p class="font-bold text-gray-900 truncate" x-text="u.name"></p>
                                                <p class="text-xs text-gray-500 truncate" x-text="u.email"></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <p class="font-mono text-xs font-bold text-gray-800" x-text="u.nip || '-'"></p>
                                        <p class="text-xs text-gray-500 mt-0.5" x-text="u.pangkat || '-'"></p>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <p class="font-semibold text-gray-800 text-xs" x-text="u.jabatan || '-'"></p>
                                        <p class="text-xs text-gray-500 mt-0.5" x-text="u.department || '-'"></p>
                                    </td>
                                    <td class="px-4 py-3.5 text-center">
                                        <span class="inline-flex px-2.5 py-1 text-[11px] font-extrabold rounded-full border"
                                              :class="getRoleBadgeClass(u.role)"
                                              x-text="getRoleBadgeLabel(u.role)"></span>
                                    </td>
                                    <td class="px-4 py-3.5 text-center">
                                        <template x-if="u.is_active">
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-bold rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Aktif
                                            </span>
                                        </template>
                                        <template x-if="!u.is_active">
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-bold rounded-full bg-gray-100 text-gray-600 border border-gray-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span> Nonaktif
                                            </span>
                                        </template>
                                    </td>
                                    <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <a :href="`/admin-app/users/${u.slug}/edit`"
                                               class="px-3 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 rounded-lg text-xs font-bold transition">
                                                Edit
                                            </a>
                                            <template x-if="String(u.id) !== '{{ Auth::id() }}'">
                                                <button type="button"
                                                        @click="selectedUser = u; showDeleteModal = true"
                                                        class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg text-xs font-bold transition cursor-pointer">
                                                    Hapus
                                                </button>
                                            </template>
                                        </div>
                                    </td>
                                </tr>
                            </template>

                            <tr x-show="users.length === 0">
                                <td colspan="6" class="px-6 py-10 text-center text-gray-500 text-sm">
                                    Tidak ditemukan akun pegawai yang sesuai dengan filter atau kata kunci.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- ============================================================== --}}
            {{-- 2. TAMPILAN MOBILE (KARTU)                                     --}}
            {{-- ============================================================== --}}
            <div x-show="!isLoading" class="block md:hidden space-y-3">
                {{-- A. DATA AWAL (SSR) --}}
                <div x-show="!isFiltered" class="space-y-3">
                    @forelse($users as $userItem)
                        <div class="bg-white rounded-2xl border border-gray-200/80 p-4 shadow-xs space-y-3">
                            <div class="flex items-start justify-between gap-3 border-b border-gray-100 pb-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    @if($userItem->profile_photo_url)
                                        <img src="{{ $userItem->profile_photo_url }}" alt="{{ $userItem->name }}" class="w-10 h-10 rounded-full object-cover border border-gray-200 shrink-0">
                                    @else
                                        <div class="w-10 h-10 rounded-full bg-indigo-100 text-indigo-700 font-extrabold text-xs flex items-center justify-center border border-indigo-200 shrink-0">
                                            {{ strtoupper(mb_substr($userItem->name, 0, 2)) }}
                                        </div>
                                    @endif
                                    <div class="min-w-0">
                                        <p class="font-bold text-sm text-gray-900 truncate">{{ $userItem->name }}</p>
                                        <p class="text-xs text-gray-500 truncate">{{ $userItem->email }}</p>
                                    </div>
                                </div>
                                @php
                                    $roleBadge = match($userItem->role) {
                                        'admin_app' => 'bg-purple-100 text-purple-800 border-purple-200',
                                        'admin_lap' => 'bg-amber-100 text-amber-800 border-amber-200',
                                        'approver'  => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                        'driver'    => 'bg-rose-100 text-rose-800 border-rose-200',
                                        default     => 'bg-blue-100 text-blue-800 border-blue-200',
                                    };
                                    $roleLabel = match($userItem->role) {
                                        'admin_app' => 'ADMIN APP',
                                        'admin_lap' => 'ADMIN LAP',
                                        'approver'  => 'APPROVER',
                                        'driver'    => 'DRIVER',
                                        default     => 'PEGAWAI',
                                    };
                                @endphp
                                <span class="px-2.5 py-0.5 text-[10px] font-extrabold rounded-full border shrink-0 {{ $roleBadge }}">
                                    {{ $roleLabel }}
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-2 text-xs">
                                <div>
                                    <span class="text-gray-400 block text-[11px]">NIP</span>
                                    <span class="font-mono font-bold text-gray-800">{{ $userItem->nip ?: '-' }}</span>
                                </div>
                                <div>
                                    <span class="text-gray-400 block text-[11px]">Status</span>
                                    @if($userItem->is_active)
                                        <span class="font-bold text-emerald-600">● Aktif</span>
                                    @else
                                        <span class="font-bold text-gray-500">● Nonaktif</span>
                                    @endif
                                </div>
                                <div class="col-span-2">
                                    <span class="text-gray-400 block text-[11px]">Jabatan / Unit Kerja</span>
                                    <span class="font-semibold text-gray-800">{{ $userItem->jabatan ?: '-' }}</span>
                                    @if($userItem->department)
                                        <span class="text-gray-500"> — {{ $userItem->department }}</span>
                                    @endif
                                </div>
                            </div>

                            <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
                                <a href="{{ route('admin_app.users.edit', $userItem->slug) }}"
                                   class="px-3.5 py-1.5 bg-amber-50 text-amber-700 border border-amber-200 rounded-lg text-xs font-bold">
                                    Edit
                                </a>
                                @if($userItem->id !== Auth::id())
                                    <button type="button"
                                            @click="selectedUser = {{ \Illuminate\Support\Js::from(['name' => $userItem->name, 'slug' => $userItem->slug, 'email' => $userItem->email]) }}; showDeleteModal = true"
                                            class="px-3.5 py-1.5 bg-rose-50 text-rose-700 border border-rose-200 rounded-lg text-xs font-bold">
                                        Hapus
                                    </button>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="bg-white rounded-2xl border border-gray-200 p-8 text-center text-sm text-gray-500">
                            Belum ada data akun pegawai.
                        </div>
                    @endforelse
                </div>

                {{-- B. DATA HASIL FILTER / TAB / PENCARIAN (ALPINE) --}}
                <div x-show="isFiltered" class="space-y-3" x-cloak>
                    <template x-for="u in users" :key="u.id">
                        <div class="bg-white rounded-2xl border border-gray-200/80 p-4 shadow-xs space-y-3">
                            <div class="flex items-start justify-between gap-3 border-b border-gray-100 pb-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <template x-if="u.profile_photo_url">
                                        <img :src="u.profile_photo_url" :alt="u.name" class="w-10 h-10 rounded-full object-cover border border-gray-200 shrink-0">
                                    </template>
                                    <template x-if="!u.profile_photo_url">
                                        <div class="w-10 h-10 rounded-full bg-indigo-100 text-indigo-700 font-extrabold text-xs flex items-center justify-center border border-indigo-200 shrink-0"
                                             x-text="(u.name || 'US').substring(0, 2).toUpperCase()"></div>
                                    </template>
                                    <div class="min-w-0">
                                        <p class="font-bold text-sm text-gray-900 truncate" x-text="u.name"></p>
                                        <p class="text-xs text-gray-500 truncate" x-text="u.email"></p>
                                    </div>
                                </div>
                                <span class="px-2.5 py-0.5 text-[10px] font-extrabold rounded-full border shrink-0"
                                      :class="getRoleBadgeClass(u.role)"
                                      x-text="getRoleBadgeLabel(u.role)"></span>
                            </div>

                            <div class="grid grid-cols-2 gap-2 text-xs">
                                <div>
                                    <span class="text-gray-400 block text-[11px]">NIP</span>
                                    <span class="font-mono font-bold text-gray-800" x-text="u.nip || '-'"></span>
                                </div>
                                <div>
                                    <span class="text-gray-400 block text-[11px]">Status</span>
                                    <span class="font-bold"
                                          :class="u.is_active ? 'text-emerald-600' : 'text-gray-500'"
                                          x-text="u.is_active ? '● Aktif' : '● Nonaktif'"></span>
                                </div>
                                <div class="col-span-2">
                                    <span class="text-gray-400 block text-[11px]">Jabatan / Unit Kerja</span>
                                    <span class="font-semibold text-gray-800" x-text="u.jabatan || '-'"></span>
                                    <span class="text-gray-500" x-show="u.department" x-text="' — ' + u.department"></span>
                                </div>
                            </div>

                            <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
                                <a :href="`/admin-app/users/${u.slug}/edit`"
                                   class="px-3.5 py-1.5 bg-amber-50 text-amber-700 border border-amber-200 rounded-lg text-xs font-bold">
                                    Edit
                                </a>
                                <template x-if="String(u.id) !== '{{ Auth::id() }}'">
                                    <button type="button"
                                            @click="selectedUser = u; showDeleteModal = true"
                                            class="px-3.5 py-1.5 bg-rose-50 text-rose-700 border border-rose-200 rounded-lg text-xs font-bold">
                                        Hapus
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>

                    <div x-show="users.length === 0" class="bg-white rounded-2xl border border-gray-200 p-8 text-center text-sm text-gray-500">
                        Tidak ditemukan akun pegawai yang sesuai dengan filter atau kata kunci.
                    </div>
                </div>
            </div>

            {{-- PAGINASI (TAMPIL SAAT MODE AWAL) --}}
            <div x-show="!isFiltered" class="mt-4">
                {{ $users->links() }}
            </div>

        </div>

        {{-- ============================================================== --}}
        {{-- MODAL 1: UPLOAD BERKAS EXCEL / CSV                             --}}
        {{-- ============================================================== --}}
        <div x-show="showImportModal"
             class="fixed inset-0 bg-black/60 backdrop-blur-xs flex items-center justify-center p-4 z-50"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             x-cloak>

            <div class="bg-white rounded-2xl shadow-xl max-w-lg w-full overflow-hidden max-h-[90vh] flex flex-col" @click.away="showImportModal = false">
                <div class="bg-emerald-600 px-6 py-4 text-white flex justify-between items-center shrink-0">
                    <h3 class="font-bold text-base flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 fill-none stroke-white stroke-2 shrink-0" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                            <path d="M12 18v-6"/>
                            <path d="m9 15 3-3 3 3"/>
                        </svg>
                        <span>Import Data Pegawai (Excel / CSV)</span>
                    </h3>
                    <button type="button" @click="showImportModal = false" class="text-white/80 hover:text-white p-1 rounded-lg hover:bg-white/10 transition">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 fill-none stroke-current stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="18" y1="6" x2="6" y2="18"/>
                            <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </button>
                </div>

                <div class="p-6 space-y-4 overflow-y-auto flex-1">
                    {{-- Langkah 1: Unduh Template --}}
                    <div class="p-3.5 bg-emerald-50/80 border border-emerald-200 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="text-xs text-emerald-950 space-y-0.5">
                            <p class="font-bold">1. Unduh Template Excel (.xlsx)</p>
                            <p class="text-[11px] text-emerald-800">Isi data pegawai sesuai header template sebelum mengunggah.</p>
                        </div>
                        <a href="{{ route('admin_app.users.import.template') }}"
                           class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-white hover:bg-emerald-100 text-emerald-700 border border-emerald-300 rounded-lg text-xs font-bold shadow-2xs transition shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 fill-none stroke-current stroke-2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                <polyline points="7 10 12 15 17 10"/>
                                <line x1="12" y1="15" x2="12" y2="3"/>
                            </svg>
                            <span>Template Excel</span>
                        </a>
                    </div>

                    {{-- Langkah 2: Mode Data Ganda --}}
                    <div class="space-y-1.5">
                        <label class="block text-xs font-bold text-gray-700">2. Jika Email / NIP Sudah Terdaftar:</label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-xs">
                            <label class="flex items-start gap-2 p-2.5 rounded-xl border border-gray-200 cursor-pointer hover:bg-gray-50">
                                <input type="radio" x-model="importMode" value="skip" class="mt-0.5 text-emerald-600 focus:ring-emerald-500">
                                <div>
                                    <span class="font-bold text-gray-800 block">Lewati (Skip)</span>
                                    <span class="text-[11px] text-gray-500">Pertahankan data akun lama.</span>
                                </div>
                            </label>
                            <label class="flex items-start gap-2 p-2.5 rounded-xl border border-gray-200 cursor-pointer hover:bg-gray-50">
                                <input type="radio" x-model="importMode" value="update" class="mt-0.5 text-emerald-600 focus:ring-emerald-500">
                                <div>
                                    <span class="font-bold text-gray-800 block">Perbarui Data</span>
                                    <span class="text-[11px] text-gray-500">Timpa profil dengan data baru.</span>
                                </div>
                            </label>
                        </div>
                    </div>

                    {{-- Langkah 3: Pilih File --}}
                    <div class="space-y-1.5">
                        <label class="block text-xs font-bold text-gray-700">
                            3. Pilih Berkas Excel (.xlsx) atau CSV <span class="text-rose-500">*</span>
                        </label>
                        <label class="flex flex-col items-center justify-center w-full p-4 border-2 border-dashed border-gray-300 hover:border-emerald-400 rounded-xl bg-gray-50/60 hover:bg-emerald-50/30 cursor-pointer transition">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7 text-gray-400 mb-1.5 fill-none stroke-current stroke-1.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                <polyline points="17 8 12 3 7 8"/>
                                <line x1="12" y1="3" x2="12" y2="15"/>
                            </svg>
                            <span class="text-xs font-bold text-gray-700" x-text="selectedImportName || 'Klik untuk memilih berkas .xlsx atau .csv (Maks. 5 MB)'"></span>
                            <input type="file"
                                   x-ref="importFileInput"
                                   accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                                   class="hidden"
                                   @change="selectedImportName = $event.target.files[0] ? $event.target.files[0].name : ''; previewError = ''">
                        </label>

                        <p x-show="previewError" x-text="previewError" class="text-[11px] font-bold text-rose-600 mt-1" x-cloak></p>
                    </div>

                    <div class="flex items-center gap-2 pt-2 border-t border-gray-100">
                        <button type="button"
                                @click="showImportModal = false"
                                class="w-1/2 py-2.5 bg-gray-100 text-gray-700 text-sm font-bold rounded-xl hover:bg-gray-200 transition">
                            Batal
                        </button>
                        <button type="button"
                                @click="parseImportFile()"
                                :disabled="isParsingImport"
                                :class="{ 'opacity-60 cursor-not-allowed': isParsingImport }"
                                class="w-1/2 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold rounded-xl shadow-md transition flex items-center justify-center gap-1.5 cursor-pointer">
                            <span x-text="isParsingImport ? 'Membaca Berkas...' : 'Baca & Pratinjau'"></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- ============================================================== --}}
        {{-- MODAL 2: PRATINJAU & SELEKSI BARIS IMPORT                      --}}
        {{-- ============================================================== --}}
        <div x-show="showPreviewModal"
             class="fixed inset-0 bg-black/60 backdrop-blur-xs flex items-center justify-center p-4 z-50"
             x-cloak>
            <div class="bg-white rounded-2xl shadow-2xl max-w-5xl w-full overflow-hidden max-h-[90vh] flex flex-col">
                <div class="bg-indigo-700 px-6 py-4 text-white flex justify-between items-center shrink-0">
                    <div>
                        <h3 class="font-bold text-base">Pratinjau & Seleksi Data Import</h3>
                        <p class="text-xs text-indigo-100 mt-0.5">
                            Berkas: <span class="font-bold" x-text="previewFileName"></span> —
                            Terpilih: <span class="font-extrabold underline" x-text="selectedPreviewCount"></span> dari <span x-text="previewRows.length"></span> baris
                        </p>
                    </div>
                    <button type="button" @click="showPreviewModal = false" class="text-white/80 hover:text-white p-1 rounded-lg hover:bg-white/10 transition">
                        ✕
                    </button>
                </div>

                {{-- Filter & Pencarian Pratinjau --}}
                <div class="p-4 bg-gray-50 border-b border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shrink-0">
                    <div class="flex flex-wrap items-center gap-1.5 text-xs">
                        <button type="button" @click="previewFilter = 'all'"
                                :class="previewFilter === 'all' ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 border border-gray-300'"
                                class="px-3 py-1.5 rounded-lg font-bold transition">
                            Semua (<span x-text="previewRows.length"></span>)
                        </button>
                        <button type="button" @click="previewFilter = 'selected'"
                                :class="previewFilter === 'selected' ? 'bg-emerald-600 text-white' : 'bg-white text-gray-700 border border-gray-300'"
                                class="px-3 py-1.5 rounded-lg font-bold transition">
                            Dipilih (<span x-text="selectedPreviewCount"></span>)
                        </button>
                        <button type="button" @click="previewFilter = 'issue'"
                                :class="previewFilter === 'issue' ? 'bg-rose-600 text-white' : 'bg-white text-gray-700 border border-gray-300'"
                                class="px-3 py-1.5 rounded-lg font-bold transition">
                            Dilewati / Invalid (<span x-text="previewRows.filter(r => ['skip', 'invalid'].includes(r.status)).length"></span>)
                        </button>
                    </div>

                    <input type="text"
                           x-model="previewSearch"
                           placeholder="Cari di daftar pratinjau..."
                           class="sm:w-64 text-xs rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                </div>

                {{-- Tabel Pratinjau --}}
                <div class="overflow-auto flex-1">
                    <table class="min-w-full divide-y divide-gray-200 text-xs">
                        <thead class="bg-gray-100 sticky top-0 text-gray-700 font-extrabold uppercase">
                            <tr>
                                <th class="px-3 py-2.5 text-center w-10">
                                    <input type="checkbox"
                                           :checked="allValidSelected"
                                           @change="toggleAllValid($event.target.checked)"
                                           class="rounded text-indigo-600 focus:ring-indigo-500">
                                </th>
                                <th class="px-3 py-2.5 text-left">Baris</th>
                                <th class="px-3 py-2.5 text-left">Nama & Email</th>
                                <th class="px-3 py-2.5 text-left">NIP & Seksi</th>
                                <th class="px-3 py-2.5 text-center">Role</th>
                                <th class="px-3 py-2.5 text-left">Status Validasi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            <template x-for="row in filteredPreviewRows" :key="row.row_number">
                                <tr :class="row.selected ? 'bg-emerald-50/30' : (row.status === 'invalid' ? 'bg-rose-50/40' : '')">
                                    <td class="px-3 py-2.5 text-center">
                                        <input type="checkbox"
                                               x-model="row.selected"
                                               :disabled="!['new', 'update'].includes(row.status)"
                                               class="rounded text-indigo-600 focus:ring-indigo-500 disabled:opacity-40">
                                    </td>
                                    <td class="px-3 py-2.5 font-mono text-gray-500" x-text="'#' + row.row_number"></td>
                                    <td class="px-3 py-2.5">
                                        <p class="font-bold text-gray-900" x-text="row.name || '-'"></p>
                                        <p class="text-gray-500" x-text="row.email || '-'"></p>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <p class="font-mono text-gray-800" x-text="row.nip || '-'"></p>
                                        <p class="text-gray-500" x-text="row.department || '-'"></p>
                                    </td>
                                    <td class="px-3 py-2.5 text-center">
                                        <span class="px-2 py-0.5 rounded-full font-bold border"
                                              :class="getRoleBadgeClass(row.role)"
                                              x-text="getRoleBadgeLabel(row.role)"></span>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <span class="font-bold block"
                                              :class="{
                                                  'text-emerald-700': row.status === 'new',
                                                  'text-amber-700': row.status === 'update',
                                                  'text-gray-600': row.status === 'skip',
                                                  'text-rose-600': row.status === 'invalid'
                                              }"
                                              x-text="row.status_reason"></span>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                {{-- Form Simpan Final --}}
                <form action="{{ route('admin_app.users.import') }}"
                      method="POST"
                      @submit="isSavingImport = true"
                      class="p-4 bg-gray-50 border-t border-gray-200 flex items-center justify-between gap-3 shrink-0">
                    @csrf
                    <input type="hidden" name="import_mode" :value="importMode">
                    <input type="hidden" name="rows_json" :value="JSON.stringify(previewRows)">

                    <button type="button"
                            @click="showPreviewModal = false; showImportModal = true"
                            class="px-4 py-2 bg-white border border-gray-300 text-gray-700 text-xs font-bold rounded-xl hover:bg-gray-100 transition">
                        Ganti Berkas
                    </button>

                    <div class="flex items-center gap-2">
                        <button type="button"
                                @click="showPreviewModal = false"
                                class="px-4 py-2 bg-gray-200 text-gray-700 text-xs font-bold rounded-xl hover:bg-gray-300 transition">
                            Batal
                        </button>
                        <button type="submit"
                                :disabled="selectedPreviewCount === 0 || isSavingImport"
                                :class="{ 'opacity-50 cursor-not-allowed': selectedPreviewCount === 0 || isSavingImport }"
                                class="px-5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl shadow-sm transition cursor-pointer">
                            <span x-text="isSavingImport ? 'Menyimpan...' : `Simpan ${selectedPreviewCount} Pegawai Terpilih`"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- ============================================================== --}}
        {{-- MODAL 3: KONFIRMASI HAPUS USER                                 --}}
        {{-- ============================================================== --}}
        <div x-show="showDeleteModal"
             class="fixed inset-0 bg-black/60 backdrop-blur-xs flex items-center justify-center p-4 z-50"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             x-cloak>

            <div class="bg-white rounded-2xl shadow-xl max-w-md w-full overflow-hidden" @click.away="showDeleteModal = false">
                <div class="bg-rose-600 px-6 py-4 text-white flex justify-between items-center">
                    <h3 class="font-bold text-base">Konfirmasi Hapus Akun</h3>
                    <button type="button" @click="showDeleteModal = false" class="text-white/80 hover:text-white">✕</button>
                </div>

                <div class="p-6 space-y-4">
                    <p class="text-sm text-gray-600 leading-relaxed">
                        Apakah Anda yakin ingin menghapus akun pegawai
                        <strong class="text-gray-900" x-text="selectedUser?.name"></strong>
                        (<span class="text-xs font-mono text-gray-500" x-text="selectedUser?.email"></span>)?
                        Tindakan ini tidak dapat dibatalkan.
                    </p>

                    <form :action="selectedUser ? `/admin-app/users/${selectedUser.slug}` : '#'" method="POST" class="flex items-center gap-2 pt-2">
                        @csrf
                        @method('DELETE')
                        <button type="button"
                                @click="showDeleteModal = false"
                                class="w-1/2 py-2.5 bg-gray-100 text-gray-700 text-sm font-bold rounded-xl hover:bg-gray-200 transition">
                            Batal
                        </button>
                        <button type="submit"
                                class="w-1/2 py-2.5 bg-rose-600 hover:bg-rose-700 text-white text-sm font-bold rounded-xl shadow-md transition cursor-pointer">
                            Ya, Hapus Akun
                        </button>
                    </form>
                </div>
            </div>
        </div>

    </div>
</x-app-layout>