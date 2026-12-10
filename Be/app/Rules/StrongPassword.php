<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class StrongPassword implements ValidationRule
{
    public const MIN_LENGTH = 8;
    public const MAX_LENGTH = 255;
    public const REGEX = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).+$/';
    public const MESSAGE = 'Mật khẩu phải tối thiểu 8 ký tự, gồm ít nhất 1 chữ hoa, 1 chữ thường và 1 chữ số.';

    public static function rules(): array
    {
        return ['required', 'string', 'min:' . self::MIN_LENGTH, 'max:' . self::MAX_LENGTH, new self()];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || !preg_match(self::REGEX, $value)) {
            $fail(self::MESSAGE);
        }
    }
}
