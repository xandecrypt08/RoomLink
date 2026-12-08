<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * The chosen record (a program, faculty unit, faculty member, ...) must be one
 * the administrator manages: any for the Super Administrator, their own
 * college's for a College Administrator. Use with an "exists" rule.
 */
class InAdminsCollege implements ValidationRule
{
    /**
     * @param  class-string<Model>  $model  A model using BelongsToCollege.
     */
    public function __construct(private string $model, private ?User $user) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->user === null || ! $this->user->isCollegeAdmin() || ! is_numeric($value)) {
            return;
        }

        if (! $this->model::query()->visibleTo($this->user)->whereKey((int) $value)->exists()) {
            $fail('Choose one from your college.');
        }
    }
}
