<?php

namespace App\Livewire\Admin;

use App\Mail\TestMail;
use App\Packs\PackException;
use App\Packs\PackLoader;
use App\Services\Audit;
use App\Support\Favicon;
use App\Support\Logo;
use App\Support\LogoDark;
use App\Support\MailStatus;
use App\Support\Settings as CompanySettings;
use App\Support\SystemCheck;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Company settings: names, logos, email, the system check and the company pack.
 * Everything here needs `settings.manage`; installing a pack (which can create administrators) also needs
 * the administrator role.
 */
class Settings extends Component
{
    use WithFileUploads;

    // Company
    public string $companyName = '';

    /** @var array<string, string> locale => text */
    public array $hubName = [];

    public string $legalName = '';

    public string $contactEmail = '';

    public string $privacyContact = '';

    public string $visitorAddress = '';

    /** @var array<string, string> per language */
    public array $visitorInfo = [];

    /** @var array<string,string> */
    public array $visitorBriefing = [];

    /** @var array<string, string> locale => text */
    public array $frameworks = [];

    // Uploads
    public $logoFile = null;

    public $logoDarkFile = null;

    public $faviconFile = null;

    public $packFile = null;

    /** Problems found in the last uploaded pack, in plain words. */
    #[Locked]
    public array $packErrors = [];

    #[Locked]
    public ?string $packSummary = null;

    public function mount(): void
    {
        $this->authorizeSettings();
        $this->loadCompany();
    }

    // ── Company ──────────────────────────────────────────────────────────────────

    public function saveCompany(CompanySettings $settings): void
    {
        $this->authorizeSettings();
        $this->validate([
            'companyName' => 'required|string|max:120',
            'hubName' => 'array',
            'hubName.*' => 'nullable|string|max:120',
            'legalName' => 'nullable|string|max:190',
            'contactEmail' => 'nullable|email|max:190',
            'privacyContact' => 'nullable|string|max:190',
            'visitorAddress' => 'nullable|string|max:300',
            'visitorInfo' => 'array',
            'visitorInfo.*' => 'nullable|string|max:600',
            'visitorBriefing' => 'array',
            'visitorBriefing.*' => 'nullable|string|max:1500',
            'frameworks' => 'array',
            'frameworks.*' => 'nullable|string|max:190',
        ]);

        $before = (array) $settings->get('company', []);
        $after = $before;
        $after['name'] = trim($this->companyName);
        $this->put($after, 'legal_name', trim($this->legalName));
        $this->put($after, 'contact_email', trim($this->contactEmail));
        $this->put($after, 'privacy_contact', trim($this->privacyContact));
        $this->put($after, 'address', trim($this->visitorAddress));
        $this->put($after, 'visitor_info', $this->texts($this->visitorInfo));
        $this->put($after, 'visitor_briefing', $this->texts($this->visitorBriefing));
        $this->put($after, 'hub_name', $this->texts($this->hubName));
        $this->put($after, 'frameworks', $this->texts($this->frameworks));

        if ($after !== $before) {
            $settings->set('company', $after);
            Audit::log('settings.company_changed', null, [
                'before' => $before, 'after' => $after,
            ]);
        }

        $this->loadCompany();
        $this->dispatch('toast', text: __('ui.saved'));
    }

    // ── Logos and favicon ────────────────────────────────────────────────────────

    /** @param  'logo'|'logo_dark'|'favicon'  $kind */
    public function upload(string $kind): void
    {
        $this->authorizeSettings();
        [$property, $class] = $this->branding($kind);

        $this->validate([$property => 'required|file|max:'.$class::MAX_KB]);

        try {
            app($class)->store($this->plainUpload($this->{$property}));
        } catch (InvalidArgumentException $e) {
            $this->addError($property, $e->getMessage());
            $this->{$property} = null;

            return;
        }

        Audit::log('branding.'.$kind.'_changed', null, ['file' => $this->{$property}->getClientOriginalName()]);
        $this->{$property} = null;
        $this->dispatch('toast', text: __('admin.'.$kind.'.saved'));
    }

    /** @param  'logo'|'logo_dark'|'favicon'  $kind */
    public function remove(string $kind): void
    {
        $this->authorizeSettings();
        [, $class] = $this->branding($kind);

        app($class)->remove();
        Audit::log('branding.'.$kind.'_removed');
        $this->dispatch('toast', text: __('admin.'.$kind.'.removed'));
    }

    // ── Email ────────────────────────────────────────────────────────────────────

    /** Send a test message to the signed-in person (works even while sending is switched off). */
    public function sendTestMail(MailStatus $mail): void
    {
        $this->authorizeSettings();
        $this->resetErrorBag('mail');

        $user = auth()->user();
        if (! $mail->configured()) {
            $this->addError('mail', __('admin.mail.missing', ['keys' => implode(', ', $mail->missing())]));

            return;
        }
        if (! $user->email) {
            $this->addError('mail', __('admin.mail.no_own_email'));

            return;
        }

        try {
            Mail::to($user->email)->send(new TestMail($user, (string) $mail->from()));
        } catch (Throwable $e) {
            report($e);
            Audit::log('mail.test_failed', $user, ['error' => mb_substr($e->getMessage(), 0, 300)]);
            $this->addError('mail', $e->getMessage());

            return;
        }

        Audit::log('mail.test_sent', $user, ['from' => $mail->from()]);
        $this->dispatch('toast', text: __('admin.mail.test_ok', ['to' => $user->email]));
    }

    public function toggleMail(CompanySettings $settings, MailStatus $mail): void
    {
        $this->authorizeSettings();
        $this->resetErrorBag('mail');

        $on = ! $mail->enabled();
        if ($on && ! $mail->configured()) {
            $this->addError('mail', __('admin.mail.missing', ['keys' => implode(', ', $mail->missing())]));

            return;
        }

        $settings->set('mail', array_merge((array) $settings->get('mail', []), ['sending_enabled' => $on]));
        Audit::log($on ? 'mail.sending_enabled' : 'mail.sending_disabled', null, ['mailer' => $mail->mailer(), 'from' => $mail->from()]);
        $this->dispatch('toast', text: __($on ? 'admin.mail.enabled' : 'admin.mail.disabled'));
    }

    // ── Company pack ─────────────────────────────────────────────────────────────

    public function installPack(PackLoader $loader, SystemCheck $system, CompanySettings $settings): void
    {
        $this->authorizeSettings();
        // A pack can create people and give them roles (including administrator), so this is an administrator's job.
        abort_unless(auth()->user()->isAdmin(), 403);

        $this->packErrors = [];
        $this->packSummary = null;
        $this->validate(['packFile' => 'required|file|mimes:zip|max:51200']);

        if ($missing = $system->missingFor('zip')) {
            $this->packErrors = [__('admin.system.missing', ['ext' => implode(', ', $missing)])];

            return;
        }

        try {
            $summary = $loader->install($this->packFile->getRealPath());
        } catch (PackException $e) {
            $this->packErrors = $e->errors;
            $this->packFile = null;

            return;
        }

        $this->packFile = null;
        $settings->flush();
        $this->loadCompany();
        $this->packSummary = __('pack.installed', $summary);
        $this->dispatch('toast', text: $this->packSummary);
    }

    // ── Render ───────────────────────────────────────────────────────────────────

    public function render(SystemCheck $system, MailStatus $mail)
    {
        $this->authorizeSettings();

        return view('livewire.admin.settings', [
            'locales' => array_values((array) setting('locales', ['el', 'en'])),
            'mail' => $mail,
            'system' => $system->report(),
            'logoUrl' => app(Logo::class)->url(),
            'logoDarkUrl' => app(LogoDark::class)->url(),
            'faviconUrl' => app(Favicon::class)->url(),
            'canInstallPack' => (bool) auth()->user()->isAdmin(),
        ])->title(__('admin.nav.settings'));
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────

    private function authorizeSettings(): void
    {
        abort_unless(auth()->user()?->can('settings.manage'), 403);
    }

    /** @return array{0: string, 1: class-string<Logo>} the component property and the class that handles the kind */
    private function branding(string $kind): array
    {
        return match ($kind) {
            'logo' => ['logoFile', Logo::class],
            'logo_dark' => ['logoDarkFile', LogoDark::class],
            'favicon' => ['faviconFile', Favicon::class],
            default => abort(404),
        };
    }

    /**
     * Livewire keeps an upload from an earlier request in a temporary file, and PHP only lets move_uploaded_file()
     * (used by UploadedFile::move) handle files of the current request. A plain file in "test mode" is moved normally.
     */
    private function plainUpload(UploadedFile $file): UploadedFile
    {
        return new UploadedFile($file->getRealPath(), $file->getClientOriginalName(), $file->getMimeType(), null, true);
    }

    private function loadCompany(): void
    {
        $company = (array) setting('company', []);
        $locales = array_values((array) setting('locales', ['el', 'en']));

        $this->companyName = (string) ($company['name'] ?? '');
        $this->legalName = (string) ($company['legal_name'] ?? '');
        $this->contactEmail = (string) ($company['contact_email'] ?? '');
        $this->privacyContact = loc($company['privacy_contact'] ?? '');
        $this->visitorAddress = loc($company['address'] ?? '');
        $this->visitorInfo = $this->perLocale($company['visitor_info'] ?? null, $locales);
        $this->visitorBriefing = $this->perLocale($company['visitor_briefing'] ?? null, $locales);
        $this->hubName = $this->perLocale($company['hub_name'] ?? null, $locales);
        $this->frameworks = $this->perLocale($company['frameworks'] ?? null, $locales);
    }

    /** A plain string belongs to the default language; maps are read per language. @return array<string, string> */
    private function perLocale(mixed $value, array $locales): array
    {
        $default = (string) setting('default_locale', $locales[0] ?? 'en');
        $map = is_array($value) ? $value : (filled($value) ? [$default => (string) $value] : []);

        return collect($locales)->mapWithKeys(fn ($l) => [$l => (string) ($map[$l] ?? '')])->all();
    }

    /** Drop empty languages; nothing left means "not set". */
    private function texts(array $values): array
    {
        return array_filter(array_map(fn ($v) => trim((string) $v), $values), fn ($v) => $v !== '');
    }

    /** Set or, when empty, remove a key. */
    private function put(array &$company, string $key, mixed $value): void
    {
        if ($value === '' || $value === [] || $value === null) {
            Arr::forget($company, $key);
        } else {
            $company[$key] = $value;
        }
    }
}
