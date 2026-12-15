<?php

namespace App\Http\Requests\Admin;

use App\Domain\Admin\UpdateSiteSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Settings → General (HLD A7, G-3). Logo: PNG, JPG or WebP, at least 256 px; favicon: PNG or ICO,
 * at least 32 px; both up to 2 MB. SVG is refused because it can carry script (D-064).
 */
class GeneralSettingsRequest extends FormRequest
{
    public const int IMAGE_MAX_KB = 2048;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $social = [];

        foreach (UpdateSiteSettings::SOCIAL_PLATFORMS as $platform) {
            $social["social.{$platform}"] = ['nullable', 'string', 'max:255', 'url:https', 'starts_with:https://'];
        }

        return [
            'site_name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:'.UpdateSiteSettings::DESCRIPTION_MAX],
            'support_email' => ['nullable', 'string', 'email', 'max:255'],
            'social' => ['nullable', 'array'],
            ...$social,
            'logo' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:'.self::IMAGE_MAX_KB, 'dimensions:min_width=256,min_height=256'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico', 'max:'.self::IMAGE_MAX_KB, 'dimensions:min_width=32,min_height=32'],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_favicon' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'social.*.url' => 'Enter a full URL starting with https://',
            'social.*.starts_with' => 'Enter a full URL starting with https://',
            'logo.*' => 'The logo must be a PNG, JPG or WebP image, at least 256 px, up to 2 MB.',
            'favicon.*' => 'The favicon must be a PNG or ICO image, at least 32 px, up to 2 MB.',
        ];
    }

    /**
     * @return array{site_name: string, description: string, support_email: string|null, social_links: array<string, string>}
     */
    public function fields(): array
    {
        $social = [];

        foreach (UpdateSiteSettings::SOCIAL_PLATFORMS as $platform) {
            $url = trim((string) $this->input("social.{$platform}"));

            if ($url !== '') {
                $social[$platform] = $url;
            }
        }

        return [
            'site_name' => trim($this->string('site_name')->value()),
            'description' => trim($this->string('description')->value()),
            'support_email' => $this->filled('support_email') ? trim($this->string('support_email')->value()) : null,
            'social_links' => $social,
        ];
    }

    /**
     * A file replaces the image, false removes it, a missing key keeps it.
     *
     * @return array<string, UploadedFile|false>
     */
    public function images(): array
    {
        $images = [];

        foreach (['logo', 'favicon'] as $kind) {
            $file = $this->file($kind);

            if ($file instanceof UploadedFile) {
                $images[$kind] = $file;
            } elseif ($this->boolean("remove_{$kind}")) {
                $images[$kind] = false;
            }
        }

        return $images;
    }
}
