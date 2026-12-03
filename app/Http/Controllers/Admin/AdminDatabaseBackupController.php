<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Services\DatabaseBackupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminDatabaseBackupController extends Controller
{
    public function download(Request $request, DatabaseBackupService $backupService): StreamedResponse
    {
        $admin = Auth::guard('admin')->user();
        abort_unless(
            $admin instanceof Admin && $admin->role === Admin::ROLE_SUPER_ADMIN,
            403,
            'Seul le Super-Admin principal est autorisé à télécharger une sauvegarde de la base de données.'
        );

        AuditLog::record(
            action: 'admin.database_backup_downloaded',
            actor: $admin,
            metadata: ['driver' => config('database.default')],
            request: $request
        );

        return $backupService->streamDownload();
    }
}
