<?php

namespace App\Http\Controllers;

use App\Models\Major;
use App\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MajorController extends Controller
{
    public function index(): Response
    {
        // Ambil data jurusan beserta relasi siswa/sekolah
        $majors = Major::withCount([
            'enrollments as students_count' => fn ($query) => $query
                ->whereNull('ended_at')
                ->whereHas('student'),
        ])
            ->get()
            ->map(function ($major) {
                return [
                    'id' => $major->id,
                    'code' => $major->code,
                    'name' => $major->name,
                    'status' => $major->status ?? 'Aktif',
                    'studentCount' => $major->students_count ?? 0,
                    'school_id' => $major->school_id,
                ];
            });

        return Inertia::render('majors/Index', [
            'majors' => $majors,
            'schools' => School::select('id', 'name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Ambil school_id default dari request atau ambil ID sekolah pertama
        $defaultSchoolId = School::value('id');

        $schoolId = $request->input('school_id') ?? $defaultSchoolId;
        if ($schoolId === null) {
            throw ValidationException::withMessages(['school_id' => 'Tambahkan data sekolah sebelum membuat jurusan.']);
        }

        $validated = $request->validate([
            'school_id' => ['nullable', 'exists:schools,id'],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:20', Rule::unique('majors', 'code')->where('school_id', $schoolId)],
            'status' => ['required', 'in:Aktif,Nonaktif'],
        ]);

        // Pastikan school_id selalu terisi
        $validated['school_id'] = $validated['school_id'] ?? $defaultSchoolId;

        Major::create($validated);

        return back()->with('success', 'Jurusan berhasil ditambahkan.');
    }

    public function update(Request $request, Major $major): RedirectResponse
    {
        $schoolId = $request->input('school_id') ?? $major->school_id;
        $validated = $request->validate([
            'school_id' => ['nullable', 'exists:schools,id'],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:20', Rule::unique('majors', 'code')->where('school_id', $schoolId)->ignore($major->id)],
            'status' => ['required', 'in:Aktif,Nonaktif'],
        ]);

        $codeChanged = $major->code !== $validated['code'];

        DB::transaction(function () use ($major, $validated, $codeChanged): void {
            $major->update(array_filter($validated));

            if ($codeChanged) {
                $major->classrooms()->withTrashed()->get()->each(function ($classroom) use ($validated): void {
                    $classroom->update([
                        'name' => "{$classroom->level} {$validated['code']} {$classroom->rombel}",
                    ]);
                });
            }
        });

        return back()->with('success', 'Jurusan berhasil diperbarui.');
    }

    public function destroy(Major $major): RedirectResponse
    {
        if ($major->classrooms()->withTrashed()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Tidak dapat menghapus jurusan karena masih digunakan oleh data kelas.']);

            return back();
        }

        $major->delete();

        return back()->with('success', 'Jurusan berhasil dihapus.');
    }
}
