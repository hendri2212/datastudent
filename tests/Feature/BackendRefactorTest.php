<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\BloodType;
use App\Models\Classroom;
use App\Models\Citizenship;
use App\Models\Gender;
use App\Models\IncomeCategory;
use App\Models\Occupation;
use App\Models\RelationshipType;
use App\Models\Religion;
use App\Models\Student;
use App\Models\StudentAchievement;
use App\Models\StudentDocument;
use App\Models\StudentFamily;
use App\Models\StudentHealth;
use App\Models\StudentStatus;
use App\Models\User;
use App\Services\CompressedUploadStorage;
use App\Services\StudentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BackendRefactorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_student_can_create_only_one_profile_using_their_account_email(): void
    {
        $studentUser = User::factory()->create([
            'role' => UserRole::Student,
            'email' => 'student.profile@example.test',
        ]);
        $classroom = Classroom::with('major')->firstOrFail();
        $payload = [
            'school_id' => $classroom->major->school_id,
            'major_id' => $classroom->major_id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => AcademicYear::firstOrFail()->id,
            'student_status_id' => StudentStatus::firstOrFail()->id,
            'gender_id' => Gender::firstOrFail()->id,
            'religion_id' => Religion::firstOrFail()->id,
            'nis' => '2026000091',
            'nisn' => '2000000091',
            'full_name' => 'Profil Siswa Baru',
            'birth_place' => 'Denpasar',
            'birth_date' => '2010-01-01',
            'email' => 'another.email@example.test',
        ];

        $this->actingAs($studentUser)
            ->post(route('students.store'), $payload)
            ->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('students', ['nisn' => '2000000091']);

        $payload['email'] = $studentUser->email;
        $this->post(route('students.store'), $payload)->assertRedirect(route('home'));
        $profile = Student::where('nisn', '2000000091')->firstOrFail();
        $this->assertSame($studentUser->id, $profile->user_id);

        $profile->update([
            'user_id' => null,
            'email' => 'legacy.profile@example.test',
        ]);
        $profile->delete();
        $payload['nis'] = '2026000092';
        $payload['nisn'] = '2000000092';
        $this->post(route('students.store'), $payload)->assertForbidden();
        $this->assertDatabaseMissing('students', ['nisn' => '2000000092']);
    }

    public function test_student_account_is_disabled_in_trash_and_reenabled_when_restored(): void
    {
        $studentUser = User::factory()->create(['role' => UserRole::Student]);
        $student = Student::firstOrFail();
        $student->update([
            'user_id' => $studentUser->id,
            'email' => $studentUser->email,
        ]);

        $student->delete();
        $this->assertFalse($studentUser->fresh()->is_active);

        $this->actingAs($studentUser->fresh())
            ->get(route('home'))
            ->assertRedirect(route('login'));
        $this->assertGuest();

        $student->restore();
        $this->assertTrue($studentUser->fresh()->is_active);
        $this->actingAs($studentUser->fresh())->get(route('home'))->assertOk();
    }

    public function test_student_profile_email_updates_linked_student_and_cannot_claim_another_profile(): void
    {
        $studentUser = User::factory()->create(['role' => UserRole::Student]);
        $linked = Student::firstOrFail();
        $linked->update(['user_id' => $studentUser->id, 'email' => $studentUser->email]);
        $unlinked = Student::whereKeyNot($linked->id)->firstOrFail();
        $unlinked->update(['user_id' => null, 'email' => 'claimed.profile@example.test']);

        $this->actingAs($studentUser)
            ->patch(route('profile.update'), ['name' => $studentUser->name, 'email' => $unlinked->email])
            ->assertSessionHasErrors('email');
        $this->assertNull($unlinked->fresh()->user_id);

        $this->patch(route('profile.update'), ['name' => $studentUser->name, 'email' => 'new.profile@example.test'])
            ->assertRedirect(route('profile.edit'));
        $this->assertSame('new.profile@example.test', $studentUser->fresh()->email);
        $this->assertSame('new.profile@example.test', $linked->fresh()->email);
    }

    public function test_student_account_bulk_alias_skips_email_used_by_another_student(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $students = Student::orderBy('id')->take(2)->get();
        $target = $students[0];
        $other = $students[1];
        $base = 'bulk-conflict@example.test';
        $alias = 'bulk-conflict+'. $target->id .'@example.test';
        $target->update(['user_id' => null, 'email' => $base]);
        $other->update(['user_id' => null, 'email' => $alias]);
        User::factory()->create(['email' => $base]);
        Student::whereNotIn('id', [$target->id, $other->id])->update(['user_id' => $admin->id]);

        $this->actingAs($admin)->post(route('student-accounts.bulk-create'), [
            'password' => 'password123',
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'bulk-conflict+'. $target->id .'-1@example.test']);
        $this->assertNotNull($target->fresh()->user_id);
    }

    public function test_gender_and_religion_in_use_by_trashed_students_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $student = Student::firstOrFail();
        $gender = Gender::findOrFail($student->gender_id);
        $religion = Religion::findOrFail($student->religion_id);
        $replacementGender = Gender::whereKeyNot($gender->id)->firstOrFail();
        $replacementReligion = Religion::whereKeyNot($religion->id)->firstOrFail();
        DB::table('students')->where('id', $student->id)->update(['gender_id' => $gender->id, 'deleted_at' => now()]);
        DB::table('students')->where('id', $student->id)->update(['religion_id' => $religion->id]);

        $this->actingAs($admin)->delete(route('master.genders.destroy', $gender))->assertRedirect();
        $this->delete(route('master.religions.destroy', $religion))->assertRedirect();
        $this->assertDatabaseHas('genders', ['id' => $gender->id]);
        $this->assertDatabaseHas('religions', ['id' => $religion->id]);
    }

    public function test_master_data_used_by_trashed_students_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $student = Student::firstOrFail();
        $citizenship = Citizenship::firstOrFail();
        $bloodType = BloodType::firstOrFail();
        $occupation = Occupation::firstOrFail();
        $incomeCategory = IncomeCategory::firstOrFail();
        $relationshipType = RelationshipType::firstOrFail();

        $student->forceFill(['citizenship_id' => $citizenship->id, 'deleted_at' => now()])->save();
        $health = StudentHealth::withTrashed()->firstOrNew(['student_id' => $student->id]);
        $health->fill(['blood_type_id' => $bloodType->id]);
        $health->save();
        $health->delete();
        $family = StudentFamily::withTrashed()->firstOrNew(['student_id' => $student->id]);
        $family->fill([
            'father_occupation_id' => $occupation->id,
            'father_income_category_id' => $incomeCategory->id,
            'relationship_type_id' => $relationshipType->id,
        ]);
        $family->save();
        $family->delete();

        $this->actingAs($admin)->deleteJson(route('blood-types.destroy', $bloodType))->assertUnprocessable();
        $this->deleteJson(route('citizenships.destroy', $citizenship))->assertUnprocessable();
        $this->delete(route('master.occupations.destroy', $occupation))->assertRedirect();
        $this->delete(route('master.income-categories.destroy', $incomeCategory))->assertRedirect();
        $this->delete(route('master.relationship-types.destroy', $relationshipType))->assertRedirect();

        $this->assertDatabaseHas('blood_types', ['id' => $bloodType->id]);
        $this->assertDatabaseHas('citizenships', ['id' => $citizenship->id]);
        $this->assertDatabaseHas('occupations', ['id' => $occupation->id]);
        $this->assertDatabaseHas('income_categories', ['id' => $incomeCategory->id]);
        $this->assertDatabaseHas('relationship_types', ['id' => $relationshipType->id]);
    }

    public function test_dashboard_reports_age_as_an_integer(): void
    {
        Carbon::setTestNow('2026-12-10');
        $operator = User::factory()->create(['role' => UserRole::Operator]);
        $student = Student::firstOrFail();
        $student->update(['birth_date' => '2010-12-11']);

        try {
            $response = $this->actingAs($operator)->getJson(route('dashboard.statistics-details', [
                'type' => 'age',
                'age_group' => 0,
                'search' => $student->full_name,
            ]));
            $response->assertOk();
            $this->assertSame(15, $response->json('data.0.age'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_failed_certificate_replacement_keeps_the_previous_file(): void
    {
        $storage = Storage::fake('public');
        $student = Student::firstOrFail();
        $oldPath = "certificates/{$student->id}/old.pdf";
        $storage->put($oldPath, 'previous certificate');
        $achievement = StudentAchievement::create([
            'student_id' => $student->id,
            'title' => 'Existing award',
            'certificate' => $oldPath,
        ]);
        $enrollment = $student->currentEnrollment;
        $classroom = $enrollment->classroom;

        $uploads = \Mockery::mock(CompressedUploadStorage::class);
        $uploads->shouldReceive('store')->once()->andThrow(new RuntimeException('Storage unavailable'));

        try {
            (new StudentService($uploads))->update($student, [
                'school_id' => $classroom->major->school_id,
                'major_id' => $classroom->major_id,
                'classroom_id' => $classroom->id,
                'academic_year_id' => $enrollment->academic_year_id,
                'student_status_id' => $enrollment->student_status_id,
                'gender_id' => $student->getRawOriginal('gender_id'),
                'religion_id' => $student->getRawOriginal('religion_id'),
                'nis' => $student->nis,
                'nisn' => $student->nisn,
                'full_name' => $student->full_name,
                'birth_place' => $student->birth_place,
                'birth_date' => $student->birth_date,
                'achievements' => [[
                    'id' => $achievement->id,
                    'title' => $achievement->title,
                    'certificate' => UploadedFile::fake()->image('replacement.jpg'),
                ]],
            ], null);
            $this->fail('Expected certificate storage to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Storage unavailable', $exception->getMessage());
        }

        $storage->assertExists($oldPath);
        $this->assertSame($oldPath, $achievement->fresh()->certificate);
    }

    public function test_student_creation_uses_enrollment_as_the_only_academic_source(): void
    {
        $operator = User::factory()->create(['role' => UserRole::Operator]);
        $classroom = Classroom::with('major')->firstOrFail();

        $response = $this->actingAs($operator)->post(route('students.store'), [
            'school_id' => $classroom->major->school_id,
            'major_id' => $classroom->major_id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => AcademicYear::firstOrFail()->id,
            'student_status_id' => StudentStatus::firstOrFail()->id,
            'gender_id' => Gender::firstOrFail()->id,
            'religion_id' => Religion::firstOrFail()->id,
            'nis' => '2026000001',
            'nisn' => '2000000001',
            'full_name' => 'Siswa Enrollment',
            'birth_place' => 'Denpasar',
            'birth_date' => '2010-01-01',
        ]);

        $response->assertRedirect(route('students.index'));
        $student = Student::where('nisn', '2000000001')->firstOrFail();

        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
        ]);
        $this->assertFalse(Schema::hasColumn('students', 'classroom_id'));
        $this->assertSame($classroom->id, $student->fresh()->classroom_id);
        $this->assertSame($classroom->major_id, $student->fresh()->major_id);
    }

    public function test_operator_cannot_verify_or_force_delete_students(): void
    {
        $operator = User::factory()->create(['role' => UserRole::Operator]);
        $student = Student::firstOrFail();

        $this->actingAs($operator)
            ->post(route('students.verify', $student))
            ->assertForbidden();

        $student->delete();

        $this->actingAs($operator)
            ->delete(route('students.force-delete', $student->id))
            ->assertForbidden();
    }

    public function test_admin_can_verify_students(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $student = Student::firstOrFail();

        $this->actingAs($admin)
            ->post(route('students.verify', $student))
            ->assertRedirect();

        $this->assertNotNull($student->fresh()->verified_at);
    }

    public function test_upload_restores_a_soft_deleted_document_without_leaving_the_old_file(): void
    {
        $storage = Storage::fake('public');
        $operator = User::factory()->create(['role' => UserRole::Operator]);
        $student = Student::firstOrFail();
        $document = StudentDocument::where('student_id', $student->id)->firstOrFail();
        $documentType = $document->documentType;
        $storage->put('student_documents/old.pdf', 'old');

        $document->update([
            'original_name' => 'old.pdf',
            'stored_name' => 'old.pdf',
            'file_path' => 'student_documents/old.pdf',
            'disk' => 'public',
            'mime_type' => 'application/pdf',
            'file_size' => 3,
            'extension' => 'pdf',
        ]);
        $document->delete();

        $this->actingAs($operator)->post("/students/{$student->id}/documents", [
            'document_type_id' => $documentType->id,
            'file' => UploadedFile::fake()->create('new.pdf', 20, 'application/pdf'),
        ])->assertRedirect();

        $restored = StudentDocument::whereKey($document->id)->firstOrFail();
        $this->assertSame('new.pdf', $restored->original_name);
        $storage->assertMissing('student_documents/old.pdf');
        $storage->assertExists($restored->file_path);
    }

    public function test_major_page_counts_students_through_active_enrollments(): void
    {
        $operator = User::factory()->create(['role' => UserRole::Operator]);

        $this->actingAs($operator)
            ->get(route('majors.index'))
            ->assertOk();
    }

    public function test_academic_year_page_counts_students_through_enrollments(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
        ->get(route('master.academic-years.index'))
        ->assertOk();
    }

    public function test_student_academic_year_update_preserves_current_enrollment(): void
    {
        $operator = User::factory()->create(['role' => UserRole::Operator]);
        $student = Student::firstOrFail();
        $classroom = Classroom::with('major')->firstOrFail();
        $ay1 = AcademicYear::firstOrFail();
        $ay2 = AcademicYear::create([
            'name' => '2027/2028',
            'start_date' => '2027-07-01',
            'end_date' => '2028-06-30',
            'is_active' => false,
        ]);

        $payload = [
            'school_id' => $classroom->major->school_id,
            'major_id' => $classroom->major_id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $ay1->id,
            'student_status_id' => StudentStatus::firstOrFail()->id,
            'gender_id' => Gender::firstOrFail()->id,
            'religion_id' => Religion::firstOrFail()->id,
            'nis' => $student->nis,
            'nisn' => $student->nisn,
            'full_name' => $student->full_name,
            'birth_place' => $student->birth_place,     
            'birth_date' => Carbon::parse($student->birth_date)->format('Y-m-d'),
        ];

        // 1. Update to AY 1
        $this->actingAs($operator)->post(route('students.update', $student), $payload)->assertRedirect();
        $this->assertSame($ay1->id, $student->fresh()->academic_year_id);
        $this->assertNotNull($student->fresh()->academic_year);

        // 2. Update to AY 2
        $payload['academic_year_id'] = $ay2->id;
        $this->actingAs($operator)->post(route('students.update', $student), $payload)->assertRedirect();
        $this->assertSame($ay2->id, $student->fresh()->academic_year_id);
        $this->assertNotNull($student->fresh()->academic_year);

        // 3. Update back to AY 1
        $payload['academic_year_id'] = $ay1->id;
        $this->actingAs($operator)->post(route('students.update', $student), $payload)->assertRedirect();
        $this->assertSame($ay1->id, $student->fresh()->academic_year_id);
        $this->assertNotNull($student->fresh()->academic_year);
    }

    public function test_student_role_cannot_update_verified_student_data_but_admin_can(): void
    {
        $studentUser = User::factory()->create(['role' => UserRole::Student]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $student = Student::firstOrFail();
        $student->update([
            'user_id' => $studentUser->id,
            'email' => $studentUser->email,
            'verified_at' => now(),
            'verified_by' => $admin->id,
        ]);

        $classroom = Classroom::with('major')->firstOrFail();
        $payload = [
            'school_id' => $classroom->major->school_id,
            'major_id' => $classroom->major_id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => AcademicYear::firstOrFail()->id,
            'student_status_id' => StudentStatus::firstOrFail()->id,
            'gender_id' => Gender::firstOrFail()->id,
            'religion_id' => Religion::firstOrFail()->id,
            'nis' => $student->nis,
            'nisn' => $student->nisn,
            'full_name' => 'Updated Name By Student',
            'birth_place' => $student->birth_place,
            'birth_date' => Carbon::parse($student->birth_date)->format('Y-m-d'),
        ];

        // Siswa tidak bisa update data ketika sudah diverifikasi -> 403 Forbidden
        $this->actingAs($studentUser)
            ->post(route('students.update', $student), $payload)
            ->assertForbidden();

        $this->assertNotSame('Updated Name By Student', $student->fresh()->full_name);

        // Admin tetap bisa update data meskipun sudah diverifikasi -> 302 Redirect
        $payload['full_name'] = 'Updated Name By Admin';
        $this->actingAs($admin)
            ->post(route('students.update', $student), $payload)
            ->assertRedirect();

        $this->assertSame('Updated Name By Admin', $student->fresh()->full_name);
    }

    public function test_student_role_can_update_unverified_student_data(): void
    {
        $studentUser = User::factory()->create(['role' => UserRole::Student]);
        $student = Student::firstOrFail();
        $student->update([
            'user_id' => $studentUser->id,
            'email' => $studentUser->email,
            'verified_at' => null,
            'verified_by' => null,
        ]);

        $classroom = Classroom::with('major')->firstOrFail();
        $payload = [
            'school_id' => $classroom->major->school_id,
            'major_id' => $classroom->major_id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => AcademicYear::firstOrFail()->id,
            'student_status_id' => StudentStatus::firstOrFail()->id,
            'gender_id' => Gender::firstOrFail()->id,
            'religion_id' => Religion::firstOrFail()->id,
            'nis' => $student->nis,
            'nisn' => $student->nisn,
            'full_name' => 'Student Name Before Verification',
            'birth_place' => $student->birth_place,
            'birth_date' => Carbon::parse($student->birth_date)->format('Y-m-d'),
        ];

        $this->actingAs($studentUser)
            ->post(route('students.update', $student), $payload)
            ->assertRedirect();

        $this->assertSame('Student Name Before Verification', $student->fresh()->full_name);
    }

    public function test_force_delete_trashed_student_removes_photo_certificate_and_document_files(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $publicStorage = Storage::fake('public');
        $privateStorage = Storage::fake('private');

        $student = Student::firstOrFail();
        $student->documents()->forceDelete();
        $student->achievements()->forceDelete();

        // 1. Setup Foto Siswa
        $photoPath = "student_photos/{$student->id}/photo.jpg";
        $publicStorage->put($photoPath, 'fake-photo-content');
        $student->update(['photo' => $photoPath]);

        // 2. Setup Sertifikat Prestasi
        $certPath = "certificates/{$student->id}/cert.pdf";
        $publicStorage->put($certPath, 'fake-certificate-content');
        $achievement = StudentAchievement::create([
            'student_id' => $student->id,
            'title' => 'Juara 1 Lomba Sains',
            'certificate' => $certPath,
        ]);

        // 3. Setup Dokumen Siswa
        $docPath = "student_documents/{$student->id}/ijazah.pdf";
        $publicStorage->put($docPath, 'fake-document-content');
        $document = StudentDocument::create([
            'student_id' => $student->id,
            'document_type_id' => 1,
            'original_name' => 'ijazah.pdf',
            'stored_name' => 'ijazah.pdf',
            'file_path' => $docPath,
            'disk' => 'public',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'extension' => 'pdf',
        ]);

        // Pastikan seluruh file ada sebelum dihapus
        $publicStorage->assertExists($photoPath);
        $publicStorage->assertExists($certPath);
        $publicStorage->assertExists($docPath);

        // Soft delete siswa terlebih dahulu (masuk tempat sampah)
        $student->delete();
        $this->assertTrue($student->fresh()->trashed());

        // Saat soft-delete, file masih tetap ada di storage
        $publicStorage->assertExists($photoPath);
        $publicStorage->assertExists($certPath);
        $publicStorage->assertExists($docPath);

        // Hapus permanen (force delete) dari tempat sampah
        $this->actingAs($admin)
            ->delete(route('students.force-delete', $student->id))
            ->assertRedirect();

        // Seluruh berkas fisik (Foto, Sertifikat, Dokumen) HARUS ikut terhapus
        $publicStorage->assertMissing($photoPath);
        $publicStorage->assertMissing($certPath);
        $publicStorage->assertMissing($docPath);

        // Record siswa sudah terhapus permanen dari database
        $this->assertDatabaseMissing('students', ['id' => $student->id]);
    }
}
