<?php

namespace App\Support;

use App\Packs\PackLoader;

/**
 * What every email shows about the company and the product: name, legal name, colours and the
 * logo, all from the company pack (Admin → Settings for the logo).
 */
class MailBrand
{
    /** Logo types that email programs show (Outlook does not render SVG). */
    private const RASTER = ['png', 'jpg', 'jpeg', 'gif'];

    public function __construct(private Logo $logo) {}

    public function data(): array
    {
        $colors = PackLoader::normaliseColors((array) setting('branding.colors', []))['light'] ?? [];
        $legal = (string) setting('company.legal_name', '');
        $company = (string) setting('company.name', config('app.product'));

        return [
            'product' => config('app.product'),
            'company' => $company,
            'legal' => $legal !== '' && $legal !== $company ? $legal : null,
            'frameworks' => loc(setting('company.frameworks')),
            'contact' => setting('company.contact_email'),
            'header' => $colors['header'] ?? '#3A1838',
            'primary' => $colors['primary'] ?? '#B4500C',
            'on_primary' => $colors['on_primary'] ?? '#FFFFFF',
            'logo' => $this->logoPath(),
        ];
    }

    /** The logo file to embed, or null to show the company name instead. */
    public function logoPath(): ?string
    {
        $path = $this->logo->path();

        return $path && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::RASTER, true) ? $path : null;
    }
}
