<?php

// [SISTEMA]

namespace App\Http\Requests;

use App\Models\Referee;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreEventRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize alternative key names before validating.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('day_of_reference') && ! $this->has('reference')) {
            $this->merge([
                'reference' => $this->input('day_of_reference'),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reference' => ['required', 'date'],
            'events' => ['required', 'array', 'min:1'],
            'events.*.day' => ['required', 'date'],
            'events.*.hour' => ['required', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'events.*.goals_home' => ['required', 'integer', 'min:0'],
            'events.*.goals_away' => ['required', 'integer', 'min:0'],
            'events.*.team_name_home' => ['required', 'string', 'exists:teams,name', 'different:events.*.team_name_away'],
            'events.*.team_name_away' => ['required', 'string', 'exists:teams,name'],
            'events.*.referee' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $shirtNumbers = is_array($value) ? $value : [$value];

                    if ($shirtNumbers === []) {
                        $fail("El camp {$attribute} ha de contenir almenys un dorsal d'àrbitre.");

                        return;
                    }

                    foreach ($shirtNumbers as $shirtNumber) {
                        if (filter_var($shirtNumber, FILTER_VALIDATE_INT) === false) {
                            $fail("El dorsal d'àrbitre a {$attribute} ha de ser un número enter.");

                            return;
                        }

                        if (! Referee::where('shirt_number', (int) $shirtNumber)->exists()) {
                            $fail("No existeix cap àrbitre amb el dorsal {$shirtNumber}.");

                            return;
                        }
                    }
                },
            ],
        ];
    }
}
