<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGeneralSettingsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'site_name' => ['required', 'string', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'company_email' => ['nullable', 'email', 'max:255'],
            'company_phone' => ['nullable', 'string', 'max:30'],
            'company_address' => ['nullable', 'string'],
            'gst_number' => ['nullable', 'string', 'max:50'],
            'timezone' => ['required', 'string', 'max:100'],
            'currency' => ['required', 'string', 'max:10'],
            'language' => ['required', 'string', 'max:10'],
            // mimetypes as well as mimes: the real content type must be a raster image (an SVG renamed .png is refused).
            'logo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048', 'dimensions:min_width=100,min_height=30,max_width=4000,max_height=4000'],
            'header_logo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048', 'dimensions:min_width=100,min_height=30,max_width=4000,max_height=4000'],
            'footer_logo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048', 'dimensions:min_width=100,min_height=30,max_width=4000,max_height=4000'],
            'favicon' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:1024'],
            'faq_image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:4096', 'dimensions:min_width=400,min_height=400,max_width=4000,max_height=4000'],
            'remove_header_logo' => ['nullable', 'boolean'],
            'remove_footer_logo' => ['nullable', 'boolean'],
            'remove_faq_image' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            '*.dimensions' => 'The :attribute is outside the allowed size (logos: 100×30 to 4000×4000 px; FAQ image: 400×400 to 4000×4000 px).',
            '*.mimetypes' => 'The :attribute must be a real PNG, JPEG or WebP image.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'logo' => 'default logo',
            'header_logo' => 'header logo',
            'footer_logo' => 'footer logo',
            'faq_image' => 'FAQ page image',
        ];
    }
}
