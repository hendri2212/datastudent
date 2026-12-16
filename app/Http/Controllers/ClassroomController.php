<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Major;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ClassroomController extends Controller
{
    /**
     * Menampilkan daftar kelas
     */
    public function index(Request $request): Response
    {
        $search = $request->input('search');
        $tab = $request->input('tab', 'active');
        $today = now()->toDateString();
        $academicYearId = $request->integer('academic_year_id')
            ?: AcademicYear::query()
                ->whereDate('start_date', '<=', $today)
                ->whereDate('end_date', '>=', $today)
                ->value('id')
            ?: AcademicYear::where('is_active', true)->value('id');

        $enrollmentForYear = fn ($query) => $query
            ->whereNull('ended_at')
            ->whereHas('student')
            ->when(
                $academicYearId,
                fn ($enrollments) => $enrollments->where('academic_year_id', $academicYearId),
            );

        $query = Classroom::query()
            ->with('major:id,name,code')
            ->withCount([
                'enrollments as student_count' => $enrollmentForYear,
                'enrollments as male_count' => fn ($enrollments) => $enrollmentForYear($enrollments)
                    ->whereHas('student.gender', fn ($gender) => $gender->where('code', 'L')),
                'enrollments as female_count' => fn ($enrollments) => $enrollmentForYear($enrollments)
                    ->whereHas('student.gender', fn ($gender) => $gender->where('code', 'P')),
                'enrollments as islam_count' => fn ($enrollments) => $enrollmentForYear($enrollments)
                    ->whereHas('student.religion', fn ($religion) => $religion->where('name', 'Islam')),
                'enrollments as kristen_count' => fn ($enrollments) => $enrollmentForYear($enrollments)
                    ->whereHas('student.religion', fn ($religion) => $religion->where('name', 'Kristen Protestan')),
                'enrollments as katolik_count' => fn ($enrollments) => $enrollmentForYear($enrollments)
                    ->whereHas('student.religion', fn ($religion) => $religion->where('name', 'Katolik')),
                'enrollments as hindu_count' => fn ($enrollments) => $enrollmentForYear($enrollments)
                    ->whereHas('student.religion', fn ($religion) => $religion->where('name', 'Hindu')),
                'enrollments as buddha_count' => fn ($enrollments) => $enrollmentForYear($enrollments)
                    ->whereHas('student.religion', fn ($religion) => $religion->where('name', 'Buddha')),
                'enrollments as khonghucu_count' => fn ($enrollments) => $enrollmentForYear($enrollments)
                    ->whereHas('student.religion', fn ($religion) => $religion->where('name', 'Khonghucu')),
            ]);

        if ($tab === 'trashed') {
            $query->onlyTrashed();
        } else {
            $query->withoutTrashed();
        }

        $classrooms = $query
            ->when($search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('level', 'like', "%{$search}%")
                        ->orWhere('rombel', 'like', "%{$search}%")
                        ->orWhereHas('major', function ($m) use ($search) {
                            $m->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        });
                });
            })
            ->orderBy('level')
            ->orderBy('major_id')
            ->orderBy('rombel')
            ->get()
            ->map(function (Classroom $classroom) {
                return [
                    'id' => $classroom->id,
                    'name' => $classroom->name,
                    'level' => $classroom->level,
                    'rombel' => $classroom->rombel,
                    'status' => $classroom->status ?? 'Aktif',
                    'deleted_at' => $classroom->deleted_at?->toIso8601String(),
                    'major' => [
                        'id' => $classroom->major->id ?? 0,
                        'name' => $classroom->major->name ?? '-',
                        'code' => $classroom->major->code ?? '-',
                    ],
                    'studentCount' => $classroom->student_count,
                    'maleCount' => $classroom->male_count,
                    'femaleCount' => $classroom->female_count,
                    'religion' => [
                        'islam' => $classroom->islam_count,
                        'kristen' => $classroom->kristen_count,
                        'katolik' => $classroom->katolik_count,
                        'hindu' => $classroom->hindu_count,
                        'buddha' => $classroom->buddha_count,
                        'khonghucu' => $classroom->khonghucu_count,
                    ],
                ];
            });

        return Inertia::render('classrooms/Index', [
            'classrooms' => $classrooms,
            'majors' => Major::select('id', 'name', 'code')->get(),
            'filters' => [
                'search' => $search ?? '',
                'tab' => $tab,
                'academic_year_id' => $academicYearId ?? '',
            ],
            'trashedCount' => Classroom::onlyTrashed()->count(),
        ]);
    }

    /**
     * Tambah Kelas Baru (Auto Increment Rombel)
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'major_id' => ['required', 'exists:majors,id'],
            'level' => ['required', 'in:X,XI,XII'],
        ]);

        /** @var Major $major */
        $major = Major::findOrFail($validated['major_id']);

        $lastRombel = Classroom::withTrashed()
            ->where('major_id', $validated['major_id'])
            ->where('level', $validated['level'])
            ->max('rombel');

        $nextRombel = $lastRombel ? $lastRombel + 1 : 1;

        if ($nextRombel > 20) {
            throw ValidationException::withMessages([
                'level' => 'Maksimal 20 rombel untuk setiap tingkat dan jurusan.',
            ]);
        }

        Classroom::create([
            'major_id' => $validated['major_id'],
            'level' => $validated['level'],
            'rombel' => $nextRombel,
            'name' => "{$validated['level']} {$major->code} {$nextRombel}",
            'status' => 'Aktif',
        ]);

        return back()->with('success', 'Kelas berhasil ditambahkan.');
    }

    /**
     * Update Kelas
     */
    public function update(Request $request, Classroom $classroom): RedirectResponse
    {
        $validated = $request->validate([
            'major_id' => ['required', 'exists:majors,id'],
            'level' => ['required', 'in:X,XI,XII'],
            'rombel' => [
                'required', 'integer', 'min:1', 'max:20',
                Rule::unique('classrooms')->where(fn ($query) => $query
                    ->where('major_id', $request->input('major_id'))
                    ->where('level', $request->input('level'))
                    ->where('rombel', $request->input('rombel')))
                    ->ignore($classroom->id),
            ],
            'status' => ['required', 'in:Aktif,Nonaktif'],
        ]);

        if ($classroom->enrollments()->exists()
            && ((int) $validated['major_id'] !== $classroom->major_id
                || $validated['level'] !== $classroom->level
                || (int) $validated['rombel'] !== $classroom->rombel)) {
            throw ValidationException::withMessages([
                'major_id' => 'Jurusan, tingkat, atau rombel tidak dapat diubah karena kelas sudah memiliki riwayat siswa.',
            ]);
        }

        /** @var Major $major */
        $major = Major::findOrFail($validated['major_id']);

        $classroom->update([
            'major_id' => $validated['major_id'],
            'level' => $validated['level'],
            'rombel' => $validated['rombel'],
            'name' => "{$validated['level']} {$major->code} {$validated['rombel']}",
            'status' => $validated['status'],
        ]);

        return back()->with('success', 'Data kelas berhasil diperbarui.');
    }

    /**
     * Soft Delete Kelas
     */
    public function destroy(Classroom $classroom): RedirectResponse
    {
        if ($classroom->enrollments()->whereHas('student')->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Tidak dapat menghapus kelas karena masih digunakan oleh data siswa.']);

            return back();
        }

        $classroom->delete();

        return back()->with('success', 'Kelas dipindahkan ke tempat sampah.');
    }

    /**
     * Restore Kelas
     */
    public function restore(int $id): RedirectResponse
    {
        $classroom = Classroom::onlyTrashed()->findOrFail($id);
        $classroom->restore();

        return back()->with('success', 'Kelas berhasil dipulihkan.');
    }

    /**
     * Force Delete Kelas
     */
    public function forceDelete(int $id): RedirectResponse
    {
        $classroom = Classroom::onlyTrashed()->findOrFail($id);
        if ($classroom->enrollments()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Tidak dapat menghapus kelas karena masih digunakan dalam riwayat siswa.']);

            return back();
        }

        $classroom->forceDelete();

        return back()->with('success', 'Kelas dihapus secara permanen.');
    }
}
