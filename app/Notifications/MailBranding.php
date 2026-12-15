<?php

namespace App\Notifications;

use App\Domain\Admin\PublicSiteSettings;

/**
 * What every email shows around its content (header, sign-off, footer): the site name, logo and
 * support email from Settings → General, so emails follow the site and never config('app.name').
 */
class MailBranding
{
    /** @var array{site_name: string, logo_url: string|null, support_email: string|null}|null */
    private ?array $loaded = null;

    public function __construct(protected PublicSiteSettings $settings) {}

    public function siteName(): string
    {
        return $this->load()['site_name'];
    }

    public function logoUrl(): ?string
    {
        return $this->load()['logo_url'];
    }

    public function supportEmail(): ?string
    {
        return $this->load()['support_email'];
    }

    /** The sign-off under every email's text. */
    public function salutation(): string
    {
        return 'The '.$this->siteName().' team';
    }

    /**
     * @return array{site_name: string, logo_url: string|null, support_email: string|null}
     */
    private function load(): array
    {
        return $this->loaded ??= $this->read();
    }

    /**
     * @return array{site_name: string, logo_url: string|null, support_email: string|null}
     */
    protected function read(): array
    {
        $settings = $this->settings->toArray();

        return [
            'site_name' => $settings['site_name'],
            'logo_url' => $settings['logo_url'],
            'support_email' => $settings['support_email'],
        ];
    }
}
