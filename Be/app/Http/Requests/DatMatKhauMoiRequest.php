<?php

namespace App\Http\Requests;

use App\Rules\StrongPassword;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DatMatKhauMoiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'hash_reset'  => 'required',
        ];

        if ($this->has('password')) {
            $rules['password'] = StrongPassword::rules();
            $rules['re_password'] = 'required|same:password';
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'hash_reset.required'  => 'Vui lòng cung cấp mã bí mật.',
            'password.required'    => 'Vui lòng nhập mật khẩu mới.',
            'password.min'         => StrongPassword::MESSAGE,
            'password.max'         => 'Mật khẩu không được vượt quá 255 ký tự.',
            're_password.required' => 'Vui lòng xác nhận mật khẩu mới.',
            're_password.same'     => 'Mật khẩu xác nhận không trùng khớp.',
        ];
    }
}
