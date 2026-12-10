<?php

namespace App\Http\Requests;

use App\Rules\StrongPassword;
use Illuminate\Foundation\Http\FormRequest;

class DoiMatKhauTrangCaNhanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mat_khau_cu'               => 'required|string',
            'mat_khau_moi'              => StrongPassword::rules(),
            're_mat_khau_moi'           => 'required_without:mat_khau_moi_confirmation|string|same:mat_khau_moi',
            'mat_khau_moi_confirmation' => 'required_without:re_mat_khau_moi|string|same:mat_khau_moi',
        ];
    }

    public function messages(): array
    {
        return [
            'mat_khau_cu.required'                     => 'Vui lòng nhập mật khẩu hiện tại.',
            'mat_khau_moi.required'                    => 'Vui lòng nhập mật khẩu mới.',
            'mat_khau_moi.min'                         => StrongPassword::MESSAGE,
            're_mat_khau_moi.required_without'         => 'Vui lòng nhập lại mật khẩu mới.',
            're_mat_khau_moi.same'                     => 'Xác nhận mật khẩu mới không trùng khớp.',
            'mat_khau_moi_confirmation.required_without' => 'Vui lòng xác nhận mật khẩu mới.',
            'mat_khau_moi_confirmation.same'           => 'Xác nhận mật khẩu mới không trùng khớp.',
        ];
    }
}
