<?php

namespace App\Http\Requests\Settings;

use App\Concerns\ProfileValidationRules;
use App\Models\Student;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user();
        $rules = $this->profileRules($user->id);
        $student = Student::query()->where('user_id', $user->id)->first();

        if (! $student && $user->isStudent() && filled($user->email)) {
            $matches = Student::query()->where('email', $user->email)->whereNull('user_id')->limit(2)->get();
            $student = $matches->count() === 1 ? $matches->first() : null;
        }

        $rules['email'][] = Rule::unique('students', 'email')->ignore($student?->id);

        return $rules;
    }
}
