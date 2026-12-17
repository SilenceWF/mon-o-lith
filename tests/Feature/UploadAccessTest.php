<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Livewire's temporary upload endpoint writes to disk before any screen can look at the file. */
class UploadAccessTest extends TestCase
{
    use RefreshDatabase;

    private function upload(): TestResponse
    {
        $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5), absolute: false);

        return $this->postJson($url, ['files' => [UploadedFile::fake()->image('x.png')]]);
    }

    public function test_visitors_cannot_leave_temporary_files_on_the_server(): void
    {
        Storage::fake('tmp-for-tests');
        $this->installDemo();

        $this->upload()->assertUnauthorized();
        $this->assertSame([], Storage::disk('tmp-for-tests')->allFiles());
    }

    public function test_signed_in_people_can_upload(): void
    {
        Storage::fake('tmp-for-tests');
        $this->installDemo();

        $this->actingAs($this->makeUser())->upload()->assertOk();
    }
}
