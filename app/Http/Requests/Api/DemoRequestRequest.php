<?php

namespace App\Http\Requests\Api;

use App\Domain\Marketing\Enums\Sector;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Demo request from the public marketing site (ADR 0018). Anonymous: authorization is the rate
 * limit plus a honeypot field ("website") that people never see and bots fill in.
 */
class DemoRequestRequest extends FormRequest
{
    /** No control characters (also no line breaks) in single-line fields. */
    private const SINGLE_LINE = 'regex:/^[^\x00-\x1F\x7F]*$/u';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', self::SINGLE_LINE],
            'email' => ['required', 'string', 'email:rfc', 'max:255', self::SINGLE_LINE],
            'company' => ['required', 'string', 'max:150', self::SINGLE_LINE],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +().\/-]*$/'],
            'sector' => ['required', 'string', Rule::enum(Sector::class)],
            'message' => ['nullable', 'string', 'max:2000'],
            'website' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function isSpam(): bool
    {
        return filled($this->input('website'));
    }
}
