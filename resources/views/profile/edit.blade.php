<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-bold text-xl text-gray-800 leading-tight flex items-center gap-2">
                <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                </svg>
                {{ __('Pengaturan Profil') }}
            </h2>
        </div>
    </x-slot>

    @php
        $user = Auth::user();
        $hasPhoto = $user->profile_photo && \Illuminate\Support\Facades\Storage::disk('local')->exists($user->profile_photo);
        $initials = collect(explode(' ', trim($user->name ?? '')))
            ->filter()
            ->take(2)
            ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))
            ->implode('') ?: 'U';

        $roleLabels = [
            'admin_app' => 'Admin Aplikasi',
            'admin_lap' => 'Admin Lapangan',
            'approver'  => 'Approver',
            'driver'    => 'Driver / Pengemudi',
            'pegawai'   => 'Pegawai',
        ];
        $roleLabel = $roleLabels[$user->role] ?? ucfirst((string) $user->role);
    @endphp

    <div class="py-8 bg-slate-50 min-h-screen">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            
            {{-- Header Card / Profile Summary Banner (Solid Indigo + Efek Blur) --}}
            <div class="bg-indigo-600 rounded-2xl shadow-lg p-6 sm:p-8 text-white relative overflow-hidden">
                <div class="absolute -right-10 -bottom-10 w-48 h-48 bg-white/10 rounded-full blur-2xl"></div>
                <div class="relative z-10 flex flex-col sm:flex-row items-center gap-6">
                    
                    {{-- Foto Profil atau Avatar Inisial 2 Huruf --}}
                    <div x-data="{ imgError: false }" class="relative shrink-0">
                        @if ($hasPhoto)
                            <img x-show="!imgError"
                                 src="{{ $user->profile_photo_url }}"
                                 alt="{{ $user->name }}"
                                 x-on:error="imgError = true"
                                 class="w-20 h-20 rounded-full object-cover border-2 border-white/40 shadow-md bg-white/10">
                        @endif

                        <div @if ($hasPhoto) x-show="imgError" x-cloak @endif
                             class="w-20 h-20 rounded-full bg-white/20 backdrop-blur-md flex items-center justify-center text-2xl font-extrabold tracking-wider border-2 border-white/30 text-white shadow-inner select-none">
                            {{ $initials }}
                        </div>
                    </div>

                    {{-- Ringkasan Identitas Pengguna --}}
                    <div class="text-center sm:text-left space-y-1.5 min-w-0 flex-1">
                        <div class="flex flex-col sm:flex-row sm:items-center gap-2 justify-center sm:justify-start">
                            <h1 class="text-2xl font-extrabold tracking-wide truncate">{{ $user->name }}</h1>
                            <span class="inline-flex items-center self-center sm:self-auto px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase tracking-wider bg-white/20 border border-white/25 text-white shrink-0">
                                {{ $roleLabel }}
                            </span>
                        </div>

                        @if ($user->jabatan || $user->pangkat)
                            <p class="text-indigo-100 text-xs sm:text-sm font-medium">
                                {{ collect([$user->jabatan, $user->pangkat])->filter()->implode(' • ') }}
                            </p>
                        @endif

                        <div class="flex flex-wrap items-center justify-center sm:justify-start gap-x-2.5 gap-y-1 text-xs sm:text-sm text-indigo-100 pt-0.5">
                            <span class="font-mono">NIP: {{ $user->nip ?? '-' }}</span>
                            <span>•</span>
                            <span class="bg-white/15 px-2.5 py-0.5 rounded-full text-xs font-semibold text-white">
                                {{ $user->department ?? 'Seksi / Departemen' }}
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center justify-center sm:justify-start gap-x-3 gap-y-1 text-xs text-indigo-200 pt-0.5">
                            <span>{{ $user->email }}</span>
                            @if ($user->phone)
                                <span>•</span>
                                <span>WA: {{ $user->phone }}</span>
                            @endif
                        </div>
                    </div>

                </div>
            </div>

            {{-- Form Sections Grid --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                {{-- Profile Information Card --}}
                <div class="p-6 sm:p-8 bg-white shadow-sm border border-blue-50 sm:rounded-2xl hover:shadow-md transition-shadow">
                    <div class="max-w-xl">
                        @include('profile.partials.update-profile-information-form')
                    </div>
                </div>

                {{-- Update Password Card --}}
                <div class="p-6 sm:p-8 bg-white shadow-sm border border-blue-50 sm:rounded-2xl hover:shadow-md transition-shadow">
                    <div class="max-w-xl">
                        @include('profile.partials.update-password-form')
                    </div>
                </div>
            </div>

        </div>
    </div>
</x-app-layout>