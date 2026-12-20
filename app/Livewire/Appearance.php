<?php

namespace App\Livewire;

use App\Models\User;
use App\Services\Audit;
use App\Support\Backgrounds;
use App\Support\Styles;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The appearance panel: pick a background, soften/blur it, move it or not, upload your own picture, and set how
 * strongly the glass blurs what is behind it.
 * Every change is applied to the open page at once (a browser event, see resources/js/appearance.js) and kept:
 * on the account for signed-in people, in the session for visitors. Visitors cannot upload.
 */
class Appearance extends Component
{
    use WithFileUploads;

    /** The temporary upload; moved into place by updatedUpload(). */
    public $upload = null;

    public string $color = '#0f766e';

    public int $dim = 0;

    public int $blur = 0;

    /** The glass blur in px (the company's, unless the person chose their own). */
    public int $glass = Backgrounds::DEFAULT_GLASS;

    public bool $drift = true;

    /** Liquid Glass, Modern clean, Minimal, Cartoon or Pastel (see App\Support\Styles). */
    public string $style = Styles::DEFAULT;

    public function mount(): void
    {
        $this->load();
    }

    public function placeholder(): string
    {
        return '<div class="p-6 text-muted" role="status">'.e(__('appearance.loading')).'</div>';
    }

    private function user(): ?User
    {
        return auth()->user();
    }

    private function bg(): Backgrounds
    {
        return app(Backgrounds::class);
    }

    private function load(): void
    {
        $r = $this->bg()->resolve($this->user());
        $this->dim = $r['dim'];
        $this->blur = $r['blur'];
        $this->glass = $r['glass_effective'];
        $this->drift = $r['drift'];
        $this->style = app(Styles::class)->resolve($this->user());
        if ($r['color']) {
            $this->color = $r['color'];
        }
    }

    /** Pick how the whole Hub feels. Shown at once; kept on the account (or in the session for visitors). */
    public function chooseStyle(string $key): void
    {
        if (app(Styles::class)->select($this->user(), $key)) {
            $this->applied();
        }
    }

    /** Pick a built-in, company or personal background. $type is brand|gradient|image|upload. */
    public function choose(string $type, string $key = ''): void
    {
        if ($this->bg()->select($this->user(), $type, $key)) {
            $this->applied();
        }
    }

    public function useColor(): void
    {
        $this->validate(['color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/']]);
        if ($this->bg()->select($this->user(), 'solid', null, $this->color)) {
            $this->applied();
        }
    }

    /** Called when a slider is released or the motion switch changes. */
    public function saveAdjustments(): void
    {
        $this->dim = max(0, min(Backgrounds::MAX_DIM, $this->dim));
        $this->blur = max(0, min(Backgrounds::MAX_BLUR, $this->blur));
        $this->glass = max(0, min(Backgrounds::MAX_GLASS, $this->glass));
        $this->bg()->adjust($this->user(), $this->dim, $this->blur, $this->drift, $this->glass);
        $this->applied();
    }

    public function updatedDrift(): void
    {
        $this->saveAdjustments();
    }

    /** A new picture arrived (Livewire has already stored it temporarily). Only signed-in people may keep one. */
    public function updatedUpload(): void
    {
        $user = $this->user();
        if (! $user) {
            $this->reset('upload');
            $this->dispatch('hub:signin');

            return;
        }

        $key = 'background-upload:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->reset('upload');
            $this->addError('upload', __('appearance.errors.throttled'));

            return;
        }
        RateLimiter::hit($key, 300);

        try {
            $this->validate(['upload' => ['required', 'file', 'max:'.(int) config('portal.backgrounds.max_kb', 2048)]], [], ['upload' => __('appearance.upload')]);
            $this->bg()->storeUpload($user, $this->upload);
            $this->bg()->select($user, 'upload');
            Audit::log('appearance.upload', $user);
            $this->applied();
        } catch (InvalidArgumentException $e) {
            $this->addError('upload', $e->getMessage());
        } finally {
            $this->reset('upload');
        }
    }

    public function removeUpload(): void
    {
        $user = $this->user();
        if (! $user) {
            return;
        }
        $wasInUse = ($this->bg()->stored($user)['type'] ?? null) === 'upload';
        $this->bg()->removeUpload($user);
        if ($wasInUse) {
            $this->bg()->reset($user);
        }
        Audit::log('appearance.upload_removed', $user);
        $this->applied();
    }

    public function resetAll(): void
    {
        $this->bg()->reset($this->user());
        app(Styles::class)->reset($this->user());
        $this->applied();
    }

    /** Tell the open page what the stage looks like now. */
    private function applied(): void
    {
        $this->load();
        $r = $this->bg()->resolve($this->user());
        $this->dispatch('stage-changed', vars: $r['vars'], drift: $r['drift'], base: $r['base'], glass: $r['glass_effective']);
        $this->dispatch('style-changed', style: $this->style);
    }

    public function render(Backgrounds $backgrounds)
    {
        $user = $this->user();

        return view('livewire.appearance', [
            'catalog' => $backgrounds->catalog($user),
            'active' => $backgrounds->activeId($user),
            'signedIn' => $user !== null,
            'maxMb' => round((int) config('portal.backgrounds.max_kb', 2048) / 1024, 1),
            'styles' => Styles::KEYS,
        ]);
    }
}
