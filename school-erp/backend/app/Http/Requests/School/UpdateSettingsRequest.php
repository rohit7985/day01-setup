<?php

declare(strict_types=1);

namespace App\Http\Requests\School;

use App\Domain\Tenancy\Support\SettingsCatalogue;
use App\Http\Requests\StrictRequest;
use Closure;
use Illuminate\Support\Facades\Validator as ValidatorFacade;

class UpdateSettingsRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Keys contain dots, which Laravel reads as nesting, so each value is checked on its own.
            'settings' => ['required', 'array', 'min:1', static function (string $attribute, mixed $values, Closure $fail): void {
                foreach ((array) $values as $key => $value) {
                    $definition = SettingsCatalogue::DEFINITIONS[$key] ?? null;

                    if ($definition === null) {
                        $fail(__('api.unknown_setting', ['key' => (string) $key]));

                        continue;
                    }

                    $rules = ['value' => ['required', ...$definition['rules']]];

                    if (isset($definition['each'])) {
                        $rules['value.*'] = $definition['each'];
                    }

                    $validator = ValidatorFacade::make(['value' => $value], $rules, [], ['value' => $key, 'value.*' => $key]);

                    if ($validator->fails()) {
                        $fail($validator->errors()->first());
                    }
                }

                $start = $values['school_day.start'] ?? null;
                $end = $values['school_day.end'] ?? null;

                if (is_string($start) && is_string($end) && $end <= $start) {
                    $fail(__('api.day_end_before_start'));
                }
            }],
        ];
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        return (array) $this->input('settings');
    }
}
