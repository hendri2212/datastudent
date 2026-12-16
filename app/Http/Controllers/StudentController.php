<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\StudentRequest;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use App\Models\AcademicYear;
use App\Models\BloodType;
use App\Models\Citizenship;
use App\Models\Classroom;
use App\Models\DocumentType;
use App\Models\EducationLevel;
use App\Models\Gender;
use App\Models\IncomeCategory;
use App\Models\Major;
use App\Models\Occupation;
use App\Models\RelationshipType;
use App\Models\Religion;
use App\Models\School;
use App\Models\SocialPlatform;
use App\Models\Student;
use App\Models\StudentAchievement;
use App\Models\StudentStatus;
use App\Models\StudentViolation;
use App\Exports\StudentsExport;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Services\StudentDocumentService;
use App\Services\StudentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function __construct(
        private readonly StudentService $students,
        private readonly StudentDocumentService $documents,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'major_id' => ['nullable', 'integer', 'exists:majors,id'],
            'academic_year_id' => ['nullable', 'integer', 'exists:academic_years,id'],
            'citizenship_id' => ['nullable', 'integer', 'exists:citizenships,id'],
            'gender_id' => ['nullable', 'integer', 'exists:genders,id'],
            'religion_id' => ['nullable', 'integer', 'exists:religions,id'],
            'student_status_id' => ['nullable', 'integer', 'exists:student_statuses,id'],
            'blood_type_id' => ['nullable', 'integer', 'exists:blood_types,id'],
            'tab' => ['nullable', 'in:active,trashed'],
        ]);

        /** @var Builder<Student> $query */
        $query = Student::query()->with($this->studentRelations());

        ($filters['tab'] ?? 'active') === 'trashed'
            ? $query->onlyTrashed()
            : $query->withoutTrashed();

        $this->applyStudentFilters($query, $filters);

        $statistics = $this->statistics(clone $query);
        $students = (clone $query)->latest('id')->paginate(10)->withQueryString();

        return Inertia::render('students/Index', [
            'students' => $students,
            'statistics' => $statistics,
            ...$this->masterData(),
            'filters' => [
                'search' => '',
                'classroom_id' => '',
                'major_id' => '',
                'academic_year_id' => '',
                'citizenship_id' => '',
                'gender_id' => '',
                'religion_id' => '',
                'student_status_id' => '',
                'blood_type_id' => '',
                'tab' => 'active',
                ...$filters,
            ],
        ]);
    }

    public function detail(Student $student): JsonResponse
    {
        return response()->json([
            'student' => $student->load($this->studentDetailRelations()),
        ]);
    }

    public function store(StudentRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $user = $request->user();
        if ($user?->isStudent()) {
            $data['user_id'] = $user->id;
        }

        $student = $this->students->create($data, $user?->id);
        $this->uploadFromForm($request, $student, $data);

        if ($user?->isStudent() || ! $user?->can('manage-students')) {
            return redirect()->route('home')->with('success', 'Data siswa berhasil disimpan.');
        }

        return redirect()->route('students.index')->with('success', 'Data siswa lengkap berhasil disimpan.');
    }

    public function update(StudentRequest $request, Student $student): RedirectResponse
    {
        $user = $request->user();
        $isStudentRole = $user && ($user->isStudent() || $user->role === UserRole::Student || in_array($user->role->value, ['student', 'siswa'], true));

        if ($student->verified_at !== null && $isStudentRole) {
            abort(403, 'Data siswa sudah diverifikasi sehingga tidak dapat diubah oleh siswa.');
        }

        $data = $request->validated();
        $this->students->update($student, $data, $request->user()?->id);
        $this->uploadFromForm($request, $student, $data);

        if ($isStudentRole || ! $user?->can('manage-students')) {
            return redirect()->route('home')->with('success', 'Data siswa berhasil diperbarui.');
        }

        return redirect()->route('students.index')->with('success', 'Data siswa berhasil diperbarui.');
    }

    public function createAccount(Request $request, Student $student): RedirectResponse
    {
        if (empty($student->email)) {
            return back()->withErrors(['message' => 'Siswa belum memiliki email. Harap lengkapi email siswa terlebih dahulu pada data siswa.']);
        }

        if (Student::whereRaw('LOWER(email) = LOWER(?)', [$student->email])
            ->where('id', '!=', $student->id)
            ->exists()) {
            return back()->withErrors(['message' => 'Email ini sudah digunakan oleh siswa lain. Gunakan email yang berbeda.']);
        }

        $request->validate([
            'password' => ['nullable', 'string', 'min:8', 'max:255'],
        ]);

        $password = $request->input('password') ?: ($student->nisn ?: 'siswa123');

        $user = User::where('email', $student->email)->first();

        if ($user) {
            $user->update([
                'name' => $student->full_name,
                'role' => UserRole::Student,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ]);
            $user->recordPasswordChange($password, $request->user()->name);
        } else {
            $user = User::create([
                'name' => $student->full_name,
                'email' => $student->email,
                'password' => Hash::make($password),
                'role' => UserRole::Student,
                'email_verified_at' => now(),
            ]);
        }

        // Hubungkan siswa ini ke akun user
        $student->update(['user_id' => $user->id]);

        return back()->with('success', "Akun siswa berhasil dibuat/diperbarui! Email: {$user->email}");
    }

    public function destroy(Student $student): RedirectResponse
    {
        DB::transaction(function () use ($student): void {
            $this->recordStudentActivity(request(), $student, 'deleted', 'Data siswa dihapus');
            $student->delete();
        });

        return back()->with('success', 'Data siswa berhasil dipindahkan ke sampah.');
    }

    public function bulkActivate(Request $request): RedirectResponse
    {
        $activeStatusId = StudentStatus::query()->where('name', 'Aktif')->value('id');
        abort_if($activeStatusId === null, 422, 'Status Aktif belum tersedia.');

        $students = $this->bulkStudents($request)->load('currentEnrollment');
        $updatedCount = 0;

        DB::transaction(function () use ($students, $activeStatusId, $request, &$updatedCount): void {
            foreach ($students as $student) {
                $enrollment = $student->currentEnrollment;
                if (! $enrollment || (int) $enrollment->student_status_id === (int) $activeStatusId) {
                    continue;
                }

                $enrollment->update(['student_status_id' => $activeStatusId]);
                $this->recordStudentActivity($request, $student, 'updated', 'Status siswa diaktifkan');
                $updatedCount++;
            }
        });

        return back()->with('success', $updatedCount > 0
            ? "Status Aktif diterapkan ke {$updatedCount} siswa."
            : 'Siswa yang dipilih sudah berstatus Aktif atau belum memiliki kelas aktif.');
    }

    public function bulkDelete(Request $request): RedirectResponse
    {
        $students = $this->bulkStudents($request);

        DB::transaction(function () use ($students, $request): void {
            foreach ($students as $student) {
                $this->recordStudentActivity($request, $student, 'deleted', 'Data siswa dihapus');
                $student->delete();
            }
        });

        return back()->with('success', count($students).' siswa dipindahkan ke tempat sampah.');
    }

    public function bulkRestore(Request $request): RedirectResponse
    {
        $students = $this->bulkStudents($request, trashed: true);

        DB::transaction(function () use ($students, $request): void {
            foreach ($students as $student) {
                $student->restore();
                $this->recordStudentActivity($request, $student, 'restored', 'Data siswa dipulihkan');
            }
        });

        return back()->with('success', count($students).' siswa berhasil dipulihkan.');
    }

    public function bulkForceDelete(Request $request): RedirectResponse
    {
        $students = $this->bulkStudents($request, trashed: true)->load([
            'documents' => fn ($query) => $query->withTrashed(),
            'achievements' => fn ($query) => $query->withTrashed(),
        ]);

        DB::transaction(function () use ($students): void {
            foreach ($students as $student) {
                $student->forceDelete();
            }
        });

        return back()->with('success', count($students).' siswa dan berkas terkait dihapus permanen.');
    }

    private function recordStudentActivity(Request $request, Student $student, string $action, string $title): void
    {
        $student->logs()->create([
            'user_id' => $request->user()?->id,
            'action' => $action,
            'title' => $title,
            'description' => $student->full_name,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }

    /** @return EloquentCollection<int, Student> */
    private function bulkStudents(Request $request, bool $trashed = false): EloquentCollection
    {
        $validated = $request->validate([
            'all_matching' => ['sometimes', 'boolean'],
            'filters' => ['nullable', 'array'],
            'filters.search' => ['nullable', 'string', 'max:100'],
            'filters.classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'filters.major_id' => ['nullable', 'integer', 'exists:majors,id'],
            'filters.academic_year_id' => ['nullable', 'integer', 'exists:academic_years,id'],
            'filters.citizenship_id' => ['nullable', 'integer', 'exists:citizenships,id'],
            'filters.gender_id' => ['nullable', 'integer', 'exists:genders,id'],
            'filters.religion_id' => ['nullable', 'integer', 'exists:religions,id'],
            'filters.student_status_id' => ['nullable', 'integer', 'exists:student_statuses,id'],
            'filters.blood_type_id' => ['nullable', 'integer', 'exists:blood_types,id'],
            'student_ids' => ['nullable', 'array', 'min:1', 'max:100'],
            'student_ids.*' => ['required', 'integer', 'distinct', 'exists:students,id'],
        ]);

        if (! ($validated['all_matching'] ?? false) && empty($validated['student_ids'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'student_ids' => 'Pilih siswa atau pilih semua hasil terlebih dahulu.',
            ]);
        }

        $query = Student::query();
        $trashed ? $query->onlyTrashed() : $query->withoutTrashed();

        if ($validated['all_matching'] ?? false) {
            $this->applyStudentFilters($query, $validated['filters'] ?? []);

            return $query->get();
        }

        return $query->whereKey($validated['student_ids'])->get();
    }

    /**
     * @param Builder<Student> $query
     * @param array<string, mixed> $filters
     */
    private function applyStudentFilters(Builder $query, array $filters): void
    {
        $query
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $query->where(function ($searchQuery) use ($search) {
                    $searchQuery
                        ->where('full_name', 'like', "%{$search}%")
                        ->orWhere('nisn', 'like', "{$search}%")
                        ->orWhere('nis', 'like', "{$search}%")
                        ->orWhere('phone', 'like', "{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when(
                collect(['classroom_id', 'major_id', 'academic_year_id', 'student_status_id'])->contains(fn ($key) => isset($filters[$key]) && $filters[$key] !== ''),
                fn ($query) => $query->whereHas('enrollments', function ($enrollments) use ($filters) {
                    $enrollments
                        ->when($filters['classroom_id'] ?? null, fn ($q, $id) => $q->where('classroom_id', $id))
                        ->when($filters['major_id'] ?? null, fn ($q, $id) => $q->whereHas('classroom', fn ($classroom) => $classroom->where('major_id', $id)))
                        ->when($filters['academic_year_id'] ?? null, fn ($q, $id) => $q->where('academic_year_id', $id))
                        ->when($filters['student_status_id'] ?? null, fn ($q, $id) => $q->where('student_status_id', $id));
                }),
            )
            ->when($filters['citizenship_id'] ?? null, fn ($query, $id) => $query->where('citizenship_id', $id))
            ->when($filters['gender_id'] ?? null, fn ($query, $id) => $query->where('gender_id', $id))
            ->when($filters['religion_id'] ?? null, fn ($query, $id) => $query->where('religion_id', $id))
            ->when($filters['blood_type_id'] ?? null, fn ($query, $id) => $query->whereHas('health', fn ($health) => $health->where('blood_type_id', $id)));
    }

    public function restore(int $id): RedirectResponse
    {
        $student = Student::onlyTrashed()->findOrFail($id);
        DB::transaction(function () use ($student): void {
            $student->restore();
            $this->recordStudentActivity(request(), $student, 'restored', 'Data siswa dipulihkan');
        });

        return back()->with('success', 'Data siswa berhasil dipulihkan.');
    }

    public function forceDelete(int $id): RedirectResponse
    {
        $student = Student::onlyTrashed()->with([
            'documents' => fn ($query) => $query->withTrashed(),
            'achievements' => fn ($query) => $query->withTrashed(),
        ])->findOrFail($id);

        $student->forceDelete();

        return back()->with('success', 'Data siswa dan seluruh berkas terkait berhasil dihapus permanen.');
    }

    public function photo(Request $request, Student $student): \Symfony\Component\HttpFoundation\Response
    {
        $user = $request->user();
        $isStudentOwner = $user
            && ($student->user_id === $user->id
                || (filled($user->email) && filled($student->email)
                    && strcasecmp((string) $user->email, (string) $student->email) === 0));

        if (! $user) {
            abort(403, 'Anda tidak memiliki akses ke foto siswa ini.');
        }

        if (! $user->can('manage-students') && ! $isStudentOwner) {
            if ($user->isStudent()) {
                return redirect()->route('home');
            }

            abort(403, 'Anda tidak memiliki akses ke foto siswa ini.');
        }

        if (! $student->photo) {
            return response()->json(['message' => 'Siswa tidak memiliki foto'], 404);
        }

        if (! Storage::disk('public')->exists($student->photo)) {
            return response()->json(['message' => 'File gambar tidak ditemukan di server'], 404);
        }

        return response()->file(
            Storage::disk('public')->path($student->photo),
            [
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ],
        );
    }

    public function export(Request $request): BinaryFileResponse
    {
        $filters = $request->only([
            'search',
            'classroom_id',
            'major_id',
            'academic_year_id',
            'citizenship_id',
            'gender_id',
            'religion_id',
            'student_status_id',
            'blood_type_id',
            'tab',
        ]);

        return Excel::download(new StudentsExport($filters), 'data-siswa.xlsx');
    }

    /** @return list<string> */
    private function studentRelations(): array
    {
        return [
            'user:id,name,email,role',
            'citizenship:id,name',
            'gender:id,code,name',
            'religion:id,name',
            'verifier:id,name',
            'currentEnrollment.classroom.major.school',
            'currentEnrollment.academicYear:id,name,is_active,start_date,end_date',
            'currentEnrollment.status:id,name',
        ];
    }

    /** @return list<string> */
    private function studentDetailRelations(): array
    {
        return [
            ...$this->studentRelations(),
            'family.fatherOccupation:id,name',
            'family.fatherIncomeCategory:id,name',
            'family.motherOccupation:id,name',
            'family.motherIncomeCategory:id,name',
            'family.guardianOccupation:id,name',
            'family.guardianIncomeCategory:id,name',
            'family.relationshipType:id,name',
            'educationHistories.educationLevel:id,name',
            'health.bloodType:id,name',
            'achievements',
            'documents.documentType:id,name',
            'documents.verifier:id,name',
            'socials.socialPlatform:id,name,icon,base_url',
            'violations',
        ];
    }

    /**
     * @param  Builder<Student>  $query
     * @return array<string, mixed>
     */
    private function statistics(Builder $query): array
    {
        $studentIds = (clone $query)->reorder()->select('students.id');
        $genderCounts = (clone $query)
            ->reorder()
            ->selectRaw('gender_id, COUNT(*) as aggregate')
            ->groupBy('gender_id')
            ->pluck('aggregate', 'gender_id');

        return [
            'total' => (clone $query)->count(),
            'verified' => (clone $query)->whereNotNull('verified_at')->count(),
            'unverified' => (clone $query)->whereNull('verified_at')->count(),
            'achievements' => StudentAchievement::whereIn('student_id', clone $studentIds)->count(),
            'violation_points' => (int) StudentViolation::whereIn('student_id', clone $studentIds)->sum('point'),
            'genders' => Gender::whereIn('id', $genderCounts->keys())
                ->pluck('name', 'id')
                ->mapWithKeys(fn (string $name, int $id) => [$name => (int) $genderCounts[$id]])
                ->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function masterData(): array
    {
        return [
            'schools' => School::select('id', 'name')->get(),
            'majors' => Major::select('id', 'school_id', 'code', 'name')->get(),
            'classrooms' => Classroom::select('id', 'major_id', 'name')->get(),
            'academicYears' => AcademicYear::select('id', 'name', 'is_active')->get(),
            'genders' => Gender::select('id', 'code', 'name')->get(),
            'religions' => Religion::select('id', 'name')->get(),
            'studentStatuses' => StudentStatus::select('id', 'name')->get(),
            'bloodTypes' => BloodType::select('id', 'name')->get(),
            'citizenships' => Citizenship::select('id', 'name')->get(),
            'occupations' => Occupation::select('id', 'name')->get(),
            'incomeCategories' => IncomeCategory::select('id', 'name')->get(),
            'relationshipTypes' => RelationshipType::select('id', 'name')->get(),
            'educationLevels' => EducationLevel::select('id', 'name')->get(),
            'socialPlatforms' => SocialPlatform::select('id', 'name')->get(),
            'documentTypes' => DocumentType::select('id', 'name')->get(),
        ];
    }

    /** @param array<string, mixed> $data */
    private function uploadFromForm(StudentRequest $request, Student $student, array $data): void
    {
        // 1. Handle photo upload
        $photo = $request->file('photo_file');
        if ($photo !== null) {
            $path = $photo->store("student_photos/{$student->id}", 'public');
            if (is_string($path)) {
                $oldPath = $student->photo;
                try {
                    $student->photo = $path;
                    $student->save();
                } catch (\Throwable $exception) {
                    Storage::disk('public')->delete($path);

                    throw $exception;
                }
                if ($oldPath && $oldPath !== $path) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
        }

        // 2. Handle document upload
        $file = $request->file('new_document_file');
        if ($file === null) {
            return;
        }

        $this->documents->upload(
            $student,
            (int) $data['document_type_id'],
            $file,
            $data['new_document_notes'] ?? null,
            $request->user()?->id,
        );
    }
}
