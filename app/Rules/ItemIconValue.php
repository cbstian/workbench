<?php

namespace App\Rules;

use App\Support\ItemIcon;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Icon of a project or page: an emoji, or an SVG icon written `set:name`
 * (`si:laravel`, `tabler:database`) that exists in its set.
 */
class ItemIconValue implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || mb_strlen($value) > 64) {
            $fail('El :attribute no es válido.');

            return;
        }

        $icons = app(ItemIcon::class);

        if (preg_match('/^[a-z]+:/', $value) && ! $icons->exists($value)) {
            $fail('El :attribute no existe.');
        }
    }
}
