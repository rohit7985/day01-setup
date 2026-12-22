<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Refuses fields that have no rule (SEC-I-1), so a stray `role` or `status` fails loudly. */
abstract class StrictRequest extends FormRequest
{
    /** Authorisation is done by the permission middleware and the domain actions. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    abstract public function rules(): array;

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $known = array_map(static fn (string $rule): string => explode('.', $rule)[0], array_keys($this->rules()));

            // school_id was already checked against the session by ResolveTenant.
            foreach (array_diff(array_keys($this->all()), $known, ['school_id']) as $field) {
                $validator->errors()->add((string) $field, (string) __('api.unknown_field'));
            }
        }];
    }

    public function actor(): User
    {
        /** @var User $user */
        $user = $this->user();

        return $user;
    }
}
