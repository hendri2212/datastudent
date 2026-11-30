<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AcademicYearController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->input('search');

        $academicYears = AcademicYear::query()
            ->withCount('enrollments as students_count')
            ->when($search, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%");
            })
            ->latest()
            ->get()
            ->map(function ($year) {
                return [
                    'id' => $year->id,
                    'name' => $year->name,
                    'start_date' => $year->start_date,
                    'end_date' => $year->end_date,
                    'is_active' => $year->is_active,
                    'students_count' => $year->students_count ?? 0,
                    'studentCount' => $year->students_count ?? 0,
                ];
            });

        return Inertia::render('master/academic-years/Index', [
            'academicYears' => $academicYears,
            'filters' => [
                'search' => $search ?? '',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:20', 'unique:academic_years,name'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'is_active' => ['boolean'],
        ]);

        if (! empty($validated['is_active'])) {
            AcademicYear::query()->update(['is_active' => false]);
        }

        AcademicYear::create($validated);

        return back()->with('success', 'Tahun akademik berhasil ditambahkan.');
    }

    public function update(Request $request, AcademicYear $academicYear): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:20', 'unique:academic_years,name,'.$academicYear->id],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'is_active' => ['boolean'],
        ]);

        if (! empty($validated['is_active'])) {
            AcademicYear::where('id', '!=', $academicYear->id)->update(['is_active' => false]);
        }

        $academicYear->update($validated);

        return back()->with('success', 'Tahun akademik berhasil diperbarui.');
    }

    public function destroy(AcademicYear $academicYear): RedirectResponse
    {
        if ($academicYear->enrollments()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Tidak dapat menghapus tahun akademik karena masih digunakan oleh data siswa.']);

            return back();
        }

        $academicYear->delete();

        return back()->with('success', 'Tahun akademik berhasil dihapus.');
    }
}
