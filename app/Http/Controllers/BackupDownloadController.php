<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\Backup\Backup;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** An administrator takes a backup file away (every download is recorded; the archive may be encrypted, but holds personal data). */
class BackupDownloadController extends Controller
{
    public function __invoke(Backup $backup, string $name): BinaryFileResponse
    {
        abort_unless(Backup::validName($name), 404);
        $path = $backup->dir().DIRECTORY_SEPARATOR.$name;
        abort_unless(is_file($path), 404);
        Audit::log('backup.downloaded', null, ['encrypted' => str_ends_with($name, '-enc.zip')]);

        return response()->download($path, $name, ['Cache-Control' => 'no-store']);
    }
}
