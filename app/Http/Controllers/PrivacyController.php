<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\Privacy\PersonalData;
use App\Support\PrivacyInventory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The privacy notice (for everybody) and the download of a person's own data. */
class PrivacyController extends Controller
{
    public function notice(): View
    {
        return view('privacy.notice', ['rows' => PrivacyInventory::rows(), 'title' => __('privacy.notice.title')]);
    }

    /** "Download my data": the signed-in person's own data as a file. */
    public function mine(Request $request, PersonalData $data): Response
    {
        $user = $request->user();
        Audit::log('privacy.exported', $user, ['by' => 'self']);

        return $this->file($data, $user);
    }

    /** An administrator produces a person's data on request (it is recorded). */
    public function person(Request $request, PersonalData $data, User $user): Response
    {
        abort_if($user->isAnonymised(), 404);
        Audit::log('privacy.exported', $user, ['by' => 'admin']);

        return $this->file($data, $user);
    }

    private function file(PersonalData $data, User $user): Response
    {
        return response($data->json($user), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$data->filename($user).'"',
            'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
