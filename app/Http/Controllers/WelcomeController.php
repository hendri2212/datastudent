<?php

namespace App\Http\Controllers;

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
use App\Models\StudentStatus;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WelcomeController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $student = null;

        if ($user) {
            $student = Student::with($this->studentDetailRelations())
                ->where('user_id', $user->id)
                ->first();

            if (! $student && $user->isStudent() && filled($user->email)) {
                $matches = Student::where('email', $user->email)->limit(2)->get();

                if ($matches->count() === 1 && $matches->first()->user_id === null) {
                    $student = $matches->first()->load($this->studentDetailRelations());
                    $student->update(['user_id' => $user->id]);
                }
            }
        }

        return Inertia::render('Welcome', array_merge(
            [
                'student' => $student,
                'hasRegistered' => (bool) $student,
            ], 
            $this->masterData() 
        ));
    }

    /**
     * @return array{
     *     schools: \Illuminate\Database\Eloquent\Collection<int, School>,
     *     majors: \Illuminate\Database\Eloquent\Collection<int, Major>,
     *     classrooms: \Illuminate\Database\Eloquent\Collection<int, Classroom>,
     *     academicYears: \Illuminate\Database\Eloquent\Collection<int, AcademicYear>,
     *     genders: \Illuminate\Database\Eloquent\Collection<int, Gender>,
     *     religions: \Illuminate\Database\Eloquent\Collection<int, Religion>,
     *     studentStatuses: \Illuminate\Database\Eloquent\Collection<int, StudentStatus>,
     *     bloodTypes: \Illuminate\Database\Eloquent\Collection<int, BloodType>,
     *     citizenships: \Illuminate\Database\Eloquent\Collection<int, Citizenship>,
     *     occupations: \Illuminate\Database\Eloquent\Collection<int, Occupation>,
     *     incomeCategories: \Illuminate\Database\Eloquent\Collection<int, IncomeCategory>,
     *     relationshipTypes: \Illuminate\Database\Eloquent\Collection<int, RelationshipType>,
     *     educationLevels: \Illuminate\Database\Eloquent\Collection<int, EducationLevel>,
     *     socialPlatforms: \Illuminate\Database\Eloquent\Collection<int, SocialPlatform>,
     *     documentTypes: \Illuminate\Database\Eloquent\Collection<int, DocumentType>
     * }
     */
    private function masterData(): array
    {
        return [
            'schools'           => School::select('id', 'name')->get(),
            'majors'            => Major::select('id', 'school_id', 'code', 'name')->get(),
            'classrooms'        => Classroom::select('id', 'major_id', 'name')->get(),
            'academicYears'     => AcademicYear::select('id', 'name', 'is_active')->get(),
            'genders'           => Gender::select('id', 'code', 'name')->get(),
            'religions'         => Religion::select('id', 'name')->get(),
            'studentStatuses'   => StudentStatus::select('id', 'name')->get(),
            'bloodTypes'        => BloodType::select('id', 'name')->get(),
            'citizenships'      => Citizenship::select('id', 'name')->get(),
            'occupations'       => Occupation::select('id', 'name')->get(),
            'incomeCategories'  => IncomeCategory::select('id', 'name')->get(),
            'relationshipTypes' => RelationshipType::select('id', 'name')->get(),
            'educationLevels'   => EducationLevel::select('id', 'name')->get(),
            'socialPlatforms'   => SocialPlatform::select('id', 'name')->get(),
            'documentTypes'     => DocumentType::select('id', 'name')->get(),
        ];
    }

    /** @return list<string> */
    private function studentDetailRelations(): array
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
}
