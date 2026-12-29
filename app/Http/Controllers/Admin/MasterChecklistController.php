<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MasterChecklist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MasterChecklistController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        $user = $request->user();
        abort_unless(
            $user && in_array($user->role, ['admin_app', 'admin_lap'], true),
            403,
            'Anda tidak memiliki hak akses untuk mengelola master checklist.'
        );
    }

    public function index(Request $request)
    {
        $this->authorizeAdmin($request);

        $checklists = MasterChecklist::orderBy('sort_order', 'asc')
            ->get()
            ->groupBy('category');

        return view('admin.checklist.index', compact('checklists'));
    }

    public function store(Request $request)
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'name'      => ['required', 'string', 'max:255'],
            'category'  => ['required', 'in:condition,completeness'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required'     => 'Nama item checklist wajib diisi.',
            'name.max'          => 'Nama item checklist maksimal 255 karakter.',
            'category.required' => 'Kategori checklist wajib dipilih.',
            'category.in'       => 'Kategori checklist tidak valid.',
        ]);

        $maxSort = MasterChecklist::where('category', $validated['category'])->max('sort_order') ?? 0;
        $validated['sort_order'] = $maxSort + 1;
        $validated['is_active']  = $request->boolean('is_active', true);

        MasterChecklist::create($validated);

        return redirect()->route('master-checklists.index')
            ->with('success', 'Item master checklist berhasil ditambahkan.');
    }

    public function update(Request $request, MasterChecklist $masterChecklist)
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'name'      => ['required', 'string', 'max:255'],
            'category'  => ['required', 'in:condition,completeness'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required'     => 'Nama item checklist wajib diisi.',
            'name.max'          => 'Nama item checklist maksimal 255 karakter.',
            'category.required' => 'Kategori checklist wajib dipilih.',
            'category.in'       => 'Kategori checklist tidak valid.',
        ]);

        $validated['is_active'] = $request->boolean('is_active');
        $masterChecklist->update($validated);

        return redirect()->route('master-checklists.index')
            ->with('success', 'Item master checklist berhasil diperbarui.');
    }

    public function reorder(Request $request)
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'orders'   => ['required', 'array', 'min:1'],
            'orders.*' => ['required', 'integer', 'distinct', 'exists:master_checklists,id'],
        ], [
            'orders.required'   => 'Data urutan checklist wajib dikirim.',
            'orders.min'        => 'Minimal harus ada satu item untuk diurutkan.',
            'orders.*.distinct' => 'Terdapat duplikat ID item checklist pada urutan.',
            'orders.*.exists'   => 'Item checklist tidak ditemukan.',
        ]);

        DB::transaction(function () use ($validated) {
            foreach (array_values($validated['orders']) as $index => $id) {
                MasterChecklist::where('id', $id)->update(['sort_order' => $index + 1]);
            }
        });

        return response()->json([
            'status'  => 'success',
            'message' => 'Urutan berhasil diperbarui.',
        ]);
    }

    public function destroy(Request $request, MasterChecklist $masterChecklist)
    {
        $this->authorizeAdmin($request);

        $masterChecklist->delete();

        return redirect()->route('master-checklists.index')
            ->with('success', 'Item master checklist berhasil dihapus.');
    }
}